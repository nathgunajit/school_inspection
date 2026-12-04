{{-- 03-12-2026: the Today / This week / This month (/ All) cards; shared by Inspections in My Area and (04-12-2026) My Inspections --}}
@foreach ($recent as $key => $c)
    <a href="{{ $c['url'] }}" class="recent-card tone-{{ $c['tone'] }} {{ $c['active'] ? 'is-active' : '' }}" data-recent="{{ $key }}" @if ($c['active']) aria-current="true" @endif
       title="{{ $key === 'all' ? 'Show every inspection submitted (no date limit)' : 'Show the inspections submitted '.strtolower($c['label']).' ('.$c['dates'].')' }}">
        <span class="recent-icon"><i class="bi {{ $c['icon'] }}"></i></span>
        <span class="recent-body">
            <span class="recent-label">{{ $c['label'] }}</span>
            <b class="recent-count">{{ number_format($c['count']) }}</b>
            <span class="recent-dates">{{ $c['dates'] }}</span>
        </span>
    </a>
@endforeach
