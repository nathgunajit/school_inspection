<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Builder as BuilderContract;

/**
 * 05-12-2026 (user request "Map View / My School load time"): a query that reads (nearly) every school of the state
 * (Map View districts / heat / LAC-wide reads, the Find School area pins) is fastest as one table scan (about
 * 30 ms for 44,197 schools). MySQL / MariaDB instead pick the (status, deleted_at, …) indexes, which match almost every
 * row, and then fetch the rows one by one in index order: 1–2.5 s when the InnoDB buffer pool is small (XAMPP: 16 MB).
 * `USE INDEX ()` asks for the table scan. Only on MySQL / MariaDB, and only when the read is state-wide (a district,
 * block or cluster keeps its index). The table is still called `schools`, so every `schools.` column works.
 * Not for a count or a sort the index answers alone (the paged school lists: tried, slower).
 */
class WholeSchoolScan
{
    public static function apply(BuilderContract $query, bool $stateWide = true): BuilderContract
    {
        $base = $query instanceof \Illuminate\Database\Eloquent\Builder ? $query->getQuery() : $query;
        if ($stateWide && in_array($base->getConnection()->getDriverName(), ['mysql', 'mariadb'], true) && $base->from === 'schools') {
            $base->from = new \Illuminate\Database\Query\Expression($base->getGrammar()->wrapTable('schools').' use index ()');
        }

        return $query;
    }
}
