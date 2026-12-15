<?php

namespace App\Jobs;

use App\Enums\UserLevel;
use App\Enums\UserStatus;
use App\Models\DailyDisplaySetting;
use App\Models\User;
use App\Models\UserJurisdiction;
use App\Services\DailySchoolListService;
use App\Services\AuditLogger;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

/**
 * 14-12-2026 (round 23, user request "State Admin and District Programmer: generate Today's School List"): makes today's
 * list of every Active officer of the scope who gets one (DailySchoolListService::prepareToday(): a list already made is
 * never rebuilt, an empty one is filled). $districtId null = every district (State Admin). Started from Today's Schools
 * Settings (TodaySchoolsController::generate()); queued when a worker runs, otherwise after the response. The result is
 * kept a day in the cache (lastRun()) for the settings page.
 */
class GenerateTodayLists implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(public ?int $districtId, public int $userId) {}

    public static function cacheKey(?int $districtId): string
    {
        return 'today-generate:'.today()->toDateString().':'.($districtId ?: 'all');
    }

    /** @return array{made: int, at: string, by: string}|null the last run of today for the scope */
    public static function lastRun(?int $districtId): ?array
    {
        return Cache::get(self::cacheKey($districtId));
    }

    /** The officers of the scope who may get a list (Active, inspecting levels, in the district). */
    public static function officers(?int $districtId): Builder
    {
        return User::where('status', UserStatus::Active)
            ->whereIn('level', array_map(fn ($l) => $l->value, UserLevel::officerLevels()))
            ->when($districtId, fn ($q) => $q->whereIn('id', UserJurisdiction::whereNull('end_date')->where('district_id', $districtId)->select('user_id')));
    }

    public function handle(DailySchoolListService $lists): void
    {
        if (! DailyDisplaySetting::moduleOn()) {
            return;
        }
        $made = 0;
        self::officers($this->districtId)->with('currentJurisdiction')->orderBy('id')
            ->chunkById(200, function ($users) use ($lists, &$made) {
                $made += $lists->prepareToday($users);
            });
        $by = User::whereKey($this->userId)->value('name') ?? '—';
        Cache::put(self::cacheKey($this->districtId), ['made' => $made, 'at' => now()->format('H:i'), 'by' => $by], now()->endOfDay());
        AuditLogger::log('daily_lists_generated', null, ['district_id' => $this->districtId, 'made' => $made, 'by' => $this->userId]);
    }
}
