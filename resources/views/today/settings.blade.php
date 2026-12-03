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
<x-layouts.app title="Today's Schools Settings" :back="$moduleOn ? route('today.index') : route('dashboard')">
    <div class="row g-4">
        <div class="col-xl-8">
            {{-- 01-12-2026: the State Admin's master switch for the whole module --}}
            @if ($isState)
                <section class="card mb-4 today-module {{ $moduleOn ? 'is-on' : 'is-off' }}">
                    <form method="POST" action="{{ route('today.module') }}" class="card-body d-flex flex-wrap align-items-center gap-3">
                        @csrf @method('PUT')
                        <span class="today-module-ico"><i class="bi bi-signpost-2"></i></span>
                        <div class="flex-grow-1 min-w-0">
                            <div class="fw-bold">Today's Schools module</div>
                            <div class="text-sm text-secondary">Off hides it for every officer: no menu item, no dashboard card, no daily lists, no next-day alert or reminder, and no Today's-school exemption from the start radius. Your settings below are kept.</div>
                        </div>
                        <div class="form-check form-switch m-0">
                            <input type="hidden" name="module_enabled" value="0">
                            <input class="form-check-input" type="checkbox" role="switch" name="module_enabled" value="1" id="module_enabled" @checked($moduleOn)>
                            <label class="form-check-label fw-semibold" for="module_enabled">{{ $moduleOn ? 'On' : 'Off' }}</label>
                        </div>
                        <button class="btn btn-primary">Save</button>
                    </form>
                </section>
            @endif
            @unless ($moduleOn)
                <div class="alert alert-warning d-flex gap-2 align-items-start"><i class="bi bi-eye-slash mt-1"></i>
                    <div><strong>The Today's Schools module is off.</strong> Officers do not see Today's Schools, and no lists or alerts are made. {{ $isState ? 'Turn it on above.' : 'Only the State Administrator can turn it on.' }}</div></div>
            @endunless
            @foreach ($forms as $i => $fm)
                @php $r = $fm['row']; @endphp
                <section class="card mb-4">
                    <div class="card-header d-flex flex-wrap justify-content-between gap-2"><span><i class="bi bi-sliders me-2 text-primary"></i>{{ $fm['title'] }}</span><span class="text-xs text-secondary">{{ $fm['hint'] }}</span></div>
                    @if ($isState)
                        {{-- 03-12-2026: Apply to: reloads the form with that district's setting (or the state default) --}}
                        <form method="GET" action="{{ route('today.settings') }}" class="card-body pb-0">
                            <label class="form-label" for="apply-to">Apply to</label>
                            <select id="apply-to" name="district" class="form-select" data-autosubmit>
                                <option value="">All districts (state default)</option>
                                @foreach ($districts as $d)<option value="{{ $d->id }}" @selected($picked?->id === $d->id)>{{ $d->label }}{{ in_array($d->id, $ownIds, true) ? ' · own setting' : '' }}</option>@endforeach
                            </select>
                            <div class="form-text">Pick a district only when it needs a different setting; the others follow All districts.</div>
                            <noscript><button class="btn btn-light mt-2">Open</button></noscript>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('today.settings.update') }}" class="card-body">
                        @csrf @method('PUT')
                        <input type="hidden" name="scope" value="{{ $fm['scope'] }}">
                        @if ($fm['districtId'])<input type="hidden" name="district_id" value="{{ $fm['districtId'] }}">@endif

                        <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" role="switch" name="enabled" value="1" id="en{{ $i }}" @checked($r->enabled)>
                            <label class="form-check-label fw-semibold" for="en{{ $i }}">Show Today's schools</label></div>

                        <div class="row g-3">
                            <div class="col-sm-4"><label class="form-label">Daily display limit</label>
                                <input type="number" name="daily_limit" min="1" max="10" value="{{ $r->daily_limit }}" class="form-control" required>
                                <div class="form-text">Schools a day per officer (default 2).</div></div>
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
                                @if ($isDistrictForm)<div class="form-text"><i class="bi bi-info-circle me-1"></i>District and State officers follow the State default (set by the State Administrator).</div>@endif</div>
                            <div class="col-12"><label class="form-label">Selection</label>
                                @foreach (DS::SELECTIONS as $k => $l)<div class="form-check"><input class="form-check-input" type="radio" name="selection" value="{{ $k }}" id="sel{{ $i }}{{ $k }}" @checked($r->selection === $k)><label class="form-check-label" for="sel{{ $i }}{{ $k }}">{{ $l }}</label></div>@endforeach</div>

                            <div class="col-12"><label class="form-label">Priority <span class="opt">used with "By priority"</span></label>
                                <div class="setting-checks">
                                    <div class="form-check"><input class="form-check-input" type="checkbox" name="prefer_not_inspected" value="1" id="pn{{ $i }}" @checked($r->prefer_not_inspected)><label class="form-check-label" for="pn{{ $i }}"><b>Not yet inspected first</b><span>Schools never inspected come first.</span></label></div>
                                    <div class="form-check"><input class="form-check-input" type="checkbox" name="prefer_low_rating" value="1" id="pl{{ $i }}" @checked($r->prefer_low_rating)><label class="form-check-label" for="pl{{ $i }}"><b>Low-rated schools</b><span>A latest inspection rating below
                                        <input type="number" name="low_rating_below" min="1" max="100" value="{{ $r->low_rating_below }}" class="form-control form-control-sm d-inline-block setting-num"> % gets a higher place.</span></label></div>
                                    <div class="form-check"><input class="form-check-input" type="checkbox" name="prefer_issues" value="1" id="pi{{ $i }}" @checked($r->prefer_issues)><label class="form-check-label" for="pi{{ $i }}"><b>Issue-based priority</b><span>Open issues at the last inspection: no girls' or boys' toilet, no safe drinking water, no electricity, too few classrooms, network problem.</span></label></div>
                                    <div class="form-check"><input class="form-check-input" type="checkbox" name="prefer_less_visited" value="1" id="pv{{ $i }}" @checked($r->prefer_less_visited)><label class="form-check-label" for="pv{{ $i }}"><b>Less frequently visited</b><span>The longer since the last visit, the higher the place.</span></label></div>
                                </div></div>

                            <div class="col-12"><div class="setting-checks">
                                <div class="form-check"><input class="form-check-input" type="checkbox" name="carry_forward" value="1" id="cf{{ $i }}" @checked($r->carry_forward)><label class="form-check-label" for="cf{{ $i }}"><b>Pending school list</b><span>Schools not visited move to the next working day (up to {{ \App\Services\DailySchoolListService::CARRY_DAYS }} days), on top of the daily limit.</span></label></div>
                                <div class="form-check"><input class="form-check-input" type="checkbox" name="skip_blocked" value="1" id="sb{{ $i }}" @checked($r->skip_blocked)><label class="form-check-label" for="sb{{ $i }}"><b>Skip schools taken by another officer</b><span>Being inspected now, or already inspected by someone else in the period below.</span></label>
                                    {{-- 26-11-2026: the period is chosen here (Same day / This week / This month) --}}
                                    <div class="d-flex flex-wrap gap-3 mt-1" role="radiogroup" aria-label="Period for skipping schools taken by another officer">
                                        @foreach (DS::SKIP_WINDOWS as $k => $l)<div class="form-check"><input class="form-check-input" type="radio" name="skip_window" value="{{ $k }}" id="sw{{ $i }}{{ $k }}" @checked(($r->skip_window ?: 'month') === $k)><label class="form-check-label" for="sw{{ $i }}{{ $k }}">{{ $l }}</label></div>@endforeach
                                    </div>
                                    @error('skip_window')<div class="text-danger text-xs mt-1">{{ $message }}</div>@enderror</div>
                            </div></div>

                            <div class="col-sm-6"><label class="form-label">Recently visited restriction</label>
                                <div class="input-group"><input type="number" name="recent_days" min="0" max="365" value="{{ $r->recent_days }}" class="form-control" required><span class="input-group-text">days</span></div>
                                <div class="form-text">A school inspected within this many days is not shown again (0 = off).</div></div>
                            <div class="col-sm-6"><label class="form-label">Maximum distance <span class="opt">optional</span></label>
                                <div class="input-group"><input type="number" name="max_distance_km" min="1" max="500" value="{{ $r->max_distance_km }}" class="form-control" placeholder="Any"><span class="input-group-text">km</span></div>
                                <div class="form-text">From the officer's office (route start point). Schools without GPS stay in.</div></div>
                            <div class="col-12"><label class="form-label">Weekly off days</label>
                                <div class="d-flex flex-wrap gap-3">
                                    @foreach ($days as $n => $d)<div class="form-check"><input class="form-check-input" type="checkbox" name="weekly_off[]" value="{{ $n }}" id="wo{{ $i }}{{ $n }}" @checked(in_array($n, $r->weekly_off ?? [], true))><label class="form-check-label" for="wo{{ $i }}{{ $n }}">{{ $d }}</label></div>@endforeach
                                </div>
                                <div class="form-text">Holidays come from the <a href="{{ route('holidays.index') }}">Holiday Calendar</a>; no schools are shown on them.</div></div>
                        </div>

                        {{-- V15 (26-11-2026): Skip and the alerts are set once by the State Administrator for every user --}}
                        <div class="mt-4 pt-3 border-top">
                            <label class="form-label fw-semibold mb-2"><i class="bi bi-bell me-1 text-primary"></i>Skip and alerts <span class="opt">for every user</span></label>
                            @if ($fm['scope'] === 'state')
                                <input type="hidden" name="_alerts" value="1">
                                <div class="setting-checks">
                                    <div class="form-check"><input class="form-check-input" type="checkbox" name="allow_skip" value="1" id="as{{ $i }}" @checked($state->allow_skip)><label class="form-check-label" for="as{{ $i }}"><b>Allow Skip</b><span>Officers may mark a school as not visited, with a reason. It then moves to their next working day.</span></label></div>
                                    <div class="form-check"><input class="form-check-input" type="checkbox" name="notify_enabled" value="1" id="ne{{ $i }}" @checked($state->notify_enabled)><label class="form-check-label" for="ne{{ $i }}"><b>Next-day list alert</b><span>The next working day's schools are listed ahead and each officer gets an alert at
                                        <input type="time" name="notify_time" value="{{ old('notify_time', $state->notify_time) }}" class="form-control form-control-sm d-inline-block setting-num" style="width: 7.5rem" required>.</span></label></div>
                                    <div class="form-check"><input class="form-check-input" type="checkbox" name="reminder_enabled" value="1" id="re{{ $i }}" @checked($state->reminder_enabled)><label class="form-check-label" for="re{{ $i }}"><b>Pending reminder</b><span>Officers with schools still pending on the day get a reminder at
                                        <input type="time" name="reminder_time" value="{{ old('reminder_time', $state->reminder_time) }}" class="form-control form-control-sm d-inline-block setting-num" style="width: 7.5rem" required>.</span></label></div>
                                </div>
                                @error('notify_time')<div class="text-danger text-sm">{{ $message }}</div>@enderror
                                @error('reminder_time')<div class="text-danger text-sm">{{ $message }}</div>@enderror
                                <div class="form-text">Alerts appear under the bell in the top bar (no SMS or email). Holidays and weekly offs are skipped. The scheduler must run (<code>schedule:run</code>).</div>
                            @else
                                <div class="text-sm text-secondary">Set by the State Administrator: Skip {{ $state->allow_skip ? 'allowed' : 'turned off' }} · next-day alert {{ $state->notify_enabled ? 'at '.$state->notify_time : 'off' }} · pending reminder {{ $state->reminder_enabled ? 'at '.$state->reminder_time : 'off' }}.</div>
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
                                <span class="d-block text-xs text-secondary">{{ $o->enabled ? 'On' : 'Off' }} · {{ $o->daily_limit }} a day · {{ $o->selection === 'random' ? 'random' : 'priority' }}</span></span>
                            <form method="POST" action="{{ route('today.settings.update') }}" data-confirm="Use the state default for {{ $o->district?->label }}?">@csrf @method('PUT')
                                <input type="hidden" name="scope" value="district"><input type="hidden" name="district_id" value="{{ $o->district_id }}"><input type="hidden" name="reset" value="1">
                                <button class="btn btn-sm btn-light" title="Use the state default"><i class="bi bi-arrow-counterclockwise"></i></button></form>
                        </div>
                    @empty
                        <div class="dash-empty"><i class="bi bi-check2"></i>Every district follows the state default.</div>
                    @endforelse
                </div>
            @endif
            <div class="alert alert-light border text-sm"><i class="bi bi-info-circle me-1"></i>The list is made the evening before (with the next-day alert) or when the officer first opens it, and stays the same all day. A settings change applies at once to lists not yet locked; a list locks when the officer starts an inspection, and only the State Administrator can then allow changes. Higher officers can also <a href="{{ route('today.assign') }}">assign schools</a> by hand (manual selection).</div>
        </div>
    </div>
</x-layouts.app>
