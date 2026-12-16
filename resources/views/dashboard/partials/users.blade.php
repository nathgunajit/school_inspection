{{--
    15-12-2026 (round 45, user request "Dashboard: registered users, all levels"): the users of the viewer's area by level
    (DashboardComparison::users()): Active (Active + Locked), Pending approval and Total (every status), a stacked bar
    each, and the totals. The State Admin is never counted.
    15-12-2026 (round 49, user request "registered users total display more attractive"): the total leads the card in a
    coloured strip with Active / Pending approval / Inactive & other pills, then one bar of the total split by level
    (level colours) with its key, then the table by level.
--}}
@php
    $us = $cp['users'];
    $umax = max(1, ...array_values(array_map(fn ($l) => $l['total'], $us['levels'] ?: [['total' => 0]])));
    $other = max(0, $us['total'] - $us['active'] - $us['pending']);
    $share = fn (int $n) => $us['total'] ? round($n * 100 / $us['total'], 1) : 0;
    $stackCls = ['state' => 'dus-s-state', 'district' => 'dus-s-district', 'block' => 'dus-s-block', 'cluster' => 'dus-s-cluster', 'vsk' => 'dus-s-vsk'];
@endphp
<section class="card chart-card dash-users card-fill" aria-labelledby="dashUsersTitle" data-dash-users>
    <header class="chart-head">
        <span class="chart-head-icon"><i class="bi bi-people-fill"></i></span>
        <div class="min-w-0"><h3 class="chart-title" id="dashUsersTitle">Registered users</h3><p class="chart-sub">{{ $areaView ? $areaView['label'] : 'In your area' }}, by level</p></div>
    </header>

    <div class="dus-hero" data-users-hero>
        <div class="dus-total"><b data-users-all>{{ number_format($us['total']) }}</b><span>registered {{ \Illuminate\Support\Str::plural('user', $us['total']) }}</span></div>
        <ul class="dus-pills">
            <li class="dus-pill is-active"><i class="bi bi-person-check-fill"></i><b data-users-active>{{ number_format($us['active']) }}</b><span>Active</span></li>
            <li class="dus-pill is-pending"><i class="bi bi-hourglass-split"></i><b data-users-pending>{{ number_format($us['pending']) }}</b><span>Pending approval</span></li>
            <li class="dus-pill is-other"><i class="bi bi-person-dash"></i><b data-users-other>{{ number_format($other) }}</b><span>Inactive &amp; other</span></li>
        </ul>
    </div>

    @if ($us['total'])
        <div class="dus-stack" role="img" aria-label="Users by level: {{ collect($us['levels'])->map(fn ($l) => $l['label'].' '.$l['total'])->implode(', ') }}">
            @foreach ($us['levels'] as $lv => $l)
                @if ($l['total'])<i class="{{ $stackCls[$lv] ?? 'dus-s-state' }}" style="width: {{ $share($l['total']) }}%" title="{{ $l['label'] }}: {{ number_format($l['total']) }} ({{ $share($l['total']) }}%)"></i>@endif
            @endforeach
        </div>
        <ul class="dus-stack-key" aria-hidden="true">
            @foreach ($us['levels'] as $lv => $l)
                <li class="{{ $l['total'] ? '' : 'is-empty' }}"><i class="{{ $stackCls[$lv] ?? 'dus-s-state' }}"></i>{{ $l['label'] }} <b>{{ number_format($l['total']) }}</b></li>
            @endforeach
        </ul>
    @endif

    <table class="table table-sm align-middle mb-0 dash-users-table">
        <thead><tr><th scope="col">Level</th><th scope="col" class="text-end">Active</th><th scope="col" class="text-end">Pending</th><th scope="col" class="text-end">Total</th></tr></thead>
        <tbody>
            @foreach ($us['levels'] as $lv => $l)
                <tr data-level="{{ $lv }}">
                    <td>
                        <span class="lvl-badge lvl-{{ $l['tone'] }}"><i class="bi {{ $l['icon'] }}"></i>{{ $l['label'] }}</span>
                        <span class="dus-bar" aria-hidden="true"><i class="dus-a" style="width: {{ round($l['active'] * 100 / $umax, 1) }}%"></i><i class="dus-p" style="width: {{ round($l['pending'] * 100 / $umax, 1) }}%"></i></span>
                    </td>
                    <td class="text-end fw-semibold">{{ number_format($l['active']) }}</td>
                    <td class="text-end {{ $l['pending'] ? 'text-warning-emphasis fw-semibold' : 'text-muted' }}">{{ number_format($l['pending']) }}</td>
                    <td class="text-end">{{ number_format($l['total']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</section>
