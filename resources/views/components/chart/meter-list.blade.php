@props([
    'title',                 // card title
    'subtitle' => null,      // one plain line under the title
    'icon' => 'bi-bar-chart',
    'series' => [],          // [['key' => 'visit', 'label' => 'Visit coverage', 'class' => 's-blue'], ...]; 2+ = legend
    'rows' => [],            // [['name', 'href'?, 'sub'?, 'values' => [key => number|null], 'tips' => [key => text], 'text' => [key => shown figure], 'class' => [key => colour class]?]]
    'max' => 100,            // the full bar (100 for percentages, else the largest value)
    'limit' => 12,           // rows drawn; the rest stay in the table
    'more' => 'in the table below',
])
{{--
    03-12-2026: meter list (dataviz skill: "several ratios, one per named row"). Each row: the name, one thin bar per
    series (6px, rounded ends, same-hue track), the figure beside it. Series colours carry identity, a legend names them
    when there are two or more; text stays in the text colours. Every bar has a tooltip; the table below is the full view.
--}}
@php
    $rows = collect($rows)->values();
    $shown = $rows->take($limit);
    $max = max(1, (float) $max);
    $summary = $title.': '.$shown->map(fn ($r) => $r['name'].' '.collect($series)->map(fn ($s) => $s['label'].' '.($r['text'][$s['key']] ?? '—'))->implode(', '))->implode('; ');
@endphp
<section {{ $attributes->merge(['class' => 'card report-card chart-card']) }}>
    <div class="card-header"><span class="rc-icon"><i class="bi {{ $icon }}"></i></span>{{ $title }}@if ($subtitle)<span class="rc-sub">{{ $subtitle }}</span>@endif</div>
    <div class="card-body">
        @if (count($series) > 1)
            <div class="chart-legend" aria-hidden="true">
                @foreach ($series as $s)<span><i class="chart-key {{ $s['class'] }}"></i>{{ $s['label'] }}</span>@endforeach
            </div>
        @endif
        <figure class="chart-meters m-0" role="img" aria-label="{{ $summary }}">
            <figcaption class="visually-hidden">{{ $summary }}</figcaption>
            @foreach ($shown as $r)
                <div class="chart-meter-row">
                    <div class="chart-meter-name">
                        @if (! empty($r['href']))<a href="{{ $r['href'] }}">{{ $r['name'] }}</a>@else{{ $r['name'] }}@endif
                        @if (! empty($r['sub']))<span>{{ $r['sub'] }}</span>@endif
                    </div>
                    <div class="chart-meter-bars">
                        @foreach ($series as $s)
                            @php $v = $r['values'][$s['key']] ?? null; $w = $v === null ? 0 : max(0, min(100, $v * 100 / $max)); @endphp
                            <div class="chart-meter-line">
                                <span class="chart-track" data-bs-toggle="tooltip" tabindex="0" title="{{ $r['tips'][$s['key']] ?? ($r['name'].' · '.$s['label'].' '.($r['text'][$s['key']] ?? '—')) }}">
                                    <i class="{{ $r['class'][$s['key']] ?? $s['class'] }}" style="width: {{ round($w, 1) }}%"></i>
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
    </div>
</section>
