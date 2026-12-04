<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\AuditLog;
use App\Models\Cluster;
use App\Models\DailyDisplaySetting;
use App\Models\DailySchoolList;
use App\Models\Inspection;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** 01-12-2026: the State Admin's master switch for the whole Today's Schools module. */
class TodayModuleSwitchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\CalendarSetting::current()->update(['weekly_off' => []]);
    }

    private function switchTo(bool $on)
    {
        return $this->actingAs($this->admin())->put(route('today.module'), ['module_enabled' => $on ? '1' : '0']);
    }

    public function test_only_the_state_admin_switches_it_and_it_is_audited(): void
    {
        $this->actingAs($this->admin())->get(route('today.settings'))->assertOk()
            ->assertSee("Today's Schools module", false)->assertSee('name="module_enabled"', false);

        $this->switchTo(false)->assertRedirect()->assertSessionHas('success');
        $this->assertFalse(DailyDisplaySetting::state()->module_enabled);
        $this->assertSame(false, AuditLog::where('action', 'today_module_switched')->latest('id')->first()->meta['enabled']);

        $dp = $this->districtProgrammer();
        $this->actingAs($dp)->put(route('today.module'), ['module_enabled' => '1'])->assertForbidden();
        $this->actingAs($dp)->get(route('today.settings'))->assertOk()->assertDontSee('name="module_enabled"', false)
            ->assertSee('Only the State Administrator can turn it on.');
        $this->actingAs($this->officer(UserLevel::Cluster))->put(route('today.module'), ['module_enabled' => '1'])->assertForbidden();
        $this->assertFalse(DailyDisplaySetting::state()->module_enabled);
    }

    /** 04-12-2026: the State Admin has no Today's Schools list: no menu item, link or card; the page opens the settings. */
    public function test_state_admin_has_no_todays_schools_list(): void
    {
        $link = 'href="'.route('today.index').'"'; // exact: /today/settings and /today/assign share the prefix
        $admin = $this->admin();
        $crcc = $this->officer(UserLevel::Cluster, Cluster::orderBy('id')->first()); // Assign needs an officer to assign to

        $dash = $this->actingAs($admin)->get(route('dashboard'))->assertOk();
        $this->assertStringNotContainsString($link, $dash->getContent());
        $dash->assertDontSee("Today's schools", false);

        $this->get(route('today.index'))->assertRedirect(route('today.settings'))->assertSessionHas('info');
        $this->assertSame(0, DailySchoolList::where('officer_id', $admin->id)->count(), 'no list is made');
        $this->get(route('today.settings'))->assertOk()->assertSee('data-today-assign', false)->assertSee(route('today.assign'), false);
        $this->get(route('today.assign'))->assertOk();

        // an inspecting officer keeps it; a District Programmer sees no Assign button on the settings
        $this->assertStringContainsString($link, $this->actingAs($crcc)->get(route('dashboard'))->assertOk()->getContent());
        $this->get(route('today.index'))->assertOk();
        $this->actingAs($this->districtProgrammer())->get(route('today.settings'))->assertOk()->assertDontSee('data-today-assign', false);
    }

    public function test_off_hides_the_module_and_stops_lists_alerts_and_the_exemption(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $this->switchTo(false);

        $this->actingAs($crcc)->get(route('dashboard'))->assertOk()
            ->assertDontSee(route('today.index'), false)->assertDontSee("Today's schools", false);
        $this->get(route('today.index'))->assertNotFound();
        $this->assertSame(0, DailySchoolList::where('officer_id', $crcc->id)->count(), 'no list is made');

        $block = $this->officer(UserLevel::Block, $cluster);
        $this->actingAs($block)->get(route('today.assign'))->assertNotFound();

        $this->actingAs($this->admin())->get(route('today.settings'))->assertOk()->assertSee("The Today's Schools module is off.", false);

        Notification::fake();
        $this->artisan('today:notify', ['--force' => true])->expectsOutputToContain('module is off')->assertSuccessful();
        Notification::assertNothingSent();

        // a school on today's list is no longer exempt from the start radius
        \App\Models\SchoolDisplaySetting::current()->update(['radius_check' => true]);
        $school = $this->schoolIn($cluster);
        $school->update(['latitude' => 26.4, 'longitude' => 90.27]);
        DailySchoolList::create(['officer_id' => $crcc->id, 'list_date' => today()->toDateString(), 'school_id' => $school->id,
            'position' => 1, 'reason' => 'manual', 'source' => 'manual', 'status' => 'pending']);
        $this->actingAs($crcc)->post(route('inspections.start', $school), ['lat' => 27.4, 'lng' => 90.27])->assertSessionHas('warning');
        $this->assertSame(0, Inspection::where('school_id', $school->id)->count());
    }

    public function test_on_again_everything_is_back(): void
    {
        $crcc = $this->officer(UserLevel::Cluster);
        $this->switchTo(false);
        $this->switchTo(true);

        $this->actingAs($crcc)->get(route('dashboard'))->assertOk()->assertSee(route('today.index'), false);
        $this->get(route('today.index'))->assertOk();
        $this->assertGreaterThan(0, DailySchoolList::where('officer_id', $crcc->id)->count());
    }
}
