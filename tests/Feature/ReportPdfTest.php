<?php

namespace Tests\Feature;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Models\AuditLog;
use Tests\TestCase;

/** 23-11-2026: PDF downloads of Inspections, My Inspections and the Coverage Report (App\Support\MasterPdf). */
class ReportPdfTest extends TestCase
{
    private function submitted($officer, $school)
    {
        $i = $this->startInspection($officer, $school);
        $i->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_no' => 'T/'.$i->id])->save();

        return $i;
    }

    private function assertPdf($res): void
    {
        $res->assertOk();
        $this->assertSame('application/pdf', $res->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $res->getContent());
    }

    public function test_my_inspections_and_area_pdfs_are_scoped_audited_and_capped(): void
    {
        $officer = $this->officer(UserLevel::Cluster);
        $cluster = $officer->currentJurisdiction->cluster;
        $this->submitted($officer, $this->schoolIn($cluster));
        $other = $this->officer(UserLevel::Cluster, $this->otherCluster($cluster));
        $this->submitted($other, $this->schoolIn($this->otherCluster($cluster)));

        $this->actingAs($officer)->get(route('inspections.mine'))->assertOk()->assertSee(route('inspections.export-pdf', 'mine'), false);
        $this->assertPdf($this->get(route('inspections.export-pdf', 'mine')));
        $log = AuditLog::where('action', 'inspections_exported')->latest('id')->first();
        $this->assertSame(['pdf', 'mine', 1], [$log->meta['format'], $log->meta['mode'], $log->meta['rows']]);

        // a Cluster officer's area PDF holds only their own inspections
        $this->assertPdf($this->get(route('inspections.export-pdf', 'area')));
        $this->assertSame(1, AuditLog::where('action', 'inspections_exported')->latest('id')->first()->meta['rows']);

        // a State officer sees both
        $this->assertPdf($this->actingAs($this->officer(UserLevel::State))->get(route('inspections.export-pdf', 'area')));
        $this->assertSame(2, AuditLog::where('action', 'inspections_exported')->latest('id')->first()->meta['rows']);

        $this->get(route('inspections.export-pdf', 'other'))->assertNotFound();

        config(['inspection.master_pdf_max_rows' => 1]);
        $this->from(route('inspections.area'))->get(route('inspections.export-pdf', 'area'))
            ->assertRedirect(route('inspections.area'))->assertSessionHas('warning');
    }

    /** 04-12-2026 (user request): the downloads list submitted inspections only, never a draft. */
    public function test_my_inspections_pdf_leaves_out_drafts(): void
    {
        $officer = $this->officer(UserLevel::Cluster);
        $cluster = $officer->currentJurisdiction->cluster;
        $this->submitted($officer, $this->schoolIn($cluster));
        $this->startInspection($officer, $this->schoolIn($cluster)); // a draft

        foreach (['mine', 'area'] as $mode) {
            $this->assertPdf($this->actingAs($officer)->get(route('inspections.export-pdf', [$mode, 'all' => 1])));
            $this->assertSame(1, AuditLog::where('action', 'inspections_exported')->latest('id')->first()->meta['rows'], $mode);
        }
    }

    /** 04-12-2026 (user request): the list PDF columns, with the distance between the inspection and the school. */
    public function test_list_pdf_columns_and_distance(): void
    {
        $this->assertSame(['Sl', 'Inspection ID', 'School', 'UDISE Code', 'Block', 'Cluster', 'Officer', 'Status', 'Submitted Date', 'Inspection Location Distance (KM)'],
            \App\Http\Controllers\ReportController::LIST_PDF_HEADS);

        $officer = $this->officer(UserLevel::Cluster);
        $school = $this->schoolIn($officer->currentJurisdiction->cluster);
        $school->update(['latitude' => 26.0, 'longitude' => 91.0]);
        $i = $this->submitted($officer, $school);
        $text = fn () => \App\Http\Controllers\ReportController::distanceText($i->fresh('school'));

        $i->forceFill(['start_lat' => 26.003, 'start_lng' => 91.0])->save();          // ~334 m
        $this->assertSame('0.33', $text());
        $i->forceFill(['start_lat' => 26.02, 'start_lng' => 91.0])->save();           // ~2.2 km
        $this->assertSame('2.22', $text());
        $i->forceFill(['start_lat' => null, 'start_lng' => null, 'submit_lat' => 26.0, 'submit_lng' => 91.0])->save();
        $this->assertSame('0.00', $text());
        $i->forceFill(['submit_lat' => null, 'submit_lng' => null])->save();
        $this->assertSame('Not Available', $text());

        $this->assertPdf($this->actingAs($officer)->get(route('inspections.export-pdf', ['mine', 'all' => 1])));
    }

    /** 04-12-2026 (later, user request): the officer card (name, designation, District / Block / Cluster) at the top; no column repeating one value. */
    public function test_cluster_officer_list_pdf_has_the_area_on_top(): void
    {
        $officer = $this->officer(UserLevel::Cluster);
        $cluster = $officer->currentJurisdiction->cluster;
        $this->submitted($officer, $this->schoolIn($cluster));

        $captured = null;
        \Illuminate\Support\Facades\View::composer('admin.exports.master-pdf', function ($view) use (&$captured) { $captured = $view->getData(); });

        foreach (['mine', 'area'] as $mode) {
            $captured = null;
            $this->assertPdf($this->actingAs($officer)->get(route('inspections.export-pdf', [$mode, 'all' => 1])));
            $this->assertSame(['Officer', 'Designation', 'District', 'Block', 'Cluster'], array_keys($captured['area']), $mode);
            $this->assertSame($officer->name, $captured['area']['Officer']);
            $this->assertSame($cluster->fresh()->label, $captured['area']['Cluster']);
            $heads = $captured['sections'][0]['headings'];
            foreach (['Block', 'Cluster', 'Officer'] as $gone) {
                $this->assertNotContains($gone, $heads, $mode);
            }
            $this->assertCount(count($heads), $captured['sections'][0]['rows'][0]);
        }

        // a District officer: card with the district; My Inspections drops the Officer column, the area list keeps it
        $district = $this->officer(UserLevel::District);
        $captured = null;
        $this->assertPdf($this->actingAs($district)->get(route('inspections.export-pdf', ['area', 'all' => 1])));
        $this->assertSame(['Officer', 'Designation', 'District'], array_keys($captured['area']));
        // 15-12-2026 (round 41): no Status column on the In My Area PDF
        $this->assertSame(array_values(array_diff(\App\Http\Controllers\ReportController::LIST_PDF_HEADS, ['Status'])), $captured['sections'][0]['headings']);
        $this->assertSame('Inspections in My Area', $captured['title']);
        $this->assertPdf($this->get(route('inspections.export-pdf', ['mine', 'all' => 1])));
        $this->assertNotContains('Officer', $captured['sections'][0]['headings']);
        $this->assertContains('Status', $captured['sections'][0]['headings']); // My Inspections keeps it
        $this->assertContains('Block', $captured['sections'][0]['headings']);

        // a State officer: the whole state
        $captured = null;
        $this->assertPdf($this->actingAs($this->officer(UserLevel::State))->get(route('inspections.export-pdf', ['area', 'all' => 1])));
        $this->assertSame('Whole state (Assam)', $captured['area']['Area']);
        // 15-12-2026 (round 41): no Status column on the In My Area PDF
        $this->assertSame(array_values(array_diff(\App\Http\Controllers\ReportController::LIST_PDF_HEADS, ['Status'])), $captured['sections'][0]['headings']);
    }

    /**
     * 04-12-2026 (later, user request "District, Block and the table heading must not repeat in the list"): the Network
     * Issues PDF gets the officer card and leaves out the District / Block column that would repeat; the capped lists are
     * one table, so the heading prints at the top of each page only (not again every 40 rows).
     */
    public function test_network_pdf_drops_repeating_columns_and_lists_are_one_table(): void
    {
        $officer = $this->officer(UserLevel::Cluster);
        $cluster = $officer->currentJurisdiction->cluster;
        $i = $this->startInspection($officer, $this->schoolIn($cluster));
        $this->actingAs($officer)->postJson(route('inspections.answers', $i), ['code' => 'NET_01', 'value' => 'yes'])->assertOk();

        $captured = null;
        \Illuminate\Support\Facades\View::composer('admin.exports.master-pdf', function ($view) use (&$captured) { $captured = $view->getData(); });
        $heads = \App\Http\Controllers\NetworkIssueController::PDF_HEADS;

        // a District officer: no District column, the card names the district, no "Downloaded by" chip
        $district = $this->officer(UserLevel::District, $cluster);
        $this->assertPdf($this->actingAs($district)->get(route('reports.network.export-pdf')));
        $this->assertSame(array_values(array_diff($heads, ['District'])), $captured['sections'][0]['headings']);
        $this->assertSame(['Officer', 'Designation', 'District'], array_keys($captured['area']));
        $this->assertCount(count($captured['sections'][0]['headings']), $captured['sections'][0]['rows'][0]);
        $this->assertEmpty(array_filter($captured['filters'], fn ($c) => str_contains($c, 'Downloaded by')));
        $this->assertSame(\App\Support\MasterPdf::ONE_TABLE, $captured['chunk']);

        // a Block officer: no District and no Block column
        $this->assertPdf($this->actingAs($this->officer(UserLevel::Block, $cluster))->get(route('reports.network.export-pdf')));
        $this->assertSame(array_values(array_diff($heads, ['District', 'Block'])), $captured['sections'][0]['headings']);

        // a State officer keeps both (many districts)
        $this->assertPdf($this->actingAs($this->officer(UserLevel::State))->get(route('reports.network.export-pdf')));
        $this->assertSame($heads, $captured['sections'][0]['headings']);

        // the inspection lists are one table too; 45 rows print one heading row
        $this->assertPdf($this->actingAs($officer)->get(route('inspections.export-pdf', ['mine', 'all' => 1])));
        $this->assertSame(\App\Support\MasterPdf::ONE_TABLE, $captured['chunk']);
        $html = view('admin.exports.master-pdf', ['title' => 'T', 'headings' => ['Sl', 'School'], 'rows' => array_map(fn ($n) => [$n, 'S'.$n], range(1, 45)),
            'filters' => [], 'logos' => [], 'generatedAt' => now(), 'chunk' => \App\Support\MasterPdf::ONE_TABLE])->render();
        $this->assertSame(1, substr_count($html, '<thead>'));
    }

    /** 04-12-2026 (later): the inspection list PDF has its own, lower row cap (DomPDF needs about 30 ms a row). */
    public function test_list_pdf_has_its_own_row_cap(): void
    {
        $officer = $this->officer(UserLevel::Cluster);
        $this->submitted($officer, $this->schoolIn($officer->currentJurisdiction->cluster));
        config(['inspection.list_pdf_max_rows' => 0]);

        $this->actingAs($officer)->from(route('inspections.mine'))->get(route('inspections.export-pdf', ['mine', 'all' => 1]))
            ->assertRedirect(route('inspections.mine'))->assertSessionHas('warning');
    }

    public function test_coverage_pdf_follows_the_view_and_is_capped(): void
    {
        $officer = $this->officer(UserLevel::Cluster);
        $this->submitted($officer, $this->schoolIn($officer->currentJurisdiction->cluster));
        $state = $this->officer(UserLevel::State);

        $this->actingAs($state)->get(route('reports.coverage'))->assertOk()->assertSee(route('reports.coverage.export-pdf'), false);
        $this->assertPdf($this->get(route('reports.coverage.export-pdf')));
        $this->assertTrue(AuditLog::where('action', 'coverage_report_exported')->get()->contains(fn ($a) => ($a->meta['format'] ?? null) === 'pdf'));

        // one cluster: the school list
        $cluster = $officer->currentJurisdiction->cluster;
        $this->assertPdf($this->get(route('reports.coverage.export-pdf', ['district_id' => $cluster->block->district_id, 'block_id' => $cluster->block_id, 'cluster_id' => $cluster->id])));

        config(['inspection.master_pdf_max_rows' => 0]);
        $this->from(route('reports.coverage'))->get(route('reports.coverage.export-pdf'))
            ->assertRedirect(route('reports.coverage'))->assertSessionHas('warning');
    }

    public function test_pdf_sections_hold_the_summary_and_the_level_in_view(): void
    {
        $state = $this->officer(UserLevel::State);
        $service = app(\App\Services\CoverageReportService::class);
        $f = $service->filters(request(), $state);
        $sections = $service->pdfSections($state, $f);

        $this->assertSame(['Summary', 'District-wise'], array_column($sections, 'title'));
        $this->assertSame('Total', end($sections[1]['rows'])[1]);
        $this->assertCount(count(\App\Services\CoverageReportService::AREA_HEADS_SHORT), $sections[1]['rows'][0]);
    }
}
