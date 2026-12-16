@php
    $rows = $list['rows'];
    $done = $rows->where('status', 'visited')->count();
    $countable = $rows->whereIn('status', ['pending', 'visited', 'skipped'])->count();
    $isToday = $date->isToday();
    $ahead = $list['state'] === 'upcoming'; // V15: made ahead for a later working day, looked at only
    $locked = $marker && $marker->locked_at && ! $marker->unlocked_at;
    $canSkip = $setting->allow_skip && ! $ahead;
@endphp
<x-layouts.app title="Today's Schools">
    <x-slot:actions>
        @if ($canAssign)<a href="{{ route('today.assign') }}" class="btn btn-soft-primary"><i class="bi bi-person-plus"></i><span class="d-none d-sm-inline">Assign schools</span></a>@endif
        @can('manage_holidays')<a href="{{ route('today.settings') }}" class="btn btn-light"><i class="bi bi-sliders"></i><span class="d-none d-sm-inline">Settings</span></a>@endcan
    </x-slot:actions>

    <div class="filter-bar mb-3">
        <form method="GET" class="row g-2 align-items-end">
            {{-- 04-12-2026 (user request): the day bar wraps cleanly; Tomorrow's list is its own pill (full width on phones) --}}
            <div class="col-12 col-md-auto today-daybar">
                <div class="today-daynav">
                    <a href="{{ route('today.index', ['date' => $date->copy()->subDay()->toDateString()]) }}" class="btn btn-light btn-icon" aria-label="Previous day"><i class="bi bi-chevron-left"></i></a>
                    <input type="date" name="date" value="{{ $date->toDateString() }}" max="{{ today()->addDays(7)->toDateString() }}" min="{{ today()->subDays(30)->toDateString() }}" class="form-control" aria-label="Date">
                    {{-- 15-12-2026 (round 42): a picked date applies on Apply only --}}
                    <button class="btn btn-primary btn-icon" title="Show this day" aria-label="Show this day"><i class="bi bi-funnel"></i></button>
                    <a href="{{ route('today.index', ['date' => $date->copy()->addDay()->toDateString()]) }}" class="btn btn-light btn-icon" aria-label="Next day"><i class="bi bi-chevron-right"></i></a>
                    @unless ($isToday)<a href="{{ route('today.index') }}" class="btn btn-light">Today</a>@endunless
                </div>
                @if ($nextDay && ! $nextDay->isSameDay($date))<a href="{{ route('today.index', ['date' => $nextDay->toDateString()]) }}" class="btn btn-today-next"><i class="bi bi-calendar-check"></i><span>{{ $nextDay->isTomorrow() ? "Tomorrow's" : $nextDay->format('D d M') }} list</span><i class="bi bi-arrow-right-short ms-auto"></i></a>@endif
            </div>
            <div class="col text-sm text-secondary">
                <b class="text-body">{{ $date->format('l, d M Y') }}</b>
                @if ($start['label'])<span class="d-block text-xs"><i class="bi bi-geo me-1"></i>Distances from {{ $start['label'] }}</span>@endif
            </div>
        </form>
    </div>

    @if ($list['state'] === 'off')
        <div class="today-off"><i class="bi bi-calendar-heart"></i><div><b>{{ $list['reason'] }}</b><span>No schools are listed on this day.</span></div></div>
    @elseif ($list['state'] === 'disabled' && $rows->isEmpty() && $canAssign)
        {{-- round 58 (test report L1): officers who assign (District / Block) have no list of their own --}}
        <x-empty-state icon="bi-person-plus" title="You have no Today's Schools list of your own" text="Put schools on your officers' lists with Assign schools.">
            <a href="{{ route('today.assign') }}" class="btn btn-primary mt-2"><i class="bi bi-person-plus"></i>Assign schools</a>
        </x-empty-state>
    @elseif ($list['state'] === 'disabled' && $rows->isEmpty())
        <x-empty-state icon="bi-signpost-2" title="Today's schools is not switched on for you" text="The administrator decides which officers get a daily list of schools. Use Find School to start any inspection." />
    @elseif ($list['state'] === 'future')
        <x-empty-state icon="bi-calendar-event" title="No list for this day yet" text="The list of a later working day is made the evening before (you get an alert), or when you open it that morning." />
    @elseif ($rows->isEmpty() && ! empty($noActiveSchools))
        <x-empty-state icon="bi-exclamation-circle" title="No active school in your area" text="Every school of your cluster is Inactive or Closed, so no list can be made. Ask your administrator to check your posting." />
    @elseif ($rows->isEmpty())
        <x-empty-state icon="bi-check2-all" :title="$isToday ? 'No schools for today' : 'No schools were listed on this day'" text="Every eligible school in your area was visited recently, or is on another officer's list. Use Find School to start any inspection." />
    @endif

    @if (! empty($list['refreshed']))
        <div class="alert alert-info py-2 text-sm"><i class="bi bi-info-circle me-1"></i>List updated after a change in the Today's Schools settings.</div>
    @endif

    @if ($ahead && $rows->isNotEmpty())
        <div class="alert alert-info py-2 text-sm"><i class="bi bi-calendar-check me-1"></i>This list was made ahead for {{ $date->format('l, d M') }}. It may still change that morning: schools you visit before then come off it, and schools left pending or skipped are added at the top.</div>
    @endif
    @if ($locked)
        {{-- V15 items 10–11; 30-11-2026: the note is for the State Administrator only (officers no longer see it) --}}
        @if (auth()->user()->isStateAdmin())
            <div class="alert alert-warning py-2 text-sm today-lock"><i class="bi bi-lock-fill"></i><span><b>List locked</b> since {{ \Carbon\Carbon::parse($marker->locked_at)->format('h:i A') }}, when an inspection was started. It no longer changes by itself, and only the State Administrator can allow changes.</span></div>
        @endif
    @elseif ($marker && $marker->unlocked_at)
        <div class="alert alert-light border py-2 text-sm today-lock"><i class="bi bi-unlock"></i><span>Changes allowed by the State Administrator at {{ \Carbon\Carbon::parse($marker->unlocked_at)->format('h:i A') }}: {{ $marker->unlock_reason }}</span></div>
    @endif

    {{-- 10-12-2026 (user request "CRCC: if every school is inspected, then repeat the school display"): the done schools stay
         listed and the next ones are added (DailySchoolListService::topUp(), reason repeat) --}}
    @if ($isToday && $rows->contains('reason', 'repeat'))
        <div class="today-alldone mb-3"><i class="bi bi-trophy"></i><span><b>All of today's schools are inspected.</b> Well done. The next schools were added below.</span></div>
    @elseif ($isToday && $rows->isNotEmpty() && ! $rows->contains('status', 'pending') && $rows->contains('status', 'visited'))
        <div class="today-alldone mb-3"><i class="bi bi-trophy"></i><span><b>All of today's schools are inspected.</b> Well done.</span></div>
    @endif
    @if ($rows->isNotEmpty())
        <div class="dash-panel">
            <div class="dash-panel-head">
                {{-- 04-12-2026 (user request): the date of the list is always shown --}}
                <h3><i class="bi bi-signpost-2"></i>Schools for {{ $date->format('D, d M Y') }}@if ($isToday) (today)@endif · {{ $done }} of {{ $countable }} visited</h3>
                <span class="text-xs text-secondary">Daily limit {{ $setting->daily_limit }}@if ($rows->contains('source', 'manual')) + assigned @endif @if ($rows->contains('source', 'carried')) + pending from earlier @endif</span>
            </div>
            @foreach ($rows as $r)
                @php $s = $r->school; $km = $distance($s); $draft = $r->status === 'pending' ? $drafts->get($r->school_id) : null; @endphp
                <div class="today-row is-{{ $r->status }} {{ $draft ? 'is-draft' : '' }}">
                    <span class="plan-no {{ $r->status === 'visited' ? 'is-done' : (in_array($r->status, ['skipped', 'carried'], true) ? 'is-skipped' : '') }}">{{ $loop->iteration }}</span>
                    <div class="flex-grow-1 min-w-0">
                        <a href="{{ route('schools.show', $s) }}" class="fw-semibold text-body d-block text-truncate">{{ $s->name }}</a>
                        <div class="text-xs text-secondary">UDISE {{ $s->udise_code }}@if ($s->cluster) · {{ $s->cluster->label }}@endif @if ($km !== null) · {{ number_format($km, 1) }} km {{ ($start['source'] ?? null) === 'cluster' ? 'away' : 'from '.$start['short'] }} @elseif ($s->latitude === null) · no GPS @endif</div>
                        <div class="d-flex flex-wrap gap-1 mt-1 align-items-center">
                            @if ($r->isCarried() && $r->status === 'pending')<span class="today-priority" title="Carried from an earlier day: visit it first">Priority</span>@endif
                            <span class="today-reason is-{{ $r->reason }}">{{ $r->reasonLabel() }}</span>
                            {{-- 04-12-2026: the day the school was first put on a list (carried rows keep their first day) --}}
                            <span class="text-xs text-secondary" data-listed-since>On the list since {{ \Carbon\Carbon::parse($r->carried_from ?? $r->list_date)->format('d M Y') }}</span>
                            @if ($r->assigner)<span class="text-xs text-secondary">by {{ $r->assigner->name }}</span>@endif
                            @if ($draft)
                                {{-- 25-11-2026: started but not submitted: stays on the list until it is submitted --}}
                                <span class="badge-soft badge-soft-warning"><i class="bi bi-pencil-square me-1"></i>Draft in progress · {{ (int) $draft->completion_pct }}%</span>
                                <span class="text-xs text-secondary">last saved {{ $draft->updated_at->format('d M, h:i A') }}</span>
                            @elseif ($r->status === 'visited')
                                <span class="badge-soft badge-soft-success">Visited</span>
                                @if ($r->inspection)<a href="{{ route('inspections.show', $r->inspection) }}" class="text-xs">{{ $r->inspection->inspection_no }}</a>@endif
                            @elseif ($r->status === 'skipped')
                                <span class="badge-soft badge-soft-secondary" title="{{ $r->skip_reason }}">Not visited · {{ \Illuminate\Support\Str::limit($r->skip_reason, 40) }}</span>
                                @if ($r->carried_to)<span class="text-xs text-secondary">moved to {{ \Carbon\Carbon::parse($r->carried_to)->format('d M') }}</span>@endif
                            @elseif ($r->status === 'carried')
                                <span class="badge-soft badge-soft-warning">Moved to the next working day</span>
                            @endif
                        </div>
                    </div>
                    @if ($r->status === 'pending' && ! $ahead)
                        <div class="today-actions">
                            @if ($s->latitude !== null && $s->longitude !== null)
                                <a href="https://www.google.com/maps/dir/?api=1&destination={{ $s->latitude }},{{ $s->longitude }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-light" data-no-loader><i class="bi bi-sign-turn-right"></i>Route</a>
                            @endif
                            @if ($draft)
                                <a href="{{ route('inspections.step', [$draft, 1]) }}" class="btn btn-sm btn-warning"><i class="bi bi-pencil-square"></i>Continue</a>
                            @elseif ($isToday)
                                <form method="POST" action="{{ route('inspections.start', $s) }}" data-geo-start>@csrf
                                    <input type="hidden" name="lat"><input type="hidden" name="lng"><input type="hidden" name="accuracy">
                                    <button class="btn btn-sm btn-primary"><i class="bi bi-play-fill"></i>Start</button></form>
                                {{-- 04-12-2026 (user request): the paper form before starting --}}
                                <a href="{{ route('schools.blank-form', $s) }}" class="btn btn-sm btn-light" download data-no-loader title="No internet? Paper form (PDF)" aria-label="Download the paper form (PDF)"><i class="bi bi-file-earmark-pdf"></i></a>
                            @endif
                            @if (! $draft && $canSkip)<button type="button" class="btn btn-sm btn-light" data-bs-toggle="collapse" data-bs-target="#skip{{ $r->id }}" aria-label="Not visited">Skip</button>@endif
                        </div>
                    @endif
                </div>
                @if ($r->status === 'pending' && ! $draft && $canSkip)
                    {{-- round 58 (test report M4): at least 3 characters in the browser too; a refused reason keeps this box open with its message --}}
                    @php $skipErr = (string) old('row') === (string) $r->id && $errors->has('reason'); @endphp
                    <form method="POST" action="{{ route('today.skip', $r) }}" class="collapse today-skip {{ $skipErr ? 'show' : '' }}" id="skip{{ $r->id }}">@csrf
                        <input type="hidden" name="row" value="{{ $r->id }}">
                        <div class="input-group input-group-sm"><input name="reason" class="form-control {{ $skipErr ? 'is-invalid' : '' }}" minlength="3" maxlength="200" placeholder="Why can the school not be visited?" required
                                aria-label="Why can the school not be visited?" value="{{ $skipErr ? old('reason') : '' }}" @if ($skipErr) aria-invalid="true" aria-describedby="skip-err{{ $r->id }}" autofocus @endif>
                            <button class="btn btn-outline-secondary">Save</button></div>
                        @if ($skipErr)<div class="field-error" id="skip-err{{ $r->id }}"><i class="bi bi-exclamation-circle"></i>{{ $errors->first('reason') }}</div>@endif
                    </form>
                @endif
            @endforeach
        </div>
        @if ($setting->carry_forward)<p class="text-xs text-secondary mt-2"><i class="bi bi-info-circle me-1"></i>Schools not visited or skipped move to the top of your next working day's list (Priority). A started inspection stays on the list as a draft until it is submitted, which marks the school as visited.</p>@endif
    @endif
</x-layouts.app>
