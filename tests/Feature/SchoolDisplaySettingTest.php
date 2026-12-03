<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\AuditLog;
use App\Models\Cluster;
use App\Models\SchoolDisplaySetting;
use App\Support\StartRadius;
use Tests\TestCase;

/** 03-12-2026: Admin Settings → School Display Settings (State Admin): On / Off and the radius near the school. */
class SchoolDisplaySettingTest extends TestCase
{
    public function test_the_state_admin_sets_the_rule_and_the_radius(): void
    {
        config(['inspection.start_radius_check' => true]);
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('admin.school-display'))->assertOk()
            ->assertSee('Open schools and start inspections near the school')->assertSee('name="radius_m"', false);
        $this->get(route('dashboard'))->assertSee(route('admin.school-display'), false);

        $this->put(route('admin.school-display.update'), ['radius_check' => 1, 'radius_m' => 800])->assertRedirect()->assertSessionHas('success');
        $this->assertSame(800, StartRadius::radiusFor(null));
        $this->assertTrue(StartRadius::enabled());

        $this->put(route('admin.school-display.update'), ['radius_m' => 800])->assertRedirect(); // switch unticked = off
        $this->assertFalse(SchoolDisplaySetting::current()->fresh()->radius_check);
        $this->assertFalse(StartRadius::enabled());
        $log = AuditLog::where('action', 'school_display_updated')->latest('id')->first();
        $this->assertFalse($log->meta['new']['radius_check']);

        // the server kill switch still wins
        SchoolDisplaySetting::current()->update(['radius_check' => true]);
        config(['inspection.start_radius_check' => false]);
        $this->assertFalse(StartRadius::enabled());

        // validation
        $this->put(route('admin.school-display.update'), ['radius_check' => 1, 'radius_m' => 10])->assertSessionHasErrors('radius_m');
        $this->put(route('admin.school-display.update'), ['radius_check' => 1, 'radius_m' => 99999])->assertSessionHasErrors('radius_m');
        $this->put(route('admin.school-display.update'), ['radius_check' => 1])->assertSessionHasErrors('radius_m');
        $this->assertSame(800, SchoolDisplaySetting::current()->fresh()->radius_m);
    }

    public function test_only_the_state_admin_may_open_it(): void
    {
        $dp = $this->officer(UserLevel::District, Cluster::orderBy('id')->first());
        $this->actingAs($dp)->get(route('admin.school-display'))->assertForbidden();
        $this->put(route('admin.school-display.update'), ['radius_m' => 500])->assertForbidden();
        $this->get(route('dashboard'))->assertDontSee(route('admin.school-display'), false);
    }
}
