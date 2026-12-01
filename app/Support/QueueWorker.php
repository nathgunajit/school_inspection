<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Is a queue worker running, and long work inside a web request. Moved here from the removed background-download
 * mechanism (QueuedExports, 01-12-2026); still used by Today's Schools, the ahead-list recheck, the alerts fallback,
 * large downloads (AllowLongDownloads) and cache:status.
 */
final class QueueWorker
{
    public const HEARTBEAT = 'si:queue-heartbeat';

    /** Called by the queue worker on every loop (AppServiceProvider): "a worker is running". At most one write per 20 s. */
    public static function beat(): void
    {
        $last = (int) Cache::get(self::HEARTBEAT, 0);
        if (time() - $last >= 20) {
            Cache::put(self::HEARTBEAT, time(), 120);
        }
    }

    /** On the sync queue a job runs at once, so yes. Otherwise a worker must have beaten in the last 90 s. */
    public static function workerAlive(): bool
    {
        if (config('queue.default') === 'sync') {
            return true;
        }

        return time() - (int) Cache::get(self::HEARTBEAT, 0) < 90;
    }

    /** A large file or long task made inside a web request: no time limit, the import memory limit. */
    public static function allowLongRequest(): void
    {
        @set_time_limit(0);
        ignore_user_abort(true);
        if ($mem = config('inspection.import_memory')) {
            @ini_set('memory_limit', (string) $mem);
        }
    }
}
