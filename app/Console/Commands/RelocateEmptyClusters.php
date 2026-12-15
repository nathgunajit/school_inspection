<?php

namespace App\Console\Commands;

use App\Enums\UserLevel;
use App\Enums\UserStatus;
use App\Models\Cluster;
use App\Models\DailySchoolList;
use App\Models\User;
use App\Models\UserJurisdiction;
use App\Services\AreaOfficerGuard;
use App\Services\AuditLogger;
use App\Services\DailySchoolListService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * 15-12-2026 (round 37, user request "Today School List … why not generate?"): Cluster officers (CRCCs) whose cluster has
 * no Active school (e.g. the old demo clusters after `schools:status-from-infra` closed their schools) get no Today's
 * Schools list. This moves each one to the first cluster (by code) of the same block that has Active schools and no
 * officer (AreaOfficerGuard), as a transfer: the old jurisdiction row ends yesterday, a new one starts today (rule 2).
 * Their pending automatic / carried rows from today on are removed and today's list is made again. Dry run without --force.
 */
class RelocateEmptyClusters extends Command
{
    protected $signature = 'officers:relocate-empty-clusters {--force : Make the moves (otherwise only listed)}';

    protected $description = 'Move Cluster officers whose cluster has no Active school to a cluster of the same block that has';

    public function handle(AreaOfficerGuard $guard, DailySchoolListService $lists): int
    {
        $active = fn ($q) => $q->where('schools.status', 'active');
        $officers = User::where('level', UserLevel::Cluster->value)
            ->whereIn('status', [UserStatus::Active->value, UserStatus::Locked->value])
            ->with('currentJurisdiction')->orderBy('id')->get()
            ->filter(fn (User $u) => $u->currentJurisdiction?->cluster_id
                && ! Cluster::whereKey($u->currentJurisdiction->cluster_id)->whereHas('schools', $active)->exists());

        if ($officers->isEmpty()) {
            $this->info('Every Cluster officer has Active schools in their cluster.');

            return self::SUCCESS;
        }

        $planned = [];
        $rows = [];
        foreach ($officers as $u) {
            $j = $u->currentJurisdiction;
            $target = Cluster::where('block_id', $j->block_id)->where('is_active', true)->whereHas('schools', $active)
                ->whereNotIn('id', array_column($planned, 'cluster_id'))->orderBy('code')->get()
                ->first(fn (Cluster $c) => ! $guard->holder(UserLevel::Cluster, ['cluster_id' => $c->id], $u->id));
            $old = Cluster::find($j->cluster_id);
            $rows[] = [$u->id, $u->name, $old?->label ?? '-', $target?->label ?? 'none free in the block'];
            if ($target) {
                $planned[$u->id] = ['user' => $u, 'cluster_id' => $target->id, 'old' => $j];
            }
        }
        $this->table(['Officer', 'Name', 'From cluster', 'To cluster'], $rows);

        if (! $this->option('force')) {
            $this->line('Dry run: nothing changed. Run again with --force to move them.');

            return self::SUCCESS;
        }

        $today = today()->toDateString();
        foreach ($planned as ['user' => $u, 'cluster_id' => $clusterId, 'old' => $old]) {
            DB::transaction(function () use ($u, $clusterId, $old, $today) {
                $old->update(['end_date' => today()->subDay()->max($old->start_date)]);
                UserJurisdiction::create(['user_id' => $u->id, 'state_id' => $old->state_id, 'district_id' => $old->district_id,
                    'block_id' => $old->block_id, 'cluster_id' => $clusterId, 'start_date' => $today]);
                // the old cluster's schools leave the officer's lists from today on (assigned rows stay)
                $removed = DailySchoolList::where('officer_id', $u->id)->where('list_date', '>=', $today)
                    ->where('status', 'pending')->where('source', '!=', 'manual')->delete();
                DB::table('daily_school_list_days')->where('officer_id', $u->id)->where('list_date', '>', $today)->delete();
                AuditLogger::log('officer_relocated_empty_cluster', $u, ['from_cluster_id' => $old->cluster_id,
                    'to_cluster_id' => $clusterId, 'list_rows_removed' => $removed]);
            });
            Cache::forget('today-fill:'.$u->id.':'.$today);
        }

        $moved = User::whereIn('id', array_keys($planned))->with('currentJurisdiction')->get();
        $made = $lists->prepareToday($moved);
        $this->info(count($planned)." officer(s) moved; today's lists made or filled: {$made}.");

        return self::SUCCESS;
    }
}
