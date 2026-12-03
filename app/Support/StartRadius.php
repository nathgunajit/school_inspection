<?php

namespace App\Support;

use App\Models\DailySchoolList;
use App\Models\School;
use App\Models\SchoolDisplaySetting;
use App\Models\User;

/**
 * 01-12-2026: an inspection can be started (and a school opened from the "+ New inspection" page) only when the
 * officer is inside the school's radius. 03-12-2026: On / Off and the radius come from **School Display Settings**
 * (SchoolDisplaySetting::current(), State Admin, one state-wide value, 500 m by default), no longer from the Coverage
 * settings (coverage report only). Schools on the officer's Today's Schools list for today are not limited; schools
 * without a map location are locked. config('inspection.start_radius_check') stays a server-wide kill switch.
 */
final class StartRadius
{
    public static function enabled(): bool
    {
        return (bool) config('inspection.start_radius_check', true) && SchoolDisplaySetting::current()->radius_check;
    }

    /** The radius in metres (School Display Settings; one value for the whole state, the district is not used). */
    public static function radiusFor(?int $districtId = null): int
    {
        return max(SchoolDisplaySetting::MIN_RADIUS, (int) SchoolDisplaySetting::current()->radius_m);
    }

    /** Schools on the officer's Today's Schools list for today (not skipped, not carried to another day). */
    public static function todaySchoolIds(User $user): array
    {
        if (! \App\Models\DailyDisplaySetting::moduleOn()) {
            return []; // module off: no Today's-school exemption
        }
        return RequestMemo::remember('start-radius.today.'.$user->id.'.'.today()->toDateString(), fn () => DailySchoolList::query()
            ->where('officer_id', $user->id)->where('list_date', today()->toDateString())
            ->whereNotIn('status', ['skipped', 'carried'])->pluck('school_id')->map(fn ($id) => (int) $id)->all());
    }

    public static function distanceM(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = fn ($d) => deg2rad($d);
        $h = sin($r($lat2 - $lat1) / 2) ** 2 + cos($r($lat1)) * cos($r($lat2)) * sin($r($lng2 - $lng1) / 2) ** 2;

        return 2 * 6371000 * asin(min(1, sqrt($h)));
    }

    public static function fmt(float $metres): string
    {
        return $metres >= 1000 ? rtrim(rtrim(number_format($metres / 1000, 1), '0'), '.').' km' : round($metres).' m';
    }

    /**
     * Null when the officer may start an inspection of $school from ($lat, $lng); otherwise
     * ['message' => ..., 'distance_m' => ?float, 'radius_m' => int].
     */
    public static function check(User $user, School $school, ?float $lat, ?float $lng): ?array
    {
        if (! self::enabled() || in_array($school->id, self::todaySchoolIds($user), true)) {
            return null;
        }
        $radius = self::radiusFor($school->district_id);
        $exempt = 'Schools on your Today\'s Schools list are not limited.';
        // 01-12-2026 (user decision): a school without a map location can never be inside a radius, so it is locked too
        if (! $school->hasCoordinates()) {
            return ['message' => 'This school has no map location in the School Master, so its distance cannot be checked and an inspection cannot be started here. Ask the State Administrator to add its location. '.$exempt,
                'distance_m' => null, 'radius_m' => $radius];
        }
        if ($lat === null || $lng === null) {
            return ['message' => 'Your location is needed to start an inspection of this school. Allow location for this site, turn on GPS and try again. '.$exempt,
                'distance_m' => null, 'radius_m' => $radius];
        }
        $d = self::distanceM($lat, $lng, (float) $school->latitude, (float) $school->longitude);
        if ($d <= $radius) {
            return null;
        }

        return ['message' => 'You are '.self::fmt($d).' from this school. An inspection can be started only within '.self::fmt($radius)
            .' of the school. '.$exempt, 'distance_m' => round($d), 'radius_m' => $radius];
    }
}
