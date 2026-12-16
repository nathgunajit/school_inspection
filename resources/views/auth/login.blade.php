<x-layouts.portal title="Sign in" class="login-main">
    {{-- 15-12-2026 (round 51, user request "login page more attractive"): richer hero with feature chips and a
         "How it works" panel, accented sign-in card, numbered registration steps, demo groups in the level colours --}}
    <x-slot:hero>
        <div class="row align-items-center g-4 login-hero">
            <div class="col-lg-7">
                <span class="reg-badge"><i class="bi bi-shield-check"></i>Inspecting Officer Login</span>
                <h1 class="reg-hero-title">Welcome to {{ config('app.name') }}</h1>
                <p class="reg-hero-sub mb-3">Sign in to inspect schools, record findings with geo-stamped photographs and submit reports for your jurisdiction.</p>
                <div class="login-chips">
                    <span><i class="bi bi-geo-alt-fill"></i>Geo-stamped photos</span>
                    <span><i class="bi bi-star-fill"></i>Automatic rating</span>
                    <span><i class="bi bi-camera-video-fill"></i>VSK video calls</span>
                    <span><i class="bi bi-shield-lock-fill"></i>Secure &amp; audited</span>
                </div>
            </div>
            <div class="col-lg-5 d-none d-lg-block">
                <div class="login-flow">
                    <div class="login-flow-title">How it works</div>
                    <ol>
                        <li><span class="login-flow-ic"><i class="bi bi-search"></i></span><div><b>Find the school</b><small>Search by UDISE code or school name</small></div></li>
                        <li><span class="login-flow-ic"><i class="bi bi-ui-checks-grid"></i></span><div><b>Fill the inspection form</b><small>Step by step, saved as you go</small></div></li>
                        <li><span class="login-flow-ic"><i class="bi bi-camera"></i></span><div><b>Add photos &amp; submit</b><small>The report is locked once submitted</small></div></li>
                    </ol>
                </div>
            </div>
        </div>
    </x-slot:hero>

    @isset($signedIn)
        {{-- 25-11-2026, one user per browser: someone is already signed in on this browser --}}
        <div class="reg-card login-card login-signed-in mx-auto" data-si-signed-in>
            <div class="reg-block-head mb-3">
                <span class="reg-icon tone-warning"><i class="bi bi-person-lock"></i></span>
                <div><h2>Already signed in</h2><p>Only one user can be signed in at a time in one browser.</p></div>
            </div>
            <div class="lsi-user">
                <x-user-avatar :user="$signedIn" size="lg" />
                <div class="min-w-0">
                    <div class="lsi-name text-truncate">{{ $signedIn->name }}</div>
                    <div class="lsi-role text-truncate">{{ $signedIn->designation_label ?? "Officer" }} · {{ $signedIn->level->label() }}</div>
                    <div class="lsi-note"><i class="bi bi-info-circle"></i>is already signed in on this browser.</div>
                </div>
            </div>
            <div class="d-grid gap-2 mt-3">
                <a href="{{ route("dashboard") }}" class="btn btn-primary"><i class="bi bi-arrow-right-circle"></i><span class="text-truncate">Continue as {{ $signedIn->isStateAdmin() ? "State Administrator" : $signedIn->name }}</span></a>{{-- round 58 (test report L11): was the first word ("State") --}}
                <form method="POST" action="{{ route("login.switch") }}" data-si-signout>@csrf
                    <button class="btn btn-soft-danger w-100" type="submit" data-loading-text="Signing out…"><i class="bi bi-box-arrow-right"></i>Sign out and sign in as another user</button>
                </form>
            </div>
        </div>
    @else
    <div class="login-grid">
        {{-- Sign-in card --}}
        <div class="reg-card login-card login-card-main">
            <div class="login-card-head">
                <span class="login-card-icon"><i class="bi bi-person-badge-fill"></i></span>
                <div>
                    <h2>Sign in</h2>
                    <p>Use the mobile number you registered with.</p>
                </div>
            </div>

            <form method="POST" action="{{ route('login') }}" novalidate class="reg-block-body">
                @csrf
                <div class="mb-3">
                    <label class="form-label" for="mobile">Mobile number <span class="req">*</span></label>
                    <div class="input-group login-field">
                        <span class="input-group-text"><i class="bi bi-phone"></i>+91</span>
                        <input type="tel" inputmode="numeric" maxlength="10" pattern="[6-9][0-9]{9}" data-mobile id="mobile" name="mobile" value="{{ old('mobile') }}"
                               class="form-control @error('mobile') is-invalid @enderror" placeholder="10-digit mobile number" autocomplete="username" required autofocus>
                        @error('mobile')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-baseline">
                        <label class="form-label" for="password">Password <span class="req">*</span></label>
                        <a href="{{ route('password.request') }}" class="text-xs login-forgot">Forgot password?</a>
                    </div>
                    <div class="input-group login-field">
                        <span class="input-group-text"><i class="bi bi-lock"></i></span>
                        <input type="password" id="password" name="password" class="form-control @error('password') is-invalid @enderror" placeholder="Your password" autocomplete="current-password" required>
                        @include('partials.pw-toggle')
                        @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                @if ($mathCaptcha)
                    @include('partials.math-captcha')
                @endif
                @if ($needsCaptcha && config('inspection.captcha_enabled'))
                    @include('partials.captcha')
                @endif

                <button class="btn btn-primary btn-login w-100" type="submit" data-loading-text="Signing in…"><i class="bi bi-box-arrow-in-right"></i>Sign in</button>
            </form>
            <div class="login-secure"><i class="bi bi-shield-lock-fill"></i>Your password is encrypted before it leaves this device.</div>
        </div>

        {{-- New officer card --}}
        <div class="reg-card login-side">
            <div class="reg-block-head mb-3">
                <span class="reg-icon tone-success"><i class="bi bi-person-plus"></i></span>
                <div><h2>New officer?</h2><p>State, District, Block and Cluster level officers can register online.</p></div>
            </div>
            <ol class="login-points">
                <li>Use your own active mobile number: it becomes your sign-in ID</li>
                <li>Keep a recent passport-size photo ready (JPG / PNG, max {{ \App\Support\FileSize::human(config('inspection.employee_photo.max_kb')) }})</li>
                <li>Enter your date of birth correctly: it is needed to reset a forgotten password</li>
                <li>Choose your level and area (District / Block / Cluster) as per your current posting</li>
                <li>Your request is approved by a higher officer</li>
                <li>You can sign in once approved</li>
            </ol>
            <a href="{{ route('register') }}" class="btn btn-register w-100"><i class="bi bi-person-plus"></i>Register as officer</a>
            <div class="login-help"><i class="bi bi-headset"></i>Need help? Contact your Block or District office, or the State Administrator.</div>
        </div>
    </div>

    @endisset

    {{-- Demo accounts (non-production only, see LoginController::demoUsers) --}}
    @if ($demoUsers->isNotEmpty())
        @php
            // round 51: each group takes its user-type colour ($level-tones in app.scss, matched by data-tone)
            $demoTone = fn (string $group) => match (true) {
                str_starts_with($group, 'State Admin') => 'admin',
                str_starts_with($group, 'VSK') => 'vsk',
                str_starts_with($group, 'District') => 'district',
                str_starts_with($group, 'Block') => 'block',
                str_starts_with($group, 'Cluster') => 'cluster',
                default => 'state',
            };
            $initials = fn (string $name) => \Illuminate\Support\Str::of($name)->explode(' ')->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
        @endphp
        <section class="reg-card demo-panel mt-3" aria-labelledby="demo-title">
            <div class="demo-head">
                <div class="reg-block-head">
                    <span class="reg-icon tone-warning"><i class="bi bi-people"></i></span>
                    <div><h2 id="demo-title">Demo accounts</h2><p>Testing only. Tap an officer to fill the sign-in form.</p></div>
                </div>
                <span class="demo-pass"><i class="bi bi-key"></i>Password for officers: <code>Demo@1234</code></span>
            </div>
            <div class="demo-groups">
                @foreach ($demoUsers as $level => $users)
                    <div class="demo-group" data-tone="{{ $demoTone($level) }}">
                        <div class="demo-level">{{ $level }}</div>
                        @foreach ($users as $d)
                            <button type="button" class="demo-user" data-demo-mobile="{{ $d->mobile }}" @if ($d->admin ?? false) data-demo-admin @endif title="Use {{ $d->name }}">
                                <span class="demo-av" aria-hidden="true">{{ $initials($d->name) }}</span>
                                <span class="min-w-0 flex-grow-1">
                                    <span class="n">{{ $d->name }}</span>
                                    <span class="r">{{ $d->designation_label }}@if ($d->admin ?? false) · use the admin password @endif</span>
                                </span>
                                <span class="m">{{ $d->mobile }}</span>
                            </button>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </section>

        @push('scripts')
            <script>
                document.querySelectorAll('[data-demo-mobile]').forEach((b) => b.addEventListener('click', () => {
                    document.getElementById('mobile').value = b.dataset.demoMobile;
                    // round 45: the State Admin card fills the mobile only; the admin password is typed by hand
                    const admin = b.hasAttribute('data-demo-admin');
                    document.getElementById('password').value = admin ? '' : 'Demo@1234';
                    document.querySelectorAll('.demo-user.is-picked').forEach((x) => x.classList.remove('is-picked'));
                    b.classList.add('is-picked');
                    const form = document.getElementById('mobile').closest('form');
                    form.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    (admin ? document.getElementById('password') : (form.querySelector('.math-captcha-input, .captcha-input') || form.querySelector('button[type=submit]'))).focus({ preventScroll: true });
                }));
            </script>
        @endpush
    @endif
</x-layouts.portal>
