@props([
    'parts' => [],   // [['label' => 'Good', 'value' => 12, 'class' => 'rating-good'], ...] (<= 6 parts, in order)
    'unit' => 'inspections',
])
{{--
    03-12-2026: tall segmented bar (dataviz skill: one whole split into <= 6 parts, read at a glance). Each part its own
    block (28px, 4px corners, 2px surface gap), its share printed inside when it fits, a legend of names below; hover /
    focus gives the name, count and share. A part at zero draws nothing.
--}}
@php
    $parts = collect($parts)->filter(fn ($p) => (int) $p['value'] > 0)->values();
    $total = max(1, $parts->sum('value'));
    $share = fn ($v) => round($v * 100 / $total);
    $summary = $parts->map(fn ($p) => $p['label'].' '.$p['value'].' ('.$share($p['value']).' %)')->implode(', ');
@endphp
@if ($parts->isNotEmpty())
    <figure {{ $attributes->merge(['class' => 'chart-segments-wrap']) }}>
        <div class="chart-segments" role="img" aria-label="{{ $summary }}">
            @foreach ($parts as $p)
                @php $pc = $p['value'] * 100 / $total; @endphp
                <span class="chart-seg {{ $p['class'] }}" style="flex-grow: {{ round($pc, 3) }}" data-bs-toggle="tooltip" tabindex="0" title="{{ $p['label'] }} · {{ number_format($p['value']) }} {{ $unit }} · {{ $share($p['value']) }} %">
                    @if ($pc >= 9)<b>{{ $share($p['value']) }}%</b>@endif
                </span>
            @endforeach
        </div>
        <figcaption class="chart-legend mt-2">
            @foreach ($parts as $p)<span><i class="chart-key {{ $p['class'] }}"></i>{{ $p['label'] }}</span>@endforeach
        </figcaption>
    </figure>
@endif
