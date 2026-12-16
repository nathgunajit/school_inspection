<?php

namespace Tests\Feature;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Http\Controllers\VskCallReportController;
use App\Models\Cluster;
use App\Models\School;
use App\Services\DashboardComparison;
use Tests\TestCase;

/**
 * 15-12-2026 (round 43, user requests): area totals on the dashboard, no Status filter on Inspections in My Area, no Map
 * location filter on School Master, no Correct / Satisfactory columns in the Video Call Verification PDF, the PDF header
 * with the project name and the Samagra Shiksha logo first, logos SSA left / Govt right.
 */
class RoundFortyThreeTest extends TestCase
{
    public function test_dashboard_shows_district_block_cluster_totals_of_active_schools(): void
    {
        $admin = $this->admin();
        $active = School::where('status', 'active');
        $expected = [
            'districts' => (clone $active)->distinct()->count('district_id'),
            'blocks' => (clone $active)->distinct()->count('block_id'),
            'clusters' => (clone $active)->distinct()->count('cluster_id'),
        ];
        $this->assertSame($expected, app(DashboardComparison::class)->for($admin, 'month')['areas']);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertSee('data-area-totals', false)->assertSeeInOrder(['Districts', 'Blocks', 'Clusters']);

        // a Block MIS sees one district and one block
        $cluster = Cluster::orderBy('id')->firstOrFail();
        $mis = $this->blockMis($cluster);
        $areas = app(DashboardComparison::class)->for($mis, 'month')['areas'];
        $this->assertSame(1, $areas['districts']);
        $this->assertSame(1, $areas['blocks']);
    }

    public function test_area_list_has_no_status_filter_and_ignores_the_parameter(): void
    {
        $officer = $this->officer(UserLevel::District);
        $cluster = Cluster::whereHas('block', fn ($b) => $b->where('district_id', $officer->currentJurisdiction->district_id))->firstOrFail();
        $school = $this->schoolIn($cluster);
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $this->startInspection($crcc, $school)->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now()])->save();

        $this->actingAs($officer)->get(route('inspections.area', ['all' => 1]))->assertOk()->assertDontSee('name="status"', false);
        $this->get(route('inspections.area', ['all' => 1, 'status' => 'unlocked']))->assertOk()->assertSee($school->name);
        $this->get(route('inspections.mine'))->assertOk()->assertSee('name="status"', false); // My Inspections keeps it
    }

    public function test_school_master_has_no_map_location_filter(): void
    {
        $this->actingAs($this->admin())->get(route('admin.schools.index'))->assertOk()
            ->assertDontSee('name="location"', false)->assertDontSee('Any map location');
        $this->assertNotContains('location', \App\Http\Controllers\Admin\SchoolMasterController::FILTERS);
    }

    public function test_video_call_pdf_has_no_verification_count_columns(): void
    {
        foreach (['Correct', 'Not correct', 'Satisfactory', 'Not checked'] as $h) {
            $this->assertNotContains($h, VskCallReportController::PDF_HEADS);
        }
        $this->assertCount(count(VskCallReportController::PDF_HEADS), VskCallReportController::PDF_WIDTHS);
        $this->assertEqualsWithDelta(100, array_sum(VskCallReportController::PDF_WIDTHS), 0.001);
    }

    public function test_pdf_header_has_the_project_name_and_ssa_logo_first(): void
    {
        $html = view('pdf.partials.header', ['logos' => ['ssa' => 'data:ssa', 'assam' => 'data:assam'], 'title' => 'School Master'])->render();
        $this->assertStringContainsString('<div class="ph-app">'.config('app.name').'</div>', $html);
        $this->assertLessThan(strpos($html, 'data:assam'), strpos($html, 'data:ssa'));
    }

    public function test_login_page_has_ssa_logo_left_and_govt_logo_right(): void
    {
        $html = $this->get(route('login'))->assertOk()->getContent();
        $this->assertLessThan(strpos($html, 'class="reg-logo-govt'), strpos($html, 'class="reg-logo-ss'));
    }

    /** Round 44: the New officer? card no longer asks for the posting order; it lists the registration tips. */
    public function test_login_new_officer_card_lists_registration_tips(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertDontSee('posting order')
            ->assertSee('Use your own active mobile number')
            ->assertSee('passport-size photo')
            ->assertSee('date of birth correctly')
            ->assertSee('as per your current posting');
    }
}
