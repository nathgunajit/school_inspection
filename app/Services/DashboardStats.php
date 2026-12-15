<?php

namespace App\Services;

use App\Enums\InspectionStatus;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * 26-11-2026 performance: the six dashboard figures, cached per officer for a minute.
 *
 * The key carries a version that any inspection or school change bumps (model events, School Master import), plus
 * the day and the officer's current posting, so a submit, a transfer or midnight shows new figures at once.
 */
class DashboardStats
{
    public const VERSION_KEY = 'dashboard:stats:version';

    public const TTL = 60;

    public function __construct(private JurisdictionService $j) {}

    public static function flush(): void
    {
        Cache::forever(self::VERSION_KEY, (int) Cache::get(self::VERSION_KEY, 0) + 1);
    }

    /** @return array{today:int, week:int, month:int, my_drafts:int, schools:int, schools_inspected_month:int} */
    public function for(User $user): array
    {
        $posting = $this->j->current($user)?->id ?? 0;
        $key = 'dashboard:stats2:'.Cache::get(self::VERSION_KEY, 0).':'.$user->id.':'.$posting.':'.today()->toDateString();

        return Cache::remember($key, self::TTL, fn () => $this->compute($user));
    }

    private function compute(User $user): array
    {
        // 15-12-2026 (round 36): Inactive / Closed schools are not counted
        $mine = fn () => \App\Support\ActiveSchools::inspections($user->inspections()->where('inspections.status', InspectionStatus::Submitted));
        $monthStart = now()->startOfMonth()->toDateString();

        // 15-12-2026 (round 35, user request "Dashboard only unique school inspected months, week and today for all users"):
        // Today / This week (Mon–Sun) / This month count the distinct schools of the officer's submitted inspections
        $schoolsSince = fn (string $from) => $mine()->where('inspection_date', '>=', $from)->distinct()->count('school_id');

        return [
            'today' => $schoolsSince(today()->toDateString()),
            'week' => $schoolsSince(now()->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString()),
            'month' => $schoolsSince($monthStart),
            'my_drafts' => $user->inspections()->whereIn('status', [InspectionStatus::Draft, InspectionStatus::Unlocked])->count(),
            // Schools in the officer's own area (cluster / block / district / state), scoped by JurisdictionService
            'schools' => $this->j->schools($user)->where('schools.status', 'active')->count(),
            'schools_inspected_month' => $this->j->reportInspections($user)
                ->where('inspections.status', InspectionStatus::Submitted)
                ->where('inspections.inspection_date', '>=', $monthStart)
                ->distinct()->count('inspections.school_id'),
        ];
    }
}
