<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\DailySchoolList;
use App\Models\VskCall;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 11-12-2026 (round 17, user requests): Clusters & CRCCs figures (Blocks with more than one district, Clusters, Registered
 * CRCCs, Schools, Coverage, Video call %) in tabs Total | each district, no Not inspected; Today's Schools rows always
 * coloured (st-todo / st-skip).
 */
class VskRoundSeventeenTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
    }

    private function pane(string $html, string $key): string
    {
        $from = strpos($html, 'id="vsk-scope-'.$key.'"');
        $this->assertNotFalse($from, "pane $key");

        return substr($html, $from, strpos($html, '</section>', $from) - $from);
    }

    public function test_clusters_figures_have_district_tabs_and_a_video_call_percentage(): void
    {
        $districtId = $this->cluster->block->district_id;
        $other = Cluster::query()->whereHas('block', fn ($q) => $q->where('district_id', '!=', $districtId))->orderBy('id')->first();
        if (! $other) {
            $this->markTestSkipped('needs a cluster in a second district');
        }
        $a = $this->officer(UserLevel::Cluster, $this->cluster);
        $this->officer(UserLevel::Cluster, $other);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        DB::table('vsk_districts')->insert(['user_id' => $vsk->id, 'district_id' => $other->block->district_id, 'created_at' => now(), 'updated_at' => now()]);
        VskCall::create(['vsk_user_id' => $vsk->id, 'crcc_user_id' => $a->id, 'scheduled_at' => now()->subHour(), 'room' => VskCall::newRoom(),
            'platform' => 'jitsi', 'status' => VskCall::COMPLETED, 'created_by' => $vsk->id]);

        $html = $this->actingAs($vsk)->get(route('vsk.clusters'))->assertOk()->assertSee('vsk-cl-scope-tabs', false)
            ->assertSee('<span>Blocks</span>', false)->assertSee('<span>Registered CRCCs</span>', false)->assertSee('<span>Clusters</span>', false)
            ->assertSee('<span>Schools</span>', false)->assertDontSee('Not inspected')->getContent();
        $this->assertStringContainsString($this->cluster->block->district->label, $html);
        $this->assertStringContainsString($other->block->district->label, $html);
        // Total: 1 of 2 CRCCs called; the first district 1 of 1; the other 0 of 1
        // 14-12-2026 (round 25): one summary card, the % in the bar head and the plain line under it
        $this->assertStringContainsString('Video calls</span><b>50%</b>', $this->pane($html, 'all'));
        $this->assertStringContainsString('1 of 2 CRCCs on a video call', $this->pane($html, 'all'));
        $this->assertStringContainsString('Video calls</span><b>100%</b>', $this->pane($html, 'd'.$districtId));
        $this->assertStringContainsString('1 of 1 CRCCs on a video call', $this->pane($html, 'd'.$districtId));
        $this->assertStringContainsString('Video calls</span><b>0%</b>', $this->pane($html, 'd'.$other->block->district_id));
        $this->assertStringContainsString('0 of 1 CRCCs on a video call', $this->pane($html, 'd'.$other->block->district_id));
        $this->assertStringNotContainsString('?show=novisit', $html);
    }

    public function test_one_district_has_no_tabs_and_no_blocks_tile(): void
    {
        $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $this->actingAs($vsk)->get(route('vsk.clusters'))->assertOk()->assertDontSee('vsk-cl-scope-tabs', false)
            ->assertDontSee('<span>Blocks</span>', false)->assertSee('vsk-clsum-figs is-3', false)->assertSee('0 of 1 CRCCs on a video call');
    }

    /** 14-12-2026 (round 21): only live / at school / inspecting rows are coloured; a school to visit is a plain row. */
    public function test_a_school_to_visit_with_the_crcc_offline_is_a_plain_row(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $school = $this->schoolIn($this->cluster);
        DailySchoolList::create(['officer_id' => $crcc->id, 'list_date' => today()->toDateString(), 'school_id' => $school->id,
            'position' => 1, 'reason' => 'not_inspected', 'source' => 'auto', 'status' => 'pending']);
        \Illuminate\Support\Facades\Cache::flush();
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $html = $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->assertSee('To visit')->assertDontSee('sw st-skip', false)->assertSee('sw st-insp', false)->getContent();
        $from = strpos($html, 'id="vsk-today-schools"');
        $this->assertMatchesRegularExpression('/<tr class="vsk-tsl-row\s+"/', substr($html, $from));
        $this->assertStringNotContainsString('st-todo', substr($html, $from));
    }
}
