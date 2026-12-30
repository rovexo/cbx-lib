<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Spreadsheet;

/**
 * Reads a CSV file as rows of plain values. The separator (semicolon, comma or tab) is taken from
 * the first line; numbers come as numbers, with a decimal comma where the separator is a semicolon.
 */
class CsvReader
{
    /**
     * @return list<list<int|float|string|null>> Each row as long as the widest; null for an empty cell
     */
    public function read(string $file): array
    {
        $content = @file_get_contents($file);

        if ($content === false) {
            throw new SpreadsheetException('Cannot read ' . basename($file));
        }

        // Excel writes UTF-8 with a mark in front, or UTF-16 for "Unicode text"
        if (strncmp($content, "\xEF\xBB\xBF", 3) === 0) {
            $content = substr($content, 3);
        } elseif (strncmp($content, "\xFF\xFE", 2) === 0 || strncmp($content, "\xFE\xFF", 2) === 0) {
            $content = (string) mb_convert_encoding($content, 'UTF-8', 'UTF-16');
        } elseif (!mb_check_encoding($content, 'UTF-8')) {
            $content = (string) mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $separator = $this->findSeparator($content);
        $handle = fopen('php://memory', 'r+');

        if ($handle === false) {
            throw new SpreadsheetException('No memory to read ' . basename($file));
        }

        fwrite($handle, $content);
        rewind($handle);

        $rows = [];
        $width = 0;

        while (($cells = fgetcsv($handle, null, $separator, '"', '')) !== false) {
            $row = [];
            foreach ($cells as $cell) {
                $row[] = $this->toValue((string) $cell, $separator);
            }
            // fgetcsv gives one null for an empty line
            $rows[] = ($cells === [null]) ? [] : $row;
            $width = max($width, count($row));
        }

        fclose($handle);

        while ($rows !== [] && array_filter($rows[count($rows) - 1], static fn ($value): bool => $value !== null) === []) {
            array_pop($rows);
        }

        return array_map(static fn (array $row): array => array_pad($row, $width, null), $rows);
    }

    protected function findSeparator(string $content): string
    {
        $end = strcspn($content, "\r\n");
        $line = substr($content, 0, ($end > 0) ? $end : 4096);
        $best = ';';
        $most = 0;

        foreach ([';', ',', "\t"] as $candidate) {
            $count = count(str_getcsv($line, $candidate, '"', ''));
            if ($count > $most) {
                $most = $count;
                $best = $candidate;
            }
        }

        return $best;
    }

    protected function toValue(string $cell, string $separator): int|float|string|null
    {
        $cell = trim($cell);

        if ($cell === '') {
            return null;
        }

        if (preg_match('/^-?\d{1,18}$/', $cell) === 1 && ($cell === '0' || $cell === '-0' || ltrim($cell, '-')[0] !== '0')) {
            return (int) $cell;
        }

        if (preg_match('/^-?\d+\.\d+$/', $cell) === 1) {
            return (float) $cell;
        }

        if ($separator !== ',' && preg_match('/^-?\d+,\d+$/', $cell) === 1) {
            return (float) str_replace(',', '.', $cell);
        }

        return $cell;
    }
}
