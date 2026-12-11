<?php

namespace App\Http\Controllers;

use App\Enums\UserLevel;
use App\Models\UserPosition;
use Illuminate\Http\Request;

/**
 * 10-12-2026 (user request "VSK: CRCC online and within 100 m → highlight the call button"): a CRCC's phone shares its
 * position every 2 minutes while the app is open (resources/js/position-share.js). Only the last one is kept
 * (user_positions, one row per user), deleted at sign-out. Other users: nothing is stored. Not audited (a ping).
 * 10-12-2026 (later, user request "the CRCC's location during the office time"): only inside the office hours
 * (SessionSetting::inOfficeHours(), Session & Office Hours); outside them the last position is deleted.
 */
class PositionController extends Controller
{
    public function store(Request $request)
    {
        $user = $request->user();
        // not a CRCC, or the highlight is switched off on Video Call Settings: nothing is stored (and an old position goes)
        if ($user->level !== UserLevel::Cluster || \App\Models\VideoCallSetting::current()->nearRadius() === null
            || ! \App\Models\SessionSetting::inOfficeHours()) {
            UserPosition::query()->where('user_id', $user->id)->delete();

            return response()->noContent();
        }
        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:65000'],
        ]);
        UserPosition::query()->updateOrInsert(['user_id' => $user->id], [
            'lat' => round((float) $data['lat'], 7), 'lng' => round((float) $data['lng'], 7),
            'accuracy' => isset($data['accuracy']) ? (int) round((float) $data['accuracy']) : null,
            'located_at' => now(),
        ]);

        return response()->noContent();
    }

    /**
     * Should this user's pages share the position? Cluster officers. (No setting read here, so no query on every page:
     * while the highlight is Off, store() keeps nothing.)
     */
    public static function shares(?\App\Models\User $user): bool
    {
        return $user?->level === UserLevel::Cluster;
    }
}
