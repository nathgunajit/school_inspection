@props([
    'title',                 // card title
    'subtitle' => null,      // one plain line under the title
    'icon' => 'bi-bar-chart',
    'series' => [],          // [['key' => 'visit', 'label' => 'Visit coverage', 'class' => 's-blue'], ...]; 2+ = legend
    'rows' => [],            // [['name', 'href'?, 'sub'?, 'badge'? => ['text', 'class'], 'values' => [key => number|null], 'tips' => [key => text], 'text' => [key => figure]]]
    'max' => 100,            // the full bar (100 for percentages, else the largest value)
    'limit' => 12,           // rows drawn; the rest stay in the table
    'more' => 'in the table below',
])
{{--
    03-12-2026: meter list (dataviz skill: "several ratios, one per named row"). Each row: an optional rank badge, the
    name, one 8px bar per series on a light track of its own hue, the figure in a fixed column. A legend names the
    series when there are two or more; text stays in the text colours. Every bar has a tooltip; bars grow in once.
--}}
@php
    $rows = collect($rows)->values();
    $shown = $rows->take($limit);
    $max = max(1, (float) $max);
    $summary = $title.': '.$shown->map(fn ($r) => $r['name'].' '.collect($series)->map(fn ($s) => $s['label'].' '.($r['text'][$s['key']] ?? '—'))->implode(', '))->implode('; ');
@endphp
<section {{ $attributes->merge(['class' => 'card chart-card']) }}>
    <header class="chart-head">
        <span class="chart-head-icon"><i class="bi {{ $icon }}"></i></span>
        <div class="min-w-0">
            <h3 class="chart-title">{{ $title }}</h3>
            @if ($subtitle)<p class="chart-sub">{{ $subtitle }}</p>@endif
        </div>
        @if (count($series) > 1)
            <div class="chart-legend" aria-hidden="true">
                @foreach ($series as $s)<span><i class="chart-key {{ $s['class'] }}"></i>{{ $s['label'] }}</span>@endforeach
            </div>
        @endif
    </header>
    <figure class="chart-meters" role="img" aria-label="{{ $summary }}">
        <figcaption class="visually-hidden">{{ $summary }}</figcaption>
        @foreach ($shown as $r)
            <div class="chart-meter-row">
                <div class="chart-meter-name" title="{{ $r['name'] }}">
                    @if (! empty($r['badge']))<span class="chart-rank {{ $r['badge']['class'] ?? '' }}">{{ $r['badge']['text'] }}</span>@endif
                    <span class="chart-meter-label">
                        @if (! empty($r['href']))<a href="{{ $r['href'] }}">{{ $r['name'] }}</a>@else{{ $r['name'] }}@endif
                        @if (! empty($r['sub']))<small>{{ $r['sub'] }}</small>@endif
                    </span>
                </div>
                <div class="chart-meter-bars">
                    @foreach ($series as $s)
                        @php $v = $r['values'][$s['key']] ?? null; $w = $v === null ? 0 : max(0, min(100, $v * 100 / $max)); @endphp
                        <div class="chart-meter-line">
                            <span class="chart-track {{ $s['class'] }}" data-bs-toggle="tooltip" tabindex="0" title="{{ $r['tips'][$s['key']] ?? ($r['name'].' · '.$s['label'].' '.($r['text'][$s['key']] ?? '—')) }}">
                                <i style="width: {{ round($w, 1) }}%"></i>
                            </span>
                            <b class="chart-meter-val">{{ $r['text'][$s['key']] ?? '—' }}</b>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
    </figure>
    @if ($rows->count() > $shown->count())
        <div class="chart-more">+{{ $rows->count() - $shown->count() }} more {{ $more }}</div>
    @endif
</section>
