{{-- 03-12-2026: Admin Settings → Settings Overview (State Admin): every settings page in one place, in plain words,
     with its key current values. $cards from Admin\SettingsOverviewController. --}}
<x-layouts.app title="Settings Overview">
    <p class="text-secondary mb-4">Every setting of the application, in one place. Each card says what it controls and what is set now; <b>Open</b> takes you to the page to change it.</p>
    {{-- 08-12-2026: Inspection Schedules module switch (off by default; hidden from every user while off) --}}
    <section class="card mb-4 today-module {{ $schedulesOn ? 'is-on' : 'is-off' }}" id="schedules-module">
        <form method="POST" action="{{ route('admin.settings.schedules') }}" class="card-body d-flex flex-wrap align-items-center gap-3">
            @csrf @method('PUT')
            <span class="today-module-ico"><i class="bi bi-calendar-week"></i></span>
            <div class="flex-grow-1 min-w-0">
                <div class="fw-bold">Inspection Schedules module</div>
                <div class="text-sm text-secondary">Off hides it from every user: no menu item, no "Plan inspections" link or today's plan on the dashboard, and the plan pages cannot be opened. Plans already made are kept and come back when it is turned on.</div>
            </div>
            <div class="form-check form-switch m-0">
                <input type="hidden" name="schedules_enabled" value="0">
                <input class="form-check-input" type="checkbox" role="switch" name="schedules_enabled" value="1" id="schedules_enabled" @checked($schedulesOn)>
                <label class="form-check-label fw-semibold" for="schedules_enabled">{{ $schedulesOn ? 'On' : 'Off' }}</label>
            </div>
            <button class="btn btn-primary">Save</button>
        </form>
    </section>
    <div class="row g-3">
        @foreach ($cards as $c)
            <div class="col-md-6 col-xl-4">
                <section class="card h-100 settings-card">
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <span class="settings-card-icon"><i class="bi {{ $c['icon'] }}"></i></span>
                            <h2 class="h6 fw-bold mb-0">{{ $c['title'] }}</h2>
                        </div>
                        <p class="text-sm text-secondary mb-3">{{ $c['text'] }}</p>
                        @if ($c['values'])
                            <dl class="settings-card-values mb-3">
                                @foreach ($c['values'] as $k => $v)
                                    <div><dt>{{ $k }}</dt><dd>{{ $v }}</dd></div>
                                @endforeach
                            </dl>
                        @endif
                        <a href="{{ route($c['route']) }}" class="btn btn-soft-primary mt-auto align-self-start"><i class="bi bi-box-arrow-up-right"></i>Open</a>
                    </div>
                </section>
            </div>
        @endforeach
    </div>
</x-layouts.app>
