<?php

namespace Tests\Feature;

use App\Models\InfraSurvey;
use App\Models\School;
use App\Services\InfraSurveyImporter as Importer;
use App\Support\XlsxRows;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** 08-12-2026: the districts' Infrastructure Survey import (infra_surveys; 14-12-2026, round 31: no photo links). */
class InfraSurveyImportTest extends TestCase
{
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    /** A survey workbook: headings from the importer's map (+ Sl No), then the given rows (heading => value). */
    private function workbook(array $rows, array $drop = [], array $rename = [], array $add = []): string
    {
        $headings = array_values(array_diff(array_merge(['Sl No'], array_values(Importer::COLUMNS), $add, ['Photos of classrooms']), $drop));
        $headings = array_map(fn ($h) => $rename[$h] ?? $h, $headings); // 14-12-2026 (round 26): the final file's headings
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->fromArray([$headings], null, 'A1');
        foreach ($rows as $i => $row) {
            foreach ($headings as $c => $h) {
                if (array_key_exists($h, $row)) {
                    $sheet->setCellValueExplicit([$c + 1, $i + 2], $row[$h], is_int($row[$h]) ? 'n' : 's');
                }
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'infra').'.xlsx';
        (new Xlsx($book))->save($path);

        return $this->files[] = $path;
    }

    private function row(string $udise, array $over = []): array
    {
        return $over + [
            'Final UDISE (after correction)' => $udise, 'Final District' => 'BAJALI', 'Final Block' => 'BAJALI', 'Final Cluster' => 'MADHABPUR CRC',
            'Final School Name (44103 list)' => '1741 DAIRABARI LPS', 'Type of School' => 'Elementary',
            'School Having Class-Up-To (Provide the Upper Class No)' => 'Five', 'Existing Classooms Nos.' => 4,
            'Is Girls Toilet Available ?' => 'YES', 'Is Boys Toilet Available ?' => 'yes ', 'Is CWSN Toilet Available ?' => 'NO',
            'Is Boundary Wall Available ?' => 'YES', 'If YES with Boundary Wall Type of Boundary Wall' => 'Partially Covered',
            'Required Boundary Wall legnth excluding plaground/no playground exist.' => '74m',
            'Total Nos. of Furniture/Desk Bench Available.' => 10,
            'Photos of classrooms' => 'https://drive.google.com/open?id=AAA, https://drive.google.com/open?id=BBB, https://drive.google.com/open?id=AAA',
            'Photo of Solar Panel If available.' => 'https://drive.google.com/open?id=S1',
            'If Solar Availabel Photo of Solar Panel' => 'https://drive.google.com/open?id=S2',
            'Remarks (Provide the issues with the school regarding infrastructure)' => 'Roof leaks',
        ];
    }

    public function test_import_saves_answers_and_ignores_photo_links(): void
    {
        $school = School::orderBy('id')->first();
        $file = $this->workbook([
            $this->row($school->udise_code),
            $this->row('99999999999', ['Is Girls Toilet Available ?' => 'Maybe', 'Existing Classooms Nos.' => 'four']),
            [], // blank tail row
        ]);

        $sum = app(Importer::class)->import($file);

        $this->assertSame(2, $sum['saved']);
        $this->assertSame(1, $sum['matched']);
        $this->assertSame(1, $sum['unmatched']);
        $this->assertEqualsCanonicalizing(['girls_toilet' => 1, 'existing_classrooms' => 1], $sum['unread']);

        $s = InfraSurvey::where('udise_code', $school->udise_code)->first();
        $this->assertSame($school->id, $s->school_id);
        $this->assertTrue($s->girls_toilet);
        $this->assertTrue($s->boys_toilet);
        $this->assertFalse($s->cwsn_toilet);
        $this->assertNull($s->solar);
        $this->assertSame(4, $s->existing_classrooms);
        $this->assertSame(10, $s->furniture_count);
        $this->assertSame('Partially Covered', $s->boundary_wall_type);
        $this->assertSame('74m', $s->boundary_wall_length_without_playground);
        $this->assertSame('Roof leaks', $s->infra_remarks);
        $this->assertArrayNotHasKey('photos', $sum); // 14-12-2026 (round 31): a photo column in the file is ignored
        $this->assertSame($s->id, $school->infraSurvey()->value('id'));

        $other = InfraSurvey::where('udise_code', '99999999999')->first();
        $this->assertNull($other->school_id);
        $this->assertNull($other->girls_toilet);
        $this->assertNull($other->existing_classrooms);
        $this->assertDatabaseHas('audit_logs', ['action' => 'infra_survey_imported']);
    }

    public function test_reimport_updates_without_duplicates(): void
    {
        $school = School::orderBy('id')->first();
        app(Importer::class)->import($this->workbook([$this->row($school->udise_code)]));
        $sum = app(Importer::class)->import($this->workbook([$this->row($school->udise_code, ['Is CWSN Toilet Available ?' => 'YES', 'Photos of classrooms' => 'https://drive.google.com/open?id=NEW'])]));

        $this->assertSame(1, $sum['updated']);
        $this->assertSame(1, InfraSurvey::count());
        $this->assertTrue(InfraSurvey::first()->cwsn_toilet);
    }

    public function test_a_missing_heading_stops_the_import_by_name(): void
    {
        $file = $this->workbook([$this->row('18050200201')], ['Is Ramp is Available?']);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Is Ramp is Available?');
        app(Importer::class)->import($file);
    }

    public function test_reader_returns_cached_values_of_formula_cells(): void
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setCellValue('A1', 'Heading');
        $sheet->setCellValue('A2', '=UPPER("yes")');
        $sheet->setCellValue('B2', 42);
        $path = tempnam(sys_get_temp_dir(), 'infra').'.xlsx';
        (new Xlsx($book))->save($path); // the writer stores the calculated value next to the formula
        $this->files[] = $path;

        $rows = iterator_to_array((function () use ($path) {
            foreach (XlsxRows::read($path) as [$r, $c]) {
                yield $r => $c;
            }
        })());
        $this->assertSame(['A' => 'Heading'], $rows[1]);
        $this->assertSame(['A' => 'YES', 'B' => '42'], $rows[2]);
    }

    public function test_counts_written_as_text_are_read_and_kept(): void
    {
        foreach (['5' => 5, '5 nos' => 5, '10 Pairs' => 10, '#10 pairs 2 seater' => 10, '2 seater 12 pairs.' => 12, 'Class room no-3' => 3,
            '2/3' => null, 'desk 4 pair, table 2 pair' => null, 'Ten' => null, '7.0' => 7] as $text => $n) {
            $this->assertSame($n, Importer::count($text), $text);
        }

        $school = School::orderBy('id')->first();
        app(Importer::class)->import($this->workbook([$this->row($school->udise_code, [
            'Existing Classooms Nos.' => '6 nos', 'Total Nos. of Furniture/Desk Bench Available.' => '24 pairs 2 seater'])]));
        $s = InfraSurvey::first();
        $this->assertSame(6, $s->existing_classrooms);
        $this->assertSame('6 nos', $s->existing_classrooms_text);
        $this->assertSame(24, $s->furniture_count);
        $this->assertSame('24 pairs 2 seater', $s->furniture_text);
    }

    public function test_area_ids_come_from_the_matched_school(): void
    {
        $school = School::with(['district', 'block', 'cluster'])->orderBy('id')->first();
        $sum = app(Importer::class)->import($this->workbook([
            $this->row($school->udise_code, ['Final District' => $school->district->name, 'Final Block' => 'SOME OTHER BLOCK',
                'Final Cluster' => '  '.strtolower($school->cluster->name).' ']),
            $this->row('99999999999'),
        ]));

        $s = InfraSurvey::with(['district', 'block', 'cluster'])->where('udise_code', $school->udise_code)->first();
        $this->assertSame([$school->district_id, $school->block_id, $school->cluster_id], [$s->district_id, $s->block_id, $s->cluster_id]);
        $this->assertSame('SOME OTHER BLOCK', $s->block); // the survey's own name is kept
        $this->assertSame($school->block->name, $s->block()->value('name'));
        // differences: the block only (case / spacing of the cluster is not a difference); the unknown school is not compared
        $this->assertSame(['district' => 0, 'block' => 1, 'cluster' => 0], $sum['area_differs']);

        $this->assertNull(InfraSurvey::where('udise_code', '99999999999')->value('district_id'));

        app(Importer::class)->import($this->workbook([$this->row($school->udise_code)])); // re-import keeps them
        $this->assertSame($school->cluster_id, InfraSurvey::where('udise_code', $school->udise_code)->value('cluster_id'));
    }

    public function test_command_reports_a_missing_file(): void
    {
        $this->artisan('infra:import', ['file' => 'no/such/file.xlsx'])->assertFailed();
    }

    /** 14-12-2026 (round 26): the final file: "Final School Name", a LAC Name column, the upper class as a number. */
    public function test_the_final_file_with_lac_and_upper_class_imports(): void
    {
        $school = School::orderBy('id')->first();
        $row = $this->row($school->udise_code, ['LAC Name' => 'BHOWANIPUR-SORBHOG', 'School Having Class-Up-To (Provide the Upper Class No)' => '46181']);
        $row['Final School Name'] = $row['Final School Name (44103 list)'];
        $file = $this->workbook([$row, $this->row('99999999999', ['LAC Name' => 'BAJALI', 'School Having Class-Up-To (Provide the Upper Class No)' => 'KG'])],
            [], ['Final School Name (44103 list)' => 'Final School Name'], ['LAC Name']);

        $sum = app(Importer::class)->import($file);

        $this->assertSame(2, $sum['saved']);
        $this->assertSame(1, $sum['upper_class']);
        $this->assertSame(1, $sum['unread']['upper_class']);
        $s = InfraSurvey::where('udise_code', $school->udise_code)->first();
        $this->assertSame('1741 DAIRABARI LPS', $s->school_name);
        $this->assertSame('BHOWANIPUR-SORBHOG', $s->lac_name);
        $this->assertSame('46181', $s->class_up_to); // the cell as written
        $this->assertSame(8, $s->upper_class); // 46181 = 8 Jun = "6-8"
        $this->assertNull(InfraSurvey::where('udise_code', '99999999999')->value('upper_class'));
    }

    /** The older file (no LAC column, "Final School Name (44103 list)") still imports. */
    public function test_the_older_file_without_lac_still_imports(): void
    {
        $school = School::orderBy('id')->first();
        app(Importer::class)->import($this->workbook([$this->row($school->udise_code)]));

        $s = InfraSurvey::where('udise_code', $school->udise_code)->first();
        $this->assertNull($s->lac_name);
        $this->assertSame('Five', $s->class_up_to);
        $this->assertSame(5, $s->upper_class);
    }

    public function test_upper_class_is_read_from_the_many_spellings(): void
    {
        $cases = [
            '5' => 5, 'V' => 5, 'Class V' => 5, '1 to 5' => 5, 'I TO V' => 5, 'Ka - V' => 5, 'KA — V' => 5, 'FIVE' => 5, '5(five)' => 5,
            'KG 1 to Class 5' => 5, 'Class No-5' => 5, 'Ka-Shreni to class V' => 5, '1to5' => 5, 'v' => 5, '46027' => 5,
            '6 to 8' => 8, 'VI TO VIII' => 8, 'VI-VIII' => 8, '46181' => 8, '46030' => 8,
            '46183' => 10, 'X' => 10, 'VI to X' => 10, '6 to 10' => 10, '46032' => 10,
            'XII' => 12, '6 to 12' => 12, '46185' => 12, 'Vl to Vlll' => 8, 'Class Xll' => 12, 'Xl to Xll' => 12,
            'KG' => null, '' => null, 'Shreni' => null,
        ];
        foreach ($cases as $text => $want) {
            $this->assertSame($want, Importer::upperClass((string) $text), "upperClass('$text')");
        }
        $this->assertNull(Importer::upperClass(null));
    }
}
