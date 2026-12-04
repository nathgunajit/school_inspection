<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;

/** Workbook of titled ArrayExport sheets (district school template, school count report). */
class SchoolTemplateExport implements WithMultipleSheets
{
    private array $sheets;

    /** Pairs of [ArrayExport, title] or, for the template, (schools, clusters, clustersTitle). */
    public function __construct(ArrayExport|array $first, ?ArrayExport $second = null, string $secondTitle = 'Clusters')
    {
        $this->sheets = is_array($first) ? $first : [[$first, 'Schools'], [$second, $secondTitle]];
    }

    public function sheets(): array
    {
        // 04-12-2026: a sheet over ArrayExport::AUTO_SIZE_MAX_ROWS rows (the Coverage Report's state-wide school list)
        // gets fixed column widths: auto-size measured every cell, about 27 s of the 44,000-school download
        return array_map(fn ($p) => count($p[0]->array()) > ArrayExport::AUTO_SIZE_MAX_ROWS ? new class($p[0], mb_substr($p[1], 0, 31)) implements \Maatwebsite\Excel\Concerns\FromArray, \Maatwebsite\Excel\Concerns\WithHeadings, \Maatwebsite\Excel\Concerns\WithColumnWidths, \Maatwebsite\Excel\Concerns\WithStyles, WithTitle {
            public function __construct(private ArrayExport $inner, private string $name) {}

            public function array(): array { return $this->inner->array(); }

            public function headings(): array { return $this->inner->headings(); }

            public function columnWidths(): array { return $this->inner->columnWidths(); }

            public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet): array { return $this->inner->styles($sheet); }

            public function title(): string { return $this->name; }
        } : new class($p[0], mb_substr($p[1], 0, 31)) implements \Maatwebsite\Excel\Concerns\FromArray, \Maatwebsite\Excel\Concerns\WithHeadings, \Maatwebsite\Excel\Concerns\ShouldAutoSize, \Maatwebsite\Excel\Concerns\WithStyles, WithTitle {
            public function __construct(private ArrayExport $inner, private string $name) {}

            public function array(): array { return $this->inner->array(); }

            public function headings(): array { return $this->inner->headings(); }

            public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet): array { return $this->inner->styles($sheet); }

            public function title(): string { return $this->name; }
        }, array_filter($this->sheets, fn ($p) => $p[0] !== null));
    }
}
