<?php

namespace App\Console\Commands;

use App\Enums\UserLevel;
use App\Enums\UserStatus;
use App\Models\DailyDisplaySetting;
use App\Models\User;
use App\Services\DailySchoolListService;
use Illuminate\Console\Command;

/**
 * 14-12-2026 (round 22, user request "Today school list not auto generated"): makes today's Today's Schools list of every
 * officer who gets one, without waiting for them to open it, and fills a list made empty earlier today
 * (DailySchoolListService::prepareToday()). Safe to re-run: a list already made is never rebuilt. Scheduled every 30
 * minutes from 06:00 to 18:00 (routes/console.php); the VSK pages also make a missing CRCC list after the response
 * (App\Jobs\PrepareTodayLists), for servers without the scheduler.
 */
class TodayPrepare extends Command
{
    protected $signature = 'today:prepare';

    protected $description = "Today's Schools: make today's list of every officer who gets one (and fill empty ones)";

    public function handle(DailySchoolListService $lists): int
    {
        if (! DailyDisplaySetting::moduleOn()) {
            $this->line("Today's Schools module is off: nothing to make.");

            return self::SUCCESS;
        }
        $made = 0;
        User::where('status', UserStatus::Active)->whereIn('level', array_map(fn ($l) => $l->value, UserLevel::officerLevels()))
            ->with('currentJurisdiction')->orderBy('id')
            ->chunkById(200, function ($users) use ($lists, &$made) {
                $made += $lists->prepareToday($users);
            });
        $this->info("Today's lists made or filled: {$made}.");
        // 15-12-2026 (round 37): officers who can get no list because their cluster has no Active school
        $empty = User::where('status', UserStatus::Active)->where('level', UserLevel::Cluster->value)
            ->whereHas('currentJurisdiction', fn ($j) => $j->whereNotNull('cluster_id')
                ->whereNotExists(fn ($s) => $s->selectRaw('1')->from('schools')->whereColumn('schools.cluster_id', 'user_jurisdictions.cluster_id')
                    ->where('schools.status', 'active')->whereNull('schools.deleted_at')))
            ->pluck('name', 'mobile');
        if ($empty->isNotEmpty()) {
            $this->warn("No Active school in the cluster of {$empty->count()} officer(s): ".$empty->map(fn ($n, $m) => "$n ($m)")->implode(', ')
                .'. See officers:relocate-empty-clusters.');
        }

        return self::SUCCESS;
    }
}
