<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use Tests\TestCase;

/** 04-12-2026 (user request): Map View without the app sidebar (Menu + Home + logos in the top bar) and a filter panel on the left. */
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
            ->assertSee('data-topbar-brand', false)->assertSee('logo/ASSAM GOVT LOGO.png', false) // 04-12-2026 (later): logos in the top bar
            ->assertSeeInOrder(['id="mapFilters"', 'map-panel', 'id="mfCount"', 'id="fReset"', 'id="fGroup"', 'id="fDistrict"', 'id="fAc"', 'id="fBlock"', 'id="fCluster"', 'id="fSchool"',
                'id="fYear"', 'id="fMonth"', 'id="fFrom"', 'id="fTo"', 'id="fOfficer"', 'id="fStatus"', 'name="mfStatus"', 'id="fNoNet"',
                'name="colourBy"', 'id="fHeat"', 'id="fAssam"', 'data-map-layer="voyager"', 'id="mapCard"', 'class="map-stage"', 'id="map"', 'map-float-key', 'id="mapLegend"'], false)
            ->assertSee('Hide filters')->assertSee('No internet schools only')->assertSee('LAC-wise')->assertSee('Heat map of schools');
    }

    public function test_other_pages_keep_the_sidebar(): void
    {
        $this->actingAs($this->officer(UserLevel::Block))->get(route('dashboard'))->assertOk()
            ->assertDontSee('page-no-sidebar', false)
            ->assertDontSee('data-home-link', false)
            ->assertSee('data-sidebar-mini', false);
    }
}
