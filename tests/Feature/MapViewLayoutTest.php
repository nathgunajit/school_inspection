<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use Tests\TestCase;

/** 04-12-2026 (user request): Map View without the sidebar (Menu + Home in the top bar) and a filter bar above the map. */
class MapViewLayoutTest extends TestCase
{
    public function test_map_page_has_no_sidebar_but_menu_home_and_filter_bar(): void
    {
        $this->actingAs($this->officer(UserLevel::Block))->get(route('map.index'))->assertOk()
            ->assertSee('class="page-no-sidebar"', false)
            ->assertSee('data-toggle-sidebar', false)
            ->assertSee('data-home-link', false)
            ->assertSee('href="'.route('dashboard').'" class="btn btn-light topbar-nav-btn"', false)
            ->assertDontSee('data-sidebar-mini', false)
            ->assertDontSee("classList.add('sidebar-mini')", false)
            ->assertSeeInOrder(['map-filterbar', 'id="fDistrict"', 'id="fBlock"', 'id="fCluster"', 'id="fSchool"', 'id="fOfficer"', 'id="fFrom"', 'id="fTo"', 'id="fReset"', 'id="map"'], false)
            ->assertSee('Show legend');
    }

    public function test_other_pages_keep_the_sidebar(): void
    {
        $this->actingAs($this->officer(UserLevel::Block))->get(route('dashboard'))->assertOk()
            ->assertDontSee('page-no-sidebar', false)
            ->assertDontSee('data-home-link', false)
            ->assertSee('data-sidebar-mini', false);
    }
}
