{{--
    10-12-2026 (round 6, user request "VSK user: school and CRCC within the radius displayed on a map"): the Near map
    (VskController::map / mapData, resources/js/vsk-map.js). Pins: the schools of the CRCCs' Today's Schools and today's
    inspections; a green pin = a CRCC online within the near radius of that school, labelled "Name · 80 m" on the school
    pin (never the CRCC's own position, CLAUDE.md rule 16). Side list "Near now" with Instant call. Refreshes every 60 s.
    11-12-2026 (round 15): + the radius circle, Away distances, the Inspecting ring (vsk-map.js).
--}}
<x-layouts.app title="Near Map" icon="bi-pin-map">
    <x-slot:actions>
        <a href="{{ route('vsk.desk') }}" class="btn btn-light"><i class="bi bi-headset"></i><span class="d-none d-sm-inline">Desk</span></a>
    </x-slot:actions>

    @include('vsk.partials.call-errors')
    <div class="vsk-map-kpis mb-3" data-vmap-kpis>
        <div class="vsk-kpi k-slate"><i class="bi bi-people"></i><b data-k="crccs">{{ $data['crccs'] }}</b><span>CRCCs</span></div>
        <div class="vsk-kpi k-blue"><i class="bi bi-broadcast"></i><b data-k="online">{{ $data['online'] }}</b><span>Logged in</span></div>
        <div class="vsk-kpi k-green"><i class="bi bi-geo-alt-fill"></i><b data-k="near">{{ count($data['near']) }}</b><span>At school</span></div>
        <div class="vsk-kpi k-violet"><i class="bi bi-building"></i><b data-k="schools">{{ count($data['schools']) }}</b><span>Schools today</span></div>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card vsk-map-card">
                <div id="vskMap" class="vsk-map" data-config='@json($cfg)' data-initial='@json($data)'></div>
                <div class="vsk-map-legend">
                    {{-- 11-12-2026 (round 15): the near radius is the admin's setting (Video Call Settings) --}}
                    <span><i class="vmap-dot is-near"></i>CRCC at school @if ($data['radius'])(within {{ $data['radius'] }} m · admin setting)@endif</span>
                    {{-- 11-12-2026 (round 17): the whole pin takes the state's colour --}}
                    <span><i class="vmap-dot is-insp"></i>Inspecting</span>
                    <span><i class="vmap-dot is-done"></i>Submitted</span>
                    <span><i class="vmap-dot is-online"></i>Online · away (distance shown)</span>
                    <span><i class="vmap-dot is-off"></i>Offline</span>
                    <span class="ms-auto text-secondary" data-vmap-updated>Updated {{ $data['updated'] }}</span>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <section class="card vsk-panel vsk-near-now">
                <div class="vsk-panel-head"><h3><i class="bi bi-lightning-charge-fill text-success me-1"></i>Near now</h3><span class="vsk-count is-ok" data-vmap-near-count>{{ count($data['near']) }}</span></div>
                <div class="vsk-near-list" data-vmap-near></div>
                <div class="vsk-empty" data-vmap-near-empty hidden>No CRCC at a school now.</div>
            </section>
        </div>
    </div>
    @push('scripts')
        @vite(['resources/js/vsk-map.js'])
    @endpush
</x-layouts.app>
