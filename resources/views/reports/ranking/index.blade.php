{{-- 27-11-2026: District Ranking. Coverage % (schools with a submitted inspection; 03-12-2026 one figure) and Rating % (State Admin) ranked separately, for one period. --}}
@php
    use App\Services\CoverageReportService as CoverageSetting; // 14-12-2026 (round 31): the periods live in the service
    use App\Services\DistrictRankingService as R;
    $keep = collect(request()->query())->except(['page'])->all();
    $periodQuery = fn ($p) => array_merge($keep, ['type' => $p->type, 'ref' => $p->fromDate()] + ($p->type === 'custom' ? ['from' => $p->fromDate(), 'to' => $p->toDate()] : []));
    $periodArgs = ['type' => $period->type, 'ref' => $period->fromDate()] + ($period->type === 'custom' ? ['from' => $period->fromDate(), 'to' => $period->toDate()] : []);
    $medal = fn ($rank) => match ($rank) { 1 => 'is-gold', 2 => 'is-silver', 3 => 'is-bronze', default => '' };
@endphp
<x-layouts.app title="District Ranking" clean>
    <x-slot:actions>
        @can('export_excel')<span id="rk-actions" class="d-contents" data-filter-region>
            <x-download-btn kind="excel" :href="route('reports.ranking.export', $keep)" class="d-none d-sm-inline-flex" title="Download both rankings as Excel" />
            <x-download-btn kind="pdf" :href="route('reports.ranking.export-pdf', $keep)" class="d-none d-sm-inline-flex" title="Download both rankings as PDF" />
        </span>@endcan
    </x-slot:actions>
    <x-page-tabs group="reports" />

    <div id="rk-top" data-filter-region>
    @can('export_excel')
        <div class="d-flex gap-2 mb-3 d-sm-none">
            <x-download-btn kind="excel" :href="route('reports.ranking.export', $keep)" block />
            <x-download-btn kind="pdf" :href="route('reports.ranking.export-pdf', $keep)" block />
        </div>
    @endcan

    {{-- ============ Period bar (as on the Coverage Report) ============ --}}
    <section class="cov-period">
        <div class="cov-period-main">
            <a href="{{ route('reports.ranking', $periodQuery($period->previous())) }}" class="cov-nav" aria-label="Previous period" title="Previous"><i class="bi bi-chevron-left"></i></a>
            <div class="cov-period-text">
                <span class="cov-eyebrow"><i class="bi bi-trophy"></i>{{ CoverageSetting::PERIODS[$period->type] }} district ranking · Whole state</span>
                <h2>{{ $period->label() }}</h2>
                <span class="cov-dates">{{ $period->from->format('d M Y') }} – {{ $period->to->format('d M Y') }} · {{ $period->days() }} day{{ $period->days() > 1 ? 's' : '' }}</span>
            </div>
            <a href="{{ route('reports.ranking', $periodQuery($period->next())) }}" class="cov-nav" aria-label="Next period" title="Next"><i class="bi bi-chevron-right"></i></a>
        </div>
        <div class="cov-period-side">
            <div class="cov-types" role="tablist" aria-label="Ranking period">
                @foreach (CoverageSetting::PERIODS as $t => $l)
                    @continue($t === 'custom')
                    <a href="{{ route('reports.ranking', array_merge(collect($keep)->except(['ref', 'from', 'to'])->all(), ['type' => $t])) }}" class="{{ $period->type === $t ? 'active' : '' }}" role="tab">{{ $l }}</a>
                @endforeach
                <button type="button" class="{{ $period->type === 'custom' ? 'active' : '' }}" data-bs-toggle="collapse" data-bs-target="#rk-custom" aria-expanded="{{ $period->type === 'custom' ? 'true' : 'false' }}">Custom</button>
            </div>
            <form method="GET" class="d-flex flex-wrap gap-2 align-items-center rk-filter" data-filter data-loader-text="Ranking districts…">
                <x-hidden-inputs :values="collect($keep)->only(['type', 'ref', 'from', 'to'])->all()" />
                {{-- 15-12-2026 (round 39): School category is a multi-select, applied by Apply --}}
                <label class="form-label text-xs mb-0 text-nowrap" for="rk-cat">School category</label>
                <x-multi-select name="category_id" id="rk-cat" :options="$categories" :selected="$filters['category_ids']" all="All categories" many="categories" />
                <x-filter-buttons :reset="route('reports.ranking', collect($keep)->only(['type', 'ref', 'from', 'to'])->all())" />
            </form>
        </div>
        <form method="GET" id="rk-custom" data-filter data-loader-text="Ranking districts…" class="collapse cov-custom {{ $period->type === 'custom' ? 'show' : '' }}">
            <x-hidden-inputs :values="collect($keep)->except(['type', 'ref', 'from', 'to'])->all()" />
            <input type="hidden" name="type" value="custom">
            <div class="row g-2 align-items-end">
                <div class="col-6 col-md-3"><label class="form-label text-xs mb-1" for="rk-from">From</label><input type="date" id="rk-from" name="from" value="{{ $period->type === 'custom' ? $period->fromDate() : '' }}" class="form-control form-control-sm" required></div>
                <div class="col-6 col-md-3"><label class="form-label text-xs mb-1" for="rk-to">To</label><input type="date" id="rk-to" name="to" value="{{ $period->type === 'custom' ? $period->toDate() : '' }}" class="form-control form-control-sm" required></div>
                <div class="col-12 col-md-auto"><x-filter-buttons label="Apply range" icon="bi-check2" :reset="false" /></div>
            </div>
        </form>
    </section>
    @include('reports.coverage.partials.how-counted', ['how' => $how])
    </div>

    {{--
        16-12-2026 (round 53, user request "District Ranking Report more clear"): one summary (state figures, the top 3 and
        the 3 lowest ranked districts) instead of a second full list; full-width tables with a Not inspected column; a
        district with no inspection in the period has no rank and is listed under "Not started" (the Rating ranking:
        "Not rated"); the band scale is printed above the table.
    --}}
    @php
        $ranked = $coverage->whereNotNull('rank')->values();
        $notStarted = $coverage->whereNull('rank')->where('schools', '>', 0)->values();
        $stSchools = (int) $coverage->sum('schools');
        $stInspected = (int) $coverage->sum('inspected');
        $stPct = $stSchools ? round($stInspected * 100 / $stSchools, 1) : null;
        $topRows = $ranked->take(3);
        $lowRows = $ranked->count() > 3 ? $ranked->slice(max(3, $ranked->count() - 3))->reverse()->values() : collect();
        $covHref = fn ($r) => route('reports.coverage', $periodArgs + ['district_id' => $r['id'], 'category_id' => $filters['category_ids']]);
        $ratedRows = $rating->whereNotNull('rank')->values();
        $unrated = $rating->whereNull('rank')->values();
        $ratHref = fn ($r) => route('reports.ratings', ['from' => $period->fromDate(), 'to' => $period->toDate(), 'district_id' => $r['id'], 'category_id' => $filters['category_ids']]);
    @endphp
    <div id="rk-results" data-filter-region data-filter-results data-loader-text="Ranking districts…">
        {{-- ============ Districts at a glance: state figures, top 3, lowest 3 ============ --}}
        <section class="card rk-glance mb-3" data-chart="ranking">
            <header class="chart-head">
                <span class="chart-head-icon"><i class="bi bi-trophy"></i></span>
                <div class="min-w-0 flex-grow-1">
                    <h3 class="chart-title">Districts at a glance</h3>
                    <p class="chart-sub">{{ $period->label() }} · Coverage = schools inspected ÷ active schools</p>
                </div>
            </header>
            <div class="rk-stats">
                <div class="rk-stat"><span>Districts ranked</span><b>{{ number_format($ranked->count()) }}<small> of {{ number_format($coverage->count()) }}</small></b></div>
                <div class="rk-stat"><span>Active schools</span><b>{{ number_format($stSchools) }}</b></div>
                <div class="rk-stat"><span>Schools inspected</span><b>{{ number_format($stInspected) }}</b></div>
                <div class="rk-stat is-main"><span>State coverage</span><b>{{ R::pct($stPct) }}</b></div>
            </div>
            @if ($ranked->isEmpty())
                <div class="dash-empty"><i class="bi bi-hourglass-split"></i>No school has been inspected in this period yet, so no district is ranked.</div>
            @else
                <div class="rk-lists">
                    <div class="rk-list is-top">
                        <h4><i class="bi bi-award"></i>Top districts</h4>
                        <ol>
                            @foreach ($topRows as $r)
                                <li><span class="rank-badge {{ $medal($r['rank']) }}">{{ $r['rank'] }}</span>
                                    <a href="{{ $covHref($r) }}" class="rk-name">{{ $r['name'] }}</a>
                                    <span class="rk-fig"><b>{{ R::pct($r['pct']) }}</b><small>{{ number_format($r['inspected']) }} of {{ number_format($r['schools']) }}</small></span></li>
                            @endforeach
                        </ol>
                    </div>
                    <div class="rk-list is-low">
                        <h4><i class="bi bi-exclamation-triangle"></i>Needs attention</h4>
                        @if ($lowRows->isEmpty() && $notStarted->isEmpty())
                            <p class="rk-none">Every ranked district is in the top 3.</p>
                        @else
                            <ol>
                                @foreach ($lowRows as $r)
                                    <li><span class="rank-badge">{{ $r['rank'] }}</span>
                                        <a href="{{ $covHref($r) }}" class="rk-name">{{ $r['name'] }}</a>
                                        <span class="rk-fig"><b>{{ R::pct($r['pct']) }}</b><small>{{ number_format($r['inspected']) }} of {{ number_format($r['schools']) }}</small></span></li>
                                @endforeach
                            </ol>
                            @if ($notStarted->isNotEmpty())
                                <p class="rk-none"><b>{{ $notStarted->count() }}</b> {{ \Illuminate\Support\Str::plural('district', $notStarted->count()) }} with no school inspected yet ({{ number_format($notStarted->sum('schools')) }} schools): see <a href="#rk-not-started">Not started</a>.</p>
                            @endif
                        @endif
                    </div>
                </div>
            @endif
        </section>

        {{-- ============ Coverage ranking ============ --}}
        <section class="card mb-3">
            <div class="card-header rk-head"><i class="bi bi-patch-check text-primary"></i><span>Coverage ranking</span>
                <span class="rk-scale">{{ \App\Services\CoverageReportService::bandsText() }}</span></div>
            <div class="rv-table-wrap cov-table-wrap">
                <table class="rv-table cov-table rank-table">
                    <thead><tr><th class="c">Rank</th><th>District</th><th class="c">Active schools</th><th class="c">Inspected</th><th class="c">Not inspected</th><th>Coverage</th></tr></thead>
                    <tbody>
                    @forelse ($coverage as $r)
                        @if ($loop->index === $ranked->count() && $notStarted->isNotEmpty())
                            <tr class="rk-sep" id="rk-not-started"><td colspan="6"><i class="bi bi-hourglass-split"></i>Not started: no school inspected in this period ({{ $notStarted->count() }}) · not ranked</td></tr>
                        @endif
                        <tr class="{{ $r['rank'] ? '' : 'rk-unranked' }}">
                            <td class="c" data-label="Rank">@if ($r['rank'])<span class="rank-badge {{ $medal($r['rank']) }}">{{ $r['rank'] }}</span>@else<span class="text-secondary">—</span>@endif</td>
                            <td class="rv-wide"><a href="{{ $covHref($r) }}" class="cov-area">{{ $r['name'] }}<i class="bi bi-chevron-right"></i></a></td>
                            <td class="c" data-label="Active schools">{{ number_format($r['schools']) }}</td>
                            <td class="c" data-label="Inspected"><b>{{ number_format($r['inspected']) }}</b></td>
                            <td class="c" data-label="Not inspected">{{ number_format(max(0, $r['schools'] - $r['inspected'])) }}</td>
                            <td data-label="Coverage" class="rk-cov">
                                @if (! $r['schools'])
                                    <span class="text-secondary">No schools</span>
                                @else
                                    <div class="cov-bar tone-{{ $r['inspected'] ? $r['tone'] : 'secondary' }}"><i style="width: {{ min(100, $r['pct'] ?? 0) }}%"></i></div>
                                    <span class="cov-pct">{{ R::pct($r['pct']) }}</span>
                                    @if ($r['inspected'])<span class="cov-band tone-{{ $r['tone'] }}">{{ $r['band'] }}</span>@else<span class="cov-band tone-secondary">Not started</span>@endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-empty-state icon="bi-trophy" title="No districts" text="Load the Location Master and School Master first." /></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white text-xs text-secondary"><i class="bi bi-info-circle me-1"></i>Ranked by Coverage %, highest first. Equal percentages share a rank (1, 2, 2, 4); ties are listed by schools inspected. A district with no school inspected in the period is not ranked.</div>
        </section>

        {{-- ============ Rating ranking (State Admin, like the Rating Report) ============ --}}
        @if ($showRating)
        <section class="card">
            <div class="card-header rk-head"><i class="bi bi-star-half text-warning"></i><span>Rating ranking</span>
                <span class="rk-scale">by the average rating % of submitted, rated inspections</span></div>
            <div class="rv-table-wrap cov-table-wrap">
                <table class="rv-table cov-table rank-table">
                    <thead><tr><th class="c">Rank</th><th>District</th><th class="c">Rated inspections</th><th class="c">Schools rated</th><th>Average rating %</th></tr></thead>
                    <tbody>
                    @forelse ($rating as $r)
                        @if ($loop->index === $ratedRows->count() && $unrated->isNotEmpty())
                            <tr class="rk-sep"><td colspan="5"><i class="bi bi-hourglass-split"></i>Not rated: no rated inspection in this period ({{ $unrated->count() }}) · not ranked</td></tr>
                        @endif
                        <tr class="{{ $r['rank'] ? '' : 'rk-unranked' }}">
                            <td class="c" data-label="Rank">@if ($r['rank'])<span class="rank-badge {{ $medal($r['rank']) }}">{{ $r['rank'] }}</span>@else<span class="text-secondary">—</span>@endif</td>
                            <td class="rv-wide"><a href="{{ $ratHref($r) }}" class="cov-area">{{ $r['name'] }}<i class="bi bi-chevron-right"></i></a></td>
                            <td class="c" data-label="Rated inspections">{{ number_format($r['rated']) }}</td>
                            <td class="c" data-label="Schools rated">{{ number_format($r['schools']) }}</td>
                            <td data-label="Average rating %" class="rk-cov">
                                @if ($r['pct'] === null)
                                    <span class="text-secondary">Not rated</span>
                                @else
                                    <div class="cov-bar"><i style="width: {{ min(100, $r['pct']) }}%; background: {{ $r['color'] ?? '#1565c0' }}"></i></div>
                                    <span class="cov-pct">{{ R::pct($r['pct']) }}</span>
                                    @if ($r['band'])<span class="rank-band" style="--rb: {{ $r['color'] ?? '#1565c0' }}">{{ $r['band'] }}</span>@endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-empty-state icon="bi-star" title="No districts" text="Load the Location Master first." /></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white text-xs text-secondary"><i class="bi bi-info-circle me-1"></i>Ranked by the average rating %, highest first. Equal averages share a rank; ties are listed by rated inspections.</div>
        </section>
        @else
        <div class="alert alert-light border text-sm mb-0"><i class="bi bi-info-circle me-1"></i>The Rating ranking is shown to the State Administrator only, like the Rating Report.</div>
        @endif
    </div>
</x-layouts.app>
