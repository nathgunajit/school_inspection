<?php

namespace App\Services;

use App\Enums\InspectionStatus;
use App\Models\Inspection;
use App\Models\InspectionAbsentTeacher;
use App\Models\InspectionClassroomObservation;
use App\Models\School;
use App\Models\User;
use App\Questionnaire\QuestionnaireDefinition as Q;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * 04-12-2026 (user request "School Inspection demo data added for testing, max 100"): submitted demo inspections by the
 * active demo officers (DemoUserSeeder, mobiles 9000000xxx), each on a school of the officer's own area, so the
 * dashboards, lists, reports, map and ratings have something to show. `php artisan inspections:demo {count}`.
 *
 *  - At most MAX (100). Numbered DEMO/{year}/{district code}/{nnnn}; a new run first removes the earlier DEMO/ ones,
 *    so there are never more than 100. Not in production.
 *  - Dates: the last 6 months up to today (no Sundays), more of them recent: about 1 in 6 this week, 1 in 3 this month.
 *  - Spread over the levels (Cluster most, then Block, District, State); District Programmer / Block MIS do not inspect.
 *  - Real rules kept: one per officer, school and day; one per level, school and month (the default repeat window).
 *  - Every required answer (Version 2), absent teacher rows that match step 2, 1–3 classroom rows, a fund year on
 *    half of them, up to 3 suggestions; about 1 in 10 says "no internet at the school". Each is rated (RatingService).
 *    No photos (the files would be fake); the reports show "no photo".
 *  - Seeded with a fixed random seed, so a re-run on the same data gives the same set.
 */
class DemoInspections
{
    public const MAX = 100;
    public const PREFIX = 'DEMO/';

    private const TEACHERS = ['Anjali Das', 'Bhaskar Nath', 'Dipika Kalita', 'Hemanta Boro', 'Jyoti Rabha', 'Kamal Basumatary',
        'Mousumi Deka', 'Nirmal Brahma', 'Pallavi Sarma', 'Ratul Gogoi', 'Seema Begum', 'Tapan Roy'];
    private const SUBJECTS = ['English', 'Mathematics', 'Assamese', 'EVS', 'Science', 'Social Science', 'Bodo', 'Hindi'];
    private const SUGGESTIONS = ['Keep the toilets clean and supplied with water every day.', 'Use the FLN TLM in every class.',
        'Hold the SMC meeting every month and keep the minutes.', 'Repair the boundary wall before the rains.',
        'Update the attendance and stock registers daily.', 'Start an organic kitchen garden with the students.',
        'Display the timetable and the MDM menu on the notice board.', 'Arrange remedial classes for weak students.'];

    /** Remove the earlier demo inspections, then create $count (1–100). Returns counts. */
    public function run(int $count): array
    {
        $count = max(1, min(self::MAX, $count));
        mt_srand(20261204);

        $removed = $this->clear();
        $officers = $this->officers();
        if ($officers->isEmpty()) {
            return ['removed' => $removed, 'created' => 0, 'rated' => 0, 'officers' => 0];
        }

        // officer level weights: Cluster 4, Block 3, District 2, State 1
        $weights = ['cluster' => 4, 'block' => 3, 'district' => 2, 'state' => 1];
        $pool = [];
        foreach ($officers as $o) {
            $pool = array_merge($pool, array_fill(0, $weights[$o->level->value] ?? 1, $o));
        }

        $schools = [];   // officer id => school list (own area)
        $used = [];      // "officer|school|day" and "level|school|month", the officers' own inspections included
        foreach (DB::table('inspections')->whereIn('officer_id', $officers->pluck('id'))
            ->get(['officer_id', 'officer_level', 'school_id', 'inspection_date', 'status']) as $i) {
            $day = substr((string) $i->inspection_date, 0, 10);
            $used[$i->officer_id.'|'.$i->school_id.'|'.$day] = true;
            if ($i->status !== InspectionStatus::Cancelled->value) {
                $used[$i->officer_level.'|'.$i->school_id.'|'.substr($day, 0, 7)] = true;
            }
        }
        $created = $rated = 0;
        $rating = app(RatingService::class);
        $tries = 0;

        while ($created < $count && $tries++ < $count * 20) {
            /** @var User $o */
            $o = $pool[mt_rand(0, count($pool) - 1)];
            $list = $schools[$o->id] ??= $this->schoolsFor($o);
            if ($list->isEmpty()) {
                continue;
            }
            $school = $list[mt_rand(0, $list->count() - 1)];
            $date = $this->date();
            $level = $o->level->value;
            $k1 = $o->id.'|'.$school->id.'|'.$date->toDateString();
            $k2 = $level.'|'.$school->id.'|'.$date->format('Y-m');
            if (isset($used[$k1]) || isset($used[$k2])) {
                continue;
            }
            $used[$k1] = $used[$k2] = true;

            $inspection = DB::transaction(fn () => $this->make($o, $school, $date, $created + 1));
            $created++;
            if ($rating->rate($inspection)) {
                $rated++;
            }
        }

        DashboardStats::flush();
        AuditLogger::log('demo_inspections_created', null, ['created' => $created, 'removed' => $removed]);

        return ['removed' => $removed, 'created' => $created, 'rated' => $rated, 'officers' => $officers->count()];
    }

    /** Delete every DEMO/ inspection with its rows. Returns how many. */
    public function clear(): int
    {
        $ids = Inspection::withTrashed()->where('inspection_no', 'like', self::PREFIX.'%')->pluck('id');
        if ($ids->isEmpty()) {
            return 0;
        }
        DB::transaction(function () use ($ids) {
            foreach ($ids->chunk(200) as $chunk) {
                $obs = DB::table('inspection_classroom_observations')->whereIn('inspection_id', $chunk)->pluck('id');
                DB::table('inspection_classroom_tlm')->whereIn('classroom_observation_id', $obs)->delete();
                foreach (['inspection_classroom_observations', 'inspection_absent_teachers', 'inspection_fund_positions', 'inspection_answers',
                    'inspection_remarks', 'inspection_ratings', 'inspection_evidence'] as $t) {
                    DB::table($t)->whereIn('inspection_id', $chunk)->delete();
                }
                DB::table('inspections')->whereIn('prefilled_from_id', $chunk)->update(['prefilled_from_id' => null]);
                DB::table('inspections')->whereIn('id', $chunk)->delete();
            }
            AuditLogger::log('demo_inspections_removed', null, ['count' => $ids->count()]);
        });
        DashboardStats::flush();

        return $ids->count();
    }

    /** Active demo inspecting officers (not the District Programmer / Block MIS). */
    private function officers()
    {
        return User::where('mobile', 'like', '90000000%')->where('status', 'active')
            ->with('currentJurisdiction')->orderBy('mobile')->get()
            ->reject(fn (User $u) => $u->isDistrictProgrammer() || $u->isBlockMis())
            ->values();
    }

    /** Up to 60 active schools of the officer's area (State officers: the demo districts). */
    private function schoolsFor(User $o)
    {
        $j = $o->currentJurisdiction;
        $q = School::query()->where('status', 'active')->whereNotNull('cluster_id');
        if ($j?->cluster_id) {
            $q->where('cluster_id', $j->cluster_id);
        } elseif ($j?->block_id) {
            $q->where('block_id', $j->block_id);
        } elseif ($j?->district_id) {
            $q->where('district_id', $j->district_id);
        } else {
            $districts = DB::table('user_jurisdictions')->whereNull('end_date')->whereNotNull('district_id')
                ->whereIn('user_id', User::where('mobile', 'like', '90000000%')->select('id'))->distinct()->pluck('district_id');
            $districts->isEmpty() ? $q->whereRaw('1 = 0') : $q->whereIn('district_id', $districts);
        }

        return $q->with(['cluster:id,code,block_id', 'cluster.block:id,code,district_id', 'cluster.block.district:id,code'])
            ->orderBy('id')->limit(60)->get(['id', 'name', 'udise_code', 'district_id', 'block_id', 'cluster_id', 'latitude', 'longitude'])->values();
    }

    /** A day in the last 6 months, weighted to recent days, never a Sunday. */
    private function date(): Carbon
    {
        $today = now()->startOfDay();
        $since = $today->copy()->startOfMonth()->subMonths(5);
        $r = mt_rand(1, 100);
        $d = match (true) {
            $r <= 16 => $today->copy()->subDays(mt_rand(0, $today->dayOfWeekIso - 1)),   // this week
            $r <= 35 => $today->copy()->subDays(mt_rand(0, $today->day - 1)),            // this month
            default => $today->copy()->subDays(mt_rand(0, (int) $since->diffInDays($today))),
        };
        if ($d->isSunday()) {
            $d->subDay();   // schools are closed on Sundays
        }

        return $d;
    }

    private function make(User $o, School $s, Carbon $date, int $seq): Inspection
    {
        $cluster = $s->cluster;
        $start = $date->copy()->setTime(mt_rand(9, 12), mt_rand(0, 59));
        $end = $start->copy()->addMinutes(mt_rand(45, 150));
        if ($end->isFuture()) {   // today: finished a little before now
            $end = now()->subMinutes(mt_rand(5, 30));
            $start = $end->copy()->subMinutes(mt_rand(45, 90));
        }
        $jitter = fn () => mt_rand(-40, 40) / 100000;

        $inspection = Inspection::create([
            'inspection_no' => sprintf('%s%s/%s/%04d', self::PREFIX, $date->year, $cluster->block->district->code, $seq),
            'officer_id' => $o->id, 'school_id' => $s->id, 'inspection_date' => $date->toDateString(),
            'started_at' => $start, 'submitted_at' => $end,
            'district_id' => $s->district_id, 'block_id' => $s->block_id, 'cluster_id' => $s->cluster_id,
            'state_code' => '18', 'district_code' => $cluster->block->district->code, 'block_code' => $cluster->block->code, 'cluster_code' => $cluster->code,
            'start_lat' => $s->latitude ? $s->latitude + $jitter() : null, 'start_lng' => $s->longitude ? $s->longitude + $jitter() : null,
            'submit_lat' => $s->latitude ? $s->latitude + $jitter() : null, 'submit_lng' => $s->longitude ? $s->longitude + $jitter() : null,
            'start_accuracy' => $s->latitude ? mt_rand(5, 30) : null, 'submit_accuracy' => $s->latitude ? mt_rand(5, 30) : null,
            'person_met_name' => self::TEACHERS[mt_rand(0, count(self::TEACHERS) - 1)], 'person_met_designation' => 'Head Teacher',
            'status' => InspectionStatus::Submitted, 'completion_pct' => 100, 'questionnaire_version' => Q::VERSION,
        ]);

        $good = mt_rand(40, 95);   // how well this school does (% chance of a good answer)
        [$answers, $remarks, $absent, $t] = $this->answers($good);
        $names = self::TEACHERS;
        shuffle($names);   // the first $absent are away today; the classes are taught by the others
        $left = array_filter(['regular' => $t[0], 'contractual' => $t[1], 'tutor' => $t[3] + $t[4]]);   // absentees per type stay within step 2
        $now = now()->toDateTimeString();
        $rows = [];
        foreach ($answers as $code => $v) {
            $rows[] = ['inspection_id' => $inspection->id, 'step' => Q::find($code)['step'], 'question_code' => $code,
                'value' => json_encode($v), 'remarks' => $remarks[$code] ?? null, 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('inspection_answers')->insert($rows);

        for ($i = 0; $i < $absent; $i++) {
            InspectionAbsentTeacher::create(['inspection_id' => $inspection->id, 'row_uid' => (string) Str::uuid(),
                'teacher_name' => $names[$i],
                'teacher_type' => $type = array_rand(array_filter($left)),
                'reason' => array_keys(InspectionAbsentTeacher::REASONS)[mt_rand(0, count(InspectionAbsentTeacher::REASONS) - 1)]]);
            $left[$type]--;
        }

        $classes = array_keys(InspectionClassroomObservation::CLASSES);
        $tlm = DB::table('tlm_items')->where('is_active', 1)->pluck('id', 'class');
        for ($i = 0, $n = mt_rand(1, 3); $i < $n; $i++) {
            $class = $classes[mt_rand(0, 4)];
            $used = mt_rand(1, 100) <= $good;
            $obs = InspectionClassroomObservation::create(['inspection_id' => $inspection->id, 'row_uid' => (string) Str::uuid(),
                'teacher_name' => $names[$absent + $i], 'class' => $class,
                'subject' => self::SUBJECTS[mt_rand(0, count(self::SUBJECTS) - 1)], 'tlm_used' => $used,
                'participation' => mt_rand(1, 100) <= $good ? 'satisfactory' : 'not_satisfactory']);
            if ($used && isset($tlm[$class])) {
                DB::table('inspection_classroom_tlm')->insert(['classroom_observation_id' => $obs->id, 'tlm_item_id' => $tlm[$class]]);
            }
        }

        if (mt_rand(0, 1)) {
            $fy = $date->month >= 4 ? $date->year : $date->year - 1;
            $amt = fn ($max) => mt_rand(0, $max * 100) / 100;
            [$ar, $mr, $gr] = [$amt(1), $amt(3), $amt(2)];
            DB::table('inspection_fund_positions')->insert(['inspection_id' => $inspection->id, 'financial_year' => sprintf('FY-%d-%02d', $fy, ($fy + 1) % 100),
                'asg_received' => $ar, 'asg_expenditure' => round($ar * mt_rand(40, 100) / 100, 2),
                'mdm_received' => $mr, 'mdm_expenditure' => round($mr * mt_rand(40, 100) / 100, 2),
                'govt_received' => $gr, 'govt_expenditure' => round($gr * mt_rand(40, 100) / 100, 2),
                'other_received' => 0, 'other_expenditure' => 0, 'created_at' => $now, 'updated_at' => $now]);
        }

        $tips = self::SUGGESTIONS;
        shuffle($tips);
        foreach (array_slice($tips, 0, mt_rand(0, 3)) as $i => $body) {
            $inspection->remarks()->create(['type' => 'suggestion', 'sort' => $i + 1, 'body' => $body]);
        }

        return $inspection;
    }

    /** [answers code => value, remarks code => text, absent teachers, step 2 teacher counts]: every required answer, consistent with the rules. */
    private function answers(int $good): array
    {
        $yes = fn (int $p = 0) => mt_rand(1, 100) <= min(98, $good + $p) ? 'yes' : 'no';
        $sat = fn () => mt_rand(1, 100) <= $good ? 'satisfactory' : 'unsatisfactory';
        $a = $r = [];

        $a['NET_01'] = mt_rand(1, 10) === 1 ? 'yes' : 'no';
        if ($a['NET_01'] === 'yes') {
            $r['NET_01'] = 'No mobile network at the school today.';
            $a['NET_02'] = ['agree'];   // the signed PDF itself is not attached (no fake files)
        }
        $a['CND_01'] = ['pucca', 'pucca', 'pucca', 'semi_pucca', 'others'][mt_rand(0, 4)];
        foreach (['CND_02', 'CND_03', 'CND_04', 'CND_05', 'CND_06', 'CND_07', 'CND_08', 'CND_09', 'CND_10', 'CND_11', 'CND_13', 'CND_14', 'CND_15'] as $c) {
            $a[$c] = $yes(5);
        }
        $a['CND_12'] = $a['CND_11'] === 'yes' ? 'no' : 'yes';
        // 08-12-2026: the School Condition items added from Documents/School Condition.xlsx
        if ($a['CND_02'] === 'yes') {
            $a['CND_27'] = mt_rand(1, 100) <= $good ? 'full_covered' : 'partially_covered';
        }
        foreach (['CND_28' => -20, 'CND_29' => 0, 'CND_30' => 10, 'CND_31' => -40, 'CND_35' => -30, 'CND_36' => 0] as $c => $p) {
            $a[$c] = $yes($p);
        }
        $a['CND_32'] = mt_rand(3, 12);
        $a['CND_33'] = $a['CND_32'] * mt_rand(6, 15);
        $a['CND_34'] = $yes(-10);
        if ($a['CND_34'] === 'yes') {
            $a['CND_16'] = $yes(); // Ramp with Rails is asked only when there is a ramp
        }
        foreach (['CND_37', 'CND_38', 'CND_39', 'CND_40'] as $c) { // most demo schools are primary: labs not applicable
            $a[$c] = mt_rand(1, 100) <= 70 ? 'na' : $yes(-20);
        }
        foreach (['CND_17' => 'CND_18', 'CND_19' => 'CND_20'] as $has => $works) {
            $a[$has] = $yes(-30);
            if ($a[$has] === 'yes') {
                $a[$works] = $yes();
            }
        }
        foreach (['CND_21', 'CND_22', 'CND_23'] as $c) {
            $a[$c] = $yes(-40);
        }
        $a['CND_24'] = $yes(-60);
        if ($a['CND_24'] === 'yes') {
            $a['CND_25'] = ['niti_aayog', 'samagra_shiksha'][mt_rand(0, 1)];
            $a['CND_26'] = $yes();
        }

        // step 2: teachers add up, the breakdown equals the total, absent = total - present
        $t = [mt_rand(2, 7), mt_rand(0, 2), mt_rand(0, 2), mt_rand(0, 1), mt_rand(0, 1)];
        $total = array_sum($t);
        $absent = mt_rand(1, 100) <= $good ? 0 : mt_rand(1, min(2, $total - 1));
        $male = mt_rand(0, $total);
        $mt = mt_rand(0, $male);
        $ft = mt_rand(0, $total - $male);
        $present = mt_rand(40, 260);
        $a += ['TSI_01' => (string) $present, 'TSI_02' => (string) mt_rand(3, (int) max(4, $present * (100 - $good) / 200)),
            'TSI_03' => (string) mt_rand(15, 70), 'TSI_04' => (string) $t[0], 'TSI_05' => (string) $t[1], 'TSI_06' => (string) $t[2],
            'TSI_07' => (string) $t[3], 'TSI_08' => (string) $t[4], 'TSI_09' => (string) ($total - $absent),
            'TSI_10' => (string) $mt, 'TSI_11' => (string) ($male - $mt), 'TSI_12' => (string) $ft, 'TSI_13' => (string) ($total - $male - $ft)];

        $a['GOVR_01'] = mt_rand(1, 100) <= $good ? 'non_conventional' : 'conventional';
        $a['GOVR_02'] = $yes(10);
        $a['GOVR_02'] === 'yes' ? $a['GOVR_04'] = $yes() : $a['GOVR_03'] = 'The SMC is being formed; the meeting is due this month.';
        $a['GOVR_05'] = $yes(10);
        $a['GOVR_06'] = $yes(10);
        if ($a['GOVR_06'] === 'no') {
            $a['GOVR_07'] = 'The books for some classes have not reached the block yet.';
        }
        $a['GOVR_08'] = $yes();
        if ($a['GOVR_08'] === 'no') {
            $a['GOVR_09'] = 'The uniform grant is still awaited.';
        }
        $a['GOVR_10'] = $sat();
        $a['GOVR_11'] = $yes(-20);
        $a['GOVR_12'] = $yes(10);
        if ($a['GOVR_12'] === 'no') {
            $a['GOVR_13'] = 'Rice stock ran out last week; the supply is expected soon.';
        }
        foreach (['GOVR_14', 'GOVR_15', 'GOVR_16', 'GOVR_17', 'GOVR_18', 'GOVR_19'] as $c) {
            $a[$c] = $yes();
        }
        foreach (['GOVR_20', 'GOVR_21', 'GOVR_22', 'GOVR_23', 'GOVR_24'] as $c) {
            $a[$c] = $sat();
        }

        return [$a, $r, $absent, $t];
    }
}
