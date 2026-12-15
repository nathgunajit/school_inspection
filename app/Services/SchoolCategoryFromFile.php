<?php

namespace App\Services;

use App\Support\XlsxRows;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * 14-12-2026 (round 29, user request): the School Master's category from a UDISE list such as
 * Documents/Assam_Schools_UDISE_Lat_Long.xlsx ("UDISE+ Code", "School Category" = "1 - Primary" ...).
 * The number before " - " is mapped by MasterImportService::UDISE_CATEGORY; an unknown number is counted, never created.
 * Only category_id changes (lat / long and every other field stay). Run by `php artisan schools:category-from-file`.
 */
class SchoolCategoryFromFile
{
    public const HEAD_UDISE = ['udise+ code', 'udise code', 'udise', 'udise_code'];

    public const HEAD_CATEGORY = ['school category', 'category', 'school_category'];

    /** @return array{rows:int, matched:int, unchanged:int, to_change:int, not_in_db:int, unknown:int, by_category:array<string,int>, changed_udise:list<string>} */
    public function sync(string $path, bool $dryRun = false): array
    {
        $catIds = DB::table('master_values')->where('type', 'category')->pluck('id', 'code');
        $labels = DB::table('master_values')->where('type', 'category')->pluck('label', 'id');
        $file = [];
        $cols = null;
        $unknown = 0;
        foreach (XlsxRows::read($path) as [, $row]) {
            if ($cols === null) {
                $cols = $this->headings($row);

                continue;
            }
            $udise = trim((string) ($row[$cols['udise']] ?? ''));
            $cat = trim((string) ($row[$cols['category']] ?? ''));
            if ($udise === '' || $cat === '') {
                continue;
            }
            $id = preg_match('/^\s*(\d+)/', $cat, $m) ? ($catIds[MasterImportService::UDISE_CATEGORY[(int) $m[1]] ?? ''] ?? null) : null;
            if ($id === null) {
                $unknown++;

                continue;
            }
            $file[$udise] = (int) $id;
        }
        if ($cols === null) {
            throw new RuntimeException('The file has no rows.');
        }

        $db = DB::table('schools')->whereNull('deleted_at')->pluck('category_id', 'udise_code');
        $sum = ['rows' => count($file) + $unknown, 'matched' => 0, 'unchanged' => 0, 'to_change' => 0, 'not_in_db' => 0,
            'unknown' => $unknown, 'by_category' => [], 'changed_udise' => []];
        $changes = [];
        foreach ($file as $udise => $id) {
            if (! $db->has($udise)) {
                $sum['not_in_db']++;

                continue;
            }
            $sum['matched']++;
            if ((int) $db[$udise] === $id) {
                $sum['unchanged']++;

                continue;
            }
            $changes[$id][] = (string) $udise;
        }
        foreach ($changes as $id => $list) {
            $sum['to_change'] += count($list);
            $sum['by_category'][$labels[$id] ?? (string) $id] = count($list);
            array_push($sum['changed_udise'], ...$list);
        }
        sort($sum['changed_udise']);
        if ($dryRun || $sum['to_change'] === 0) {
            return $sum;
        }

        DB::transaction(function () use ($changes, $sum, $path) {
            $now = now();
            foreach ($changes as $id => $list) {
                foreach (array_chunk($list, 1000) as $chunk) {
                    DB::table('schools')->whereIn('udise_code', $chunk)->update(['category_id' => $id, 'updated_at' => $now]);
                }
            }
            AuditLogger::log('schools_category_from_file', null, [
                'file' => basename($path), 'changed' => $sum['to_change'], 'by_category' => $sum['by_category'],
                'udise' => array_slice($sum['changed_udise'], 0, 500),
            ]);
        });
        DashboardStats::flush(); // the bulk update skips School's saved hook

        return $sum;
    }

    /** Column letters of the UDISE and category headings, matched by text. */
    private function headings(array $row): array
    {
        $find = function (array $names) use ($row) {
            foreach ($row as $col => $h) {
                if (in_array(mb_strtolower(trim((string) $h)), $names, true)) {
                    return $col;
                }
            }

            return null;
        };
        $udise = $find(self::HEAD_UDISE);
        $category = $find(self::HEAD_CATEGORY);
        if ($udise === null || $category === null) {
            throw new RuntimeException('The first row must have the headings "UDISE+ Code" and "School Category".');
        }

        return ['udise' => $udise, 'category' => $category];
    }
}
