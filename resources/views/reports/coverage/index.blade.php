{{-- Inspection Coverage Report. 03-12-2026: one figure, Coverage = schools with a submitted inspection in the period (Visit coverage removed) --}}
@php
    use App\Models\CoverageSetting;
    $s = $summary;
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $keep = collect(request()->query())->except(['page'])->all();
    $base = collect($keep)->except(['level'])->all();
    $periodQuery = fn ($p) => array_merge($keep, ['type' => $p->type, 'ref' => $p->fromDate()] + ($p->type === 'custom' ? ['from' => $p->fromDate(), 'to' => $p->toDate()] : []));
    $drill = function ($r) use ($base) {
        return match ($r['level']) {
            'district' => route('reports.coverage', array_merge($base, ['district_id' => $r['id'], 'block_id' => null, 'cluster_id' => null])),
            'block' => route('reports.coverage', array_merge($base, ['district_id' => $r['district_id'], 'block_id' => $r['id'], 'cluster_id' => null])),
            default => route('reports.coverage', array_merge($base, ['district_id' => $r['district_id'], 'block_id' => $r['block_id'], 'cluster_id' => $r['id']])),
        };
    };
    $ring = fn ($v, $tone) => '<span class="cov-ring tone-'.$tone.'" style="--p: '.(int) round($v ?? 0).'"><b>'.e($v === null ? '—' : (int) round($v)).'</b></span>';
@endphp
<x-layouts.app title="Inspection Coverage Report">
    <x-slot:actions>
        {{-- 23-11-2026 (V14): both downloads hold the view on screen (the selected tab, or the cluster's schools) --}}
        @can('export_excel')<span id="cov-actions" class="d-contents" data-filter-region>
            <a href="{{ route('reports.coverage.export', $keep + ['level' => $level]) }}" class="btn btn-soft-primary d-none d-sm-inline-flex" data-no-loader title="Download the {{ $period->typeLabel() }} {{ $viewLabel }} report as Excel"><i class="bi bi-file-earmark-excel"></i>Excel · {{ $viewLabel }}</a>
            <a href="{{ route('reports.coverage.export-pdf', $keep + ['level' => $level]) }}" class="btn btn-soft-danger d-none d-sm-inline-flex" data-no-loader title="Download the {{ $period->typeLabel() }} {{ $viewLabel }} report as PDF"><i class="bi bi-file-earmark-pdf"></i>PDF · {{ $viewLabel }}</a>
        </span>@endcan
    </x-slot:actions>
    <x-page-tabs group="reports" />

    <div id="cov-top" data-filter-region>
    @can('export_excel')
        <div class="d-flex gap-2 mb-3 d-sm-none">
            <a href="{{ route('reports.coverage.export', $keep + ['level' => $level]) }}" class="btn btn-sm btn-soft-primary flex-fill" data-no-loader><i class="bi bi-file-earmark-excel"></i>Excel · {{ $viewLabel }}</a>
            <a href="{{ route('reports.coverage.export-pdf', $keep + ['level' => $level]) }}" class="btn btn-sm btn-soft-danger flex-fill" data-no-loader><i class="bi bi-file-earmark-pdf"></i>PDF · {{ $viewLabel }}</a>
        </div>
    @endcan

    {{-- ============ Period bar ============ --}}
    <section class="cov-period">
        <div class="cov-period-main">
            <a href="{{ route('reports.coverage', $periodQuery($period->previous())) }}" class="cov-nav" aria-label="Previous period" title="Previous"><i class="bi bi-chevron-left"></i></a>
            <div class="cov-period-text">
                <span class="cov-eyebrow"><i class="bi bi-calendar-range"></i>{{ CoverageSetting::PERIODS[$period->type] }} coverage · {{ $areaTitle }}</span>
                <h2>{{ $period->label() }}</h2>
                <span class="cov-dates">{{ $period->from->format('d M Y') }} – {{ $period->to->format('d M Y') }} · {{ $period->days() }} day{{ $period->days() > 1 ? 's' : '' }}</span>
            </div>
            <a href="{{ route('reports.coverage', $periodQuery($period->next())) }}" class="cov-nav" aria-label="Next period" title="Next"><i class="bi bi-chevron-right"></i></a>
        </div>
        <div class="cov-period-side">
            <div class="cov-types" role="tablist" aria-label="Coverage period">
                @foreach (CoverageSetting::PERIODS as $t => $l)
                    @continue($t === 'custom')
                    <a href="{{ route('reports.coverage', array_merge(collect($keep)->except(['ref', 'from', 'to'])->all(), ['type' => $t])) }}" class="{{ $period->type === $t ? 'active' : '' }}" role="tab">{{ $l }}</a>
                @endforeach
                <button type="button" class="{{ $period->type === 'custom' ? 'active' : '' }}" data-bs-toggle="collapse" data-bs-target="#cov-custom" aria-expanded="{{ $period->type === 'custom' ? 'true' : 'false' }}">Custom</button>
            </div>
        </div>
        <form method="GET" id="cov-custom" data-filter data-loader-text="Calculating coverage…" class="collapse cov-custom {{ $period->type === 'custom' ? 'show' : '' }}">
            @foreach (collect($keep)->except(['type', 'ref', 'from', 'to']) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <input type="hidden" name="type" value="custom">
            <div class="row g-2 align-items-end">
                <div class="col-6 col-md-3"><label class="form-label text-xs mb-1" for="cv-from">From</label><input type="date" id="cv-from" name="from" value="{{ $period->type === 'custom' ? $period->fromDate() : '' }}" class="form-control form-control-sm" required></div>
                <div class="col-6 col-md-3"><label class="form-label text-xs mb-1" for="cv-to">To</label><input type="date" id="cv-to" name="to" value="{{ $period->type === 'custom' ? $period->toDate() : '' }}" class="form-control form-control-sm" required></div>
                <div class="col-12 col-md-auto"><x-filter-buttons label="Apply range" icon="bi-check2" :reset="false" /></div>
            </div>
        </form>
    </section>
    @include('reports.coverage.partials.how-counted', ['how' => $how])
    </div>

    {{-- ============ Area filters ============ --}}
    <form method="GET" id="cov-form" class="filter-bar filter-sm mb-3" data-filter data-filter-region data-loader-text="Calculating coverage…">
        @foreach (collect($keep)->only(['type', 'ref', 'from', 'to']) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <div class="row g-2 align-items-end">
            @if ($districts->isNotEmpty())
                <div class="col-6 col-md-2"><label class="form-label text-xs mb-1" for="cv-d">District</label>
                    <select id="cv-d" name="district_id" class="form-select form-select-sm" data-autosubmit onchange="this.form.block_id && (this.form.block_id.value=''); this.form.cluster_id && (this.form.cluster_id.value='')"><option value="">All districts</option>
                        @foreach ($districts as $d)<option value="{{ $d->id }}" @selected($filters['district_id'] === $d->id)>{{ $d->label }}</option>@endforeach</select></div>
            @endif
            @if ($blocks->isNotEmpty())
                <div class="col-6 col-md-2"><label class="form-label text-xs mb-1" for="cv-b">Block</label>
                    <select id="cv-b" name="block_id" class="form-select form-select-sm" data-autosubmit onchange="this.form.cluster_id && (this.form.cluster_id.value='')"><option value="">All blocks</option>
                        @foreach ($blocks as $b)<option value="{{ $b->id }}" @selected($filters['block_id'] === $b->id)>{{ $b->label }}</option>@endforeach</select></div>
            @endif
            @if ($clusters->isNotEmpty())
                <div class="col-6 col-md-2"><label class="form-label text-xs mb-1" for="cv-c">Cluster</label>
                    <select id="cv-c" name="cluster_id" class="form-select form-select-sm" data-autosubmit><option value="">All clusters</option>
                        @foreach ($clusters as $c)<option value="{{ $c->id }}" @selected($filters['cluster_id'] === $c->id)>{{ $c->label }}</option>@endforeach</select></div>
            @endif
            <div class="col-6 col-md-2"><label class="form-label text-xs mb-1" for="cv-cat">School category</label>
                <select id="cv-cat" name="category_id" class="form-select form-select-sm" data-autosubmit><option value="">All</option>
                    @foreach ($categories as $c)<option value="{{ $c->id }}" @selected($filters['category_id'] === $c->id)>{{ $c->label }}</option>@endforeach</select></div>
            <div class="col-6 col-md-2"><label class="form-label text-xs mb-1" for="cv-sort">Order by</label>
                <select id="cv-sort" name="sort" class="form-select form-select-sm" data-autosubmit>
                    @foreach ($sorts as $k => $l)<option value="{{ $k }}" @selected($filters['sort'] === $k)>{{ $l }}</option>@endforeach</select></div>
            @if ($level)<input type="hidden" name="level" value="{{ $level }}">@endif
            <div class="col-12 col-md-auto ms-md-auto"><x-filter-buttons :reset="route('reports.coverage', collect($keep)->only(['type', 'ref', 'from', 'to'])->all())" /></div>
        </div>
    </form>

    <div id="cov-results" data-filter-region data-filter-results>
    {{-- ============ 26-11-2026: the figure in plain words (same sentences as the downloads); 03-12-2026: one Coverage ============ --}}
    {{-- 27-11-2026: a native <details>, folded by default (no flash, works without JS); opening is remembered (si-cov-explain) --}}
    @php
        $bandChips = collect(config('inspection.coverage.bands'))->sortKeysDesc();
        $bandUpper = null;
    @endphp
    <details class="cov-explain mb-3" data-cov-explain>
        <summary class="cov-explain-head">
            <span class="cov-explain-icon"><i class="bi bi-lightbulb"></i></span>
            <span class="cov-explain-heading">
                <h3>What this report shows</h3>
                <span class="cov-explain-teaser">
                    <span class="cov-chip tone-{{ $s['band']['tone'] }}"><i class="bi bi-patch-check"></i>Coverage {{ $pct($s['pct']) }}</span>
                </span>
            </span>
            <span class="cov-explain-toggle" aria-hidden="true"><span class="when-closed">Show</span><span class="when-open">Hide</span><i class="bi bi-chevron-down"></i></span>
        </summary>
        <div class="cov-explain-body">
            <div class="cov-explain-item tone-{{ $s['band']['tone'] }}">
                <span class="cov-explain-title"><i class="bi bi-patch-check"></i>Coverage · {{ $pct($s['pct']) }}</span>
                <p>{{ $explain['coverage'] }}</p>
            </div>
        </div>
        <div class="cov-explain-foot">
            <span class="cov-explain-key">
                @foreach ($bandChips as $min => [$label, $tone])
                    <span class="cov-key tone-{{ $tone }}"><i></i>{{ $label }} <small>{{ $bandUpper === null ? $min.'%+' : ((int) $min === 0 ? 'under '.$bandUpper.'%' : $min.' to '.($bandUpper - 1).'%') }}</small></span>
                    @php $bandUpper = (int) $min; @endphp
                @endforeach
            </span>
            <span class="cov-explain-tip"><i class="bi bi-hand-index"></i>Tap a district, block or cluster name to open it.</span>
        </div>
    </details>

    {{-- ============ KPIs: Coverage first, then the counts; hover or tap a tile for its meaning ============ --}}
    <div class="row g-2 g-md-3 mb-3 cov-kpis">
        <div class="col-12 col-md-4 col-xl">
            <div class="card stat-card stat-card-wrap tone-edge-{{ $s['band']['tone'] }} h-100" data-bs-toggle="tooltip" tabindex="0" title="Schools with a submitted inspection in the period ÷ schools in this area. Drafts do not count."><div class="card-body d-flex align-items-center gap-3">
                {!! $ring($s['pct'], $s['band']['tone']) !!}
                <div class="min-w-0"><div class="stat-value">{{ $pct($s['pct']) }}</div><div class="stat-label stat-label-wrap">Coverage</div>
                    <span class="cov-band tone-{{ $s['band']['tone'] }}">{{ $s['band']['label'] }}</span></div>
            </div></div>
        </div>
        <div class="col-6 col-md-4 col-xl"><x-stat-card wrap label="Schools in this area" :value="number_format($s['schools'])" icon="bi-buildings" tone="primary" hint="active schools" data-bs-toggle="tooltip" tabindex="0" title="Active schools of this area in the School Master. Coverage is out of this number." /></div>
        <div class="col-6 col-md-4 col-xl"><x-stat-card wrap label="Schools inspected" :value="number_format($s['inspected'])" icon="bi-patch-check" tone="success" hint="submitted in the period" data-bs-toggle="tooltip" tabindex="0" title="Schools with at least one submitted inspection in the period. A school inspected 3 times counts once." /></div>
        <div class="col-6 col-md-6 col-xl"><x-stat-card wrap label="Not inspected" :value="number_format($s['due'])" icon="bi-exclamation-triangle" tone="danger" hint="no submitted inspection" data-bs-toggle="tooltip" tabindex="0" title="Schools without a submitted inspection in the period. Open a cluster to see their names (not inspected first)." /></div>
        <div class="col-6 col-md-6 col-xl"><x-stat-card wrap label="Inspections submitted" :value="number_format($s['inspections'])" icon="bi-clipboard-check" tone="accent" :hint="$s['repeat'].' repeat · '.$s['officers'].' officers'" data-bs-toggle="tooltip" tabindex="0" title="Inspections submitted in the period. Repeat = a second or later inspection of the same school." /></div>
    </div>

    {{-- ============ Area tables ============ --}}
    @if ($level)
        <section class="card cov-card mb-3">
            <div class="cov-card-head">
                <ul class="nav cov-tabs" role="tablist">
                    @foreach ($levels as $lv)
                        <li><a class="{{ $lv === $level ? 'active' : '' }}" href="{{ route('reports.coverage', array_merge($keep, ['level' => $lv])) }}">{{ \App\Services\CoverageReportService::LEVELS[$lv] }} <span>{{ $lv === $level ? $rows->count() : '' }}</span></a></li>
                    @endforeach
                </ul>
                <span class="cov-order"><i class="bi bi-sort-down"></i>{{ $sorts[$filters['sort']] }}</span>
            </div>
            <div class="rv-table-wrap cov-table-wrap">
                <table class="rv-table cov-table">
                    <thead><tr>
                        @php $th = fn ($label, $tip, $attr = '') => '<th '.$attr.'><span class="cov-th" data-bs-toggle="tooltip" tabindex="0" title="'.e($tip).'">'.e($label).'<i class="bi bi-info-circle"></i></span></th>'; @endphp
                        <th>Sl.</th><th>{{ ucfirst($level) }}</th>
                        {!! $th('Schools', 'Active schools in the School Master.', 'class="c"') !!}
                        {!! $th('Inspected', 'Schools with a submitted inspection in the period.', 'class="c"') !!}
                        {!! $th('Coverage', 'Inspected ÷ schools. The colour shows the band.', 'class="c" style="min-width:150px"') !!}
                        {!! $th('Not inspected', 'Schools without a submitted inspection in the period.', 'class="c"') !!}
                        {!! $th('Inspections', 'Inspections submitted in the period, with the repeat ones (a 2nd or later inspection of a school).', 'class="c"') !!}
                        {!! $th('Officers', 'Officers who submitted at least one inspection in the period.', 'class="c"') !!}
                        {!! $th('Last inspection', 'Date of the latest submitted inspection.', 'class="c"') !!}
                    </tr></thead>
                    <tbody>
                    @foreach ($rows as $i => $r)
                        <tr>
                            <td class="rv-sl">{{ $i + 1 }}</td>
                            <td class="rv-wide"><a href="{{ $drill($r) }}" class="cov-area">{{ $r['name'] }}<i class="bi bi-chevron-right"></i></a>@if ($r['parent'])<span class="rv-sub">{{ $r['parent'] }}</span>@endif</td>
                            <td class="c" data-label="Schools"><b>{{ number_format($r['schools']) }}</b></td>
                            <td class="c" data-label="Inspected"><b class="text-primary">{{ number_format($r['inspected']) }}</b></td>
                            <td data-label="Coverage" class="c rv-wide">
                                <div class="cov-bar tone-{{ $r['band']['tone'] }}"><i style="width: {{ min(100, $r['pct'] ?? 0) }}%"></i></div>
                                <span class="cov-pct">{{ $pct($r['pct']) }}</span> <span class="cov-band tone-{{ $r['band']['tone'] }}">{{ $r['band']['label'] }}</span>
                            </td>
                            <td class="c" data-label="Not inspected">@if ($r['due'])<span class="text-danger fw-semibold">{{ number_format($r['due']) }}</span>@else<span class="text-success"><i class="bi bi-check2-all"></i></span>@endif</td>
                            <td class="c" data-label="Inspections">{{ $r['inspections'] }}@if ($r['repeat'])<span class="rv-sub">{{ $r['repeat'] }} repeat</span>@endif</td>
                            <td class="c" data-label="Officers">{{ $r['officers'] }}</td>
                            <td data-label="Last inspection" class="c">{{ $r['last'] ? \Illuminate\Support\Carbon::parse($r['last'])->format('d M Y') : '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr class="cov-total">
                        {{-- 27-11-2026: labelled, so the phone Total card says what each figure is --}}
                        <td class="rv-sl"></td><td class="rv-wide cov-total-name">Total</td>
                        <td class="c" data-label="Schools">{{ number_format($s['schools']) }}</td><td class="c" data-label="Inspected">{{ number_format($s['inspected']) }}</td>
                        <td class="c" data-label="Coverage">{{ $pct($s['pct']) }}</td><td class="c" data-label="Not inspected">{{ number_format($s['due']) }}</td>
                        <td class="c" data-label="Inspections">{{ $s['inspections'] }}</td><td class="c" data-label="Officers">{{ $s['officers'] }}</td>
                        <td class="c" data-label="Last inspection">{{ $s['last'] ? \Illuminate\Support\Carbon::parse($s['last'])->format('d M Y') : '—' }}</td>
                    </tr></tfoot>
                </table>
                @if ($rows->isEmpty())<x-empty-state icon="bi-pie-chart" title="No areas found" text="There are no areas for the selected filters." />@endif
            </div>
        </section>
    @endif

    {{-- ============ Schools of one cluster: not inspected first ============ --}}
    @if ($filters['cluster_id'])
        <section class="card cov-card mb-3">
            <div class="cov-card-head"><h3 class="cov-title"><i class="bi bi-building"></i>Schools · {{ $areaTitle }}</h3>
                <span class="cov-order">{{ $schools->where('inspected', false)->count() }} not inspected in the period</span></div>
            <p class="cov-note"><i class="bi bi-info-circle"></i>Schools not inspected in the period are listed first.</p>
            <div class="rv-table-wrap cov-table-wrap">
                <table class="rv-table cov-table">
                    <thead><tr><th>Sl.</th><th>School</th><th class="c">Inspection in the period</th><th class="c">Inspections</th><th class="c">Last inspection</th></tr></thead>
                    <tbody>
                    @forelse ($schools as $i => $r)
                        <tr class="{{ $r['inspected'] ? '' : 'cov-missed' }}">
                            <td class="rv-sl">{{ $i + 1 }}</td>
                            <td class="rv-wide">@can('conduct_inspections')<a href="{{ route('schools.show', $r['school']) }}" class="rv-name">{{ $r['school']->name }}</a>@else<span class="rv-name">{{ $r['school']->name }}</span>@endcan
                                <span class="rv-sub font-monospace">UDISE {{ $r['school']->udise_code }}</span></td>
                            <td data-label="Inspection in the period" class="c">@if ($r['inspected'])<span class="rs-chip ok"><i class="bi bi-patch-check-fill"></i>Inspected</span>@else<span class="rs-chip bad"><i class="bi bi-x-circle"></i>Not inspected yet</span>@endif</td>
                            <td class="c" data-label="Inspections">{{ $r['inspections'] }}</td>
                            <td data-label="Last inspection" class="c">{{ $r['last'] ? \Illuminate\Support\Carbon::parse($r['last'])->format('d M Y') : '—' }}@if ($r['last_officer'])<span class="rv-sub">{{ $r['last_officer'] }}</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-empty-state icon="bi-building" title="No schools" text="This cluster has no active school in the School Master." /></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    {{-- ============ How it is counted (inside the results, so it follows the filters) ============ --}}
    <details class="cov-help">
        <summary><i class="bi bi-question-circle"></i>Questions about this report</summary>
        {{-- 26-11-2026: short questions and answers with an example each --}}
        <dl>
            <dt>Which schools are counted?</dt><dd>The <b>active</b> schools of the area in the School Master. Coverage is out of this number.</dd>
            {{-- 03-12-2026: one Coverage: a visit and an inspection are the same thing here; nothing is verified afterwards --}}
            <dt>When does a school count as covered?</dt><dd>When an inspection of it was <b>submitted</b> in the period. A school without one is <b>not inspected yet</b>. Drafts do not count. <i>Example: an inspection submitted on 10 Nov covers the school for November.</i></dd>
            <dt>What is the coverage period?</dt><dd>The dates the figures are counted for: <b>{{ $period->label() }}</b> ({{ $period->from->format('d M Y') }} – {{ $period->to->format('d M Y') }}). Use Daily, Weekly, Monthly, Quarterly or Custom above, or the arrows for the previous / next period; every figure changes with it.</dd>
            <dt>What do repeat inspections mean?</dt><dd>A second or later inspection of a school already inspected in the period. The school is still counted once.</dd>
            <dt>What do the colours mean?</dt><dd>{{ $explain['bands'] }}.</dd>
            <dt>Which period does the report open on?</dt><dd><b>This month</b>; pick another period above.</dd>
        </dl>
    </details>
    </div>

    @push('scripts')
        <script>
            // 27-11-2026: "What this report shows" starts folded; opening it is remembered (also for sections swapped by the filters)
            (() => {
                const KEY = 'si-cov-explain';
                // setting open from the stored value fires a toggle that stores the same value again (harmless)
                const apply = () => {
                    let open = false;
                    try { open = localStorage.getItem(KEY) === 'open'; } catch (e) {}
                    document.querySelectorAll('[data-cov-explain]').forEach((box) => { if (box.open !== open) box.open = open; });
                };
                document.addEventListener('toggle', (e) => {
                    if (!e.target.matches?.('[data-cov-explain]')) return;
                    try { localStorage.setItem(KEY, e.target.open ? 'open' : 'closed'); } catch (err) {}
                }, true);
                document.addEventListener('si:content', apply);
                apply();
            })();
        </script>
    @endpush
</x-layouts.app>
