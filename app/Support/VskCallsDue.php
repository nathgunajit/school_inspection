<?php

namespace App\Support;

use App\Models\User;
use App\Models\VskCall;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * 09-12-2026: the signed-in VSK user's / CRCC's open video calls of today (from OVERDUE_MINUTES ago), for the sidebar
 * badge, the "call open now" banner and the vsk-calls.live poll (every 20 s).
 *
 * Load (09-12-2026): the calls are cached per user for CACHE_SECONDS under a version that every VskCall save / delete
 * bumps, so pages and polls make no query until a call changes. Live / overdue state is worked out on each read from
 * the cached calls, so it follows the clock.
 */
class VskCallsDue
{
    public const VERSION_KEY = 'vsk-calls.version';

    public const CACHE_SECONDS = 120;

    /** @return array{today: int, live: ?VskCall, incoming: ?VskCall, calls: Collection} */
    public static function for(User $user): array
    {
        return RequestMemo::remember('vsk-calls-due.'.$user->id, function () use ($user) {
            $version = (int) Cache::get(self::VERSION_KEY, 0);
            // a few minutes extra, so a call that leaves the window while cached is dropped by the filter below
            // 10-12-2026: key "s2" (the call's own school is loaded too: a call without an inspection)
            $cached = Cache::remember('vsk-calls-due.'.$user->id.'.s2.v'.$version, self::CACHE_SECONDS, fn () => VskCall::query()
                ->where('status', VskCall::SCHEDULED)
                ->where(fn ($q) => $q->where('vsk_user_id', $user->id)->orWhere('crcc_user_id', $user->id))
                ->whereBetween('scheduled_at', [now()->subMinutes(VskCall::OVERDUE_MINUTES + 5), now()->endOfDay()])
                ->with(['vsk:id,name,level,mobile', 'crcc:id,name,level,mobile', // 09-12-2026: the school on the Desk's call rows
                    'inspection:id,school_id,inspection_date', 'inspection.school:id,name,udise_code', 'school:id,name,udise_code'])->orderBy('scheduled_at')->get()->all());

            $from = now()->subMinutes(VskCall::OVERDUE_MINUTES);
            $calls = collect($cached)->filter(fn (VskCall $c) => $c->scheduled_at->gte($from) && $c->scheduled_at->isToday())
                // calls open now first, then by time (the Desk's "Today's calls" and the live list)
                ->sortBy(fn (VskCall $c) => [$c->isLive() ? 0 : 1, $c->scheduled_at->timestamp])->values();
            $live = $calls->filter(fn (VskCall $c) => $c->isLive());

            return ['today' => $calls->count(), 'live' => $live->first(),
                // the pop-up: a call open now that the other person booked (even when one of mine is open too)
                'incoming' => $live->first(fn (VskCall $c) => $c->created_by !== $user->id), 'calls' => $calls];
        });
    }

    /** Every user's cached calls become stale (a call was booked, changed or removed). */
    public static function bump(): void
    {
        Cache::add(self::VERSION_KEY, 0, now()->addDays(30));
        Cache::increment(self::VERSION_KEY);
        RequestMemo::forget('vsk-calls-due.');
    }

    /** Changes whenever today's open calls change (booked, cancelled, completed, or one opens): the lists refresh. */
    public static function stamp(array $due): string
    {
        return substr(md5($due['calls']->map(fn (VskCall $c) => $c->id.':'.$c->status.':'.($c->isLive() ? 'l' : '-'))->implode('|')), 0, 12);
    }
}
