{{-- 09-12-2026: the user's area; a VSK user lists every district they cover (vskDistricts eager-loaded) --}}
@if ($u->level->isVsk())
    @php $ds = $u->vskDistricts->pluck('label', 'id'); if ($u->currentJurisdiction?->district) { $ds->put($u->currentJurisdiction->district_id, $u->currentJurisdiction->district->label); } @endphp
    {{ $ds->count() > 1 ? $ds->count().' districts: ' : '' }}{{ $ds->sort()->implode(', ') ?: '—' }}
@else
    {{ $u->currentJurisdiction?->label() }}
    {{-- 16-12-2026 (round 59): a CRCC's extra-charge clusters (cached map, no query) --}}
    @if ($xc = max(0, count($u->clusterIds()) - 1))<span class="badge-soft badge-soft-info ms-1" title="Holds {{ $xc }} more {{ \Illuminate\Support\Str::plural('cluster', $xc) }} as an extra charge">+{{ $xc }} extra</span>@endif
@endif
