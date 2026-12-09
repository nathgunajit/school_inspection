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
                'text' => 'When a school can be inspected again, whether different levels may inspect it the same day, and how close an officer must be to open and start an inspection.',
                'values' => [
                    'Block after a submission' => InspectionStartSetting::WINDOWS[$rules->repeat_window] ?? $rules->repeat_window,
                    'Different levels, same day' => $rules->cross_level ? 'Allowed' : 'Not allowed',
                    'Only near the school' => $near->radius_check ? 'On' : 'Off',
                    'Radius' => StartRadius::fmt($near->radius_m),
                ],
            ],
            [
                'title' => 'Today\'s Schools Settings', 'icon' => 'bi-signpost-split', 'route' => 'today.settings',
                'text' => 'The daily list of schools each officer is asked to visit: who gets it, how many a day, how schools are picked, Skip and the alerts. A district can have its own list settings.',
                'values' => [
                    'Module' => DailyDisplaySetting::moduleOn() ? 'On' : 'Off',
                    'Schools a day' => (string) $today->daily_limit,
                    'Officers' => collect($today->levels ?? [])->map(fn ($l) => $levels[$l] ?? $l)->implode(', ') ?: 'None',
                    'Districts with their own setting' => (string) DailyDisplaySetting::whereNotNull('district_id')->count(),
                ],
            ],
            [
                'title' => 'Holiday Calendar', 'icon' => 'bi-calendar-heart', 'route' => 'holidays.index',
                'text' => 'State and district holidays and the weekly off days. No Today\'s Schools list, plan or alert is made on these days.',
                'values' => [
                    'Weekly off days' => CalendarSetting::current()->label(),
                    'State holidays in '.$year => (string) Holiday::whereNull('district_id')->whereBetween('date', ["$year-01-01", "$year-12-31"])->count(),
                ],
            ],
            [
                // 09-12-2026
                'title' => 'Video Call Settings', 'icon' => 'bi-camera-video', 'route' => 'admin.video-call-settings',
                'text' => 'VSK ↔ CRCC video calls: the Jitsi server (one without host sign-in, so nobody waits), the platform chosen first and the low-bandwidth settings.',
                'values' => [
                    'Jitsi server' => preg_replace('#^https://#', '', $vc->jitsiBase()),
                    'Platform chosen first' => \App\Models\VskCall::PLATFORMS[$vc->default_platform] ?? $vc->default_platform,
                    'Low bandwidth' => $vc->low_bandwidth ? 'On · '.$vc->max_height.'p' : 'Off',
                ],
            ],
            [
                'title' => 'Rating Settings', 'icon' => 'bi-star-half', 'route' => 'admin.rating.index',
                'text' => 'How a submitted inspection is scored and which band (Good, Average…) it gets. Saving makes a new version; older ratings keep theirs.',
                'values' => ['Scheme in use' => $scheme ? 'Version '.$scheme->version.($scheme->name ? ' · '.$scheme->name : '') : 'Not set'],
            ],
            [
                'title' => 'Login Monitoring', 'icon' => 'bi-person-lock', 'route' => 'admin.login-report.index',
                'text' => 'Who signed in and when, failed sign-ins and locked accounts. Read only.',
                'values' => [],
            ],
            [
                'title' => 'Audit Log', 'icon' => 'bi-shield-check', 'route' => 'admin.audit.index',
                'text' => 'Every important action (settings changes, approvals, unlocks, downloads). Read only; older entries are moved to an Excel archive.',
                'values' => ['Kept online' => (int) config('inspection.audit_retention_days', 30).' days'],
            ],
        ];
        if (TestDataCleaner::enabled()) {
            $cards[] = ['title' => 'Clean Test Data', 'icon' => 'bi-trash3', 'route' => 'admin.test-data.index',
                'text' => 'Local test server only: delete test inspections, plans and logs.', 'values' => []];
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

        return back()->with('success', $on
            ? 'Inspection Schedules is on: officers who plan inspections see the menu item, the dashboard link and their plans.'
            : 'Inspection Schedules is off: the menu item, dashboard link and plan pages are hidden from every user.');
    }
}
