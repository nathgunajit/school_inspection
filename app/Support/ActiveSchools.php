<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Builder as BuilderContract;

/**
 * 15-12-2026 (round 36, user request "inactive and closed school are not display todays school report all report within
 * project"): reports, lists and counts built from inspections leave out the schools that are no longer Active
 * (Inactive / Closed). The inspections stay; the report page, PDF, school page history and access checks still reach them.
 */
final class ActiveSchools
{
    /** Keep only rows whose school ($col) is an active, not deleted school. Works on Eloquent and query builders. */
    public static function inspections(BuilderContract $q, string $col = 'inspections.school_id'): BuilderContract
    {
        return $q->whereExists(fn ($e) => $e->selectRaw('1')->from('schools as act_s')
            ->whereColumn('act_s.id', $col)->where('act_s.status', 'active')->whereNull('act_s.deleted_at'));
    }

    /** The same rule as a raw SQL fragment (" and exists (...)") for hand-written SQL on inspections alias $alias. */
    public static function sql(string $alias = 'i'): string
    {
        return " and exists (select 1 from schools act_s where act_s.id = {$alias}.school_id and act_s.status = 'active' and act_s.deleted_at is null)";
    }
}
