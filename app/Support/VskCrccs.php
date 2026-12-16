<?php

namespace App\Support;

use App\Enums\UserLevel;
use App\Enums\UserStatus;
use App\Models\Cluster;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * 11-12-2026 (round 15): the CRCCs a VSK user works with, shared by the VSK Desk / Clusters / Near map (VskController) and
 * the Video Calls page (its New Video Call popup).
 *  - clusters(): every cluster of the VSK user's districts (id, name, code, block_id), keyed by id.
 *  - crccs(): the CRCC of each cluster: the Active / Locked Cluster officer posted there (one per cluster, CLAUDE.md
 *    rule 15), keyed by cluster_id.
 *  - choices(): the schedule popup's CRCC list: online first (marked ●), then by cluster.
 */
final class VskCrccs
{
    /** @param  list<int>  $districtIds */
    public static function clusters(array $districtIds): Collection
    {
        return Cluster::query()->join('blocks', 'blocks.id', '=', 'clusters.block_id')->whereIn('blocks.district_id', $districtIds)
            ->orderBy('clusters.name')->get(['clusters.id', 'clusters.name', 'clusters.code', 'clusters.block_id'])->keyBy('id');
    }

    public static function crccs($clusterIds): Collection
    {
        return User::query()->select(['users.id', 'users.name', 'users.level', 'users.mobile', 'users.gender', 'users.photo_path', 'users.status', 'users.designation_id', 'users.designation_other', 'user_jurisdictions.cluster_id'])
            ->join('user_jurisdictions', fn ($j) => $j->on('user_jurisdictions.user_id', '=', 'users.id')->whereNull('user_jurisdictions.end_date'))
            ->where('users.level', UserLevel::Cluster->value)
            ->whereIn('users.status', [UserStatus::Active->value, UserStatus::Locked->value])
            ->whereIn('user_jurisdictions.cluster_id', $clusterIds)
            ->with('designation')
            ->get()->keyBy('cluster_id');
    }

    /**
     * 16-12-2026 (round 59): $crccs (keyed by home cluster) plus, for each of $clusterIds with no CRCC of its own, the CRCC
     * who holds it as an extra charge (a copy with that cluster_id and extra_charge = true). For per-cluster pages only
     * (the Clusters page); people lists and counts keep crccs(), one entry per CRCC.
     */
    public static function withExtra(Collection $crccs, $clusterIds): Collection
    {
        $ids = collect($clusterIds)->map(fn ($v) => (int) $v)->reject(fn ($id) => $crccs->has($id))->values();
        if ($ids->isEmpty()) {
            return $crccs;
        }
        // the cached map (user => clusters), not a query: no query at all once warm and when nobody has extra clusters
        $want = $ids->flip();
        $rows = collect(\App\Models\CrccExtraCluster::map())
            ->flatMap(fn ($cids, $uid) => collect($cids)->filter(fn ($c) => $want->has($c))->map(fn ($c) => (object) ['user_id' => (int) $uid, 'cluster_id' => (int) $c]))
            ->values();
        if ($rows->isEmpty()) {
            return $crccs;
        }
        $users = User::query()->whereIn('id', $rows->pluck('user_id')->unique())->where('level', UserLevel::Cluster->value)
            ->whereIn('status', [UserStatus::Active->value, UserStatus::Locked->value])->with('designation')->get()->keyBy('id');
        $out = $crccs->all();
        foreach ($rows as $r) {
            if ($u = $users->get($r->user_id)) {
                $copy = clone $u;
                $copy->setAttribute('cluster_id', (int) $r->cluster_id);
                $copy->setAttribute('extra_charge', true);
                $out[(int) $r->cluster_id] = $copy;
            }
        }

        return collect($out);
    }

    /** @return Collection<int, array{0: string, 1: User}> */
    public static function choices(Collection $crccs, Collection $clusterById, array $online): Collection
    {
        return $crccs->sortBy(fn ($u) => [isset($online[$u->id]) ? 0 : 1, (string) $clusterById->get($u->cluster_id)?->name])
            ->map(fn ($u) => [(isset($online[$u->id]) ? '● ' : '').$u->name.' · '.($clusterById->get($u->cluster_id)?->label ?? 'Cluster'), $u])->values();
    }
}
