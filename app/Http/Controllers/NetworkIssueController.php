<?php

namespace App\Http\Controllers;

use App\Enums\InspectionStatus;
use App\Models\District;
use App\Models\InspectionAnswer;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\JurisdictionService;
use App\Support\MasterPdf;
use App\Support\OfficerCard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Modification V11 item 2: inspections where the officer reported an internet / network problem
 * at the school (NET_01 = yes; the remark is optional since 25-11-2026), so the administration can arrange and raise it.
 * Scoped through JurisdictionService; drafts are included (the problem is often met mid-inspection).
 * 25-11-2026: the filtered list also downloads as PDF.
 */
class NetworkIssueController extends Controller
{
    public function __construct(private JurisdictionService $j) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $f = $this->filters($request);
        $query = $this->query($user, $f);

        $rows = $query->clone()->with(['school', 'officer', 'district', 'block'])
            ->latest('inspection_date')->latest('id')
            ->paginate(config('inspection.per_page'))->withQueryString();
        $remarks = InspectionAnswer::whereIn('inspection_id', $rows->pluck('id'))->where('question_code', 'NET_01')->pluck('remarks', 'inspection_id');

        // 03-12-2026: reports per district (state-wide view) or per block, for the "Where the problems are" chart
        $byDistrict = $user->level->isStateWide() && empty($f['district_id']);
        $col = $byDistrict ? 'district_id' : 'block_id';
        $counts = $query->clone()->toBase()->reorder()->whereNotNull($col)->selectRaw("$col as area_id, count(*) as n")->groupBy($col)
            ->orderByDesc('n')->pluck('n', 'area_id');
        $names = $counts->isEmpty() ? collect() : ($byDistrict ? District::class : \App\Models\Block::class)::whereIn('id', $counts->keys())->get(['id', 'name', 'code'])->keyBy('id');
        $byArea = $counts->map(fn ($n, $id) => ['name' => $names[$id]->label ?? '—', 'count' => (int) $n])->values();

        return view('reports.network.index', [
            'byArea' => $byArea,
            'byAreaLevel' => $byDistrict ? 'district' : 'block',
            'rows' => $rows,
            'remarks' => $remarks,
            'declarations' => self::declarations($rows->pluck('id')->all()), // 28-11-2026
            'total' => $query->clone()->count(),
            'schools' => $query->clone()->distinct('school_id')->count('school_id'),
            'submitted' => $query->clone()->whereIn('status', [InspectionStatus::Submitted, InspectionStatus::Unlocked])->count(), // 03-12-2026: the third tile
            'districts' => $user->level->isStateWide() ? District::orderBy('name')->get(['id', 'code', 'name']) : collect(), // others see their own area only
            'f' => $f,
        ]);
    }

    /** 04-12-2026 (later): columns of the Network Issues PDF. */
    public const PDF_HEADS = ['Sl', 'Date & time', 'UDISE', 'School', 'Block', 'District', 'Officer', 'Status', 'Problem reported', 'Declaration', 'Declaration form downloaded'];

    /**
     * 25-11-2026: the list with the screen's filters as an A4 landscape PDF.
     * 04-12-2026 (later, user request "District, Block and the table heading must not repeat in the list"): the officer
     * card at the top (OfficerCard, no "Downloaded by" chip); District is left out when it is the same in every row (a
     * District / Block / Cluster officer, or a district filter), Block for a Block or Cluster officer; one table, so the
     * heading prints at the top of each page only (at most list_pdf_max_rows rows).
     */
    public function exportPdf(Request $request)
    {
        $user = $request->user();
        $f = $this->filters($request);
        $query = $this->query($user, $f);
        $count = $query->clone()->count();
        $max = min(MasterPdf::maxRows(), (int) config('inspection.list_pdf_max_rows', 1000));
        if ($count > $max) {
            return \App\Support\DownloadCheck::refuse($request, number_format($count).' reports match. A PDF holds at most '.number_format($max).': choose a district or a shorter period.');
        }
        if ($ok = \App\Support\DownloadCheck::ok($request)) { // 14-12-2026 (round 33)
            return $ok;
        }
        MasterPdf::prepare();

        $drop = array_merge(! $user->level->isStateWide() || ! empty($f['district_id']) ? ['District'] : [],
            in_array($user->level->value, ['block', 'cluster'], true) ? ['Block'] : []);
        $headings = array_values(array_diff(self::PDF_HEADS, $drop));

        $list = $query->clone()->with(['school:id,udise_code,name', 'officer:id,name', 'district:id,code,name', 'block:id,code,name'])
            ->latest('inspection_date')->latest('id')->get();
        $remarks = InspectionAnswer::whereIn('inspection_id', $list->pluck('id'))->where('question_code', 'NET_01')->pluck('remarks', 'inspection_id');
        $decl = self::declarations($list->pluck('id')->all());
        $rows = $list->values()->map(function ($i, $n) use ($remarks, $decl, $headings) {
            // 28-11-2026: date with the start time; Status says when it is not submitted; when the declaration form was downloaded
            $cells = ['Sl' => $n + 1, 'Date & time' => $i->inspection_date->format('d-m-Y').($i->started_at ? ' '.$i->started_at->format('h:i A') : ''),
                'UDISE' => $i->school->udise_code, 'School' => $i->school->name, 'Block' => $i->block?->label, 'District' => $i->district?->label,
                'Officer' => $i->officer->name, 'Status' => $i->status->label(), 'Problem reported' => filled($remarks[$i->id] ?? null) ? $remarks[$i->id] : 'No remark',
                'Declaration' => self::declarationText($decl[$i->id] ?? null),
                'Declaration form downloaded' => $i->declaration_last_at ? $i->declaration_last_at->format('d-m-Y h:i A').' ('.(int) $i->declaration_downloads.'×)'.($i->ref_code ? ' · '.$i->ref_code : '') : 'Not downloaded'];

            return array_map(fn ($h) => $cells[$h], $headings);
        })->all();

        $chips = array_values(array_filter([
            ($f['district_id'] ?? null) && ($d = District::find($f['district_id'])) ? 'District: '.$d->label : null,
            ($f['from'] ?? null) ? 'From: '.Carbon::parse($f['from'])->format('d-m-Y') : null,
            ($f['to'] ?? null) ? 'To: '.Carbon::parse($f['to'])->format('d-m-Y') : null,
            'Reports: '.$count.' · Schools: '.$query->clone()->distinct('school_id')->count('school_id'),
        ]));
        AuditLogger::log('network_issues_exported', null, ['format' => 'pdf', 'filters' => array_filter($f), 'rows' => count($rows)]);

        return MasterPdf::download('Network Issues at Schools', $headings, $rows, $chips, 'network-issues-'.now()->format('Y-m-d').'.pdf',
            OfficerCard::for($user), MasterPdf::ONE_TABLE);
    }

    /**
     * 28-11-2026: the no-internet declaration of each inspection: NET_02 ticked, and the signed PDFs (document evidence
     * with question_code NET_02). Two queries for the whole page.
     *
     * @return array<int, array{ticked: bool, docs: \Illuminate\Support\Collection}>
     */
    public static function declarations(array $ids): array
    {
        if (! $ids) {
            return [];
        }
        $ticked = InspectionAnswer::whereIn('inspection_id', $ids)->where('question_code', 'NET_02')->get(['inspection_id', 'value'])
            ->filter(fn ($a) => in_array('agree', (array) $a->value, true))->pluck('inspection_id')->flip();
        $docs = \App\Models\InspectionEvidence::whereIn('inspection_id', $ids)->where('kind', 'document')->where('question_code', 'NET_02')
            ->where('status', \App\Enums\EvidenceStatus::Uploaded)->get()->groupBy('inspection_id');
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = ['ticked' => $ticked->has($id), 'docs' => $docs->get($id, collect())];
        }

        return $out;
    }

    public static function declarationText(?array $d): string
    {
        if (! $d || (! $d['ticked'] && $d['docs']->isEmpty())) {
            return 'Missing';
        }

        return ($d['ticked'] ? 'Declared' : 'Not declared').' · '.($d['docs']->isNotEmpty() ? 'Signed PDF attached' : 'Signed PDF missing');
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from', \App\Support\ReportPeriod::spanRule($request)], // 14-12-2026 (round 33): at most 5 years
            'district_id' => ['nullable', 'integer'],
        ]);
    }

    /** Non-cancelled inspections in the user's jurisdiction with NET_01 = yes, filtered. */
    private function query(User $user, array $f): Builder
    {
        // NET_01 = yes, read through the model cast (the JSON column compares differently on MySQL and SQLite)
        $yes = InspectionAnswer::where('question_code', 'NET_01')->whereNotNull('value')
            ->whereIn('inspection_id', $this->j->reportInspections($user)->select('id'))
            ->get(['inspection_id', 'value'])->filter(fn ($a) => $a->value === 'yes')->pluck('inspection_id');

        return $this->j->reportInspections($user)
            ->where('status', '!=', InspectionStatus::Cancelled)
            ->whereIn('id', $yes)
            ->when($f['from'] ?? null, fn ($q, $d) => $q->where('inspection_date', '>=', $d))
            ->when($f['to'] ?? null, fn ($q, $d) => $q->where('inspection_date', '<=', $d))
            ->when($f['district_id'] ?? null, fn ($q, $d) => $q->where('district_id', $d));
    }
}
