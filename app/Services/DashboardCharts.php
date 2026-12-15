<?php

namespace App\Services;

use App\Enums\UserLevel;
use App\Enums\UserStatus;
use App\Models\Block;
use App\Models\Cluster;
use App\Models\District;
use App\Models\User;
use App\Models\UserJurisdiction;

/**
 * 03-12-2026: the graph dashboard helpers (State Admin, District Programmer, Block MIS).
 * 14-12-2026 (round 27, user request "Dashboard only comparison of inspected schools and VSK video calls; unnecessary
 * reporting removed"): the dashboard graphs (status donut, officer levels, coverage trend, rating bands, activity,
 * district list, Top 10, cluster coverage, no internet), the Year / month bar and the Top 10 AJAX endpoint
 * (DashboardTopController, dashboard.top) were removed; DashboardComparison draws the dashboard now. What is left: who
 * gets that dashboard and the State Admin's District / Block / Cluster view (a stand-in viewer).
 * 14-12-2026 (round 30): firstYear() removed (the Yearly view starts at DashboardComparison::FIRST_YEAR).
 */
class DashboardCharts
{
    /**
     * 05-12-2026 (user request "State Admin dashboard like the District Programmer's for district-level data and the Block
     * MIS's for block-level data"): the State Admin picks a district (or a block) and sees the dashboard that area's
     * District Programmer (or Block MIS) sees, in their layout. The viewer is a stand-in, never saved: a District level
     * District Programmer (Block level Block MIS) posted to the area, so JurisdictionService, the Coverage Report filters,
     * childLevel() and the layouts all treat it as that officer (InspectionVisibility: their own level's officers are not
     * counted, as on that officer's dashboard). Returns null (the state view) for anyone else, an unknown area or a block
     * outside the district. [viewer, query (view_district / view_block), label, kind (district | block)]
     */
    public static function areaViewer(User $admin, ?int $districtId, ?int $blockId, ?int $clusterId = null): ?array
    {
        if (! $admin->isStateAdmin() || (! $districtId && ! $blockId && ! $clusterId)) {
            return null;
        }
        // 05-12-2026 (later, user request): a cluster: the Block MIS dashboard of its block, narrowed to that cluster
        $cluster = $clusterId ? Cluster::query()->find($clusterId, ['id', 'code', 'name', 'block_id']) : null;
        if ($clusterId && (! $cluster || ($blockId && $cluster->block_id !== $blockId))) {
            return null;
        }
        $blockId = $cluster?->block_id ?? $blockId;
        $block = $blockId ? Block::query()->with('district:id,code,name')->find($blockId, ['id', 'code', 'name', 'district_id']) : null;
        if ($blockId && (! $block || ($districtId && $block->district_id !== $districtId))) {
            return null;
        }
        $district = $block?->district ?? District::query()->find($districtId, ['id', 'code', 'name']);
        if (! $district) {
            return null;
        }
        $viewer = (new User)->forceFill([
            'id' => $admin->id, 'name' => $admin->name, 'status' => UserStatus::Active,
            'level' => $block ? UserLevel::Block : UserLevel::District,
            'designation_id' => User::designationIdFor($block ? User::BLOCK_MIS : User::DISTRICT_PROGRAMMER),
        ]);
        $viewer->setRelation('currentJurisdiction', new UserJurisdiction(['district_id' => $district->id, 'block_id' => $block?->id, 'cluster_id' => $cluster?->id]));
        if ($cluster) { // the marker JurisdictionService::scope() / CoverageReportService::filters() narrow on
            $viewer->setRelation('areaViewCluster', $cluster);
        }

        return [
            $viewer,
            array_filter(['view_district' => $district->id, 'view_block' => $block?->id, 'view_cluster' => $cluster?->id]),
            $cluster ? $cluster->label.' · '.$block->label : ($block ? $block->label.' · '.$district->label : $district->label),
            $cluster ? 'cluster' : ($block ? 'block' : 'district'),
        ];
    }

    /**
     * 04-12-2026 (user request): who gets the graph dashboard: the State Admin, a District Programmer (their district)
     * and a Block MIS (their block); everything stays scoped by JurisdictionService.
     */
    public static function allowed(User $user): bool
    {
        return $user->isStateAdmin() || $user->isDistrictProgrammer() || $user->isBlockMis();
    }
}
