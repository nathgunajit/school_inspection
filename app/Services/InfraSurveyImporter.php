<?php

namespace App\Services;

use App\Models\InfraSurvey;
use App\Support\XlsxRows;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * 08-12-2026 (user request): imports the districts' Infrastructure Survey
 * (Documents/43686 Nos Schools Data from District of Infrastructure Survey.xlsx) into infra_surveys (one row per
 * school, keyed by UDISE) and infra_survey_photos (one row per Google Drive link). Re-runnable: a school is updated
 * in place and its photo rows are replaced. Columns are found by their heading text, so a moved column still imports.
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

    /** [photo category, heading]; one category may come from several columns (solar). */
    public const PHOTO_COLUMNS = [
        ['classrooms', 'Photos of classrooms'],
        ['girls_toilet', 'If Available Photo of Girls Toilet'],
        ['boys_toilet', 'Photo of Boys Toilet'],
        ['cwsn_toilet', 'Photo of CWSN Toilet With Ramp'],
        ['solar', 'Photo of Solar Panel If available.'],
        ['solar', 'If Solar Availabel Photo of Solar Panel'],
        ['electricity', 'If Electricty Available Provide Photo'],
        ['library_room', 'iF Library Available Provide Photos'],
        ['library_corner', 'iF Library Corner Available Provide Photos'],
        ['integrated_science_lab', 'If  Intrigrated Science Lab Availale Provide Photo'],
        ['biology_lab', 'If Biology lab Available, Provide Photo'],
        ['chemistry_lab', 'If Chemistry lab Available, Provide Photo'],
        ['physics_lab', 'If  Physics Lab Available, Provide Photo'],
        ['drinking_water', 'If  Drinking Water Facility Availble  , Provide Photo'],
        ['boundary_wall', 'Photo of Boundary Wall/Without Boundary Wall'],
        ['ramp', 'If Available, Photo of Ramp'],
        ['furniture', 'Provide 2-3Nos of Furniture Photos'],
        ['campus', 'Photographs of School Campus (May provide a photo with field level engineer) (2-3Photos)'],
        ['kitchen_shed', 'If Available, Photo of Kitchen Shed.'],
    ];

    private const NUMBERS = ['existing_classrooms' => 65535, 'furniture_count' => 4294967295];

    /** Column sizes of infra_surveys (text beyond is cut); others are 60. */
    private const TEXT_LIMITS = ['district' => 100, 'block' => 100, 'cluster' => 150, 'school_name' => 255, 'infra_remarks' => 65000, 'remarks' => 65000];

    private const CHUNK = 500;

    /**
     * @return array{rows:int, saved:int, added:int, updated:int, matched:int, unmatched:int, photos:int, skipped:int, unread:array<string,int>}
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
        $sum = ['rows' => 0, 'saved' => 0, 'added' => 0, 'updated' => 0, 'matched' => 0, 'unmatched' => 0, 'photos' => 0, 'skipped' => 0, 'unread' => [],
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

    /** Heading cells → [fields => field => column, photos => [[category, column]]]; a missing heading stops the import. */
    private function headings(array $cells): array
    {
        $byName = [];
        foreach ($cells as $col => $text) {
            $byName[self::normalise($text)] ??= $col;
        }
        $fields = $photos = $missing = [];
        foreach (self::COLUMNS as $field => $heading) {
            ($col = $byName[self::normalise($heading)] ?? null) ? $fields[$field] = $col : $missing[] = $heading;
        }
        foreach (self::PHOTO_COLUMNS as [$cat, $heading]) {
            ($col = $byName[self::normalise($heading)] ?? null) ? $photos[] = [$cat, $col] : $missing[] = $heading;
        }
        if ($missing) {
            throw new RuntimeException('The file does not match the Infrastructure Survey layout. Missing column(s): '.implode('; ', $missing));
        }

        return ['fields' => $fields, 'photos' => $photos];
    }

    /** One chunk: upsert the schools by UDISE, then replace their photo rows, in one transaction. */
    private function save(array $batch, array $map, array $schools, array &$existing, array &$sum, $now): void
    {
        $surveyRows = [];
        $photoLinks = [];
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

            $sort = [];
            foreach ($map['photos'] as [$cat, $col]) {
                foreach (self::links($cells[$col] ?? null) as $url) {
                    $photoLinks[$udise][$cat.'|'.$url] = ['category' => $cat, 'url' => $url, 'sort' => $sort[$cat] = ($sort[$cat] ?? 0) + 1];
                }
            }
        }

        DB::transaction(function () use ($surveyRows, $photoLinks, &$existing, &$sum, $now) {
            $columns = array_keys($surveyRows[0]);
            foreach ($surveyRows as &$r) {
                $r['created_at'] = $now;
            }
            unset($r);
            DB::table('infra_surveys')->upsert($surveyRows, ['udise_code'], array_values(array_diff($columns, ['udise_code'])));
            $ids = DB::table('infra_surveys')->whereIn('udise_code', array_column($surveyRows, 'udise_code'))->pluck('id', 'udise_code')->all();
            $existing += $ids;
            DB::table('infra_survey_photos')->whereIn('infra_survey_id', array_values($ids))->delete();
            $insert = [];
            foreach ($photoLinks as $udise => $links) {
                foreach ($links as $p) {
                    $insert[] = ['infra_survey_id' => $ids[$udise], 'category' => $p['category'], 'url' => mb_substr($p['url'], 0, 500),
                        'sort' => min(255, $p['sort']), 'created_at' => $now, 'updated_at' => $now];
                }
            }
            foreach (array_chunk($insert, 1000) as $chunk) {
                DB::table('infra_survey_photos')->insert($chunk);
            }
            $sum['photos'] += count($insert);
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

    /** http(s) links in a cell ("a, b" or one per line), without duplicates. */
    public static function links(mixed $raw): array
    {
        if ($raw === null || trim((string) $raw) === '') {
            return [];
        }
        preg_match_all('#https?://[^\s,;]+#i', (string) $raw, $m);

        return array_values(array_unique($m[0]));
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
