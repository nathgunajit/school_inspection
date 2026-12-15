<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Simple rows + headings export, used for templates, error lists and list exports. */
class ArrayExport implements FromArray, WithHeadings, ShouldAutoSize, WithStyles
{
    /** @param array<string, string> $headerFills optional header colour per cell range, e.g. ['A1:B1' => '1565C0'] */
    public function __construct(private array $headings, private array $rows, private array $headerFills = []) {}

    /**
     * 15-12-2026 (round 42, user request "Excel File Downloads Load time issue"): a list download written by
     * App\Support\XlsxStream (seconds, flat memory) instead of PhpSpreadsheet with auto-size, which measured every cell.
     * Same headings and rows; the header row is bold white on blue and frozen.
     */
    public static function stream(self $export, string $fileName)
    {
        return \App\Support\XlsxStream::download($fileName, $export->headings, $export->rows);
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return $this->headings;
    }

    /** 04-12-2026: past this many rows a sheet gets columnWidths() instead of auto-size (27 s of 44,000 schools). */
    public const AUTO_SIZE_MAX_ROWS = 3000;

    /**
     * 04-12-2026: column widths from the headings and the first 500 rows (Excel letters => characters), for the big
     * sheets SchoolTemplateExport writes without ShouldAutoSize.
     *
     * @return array<string, int>
     */
    public function columnWidths(): array
    {
        $widths = [];
        foreach (array_merge([$this->headings], array_slice($this->rows, 0, 500)) as $row) {
            foreach (array_values((array) $row) as $i => $v) {
                $widths[$i] = max($widths[$i] ?? 8, min(60, mb_strlen((string) $v) + 2));
            }
        }
        $out = [];
        foreach ($widths as $i => $w) {
            $out[\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1)] = $w;
        }

        return $out;
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('A2');

        $styles = [1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '4338CA']]]];
        foreach ($this->headerFills as $range => $rgb) {
            $styles[$range] = ['fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => $rgb]]];
        }

        return $styles;
    }
}
