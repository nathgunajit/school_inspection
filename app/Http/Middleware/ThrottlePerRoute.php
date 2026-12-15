<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * 04-12-2026 (user report: "Inspections in My Area PDF: Too Many Requests"): `throttle:N,M` counted per route.
 *
 * Laravel's own middleware keys a plain `throttle:N,M` on the user id only, so every throttled route of a user shared
 * one counter: the alert / notice badge calls on each page and the school suggestions used up the 6 a minute of the
 * PDF / Excel downloads, which then answered 429 at the first press. The route name (else its URI) is now part of
 * the key, so each route keeps its own limit. Named limiters (throttle:login, register, uploads) are not affected.
 */
class ThrottlePerRoute extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $route = $request->route();

        // 14-12-2026 (round 33): the "does it fit" check before a PDF (X-Download-Check, App\Support\DownloadCheck) has its
        // own counter, so asking first does not halve the downloads a minute (it is still limited the same)
        $check = \App\Support\DownloadCheck::isCheck($request) ? '|check' : '';

        return parent::resolveRequestSignature($request).'|'.($route?->getName() ?: $route?->uri() ?: '').$check;
    }
}
