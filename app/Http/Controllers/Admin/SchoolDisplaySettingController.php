<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SchoolDisplaySetting;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

/**
 * 03-12-2026: Admin Settings → School Display Settings (State Admin only, route group can:state_admin).
 * On / Off and the radius for "a school opens on + New inspection and an inspection starts only near the school"
 * (App\Support\StartRadius). The Coverage settings radius is for the coverage report only.
 */
class SchoolDisplaySettingController extends Controller
{
    public function edit()
    {
        return view('admin.school-display', ['setting' => SchoolDisplaySetting::current()->load('updater:id,name')]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'radius_m' => ['required', 'integer', 'min:'.SchoolDisplaySetting::MIN_RADIUS, 'max:'.SchoolDisplaySetting::MAX_RADIUS],
        ], ['radius_m.min' => 'The radius must be at least '.SchoolDisplaySetting::MIN_RADIUS.' m.', 'radius_m.max' => 'The radius can be at most '.SchoolDisplaySetting::MAX_RADIUS.' m.']);
        $data['radius_check'] = $request->boolean('radius_check');

        $row = SchoolDisplaySetting::current();
        $old = $row->only(['radius_check', 'radius_m']);
        $row->update($data + ['updated_by' => $request->user()->id]);
        AuditLogger::log('school_display_updated', $row, ['old' => $old, 'new' => $data]);

        return back()->with('success', 'School display settings saved. '.$row->sentence());
    }
}
