@props([
    'points' => [],          // [['date' => Carbon, 'value' => int], ...] in order (one column each)
    'unit' => 'inspections',
    'every' => 5,            // label every Nth day (plus the last one)
])
{{--
    03-12-2026: column chart, one series (dataviz skill: change over time with few points → columns). Thin columns with
    4px rounded tops on a baseline, a recessive grid with 3 ticks on a "nice" scale, every Nth day labelled, a tooltip on
    each column (date · count). One series, so no legend (the card title names it). A hidden table repeats the numbers.
--}}
@php
    $points = collect($points)->values();
    $peak = (int) $points->max('value');
    // a "nice" top of the scale: 1, 2, 5 × 10^k (at least 4, so a quiet month still has room)
    $nice = function ($v) { $v = max(4, $v); $p = 10 ** floor(log10($v)); foreach ([1, 2, 2.5, 5, 10] as $m) { if ($v <= $m * $p) { return (int) ($m * $p); } } return (int) (10 * $p); };
    $top = $nice($peak);
    $ticks = [$top, $top / 2, 0];
    $fmt = fn ($v) => rtrim(rtrim(number_format($v, 1), '0'), '.');
    $summary = $points->isEmpty() ? 'No data' : $points->map(fn ($p) => $p['date']->format('d M').' '.$p['value'])->implode(', ');
    $last = $points->count() - 1;
@endphp
<figure {{ $attributes->merge(['class' => 'chart-cols m-0']) }} role="img" aria-label="{{ $summary }}">
    <div class="chart-cols-plot">
        <div class="chart-cols-grid" aria-hidden="true">
            @foreach ($ticks as $t)<span><em>{{ $fmt($t) }}</em></span>@endforeach
        </div>
        <div class="chart-cols-bars" style="--n: {{ max(1, $points->count()) }}">
            @foreach ($points as $p)
                <span class="chart-col {{ $p['value'] ? '' : 'is-zero' }}" data-bs-toggle="tooltip" tabindex="0"
                      title="{{ $p['date']->format('D d M') }} · {{ number_format($p['value']) }} {{ $unit }}">
                    <i style="height: {{ $top ? round($p['value'] * 100 / $top, 1) : 0 }}%"></i>
                </span>
            @endforeach
        </div>
    </div>
    <div class="chart-cols-axis" aria-hidden="true" style="--n: {{ max(1, $points->count()) }}">
        @foreach ($points as $i => $p)
            <span>@if ($i === 0 || ($i + 1) % $every === 0 || $i === $last){{ $p['date']->format('j') }}@endif</span>
        @endforeach
    </div>
    <figcaption class="visually-hidden">
        <table><thead><tr><th>Date</th><th>{{ ucfirst($unit) }}</th></tr></thead>
            <tbody>@foreach ($points as $p)<tr><td>{{ $p['date']->format('d M Y') }}</td><td>{{ $p['value'] }}</td></tr>@endforeach</tbody></table>
    </figcaption>
</figure>
