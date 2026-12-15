<?php

namespace Tests\Feature;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Models\AuditLog;
use App\Models\Cluster;
use App\Models\DailySchoolList;
use App\Models\School;
use App\Support\CrccTodaySchools;
use Tests\TestCase;

/** Round 36 (15-12-2026): Inactive / Closed schools are not shown on Today's Schools or in any report. */
class RoundThirtySixTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
        $base = School::where('cluster_id', $this->cluster->id)->orderBy('id')->firstOrFail();
        foreach ([1, 2] as $n) {
            $base->replicate()->fill(['udise_code' => '1899999998'.$n, 'name' => 'Extra School '.$n, 'status' => 'active'])->save();
        }
        \App\Models\CalendarSetting::current()->update(['weekly_off' => []]);
    }

    public function test_a_closed_or_inactive_school_leaves_todays_list_and_its_place_is_filled(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $this->actingAs($crcc)->get(route('today.index'))->assertOk();
        $rows = DailySchoolList::where('officer_id', $crcc->id)->where('list_date', today()->toDateString())->orderBy('position')->with('school')->get();
        $this->assertCount(2, $rows);
        [$closed, $inactive] = [$rows[0]->school, $rows[1]->school];
        $closed->update(['status' => 'closed']);
        $inactive->update(['status' => 'inactive']);

        $res = $this->actingAs($crcc)->get(route('today.index'))->assertOk()
            ->assertDontSee($closed->name)->assertDontSee($inactive->name);
        $now = DailySchoolList::where('officer_id', $crcc->id)->where('list_date', today()->toDateString())->with('school')->get();
        $this->assertFalse($now->pluck('school_id')->contains($closed->id));
        $this->assertTrue($now->isNotEmpty() && $now->every(fn ($r) => $r->school->status === 'active'), 'places filled with active schools');
        $this->assertSame(1, AuditLog::where('action', 'daily_list_inactive_removed')->count());

        // the VSK view of the CRCC's list
        $vskRows = CrccTodaySchools::for([$crcc->id])->get($crcc->id) ?? collect();
        $this->assertNotEmpty($vskRows);
        $this->assertEmpty(array_intersect($vskRows->pluck('school_id')->all(), [$closed->id, $inactive->id]));
    }

    public function test_inspections_of_closed_schools_leave_the_reports_but_stay_reachable(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $schools = School::where('cluster_id', $this->cluster->id)->where('status', 'active')->orderBy('id')->take(2)->get();
        $done = [];
        foreach ($schools as $k => $s) {
            $done[$k] = $this->startInspection($crcc, $s);
            $done[$k]->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_no' => 'R36/'.$k])->save();
        }
        $block = $this->officer(UserLevel::Block, $this->cluster);

        $this->actingAs($block)->get(route('inspections.area'))->assertOk()->assertSee('R36/0')->assertSee('R36/1');
        $schools[0]->update(['status' => 'closed']);
        \App\Services\DashboardStats::flush();

        $this->actingAs($block)->get(route('inspections.area'))->assertOk()->assertDontSee('R36/0')->assertSee('R36/1');
        $this->actingAs($crcc)->get(route('inspections.mine'))->assertOk()->assertDontSee('R36/0')->assertSee('R36/1');
        $stats = $this->actingAs($crcc)->get(route('dashboard'))->assertOk()->viewData('stats');
        $this->assertSame(1, $stats['today']);
        $this->assertSame(1, $stats['schools_inspected_month']);

        // still reachable by its own link
        $this->actingAs($crcc)->get(route('inspections.show', $done[0]))->assertOk();

        $schools[1]->update(['status' => 'inactive']);
        \App\Services\DashboardStats::flush();
        $this->actingAs($block)->get(route('inspections.area'))->assertOk()->assertDontSee('R36/1');
    }
}
