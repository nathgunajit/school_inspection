<?php

namespace Tests\Feature;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\DailySchoolList;
use App\Models\Inspection;
use App\Models\School;
use App\Models\User;
use App\Models\UserLoginLog;
use App\Models\UserPosition;
use App\Models\VideoCallSetting;
use App\Models\VskCall;
use App\Support\CallNearness;
use App\Support\CallTime;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 10-12-2026 (user requests for the VSK user): the CRCC's Today's Schools on the VSK side and in the video call popup
 * (inspection not mandatory), "Book call" → "Video call", only Reschedule once a call is scheduled, clear call times,
 * the Call room (call on one side, inspection / verification on the other), the near-the-school highlight (CRCC online
 * and within the radius set on Video Call Settings) and the Video Call Verification report.
 */
class VskCallRoomTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
    }

    private function online(User $u): void
    {
        UserLoginLog::create(['user_id' => $u->id, 'mobile' => $u->mobile, 'status' => 'success', 'session_id' => 'test-'.$u->id,
            'login_at' => now()->subHour(), 'last_seen_at' => now()]);
    }

    private function todayRow(User $crcc, int $schoolId, string $status = 'pending'): DailySchoolList
    {
        return DailySchoolList::create(['officer_id' => $crcc->id, 'list_date' => today()->toDateString(), 'school_id' => $schoolId,
            'position' => 1, 'reason' => 'not_inspected', 'source' => 'auto', 'status' => $status]);
    }

    private function makeCall(User $vsk, User $crcc, array $x = []): VskCall
    {
        return VskCall::create($x + ['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'scheduled_at' => now(),
            'room' => VskCall::newRoom(), 'platform' => 'jitsi', 'status' => VskCall::SCHEDULED, 'created_by' => $vsk->id]);
    }

    public function test_call_times_read_plainly(): void
    {
        $this->travelTo(today()->setTime(9, 0));
        $this->assertSame('Today · 3:30 PM', CallTime::label(today()->setTime(15, 30)));
        $this->assertSame('Tomorrow · 10:00 AM', CallTime::label(today()->addDay()->setTime(10, 0)));
        $this->assertSame('in 25 min', CallTime::relative(now()->addMinutes(25)));
        $this->assertSame('in 2 h 10 min', CallTime::relative(now()->addMinutes(130)));
        $this->assertSame('started 8 min ago', CallTime::relative(now()->subMinutes(8)));
        $this->assertSame('missed', CallTime::relative(now()->subMinutes(90)));
        $this->assertSame('', CallTime::relative(now()->addHour(), false));
    }

    public function test_the_crcc_shares_a_position_kept_only_until_sign_out(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $this->actingAs($crcc)->get(route('alerts.index'))->assertOk()->assertSee('name="share-position"', false);
        $this->post(route('me.position'), ['lat' => 26.1445, 'lng' => 91.7362, 'accuracy' => 12])->assertNoContent();
        $this->post(route('me.position'), ['lat' => 26.2, 'lng' => 91.8])->assertNoContent(); // overwritten, no history
        $this->assertSame(1, UserPosition::count());
        $this->assertEqualsWithDelta(26.2, UserPosition::firstOrFail()->lat, 0.0001);
        $this->post(route('me.position'), ['lat' => 120, 'lng' => 91.8])->assertSessionHasErrors('lat');

        // nobody else stores a position
        $block = $this->officer(UserLevel::Block, $this->cluster);
        $this->actingAs($block)->get(route('alerts.index'))->assertOk()->assertDontSee('name="share-position"', false);
        $this->post(route('me.position'), ['lat' => 26.1, 'lng' => 91.7])->assertNoContent();
        $this->assertSame(1, UserPosition::count());

        // sign-out deletes it
        $this->actingAs($crcc)->post(route('logout'))->assertRedirect();
        $this->assertSame(0, UserPosition::count());

        // the highlight switched off on Video Call Settings: nothing is kept (an old position goes too)
        $this->actingAs($crcc)->post(route('me.position'), ['lat' => 26.2, 'lng' => 91.8])->assertNoContent();
        VideoCallSetting::current()->fill(['near_highlight' => false])->save();
        \App\Support\RequestMemo::forget();
        $this->post(route('me.position'), ['lat' => 26.2, 'lng' => 91.8])->assertNoContent();
        $this->assertSame(0, UserPosition::count());
    }

    public function test_near_the_school_highlights_the_call_and_follows_the_setting(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster, ['name' => 'Arjun Saikia']);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $school = $this->schoolIn($this->cluster);
        $school->forceFill(['latitude' => 26.1445, 'longitude' => 91.7362])->save();
        $this->todayRow($crcc, $school->id);
        $this->online($crcc);
        // about 55 m north of the school
        UserPosition::create(['user_id' => $crcc->id, 'lat' => 26.1450, 'lng' => 91.7362, 'accuracy' => 10, 'located_at' => now()]);

        $near = CallNearness::for([$crcc->id]);
        $this->assertSame($school->name, $near[$crcc->id]['school']);
        $this->assertLessThanOrEqual(100, $near[$crcc->id]['m']);
        $desk = $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->assertSee('At school · ', false)->assertSee('btn-call-near', false)->getContent();
        $this->assertMatchesRegularExpression('#<b>1</b><span>At school</span>#', $desk); // 10-12-2026 (round 6): the At school tile

        // a smaller radius (set on Video Call Settings) or the highlight Off: not near
        $this->actingAs($this->admin())->put(route('admin.video-call-settings.update'), ['jitsi_base' => VideoCallSetting::DEFAULT_JITSI, 'default_platform' => 'jitsi',
            'max_height' => 240, 'near_highlight' => '1', 'near_radius_m' => 30])->assertSessionHasNoErrors();
        \App\Support\RequestMemo::forget();
        $this->assertSame([], CallNearness::for([$crcc->id]));
        $this->put(route('admin.video-call-settings.update'), ['jitsi_base' => VideoCallSetting::DEFAULT_JITSI, 'default_platform' => 'jitsi',
            'max_height' => 240, 'near_highlight' => '1', 'near_radius_m' => 5])->assertSessionHasErrors('near_radius_m');
        $this->put(route('admin.video-call-settings.update'), ['jitsi_base' => VideoCallSetting::DEFAULT_JITSI, 'default_platform' => 'jitsi',
            'max_height' => 240, 'near_highlight' => '0'])->assertSessionHasNoErrors();
        \App\Support\RequestMemo::forget();
        $this->assertNull(VideoCallSetting::current()->nearRadius());
        $this->assertSame(30, VideoCallSetting::current()->near_radius_m, 'the radius is kept while Off');
        $this->assertSame([], CallNearness::for([$crcc->id]));

        // back on: a stale position (or the CRCC offline) is never near
        VideoCallSetting::current()->fill(['near_highlight' => true, 'near_radius_m' => 100])->save();
        \App\Support\RequestMemo::forget();
        $this->assertNotSame([], CallNearness::for([$crcc->id]));
        UserPosition::query()->update(['located_at' => now()->subMinutes(UserPosition::FRESH_MINUTES + 1)]);
        $this->assertSame([], CallNearness::for([$crcc->id]));
    }

    /**
     * 10-12-2026 (user request "Today's Schools: Schedule / Reschedule, Call when scheduled, Active / Inactive within 200 m";
     * "Video Call: no 'For school inspection review' / 'School visit' line"; "Clusters: Total visit, Last visit, Video call, Verification").
     */
    public function test_desk_school_rows_active_call_and_the_compact_pages(): void
    {
        $this->assertSame(200, VideoCallSetting::NEAR_DEFAULT);
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster, ['name' => 'Arjun Saikia']);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        [$here, $there] = \App\Models\School::where('cluster_id', $this->cluster->id)->orderBy('id')->take(2)->get()->all();
        $here->forceFill(['name' => 'Here LP School'])->save();
        $there->forceFill(['name' => 'There LP School'])->save();
        $here->forceFill(['latitude' => 26.1445, 'longitude' => 91.7362])->save();
        $there->forceFill(['latitude' => 26.2445, 'longitude' => 91.7362])->save();
        $this->todayRow($crcc, $here->id);
        $this->todayRow($crcc, $there->id)->update(['position' => 2]);
        $this->online($crcc);
        UserPosition::create(['user_id' => $crcc->id, 'lat' => 26.1458, 'lng' => 91.7362, 'accuracy' => 10, 'located_at' => now()]); // ~145 m

        $this->assertSame($here->id, CallNearness::for([$crcc->id])[$crcc->id]['school_id'], 'within the 200 m default');
        $desk = $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($desk, '>Active<'));
        $this->assertSame(1, substr_count($desk, '>Inactive<'));
        $this->assertSame(2, substr_count($desk, 'Schedule a video call about'), 'nothing scheduled: Schedule on each school');

        // scheduled about one school: its time, Call and Reschedule; the other keeps Schedule
        $call = $this->makeCall($vsk, $crcc, ['school_id' => $there->id, 'scheduled_at' => now()->addHours(3), 'agenda' => VskCall::agendaForSchool($there->name)]);
        $desk = $this->get(route('vsk.desk'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($desk, 'Schedule a video call about'));
        $this->assertStringContainsString('vsk-ts-call', $desk);
        $this->assertStringContainsString('data-vsk-resched', $desk);
        // Call before the time: moves that call to now and opens it (no second call)
        $this->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'school' => $there->getRouteKey(), 'when' => 'now', 'platform' => 'jitsi'])
            ->assertRedirect(route('vsk-calls.join', $call));
        $this->assertSame(1, VskCall::count());
        $desk = $this->get(route('vsk.desk'))->assertOk()->getContent();
        $this->assertStringContainsString(e(route('vsk-calls.room', $call)), $desk);

        // Video Calls: the school is the title, the filled-in agenda is not printed; a typed one is
        $this->assertNull($call->fresh()->customAgenda());
        $this->get(route('vsk-calls.index'))->assertOk()->assertSee('call-card-school', false)->assertSee('There LP School')->assertDontSee('School visit: There');
        $call->update(['agenda' => 'Check the mid-day meal register']);
        $this->get(route('vsk-calls.index'))->assertOk()->assertSee('Check the mid-day meal register');

        // Clusters & CRCCs: one compact row with the five figures
        $call->update(['status' => VskCall::COMPLETED]);
        $this->get(route('vsk.clusters'))->assertOk()->assertSee('vsk-crow', false)
            ->assertSeeInOrder(['Total visits', 'Last visit', 'Video calls', 'Verified', 'Scheduled']);
    }

    public function test_today_schools_show_on_the_desk_and_a_call_needs_no_inspection(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster, ['name' => 'Arjun Saikia']);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $school = $this->schoolIn($this->cluster);
        $this->todayRow($crcc, $school->id);
        $markers = DB::table('daily_school_list_days')->count();

        // the Desk lists the CRCC's Today's Schools (read only: no list is made) and the popup offers them
        $desk = $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->assertSee("Today's Schools", false)
            ->assertSee('data-vsk-school', false)->assertSee('No school')->assertSee('Schedule call')
            ->assertDontSee('Book call')->assertDontSee('Book a video call')->getContent();
        $this->assertSame($markers, DB::table('daily_school_list_days')->count());
        $this->assertStringContainsString('data-school="'.$school->getRouteKey().'"', $desk);
        // 10-12-2026 (later, user request "Video call schedule: CRCC and school, remove inspection wise"): no inspection
        // picker; the school (optional): Today's Schools, then the other schools of the cluster (loaded by CRCC)
        $this->assertStringNotContainsString('data-vsk-insp ', $desk);
        $this->assertStringNotContainsString('name="inspection"', $desk);
        $this->assertStringContainsString('School <span class="opt">optional</span>', $desk);
        $this->assertStringContainsString('data-schools-url="'.route('vsk.crcc-schools', '__ID__').'"', $desk);
        $this->assertMatchesRegularExpression('/<optgroup label="Today\'s Schools" data-vsk-today-group>\s*<option value="'.preg_quote($school->getRouteKey(), '/').'"/', $desk);

        // the schools of the CRCC's cluster (JSON), today's flagged; a CRCC outside the VSK user's districts: 404
        $other = School::where('cluster_id', $this->cluster->id)->where('id', '!=', $school->id)->firstOrFail();
        $list = collect($this->getJson(route('vsk.crcc-schools', $crcc))->assertOk()->json());
        $this->assertTrue($list->firstWhere('key', $school->getRouteKey())['today']);
        $this->assertFalse($list->firstWhere('key', $other->getRouteKey())['today']);
        $this->assertNull($list->firstWhere('key', $this->schoolIn($this->otherCluster($this->cluster))->getRouteKey()));
        $farCrcc = $this->officer(UserLevel::Cluster, $this->otherCluster($this->cluster));
        $this->getJson(route('vsk.crcc-schools', $farCrcc))->assertNotFound();
        // a school of the cluster that is not on Today's Schools can be called about
        $this->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'later', 'platform' => 'jitsi', 'school' => $other->getRouteKey(),
            'scheduled_at' => now()->addHours(5)->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        VskCall::query()->delete();

        // a call about a school (no inspection), and a general call
        $this->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'later', 'platform' => 'jitsi', 'school' => $school->getRouteKey(),
            'scheduled_at' => now()->addHours(2)->format('Y-m-d\TH:i')])->assertSessionHasNoErrors()->assertRedirect();
        $call = VskCall::latest('id')->firstOrFail();
        $this->assertSame([$school->id, null, null], [$call->school_id, $call->inspection_id, $call->stage]);
        $this->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'later', 'platform' => 'jitsi',
            'scheduled_at' => now()->addHours(3)->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $this->assertSame('General call', VskCall::latest('id')->firstOrFail()->subjectLabel());

        // the same school again: refused (Reschedule instead); a school outside the CRCC's area: refused
        $this->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'later', 'platform' => 'jitsi', 'school' => $school->getRouteKey(),
            'scheduled_at' => now()->addHours(4)->format('Y-m-d\TH:i')])->assertSessionHasErrors('with');
        $far = $this->schoolIn($this->otherCluster($this->cluster));
        $this->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'later', 'platform' => 'jitsi', 'school' => $far->getRouteKey(),
            'scheduled_at' => now()->addHours(4)->format('Y-m-d\TH:i')])->assertSessionHasErrors('school');
        $this->assertSame(2, VskCall::count());

        // already scheduled: the school row shows Reschedule, not Video call
        $desk = $this->get(route('vsk.desk'))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-school="'.$school->getRouteKey().'"', $desk);
        $this->assertStringContainsString('btn-resched', $desk);
    }

    public function test_an_inspection_already_scheduled_shows_only_reschedule(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $insp = $this->startInspection($crcc, $this->schoolIn($this->cluster));
        $insp->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_no' => 'SI/R/'.$insp->id])->save();

        $this->actingAs($vsk)->get(route('inspections.show', $insp))->assertOk()->assertSee('data-bs-target="#rp-vsk-sched"', false);
        // both fields are optional and shown together; when both are sent, the inspection wins
        $other = $this->schoolIn($this->cluster)->replicate()->fill(['udise_code' => '18999999970', 'name' => 'Another School']);
        $other->save();
        $this->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'later', 'platform' => 'jitsi', 'inspection' => $insp->getRouteKey(),
            'school' => $other->getRouteKey(), 'scheduled_at' => now()->addHours(2)->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $call = VskCall::firstOrFail();
        $this->assertSame([$insp->id, $insp->school_id, 'after'], [$call->inspection_id, $call->school_id, $call->stage]);

        $report = $this->get(route('inspections.show', $insp))->assertOk()->assertDontSee('data-bs-target="#rp-vsk-sched"', false)
            ->assertSee('btn-resched', false)->assertSee('id="vsk-resched-modal"', false)->getContent();
        $this->assertStringContainsString(CallTime::label($call->scheduled_at), $report);
        $list = $this->get(route('vsk.desk'))->assertOk()->getContent();
        $row = substr($list, strpos($list, 'id="vsk-to-verify"'));
        $this->assertStringNotContainsString('data-inspection="'.$insp->getRouteKey().'"', $row);
        $this->assertStringContainsString('btn-resched', $row);
        // a second call about it is refused; "Video call now" moves the scheduled one to now instead of a second call
        $this->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'later', 'platform' => 'jitsi', 'inspection' => $insp->getRouteKey(),
            'scheduled_at' => now()->addHours(5)->format('Y-m-d\TH:i')])->assertSessionHasErrors('with');
        $this->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'now', 'platform' => 'jitsi', 'inspection' => $insp->getRouteKey()])
            ->assertRedirect(route('vsk-calls.join', $call));
        $this->assertSame(1, VskCall::count());
        $this->assertTrue($call->fresh()->scheduled_at->lte(now()));
    }

    public function test_the_call_room_puts_the_call_beside_the_inspection(): void
    {
        // 11-12-2026 (round 13): the default server (meet.element.io) allows framing; this test checks a server that refuses it
        \App\Models\VideoCallSetting::current()->fill(['jitsi_base' => 'https://meet.ffmuc.net', 'jitsi_embeddable' => false, 'jitsi_checked_at' => now()])->save();
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $draft = $this->startInspection($crcc, $this->schoolIn($this->cluster));
        $call = $this->makeCall($vsk, $crcc, ['inspection_id' => $draft->id, 'school_id' => $draft->school_id, 'stage' => 'during']);

        // during the inspection: the CRCC's form read only, verification after submission, the call in its own window
        $this->actingAs($vsk)->get(route('vsk-calls.room', $call))->assertOk()->assertSee('Being inspected now')
            ->assertSee('Verification after submission')->assertSee('vf-call-panel is-window', false)->assertSee('Reopen call')
            ->assertSee('data-room-refresh', false)->assertSee('data-call-side', false);
        // the Desk's Join goes to the room
        $this->get(route('vsk.desk'))->assertOk()->assertSee(route('vsk-calls.room', $call), false);
        // only the VSK user on the call
        $this->actingAs($crcc)->get(route('vsk-calls.room', $call))->assertForbidden();
        $this->actingAs($this->officer(UserLevel::Vsk, $this->cluster))->get(route('vsk-calls.room', $call))->assertForbidden();

        // submitted: the room opens the verify form with the call beside it
        $draft->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_no' => 'SI/C/'.$draft->id])->save();
        $this->actingAs($vsk)->get(route('vsk-calls.room', $call))
            ->assertRedirect(route('verifications.edit', ['inspection' => $draft, 'call' => $call->getRouteKey()]));

        // a general call: the CRCC's Today's Schools beside the call; a closed call goes back to the list
        $general = $this->makeCall($vsk, $crcc);
        $this->todayRow($crcc, $this->schoolIn($this->cluster)->id, 'visited');
        $this->get(route('vsk-calls.room', $general))->assertOk()->assertSee('General call')->assertSee("Today's Schools", false)->assertSee('Visited');
        $general->update(['status' => VskCall::CANCELLED]);
        $this->get(route('vsk-calls.room', $general))->assertRedirect(route('vsk-calls.index'));
    }

    public function test_video_call_verification_report_is_scoped_and_downloads(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster, ['name' => 'Arjun Saikia']);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $otherVsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $insp = $this->startInspection($crcc, $this->schoolIn($this->cluster));
        $insp->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_no' => 'SI/V/'.$insp->id])->save();
        $mine = $this->makeCall($vsk, $crcc, ['inspection_id' => $insp->id, 'school_id' => $insp->school_id, 'stage' => 'after',
            'status' => VskCall::COMPLETED, 'outcome' => 'Toilet repair agreed', 'completed_at' => now()]);
        $this->makeCall($otherVsk, $crcc, ['status' => VskCall::CANCELLED, 'outcome' => 'Not mine']);
        $v = \App\Models\InspectionVerification::create(['inspection_id' => $insp->id, 'user_id' => $vsk->id, 'status' => 'submitted',
            'result' => 'verified_with_corrections', 'correct_count' => 8, 'incorrect_count' => 2, 'unchecked_count' => 1, 'vsk_call_id' => $mine->id, 'submitted_at' => now()]);
        $v->items()->create(['item_key' => 'VER_14', 'value' => 'needs_improvement']);

        // a VSK user: their own calls only, with the verification (10-12-2026: a VSK user has "My calls"
        // with the Call about / Verification filters; the State Admin has no list)
        $this->actingAs($vsk)->get(route('reports.vsk-calls'))->assertOk()->assertViewHas('kpi', fn ($k) => $k['calls'] === 1)->assertViewHas('kpi', fn ($k) => $k['verified'] === 1)
            ->assertSee('With corrections 1')->assertSee('My calls')->assertSee('Toilet repair agreed')->assertSee('name="result"', false)->assertSee('name="stage"', false);
        $this->get(route('reports.vsk-calls', ['result' => 'not_verified']))->assertOk()->assertViewHas('kpi', fn ($k) => $k['calls'] === 0);
        $this->get(route('reports.vsk-calls.export'))->assertOk()->assertDownload();
        $this->get(route('reports.vsk-calls.export-pdf'))->assertOk()->assertHeader('content-disposition');
        $this->assertSame(2, \App\Models\AuditLog::where('action', 'vsk_call_report_exported')->count());

        // the State Admin sees every call; a CRCC only their own
        $this->actingAs($this->admin())->get(route('reports.vsk-calls'))->assertOk()->assertViewHas('kpi', fn ($k) => $k['calls'] === 2);
        $this->actingAs($this->officer(UserLevel::Cluster, $this->otherCluster($this->cluster)))->get(route('reports.vsk-calls'))->assertViewHas('kpi', fn ($k) => $k['calls'] === 0);
    }

    /** 10-12-2026 (user request "State Admin: VSK user wise call report, latest call list, daily / weekly / monthly / yearly"). */
    public function test_call_report_periods_and_vsk_user_wise(): void
    {
        $this->travelTo(now()->startOfYear()->addMonths(5)->setDay(18)->setTime(11, 0)); // 18 June: this month, this year and last year differ
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster, ['name' => 'Bhaskar Medhi']);
        $other = $this->officer(UserLevel::Vsk, $this->cluster, ['name' => 'Other Vsk']);
        $this->makeCall($vsk, $crcc, ['scheduled_at' => now()->setTime(10, 0), 'status' => VskCall::COMPLETED, 'outcome' => 'Call today']);
        $this->makeCall($vsk, $crcc, ['scheduled_at' => now()->subMonths(2), 'status' => VskCall::COMPLETED, 'outcome' => 'Call this year']);
        $this->makeCall($other, $crcc, ['scheduled_at' => now()->subDays(40), 'status' => VskCall::CANCELLED, 'outcome' => 'Other call']);
        $this->makeCall($vsk, $crcc, ['scheduled_at' => now()->subYear(), 'outcome' => 'Call last year']);

        $admin = $this->admin();
        // Daily / Yearly limit the calls; the default is this month
        $this->actingAs($admin)->get(route('reports.vsk-calls', ['period' => 'today']))->assertOk()->assertViewHas('kpi', fn ($k) => $k['calls'] === 1)
            ->assertSee('id="vcr-periods"', false)->assertDontSee('Latest calls')->assertDontSee('id="vf_from"', false);
        $this->get(route('reports.vsk-calls', ['period' => 'year']))->assertOk()->assertViewHas('kpi', fn ($k) => $k['calls'] === 3);
        $this->get(route('reports.vsk-calls'))->assertOk()->assertViewHas('kpi', fn ($k) => $k['calls'] === 1);
        $this->get(route('reports.vsk-calls', ['from' => now()->subYear()->subDay()->toDateString(), 'to' => now()->toDateString()]))->assertOk()
            ->assertViewHas('kpi', fn ($k) => $k['calls'] === 4)->assertSee('id="vf_from"', false);

        // VSK user-wise: one row per VSK user (calls, completed, cancelled), the latest caller first; the VSK filter
        $html = $this->get(route('reports.vsk-calls', ['period' => 'year']))->assertOk()->assertSee('VSK user-wise')->getContent();
        $this->assertLessThan(strpos($html, 'Other Vsk</a>'), strpos($html, 'Bhaskar Medhi</a>'));
        $this->get(route('reports.vsk-calls', ['period' => 'year', 'vsk' => $other->id]))->assertOk()->assertViewHas('kpi', fn ($k) => $k['calls'] === 1);

        // a VSK user: no user-wise card, and vsk= cannot show another user's calls
        $this->actingAs($vsk)->get(route('reports.vsk-calls', ['period' => 'year', 'vsk' => $other->id]))->assertOk()
            ->assertDontSee('VSK user-wise')->assertViewHas('kpi', fn ($k) => $k['calls'] === 0);
        $this->get(route('reports.vsk-calls.export', ['period' => 'today']))->assertOk()->assertDownload();
    }

    /** 10-12-2026 (user request "Cluster user: today's scheduled call list on the dashboard"). */
    public function test_the_crcc_dashboard_lists_today_s_video_calls(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster, ['name' => 'Bhaskar Medhi']);
        $this->actingAs($crcc)->get(route('dashboard'))->assertOk()->assertSee("Today's video calls</h3>", false)->assertSee('<span class="dash-count">0</span>', false)->assertSee('No video calls scheduled for today.');

        $school = $this->schoolIn($this->cluster);
        $live = $this->makeCall($vsk, $crcc, ['school_id' => $school->id, 'scheduled_at' => now()->subMinutes(2)]);
        $this->makeCall($vsk, $crcc, ['scheduled_at' => now()->addHours(3)->min(now()->endOfDay())]);
        $this->makeCall($vsk, $crcc, ['scheduled_at' => now()->addDay()]); // tomorrow: not listed
        $this->makeCall($vsk, $crcc, ['scheduled_at' => now(), 'status' => VskCall::CANCELLED]); // cancelled: not listed

        $this->get(route('dashboard'))->assertOk()->assertSee("Today's video calls</h3>", false)->assertSee('<span class="dash-count">2</span>', false)->assertSee('With Bhaskar Medhi (VSK)')
            ->assertSee(e($school->name), false)->assertSee('General call')->assertSee(route('vsk-calls.join', $live), false);
        // other officers do not get the panel
        $this->actingAs($this->officer(UserLevel::Block, $this->cluster))->get(route('dashboard'))->assertOk()->assertDontSee("Today's video calls", false);
    }
}
