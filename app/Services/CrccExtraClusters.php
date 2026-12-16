<?php

namespace App\Services;

use App\Enums\UserLevel;
use App\Enums\UserStatus;
use App\Models\Cluster;
use App\Models\CrccExtraCluster;
use App\Models\User;
use App\Models\UserJurisdiction;
use App\Notifications\ExtraClusterChanged;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * 16-12-2026 (round 59, user request "If need a CRCC also assign other cluster. It is assigned by the State Admin and the
 * District Programmer"): a CRCC may hold **vacant** clusters (no Active / Locked CRCC of their own) of **their own
 * district** as an extra charge. User::clusterIds() adds them to the CRCC's area (JurisdictionService), so Find School,
 * Today's Schools, the map, reports and the dashboard follow.
 *  - Who: the State Admin, or the District Programmer of the CRCC's district (canManage()).
 *  - An extra charge never holds a cluster (AreaOfficerGuard), so a new CRCC can still be approved there; it then ends
 *    by itself (syncAfterUserChange()), as do all of a CRCC's extra charges when they are transferred, leave Active /
 *    Locked or change level.
 *  - Every add / end is audited in the same transaction, and the CRCC gets a bell alert.
 */
class CrccExtraClusters
{
    public function __construct(private JurisdictionService $j, private AreaOfficerGuard $guard) {}

    public function canManage(User $actor, User $crcc): bool
    {
        if ($crcc->level !== UserLevel::Cluster) {
            return false;
        }
        if ($actor->isStateAdmin()) {
            return true;
        }

        return $actor->isDistrictProgrammer() && $this->j->managesUser($actor, $crcc);
    }

    /** The clusters that may be added to $crcc now: vacant, in their district, with an Active school, not already theirs. */
    public function candidates(User $crcc): Collection
    {
        $home = $this->j->current($crcc);
        if (! $home?->district_id) {
            return collect();
        }
        $taken = $this->takenClusterIds((int) $home->district_id);
        $mine = $crcc->clusterIds();

        return Cluster::query()->join('blocks', 'blocks.id', '=', 'clusters.block_id')
            ->where('blocks.district_id', $home->district_id)
            ->whereNotIn('clusters.id', array_merge($taken, $mine))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('schools')->whereColumn('schools.cluster_id', 'clusters.id')->where('schools.status', 'active'))
            ->orderBy('blocks.name')->orderBy('clusters.name')
            ->get(['clusters.id', 'clusters.name', 'clusters.code', 'clusters.block_id', 'blocks.name as block_name', 'blocks.code as block_code']);
    }

    /** Cluster ids of the district held by an Active / Locked CRCC (home) or by a current extra charge. */
    private function takenClusterIds(int $districtId): array
    {
        $home = UserJurisdiction::query()->whereNull('user_jurisdictions.end_date')->where('user_jurisdictions.district_id', $districtId)
            ->whereNotNull('user_jurisdictions.cluster_id')
            ->join('users', 'users.id', '=', 'user_jurisdictions.user_id')
            ->where('users.level', UserLevel::Cluster->value)
            ->whereIn('users.status', [UserStatus::Active->value, UserStatus::Locked->value])
            ->whereNull('users.deleted_at')
            ->pluck('user_jurisdictions.cluster_id');
        $extra = CrccExtraCluster::query()->current()->pluck('cluster_id');

        return $home->merge($extra)->map(fn ($v) => (int) $v)->unique()->values()->all();
    }

    /** Add $clusterId to $crcc as an extra charge. Throws a ValidationException (field cluster_id) when refused. */
    public function add(User $actor, User $crcc, int $clusterId): CrccExtraCluster
    {
        $fail = fn (string $m) => throw ValidationException::withMessages(['cluster_id' => $m]);
        if (! in_array($crcc->status, [UserStatus::Active, UserStatus::Locked], true)) {
            $fail('Only an active CRCC can be given an extra cluster.');
        }
        $home = $this->j->current($crcc);
        $cluster = Cluster::with('block:id,district_id,name,code')->find($clusterId);
        if (! $cluster || ! $home || (int) $cluster->block?->district_id !== (int) $home->district_id) {
            $fail("Pick a cluster of the CRCC's own district.");
        }
        if ((int) $home->cluster_id === $clusterId) {
            $fail('This is already the CRCC\'s own cluster.');
        }
        if ($holder = $this->guard->holder(UserLevel::Cluster, ['cluster_id' => $clusterId])) {
            $fail($cluster->label.' already has a CRCC: '.$holder->name.' (mobile ******'.substr((string) $holder->mobile, -4).'). Only a cluster without a CRCC can be given as an extra charge.');
        }
        $other = CrccExtraCluster::query()->current()->where('cluster_id', $clusterId)->with('user:id,name')->first();
        if ($other) {
            $fail($other->user_id === $crcc->id ? 'This cluster is already in the CRCC\'s list.' : $cluster->label.' is already an extra charge of '.$other->user?->name.'. Remove it there first.');
        }
        if (! $cluster->schools()->where('status', 'active')->exists()) {
            $fail($cluster->label.' has no active school.');
        }

        $row = DB::transaction(function () use ($actor, $crcc, $cluster) {
            $row = CrccExtraCluster::create(['user_id' => $crcc->id, 'cluster_id' => $cluster->id, 'assigned_by' => $actor->id, 'start_date' => today()->toDateString()]);
            AuditLogger::log('crcc_extra_cluster_added', $crcc, ['cluster_id' => $cluster->id, 'cluster' => $cluster->label]);

            return $row;
        });
        $crcc->notify(new ExtraClusterChanged($cluster->label, true, $actor->name));

        return $row;
    }

    /** End one extra charge. $by null = ended by itself ($reason says why). */
    public function end(CrccExtraCluster $row, ?User $by, string $reason = 'removed'): void
    {
        if ($row->end_date) {
            return;
        }
        $row->loadMissing('cluster:id,name,code', 'user');
        DB::transaction(function () use ($row, $by, $reason) {
            // ended today: the row is not current from now (end_date not null) and the history shows the day
            $row->update(['end_date' => today()->toDateString(), 'ended_by' => $by?->id]);
            AuditLogger::log('crcc_extra_cluster_ended', $row->user, ['cluster_id' => $row->cluster_id, 'cluster' => $row->cluster?->label, 'reason' => $reason]);
        });
        if ($row->user && $row->user->status !== UserStatus::Inactive) {
            $row->user->notify(new ExtraClusterChanged((string) $row->cluster?->label, false, $by?->name ?? match ($reason) {
                'cluster_filled' => 'a CRCC was posted to that cluster',
                default => 'a change in your posting',
            }));
        }
    }

    /**
     * Called by the User / UserJurisdiction model events: a CRCC posted (Active / Locked) to a cluster ends any other CRCC's
     * extra charge there; a CRCC who is no longer Active / Locked, no longer at Cluster level or moved loses all of theirs.
     */
    public function syncAfterUserChange(User $user, bool $moved = false): void
    {
        $holds = in_array($user->status, [UserStatus::Active, UserStatus::Locked], true) && $user->level === UserLevel::Cluster && ! $user->trashed();
        if (! $holds || $moved) {
            CrccExtraCluster::query()->current()->where('user_id', $user->id)->get()
                ->each(fn ($row) => $this->end($row, null, $moved ? 'transferred' : 'not_active'));
        }
        if ($holds && ($cluster = $user->currentJurisdiction()->first()?->cluster_id)) {
            CrccExtraCluster::query()->current()->where('cluster_id', $cluster)->where('user_id', '!=', $user->id)->get()
                ->each(fn ($row) => $this->end($row, null, 'cluster_filled'));
        }
    }
}
