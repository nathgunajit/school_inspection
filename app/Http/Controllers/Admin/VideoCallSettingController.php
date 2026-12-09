<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\VideoCallSetting;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * 09-12-2026 (user request "Jitsi low bandwidth not working properly, waiting time high; default low bandwidth"):
 * Admin Settings → Video Call Settings (State Admin). The Jitsi server (one without host sign-in, so nobody waits; later
 * the SSA's own server), the platform chosen first in the booking forms and the low-bandwidth settings of every link.
 */
class VideoCallSettingController extends Controller
{
    public function edit()
    {
        $s = VideoCallSetting::current();

        return view('admin.video-call-settings', ['setting' => $s->exists ? $s->load('updater:id,name') : $s]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'jitsi_base' => ['required', 'string', 'max:200', 'regex:#^https://[a-z0-9.-]+(:\d+)?(/[A-Za-z0-9._~-]+)*/?$#i'],
            'default_platform' => ['required', Rule::in(array_keys(\App\Models\VskCall::PLATFORMS))],
            'max_height' => ['required', 'integer', Rule::in(array_keys(VideoCallSetting::HEIGHTS))],
        ], ['jitsi_base.regex' => 'Enter the Jitsi server address, starting with https:// (for example https://meet.ffmuc.net).']);
        $data['jitsi_base'] = rtrim(strtolower($data['jitsi_base']), '/');
        $data['low_bandwidth'] = $request->boolean('low_bandwidth');
        $data['start_audio_only'] = $request->boolean('start_audio_only');

        DB::transaction(function () use ($data, $request) {
            $s = VideoCallSetting::current();
            $old = $s->only(array_keys($data));
            $s->fill($data + ['updated_by' => $request->user()->id])->save(); // the first save stores the row
            AuditLogger::log('video_call_settings_updated', $s, ['old' => $old, 'new' => $data]);
        });

        return back()->with('success', 'Video call settings saved. New and open calls use them from the next Join.');
    }
}
