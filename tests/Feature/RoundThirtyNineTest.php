<?php

namespace Tests\Feature;

use App\Models\MasterValue;
use App\Models\School;
use App\Services\CoverageReportService;
use App\Support\CategoryFilter;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * 15-12-2026 (round 39): report filters apply only on Apply (no data-autosubmit, the Apply button shows; District /
 * Block / Cluster lists refill on the page), and School category is a multi-select (category_id[]).
 */
class RoundThirtyNineTest extends TestCase
{
    private function cat(string $code): int
    {
        return MasterValue::idFor('category', $code);
    }

    public function test_report_filter_bars_apply_only_on_apply(): void
    {
        $this->actingAs($this->admin());
        $forms = ['reports.coverage' => 'cov-form', 'reports.ratings' => 'rr-form', 'reports.network' => 'nw-form', 'reports.vsk-calls' => 'vcr-form'];
        foreach ($forms as $route => $id) {
            $html = $this->get(route($route))->assertOk()->getContent();
            preg_match('/<form[^>]*id="'.$id.'".*?<\/form>/s', $html, $m);
            $this->assertNotEmpty($m, $route);
            $this->assertStringNotContainsString('data-autosubmit', $m[0], $route);
            $this->assertStringContainsString('btn btn-primary btn-filter ', $m[0], $route);
            $this->assertStringNotContainsString('btn-filter visually-hidden', $m[0], $route);
        }
        $ranking = $this->get(route('reports.ranking'))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-autosubmit', $ranking);
        $this->assertStringContainsString('name="category_id[]"', $ranking);

        // a State user's Block / Cluster lists are on the page and refill from the District (no reload)
        $coverage = $this->get(route('reports.coverage'))->getContent();
        $this->assertStringContainsString('data-cascade-child="#cv-b"', $coverage);
        $this->assertMatchesRegularExpression('/id="cv-b"[^>]*disabled/', $coverage);
        $this->assertStringContainsString('name="category_id[]"', $coverage);
    }

    public function test_school_category_takes_several_values(): void
    {
        $admin = $this->admin();
        $svc = app(CoverageReportService::class);
        $schools = School::where('status', 'active')->orderBy('id')->take(3)->get();
        $this->assertCount(3, $schools);
        $schools[0]->update(['category_id' => $this->cat('primary')]);
        $schools[1]->update(['category_id' => $this->cat('upper_primary')]);
        School::where('status', 'active')->whereKeyNot([$schools[0]->id, $schools[1]->id])->update(['category_id' => $this->cat('secondary')]);

        $f = $svc->filters(Request::create('/', 'GET', ['category_id' => [$this->cat('primary'), $this->cat('upper_primary')]]), $admin);
        $this->assertSame(2, $svc->summary($admin, $f)['schools']);

        // the old single value still works
        $f = $svc->filters(Request::create('/', 'GET', ['category_id' => (string) $this->cat('primary')]), $admin);
        $this->assertSame([$this->cat('primary')], $f['category_ids']);
        $this->assertSame(1, $svc->summary($admin, $f)['schools']);

        // an unknown id is refused
        $this->expectException(ValidationException::class);
        CategoryFilter::ids(Request::create('/', 'GET', ['category_id' => [999999]]));
    }

    public function test_pages_and_exports_accept_the_list(): void
    {
        $this->actingAs($this->admin());
        $two = [$this->cat('primary'), $this->cat('secondary')];

        $rating = $this->get(route('reports.ratings', ['category_id' => $two]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="category_id\[\]" value="'.$two[0].'"[^>]*checked/', $rating);
        $this->assertStringContainsString('2 categories', $rating);

        $this->get(route('reports.coverage', ['category_id' => $two]))->assertOk()->assertSee('2 categories');
        $this->get(route('reports.ranking', ['category_id' => $two]))->assertOk()
            ->assertSee('name="category_id[]" value="'.$two[1].'"', false);
        $this->get(route('reports.ranking.export', ['category_id' => $two]))->assertOk();
        $this->get(route('reports.coverage', ['category_id' => ['abc']]))->assertSessionHasErrors('category_id.0');
        $this->assertSame('Categories: '.implode(', ', MasterValue::whereIn('id', $two)->orderBy('sort')->pluck('label')->all()), CategoryFilter::label($two));
    }
}
