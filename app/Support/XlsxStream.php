<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * 15-12-2026 (round 42, user request "Excel File Downloads Load time issue"): a fast .xlsx writer for big, plain lists.
 *
 * PhpSpreadsheet (maatwebsite/excel) keeps every cell of the workbook in memory as an object and then writes it: the
 * whole-state School Master (44,000 schools x 22 columns) took 2-3 minutes and ~650 MB. This writes the sheet XML
 * straight to a temporary file row by row (rows may come from a generator / lazy query, so memory stays flat) and zips
 * it, which takes seconds.
 *
 * One sheet: optional title lines, a bold white-on-blue header row (frozen), column widths from the headings and the
 * first 500 rows (as ArrayExport::columnWidths()). Strings are inline strings (t="inlineStr", read by PhpSpreadsheet
 * and App\Support\XlsxRows alike), so a UDISE code or a mobile number stays text; PHP ints / floats are numbers.
 * Branded exports with logos and merged title blocks keep using PhpSpreadsheet.
 */
class XlsxStream
{
    private const SAMPLE = 500;

    /**
     * @param list<string> $headings
     * @param iterable<array> $rows plain arrays in the order of the headings
     * @param list<string> $titleLines lines above the header (the first one bold)
     */
    public static function download(string $fileName, array $headings, iterable $rows, array $titleLines = [], string $sheet = 'Sheet1'): BinaryFileResponse
    {
        $path = self::write($headings, $rows, $titleLines, $sheet);

        return response()->download($path, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /** Writes the workbook to a temporary file and returns its path (the caller deletes it). */
    public static function write(array $headings, iterable $rows, array $titleLines = [], string $sheet = 'Sheet1'): string
    {
        $headings = array_values($headings);
        $sheetName = mb_substr(trim(preg_replace('~[\[\]\*\?/\\\\:]~', ' ', $sheet)) ?: 'Sheet1', 0, 31);
        $cols = max(1, count($headings));
        $letters = [];
        for ($i = 1; $i <= $cols + 1; $i++) {
            $letters[] = self::letter($i);
        }

        // the first rows decide the column widths, so they are held back until the <cols> element is written
        $sample = [];
        $iterator = (function () use ($rows) { yield from $rows; })();
        while ($iterator->valid() && count($sample) < self::SAMPLE) {
            $sample[] = array_values((array) $iterator->current());
            $iterator->next();
        }
        $widths = [];
        foreach (array_merge([$headings], $sample) as $row) {
            foreach ($row as $i => $v) {
                $widths[$i] = max($widths[$i] ?? 8, min(60, mb_strlen((string) $v) + 2));
            }
        }

        $sheetFile = tempnam(sys_get_temp_dir(), 'xls');
        $out = fopen($sheetFile, 'wb');
        $head = count($titleLines) + 1; // the header row number
        fwrite($out, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n"
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="'.$head.'" topLeftCell="A'.($head + 1).'" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="15"/><cols>');
        foreach ($widths as $i => $w) {
            fwrite($out, '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$w.'" customWidth="1"/>');
        }
        fwrite($out, '</cols><sheetData>');

        $r = 0;
        $buffer = '';
        $emit = function (array $cells, int $style = 0) use (&$r, &$buffer, $out, $letters) {
            $r++;
            $xml = '<row r="'.$r.'">';
            foreach (array_values($cells) as $i => $v) {
                if ($v === null || $v === '') {
                    continue;
                }
                $ref = ($letters[$i] ?? self::letter($i + 1)).$r;
                $s = $style ? ' s="'.$style.'"' : '';
                if ((is_int($v) || is_float($v)) && is_finite((float) $v)) {
                    $xml .= '<c r="'.$ref.'"'.$s.'><v>'.$v.'</v></c>';
                } else {
                    $xml .= '<c r="'.$ref.'"'.$s.' t="inlineStr"><is><t xml:space="preserve">'.self::esc((string) $v).'</t></is></c>';
                }
            }
            $buffer .= $xml.'</row>';
            if (strlen($buffer) > 262144) {
                fwrite($out, $buffer);
                $buffer = '';
            }
        };

        foreach (array_values($titleLines) as $i => $line) {
            $emit([$line], $i === 0 ? 2 : 0);
        }
        $emit($headings, 1);
        foreach ($sample as $row) {
            $emit($row);
        }
        unset($sample);
        while ($iterator->valid()) {
            $emit(array_values((array) $iterator->current()));
            $iterator->next();
        }
        fwrite($out, $buffer.'</sheetData>'
            .($cols ? '<autoFilter ref="A'.$head.':'.$letters[$cols - 1].$head.'"/>' : '')
            .'<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/></worksheet>');
        fclose($out);

        $zipFile = tempnam(sys_get_temp_dir(), 'xlz');
        $zip = new ZipArchive;
        $zip->open($zipFile, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.self::esc($sheetName).'" sheetId="1" r:id="rId1"/></sheets>'
            .($cols ? '<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">\''.self::esc(str_replace("'", "''", $sheetName)).'\'!$A$'.$head.':$'.$letters[$cols - 1].'$'.$head.'</definedName></definedNames>' : '')
            .'</workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="13"/><color rgb="FF0D47A1"/><name val="Calibri"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF1565C0"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>');
        $zip->addFile($sheetFile, 'xl/worksheets/sheet1.xml');
        // the fastest deflate level: the state-wide sheet (~60 MB of XML) zips in ~2 s instead of ~9 s, a slightly larger file
        $zip->setCompressionName('xl/worksheets/sheet1.xml', ZipArchive::CM_DEFLATE, 1);
        $zip->close();
        @unlink($sheetFile);

        return $zipFile;
    }

    /** 1 → A, 27 → AA. */
    public static function letter(int $n): string
    {
        $s = '';
        while ($n > 0) {
            $m = ($n - 1) % 26;
            $s = chr(65 + $m).$s;
            $n = intdiv($n - 1, 26);
        }

        return $s;
    }

    private static function esc(string $v): string
    {
        // most cells need nothing: skip the regex and escaping for them (a million cells in the state-wide list)
        if (! preg_match('/[&<>"\'\x00-\x08\x0B\x0C\x0E-\x1F]/', $v)) {
            return $v;
        }
        // characters XML 1.0 does not allow (control codes other than tab / newline / carriage return) are dropped
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $v) ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
