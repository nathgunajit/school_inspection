{{-- 10-12-2026 (user request "VSK: display the CRCC's location school in real time during the office time, if allowed;
     if logged in, display active"): one line from App\Support\VskMonitor::locations(): Active (signed in) and where the
     CRCC is: at / near a school of their list (distance), away, or location off. Never coordinates. $loc, $online. --}}
@php
    $loc ??= null;
    $agoTxt = $loc && $loc['ago'] !== null ? ($loc['ago'] < 1 ? 'now' : $loc['ago'].' min ago') : null;
@endphp
<div class="crcc-where text-xs">
    @if ($online)
        <span class="crcc-active"><span class="online-dot" aria-hidden="true"></span>Active now</span>
        @switch($loc['state'] ?? null)
            @case('at')<span class="crcc-loc is-at" title="Location {{ $agoTxt }}"><i class="bi bi-geo-alt-fill"></i>At {{ $loc['school'] }} · {{ $loc['m'] }} m</span>@break
            @case('near')<span class="crcc-loc is-near" title="Location {{ $agoTxt }}"><i class="bi bi-geo-alt"></i>Near {{ $loc['school'] }} · {{ $loc['m'] >= 1000 ? round($loc['m'] / 1000, 1).' km' : $loc['m'].' m' }}</span>@break
            {{-- 11-12-2026 (round 13): inspecting a school but outside the radius: the distance from that school --}}
            @case('away')@if (! empty($loc['insp']))<span class="crcc-loc is-away is-insp" title="Inspecting {{ $loc['school'] }} · location {{ $agoTxt }}"><i class="bi bi-sign-turn-right"></i>Away from {{ $loc['school'] }} · {{ $loc['m'] >= 1000 ? round($loc['m'] / 1000, 1).' km' : $loc['m'].' m' }}</span>@break @endif<span class="crcc-loc is-away" title="Location {{ $agoTxt }}"><i class="bi bi-geo"></i>Away from the schools @if ($loc['m'] !== null)· {{ $loc['m'] >= 1000 ? round($loc['m'] / 1000, 1).' km' : $loc['m'].' m' }}@endif</span>@break
            @case('off')<span class="crcc-loc is-off"><i class="bi bi-geo"></i>Location off</span>@break
        @endswitch
        @if ($agoTxt && ($loc['state'] ?? '') !== 'off')<span class="text-secondary">· {{ $agoTxt }}</span>@endif
    @else
        <span class="crcc-inactive">Not signed in</span>
    @endif
</div>
