<?php

namespace App\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 14-12-2026 (round 33, user request "All reports Ajax based without reloading the page"): a PDF export over its row cap
 * used to answer back()->with('warning'), so the whole report page reloaded. resources/js/download-busy.js now asks first
 * with the header X-Download-Check: 1; the export answers 422 JSON {message} (shown as a toast, the page stays) or 204
 * (go on with the download) before any heavy work. A request without the header keeps the old redirect (no JS).
 */
class DownloadCheck
{
    public const HEADER = 'X-Download-Check';

    public static function isCheck(Request $request): bool
    {
        return $request->headers->get(self::HEADER) === '1';
    }

    /** The too-many-rows answer: JSON 422 for a check, the old redirect with a warning otherwise. */
    public static function refuse(Request $request, string $message): Response
    {
        return self::isCheck($request)
            ? response()->json(['message' => $message], 422)
            : back()->with('warning', $message);
    }

    /** 204 when the request was only a check (the caller returns it), null otherwise. */
    public static function ok(Request $request): ?Response
    {
        return self::isCheck($request) ? response()->noContent() : null;
    }
}
