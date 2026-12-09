{{-- 09-12-2026: the user's area; a VSK user lists every district they cover (vskDistricts eager-loaded) --}}
@if ($u->level->isVsk())
    @php $ds = $u->vskDistricts->pluck('label', 'id'); if ($u->currentJurisdiction?->district) { $ds->put($u->currentJurisdiction->district_id, $u->currentJurisdiction->district->label); } @endphp
    {{ $ds->count() > 1 ? $ds->count().' districts: ' : '' }}{{ $ds->sort()->implode(', ') ?: '—' }}
@else
    {{ $u->currentJurisdiction?->label() }}
@endif
