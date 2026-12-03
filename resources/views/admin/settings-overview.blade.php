{{-- 03-12-2026: Admin Settings → Settings Overview (State Admin): every settings page in one place, in plain words,
     with its key current values. $cards from Admin\SettingsOverviewController. --}}
<x-layouts.app title="Settings Overview">
    <p class="text-secondary mb-4">Every setting of the application, in one place. Each card says what it controls and what is set now; <b>Open</b> takes you to the page to change it.</p>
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
