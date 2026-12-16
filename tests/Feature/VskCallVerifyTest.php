<?php

namespace Tests\Feature;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Http\Controllers\Auth\LoginController;
use App\Models\AuditLog;
use App\Models\Cluster;
use App\Models\Inspection;
use App\Models\InspectionVerification;
use App\Models\User;
use App\Models\UserLoginLog;
use App\Models\VideoCallSetting;
use App\Models\VskCall;
use App\Verification\VerificationDefinition as VD;
use App\Services\GoogleMeetService;
use App\Services\Otp\OtpSender;
use App\Support\UserPresence;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * 09-12-2026 (user request): VSK Desk / Video Calls list online CRCCs and completed inspections first; Google Meet links
 * made automatically and sent (bell, SMS, WhatsApp); verify during the call (call bar, autosave, Finish call); the
 * satisfactory question; the login page's cached demo list.
 */
class VskCallVerifyTest extends TestCase
{
    /** @var array<int, array{0: string, 1: string}> */
    private array $sms = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['inspection.verify_questions_only' => false]); // 10-12-2026 (round 6): the older item checks
        $this->app->instance(OtpSender::class, new class($this->sms) implements OtpSender
        {
            public function __construct(private array &$box) {}

            public function send(string $mobile, string $message): void { $this->box[] = [$mobile, $message]; }
        });
    }

    private function crccInspection(User $crcc, Cluster $cluster, string $date): Inspection
    {
        $i = $this->startInspection($crcc, $this->schoolIn($cluster));
        $i->answers()->updateOrCreate(['question_code' => 'CND_01'], ['step' => 1, 'value' => 'pucca']);
        $i->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_no' => 'SI/T/'.$i->id, 'inspection_date' => $date])->save();

        return $i->fresh();
    }

    private function online(User $u, ?string $seen = null, ?string $out = null): void
    {
        UserLoginLog::create(['user_id' => $u->id, 'mobile' => $u->mobile, 'status' => 'success', 'session_id' => 'test-'.$u->id,
            'login_at' => now()->subHour(), 'last_seen_at' => $seen ?? now(), 'logout_at' => $out]);
    }

    private function connectGoogle(): void
    {
        VideoCallSetting::current()->fill(['google_client_id' => '123-abc.apps.googleusercontent.com', 'google_client_secret' => 'shh',
            'google_refresh_token' => 'refresh-1', 'google_account' => 'vsk@ssa.example', 'google_connected_at' => now()])->save();
    }

    public function test_presence_counts_only_recent_signed_in_users(): void
    {
        $a = $this->officer(UserLevel::Cluster);
        $b = $this->officer(UserLevel::Cluster, Cluster::orderBy('id')->skip(1)->first());
        $c = $this->officer(UserLevel::Block);
        $this->online($a);
        $this->online($b, now()->subMinutes(UserPresence::ONLINE_MINUTES + 1)->toDateTimeString());
        $this->online($c, null, now()->toDateTimeString());

        $this->assertSame([$a->id => true], UserPresence::onlineIds([$a->id, $b->id, $c->id]));
        $this->assertSame([], UserPresence::onlineIds([]));
    }

    public function test_desk_and_calls_put_online_crccs_with_completed_inspections_first(): void
    {
        [$c1, $c2] = Cluster::where('block_id', Cluster::orderBy('id')->first()->block_id)->with('block.district')->orderBy('id')->take(2)->get()->all();
        $offline = $this->officer(UserLevel::Cluster, $c1);
        $on = $this->officer(UserLevel::Cluster, $c2);
        $old = $this->crccInspection($on, $c2, now()->subDays(5)->toDateString());
        $new = $this->crccInspection($offline, $c1, now()->toDateString());
        $vsk = $this->officer(UserLevel::Vsk, $c1);
        $this->online($on);

        // 10-12-2026 (round 6, user requests "no need to verify the inspection", "To verify removed from the dashboard"): the
        // KPI ribbon (CRCCs, Logged in, At school, Calls today, Verified), the CRCC queue, Today's calls and the Activity feed
        $html = $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->assertSee('VSK Desk')->assertDontSee('Pending verification')
            ->assertDontSee('Verify next')->assertDontSee('id="vsk-to-verify"', false)->getContent();
        foreach (['<span>CRCCs</span>', '<span>Logged in</span>', '<span>Near now</span>', '<span>Calls today</span>', 'Active CRCCs', "Today's Schools", 'New Video Call', 'data-ts-filter="nearnow"'] /* round 15: Near now is a tab */ as $part) {
            $this->assertStringContainsString($part, $html);
        }
        $this->assertStringContainsString('id="vsk-schedule-modal"', $html); // 09-12-2026 (later): booking in a popup
        $this->assertMatchesRegularExpression('/name="with"[^>]*required[^>]*>\s*<option value="">Choose the CRCC/', $html);
        $this->assertStringContainsString('<option value="'.$on->getRouteKey().'">● '.e($on->name), $html); // online first, marked
        foreach (['id="vsk-today"', 'No calls today', 'id="vsk-recent"', 'No activity yet.'] as $part) {
            $this->assertStringContainsString($part, $html);
        }
        foreach (['class="vsk-tile', 'id="vsk-form"', route('verifications.edit', $old), route('verifications.edit', $new)] as $part) {
            $this->assertStringNotContainsString($part, $html);
        }
        // Clusters & CRCCs: the online CRCC's cluster first; the directory parts
        $dir = $this->get(route('vsk.clusters'))->assertOk()->assertSee('Registered CRCCs')->assertDontSee('to verify')->assertSee('vsk-block-toggle', false)->assertSee('id="vsk-form"', false)->getContent();
        $this->assertLessThan(strpos($dir, e(route('vsk.inspections-popup', ['cluster' => $c1->id]))), strpos($dir, e(route('vsk.inspections-popup', ['cluster' => $c2->id]))));
        // 09-12-2026 (later, user request "schedule from a popup"): one booking form for the page, not one per tile
        $this->assertStringContainsString('id="vsk-schedule-modal"', $dir);
        $this->assertSame(1, substr_count($dir, 'action="'.route('vsk-calls.store').'" class="vsk-schedule"'));
        $this->assertStringContainsString('data-vsk-schedule data-crcc="'.$on->getRouteKey().'"', $dir);

        // Video Calls: the call with the online CRCC (to verify) first, though it is later
        $later = VskCall::create(['vsk_user_id' => $vsk->id, 'crcc_user_id' => $on->id, 'inspection_id' => $old->id, 'scheduled_at' => now()->addDays(2),
            'room' => VskCall::newRoom(), 'platform' => 'jitsi', 'status' => VskCall::SCHEDULED, 'created_by' => $vsk->id]);
        $sooner = VskCall::create(['vsk_user_id' => $vsk->id, 'crcc_user_id' => $offline->id, 'scheduled_at' => now()->addDay(),
            'room' => VskCall::newRoom(), 'platform' => 'jitsi', 'status' => VskCall::SCHEDULED, 'created_by' => $vsk->id]);
        $html = $this->get(route('vsk-calls.index'))->assertOk()->assertDontSee('call-chip is-verify', false)->assertSee('Online') // 10-12-2026: short chip
            ->assertSee('wa.me/91'.$on->mobile, false)->getContent();
        $this->assertLessThan(strpos($html, 'call-'.$sooner->id), strpos($html, 'call-'.$later->id));
    }

    public function test_meet_link_is_made_automatically_and_sent(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $vsk = $this->officer(UserLevel::Vsk, $cluster);
        $this->connectGoogle();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'at-1', 'expires_in' => 3600]),
            'meet.googleapis.com/v2/spaces' => Http::response(['name' => 'spaces/xyz', 'meetingUri' => 'https://meet.google.com/abc-defg-hij']),
        ]);

        $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->assertSee('bi-google', false); // Video call now is one tap
        $this->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'later', 'platform' => 'meet',
            'scheduled_at' => now()->addDay()->format('Y-m-d H:i')])->assertSessionHasNoErrors();

        $call = VskCall::firstOrFail();
        $this->assertSame(['https://meet.google.com/abc-defg-hij', 'spaces/xyz'], [$call->meet_url, $call->google_space]);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'meet.googleapis.com') && $r['config']['accessType'] === 'OPEN' && $r->hasHeader('Authorization', 'Bearer at-1'));
        // sent: SMS and the bell alert carry the link
        $this->assertSame($crcc->mobile, $this->sms[0][0]);
        $this->assertStringContainsString('https://meet.google.com/abc-defg-hij', $this->sms[0][1]);
        // 16-12-2026 (round 56): the bell / pop-up text no longer prints the link (the SMS above has it)
        $this->assertStringNotContainsString('meet.google.com', (string) $crcc->notifications()->first()->data['body']);
        // the secrets are stored encrypted
        $row = DB::table('video_call_settings')->first();
        $this->assertNotSame('refresh-1', $row->google_refresh_token);
        $this->assertSame('refresh-1', VideoCallSetting::query()->first()->google_refresh_token);
    }

    public function test_a_google_failure_saves_nothing_and_paste_still_works(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $vsk = $this->officer(UserLevel::Vsk, $cluster);

        // not connected: the link must be pasted
        $this->actingAs($vsk)->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'now', 'platform' => 'meet'])
            ->assertSessionHasErrors('meet_url');

        $this->connectGoogle();
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);
        $this->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'now', 'platform' => 'meet'])
            ->assertSessionHasErrors('meet_url');
        $this->assertSame(0, VskCall::count());

        $this->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'now', 'platform' => 'meet', 'meet_url' => 'https://meet.google.com/aaa-bbbb-ccc'])
            ->assertSessionHasNoErrors();
        $this->assertNull(VskCall::firstOrFail()->google_space);
    }

    public function test_the_state_admin_connects_a_google_account(): void
    {
        $this->actingAs($this->officer(UserLevel::District))->post(route('admin.video-call-settings.google'))->assertForbidden();

        $admin = $this->admin();
        $this->actingAs($admin)->put(route('admin.video-call-settings.google.client'), ['google_client_id' => 'bad', 'google_client_secret' => 'x'])
            ->assertSessionHasErrors('google_client_id');
        $this->put(route('admin.video-call-settings.google.client'), ['google_client_id' => '123-abc.apps.googleusercontent.com', 'google_client_secret' => 'shh'])
            ->assertSessionHasNoErrors();
        $this->get(route('admin.video-call-settings'))->assertOk()->assertSee('Connect Google account')
            ->assertSee(route('admin.video-call-settings.google.callback'));

        $go = $this->post(route('admin.video-call-settings.google'));
        $this->assertStringStartsWith(GoogleMeetService::AUTH_URL, $go->headers->get('Location'));
        $state = session('google_meet_state');

        // a wrong state is refused
        $this->get(route('admin.video-call-settings.google.callback', ['state' => 'nope', 'code' => 'c']))->assertSessionHas('error');
        $this->assertFalse(app(GoogleMeetService::class)->connected());

        $this->post(route('admin.video-call-settings.google'));
        $state = session('google_meet_state');
        $payload = rtrim(strtr(base64_encode(json_encode(['email' => 'vsk@ssa.example'])), '+/', '-_'), '=');
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['refresh_token' => 'r-9', 'access_token' => 'a', 'expires_in' => 3600, 'id_token' => 'h.'.$payload.'.s'])]);
        $this->get(route('admin.video-call-settings.google.callback', ['state' => $state, 'code' => 'c']))->assertSessionHas('success');
        $s = VideoCallSetting::query()->first();
        $this->assertSame(['r-9', 'vsk@ssa.example'], [$s->google_refresh_token, $s->google_account]);
        $this->assertTrue(AuditLog::where('action', 'google_meet_connected')->exists());

        Http::fake(['oauth2.googleapis.com/revoke' => Http::response([])]);
        $this->delete(route('admin.video-call-settings.google.disconnect'))->assertSessionHas('success');
        $this->assertNull(VideoCallSetting::query()->first()->google_refresh_token);
    }

    public function test_verify_during_the_call_autosave_remarks_and_finish(): void
    {
        // 11-12-2026 (round 13): the default server (meet.element.io) allows framing; this test checks a server that refuses it
        \App\Models\VideoCallSetting::current()->fill(['jitsi_base' => 'https://meet.ffmuc.net', 'jitsi_embeddable' => false, 'jitsi_checked_at' => now()])->save();
        $cluster = Cluster::orderBy('id')->first();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $insp = $this->crccInspection($crcc, $cluster, now()->toDateString());
        $vsk = $this->officer(UserLevel::Vsk, $cluster);
        $call = VskCall::create(['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'inspection_id' => $insp->id, 'scheduled_at' => now(),
            'room' => VskCall::newRoom(), 'platform' => 'jitsi', 'status' => VskCall::SCHEDULED, 'created_by' => $vsk->id]);

        // the Desk offers Join & verify (side window)
        $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->assertSee('Video Call</span></a>' /* round 25: <x-call-btn> */, false) /* 11-12-2026 (round 19): Join & verify → Video Call */->assertSee('data-call-side', false);
        // call mode: the call bar and autosave
        $this->get(route('verifications.edit', ['inspection' => $insp, 'call' => $call->getRouteKey()]))->assertOk()
            ->assertSee('Finish call')->assertSee('Rejoin call')->assertSee('data-autosave', false)->assertSee(VD::extra()['VER_14']['label']);
        $this->get(route('verifications.edit', $insp))->assertOk()->assertDontSee('Finish call');

        // autosave answers JSON; a remark on a Correct item is kept
        $this->putJson(route('verifications.save', $insp), ['action' => 'save', 'call' => $call->getRouteKey(),
            'item' => ['CND_01' => ['status' => 'correct', 'remark' => 'Seen on camera']]])->assertOk()->assertJsonStructure(['saved_at', 'checked']);
        $v = InspectionVerification::firstOrFail();
        $this->assertSame(['Seen on camera', $call->id], [$v->items->firstWhere('item_key', 'CND_01')->remark, $v->vsk_call_id]);

        // VER_14 (satisfactory) is needed to submit
        $items = collect(VD::itemKeys(VD::sections($insp->load(['answers', 'absentTeachers', 'classroomObservations.tlmItems', 'evidence.category']))))
            ->mapWithKeys(fn ($k) => [$k => ['status' => 'correct']])->all();
        $extra = ['VER_01' => 'yes', 'VER_02' => 'yes', 'VER_03' => 'no', 'VER_07' => 'yes', 'VER_08' => 'yes', 'VER_09' => 'yes', 'VER_10' => 'yes'];
        $this->put(route('verifications.save', $insp), ['action' => 'submit', 'item' => $items, 'extra' => $extra, 'result' => 'verified'])
            ->assertSessionHasErrors('extra.VER_14');
        $this->put(route('verifications.save', $insp), ['action' => 'submit', 'item' => $items, 'extra' => $extra + ['VER_15' => 'no', 'VER_20' => 'yes', 'VER_21' => 'yes', 'VER_22' => 'yes', 'VER_23' => 'yes', 'VER_14' => 'satisfactory'], 'result' => 'verified'])
            ->assertSessionHasNoErrors();
        $this->get(route('verifications.show', $v))->assertOk()->assertSee('Satisfactory');

        // Finish call: completed with the outcome
        $this->patch(route('vsk-calls.update', $call), ['action' => 'complete', 'outcome' => 'Verified on the call.'])->assertSessionHas('success');
        $this->assertSame(VskCall::COMPLETED, $call->fresh()->status);
    }

    public function test_jitsi_is_the_default_platform_again(): void
    {
        $this->assertSame('jitsi', VideoCallSetting::current()->default_platform); // no row yet
        VideoCallSetting::current()->fill(['default_platform' => 'meet'])->save();
        $this->assertSame('meet', VideoCallSetting::query()->first()->default_platform);

        (require database_path('migrations/2026_12_09_000008_default_video_calls_to_jitsi.php'))->up();
        \App\Support\RequestMemo::forget('video-call-setting');
        $this->assertSame('jitsi', VideoCallSetting::current()->default_platform);
        $this->actingAs($this->admin())->get(route('admin.video-call-settings'))->assertOk()->assertSee('(default)');
    }

    public function test_login_page_demo_list_is_cached(): void
    {
        $this->officer(UserLevel::Cluster, null, ['mobile' => '9000000031', 'name' => 'Arjun Demo']);
        config(['inspection.demo_logins' => true]);

        $this->get(route('login'))->assertOk()->assertSee('Arjun Demo');
        $this->assertTrue(Cache::has(LoginController::DEMO_CACHE_KEY));
        DB::enableQueryLog();
        $this->get(route('login'))->assertOk()->assertSee('Arjun Demo');
        $this->assertFalse(collect(DB::getQueryLog())->contains(fn ($q) => str_contains($q['query'], 'from "users"')));

        // a saved user refreshes the list
        User::where('mobile', '9000000031')->first()->update(['name' => 'Arjun Renamed']);
        $this->get(route('login'))->assertOk()->assertSee('Arjun Renamed');
    }

    /**
     * 09-12-2026 (later, user request "CRCC video call for inspection-wise verification: the school's inspection first,
     * during inspection or after inspection, CRCC-wise"; "Clusters & CRCCs: Inspections opens a popup list").
     */
    public function test_calls_are_booked_by_inspection_during_or_after_and_the_inspections_popup(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $vsk = $this->officer(UserLevel::Vsk, $cluster);
        $done = $this->crccInspection($crcc, $cluster, now()->subDay()->toDateString());
        $draft = $this->startInspection($crcc, $this->schoolIn($cluster)); // today, being inspected

        $html = $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->getContent();
        // 10-12-2026 (later, user request "CRCC and school, remove inspection wise"): the popups no longer pick an inspection;
        // a call about an inspection is still booked from its report (and by the server, below)
        $this->assertStringNotContainsString('data-vsk-insp ', $html);
        $this->assertStringNotContainsString('data-stage="during"', $html);
        $this->get(route('vsk.clusters'))->assertOk()->assertSee('data-vsk-book', false)->assertDontSee('data-stage="after"', false);

        $book = fn (Inspection $i, array $more = []) => $this->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'inspection' => $i->getRouteKey(),
            'when' => 'later', 'scheduled_at' => now()->addHour()->format('Y-m-d\TH:i'), 'platform' => 'jitsi'] + $more);
        // During on the open draft, After on the submitted one; the stage is taken from the inspection when not given
        $book($draft, ['stage' => 'during'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['during', $draft->id], [VskCall::latest('id')->first()->stage, VskCall::latest('id')->first()->inspection_id]);
        $book($done)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('after', VskCall::latest('id')->first()->stage);
        $this->assertSame('after', AuditLog::where('action', 'vsk_call_scheduled')->latest('id')->first()->meta['stage'] ?? null);
        // a stage that does not fit is refused
        $count = VskCall::count();
        $book($done, ['stage' => 'during'])->assertSessionHasErrors('inspection');
        $book($draft, ['stage' => 'after'])->assertSessionHasErrors('inspection');
        $this->assertSame($count, VskCall::count());
        $this->get(route('vsk-calls.index'))->assertOk()->assertSee('During inspection')->assertSee('After inspection');

        // the Inspections popup: the area's CRCC inspections; an area outside the VSK user's districts: 404; others: 403
        $this->get(route('vsk.inspections-popup', ['cluster' => $cluster->id]))->assertOk()
            ->assertSee(e($done->school->name), false)->assertSee('To verify')->assertSee('In progress')->assertSee(route('verifications.edit', $done), false);
        $this->get(route('vsk.inspections-popup', ['block' => $cluster->block_id]))->assertOk()->assertSee(e($done->school->name), false);
        $this->get(route('vsk.inspections-popup', ['cluster' => 999999]))->assertNotFound();
        $this->get(route('vsk.inspections-popup'))->assertNotFound();
        $this->actingAs($crcc)->get(route('vsk.inspections-popup', ['cluster' => $cluster->id]))->assertForbidden();
    }

    /** 09-12-2026 (user request "schedule should reschedule also, by the CRCC and the VSK"). */
    public function test_either_side_reschedules_a_call(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $cluster = Cluster::orderBy('id')->first();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $vsk = $this->officer(UserLevel::Vsk, $cluster);
        $other = $this->officer(UserLevel::Cluster, Cluster::orderBy('id')->skip(1)->first());
        $call = VskCall::create(['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'scheduled_at' => now()->addHours(2)->startOfMinute(),
            'room' => VskCall::newRoom(), 'platform' => 'jitsi', 'status' => VskCall::SCHEDULED, 'created_by' => $vsk->id, 'reminded_at' => now()]);

        // the Video Calls page and the Desk offer Reschedule (one popup)
        $this->actingAs($crcc)->get(route('vsk-calls.index'))->assertOk()->assertSee('data-vsk-resched', false)->assertSee('id="vsk-resched-modal"', false);

        // the VSK moves it: new time, the reminder again, audited, the CRCC alerted (bell + SMS)
        $to = now()->addDay()->setTime(11, 30);
        $this->actingAs($vsk)->patch(route('vsk-calls.update', $call), ['action' => 'reschedule', 'scheduled_at' => $to->format('Y-m-d\TH:i'), 'reason' => 'Assembly'])
            ->assertSessionHas('success');
        $call->refresh();
        $this->assertSame([$to->format('Y-m-d H:i'), null], [$call->scheduled_at->format('Y-m-d H:i'), $call->reminded_at]);
        $log = AuditLog::where('action', 'vsk_call_rescheduled')->latest('id')->firstOrFail();
        $this->assertSame('Assembly', $log->meta['reason'] ?? null);
        \Illuminate\Support\Facades\Notification::assertSentTo($crcc, \App\Notifications\VideoCallUpdated::class, fn ($n) => $n->action === 'rescheduled' && $n->to === $to->format(\App\Http\Controllers\VskCallController::WHEN)); // round 56: 12-hour
        $this->assertSame($crcc->mobile, end($this->sms)[0]);

        // the CRCC moves it too; the VSK is alerted
        $this->actingAs($crcc)->patch(route('vsk-calls.update', $call), ['action' => 'reschedule', 'scheduled_at' => $to->copy()->addHour()->format('Y-m-d\TH:i')])
            ->assertSessionHas('success');
        \Illuminate\Support\Facades\Notification::assertSentTo($vsk, \App\Notifications\VideoCallUpdated::class, fn ($n) => $n->action === 'rescheduled');
        // refused: a past time, the same time, a stranger, a closed call
        $this->patch(route('vsk-calls.update', $call), ['action' => 'reschedule', 'scheduled_at' => now()->subDay()->format('Y-m-d\TH:i')])->assertSessionHasErrors('scheduled_at');
        $this->patch(route('vsk-calls.update', $call), ['action' => 'reschedule', 'scheduled_at' => $call->fresh()->scheduled_at->format('Y-m-d\TH:i')])->assertSessionHasErrors('scheduled_at');
        $this->actingAs($other)->patch(route('vsk-calls.update', $call), ['action' => 'reschedule', 'scheduled_at' => $to->format('Y-m-d\TH:i')])->assertForbidden();
        $call->update(['status' => VskCall::CANCELLED]);
        $this->actingAs($vsk)->patch(route('vsk-calls.update', $call), ['action' => 'reschedule', 'scheduled_at' => $to->format('Y-m-d\TH:i')])->assertStatus(422);

        // a call during the inspection stays on the inspection day
        $draft = $this->startInspection($crcc, $this->schoolIn($cluster));
        $during = VskCall::create(['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'inspection_id' => $draft->id, 'stage' => 'during',
            'scheduled_at' => now()->addMinutes(30), 'room' => VskCall::newRoom(), 'platform' => 'jitsi', 'status' => VskCall::SCHEDULED, 'created_by' => $vsk->id]);
        $this->patch(route('vsk-calls.update', $during), ['action' => 'reschedule', 'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i')])->assertSessionHasErrors('scheduled_at');
        $this->assertSame(2, AuditLog::where('action', 'vsk_call_rescheduled')->count());
    }

    /** 09-12-2026 (user request "verified on the video call automatically selected; the video frame within the page"). */
    public function test_the_call_is_linked_automatically_and_embedded_when_the_server_allows(): void
    {
        // 11-12-2026 (round 13): the default server (meet.element.io) allows framing; this test checks a server that refuses it
        \App\Models\VideoCallSetting::current()->fill(['jitsi_base' => 'https://meet.ffmuc.net', 'jitsi_embeddable' => false, 'jitsi_checked_at' => now()])->save();
        $cluster = Cluster::orderBy('id')->first();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $insp = $this->crccInspection($crcc, $cluster, now()->toDateString());
        $vsk = $this->officer(UserLevel::Vsk, $cluster);
        $vsk2 = $this->officer(UserLevel::Vsk, $cluster);
        $call = VskCall::create(['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'inspection_id' => $insp->id, 'stage' => 'after', 'scheduled_at' => now(),
            'room' => VskCall::newRoom(), 'platform' => 'jitsi', 'status' => VskCall::SCHEDULED, 'created_by' => $vsk->id]);
        $foreign = VskCall::create(['vsk_user_id' => $vsk2->id, 'crcc_user_id' => $crcc->id, 'scheduled_at' => now(),
            'room' => VskCall::newRoom(), 'platform' => 'jitsi', 'status' => VskCall::SCHEDULED, 'created_by' => $vsk2->id]);

        // no dropdown: the live call about this inspection is chosen (even opened without ?call=)
        $html = $this->actingAs($vsk)->get(route('verifications.edit', $insp))->assertOk()->assertSee('Linked call:')->getContent(); // 10-12-2026 (round 10): the call actions + a linked-call line
        $this->assertStringNotContainsString('<select id="vf-call"', $html);
        $this->assertStringContainsString('name="call" value="'.$call->getRouteKey().'"', $html);
        // the server decides: no key, or another VSK user's call, still links this VSK user's call
        $this->putJson(route('verifications.save', $insp), ['action' => 'save', 'call' => $foreign->getRouteKey()])->assertOk();
        $this->assertSame($call->id, InspectionVerification::firstOrFail()->vsk_call_id);

        // the default server refuses framing: the call runs in its own window; since 10-12-2026 its pane still holds the
        // other side of the split (Reopen call), no iframe
        $this->assertFalse($call->canEmbed());
        $this->get(route('verifications.edit', ['inspection' => $insp, 'call' => $call->getRouteKey()]))->assertOk()
            ->assertSee('vf-call-panel is-window', false)->assertSee('Reopen call')->assertSee('data-call-side', false)->assertDontSee('vf-call-frame', false);
        // a server that allows it: the call shows next to the form (iframe through the audited join), no side window from the Desk
        VideoCallSetting::current()->fill(['jitsi_embeddable' => true, 'jitsi_checked_at' => now()])->save();
        \App\Support\RequestMemo::forget();
        $this->get(route('verifications.edit', ['inspection' => $insp, 'call' => $call->getRouteKey()]))->assertOk()
            ->assertSee('data-vf-call-panel', false)->assertSee('data-src="'.route('vsk-calls.join', $call).'"', false)->assertSee('data-vf-embed', false)
            ->assertSee('allow="camera &#039;self&#039; https://', false)->assertSee('; microphone &#039;self&#039; https://', false); // round 14: the Jitsi origin may use camera / mic
        $desk = $this->get(route('vsk.desk'))->assertOk()->getContent();
        $this->assertStringContainsString('Video Call</span></a>' /* round 25: <x-call-btn> */, $desk);
        $this->assertStringNotContainsString('data-call-side', $desk);
        // Google Meet calls never embed
        $call->update(['platform' => 'meet', 'meet_url' => 'https://meet.google.com/abc-defg-hij']);
        $this->assertFalse($call->fresh()->canEmbed());
    }

    public function test_frame_check_reads_the_servers_headers(): void
    {
        Http::fake([
            'a.example*' => Http::response('ok', 200, ['X-Frame-Options' => 'SAMEORIGIN']),
            'b.example*' => Http::response('ok', 200, ['Content-Security-Policy' => "default-src 'self'; frame-ancestors 'self' *.ffmuc.net"]),
            'c.example*' => Http::response('ok', 200, ['Content-Security-Policy' => 'frame-ancestors *']),
            'd.example*' => Http::response('ok'),
            'e.example*' => Http::response('down', 503),
            'f.example*' => Http::response('ok', 200, ['Content-Security-Policy' => 'frame-ancestors https://*.ssa.example']),
        ]);
        $this->assertFalse(\App\Support\FrameCheck::allows('https://a.example'));
        $this->assertFalse(\App\Support\FrameCheck::allows('https://b.example', 'monitor.ssa.example'));
        $this->assertTrue(\App\Support\FrameCheck::allows('https://c.example'));
        $this->assertTrue(\App\Support\FrameCheck::allows('https://d.example'));
        $this->assertNull(\App\Support\FrameCheck::allows('https://e.example'));
        $this->assertTrue(\App\Support\FrameCheck::allows('https://f.example', 'monitor.ssa.example'));

        // Video Call Settings: "Check again" stores the answer and shows it
        $admin = $this->admin();
        $this->actingAs($admin)->put(route('admin.video-call-settings.update'), ['jitsi_base' => 'https://a.example', 'default_platform' => 'jitsi', 'max_height' => 240, 'action' => 'recheck'])
            ->assertSessionHas('success');
        $this->assertFalse(VideoCallSetting::query()->first()->jitsi_embeddable);
        \App\Support\RequestMemo::forget();
        $this->get(route('admin.video-call-settings'))->assertOk()->assertSee('does not allow embedding')->assertSee('Check again');
    }
}
