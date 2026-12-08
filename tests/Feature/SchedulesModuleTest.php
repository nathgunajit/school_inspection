<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\AuditLog;
use App\Models\InspectionStartSetting;
use Tests\TestCase;

/** 08-12-2026 (user request): Inspection Schedules hidden from every user by default; the State Admin turns it on / off. */
class SchedulesModuleTest extends TestCase
{
    public function test_module_is_off_by_default_in_a_fresh_settings_row(): void
    {
        InspectionStartSetting::query()->delete();
        \App\Support\RequestMemo::forget('inspection-start');

        $this->assertFalse(InspectionStartSetting::schedulesOn());
    }

    public function test_off_hides_menu_dashboard_link_and_pages_for_everyone(): void
    {
        InspectionStartSetting::current()->update(['schedules_enabled' => false]);
        $officer = $this->officer(UserLevel::District);

        foreach ([$officer, $this->admin()] as $user) {
            $this->actingAs($user)->get(route('dashboard'))->assertOk()
                ->assertDontSee('Inspection Schedules')->assertDontSee('Plan inspections');
            $this->actingAs($user)->get(route('schedules.index'))->assertNotFound();
        }
    }

    public function test_on_shows_menu_and_pages(): void
    {
        $officer = $this->officer(UserLevel::District);

        $this->actingAs($officer)->get(route('dashboard'))->assertOk()->assertSee('Inspection Schedules');
        $this->actingAs($officer)->get(route('schedules.index'))->assertOk();
    }

    public function test_state_admin_switches_the_module_and_it_is_audited(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.settings'))->assertOk()->assertSee('Inspection Schedules module');

        $this->actingAs($admin)->put(route('admin.settings.schedules'), ['schedules_enabled' => '0'])->assertRedirect();
        $this->assertFalse(InspectionStartSetting::query()->first()->schedules_enabled);
        $this->assertTrue(AuditLog::where('action', 'schedules_module_switched')->exists());

        $this->actingAs($admin)->put(route('admin.settings.schedules'), ['schedules_enabled' => '1'])->assertRedirect();
        $this->assertTrue(InspectionStartSetting::query()->first()->schedules_enabled);
    }

    public function test_only_the_state_admin_may_switch_it(): void
    {
        $this->actingAs($this->officer(UserLevel::District))
            ->put(route('admin.settings.schedules'), ['schedules_enabled' => '0'])->assertForbidden();
        $this->assertTrue(InspectionStartSetting::query()->first()->schedules_enabled);
    }
}
