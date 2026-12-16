<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\District;
use App\Models\School;
use App\Support\PageCss;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 16-12-2026 (round 54, user request "use lazy loading"): the graph dashboard shows its top at once and loads the donuts,
 * CRCC visits and area table on scroll (dashboard.part); role / page-only JS loads through lazy-modules.js; the app
 * layout picks the full or the lighter stylesheet (PageCss), the portal layout its own.
 */
class RoundFiftyFourTest extends TestCase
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

    public function test_dashboard_shows_skeletons_and_loads_each_part_alone(): void
    {
        $res = $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()
            ->assertSee('data-area-totals', false)->assertSee('data-dash-users', false) // the top and the users card come with the page
            ->assertSee('data-lazy-part="donuts"', false)->assertSee('data-lazy-part="visits"', false)->assertSee('data-lazy-part="areas"', false)
            ->assertSee('District-wise comparison')
            ->assertDontSee('data-dash-area-table', false)->assertDontSee('data-dash-donuts', false);
        $cp = $res->viewData('compare');
        $this->assertArrayNotHasKey('areaTable', $cp);
        $this->assertArrayNotHasKey('callStatus', $cp);
        $res->assertSee(route('dashboard.part', ['part' => 'areas']), false);

        $this->get(route('dashboard.part', ['part' => 'donuts']))->assertOk()->assertSee('data-dash-donuts', false)->assertDontSee('<html', false);
        $this->get(route('dashboard.part', ['part' => 'visits', 'day' => '2026-11-19']))->assertOk()->assertSee('data-dash-visits', false)->assertSee('Yesterday');
        $areas = $this->get(route('dashboard.part', ['part' => 'areas', 'view' => 'week']))->assertOk()->assertSee('data-dash-area-table', false);
        $this->assertSame(['week', 'district'], [$areas->viewData('cp')['view'], $areas->viewData('cp')['areaTable']['kind']]);
        $this->get(route('dashboard.part', ['part' => 'nope']))->assertSessionHasErrors('part');

        // ?full=1: everything inline, no skeleton
        $this->get(route('dashboard', ['full' => 1]))->assertOk()->assertSee('data-dash-area-table', false)
            ->assertSee('data-dash-donuts', false)->assertSee('data-dash-visits', false)->assertDontSee('data-lazy-part', false);
    }

    public function test_parts_follow_the_area_view_and_are_refused_to_officers(): void
    {
        $district = District::whereHas('blocks')->orderBy('id')->firstOrFail();
        $areas = $this->actingAs($this->admin())->get(route('dashboard.part', ['part' => 'areas', 'view_district' => $district->id]))->assertOk();
        $this->assertSame('block', $areas->viewData('cp')['areaTable']['kind'], 'the District Programmer view of that district');
        $this->actingAs($this->blockMis())->get(route('dashboard.part', ['part' => 'areas']))->assertOk();

        $crcc = $this->officer(UserLevel::Cluster, Cluster::whereHas('schools')->orderBy('id')->firstOrFail());
        $this->actingAs($crcc)->get(route('dashboard.part', ['part' => 'areas']))->assertForbidden();
    }

    public function test_role_and_page_modules_load_only_where_used(): void
    {
        $app = file_get_contents(resource_path('js/app.js'));
        foreach (['vsk-calls', 'position-share', 'location-prompt', 'school-suggest', 'multi-select'] as $m) {
            $this->assertDoesNotMatchRegularExpression("~^import\\s+'\\./{$m}'~m", $app, "{$m} is not in the main bundle");
            $this->assertStringContainsString("import('./{$m}')", file_get_contents(resource_path('js/lazy-modules.js')));
        }
        $this->assertDoesNotMatchRegularExpression("~^import .* from '\\./image-shrink'~m", $app);
        $this->assertStringContainsString("import('./lazy-parts')", file_get_contents(resource_path('js/lazy-modules.js')));
    }

    public function test_the_page_picks_the_full_or_the_lighter_stylesheet(): void
    {
        $css = new PageCss;
        $this->assertSame(PageCss::LITE, $css->forApp($this->districtProgrammer()));
        $this->assertSame(PageCss::FULL, $css->forApp($this->officer(UserLevel::Cluster, Cluster::whereHas('schools')->orderBy('id')->firstOrFail())), 'video calls');
        $css->seen('dashboard.partials.users');
        $this->assertFalse($css->sawVsk());
        $css->seen('inspections.partials.vsk-note');
        $this->assertSame(PageCss::FULL, $css->forApp($this->districtProgrammer()), 'a VSK part on the page');

        // a real request records the views it renders
        $this->app->forgetScopedInstances();
        $this->actingAs($this->districtProgrammer())->get(route('dashboard'))->assertOk();
        $this->assertFalse(app(PageCss::class)->sawVsk());

        $this->assertStringContainsString('PageCss::PORTAL', file_get_contents(resource_path('views/components/layouts/portal.blade.php')));
        $this->assertStringContainsString('PageCss::class)->forApp(', file_get_contents(resource_path('views/components/layouts/app.blade.php')));
        $this->assertGreaterThan(0, School::count());
    }
}
