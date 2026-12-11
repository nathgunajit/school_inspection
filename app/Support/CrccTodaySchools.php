<?php

namespace App\Support;

use App\Models\DailySchoolList;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * 10-12-2026 (user request "VSK: also display the Today's Schools of the CRCC; when scheduling display the list also"):
 * the CRCCs' Today's Schools rows of a day, READ ONLY. Never generates a list (DailySchoolListService::forOfficer() does,
 * with side effects): a list exists once the CRCC opened it or the next-day notice made it ahead. One query.
 *
 * @return Collection<int, Collection> crcc user id => rows (school, status, reason), pending first, by position
 */
final class CrccTodaySchools
{
    public static function for(Collection|array $crccIds, ?CarbonInterface $day = null): Collection
    {
        $ids = collect($crccIds)->filter()->unique()->values();
        if ($ids->isEmpty() || ! \App\Models\DailyDisplaySetting::moduleOn()) {
            return collect();
        }

        return DailySchoolList::query()
            ->whereIn('officer_id', $ids)->where('list_date', ($day ?? today())->toDateString())
            ->whereIn('status', ['pending', 'visited', 'skipped'])
            ->with(['school:id,name,udise_code,latitude,longitude'])
            ->orderByRaw("case status when 'pending' then 0 when 'visited' then 1 else 2 end")->orderBy('position')
            ->get(['id', 'officer_id', 'school_id', 'status', 'reason', 'source', 'position', 'inspection_id'])
            ->groupBy('officer_id');
    }
}
