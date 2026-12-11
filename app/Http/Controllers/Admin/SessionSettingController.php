<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SessionSetting;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 10-12-2026: Admin Settings → Session & Office Hours (State Admin only, route group can:state_admin).
 * Sign-out after N minutes without activity (every user, IdleLogout) and the office hours (video calls, the CRCC's
 * location, the location request at sign-in). Audited session_settings_updated with the old and new values.
 */
class SessionSettingController extends Controller
{
    public function edit()
    {
        return view('admin.session-settings', ['setting' => SessionSetting::query()->with('updater:id,name')->first() ?? SessionSetting::current()]);
    }

    public function update(Request $request)
    {
        $on = $request->boolean('office_hours');
        $data = $request->validate([
            'idle_minutes' => ['nullable', 'integer', 'min:'.SessionSetting::IDLE_MIN, 'max:'.SessionSetting::IDLE_MAX],
            'office_start' => [$on ? 'required' : 'nullable', 'date_format:H:i'],
            'office_end' => [$on ? 'required' : 'nullable', 'date_format:H:i', $on ? 'after:office_start' : 'nullable'],
        ], [
            'idle_minutes.min' => 'At least '.SessionSetting::IDLE_MIN.' minutes.', 'idle_minutes.max' => 'At most '.SessionSetting::IDLE_MAX.' minutes.',
            'office_end.after' => 'The office hours must end after they start.',
        ]);
        $row = SessionSetting::query()->first() ?? SessionSetting::create(SessionSetting::DEFAULTS);
        $new = [
            'idle_logout' => $request->boolean('idle_logout'),
            'idle_minutes' => (int) ($data['idle_minutes'] ?? $row->idle_minutes),
            'office_hours' => $on,
            'office_start' => $data['office_start'] ?? $row->office_start,
            'office_end' => $data['office_end'] ?? $row->office_end,
            'location_prompt' => $request->boolean('location_prompt'),
        ];
        $old = $row->only(array_keys($new));
        DB::transaction(function () use ($row, $new, $old, $request) {
            $row->update($new + ['updated_by' => $request->user()->id]);
            AuditLogger::log('session_settings_updated', $row, ['old' => $old, 'new' => $new]);
        });

        return back()->with('success', 'Session & Office Hours saved.');
    }
}
