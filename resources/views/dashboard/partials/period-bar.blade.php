{{--
    04-12-2026 (later, user request "Period section more space used, clean and elegant, unnecessary space removed"): the
    State Admin's Year + month period bar ($ch = DashboardCharts::for() with adminPeriod()), first on the dashboard above
    the KPI tiles (they follow it). The month chips share the whole row; the dates sit in a pill at the right.
    05-12-2026 (user request "Period filter attractive, clean and elegant, ajax based without reload"): every graph user
    (State Admin, District Programmer, Block MIS); the bar sits in #dashMain, so a month, Whole year, the year arrows and
    the Year select reload the section by AJAX (filter-partial.js; dashboard-top.js marks the choice at once). One rail:
    a year stepper (‹ year ›, the select kept for keyboards and phones), the months as a segmented track, the dates pill.
--}}
@php
    $p = $ch['period'];
    $pc = $ch['admin_periods'];
    $prevYear = $pc['years'][$p['year'] - 1] ?? null; // years run from this year back to the first one
    $nextYear = $pc['years'][$p['year'] + 1] ?? null;
@endphp
<nav class="dash-period dash-period-year" aria-label="Period" data-period-bar>
    <span class="dash-period-label"><span class="dash-period-ico"><i class="bi bi-calendar-range"></i></span>Period</span>
    <div class="dash-year-step">
        @if ($prevYear)<a href="{{ $prevYear }}" class="dash-year-arrow" title="{{ $p['year'] - 1 }}" aria-label="Previous year, {{ $p['year'] - 1 }}"><i class="bi bi-chevron-left"></i></a>@else<span class="dash-year-arrow is-off" aria-hidden="true"><i class="bi bi-chevron-left"></i></span>@endif
        <label class="visually-hidden" for="dash-year">Year</label>
        <select id="dash-year" class="form-select form-select-sm dash-year" data-period-year>
            @foreach ($pc['years'] as $y => $href)<option value="{{ $href }}" @selected($y === $p['year'])>{{ $y }}</option>@endforeach
        </select>
        @if ($nextYear)<a href="{{ $nextYear }}" class="dash-year-arrow" title="{{ $p['year'] + 1 }}" aria-label="Next year, {{ $p['year'] + 1 }}"><i class="bi bi-chevron-right"></i></a>@else<span class="dash-year-arrow is-off" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>@endif
    </div>
    <div class="top-tabs dash-months" role="group" aria-label="Month">
        <a href="{{ $pc['whole'] }}" class="is-year {{ $p['whole'] ? 'active' : '' }}" @if ($p['whole']) aria-current="page" @endif>Whole year</a>
        @foreach ($pc['months'] as $m => $mo)
            @if ($mo['href'])
                <a href="{{ $mo['href'] }}" class="{{ $mo['active'] ? 'active' : '' }}" title="{{ $mo['name'] }}" @if ($mo['active']) aria-current="page" @endif>{{ $mo['label'] }}</a>
            @else
                <span class="is-future" title="{{ $mo['name'] }} has not started" aria-disabled="true">{{ $mo['label'] }}</span>
            @endif
        @endforeach
    </div>
    {{-- 05-12-2026 (later): the period name bold, the dates beside it (they wrap under it on phones) --}}
    <span class="dash-period-dates" title="{{ $p['title'] }}"><i class="bi bi-calendar3"></i><b>{{ $p['label'] }}</b><span class="dash-period-range">{{ $p['from']->format('d M') }} – {{ $p['to']->format('d M Y') }}</span></span>
</nav>
