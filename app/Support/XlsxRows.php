<?php

namespace App\Support;

use RuntimeException;
use XMLReader;
use ZipArchive;

/**
 * 08-12-2026: streams the rows of the first worksheet of an .xlsx without loading the workbook (the Infrastructure
 * Survey sheet is 319 MB of XML: PhpSpreadsheet would need several GB). Yields [rowNumber, [column letter => value]]
 * with the CACHED value of every cell (<v>), so formula cells give their last computed value and the formula text is
 * ignored. Shared strings (t="s"), formula strings (t="str"), inline strings and numbers are read; booleans as "1"/"0".
 */
class XlsxRows
{
    public static function read(string $path): \Generator
    {
        if (! is_file($path)) {
            throw new RuntimeException("File not found: $path");
        }
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException("Not an .xlsx file: $path");
        }
        $sheet = self::firstSheetPath($zip);
        $shared = self::sharedStrings($zip);
        $zip->close();

        $xml = new XMLReader;
        if (! $xml->open('zip://'.str_replace('\\', '/', realpath($path)).'#'.$sheet, null, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new RuntimeException("Cannot read $sheet in $path");
        }
        $row = null;
        $cells = [];
        while ($xml->read()) {
            if ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 'row') {
                $row = (int) $xml->getAttribute('r');
                $cells = [];
                if ($xml->isEmptyElement) {
                    yield [$row, []];
                    $row = null;
                }
            } elseif ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 'c' && $row !== null) {
                $ref = (string) $xml->getAttribute('r');
                $type = (string) $xml->getAttribute('t');
                $col = rtrim($ref, '0123456789');
                $value = self::cellValue($xml, $type, $shared);
                if ($value !== null && $value !== '') {
                    $cells[$col] = $value;
                }
            } elseif ($xml->nodeType === XMLReader::END_ELEMENT && $xml->localName === 'row' && $row !== null) {
                yield [$row, $cells];
                $row = null;
            }
        }
        $xml->close();
    }

    /** The cached value of the <c> the reader is on (it is left on that cell's end). */
    private static function cellValue(XMLReader $xml, string $type, array $shared): ?string
    {
        if ($xml->isEmptyElement) {
            return null;
        }
        $depth = $xml->depth;
        $v = null;
        $inline = '';
        while ($xml->read() && ! ($xml->nodeType === XMLReader::END_ELEMENT && $xml->localName === 'c' && $xml->depth === $depth)) {
            if ($xml->nodeType !== XMLReader::ELEMENT) {
                continue;
            }
            if ($xml->localName === 'v') {
                $v = $xml->readString();
            } elseif ($xml->localName === 't' && $type === 'inlineStr') {
                $inline .= $xml->readString();
            }
        }

        return match ($type) {
            's' => $v === null ? null : ($shared[(int) $v] ?? null),
            'inlineStr' => $inline,
            default => $v, // 'str' (formula text result), 'n', 'b', 'e'
        };
    }

    /** All shared strings (rich text runs joined). */
    private static function sharedStrings(ZipArchive $zip): array
    {
        $data = $zip->getFromName('xl/sharedStrings.xml');
        if ($data === false) {
            return [];
        }
        $xml = new XMLReader;
        $xml->XML($data, null, LIBXML_NONET | LIBXML_COMPACT);
        $out = [];
        $cur = null;
        while ($xml->read()) {
            if ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 'si') {
                $cur = '';
                if ($xml->isEmptyElement) {
                    $out[] = '';
                    $cur = null;
                }
            } elseif ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 't' && $cur !== null) {
                $cur .= $xml->readString();
            } elseif ($xml->nodeType === XMLReader::ELEMENT && in_array($xml->localName, ['rPh'], true)) {
                $xml->next(); // phonetic runs are not part of the text
            } elseif ($xml->nodeType === XMLReader::END_ELEMENT && $xml->localName === 'si' && $cur !== null) {
                $out[] = $cur;
                $cur = null;
            }
        }

        return $out;
    }

    /** Zip path of the first worksheet (workbook order), e.g. xl/worksheets/sheet1.xml. */
    private static function firstSheetPath(ZipArchive $zip): string
    {
        $wb = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($wb && $rels && preg_match('/<sheet\b[^>]*\br:id="([^"]+)"/', $wb, $m)
            && preg_match('/<Relationship\b[^>]*\bId="'.preg_quote($m[1], '/').'"[^>]*\bTarget="([^"]+)"/', $rels, $t)
            || ($wb && $rels && preg_match('/<sheet\b[^>]*\br:id="([^"]+)"/', $wb, $m)
                && preg_match('/<Relationship\b[^>]*\bTarget="([^"]+)"[^>]*\bId="'.preg_quote($m[1], '/').'"/', $rels, $t))) {
            $target = ltrim($t[1], '/');

            return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
        }

        return 'xl/worksheets/sheet1.xml';
    }
}
