<?php

namespace Tests\Feature;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Models\Block;
use App\Models\Cluster;
use App\Models\DailySchoolList;
use App\Models\School;
use Tests\TestCase;

/**
 * 10-12-2026 (user request, round 11): Today's Schools is a real table (columns aligned in every row); Clusters & CRCCs
 * show the schools and the unique schools visited this month; VER_14 stands out with coloured options.
 */
class VskRoundElevenTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
    }

    public function test_todays_schools_is_a_fixed_table(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        DailySchoolList::create(['officer_id' => $crcc->id, 'list_date' => today()->toDateString(), 'school_id' => $this->schoolIn($this->cluster)->id,
            'position' => 1, 'reason' => 'not_inspected', 'source' => 'auto', 'status' => 'pending']);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $html = $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->getContent();
        $from = strpos($html, 'id="vsk-today-schools"');
        $list = substr($html, $from, strpos($html, '</table>', $from) - $from);
        $this->assertStringContainsString('<table class="vsk-tsl-table">', $list);
        $this->assertStringContainsString('<colgroup>', $list);
        $this->assertSame(5, substr_count($list, '<th scope="col"'));
        $this->assertStringContainsString('<tr class="vsk-tsl-row', $list);
        $this->assertSame(5, substr_count($list, '<td class="vsk-tsl-'), 'one row, five cells');
    }

    public function test_clusters_show_schools_and_unique_schools_visited(): void
    {
        $schools = School::where('cluster_id', $this->cluster->id)->where('status', 'active')->get();
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $first = $this->startInspection($crcc, $schools->first());
        // a second inspection of the same school (submitted, earlier this month) still counts the school once
        if (now()->day > 1) {
            $first->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_no' => 'SI/T/'.$first->id])->save();
            $again = $first->replicate(['inspection_no']);
            $again->forceFill(['inspection_date' => now()->startOfMonth()->toDateString(), 'status' => InspectionStatus::Draft, 'submitted_at' => null])->save();
        }
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $all = School::query()->where('status', 'active')->whereIn('cluster_id', Cluster::query()->whereIn('block_id',
            Block::where('district_id', Block::whereKey($this->cluster->block_id)->value('district_id'))->pluck('id'))->pluck('id'))->count();
        $html = $this->actingAs($vsk)->get(route('vsk.clusters'))->assertOk()->assertSee('vsk-clsum-figs is-3', false)->getContent(); // 14-12-2026 (round 25): one summary card
        $this->assertMatchesRegularExpression('/<b>'.$all.'<\/b><span>Schools<\/span>/', $html);
        $this->assertMatchesRegularExpression('/Coverage<\/span><b>'.round(100 / $all).'%<\/b>/', $html); // round 15: Visited → Coverage %
        $this->assertStringContainsString('1<span>/'.$schools->count().'</span></b>', $html);
        $this->assertMatchesRegularExpression('/Coverage<\/span><span>(<i [^>]*><\/i>)?Visits/', $html); // 11-12-2026 (round 15): column heads
    }

    public function test_the_overall_satisfaction_question_stands_out(): void
    {
        $i = $this->startInspection($this->officer(UserLevel::Cluster, $this->cluster), $this->schoolIn($this->cluster));
        $i->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_no' => 'SI/T/'.$i->id])->save();
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $html = $this->actingAs($vsk)->get(route('verifications.edit', $i))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/class="vf-question q-block[^"]*is-key" data-vf-extra="VER_14"/', $html);
        foreach (['tone-good', 'tone-mid', 'tone-bad'] as $tone) { // round 14: wizard choice colours
            $this->assertStringContainsString('class="'.$tone.'" for="vx-VER_14-', $html);
        }
    }
}
