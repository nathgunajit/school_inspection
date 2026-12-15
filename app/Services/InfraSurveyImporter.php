<?php

namespace App\Services;

use App\Models\InfraSurvey;
use App\Support\XlsxRows;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * 08-12-2026 (user request): imports the districts' Infrastructure Survey
 * (Documents/43686 Nos Schools Data from District of Infrastructure Survey.xlsx) into infra_surveys (one row per
 * school, keyed by UDISE). Re-runnable: a school is updated in place. Columns are found by their heading text, so a
 * moved column still imports. 14-12-2026 (round 31, user request "unnecessary modules remove"): the Google Drive photo
 * links (infra_survey_photos, 786k rows that no screen read) are no longer imported; the photo columns are ignored.
 * 14-12-2026 (round 26): the final file (Documents/Final_Survey_of_Infrastructre_of_Schools_Under_Samagra_Shiksha_and_PMSHRI_
 * Scheme_with_LAC.xlsx) renames "Final School Name (44103 list)" to "Final School Name" (both accepted, HEADING_ALIASES)
 * and adds "LAC Name" (lac_name, OPTIONAL_COLUMNS: older files still import). The Class-Up-To cell is also read as a
 * number 1–12 (upper_class, upperClass()).
 */
class InfraSurveyImporter
{
    /** field => heading (as in the file; compared after normalise()). */
    public const COLUMNS = [
        'udise_code' => 'Final UDISE (after correction)',
        'district' => 'Final District',
        'block' => 'Final Block',
        'cluster' => 'Final Cluster',
        'school_name' => 'Final School Name (44103 list)',
        'school_type' => 'Type of School',
        'class_up_to' => 'School Having Class-Up-To (Provide the Upper Class No)',
        'existing_classrooms' => 'Existing Classooms Nos.',
        'girls_toilet' => 'Is Girls Toilet Available ?',
        'boys_toilet' => 'Is Boys Toilet Available ?',
        'cwsn_toilet' => 'Is CWSN Toilet Available ?',
        'solar' => 'Solar Available (Yes/No)',
        'electricity' => 'Is Electricity Facility Available',
        'library_room' => 'Is Library Room Available?',
        'library_corner' => 'Is Library Corner Available?',
        'integrated_science_lab' => 'Is Intrigrated Science Lab Availale ?',
        'biology_lab' => 'Is Biology Lab Available ?',
        'chemistry_lab' => 'Is Chemistry Lab Available ?',
        'physics_lab' => 'Is Physics Lab Available ?',
        'drinking_water' => 'Is Drinking Water Facility Availble',
        'boundary_wall' => 'Is Boundary Wall Available ?',
        'boundary_wall_type' => 'If YES with Boundary Wall Type of Boundary Wall',
        'boundary_wall_length_with_playground' => 'Required Boundary Wall legnth inculding Plyaground if  playground  exist.',
        'boundary_wall_length_without_playground' => 'Required Boundary Wall legnth excluding plaground/no playground exist.',
        'ramp' => 'Is Ramp is Available?',
        'furniture_count' => 'Total Nos. of Furniture/Desk Bench Available.',
        'infra_remarks' => 'Remarks (Provide the issues with the school regarding infrastructure)',
        'kitchen_shed' => 'Is Kitchen Shed is Available?',
        'remarks' => 'Remarks',
    ];

    /** 14-12-2026 (round 26): other headings a field may have in another version of the file. */
    public const HEADING_ALIASES = [
        'school_name' => ['Final School Name'],
    ];

    /** 14-12-2026 (round 26): read when the file has them; no error when missing. */
    public const OPTIONAL_COLUMNS = [
        'lac_name' => 'LAC Name',
    ];

    private const NUMBERS = ['existing_classrooms' => 65535, 'furniture_count' => 4294967295];

    /** Column sizes of infra_surveys (text beyond is cut); others are 60. */
    private const TEXT_LIMITS = ['district' => 100, 'block' => 100, 'cluster' => 150, 'lac_name' => 100, 'school_name' => 255, 'infra_remarks' => 65000, 'remarks' => 65000];

    private const CHUNK = 500;

    /**
     * @return array{rows:int, saved:int, added:int, updated:int, matched:int, unmatched:int, skipped:int, unread:array<string,int>}
     */
    public function import(string $path, ?callable $progress = null): array
    {
        $rows = XlsxRows::read($path);
        $map = null;
        // 08-12-2026: the matched school gives the master IDs of the district / block / cluster (and their names, to report differences)
        $schools = DB::table('schools as s')
            ->leftJoin('districts as d', 'd.id', '=', 's.district_id')->leftJoin('blocks as b', 'b.id', '=', 's.block_id')->leftJoin('clusters as c', 'c.id', '=', 's.cluster_id')
            ->get(['s.udise_code', 's.id', 's.district_id', 's.block_id', 's.cluster_id', 'd.name as district', 'b.name as block', 'c.name as cluster'])
            ->keyBy('udise_code')->all();
        $existing = DB::table('infra_surveys')->pluck('id', 'udise_code')->all();
        $sum = ['rows' => 0, 'saved' => 0, 'added' => 0, 'updated' => 0, 'matched' => 0, 'unmatched' => 0, 'skipped' => 0, 'unread' => [], 'upper_class' => 0,
            'area_differs' => ['district' => 0, 'block' => 0, 'cluster' => 0]];
        $batch = [];
        $now = now();

        foreach ($rows as [$rowNo, $cells]) {
            if ($map === null) {
                $map = $this->headings($cells);

                continue;
            }
            $udise = preg_replace('/\D/', '', (string) ($cells[$map['fields']['udise_code']] ?? ''));
            if ($udise === '') {
                $sum['skipped']++; // the blank formula rows at the end of the sheet

                continue;
            }
            $sum['rows']++;
            $batch[$udise] = [$rowNo, $cells]; // a UDISE listed twice: the later row wins
            if (count($batch) >= self::CHUNK) {
                $this->save($batch, $map, $schools, $existing, $sum, $now);
                $batch = [];
                $progress && $progress($sum);
            }
        }
        if ($map === null) {
            throw new RuntimeException('The file has no heading row.');
        }
        if ($batch) {
            $this->save($batch, $map, $schools, $existing, $sum, $now);
        }
        arsort($sum['unread']);
        AuditLogger::log('infra_survey_imported', null, ['file' => basename($path)] + $sum);

        return $sum;
    }

    /** Heading cells → [fields => field => column]; a missing heading stops the import. */
    private function headings(array $cells): array
    {
        $byName = [];
        foreach ($cells as $col => $text) {
            $byName[self::normalise($text)] ??= $col;
        }
        $fields = $missing = [];
        foreach (self::COLUMNS as $field => $heading) {
            $col = null;
            foreach (array_merge([$heading], self::HEADING_ALIASES[$field] ?? []) as $h) {
                $col ??= $byName[self::normalise($h)] ?? null;
            }
            $col ? $fields[$field] = $col : $missing[] = $heading;
        }
        foreach (self::OPTIONAL_COLUMNS as $field => $heading) {
            if ($col = $byName[self::normalise($heading)] ?? null) {
                $fields[$field] = $col;
            }
        }
        if ($missing) {
            throw new RuntimeException('The file does not match the Infrastructure Survey layout. Missing column(s): '.implode('; ', $missing));
        }

        return ['fields' => $fields];
    }

    /** One chunk: upsert the schools by UDISE, in one transaction. */
    private function save(array $batch, array $map, array $schools, array &$existing, array &$sum, $now): void
    {
        $surveyRows = [];
        foreach ($batch as $udise => [$rowNo, $cells]) {
            $school = $schools[$udise] ?? null;
            $row = ['udise_code' => $udise, 'school_id' => $school?->id, 'district_id' => $school?->district_id, 'block_id' => $school?->block_id,
                'cluster_id' => $school?->cluster_id, 'source_row' => $rowNo, 'imported_at' => $now, 'updated_at' => $now];
            foreach ($map['fields'] as $field => $col) {
                if ($field === 'udise_code') {
                    continue;
                }
                $raw = $cells[$col] ?? null;
                $row[$field] = $this->clean($field, $raw, $sum);
                if ($field === 'class_up_to') { // 14-12-2026 (round 26): the upper class as a number
                    $row['upper_class'] = self::upperClass($raw === null ? null : (string) $raw);
                    if ($row['upper_class'] === null && $row['class_up_to'] !== null) {
                        $sum['unread']['upper_class'] = ($sum['unread']['upper_class'] ?? 0) + 1;
                    }
                    $row['upper_class'] !== null && $sum['upper_class']++;
                }
                if (isset(self::NUMBERS[$field])) { // the counts keep the cell as written too ("10 pairs 2 seater")
                    $txt = $raw === null ? '' : trim(preg_replace('/\s+/u', ' ', (string) $raw));
                    $row[$field === 'furniture_count' ? 'furniture_text' : $field.'_text'] = $txt === '' ? null : mb_substr($txt, 0, 120);
                }
            }
            $row['school_id'] !== null ? $sum['matched']++ : $sum['unmatched']++;
            if ($school) { // the survey's own names are kept; count where they differ from the master's
                foreach (['district', 'block', 'cluster'] as $level) {
                    if ($row[$level] !== null && self::sameName($row[$level]) !== self::sameName((string) $school->{$level})) {
                        $sum['area_differs'][$level]++;
                    }
                }
            }
            isset($existing[$udise]) ? $sum['updated']++ : $sum['added']++;
            $surveyRows[] = $row;
        }

        DB::transaction(function () use ($surveyRows, &$existing, &$sum, $now) {
            $columns = array_keys($surveyRows[0]);
            foreach ($surveyRows as &$r) {
                $r['created_at'] = $now;
            }
            unset($r);
            DB::table('infra_surveys')->upsert($surveyRows, ['udise_code'], array_values(array_diff($columns, ['udise_code'])));
            $ids = DB::table('infra_surveys')->whereIn('udise_code', array_column($surveyRows, 'udise_code'))->pluck('id', 'udise_code')->all();
            $existing += $ids;
            $sum['saved'] += count($surveyRows);
        });
    }

    /** A cell value for its column; an unreadable Yes / No or count is null and counted in $sum['unread']. */
    private function clean(string $field, mixed $raw, array &$sum): mixed
    {
        $text = $raw === null ? null : trim(preg_replace('/\s+/u', ' ', (string) $raw));
        if ($text === null || $text === '' || in_array(strtoupper($text), ['#NAME?', '#N/A', '#REF!', '#VALUE!', 'NA', 'N/A', '-'], true)) {
            return null;
        }
        if (in_array($field, InfraSurvey::YES_NO, true)) {
            $u = strtoupper($text);
            if (in_array($u, ['YES', 'Y'], true)) {
                return true;
            }
            if (in_array($u, ['NO', 'N'], true)) {
                return false;
            }
            $sum['unread'][$field] = ($sum['unread'][$field] ?? 0) + 1;

            return null;
        }
        if (isset(self::NUMBERS[$field])) {
            $n = self::count($text);
            if ($n !== null && $n <= self::NUMBERS[$field]) {
                return $n;
            }
            $sum['unread'][$field] = ($sum['unread'][$field] ?? 0) + 1;

            return null;
        }
        return mb_substr($text, 0, self::TEXT_LIMITS[$field] ?? 60);
    }

    /**
     * The number in a count cell written as text: "5", "5 nos", "10 pairs", "Class room no-3" → 5 / 10 / 3. "N seater"
     * describes the bench and is left out first ("10 pairs 2 seater" → 10). Null when no number or more than one
     * remains ("2/3", "desk 4 pair, table 2 pair"): the cell text is kept in the *_text column either way.
     */
    public static function count(string $text): ?int
    {
        $t = preg_replace('/\d+\s*-?\s*seat(er|ed)?s?/i', ' ', $text);
        preg_match_all('/\d+(?:\.0+)?(?!\d)/', $t, $m);

        return count($m[0]) === 1 ? (int) $m[0][0] : null;
    }

    /**
     * 14-12-2026 (round 26): the upper class (1–12) of a Class-Up-To cell, as written in 1,456 ways: "5", "V", "Class V",
     * "1 to 5", "I TO V", "Ka - V", "FIVE", "5(five)", "KG 1 to Class 5", "6 to 10", "XII". A range gives its largest
     * class. A 5-digit number is an Excel date made when "1-5" was typed (46027 = 5 Jan): its day is the upper class.
     * Null when no class number is found.
     */
    public static function upperClass(?string $text): ?int
    {
        $t = trim((string) $text);
        if ($t === '') {
            return null;
        }
        if (preg_match('/^\d{5}(\.0+)?$/', $t) && (int) $t >= 40000 && (int) $t <= 60000) {
            $day = (int) \Illuminate\Support\Carbon::create(1899, 12, 30)->addDays((int) $t)->format('j');

            return $day >= 1 && $day <= 12 ? $day : null;
        }
        $t = mb_strtoupper($t);
        $words = ['TWELVE' => 12, 'ELEVEN' => 11, 'TEN' => 10, 'NINE' => 9, 'EIGHT' => 8, 'SEVEN' => 7, 'SIX' => 6, 'FIVE' => 5, 'FOUR' => 4, 'THREE' => 3, 'TWO' => 2, 'ONE' => 1];
        $roman = ['I' => 1, 'II' => 2, 'III' => 3, 'IV' => 4, 'V' => 5, 'VI' => 6, 'VII' => 7, 'VIII' => 8, 'IX' => 9, 'X' => 10, 'XI' => 11, 'XII' => 12];
        $nums = [];
        // tokens: digits, or runs of letters (so "VI-VIII", "Ka-V", "5(five)" split well)
        preg_match_all('/\d+|[A-Z]+/u', $t, $m);
        foreach ($m[0] as $tok) {
            if (ctype_digit($tok)) {
                $n = (int) $tok;
            } else {
                // "Vl to Vlll", "Class Xll": a small L typed for I
                $n = $words[$tok] ?? $roman[$tok] ?? (preg_match('/^[IVXL]+$/', $tok) ? ($roman[str_replace('L', 'I', $tok)] ?? null) : null);
            }
            if ($n !== null && $n >= 1 && $n <= 12) {
                $nums[] = $n;
            }
        }

        return $nums ? max($nums) : null;
    }

    /** Area name comparison: upper case, spaces collapsed ("KADAMTALA  CRC" = "Kadamtala CRC"). */
    public static function sameName(string $s): string
    {
        return mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $s)));
    }

    /** Heading comparison: lower case, letters and digits only. */
    public static function normalise(string $s): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($s));
    }
}
