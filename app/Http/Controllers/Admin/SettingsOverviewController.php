<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CalendarSetting;
use App\Models\DailyDisplaySetting;
use App\Models\Holiday;
use App\Models\InspectionStartSetting;
use App\Models\RatingScheme;
use App\Models\SchoolDisplaySetting;
use App\Services\AuditLogger;
use App\Services\TestDataCleaner;
use App\Support\SettingState;
use App\Support\StartRadius;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 03-12-2026: Admin Settings → Settings Overview (State Admin). One card per settings page: what it controls in plain
 * words, its key current values and an Open button, so the State Admin sees every setting in one place. Read only.
 */
class SettingsOverviewController extends Controller
{
    public function index()
    {
        $rules = InspectionStartSetting::current();
        $near = SchoolDisplaySetting::current();
        $today = DailyDisplaySetting::state();
        $levels = ['cluster' => 'Cluster', 'block' => 'Block', 'district' => 'District', 'state' => 'State'];
        $scheme = RatingScheme::where('is_active', true)->latest('id')->first();
        $year = today()->year;
        $vc = \App\Models\VideoCallSetting::current();

        $cards = [
            [
                'title' => 'Inspection Rules', 'icon' => 'bi-shield-lock', 'route' => 'admin.inspection-rules',
                'text' => 'Repeat inspections, different levels, distance from the school.',
                'values' => [
                    'Block after a submission' => InspectionStartSetting::WINDOWS[$rules->repeat_window] ?? $rules->repeat_window,
                    'Different levels, same day' => SettingState::pill((bool) $rules->cross_level),
                    'Only near the school' => SettingState::pill((bool) $near->radius_check, 'onoff', StartRadius::bypassed() ? 'off for local testing' : StartRadius::fmt($near->radius_m)),
                ],
            ],
            [
                'title' => 'Today\'s Schools Settings', 'icon' => 'bi-signpost-split', 'route' => 'today.settings',
                'text' => 'The daily list of schools for each officer.',
                'values' => [
                    'Module' => SettingState::pill(DailyDisplaySetting::moduleOn(), 'enable'),
                    'Schools a day' => (string) $today->daily_limit,
                    'Officers' => collect($today->levels ?? [])->map(fn ($l) => $levels[$l] ?? $l)->implode(', ') ?: 'None',
                    'Districts with their own setting' => (string) DailyDisplaySetting::whereNotNull('district_id')->count(),
                ],
            ],
            [
                'title' => 'Holiday Calendar', 'icon' => 'bi-calendar-heart', 'route' => 'holidays.index',
                'text' => 'Holidays and weekly off days.',
                'values' => [
                    'Weekly off days' => CalendarSetting::current()->label(),
                    'State holidays in '.$year => (string) Holiday::whereNull('district_id')->whereBetween('date', ["$year-01-01", "$year-12-31"])->count(),
                ],
            ],
            [
                // 09-12-2026
                'title' => 'Video Call Settings', 'icon' => 'bi-camera-video', 'route' => 'admin.video-call-settings',
                'text' => 'VSK ↔ CRCC video calls.',
                'values' => [
                    'Jitsi server' => preg_replace('#^https://#', '', $vc->jitsiBase()),
                    'Platform chosen first' => \App\Models\VskCall::PLATFORMS[$vc->default_platform] ?? $vc->default_platform,
                    'Low bandwidth' => SettingState::pill((bool) $vc->low_bandwidth, 'onoff', $vc->max_height.'p'),
                    'Call highlight near the school' => SettingState::pill($vc->nearRadius() !== null, 'onoff', ($vc->near_radius_m ?? \App\Models\VideoCallSetting::NEAR_DEFAULT).' m'),
                ],
            ],
            [
                // 10-12-2026
                'title' => 'Session & Office Hours', 'icon' => 'bi-hourglass-split', 'route' => 'admin.session-settings',
                'text' => 'Sign-out when idle; office hours for calls and location.',
                'values' => [
                    'Sign-out when idle' => SettingState::pill((bool) ($ss = \App\Models\SessionSetting::current())->idle_logout, 'onoff', $ss->idle_minutes.' min'),
                    'Office hours' => SettingState::pill((bool) $ss->office_hours, 'onoff', \App\Models\SessionSetting::officeLabel()),
                    'Location asked at sign-in' => SettingState::pill((bool) $ss->location_prompt, 'onoff'),
                ],
            ],
            [
                'title' => 'Rating Settings', 'icon' => 'bi-star-half', 'route' => 'admin.rating.index',
                'text' => 'How inspections are scored and banded.',
                'values' => ['Scheme in use' => $scheme ? 'Version '.$scheme->version.($scheme->name ? ' · '.$scheme->name : '') : 'Not set'],
            ],
            [
                'title' => 'Login Monitoring', 'icon' => 'bi-person-lock', 'route' => 'admin.login-report.index',
                'text' => 'Sign-ins, failed sign-ins, locked accounts.',
                'values' => [],
            ],
            [
                'title' => 'Audit Log', 'icon' => 'bi-shield-check', 'route' => 'admin.audit.index',
                'text' => 'Every important action, with Excel archive.',
                'values' => ['Kept online' => (int) config('inspection.audit_retention_days', 30).' days'],
            ],
        ];
        if (TestDataCleaner::enabled()) {
            $cards[] = ['title' => 'Clean Test Data', 'icon' => 'bi-trash3', 'route' => 'admin.test-data.index',
                'text' => 'Local test server only.', 'values' => []];
        }

        return view('admin.settings-overview', ['cards' => $cards, 'schedulesOn' => InspectionStartSetting::schedulesOn()]);
    }

    /** 08-12-2026: the State Admin shows or hides the Inspection Schedules module for every user (off by default). */
    public function schedules(Request $request)
    {
        $on = $request->boolean('schedules_enabled');
        DB::transaction(function () use ($on, $request) {
            $setting = InspectionStartSetting::current();
            $setting->update(['schedules_enabled' => $on, 'updated_by' => $request->user()->id]);
            AuditLogger::log('schedules_module_switched', $setting, ['enabled' => $on]);
        });

        return back()->with('success', 'Inspection Schedules module '.($on ? 'enabled.' : 'disabled.'));
    }
}
