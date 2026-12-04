<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use Tests\TestCase;

/**
 * 04-12-2026 (user report: "Inspections in My Area PDF: Too Many Requests"): `throttle:N,M` counts per route
 * (App\Http\Middleware\ThrottlePerRoute). Laravel's own key was the user id alone, so the badge calls on every page
 * used up the 6-a-minute limit of the PDF downloads.
 */
class ThrottlePerRouteTest extends TestCase
{
    public function test_other_throttled_calls_do_not_use_up_the_pdf_limit(): void
    {
        $this->actingAs($this->officer(UserLevel::District));

        for ($n = 0; $n < 10; $n++) {
            $this->getJson(route('alerts.count'))->assertOk();
        }

        $this->get(route('inspections.export-pdf', 'area'))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_each_route_keeps_its_own_limit(): void
    {
        $this->actingAs($this->officer(UserLevel::District));

        for ($n = 0; $n < 6; $n++) {
            $this->get(route('inspections.export-pdf', 'area'))->assertOk();
        }
        $this->get(route('inspections.export-pdf', 'area'))->assertStatus(429);
    }
}
