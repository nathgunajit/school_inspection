<?php

namespace Tests\Feature;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Http\Controllers\VskCallReportController;
use App\Models\Cluster;
use App\Models\VskCall;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/** 15-12-2026 (round 41, user request): In My Area PDF without Status; the Video Call Verification PDF columns. */
class RoundFortyOneTest extends TestCase
{
    public function test_video_call_pdf_has_the_requested_columns_with_school_and_area(): void
    {
        $this->assertSame(['Sl', 'Date & time', 'CRCC', 'School name', 'Cluster', 'District', 'Block', 'Call status', 'Started', 'Ended',
            'Duration (min)', 'Correct', 'Not correct', 'Satisfactory', 'Not checked'], VskCallReportController::PDF_HEADS);
        $this->assertCount(count(VskCallReportController::PDF_HEADS), VskCallReportController::PDF_WIDTHS);

        $cluster = Cluster::with('block.district')->orderBy('id')->firstOrFail();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $vsk = $this->officer(UserLevel::Vsk, $cluster);
        $school = $this->schoolIn($cluster);
        $call = fn (array $x) => VskCall::create($x + ['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'scheduled_at' => now(),
            'room' => VskCall::newRoom(), 'platform' => 'jitsi', 'status' => VskCall::COMPLETED, 'created_by' => $vsk->id]);
        $call(['school_id' => $school->id, 'scheduled_at' => now()->subMinute()]);
        $call([]); // a call about no school

        $captured = null;
        View::composer('admin.exports.master-pdf', function ($view) use (&$captured) { $captured = $view->getData(); });
        $this->actingAs($vsk)->get(route('reports.vsk-calls.export-pdf'))->assertOk();

        $section = $captured['sections'][0];
        $this->assertSame(VskCallReportController::PDF_HEADS, $section['headings']);
        $this->assertCount(2, $section['rows']);
        $rows = collect($section['rows'])->keyBy(3); // by School name
        $this->assertTrue($rows->has($school->name));
        $this->assertTrue($rows->has('—'));
        $row = $rows[$school->name];
        $this->assertSame([$cluster->label, $cluster->block->district->label, $cluster->block->label], [$row[4], $row[5], $row[6]]);
        $this->assertSame($crcc->name, $row[2]);
    }

    public function test_area_pdf_has_no_status_column_but_my_inspections_keeps_it(): void
    {
        $officer = $this->officer(UserLevel::District);
        $insp = $this->startInspection($officer, $this->schoolIn(Cluster::whereHas('block', fn ($b) => $b->where('district_id', $officer->currentJurisdiction->district_id))->firstOrFail()));
        $insp->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now()])->save();

        $captured = null;
        View::composer('admin.exports.master-pdf', function ($view) use (&$captured) { $captured = $view->getData(); });
        $this->actingAs($officer)->get(route('inspections.export-pdf', ['area', 'all' => 1]))->assertOk();
        $this->assertNotContains('Status', $captured['sections'][0]['headings']);
        $this->assertCount(count($captured['sections'][0]['headings']), $captured['sections'][0]['rows'][0] ?? $captured['sections'][0]['headings']);
        $this->actingAs($officer)->get(route('inspections.export-pdf', ['mine', 'all' => 1]))->assertOk();
        $this->assertContains('Status', $captured['sections'][0]['headings']);
    }
}
