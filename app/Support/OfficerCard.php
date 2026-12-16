<?php

namespace App\Support;

use App\Models\Block;
use App\Models\Cluster;
use App\Models\District;
use App\Models\User;
use App\Services\JurisdictionService;

/**
 * 04-12-2026 (later, user request): the officer card printed once at the top of the list PDFs (My Inspections,
 * Inspections in My Area, Network Issues; admin/exports/master-pdf):
 * ['Officer' => name, 'Designation' => …, 'District' => 'KOKRAJHAR (1801)', 'Block' => …, 'Cluster' => …]
 * (only the levels of the posting; a State officer or the State Admin gets 'Area' => 'Whole state (Assam)').
 */
class OfficerCard
{
    public static function for(User $user): array
    {
        $user->loadMissing('designation');
        $head = array_filter(['Officer' => $user->name, 'Designation' => $user->designation_label ?: $user->level->label().' officer']);
        $wide = $user->level->isStateWide();
        $jur = $wide ? null : app(JurisdictionService::class)->current($user);
        if (! $jur) {
            return $head + ['Area' => $wide ? 'Whole state (Assam)' : '—'];
        }

        return $head + array_filter([
            'District' => $jur->district_id ? District::find($jur->district_id, ['id', 'name', 'code'])?->label : null,
            'Block' => $jur->block_id ? Block::find($jur->block_id, ['id', 'name', 'code'])?->label : null,
            'Cluster' => $jur->cluster_id ? Cluster::find($jur->cluster_id, ['id', 'name', 'code'])?->label : null,
            // 16-12-2026 (round 59): a CRCC's extra-charge clusters
            'Extra clusters' => count($extra = array_slice($user->clusterIds(), 1)) ? Cluster::whereIn('id', $extra)->orderBy('name')->get(['id', 'name', 'code'])->map->label->implode(', ') : null,
        ]);
    }
}
