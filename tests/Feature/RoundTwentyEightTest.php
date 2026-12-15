<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\AuditLog;
use App\Models\School;
use App\Services\InfraSchoolStatus;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 14-12-2026 (round 28): school status from the Infrastructure Survey; photo rows carry the UDISE code.
 * 14-12-2026 (round 28b): KGBV / Residential schools are inactive; inactive and closed schools are not listed or counted.
 */
class RoundTwentyEightTest extends TestCase
{
    /** @return array{0:School,1:School,2:School,3:School} survey, other, kgbv, closed survey */
    private function setUpSchools(): array
    {
        [$survey, $other, $kgbv, $closedSurvey] = School::orderBy('id')->take(4)->get()->all();
        $kgbvId = DB::table('master_values')->where('type', 'management')->where('code', 'kgbv')->value('id');
        $kgbv->update(['management_id' => $kgbvId]);
        $other->update(['management_id' => null]);
        $closedSurvey->update(['status' => 'closed']);
        // every seeded school but $other and $kgbv is in the survey
        School::whereNotIn('id', [$other->id, $kgbv->id])->get()->each(fn ($s) => DB::table('infra_surveys')
            ->insert(['udise_code' => $s->udise_code, 'school_id' => $s->id, 'created_at' => now(), 'updated_at' => now()]));

        return [$survey, $other, $kgbv, $closedSurvey];
    }

    public function test_dry_run_changes_nothing(): void
    {
        [, $other, $kgbv] = $this->setUpSchools();

        $this->artisan('schools:status-from-infra', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame('active', $other->fresh()->status);
        $this->assertSame('active', $kgbv->fresh()->status);
        $this->assertFalse(AuditLog::where('action', 'schools_status_from_infra')->exists());
    }

    public function test_survey_schools_active_kgbv_inactive_the_rest_closed(): void
    {
        [$survey, $other, $kgbv, $closedSurvey] = $this->setUpSchools();

        $sum = app(InfraSchoolStatus::class)->sync();

        $this->assertSame([1, 1, 1], [$sum['to_active'], $sum['to_inactive'], $sum['to_closed']]);
        $this->assertSame('active', $survey->fresh()->status);
        $this->assertSame('closed', $other->fresh()->status);
        $this->assertSame('inactive', $kgbv->fresh()->status);
        $this->assertFalse($kgbv->fresh()->isActive());
        $this->assertSame('active', $closedSurvey->fresh()->status);
        $log = AuditLog::where('action', 'schools_status_from_infra')->firstOrFail();
        $this->assertSame([$other->udise_code], $log->meta['closed_udise']);
        $this->assertSame([$kgbv->udise_code], $log->meta['inactive_udise']);

        $this->artisan('schools:status-from-infra', ['--force' => true])->expectsOutputToContain('Nothing to change')->assertSuccessful();
    }

    public function test_inactive_and_closed_schools_are_not_listed_or_counted(): void
    {
        [$survey, $other, $kgbv] = School::orderBy('id')->take(3)->get()->all();
        $other->update(['status' => 'closed']);
        $kgbv->update(['status' => 'inactive']);
        $active = School::where('status', 'active')->count();
        $state = $this->officer(UserLevel::State);

        $mine = $this->actingAs($state)->get(route('schools.mine'))->assertOk();
        $this->assertSame($active, $mine->viewData('stats')['total']);
        $this->assertSame($active, $mine->viewData('schools')->total());
        $mine->assertDontSee($other->udise_code)->assertDontSee($kgbv->udise_code);

        $this->get(route('schools.index', ['q' => $kgbv->udise_code]))->assertOk()->assertDontSee($kgbv->name);
        // an exact UDISE of an active school opens it; the inactive one above found nothing
        $this->get(route('schools.index', ['q' => $survey->udise_code]))->assertRedirect(route('schools.show', $survey));
    }
}
