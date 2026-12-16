<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'active' => \App\Http\Middleware\EnsureUserIsActive::class,
            'password.fresh' => \App\Http\Middleware\ForcePasswordChange::class,
            'throttle' => \App\Http\Middleware\ThrottlePerRoute::class, // 04-12-2026: throttle:N,M counts per route, not per user
        ]);
        // 26-11-2026: download buttons stay busy until the file arrives (cookie read by resources/js/download-busy.js)
        $middleware->web(prepend: [\App\Http\Middleware\MarkDownloadDone::class,
            \App\Http\Middleware\SessionLifetimeFromSettings::class]); // 10-12-2026: the session outlives the idle sign-out limit
        $middleware->encryptCookies(except: [\App\Http\Middleware\MarkDownloadDone::COOKIE]);
        // V6 Module 5: password fields arrive RSA-encrypted from the browser
        $middleware->web(append: [\App\Http\Middleware\DecryptPasswordFields::class,
            \App\Http\Middleware\IdleLogout::class, // 10-12-2026: sign-out after N minutes without activity (Session & Office Hours)
            \App\Http\Middleware\TouchLastSeen::class,
            \App\Http\Middleware\EnsurePageUser::class, \App\Http\Middleware\CompactHtml::class, // 25-11-2026: one user per browser; smaller HTML
            \App\Http\Middleware\AllowLongDownloads::class, // 01-12-2026: heavy downloads made in the request get no time limit
            \App\Http\Middleware\RunDueAlerts::class]); // V16: Today's Schools alerts from page views when the scheduler is not running
        // V12 item 8: named routes, so the redirects also work when the app runs in a sub-folder (e.g. XAMPP /SCHOOLINSPECTION/public)
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // V12 item 8: a form sent after the session expired (419) goes back to sign-in, not to an error page
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, \Illuminate\Http\Request $request) {
            if ($e->getStatusCode() !== 419 || $request->expectsJson()) {
                return null; // the wizard handles 419 itself
            }
            if ($request->routeIs('logout')) {
                return redirect()->route('login')->with('status', 'You have been signed out.');
            }
            if (! $request->user()) { // e.g. the sign-in or registration page was left open too long
                return redirect()->to(url()->previous(route('login')))->withInput($request->except(['password', 'password_confirmation', 'current_password', '_token']))
                    ->with('warning', 'The page had expired. Please enter your details again.');
            }

            return back()->withInput($request->except(['password', 'password_confirmation', 'current_password', '_token']))
                ->with('warning', 'The page had expired, so it was not saved. Please check and send it again.');
        });
        // 16-12-2026 (round 58, test report H1): a PDF made while PHP's GD extension is not loaded (DomPDF images) says so
        // instead of an error page; the error is still logged
        $exceptions->render(function (\Throwable $e, \Illuminate\Http\Request $request) {
            if ($request->expectsJson() || extension_loaded('gd') || ! preg_match('/\bGD\b.*(extension|not (be )?installed)|ext-gd/i', $e->getMessage())) {
                return null;
            }
            $back = url()->previous(route($request->user() ? 'dashboard' : 'login'));
            if ($back === $request->fullUrl() || $back === $request->url()) {
                return null; // the page itself needs GD (e.g. the CAPTCHA): no redirect loop
            }

            return redirect()->to($back)
                ->with('warning', 'The PDF cannot be made right now: the server is missing a PHP extension (GD). Please tell the administrator.');
        });
    })->create();
