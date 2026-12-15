@props([
    'buckets' => [],   // [['label' => 'Dec', 'name' => 'December 2026', 'inspected' => n, 'calls' => n], ...] oldest first
    'height' => null,
])
{{--
    14-12-2026 (round 27): two series side by side per bucket (schools inspected, video calls), on the x-chart.columns
    scale (a "nice" top, 3 ticks), a figure above each column, a tooltip per pair, and a hidden table repeating the numbers.
--}}
@php
    $b = collect($buckets)->values();
    $peak = (float) max($b->max('inspected') ?? 0, $b->max('calls') ?? 0);
    $nice = function ($v) { $v = max(4, $v); $p = 10 ** floor(log10($v)); foreach ([1, 2, 2.5, 5, 10] as $m) { if ($v <= $m * $p) { return $m * $p; } } return 10 * $p; };
    $top = $nice($peak);
    $h = fn ($v) => $top ? round(min(100, $v * 100 / $top), 1) : 0;
    $summary = $b->isEmpty() ? 'No data' : $b->map(fn ($x) => $x['name'].': '.$x['inspected'].' schools inspected, '.$x['calls'].' video calls')->implode('; ');
@endphp
<figure {{ $attributes->merge(['class' => 'chart-cols chart-gcols m-0']) }} role="img" aria-label="{{ $summary }}">
    <div class="chart-cols-plot" @if ($height) style="height: {{ $height }}" @endif>
        <div class="chart-cols-grid" aria-hidden="true">
            @foreach ([$top, $top / 2, 0] as $t)<span><em>{{ rtrim(rtrim(number_format($t, 1), '0'), '.') }}</em></span>@endforeach
        </div>
        <div class="chart-cols-bars" style="--n: {{ max(1, $b->count()) }}">
            @foreach ($b as $x)
                <span class="chart-gcol {{ $loop->last ? 'is-current' : '' }}" data-bs-toggle="tooltip" tabindex="0"
                      title="{{ $x['name'] }} · {{ number_format($x['inspected']) }} schools inspected · {{ number_format($x['calls']) }} video calls">
                    <i class="is-insp {{ $x['inspected'] ? '' : 'is-zero' }}" style="height: {{ $h($x['inspected']) }}%"><em>{{ $x['inspected'] }}</em></i>
                    <i class="is-call {{ $x['calls'] ? '' : 'is-zero' }}" style="height: {{ $h($x['calls']) }}%"><em>{{ $x['calls'] }}</em></i>
                </span>
            @endforeach
        </div>
    </div>
    <div class="chart-cols-axis" aria-hidden="true" style="--n: {{ max(1, $b->count()) }}">
        @foreach ($b as $x)<span class="{{ $loop->last ? 'is-current' : '' }}">{{ $x['label'] }}</span>@endforeach
    </div>
    <figcaption class="visually-hidden">
        <table><thead><tr><th>Period</th><th>Schools inspected</th><th>Video calls</th></tr></thead>
            <tbody>@foreach ($b as $x)<tr><td>{{ $x['name'] }}</td><td>{{ $x['inspected'] }}</td><td>{{ $x['calls'] }}</td></tr>@endforeach</tbody></table>
    </figcaption>
</figure>
