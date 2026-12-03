<?php

namespace App\Http\Controllers;

use App\Models\CoverageSetting;
use App\Services\AuditLogger;
use App\Services\CoverageReportService;
use App\Support\MasterPdf;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Inspection Coverage Report (District / Block / Cluster wise) and its settings (03-12-2026: only the visit distance).
 * Visit Coverage = at least one verified visit to each assigned school in the period;
 * Inspection Coverage = a submitted inspection within the prescribed inspection cycle.
 */
class CoverageReportController extends Controller
{
    public function __construct(private CoverageReportService $report) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $f = $this->report->filters($request, $user);
        $period = $this->report->period($f);
        $level = $this->report->level($user, $f);

        return view('reports.coverage.index', [
            'filters' => $f,
            'period' => $period,
            'cycle' => $this->report->cycle($f),
            'cycleName' => CoverageSetting::cycleName(), // 03-12-2026: fixed cycle (no Coverage period / cycle settings)
            'radius' => $this->report->radius(),
            'anyDistance' => $this->report->anyDistance(), // 28-11-2026: radius 0 = any distance
            'summary' => $this->report->summary($user, $f),
            'explain' => $this->report->explain($user, $f), // 26-11-2026: the figures in plain sentences
            'how' => $this->report->howCounted($f), // 27-11-2026: how the report is counted, for every user
            'levels' => $this->report->levels($user, $f),
            'level' => $level,
            'viewLabel' => $this->report->viewLabel($user, $f),
            'rows' => $level ? $this->report->areas($user, $f, $level) : collect(),
            'schools' => $f['cluster_id'] ? $this->report->schools($user, $f) : collect(),
            'areaTitle' => $this->report->areaTitle($f),
            'sorts' => CoverageReportService::SORTS,
        ] + $this->report->options($user, $f));
    }

    public function export(Request $request)
    {
        $user = $request->user();
        $f = $this->report->filters($request, $user);
        $period = $this->report->period($f);
        AuditLogger::log('coverage_report_exported', null, ['format' => 'excel', 'type' => $period->type, 'from' => $period->fromDate(), 'to' => $period->toDate(),
            'district_id' => $f['district_id'], 'block_id' => $f['block_id'], 'cluster_id' => $f['cluster_id'], 'level' => $this->report->level($user, $f)]);

        return Excel::download($this->report->export($user, $f), $this->fileName($user, $f, 'xlsx'));
    }

    /** e.g. coverage-monthly-block-wise-2026-11-01-to-2026-11-30.xlsx (the period type and view that were downloaded). */
    private function fileName($user, array $f, string $ext): string
    {
        $period = $this->report->period($f);

        return 'coverage-'.\Illuminate\Support\Str::slug($period->typeLabel()).'-'.\Illuminate\Support\Str::slug($this->report->viewLabel($user, $f))
            .'-'.$period->fromDate().'-to-'.$period->toDate().'.'.$ext;
    }

    /** 23-11-2026: the report as on screen (summary + the level in view, or a cluster's schools) as a PDF. */
    public function exportPdf(Request $request)
    {
        $user = $request->user();
        $f = $this->report->filters($request, $user);
        $count = $this->report->pdfRowCount($user, $f);
        $max = MasterPdf::maxRows();
        if ($count > $max) {
            return back()->with('warning', number_format($count).' rows in this view. A PDF holds at most '.number_format($max)
                .': choose a district or block, or use Excel for the full report.');
        }
        MasterPdf::prepare();
        $period = $this->report->period($f);
        AuditLogger::log('coverage_report_exported', null, ['format' => 'pdf', 'type' => $period->type, 'from' => $period->fromDate(), 'to' => $period->toDate(),
            'district_id' => $f['district_id'], 'block_id' => $f['block_id'], 'cluster_id' => $f['cluster_id'], 'level' => $this->report->level($user, $f)]);

        // 25-11-2026: the title and the period chip name the period picked on screen (Daily, Monthly …)
        $chips = ['Area: '.$this->report->areaTitle($f), 'View: '.$this->report->viewLabel($user, $f),
            'Period: '.$period->typeLabel().' · '.$period->label().' ('.$period->from->format('d-m-Y').' to '.$period->to->format('d-m-Y').')', 'Downloaded by: '.$user->name];

        return MasterPdf::sections('Inspection Coverage Report · '.$period->typeLabel(), $this->report->pdfSections($user, $f), $chips, $this->fileName($user, $f, 'pdf'));
    }

    /* ======================= settings (03-12-2026: the visit distance only, State Admin) ======================= */

    /**
     * 03-12-2026: Coverage Settings keep only the distance a visit must be made within to count (or any distance).
     * The coverage period and the inspection cycle are fixed (CoverageSetting::defaultPeriod() / cycleKey()); district
     * settings are gone. Opening schools / starting inspections near the school is School Display Settings.
     */
    public function settings(Request $request)
    {
        abort_unless($request->user()->isStateAdmin(), 403);

        return view('reports.coverage.settings', ['state' => CoverageSetting::state()->load('updater:id,name')]);
    }

    public function updateSettings(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isStateAdmin(), 403);
        $data = $request->validate([
            'verify_any' => ['nullable', 'boolean'], // 28-11-2026: count a visit at any distance
            'verify_radius_m' => ['nullable', 'exclude_if:verify_any,1', 'integer', 'min:50', 'max:5000'],
        ]);

        $row = CoverageSetting::state();
        $old = (int) $row->verify_radius_m;
        // 0 = any distance; switching it off without a number goes back to the configured default
        $radius = ! empty($data['verify_any']) ? 0
            : (int) ($data['verify_radius_m'] ?? ($old ?: config('inspection.coverage.verify_radius_m', 500)));
        $row->update(['verify_radius_m' => $radius, 'updated_by' => $user->id]);
        AuditLogger::log('coverage_setting_updated', $row, ['old' => ['verify_radius_m' => $old], 'new' => ['verify_radius_m' => $radius]]);

        return back()->with('success', 'Coverage settings saved. '.$this->report->radiusSentence());
    }
}