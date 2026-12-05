<?php

namespace Tests\Feature;

use App\Enums\InspectionStatus;
use App\Models\Inspection;
use App\Models\User;
use App\Questionnaire\InspectionValidator;
use App\Services\DemoInspections;
use Database\Seeders\DemoUserSeeder;
use Tests\TestCase;

/** 04-12-2026: `inspections:demo` adds up to 100 submitted, rated demo inspections by the demo officers. */
class DemoInspectionsTest extends TestCase
{
    public function test_demo_inspections_are_valid_in_the_officers_area_and_capped_at_100(): void
    {
        $admin = $this->admin();
        $this->seed(DemoUserSeeder::class);

        $this->artisan('inspections:demo', ['count' => 101, '--force' => true])->assertFailed();
        $this->artisan('inspections:demo', ['count' => 40, '--force' => true])->assertSuccessful();

        $demo = Inspection::where('inspection_no', 'like', DemoInspections::PREFIX.'%')->with(['officer.currentJurisdiction', 'rating'])->get();
        $this->assertGreaterThan(0, $demo->count());
        $this->assertLessThanOrEqual(40, $demo->count());
        foreach ($demo as $i) {
            $this->assertSame(InspectionStatus::Submitted, $i->status);
            $this->assertNotNull($i->rating, 'rated');
            $this->assertFalse($i->officer->isBlockMis() || $i->officer->isDistrictProgrammer());
            $this->assertTrue($i->inspection_date->lte(today()) && $i->inspection_date->gte(today()->startOfMonth()->subMonths(5)));
            $j = $i->officer->currentJurisdiction;
            foreach (['cluster_id', 'block_id', 'district_id'] as $col) {
                if ($j?->{$col}) {
                    $this->assertSame($j->{$col}, $i->{$col}, 'a school of the officer\'s own area');
                    break;
                }
            }
            // every answer rule holds; only the photos (and the signed declaration PDF) are not there
            $codes = [];
            $issues = array_merge((new InspectionValidator($i))->missing(), (new InspectionValidator($i))->teacherConsistency());
            array_walk_recursive($issues, function ($v, $k) use (&$codes) {
                if ($k === 'code') {
                    $codes[] = $v;
                }
            });
            $this->assertSame([], array_values(array_filter($codes, fn ($c) => ! str_starts_with($c, 'PHOTO_') && $c !== 'NET_02')), $i->inspection_no);
        }

        // a re-run replaces them (never more than 100); the officers' own inspections stay
        $this->artisan('inspections:demo', ['count' => 100, '--force' => true])->assertSuccessful();
        $this->assertLessThanOrEqual(100, Inspection::where('inspection_no', 'like', DemoInspections::PREFIX.'%')->count());

        // they show on the pages
        $one = Inspection::where('inspection_no', 'like', DemoInspections::PREFIX.'%')->firstOrFail();
        $this->actingAs($admin)->get(route('inspections.show', $one))->assertOk()->assertSee($one->inspection_no);
        $this->actingAs(User::where('mobile', '9000000025')->firstOrFail())->get(route('dashboard', ['year' => today()->year, 'month' => 'all']))->assertOk();

        $this->artisan('inspections:demo', ['--clear' => true])->assertSuccessful();
        $this->assertSame(0, Inspection::withTrashed()->where('inspection_no', 'like', DemoInspections::PREFIX.'%')->count());
    }
}
