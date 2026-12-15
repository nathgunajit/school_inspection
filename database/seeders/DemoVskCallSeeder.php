<?php

namespace Database\Seeders;

use App\Enums\UserLevel;
use App\Enums\UserStatus;
use App\Models\School;
use App\Models\User;
use App\Models\VskCall;
use App\Support\VskCrccs;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * 14-12-2026 (round 21, user request "VSK dashboard: demo data insert video call for dashboard display"): demo video calls
 * of the demo VSK user (DemoUserSeeder, 9000000051) with the CRCCs of their districts, so the Desk, Video Calls, Clusters
 * & CRCCs and the Call Report show data: today one call live now, two later today and one finished this morning; in the
 * three weeks before, completed, cancelled and missed calls. Re-runnable: the demo VSK's calls are replaced. Never runs
 * in production; skipped when there is no demo VSK or no CRCC.
 */
class DemoVskCallSeeder extends Seeder
{
    public const VSK_MOBILE = '9000000051';

    private const OUTCOMES = [
        'Checked the teacher attendance register with the CRCC; all entries in order.',
        'Mid-day meal served on time; the CRCC showed the kitchen and the stock register.',
        'Classroom observation in class 3 discussed; TLM in use. Follow-up visit next week.',
        'Toilets for girls need repair; the CRCC will report it to the block office.',
        'Library books issued to students; the reading corner was shown on camera.',
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('DemoVskCallSeeder skipped in production.');

            return;
        }
        $vsk = User::where('mobile', self::VSK_MOBILE)->where('level', UserLevel::Vsk->value)->where('status', UserStatus::Active->value)->first();
        if (! $vsk) {
            $this->command?->warn('DemoVskCallSeeder: no active demo VSK user ('.self::VSK_MOBILE.').');

            return;
        }
        $crccs = VskCrccs::crccs(VskCrccs::clusters($vsk->vskDistrictIds())->keys())->values();
        if ($crccs->isEmpty()) {
            $this->command?->warn('DemoVskCallSeeder: no CRCC in the demo VSK user\'s districts.');

            return;
        }
        // one school of each CRCC's cluster (a call about no school when the cluster has none)
        $schools = School::whereIn('cluster_id', $crccs->pluck('cluster_id'))->orderBy('id')->get(['id', 'cluster_id', 'name'])->groupBy('cluster_id');
        $schoolFor = fn (User $c, int $n) => ($list = $schools->get($c->cluster_id)) ? $list[$n % $list->count()]->id : null;

        VskCall::where('vsk_user_id', $vsk->id)->delete();

        $now = now()->second(0);
        $plan = [
            // [CRCC index, scheduled at, status, minutes talked (null: not held), stage]
            [0, $now->copy()->subMinutes(6), 'live', null, 'during'],
            [1, $now->copy()->addMinutes(30), VskCall::SCHEDULED, null, 'during'],
            [2, $now->copy()->addHours(2), VskCall::SCHEDULED, null, null],
            [3, $now->copy()->startOfDay()->setTime(10, 30), VskCall::COMPLETED, 14, 'after'],
            [0, $now->copy()->subDays(1)->setTime(11, 0), VskCall::COMPLETED, 18, 'after'],
            [1, $now->copy()->subDays(2)->setTime(15, 30), VskCall::CANCELLED, null, null],
            [2, $now->copy()->subDays(3)->setTime(10, 15), VskCall::COMPLETED, 9, 'during'],
            [3, $now->copy()->subDays(4)->setTime(12, 0), 'missed', null, null],
            [0, $now->copy()->subDays(6)->setTime(14, 45), VskCall::COMPLETED, 22, 'after'],
            [1, $now->copy()->subDays(8)->setTime(11, 30), VskCall::COMPLETED, 11, null],
            [2, $now->copy()->subDays(10)->setTime(16, 0), VskCall::CANCELLED, null, 'after'],
            [3, $now->copy()->subDays(13)->setTime(10, 0), VskCall::COMPLETED, 16, 'during'],
            [0, $now->copy()->subDays(16)->setTime(13, 15), VskCall::COMPLETED, 7, null],
            [1, $now->copy()->subDays(20)->setTime(12, 30), VskCall::COMPLETED, 25, 'after'],
        ];

        foreach ($plan as $n => [$i, $at, $status, $minutes, $stage]) {
            $crcc = $crccs[$i % $crccs->count()];
            $base = [
                'vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'school_id' => $schoolFor($crcc, $n), 'stage' => null,
                'scheduled_at' => $at, 'room' => VskCall::newRoom(), 'platform' => 'jitsi', 'created_by' => $vsk->id,
                'agenda' => VskCall::DEFAULT_AGENDA, 'status' => VskCall::SCHEDULED,
            ];
            // a During / After call needs an inspection (the demo has none): the plan's stage picks a typed agenda instead
            if ($stage) {
                $base['agenda'] = $stage === 'during' ? 'Live check of the classroom and the registers' : 'Follow-up of the last visit';
            }
            $row = match ($status) {
                'live' => ['vsk_joined_at' => $at->copy()->addMinute(), 'crcc_joined_at' => $at->copy()->addMinutes(2), 'started_at' => $at->copy()->addMinutes(2)],
                VskCall::COMPLETED => ['status' => VskCall::COMPLETED, 'vsk_joined_at' => $at, 'crcc_joined_at' => $at->copy()->addMinute(),
                    'started_at' => $at->copy()->addMinute(), 'ended_at' => $at->copy()->addMinutes(1 + $minutes), 'duration_seconds' => $minutes * 60,
                    'completed_at' => $at->copy()->addMinutes(1 + $minutes), 'outcome' => self::OUTCOMES[$n % count(self::OUTCOMES)]],
                VskCall::CANCELLED => ['status' => VskCall::CANCELLED, 'cancelled_at' => $at->copy()->subHours(2), 'outcome' => 'CRCC on leave; call moved.'],
                default => [], // scheduled, or missed (a past call still open: shown as Missed?)
            };
            $call = VskCall::create(array_merge($base, $row));
            // the Activity feed and the past lists sort by the time the call changed
            $call->forceFill(['created_at' => $at->copy()->subDay()->min(now()), 'updated_at' => ($row['completed_at'] ?? $row['cancelled_at'] ?? $at)->copy()->min(now())])->saveQuietly();
        }

        $this->command?->info(count($plan).' demo video calls for '.$vsk->name.' with '.$crccs->count().' CRCC(s).');
    }
}
