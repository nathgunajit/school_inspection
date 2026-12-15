<?php

namespace App\Support;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Enums\UserStatus;
use App\Models\Inspection;
use App\Models\School;
use App\Models\User;
use App\Models\UserPosition;
use App\Models\VideoCallSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * 10-12-2026 (user request "VSK user: know the CRCC school visit list of his districts today, Active within the radius,
 * the inspection started; the CRCC monitoring auto-refreshes the dashboard"; "display the CRCC's location school in real
 * time during office time"): what the VSK Desk shows live about the CRCCs.
 *  - inspections(): today's inspections of the CRCCs (started = draft, with the start time; submitted), by CRCC and school.
 *  - locations(): where each online CRCC is: at a school of their list (within the near radius), near one (up to
 *    NEAR_FACTOR × the radius), away, or location off; with the minutes since the position. Distance and school only,
 *    never coordinates (domain rule 16).
 *  - stamp(): a short hash of who is online, the positions (by the minute) and today's inspections of the VSK user's
 *    CRCCs, cached STAMP_SECONDS; vsk-calls.live adds it to its stamp so the Desk regions reload when it changes.
 */
final class VskMonitor
{
    public const NEAR_FACTOR = 5;

    public const STAMP_SECONDS = 20;

    /**
     * @return array{by_school: Collection<string, object>, by_crcc: Collection<int, object>} "crcc:school" => the
     *         inspection; crcc id => the latest started (draft) one, else the latest of today
     */
    public static function inspections(Collection|array $crccIds): array
    {
        $ids = collect($crccIds)->filter()->unique()->values();
        $rows = $ids->isEmpty() ? collect() : Inspection::query()->whereIn('inspections.officer_id', $ids)->where('inspections.inspection_date', today()->toDateString())
            ->whereIn('inspections.status', [InspectionStatus::Draft->value, InspectionStatus::Submitted->value, InspectionStatus::Unlocked->value])
            ->leftJoin('schools', 'schools.id', '=', 'inspections.school_id')
            ->orderByDesc('inspections.started_at')
            // 11-12-2026 (round 13, user request "display away from the school distance if inspection"): the start / submit
            // positions and the school's location, turned into distances below (never sent to the view as coordinates)
            ->get(['inspections.id', 'inspections.officer_id', 'inspections.school_id', 'inspections.status', 'inspections.started_at', 'inspections.submitted_at', 'schools.name as school_name',
                'inspections.start_lat', 'inspections.start_lng', 'inspections.submit_lat', 'inspections.submit_lng', 'schools.latitude as school_lat', 'schools.longitude as school_lng']);
        foreach ($rows as $i) {
            $i->setAttribute('start_m', self::metres($i->start_lat, $i->start_lng, $i->school_lat, $i->school_lng));
            $i->setAttribute('submit_m', self::metres($i->submit_lat, $i->submit_lng, $i->school_lat, $i->school_lng));
        }

        return [
            'by_school' => $rows->keyBy(fn ($i) => $i->officer_id.':'.$i->school_id),
            'by_crcc' => $rows->groupBy('officer_id')->map(fn ($g) => $g->firstWhere('status', InspectionStatus::Draft) ?? $g->first()),
        ];
    }

    /**
     * @param  array<int, mixed>  $online  crcc id => (anything) of the CRCCs online now
     * @param  Collection  $today  crcc id => Today's Schools rows (CrccTodaySchools::for())
     * @param  Collection|null  $inspByCrcc  inspections()['by_crcc']: a CRCC inspecting is measured from that school
     * @return array<int, array{state: string, school: ?string, m: ?int, ago: ?int, insp?: bool}> state at | near | away | off
     */
    public static function locations(array $online, Collection $today, ?Collection $inspByCrcc = null): array
    {
        $radius = VideoCallSetting::current()->nearRadius();
        if (! $radius || ! $online) {
            return [];
        }
        $positions = UserPosition::query()->whereIn('user_id', array_keys($online))
            ->where('located_at', '>=', now()->subMinutes(UserPosition::FRESH_MINUTES))->get()->keyBy('user_id');
        $out = [];
        foreach (array_keys($online) as $crccId) {
            $p = $positions->get($crccId);
            if (! $p) {
                $out[$crccId] = ['state' => 'off', 'school' => null, 'm' => null, 'ago' => null];

                continue;
            }
            // 11-12-2026 (round 13): a CRCC with an inspection started (draft) today is measured from that school: at it, or
            // "Away from <school> · 1.4 km"
            $ins = $inspByCrcc?->get($crccId);
            if ($ins && $ins->status === InspectionStatus::Draft && $ins->school_lat !== null && $ins->school_lng !== null) {
                $m = (int) round(Inspection::haversine($p->lat, $p->lng, (float) $ins->school_lat, (float) $ins->school_lng));
                $out[$crccId] = ['state' => $m <= $radius ? 'at' : 'away', 'school' => $ins->school_name, 'school_id' => (int) $ins->school_id, 'm' => $m,
                    'ago' => (int) $p->located_at->diffInMinutes(now(), true), 'insp' => true];

                continue;
            }
            $best = null;
            foreach (collect($today->get($crccId, []))->pluck('school')->filter() as $s) {
                /** @var School $s */
                if ($s->latitude === null || $s->longitude === null) {
                    continue;
                }
                $m = (int) round(Inspection::haversine($p->lat, $p->lng, (float) $s->latitude, (float) $s->longitude));
                if (! $best || $m < $best['m']) {
                    $best = ['school' => $s->name, 'school_id' => (int) $s->id, 'm' => $m]; // 11-12-2026 (round 15): + id, for the Near map
                }
            }
            $ago = (int) $p->located_at->diffInMinutes(now(), true);
            $out[$crccId] = match (true) {
                $best && $best['m'] <= $radius => ['state' => 'at'] + $best + ['ago' => $ago],
                $best && $best['m'] <= $radius * self::NEAR_FACTOR => ['state' => 'near'] + $best + ['ago' => $ago],
                default => ['state' => 'away', 'school' => $best['school'] ?? null, 'school_id' => $best['school_id'] ?? null, 'm' => $best['m'] ?? null, 'ago' => $ago],
            };
        }

        return $out;
    }

    /** The CRCCs (active / locked Cluster officers) of a VSK user's districts. */
    public static function crccIds(User $vsk): Collection
    {
        return User::query()->join('user_jurisdictions', fn ($j) => $j->on('user_jurisdictions.user_id', '=', 'users.id')->whereNull('user_jurisdictions.end_date'))
            ->where('users.level', UserLevel::Cluster->value)->whereIn('users.status', [UserStatus::Active->value, UserStatus::Locked->value])
            ->whereIn('user_jurisdictions.district_id', $vsk->vskDistrictIds())->pluck('users.id');
    }

    public static function stamp(User $vsk): string
    {
        return Cache::remember('vsk-monitor:'.$vsk->id, self::STAMP_SECONDS, function () use ($vsk) {
            $ids = self::crccIds($vsk);
            if ($ids->isEmpty()) {
                return '-';
            }
            $online = array_keys(UserPresence::onlineIds($ids));
            sort($online);
            $pos = UserPosition::query()->whereIn('user_id', $online ?: [0])->where('located_at', '>=', now()->subMinutes(UserPosition::FRESH_MINUTES))
                ->orderBy('user_id')->get(['user_id', 'located_at'])->map(fn ($p) => $p->user_id.'@'.$p->located_at->format('Hi'))->implode(',');
            $insp = DB::table('inspections')->whereIn('officer_id', $ids)->where('inspection_date', today()->toDateString())
                ->selectRaw('count(*) as n, max(id) as mx, sum(case when status = ? then 1 else 0 end) as d', [InspectionStatus::Draft->value])->first();

            return substr(md5(implode('|', $online).'#'.$pos.'#'.($insp->n ?? 0).':'.($insp->mx ?? 0).':'.($insp->d ?? 0)), 0, 10);
        });
    }

    /** Metres between a position and the school, or null when either is missing. */
    public static function metres($lat, $lng, $sLat, $sLng): ?int
    {
        return ($lat === null || $lng === null || $sLat === null || $sLng === null) ? null
            : Inspection::haversine((float) $lat, (float) $lng, (float) $sLat, (float) $sLng);
    }
}
