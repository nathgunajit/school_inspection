<?php

namespace App\Http\Controllers;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Enums\UserStatus;
use App\Models\Block;
use App\Models\Cluster;
use App\Models\User;
use App\Models\VskCall;
use App\Services\JurisdictionService;
use Illuminate\Http\Request;

/**
 * 09-12-2026: the VSK Desk. A VSK user's district: its blocks, each block's clusters and the cluster's CRCC (the one
 * active Cluster officer, CLAUDE.md rule 15) with Call (tel:), Video call now and Schedule call, and the cluster's
 * submitted CRCC inspections this month. Everything is limited to the VSK user's own district (JurisdictionService).
 */
class VskController extends Controller
{
    public function __construct(private JurisdictionService $j) {}

    /** 09-12-2026: the Desk's "To verify" list covers CRCC inspections of the last this many days. */
    public const VERIFY_DAYS = 30;

    public function index(Request $request)
    {
        $user = $request->user();
        $districtIds = $user->vskDistrictIds(); // 09-12-2026: a VSK user may cover several districts
        abort_unless($districtIds, 403, 'No district is assigned to your account. Please ask the State Administrator.');
        $f = ['district' => $request->integer('district') ?: null, 'block' => $request->integer('block') ?: null, 'q' => trim((string) $request->query('q', ''))];
        if ($f['district'] && ! in_array($f['district'], $districtIds, true)) {
            $f['district'] = null; // never trust an area id from the client
        }

        $districts = \App\Models\District::query()->select(['id', 'name', 'code'])->whereIn('id', $districtIds)->orderBy('name')->get();
        $blocks = Block::query()->select(['id', 'name', 'code', 'district_id'])->whereIn('district_id', $f['district'] ? [$f['district']] : $districtIds)
            ->orderBy('name')->get();
        $clusters = Cluster::query()->select(['clusters.id', 'clusters.name', 'clusters.code', 'clusters.block_id'])
            ->whereIn('clusters.block_id', $blocks->pluck('id'))
            ->when($f['block'], fn ($q, $b) => $q->where('clusters.block_id', $b))
            ->orderBy('clusters.name')->get();

        // The CRCC of each cluster: the Active / Locked Cluster officer posted there (one per cluster)
        $crccs = User::query()->select(['users.id', 'users.name', 'users.mobile', 'users.gender', 'users.photo_path', 'users.status', 'users.designation_id', 'users.designation_other', 'user_jurisdictions.cluster_id'])
            ->join('user_jurisdictions', fn ($j) => $j->on('user_jurisdictions.user_id', '=', 'users.id')->whereNull('user_jurisdictions.end_date'))
            ->where('users.level', UserLevel::Cluster->value)
            ->whereIn('users.status', [UserStatus::Active->value, UserStatus::Locked->value])
            ->whereIn('user_jurisdictions.cluster_id', $clusters->pluck('id'))
            ->with('designation')
            ->get()->keyBy('cluster_id');

        if ($f['q'] !== '') {
            $needle = mb_strtolower($f['q']);
            $clusters = $clusters->filter(fn ($c) => str_contains(mb_strtolower($c->name.' '.$c->code), $needle)
                || str_contains(mb_strtolower((string) $crccs->get($c->id)?->name), $needle)
                || str_contains((string) $crccs->get($c->id)?->mobile, $f['q']))->values();
        }

        // Submitted CRCC inspections per cluster: this month, and the last date (JurisdictionService: own district, Cluster level only)
        $stats = $this->j->inspections($user)
            ->whereIn('inspections.status', [InspectionStatus::Submitted->value, InspectionStatus::Unlocked->value])
            ->whereIn('inspections.cluster_id', $clusters->pluck('id'))
            ->selectRaw('inspections.cluster_id, sum(case when inspections.inspection_date >= ? then 1 else 0 end) as month_count, max(inspections.inspection_date) as last_date',
                [now()->startOfMonth()->toDateString()])
            ->groupBy('inspections.cluster_id')->get()->keyBy('cluster_id');

        // The VSK user's next open call with each CRCC (09-12-2026: from an hour ago, so a live one is still shown)
        $calls = VskCall::query()->where('vsk_user_id', $user->id)->where('status', VskCall::SCHEDULED)
            ->where('scheduled_at', '>=', now()->subMinutes(VskCall::OVERDUE_MINUTES))
            ->whereIn('crcc_user_id', $crccs->pluck('id'))->orderBy('scheduled_at')->get()
            ->unique('crcc_user_id')->keyBy('crcc_user_id');

        // 09-12-2026: CRCC inspections of the last 30 days this VSK user has not verified yet (newest first)
        $toVerifyQuery = $this->j->inspections($user)
            ->whereIn('inspections.status', [InspectionStatus::Submitted->value, InspectionStatus::Unlocked->value])
            ->where('inspections.officer_level', UserLevel::Cluster->value)
            ->where('inspections.inspection_date', '>=', now()->subDays(self::VERIFY_DAYS)->toDateString())
            ->when($f['district'], fn ($q, $d) => $q->where('inspections.district_id', $d))
            ->when($f['block'], fn ($q, $b) => $q->where('inspections.block_id', $b))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('inspection_verifications as iv')->whereColumn('iv.inspection_id', 'inspections.id')
                ->where('iv.user_id', $user->id)->where('iv.status', \App\Models\InspectionVerification::SUBMITTED));
        // one query: the school joined in; the cluster and the CRCC come from the lists above
        $toVerify = $toVerifyQuery->clone()->join('schools', 'schools.id', '=', 'inspections.school_id')
            ->select(['inspections.id', 'inspections.officer_id', 'inspections.cluster_id', 'inspections.inspection_date',
                'schools.name as school_name', 'schools.udise_code as school_udise'])
            ->orderByDesc('inspections.inspection_date')->orderByDesc('inspections.id')->limit(8)->get();

        return view('vsk.desk', [
            'toVerify' => $toVerify,
            'toVerifyCount' => $toVerify->count() < 8 ? $toVerify->count() : $toVerifyQuery->count(),
            'districts' => $districts,
            'blocks' => $blocks,
            'byBlock' => $clusters->groupBy('block_id'),
            'crccs' => $crccs,
            'stats' => $stats,
            'calls' => $calls,
            'filters' => $f,
            'totals' => [
                'clusters' => $clusters->count(),
                'crccs' => $clusters->filter(fn ($c) => $crccs->has($c->id))->count(),
                'month' => (int) $stats->sum('month_count'),
                'upcoming' => VskCall::query()->where('vsk_user_id', $user->id)->where('status', VskCall::SCHEDULED)->count(),
            ],
        ]);
    }
}
