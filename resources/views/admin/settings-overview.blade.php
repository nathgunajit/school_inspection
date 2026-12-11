{{-- 03-12-2026: Admin Settings → Settings Overview (State Admin): every settings page in one place, with its key
     current values. $cards from Admin\SettingsOverviewController. 10-12-2026: switches and states as clear pills
     (<x-setting-switch>, <x-state-pill>), one short line per card. --}}
<x-layouts.app title="Settings Overview">
    <p class="text-secondary mb-4">Every setting in one place. <b>Open</b> a card to change it.</p>
    {{-- 08-12-2026: Inspection Schedules module switch (disabled by default; hidden from every user while disabled) --}}
    <section class="card mb-4 today-module {{ $schedulesOn ? 'is-on' : 'is-off' }}" id="schedules-module">
        <form method="POST" action="{{ route('admin.settings.schedules') }}" class="card-body d-flex flex-wrap align-items-center gap-3">
            @csrf @method('PUT')
            <span class="today-module-ico"><i class="bi bi-calendar-week"></i></span>
            <x-setting-switch class="flex-grow-1 border-0 p-0" name="schedules_enabled" id="schedules_enabled" kind="enable" :checked="$schedulesOn"
                              label="Inspection Schedules module" hint="Hidden from every user while disabled; plans are kept." />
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
                                    <div><dt>{{ $k }}</dt><dd>@if (is_array($v) && ($v['pill'] ?? false))<x-state-pill :on="$v['on']" :kind="$v['kind']" :extra="$v['extra']" />@else{{ $v }}@endif</dd></div>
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
