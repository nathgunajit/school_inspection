<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Events\BeforeWriting;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;

/**
 * 14-12-2026 (round 21, user request "Excel and PDF report header top not properly visible: find and fix"): the Video Call
 * Verification Report sheet with a title block like the PDF header: rows 1–4 (Government of Assam, Samagra Shiksha Axom,
 * the report title, the filters and the generated time), each merged across the table and given its own height, a blank
 * row, the column heads in row 6 (wrapped, brand blue) and the calls from row 7. The panes are frozen under the heads, so
 * the heads stay visible while scrolling (the old sheet froze row 1 only and had no title).
 * 14-12-2026 (round 23, user request "Excel report header top not visible properly"): the title rows were merged across all
 * 18 columns (about 330 characters) and centred, so the text sat near column I, off the right of a normal screen, and the
 * top looked empty. Now the two logos sit at the top left (A1, B1), the title rows start at column C, left-aligned, the
 * filters line runs from A, and the sheet opens at the top left, so the whole title block shows without scrolling.
 */
class VskCallReportExport implements FromArray, WithHeadings, WithCustomStartCell, WithEvents, WithTitle, WithDrawings
{
    /** Logos [file, cell, name, max width, max height, offset x] in pixels: Assam in column A, SSA in column B. */
    private const LOGOS = [
        ['ASSAM GOVT LOGO.png', 'A1', 'Government of Assam', 44, 56, 2],
        ['SSA LOGO.png', 'B1', 'Samagra Shiksha', 124, 48, 14],
    ];

    /** The first column of the title rows 1–3 (A and B hold the logos). */
    private const TITLE_COL = 'C';

    public const HEAD_ROW = 6;

    /** Column widths (characters) in the order of VskCallReportController::HEADS. */
    private const WIDTHS = [6, 20, 20, 20, 24, 32, 20, 13, 9, 9, 10, 36, 36, 18, 9, 11, 11, 16];

    /** @param list<string> $chips the filter chips the PDF prints ("From: …") */
    public function __construct(private array $headings, private array $rows, private array $chips, private string $title) {}

    public function array(): array
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function startCell(): string
    {
        return 'A'.self::HEAD_ROW;
    }

    public function title(): string
    {
        return 'Video calls';
    }

    public function drawings(): array
    {
        $out = [];
        foreach (self::LOGOS as [$file, $cell, $name, $w, $h, $x]) {
            $path = public_path('logo/'.$file);
            if (! is_file($path)) {
                continue;
            }
            $d = new Drawing;
            $d->setName($name)->setPath($path)->setResizeProportional(true);
            $d->setWidthAndHeight($w, $h); // fits inside the box, keeping the proportions
            $d->setCoordinates($cell)->setOffsetX($x)->setOffsetY(8);
            $out[] = $d;
        }

        return $out;
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event) {
            $sheet = $event->sheet->getDelegate();
            $last = Coordinate::stringFromColumnIndex(count($this->headings));
            $h = self::HEAD_ROW;
            $end = $h + max(1, count($this->rows));

            $lines = [
                1 => ['GOVERNMENT OF ASSAM', 10, '64748B', 18],
                2 => ['Samagra Shiksha Axom', 12, '1E7A3E', 20],
                3 => [mb_strtoupper($this->title), 16, '0B2A5B', 28],
                4 => [implode('   ·   ', array_merge($this->chips, ['Generated: '.now()->format('d-m-Y H:i')])), 9, '334155', 30],
            ];
            foreach ($lines as $row => [$text, $size, $rgb, $height]) {
                $from = $row === 4 ? 'A' : self::TITLE_COL; // round 23: rows 1–3 right of the logos, the filters line from A
                $sheet->mergeCells("{$from}{$row}:{$last}{$row}");
                $sheet->setCellValue("{$from}{$row}", $text);
                $sheet->getStyle("{$from}{$row}")->applyFromArray([
                    'font' => ['bold' => $row !== 4, 'size' => $size, 'color' => ['rgb' => $rgb]],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'indent' => 1, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => false],
                ]);
                $sheet->getRowDimension($row)->setRowHeight($height);
            }
            $sheet->getStyle("A1:{$last}1")->applyFromArray(['borders' => ['top' => ['borderStyle' => Border::BORDER_THICK, 'color' => ['rgb' => '0D47A1']]]]);
            $sheet->getStyle("A3:{$last}3")->applyFromArray(['borders' => ['bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => 'F39223']]]]);
            $sheet->getStyle("A4:{$last}4")->applyFromArray(['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F7F9FC']]]);
            $sheet->getRowDimension(5)->setRowHeight(6);

            // column heads: wrapped, brand blue, tall enough for two lines
            $sheet->getStyle("A{$h}:{$last}{$h}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1565C0']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            ]);
            $sheet->getRowDimension($h)->setRowHeight(32);
            $sheet->getStyle("A{$h}:{$last}{$end}")->applyFromArray(['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'D8DEE8']]]]);
            $sheet->getStyle('A'.($h + 1).":{$last}{$end}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);

            foreach (self::WIDTHS as $i => $w) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i + 1))->setWidth($w);
            }
            $sheet->freezePane('A'.($h + 1));
            $sheet->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE)
                ->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd(1, $h);
        },
            // 14-12-2026 (round 23): every getStyle() above selects its range, and the last one (R6, the far right) made Excel
            // open scrolled to the right, past the title; select A1 just before the file is written
            BeforeWriting::class => function (BeforeWriting $event) {
                $event->writer->getDelegate()->getActiveSheet()->setSelectedCell('A1');
            },
        ];
    }
}
