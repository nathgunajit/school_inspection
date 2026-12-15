<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;

/**
 * List downloads as PDF (23-11-2026): School, District, Block and Cluster Masters, My Schools,
 * Inspections / My Inspections and the Coverage Report.
 * A4 landscape, the official header, the standard background (inspections/partials/pdf-watermark)
 * and "Page X of Y" on every page. Rows are plain arrays in the order of their headings.
 */
class MasterPdf
{
    /**
     * 04-12-2026 (later, user request "the table heading must not repeat in the list"): rows per table for the capped lists
     * (My Inspections, Inspections in My Area, Network Issues: at most list_pdf_max_rows). One table, so DomPDF prints the
     * heading at the top of each page only (40-row tables printed it again every 40 rows, often mid-page).
     */
    public const ONE_TABLE = 1000;

    /** 15-12-2026 (round 42): headings whose blank cells stay blank (codes, phone, PIN, coordinates, IDs). */
    public const NOT_ZERO = '/udise|code|pin|mobile|phone|lat(itude)?\b|lng|long(itude)?\b|\bid\b|year/i';

    /** @param list<string> $headings  @param list<array> $rows  @param list<string> $filters "District: KOKRAJHAR (1801)" … */
    /** @param list<float> $widths 14-12-2026 (round 21): optional column widths in % (a wide table: fixed layout, compact heads) */
    public static function download(string $title, array $headings, array $rows, array $filters, string $file, array $area = [], int $chunk = 40, array $widths = [])
    {
        return self::sections($title, [['title' => null, 'headings' => $headings, 'rows' => $rows, 'widths' => $widths]], $filters, $file, $area, $chunk);
    }

    /**
     * Several tables in one PDF, each with an optional caption. "Records" counts the rows of the last section.
     *
     * @param list<array{title: ?string, headings: list<string>, rows: list<array>}> $sections
     * @param array<string, string> $area 04-12-2026: the officer card above the list (OfficerCard::for())
     * @param int $chunk rows per table: 40 keeps the big School Master PDFs within memory; ONE_TABLE for the capped lists
     */
    public static function sections(string $title, array $sections, array $filters, string $file, array $area = [], int $chunk = 40)
    {
        return self::view('admin.exports.master-pdf', [
            'title' => $title, 'sections' => array_map([self::class, 'prepareSection'], $sections), 'filters' => $filters, 'area' => $area, 'chunk' => max(1, $chunk),
            'records' => count(end($sections)['rows'] ?? []),
        ], 'landscape', $file);
    }

    /**
     * Any PDF view with the shared parts: logos and generated time passed in as $logos / $generatedAt,
     * "Page X of Y" stamped at the bottom right (23-11-2026; also the Rating Report PDF).
     */
    public static function view(string $view, array $data, string $orientation, string $file)
    {
        $dompdf = Pdf::loadView($view, $data + ['logos' => PdfLogos::all(), 'generatedAt' => now()])
            ->setPaper('a4', $orientation)->getDomPDF();
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 40 - 62, $canvas->get_height() - 28, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 7.5, [0.28, 0.33, 0.41]);

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$file.'"',
        ]);
    }

    /**
     * 15-12-2026 (round 42, user request "PDF report Total Summary Highlight or 0 value"): marks the Total rows
     * ('total_rows', printed bold on a blue band), a Summary section ('summary', tinted), and prints 0 in the blank cells
     * of number columns (numericColumns()). The Sl column is never filled.
     */
    public static function prepareSection(array $sec): array
    {
        $headings = array_values($sec['headings'] ?? []);
        $numeric = self::numericColumns($sec);
        $totals = [];
        foreach ($sec['rows'] as $i => $row) {
            $cells = array_values((array) $row);
            foreach ($numeric as $c) {
                if (self::blank($cells[$c] ?? null)) {
                    $cells[$c] = '0';
                }
            }
            $sec['rows'][$i] = $cells;
            if (self::isTotalRow($cells, $headings)) {
                $totals[] = $i;
            }
        }
        $sec['total_rows'] = $totals;
        $sec['summary'] = ($sec['summary'] ?? false) || strcasecmp(trim((string) ($sec['title'] ?? '')), 'Summary') === 0;

        return $sec;
    }

    /** Columns (0-based) whose filled cells are all numbers ("1,234", "12.5", "45 %"), with at least one filled; Sl excluded. */
    public static function numericColumns(array $sec): array
    {
        $headings = array_values($sec['headings'] ?? []);
        $out = [];
        foreach ($headings as $c => $h) {
            // identifiers and coordinates are numbers too, but a blank one is unknown, not 0
            if (preg_match('/^sl\.?$/i', trim((string) $h)) || preg_match(self::NOT_ZERO, (string) $h)) {
                continue;
            }
            $filled = 0;
            foreach ($sec['rows'] ?? [] as $row) {
                $v = array_values((array) $row)[$c] ?? null;
                if (self::blank($v)) {
                    continue;
                }
                if (! is_int($v) && ! is_float($v) && ! preg_match('/^-?[\d,]*\.?\d+\s*%?$/', trim((string) $v))) {
                    continue 2;
                }
                $filled++;
            }
            if ($filled > 0) {
                $out[] = $c;
            }
        }

        return $out;
    }

    private static function blank($v): bool
    {
        return $v === null || (is_string($v) && in_array(trim($v), ['', '—', '-'], true));
    }

    /** A row whose first text cell (after Sl) is "Total…" or "Grand total…". */
    private static function isTotalRow(array $cells, array $headings): bool
    {
        foreach ($cells as $c => $v) {
            if (preg_match('/^sl\.?$/i', trim((string) ($headings[$c] ?? ''))) || self::blank($v) || is_numeric($v)) {
                continue;
            }

            return (bool) preg_match('/^(grand\s+)?total\b/i', trim((string) $v));
        }

        return false;
    }

    /** The PDF row cap (DomPDF cannot lay out tens of thousands of rows). */
    public static function maxRows(): int
    {
        return (int) config('inspection.master_pdf_max_rows', 3000);
    }

    /** Longer runs for big lists (one district of schools: about 70 s and 650 MB). */
    public static function prepare(): void
    {
        set_time_limit(300);
        if ($mem = config('inspection.import_memory')) {
            @ini_set('memory_limit', (string) $mem);
        }
    }
}
