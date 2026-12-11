<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\VideoCallSetting;
use App\Services\AuditLogger;
use App\Services\GoogleMeetService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
        ], ['jitsi_base.regex' => 'Enter the Jitsi server address, starting with https:// (for example https://meet.element.io).']);
        $data['jitsi_base'] = rtrim(strtolower($data['jitsi_base']), '/');
        $data['low_bandwidth'] = $request->boolean('low_bandwidth');
        $data['start_audio_only'] = $request->boolean('start_audio_only');
        // 10-12-2026 (user request "online and within 100 m → highlight the call; the metres set in the settings"): the radius
        // is greyed out (not sent) while the highlight is Off, so the saved value is kept
        $data['near_highlight'] = $request->boolean('near_highlight');
        if ($data['near_highlight']) {
            $data += $request->validate(['near_radius_m' => ['required', 'integer', 'min:'.VideoCallSetting::NEAR_MIN, 'max:'.VideoCallSetting::NEAR_MAX]],
                ['near_radius_m.min' => 'At least '.VideoCallSetting::NEAR_MIN.' m.', 'near_radius_m.max' => 'At most '.VideoCallSetting::NEAR_MAX.' m.']);
        }
        // 09-12-2026 (user request "the video call inside the page"): a new server, or "Check again", checks whether it
        // lets the call show inside the verify form (outside the transaction: no database lock waits on the network)
        $current = VideoCallSetting::current();
        if ($request->input('action') === 'recheck' || $data['jitsi_base'] !== $current->jitsiBase() || $current->jitsi_checked_at === null) {
            $data['jitsi_embeddable'] = \App\Support\FrameCheck::allows($data['jitsi_base']);
            $data['jitsi_checked_at'] = now();
        }

        DB::transaction(function () use ($data, $request) {
            $s = VideoCallSetting::current();
            $old = $s->only(array_keys($data));
            $s->fill($data + ['updated_by' => $request->user()->id])->save(); // the first save stores the row
            AuditLogger::log('video_call_settings_updated', $s, ['old' => $old, 'new' => $data]);
        });

        $embed = array_key_exists('jitsi_embeddable', $data) ? match ($data['jitsi_embeddable']) {
            true => ' This server lets the call show inside the verify form.',
            false => ' This server does not allow embedding: the call opens in a side window.',
            null => ' The server could not be reached to check embedding.',
        } : '';

        return back()->with('success', 'Video call settings saved. New and open calls use them from the next Join.'.$embed);
    }

    /** 09-12-2026: the Google Cloud OAuth client (Web application). A new client ID forgets the connected account. */
    public function googleClient(Request $request)
    {
        $s = VideoCallSetting::current();
        $data = $request->validate([
            'google_client_id' => ['required', 'string', 'max:200', 'regex:/^[0-9A-Za-z._-]+\.apps\.googleusercontent\.com$/'],
            'google_client_secret' => [$s->google_client_secret ? 'nullable' : 'required', 'string', 'max:200'],
        ], ['google_client_id.regex' => 'The client ID ends with .apps.googleusercontent.com (Google Cloud → APIs & Services → Credentials).']);
        $changed = $data['google_client_id'] !== $s->google_client_id;
        $fill = ['google_client_id' => trim($data['google_client_id']), 'updated_by' => $request->user()->id];
        if (filled($data['google_client_secret'] ?? null)) {
            $fill['google_client_secret'] = trim($data['google_client_secret']);
        }
        if ($changed) {
            $fill += ['google_refresh_token' => null, 'google_account' => null, 'google_connected_at' => null];
        }

        DB::transaction(function () use ($s, $fill, $changed) {
            $s->fill($fill)->save();
            AuditLogger::log('google_meet_client_saved', $s, ['client_id' => $fill['google_client_id'], 'secret_changed' => isset($fill['google_client_secret']), 'disconnected' => $changed]);
        });
        if ($changed) {
            Cache::forget(GoogleMeetService::TOKEN_CACHE_KEY);
        }

        return back()->with('success', 'Google OAuth client saved. Now press "Connect Google account".');
    }

    /** Off to Google's consent screen (the state token comes back on the callback). */
    public function googleConnect(Request $request, GoogleMeetService $google)
    {
        abort_unless($google->configured(), 422, 'Save the Google OAuth client first.');
        $state = Str::random(40);
        $request->session()->put('google_meet_state', $state);

        return redirect()->away($google->authUrl($state));
    }

    public function googleCallback(Request $request, GoogleMeetService $google)
    {
        $expected = $request->session()->pull('google_meet_state');
        if (! is_string($expected) || ! hash_equals($expected, (string) $request->query('state'))) {
            return redirect()->route('admin.video-call-settings')->with('error', 'The Google sign-in could not be checked. Please press "Connect Google account" again.');
        }
        if ($request->filled('error') || ! $request->filled('code')) {
            return redirect()->route('admin.video-call-settings')->with('error', 'Google account not connected ('.mb_substr((string) $request->query('error', 'no code'), 0, 80).').');
        }
        try {
            $got = $google->exchangeCode((string) $request->query('code'));
        } catch (\RuntimeException $e) {
            return redirect()->route('admin.video-call-settings')->with('error', $e->getMessage());
        }

        DB::transaction(function () use ($got, $request) {
            $s = VideoCallSetting::current();
            $s->fill(['google_refresh_token' => $got['refresh_token'], 'google_account' => $got['account'], 'google_connected_at' => now(),
                'updated_by' => $request->user()->id])->save();
            AuditLogger::log('google_meet_connected', $s, ['account' => $got['account']]);
        });

        return redirect()->route('admin.video-call-settings')->with('success', 'Google account connected'.($got['account'] ? ' ('.$got['account'].')' : '').'. Google Meet links are now made automatically.');
    }

    public function googleDisconnect(Request $request, GoogleMeetService $google)
    {
        $google->revoke();
        DB::transaction(function () use ($request) {
            $s = VideoCallSetting::current();
            $account = $s->google_account;
            $s->fill(['google_refresh_token' => null, 'google_account' => null, 'google_connected_at' => null, 'updated_by' => $request->user()->id])->save();
            AuditLogger::log('google_meet_disconnected', $s, ['account' => $account]);
        });

        return back()->with('success', 'Google account disconnected. Google Meet calls need a pasted link again.');
    }
}
