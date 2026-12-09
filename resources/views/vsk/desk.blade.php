{{-- 09-12-2026: VSK Desk: the district's blocks → clusters → CRCC, with Call / Video call / Schedule and CRCC inspections --}}
<x-layouts.app title="VSK Desk">
    <x-slot:actions>
        <a href="{{ route('vsk-calls.index') }}" class="btn btn-soft-primary"><i class="bi bi-camera-video"></i>Video calls @if ($totals['upcoming'])<span class="badge rounded-pill text-bg-primary">{{ $totals['upcoming'] }}</span>@endif</a>
    </x-slot:actions>

    @include('vsk.partials.call-errors')
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <span class="badge-soft badge-soft-primary"><i class="bi bi-headset me-1"></i>VSK · {{ $districts->map->label->implode(', ') }}</span>
        <span class="text-sm text-secondary">CRCC (Cluster officer) inspections of your {{ $districts->count() > 1 ? 'districts' : 'district' }}, calls and follow-up.</span>
    </div>

    {{-- 09-12-2026 (user request "online live data at the top, auto refresh"): today's calls, open ones first; vsk-calls.js refreshes it --}}
    @php $todayCalls = \App\Support\VskCallsDue::for(auth()->user())['calls']; @endphp
    <div id="vsk-today" data-calls-live>
        @if ($todayCalls->isNotEmpty())
            <div class="card mb-3">
                <div class="card-header d-flex align-items-center gap-2"><i class="bi bi-broadcast text-success"></i>Today's video calls
                    <span class="text-xs text-secondary fw-normal ms-auto"><i class="bi bi-arrow-repeat"></i> updates by itself</span></div>
                <div class="list-card">
                    @foreach ($todayCalls as $tc)
                        <div class="list-item flex-wrap {{ $tc->isLive() ? 'call-live' : 'call-today' }}">
                            <div class="flex-grow-1 min-w-0">
                                <div class="fw-semibold d-flex flex-wrap align-items-center gap-1"><x-call-party :user="$tc->crcc" />
                                    @if ($tc->isLive())<span class="call-chip is-live ms-1"><span class="call-dot"></span>Live now</span>@else<span class="call-chip is-today ms-1"><i class="bi bi-clock"></i>{{ $tc->scheduled_at->format('H:i') }}</span>@endif
                                </div>
                                <div class="text-xs text-secondary"><i class="bi {{ $tc->platformIcon() }}"></i> {{ $tc->platformLabel() }}@if ($tc->agenda) · {{ $tc->agenda }}@endif</div>
                            </div>
                            @if ($tc->canJoinNow())
                                <a href="{{ route('vsk-calls.join', $tc) }}" target="_blank" rel="noopener" class="btn btn-sm btn-success" data-no-loader><i class="bi bi-camera-video"></i>Join</a>
                            @endif
                            @if ($tc->inspection_id)
                                {{-- 09-12-2026: verify the inspection the call is about, linked to this call --}}
                                <a href="{{ route('verifications.edit', ['inspection' => \App\Models\Inspection::routeKeyFor($tc->inspection_id), 'call' => $tc->getRouteKey()]) }}" class="btn btn-sm btn-soft-primary"><i class="bi bi-patch-check"></i>Verify</a>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3"><x-stat-card wrap label="Clusters" :value="$totals['clusters']" icon="bi-pin-map" /></div>
        <div class="col-6 col-lg-3"><x-stat-card wrap label="Clusters with a CRCC" :value="$totals['crccs']" icon="bi-person-badge" tone="success" /></div>
        <div class="col-6 col-lg-3"><x-stat-card wrap label="CRCC inspections this month" :value="$totals['month']" icon="bi-clipboard2-check" tone="info" /></div>
        <div class="col-6 col-lg-3"><x-stat-card wrap label="Upcoming video calls" :value="$totals['upcoming']" icon="bi-camera-video" tone="warning" /></div>
    </div>

    {{-- 09-12-2026: CRCC inspections to verify (last 30 days, not yet verified by you) --}}
    <div class="card mb-3" id="vsk-to-verify">
        <div class="card-header d-flex flex-wrap align-items-center gap-2"><i class="bi bi-patch-check text-success"></i>To verify
            <span class="badge rounded-pill {{ $toVerifyCount ? 'text-bg-warning' : 'text-bg-success' }}">{{ $toVerifyCount }}</span>
            <span class="text-xs text-secondary fw-normal ms-auto">CRCC inspections of the last {{ \App\Http\Controllers\VskController::VERIFY_DAYS }} days</span></div>
        @if ($toVerify->isEmpty())
            <div class="card-body text-sm text-secondary"><i class="bi bi-check2-circle text-success me-1"></i>Nothing to verify: every recent CRCC inspection has your verification.</div>
        @else
            <div class="list-card">
                @php $clusterById = collect($byBlock)->flatten(1)->keyBy('id'); $crccById = $crccs->keyBy('id'); @endphp
                @foreach ($toVerify as $tv)
                    @php $tvCrcc = $crccById->get($tv->officer_id); @endphp
                    <div class="list-item flex-wrap">
                        <div class="flex-grow-1 min-w-0">
                            <div class="fw-semibold text-truncate">{{ $tv->school_name }} <span class="text-secondary fw-normal text-sm">({{ $tv->school_udise }})</span></div>
                            <div class="text-xs text-secondary">{{ $tv->inspection_date?->format('d-m-Y') }} · {{ $clusterById->get($tv->cluster_id)?->label }}@if ($tvCrcc) · {{ $tvCrcc->name }} (CRCC)@endif</div>
                        </div>
                        <a href="{{ route('inspections.show', $tv) }}" class="btn btn-sm btn-light"><i class="bi bi-file-earmark-text"></i>Report</a>
                        <a href="{{ route('verifications.edit', $tv) }}" class="btn btn-sm btn-primary"><i class="bi bi-patch-check"></i>Verify</a>
                    </div>
                @endforeach
            </div>
            @if ($toVerifyCount > $toVerify->count())
                <div class="card-footer text-xs text-secondary">Showing the newest {{ $toVerify->count() }} of {{ $toVerifyCount }}. More are on <a href="{{ route('inspections.area') }}">Inspections in My Area</a>.</div>
            @endif
        @endif
    </div>

    <form method="GET" id="vsk-form" class="filter-bar mb-3" data-filter data-filter-region data-loader-text="Loading clusters…">
        <div class="row g-2">
            <div class="col-12 col-md">
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                    <input name="q" id="vsk-q" value="{{ $filters['q'] }}" class="form-control" placeholder="Cluster, CRCC name or mobile" aria-label="Search" data-live-search autocomplete="off">
                </div>
            </div>
            @if ($districts->count() > 1)
                <div class="col-12 col-md-3">
                    <select name="district" class="form-select" data-autosubmit data-clears="block" aria-label="District">
                        <option value="">All my districts</option>
                        @foreach ($districts as $d)<option value="{{ $d->id }}" @selected($filters['district'] === $d->id)>{{ $d->label }}</option>@endforeach
                    </select>
                </div>
            @endif
            <div class="col-12 col-md-3">
                <select name="block" class="form-select" data-autosubmit aria-label="Block">
                    <option value="">All blocks</option>
                    @foreach ($blocks as $b)<option value="{{ $b->id }}" @selected($filters['block'] === $b->id)>{{ $b->label }}</option>@endforeach
                </select>
            </div>
            <div class="col-12 col-md-auto"><x-filter-buttons /></div>
        </div>
    </form>

    <div id="vsk-results" data-filter-region data-filter-results>
    @forelse ($blocks->filter(fn ($b) => $byBlock->has($b->id)) as $b)
        <div class="card mb-3">
            <div class="card-header d-flex align-items-center justify-content-between">
                <span><i class="bi bi-grid-3x3-gap me-2 text-primary"></i>{{ $b->label }}@if ($districts->count() > 1) <small class="text-secondary">· {{ $districts->firstWhere('id', $b->district_id)?->label }}</small>@endif</span>
                <a href="{{ route('inspections.area', ['district_id' => $b->district_id, 'block_id' => $b->id]) }}" class="btn btn-sm btn-soft-primary"><i class="bi bi-clipboard-check"></i>Inspections</a>
            </div>
            <div class="list-card">
                @foreach ($byBlock[$b->id] as $c)
                    @php $crcc = $crccs->get($c->id); $st = $stats->get($c->id); $call = $crcc ? $calls->get($crcc->id) : null; $fid = 'vsk-'.$c->id; @endphp
                    <div class="list-item vsk-row flex-wrap {{ $call?->isLive() ? 'call-live' : ($call?->scheduled_at->isToday() ? 'call-today' : '') }}">
                        <div class="flex-grow-1 min-w-0">
                            <div class="fw-semibold d-flex flex-wrap align-items-center gap-2">{{ $c->label }}
                                {{-- 09-12-2026: a call with this CRCC today / open now --}}
                                @if ($call?->isLive())<a href="{{ route('vsk-calls.join', $call) }}" target="_blank" rel="noopener" class="call-chip is-live text-decoration-none" data-no-loader><span class="call-dot"></span>Live · Join</a>
                                @elseif ($call?->scheduled_at->isToday())<span class="call-chip is-today"><i class="bi {{ $call->platformIcon() }}"></i>Call today {{ $call->scheduled_at->format('H:i') }}</span>@endif
                            </div>
                            @if ($crcc)
                                <div class="d-flex align-items-center gap-2 mt-1">
                                    <x-user-avatar :user="$crcc" />
                                    <div class="min-w-0">
                                        <div class="text-sm">{{ $crcc->name }} <span class="text-secondary">· CRCC</span></div>
                                        <div class="text-xs text-secondary">{{ $crcc->designation_label }} · <a href="tel:+91{{ $crcc->mobile }}" class="text-decoration-none">{{ $crcc->mobile }}</a></div>
                                    </div>
                                </div>
                            @else
                                <div class="text-sm text-secondary mt-1"><i class="bi bi-person-dash me-1"></i>No active CRCC in this cluster</div>
                            @endif
                            <div class="text-xs text-secondary mt-1">
                                {{ (int) ($st->month_count ?? 0) }} inspection(s) this month
                                @if ($st?->last_date) · last on {{ \Illuminate\Support\Carbon::parse($st->last_date)->format('d-m-Y') }}@endif
                                @if ($call && ! $call->isLive() && ! $call->scheduled_at->isToday()) · <span class="text-primary"><i class="bi {{ $call->platformIcon() }}"></i> call {{ $call->scheduled_at->format('d-m-Y H:i') }}</span>@endif
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-2 vsk-actions">
                            <a href="{{ route('inspections.area', ['district_id' => $b->district_id, 'block_id' => $b->id, 'cluster_id' => $c->id]) }}" class="btn btn-sm btn-light"><i class="bi bi-clipboard-check"></i>Inspections</a>
                            @if ($crcc)
                                <a href="tel:+91{{ $crcc->mobile }}" class="btn btn-sm btn-soft-success" data-no-loader><i class="bi bi-telephone"></i>Call</a>
                                @include('vsk.partials.call-now', ['with' => $crcc, 'target' => '#'.$fid.'-s'])
                                <button type="button" class="btn btn-sm btn-soft-primary" data-bs-toggle="collapse" data-bs-target="#{{ $fid }}-s" aria-expanded="false" aria-controls="{{ $fid }}-s"><i class="bi bi-calendar-plus"></i>Schedule</button>
                            @endif
                        </div>
                        @if ($crcc)
                            <div class="collapse w-100" id="{{ $fid }}-s">
                                <div class="pt-2">@include('vsk.partials.schedule-form', ['with' => $crcc, 'fid' => $fid])</div>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @empty
        <div class="card"><div class="card-body"><x-empty-state icon="bi-pin-map" title="No clusters found" /></div></div>
    @endforelse
    </div>
</x-layouts.app>
