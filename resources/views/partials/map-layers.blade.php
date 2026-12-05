{{-- 04-12-2026 (later, user request): the Layers button on a map (base maps incl. Google, optional overlays).
     05-12-2026 (user request "Find School all map layers like Map View"): shared by the Map View, Find School and the school
     page (map-common setupBaseLayers / bindLayersPopup / bindGoogleRoads). $layers = MapController::baseLayers(),
     $googleRoads = show the Google roads switch, $mapOverlays = the Map View's Heat map and Assam layer switches. --}}
<div class="map-layers" id="mapLayers" data-map-layers>
    <button type="button" class="map-layers-fab" id="mapLayersBtn" data-layers-btn aria-expanded="false" aria-controls="mapLayersPop" title="Map layers">
        <span class="ml-thumb" data-layer-thumb></span><span class="mlf-name"><i class="bi bi-stack"></i>Layers</span></button>
    <div class="map-layers-pop" id="mapLayersPop" data-layers-pop hidden>
        <div class="mlp-head"><span><i class="bi bi-stack"></i>Map layers</span>
            <button type="button" class="btn-close" data-layers-close aria-label="Close"></button></div>
        <div class="map-layer-pick" role="group" aria-label="Base map">
            @foreach ($layers as $key => $l)
                <button type="button" class="map-layer-btn ml-{{ $key }}" data-map-layer="{{ $key }}" aria-pressed="false"><span class="ml-thumb"></span><span class="ml-name">{{ $l['label'] }}</span></button>
            @endforeach
        </div>
        @if (! empty($mapOverlays) || ! empty($googleRoads))
            <div class="mlp-overlays">
                @if (! empty($mapOverlays))
                <div class="form-check form-switch mf-switch">
                    <input class="form-check-input" type="checkbox" role="switch" id="fHeat">
                    <label class="form-check-label" for="fHeat"><i class="bi bi-fire text-warning"></i>Heat map of schools</label>
                </div>
                <div class="form-check form-switch mf-switch">
                    <input class="form-check-input" type="checkbox" role="switch" id="fAssam" checked>
                    <label class="form-check-label" for="fAssam"><i class="bi bi-map text-primary"></i>Assam districts layer</label>
                </div>
                @endif
                @if (! empty($googleRoads))
                {{-- 04-12-2026 (later): Google roads and place names over any base map (e.g. the Esri satellite) --}}
                <div class="form-check form-switch mf-switch">
                    <input class="form-check-input" type="checkbox" role="switch" id="fGRoads" data-google-roads>
                    <label class="form-check-label" for="fGRoads"><i class="bi bi-signpost-split text-success"></i>Roads &amp; place names (Google)</label>
                </div>
                @endif
            </div>
        @endif
    </div>
</div>
