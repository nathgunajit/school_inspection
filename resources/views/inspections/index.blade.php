@php $area = $mode === 'area'; $u = auth()->user(); @endphp
<x-layouts.app :title="$area ? 'Inspections in My Area' : 'My Inspections'" icon="bi-clipboard-check">
    <x-slot:actions>
        @can('export_excel')
            <span id="flt-actions" class="d-contents" data-filter-region>
            {{-- 25-11-2026: no Excel on My Inspections (V14) or Inspections in My Area, only the PDF --}}
            <x-download-btn kind="pdf" check :href="route('inspections.export-pdf', [$mode] + request()->except('page'))" class="d-none d-sm-inline-flex" />
            </span>
        @endcan
    </x-slot:actions>
    <x-page-tabs group="inspections" />

    @if ($area)
        {{-- 03-12-2026: one single line of cards: Schools, Inspected (the From–To dates), then Today / This week / This month / All
             (submitted inspections; the other filters apply; a card opens its dates). "Schools inspected" and "Inspections
             submitted" were the same figure here, so only Inspected stays. On phones the line scrolls sideways. --}}
        @php
            $fmtRange = function ($a, $b) {
                if (! $a || ! $b) {
                    return 'All dates'; // the All card
                }
                $a =\Illuminate\Support\Carbon::parse($a); $b = \Illuminate\Support\Carbon::parse($b);
                return $a->isSameDay($b) ? $a->format('d M Y') : $a->format('d M').' – '.$b->format('d M Y');
            };
        @endphp
        <div id="flt-stats" class="stats-line mb-3 {{ $u->level->isVsk() ? 'cols-5' : '' }}" data-filter-region>{{-- 10-12-2026 (round 6): no This week card for VSK --}}
            <div class="recent-card is-static tone-slate" data-stat="schools">
                <span class="recent-icon"><i class="bi bi-building"></i></span>
                <span class="recent-body"><span class="recent-label">Schools</span><b class="recent-count">{{ number_format($counts['schools']) }}</b><span class="recent-dates">in your area</span></span>
            </div>
            <div class="recent-card is-static tone-primary" data-stat="inspected">
                <span class="recent-icon"><i class="bi bi-check2-circle"></i></span>
                <span class="recent-body"><span class="recent-label">Inspected</span><b class="recent-count">{{ number_format($counts['submitted']) }}</b><span class="recent-dates">{{ $fmtRange($period[0], $period[1]) }}</span></span>
            </div>
            @include('inspections.partials.recent-cards')
        </div>
    @else
        {{-- 04-12-2026: one line of five cards: Drafts, Submitted (all dates), then Today / This week / This month (own submitted
             inspections; a card sets From / To and filters the list) --}}
        <div id="flt-stats" class="stats-line cols-5 mb-3" data-filter-region>
            <a href="{{ route('inspections.mine', ['status' => 'draft']) }}" class="recent-card tone-warning {{ request('status') === 'draft' ? 'is-active' : '' }}" data-stat="drafts" title="Show your open drafts">
                <span class="recent-icon"><i class="bi bi-pencil-square"></i></span>
                <span class="recent-body"><span class="recent-label">Drafts</span><b class="recent-count">{{ number_format($counts['draft']) }}</b><span class="recent-dates">open</span></span>
            </a>
            <a href="{{ route('inspections.mine', ['status' => 'submitted']) }}" class="recent-card tone-slate {{ request('status') === 'submitted' && ! request('from') && ! request('to') ? 'is-active' : '' }}" data-stat="submitted" title="Show every inspection you submitted">
                <span class="recent-icon"><i class="bi bi-send-check"></i></span>
                <span class="recent-body"><span class="recent-label">Submitted</span><b class="recent-count">{{ number_format($counts['submitted']) }}</b><span class="recent-dates">all dates</span></span>
            </a>
            @include('inspections.partials.recent-cards')
        </div>
    @endif

    <form method="GET" class="filter-bar filter-sm mb-3" id="flt-form" data-filter data-filter-region data-loader-text="Loading inspections…">
        @if ($area && $recent['all']['active'])<input type="hidden" name="all" value="1">@endif {{-- 03-12-2026: other filters keep All; a typed date wins --}}
        <div class="row g-2">
            <div class="col-6 col-md-2"><label class="form-label text-xs mb-1">{{ $area ? 'Date from' : 'From' }}</label><input type="date" name="from" value="{{ request('from', $area ? ($period[0] ?? '') : '') }}" class="form-control form-control-sm"></div>
            <div class="col-6 col-md-2"><label class="form-label text-xs mb-1">{{ $area ? 'Date to' : 'To' }}</label><input type="date" name="to" value="{{ request('to', $area ? ($period[1] ?? '') : '') }}" class="form-control form-control-sm"></div>
            @if ($districts->isNotEmpty())
                <div class="col-6 col-md-2"><label class="form-label text-xs mb-1" for="fi-d">District</label><select id="fi-d" name="district_id" class="form-select form-select-sm" data-cascade-child="#fi-b" data-cascade-url="{{ route('locations', 'blocks') }}"><option value="">All</option>@foreach ($districts as $d)<option value="{{ $d->id }}" @selected(request('district_id') == $d->id)>{{ $d->label }}</option>@endforeach</select></div>
            @endif
            {{-- 15-12-2026 (round 42): filters apply on Apply only; Block / Cluster refill on the page --}}
            @if ($blocks->isNotEmpty() || $districts->isNotEmpty())
                <div class="col-6 col-md-2"><label class="form-label text-xs mb-1" for="fi-b">Block</label><select id="fi-b" name="block_id" class="form-select form-select-sm" data-placeholder="All" data-cascade-child="#fi-c" data-cascade-url="{{ route('locations', 'clusters') }}" @disabled($blocks->isEmpty())><option value="">All</option>@foreach ($blocks as $b)<option value="{{ $b->id }}" @selected(request('block_id') == $b->id)>{{ $b->label }}</option>@endforeach</select></div>
            @endif
            @if ($clusters->isNotEmpty() || $blocks->isNotEmpty() || $districts->isNotEmpty())
                <div class="col-6 col-md-2"><label class="form-label text-xs mb-1" for="fi-c">Cluster</label><select id="fi-c" name="cluster_id" class="form-select form-select-sm" data-placeholder="All" @disabled($clusters->isEmpty())><option value="">All</option>@foreach ($clusters as $c)<option value="{{ $c->id }}" @selected(request('cluster_id') == $c->id)>{{ $c->label }}</option>@endforeach</select></div>
            @endif
            @if ($area && $officers->isNotEmpty())
                <div class="col-6 col-md-2"><label class="form-label text-xs mb-1">Officer</label><select name="officer_id" class="form-select form-select-sm"><option value="">All</option>@foreach ($officers as $o)<option value="{{ $o->id }}" @selected(request('officer_id') == $o->id)>{{ $o->name }}</option>@endforeach</select></div>
            @endif
            <div class="col-6 col-md-2"><label class="form-label text-xs mb-1">School</label><input name="school" value="{{ request('school') }}" class="form-control form-control-sm" placeholder="UDISE / name" data-school-suggest="{{ route('schools.suggest') }}"></div>
            @unless ($area){{-- 15-12-2026 (round 43, user request): no Status filter on Inspections in My Area --}}
            <div class="col-6 col-md-2"><label class="form-label text-xs mb-1">Status</label>
                <select name="status" class="form-select form-select-sm"><option value="">All</option>
                    @foreach (['draft' => 'Draft / Unlocked', 'submitted' => 'Submitted', 'cancelled' => 'Cancelled'] as $k => $l)
                        <option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select></div>
            @endunless
            <div class="col-12 col-md-auto"><x-filter-buttons /></div>
        </div>
    </form>
    <div id="flt-results" data-filter-region data-filter-results>
    @can('export_excel')
        <div class="d-flex gap-2 mb-3 d-sm-none">
            <x-download-btn kind="pdf" check :href="route('inspections.export-pdf', [$mode] + request()->except('page'))" block />
        </div>
    @endcan

    <div class="card">
        <div class="table-responsive d-none d-md-block">
            <table class="table align-middle mb-0">
                <thead><tr><th>Inspection</th><th>School</th>@if ($area)<th>Officer</th>@endif<th>Date</th><th>Status</th>@if (config('inspection.rating.display'))<th>Rating</th>@endif<th></th></tr></thead>
                <tbody>
                @forelse ($inspections as $i)
                    <tr>
                        <td class="font-monospace text-sm">{{ $i->inspection_no ?? '—' }}</td>
                        <td><div class="fw-semibold">{{ $i->school->name }}</div><div class="text-xs text-secondary font-monospace">{{ $i->school->udise_code }}</div></td>
                        @if ($area)<td class="text-sm">{{ $i->officer->name }}</td>@endif
                        <td class="text-sm">{{ $i->inspection_date->format('d M Y') }}</td>
                        <td><x-status-badge :status="$i->status" />
                            @if ($i->isEditable() && ! $area)<div class="progress-thin progress mt-1" style="width:80px"><div class="progress-bar" style="width: {{ $i->completion_pct }}%"></div></div>@endif</td>
                        @if (config('inspection.rating.display'))<td><x-rating-badge :rating="$i->rating" /></td>@endif
                        <td class="text-end text-nowrap">
                            @if (! $area && $i->isEditable())
                                <a href="{{ route('inspections.step', [$i, 1]) }}" class="btn btn-sm btn-primary">Continue</a>
                            @elseif ($i->status->value !== 'cancelled')
                                <a href="{{ route('inspections.show', $i) }}" class="btn btn-sm btn-soft-primary"><i class="bi bi-file-earmark-text"></i>View</a>
                                <a href="{{ route('inspections.pdf', $i) }}" download data-no-loader class="btn btn-sm btn-light btn-icon" aria-label="PDF"><i class="bi bi-file-earmark-pdf"></i></a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty-state icon="bi-clipboard" title="No inspections found" text="Try changing the filters." /></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="list-card d-md-none">
            @forelse ($inspections as $i)
                <a href="{{ ! $area && $i->isEditable() ? route('inspections.step', [$i, 1]) : route('inspections.show', $i) }}" class="list-item text-decoration-none">
                    <div class="flex-grow-1 min-w-0">
                        <div class="fw-semibold text-truncate">{{ $i->school->name }}</div>
                        <div class="text-xs text-secondary text-truncate">{{ $i->inspection_no ?? 'Draft' }} · {{ $i->inspection_date->format('d M Y') }}@if ($area) · {{ $i->officer->name }}@endif</div>
                        @if ($i->isEditable() && ! $area)<div class="progress-thin progress mt-1"><div class="progress-bar" style="width: {{ $i->completion_pct }}%"></div></div>@endif
                        @if (config('inspection.rating.display') && $i->rating)<div class="mt-1"><x-rating-badge :rating="$i->rating" /></div>@endif
                    </div>
                    <x-status-badge :status="$i->status" />
                </a>
            @empty
                <x-empty-state icon="bi-clipboard" title="No inspections found" />
            @endforelse
        </div>
    </div>
    <div class="mt-3">{{ $inspections->links() }}</div>
    </div>
</x-layouts.app>
