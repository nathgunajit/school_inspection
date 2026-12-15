<?php

namespace Tests\Feature;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\School;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Round 35 (15-12-2026): every officer dashboard shows the unique schools inspected Today / This week / This month
 * (no all-time Submitted tile).
 */
class RoundThirtyFiveTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_tiles_count_unique_schools_today_this_week_and_this_month(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-16 11:00')); // Wednesday; the week starts Mon 14-12
        $cluster = Cluster::orderBy('id')->first();
        $officer = $this->officer(UserLevel::Cluster, $cluster);
        $schools = School::where('cluster_id', $cluster->id)->where('status', 'active')->orderBy('id')->take(3)->get();
        $this->assertCount(3, $schools);

        // school A twice this week (counted once), B earlier this month, C last month
        foreach ([[0, '2026-12-14'], [0, '2026-12-16'], [1, '2026-12-05'], [2, '2026-11-20']] as [$s, $date]) {
            $this->startInspection($officer, $schools[$s])
                ->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_date' => $date])->save();
        }

        $res = $this->actingAs($officer)->get(route('dashboard'))->assertOk();
        $stats = $res->viewData('stats');
        $this->assertSame([1, 1, 2], [$stats['today'], $stats['week'], $stats['month']]);

        $res->assertSee('<span class="kpi-label">This week</span>', false)
            ->assertSee('<span class="kpi-label">This month</span>', false)
            ->assertSee('schools inspected')
            ->assertDontSee('<span class="kpi-label">Submitted</span>', false)
            ->assertSee(e(route('inspections.mine', ['from' => '2026-12-14', 'to' => '2026-12-16'])), false)
            ->assertSee(e(route('inspections.mine', ['from' => '2026-12-01', 'to' => '2026-12-16'])), false);
    }

    public function test_every_officer_level_gets_the_same_tiles(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        foreach ([UserLevel::Block, UserLevel::District, UserLevel::State] as $level) {
            $this->actingAs($this->officer($level, $cluster))->get(route('dashboard'))->assertOk()
                ->assertSee('<span class="kpi-label">This week</span>', false)
                ->assertDontSee('<span class="kpi-label">Submitted</span>', false);
        }
    }
}
