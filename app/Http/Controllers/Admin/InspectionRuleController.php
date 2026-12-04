<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InspectionStartSetting;
use App\Models\SchoolDisplaySetting;
use App\Services\AuditLogger;
use App\Support\StartRadius;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * 26-11-2026: Admin Settings → Inspection Rules (State Admin only, route group can:state_admin).
 * How long a school stays blocked for officers of the same level after a submitted inspection, and whether
 * officers of different levels may inspect the same school on the same day. Read by InspectionStartGuard
 * and ScheduleService::blockedSchools() (plans and Today's Schools).
 * 03-12-2026: the near-the-school rule (On / Off and the radius, SchoolDisplaySetting, read by StartRadius) is set here
 * too (the separate School Display Settings page is merged in; no env override), and the page lists every inspection
 * rule point by point with its current value and default (rules()).
 */
class InspectionRuleController extends Controller
{
    /** The defaults of the settable rules (what a fresh installation starts with). */
    public const DEFAULTS = ['repeat_window' => 'month', 'cross_level' => true, 'radius_check' => true, 'radius_m' => 500];

    public function edit()
    {
        $setting = InspectionStartSetting::current()->load('updater:id,name');
        $display = SchoolDisplaySetting::current()->load('updater:id,name');

        return view('admin.inspection-rules', [
            'setting' => $setting,
            'display' => $display,
            'rules' => self::rules($setting, $display),
            // what each window means today, for the help text and the live summary
            'examples' => collect(InspectionStartSetting::WINDOWS)->keys()->mapWithKeys(function ($w) {
                $s = new InspectionStartSetting(['repeat_window' => $w]);
                $win = $s->window(today());

                return [$w => $win ? ($win[0]->isSameDay($win[1]) ? $win[0]->format('d M Y') : $win[0]->format('d M').' – '.$win[1]->format('d M Y'))
                    .'; open again from '.$s->reopensOn(today())->format('d M Y') : null];
            })->all(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'repeat_window' => ['required', Rule::in(array_keys(InspectionStartSetting::WINDOWS))],
            // 03-12-2026: kept as it is when not sent
            'radius_m' => ['nullable', 'integer', 'min:'.SchoolDisplaySetting::MIN_RADIUS, 'max:'.SchoolDisplaySetting::MAX_RADIUS],
        ], ['radius_m.min' => 'The radius must be at least '.SchoolDisplaySetting::MIN_RADIUS.' m.', 'radius_m.max' => 'The radius can be at most '.SchoolDisplaySetting::MAX_RADIUS.' m.']);
        $rules = ['repeat_window' => $data['repeat_window'], 'cross_level' => $request->boolean('cross_level')];

        $row = InspectionStartSetting::current();
        $display = SchoolDisplaySetting::current();
        $near = ['radius_check' => $request->boolean('radius_check'), 'radius_m' => (int) ($data['radius_m'] ?? $display->radius_m)];
        $old = $row->only(['repeat_window', 'cross_level']) + $display->only(['radius_check', 'radius_m']);
        \Illuminate\Support\Facades\DB::transaction(function () use ($row, $display, $rules, $near, $old, $request) { // 04-12-2026: both settings rows and the audit entry together
            $row->update($rules + ['updated_by' => $request->user()->id]);
            $display->update($near + ['updated_by' => $request->user()->id]);
            AuditLogger::log('inspection_rules_updated', $row, ['old' => $old, 'new' => $rules + $near]);
        });

        return back()->with('success', 'Inspection rules saved. '.self::sentence($row).' '.$display->sentence());
    }

    /** The rules as plain sentences (page summary and success message). */
    public static function sentence(InspectionStartSetting $s): string
    {
        $repeat = match ($s->repeat_window) {
            'none' => 'After an inspection is submitted, another officer of the same level may inspect the school again at once.',
            'day' => 'After an inspection is submitted, other officers of the same level may inspect the school again from the next day.',
            'week' => 'After an inspection is submitted, other officers of the same level may inspect the school again from the next Monday.',
            default => 'After an inspection is submitted, other officers of the same level may inspect the school again from the 1st of next month.',
        };

        return $repeat.' '.($s->cross_level
            ? 'Officers of different levels (Cluster, Block, District) may inspect the same school, even on the same day.'
            : 'Officers of different levels may not inspect the same school on the same day.');
    }

    /**
     * 03-12-2026: every inspection rule, point by point, for the admin to read: the settable ones with the current value
     * and the default, then the fixed ones. [title, now, default, text, fixed]
     */
    public static function rules(InspectionStartSetting $s, SchoolDisplaySetting $d): array
    {
        $win = fn (string $k) => InspectionStartSetting::WINDOWS[$k] ?? $k;
        $onOff = fn (bool $v) => $v ? 'On' : 'Off';
        $allowed = fn (bool $v) => $v ? 'Allowed' : 'Not allowed';
        $def = self::DEFAULTS;
        $set = fn ($title, $now, $default, $text) => compact('title', 'now', 'default', 'text') + ['fixed' => false];
        $fixed = fn ($title, $text) => ['title' => $title, 'now' => null, 'default' => null, 'text' => $text, 'fixed' => true];

        return [
            $set('Block after a submitted inspection (same level)', $win($s->repeat_window), $win($def['repeat_window']),
                'After an officer submits an inspection of a school, other officers of the same level cannot start a new one there until this period ends. None = no block.'),
            $set('Officers of different levels on the same day', $allowed($s->cross_level), $allowed($def['cross_level']),
                'Allowed: Cluster, Block and District officers may inspect the same school, even the same day. Not allowed: another level\'s inspection today blocks the school for the rest of the day.'),
            $set('Open schools and start inspections only near the school', $onOff($d->radius_check), $onOff($def['radius_check']),
                'On: a school opens on "+ New inspection", and an inspection starts, only within the radius below. Off: from anywhere.'),
            $set('Radius around the school', StartRadius::fmt($d->radius_m), StartRadius::fmt($def['radius_m']),
                'How close the officer must be to the school (GPS) while the rule above is on.'),
            $fixed('One inspection per officer, per school, per day', 'An officer cannot start a second inspection of the same school on the same day.'),
            $fixed('An own draft always reopens', 'An officer\'s own open draft (any date) is reopened from anywhere, never duplicated.'),
            $fixed('Another officer\'s draft blocks', 'An open draft by another officer of the same level blocks the school until it is submitted or cancelled.'),
            $fixed('Cancelled inspections never block', 'A cancelled inspection does not block anyone.'),
            $fixed('Old drafts expire', 'Drafts older than '.(int) config('inspection.draft_expiry_days', 7).' days are cancelled automatically.'),
            $fixed('Submitted inspections are locked', 'Only the State Administrator can unlock a submitted inspection, with a reason; every unlock is in the audit log.'),
            $fixed('Schools without a map location', 'While the near-school rule is on, a school without a map location cannot be opened or started from "+ New inspection" or the school page (its distance cannot be checked).'),
            $fixed('Today\'s Schools', 'Schools on the officer\'s Today\'s Schools list open and start from the Today\'s Schools page from anywhere (when that module is on).'),
            $fixed('Server time', 'The inspection date and time come from the server clock, not the phone.'),
            $fixed('Blocked starts are recorded', 'Every start refused by these rules is recorded in the audit log.'),
        ];
    }
}
