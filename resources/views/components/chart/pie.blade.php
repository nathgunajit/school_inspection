@props([
    'parts' => [],        // [['label' => 'Good', 'value' => 12, 'class' => 'rt-green'], ...] in order
    'center' => null,     // the big figure in the middle (e.g. "72.5%")
    'caption' => null,    // the small line under it (e.g. "average")
    'pill' => null,       // optional ['text' => 'Good', 'class' => 'rating-green']
    'unit' => 'inspections',
    'total' => null,      // 03-12-2026: when given, the arcs are shares of this total and the rest stays the track (a progress ring)
])
{{--
    03-12-2026: pie (donut ring) for one whole split into a few parts (user's choice for the rating bands). An SVG ring
    (r 54, 18 wide), one arc per part from 12 o'clock clockwise, a thin surface gap between arcs, the figure in the
    middle. Each arc has a tooltip (name · count · share); a part at zero draws nothing. The legend beside it is the
    page's own (the band list), so this draws no legend.
--}}
@php
    $parts = collect($parts)->filter(fn ($p) => (int) $p['value'] > 0)->values();
    $sum = $parts->sum('value');
    $total = $total !== null ? max((float) $total, $sum) : $sum;
    $r = 54; $c = 2 * M_PI * $r;
    $gap = $parts->count() > 1 || $sum < $total ? 2.2 : 0; // the surface gap between arcs, in path units
    $share = fn ($v) => $total ? round($v * 100 / $total) : 0;
    $summary = $parts->isEmpty() ? 'No data' : $parts->map(fn ($p) => $p['label'].' '.$p['value'].' ('.$share($p['value']).' %)')->implode(', ');
    $at = 0.0;
@endphp
<figure {{ $attributes->merge(['class' => 'chart-pie m-0']) }}>
    <svg viewBox="0 0 140 140" role="img" aria-label="{{ $summary }}">
        <circle cx="70" cy="70" r="{{ $r }}" class="chart-pie-track" />
        @foreach ($parts as $p)
            @php
                $len = $p['value'] / $total * $c;
                $draw = max(0.6, $len - $gap);
            @endphp
            <circle cx="70" cy="70" r="{{ $r }}" class="chart-pie-arc {{ $p['class'] }}" transform="rotate(-90 70 70)"
                    stroke-dasharray="{{ round($draw, 2) }} {{ round($c - $draw, 2) }}" stroke-dashoffset="{{ round(-$at, 2) }}"
                    data-bs-toggle="tooltip" data-bs-container="body" tabindex="0" title="{{ $p['label'] }} · {{ number_format($p['value']) }} {{ $unit }} · {{ $share($p['value']) }} %" />
            @php $at += $len; @endphp
        @endforeach
    </svg>
    <div class="chart-pie-center" aria-hidden="true">
        <b>{{ $center ?? '—' }}</b>
        @if ($caption)<span>{{ $caption }}</span>@endif
        @if ($pill)<em class="rating-pill {{ $pill['class'] }}">{{ $pill['text'] }}</em>@endif
    </div>
    <figcaption class="visually-hidden">{{ $summary }}</figcaption>
</figure>
