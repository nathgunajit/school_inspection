{{--
    04-12-2026 (later, user request "Period section more space used, clean and elegant, unnecessary space removed"): the
    State Admin's Year + month period bar ($ch = DashboardCharts::for() with adminPeriod()), first on the dashboard above
    the KPI tiles (they follow it). The month chips share the whole row; the dates sit in a pill at the right.
--}}
@php
    $p = $ch['period'];
    $pc = $ch['admin_periods'];
@endphp
<nav class="dash-period dash-period-year" aria-label="Period">
    <span class="dash-period-label"><i class="bi bi-calendar-range"></i> Period</span>
    <label class="visually-hidden" for="dash-year">Year</label>
    <select id="dash-year" class="form-select form-select-sm dash-year" data-period-year>
        @foreach ($pc['years'] as $y => $href)<option value="{{ $href }}" @selected($y === $p['year'])>{{ $y }}</option>@endforeach
    </select>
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
    <span class="dash-period-dates"><i class="bi bi-calendar3"></i> {{ $p['title'] }}</span>
</nav>
