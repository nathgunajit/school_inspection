<?php

namespace App\Support;

use App\Models\DailySchoolList;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * 10-12-2026 (user request "VSK: also display the Today's Schools of the CRCC; when scheduling display the list also"):
 * the CRCCs' Today's Schools rows of a day, READ ONLY. Never generates a list (DailySchoolListService::forOfficer() does,
 * with side effects): a list exists once the CRCC opened it or the next-day notice made it ahead. One query.
 * 14-12-2026 (round 22): a CRCC without a list today gets one made after the response (PrepareTodayLists, never in
 * the request); no extra query.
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

        $date = ($day ?? today())->toDateString();
        $rows = DailySchoolList::query()
            ->whereIn('officer_id', $ids)->where('list_date', $date)
            ->whereIn('status', ['pending', 'visited', 'skipped'])
            ->whereHas('school', fn ($s) => $s->where('schools.status', 'active')) // 15-12-2026 (round 36): no Inactive / Closed school
            ->with(['school:id,name,udise_code,latitude,longitude'])
            ->orderByRaw("case status when 'pending' then 0 when 'visited' then 1 else 2 end")->orderBy('position')
            ->get(['id', 'officer_id', 'school_id', 'status', 'reason', 'source', 'position', 'inspection_id'])
            ->groupBy('officer_id');

        // 14-12-2026 (round 22, user request "Today school list not auto generated"): CRCCs with no school today (no list
        // yet, or one made empty earlier) get one after the response (App\Jobs\PrepareTodayLists: made, or filled), so the
        // page never waits; its refresh then shows them. Once per 10 minutes for the same CRCCs; no extra query.
        if ($date === today()->toDateString()) {
            $missing = $ids->map(fn ($id) => (int) $id)->reject(fn ($id) => $rows->has($id))->values();
            if ($missing->isNotEmpty() && Cache::add('today-prepare:'.$date.':'.md5($missing->sort()->implode(',')), 1, 600)) {
                \App\Jobs\PrepareTodayLists::dispatchAfterResponse($missing->all());
            }
        }

        return $rows;
    }
}
