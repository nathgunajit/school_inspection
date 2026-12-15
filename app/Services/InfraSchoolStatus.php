<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * 14-12-2026 (round 28, user request): the School Master's status follows the Infrastructure Survey.
 * 14-12-2026 (round 28b): a school with an infra_surveys row is active; a KGBV / Residential school (UDISE management 10,
 * not part of the survey) is inactive; every other school is closed. Only active schools are listed, counted or inspected.
 * Run by `php artisan schools:status-from-infra`.
 */
class InfraSchoolStatus
{
    /** UDISE management number of the schools made inactive (not closed) when they are not in the survey. */
    public const INACTIVE_MANAGEMENT = 10;

    /** @return array{survey:int, to_active:int, to_inactive:int, to_closed:int, inactive_udise:list<string>, closed_udise:list<string>} */
    public function sync(bool $dryRun = false): array
    {
        $kgbvId = DB::table('master_values')->where('type', 'management')
            ->where('code', MasterImportService::UDISE_MANAGEMENT[self::INACTIVE_MANAGEMENT])->value('id');
        $inSurvey = fn ($q) => $q->select(DB::raw(1))->from('infra_surveys')->whereColumn('infra_surveys.school_id', 'schools.id');
        $base = fn () => DB::table('schools')->whereNull('deleted_at');

        // the target of every school; each query picks the schools not yet at it
        $toActive = fn () => $base()->where('status', '<>', 'active')->whereExists($inSurvey);
        $toInactive = fn () => $base()->where('status', '<>', 'inactive')->whereNotExists($inSurvey)
            ->where('management_id', $kgbvId ?? 0);
        $toClosed = fn () => $base()->where('status', '<>', 'closed')->whereNotExists($inSurvey)
            ->where(fn ($w) => $w->whereNull('management_id')->orWhere('management_id', '<>', $kgbvId ?? 0));

        $sum = [
            'survey' => $base()->whereExists($inSurvey)->count(),
            'to_active' => $toActive()->count(),
            'to_inactive' => $toInactive()->count(),
            'to_closed' => $toClosed()->count(),
            'inactive_udise' => $toInactive()->orderBy('udise_code')->pluck('udise_code')->all(),
            'closed_udise' => $toClosed()->orderBy('udise_code')->pluck('udise_code')->all(),
        ];
        if ($dryRun || $sum['to_active'] + $sum['to_inactive'] + $sum['to_closed'] === 0) {
            return $sum;
        }

        DB::transaction(function () use ($toActive, $toInactive, $toClosed, $sum) {
            $now = now();
            $toActive()->update(['status' => 'active', 'updated_at' => $now]);
            $toInactive()->update(['status' => 'inactive', 'updated_at' => $now]);
            $toClosed()->update(['status' => 'closed', 'updated_at' => $now]);
            AuditLogger::log('schools_status_from_infra', null, [
                'activated' => $sum['to_active'], 'inactivated' => $sum['to_inactive'], 'closed' => $sum['to_closed'],
                'inactive_udise' => $sum['inactive_udise'], 'closed_udise' => $sum['closed_udise'],
            ]);
        });
        DashboardStats::flush(); // the bulk update skips School's saved hook

        return $sum;
    }
}
