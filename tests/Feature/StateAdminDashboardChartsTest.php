<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\Inspection;
use App\Models\School;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** 03-12-2026: the State Admin dashboard shows graphs instead of "Recent submissions" / "Continue where you left off". */
class StateAdminDashboardChartsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-20 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function inspection(School $s, User $officer, string $date, string $status = 'submitted', ?array $band = null): Inspection
    {
        $i = Inspection::create([
            'officer_id' => $officer->id, 'school_id' => $s->id, 'inspection_date' => $date, 'started_at' => $date.' 09:00:00',
            'submitted_at' => $status === 'submitted' ? $date.' 11:00:00' : null,
            'district_id' => $s->district_id, 'block_id' => $s->block_id, 'cluster_id' => $s->cluster_id,
            'state_code' => '18', 'district_code' => 'D', 'block_code' => 'B', 'cluster_code' => 'C',
            'status' => $status, 'questionnaire_version' => 2,
        ]);
        if ($band) {
            DB::table('inspection_ratings')->insert(['inspection_id' => $i->id, 'scheme_id' => app(\App\Services\RatingService::class)->activeScheme()->id,
                'obtained' => $band[2], 'applicable' => 100, 'score_percent' => $band[2], 'band' => $band[0], 'color' => $band[1],
                'sections' => '[]', 'details' => '[]', 'strengths' => '[]', 'weaknesses' => '[]', 'calculated_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }

        return $i;
    }

    public function test_state_admin_sees_the_graphs_not_the_lists(): void
    {
        config(['inspection.rating.display' => true]);
        $cluster = Cluster::orderBy('id')->first();
        [$s1, $s2, $s3] = School::where('cluster_id', $cluster->id)->orderBy('id')->take(3)->get()->all();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $block = $this->officer(UserLevel::Block, $cluster);
        $district = $this->officer(UserLevel::District, $cluster);

        $this->inspection($s1, $crcc, '2026-11-03', 'submitted', ['Excellent', 'green', 95]);
        $this->inspection($s2, $crcc, '2026-11-03', 'submitted', ['Good', 'yellow', 65]);
        $this->inspection($s1, $block, '2026-11-18');
        $this->inspection($s3, $district, '2026-11-20');
        $this->inspection($s2, $block, '2026-11-19', 'draft');   // a draft: not counted
        $this->inspection($s3, $crcc, '2026-10-30');             // last month: not counted

        $admin = $this->admin();
        $res = $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertSee('data-admin-charts', false)
            ->assertSee('Coverage by district')->assertSee('Inspections per day')->assertSee('Rating bands')->assertSee('Inspections by level')
            ->assertDontSee('Recent submissions')->assertDontSee('Continue where you left off');
        foreach (['dash-coverage', 'dash-days', 'dash-bands', 'dash-levels'] as $chart) {
            $res->assertSee('data-chart="'.$chart.'"', false);
        }

        $ch = $res->viewData('charts');
        $this->assertSame(4, $ch['total']);
        $this->assertSame(['state' => 0, 'district' => 1, 'block' => 1, 'cluster' => 2], $ch['levels']);
        $this->assertCount(20, $ch['days'], '1st to today');
        $days = collect($ch['days'])->mapWithKeys(fn ($d) => [$d['date']->format('j') => $d['value']]);
        $this->assertSame([2, 1, 1, 0], [$days[3], $days[18], $days[20], $days[19]]);
        $this->assertSame(2, $ch['bands']['rated']);
        $this->assertSame(80.0, $ch['bands']['avg']);
        $bands = collect($ch['bands']['list'])->pluck('count', 'label');
        $this->assertSame([1, 1, 0], [$bands['Excellent'], $bands['Good'], $bands['Unsatisfactory']]);

        // coverage by district = the Coverage Report's own figure (3 schools of the district inspected this month)
        $row = $ch['coverage']->firstWhere('id', $cluster->block->district_id);
        $this->assertSame(3, $row['inspected']);
        $report = $this->get(route('reports.coverage'))->viewData('rows')->firstWhere('id', $cluster->block->district_id);
        $this->assertSame($report['pct'], $row['pct']);
    }

    public function test_ratings_hidden_and_officers_keep_their_lists(): void
    {
        config(['inspection.rating.display' => false]);
        $admin = $this->admin();
        $res = $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertDontSee('data-chart="dash-bands"', false)
            ->assertSee('No inspection submitted this month yet.');
        $this->assertNull($res->viewData('charts')['bands']);

        $crcc = $this->officer(UserLevel::Cluster, Cluster::orderBy('id')->first());
        $res = $this->actingAs($crcc)->get(route('dashboard'))->assertOk()
            ->assertSee('Recent submissions')->assertSee('Continue where you left off')->assertDontSee('data-admin-charts', false);
        $this->assertNull($res->viewData('charts'));
    }
}
