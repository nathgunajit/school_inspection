<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use Tests\TestCase;

/**
 * 15-12-2026 (round 47, user requests): Rating bands and the report graphs (main chart, coverage ring, officer levels,
 * Top 10) off the dashboard; the area-wise comparison full width with every row and no inner scroll; Sign out at the
 * bottom of the sidebar.
 */
class RoundFortySevenTest extends TestCase
{
    public function test_dashboard_keeps_only_the_tiles_area_table_crcc_visits_and_users(): void
    {
        $cluster = Cluster::orderBy('id')->firstOrFail();
        foreach ([$this->admin(), $this->districtProgrammer($cluster), $this->blockMis($cluster)] as $viewer) {
            $res = $this->actingAs($viewer)->get(route('dashboard', ['full' => 1]))->assertOk()
                ->assertSeeInOrder(['data-area-totals', 'Schools inspected', 'data-dash-visits', 'data-dash-users', 'data-dash-area-table'], false); // round 48: the table after visits + users
            foreach (['data-chart="dash-compare"', 'data-dash-coverage', 'data-dash-bylevel', 'data-dash-bands', 'Rating bands', 'Top 10 by inspections', 'Last 12 months'] as $gone) {
                $res->assertDontSee($gone, false);
            }
            $html = $res->getContent();
            $table = substr($html, strpos($html, 'data-dash-area-table'), 4000);
            $this->assertStringNotContainsString('table-responsive', $table, 'no inner scroll');
            $this->assertStringNotContainsString('Showing 40 of', $html);
            $this->assertStringContainsString('data-label="Inspected"', $html, 'phone captions');
        }
    }

    public function test_area_table_lists_every_area(): void
    {
        $cp = $this->actingAs($this->admin())->get(route('dashboard', ['full' => 1]))->assertOk()->viewData('compare');
        $rows = $cp['areaTable']['rows'];
        $this->assertNotEmpty($rows);
        $html = $this->get(route('dashboard', ['full' => 1]))->getContent();
        foreach ($rows as $r) {
            $this->assertStringContainsString(e($r['name']), $html);
        }
    }

    public function test_sidebar_has_sign_out_at_the_bottom(): void
    {
        $cluster = Cluster::orderBy('id')->firstOrFail();
        foreach ([$this->admin(), $this->officer(UserLevel::Cluster, $cluster)] as $u) {
            $html = $this->actingAs($u)->get(route('profile'))->assertOk()->getContent();
            $aside = substr($html, strpos($html, '<aside class="app-sidebar"'));
            $aside = substr($aside, 0, strpos($aside, '</aside>'));
            $this->assertStringContainsString('class="sidebar-signout" data-si-signout', $aside);
            $this->assertStringContainsString('action="'.route('logout').'"', $aside);
            // after the menu, before the Government of Assam footer
            $this->assertGreaterThan(strpos($aside, '</nav>'), strpos($aside, 'sidebar-signout'));
            $this->assertLessThan(strpos($aside, 'sidebar-note'), strpos($aside, 'sidebar-signout'));
        }
    }
}
