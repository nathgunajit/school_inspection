{{-- 05-12-2026 (user request "State Admin dashboard like the District Programmer's for district-level data and the Block
     MIS's for block-level data"): the State Admin's District / Block picker. A district shows the District Programmer's
     dashboard of that district, a block the Block MIS dashboard of that block (DashboardCharts::areaViewer()); "Whole
     state" goes back to the state view. A plain GET form: a change submits it. --}}
<form method="GET" action="{{ route('dashboard') }}" class="dash-areaview {{ $areaView ? 'is-on' : '' }}" data-area-view>
    <span class="dash-areaview-label"><i class="bi bi-geo-alt"></i> View</span>
    <label class="visually-hidden" for="viewDistrict">District</label>
    <select id="viewDistrict" name="view_district" class="form-select" data-no-star>
        <option value="">Whole state</option>
        @foreach ($areaPick['districts'] as $d)
            <option value="{{ $d->id }}" @selected($areaPick['district'] === $d->id)>{{ $d->label }}</option>
        @endforeach
    </select>
    @if ($areaPick['district'])
        <label class="visually-hidden" for="viewBlock">Block</label>
        <select id="viewBlock" name="view_block" class="form-select" data-no-star>
            <option value="">Whole district</option>
            @foreach ($areaPick['blocks'] as $b)
                <option value="{{ $b->id }}" @selected($areaPick['block'] === $b->id)>{{ $b->label }}</option>
            @endforeach
        </select>
    @endif
    @if ($areaView)
        <span class="dash-areaview-now"><i class="bi {{ $areaView['kind'] === 'block' ? 'bi-diagram-3' : 'bi-bank2' }}"></i>
            <span><b>{{ $areaView['label'] }}</b> · as the {{ $areaView['kind'] === 'block' ? 'Block MIS' : 'District Programmer' }} sees it</span></span>
        <a href="{{ route('dashboard') }}" class="btn btn-light btn-sm dash-areaview-back"><i class="bi bi-arrow-left"></i>Back to state</a>
    @endif
    <noscript><button class="btn btn-primary btn-sm">Show</button></noscript>
</form>
@push('scripts')
    <script>
        (() => {
            const f = document.querySelector('[data-area-view]');
            if (!f) return;
            f.querySelector('#viewDistrict')?.addEventListener('change', () => { const b = f.querySelector('#viewBlock'); if (b) b.value = ''; f.requestSubmit(); });
            f.querySelector('#viewBlock')?.addEventListener('change', () => f.requestSubmit());
        })();
    </script>
@endpush
