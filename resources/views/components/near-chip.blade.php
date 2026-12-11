{{-- 10-12-2026 (user request "online and within 100 m: highlight"): "At school · 45 m" for a CRCC near a school now
     ($near = CallNearness entry: school, m). Nothing when not near. --}}
@props(['near' => null])
@if ($near)
    <span {{ $attributes->class('near-chip') }} title="At {{ $near['school'] }}"><i class="bi bi-geo-alt-fill" aria-hidden="true"></i>At school · {{ $near['m'] }} m</span>
@endif
