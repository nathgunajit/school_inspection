<?php

namespace Tests\Feature;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\Inspection;
use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 26-11-2026 performance: the main pages run a fixed number of queries, however many rows they show.
 *
 * Each budget is the count measured when the test was written plus a small margin. A page that starts loading a
 * relation per row (N+1) goes over it; LAZY_LOADING_CHECK=throw (phpunit.xml) catches the same thing per relation.
 * If a change really needs more queries, raise the number here and say why in ACTION.md.
 */
class QueryBudgetTest extends TestCase
{
    private const BUDGETS = [
        // measured 26-11-2026 (after the map chain and Today's Schools setting memos) + 2
        'dashboard cluster' => 30, // 14-12-2026 (round 22): +4 the fixture's Today's Schools now has its schools (every school was inspected recently, so the list used to stay empty; DailySchoolListService::addAuto() fills it), so the card's rows, schools and drafts load. 10-12-2026 (later): +1 Today's Schools "all done" check (DailySchoolListService::topUp(), one count), +1 Session & Office Hours row (SessionSetting: idle sign-out minutes, office hours; cached 5 min, the test cache is cold). 10-12-2026: +1 Today's video calls (the CRCC's calls of today, DashboardController). 09-12-2026: +1 VskCallsDue (Video Calls badge / call banner, VSK and CRCC only). 03-12-2026: +1 weekly off days (CalendarSetting, Holiday Calendar setting; was config)
        'dashboard district' => 19, // 10-12-2026: +1 Session & Office Hours row (SessionSetting, idle sign-out minutes; cached 5 min, the test cache is cold). 08-12-2026: +1 Inspection Schedules module switch (InspectionStartSetting::current(), memoized)
        'dashboard district programmer' => 36, // 05-12-2026 (later): the State Admin's layout (+ officers by level 1, the Top 10), measured 34 + 2; 04-12-2026: the graph dashboard over their district (measured 31 + 2; Pending approvals and the officer's own memos on top of the admin's)
        'dashboard block mis' => 33,           // 05-12-2026 (later): the State Admin's layout (+ officers by level, status donut, Top 10), measured 31 + 2; before: 04-12-2026: the same over their block (measured 28 + 2)
        'dashboard admin' => 34, // 10-12-2026: +1 Session & Office Hours row (SessionSetting: idle sign-out, office hours; cached 5 min, the test cache is cold). 08-12-2026: +1 Inspection Schedules module switch. 05-12-2026 (later): +1 the District / Block picker's district list (area-view-bar), measured 32; 05-12-2026: +2 officers by level (registered, started an inspection; DashboardCharts::officerLevels()), measured 31; // 04-12-2026: +1 the Monitoring status donut (in-progress schools; area bars, cluster coverage and the level donut reuse the Coverage rows), measured 27; // 03-12-2026 (later): one drill-down Top 10 (districts on page load) instead of three lists, measured 26; before: +3 Top 10 blocks (blocks with their district) and districts (measured 28); before: measured 25 after coverage by district, officers by level and the band chart were removed; before: 03-12-2026: graphs (+5: coverage by district 4, inspections by level / day 1; rating bands +2 when shown), -2 recent / drafts lists; later +6: 6-month trend 1, officers by level 2, top officers 2, no-internet by district 1; +2 clusters (cluster rows' block / district labels)
        'find school' => 17, // 16-12-2026 (round 59): +1 the CRCC extra-clusters map (User::clusterIds(), CrccExtraCluster::map(); cached forever, the test cache is cold). 10-12-2026: +1 Session & Office Hours row (SessionSetting: idle sign-out, office hours; cached 5 min, the test cache is cold). 09-12-2026: +1 VskCallsDue (Video Calls badge / call banner, VSK and CRCC only). 05-12-2026: +1 the deferred-join page (ids sorted alone, then the 25 rows with badges: 1.5 s → about 0.3 s state-wide); 04-12-2026: +1 the officer's district for the KML boundary (DistrictBoundaryService::urlForId); 01-12-2026: +2 for the start radius (Today's Schools ids, Coverage radius map), +1 Today's Schools module switch (menu)
        'my schools' => 13, // 10-12-2026: +1 Session & Office Hours row (SessionSetting: idle sign-out, office hours; cached 5 min, the test cache is cold). 09-12-2026: +1 VskCallsDue (Video Calls badge / call banner, VSK and CRCC only). 08-12-2026: +1 Inspection Schedules module switch (sidebar). 05-12-2026: the three tile counts are one query, the page a deferred join (was 12)
        'my inspections' => 13, // 10-12-2026: +1 Session & Office Hours row (SessionSetting: idle sign-out, office hours; cached 5 min, the test cache is cold). 09-12-2026: +1 VskCallsDue (Video Calls badge / call banner, VSK and CRCC only). 08-12-2026: +1 Inspection Schedules module switch (sidebar)
        'area inspections' => 15, // 10-12-2026: +1 Session & Office Hours row (SessionSetting: idle sign-out, office hours; cached 5 min, the test cache is cold). 08-12-2026: +1 Inspection Schedules module switch (sidebar). 03-12-2026: +1 Today / week / month cards, -1 "Schools inspected" tile removed
        'inspection report' => 23, // 10-12-2026: +1 Session & Office Hours row (SessionSetting: idle sign-out, office hours; cached 5 min, the test cache is cold). 09-12-2026: +1 VskCallsDue (Video Calls badge / call banner, VSK and CRCC only). 09-12-2026: +1 VSK follow-up notes (CRCC inspections only). 09-12-2026: +1 VSK verifications (CRCC inspections only; their items only when there is one)
        'map schools json' => 23,
        'map view' => 18,       // 05-12-2026 (user request "Map View load time"): the State Admin's page, measured 16 + 2
        'map areas json' => 17, // 05-12-2026: districts state-wide, measured 15 + 2
        'coverage report' => 12, // V15 (26-11-2026): +1, the alerts bell unread count (cached 60 s; the test cache is per request)
        'alerts' => 8, // 10-12-2026: +1 Session & Office Hours row (SessionSetting: idle sign-out, office hours; cached 5 min, the test cache is cold). 09-12-2026: +1 VskCallsDue (Video Calls badge / call banner, VSK and CRCC only). V15: the Alerts page (measured 4 + 2)
        'vsk clusters' => 22,    // 16-12-2026 (round 59): +1 the CRCC extra-clusters map (VskCrccs::withExtra(), CrccExtraCluster::map(); cached forever, the test cache is cold). 14-12-2026 (round 22): +1 the schools of the CRCC's Today's Schools, which the page now has (made after the response on the first view, PrepareTodayLists). 11-12-2026 (round 13): +1 the last completed call per CRCC (only run when there are completed calls; not in this fixture). 10-12-2026: +2 the CRCCs' Today's Schools (rows + schools, CrccTodaySchools) for the tile line and the popup, measured 17. 09-12-2026 (later): Clusters & CRCCs, the directory moved off the VSK Desk (blocks, clusters, CRCCs, stats, next calls, online, call badge)
        'vsk desk' => 22,        // 14-12-2026 (round 22): +1 the schools of the CRCC's Today's Schools, which the page now has (made after the response on the first view, PrepareTodayLists). 10-12-2026 (Desk redesign): +2 the CRCCs' Today's Schools (rows + schools), +1 this user's open calls (Reschedule instead of Video call), the near-school check reuses them; measured 19. 09-12-2026: the VSK Desk (blocks, clusters, CRCCs, stats, calls); later +1 VskCallsDue (Today's video calls, badge), measured 13 + 2; the "To verify" list (one query) fits; +1 who is online now (UserPresence, ordering); +1 Recent verifications with this month's count (one query, 09-12-2026 Desk redesign)
    ];

    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->first();
    }

    /** A few submitted inspections in the cluster, so lists have several rows (an N+1 would show). */
    private function submitted(User $officer, int $n = 3): Inspection
    {
        $last = null;
        foreach (School::where('cluster_id', $this->cluster->id)->orderBy('id')->take($n)->get() as $k => $school) {
            $last = $this->startInspection($officer, $school);
            $last->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_no' => 'QB/'.$last->id,
                'inspection_date' => today()->subDays($k)->toDateString()])->save();
        }

        return $last;
    }

    private function queries(User $user, string $url, bool $json = false): int
    {
        Cache::flush(); // a cold cache: the first visit of the minute
        $this->actingAs($user)->get($url); // warm the session / encrypted keys outside the count
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $res = $json ? $this->actingAs($user)->getJson($url) : $this->actingAs($user)->get($url);
        DB::disableQueryLog();
        $res->assertOk();

        if (getenv('QUERY_BUDGET_DUMP') && str_contains($url, getenv('QUERY_BUDGET_DUMP'))) { // list the queries of one page
            foreach (DB::getQueryLog() as $q) {
                fwrite(STDERR, "\n    ".substr($q['query'], 0, 150));
            }
        }

        return count(DB::getQueryLog());
    }

    private function assertBudget(string $page, int $count): void
    {
        $budget = self::BUDGETS[$page];
        if ($budget === 0 || getenv('QUERY_BUDGET_REPORT')) {
            fwrite(STDERR, sprintf("\n  query budget  %-20s %3d", $page, $count));
        }
        if ($budget > 0) {
            $this->assertLessThanOrEqual($budget, $count, "{$page}: {$count} queries, budget {$budget}");
        }
    }

    public function test_pages_stay_within_their_query_budget(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $district = $this->officer(UserLevel::District, $this->cluster);
        $admin = $this->admin();
        $last = $this->submitted($crcc);

        $this->assertBudget('dashboard cluster', $this->queries($crcc, route('dashboard')));
        $this->assertBudget('dashboard district', $this->queries($district, route('dashboard')));
        $this->assertBudget('dashboard admin', $this->queries($admin, route('dashboard')));
        $this->assertBudget('dashboard district programmer', $this->queries($this->districtProgrammer($this->cluster), route('dashboard')));
        $this->assertBudget('dashboard block mis', $this->queries($this->blockMis($this->cluster), route('dashboard')));
        $this->assertBudget('find school', $this->queries($crcc, route('schools.index', ['q' => 'a'])));
        $this->assertBudget('my schools', $this->queries($crcc, route('schools.mine')));
        $this->assertBudget('my inspections', $this->queries($crcc, route('inspections.mine')));
        $this->assertBudget('area inspections', $this->queries($district, route('inspections.area')));
        $this->assertBudget('inspection report', $this->queries($crcc, route('inspections.show', $last)));
        $this->assertBudget('map schools json', $this->queries($district, route('map.schools', ['cluster' => $this->cluster->id]), true));
        $this->assertBudget('map view', $this->queries($admin, route('map.index')));
        $this->assertBudget('map areas json', $this->queries($admin, route('map.areas', 'district'), true));
        $this->assertBudget('coverage report', $this->queries($district, route('reports.coverage')));
        $this->assertBudget('alerts', $this->queries($crcc, route('alerts.index')));
        $this->assertBudget('vsk desk', $this->queries($this->officer(UserLevel::Vsk, $this->cluster), route('vsk.desk')));
        $this->assertBudget('vsk clusters', $this->queries($this->officer(UserLevel::Vsk, $this->cluster), route('vsk.clusters')));
    }
}
