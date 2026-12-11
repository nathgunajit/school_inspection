<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * 09-12-2026 (user request "the signed-in users first" on the VSK Desk and Video Calls): who is online now. A user is
 * online while a sign-in of theirs is not logged out and was seen in the last ONLINE_MINUTES (LoginMonitorService
 * stamps user_login_logs.last_seen_at at most once a minute). One query per list, memoized for the request.
 */
final class UserPresence
{
    public const ONLINE_MINUTES = 5;

    /**
     * @param  iterable<int>  $userIds
     * @return array<int, true> the online ids, as keys
     */
    public static function onlineIds(iterable $userIds): array
    {
        $ids = array_values(array_unique(array_map('intval', is_array($userIds) ? $userIds : iterator_to_array($userIds))));
        if (! $ids) {
            return [];
        }
        sort($ids);

        return RequestMemo::remember('presence.'.md5(implode(',', $ids)), fn () => array_fill_keys(DB::table('user_login_logs')
            ->whereIn('user_id', $ids)->whereNull('logout_at')
            ->where('last_seen_at', '>=', now()->subMinutes(self::ONLINE_MINUTES))
            ->distinct()->pluck('user_id')->map(fn ($id) => (int) $id)->all(), true));
    }

    public static function isOnline(int $userId): bool
    {
        return isset(self::onlineIds([$userId])[$userId]);
    }
}
