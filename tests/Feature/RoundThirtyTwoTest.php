<?php

namespace Tests\Feature;

use App\Models\MasterValue;
use App\Models\School;
use App\Services\MasterImportService;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** 14-12-2026 (round 32): Category master labels = UDISE+ wording of Assam_Schools_UDISE_Lat_Long.xlsx + class range. */
class RoundThirtyTwoTest extends TestCase
{
    public function test_category_labels_follow_the_udise_wording_in_number_order(): void
    {
        $rows = DB::table('master_values')->where('type', 'category')->orderBy('sort')->pluck('label', 'code')->all();
        $this->assertSame(MasterImportService::CATEGORY_LABELS, $rows);
        $this->assertSame('1 - Primary (Class 1–5)', $rows['primary']);
        $this->assertSame('11 - Higher Secondary only/Jr. College (Class 11–12)', $rows['higher_secondary']);
        // every label starts with the UDISE number that maps to its code
        foreach (MasterImportService::UDISE_CATEGORY as $n => $code) {
            $this->assertSame($n, MasterImportService::udiseNumbered($rows[$code])[0]);
        }
    }

    public function test_the_migration_renames_old_labels_and_keeps_ids(): void
    {
        $id = MasterValue::idFor('category', 'primary');
        DB::table('master_values')->where('id', $id)->update(['label' => 'Primary (Class 1–5)', 'sort' => 10]);
        (include database_path('migrations/2026_12_14_000008_category_labels_udise.php'))->up();
        $this->assertSame('1 - Primary (Class 1–5)', MasterValue::find($id)->label);
        $this->assertSame($id, MasterValue::idFor('category', 'primary'));
    }

    public function test_value_list_prints_each_category_number_once(): void
    {
        $cats = array_filter(array_column(MasterImportService::valueLists()->array(), 0));
        $this->assertContains('1 - Primary (Class 1–5)', $cats);
        $this->assertContains('10 - Secondary with Higher Secondary (Class 9–12)', $cats);
        foreach ($cats as $c) {
            $this->assertDoesNotMatchRegularExpression('/^\d+ - \d+ - /', $c);
        }
    }

    public function test_old_and_new_wording_both_find_the_category(): void
    {
        $count = MasterValue::where('type', 'category')->count();
        $find = new \ReflectionMethod(MasterImportService::class, 'masterId');
        $svc = app(MasterImportService::class);
        $primary = MasterValue::idFor('category', 'primary');
        foreach (['1 - Primary', 'Primary (Class 1–5)', '1 - Primary (Class 1–5)'] as $text) {
            $this->assertSame($primary, $find->invoke($svc, 'category', $text), $text);
        }
        $this->assertSame(MasterValue::idFor('category', 'secondary'), $find->invoke($svc, 'category', 'Upper Primary with Secondary (Class 6–10)'));
        $this->assertSame($count, MasterValue::where('type', 'category')->count());
    }

    public function test_school_sync_still_maps_the_file(): void
    {
        $school = School::orderBy('id')->first();
        $school->update(['category_id' => MasterValue::idFor('category', 'primary')]);
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->fromArray([['UDISE+ Code', 'School Category']], null, 'A1');
        $sheet->setCellValueExplicit('A2', $school->udise_code, 's');
        $sheet->setCellValueExplicit('B2', '11 - Higher Secondary only/Jr. College', 's');
        $path = tempnam(sys_get_temp_dir(), 'cat').'.xlsx';
        (new Xlsx($book))->save($path);
        try {
            $this->artisan('schools:category-from-file', ['file' => $path, '--force' => true])->assertSuccessful();
        } finally {
            @unlink($path);
        }
        $this->assertSame(MasterValue::idFor('category', 'higher_secondary'), (int) $school->fresh()->category_id);
    }
}
