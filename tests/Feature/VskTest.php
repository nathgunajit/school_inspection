<?php

namespace Tests\Feature;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Models\AuditLog;
use App\Models\Cluster;
use App\Models\Inspection;
use App\Models\InspectionVskNote;
use App\Models\User;
use App\Models\VskCall;
use App\Notifications\VideoCallScheduled;
use App\Support\InspectionVisibility;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * 09-12-2026: VSK (Vidya Samiksha Kendra) users: made by the State Admin (never registered), district scope, only the
 * CRCCs' (Cluster officers') inspections, follow-up notes that never change the inspection, video calls with the CRCCs.
 */
class VskTest extends TestCase
{
    private function submit(Inspection $i, array $answers = []): Inspection
    {
        foreach ($answers as $code => $v) {
            $i->answers()->updateOrCreate(['question_code' => $code], ['step' => 1, 'value' => $v]);
        }
        $i->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_no' => 'SI/T/'.$i->id])->save();

        return $i->fresh();
    }

    private function vsk(?Cluster $cluster = null): User
    {
        return $this->officer(UserLevel::Vsk, $cluster);
    }

    public function test_vsk_is_not_on_the_registration_page(): void
    {
        $this->assertNotContains(UserLevel::Vsk, UserLevel::registrable());
        $this->post(route('register'), ['level' => 'vsk'])->assertSessionHasErrors('level');
    }

    public function test_the_state_admin_creates_a_vsk_user_with_several_districts(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $district = $cluster->block->district;
        $second = $this->otherCluster($cluster)->block->district;
        $data = ['level' => 'vsk', 'name' => 'Bhaskar Medhi', 'gender' => 'male', 'mobile' => '9123456780', 'email' => 'vsk@example.com',
            'district_ids' => [$district->id, $second->id]];

        $this->actingAs($this->districtProgrammer($cluster))->post(route('admin.users.store'), $data)->assertForbidden();

        $this->actingAs($this->admin())->get(route('admin.users.create', ['level' => 'vsk']))->assertOk()->assertSee('id="level_vsk" value="vsk" checked', false);
        $this->post(route('admin.users.store'), $data)->assertRedirect()->assertSessionHas('success');

        $u = User::where('mobile', '9123456780')->firstOrFail();
        $this->assertSame(UserLevel::Vsk, $u->level);
        $this->assertTrue($u->isActive());
        $this->assertTrue($u->must_change_password);
        $this->assertNull($u->designation_id); // optional for VSK
        $this->assertSame($district->id, $u->currentJurisdiction->district_id);
        $this->assertEqualsCanonicalizing([$district->id, $second->id], $u->vskDistrictIds());
        $this->assertTrue(AuditLog::where('action', 'user_created_by_admin')->where('auditable_id', $u->id)->exists());
        // the Users list offers the VSK level filter; the user page edits the districts
        $this->get(route('admin.users.index', ['level' => 'vsk']))->assertOk()->assertSee('Bhaskar Medhi')
            ->assertSee('2 districts:')->assertSee($district->label)->assertSee($second->label)->assertSee('aria-label="Manage Bhaskar Medhi"', false)
            ->assertSee('lvl-badge lvl-vsk', false)->assertSee('lvl-row-vsk', false); // 09-12-2026: one colour per user type
        // the District filter finds a VSK user through any of their districts
        $this->get(route('admin.users.index', ['level' => 'vsk', 'district_id' => $second->id]))->assertOk()->assertSee('Bhaskar Medhi');
        $this->get(route('admin.users.show', $u))->assertOk()->assertSee('Districts (VSK)');
        $this->put(route('admin.users.vsk-districts', $u), ['district_ids' => [$second->id]])->assertRedirect();
        $u = $u->fresh();
        \App\Support\RequestMemo::forget();
        $this->assertSame([$second->id], $u->vskDistrictIds()); // the dropped district's jurisdiction row was ended
        $this->assertSame($second->id, $u->currentJurisdiction->district_id);
        $this->assertTrue(AuditLog::where('action', 'vsk_districts_changed')->exists());
    }

    public function test_a_vsk_user_with_two_districts_sees_both(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $other = $this->otherCluster($cluster);
        $here = $this->submit($this->startInspection($this->officer(UserLevel::Cluster, $cluster, ['name' => 'Here CRCC']), $this->schoolIn($cluster)));
        $there = $this->submit($this->startInspection($this->officer(UserLevel::Cluster, $other, ['name' => 'There CRCC']), $this->schoolIn($other)));

        $vsk = $this->vsk($cluster);
        $this->actingAs($vsk)->get(route('inspections.show', $there))->assertForbidden();

        $vsk->vskDistricts()->sync([$other->block->district_id]);
        \App\Support\RequestMemo::forget();
        $this->get(route('inspections.show', $here))->assertOk();
        $this->get(route('inspections.show', $there))->assertOk();
        $this->get(route('vsk.desk'))->assertOk()->assertSee('Here CRCC')->assertSee('There CRCC');
        $this->get(route('vsk.clusters'))->assertOk()->assertSee('Here CRCC')->assertSee('There CRCC')->assertSee('All my districts');
        $this->get(route('vsk.clusters', ['district' => $other->block->district_id]))->assertOk()->assertSee('There CRCC')->assertDontSee('Here CRCC');
    }

    public function test_vsk_sees_only_cluster_inspections_of_its_district_and_cannot_inspect(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $other = $this->otherCluster($cluster);
        $crccI = $this->submit($this->startInspection($this->officer(UserLevel::Cluster, $cluster), $this->schoolIn($cluster)));
        $blockI = $this->submit($this->startInspection($this->officer(UserLevel::Block, $cluster), $this->schoolIn($cluster)));
        $farI = $this->submit($this->startInspection($this->officer(UserLevel::Cluster, $other), $this->schoolIn($other)));

        $vsk = $this->vsk($cluster);
        $this->assertSame(['cluster'], InspectionVisibility::levelsBelow($vsk));
        $this->actingAs($vsk);
        $this->get(route('inspections.show', $crccI))->assertOk()->assertSee('Talk to the CRCC');
        $this->get(route('inspections.show', $blockI))->assertForbidden();
        $this->get(route('inspections.show', $farI))->assertForbidden();
        $this->get(route('inspections.area'))->assertOk()->assertSee($crccI->inspection_no)->assertDontSee($blockI->inspection_no)->assertDontSee($farI->inspection_no);

        // no inspecting, no own lists; the dashboard opens the VSK Desk
        $this->post(route('inspections.start', $this->schoolIn($cluster)), ['lat' => 26.1, 'lng' => 91.7, 'accuracy' => 10])->assertForbidden();
        $this->assertFalse($vsk->can('own_lists'));
        $this->get(route('dashboard'))->assertRedirect(route('vsk.desk'));
        // a District officer does not see (or plan for) VSK users; a VSK user is never anyone's "superior"
        $this->assertNotContains('vsk', InspectionVisibility::levelsBelow($this->officer(UserLevel::District, $cluster)));
    }

    public function test_the_desk_lists_the_district_clusters_with_their_crcc(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $crcc = $this->officer(UserLevel::Cluster, $cluster, ['name' => 'Arjun Saikia', 'mobile' => '9000000031']);
        $far = $this->officer(UserLevel::Cluster, $this->otherCluster($cluster), ['name' => 'Far Away CRCC']);
        $this->submit($this->startInspection($crcc, $this->schoolIn($cluster)));
        // 10-12-2026 (round 7): the Desk lists only the Active CRCCs (online or inspecting today)
        \App\Models\UserLoginLog::create(['user_id' => $crcc->id, 'mobile' => $crcc->mobile, 'status' => 'success', 'session_id' => 't-'.$crcc->id, 'login_at' => now()->subHour(), 'last_seen_at' => now()]);

        $this->actingAs($this->vsk($cluster))->get(route('vsk.desk'))->assertOk()
            ->assertSee($cluster->label)->assertSee('Arjun Saikia')->assertDontSee('tel:+919000000031', false)->assertDontSee('Far Away CRCC'); // round 15: no phone call
        // 09-12-2026 (later, user request "Call hidden; not for mobile users"): no phone call on Clusters & CRCCs; Inspections opens a popup
        $this->get(route('vsk.clusters'))->assertOk()
            ->assertSee($cluster->label)->assertSee('Arjun Saikia')->assertSee('9000000031')->assertDontSee('tel:', false)
            ->assertSee('Video call now')->assertSee('data-vsk-insp-pop', false)->assertSee('id="vsk-insp-modal"', false)->assertDontSee('Far Away CRCC');
        $this->actingAs($crcc)->get(route('vsk.clusters'))->assertForbidden();

        $this->actingAs($crcc)->get(route('vsk.desk'))->assertForbidden();
    }

    public function test_notes_only_on_crcc_inspections_and_questions_answered_no_and_the_inspection_is_unchanged(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $crccI = $this->submit($this->startInspection($this->officer(UserLevel::Cluster, $cluster), $this->schoolIn($cluster)), ['CND_02' => 'no', 'CND_03' => 'yes']);
        $answersBefore = $crccI->answerMap();
        $vsk = $this->vsk($cluster);
        $this->actingAs($vsk);

        $this->post(route('vsk-notes.store', $crccI), ['body' => 'CRCC will follow up with the SMC next week.'])->assertRedirect();
        $this->post(route('vsk-notes.store', $crccI), ['question_code' => 'CND_02', 'body' => 'Wall fell in the rains; proposal sent to the block.'])->assertRedirect();
        $this->post(route('vsk-notes.store', $crccI), ['question_code' => 'CND_03', 'body' => 'Answered Yes, so no detail.'])->assertSessionHasErrors('question_code');
        $this->assertSame(2, InspectionVskNote::where('inspection_id', $crccI->id)->count());
        $this->assertSame($answersBefore, $crccI->fresh()->answerMap()); // the inspection stays as submitted
        $this->assertSame(InspectionStatus::Submitted, $crccI->fresh()->status);

        // shown on the report (also to others who can see it) and in the PDF data
        $this->get(route('inspections.show', $crccI))->assertOk()->assertSee('Wall fell in the rains')->assertSee('VSK');
        $this->actingAs($this->admin())->get(route('inspections.show', $crccI))->assertOk()->assertSee('Wall fell in the rains');
        $this->get(route('inspections.pdf', $crccI))->assertOk();

        // only the author edits / deletes
        $note = InspectionVskNote::where('question_code', 'CND_02')->firstOrFail();
        $this->actingAs($this->vsk($cluster))->put(route('vsk-notes.update', $note), ['body' => 'Changed by someone else'])->assertForbidden();
        $this->actingAs($vsk)->put(route('vsk-notes.update', $note), ['body' => 'Proposal approved.'])->assertRedirect();
        $this->assertSame('Proposal approved.', $note->fresh()->body);
        $this->delete(route('vsk-notes.destroy', $note))->assertRedirect();
        $this->assertNull(InspectionVskNote::find($note->id));
        $this->assertTrue(AuditLog::where('action', 'vsk_note_deleted')->exists());

        // a Block officer's inspection takes no VSK note
        $blockI = $this->submit($this->startInspection($this->officer(UserLevel::Block, $cluster), $this->schoolIn($cluster)), ['CND_02' => 'no']);
        $this->actingAs($vsk)->post(route('vsk-notes.store', $blockI), ['body' => 'Not allowed here'])->assertForbidden();
    }

    public function test_video_calls_between_vsk_and_their_districts_crccs(): void
    {
        Notification::fake();
        $cluster = Cluster::orderBy('id')->first();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $farCrcc = $this->officer(UserLevel::Cluster, $this->otherCluster($cluster));
        $vsk = $this->vsk($cluster);

        // booked for later: the CRCC is alerted; outside the district is refused
        $this->actingAs($vsk)->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'later',
            'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i'), 'agenda' => 'Toilets'])->assertRedirect()->assertSessionHas('success');
        $call = VskCall::firstOrFail();
        $this->assertSame([$vsk->id, $crcc->id, VskCall::SCHEDULED], [$call->vsk_user_id, $call->crcc_user_id, $call->status]);
        $this->assertStringStartsWith('https://meet.element.io/ssa-', $call->joinUrl()); // 09-12-2026: a server without host sign-in (meet.element.io since 11-12-2026)
        Notification::assertSentTo($crcc, VideoCallScheduled::class);
        $this->post(route('vsk-calls.store'), ['with' => $farCrcc->getRouteKey(), 'when' => 'now'])->assertSessionHasErrors('with');

        // not yet open; the CRCC sees it; another CRCC may not join
        $this->get(route('vsk-calls.join', $call))->assertRedirect(route('vsk-calls.index'));
        $this->actingAs($crcc)->get(route('vsk-calls.index'))->assertOk()->assertSee('Toilets');
        $this->actingAs($farCrcc)->get(route('vsk-calls.join', $call))->assertForbidden();

        // "Video call now" opens the room at once
        $this->actingAs($vsk)->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'now'])->assertRedirect();
        $now = VskCall::latest('id')->firstOrFail();
        $this->get(route('vsk-calls.join', $now))->assertRedirect($now->joinUrl($vsk));
        $this->assertTrue(AuditLog::where('action', 'vsk_call_joined')->exists());

        // the CRCC books with their district's VSK; only the VSK completes, either side cancels
        $this->actingAs($crcc)->get(route('vsk-calls.index'))->assertOk()->assertSee($vsk->name);
        $this->actingAs($crcc)->patch(route('vsk-calls.update', $now), ['action' => 'complete', 'outcome' => 'x'])->assertForbidden();
        $this->actingAs($vsk)->patch(route('vsk-calls.update', $now), ['action' => 'complete', 'outcome' => 'Agreed to repair by Friday.'])->assertRedirect();
        $this->assertSame(VskCall::COMPLETED, $now->fresh()->status);
        $this->actingAs($crcc)->patch(route('vsk-calls.update', $call), ['action' => 'cancel'])->assertRedirect();
        $this->assertSame(VskCall::CANCELLED, $call->fresh()->status);

        // a Block officer has no Video Calls
        $this->actingAs($this->officer(UserLevel::Block, $cluster))->get(route('vsk-calls.index'))->assertForbidden();
    }

    /** 09-12-2026: default agenda, the live state for the pop-up / auto refresh, Today's calls on the Desk, live search boxes. */
    public function test_default_agenda_live_state_popup_and_live_search(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $crcc = $this->officer(UserLevel::Cluster, $cluster, ['name' => 'Arjun Saikia']);
        $otherCrcc = $this->officer(UserLevel::Cluster, $this->otherCluster($cluster));
        $vsk = $this->vsk($cluster);
        $i = $this->submit($this->startInspection($crcc, $this->schoolIn($cluster)));

        // the agenda is filled in: "For school inspection review" (with the school on a report); left empty it is still set
        $this->actingAs($vsk)->get(route('inspections.show', $i))->assertOk()
            ->assertSee('value="For school inspection review: '.e($i->school->name), false);
        $this->get(route('vsk.desk'))->assertOk()->assertSee('value="For school inspection review"', false);
        $this->get(route('vsk.clusters'))->assertOk()->assertDontSee('data-live-search', false); // 15-12-2026 (round 42): the search applies on Apply / Enter
        $this->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'now', 'agenda' => ''])->assertRedirect();
        $call = VskCall::latest('id')->firstOrFail();
        $this->assertSame(VskCall::DEFAULT_AGENDA, $call->agenda);

        // live state: the CRCC gets it as incoming (the pop-up), the VSK user as their own call, another CRCC nothing
        $this->getJson(route('vsk-calls.live'))->assertOk()->assertJsonPath('today', 1)->assertJsonPath('live.incoming', false);
        $live = $this->actingAs($crcc)->getJson(route('vsk-calls.live'))->assertOk()
            ->assertJsonPath('live.incoming', true)->assertJsonPath('live.with', $vsk->name)->assertJsonPath('live.agenda', VskCall::DEFAULT_AGENDA);
        $stamp = $live->json('stamp');
        $this->actingAs($otherCrcc)->getJson(route('vsk-calls.live'))->assertOk()->assertJsonPath('live', null)->assertJsonPath('today', 0);

        // the pop-up and the live regions are on the CRCC's pages; a District officer has none
        $this->actingAs($crcc)->get(route('alerts.index'))->assertOk()->assertSee('id="vskCallPopup"', false)->assertSee('data-vsk-calls-url', false)
            ->assertSee('id="call-banner-region"', false);
        $this->actingAs($this->officer(UserLevel::District, $cluster))->get(route('dashboard'))->assertOk()->assertDontSee('id="vskCallPopup"', false);

        // the Desk lists today's calls at the top; the stamp changes when a call changes (the lists then refresh)
        $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->assertSee("Today's calls", false)->assertSee('call-time-block is-live', false)
            // 09-12-2026 (later, user request): no "Video call with … is open now" banner for the VSK user
            ->assertDontSee('id="call-banner-region"', false)->assertDontSee('is open now');
        $this->patch(route('vsk-calls.update', $call), ['action' => 'cancel'])->assertRedirect();
        \App\Support\RequestMemo::forget();
        $this->actingAs($crcc)->getJson(route('vsk-calls.live'))->assertOk()->assertJsonPath('live', null);
        $this->assertNotSame($stamp, $this->getJson(route('vsk-calls.live'))->json('stamp'));

        // 15-12-2026 (round 42, user request "All filter should after apply button click"): the User List search applies on Apply / Enter
        $this->actingAs($this->admin())->get(route('admin.users.index'))->assertOk()->assertDontSee('data-live-search', false);
    }

    /** 09-12-2026: Google Meet calls (pasted link), reminders, cancel / complete alerts, the "open now" highlight. */
    public function test_google_meet_calls_reminders_alerts_and_highlight(): void
    {
        Notification::fake();
        $cluster = Cluster::orderBy('id')->first();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $otherCrcc = $this->officer(UserLevel::Cluster, $this->otherCluster($cluster));
        $vsk = $this->vsk($cluster);
        $this->actingAs($vsk);

        // Google Meet: a link that is not a Meet link is refused; a pasted one (with ?authuser=0, capitals) is cleaned
        $book = fn (array $x) => $this->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey()] + $x);
        $book(['when' => 'now', 'platform' => 'meet', 'meet_url' => 'https://zoom.us/j/123'])->assertSessionHasErrors('meet_url');
        $book(['when' => 'now', 'platform' => 'meet'])->assertSessionHasErrors('meet_url');
        $book(['when' => 'now', 'platform' => 'meet', 'meet_url' => 'https://meet.google.com/ABC-defg-hij?authuser=0'])->assertRedirect();
        $meet = VskCall::latest('id')->firstOrFail();
        $this->assertSame(['meet', 'https://meet.google.com/abc-defg-hij'], [$meet->platform, $meet->meet_url]);
        $this->get(route('vsk-calls.join', $meet))->assertRedirect('https://meet.google.com/abc-defg-hij');
        Notification::assertSentTo($crcc, VideoCallScheduled::class);

        // highlight: the CRCC sees the "open now" banner and the badge; an unrelated CRCC does not
        $this->actingAs($crcc)->get(route('alerts.index'))->assertOk()->assertSee('call-banner', false)->assertSee('is open now')->assertSee('call-badge-live', false);
        $this->actingAs($otherCrcc)->get(route('alerts.index'))->assertOk()->assertDontSee('class="call-banner"', false)->assertDontSee('is open now');
        $this->actingAs($crcc)->get(route('vsk-calls.index'))->assertOk()->assertSee('Live now')->assertSee('Google Meet');

        // reminders: a Jitsi call in 10 minutes reminds both people once; the "now" call was never reminded again
        $this->actingAs($vsk);
        $book(['when' => 'later', 'platform' => 'jitsi', 'scheduled_at' => now()->addMinutes(10)->format('Y-m-d\TH:i')])->assertRedirect();
        $this->artisan('vsk-calls:remind')->assertSuccessful();
        $this->artisan('vsk-calls:remind')->assertSuccessful();
        Notification::assertSentToTimes($vsk, \App\Notifications\VideoCallReminder::class, 1);
        Notification::assertSentToTimes($crcc, \App\Notifications\VideoCallReminder::class, 1);

        // cancel tells the other person; complete tells the CRCC
        $this->actingAs($crcc)->patch(route('vsk-calls.update', VskCall::latest('id')->first()), ['action' => 'cancel', 'outcome' => 'On leave today'])->assertRedirect();
        Notification::assertSentTo($vsk, \App\Notifications\VideoCallUpdated::class, fn ($n) => $n->action === 'cancelled' && $n->note === 'On leave today');
        $this->actingAs($vsk)->patch(route('vsk-calls.update', $meet), ['action' => 'complete', 'outcome' => 'Repair by Friday.'])->assertRedirect();
        Notification::assertSentTo($crcc, \App\Notifications\VideoCallUpdated::class, fn ($n) => $n->action === 'completed');
    }

    /** 09-12-2026: Google Meet by default, the caller's type and name (pop-up, list, inside Jitsi), cached call state. */
    public function test_meet_default_names_and_cached_call_state(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $crcc = $this->officer(UserLevel::Cluster, $cluster, ['name' => 'Arjun Saikia']);
        $vsk = $this->officer(UserLevel::Vsk, $cluster, ['name' => 'Bhaskar Medhi']);
        // 10-12-2026 (round 6): Video call now only for a CRCC online
        \App\Models\UserLoginLog::create(['user_id' => $crcc->id, 'mobile' => $crcc->mobile, 'status' => 'success', 'session_id' => 't-'.$crcc->id, 'login_at' => now()->subHour(), 'last_seen_at' => now()]);

        // 09-12-2026 (later): with Google Meet chosen first (Video Call Settings) the booking form has Meet selected and
        // "Video call now" opens it; with Jitsi first (the default) it is one tap (test_low_bandwidth_jitsi_settings_and_ring)
        \App\Models\VideoCallSetting::current()->fill(['default_platform' => 'meet'])->save();
        $html = $this->actingAs($vsk)->get(route('vsk.clusters'))->assertOk()->assertSee('data-call-now', false)->getContent();
        $this->assertMatchesRegularExpression('/name="platform" value="meet"[^>]*checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/name="platform" value="jitsi"[^>]*checked/', $html);

        // the CRCC's state is cached: nothing yet, then a booking bumps the version and the call shows at once
        $this->actingAs($crcc)->getJson(route('vsk-calls.live'))->assertOk()->assertJsonPath('today', 0);
        $version = (int) \Illuminate\Support\Facades\Cache::get(\App\Support\VskCallsDue::VERSION_KEY, 0);
        $this->actingAs($vsk)->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'now', 'platform' => 'jitsi'])->assertRedirect();
        $this->assertGreaterThan($version, (int) \Illuminate\Support\Facades\Cache::get(\App\Support\VskCallsDue::VERSION_KEY, 0));
        $jitsi = VskCall::latest('id')->firstOrFail();

        // a Jitsi join fills in the name and type and skips the name screen; Meet has no fragment
        $to = $this->get(route('vsk-calls.join', $jitsi))->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('#userInfo.displayName='.rawurlencode('"Bhaskar Medhi (VSK)"'), $to);
        $this->assertStringContainsString('config.prejoinConfig.enabled=false', $to);
        $this->assertStringContainsString(rawurlencode('"Arjun Saikia (CRCC)"'), $jitsi->joinUrl($crcc));

        // 09-12-2026 (user request "VSK books, not the CRCC"): a CRCC cannot book; a second VSK call is open too: the pop-up
        // gets the VSK user's incoming call, with the type
        $this->actingAs($crcc)->post(route('vsk-calls.store'), ['with' => $vsk->getRouteKey(), 'when' => 'now', 'platform' => 'jitsi'])->assertForbidden();
        $this->assertSame(1, VskCall::count());
        $this->actingAs($vsk)->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'later', 'platform' => 'meet',
            'meet_url' => 'https://meet.google.com/abc-defg-hij', 'scheduled_at' => now()->format('Y-m-d\TH:i')])->assertRedirect();
        \App\Support\RequestMemo::forget();
        $this->actingAs($crcc)->getJson(route('vsk-calls.live'))->assertOk()->assertJsonPath('today', 2)
            ->assertJsonPath('live.incoming', true)->assertJsonPath('live.with', 'Bhaskar Medhi')
            ->assertJsonPath('live.role', 'VSK')->assertJsonPath('live.tone', 'vsk');

        // the Video Calls list shows the other person's type badge and name
        $this->get(route('vsk-calls.index'))->assertOk()->assertSee('lvl-badge lvl-vsk', false)->assertSee('Bhaskar Medhi')
            ->assertSee('id="calls-crcc-info"', false)->assertDontSee('Book a video call with VSK')->assertDontSee('vsk-schedule', false);
        $this->actingAs($vsk)->get(route('vsk-calls.index'))->assertOk()->assertSee('lvl-badge lvl-cluster', false)->assertSee('CRCC');
        $this->get(route('vsk.desk'))->assertOk()->assertSee('call-party', false);
    }
    /** 09-12-2026: Video Call Settings, the low-bandwidth Jitsi link, one-tap "Video call now", ring for an incoming call. */
    public function test_low_bandwidth_jitsi_settings_and_ring(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $crcc = $this->officer(UserLevel::Cluster, $cluster, ['name' => 'Arjun Saikia']);
        $vsk = $this->officer(UserLevel::Vsk, $cluster, ['name' => 'Bhaskar Medhi']);

        // defaults: Jitsi first, a server without host sign-in, low bandwidth 240p
        $s = \App\Models\VideoCallSetting::current();
        $this->assertSame(['jitsi', 'https://meet.element.io', true, 240], [$s->default_platform, $s->jitsiBase(), $s->low_bandwidth, $s->max_height]);

        // the Desk: one-tap Jitsi "Video call now" (a POST in a new tab), the booking form has Jitsi selected
        $html = $this->actingAs($vsk)->get(route('vsk.clusters'))->assertOk()->assertDontSee('data-call-now', false)->getContent();
        $this->assertMatchesRegularExpression('/name="platform" value="jitsi"[^>]*checked/', $html);
        $this->assertStringContainsString('target="_blank"', $html);

        $this->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'now', 'platform' => 'jitsi'])->assertRedirect();
        $call = VskCall::latest('id')->firstOrFail();
        $to = $this->get(route('vsk-calls.join', $call))->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://meet.element.io/'.$call->room.'#', $to);
        foreach (['config.disableDeepLinking=true', 'config.prejoinConfig.enabled=false', 'config.resolution=240',
            'config.constraints.video.height.max=240', 'config.p2p.enabled=true', 'config.channelLastN=1',
            'config.disableThirdPartyRequests=true'] as $part) {
            $this->assertStringContainsString($part, $to);
        }

        // the CRCC's call rings (booked just now by the VSK user) and polls fast
        \App\Support\RequestMemo::forget();
        $this->actingAs($crcc)->getJson(route('vsk-calls.live'))->assertOk()
            ->assertJsonPath('live.incoming', true)->assertJsonPath('live.ring', true)->assertJsonPath('fast', true)->assertJsonPath('live.meet', false);

        // only the State Admin changes the settings; 180p + camera off at start reach the link; bad server refused
        $this->actingAs($vsk)->get(route('admin.video-call-settings'))->assertForbidden();
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.video-call-settings'))->assertOk()->assertSee('Low-bandwidth mode');
        $this->put(route('admin.video-call-settings.update'), ['jitsi_base' => 'ftp://x', 'default_platform' => 'jitsi', 'max_height' => 240])
            ->assertSessionHasErrors('jitsi_base');
        \Illuminate\Support\Facades\Http::fake(['jitsi.ssa.example.org*' => \Illuminate\Support\Facades\Http::response('ok')]); // 09-12-2026: the embed check
        $this->put(route('admin.video-call-settings.update'), ['jitsi_base' => 'https://jitsi.ssa.example.org/', 'default_platform' => 'jitsi',
            'max_height' => 180, 'low_bandwidth' => '1'])->assertRedirect()->assertSessionHas('success');
        $this->assertTrue(\App\Models\VideoCallSetting::query()->first()->jitsi_embeddable);
        \App\Support\RequestMemo::forget();
        $url = $call->fresh()->joinUrl($vsk);
        $this->assertStringStartsWith('https://jitsi.ssa.example.org/'.$call->room.'#', $url);
        $this->assertStringContainsString('config.resolution=180', $url);
        $this->assertStringNotContainsString('startWithVideoMuted', $url); // 14-12-2026 (round 31): "Start with camera off" removed
        $this->assertTrue(AuditLog::where('action', 'video_call_settings_updated')->exists());
        $this->get(route('admin.video-call-settings'))->assertOk()->assertSee('Video Call Settings')->assertSee('jitsi.ssa.example.org');

        // meet.jit.si is warned about (host sign-in)
        \App\Models\VideoCallSetting::current()->fill(['jitsi_base' => 'https://meet.jit.si'])->save();
        \App\Support\RequestMemo::forget();
        $this->get(route('admin.video-call-settings'))->assertOk()->assertSee('first person sign in', false);
    }
}
