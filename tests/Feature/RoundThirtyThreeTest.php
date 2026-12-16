<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\AuditLog;
use App\Models\Cluster;
use App\Models\VideoCallSetting;
use App\Models\VskCall;
use Tests\TestCase;

/**
 * 14-12-2026 (round 33): reports without a page reload and their security fixes (validated filters, scoped filter lists,
 * a 5-year period cap, throttled exports, the PDF "does it fit" check), the Video Call report area drill-down, the VSK
 * near-school direct call into the Call room, and the Ask the CRCC colour cards.
 */
class RoundThirtyThreeTest extends TestCase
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

    /* ---------------- 1. reports: validation, scope, limits ---------------- */

    public function test_inspection_list_filters_are_validated_never_a_server_error(): void
    {
        $this->actingAs($this->admin());
        $this->get(route('inspections.area', ['district_id' => [1]]))->assertRedirect()->assertSessionHasErrors('district_id');
        $this->get(route('inspections.area', ['status' => 'bogus']))->assertRedirect()->assertSessionHasErrors('status');
        $this->get(route('inspections.area', ['school' => ['x']]))->assertRedirect()->assertSessionHasErrors('school');
        $this->get(route('inspections.export-pdf', ['area', 'block_id' => 'abc']))->assertRedirect()->assertSessionHasErrors('block_id');
        $this->get(route('inspections.area', ['status' => 'submitted']))->assertOk();
    }

    public function test_filter_lists_never_show_another_districts_blocks(): void
    {
        $officer = $this->officer(UserLevel::District, $this->cluster);
        $other = $this->otherCluster($this->cluster);
        $otherDistrict = $other->block->district_id;
        $own = $this->cluster->block->district_id;

        $this->actingAs($officer)->get(route('inspections.area', ['district_id' => $otherDistrict, 'block_id' => $other->block_id]))->assertOk()
            ->assertViewHas('blocks', fn ($b) => $b->isNotEmpty() && $b->every(fn ($x) => (int) $x->district_id === (int) $own))
            ->assertViewHas('clusters', fn ($c) => $c->every(fn ($x) => (int) $x->block->district_id === (int) $own));
    }

    public function test_a_custom_period_is_at_most_five_years(): void
    {
        $this->actingAs($this->admin());
        $this->get(route('reports.coverage', ['type' => 'custom', 'from' => '1900-01-01', 'to' => '2100-01-01']))->assertRedirect()->assertSessionHasErrors('to');
        $this->get(route('reports.vsk-calls', ['period' => 'custom', 'from' => '2000-01-01', 'to' => '2026-12-14']))->assertRedirect()->assertSessionHasErrors('to');
        $this->get(route('reports.vsk-calls', ['period' => 'custom', 'from' => '2024-01-01', 'to' => '2026-12-14']))->assertOk();
    }

    public function test_coverage_excel_is_throttled(): void
    {
        $this->actingAs($this->admin());
        for ($i = 0; $i < 6; $i++) {
            $this->get(route('reports.coverage.export'))->assertOk();
        }
        $this->get(route('reports.coverage.export'))->assertStatus(429);
    }

    public function test_a_pdf_over_its_cap_answers_the_check_without_a_reload(): void
    {
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $this->newCall($vsk, $crcc);
        $admin = $this->admin();
        $check = ['X-Download-Check' => '1', 'Accept' => 'application/json'];

        // under the cap: 204, nothing built, nothing audited
        $this->actingAs($admin)->get(route('reports.vsk-calls.export-pdf'), $check)->assertNoContent();
        $this->assertSame(0, AuditLog::where('action', 'vsk_call_report_exported')->count());

        // over the cap: 422 JSON with the message (a toast), and the old redirect without the header
        config(['inspection.list_pdf_max_rows' => 0]);
        $this->get(route('reports.vsk-calls.export-pdf'), $check)->assertStatus(422)->assertJsonFragment(['message' => '1 calls match. A PDF holds at most 0: choose a shorter period.']);
        $this->get(route('reports.vsk-calls.export-pdf'))->assertRedirect()->assertSessionHas('warning');
    }

    public function test_capped_pdf_buttons_ask_first(): void
    {
        $this->actingAs($this->admin())->get(route('reports.vsk-calls'))->assertOk()->assertSee('data-dl-check', false);
        $this->get(route('inspections.area'))->assertOk()->assertSee('data-dl-check', false);
    }

    /* ---------------- 2. Video Call report drill-down ---------------- */

    public function test_state_admin_drills_district_block_cluster_crcc_calls(): void
    {
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $other = $this->otherCluster($this->cluster);
        $crcc2 = $this->officer(UserLevel::Cluster, $other);
        $this->newCall($vsk, $crcc, ['status' => VskCall::COMPLETED, 'duration_seconds' => 600]);
        $this->newCall($vsk, $crcc);
        $this->newCall($vsk, $crcc2);
        $d1 = $this->cluster->block->district_id;

        $this->actingAs($this->admin());
        $this->get(route('reports.vsk-calls'))->assertOk()->assertSee('All districts')->assertSee('id="vcr-drill"', false)
            ->assertViewHas('drill', fn ($d) => $d['level'] === 'district' && $d['rows']->count() === 2
                && $d['rows']->firstWhere('id', $d1)->calls === 2 && $d['rows']->firstWhere('id', $d1)->completed === 1)
            ->assertViewHas('rows', null)->assertDontSee('Calls per day')->assertDontSee('vcr-hero', false);

        $this->get(route('reports.vsk-calls', ['district_id' => $d1]))->assertOk()
            ->assertViewHas('drill', fn ($d) => $d['level'] === 'block' && $d['rows']->pluck('id')->all() === [$this->cluster->block_id] && count($d['crumbs']) === 2)
            ->assertViewHas('kpi', fn ($k) => $k['calls'] === 2);
        $this->get(route('reports.vsk-calls', ['block_id' => $this->cluster->block_id]))->assertOk()
            ->assertViewHas('drill', fn ($d) => $d['level'] === 'cluster' && $d['rows']->pluck('id')->all() === [$this->cluster->id]);
        $this->get(route('reports.vsk-calls', ['cluster_id' => $this->cluster->id]))->assertOk()
            ->assertViewHas('drill', fn ($d) => $d['level'] === 'crcc' && $d['rows']->first()->id === $crcc->id && count($d['crumbs']) === 4);
        // the last level: that CRCC's calls, read only (no call actions), the breadcrumb back up
        $this->get(route('reports.vsk-calls', ['crcc' => $crcc->id]))->assertOk()->assertSee('vcr-line', false)
            ->assertViewHas('drill', fn ($d) => $d['level'] === 'calls' && count($d['crumbs']) === 5)
            ->assertViewHas('rows', fn ($r) => $r->total() === 2)->assertDontSee('My calls');
        // Ajax: the regions of the page
        $this->get(route('reports.vsk-calls', ['district_id' => $d1]), ['X-Filter-Partial' => '1'])->assertOk()->assertSee('id="vcr-drill-wrap"', false);
    }

    public function test_drill_path_outside_the_area_is_not_found(): void
    {
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $other = $this->otherCluster($this->cluster);
        $crcc2 = $this->officer(UserLevel::Cluster, $other);
        $this->newCall($vsk, $crcc);
        $this->newCall($vsk, $crcc2);

        $block = $this->officer(UserLevel::Block, $this->cluster);
        $this->actingAs($block)->get(route('reports.vsk-calls'))->assertOk()
            ->assertViewHas('drill', fn ($d) => $d['level'] === 'cluster' && $d['rows']->pluck('id')->all() === [$this->cluster->id]);
        $this->get(route('reports.vsk-calls', ['cluster_id' => $other->id]))->assertNotFound();
        $this->get(route('reports.vsk-calls', ['crcc' => $crcc2->id]))->assertNotFound();
        $this->get(route('reports.vsk-calls.export', ['district_id' => $other->block->district_id]))->assertNotFound();

        // a Cluster officer (the CRCC) sees their own calls straight away
        $this->actingAs($crcc)->get(route('reports.vsk-calls'))->assertOk()
            ->assertViewHas('drill', fn ($d) => $d['level'] === 'calls')->assertViewHas('rows', fn ($r) => $r->total() === 1);
    }

    /* ---------------- 3. near the school: call directly ---------------- */

    public function test_near_instant_call_opens_the_call_room(): void
    {
        VideoCallSetting::current()->update(['jitsi_embeddable' => true]);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);

        $this->actingAs($vsk)->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'now', 'platform' => 'jitsi', 'open' => 'room'])
            ->assertRedirect(route('vsk-calls.room', VskCall::latest('id')->firstOrFail()));
        $this->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'now', 'platform' => 'jitsi'])
            ->assertRedirect(route('vsk-calls.join', VskCall::latest('id')->firstOrFail()));
        $this->post(route('vsk-calls.store'), ['with' => $crcc->getRouteKey(), 'when' => 'now', 'platform' => 'jitsi', 'open' => 'bogus'])
            ->assertSessionHasErrors('open');
    }

    public function test_near_button_posts_in_the_same_tab_with_open_room(): void
    {
        VideoCallSetting::current()->update(['jitsi_embeddable' => true]);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $this->actingAs($vsk);

        $near = view('vsk.partials.call-now', ['with' => $crcc, 'target' => '#x', 'near' => ['school' => 'Here LP', 'm' => 80, 'school_id' => 1], 'online' => true])->render();
        $this->assertStringContainsString('name="open" value="room"', $near);
        $this->assertStringNotContainsString('target="_blank"', $near);
        $this->assertStringContainsString('Instant call · 80 m', $near);

        // 16-12-2026 (round 56): every embeddable Jitsi call now opens the Call room, near the school or not
        $far = view('vsk.partials.call-now', ['with' => $crcc, 'target' => '#x', 'online' => true])->render();
        $this->assertStringContainsString('name="open" value="room"', $far);
        $this->assertStringNotContainsString('target="_blank"', $far);
        // a server that refuses framing: the call opens in its own tab
        VideoCallSetting::current()->fill(['jitsi_embeddable' => false])->save();
        $tab = view('vsk.partials.call-now', ['with' => $crcc, 'target' => '#x', 'online' => true])->render();
        $this->assertStringNotContainsString('name="open"', $tab);
        $this->assertStringContainsString('target="_blank"', $tab);
    }

    /* ---------------- 4. Ask the CRCC ---------------- */

    public function test_ask_the_crcc_colour_cards_ring_and_tools(): void
    {
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $call = $this->newCall($vsk, $crcc, ['checklist' => ['CQ_01' => ['a' => 'yes', 'r' => ''], 'CQ_02' => ['a' => 'no', 'r' => '']]]);

        $html = $this->actingAs($vsk)->get(route('vsk-calls.room', $call))->assertOk()
            ->assertSee('data-cl-ring', false)->assertSee('data-cl-all-yes', false)->assertSee('data-cl-next', false)->getContent();
        $this->assertStringContainsString('is-answered is-a-yes', $html);
        $this->assertStringContainsString('is-answered is-a-no', $html);
        $this->assertMatchesRegularExpression('~<b data-cl-count>2</b>~', $html);

        // saving is unchanged (the codes and the field names)
        $this->patch(route('vsk-calls.checklist', $call), ['cl' => ['CQ_03' => ['a' => 'na', 'r' => '']]], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('na', $call->fresh()->checklist['CQ_03']['a'] ?? null);
    }
}
