{{--
    14-12-2026 (round 31, user request "Top 10 District, Block, Cluster Inspection"): the areas with the most schools
    inspected in the current week / month / year (DashboardComparison::top10()), one tab per level the viewer may see
    (State: District, Block, Cluster; District Programmer: Block, Cluster; Block MIS: Cluster). Bootstrap tabs.
--}}
@php
    $top = $cp['top10'];
    $names = ['district' => 'Districts', 'block' => 'Blocks', 'cluster' => 'Clusters'];
    $icons = ['district' => 'bi-bank2', 'block' => 'bi-diagram-3', 'cluster' => 'bi-geo-alt'];
    $when = ['week' => 'this week', 'month' => 'this month', 'year' => 'this year'][$cp['view']];
@endphp
<section class="card chart-card dash-top10" aria-labelledby="dashTopTitle">
    <header class="chart-head">
        <span class="chart-head-icon"><i class="bi bi-trophy"></i></span>
        <div class="min-w-0 flex-grow-1">
            <h3 class="chart-title" id="dashTopTitle">Top 10 by inspections</h3>
            <p class="chart-sub">Schools inspected {{ $when }}</p>
        </div>
        @if (count($top) > 1)
            <nav class="dash-cmp-switch dash-top10-tabs" role="tablist" aria-label="Level">
                @foreach (array_keys($top) as $i => $level)
                    <button type="button" class="{{ $i === 0 ? 'active' : '' }}" id="top10-{{ $level }}-tab" data-bs-toggle="tab" data-bs-target="#top10-{{ $level }}"
                            role="tab" aria-controls="top10-{{ $level }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}">{{ $names[$level] }}</button>
                @endforeach
            </nav>
        @endif
    </header>
    <div class="tab-content">
        @foreach ($top as $level => $rows)
            <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }}" id="top10-{{ $level }}" role="tabpanel" aria-labelledby="top10-{{ $level }}-tab" tabindex="0">
                @if (! $rows)
                    <div class="dash-empty"><i class="bi {{ $icons[$level] }}"></i>No school inspected {{ $when }} yet.</div>
                @else
                    @php $max = max(1, $rows[0]['n']); @endphp
                    <ol class="dash-top10-list">
                        @foreach ($rows as $r)
                            <li>
                                <span class="dtl-rank {{ $loop->index < 3 ? 'is-top' : '' }}">{{ $loop->iteration }}</span>
                                <span class="dtl-name" title="{{ $r['name'] }}">{{ $r['name'] }}</span>
                                <span class="dtl-bar" aria-hidden="true"><i style="width: {{ $r['n'] * 100 / $max }}%"></i></span>
                                <span class="dtl-n">{{ number_format($r['n']) }}</span>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </div>
        @endforeach
    </div>
</section>
