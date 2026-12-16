<?php

namespace App\Models;

use App\Models\Concerns\HasEncryptedRouteKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * 16-12-2026 (round 59): a vacant cluster a CRCC holds as an extra charge (App\Services\CrccExtraClusters). Ended, never
 * deleted. User::clusterIds() reads the current rows through one cached map (MAP_KEY), so a page adds no query.
 */
class CrccExtraCluster extends Model
{
    use HasEncryptedRouteKey;

    public const MAP_KEY = 'crcc_extra_clusters.map';

    protected $fillable = ['user_id', 'cluster_id', 'assigned_by', 'start_date', 'end_date', 'ended_by'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date'];

    protected static function booted(): void
    {
        $forget = function () {
            Cache::forget(self::MAP_KEY);
            \App\Support\RequestMemo::forget('crcc-clusters.');
        };
        static::saved($forget);
        static::deleted($forget);
    }

    public function scopeCurrent(Builder $q): Builder { return $q->whereNull('end_date'); }

    public function user() { return $this->belongsTo(User::class); }
    public function cluster() { return $this->belongsTo(Cluster::class); }
    public function assigner() { return $this->belongsTo(User::class, 'assigned_by'); }

    /** @return array<int, list<int>> user id => the cluster ids they hold as extra charge now */
    public static function map(): array
    {
        return Cache::rememberForever(self::MAP_KEY, fn () => static::query()->current()->get(['user_id', 'cluster_id'])
            ->groupBy('user_id')->map(fn ($rows) => $rows->pluck('cluster_id')->map(fn ($v) => (int) $v)->values()->all())->all());
    }
}
