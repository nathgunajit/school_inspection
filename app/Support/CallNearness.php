<?php

namespace App\Support;

use App\Models\Inspection;
use App\Models\School;
use App\Models\UserPosition;
use App\Models\VideoCallSetting;
use Illuminate\Support\Collection;

/**
 * 10-12-2026 (user request "VSK: if the CRCC is online and within 100 m, highlight the call button; the metres set in
 * the settings"): which CRCCs are at a school now. A CRCC is near when they are online (UserPresence), shared a position
 * in the last UserPosition::FRESH_MINUTES, and are within VideoCallSetting::nearRadius() metres of:
 *  - the school a call / inspection is about ($schoolByCrcc: crcc id => school id), else
 *  - any school on their Today's Schools list today ($today, from CrccTodaySchools).
 * The VSK user only ever sees the distance and the school name, never the coordinates. Two queries at most.
 *
 * @return array<int, array{school: string, school_id: int, m: int}> crcc id => the nearest qualifying school (only CRCCs that are near)
 */
final class CallNearness
{
    public static function for(Collection|array $crccIds, array $schoolByCrcc = [], ?Collection $today = null): array
    {
        $radius = VideoCallSetting::current()->nearRadius();
        $ids = collect($crccIds)->filter()->unique()->values();
        if (! $radius || $ids->isEmpty()) {
            return [];
        }
        $online = UserPresence::onlineIds($ids);
        $positions = UserPosition::query()->whereIn('user_id', array_keys($online))
            ->where('located_at', '>=', now()->subMinutes(UserPosition::FRESH_MINUTES))->get()->keyBy('user_id');
        if ($positions->isEmpty()) {
            return [];
        }
        $today ??= CrccTodaySchools::for($positions->keys());
        $called = collect($schoolByCrcc)->only($positions->keys()->all())->filter();
        $schools = $called->isEmpty() ? collect() : School::query()->whereIn('id', $called->unique()->values())
            ->get(['id', 'name', 'latitude', 'longitude'])->keyBy('id');

        $near = [];
        foreach ($positions as $crccId => $p) {
            $candidates = isset($called[$crccId])
                ? collect([$schools->get($called[$crccId])])->filter()
                : collect($today->get($crccId, []))->pluck('school')->filter();
            $best = null;
            foreach ($candidates as $s) {
                if ($s->latitude === null || $s->longitude === null) {
                    continue;
                }
                $m = Inspection::haversine($p->lat, $p->lng, (float) $s->latitude, (float) $s->longitude);
                if ($m <= $radius && (! $best || $m < $best['m'])) {
                    $best = ['school' => $s->name, 'school_id' => $s->id, 'm' => (int) round($m)];
                }
            }
            if ($best) {
                $near[$crccId] = $best;
            }
        }

        return $near;
    }
}
