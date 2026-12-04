<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Exports\ArrayExport;
use App\Models\AuditLog;
use App\Models\Cluster;
use App\Models\Holiday;
use App\Models\Inspection;
use App\Models\InspectionAnswer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

/** 04-12-2026 (user request "DB transactions and database level validation"): multi-step saves are all or nothing. */
class DatabaseIntegrityTest extends TestCase
{
    public function test_an_answer_is_rolled_back_when_the_inspection_save_fails(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $officer = $this->officer(UserLevel::Cluster, $cluster);
        $i = $this->startInspection($officer, $this->schoolIn($cluster));
        $this->actingAs($officer)->postJson(route('inspections.answers', $i), ['code' => 'CND_02', 'value' => 'yes'])->assertOk();
        $this->assertSame(1, InspectionAnswer::where('inspection_id', $i->id)->where('question_code', 'CND_02')->count());

        // the second write of the save (the inspection's progress) fails: the answer written before it is undone
        Inspection::saving(function () { throw new \RuntimeException('forced failure'); });
        $this->postJson(route('inspections.answers', $i), ['code' => 'CND_03', 'value' => 'yes'])->assertStatus(500);
        $this->assertSame(0, InspectionAnswer::where('inspection_id', $i->id)->where('question_code', 'CND_03')->count());
        $this->assertSame(1, InspectionAnswer::where('inspection_id', $i->id)->count(), 'the earlier answer stays');
    }

    public function test_a_holiday_import_that_fails_part_way_adds_nothing(): void
    {
        $y = now()->year + 1;
        $file = UploadedFile::fake()->createWithContent('h.xlsx', Excel::raw(new ArrayExport(['date', 'name', 'district_code'],
            [["$y-01-14", 'Magh Bihu', ''], ["$y-04-14", 'Bohag Bihu', '']]), \Maatwebsite\Excel\Excel::XLSX));
        $n = 0;
        Holiday::creating(function () use (&$n) { if (++$n === 2) { throw new \RuntimeException('forced failure'); } });

        $this->actingAs($this->admin())->post(route('holidays.import'), ['file' => $file])->assertStatus(500);
        $this->assertSame(0, Holiday::count(), 'the first row is rolled back with the failed second one');
        $this->assertSame(0, AuditLog::where('action', 'holidays_imported')->count());
    }

    public function test_the_check_constraint_migration_does_nothing_on_sqlite(): void
    {
        $this->assertSame('sqlite', DB::getDriverName());
        $migration = require database_path('migrations/2026_12_04_000001_add_more_check_constraints.php');
        $migration->up(); // no error, no change
        $migration->down();
        $this->assertTrue(DB::table('migrations')->where('migration', '2026_12_04_000001_add_more_check_constraints')->exists());
    }
}
