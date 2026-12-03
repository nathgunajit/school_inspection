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
 * 03-12-2026: Admin Settings cleaned up: a Settings Overview (State Admin), duplicates merged (weekly off days only on the
 * Holiday Calendar; the Today's Schools skip period and the Coverage Settings distance follow Inspection Rules).
 */
class SettingsOverviewTest extends TestCase
{
    public function test_the_overview_shows_every_settings_page_with_its_values(): void
    {
        $admin = $this->admin();
        $page = $this->actingAs($admin)->get(route('admin.settings'))->assertOk()
            ->assertSeeInOrder(['Inspection Rules', 'Today\'s Schools Settings', 'Holiday Calendar', 'Rating Settings', 'Login Monitoring', 'Audit Log'])
            ->assertSee('Block after a submission')->assertSee('This calendar month')->assertSee('Weekly off days')
            ->assertSee(route('admin.inspection-rules'), false)->assertSee(route('holidays.index'), false)
            ->assertDontSee('Coverage Settings');
        $this->assertGreaterThanOrEqual(6, count($page->viewData('cards')));

        // the sidebar: overview first, Login Monitoring back, no Coverage Settings
        $this->get(route('dashboard'))->assertSeeInOrder([route('admin.settings'), route('admin.inspection-rules'), route('today.settings'), route('admin.rating.index'), route('admin.login-report.index'), route('admin.audit.index')], false)
            ->assertDontSee('Coverage Settings');

        $this->actingAs($this->officer(UserLevel::District, Cluster::orderBy('id')->first()))->get(route('admin.settings'))->assertForbidden();
    }

    public function test_weekly_off_days_are_one_setting_on_the_holiday_calendar(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('holidays.index'))->assertOk()->assertSee('Save weekly off days')->assertSee('name="weekly_off[]"', false);
        $this->get(route('today.settings'))->assertOk()->assertDontSee('name="weekly_off[]"', false)->assertSee('Holiday Calendar');

        $this->put(route('holidays.weekly-off'), ['weekly_off' => [0, 6]])->assertRedirect()->assertSessionHas('success', 'Weekly off days saved: Sunday, Saturday.');
        $this->assertSame([0, 6], CalendarSetting::current()->fresh()->weekly_off);
        $calendar = app(HolidayCalendar::class);
        $this->assertSame([0, 6], $calendar->weeklyOff([1])); // the old per-setting override is ignored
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
