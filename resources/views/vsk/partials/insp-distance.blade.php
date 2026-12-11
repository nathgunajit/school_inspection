{{-- 11-12-2026 (round 13, user request "VSK: display away from the school distance if inspection"): how far from the school
     the CRCC started (and submitted) the inspection, from VskMonitor::inspections() start_m / submit_m (distance only, never
     coordinates). Green within the Inspection Rules radius, red beyond it. $insp, $radius (metres). --}}
@php
    $sm = $insp->start_m ?? null;
    $bm = $insp->submit_m ?? null;
    $radius = (int) ($radius ?? 0);
    $dist = fn ($m) => $m >= 1000 ? round($m / 1000, 1).' km' : $m.' m';
@endphp
@if ($sm !== null || $bm !== null)
    <span class="insp-dist {{ ($sm ?? $bm) > $radius ? 'is-away' : 'is-ok' }}" title="Distance from the school where the inspection was {{ $sm !== null ? 'started' : 'submitted' }} (radius {{ $radius }} m)">
        <i class="bi {{ ($sm ?? $bm) > $radius ? 'bi-sign-turn-right' : 'bi-geo-alt' }}" aria-hidden="true"></i>@if ($sm !== null){{ $sm > $radius ? 'Started '.$dist($sm).' away' : 'Started '.$dist($sm).' from school' }}@else{{ 'Submitted '.$dist($bm).($bm > $radius ? ' away' : ' from school') }}@endif
        @if ($sm !== null && $bm !== null)<span class="insp-dist-sub">· submitted {{ $dist($bm) }}</span>@endif
    </span>
@endif
