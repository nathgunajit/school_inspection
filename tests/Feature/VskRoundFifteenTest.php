<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\AuditLog;
use App\Models\Cluster;
use App\Models\DailySchoolList;
use App\Models\UserLoginLog;
use App\Models\UserPosition;
use App\Models\VideoCallSetting;
use App\Models\VskCall;
use App\Support\RequestMemo;
use Tests\TestCase;

/**
 * 11-12-2026 (round 15, user requests): the call frame reports Jitsi's joined / hung up (vsk-calls.frame) and carries the
 * IFrame API settings; no phone buttons; the Desk is a call centre (Near now tab, list rows, live counters); Video Calls
 * gets New Video Call and the inspecting / near colours; Clusters & CRCCs has a period (Monthly by default); the Near
 * map gives an online CRCC's distance from the school.
 */
class VskRoundFifteenTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
    }

    private function newCall($vsk, $crcc, array $extra = []): VskCall
    {
        return VskCall::create($extra + ['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'scheduled_at' => now(),
            'room' => VskCall::newRoom(), 'platform' => 'jitsi', 'status' => VskCall::SCHEDULED, 'created_by' => $vsk->id]);
    }

    private function online($user): void
    {
        UserLoginLog::create(['user_id' => $user->id, 'mobile' => $user->mobile, 'status' => 'success', 'session_id' => 'test-'.$user->id,
            'login_at' => now()->subHour(), 'last_seen_at' => now()]);
    }

    public function test_the_frame_reports_joined_and_hung_up(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $other = $this->officer(UserLevel::Vsk, $this->cluster);
        $call = $this->newCall($vsk, $crcc);

        $this->actingAs($vsk)->postJson(route('vsk-calls.frame', $call), ['event' => 'joined'])->assertOk()->assertJson(['event' => 'joined', 'ended' => false]);
        $this->assertNotNull($call->fresh()->vsk_joined_at);
        $this->actingAs($crcc)->postJson(route('vsk-calls.frame', $call), ['event' => 'joined'])->assertOk();
        $this->travel(3)->minutes();

        // hung up inside Jitsi: the clock stops, the call stays open for the outcome
        $this->actingAs($vsk)->postJson(route('vsk-calls.frame', $call), ['event' => 'left'])->assertOk()->assertJson(['ended' => true]);
        $fresh = $call->fresh();
        $this->assertNotNull($fresh->ended_at);
        $this->assertGreaterThanOrEqual(170, $fresh->duration_seconds);
        $this->assertSame(VskCall::SCHEDULED, $fresh->status);
        $this->assertTrue(AuditLog::where('action', 'vsk_call_ended')->where('auditable_id', $call->id)->exists());

        $this->actingAs($other)->postJson(route('vsk-calls.frame', $call), ['event' => 'left'])->assertForbidden();
        $this->actingAs($vsk)->postJson(route('vsk-calls.frame', $call), ['event' => 'nope'])->assertUnprocessable();
        $call->update(['status' => VskCall::CANCELLED]);
        $this->actingAs($vsk)->postJson(route('vsk-calls.frame', $call), ['event' => 'joined'])->assertStatus(422);
    }

    public function test_the_call_pane_carries_the_jitsi_api_settings_and_no_phone(): void
    {
        VideoCallSetting::current()->fill(['jitsi_base' => 'https://meet.example.org/', 'jitsi_embeddable' => true, 'jitsi_checked_at' => now()])->save();
        RequestMemo::forget();
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $call = $this->newCall($vsk, $crcc);

        $api = \App\Support\JitsiConfig::api($vsk, $call);
        $this->assertSame('meet.example.org', $api['domain']);
        $this->assertSame('https://meet.example.org/external_api.js', $api['script']);
        $this->assertSame($call->room, $api['room']);
        $this->assertFalse($api['configOverwrite']->prejoinConfig['enabled']);
        $this->assertStringContainsString($vsk->name, $api['userInfo']->displayName);

        $html = $this->actingAs($vsk)->get(route('vsk-calls.room', $call))->assertOk()
            ->assertSee('data-frame-url="'.route('vsk-calls.frame', $call).'"', false)->assertSee('data-jitsi=', false)
            ->assertSee('data-vf-ended', false)->assertSee('data-call-end', false)->assertSee('data-call-finish-open', false)
            ->assertDontSee('tel:', false)->getContent();
        $this->assertStringContainsString($call->room, $html);
        $this->actingAs($vsk)->get(route('vsk-calls.index'))->assertOk()->assertDontSee('tel:', false);
    }

    public function test_the_desk_is_a_call_centre_with_a_near_now_tab(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster, ['name' => 'Nina Near']);
        $school = $this->schoolIn($this->cluster);
        $school->forceFill(['latitude' => 26.1445, 'longitude' => 91.7362])->save();
        DailySchoolList::create(['officer_id' => $crcc->id, 'list_date' => today()->toDateString(), 'school_id' => $school->id,
            'position' => 1, 'reason' => 'not_inspected', 'source' => 'auto', 'status' => 'pending']);
        $this->online($crcc);
        UserPosition::create(['user_id' => $crcc->id, 'lat' => 26.1450, 'lng' => 91.7362, 'accuracy' => 10, 'located_at' => now()]);
        \Illuminate\Support\Facades\Cache::flush();
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $html = $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()
            ->assertSee('VSK Call Centre')->assertSee('id="vsk-kpis" data-calls-live', false)->assertSee('id="vsk-recent" data-calls-live', false)
            ->assertDontSee('id="vsk-near-now"', false)->assertDontSee('tel:', false)->getContent();
        $this->assertMatchesRegularExpression('#data-ts-filter="nearnow"[^>]*><i class="bi bi-lightning-charge-fill"></i>Near now<b>1</b>#', $html);
        $this->assertMatchesRegularExpression('#<b>1</b><span>Near now</span>#', $html);
        $this->assertStringContainsString('vsk-ac-row is-near', $html);
        $this->assertStringContainsString('data-ts-tags="nearnow near online"', $html);
    }

    public function test_video_calls_page_adds_a_call_and_colours_the_inspecting_crcc(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $school = $this->schoolIn($this->cluster);
        $this->startInspection($crcc, $school);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $this->newCall($vsk, $crcc, ['school_id' => $school->id]);
        $done = $this->newCall($vsk, $crcc, ['scheduled_at' => now()->subDay(), 'status' => VskCall::COMPLETED, 'duration_seconds' => 240]);

        $html = $this->actingAs($vsk)->get(route('vsk-calls.index'))->assertOk()
            ->assertSee('New Video Call')->assertSee('id="vsk-schedule-modal"', false)
            ->assertSee('Inspecting · ', false)->assertSee('vcl-row st-completed', false)->assertSee('vcl-head', false)->getContent();
        $this->assertMatchesRegularExpression('/class="call-card [^"]*is-inspecting/', $html);
        $this->assertNotNull($done->id);

        // the CRCC sees neither the button nor the popup
        $this->actingAs($crcc)->get(route('vsk-calls.index'))->assertOk()->assertDontSee('New Video Call')->assertDontSee('id="vsk-schedule-modal"', false);
    }

    public function test_clusters_figures_follow_the_period_monthly_by_default(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        // a completed call earlier this year (not this month, unless today is in January)
        $this->newCall($vsk, $crcc, ['scheduled_at' => now()->startOfYear()->addHours(10), 'status' => VskCall::COMPLETED]);
        $this->newCall($vsk, $crcc, ['scheduled_at' => now()->subMinutes(5), 'status' => VskCall::COMPLETED]);

        $month = $this->actingAs($vsk)->get(route('vsk.clusters'))->assertOk()->assertSee('<option value="" selected>Monthly (recommended)</option>', false)
            ->assertSee('Coverage')->assertDontSee('<span>Verified</span>', false)->getContent();
        $year = $this->get(route('vsk.clusters', ['period' => 'year']))->assertOk()->assertSee('<option value="year" selected>Yearly</option>', false)->getContent();
        // the figure in this CRCC's row
        $calls = fn ($html) => preg_match('#<small>Video calls</small><b[^>]*>(\d+)</b>#', substr($html, strpos($html, $crcc->name)), $m) ? (int) $m[1] : -1;
        $this->assertSame(now()->month === 1 ? 2 : 1, $calls($month));
        $this->assertSame(2, $calls($year));

        $custom = $this->get(route('vsk.clusters', ['period' => 'custom', 'from' => now()->startOfYear()->toDateString(), 'to' => now()->startOfYear()->toDateString()]))
            ->assertOk()->assertSee('name="from"', false)->getContent();
        $this->assertSame(1, $calls($custom));

        $this->from(route('vsk.clusters'))->get(route('vsk.clusters', ['period' => 'custom', 'from' => '2026-12-10', 'to' => '2026-12-01']))
            ->assertSessionHasErrors('to');
    }

    public function test_the_near_map_gives_an_online_crccs_distance_from_the_school(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $school = $this->schoolIn($this->cluster);
        $school->forceFill(['latitude' => 26.1445, 'longitude' => 91.7362])->save();
        DailySchoolList::create(['officer_id' => $crcc->id, 'list_date' => today()->toDateString(), 'school_id' => $school->id,
            'position' => 1, 'reason' => 'not_inspected', 'source' => 'auto', 'status' => 'pending']);
        $this->online($crcc);
        // about 2 km north of the school
        UserPosition::create(['user_id' => $crcc->id, 'lat' => 26.1625, 'lng' => 91.7362, 'accuracy' => 10, 'located_at' => now()]);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $data = $this->actingAs($vsk)->getJson(route('vsk.map-data'))->assertOk()->json();
        $this->assertNotNull($data['radius']);
        $pin = collect($data['schools'])->firstWhere('name', $school->name);
        $this->assertFalse($pin['near']);
        $person = $pin['crccs'][0];
        $this->assertNull($person['near_m']);
        $this->assertGreaterThan(1500, $person['away_m']);
        $this->assertArrayNotHasKey('lat', $person);
        $this->assertStringNotContainsString('26.1625', json_encode($data));
    }
}
