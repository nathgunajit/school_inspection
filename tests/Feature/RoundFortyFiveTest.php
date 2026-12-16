<?php

namespace Tests\Feature;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Enums\UserStatus;
use App\Models\Cluster;
use App\Models\Inspection;
use App\Models\InspectionRating;
use App\Models\School;
use App\Models\User;
use App\Services\DashboardComparison;
use Tests\TestCase;

/**
 * 15-12-2026 (round 45, user requests): the State Admin on the login page's demo list, registered users on the dashboard
 * (Users after Clusters, a Registered users card), and the comparison cards (coverage ring, inspections by officer
 * level, rating bands, area-wise table).
 */
class RoundFortyFiveTest extends TestCase
{
    public function test_login_demo_list_shows_the_state_admin_without_a_password(): void
    {
        $admin = $this->admin();
        $this->officer(UserLevel::Cluster, null, ['mobile' => '9000000031', 'name' => 'Arjun Demo']);
        config(['inspection.demo_logins' => true]);

        $html = $this->get(route('login'))->assertOk()
            ->assertSee('data-demo-admin', false)->assertSee($admin->name)->assertSee('State Administrator')
            ->assertSee('Password for officers')
            ->assertSeeInOrder(['State Admin', 'Arjun Demo'])
            ->getContent();
        $this->assertStringNotContainsString((string) config('inspection.admin.password', 'Admin@12345'), $html);
        $this->assertStringNotContainsString('Admin@12345', $html);

        config(['inspection.demo_logins' => false]);
        $this->get(route('login'))->assertOk()->assertDontSee('data-demo-admin', false);
    }

    public function test_dashboard_counts_registered_users_by_level_and_shows_users_after_clusters(): void
    {
        $admin = $this->admin();
        $cluster = Cluster::orderBy('id')->firstOrFail();
        $this->officer(UserLevel::Cluster, $cluster);
        $this->officer(UserLevel::Cluster, $cluster, ['status' => UserStatus::Pending]);

        $users = app(DashboardComparison::class)->for($admin, 'month')['users'];
        $this->assertSame(['state', 'district', 'block', 'cluster', 'vsk'], array_keys($users['levels']));
        $cl = User::where('level', UserLevel::Cluster);
        $this->assertSame((clone $cl)->whereIn('status', [UserStatus::Active, UserStatus::Locked])->count(), $users['levels']['cluster']['active']);
        $this->assertSame((clone $cl)->where('status', UserStatus::Pending)->count(), $users['levels']['cluster']['pending']);
        $this->assertGreaterThanOrEqual(1, $users['levels']['cluster']['pending']);
        $this->assertSame(User::where('level', '!=', UserLevel::StateAdmin)->count(), $users['total']);

        $html = $this->actingAs($admin)->get(route('dashboard', ['full' => 1]))->assertOk()
            ->assertSee('data-users-total', false)->assertSee('Registered users')->getContent();
        $strip = substr($html, strpos($html, 'data-area-totals'));
        $this->assertLessThan(strpos($strip, '<small>Users</small>'), strpos($strip, '<small>Clusters</small>'));

        // a Block MIS: their block's Block and Cluster officers only
        $mis = $this->blockMis($cluster);
        $mine = app(DashboardComparison::class)->for($mis, 'month')['users'];
        $this->assertSame(['block', 'cluster'], array_keys($mine['levels']));
        $this->assertSame(User::where('level', UserLevel::Cluster)->whereHas('currentJurisdiction', fn ($q) => $q->where('block_id', $cluster->block_id))->count(),
            $mine['levels']['cluster']['total']);
    }

    public function test_comparison_cards_compare_this_month_with_last_month(): void
    {
        $cluster = Cluster::orderBy('id')->firstOrFail();
        $school = $this->schoolIn($cluster);
        $dp = $this->districtProgrammer($cluster);
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $bo = $this->officer(UserLevel::Block, $cluster);
        $scheme = app(\App\Services\RatingService::class)->activeScheme();
        $rate = fn (Inspection $i, string $color, string $band) => InspectionRating::create(['inspection_id' => $i->id, 'scheme_id' => $scheme->id,
            'score_percent' => 50, 'band' => $band, 'color' => $color, 'sections' => [], 'details' => [], 'strengths' => [], 'weaknesses' => [], 'calculated_at' => now()]);
        $submit = fn (Inspection $i, $date) => $i->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_date' => $date])->save();

        // last month: the CRCC (rated red); this month: the CRCC (rated green) and a Block officer
        $old = $this->startInspection($crcc, $school);
        $submit($old, today()->subMonthNoOverflow()->startOfMonth()->toDateString());
        $rate($old, 'red', 'Unsatisfactory');
        $now = $this->startInspection($crcc, $school);
        $this->assertNotSame($old->id, $now->id);
        $submit($now, today()->toDateString());
        $rate($now, 'green', 'Excellent');
        $submit($this->startInspection($bo, $school), today()->toDateString());

        $cp = app(DashboardComparison::class)->for($dp, 'month');

        // round 47 (15-12-2026, user request "report graphs removed"): no officer-level, rating-band or coverage figures
        foreach (['byLevel', 'bands', 'coverage', 'top10', 'per100'] as $gone) {
            $this->assertArrayNotHasKey($gone, $cp);
        }

        $this->assertSame('block', $cp['areaTable']['kind']);
        $row = collect($cp['areaTable']['rows'])->firstWhere('name', $cluster->block->label);
        $schools = School::where('status', 'active')->where('block_id', $cluster->block_id)->count();
        $this->assertSame($schools, $row['schools']);
        $this->assertSame(1, $row['inspected']);
        $this->assertSame(round(100 / $schools, 1), $row['pct']);
        $this->assertSame(0.0, $row['change']); // one school both months

        $this->actingAs($dp)->get(route('dashboard', ['full' => 1]))->assertOk()
            ->assertDontSee('data-dash-coverage', false)->assertDontSee('data-dash-bylevel', false)->assertDontSee('data-dash-bands', false)->assertDontSee('Rating bands')
            ->assertSee('data-dash-area-table', false)->assertSee('Block-wise comparison')->assertSee($cluster->block->label);
    }

    /** Round 46: the CRCC visits card says in words how many CRCCs went out and draws one column per 0 / 1 / 2 / 3+. */
    public function test_crcc_visits_card_explains_the_day_with_a_sentence_ring_and_columns(): void
    {
        $cluster = Cluster::whereHas('schools', fn ($q) => $q->where('status', 'active'), '>=', 2)->orderBy('id')->firstOrFail();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        foreach (School::where('cluster_id', $cluster->id)->where('status', 'active')->orderBy('id')->take(2)->get() as $s) {
            $this->startInspection($crcc, $s); // two schools today (drafts count)
        }
        $mis = $this->blockMis($cluster);

        $res = $this->actingAs($mis)->get(route('dashboard', ['full' => 1]))->assertOk();
        $v = $res->viewData('compare')['visits'];
        $this->assertSame([1, 2, 1], [$v['visited'], $v['schools'], $v['counts']['2']]);
        $res->assertSee('data-dash-visits', false)
            ->assertSee('Number of Schools Visited by CRCCs per Day')->assertSee('More than 2')
            ->assertSee('Today, <b>1</b> of <b>'.$v['total'].'</b> CRCCs', false)
            ->assertSee('<b>2</b> schools in all.', false)
            ->assertSeeInOrder(['dv-col is-none', 'dv-col is-one', 'dv-col is-two', 'dv-col is-more'], false)
            ->assertSee('CRCC visited')
            ->assertDontSee('@if', false);
    }
}
