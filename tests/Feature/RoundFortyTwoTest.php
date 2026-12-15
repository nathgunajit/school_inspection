<?php

namespace Tests\Feature;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\MasterValue;
use App\Models\School;
use App\Support\MasterPdf;
use App\Support\XlsxStream;
use Illuminate\Support\Facades\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * 15-12-2026 (round 42, user requests): PDF Total / Summary highlight and 0 for blank numbers; fast Excel downloads
 * (App\Support\XlsxStream); School Master multi-category + Map location + Inspected filters; every filter applies on Apply.
 */
class RoundFortyTwoTest extends TestCase
{
    public function test_pdf_marks_total_rows_and_prints_zero_in_blank_number_cells(): void
    {
        $sec = MasterPdf::prepareSection(['title' => 'Blocks', 'headings' => ['Sl', 'Area', 'UDISE', 'Schools', 'Coverage %', 'Last inspection'], 'rows' => [
            [1, 'DOTMA', '18010100101', '1,200', '45 %', '01-12-2026'],
            [2, 'KOKRAJHAR', '', '', '', ''],
            ['', 'Total', '', '1,200', '45 %', ''],
        ]]);
        $this->assertSame([2], $sec['total_rows']);
        $this->assertFalse($sec['summary']);
        $this->assertSame('0', $sec['rows'][1][3], 'blank count → 0');
        $this->assertSame('0', $sec['rows'][1][4], 'blank % → 0');
        $this->assertSame('', $sec['rows'][1][2], 'a blank UDISE stays blank');
        $this->assertSame('', $sec['rows'][1][5], 'a blank date stays blank');
        $this->assertSame('', $sec['rows'][2][0], 'Sl is never filled');
        $this->assertTrue(MasterPdf::prepareSection(['title' => 'Summary', 'headings' => ['Item', 'Value'], 'rows' => [['Schools', '5']]])['summary']);

        // the Coverage Report PDF: its Summary is tinted and the area table ends with a highlighted Total row
        $captured = null;
        View::composer('admin.exports.master-pdf', function ($view) use (&$captured) { $captured = $view->getData(); });
        $this->actingAs($this->admin())->get(route('reports.coverage.export-pdf'))->assertOk();
        $this->assertTrue($captured['sections'][0]['summary']);
        $area = $captured['sections'][1];
        $this->assertSame([count($area['rows']) - 1], $area['total_rows']);
        $html = view('admin.exports.master-pdf', $captured)->render();
        $this->assertStringContainsString('class="tot"', $html);
        $this->assertStringContainsString('list is-summary', $html);
    }

    public function test_xlsx_stream_writes_a_workbook_excel_and_the_importer_read(): void
    {
        $path = XlsxStream::write(['Name', 'Count', 'UDISE'], (function () {
            yield ['A & B <school>', 12, '18010100101'];
            yield ['', 2.5, null];
        })(), ['Title']);
        $sheet = IOFactory::load($path)->getActiveSheet();
        $this->assertSame([['Title', null, null], ['Name', 'Count', 'UDISE'], ['A & B <school>', 12, '18010100101'], [null, 2.5, null]], $sheet->toArray(null, false, false));
        $this->assertSame('A3', $sheet->getFreezePane());
        $this->assertNotSame('n', $sheet->getCell('C3')->getDataType(), 'a UDISE code stays text');
        $rows = iterator_to_array(\App\Support\XlsxRows::read($path), false);
        $this->assertSame('18010100101', (string) $rows[2][1]['C']);
        unlink($path);
    }

    public function test_school_master_has_multi_category_and_inspected_filters(): void
    {
        $admin = $this->admin();
        $cluster = Cluster::orderBy('id')->firstOrFail();
        [$c1, $c2, $c3] = MasterValue::where('type', 'category')->orderBy('id')->take(3)->get()->all();
        $make = fn ($name, $udise, array $x) => School::create($x + ['udise_code' => $udise, 'name' => $name, 'state_id' => $cluster->block->district->state_id,
            'district_id' => $cluster->block->district_id, 'block_id' => $cluster->block_id, 'cluster_id' => $cluster->id, 'status' => 'active']);
        $a = $make('Rfilter Alpha School', '99000000421', ['category_id' => $c1->id, 'latitude' => 26.1, 'longitude' => 90.1]);
        $b = $make('Rfilter Bravo School', '99000000422', ['category_id' => $c2->id]);
        $c = $make('Rfilter Charlie School', '99000000423', ['category_id' => $c3->id, 'latitude' => 26.2, 'longitude' => 90.2]);
        School::whereNotIn('id', [$a->id, $b->id, $c->id])->update(['category_id' => null]);

        $officer = $this->officer(UserLevel::Cluster, $cluster);
        $insp = $this->startInspection($officer, $a);
        $insp->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_date' => today()])->save();

        $this->actingAs($admin);
        $page = $this->get(route('admin.schools.index', ['category_id' => [$c1->id, $c2->id]]))->assertOk()
            ->assertSee($a->name)->assertSee($b->name)->assertDontSee($c->name)
            ->assertSee('name="category_id[]"', false)->assertSee('2 categories')->assertDontSee('data-autosubmit', false)
            ->assertSee('data-cascade-child="#sm-b"', false)->assertDontSee('name="location"', false)->assertSee('name="inspected"', false); // round 43: no Map location filter
        $this->assertStringNotContainsString('btn-filter visually-hidden', $page->getContent());

        $this->get(route('admin.schools.index', ['category_id' => [$c1->id, $c2->id, $c3->id], 'location' => 'missing']))->assertOk() // round 43: ignored
            ->assertSee($a->name)->assertSee($b->name)->assertSee($c->name);
        $this->get(route('admin.schools.index', ['category_id' => [$c1->id, $c2->id, $c3->id], 'inspected' => 'month']))->assertOk()
            ->assertSee($a->name)->assertDontSee($b->name)->assertDontSee($c->name);
        $this->get(route('admin.schools.index', ['category_id' => [$c1->id, $c2->id, $c3->id], 'inspected' => 'never']))->assertOk()
            ->assertSee($b->name)->assertSee($c->name)->assertDontSee($a->name);
        $this->get(route('admin.schools.index', ['location' => 'somewhere']))->assertOk()->assertSessionHasNoErrors();
        $this->get(route('admin.schools.index', ['category_id' => ['abc']]))->assertSessionHasErrors('category_id.0');

        // the Excel keeps the filters (streamed) and the PDF names them
        $rows = $this->xlsxRows($this->get(route('admin.schools.export', ['category_id' => [$c1->id, $c2->id], 'inspected' => 'never']))->assertOk());
        $this->assertCount(2, $rows); // heading + school B
        $this->assertSame($b->udise_code, $rows[1][0]);
        $captured = null;
        View::composer('admin.exports.master-pdf', function ($view) use (&$captured) { $captured = $view->getData(); });
        $this->get(route('admin.schools.export-pdf', ['category_id' => [$c1->id, $c2->id], 'inspected' => 'never', 'district_id' => $cluster->block->district_id]))->assertOk();
        $this->assertContains('Never inspected', $captured['filters']);
        $this->assertTrue(collect($captured['filters'])->contains(fn ($f) => str_starts_with($f, 'Categories: ')));
    }

    public function test_filters_apply_only_on_apply_everywhere(): void
    {
        $views = collect(\Illuminate\Support\Facades\File::allFiles(resource_path('views')))->filter(fn ($f) => str_ends_with($f->getFilename(), '.blade.php'));
        foreach ($views as $file) {
            $text = $file->getContents();
            $rel = str_replace('\\', '/', $file->getRelativePathname());
            $this->assertStringNotContainsString('data-live-search', $text, $rel);
            $this->assertStringNotContainsString(':apply="false"', $text, $rel);
            if (preg_match_all('/<[^>]*\bdata-autosubmit\b[^>]*>/', $text, $m)) {
                foreach ($m[0] as $tag) {
                    $this->assertStringContainsString('name="sort"', $tag, "$rel: only the Rating report's Sort select applies on change");
                }
            }
        }

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()->assertSee('data-cascade-child="#us-b"', false)->assertDontSee('btn-filter visually-hidden', false);
        $this->get(route('inspections.area'))->assertOk()->assertSee('data-cascade-child="#fi-b"', false)->assertDontSee('data-autosubmit', false);
        $this->get(route('dashboard'))->assertOk()->assertSee('dash-areaview-apply', false)->assertDontSee('data-autosubmit', false);
        $this->get(route('holidays.index'))->assertOk()->assertDontSee('data-autosubmit', false);
    }
}
