<?php

namespace Tests\Feature;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Models\AuditLog;
use App\Models\Cluster;
use App\Models\DailySchoolList;
use App\Models\InspectionVerification;
use App\Models\School;
use App\Models\SessionSetting;
use App\Models\User;
use App\Models\UserLoginLog;
use App\Models\UserPosition;
use App\Models\VskCall;
use App\Services\Otp\OtpSender;
use App\Support\RequestMemo;
use Tests\TestCase;

/**
 * 10-12-2026 (user request, VSK round 3): call duration and the report, idle sign-out, office hours, the CRCC's
 * location at sign-in, call alerts (SMS + pop-up), the Desk's live monitoring and Today's Schools "next round".
 */
class VskRoundThreeTest extends TestCase
{
    private Cluster $cluster;

    /** @var array<int, array{0: string, 1: string}> */
    private array $sms = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['inspection.verify_questions_only' => false]); // 10-12-2026 (round 6): the older item checks
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
        $this->app->instance(OtpSender::class, new class($this->sms) implements OtpSender
        {
            public function __construct(private array &$box) {}

            public function send(string $mobile, string $message): void { $this->box[] = [$mobile, $message]; }
        });
    }

    private function settings(array $x): void
    {
        SessionSetting::current()->update($x);
        RequestMemo::forget();
    }

    private function makeCall(User $vsk, User $crcc, array $x = []): VskCall
    {
        return VskCall::create($x + ['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'scheduled_at' => now(),
            'room' => VskCall::newRoom(), 'platform' => 'jitsi', 'status' => VskCall::SCHEDULED, 'created_by' => $vsk->id]);
    }

    private function online(User $u): void
    {
        UserLoginLog::create(['user_id' => $u->id, 'mobile' => $u->mobile, 'status' => 'success', 'session_id' => 'test-'.$u->id,
            'login_at' => now()->subHour(), 'last_seen_at' => now()]);
    }

    public function test_time_on_the_call_is_measured_and_reported(): void
    {
        $this->travelTo(today()->setTime(11, 0));
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster, ['name' => 'Bhaskar Medhi']);
        $call = $this->makeCall($vsk, $crcc);

        $this->actingAs($crcc)->get(route('vsk-calls.join', $call))->assertRedirect();
        $this->travel(2)->minutes();
        $this->actingAs($vsk)->get(route('vsk-calls.join', $call))->assertRedirect();
        $this->assertNotNull($call->fresh()->started_at, 'both joined: the call started');
        $this->travel(18)->minutes();
        $this->patch(route('vsk-calls.update', $call), ['action' => 'complete', 'outcome' => 'Talked about the toilets'])->assertSessionHasNoErrors();
        $call->refresh();
        $this->assertSame(18 * 60, $call->duration_seconds);
        $this->assertSame('18 min', \App\Support\CallTime::duration($call->duration_seconds));
        $this->assertSame('1 h 05 min', \App\Support\CallTime::duration(65 * 60));

        // End call stops the clock once and keeps the call open
        $c2 = $this->makeCall($vsk, $crcc);
        $this->get(route('vsk-calls.join', $c2));
        $this->travel(5)->minutes();
        $this->patch(route('vsk-calls.update', $c2), ['action' => 'end'])->assertSessionHas('success');
        $this->assertSame([300, VskCall::SCHEDULED], [$c2->fresh()->duration_seconds, $c2->fresh()->status]);

        // the report: talk time, per VSK user, the Excel columns
        $this->actingAs($this->admin())->get(route('reports.vsk-calls'))->assertOk()
            ->assertSee('Talk time')->assertSee('23 min')->assertSee('VSK user-wise'); // 14-12-2026 (round 33): the calls-per-day chart left the screen (clean view)
        $this->assertContains('Duration (min)', \App\Http\Controllers\VskCallReportController::HEADS);
        $this->assertContains('Satisfaction', \App\Http\Controllers\VskCallReportController::HEADS);
        $this->get(route('reports.vsk-calls.export'))->assertOk()->assertDownload();
    }

    public function test_idle_users_are_signed_out_and_it_is_recorded(): void
    {
        // the test's session store is made once, before SessionLifetimeFromSettings runs (a server makes it per request)
        config(['session.lifetime' => 120]);
        $this->settings(['idle_logout' => true, 'idle_minutes' => 30]);
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $log = UserLoginLog::create(['user_id' => $crcc->id, 'mobile' => $crcc->mobile, 'status' => 'success', 'session_id' => 's', 'login_at' => now(), 'last_seen_at' => now()]);
        $this->actingAs($crcc)->withSession([\App\Services\LoginMonitorService::SESSION_KEY => $log->id])->get(route('alerts.index'))->assertOk()
            ->assertSee('name="session-lifetime" content="30"', false);
        UserPosition::create(['user_id' => $crcc->id, 'lat' => 26.1, 'lng' => 91.7, 'accuracy' => 5, 'located_at' => now()]);

        // background calls do not count as activity
        $this->travel(20)->minutes();
        $this->getJson(route('alerts.count'), ['X-Background' => '1'])->assertOk();
        $this->travel(11)->minutes();
        $this->get(route('alerts.index'))->assertRedirect(route('login')); // 11-12-2026 (round 18): no ?expired=1, flashed once
        $this->get(route('login'))->assertSee('without activity');
        $this->get(route('login'))->assertDontSee('without activity');
        $this->assertGuest();
        $this->assertSame('idle', $log->fresh()->logout_reason);
        $this->assertNotNull($log->fresh()->logout_at);
        $this->assertSame(0, UserPosition::count());
        $this->assertSame(1, AuditLog::where('action', 'logout_idle')->count());

        // real activity keeps the user signed in
        $this->actingAs($crcc)->get(route('alerts.index'))->assertOk();
        $this->travel(25)->minutes();
        $this->get(route('session.ping'))->assertNoContent();
        $this->travel(25)->minutes();
        $this->get(route('alerts.index'))->assertOk();

        // the page's own sign-out is recorded as idle too
        $this->post(route('logout'), ['idle' => 1])->assertRedirect(route('login'));
        $this->assertSame(2, AuditLog::where('action', 'logout_idle')->count());
    }

    public function test_the_state_admin_sets_session_and_office_hours(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.session-settings'))->assertOk()->assertSee('Sign out after no activity')->assertSee('Office hours');
        $this->put(route('admin.session-settings.update'), ['idle_logout' => '1', 'idle_minutes' => 3, 'office_hours' => '1', 'office_start' => '10:00', 'office_end' => '13:00'])
            ->assertSessionHasErrors('idle_minutes');
        $this->put(route('admin.session-settings.update'), ['idle_logout' => '1', 'idle_minutes' => 45, 'office_hours' => '1', 'office_start' => '13:00', 'office_end' => '10:00'])
            ->assertSessionHasErrors('office_end');
        $this->put(route('admin.session-settings.update'), ['idle_logout' => '1', 'idle_minutes' => 45, 'office_hours' => '1', 'office_start' => '10:00', 'office_end' => '13:00', 'location_prompt' => '1'])
            ->assertSessionHasNoErrors();
        RequestMemo::forget();
        $this->assertSame([45, '10:00 AM – 1:00 PM'], [SessionSetting::idleMinutes(), SessionSetting::officeLabel()]);
        $this->assertSame(1, AuditLog::where('action', 'session_settings_updated')->count());
        $this->get(route('admin.session-settings'))->assertOk()->assertSee('Session &amp; Office Hours', false); // 14-12-2026: no Settings Overview
        $this->actingAs($this->officer(UserLevel::Cluster, $this->cluster))->get(route('admin.session-settings'))->assertForbidden();
    }

    public function test_video_calls_only_in_office_hours(): void
    {
        $this->settings(['office_hours' => true, 'office_start' => '10:00', 'office_end' => '13:00']);
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $this->travelTo(today()->setTime(15, 0));
        $this->actingAs($vsk)->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'now', 'platform' => 'jitsi'])
            ->assertSessionHasErrors('with');
        $this->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'later', 'scheduled_at' => today()->addDay()->setTime(16, 0)->format('Y-m-d H:i'), 'platform' => 'jitsi'])
            ->assertSessionHasErrors('scheduled_at');
        $this->get(route('vsk.desk'))->assertOk();
        $this->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'later', 'scheduled_at' => today()->addDay()->setTime(11, 0)->format('Y-m-d H:i'), 'platform' => 'jitsi'])
            ->assertSessionHasNoErrors();
        $call = VskCall::firstOrFail();
        $this->patch(route('vsk-calls.update', $call), ['action' => 'reschedule', 'scheduled_at' => today()->addDay()->setTime(14, 0)->format('Y-m-d H:i')])
            ->assertSessionHasErrors('scheduled_at');

        $this->travelTo(today()->setTime(11, 0));
        $this->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'now', 'platform' => 'jitsi'])->assertSessionHasNoErrors();
    }

    public function test_the_crcc_is_told_about_schedule_moves_and_cancels(): void
    {
        $this->travelTo(today()->setTime(11, 0));
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster, ['name' => 'Bhaskar Medhi']);
        $this->actingAs($vsk)->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'later',
            'scheduled_at' => now()->addHour()->format('Y-m-d H:i'), 'platform' => 'jitsi'])->assertSessionHasNoErrors();
        $call = VskCall::firstOrFail();

        // the CRCC's poll carries the alert once (a pop-up on any page)
        $live = $this->actingAs($crcc)->getJson(route('vsk-calls.live'))->assertOk()->json('alert');
        $this->assertSame('video_call_scheduled', $live['kind']);
        $this->assertStringContainsString('/alerts/', $live['url']);

        $this->travel(1)->minutes();
        $this->actingAs($vsk)->patch(route('vsk-calls.update', $call), ['action' => 'reschedule', 'scheduled_at' => now()->addHours(2)->format('Y-m-d H:i')])
            ->assertSessionHasNoErrors();
        $this->assertStringContainsString('Join: ', end($this->sms)[1], 'the reschedule SMS carries the link');
        $this->assertSame('video_call_rescheduled', $this->actingAs($crcc)->getJson(route('vsk-calls.live'))->json('alert.kind'));
        $this->actingAs($vsk)->patch(route('vsk-calls.update', $call), ['action' => 'cancel'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('cancelled', end($this->sms)[1]);
        $this->assertSame($crcc->mobile, end($this->sms)[0]);
    }

    public function test_a_crcc_allows_the_location_at_sign_in_during_office_hours(): void
    {
        $this->settings(['office_hours' => true, 'office_start' => '10:00', 'office_end' => '13:00', 'location_prompt' => true]);
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);

        $this->travelTo(today()->setTime(11, 0));
        $this->post(route('login'), ['mobile' => $crcc->mobile, 'password' => 'Secret@123'])->assertRedirect(route('location.prompt'));
        $this->get(route('location.prompt'))->assertOk()->assertSee('Allow your location')->assertSee('Continue without location');
        $this->get(route('location.continue'))->assertRedirect(route('dashboard'));
        $this->post(route('logout'));

        // skipped: audited; outside the office hours: no prompt, and no position is kept
        $this->post(route('login'), ['mobile' => $crcc->mobile, 'password' => 'Secret@123'])->assertRedirect(route('location.prompt'));
        $this->post(route('location.skip'))->assertRedirect(route('dashboard'));
        $this->assertSame(1, AuditLog::where('action', 'location_skipped')->count());
        $this->post(route('logout'));
        $this->travelTo(today()->setTime(15, 0));
        $this->post(route('login'), ['mobile' => $crcc->mobile, 'password' => 'Secret@123'])->assertRedirect(route('dashboard'));
        $this->postJson(route('me.position'), ['lat' => 26.1, 'lng' => 91.7])->assertNoContent();
        $this->assertSame(0, UserPosition::count());
    }

    public function test_the_desk_shows_inspections_started_and_where_the_crcc_is(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster, ['name' => 'Arjun Saikia']);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $school = $this->schoolIn($this->cluster);
        $school->forceFill(['latitude' => 26.1445, 'longitude' => 91.7362])->save();
        DailySchoolList::create(['officer_id' => $crcc->id, 'list_date' => today()->toDateString(), 'school_id' => $school->id,
            'position' => 1, 'reason' => 'not_inspected', 'source' => 'auto', 'status' => 'pending']);
        $this->online($crcc);
        UserPosition::create(['user_id' => $crcc->id, 'lat' => 26.1458, 'lng' => 91.7362, 'accuracy' => 10, 'located_at' => now()]);

        $stamp = $this->actingAs($vsk)->getJson(route('vsk-calls.live'))->json('stamp');
        $this->startInspection($crcc, $school);
        \Illuminate\Support\Facades\Cache::flush();
        $this->actingAs($vsk);
        $this->assertNotSame($stamp, $this->getJson(route('vsk-calls.live'))->json('stamp'), 'a started inspection reloads the Desk');

        $this->get(route('vsk.desk'))->assertOk()->assertSee('Active now')->assertSee('At '.$school->name, false)
            ->assertSee('1 inspection in progress')->assertSee('id="vsk-today-schools" data-calls-live', false);
    }

    public function test_when_every_school_is_inspected_the_next_ones_are_added(): void
    {
        \App\Models\CalendarSetting::current()->update(['weekly_off' => []]);
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $this->actingAs($crcc)->get(route('today.index'))->assertOk();
        $rows = DailySchoolList::where('officer_id', $crcc->id)->where('list_date', today()->toDateString())->get();
        $this->assertNotEmpty($rows);
        foreach ($rows as $r) {
            $i = $this->startInspection($crcc, School::find($r->school_id));
            $i->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_no' => 'T/'.$i->id])->save();
            $r->update(['status' => 'visited', 'inspection_id' => $i->id]);
        }

        $this->get(route('today.index'))->assertOk()->assertSee("All of today's schools are inspected.", false);
        $added = DailySchoolList::where('officer_id', $crcc->id)->where('reason', 'repeat')->get();
        $this->assertNotEmpty($added);
        $this->assertEmpty($added->pluck('school_id')->intersect($rows->pluck('school_id')), 'never a school inspected today');
        $this->assertSame(1, AuditLog::where('action', 'daily_list_repeated')->count());
        $this->get(route('today.index'))->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'daily_list_repeated')->count(), 'only once while schools are pending');
    }

    public function test_rows_of_the_class_monitoring_form_still_show(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $insp = $this->startInspection($crcc, $this->schoolIn($this->cluster));
        $insp->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_no' => 'SI/M/'.$insp->id])->save();
        $v = InspectionVerification::create(['inspection_id' => $insp->id, 'user_id' => $vsk->id, 'status' => 'submitted', 'result' => 'verified',
            'correct_count' => 0, 'incorrect_count' => 0, 'unchecked_count' => 0, 'submitted_at' => now()]);
        $v->items()->create(['item_key' => 'cls:n-1', 'value' => json_encode(['class' => 'III', 'subject' => 'English', 'lesson' => 'Rhymes on the call',
            'calendar' => 'yes', 'tlm_used' => 'no', 'tlm' => [], 'tlm_other' => null, 'recommend' => null])]);

        $this->actingAs($vsk)->get(route('verifications.show', $v))->assertOk()->assertSee('Rhymes on the call');
        // the form is the item checks again
        $insp2 = $this->startInspection($crcc, School::where('cluster_id', $this->cluster->id)->where('id', '!=', $insp->school_id)->firstOrFail());
        $insp2->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_no' => 'SI/M2/'.$insp2->id])->save();
        $this->actingAs($vsk)->get(route('verifications.edit', $insp2))->assertOk()->assertSee('Not checked')->assertDontSee('data-vf-mon-add', false);
    }
}
