<?php

namespace App\Http\Middleware;

use App\Models\SessionSetting;
use App\Models\UserPosition;
use App\Services\AuditLogger;
use App\Services\LoginMonitorService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * 10-12-2026 (user request "no activity: auto logout and the database updated, all users"): a signed-in user whose last
 * real activity is older than SessionSetting::idleMinutes() is signed out on their next request of any kind: the
 * sign-in record is closed (user_login_logs.logout_at, logout_reason "idle"), the shared position is deleted, the
 * session ends and it is audited (logout_idle). Background calls (polls, position sharing: header X-Background or
 * BACKGROUND routes) never count as activity, so an open tab no longer keeps a user "online" for ever.
 */
class IdleLogout
{
    public const KEY = 'last_active_at';

    /** Calls made by the page itself, not by the user. */
    public const BACKGROUND = ['me.position', 'vsk-calls.live', 'alerts.count', 'inspections.progress'];

    public function __construct(private LoginMonitorService $monitor) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $minutes = $user ? SessionSetting::idleMinutes() : null;
        if (! $user || ! $minutes || ! $request->hasSession()) {
            return $next($request);
        }
        $session = $request->session();
        $last = (int) $session->get(self::KEY, 0);
        if ($last && now()->timestamp - $last > $minutes * 60 && ! $request->routeIs('logout')) {
            return $this->signOut($request, $user, $minutes);
        }
        if (! $last || ! self::isBackground($request)) {
            $session->put(self::KEY, now()->timestamp);
        }

        return $next($request);
    }

    public static function isBackground(Request $request): bool
    {
        return $request->header('X-Background') === '1' || $request->routeIs(...self::BACKGROUND);
    }

    private function signOut(Request $request, $user, int $minutes): Response
    {
        AuditLogger::log('logout_idle', $user, ['minutes' => $minutes], $user);
        $this->monitor->logout($request, 'idle');
        UserPosition::query()->where('user_id', $user->id)->delete();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $msg = 'You were signed out after '.$minutes.' minutes without activity. Please sign in again.';
        if ($request->expectsJson() || Str::startsWith((string) $request->header('Accept'), 'application/json')) {
            return response()->json(['message' => $msg, 'signed_out' => true], 401);
        }

        // 11-12-2026 (round 18): a clean /login with the message flashed once (a refresh no longer shows it)
        return redirect()->route('login')->with('warning', $msg);
    }
}
