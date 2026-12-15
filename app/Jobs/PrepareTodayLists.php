<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\DailySchoolListService;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * 14-12-2026 (round 22, user request "Today school list not auto generated"): today's lists of these officers (CRCCs
 * shown on a VSK page without a list yet), made after the response (dispatchAfterResponse() from
 * App\Support\CrccTodaySchools), so the page never waits and no queue worker or scheduler is needed. The page's own
 * refresh then shows them.
 */
class PrepareTodayLists
{
    use Dispatchable;

    /** @param  list<int>  $officerIds */
    public function __construct(public array $officerIds) {}

    public function handle(DailySchoolListService $lists): void
    {
        $lists->prepareToday(User::whereIn('id', $this->officerIds)->with('currentJurisdiction')->get());
    }
}
