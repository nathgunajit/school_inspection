<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

/**
 * 09-12-2026 (user request "the video call inside the page, the form on one side"): can a page of this application show
 * $url in an iframe? Reads the server's X-Frame-Options and CSP frame-ancestors. meet.ffmuc.net and Google Meet answer (meet.element.io, the default since 11-12-2026, allows it)
 * SAMEORIGIN (checked 09-12-2026), so their calls open in a side window instead. Null = the server could not be reached.
 */
class FrameCheck
{
    public static function allows(string $url, ?string $appHost = null): ?bool
    {
        try {
            $res = Http::timeout(6)->withHeaders(['User-Agent' => 'Mozilla/5.0 (frame check)'])->get($url);
        } catch (\Throwable) {
            return null;
        }
        if ($res->serverError()) {
            return null;
        }
        $appHost = strtolower($appHost ?? (string) parse_url(config('app.url'), PHP_URL_HOST));

        $xfo = strtolower(trim((string) $res->header('X-Frame-Options')));
        if ($xfo !== '' && ! str_starts_with($xfo, 'allow')) { // DENY / SAMEORIGIN
            return false;
        }
        foreach (array_map('trim', explode(';', strtolower((string) $res->header('Content-Security-Policy')))) as $directive) {
            if (! str_starts_with($directive, 'frame-ancestors')) {
                continue;
            }
            foreach (array_slice(preg_split('/\s+/', $directive), 1) as $src) {
                $host = preg_replace('#^[a-z]+://#', '', rtrim($src, '/'));
                if ($src === '*' || $host === $appHost || (str_starts_with($host, '*.') && str_ends_with($appHost, substr($host, 1)))) {
                    return true;
                }
            }

            return false;
        }

        return true;
    }
}
