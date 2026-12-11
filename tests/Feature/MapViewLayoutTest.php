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
            ->assertSee('<span class="topbar-brand-text d-none d-md-flex">Assam School Monitoring<small>Samagra Shiksha Axom</small></span>', false) // 04-12-2026 (later): logos with the project name; the title is for screen readers only
            ->assertSee('<span class="visually-hidden">Map View</span>', false)
            ->assertSeeInOrder(['id="mapFilters"', 'map-panel', 'id="mfCount"', 'id="fReset"', 'id="fGroup"', 'id="fDistrict"', 'id="fAc"', 'id="fBlock"', 'id="fCluster"', 'id="fSchool"',
                'id="fYear"', 'id="fMonth"', 'id="mfDates"', 'id="fFrom"', 'id="fTo"', 'id="fOfficer"', 'id="fStatus"', 'name="mfStatus"', 'id="fNoNet"',
                'name="colourBy"', 'id="mapCard"', 'class="map-stage"', 'id="map"', 'map-float-key', 'data-office-key', 'id="mapKeyPeriod"', 'id="mapLegend"',
                'id="mapLayersBtn"', 'data-map-layer="google"', 'data-map-layer="ghybrid"', 'data-map-layer="gsat"', 'data-map-layer="voyager"', 'id="fHeat"', 'id="fAssam"', 'id="fGRoads"'], false)
            ->assertSee('<select id="fBlock" class="form-select" data-level="block">', false) // 04-12-2026 (later): filled from config.areas, not disabled
            ->assertSee('"areas":{"districts":', false)
            ->assertSee('"defaultLayer":"gsimple"', false)->assertSee('data-map-layer="gsimple"', false) /* 11-12-2026: Google Simple by default */->assertDontSee('data-map-layer="gterrain"', false)->assertDontSee('lyrs=p', false) // 05-12-2026 (user request): Terrain (OpenTopoMap) by default, no Google Terrain
            ->assertSee('Hide filters')->assertSee('No internet schools only')->assertSee('LAC-wise')->assertSee('Heat map of schools');
    }

    /** 04-12-2026 (later, user request): each district option carries its KML outline URL (an LAC shows its district area). */
    public function test_area_options_carry_the_district_outline(): void
    {
        $user = $this->officer(UserLevel::Block);
        $districts = app(\App\Services\MapDataService::class)->areaOptions($user)['districts'];

        $this->assertNotEmpty($districts);
        foreach ($districts as $d) {
            $this->assertArrayHasKey('outline', $d);
        }
    }

    public function test_other_pages_keep_the_sidebar(): void
    {
        $this->actingAs($this->officer(UserLevel::Block))->get(route('dashboard'))->assertOk()
            ->assertDontSee('page-no-sidebar', false)
            ->assertDontSee('data-home-link', false)
            ->assertSee('data-sidebar-mini', false);
    }
}
