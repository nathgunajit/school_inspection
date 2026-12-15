<?php

namespace App\Http\Controllers;

use App\Enums\InspectionStatus;
use App\Exports\MySchoolsExport;
use App\Models\Block;
use App\Models\Cluster;
use App\Models\District;
use App\Models\School;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\InspectionStartGuard;
use App\Services\DistrictBoundaryService;
use App\Services\JurisdictionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/** School search within the officer's jurisdiction (PRD 7.4). */
class SchoolController extends Controller
{
    public function __construct(private JurisdictionService $j, private InspectionStartGuard $startGuard) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $q = trim((string) $request->q);
        // 28-11-2026: every school of the officer's area is listed (paginated, not inspected first) even without a
        // search; the search narrows it. 01-12-2026: name / UDISE search only (no District / Block / Cluster filters).
        // 03-12-2026: once near-schools.js knows the position (?lat=&lng=), the list is nearest first; a bad value is ignored
        $pos = $this->position($request);
        $query = $this->withBadges($this->listQuery($user, $request, false), $user);
        if ($pos) {
            $query->reorder()->orderByRaw("schools.status = 'active' desc")->orderByRaw('schools.latitude is null');
            $this->orderByDistance($query, ...$pos)->orderBy('schools.name')->orderBy('schools.id');
        }
        $schools = $this->paginateLean($query, ['block', 'cluster', 'category', 'latestRatedInspection.rating']) // V6 Module 9: current rating
            ->withQueryString();

        // Live search (typing): return only the result list
        if ($request->ajax()) {
            return response()->json([
                'html' => view('schools._results', ['schools' => $schools, 'q' => $q, 'near' => (bool) $pos, 'todayIds' => \App\Support\StartRadius::todaySchoolIds($user)])->render(),
                'total' => $schools?->total() ?? 0,
            ]);
        }

        // Exact UDISE match -> go straight to the school
        if ($schools && ctype_digit($q) && strlen($q) === 11 && $schools->total() === 1) {
            return redirect()->route('schools.show', $schools->first());
        }

        // 01-12-2026: the "Schools near you" map above the list (resources/js/near-schools.js)
        $nearConfig = [
            'tiles' => config('inspection.map.tiles'), 'attribution' => config('inspection.map.attribution'),
            'center' => config('inspection.map.center'), 'zoom' => config('inspection.map.zoom'),
            'nearby' => route('schools.nearby'),
            'gate' => \App\Support\StartRadius::enabled(), // 01-12-2026: Open only inside the verification radius
            'capture' => $request->user()->level === \App\Enums\UserLevel::Cluster, // 10-12-2026 (round 6): a CRCC may open a school without a location (captured at start)
            'routing' => config('inspection.map.routing'),
            'areaPins' => route('schools.area-pins'), // 04-12-2026: every school of the area + counts
            'pin' => route('schools.pin'),
            // 04-12-2026: the KML boundary: the officer's district outline (map:boundaries), else the state outline
            'outline' => app(DistrictBoundaryService::class)->urlForId($this->j->current($user)?->district_id),
            'stateOutline' => ($p = config('inspection.map.geojson.state')) && is_file(public_path($p)) ? asset($p) : null,
            ...MapController::layerConfig(config('inspection.map.school_layer')), // 05-12-2026 (user request): the Map View's base maps (Layers button); later: opens on Google Streets
        ];

        return view('schools.index', ['schools' => $schools, 'q' => $q, 'near' => (bool) $pos, 'nearConfig' => $nearConfig, 'todayIds' => \App\Support\StartRadius::todaySchoolIds($user)]);
    }

    /**
     * 01-12-2026: the schools of the officer's jurisdiction nearest to their current position, for the Find School
     * map (JSON): the `nearby.max` nearest, nearest first, with the distance. Each school says whether the officer is
     * inside its radius (03-12-2026: School Display Settings, StartRadius::radiusFor(), 500 m by default, one
     * state-wide value; was the Coverage settings radius); schools outside are still listed. `q` narrows
     * the list to the name / UDISE search. The position only measures distances: it is never stored, and the schools
     * stay inside the officer's jurisdiction.
     */
    public function nearby(Request $request)
    {
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $user = $request->user();
        $lat = (float) $data['lat'];
        $lng = (float) $data['lng'];
        $q = trim((string) ($data['q'] ?? ''));

        $search = new Request(['q' => $q]);
        // 1) pick the nearest schools with a light query (ids only, no badge sub-queries): flat distance in SQL, so
        //    it works on MySQL and SQLite; 2) load those with the badges; the exact distance is computed below
        $ids = $this->orderByDistance($this->listQuery($user, $search, false)
            ->select('schools.id', 'sv.last_inspected_on')->selectRaw('coalesce(sv.visits, 0) as visits')
            ->where('schools.status', 'active')->whereNotNull('schools.latitude')->whereNotNull('schools.longitude')
            ->reorder(), $lat, $lng)->orderBy('schools.id')
            ->limit(max(1, (int) config('inspection.nearby.max', 60)))
            ->toBase()->pluck('id')->all();

        $window = \App\Models\InspectionStartSetting::current()->windowLabel() ?? 'this month';
        $radiusFor = fn (?int $districtId): int => \App\Support\StartRadius::radiusFor($districtId); // memoized per district
        $todayIds = \App\Support\StartRadius::todaySchoolIds($user);
        $rows = ($ids === [] ? collect() : $this->withBadges($this->listQuery($user, $search, false), $user)
            ->whereIn('schools.id', $ids)->with(['block:id,name,code', 'cluster:id,name,code'])->get())
            ->each(function (School $s) use ($lat, $lng, $radiusFor) {
                $s->setAttribute('km', \App\Support\StartRadius::distanceM($lat, $lng, (float) $s->latitude, (float) $s->longitude) / 1000);
                $s->setAttribute('radius_m', $radiusFor($s->district_id));
                $s->setAttribute('inside', $s->km * 1000 <= $s->radius_m);
            })->sortBy('km')->values();

        $schools = $rows->map(fn (School $s) => $this->pinRow($s, $window, $todayIds) + ['km' => round($s->km, 3), 'inside' => $s->inside]);

        return response()->json([
            'q' => $q,
            'gate' => \App\Support\StartRadius::enabled(),
            // the radius of the officer's own district (or the state default), for the status line
            'radius_m' => $radiusFor($this->j->current($user)?->district_id),
            'total' => $schools->count(),
            'within' => $rows->where('inside', true)->count(),
            'nearest_km' => $rows->isNotEmpty() ? round($rows->first()->km, 3) : null,
            'schools' => $schools,
        ]);
    }

    /** One school of the Find School map with its badges (nearby() and pin()); `km` / `inside` are added by nearby(). */
    private function pinRow(School $s, string $window, array $todayIds): array
    {
        $blocked = $s->other_draft || $s->other_this_month || $s->other_level_today;
        $tags = [];
        if ($s->mine_today) { $tags[] = 'Your inspection today'; }
        if ($s->other_draft) { $tags[] = 'Draft by another officer'; }
        elseif ($s->other_this_month) { $tags[] = 'Inspected '.$window; }
        elseif ($s->other_level_today) { $tags[] = 'Inspected today by another level'; }
        $tags[] = $s->last_inspected_on
            ? 'Last inspected '.\Illuminate\Support\Carbon::parse($s->last_inspected_on)->format('d M Y')
            : 'Not inspected yet';

        return [
            'key' => $s->getRouteKey(),
            'name' => $s->name,
            'udise' => $s->udise_code,
            'lat' => (float) $s->latitude,
            'lng' => (float) $s->longitude,
            'radius_m' => \App\Support\StartRadius::radiusFor($s->district_id),
            'today' => in_array($s->id, $todayIds, true), // on Today's Schools: opens from anywhere
            'area' => trim(($s->cluster?->label ?? '').', '.($s->block?->label ?? ''), ', '),
            'url' => route('schools.show', $s),
            // pin colour: orange = my inspection today, purple = Inspection day (on Today's Schools, not started; 05-12-2026),
            // grey = another officer blocks it, teal = inspected this week (Mon-today, 05-12-2026), green = inspected before, red = not yet
            'status' => $s->mine_today ? 'in_progress'
                : (in_array($s->id, $todayIds, true) ? 'today'
                : ($blocked ? 'available'
                : (! $s->last_inspected_on ? 'pending'
                : (\Illuminate\Support\Carbon::parse($s->last_inspected_on)->gte(today()->startOfWeek(\Carbon\CarbonInterface::MONDAY)) ? 'week' : 'inspected')))),
            'blocked' => (bool) $blocked,
            'tags' => $tags,
        ];
    }

    /**
     * 04-12-2026: every active school with a map location in the officer's area (State all, District its district,
     * Block its block, Cluster its cluster: JurisdictionService) for the Find School map, as light rows
     * [name, udise, lat, lng, st, cluster_id] (st: t = my inspection today, d = Inspection day (on Today's Schools, not
     * started), w = inspected this week (Mon-today), i = inspected before, p = not yet; d / w added 05-12-2026; 05-12-2026
     * cluster_id + `areas` labels c / b / d for the group hover), plus the
     * area counts. The badges and the link of one school come from pin() (by UDISE) when its popup opens: badges and
     * encrypted keys for 44,000 rows were too heavy (4.8 MB, 3.8 s for the State Admin).
     */
    public function areaPins(Request $request)
    {
        $user = $request->user();
        $mineToday = \App\Models\Inspection::where('officer_id', $user->id)->where('inspection_date', today()->toDateString())
            ->where('status', '!=', InspectionStatus::Cancelled)->pluck('school_id')->flip();

        // 05-12-2026 (user request "load time"): one lean query over the active schools of the area (no visits join, no
        // sort; "inspected" is an IN sub-query run once), which also gives the totals (was a second count query)
        $vis = \App\Support\InspectionVisibility::sql($user, 'i');
        $all = \App\Support\WholeSchoolScan::apply($this->j->schools($user), $this->j->scopeKey($user) === 'state')->where('schools.status', 'active')->toBase()
            ->select(['schools.id', 'schools.name', 'schools.udise_code', 'schools.latitude', 'schools.longitude', 'schools.cluster_id'])
            // 05-12-2026 (user request): done = 2 when inspected this week (Monday to today), 1 when inspected before
            ->selectRaw("case when schools.id in (select i.school_id from inspections i where i.status in (?, ?) and i.deleted_at is null and i.inspection_date >= ?$vis) then 2
                when schools.id in (select i.school_id from inspections i where i.status in (?, ?) and i.deleted_at is null$vis) then 1 else 0 end as done",
                [InspectionStatus::Submitted->value, InspectionStatus::Unlocked->value, today()->startOfWeek(\Carbon\CarbonInterface::MONDAY)->toDateString(),
                    InspectionStatus::Submitted->value, InspectionStatus::Unlocked->value])
            ->get();
        $todayIds = array_flip(\App\Support\StartRadius::todaySchoolIds($user)); // Inspection day: the officer's Today's Schools
        $rows = $all->filter(fn ($s) => $s->latitude !== null && $s->longitude !== null)->values()
            ->map(fn ($s) => [
                $s->name, $s->udise_code, round((float) $s->latitude, 6), round((float) $s->longitude, 6),
                isset($mineToday[$s->id]) ? 't' : (isset($todayIds[$s->id]) ? 'd' : ((int) $s->done === 2 ? 'w' : ((int) $s->done === 1 ? 'i' : 'p'))),
                (int) $s->cluster_id,
            ]);

        // 05-12-2026 (user request): the District / Block / Cluster names for the hover of a group of schools (near-schools.js)
        $clusters = Cluster::whereIn('id', $rows->pluck(5)->unique()->values())->get(['id', 'name', 'code', 'block_id']);
        $blocks = Block::whereIn('id', $clusters->pluck('block_id')->unique()->values())->get(['id', 'name', 'code', 'district_id']);
        $districts = District::whereIn('id', $blocks->pluck('district_id')->unique()->values())->get(['id', 'name', 'code']);

        // 04-12-2026 (later, user request): only the total schools of the area and how many have a blank Lat / Long
        $c = (object) ['n' => $all->count(), 'blank' => $all->count() - $rows->count()];

        return response()->json([
            'gate' => \App\Support\StartRadius::enabled(),
            'radius_m' => \App\Support\StartRadius::radiusFor(),
            'total' => $rows->count(),
            'counts' => ['schools' => (int) ($c->n ?? 0), 'no_location' => (int) ($c->blank ?? 0)],
            'schools' => $rows,
            'areas' => [
                'c' => (object) $clusters->mapWithKeys(fn ($c) => [$c->id => [$c->label, (int) $c->block_id]])->all(),
                'b' => (object) $blocks->mapWithKeys(fn ($b) => [$b->id => [$b->label, (int) $b->district_id]])->all(),
                'd' => (object) $districts->mapWithKeys(fn ($d) => [$d->id => $d->label])->all(),
            ],
        ]);
    }

    /** 04-12-2026: the badges of one area school (?udise=), for its Find School map popup (the client measures the distance). */
    public function pin(Request $request)
    {
        $udise = (string) $request->validate(['udise' => ['required', 'string', 'max:20']])['udise'];
        $user = $request->user();
        $s = $this->withBadges($this->listQuery($user, new Request, false), $user)->reorder() // inside the area only: else 404
            ->where('schools.udise_code', $udise)->with(['block:id,name,code', 'cluster:id,name,code'])->firstOrFail();

        return response()->json($this->pinRow($s, \App\Models\InspectionStartSetting::current()->windowLabel() ?? 'this month',
            \App\Support\StartRadius::todaySchoolIds($user)));
    }

    /**
     * 05-12-2026 (user request "My School load time"): a page of listQuery() as a deferred join. The state-wide list sorted
     * 44,000 full rows (and, on Find School, ran the badge sub-queries for each) to keep 25; now a light query sorts the
     * ids alone (same filters and order), then only those 25 are loaded with their columns, badges and relations.
     */
    private function paginateLean(Builder $query, array $with): \Illuminate\Pagination\LengthAwarePaginator
    {
        $perPage = (int) config('inspection.per_page');
        $page = \Illuminate\Pagination\Paginator::resolveCurrentPage();
        $lean = $query->toBase()->cloneWithout(['columns'])->cloneWithoutBindings(['select'])
            ->select('schools.id', 'sv.last_inspected_on')->selectRaw('coalesce(sv.visits, 0) as visits');
        $total = (clone $lean)->getCountForPagination();
        $ids = $total ? (clone $lean)->forPage($page, $perPage)->get()->pluck('id')->map(fn ($id) => (int) $id)->all() : [];
        $order = array_flip($ids);
        $rows = $ids === [] ? collect() : (clone $query)->reorder()->whereIn('schools.id', $ids)->with($with)->get()
            ->sortBy(fn ($s) => $order[$s->id] ?? PHP_INT_MAX)->values();

        return new \Illuminate\Pagination\LengthAwarePaginator($rows, $total, $perPage, $page,
            ['path' => \Illuminate\Pagination\Paginator::resolveCurrentPath(), 'pageName' => 'page']);
    }

    /** Find School badges: my inspection today, another officer's draft, window block, other level today. */
    private function withBadges(Builder $query, User $user): Builder
    {
        return $query
            ->withExists(['inspections as mine_today' => fn ($w) => $w->where('officer_id', $user->id)
                ->where('inspection_date', today()->toDateString())->where('status', '!=', InspectionStatus::Cancelled)])
            // Modification V3: another officer's open draft / completed by another officer this month
            ->withExists(['inspections as other_draft' => InspectionStartGuard::otherDraft($user)])
            ->withExists(['inspections as other_this_month' => InspectionStartGuard::otherInWindow($user)])
            ->withExists(['inspections as other_level_today' => InspectionStartGuard::otherLevelToday($user)]); // 26-11-2026
    }

    /**
     * 23-11-2026 (V14): auto-suggestions for the school search boxes (resources/js/school-suggest.js), by name
     * or UDISE prefix, always inside the user's jurisdiction. Active schools only, except `all=1` for master managers.
     */
    public function suggest(Request $request)
    {
        $user = $request->user();
        $q = trim(mb_substr((string) $request->q, 0, 100));
        if (mb_strlen($q) < 2) {
            return response()->json(['items' => []]);
        }
        $all = $request->boolean('all') && $user->can('manage_masters');

        $base = $this->j->schools($user)->when(! $all, fn ($w) => $w->where('status', 'active'));
        // 26-11-2026: FULLTEXT word-start match first (fast), the exact "contains" search when it finds nothing
        $items = \App\Support\SchoolSearch::live($base, $q, fn ($w) => $w->with(['cluster:id,name,code', 'block:id,name,code'])
            ->orderBy('name')->limit(10)->get(['id', 'udise_code', 'name', 'status', 'cluster_id', 'block_id']), 'split')
            ->map(fn (School $s) => [
                'udise' => $s->udise_code,
                'name' => $s->name,
                'area' => trim(($s->cluster?->label ?? '').' · '.($s->block?->label ?? ''), ' ·'),
                'status' => $s->status,
            ]);

        return response()->json(['items' => $items]);
    }

    /**
     * 23-11-2026: My Schools, every school in the officer's own jurisdiction (cluster, block, district or the whole
     * state, through JurisdictionService), listed without a search, with inspection progress and an Excel download.
     */
    public function mine(Request $request)
    {
        $user = $request->user();
        if (! $user->can('own_lists')) { // 03-12-2026: no My Schools for the State Admin (old links open Find School)
            return redirect()->route('schools.index');
        }
        $done = [InspectionStatus::Submitted, InspectionStatus::Unlocked];

        $schools = $this->paginateLean($this->inspectedFilter($this->listQuery($user, $request), $request),
            ['block:id,name,code', 'cluster:id,name,code', 'category:id,label'])->withQueryString();

        // the tiles count the whole jurisdiction (the filters only narrow the list); 25-11-2026: visible inspections only.
        // 05-12-2026 (user request "My School load time"): one query (was three full-area counts), with uncorrelated IN
        // sub-queries that the database runs once
        $vis = \App\Support\InspectionVisibility::sql($user, 'i');
        $doneIn = "schools.id in (select i.school_id from inspections i where i.status in (?, ?) and i.deleted_at is null$vis";
        // 14-12-2026 (round 28b): active schools only (inactive / closed are not counted)
        $c = $this->j->schools($user)->where('schools.status', 'active')->toBase()->selectRaw("count(*) as total,
            sum(case when $doneIn) then 1 else 0 end) as inspected,
            sum(case when $doneIn and i.inspection_date >= ?) then 1 else 0 end) as this_month",
            [...array_map(fn ($st) => $st->value, $done), ...array_map(fn ($st) => $st->value, $done), now()->startOfMonth()->toDateString()])->first();
        $total = (int) ($c->total ?? 0);
        $inspected = (int) ($c->inspected ?? 0);
        $stats = ['total' => $total, 'inspected' => $inspected, 'not_inspected' => $total - $inspected, 'this_month' => (int) ($c->this_month ?? 0)];

        return view('schools.mine', ['schools' => $schools, 'q' => trim((string) $request->q), 'stats' => $stats,
            'scope' => $this->scopeLabel($user)] + $this->filterOptions($user, $request));
    }

    /** My Schools as Excel: the same scope, filters and order as the page; official header, protected sheet. */
    public function mineExport(Request $request)
    {
        if (! $request->user()->can('own_lists')) {
            return redirect()->route('schools.index');
        }
        $query =$this->inspectedFilter($this->listQuery($request->user(), $request), $request);
        $meta = $this->exportMeta($request, (clone $query)->count());
        $this->logMineExport($request, $meta, 'excel');

        return Excel::download(new MySchoolsExport($query, $meta), 'my-schools-'.now()->format('Y-m-d').'.xlsx');
    }

    /** My Schools as PDF (official header, background, page numbers); capped like the master PDFs. */
    public function minePdf(Request $request)
    {
        if (! $request->user()->can('own_lists')) {
            return redirect()->route('schools.index');
        }
        $query =$this->inspectedFilter($this->listQuery($request->user(), $request), $request);
        $count = (clone $query)->count();
        $max = \App\Support\MasterPdf::maxRows();
        if ($count > $max) {
            return \App\Support\DownloadCheck::refuse($request, number_format($count).' schools match. A PDF holds at most '.number_format($max)
                .': filter by district, block or cluster, or use Download Excel for the full list.');
        }
        if ($ok = \App\Support\DownloadCheck::ok($request)) { // 14-12-2026 (round 33)
            return $ok;
        }
        \App\Support\MasterPdf::prepare();
        $meta = $this->exportMeta($request, $count);
        $this->logMineExport($request, $meta, 'pdf');

        $rows = [];
        $query->with(MySchoolsExport::RELATIONS)->chunk(500, function ($schools) use (&$rows) {
            foreach ($schools as $s) {
                $rows[] = array_merge([count($rows) + 1], MySchoolsExport::row($s));
            }
        });

        return \App\Support\MasterPdf::download('My Schools', array_merge(['Sl'], MySchoolsExport::HEADINGS), $rows,
            array_merge(['Area: '.$meta['scope'], 'Officer: '.$meta['officer']], $meta['filters']), 'my-schools-'.now()->format('Y-m-d').'.pdf');
    }

    /** Area, officer and readable filter labels for the downloads. */
    private function exportMeta(Request $request, int $rows): array
    {
        $user = $request->user();
        $q = trim((string) $request->q);
        $filters = array_values(array_filter([
            $q !== '' ? 'Search: '.$q : null,
            $request->district_id ? 'District: '.(District::find((int) $request->district_id)?->label ?? '—') : null,
            $request->block_id ? 'Block: '.(Block::find((int) $request->block_id)?->label ?? '—') : null,
            $request->cluster_id ? 'Cluster: '.(Cluster::find((int) $request->cluster_id)?->label ?? '—') : null,
            match ($request->inspected) { 'yes' => 'Inspected: Yes', 'no' => 'Inspected: No (not inspected yet)', default => null },
        ]));

        return ['scope' => $this->scopeLabel($user), 'officer' => $user->name, 'filters' => $filters, 'rows' => $rows];
    }

    private function logMineExport(Request $request, array $meta, string $format): void
    {
        AuditLogger::log('my_schools_exported', null, [
            'format' => $format,
            'rows' => $meta['rows'],
            'filters' => array_filter($request->only(['q', 'district_id', 'block_id', 'cluster_id', 'inspected'])),
        ]);
    }

    /**
     * The officer's schools with visit counts, the search / location filters and the visit order
     * (23-11-2026: never inspected first, then the least visited, then the one visited longest ago; closed schools last).
     * Location filters only narrow the jurisdiction scope, so an ID outside it returns nothing (domain rule 1).
     */
    /**
     * 03-12-2026: nearest first by a flat distance (latitude, longitude scaled by cos(lat)): works on MySQL and SQLite,
     * good enough to order schools a few km apart. Schools without coordinates give null and sort first on MySQL /
     * SQLite, so callers put `latitude is null` before it or filter them out.
     */
    private function orderByDistance($query, float $lat, float $lng)
    {
        $k = cos(deg2rad($lat));

        return $query->orderByRaw('((schools.latitude - ?) * (schools.latitude - ?)) + ((schools.longitude - ?) * ?) * ((schools.longitude - ?) * ?)',
            [$lat, $lat, $lng, $k, $lng, $k]);
    }

    /** 03-12-2026: [lat, lng] from the query string when both are valid numbers in range, else null. */
    private function position(Request $request): ?array
    {
        $lat = $request->query('lat');
        $lng = $request->query('lng');
        if (! is_numeric($lat) || ! is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
            return null;
        }

        return [(float) $lat, (float) $lng];
    }

    private function listQuery(User $user, Request $request, bool $areaFilters = true): Builder
    {
        $q = trim((string) $request->q);
        $done = [InspectionStatus::Submitted, InspectionStatus::Unlocked];

        // 25-11-2026: counts and dates of the inspections the officer may see (own + lower levels).
        // One grouped table joined once instead of two sub-queries per school: the state-wide list
        // (44,000 schools) went from about 940 ms to the time of one sort (DB_INDEXING.md section 9).
        $visits = \App\Support\InspectionVisibility::apply(\App\Models\Inspection::query()->whereIn('status', $done), $user)
            ->selectRaw('school_id, count(*) as visits, max(inspection_date) as last_inspected_on')->groupBy('school_id');

        return $this->j->schools($user)->where('schools.status', 'active') // 14-12-2026 (round 28b): closed / inactive schools are not listed
            ->leftJoinSub($visits, 'sv', 'sv.school_id', '=', 'schools.id')
            ->select('schools.*', 'sv.last_inspected_on')->selectRaw('coalesce(sv.visits, 0) as visits')
            ->when($q !== '', fn ($w) => \App\Support\SchoolSearch::apply($w, $q, 'split')) // exact, "%" and "_" as typed
            // 01-12-2026: Find School has no area filters ($areaFilters false); My Schools keeps them
            ->when($areaFilters && $request->district_id, fn ($w) => $w->where('district_id', $request->district_id))
            ->when($areaFilters && $request->block_id, fn ($w) => $w->where('block_id', $request->block_id))
            ->when($areaFilters && $request->cluster_id, fn ($w) => $w->where('cluster_id', $request->cluster_id))
            ->orderByRaw("status = 'active' desc")->orderBy('visits')->orderBy('last_inspected_on')->orderBy('name');
    }

    /** My Schools filter: inspected = yes (at least one submitted / unlocked inspection) or no (none yet). */
    private function inspectedFilter(Builder $query, Request $request): Builder
    {
        $done = fn ($w) => \App\Support\InspectionVisibility::apply($w->whereIn('status', [InspectionStatus::Submitted, InspectionStatus::Unlocked]), $request->user());

        return match ($request->inspected) {
            'yes' => $query->whereHas('inspections', $done),
            'no' => $query->whereDoesntHave('inspections', $done),
            default => $query,
        };
    }

    /** District / block / cluster select options for the officer's level (Find School and My Schools). */
    private function filterOptions(User $user, Request $request): array
    {
        $jur = $this->j->current($user);

        return [
            'districts' => $user->level->isStateWide() ? District::where('is_active', true)->orderBy('name')->get() : collect(),
            'blocks' => match (true) {
                $user->level->isStateWide() && $request->district_id => Block::where('district_id', $request->district_id)->orderBy('name')->get(),
                $user->level->value === 'district' => Block::where('district_id', $jur?->district_id)->orderBy('name')->get(),
                default => collect(),
            },
            'clusters' => match (true) {
                (bool) $request->block_id => Cluster::where('block_id', $request->block_id)->orderBy('name')->get(),
                $user->level->value === 'block' => Cluster::where('block_id', $jur?->block_id)->orderBy('name')->get(),
                default => collect(),
            },
        ];
    }

    /** "Cluster · NAME (code)", "Block · …", "District · …" or "Whole state". */
    private function scopeLabel(User $user): string
    {
        if ($user->level->isStateWide()) {
            return 'Whole state';
        }
        $j = $this->j->current($user);

        return match ($user->level->value) {
            'district' => 'District · '.($j?->district?->label ?? '—'),
            // 09-12-2026: a VSK user's districts (one or several)
            'vsk' => 'VSK · '.(\App\Models\District::whereIn('id', $user->vskDistrictIds())->orderBy('name')->get(['id', 'name', 'code'])->map->label->implode(', ') ?: '—'),
            'block' => 'Block · '.($j?->block?->label ?? '—'),
            'cluster' => 'Cluster · '.($j?->cluster?->label ?? '—'),
            default => $user->level->label(),
        };
    }

    public function show(Request $request, School $school)
    {
        $user = $request->user();
        abort_unless($this->j->coversSchool($user, $school), 404);
        $school->load(['state', 'district', 'block', 'cluster', 'category', 'ac', 'latestRatedInspection.rating']);

        $today = $school->inspections()->where('officer_id', $user->id)->where('inspection_date', today()->toDateString())->first();
        // own draft (any date), own submission today, or blocked by another officer (Modification V3)
        $start = $this->startGuard->check($user, $school);
        $history = \App\Support\InspectionVisibility::apply($school->inspections()->with(['officer', 'rating']), $user) // 25-11-2026: own + lower levels
            ->whereIn('status', [InspectionStatus::Submitted, InspectionStatus::Unlocked])
            ->latest('inspection_date')->take(10)->get();

        // V6 Module 8: small map with the school, my location, distance and road route
        $mapConfig = $school->hasCoordinates() ? [
            'tiles' => config('inspection.map.tiles'), 'attribution' => config('inspection.map.attribution'),
            'center' => [$school->latitude, $school->longitude], 'zoom' => 14,
            'routing' => config('inspection.map.routing'),
            'outline' => app(DistrictBoundaryService::class)->urlForId($school->district_id),
            'school' => ['lat' => $school->latitude, 'lng' => $school->longitude, 'name' => $school->name],
            ...MapController::layerConfig(config('inspection.map.school_layer')), // 05-12-2026 (user request): the Map View's base maps (Layers button); later: opens on Google Streets
        ] : null;

        // 28-11-2026: internet connectivity recorded against the school (all time, the viewer's visible inspections)
        $net = app(\App\Services\ConnectivitySurvey::class)->forSchools($request->user(), [$school->id])[$school->id] ?? null;

        // 01-12-2026: Start inspection is greyed out outside the verification radius (the server checks again, StartRadius)
        // 10-12-2026 (round 6): a No Internet school needs no location; a CRCC at a school without one saves their GPS as it
        $startGate = \App\Support\StartRadius::enabled() && ! in_array($school->id, \App\Support\StartRadius::todaySchoolIds($request->user()), true)
            && ! \App\Support\StartRadius::noInternet($school)
            ? ['capture' => ! $school->hasCoordinates() && $request->user()->level === \App\Enums\UserLevel::Cluster, 'maxAcc' => \App\Support\StartRadius::CAPTURE_MAX_ACCURACY,
                'lat' => $school->latitude !== null ? (float) $school->latitude : null, 'lng' => $school->longitude !== null ? (float) $school->longitude : null,
                'radius' => \App\Support\StartRadius::radiusFor($school->district_id)]
            : null;

        return view('schools.show', compact('school', 'today', 'history', 'start', 'mapConfig', 'net', 'startGate'));
    }

    /**
     * Modification V11 item 2: printable blank inspection form, for a school without internet.
     * Same jurisdiction check as the school page; nothing about the school is changed.
     */
    public function blankForm(Request $request, School $school)
    {
        abort_unless($this->j->coversSchool($request->user(), $school), 404);
        $school->load(['district', 'block', 'cluster']);

        $questions = array_map(fn ($qs) => array_values(array_filter($qs, fn ($q) => empty($q['hidden']))), \App\Questionnaire\QuestionnaireDefinition::questions());
        $labels = \App\Models\MasterValue::where('type', 'photo_category')->pluck('label', 'code');
        $photoLabels = collect(array_keys(config('inspection.mandatory_photos')))->map(fn ($c) => $labels[$c] ?? $c)->all();

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('inspections.blank-form', [
            'school' => $school,
            'steps' => \App\Questionnaire\QuestionnaireDefinition::steps(),
            'questions' => $questions,
            'logos' => \App\Support\PdfLogos::all(),
            'photoLabels' => $photoLabels,
        ])->setPaper('a4');

        \App\Services\AuditLogger::log('blank_form_downloaded', $school);

        return $pdf->download('Inspection-form-'.$school->udise_code.'.pdf');
    }
}
