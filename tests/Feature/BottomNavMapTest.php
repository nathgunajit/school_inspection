<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use Tests\TestCase;

/** 09-12-2026 (user request): the phone bottom menu has Map (Map View) for users who may open it (view_reports); no Area; no top Map view button on phones. */
class BottomNavMapTest extends TestCase
{
    public function test_the_bottom_menu_links_to_map_view(): void
    {
        $officer = $this->officer(UserLevel::Cluster, Cluster::orderBy('id')->first());
        $this->assertTrue($officer->can('view_reports'));

        $html = $this->actingAs($officer)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<a href="'.preg_quote(route('map.index'), '#').'" class="" data-bottom-map><i class="bi bi-geo-alt"></i>Map</a>#', $html);

        // 09-12-2026 (later, user request): no Area item in the bottom menu (Inspections in My Area stays: side menu Inspections → In My Area tab);
        // the dashboard's top Map view button is for large screens only
        $this->assertSame(1, preg_match('#<nav class="bottom-nav".*?</nav>#s', $html, $nav));
        $this->assertStringNotContainsString(route('inspections.area'), $nav[0]);
        $this->assertStringNotContainsString('>Area</a>', $nav[0]);
        // still reached through Inspections (side menu) → In My Area tab
        $this->get(route('inspections.mine'))->assertOk()->assertSee(route('inspections.area'), false)->assertSee('In My Area');
        $this->assertStringContainsString('class="btn btn-primary d-none d-lg-inline-flex" data-map-view', $html);

        // on Map View the item is highlighted
        $this->get(route('map.index'))->assertOk()
            ->assertSee('class="active" data-bottom-map><i class="bi bi-geo-alt-fill"></i>Map', false);
    }
}
