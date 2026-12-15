<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\AuditLog;
use App\Models\CalendarSetting;
use App\Models\Cluster;
use App\Services\HolidayCalendar;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 03-12-2026: Admin Settings cleaned up (14-12-2026, round 31: the Settings Overview page removed), duplicates merged (weekly off days only on the
 * Holiday Calendar; the Today's Schools skip period and the Coverage Settings distance follow Inspection Rules).
 */
class SettingsOverviewTest extends TestCase
{
    /** 14-12-2026 (round 31, user request): the Settings Overview page is gone (it repeated the sidebar list). */
    public function test_there_is_no_settings_overview_page(): void
    {
        $this->actingAs($this->admin())->get('/admin/settings')->assertNotFound();
        $this->get(route('dashboard'))->assertDontSee('Settings Overview')
            ->assertSeeInOrder([route('admin.inspection-rules'), route('today.settings'), route('admin.rating.index'), route('admin.login-report.index'), route('admin.audit.index')], false);
    }

    public function test_weekly_off_days_are_one_setting_on_the_holiday_calendar(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('holidays.index'))->assertOk()->assertSee('Save weekly off days')->assertSee('name="weekly_off[]"', false);
        $this->get(route('today.settings'))->assertOk()->assertDontSee('name="weekly_off[]"', false)->assertSee('Holiday Calendar');

        $this->put(route('holidays.weekly-off'), ['weekly_off' => [0, 6]])->assertRedirect()->assertSessionHas('success', 'Weekly off days saved: Sunday, Saturday.');
        $this->assertSame([0, 6], CalendarSetting::current()->fresh()->weekly_off);
        $calendar = app(HolidayCalendar::class);
        $this->assertSame([0, 6], $calendar->weeklyOff());
        $saturday = Carbon::parse('2026-12-05');
        $this->assertFalse($calendar->isWorkingDay($saturday, null));
        $this->assertTrue(AuditLog::where('action', 'weekly_off_updated')->exists());

        // none is allowed, all seven is not
        $this->put(route('holidays.weekly-off'), [])->assertSessionHasNoErrors();
        $this->assertSame([], CalendarSetting::current()->fresh()->weekly_off);
        $this->put(route('holidays.weekly-off'), ['weekly_off' => [0, 1, 2, 3, 4, 5, 6]])->assertSessionHasErrors('weekly_off');

        // only the State Admin
        $dp = $this->districtProgrammer(Cluster::orderBy('id')->first());
        $this->actingAs($dp)->put(route('holidays.weekly-off'), ['weekly_off' => [0]])->assertForbidden();
        $this->get(route('holidays.index'))->assertOk()->assertDontSee('Save weekly off days');
    }
}
