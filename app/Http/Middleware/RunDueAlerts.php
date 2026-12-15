<?php

namespace App\Http\Middleware;

use App\Support\QueueWorker;
use App\Support\SchedulerHeartbeat;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Modification V16 (27-11-2026): Today's Schools alerts without the scheduler. When no `schedule:run` has been seen
 * (SchedulerHeartbeat), a signed-in page view runs `today:notify` after the response is sent, at most once every
 * 5 minutes for the whole site. The command sends each alert once (day flags, notified_at / reminded_at), so a
 * scheduler started later never double-sends. Off with TODAY_ALERT_FALLBACK=false (phpunit.xml).
 * 15-12-2026 (round 37, user request "Today School List Auto generate Daily as per schedule"): it also runs
 * `today:prepare` (today's lists of every officer), at most once every 30 minutes between 06:00 and 18:00, as the
 * scheduler would.
 */
class RunDueAlerts
{
    public const LOCK = 'today-notify:fallback';

    public const PREPARE_LOCK = 'today-prepare:fallback';

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('inspection.daily_list.alert_fallback') || ! $request->user() || SchedulerHeartbeat::alive()) {
            return;
        }
        $notify = Cache::add(self::LOCK, 1, 300);
        $time = now()->format('H:i');
        $prepare = $time >= '06:00' && $time <= '18:00' && Cache::add(self::PREPARE_LOCK, 1, 1800);
        if (! $notify && ! $prepare) {
            return;
        }
        QueueWorker::allowLongRequest();
        foreach (array_keys(array_filter(['today:notify' => $notify, 'today:prepare' => $prepare])) as $command) {
            try {
                Artisan::call($command);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
