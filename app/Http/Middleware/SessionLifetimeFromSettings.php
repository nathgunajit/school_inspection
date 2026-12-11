<?php

namespace App\Http\Middleware;

use App\Models\SessionSetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 10-12-2026: runs before the session starts. With the idle sign-out on, the server session lives a little longer than
 * the idle limit (IdleLogout signs the user out first and records it); the page's warning timer gets the same minutes.
 */
class SessionLifetimeFromSettings
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            if ($m = SessionSetting::idleMinutes()) {
                config(['session.lifetime' => max((int) config('session.lifetime'), $m + 5), 'session.idle_minutes' => $m]);
            }
        } catch (\Throwable) {
            // before the migration ran: keep the configured lifetime
        }

        return $next($request);
    }
}
