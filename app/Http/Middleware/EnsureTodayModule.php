<?php

namespace App\Http\Middleware;

use App\Models\DailyDisplaySetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** 01-12-2026: the Today's Schools pages answer 404 while the State Admin has switched the module off. */
class EnsureTodayModule
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(DailyDisplaySetting::moduleOn(), 404);

        return $next($request);
    }
}
