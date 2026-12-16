{{--
    15-12-2026 (round 49): the sortable area table (round 48 look) shared by the dashboard's area-wise comparison, the area
    popup and the list of a top total. Each name opens the area popup (data-area-open, area-modal.js).
    In: $rows (DashboardComparison::areaRows()), $kindName, $vq (query kept in the links: area view, period),
    $numFrom (first row number, default 1).
--}}
@php
    $fmt = fn ($v) => rtrim(rtrim(number_format(abs($v), 1), '0'), '.');
    $palette = ['dat-c0', 'dat-c1', 'dat-c2', 'dat-c3', 'dat-c4', 'dat-c5'];
    $band = fn ($p) => match (true) { $p >= 75 => 'is-top', $p >= 50 => 'is-good', $p >= 25 => 'is-mid', default => 'is-low' };
    $heads = [['name', 'text', $kindName, ''], ['schools', 'num', 'Schools', 'text-end'], ['inspected', 'num', 'Inspected', 'text-end'],
        ['pct', 'num', 'Coverage', ''], ['change', 'num', 'Change', 'text-end'], ['calls', 'num', 'Video calls', 'text-end']];
    $numFrom ??= 1;
@endphp
<table class="table align-middle mb-0" data-sort-table>
    <thead><tr>
        <th scope="col" class="dat-h-no">#</th>
        @foreach ($heads as [$k, $t, $label, $cls])
            <th scope="col" class="{{ $cls }}" aria-sort="{{ $k === 'name' ? 'ascending' : 'none' }}"><button type="button" class="dat-sort {{ $k === 'name' ? 'is-asc' : '' }}" data-sort-key="{{ $k }}" data-sort-type="{{ $t }}">{{ $label }}<span class="dat-arrows" aria-hidden="true"></span></button></th>
        @endforeach
    </tr></thead>
    <tbody>
        @foreach ($rows as $r)
            <tr>
                <td class="dat-no"><b class="{{ $palette[($numFrom - 1 + $loop->index) % 6] }}">{{ $numFrom + $loop->index }}</b></td>
                <td class="dat-name" title="{{ $r['name'] }}" data-k="name" data-v="{{ $r['name'] }}"><a href="{{ route('dashboard.area', ['kind' => $r['kind'], 'id' => $r['id']] + $vq) }}" class="dat-link" data-area-open data-no-partial>{{ $r['name'] }}<i class="bi bi-chevron-right" aria-hidden="true"></i></a></td>
                <td class="text-end dat-num dat-fig" data-label="Schools" data-k="schools" data-v="{{ $r['schools'] }}">{{ number_format($r['schools']) }}</td>
                <td class="text-end dat-num dat-fig" data-label="Inspected" data-k="inspected" data-v="{{ $r['inspected'] }}">{{ number_format($r['inspected']) }}</td>
                <td class="dat-covcol" data-k="pct" data-v="{{ $r['pct'] }}"><span class="dat-cov {{ $band($r['pct']) }}"><span class="dat-bar"><i style="width: {{ min(100, $r['pct']) }}%"></i></span><b>{{ $fmt($r['pct']) }}%</b></span></td>
                <td class="text-end dat-fig" data-label="Change" data-k="change" data-v="{{ $r['change'] ?? '' }}">
                    @if ($r['change'] === null)
                        <span class="text-muted">—</span>
                    @else
                        <span class="dash-chg {{ $r['change'] > 0 ? 'is-up' : ($r['change'] < 0 ? 'is-down' : 'is-same') }}"><i class="bi {{ $r['change'] > 0 ? 'bi-arrow-up' : ($r['change'] < 0 ? 'bi-arrow-down' : 'bi-dash') }}"></i>{{ $fmt($r['change']) }} pts</span>
                    @endif
                </td>
                <td class="text-end dat-num dat-fig" data-label="Calls" data-k="calls" data-v="{{ $r['calls'] }}">{{ number_format($r['calls']) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
