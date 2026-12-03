@props([
    'points' => [],          // [['date' => Carbon, 'value' => n], ...] or [['label' => 'Nov', 'tip' => '…', 'value' => n], ...], in order
    'unit' => 'inspections',
    'every' => 5,            // label every Nth point (plus the first and the last)
    'max' => null,           // a fixed top of the scale (e.g. 100 for percentages); null = a "nice" top above the peak
    'suffix' => '',          // after each figure (e.g. '%')
    'height' => null,        // plot height (CSS), e.g. '9rem'
    'values' => false,       // 03-12-2026: print each figure above its column (for a few columns)
])
{{--
    03-12-2026: column chart, one series (dataviz skill: change over time with few points → columns). Thin columns with
    4px rounded tops on a baseline, a recessive grid with 3 ticks, labels every Nth point, a tooltip on each column. One
    series, so no legend (the card title names it). A hidden table repeats the numbers.
    03-12-2026 (later): points may carry their own axis label and tooltip (the 6-month coverage trend); max / suffix.
--}}
@php
    $points = collect($points)->values();
    $peak = (float) $points->max('value');
    // a "nice" top of the scale: 1, 2, 2.5, 5 × 10^k (at least 4, so a quiet month still has room)
    $nice = function ($v) { $v = max(4, $v); $p = 10 ** floor(log10($v)); foreach ([1, 2, 2.5, 5, 10] as $m) { if ($v <= $m * $p) { return $m * $p; } } return 10 * $p; };
    $top = $max !== null ? (float) $max : $nice($peak);
    $ticks = [$top, $top / 2, 0];
    $fmt = fn ($v) => rtrim(rtrim(number_format($v, 1), '0'), '.');
    $label = fn ($p) => $p['label'] ?? $p['date']->format('j');
    $tip = fn ($p) => $p['tip'] ?? ($p['date']->format('D d M').' · '.number_format($p['value']).$suffix.' '.$unit);
    $name = fn ($p) => $p['label'] ?? $p['date']->format('d M');
    $summary = $points->isEmpty() ? 'No data' : $points->map(fn ($p) => $name($p).' '.$fmt($p['value']).$suffix)->implode(', ');
    $last = $points->count() - 1;
@endphp
<figure {{ $attributes->merge(['class' => 'chart-cols m-0']) }} role="img" aria-label="{{ $summary }}">
    <div class="chart-cols-plot" @if ($height) style="height: {{ $height }}" @endif>
        <div class="chart-cols-grid" aria-hidden="true">
            @foreach ($ticks as $t)<span><em>{{ $fmt($t) }}{{ $suffix }}</em></span>@endforeach
        </div>
        <div class="chart-cols-bars" style="--n: {{ max(1, $points->count()) }}">
            @foreach ($points as $p)
                <span class="chart-col {{ $p['value'] ? '' : 'is-zero' }} {{ $p['class'] ?? '' }}" data-bs-toggle="tooltip" tabindex="0" title="{{ $tip($p) }}">
                    <i style="height: {{ $top ? round(min(100, $p['value'] * 100 / $top), 1) : 0 }}%">@if ($values)<em class="chart-col-val">{{ $fmt($p['value']) }}{{ $suffix }}</em>@endif</i>
                </span>
            @endforeach
        </div>
    </div>
    <div class="chart-cols-axis" aria-hidden="true" style="--n: {{ max(1, $points->count()) }}">
        @foreach ($points as $i => $p)
            <span>@if ($i === 0 || ($i + 1) % $every === 0 || $i === $last){{ $label($p) }}@endif</span>
        @endforeach
    </div>
    <figcaption class="visually-hidden">
        <table><thead><tr><th>Point</th><th>{{ ucfirst($unit) }}</th></tr></thead>
            <tbody>@foreach ($points as $p)<tr><td>{{ $name($p) }}</td><td>{{ $fmt($p['value']) }}{{ $suffix }}</td></tr>@endforeach</tbody></table>
    </figcaption>
</figure>
