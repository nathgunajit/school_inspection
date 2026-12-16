<?php

namespace App\Http\Controllers;

use App\Models\DailyDisplaySetting;
use App\Models\DailySchoolList;
use App\Models\District;
use App\Models\Inspection;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DailySchoolListService;
use App\Services\HolidayCalendar;
use App\Services\JurisdictionService;
use App\Services\OfficerSchools;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * V14 item 5 (25-11-2026): "Today's schools" for the CRCC, the manual assignment screen for higher officers
 * and the admin settings (State Admin: state default; District officer with Manage users: own district override).
 */
class TodaySchoolsController extends Controller
{
    public function __construct(private DailySchoolListService $lists, private OfficerSchools $officers, private HolidayCalendar $calendar,
        private JurisdictionService $j) {}

    public function index(Request $request)
    {
        $user = $request->user();
        if (! $user->can('own_lists')) { // 04-12-2026: no list for the State Admin (old alert links open the settings)
            return redirect()->route($user->can('manage_holidays') ? 'today.settings' : 'dashboard')
                ->with('info', "Today's Schools lists are for inspecting officers.");
        }
        $date = $this->dateParam($request) ?? today(); // round 58 (M2): bad text falls back to today
        // V15: up to a week ahead, so a list made for the next working day (next-day notice) can be opened
        $date = $date->gt(today()->addDays(7)) || $date->lt(today()->subDays(30)) ? today() : $date->startOfDay();
        $list = $this->lists->forOfficer($user, $date);
        $start = $this->officers->startInfo($user);
        $setting = $this->lists->settingFor($user);
        $next = $this->calendar->nextWorkingDay(today(), $this->calendar->districtOf($user));

        return view('today.index', [
            'date' => $date, 'list' => $list, 'start' => $start,
            'drafts' => $this->lists->openDrafts($user, $list['rows']->where('status', 'pending')->pluck('school_id')),
            'distance' => fn ($s) => $start['point'] && $s->latitude !== null && $s->longitude !== null
                ? round(Inspection::haversine($start['point'][0], $start['point'][1], (float) $s->latitude, (float) $s->longitude) / 1000, 1) : null,
            'canAssign' => $this->subordinates($user)->isNotEmpty(),
            'setting' => $setting,
            'marker' => $this->lists->dayMarker($user, $date->toDateString()),
            'nextDay' => $next && $this->lists->dayMarker($user, $next->toDateString()) ? $next : null,
            // 15-12-2026 (round 37): an empty list because the area has no Active school says so
            'noActiveSchools' => $list['rows']->isEmpty() && $list['state'] === 'list' && ! $this->j->schools($user)->where('schools.status', 'active')->exists(),
        ]);
    }

    public function skip(Request $request, DailySchoolList $row)
    {
        // round 58 (M4): the refused row's box stays open with the message (old('row'))
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']], ['reason.required' => 'Write why the school was not visited.',
            'reason.min' => 'Write at least 3 characters: why can the school not be visited?', 'reason.max' => 'At most 200 characters.']);
        $this->lists->skip($request->user(), $row, $data['reason']);

        return back()->with('success', 'Marked as not visited.');
    }

    /** Higher officers: pick an officer and a day, then tick schools. */
    public function assign(Request $request)
    {
        $user = $request->user();
        $officers = $this->subordinates($user);
        abort_if($officers->isEmpty(), 403);
        $officer = $officers->firstWhere('id', $request->integer('officer')) ?? null;
        $date = $this->dateParam($request) ?? today();
        // round 58 (M3): today up to ASSIGN_AHEAD_DAYS ahead
        $date = $date->lt(today()) || $date->gt(today()->addDays(DailySchoolListService::ASSIGN_AHEAD_DAYS)) ? today() : $date->startOfDay();

        $candidates = $officer ? collect($this->officers->candidateSchools($officer, $date, $request->query('q'))) : collect();
        $rows = $officer ? \App\Services\DailySchoolListService::activeOnly(DailySchoolList::where('officer_id', $officer->id)->where('list_date', $date->toDateString())) // round 36
            ->with('school:id,name,udise_code', 'assigner:id,name')->orderBy('position')->get() : collect();
        $taken = $officer ? DailySchoolList::whereIn('school_id', $candidates->pluck('id'))->where('list_date', $date->toDateString())
            ->where('officer_id', '!=', $officer->id)->with('officer:id,name')->get()->keyBy('school_id') : collect();

        return view('today.assign', [
            'officers' => $officers, 'officer' => $officer, 'date' => $date, 'candidates' => $candidates, 'rows' => $rows, 'taken' => $taken,
            'off' => $officer ? $this->calendar->offReason($date, $this->calendar->districtOf($officer)) : null,
            'marker' => $officer ? $this->lists->dayMarker($officer, $date->toDateString()) : null,
            'drafts' => $officer ? $this->lists->openDrafts($officer, $rows->where('status', 'pending')->pluck('school_id')) : collect(),
        ]);
    }

    /** V15 item 9: swap a pending school on an officer's list for another one. */
    public function replace(Request $request, DailySchoolList $row)
    {
        $data = $request->validate(['school_id' => ['required', 'integer']], ['school_id.required' => 'Pick the school to put in its place.']);
        $new = $this->lists->replace($request->user(), $row, (int) $data['school_id']);

        return back()->with('success', 'School replaced: '.($new->school?->name ?? 'the new school').' is on the list now.');
    }

    /** V15 item 11: the State Administrator allows changes to a list locked by a started inspection. */
    public function unlock(Request $request)
    {
        $data = $request->validate([
            'officer_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'unlock_reason' => ['required', 'string', 'min:5', 'max:200'],
        ], ['unlock_reason.required' => 'Write why the list must be changed after the inspection started.',
            'unlock_reason.min' => 'Write a reason of at least 5 characters.']);
        $officer = $this->subordinates($request->user())->firstWhere('id', (int) $data['officer_id']);
        abort_unless($officer, 404);
        $this->lists->unlock($request->user(), $officer, $data['date'], $data['unlock_reason']);

        return back()->with('success', "Changes allowed on {$officer->name}'s list. It locks again when the next inspection starts.");
    }

    public function storeAssign(Request $request)
    {
        $data = $request->validate([
            'officer_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.today()->addDays(DailySchoolListService::ASSIGN_AHEAD_DAYS)->toDateString()],
            'school_ids' => ['required', 'array', 'min:1', 'max:20'],
            'school_ids.*' => ['integer'],
        ], ['school_ids.required' => 'Tick at least one school.', // round 58 (M3)
            'date.after_or_equal' => 'Pick a date from today up to '.DailySchoolListService::ASSIGN_AHEAD_DAYS.' days ahead.',
            'date.before_or_equal' => 'Pick a date from today up to '.DailySchoolListService::ASSIGN_AHEAD_DAYS.' days ahead.']);
        $officer = $this->subordinates($request->user())->firstWhere('id', (int) $data['officer_id']);
        abort_unless($officer, 403);
        $added = $this->lists->assign($request->user(), $officer, Carbon::parse($data['date']), $data['school_ids']);
        if ($added === 0) { // round 58 (L10): nothing new, not a success
            return redirect()->route('today.assign', ['officer' => $officer->id, 'date' => $data['date']])
                ->with('warning', "These schools are already on {$officer->name}'s list for that day.");
        }

        return redirect()->route('today.assign', ['officer' => $officer->id, 'date' => $data['date']])
            ->with('success', "Assigned $added school(s) to {$officer->name} for ".Carbon::parse($data['date'])->format('d M Y').'.');
    }

    public function remove(Request $request, DailySchoolList $row)
    {
        $this->lists->remove($request->user(), $row);

        return back()->with('success', 'Removed from the list.');
    }

    /* ----------------------------- settings ----------------------------- */

    public function settings(Request $request)
    {
        $user = $request->user();
        $isState = $user->isStateAdmin();
        $district = $isState ? null : District::find($this->calendar->districtOf($user));
        abort_unless($isState || $district, 403);
        // 03-12-2026: the State Admin has one form; "Apply to" (?district=) picks All districts (state default) or one district
        $districts = $isState ? District::where('is_active', true)->orderBy('code')->get(['id', 'name', 'code']) : collect();
        $picked = $isState && ctype_digit((string) $request->query('district')) ? $districts->firstWhere('id', (int) $request->query('district')) : null;
        // 14-12-2026 (round 23): the Generate card: officers of the scope, how many have a list today, the last run
        $genDistrict = $isState ? $picked?->id : $district->id;
        $genOfficers = \App\Jobs\GenerateTodayLists::officers($genDistrict);
        $gen = ['district' => $genDistrict, 'officers' => (clone $genOfficers)->count(),
            'lists' => \Illuminate\Support\Facades\DB::table('daily_school_list_days')->where('list_date', today()->toDateString())
                ->whereIn('officer_id', $genOfficers->select('id'))->count(),
            'last' => \App\Jobs\GenerateTodayLists::lastRun($genDistrict)];

        return view('today.settings', [
            'isState' => $isState, 'district' => $district,
            'state' => DailyDisplaySetting::state()->load('updater:id,name'),
            'own' => $district ? DailyDisplaySetting::where('district_id', $district->id)->with('updater:id,name')->first() : null,
            'overrides' => $isState ? DailyDisplaySetting::whereNotNull('district_id')->with('district:id,name,code', 'updater:id,name')->get() : collect(),
            'districts' => $districts,
            'picked' => $picked,
            'pickedRow' => $picked ? DailyDisplaySetting::where('district_id', $picked->id)->with('updater:id,name')->first() : null,
            'gen' => $gen,
        ]);
    }

    /** 01-12-2026: the State Admin turns the whole Today's Schools module on or off. */
    public function module(Request $request)
    {
        $on = $request->boolean('module_enabled');
        $state = DailyDisplaySetting::state();
        $state->update(['module_enabled' => $on, 'updated_by' => $request->user()->id]);
        AuditLogger::log('today_module_switched', $state, ['enabled' => $on]);

        return back()->with('success', $on
            ? 'Today\'s Schools is on: officers see the menu item, the dashboard card and their daily lists again.'
            : 'Today\'s Schools is off: officers no longer see it, no lists are made and no alerts are sent.');
    }
    public function updateSettings(Request $request)
    {
        $user = $request->user();
        $districtId = $user->isStateAdmin() ? ($request->input('scope') === 'district' ? (int) $request->input('district_id') : null)
            : $this->calendar->districtOf($user);
        abort_if(! $user->isStateAdmin() && ! $districtId, 403);
        if ($districtId && ! District::whereKey($districtId)->exists()) {
            abort(404);
        }

        if ($districtId && $request->boolean('reset')) {
            \Illuminate\Support\Facades\DB::transaction(function () use ($districtId) { // 04-12-2026
                DailyDisplaySetting::where('district_id', $districtId)->delete();
                AuditLogger::log('daily_settings_reset', null, ['district_id' => $districtId]);
            });
            $this->refreshLists($districtId);

            return back()->with('success', 'This district now follows the state default.');
        }

        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'levels' => ['nullable', 'array'],
            'levels.*' => ['string'], // limited below: a district chooses only Cluster / Block
            'daily_limit' => ['required', 'integer', 'min:1', 'max:10'],
            'selection' => ['required', Rule::in(array_keys(DailyDisplaySetting::SELECTIONS))],
            'low_rating_below' => ['required', 'integer', 'min:1', 'max:100'],
            'recent_days' => ['required', 'integer', 'min:0', 'max:365'],
            'max_distance_km' => ['nullable', 'integer', 'min:1', 'max:500'],
            'after_done' => ['nullable', Rule::in(array_keys(DailyDisplaySetting::AFTER_DONE))], // 14-12-2026 (round 23)
        ], ['daily_limit.max' => 'At most 10 schools a day.'], self::SETTING_NAMES); // round 58 (L3): plain field names
        // 03-12-2026: the skip period is the Inspection Rules one, and weekly off days are on the Holiday Calendar
        // (both were duplicates here); posted skip_window / weekly_off are ignored
        foreach (['enabled', 'prefer_not_inspected', 'prefer_low_rating', 'prefer_issues', 'prefer_less_visited', 'carry_forward', 'skip_blocked'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }
        // 25-11-2026: the state default sets every level; a district (whoever saves it) only its Cluster / Block officers,
        // District / State officers there follow the state default (DailyDisplaySetting::forDistrict())
        $allowed = $districtId ? DailyDisplaySetting::DISTRICT_LEVELS : ['cluster', 'block', 'district', 'state'];
        $data['levels'] = array_values(array_intersect($allowed, $data['levels'] ?? []));
        $data['max_distance_km'] = $data['max_distance_km'] ?? null;
        $data['after_done'] = $data['after_done'] ?? 'continue';
        // V15: Skip and the notices are set once, by the State Administrator, for everyone
        if (! $districtId && $request->boolean('_alerts')) { // only the state form carries these (hidden _alerts)
            $data += $request->validate([
                'notify_time' => ['required', 'date_format:H:i'],
                'reminder_time' => ['required', 'date_format:H:i'],
            ], ['notify_time.date_format' => 'Enter the notice time as HH:MM, for example 18:00.', 'reminder_time.date_format' => 'Enter the reminder time as HH:MM, for example 14:00.'], self::SETTING_NAMES);
            foreach (['allow_skip', 'notify_enabled', 'reminder_enabled'] as $flag) {
                $data[$flag] = $request->boolean($flag);
            }
        }

        // 03-12-2026: weekly off days are on the Holiday Calendar (14-12-2026, round 31: the weekly_off column was dropped)
        $row = \Illuminate\Support\Facades\DB::transaction(function () use ($districtId, $data, $user) { // 04-12-2026: the settings row and its audit entry together
            $row = DailyDisplaySetting::updateOrCreate(['district_id' => $districtId], $data + ['updated_by' => $user->id]);
            AuditLogger::log('daily_settings_updated', $row, ['district_id' => $districtId] + $data);

            return $row;
        });
        $this->refreshLists($districtId); // V15 item 8: every list made already follows the change at once

        return back()->with('success', "Today's schools settings saved".($districtId ? ' for the district' : '').'. Lists already made for today and the next day follow at once (schools already visited, skipped, started or assigned stay; a list locked by a started inspection is not changed).');
    }

    /**
     * 14-12-2026 (round 23, user request "State Admin and District Programmer: generate Today's School List"): makes
     * today's lists now (App\Jobs\GenerateTodayLists). The State Admin picks every district or one; anyone else
     * (District Programmer) only their own district, whatever is posted.
     */
    public function generate(Request $request)
    {
        if (! DailyDisplaySetting::moduleOn()) {
            return back()->with('warning', "The Today's Schools module is off: turn it on first.");
        }
        $user = $request->user();
        if ($user->isStateAdmin()) {
            $data = $request->validate(['district_id' => ['nullable', 'integer', Rule::exists('districts', 'id')]]);
            $districtId = ! empty($data['district_id']) ? (int) $data['district_id'] : null;
        } else {
            $districtId = $this->calendar->districtOf($user);
            abort_unless($districtId, 403);
        }
        AuditLogger::log('daily_lists_generate_requested', null, ['district_id' => $districtId]);
        if (\App\Support\QueueWorker::workerAlive()) {
            \App\Jobs\GenerateTodayLists::dispatch($districtId, $user->id);
        } else {
            \App\Support\QueueWorker::allowLongRequest();
            \App\Jobs\GenerateTodayLists::dispatchAfterResponse($districtId, $user->id);
        }
        $where = $districtId ? District::find($districtId)?->label : 'every district';

        return back()->with('success', "Today's lists are being made for {$where}. Lists already made stay as they are; refresh in a minute to see the count.");
    }

    /**
     * V15 item 8 / V16 (27-11-2026): bring the lists in line with new settings. With a queue worker running the job is
     * queued; without one it runs right after this response is sent, so the change still reaches everyone at once.
     */
    private function refreshLists(?int $districtId): void
    {
        if (\App\Support\QueueWorker::workerAlive()) {
            \App\Jobs\RefreshDailyLists::dispatch($districtId);

            return;
        }
        \App\Support\QueueWorker::allowLongRequest();
        \App\Jobs\RefreshDailyLists::dispatchAfterResponse($districtId);
    }

    /** Round 58 (L3): the settings fields in the messages. */
    private const SETTING_NAMES = [
        'daily_limit' => 'daily limit', 'selection' => 'way of choosing schools', 'low_rating_below' => 'low rating mark',
        'recent_days' => 'recently inspected days', 'max_distance_km' => 'maximum distance (km)', 'after_done' => 'after every school is done',
        'notify_time' => 'next-day notice time', 'reminder_time' => 'reminder time',
    ];

    /** Round 58 (test report M2): ?date= as Y-m-d, or null (bad text no longer gives a server error). */
    private function dateParam(Request $request): ?Carbon
    {
        $v = (string) $request->query('date', '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return null;
        }
        try {
            $d = Carbon::createFromFormat('!Y-m-d', $v);

            return $d && $d->format('Y-m-d') === $v ? $d : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Active officers below the user in their area (not the user). */
    private function subordinates(User $user)
    {
        return $this->officers->officersFor($user)->where('id', '!=', $user->id)->values();
    }
}
