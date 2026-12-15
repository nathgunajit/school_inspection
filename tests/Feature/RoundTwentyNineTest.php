<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\School;
use App\Services\DashboardComparison;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** 14-12-2026 (round 29): School Master category from a UDISE list; the dashboard's Yearly view starts at 2026. */
class RoundTwentyNineTest extends TestCase
{
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    /** A sheet like Assam_Schools_UDISE_Lat_Long.xlsx: rows of [udise, category]. */
    private function workbook(array $rows): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->fromArray([['Sl. No.', 'District', 'Block', 'UDISE+ Code', 'School Name', 'School Category', 'Latitude', 'Longitude']], null, 'A1');
        foreach ($rows as $i => [$udise, $cat]) {
            $sheet->setCellValueExplicit([4, $i + 2], $udise, 's');
            $sheet->setCellValueExplicit([6, $i + 2], $cat, 's');
            $sheet->setCellValueExplicit([7, $i + 2], '26.1', 's');
        }
        $path = tempnam(sys_get_temp_dir(), 'cat').'.xlsx';
        (new Xlsx($book))->save($path);

        return $this->files[] = $path;
    }

    private function catId(string $code): int
    {
        return (int) DB::table('master_values')->where('type', 'category')->where('code', $code)->value('id');
    }

    public function test_category_is_updated_from_the_file(): void
    {
        [$a, $b] = School::orderBy('id')->take(2)->get()->all();
        $a->update(['category_id' => $this->catId('primary'), 'latitude' => 25.5]);
        $b->update(['category_id' => $this->catId('upper_primary')]);
        $path = $this->workbook([
            [$a->udise_code, '7 - Upper Pr. and Secondary'],   // changes
            [$b->udise_code, '4 - Upper Primary only'],         // same
            ['99999999999', '1 - Primary'],                      // not in the master
            [$b->udise_code.'X', '99 - Something new'],          // unknown category
        ]);

        $this->artisan('schools:category-from-file', ['file' => $path, '--dry-run' => true])
            ->expectsOutputToContain('Dry run')->assertSuccessful();
        $this->assertSame($this->catId('primary'), (int) $a->fresh()->category_id);

        $this->artisan('schools:category-from-file', ['file' => $path, '--force' => true])
            ->expectsOutputToContain('Category changed for 1 schools')->assertSuccessful();
        $this->assertSame($this->catId('secondary'), (int) $a->fresh()->category_id);
        $this->assertEquals(25.5, (float) $a->fresh()->latitude); // only the category changes
        $this->assertSame($this->catId('upper_primary'), (int) $b->fresh()->category_id);
        $this->assertFalse(DB::table('master_values')->where('type', 'category')->where('label', 'like', '%Something%')->exists());

        $log = AuditLog::where('action', 'schools_category_from_file')->sole();
        $this->assertSame(1, $log->meta['changed']);
        $this->assertSame([$a->udise_code], $log->meta['udise']);

        $this->artisan('schools:category-from-file', ['file' => $path, '--force' => true])
            ->expectsOutputToContain('Nothing to change')->assertSuccessful();
        $this->assertSame(1, AuditLog::where('action', 'schools_category_from_file')->count());
    }

    public function test_a_file_without_the_headings_or_missing_fails(): void
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([['UDISE', 'Name'], ['18050407901', 'X']], null, 'A1');
        $path = $this->files[] = tempnam(sys_get_temp_dir(), 'cat').'.xlsx';
        (new Xlsx($book))->save($path);

        $this->artisan('schools:category-from-file', ['file' => $path])->expectsOutputToContain('School Category')->assertFailed();
        $this->artisan('schools:category-from-file', ['file' => 'no/such/file.xlsx'])->assertFailed();
    }

    public function test_yearly_view_starts_at_2026(): void
    {
        $this->assertSame(2026, DashboardComparison::FIRST_YEAR);
        $this->travelTo(now()->setDate(2028, 3, 1));
        $cp = $this->actingAs($this->admin())->get(route('dashboard', ['view' => 'year']))->assertOk()->viewData('compare');
        $this->assertSame(['2026', '2027', '2028'], array_column($cp['buckets'], 'label'));
    }
}
