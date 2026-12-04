<?php

namespace App\Support;

use App\Models\MobileChangeRequest;
use App\Models\User;
use App\Services\JurisdictionService;
use Illuminate\Support\Facades\Cache;

/**
 * 04-12-2026 (user request "one notification icon for all users, everything in it"): pending mobile number change
 * requests the user may decide, for the notification bell and the sidebar. The State Admin decides all; a District
 * Programmer / Block MIS those of the officers they manage (the rule of MobileRequestController::index). Cached 60 s per
 * user under a version key that MobileChangeRequest bumps when one is saved or deleted.
 */
class MobileRequestCount
{
    private const VERSION_KEY = 'mobile-requests:version';

    public static function for(User $user): int
    {
        if (! $user->can('manage_users')) {
            return 0;
        }
        $version = (int) Cache::get(self::VERSION_KEY, 0);

        return (int) Cache::remember("mobile-requests:pending:{$version}:{$user->id}", 60, fn () => MobileChangeRequest::where('status', 'pending')
            ->when(! $user->isStateAdmin(), fn ($q) => $q->whereIn('user_id', app(JurisdictionService::class)->managedUsers($user)->select('users.id')))
            ->count());
    }

    public static function flush(): void
    {
        Cache::increment(self::VERSION_KEY);
    }
}
