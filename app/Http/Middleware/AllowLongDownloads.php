<?php

namespace App\Http\Middleware;

use App\Support\QueueWorker;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 01-12-2026 (web group): the heavy Excel / PDF downloads are made directly in the request (the background Downloads
 * page was removed), so they get no time limit and the import memory limit. Add a new heavy download's route name here.
 */
class AllowLongDownloads
{
    public const ROUTES = [
        'admin.schools.export', 'admin.schools.export-pdf', 'admin.locations.export',
        'schools.mine.export', 'schools.mine.export-pdf',
        'reports.coverage.export', 'reports.coverage.export-pdf',
        'reports.ratings.export', 'reports.ratings.export-pdf',
        'inspections.export-pdf', 'reports.network.export-pdf',
        'map.net-schools.export', 'map.net-schools.export-pdf',
        'reports.ranking.export', 'reports.ranking.export-pdf',
        'reports.vsk-calls.export', 'reports.vsk-calls.export-pdf', // 10-12-2026
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && in_array($request->route()?->getName(), self::ROUTES, true)) {
            QueueWorker::allowLongRequest();
        }

        return $next($request);
    }
}
