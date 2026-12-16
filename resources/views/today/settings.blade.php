@php
    use App\Models\DailyDisplaySetting as DS;
    $days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    $levelNames = ['cluster' => 'Cluster (CRCC)', 'block' => 'Block', 'district' => 'District', 'state' => 'State'];
    $forms = [];
    // 03-12-2026: one form; the State Admin picks "Apply to" (All districts = state default, or one district) above it
    if ($isState && ! $picked) {
        $forms[] = ['row' => $state, 'scope' => 'state', 'districtId' => null, 'title' => 'All districts (state default)', 'hint' => 'Applies to every district without its own setting.', 'hasOwn' => false];
    } else {
        $fd = $isState ? $picked : $district;
        $fo = $isState ? $pickedRow : $own;
        $forms[] = ['row' => $fo ?? $state, 'scope' => 'district', 'districtId' => $fd->id, 'title' => $fd->label, 'hasOwn' => (bool) $fo,
            'hint' => $fo ? 'This district has its own setting.' : 'This district follows the state default. Save to set its own.'];
    }
    $ownIds = $overrides->pluck('district_id')->all();
@endphp
@php $moduleOn = DS::moduleOn(); @endphp
<x-layouts.app title="Today's Schools Settings" :back="$moduleOn && auth()->user()->can('own_lists') ? route('today.index') : route('dashboard')">
    @if ($moduleOn && $isState)
        {{-- 04-12-2026: the State Admin has no Today's Schools list (no sidebar item); Assign schools (and Unlock) opens from here --}}
        <x-slot:actions><a href="{{ route('today.assign') }}" class="btn btn-soft-primary" data-today-assign><i class="bi bi-person-plus"></i><span class="d-none d-sm-inline">Assign schools</span></a></x-slot:actions>
    @endif
    <div class="row g-4">
        <div class="col-xl-8">
            {{-- 01-12-2026: the State Admin's master switch for the whole module --}}
            @if ($isState)
                <section class="card mb-4 today-module {{ $moduleOn ? 'is-on' : 'is-off' }}">
                    <form method="POST" action="{{ route('today.module') }}" class="card-body d-flex flex-wrap align-items-center gap-3">
                        @csrf @method('PUT')
                        <span class="today-module-ico"><i class="bi bi-signpost-2"></i></span>
                        <x-setting-switch class="flex-grow-1 border-0 p-0" name="module_enabled" id="module_enabled" kind="enable" :checked="$moduleOn"
                                          label="Today's Schools module" hint="Off: hidden for every officer; settings are kept." />
                        <button class="btn btn-primary">Save</button>
                    </form>
                </section>
            @endif
            @unless ($moduleOn)
                <div class="alert alert-warning d-flex gap-2 align-items-start"><i class="bi bi-eye-slash mt-1"></i>
                    <div><strong>The Today's Schools module is off.</strong> {{ $isState ? 'Enable it above.' : 'Only the State Administrator can turn it on.' }}</div></div>
            @endunless
            {{-- 14-12-2026 (round 23, user request "State Admin and District Programmer: generate Today's School List"): make
                 today's lists now (TodaySchoolsController::generate(), App\Jobs\GenerateTodayLists); the State Admin's scope
                 follows "Apply to" below (All districts or the picked one) --}}
            @if ($moduleOn)
                <section class="card mb-4 today-gen">
                    <form method="POST" action="{{ route('today.generate') }}" class="card-body d-flex flex-wrap align-items-center gap-3"
                          data-confirm="Make today's lists now for {{ $gen['district'] ? ($isState ? $picked?->label : $district?->label) : 'every district' }}? Lists already made stay as they are.">
                        @csrf
                        @if ($isState && $gen['district'])<input type="hidden" name="district_id" value="{{ $gen['district'] }}">@endif
                        <span class="today-gen-ic" aria-hidden="true"><i class="bi bi-lightning-charge-fill"></i></span>
                        <div class="flex-grow-1 min-w-0">
                            <div class="fw-semibold">Generate today's lists</div>
                            <div class="text-xs text-secondary">
                                {{ $gen['district'] ? ($isState ? $picked?->label : $district?->label) : 'All districts' }} ·
                                Lists today <b class="text-body">{{ number_format($gen['lists']) }}</b> of {{ number_format($gen['officers']) }} officers
                                @if ($gen['last']) · Last run {{ $gen['last']['at'] }} by {{ $gen['last']['by'] }}: {{ number_format($gen['last']['made']) }} made @endif
                            </div>
                        </div>
                        <button class="btn btn-primary"><i class="bi bi-lightning-charge-fill"></i>Generate now</button>
                    </form>
                </section>
            @endif
            @foreach ($forms as $i => $fm)
                @php $r = $fm['row']; @endphp
                <section class="card mb-4">
                    <div class="card-header d-flex flex-wrap justify-content-between gap-2"><span><i class="bi bi-sliders me-2 text-primary"></i>{{ $fm['title'] }}</span><span class="text-xs text-secondary">{{ $fm['hint'] }}</span></div>
                    @if ($isState)
                        {{-- 03-12-2026: Apply to: reloads the form with that district's setting (or the state default) --}}
                        <form method="GET" action="{{ route('today.settings') }}" class="card-body pb-0">
                            <label class="form-label" for="apply-to">Apply to</label>
                            {{-- 15-12-2026 (round 42): opens on the Open button only --}}
                            <div class="input-group">
                            <select id="apply-to" name="district" class="form-select">
                                <option value="">All districts (state default)</option>
                                @foreach ($districts as $d)<option value="{{ $d->id }}" @selected($picked?->id === $d->id)>{{ $d->label }}{{ in_array($d->id, $ownIds, true) ? ' · own setting' : '' }}</option>@endforeach
                            </select>
                            <button class="btn btn-primary" data-loading-text="Opening…"><i class="bi bi-box-arrow-in-right"></i>Open</button>
                            </div>
                            <div class="form-text">Only for a district that needs its own setting.</div>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('today.settings.update') }}" class="card-body">
                        @csrf @method('PUT')
                        <input type="hidden" name="scope" value="{{ $fm['scope'] }}">
                        @if ($fm['districtId'])<input type="hidden" name="district_id" value="{{ $fm['districtId'] }}">@endif

                        <x-setting-switch class="mb-3" name="enabled" id="en{{ $i }}" kind="show" :checked="$r->enabled" label="Today's Schools list" hint="Shown to the officers ticked below." />

                        <div class="row g-3">
                            <div class="col-sm-4"><label class="form-label">Daily display limit</label>
                                <input type="number" name="daily_limit" min="1" max="10" value="{{ $r->daily_limit }}" class="form-control" required>
                                <div class="form-text">Default 2.</div></div>
                            <div class="col-sm-8"><label class="form-label">Officers who get the list</label>
                                <div class="d-flex flex-wrap gap-3">
                                    {{-- 25-11-2026: a district chooses only its Cluster / Block officers (starting from the State's ticks);
                                         District and State officers follow the state default --}}
                                    @php
                                        $isDistrictForm = $fm['scope'] === 'district';
                                        $shownLevels = $isDistrictForm ? array_intersect_key($levelNames, array_flip(DS::DISTRICT_LEVELS)) : $levelNames;
                                        $ticked = $isDistrictForm && $fm['districtId'] ? DS::forDistrict($fm['districtId'])->levels : ($r->levels ?? []);
                                    @endphp
                                    @foreach ($shownLevels as $k => $l)<div class="form-check"><input class="form-check-input" type="checkbox" name="levels[]" value="{{ $k }}" id="lv{{ $i }}{{ $k }}" @checked(in_array($k, $ticked, true))><label class="form-check-label" for="lv{{ $i }}{{ $k }}">{{ $l }}</label></div>@endforeach
                                </div>
                                @if ($isDistrictForm)<div class="form-text">District and State officers follow the State default.</div>@endif</div>
                            <div class="col-12"><label class="form-label">Selection</label>
                                @foreach (DS::SELECTIONS as $k => $l)<div class="form-check"><input class="form-check-input" type="radio" name="selection" value="{{ $k }}" id="sel{{ $i }}{{ $k }}" @checked($r->selection === $k)><label class="form-check-label" for="sel{{ $i }}{{ $k }}">{{ $l }}</label></div>@endforeach</div>

                            <div class="col-12"><label class="form-label">Priority <span class="opt">used with "By priority"</span></label>
                                <div class="set-list">
                                    <x-setting-switch name="prefer_not_inspected" id="pn{{ $i }}" :checked="$r->prefer_not_inspected" label="Not yet inspected first" hint="Never-inspected schools come first." />
                                    <x-setting-switch name="prefer_low_rating" id="pl{{ $i }}" :checked="$r->prefer_low_rating" label="Low-rated schools">
                                        Rating below <input type="number" name="low_rating_below" min="1" max="100" value="{{ $r->low_rating_below }}" class="form-control form-control-sm d-inline-block setting-num" aria-label="Low rating below (%)"> %
                                    </x-setting-switch>
                                    <x-setting-switch name="prefer_issues" id="pi{{ $i }}" :checked="$r->prefer_issues" label="Issue-based priority" hint="Toilets, water, electricity, classrooms, network." />
                                    <x-setting-switch name="prefer_less_visited" id="pv{{ $i }}" :checked="$r->prefer_less_visited" label="Less frequently visited" hint="Longest since the last visit first." />
                                </div></div>

                            <div class="col-12"><div class="set-list">
                                <x-setting-switch name="carry_forward" id="cf{{ $i }}" :checked="$r->carry_forward" label="Pending school list" hint="Not visited schools move to the next working day." />
                                {{-- 14-12-2026 (round 23, user request "once completed, Stop or Continue option"): what a list where
                                     every school is done does (DailyDisplaySetting::AFTER_DONE) --}}
                                @php $ad = $r->after_done ?? 'continue'; @endphp
                                <div class="set-row" role="radiogroup" aria-labelledby="ad-l{{ $i }}">
                                    <div class="set-text"><span class="set-label" id="ad-l{{ $i }}">When the list is completed</span>
                                        <span class="set-hint">Continue: the next schools are added. Stop: the list ends for the day.</span></div>
                                    <div class="set-control"><div class="btn-group today-after-done" role="group">
                                        @foreach (DS::AFTER_DONE as $ak => $al)
                                            <input type="radio" class="btn-check" name="after_done" id="ad-{{ $ak }}{{ $i }}" value="{{ $ak }}" @checked($ad === $ak)>
                                            <label class="btn btn-outline-{{ $ak === 'stop' ? 'danger' : 'success' }}" for="ad-{{ $ak }}{{ $i }}"><i class="bi {{ $ak === 'stop' ? 'bi-stop-circle' : 'bi-arrow-repeat' }}"></i>{{ $al }}</label>
                                        @endforeach
                                    </div></div>
                                </div>
                                <x-setting-switch name="skip_blocked" id="sb{{ $i }}" :checked="$r->skip_blocked" label="Skip schools taken by another officer" :hint="'Being inspected, or blocked ('.strtolower(\App\Models\InspectionStartSetting::current()->label()).').'" />
                            </div></div>

                            <div class="col-sm-6"><label class="form-label">Recently visited restriction</label>
                                <div class="input-group"><input type="number" name="recent_days" min="0" max="365" value="{{ $r->recent_days }}" class="form-control" required><span class="input-group-text">days</span></div>
                                <div class="form-text">0 = off.</div></div>
                            <div class="col-sm-6"><label class="form-label">Maximum distance <span class="opt">optional</span></label>
                                <div class="input-group"><input type="number" name="max_distance_km" min="1" max="500" value="{{ $r->max_distance_km }}" class="form-control" placeholder="Any"><span class="input-group-text">km</span></div>
                                <div class="form-text">From the officer's office.</div></div>
                            {{-- 03-12-2026: weekly off days are set once, on the Holiday Calendar (was a duplicate here) --}}
                            @php $offNames = collect(\App\Models\CalendarSetting::current()->weekly_off)->map(fn ($n) => $days[$n] ?? null)->filter()->implode(', '); @endphp
                            <div class="col-12 text-sm text-secondary"><i class="bi bi-calendar-heart me-1"></i>Weekly off: <b>{{ $offNames ?: 'none' }}</b> (<a href="{{ route('holidays.index') }}">Holiday Calendar</a>).</div>
                        </div>

                        {{-- V15 (26-11-2026): Skip and the alerts are set once by the State Administrator for every user --}}
                        <div class="mt-4 pt-3 border-top">
                            <label class="form-label fw-semibold mb-2"><i class="bi bi-bell me-1 text-primary"></i>Skip and alerts <span class="opt">for every user</span></label>
                            @if ($fm['scope'] === 'state')
                                <input type="hidden" name="_alerts" value="1">
                                <div class="set-list">
                                    <x-setting-switch name="allow_skip" id="as{{ $i }}" :checked="$state->allow_skip" label="Allow Skip" hint="Officers may mark a school not visited, with a reason." />
                                    {{-- round 58 (test report L4): the time boxes have no star of their own (it sat alone on the next line) --}}
                                    <x-setting-switch name="notify_enabled" id="ne{{ $i }}" :checked="$state->notify_enabled" label="Next-day list alert">
                                        At <input type="time" name="notify_time" value="{{ old('notify_time', $state->notify_time) }}" class="form-control form-control-sm d-inline-block setting-num" style="width: 7.5rem" required aria-label="Next-day alert time" data-no-star>
                                    </x-setting-switch>
                                    <x-setting-switch name="reminder_enabled" id="re{{ $i }}" :checked="$state->reminder_enabled" label="Pending reminder">
                                        At <input type="time" name="reminder_time" value="{{ old('reminder_time', $state->reminder_time) }}" class="form-control form-control-sm d-inline-block setting-num" style="width: 7.5rem" required aria-label="Pending reminder time" data-no-star>
                                    </x-setting-switch>
                                </div>
                                @error('notify_time')<div class="text-danger text-sm">{{ $message }}</div>@enderror
                                @error('reminder_time')<div class="text-danger text-sm">{{ $message }}</div>@enderror
                            @else
                                <div class="d-flex flex-wrap gap-3 text-sm text-secondary"><span>Skip <x-state-pill :on="$state->allow_skip" /></span><span>Next-day alert <x-state-pill :on="$state->notify_enabled" :extra="$state->notify_time" /></span><span>Pending reminder <x-state-pill :on="$state->reminder_enabled" :extra="$state->reminder_time" /></span></div>
                            @endif
                        </div>

                        <div class="d-flex flex-wrap gap-2 mt-3">
                            <button class="btn btn-primary"><i class="bi bi-check2"></i>Save</button>
                            @if ($fm['hasOwn'])
                                <button class="btn btn-light" name="reset" value="1" onclick="return confirm(this.dataset.msg)" data-msg="Use the state default for {{ $fm['title'] }}?"><i class="bi bi-arrow-counterclockwise"></i>Use state default</button>
                            @endif
                        </div>
                        @if (($fm['scope'] === 'state' || $fm['hasOwn']) && $r->updater)<div class="text-xs text-secondary mt-2">Last changed by {{ $r->updater->name }} on {{ $r->updated_at->format('d M Y, h:i A') }}</div>@endif
                    </form>
                </section>
            @endforeach
        </div>
        <div class="col-xl-4">
            @if ($isState)
                <div class="card mb-3">
                    <div class="card-header"><i class="bi bi-diagram-3 me-2 text-primary"></i>Districts with their own setting</div>
                    @forelse ($overrides as $o)
                        <div class="d-flex gap-2 align-items-center px-3 py-2 border-bottom">
                            <span class="flex-grow-1 min-w-0"><a href="{{ route('today.settings', ['district' => $o->district_id]) }}" class="d-block text-sm fw-semibold" title="Edit this district's setting">{{ $o->district?->label }}</a>
                                <span class="d-block text-xs text-secondary"><x-state-pill class="ms-0" :on="$o->enabled" kind="show" /> {{ $o->daily_limit }} a day · {{ $o->selection === 'random' ? 'random' : 'priority' }}</span></span>
                            <form method="POST" action="{{ route('today.settings.update') }}" data-confirm="Use the state default for {{ $o->district?->label }}?">@csrf @method('PUT')
                                <input type="hidden" name="scope" value="district"><input type="hidden" name="district_id" value="{{ $o->district_id }}"><input type="hidden" name="reset" value="1">
                                <button class="btn btn-sm btn-light" title="Use the state default"><i class="bi bi-arrow-counterclockwise"></i></button></form>
                        </div>
                    @empty
                        <div class="dash-empty"><i class="bi bi-check2"></i>Every district follows the state default.</div>
                    @endforelse
                </div>
            @endif
        </div>
    </div>
</x-layouts.app>
