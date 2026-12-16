<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserLevel;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\LoginMonitorService;
use App\Support\MathCaptcha;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Mobile + password login (PRD 6.3, Modification V3): CAPTCHA after 2 failures and the account is
 * locked for 20 minutes after 3 failures (values in config('inspection.login')).
 */
class LoginController extends Controller
{
    /** Demo accounts shown on the login page for each level. */
    public const DEMO_PER_LEVEL = 3;

    /** 10-12-2026 (user request): one VSK demo account on the login page; 14-12-2026 (round 31): one District Programmer and one Block MIS too. */
    public const DEMO_PER_ROLE = 1;

    /** 09-12-2026: the demo list is cached (forgotten whenever a user is saved or deleted). */
    public const DEMO_CACHE_KEY = 'login:demo-users:v3'; // v2 (round 31): role groups; v3 (round 45): + the State Admin card (DEMO_CACHE_KEY.':admin')

    public const DEMO_CACHE_SECONDS = 300;

    public function __construct(private LoginMonitorService $monitor) {}

    public function show(Request $request)
    {
        // 25-11-2026, one user per browser: someone is already signed in here, so say who instead of a login form
        if ($signedIn = $request->user()) {
            return view('auth.login', ['signedIn' => $signedIn, 'needsCaptcha' => false, 'mathCaptcha' => false, 'demoUsers' => collect()]);
        }
        // 11-12-2026 (round 18, user request "the session logout message once; after a refresh it is hidden"): ?expired=1
        // (app.js ping) flashes the warning and comes back to a clean /login, so a refresh shows nothing. A message already
        // flashed (IdleLogout, with its own minutes) is kept.
        if ($request->boolean('expired')) {
            if (! $request->session()->has('warning')) {
                $request->session()->flash('warning', 'You were signed out after '.config('session.lifetime').' minutes without activity. Please sign in again.');
            } else {
                $request->session()->reflash();
            }

            return redirect()->route('login', [], 303);
        }

        if (MathCaptcha::enabled()) {
            app(MathCaptcha::class)->refresh(); // a new sum on every visit
        }

        return view('auth.login', ['needsCaptcha' => $this->needsCaptcha($request), 'mathCaptcha' => MathCaptcha::enabled(), 'demoUsers' => $this->demoUsers()]);
    }

    /** The login sum as an image (?new=1 gives a new sum). Not cached. */
    public function mathCaptcha(Request $request, MathCaptcha $captcha)
    {
        abort_unless(MathCaptcha::enabled(), 404);
        if ($request->boolean('new')) {
            $captcha->refresh();
        }

        return response($captcha->svg(), 200, ['Content-Type' => 'image/svg+xml', 'Cache-Control' => 'no-store, max-age=0']);
    }

    /**
     * Active demo officers from DemoUserSeeder (mobile 90000000xx), for the login page helper.
     * Empty in production or when DEMO_LOGINS=false. At most DEMO_PER_LEVEL officers per level (08-12-2026).
     */
    private function demoUsers()
    {
        if (app()->isProduction() || ! config('inspection.demo_logins')) {
            return collect();
        }

        // 09-12-2026 (slow login): plain rows cached for DEMO_CACHE_SECONDS; any user save / delete forgets them (User::booted)
        $rows = \Illuminate\Support\Facades\Cache::remember(self::DEMO_CACHE_KEY, self::DEMO_CACHE_SECONDS, fn () => User::with('designation')
            ->where('mobile', 'like', '90000000%')
            ->where('status', UserStatus::Active)
            ->orderBy('mobile')
            ->get(['id', 'name', 'mobile', 'level', 'designation_id', 'designation_other'])
            // 14-12-2026 (round 31, user request): District Programmer and Block MIS have their own group, right after
            // District / Block (the mobile order puts 9000000015 / 9000000025 there)
            ->groupBy(fn ($u) => $u->isDistrictProgrammer() ? 'District Programmer' : ($u->isBlockMis() ? 'Block MIS' : $u->level->label()))
            ->map(fn ($users) => $users
                ->take($users->first()->level === UserLevel::Vsk || $users->first()->isUserManager() ? self::DEMO_PER_ROLE : self::DEMO_PER_LEVEL)
                // VSK users have no designation: show the type ("VSK") instead
                ->map(fn ($u) => ['name' => $u->name, 'mobile' => $u->mobile, 'designation_label' => $u->designation_label ?? $u->level->shortLabel()])->values()->all())
            ->all());
        // 15-12-2026 (round 45, user request "State Admin user also display on the login page"): one State Admin card,
        // first; it fills the mobile number only (the admin password is never printed or filled)
        $admin = \Illuminate\Support\Facades\Cache::remember(self::DEMO_CACHE_KEY.':admin', self::DEMO_CACHE_SECONDS, fn () => User::query()
            ->where('level', UserLevel::StateAdmin)->where('status', UserStatus::Active)->orderBy('id')->limit(1)->get(['id', 'name', 'mobile'])
            ->map(fn ($u) => ['name' => $u->name, 'mobile' => $u->mobile, 'designation_label' => 'State Administrator', 'admin' => true])->all());
        if ($admin) {
            $rows = ['State Admin' => $admin] + $rows;
        }

        return collect($rows)->map(fn ($users) => collect($users)->map(fn ($u) => (object) $u));
    }

    public function login(Request $request)
    {
        if ($current = $request->user()) { // 25-11-2026: a second user cannot sign in over the first one
            return redirect()->route('login')->with('warning', $current->name.' is already signed in on this browser. Sign them out first to sign in as another user.');
        }
        $cfg = config('inspection.login');
        $rules = [
            'mobile' => ['required', 'digits:10', 'regex:/^[6-9]\d{9}$/'],
            'password' => ['required', 'string'],
        ];
        if ($this->needsCaptcha($request) && config('inspection.captcha_enabled')) {
            $rules['captcha'] = ['required', 'captcha'];
        }
        if (MathCaptcha::enabled()) {
            $rules['math_answer'] = ['required', 'string', 'max:5'];
        }
        $data = $request->validate($rules, ['math_answer.required' => 'Please answer the sum.', 'captcha.captcha' => 'The CAPTCHA code is incorrect.', 'mobile.regex' => 'Mobile number must be 10 digits starting with 6, 7, 8 or 9.']);

        // Math CAPTCHA (checked before the password; a wrong answer is not a password failure)
        if (MathCaptcha::enabled() && ! app(MathCaptcha::class)->check($data['math_answer'])) {
            throw ValidationException::withMessages(['math_answer' => 'The answer to the sum is wrong. Please try the new sum.']);
        }

        $user = User::where('mobile', $data['mobile'])->first();

        // Expired temporary lock -> unlock
        if ($user && $user->status === UserStatus::Locked && $user->locked_until && $user->locked_until->isPast()) {
            $user->update(['status' => UserStatus::Active, 'failed_login_attempts' => 0, 'locked_until' => null]);
        }

        if ($user && $user->status === UserStatus::Locked) {
            $this->monitor->refused($request, $user, 'locked', 'Account locked');
            $mins = max(1, (int) ceil(now()->diffInSeconds($user->locked_until, false) / 60));
            throw ValidationException::withMessages(['mobile' => "Account locked after repeated failed attempts. Try again in {$mins} minute(s)."]);
        }

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            $this->registerFailure($request, $user, $cfg);
            // Same wording whether or not the mobile exists (no account enumeration)
            throw ValidationException::withMessages(['mobile' => 'The mobile number or password is incorrect. After '
                .$cfg['lock_after_failures'].' wrong attempts the account is locked for '.$cfg['lock_minutes'].' minutes.']);
        }

        $message = match ($user->status) {
            UserStatus::Pending => 'Your registration is pending approval. You will be able to sign in once it is approved.',
            UserStatus::Rejected => 'Your registration was rejected: '.($user->registrationRequests()->first()?->reason ?? 'no reason given').'. You may correct your details and register again.',
            UserStatus::Inactive => 'Your account has been deactivated. Contact your administrator.',
            default => null,
        };
        if ($message) {
            $this->monitor->refused($request, $user, 'denied', 'Account '.$user->status->value);
            throw ValidationException::withMessages(['mobile' => $message]);
        }

        // 27-11-2026: the first sign-in (or a temporary password) offers a password change, which may be skipped
        $promptPassword = $user->last_login_at === null || $user->must_change_password;
        $user->forceFill(['failed_login_attempts' => 0, 'locked_until' => null, 'last_login_at' => now()])->save();
        $request->session()->forget('login_failures');

        Auth::login($user);
        $request->session()->regenerate();
        if ($promptPassword) {
            $request->session()->put('pw_prompt', true);
        }
        if ($user->can('conduct_inspections')) {
            $request->session()->put('ask_location', true); // 04-12-2026: ask for the location once after sign-in (partials/location-prompt)
        }
        AuditLogger::log('login', $user, [], $user);
        $this->monitor->success($request, $user);

        // 10-12-2026 (user request "at login allow the location, then open the application"): a CRCC in office hours
        if (\App\Http\Controllers\LocationPromptController::wanted($user)) {
            $request->session()->forget('ask_location');
            $request->session()->put(\App\Http\Controllers\LocationPromptController::SESSION_KEY, $this->safeIntended($request));

            return redirect()->route('location.prompt');
        }

        return redirect()->to($this->safeIntended($request));
    }

    /**
     * V12 item 8: after the session expired, the page to return to is kept only when it is a screen
     * (not a photo, PDF, download or data request that was loading in the background) and still exists.
     */
    private function safeIntended(Request $request): string
    {
        $home = route('dashboard');
        $url = $request->session()->pull('url.intended');
        if (! is_string($url) || parse_url($url, PHP_URL_HOST) !== $request->getHost()) {
            return $home;
        }
        try {
            $route = app('router')->getRoutes()->match(Request::create($url, 'GET'));
        } catch (\Throwable) {
            return $home; // no such page
        }
        $deny = ['evidence.*', 'session.*', 'map.schools', 'map.areas', 'subjects.suggest', 'schools.suggest', 'inspections.teacher-names', 'inspections.progress', 'alerts.count',
            'inspections.pdf', 'inspections.export', 'schools.blank-form', '*.export', '*.export-pdf', '*.template', '*.photo', 'register.*', 'login*', 'locations.*'];
        $name = (string) $route->getName();

        return $name === '' || Str::is($deny, $name) ? $home : $url;
    }

    /** 25-11-2026, one user per browser: "Sign out and sign in as another user" on the sign-in page. */
    public function switchUser(Request $request)
    {
        $user = $request->user();
        AuditLogger::log('browser_user_switched', $user, ['name' => $user->name], $user);
        $this->monitor->logout($request, 'switched');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', $user->name.' has been signed out. You can now sign in.');
    }

    public function logout(Request $request)
    {
        // 10-12-2026: the page signs out by itself after the idle minutes (app.js): recorded as "idle"
        $idle = $request->boolean('idle');
        if ($idle && $request->user()) {
            AuditLogger::log('logout_idle', $request->user(), ['minutes' => \App\Models\SessionSetting::idleMinutes(), 'by' => 'page'], $request->user());
        }
        $this->monitor->logout($request, $idle ? 'idle' : 'manual');
        if ($id = $request->user()?->id) {
            \App\Models\UserPosition::query()->where('user_id', $id)->delete(); // 10-12-2026: the shared position goes at sign-out
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'You have been signed out.');
    }

    private function needsCaptcha(Request $request): bool
    {
        return (int) $request->session()->get('login_failures', 0) >= config('inspection.login.captcha_after_failures');
    }

    private function registerFailure(Request $request, ?User $user, array $cfg): void
    {
        $request->session()->put('login_failures', (int) $request->session()->get('login_failures', 0) + 1);

        if ($user) {
            $attempts = $user->failed_login_attempts + 1;
            $update = ['failed_login_attempts' => $attempts];
            if ($attempts >= $cfg['lock_after_failures'] && $user->status === UserStatus::Active) {
                $update += ['status' => UserStatus::Locked, 'locked_until' => now()->addMinutes($cfg['lock_minutes'])];
            }
            $user->forceFill($update)->save();
        }
        $locked = isset($update['locked_until']);
        $this->monitor->refused($request, $user, $locked ? 'locked' : 'failed', $locked ? 'Locked after '.$cfg['lock_after_failures'].' failures' : ($user ? 'Wrong password' : 'Unknown mobile number'));

        AuditLogger::log('login_failed', $user, ['mobile' => $request->input('mobile')], $user);
    }
}
