<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\AuditLog;
use App\Models\RatingScheme;
use App\Questionnaire\QuestionnaireDefinition as Q;
use App\Rating\DefaultScheme;
use App\Services\RatingService;
use Tests\TestCase;

/** 08-12-2026 (user request "Fund Details hide in the Inspection Form and remove"). */
class FundStepRemovedTest extends TestCase
{
    public function test_the_form_has_six_steps_with_a_gap_at_five(): void
    {
        $this->assertSame([1, 2, 3, 4, 6, 7], array_keys(Q::steps()));
        $this->assertSame([1, 2, 3, 4, 5, 6], array_column(Q::steps(), 'no'));
        $this->assertSame(7, Q::lastStep());
        $this->assertSame(6, Q::nextStep(4));
        $this->assertSame(4, Q::prevStep(6));
        $this->assertNull(Q::nextStep(7));
        $this->assertNull(Q::prevStep(1));
    }

    public function test_wizard_skips_the_fund_step(): void
    {
        $officer = $this->officer(UserLevel::Cluster);
        $i = $this->startInspection($officer, $this->schoolIn($officer->currentJurisdiction->cluster));

        $this->get(route('inspections.step', [$i, 5]))->assertNotFound();
        $this->get(route('inspections.step', [$i, 4]))->assertOk()
            ->assertSee(route('inspections.step', [$i, 6]), false)->assertDontSee(route('inspections.step', [$i, 5]), false);
        $this->get(route('inspections.step', [$i, 6]))->assertOk()
            ->assertSee('Step 5 of 6')->assertSee(route('inspections.step', [$i, 4]), false)->assertDontSee('Fund Details');
        $this->get(route('inspections.step', [$i, 7]))->assertOk()->assertSee('Step 6 of 6');
    }

    public function test_default_scheme_has_no_fund_criterion(): void
    {
        $this->assertNotContains('fund_utilisation', array_column(DefaultScheme::criteria(), 'code'));
    }

    public function test_an_active_scheme_with_the_fund_criterion_gets_a_new_version_without_it(): void
    {
        $service = app(RatingService::class);
        $v1 = $service->activeScheme();
        $v1->criteria()->create(['section' => 'fund', 'code' => 'fund_utilisation', 'label' => 'Fund utilisation', 'kind' => 'metric', 'weight' => 3, 'points' => null, 'sort' => 99]);

        $v2 = $service->withoutCriteria(['fund_utilisation']);

        $this->assertNotNull($v2);
        $this->assertSame($v1->version + 1, $v2->version);
        $this->assertTrue($v2->is_active);
        $this->assertFalse($v1->fresh()->is_active);
        $this->assertSame($v1->criteria()->count() - 1, $v2->criteria->count());
        $this->assertFalse($v2->criteria->contains('code', 'fund_utilisation'));
        $this->assertTrue($v1->fresh()->criteria->contains('code', 'fund_utilisation')); // the old version is never changed
        $this->assertTrue(AuditLog::where('action', 'rating_scheme_saved')->exists());

        $this->assertNull($service->withoutCriteria(['fund_utilisation'])); // nothing left to remove: no new version
        $this->assertSame(2, RatingScheme::count());
    }
}
