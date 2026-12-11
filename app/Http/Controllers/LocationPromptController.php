<?php

namespace App\Http\Controllers;

use App\Enums\UserLevel;
use App\Models\SessionSetting;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

/**
 * 10-12-2026 (user request "at login time allow the location automatically, then open the application"): a CRCC who
 * signs in during the office hours (Session & Office Hours, "Ask the CRCC for the location at sign-in") first sees one
 * page: Allow location. The browser asks; once allowed, the first position is sent (me.position) and the app opens on
 * the page they were going to. When the browser blocks the location, the page shows how to allow it, Try again and a
 * small "Continue without location" (audited location_skipped). A browser cannot be forced to share the location.
 */
class LocationPromptController extends Controller
{
    public const SESSION_KEY = 'after_location';

    /** Should this sign-in go through the location page? */
    public static function wanted($user): bool
    {
        if ($user?->level !== UserLevel::Cluster || \App\Support\StartRadius::bypassed()) { // 11-12-2026: local testing
            return false;
        }
        $s = SessionSetting::current();

        return $s->location_prompt && $s->office_hours && SessionSetting::inOfficeHours();
    }

    public function show(Request $request)
    {
        if (! $request->session()->has(self::SESSION_KEY)) {
            return redirect()->route('dashboard');
        }

        return view('auth.location-prompt', ['next' => route('location.continue')]);
    }

    /** Allowed (the position was sent by the page): open the page they were going to. */
    public function continue(Request $request)
    {
        return redirect()->to($request->session()->pull(self::SESSION_KEY) ?: route('dashboard'));
    }

    public function skip(Request $request)
    {
        AuditLogger::log('location_skipped', $request->user(), [], $request->user());

        return redirect()->to($request->session()->pull(self::SESSION_KEY) ?: route('dashboard'))
            ->with('warning', 'Location is off. Your VSK cannot see that you are at the school.');
    }
}
