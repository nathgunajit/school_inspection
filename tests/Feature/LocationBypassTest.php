<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\Inspection;
use App\Models\SchoolDisplaySetting;
use App\Models\SessionSetting;
use App\Support\RequestMemo;
use App\Support\StartRadius;
use Tests\TestCase;

/**
 * 11-12-2026 (user request "localhost: allow the location for testing"): with inspection.location_bypass
 * (LOCATION_BYPASS, on by default for APP_ENV local) the near-school check and the CRCC sign-in location page are
 * skipped. Never in production.
 */
class LocationBypassTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        SchoolDisplaySetting::current()->update(['radius_check' => true, 'radius_m' => 500]);
    }

    private function farStart(bool $bypass)
    {
        config(['inspection.location_bypass' => $bypass]);
        $cluster = Cluster::orderBy('id')->first();
        $officer = $this->officer(UserLevel::Cluster, $cluster);
        $school = $this->schoolIn($cluster);
        $school->update(['latitude' => 26.4, 'longitude' => 90.27]);
        $this->actingAs($officer)->post(route('inspections.start', $school), ['lat' => 26.5, 'lng' => 90.27, 'accuracy' => 10]); // ~11 km

        return Inspection::where('school_id', $school->id)->count();
    }

    public function test_bypass_on_a_far_officer_starts_an_inspection(): void
    {
        $this->assertSame(1, $this->farStart(true));
    }

    public function test_bypass_off_the_far_start_is_refused(): void
    {
        $this->assertSame(0, $this->farStart(false));
    }

    public function test_bypass_on_the_crcc_skips_the_location_page(): void
    {
        SessionSetting::current()->update(['office_hours' => true, 'office_start' => '10:00', 'office_end' => '13:00', 'location_prompt' => true]);
        RequestMemo::forget();
        config(['inspection.location_bypass' => true]);
        $crcc = $this->officer(UserLevel::Cluster, Cluster::orderBy('id')->first());
        $this->travelTo(today()->setTime(11, 0));
        $this->post(route('login'), ['mobile' => $crcc->mobile, 'password' => 'Secret@123'])->assertRedirect(route('dashboard'));
    }

    public function test_never_bypassed_in_production(): void
    {
        config(['inspection.location_bypass' => true]);
        $this->assertTrue(StartRadius::bypassed());
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertFalse(StartRadius::bypassed());
        $this->assertTrue(StartRadius::enabled());
    }
}
