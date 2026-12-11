<?php

namespace App\Support;

use App\Models\DailySchoolList;
use App\Models\School;
use App\Models\SchoolDisplaySetting;
use App\Models\User;

/**
 * 01-12-2026: an inspection can be started (and a school opened from the "+ New inspection" page) only when the
 * officer is inside the school's radius. 03-12-2026: On / Off and the radius are set on **Admin Settings → Inspection
 * Rules** (SchoolDisplaySetting::current(), State Admin, one state-wide value, 500 m by default), and nothing overrides
 * them (the START_RADIUS_CHECK env switch is gone). The Coverage Report counts visits within the same radius.
 * Schools on the officer's Today's Schools list for today are not limited; schools without a map location are locked.
 * 10-12-2026 (round 6, user request "CRCC: the school's lat / long also captured; a school marked No Internet needs no
 * lat / long"): a Cluster officer (CRCC) may start at a school WITHOUT a map location when the phone gives a position
 * (accuracy ≤ CAPTURE_MAX_ACCURACY m); that position becomes the school's location (SchoolLocationCapture, marked
 * "captured"). A No Internet school (its latest NET_01 answer is Yes, noInternet()) is never limited by the radius and
 * needs no position.
 */
final class StartRadius
{
    /** 10-12-2026: the worst GPS accuracy (m) a CRCC's position may have to become a school's location. */
    public const CAPTURE_MAX_ACCURACY = 100;

    /** 10-12-2026: may this officer's position become the location of this school (it has none)? */
    public static function canCapture(User $user, School $school, ?float $lat, ?float $lng, ?float $accuracy): bool
    {
        return ! $school->hasCoordinates() && $user->level === \App\Enums\UserLevel::Cluster
            && $lat !== null && $lng !== null && ($accuracy === null || $accuracy <= self::CAPTURE_MAX_ACCURACY);
    }

    /**
     * 10-12-2026: is the school marked No Internet? The latest non-cancelled inspection of the school (by anyone) that
     * answered NET_01 said Yes. A fact about the school, so not scoped to the viewer (nothing is shown from it).
     */
    public static function noInternet(School $school): bool
    {
        return RequestMemo::remember('start-radius.net.'.$school->id, fn () => \App\Models\InspectionAnswer::query()
            ->join('inspections', 'inspections.id', '=', 'inspection_answers.inspection_id')
            ->where('inspections.school_id', $school->id)->where('inspection_answers.question_code', 'NET_01')
            ->whereNotNull('inspection_answers.value')
            ->where('inspections.status', '!=', \App\Enums\InspectionStatus::Cancelled->value)->whereNull('inspections.deleted_at')
            ->orderByDesc('inspections.inspection_date')->orderByDesc('inspections.id')
            ->value('inspection_answers.value') === 'yes');
    }

    public static function enabled(): bool
    {
        return ! self::bypassed() && SchoolDisplaySetting::current()->radius_check;
    }

    /**
     * 11-12-2026: local testing (config inspection.location_bypass, LOCATION_BYPASS): the near-school check and the
     * CRCC sign-in location page are skipped. Never in production.
     */
    public static function bypassed(): bool
    {
        return ! app()->isProduction() && (bool) config('inspection.location_bypass');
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
    public static function check(User $user, School $school, ?float $lat, ?float $lng, ?float $accuracy = null): ?array
    {
        if (! self::enabled() || in_array($school->id, self::todaySchoolIds($user), true)) {
            return null;
        }
        if (self::noInternet($school) || self::canCapture($user, $school, $lat, $lng, $accuracy)) {
            return null; // 10-12-2026: No Internet school; or a CRCC at a school without a location (it is captured)
        }
        $radius = self::radiusFor($school->district_id);
        $exempt = 'Schools on your Today\'s Schools list are not limited.';
        // 01-12-2026 (user decision): a school without a map location can never be inside a radius, so it is locked too
        if (! $school->hasCoordinates()) {
            $crcc = $user->level === \App\Enums\UserLevel::Cluster;
            return ['message' => $crcc
                ? 'This school has no map location yet. Allow location and turn on GPS (accuracy within '.self::CAPTURE_MAX_ACCURACY.' m): your position at the school is saved as its location. '.$exempt
                : 'This school has no map location in the School Master, so its distance cannot be checked and an inspection cannot be started here. Ask the State Administrator to add its location. '.$exempt,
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
