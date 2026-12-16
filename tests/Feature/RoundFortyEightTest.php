<?php

namespace Tests\Feature;

use App\Models\Cluster;
use Tests\TestCase;

/**
 * 15-12-2026 (round 48, user request): the dashboard's area-wise comparison is name A→Z by default, every heading sorts
 * (arrows, table-sort.js), the rows carry coloured badges, the list scrolls in a fixed height, and it comes after the
 * CRCC visits of a day and the registered users.
 */
class RoundFortyEightTest extends TestCase
{
    public function test_area_rows_are_in_name_order_by_default(): void
    {
        $cluster = Cluster::orderBy('id')->firstOrFail();
        foreach ([$this->admin(), $this->districtProgrammer($cluster)] as $viewer) {
            $names = array_column($this->actingAs($viewer)->get(route('dashboard', ['full' => 1]))->assertOk()->viewData('compare')['areaTable']['rows'], 'name');
            $this->assertNotEmpty($names);
            $sorted = $names;
            usort($sorted, 'strnatcasecmp');
            $this->assertSame($sorted, $names);
        }
    }

    public function test_table_is_sortable_coloured_and_scrolls_in_a_fixed_height(): void
    {
        $html = $this->actingAs($this->admin())->get(route('dashboard', ['full' => 1]))->assertOk()->getContent();
        $table = substr($html, strpos($html, 'data-dash-area-table'));
        $this->assertStringContainsString('data-sort-table', $table);
        $this->assertStringContainsString('class="dat-scroll"', $table);
        foreach (['name', 'schools', 'inspected', 'pct', 'change', 'calls'] as $k) {
            $this->assertStringContainsString('data-sort-key="'.$k.'"', $table);
            $this->assertStringContainsString('data-k="'.$k.'"', $table);
        }
        $this->assertMatchesRegularExpression('/aria-sort="ascending"><button type="button" class="dat-sort is-asc" data-sort-key="name"/', $table);
        $this->assertSame(5, substr_count(substr($table, 0, strpos($table, '</thead>')), 'aria-sort="none"'));
        $this->assertStringContainsString('class="dat-c0"', $table);
        $this->assertMatchesRegularExpression('/dat-cov is-(low|mid|good|top)/', $table);
    }

    public function test_area_table_comes_after_crcc_visits_and_users(): void
    {
        $cluster = Cluster::orderBy('id')->firstOrFail();
        foreach ([$this->admin(), $this->districtProgrammer($cluster), $this->blockMis($cluster)] as $viewer) {
            $this->actingAs($viewer)->get(route('dashboard', ['full' => 1]))->assertOk()
                ->assertSeeInOrder(['data-dash-visits', 'data-dash-users', 'data-dash-area-table'], false);
        }
    }
}
