<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\User;
use App\Models\VskCall;
use Tests\TestCase;

/**
 * 10-12-2026 (user request, round 5): the VSK user's call list with filters, the Clusters & CRCCs header, the schedule
 * popup in steps, the dashboard headings without hint lines.
 */
class VskRoundFiveTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
    }

    private function makeCall(User $vsk, User $crcc, array $x = []): VskCall
    {
        return VskCall::create($x + ['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'scheduled_at' => now(),
            'room' => VskCall::newRoom(), 'platform' => 'jitsi', 'status' => VskCall::SCHEDULED, 'created_by' => $vsk->id]);
    }

    public function test_the_vsk_user_lists_their_calls_with_filters(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $school = $this->schoolIn($this->cluster);
        $this->makeCall($vsk, $crcc, ['school_id' => $school->id, 'outcome' => 'About the school']);
        $this->makeCall($vsk, $crcc, ['outcome' => 'A general talk']);

        $this->actingAs($vsk)->get(route('reports.vsk-calls'))->assertOk()->assertSee('My calls')->assertSee('About the school')->assertSee('A general talk')
            ->assertDontSee('name="stage"', false)->assertDontSee('name="result"', false)->assertSee('name="q"', false); // 14-12-2026 (round 24, V17): Call about / Verification removed, the school search stays
        $this->get(route('reports.vsk-calls', ['stage' => 'general']))->assertOk()->assertViewHas('kpi', fn ($k) => $k['calls'] === 2); // both have no stage
        $this->get(route('reports.vsk-calls', ['q' => $school->udise_code]))->assertOk()->assertSee('About the school')->assertDontSee('A general talk');
        $this->get(route('reports.vsk-calls', ['result' => 'none']))->assertOk()->assertViewHas('kpi', fn ($k) => $k['calls'] === 0);

        // the State Admin: figures only, the filters are not read
        $this->actingAs($this->admin())->get(route('reports.vsk-calls', ['q' => $school->udise_code]))->assertOk()
            ->assertDontSee('My calls')->assertDontSee('name="q"', false)->assertViewHas('kpi', fn ($k) => $k['calls'] === 2);
    }

    public function test_clusters_header_and_the_schedule_popup_steps(): void
    {
        $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $html = $this->actingAs($vsk)->get(route('vsk.clusters'))->assertOk()
            ->assertSee('<span>Registered CRCCs</span>', false)->assertSee('<span>Clusters</span>', false)->assertDontSee('not inspected') /* 11-12-2026 (round 17): Not inspected removed */ /* round 10: counted by school */ /* 10-12-2026 (round 6): short tile labels */->assertSee('vsk-block-head', false)
            ->assertSee('Schedule a video call')->assertSee('data-vsk-at-box', false)->assertSee('data-vsk-meet-box', false)->getContent();
        foreach (['name="with"', 'name="school"', 'name="when" value="later"', 'name="when" value="now"', 'name="scheduled_at"', 'name="agenda"', 'name="meet_url"'] as $f) {
            $this->assertStringContainsString($f, $html);
        }
        $this->assertStringNotContainsString('tap a block to open it', $html);
    }
}
