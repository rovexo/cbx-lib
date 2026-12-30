<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Spreadsheet;

use XMLReader;
use ZipArchive;

/**
 * Reads the cells of an Excel workbook's first sheet (.xlsx) as plain values.
 *
 * A workbook is a zip of XML files. This reads what a table of values needs and nothing else:
 * numbers, texts, yes/no, and for a formula the result Excel kept with it. No styles, no number
 * formats (a date comes as Excel's day number), no other sheets.
 */
class XlsxReader
{
    /** Refuse a part that unpacks to more than this: a table for a matrix is nowhere near */
    protected const MAX_PART_BYTES = 128 * 1024 * 1024;

    protected const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    /**
     * @return list<list<int|float|string|bool|null>> Rows from the first to the last with a value, each as long as the
     *                                                 widest; null for an empty cell
     */
    public function read(string $file): array
    {
        $zip = new ZipArchive();

        if ($zip->open($file, ZipArchive::RDONLY) !== true) {
            throw new SpreadsheetException('Not a zip file: ' . basename($file));
        }

        try {
            $parts = $this->findParts($zip);
            $strings = ($parts['strings'] !== null) ? $this->readSharedStrings($this->getPart($zip, $parts['strings'])) : [];

            return $this->readSheet($this->getPart($zip, $parts['sheet']), $strings);
        } finally {
            $zip->close();
        }
    }

    /**
     * @return array{sheet: string, strings: string|null} Where the first sheet and the shared texts are in the zip
     */
    protected function findParts(ZipArchive $zip): array
    {
        $sheet = null;
        $strings = null;
        $firstSheetId = null;

        $workbook = $zip->getFromName('xl/workbook.xml');

        if ($workbook !== false && preg_match('/<(?:\w+:)?sheet\b[^>]*\br:id="([^"]+)"/', $workbook, $match) === 1) {
            $firstSheetId = $match[1];
        }

        $relations = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($relations !== false && preg_match_all('/<Relationship\b[^>]*>/', $relations, $matches) > 0) {
            foreach ($matches[0] as $relation) {
                $id = preg_match('/\bId="([^"]+)"/', $relation, $m) === 1 ? $m[1] : '';
                $target = preg_match('/\bTarget="([^"]+)"/', $relation, $m) === 1 ? html_entity_decode($m[1], ENT_QUOTES | ENT_XML1) : '';
                $type = preg_match('/\bType="([^"]+)"/', $relation, $m) === 1 ? $m[1] : '';
                $path = ($target !== '' && $target[0] === '/') ? ltrim($target, '/') : 'xl/' . $target;

                if ($firstSheetId !== null && $id === $firstSheetId) {
                    $sheet = $path;
                } elseif (substr($type, -14) === '/sharedStrings') {
                    $strings = $path;
                }
            }
        }

        $sheet = ($sheet !== null && $zip->locateName($sheet) !== false) ? $sheet : 'xl/worksheets/sheet1.xml';
        $strings = $strings ?? 'xl/sharedStrings.xml';

        if ($zip->locateName($sheet) === false) {
            throw new SpreadsheetException('No sheet in the workbook');
        }

        return ['sheet' => $sheet, 'strings' => ($zip->locateName($strings) !== false) ? $strings : null];
    }

    protected function getPart(ZipArchive $zip, string $name): string
    {
        $stat = $zip->statName($name);

        if ($stat === false || $stat['size'] > self::MAX_PART_BYTES) {
            throw new SpreadsheetException('Part ' . $name . ' is missing or too large', SpreadsheetException::TOO_LARGE);
        }

        $content = $zip->getFromName($name);

        if ($content === false) {
            throw new SpreadsheetException('Part ' . $name . ' cannot be unpacked');
        }

        return $content;
    }

    /**
     * @return list<string> The workbook's texts; a cell refers to one by its place in the list
     */
    protected function readSharedStrings(string $xml): array
    {
        $reader = $this->open($xml);
        $strings = [];
        $current = null;
        $inPhonetic = 0;

        while ($reader->read()) {
            $isMain = $reader->namespaceURI === self::NS_MAIN;

            if ($reader->nodeType === XMLReader::ELEMENT && $isMain) {
                if ($reader->localName === 'si') {
                    $current = '';
                    if ($reader->isEmptyElement) {
                        $strings[] = '';
                        $current = null;
                    }
                } elseif ($reader->localName === 'rPh' && !$reader->isEmptyElement) {
                    // How a text is read aloud (Japanese): not part of it
                    $inPhonetic++;
                } elseif ($reader->localName === 't' && $current !== null && $inPhonetic === 0) {
                    $current .= $reader->readString();
                }
            } elseif ($reader->nodeType === XMLReader::END_ELEMENT && $isMain) {
                if ($reader->localName === 'si' && $current !== null) {
                    $strings[] = $current;
                    $current = null;
                } elseif ($reader->localName === 'rPh') {
                    $inPhonetic--;
                }
            }
        }

        $reader->close();

        return $strings;
    }

    /**
     * @param list<string> $strings
     * @return list<list<int|float|string|bool|null>>
     */
    protected function readSheet(string $xml, array $strings): array
    {
        $reader = $this->open($xml);
        $cells = [];
        $lastRow = 0;
        $lastColumn = -1;
        $row = 0;
        $column = -1;

        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT || $reader->namespaceURI !== self::NS_MAIN) {
                continue;
            }

            if ($reader->localName === 'row') {
                $number = (int) $reader->getAttribute('r');
                $row = ($number > 0) ? $number : $row + 1;
                $column = -1;
                continue;
            }

            if ($reader->localName !== 'c') {
                continue;
            }

            $reference = (string) $reader->getAttribute('r');
            $column = ($reference !== '') ? $this->getColumnIndex($reference) : $column + 1;
            $type = (string) $reader->getAttribute('t');

            if ($reader->isEmptyElement) {
                continue;
            }

            $value = $this->readCell($reader, $type, $strings);

            if ($value === null || $value === '') {
                continue;
            }

            $cells[$row][$column] = $value;
            $lastRow = max($lastRow, $row);
            $lastColumn = max($lastColumn, $column);
        }

        $reader->close();

        $rows = [];

        for ($number = 1; $number <= $lastRow; $number++) {
            $line = [];
            for ($index = 0; $index <= $lastColumn; $index++) {
                $line[] = $cells[$number][$index] ?? null;
            }
            $rows[] = $line;
        }

        return $rows;
    }

    /**
     * The value of the cell the reader stands on, and moves the reader to the cell's end.
     *
     * @param list<string> $strings
     */
    protected function readCell(XMLReader $reader, string $type, array $strings): int|float|string|bool|null
    {
        $raw = null;
        $inline = null;
        $depth = $reader->depth;

        while ($reader->read() && $reader->depth > $depth) {
            if ($reader->nodeType !== XMLReader::ELEMENT || $reader->namespaceURI !== self::NS_MAIN) {
                continue;
            }
            if ($reader->localName === 'v') {
                $raw = $reader->readString();
            } elseif ($reader->localName === 't' && $type === 'inlineStr') {
                $inline = ($inline ?? '') . $reader->readString();
            }
        }

        if ($type === 'inlineStr') {
            return $inline;
        }

        if ($raw === null) {
            return null;
        }

        return match ($type) {
            's' => $strings[(int) $raw] ?? null,
            'b' => $raw === '1',
            'str', 'e' => $raw,
            default => $this->toNumber($raw),
        };
    }

    protected function toNumber(string $raw): int|float|string
    {
        if (!is_numeric($raw)) {
            return $raw;
        }

        if (preg_match('/^-?\d{1,18}$/', $raw) === 1) {
            return (int) $raw;
        }

        $value = (float) $raw;

        // "475.0" and "1E+3" are whole numbers too
        return (is_finite($value) && floor($value) === $value && abs($value) < 1e15) ? (int) $value : $value;
    }

    /**
     * @param string $reference A cell's name, such as "AB12"
     * @return int The column, counted from 0
     */
    protected function getColumnIndex(string $reference): int
    {
        $index = 0;
        $length = strlen($reference);

        for ($i = 0; $i < $length; $i++) {
            $letter = ord($reference[$i]) & ~0x20;
            if ($letter < 65 || $letter > 90) {
                break;
            }
            $index = $index * 26 + ($letter - 64);
        }

        return $index - 1;
    }

    protected function open(string $xml): XMLReader
    {
        $reader = new XMLReader();

        if (!$reader->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_NOWARNING | LIBXML_NOERROR)) {
            throw new SpreadsheetException('Part is no XML');
        }

        return $reader;
    }
}
