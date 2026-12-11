<?php

namespace App\Support;

use App\Models\School;
use App\Models\User;
use App\Services\AuditLogger;

/**
 * 10-12-2026 (round 6, user request "CRCC: the school's lat / long also captured internally"): a CRCC who starts an
 * inspection at a school WITHOUT a map location gives it one: their GPS at the start (StartRadius::canCapture(),
 * accuracy ≤ StartRadius::CAPTURE_MAX_ACCURACY m). Only a missing location is filled; a School Master location is never
 * overwritten. Marked location_source = captured (by, at); audited school_location_captured. Call inside the start's
 * DB::transaction.
 */
final class SchoolLocationCapture
{
    public static function capture(School $school, User $officer, ?float $lat, ?float $lng, ?float $accuracy): bool
    {
        if (! StartRadius::canCapture($officer, $school, $lat, $lng, $accuracy)) {
            return false;
        }
        $school->forceFill([
            'latitude' => round($lat, 7), 'longitude' => round($lng, 7),
            'location_source' => 'captured', 'location_captured_by' => $officer->id, 'location_captured_at' => now(),
        ])->save();
        AuditLogger::log('school_location_captured', $school, ['udise' => $school->udise_code, 'lat' => round($lat, 7), 'lng' => round($lng, 7), 'accuracy' => $accuracy]);

        return true;
    }
}
