@props([
    'title',
    'subtitle' => null,
    'icon' => 'bi-bar-chart-line',
    'buckets' => [],     // [['label' => '01 Nov', 'value' => 3, 'tip' => '01 Nov 2026 · 3 visits'], ...]
    'class' => 's-blue', // the one series colour
    'unit' => 'visits',
])
{{--
    03-12-2026: one-series column chart over time (dataviz skill: thin marks, columns <= 24px with 4px rounded tops,
    square at the baseline, a hairline baseline, three clean y-ticks, x labels thinned to fit, only the peak labelled).
    An SVG with a viewBox, so it scales on phones; every column has a tooltip.
--}}
@php
    $buckets = array_values($buckets);
    $n = max(1, count($buckets));
    $peak = max(0, ...array_map(fn ($b) => (int) $b['value'], $buckets ?: [['value' => 0]]));
    // a clean top for the axis: 1, 2, 5 × 10^k at or above the peak, split in two steps
    $nice = function (int $v): int {
        if ($v <= 2) { return 2; }
        $p = 10 ** (int) floor(log10($v));
        foreach ([1, 2, 5, 10] as $m) { if ($m * $p >= $v) { $top = $m * $p; break; } }
        return $top % 2 ? $top + 1 : $top;
    };
    $top = $nice($peak);
    $W = 640; $H = 190; $left = 34; $right = 8; $topPad = 18; $bottom = 26;
    $plotW = $W - $left - $right; $plotH = $H - $topPad - $bottom;
    $slot = $plotW / $n;
    $bw = min(24, max(3, $slot * 0.62));
    $every = max(1, (int) ceil($n / 10)); // at most ~10 x labels
    $y = fn ($v) => $topPad + $plotH - ($v / $top) * $plotH;
    $total = array_sum(array_map(fn ($b) => (int) $b['value'], $buckets));
    $peakIndex = $peak > 0 ? array_search($peak, array_map(fn ($b) => (int) $b['value'], $buckets), true) : null;
    $summary = $title.': '.number_format($total).' '.$unit.' in total, highest '.number_format($peak).($peakIndex !== null ? ' ('.$buckets[$peakIndex]['label'].')' : '').'.';
@endphp
<section {{ $attributes->merge(['class' => 'card report-card chart-card']) }}>
    <div class="card-header"><span class="rc-icon"><i class="bi {{ $icon }}"></i></span>{{ $title }}@if ($subtitle)<span class="rc-sub">{{ $subtitle }}</span>@endif</div>
    <div class="card-body">
        <figure class="m-0">
            <svg class="chart-columns" viewBox="0 0 {{ $W }} {{ $H }}" role="img" aria-label="{{ $summary }}" preserveAspectRatio="xMidYMid meet">
                @foreach ([0, $top / 2, $top] as $t)
                    <line x1="{{ $left }}" x2="{{ $W - $right }}" y1="{{ round($y($t), 1) }}" y2="{{ round($y($t), 1) }}" class="{{ $t == 0 ? 'chart-base' : 'chart-grid' }}" />
                    <text x="{{ $left - 6 }}" y="{{ round($y($t) + 4, 1) }}" text-anchor="end" class="chart-tick">{{ number_format($t) }}</text>
                @endforeach
                @foreach ($buckets as $i => $b)
                    @php
                        $v = (int) $b['value'];
                        $x = $left + $slot * $i + ($slot - $bw) / 2;
                        $h = $v > 0 ? max(2, ($v / $top) * $plotH) : 0;
                        $r = min(4, $bw / 2, $h);
                        $yb = $topPad + $plotH; $yt = $yb - $h;
                    @endphp
                    <g data-bs-toggle="tooltip" data-bs-container="body" tabindex="0" title="{{ $b['tip'] ?? ($b['label'].' · '.$v.' '.$unit) }}">
                        {{-- a hit area the size of the slot, bigger than the column --}}
                        <rect x="{{ round($left + $slot * $i, 1) }}" y="{{ $topPad }}" width="{{ round($slot, 1) }}" height="{{ $plotH }}" class="chart-hit" />
                        @if ($h > 0)
                            <path class="{{ $class }}" d="M{{ round($x, 1) }},{{ round($yb, 1) }} V{{ round($yt + $r, 1) }} Q{{ round($x, 1) }},{{ round($yt, 1) }} {{ round($x + $r, 1) }},{{ round($yt, 1) }} H{{ round($x + $bw - $r, 1) }} Q{{ round($x + $bw, 1) }},{{ round($yt, 1) }} {{ round($x + $bw, 1) }},{{ round($yt + $r, 1) }} V{{ round($yb, 1) }} Z" />
                        @endif
                        @if ($i === $peakIndex)
                            <text x="{{ round($x + $bw / 2, 1) }}" y="{{ round($yt - 5, 1) }}" text-anchor="middle" class="chart-peak">{{ number_format($v) }}</text>
                        @endif
                    </g>
                    @if ($i % $every === 0)
                        <text x="{{ round($left + $slot * $i + $slot / 2, 1) }}" y="{{ $H - 8 }}" text-anchor="middle" class="chart-tick">{{ $b['label'] }}</text>
                    @endif
                @endforeach
            </svg>
            <figcaption class="visually-hidden">{{ $summary }}</figcaption>
        </figure>
    </div>
</section>
