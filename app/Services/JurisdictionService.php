<?php

namespace App\Services;

use App\Enums\UserLevel;
use App\Models\Inspection;
use App\Models\School;
use App\Models\User;
use App\Models\UserJurisdiction;
use Illuminate\Database\Eloquent\Builder;

/**
 * Restricts every query to the user's own jurisdiction (PRD 1.1, 3.1).
 */
class JurisdictionService
{
    public function current(User $user): ?UserJurisdiction
    {
        if ($user->relationLoaded('currentJurisdiction')) {
            return $user->currentJurisdiction;
        }

        // 25-11-2026: one query per user and request (a page asked up to 11 times); UserJurisdiction events forget it
        return \App\Support\RequestMemo::remember('posting.'.$user->getKey(), fn () => $user->currentJurisdiction()->first());
    }

    /**
     * Apply a jurisdiction filter to a query on a table that has
     * district_id / block_id / cluster_id columns (schools, inspections).
     */
    public function scope(Builder $query, User $user, string $table): Builder
    {
        $j = $this->current($user);

        if ($user->level->isStateWide()) {
            return $query; // single-state deployment: whole state
        }
        if (! $j) {
            return $query->whereRaw('1 = 0');
        }

        return match ($user->level) {
            UserLevel::District => $query->where("$table.district_id", $j->district_id),
            UserLevel::Vsk => $query->whereIn("$table.district_id", $user->vskDistrictIds()), // 09-12-2026: VSK = its districts (several)
            // 05-12-2026: the State Admin's Cluster view: a never-saved Block MIS stand-in narrowed to one cluster
            // (DashboardCharts::areaViewer(); a real user never has the areaViewCluster relation)
            UserLevel::Block => $query->where("$table.block_id", $j->block_id)
                ->when($user->relationLoaded('areaViewCluster'), fn ($q) => $q->where("$table.cluster_id", $j->cluster_id)),
            // 16-12-2026 (round 59): the home cluster and any vacant cluster held as an extra charge (User::clusterIds())
            UserLevel::Cluster => $query->whereIn("$table.cluster_id", $user->clusterIds()),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /**
     * 05-12-2026: a cache key part naming the area scope() limits $user to ("state", "d:5", "b:12", "c:40", "bc:12:40"
     * for the State Admin's Cluster view stand-in, "none"), so data that depends only on the area can be shared.
     */
    public function scopeKey(User $user): string
    {
        if ($user->level->isStateWide()) {
            return 'state';
        }
        $j = $this->current($user);

        return match (true) {
            ! $j => 'none',
            $user->level === UserLevel::District => 'd:'.$j->district_id,
            $user->level === UserLevel::Vsk => 'vd:'.implode(',', collect($user->vskDistrictIds())->sort()->all()),
            $user->level === UserLevel::Block => $user->relationLoaded('areaViewCluster') ? 'bc:'.$j->block_id.':'.$j->cluster_id : 'b:'.$j->block_id,
            $user->level === UserLevel::Cluster => 'c:'.implode(',', collect($user->clusterIds())->sort()->all()), // round 59: extra clusters split caches
            default => 'none',
        };
    }

    public function schools(User $user): Builder
    {
        return $this->scope(School::query(), $user, 'schools');
    }

    public function inspections(User $user): Builder
    {
        // 25-11-2026: within the area, only own inspections and those of lower levels (InspectionVisibility)
        return \App\Support\InspectionVisibility::apply($this->scope(Inspection::query(), $user, 'inspections'), $user);
    }

    /**
     * 15-12-2026 (round 36): inspections() for reports, lists and counts: only those of Active schools (Inactive / Closed
     * schools are not shown). Access checks and a school's own history keep inspections().
     */
    public function reportInspections(User $user): Builder
    {
        return \App\Support\ActiveSchools::inspections($this->inspections($user));
    }

    public function coversSchool(User $user, School $school): bool
    {
        return $this->schools($user)->whereKey($school->id)->exists();
    }

    public function coversInspection(User $user, Inspection $inspection): bool
    {
        if ($inspection->officer_id === $user->id) {
            return true;
        }

        return $this->inspections($user)->whereKey($inspection->id)->exists();
    }

    /** Users whose current jurisdiction lies within $user's jurisdiction. */
    public function users(User $user): Builder
    {
        $q = User::query();
        if ($user->level->isStateWide()) {
            return $q;
        }
        $j = $this->current($user);
        if (! $j) {
            return $q->whereRaw('1 = 0');
        }
        $col = match ($user->level) {
            UserLevel::District => ['district_id', $j->district_id],
            UserLevel::Vsk => ['district_id', $user->vskDistrictIds()], // several districts (whereIn below)
            UserLevel::Block => ['block_id', $j->block_id],
            UserLevel::Cluster => ['cluster_id', $user->clusterIds()], // round 59: whereIn below
            default => null,
        };

        // 05-12-2026 (later): the State Admin's Cluster view (a Block MIS stand-in, see scope()) counts that cluster's officers
        return $q->whereHas('currentJurisdiction', fn ($w) => (is_array($col[1]) ? $w->whereIn($col[0], $col[1]) : $w->where($col[0], $col[1]))
            ->when($user->relationLoaded('areaViewCluster'), fn ($x) => $x->where('cluster_id', $j->cluster_id)));
    }

    /** Is jurisdiction $inner inside (or equal to) the jurisdiction of $outer user? */
    public function contains(User $outer, ?UserJurisdiction $inner): bool
    {
        if (! $inner) {
            return false;
        }
        if ($outer->level->isStateWide()) {
            return true;
        }
        $o = $this->current($outer);
        if (! $o) {
            return false;
        }

        return match ($outer->level) {
            UserLevel::District => $inner->district_id === $o->district_id,
            UserLevel::Vsk => in_array((int) $inner->district_id, $outer->vskDistrictIds(), true),
            UserLevel::Block => $inner->block_id === $o->block_id,
            UserLevel::Cluster => in_array((int) $inner->cluster_id, $outer->clusterIds(), true), // round 59: extra clusters too
            default => false,
        };
    }

    /**
     * V16 (03-12-2026: shared by the user pages and Mobile Changes): may $actor manage $target? A `manage_users` holder
     * (State Admin, District Programmer, Block MIS), a target of a lower level, inside the actor's area.
     */
    public function managesUser(User $actor, User $target): bool
    {
        $below = \App\Support\InspectionVisibility::levelsBelow($actor);

        return $actor->can('manage_users') && ! $target->isStateAdmin()
            && ($below === null || in_array($target->level->value, $below, true))
            && $this->contains($actor, $target->currentJurisdiction()->first() ?? new UserJurisdiction);
    }

    /** The users $actor manages (see managesUser()): their area, lower levels only, never the State Admin. */
    public function managedUsers(User $actor): Builder
    {
        return $this->users($actor)
            ->where('level', '!=', UserLevel::StateAdmin->value)
            ->when(\App\Support\InspectionVisibility::levelsBelow($actor), fn ($q, $levels) => $q->whereIn('level', $levels));
    }
}
