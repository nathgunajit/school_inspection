<?php

namespace App\Http\Controllers;

use App\Enums\InspectionStatus;
use App\Models\Block;
use App\Models\Cluster;
use App\Models\District;
use App\Models\Inspection;
use App\Models\MasterValue;
use App\Models\User;
use App\Questionnaire\QuestionnaireDefinition as Q;
use App\Services\AuditLogger;
use App\Services\EvidenceStorage;
use App\Services\JurisdictionService;
use App\Support\MasterPdf;
use App\Support\OfficerCard;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Inspection lists, single report view and PDF downloads (PRD 11; the Excel export was removed on 25-11-2026). */
class ReportController extends Controller
{
    /** 04-12-2026: columns of the My Inspections / Inspections in My Area PDF. */
    public const LIST_PDF_HEADS = ['Sl', 'Inspection ID', 'School', 'UDISE Code', 'Block', 'Cluster', 'Officer', 'Status', 'Submitted Date', 'Inspection Location Distance (KM)'];

    public function __construct(private JurisdictionService $j) {}

    /** Distance in km (2 decimals, e.g. "0.35") between where the inspection was started (else submitted) and the school. */
    public static function distanceText(Inspection $i): string
    {
        $d = $i->start_lat !== null
            ? $i->distanceFromSchool($i->start_lat, $i->start_lng)
            : $i->distanceFromSchool($i->submit_lat, $i->submit_lng);

        return $d === null ? 'Not Available' : number_format($d / 1000, 2);
    }

    public function mine(Request $request)
    {
        $user = $request->user();
        if (! $user->can('own_lists')) { // 03-12-2026: no My Inspections for the State Admin (old links open In My Area)
            return redirect()->route($user->can('view_reports') ? 'inspections.area' : 'dashboard');
        }
        $this->validateFilters($request); // 14-12-2026 (round 33)
        // 15-12-2026 (round 36): submitted inspections of Inactive / Closed schools are not listed; the officer's own open
        // drafts stay so they can be finished or cancelled
        $own = fn () => Inspection::where('officer_id', $user->id)->where(fn ($w) => $w->whereIn('inspections.status', ['draft', 'unlocked'])
            ->orWhere(fn ($x) => \App\Support\ActiveSchools::inspections($x)));
        $query = $this->filtered($own(), $request, own: true);

        return view('inspections.index', [
            'mode' => 'mine',
            'inspections' => $query->clone()->with(['school', 'rating'])->latest('inspection_date')->latest('id')->paginate(config('inspection.per_page'))->withQueryString(),
            'counts' => [
                'draft' => Inspection::where('officer_id', $user->id)->whereIn('status', ['draft', 'unlocked'])->count(),
                'submitted' => $own()->where('status', 'submitted')->count(),
            ],
            // 04-12-2026: Today / This week / This month cards (submitted), as on Inspections in My Area; a card sets From / To
            'recent' => $this->recentCards($own()->where('status', 'submitted'), $request,
                $request->date('from')?->toDateString(), $request->date('to')?->toDateString(), 'inspections.mine', withAll: false),
        ] + $this->filterOptions($request));
    }

    public function area(Request $request)
    {
        $user = $request->user();
        $this->validateFilters($request); // 14-12-2026 (round 33)
        $base = $this->j->reportInspections($user)->whereIn('status', [InspectionStatus::Submitted, InspectionStatus::Unlocked]);
        $query = $this->filtered($base->clone(), $request); // a clone: filtered() adds to the builder it gets, $base stays without dates

        [$from, $to] = $this->period($request);
        $schoolsQ = $this->j->schools($user)->where('status', 'active');
        foreach (['district_id', 'block_id', 'cluster_id'] as $c) {
            if ($request->filled($c)) {
                $schoolsQ->where($c, $request->integer($c)); // 14-12-2026 (round 33): a validated whole number
            }
        }

        return view('inspections.index', [
            'mode' => 'area',
            'recent' => $this->recentCards($base, $request, $from, $to), // 03-12-2026
            'inspections' => $query->clone()->with(['school', 'officer', 'rating'])->latest('submitted_at')->paginate(config('inspection.per_page'))->withQueryString(),
            'counts' => [
                'schools' => $schoolsQ->count(),
                // 03-12-2026: "Schools inspected" dropped: in practice the same figure as the inspections submitted
                'submitted' => $query->clone()->count(),
            ],
            'period' => [$from, $to],
        ] + $this->filterOptions($request));
    }

    public function show(Inspection $inspection)
    {
        $this->authorize('view', $inspection);

        return view('inspections.show', $this->reportData($inspection));
    }

    public function pdf(Inspection $inspection)
    {
        $this->authorize('view', $inspection);
        $data = $this->reportData($inspection);

        // Embed photographs as data URIs so DomPDF needs no remote access; since 25-11-2026 each is fitted
        // into the same 4:3 box (PdfPhoto), so every photo prints at the same size
        $data['images'] = $data['inspection']->evidence
            ->filter(fn ($e) => $e->kind === 'photo' && $e->status === \App\Enums\EvidenceStatus::Uploaded)
            ->mapWithKeys(function ($p) {
            $disk = Storage::disk(EvidenceStorage::DISK);

            return [$p->id => $disk->exists($p->storage_path) ? \App\Support\PdfPhoto::dataUri($disk->get($p->storage_path), $p->mime ?: 'image/jpeg') : null];
        });

        // Official header logos (Modification V4), embedded so DomPDF needs no file or remote access
        $data['logos'] = \App\Support\PdfLogos::all();
        $data['generatedAt'] = now(); // shown as DD-MM-YYYY HH:MM in the footer
        $data += self::qrData($inspection); // 28-11-2026: QR to the public, view-only page

        AuditLogger::log('inspection_pdf', $inspection);
        $name = str_replace('/', '-', $inspection->inspection_no ?: 'draft-'.$inspection->id).'.pdf';

        // Render first, then stamp "Page X of Y" on every page (the total is only known after rendering)
        $dompdf = Pdf::loadView('inspections.pdf', $data)->setPaper('a4')->getDomPDF();
        $dompdf->render();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas = $dompdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 40 - 62, $canvas->get_height() - 30, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 7.5, [0.28, 0.33, 0.41]);

        // 26-11-2026: sent as a download (attachment), never opened in the browser
        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * 28-11-2026: the no-internet declaration form (NET_01 = Yes / NET_02), pre-filled with the school, the inspection and
     * the officer. The officer prints it, gets it signed by the Block / District officer and attaches the scanned PDF.
     */
    public function networkDeclaration(Inspection $inspection)
    {
        $this->authorize('view', $inspection);
        // 28-11-2026: the time of this download is kept against the school's record (first / last / count), drafts too
        $inspection->markDeclarationDownloaded();
        // 28-11-2026: the inspection report itself (every detail entered, no photos) ending with the Declaration section
        $data = $this->reportData($inspection) + ['logos' => \App\Support\PdfLogos::all(), 'generatedAt' => now(), 'declaration' => true]
            + self::qrData($inspection);

        AuditLogger::log('network_declaration_downloaded', $inspection, ['ref_code' => $data['refCode'] ?? null,
            'downloaded_at' => $inspection->declaration_last_at?->toDateTimeString(), 'download_no' => $inspection->declaration_downloads,
            'status' => $inspection->status->value]);
        $name = 'No-internet-declaration-'.($inspection->school?->udise_code ?? $inspection->id).'-'.substr((string) $inspection->inspection_date, 0, 10).'.pdf';

        $dompdf = Pdf::loadView('inspections.pdf', $data)->setPaper('a4')->getDomPDF();
        $dompdf->render();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas = $dompdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 40 - 62, $canvas->get_height() - 30, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 7.5, [0.28, 0.33, 0.41]);

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * 23-11-2026: Inspections / My Inspections as a PDF list, one row per inspection (the full answers are in each report).
     * Same scope and filters as the list, at most config('inspection.master_pdf_max_rows') rows.
     */
    public function exportPdf(Request $request, string $mode)
    {
        abort_unless(in_array($mode, ['mine', 'area'], true), 404);
        $this->validateFilters($request); // 14-12-2026 (round 33)
        $query = $this->exportQuery($request, $mode);
        $count = (clone $query)->count();
        // 04-12-2026 (later, user request "Inspections in My Area PDF not working"): DomPDF needs about 30 ms a row, so a
        // large area list ran for minutes and the button seemed stuck; this list has its own, lower cap
        $max = min(MasterPdf::maxRows(), (int) config('inspection.list_pdf_max_rows', 1000));
        if ($count > $max) {
            return \App\Support\DownloadCheck::refuse($request, number_format($count).' inspections match. A PDF holds at most '.number_format($max)
                .' inspections: narrow the period (From / To) or filter by district, block, cluster or officer.');
        }
        if ($ok = \App\Support\DownloadCheck::ok($request)) { // 14-12-2026 (round 33): only asked whether it fits
            return $ok;
        }
        MasterPdf::prepare();

        // 04-12-2026 (later, user request): the officer and their District / Block / Cluster are printed once at the top
        // (every level); a column that would repeat the same value in every row is left out: My Inspections → Officer,
        // Cluster officer → Block and Cluster, Block officer → Block
        $user = $request->user();
        $area = OfficerCard::for($user);
        $drop = array_merge($mode === 'mine' || $user->level->value === 'cluster' ? ['Officer'] : [], match ($user->level->value) {
            'cluster' => ['Block', 'Cluster'], 'block' => ['Block'], default => [],
        }, $mode === 'area' ? ['Status'] : []); // 15-12-2026 (round 41, user request): no Status column on the In My Area PDF
        $headings = array_values(array_diff(self::LIST_PDF_HEADS, $drop));

        $rows = [];
        $query->with(['school:id,udise_code,name,latitude,longitude', 'officer:id,name', 'block:id,name,code', 'cluster:id,name,code'])
            ->orderBy('inspection_date')->orderBy('id')
            ->chunk(500, function ($list) use (&$rows, $headings) {
                foreach ($list as $i) {
                    $cells = ['Sl' => count($rows) + 1, 'Inspection ID' => $i->inspection_no ?? '—', 'School' => $i->school?->name,
                        'UDISE Code' => $i->school?->udise_code, 'Block' => $i->block?->label, 'Cluster' => $i->cluster?->label,
                        'Officer' => $i->officer?->name, 'Status' => $i->status->label(),
                        'Submitted Date' => $i->submitted_at?->format('d-m-Y') ?? '—', 'Inspection Location Distance (KM)' => self::distanceText($i)];
                    $rows[] = array_map(fn ($h) => $cells[$h], $headings);
                }
            });

        AuditLogger::log('inspections_exported', null, ['mode' => $mode, 'format' => 'pdf', 'rows' => count($rows), 'filters' => $request->query()]);

        return MasterPdf::download($mode === 'mine' ? 'My Inspections' : 'Inspections in My Area', $headings, $rows, $this->filterLabels($request, $mode),
            'inspections-'.$mode.'-'.now()->format('Ymd-His').'.pdf', $area, MasterPdf::ONE_TABLE); // heading at the top of each page only
    }

    /* ---------------- helpers ---------------- */

    /**
     * 14-12-2026 (round 33, user request "find the security issue and fix all reports"): the list / PDF filters were read
     * straight from the query string: an array (?district_id[]=1) gave a server error and any status was accepted. They are
     * validated first; everything after reads only checked values. Area IDs stay scoped by JurisdictionService.
     */
    private function validateFilters(Request $request): void
    {
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from', \App\Support\ReportPeriod::spanRule($request)],
            'all' => ['nullable', 'boolean'],
            'district_id' => ['nullable', 'integer', 'min:1'],
            'block_id' => ['nullable', 'integer', 'min:1'],
            'cluster_id' => ['nullable', 'integer', 'min:1'],
            'officer_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', \Illuminate\Validation\Rule::in(array_column(InspectionStatus::cases(), 'value'))],
            'school' => ['nullable', 'string', 'max:100'],
        ], ['to.after_or_equal' => 'The To date must be on or after the From date.']);
    }

    /**
     * 14-12-2026 (round 33): the district / block IDs the viewer may list blocks / clusters for. A client ID outside the
     * viewer's area gave the block and cluster names of another district; now it falls back to the viewer's own area.
     *
     * @return array{0: ?int, 1: ?int} [district id, block id]
     */
    private function scopedArea(User $user, Request $request): array
    {
        $jur = $this->j->current($user);
        $districtId = $request->integer('district_id') ?: null;
        $blockId = $request->integer('block_id') ?: null;
        $districts = match (true) {
            $user->level->isStateWide() => null, // every district
            $user->level->isVsk() => $user->vskDistrictIds(),
            default => array_filter([$jur?->district_id]),
        };
        if ($districtId && $districts !== null && ! in_array($districtId, array_map('intval', $districts), true)) {
            $districtId = null;
        }
        $districtId ??= $jur?->district_id;
        if ($blockId) {
            $block = Block::find($blockId, ['id', 'district_id']);
            $ok = $block && ($districts === null || in_array((int) $block->district_id, array_map('intval', $districts), true))
                && (! $jur?->block_id || (int) $jur->block_id === $blockId);
            $blockId = $ok ? $blockId : null;
        }
        $blockId ??= $jur?->block_id;

        return [$districtId, $blockId];
    }

    /** The export base: own inspections, or the jurisdiction's submitted ones. Cluster users export only their own (PRD 3.2). */
    private function exportQuery(Request $request, string $mode): Builder
    {
        $user = $request->user();
        // 04-12-2026 (user request): every download lists submitted (or unlocked) inspections only, no drafts or cancelled
        $base = ($mode === 'mine' || $user->level->value === 'cluster'
            ? \App\Support\ActiveSchools::inspections(Inspection::where('officer_id', $user->id)) // round 36: active schools only
            : $this->j->reportInspections($user))->whereIn('status', [InspectionStatus::Submitted, InspectionStatus::Unlocked]);

        return $this->filtered($base, $request, own: $mode === 'mine');
    }

    /** Readable filter chips for the PDF. */
    private function filterLabels(Request $request, string $mode): array
    {
        $own = $mode === 'mine';
        $period = null;
        if (! $own && $this->allDates($request)) {
            $period = 'Period: All dates';
        } elseif (! $own || $request->filled('from') || $request->filled('to')) {
            [$from, $to] = $this->period($request);
            $period = 'Period: '.\Illuminate\Support\Carbon::parse($from)->format('d-m-Y').' to '.\Illuminate\Support\Carbon::parse($to)->format('d-m-Y');
        }
        $status = $own && $request->status ? (InspectionStatus::tryFrom((string) $request->status)?->label() ?? ucfirst((string) $request->status)) : null;

        return array_values(array_filter([
            // 04-12-2026 (later): the officer is on the card at the top of the PDF (OfficerCard), so no "Downloaded by" chip
            $period,
            $request->district_id ? 'District: '.(District::find((int) $request->district_id)?->label ?? '—') : null,
            $request->block_id ? 'Block: '.(Block::find((int) $request->block_id)?->label ?? '—') : null,
            $request->cluster_id ? 'Cluster: '.(Cluster::find((int) $request->cluster_id)?->label ?? '—') : null,
            $request->officer_id ? 'Inspecting officer: '.(User::find((int) $request->officer_id)?->name ?? '—') : null,
            $status ? 'Status: '.($request->status === 'draft' ? 'Draft / unlocked' : $status) : null,
            $request->school ? 'School: '.$request->school : null,
        ]));
    }

    /**
     * 28-11-2026: the QR printed on the inspection PDF and the declaration form: it opens the public, view-only page of
     * this inspection (InspectionVerifyController). A cancelled inspection gets none.
     *
     * @return array{verifyUrl: ?string, qr: ?string}
     */
    public static function qrData(Inspection $inspection): array
    {
        if ($inspection->status === \App\Enums\InspectionStatus::Cancelled) {
            return ['verifyUrl' => null, 'qr' => null, 'refCode' => null];
        }
        $url = $inspection->verifyUrl();

        // 28-11-2026: the same printed reference code on the report PDF and the declaration form (and the scanned page)
        return ['verifyUrl' => $url, 'qr' => \App\Support\QrCode::dataUri($url), 'refCode' => $inspection->refCode()];
    }

    /** The report data (web report, PDF, declaration form). */
    public function reportData(Inspection $inspection): array
    {
        $inspection->load(['school.district', 'school.block', 'school.cluster', 'school.category', 'officer.designation',
            'answers', 'absentTeachers', 'classroomObservations.tlmItems', 'fundPositions', 'evidence.category', 'remarks', 'unlocker']);

        return [
            'inspection' => $inspection,
            'steps' => Q::steps(),
            'questions' => Q::questions(),
            'answers' => $inspection->answerMap(),
            'remarks' => $inspection->remarksMap(),
            'startDistance' => $inspection->distanceFromSchool($inspection->start_lat, $inspection->start_lng),
            'submitDistance' => $inspection->distanceFromSchool($inspection->submit_lat, $inspection->submit_lng),
            'photoCategories' => \App\Models\MasterValue::ofType('photo_category')->get(),
            'rating' => $rating = $inspection->rating()->with('scheme:id,version,bands')->first(), // New Module 3
            'previousRating' => $rating?->isRated() ? $inspection->previousRating() : null, // Modification V7
            // 09-12-2026: VSK follow-up notes and the questions answered No they can be written on
            'vskNotes' => $inspection->officer_level === \App\Enums\UserLevel::Cluster->value
                ? $inspection->vskNotes()->with('author:id,name')->get() : collect(), // only CRCC inspections take notes
            'vskQuestions' => \App\Support\VskFollowUp::questions($inspection->answerMap()),
            // 09-12-2026: VSK Inspection Verifications (submitted ones, and the viewer's own draft); CRCC inspections only
            'verifications' => $inspection->officer_level === \App\Enums\UserLevel::Cluster->value
                ? $inspection->verifications()->where(fn ($q) => $q->where('status', \App\Models\InspectionVerification::SUBMITTED)->orWhere('user_id', auth()->id()))
                    ->with(['items', 'author:id,name,level'])->latest('submitted_at')->get() : collect(),
        ];
    }

    /** 03-12-2026: "All" on Inspections in My Area: no date limit. Dates the user typed always win over it. */
    private function allDates(Request $request): bool
    {
        return $request->boolean('all') && ! $request->filled('from') && ! $request->filled('to');
    }

    /** [from, to]; [null, null] in All mode. */
    private function period(Request $request): array
    {
        if ($this->allDates($request)) {
            return [null, null];
        }

        return [
            $request->date('from')?->toDateString() ?? now()->startOfMonth()->toDateString(),
            $request->date('to')?->toDateString() ?? now()->toDateString(),
        ];
    }

    /**
     * 03-12-2026: the Today / This week (Monday–today) / This month cards of Inspections in My Area (and, 04-12-2026, My Inspections): submitted inspections
     * in each range with the page's other filters (area, officer, school, status), in one query. Each card links to its
     * range; the one equal to the current From / To is active.
     */
    private function recentCards(Builder $base, Request $request, ?string $from, ?string $to, string $route = 'inspections.area', bool $withAll = true): array
    {
        // 03-12-2026: a 4th card, All (every submitted inspection, no date limit), counted in the same query
        $today = today();
        $ranges = [
            'today' => [$today->copy(), 'Today', $today->format('D d M'), 'bi-calendar-day', 'primary'],
            'week' => [$today->copy()->startOfWeek(), 'This week', $today->copy()->startOfWeek()->format('d M').' – '.$today->format('d M'), 'bi-calendar-week', 'accent'],
            'month' => [$today->copy()->startOfMonth(), 'This month', $today->format('F Y'), 'bi-calendar-month', 'success'],
        ];
        $row = $this->filtered($base->clone(), $request, own: $route !== 'inspections.area', dates: false)->toBase()->reorder()
            ->where('inspection_date', '<=', $today->toDateString())
            ->select([])->selectRaw('sum(case when inspection_date >= ? then 1 else 0 end) as today, sum(case when inspection_date >= ? then 1 else 0 end) as week, sum(case when inspection_date >= ? then 1 else 0 end) as month, count(*) as total',
                [$ranges['today'][0]->toDateString(), $ranges['week'][0]->toDateString(), $ranges['month'][0]->toDateString()])
            ->first();
        $keep = $request->except(['page', 'from', 'to', 'all']);

        $cards = collect($ranges)->map(fn ($r, $k) => [
            'label' => $r[1], 'dates' => $r[2], 'icon' => $r[3], 'tone' => $r[4],
            'count' => (int) ($row->{$k} ?? 0),
            'from' => $r[0]->toDateString(), 'to' => $today->toDateString(),
            'url' => route($route, ['from' => $r[0]->toDateString(), 'to' => $today->toDateString()] + $keep),
            'active' => $from === $r[0]->toDateString() && $to === $today->toDateString(),
        ])->all();
        if (! $withAll) { // 04-12-2026: My Inspections has its own Submitted (all dates) card
            return $cards;
        }
        $cards['all'] = [
            'label' => 'All', 'dates' => 'All dates', 'icon' => 'bi-calendar-range', 'tone' => 'indigo',
            'count' => (int) ($row->total ?? 0), 'from' => null, 'to' => null,
            'url' => route('inspections.area', ['all' => 1] + $keep),
            'active' => $this->allDates($request),
        ];

        return $cards;
    }

    private function filtered(Builder $q, Request $request, bool $own = false, bool $dates = true): Builder
    {
        // 03-12-2026: $dates = false keeps every filter but the From / To dates (the Today / week / month cards)
        if ($dates && ! $this->allDates($request) && (! $own || $request->filled('from') || $request->filled('to'))) {
            [$from, $to] = $this->period($request);
            $q->where('inspection_date', '>=', $from)->where('inspection_date', '<=', $to);
        }

        return $q
            ->when($request->district_id, fn ($w, $v) => $w->where('inspections.district_id', $v))
            ->when($request->block_id, fn ($w, $v) => $w->where('inspections.block_id', $v))
            ->when($request->cluster_id, fn ($w, $v) => $w->where('inspections.cluster_id', $v))
            ->when($request->officer_id, fn ($w, $v) => $w->where('officer_id', $v))
            // 15-12-2026 (round 43, user request): no Status filter on Inspections in My Area: only My Inspections reads it
            ->when($own ? $request->status : null, fn ($w, $v) => $v === 'draft' ? $w->whereIn('status', ['draft', 'unlocked']) : $w->where('status', $v))
            ->when($request->school, fn ($w, $v) => $w->whereHas('school', fn ($s) => \App\Support\SchoolSearch::apply($s, (string) $v)));
    }

    private function filterOptions(Request $request): array
    {
        $user = $request->user();
        [$districtId, $blockId] = $this->scopedArea($user, $request); // 14-12-2026 (round 33): never another area's names

        return [
            'districts' => $user->level->isStateWide() ? District::orderBy('name')->get()
                : ($user->level->isVsk() && count($user->vskDistrictIds()) > 1 ? District::whereIn('id', $user->vskDistrictIds())->orderBy('name')->get() : collect()), // 09-12-2026: a VSK user's districts
            'blocks' => $districtId && in_array($user->level->value, ['state_admin', 'state', 'district', 'vsk'], true) ? Block::where('district_id', $districtId)->orderBy('name')->get() : collect(),
            'clusters' => $blockId && $user->level->value !== 'cluster' ? Cluster::where('block_id', $blockId)->orderBy('name')->get() : collect(),
            'officers' => $user->level->value !== 'cluster'
                ? $this->j->users($user)->whereIn('id', $this->j->reportInspections($user)->select('officer_id'))->orderBy('name')->get(['id', 'name'])
                : collect(),
        ];
    }
}
