<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Spreadsheet;

/**
 * Reads the cells of the first sheet of an Excel 97-2003 workbook (.xls) as plain values.
 *
 * Such a file is a small file system (a "compound file") holding one stream of records, the
 * workbook. This reads what a table of values needs: numbers, texts, yes/no, and for a formula the
 * result Excel kept with it. No styles, no number formats (a date comes as Excel's day number).
 * Files of Excel 95 and before, and files with a password, are refused.
 */
class XlsReader
{
    protected const SIGNATURE = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";

    /** Sector numbers from here up mean "none" or "end" */
    protected const NO_SECTOR = 0xFFFFFFFA;

    protected const RECORD_FORMULA = 0x0006;
    protected const RECORD_EOF = 0x000A;
    protected const RECORD_FILEPASS = 0x002F;
    protected const RECORD_CONTINUE = 0x003C;
    protected const RECORD_BOUNDSHEET = 0x0085;
    protected const RECORD_MULRK = 0x00BD;
    protected const RECORD_RSTRING = 0x00D6;
    protected const RECORD_SST = 0x00FC;
    protected const RECORD_LABELSST = 0x00FD;
    protected const RECORD_NUMBER = 0x0203;
    protected const RECORD_LABEL = 0x0204;
    protected const RECORD_BOOLERR = 0x0205;
    protected const RECORD_STRING = 0x0207;
    protected const RECORD_RK = 0x027E;
    protected const RECORD_BOF = 0x0809;

    protected const VERSION_EXCEL_97 = 0x0600;

    protected const ERRORS = [
        0x00 => '#NULL!',
        0x07 => '#DIV/0!',
        0x0F => '#VALUE!',
        0x17 => '#REF!',
        0x1D => '#NAME?',
        0x24 => '#NUM!',
        0x2A => '#N/A',
    ];

    /**
     * @return list<list<int|float|string|bool|null>> Rows from the first to the last with a value, each as long as the
     *                                                 widest; null for an empty cell
     */
    public function read(string $file): array
    {
        $data = @file_get_contents($file);

        if ($data === false || strncmp($data, self::SIGNATURE, 8) !== 0) {
            throw new SpreadsheetException('Not an Excel 97-2003 file: ' . basename($file));
        }

        return $this->readWorkbook($this->getWorkbookStream($data));
    }

    /**
     * @return string The workbook's records, taken out of the compound file
     */
    protected function getWorkbookStream(string $data): string
    {
        $sectorSize = 1 << $this->u16($data, 30);
        $miniSectorSize = 1 << $this->u16($data, 32);
        $tableSectorCount = $this->u32($data, 44);
        $miniCutoff = $this->u32($data, 56);

        if ($sectorSize < 128 || $sectorSize > 65536 || $miniSectorSize > $sectorSize) {
            throw new SpreadsheetException('The compound file has an impossible sector size');
        }

        // Where the sectors of the allocation table are: 109 named in the header, more in a chain
        $tableSectors = [];

        for ($i = 0; $i < 109 && count($tableSectors) < $tableSectorCount; $i++) {
            $tableSectors[] = $this->u32($data, 76 + 4 * $i);
        }

        $sector = $this->u32($data, 68);
        $perSector = intdiv($sectorSize, 4) - 1;

        for ($guard = $this->u32($data, 72); $guard > 0 && $sector < self::NO_SECTOR && count($tableSectors) < $tableSectorCount; $guard--) {
            $offset = ($sector + 1) * $sectorSize;
            for ($i = 0; $i < $perSector && count($tableSectors) < $tableSectorCount; $i++) {
                $tableSectors[] = $this->u32($data, $offset + 4 * $i);
            }
            $sector = $this->u32($data, $offset + 4 * $perSector);
        }

        $table = '';

        foreach ($tableSectors as $sector) {
            if ($sector < self::NO_SECTOR) {
                $table .= substr($data, ($sector + 1) * $sectorSize, $sectorSize);
            }
        }

        $directory = $this->readChain($data, $table, $this->u32($data, 48), $sectorSize, $sectorSize);
        $root = null;
        $book = null;

        for ($offset = 0; $offset + 128 <= strlen($directory); $offset += 128) {
            $nameLength = $this->u16($directory, $offset + 64);
            $type = ord($directory[$offset + 66]);

            if ($nameLength < 2 || $nameLength > 64) {
                continue;
            }

            $name = strtolower((string) mb_convert_encoding(substr($directory, $offset, $nameLength - 2), 'UTF-8', 'UTF-16LE'));
            $entry = ['start' => $this->u32($directory, $offset + 116), 'size' => $this->u32($directory, $offset + 120)];

            if ($type === 5) {
                $root = $entry;
            } elseif ($type === 2 && ($name === 'workbook' || ($name === 'book' && $book === null))) {
                $book = $entry;
            }
        }

        if ($book === null) {
            throw new SpreadsheetException('No workbook in the compound file');
        }

        if ($book['size'] >= $miniCutoff || $root === null) {
            return substr($this->readChain($data, $table, $book['start'], $sectorSize, $sectorSize), 0, $book['size']);
        }

        // A small stream sits in sectors of its own size, inside a stream that belongs to the root entry
        $container = substr($this->readChain($data, $table, $root['start'], $sectorSize, $sectorSize), 0, $root['size']);
        $miniTable = $this->readChain($data, $table, $this->u32($data, 60), $sectorSize, $sectorSize);

        return substr($this->readChain($container, $miniTable, $book['start'], $miniSectorSize, 0), 0, $book['size']);
    }

    /**
     * @param string $source What the sectors are in
     * @param string $table  For each sector, which one follows it (4 bytes each)
     * @param int    $base   Where sector 0 starts in $source
     * @return string The sectors of a chain, joined
     */
    protected function readChain(string $source, string $table, int $sector, int $sectorSize, int $base): string
    {
        $content = '';
        $limit = intdiv(strlen($table), 4);

        for ($guard = $limit; $guard > 0 && $sector < self::NO_SECTOR && $sector < $limit; $guard--) {
            $content .= substr($source, $base + $sector * $sectorSize, $sectorSize);
            $sector = $this->u32($table, $sector * 4);
        }

        return $content;
    }

    /**
     * @return list<list<int|float|string|bool|null>>
     */
    protected function readWorkbook(string $stream): array
    {
        if ($this->u16($stream, 0) !== self::RECORD_BOF || $this->u16($stream, 4) !== self::VERSION_EXCEL_97) {
            throw new SpreadsheetException('Written by Excel 95 or older', SpreadsheetException::OLD_EXCEL);
        }

        $length = strlen($stream);
        $sheetOffset = null;
        $stringRecords = [];
        $inStrings = false;

        for ($position = 0; $position + 4 <= $length;) {
            $id = $this->u16($stream, $position);
            $size = $this->u16($stream, $position + 2);
            $body = substr($stream, $position + 4, $size);
            $position += 4 + $size;

            if ($id === self::RECORD_EOF) {
                break;
            }

            if ($id === self::RECORD_FILEPASS) {
                throw new SpreadsheetException('The workbook has a password', SpreadsheetException::PROTECTED);
            }

            if ($id === self::RECORD_CONTINUE) {
                if ($inStrings) {
                    $stringRecords[] = $body;
                }
                continue;
            }

            $inStrings = ($id === self::RECORD_SST);

            if ($inStrings) {
                $stringRecords = [$body];
            } elseif ($id === self::RECORD_BOUNDSHEET && $sheetOffset === null && $size >= 6 && (ord($body[5]) & 0x0F) === 0) {
                // The first that is a sheet of cells (not a chart or a macro sheet)
                $sheetOffset = $this->u32($body, 0);
            }
        }

        if ($sheetOffset === null) {
            throw new SpreadsheetException('No sheet in the workbook');
        }

        return $this->readSheet($stream, $sheetOffset, $this->readSharedStrings($stringRecords));
    }

    /**
     * @param list<string> $strings
     * @return list<list<int|float|string|bool|null>>
     */
    protected function readSheet(string $stream, int $position, array $strings): array
    {
        $length = strlen($stream);
        $cells = [];
        $formulaCell = null;

        while ($position + 4 <= $length) {
            $id = $this->u16($stream, $position);
            $size = $this->u16($stream, $position + 2);
            $body = substr($stream, $position + 4, $size);
            $position += 4 + $size;

            if ($id === self::RECORD_EOF) {
                break;
            }

            if ($id === self::RECORD_STRING) {
                // The text a formula gave, in the record after the formula's
                if ($formulaCell !== null) {
                    $cells[$formulaCell[0]][$formulaCell[1]] = $this->readString($body, 0);
                    $formulaCell = null;
                }
                continue;
            }

            if ($size < 6) {
                continue;
            }

            $row = $this->u16($body, 0);
            $column = $this->u16($body, 2);

            switch ($id) {
                case self::RECORD_LABELSST:
                    $cells[$row][$column] = $strings[$this->u32($body, 6)] ?? null;
                    break;

                case self::RECORD_NUMBER:
                    $cells[$row][$column] = $this->toNumber($this->double($body, 6));
                    break;

                case self::RECORD_RK:
                    $cells[$row][$column] = $this->fromRk($this->u32($body, 6));
                    break;

                case self::RECORD_MULRK:
                    // One record for a run of numbers in a row: 6 bytes each, after the first column
                    for ($i = 0, $count = intdiv($size - 6, 6); $i < $count; $i++) {
                        $cells[$row][$column + $i] = $this->fromRk($this->u32($body, 6 + 6 * $i));
                    }
                    break;

                case self::RECORD_FORMULA:
                    if ($this->u16($body, 12) !== 0xFFFF) {
                        $cells[$row][$column] = $this->toNumber($this->double($body, 6));
                        break;
                    }
                    $kind = ord($body[6]);
                    if ($kind === 0) {
                        $formulaCell = [$row, $column];
                    } elseif ($kind === 1) {
                        $cells[$row][$column] = ord($body[8]) !== 0;
                    } elseif ($kind === 2) {
                        $cells[$row][$column] = self::ERRORS[ord($body[8])] ?? '#N/A';
                    }
                    break;

                case self::RECORD_BOOLERR:
                    if ($size >= 8) {
                        $cells[$row][$column] = (ord($body[7]) === 0) ? ord($body[6]) !== 0 : (self::ERRORS[ord($body[6])] ?? '#N/A');
                    }
                    break;

                case self::RECORD_LABEL:
                case self::RECORD_RSTRING:
                    $cells[$row][$column] = $this->readString($body, 6);
                    break;
            }
        }

        $lastRow = -1;
        $lastColumn = -1;

        foreach ($cells as $row => $values) {
            foreach ($values as $column => $value) {
                if ($value === null || $value === '') {
                    unset($cells[$row][$column]);
                    continue;
                }
                $lastRow = max($lastRow, $row);
                $lastColumn = max($lastColumn, $column);
            }
        }

        $rows = [];

        for ($row = 0; $row <= $lastRow; $row++) {
            $line = [];
            for ($column = 0; $column <= $lastColumn; $column++) {
                $line[] = $cells[$row][$column] ?? null;
            }
            $rows[] = $line;
        }

        return $rows;
    }

    /**
     * The workbook's texts; a cell refers to one by its place in the list. The list is one long
     * record cut into pieces of at most 8 kB, and a text can go on in the next piece - there with a
     * byte of its own that says whether its characters now take one byte or two.
     *
     * @param list<string> $records The record of the texts and those that continue it
     * @return list<string>
     */
    protected function readSharedStrings(array $records): array
    {
        if ($records === []) {
            return [];
        }

        $strings = [];
        $index = 0;
        $data = $records[0];
        $offset = 8;

        for ($left = $this->u32($data, 4); $left > 0; $left--) {
            if ($offset >= strlen($data)) {
                if (!isset($records[$index + 1])) {
                    break;
                }
                $data = $records[++$index];
                $offset = 0;
            }

            $characters = $this->u16($data, $offset);
            $flags = ord($data[$offset + 2] ?? "\0");
            $offset += 3;
            $skip = 0;

            // Formatting inside the text and reading aids come after the characters
            if (($flags & 0x08) !== 0) {
                $skip += 4 * $this->u16($data, $offset);
                $offset += 2;
            }
            if (($flags & 0x04) !== 0) {
                $skip += $this->u32($data, $offset);
                $offset += 4;
            }

            $wide = ($flags & 0x01) !== 0;
            $text = '';

            while ($characters > 0) {
                $available = strlen($data) - $offset;

                if ($available <= 0) {
                    if (!isset($records[$index + 1])) {
                        break 2;
                    }
                    $data = $records[++$index];
                    $wide = (ord($data[0] ?? "\0") & 0x01) !== 0;
                    $offset = 1;
                    continue;
                }

                $take = min($characters, $wide ? intdiv($available, 2) : $available);

                if ($take === 0) {
                    break 2;
                }

                $bytes = substr($data, $offset, $take * ($wide ? 2 : 1));
                $text .= $wide ? $bytes : (string) mb_convert_encoding($bytes, 'UTF-16LE', 'ISO-8859-1');
                $offset += strlen($bytes);
                $characters -= $take;
            }

            while ($skip > 0) {
                $available = strlen($data) - $offset;

                if ($available >= $skip) {
                    $offset += $skip;
                    break;
                }

                if (!isset($records[$index + 1])) {
                    break;
                }

                $skip -= max(0, $available);
                $data = $records[++$index];
                $offset = 0;
            }

            $strings[] = (string) mb_convert_encoding($text, 'UTF-8', 'UTF-16LE');
        }

        return $strings;
    }

    /**
     * @return string A text that stands in a record of its own: its length in two bytes, then as in the list of texts
     */
    protected function readString(string $body, int $offset): string
    {
        $characters = $this->u16($body, $offset);
        $flags = ord($body[$offset + 2] ?? "\0");
        $offset += 3;

        if (($flags & 0x08) !== 0) {
            $offset += 2;
        }
        if (($flags & 0x04) !== 0) {
            $offset += 4;
        }

        if (($flags & 0x01) !== 0) {
            return (string) mb_convert_encoding(substr($body, $offset, $characters * 2), 'UTF-8', 'UTF-16LE');
        }

        return (string) mb_convert_encoding(substr($body, $offset, $characters), 'UTF-8', 'ISO-8859-1');
    }

    /**
     * A number in Excel's short form: 30 bits that are a whole number or the upper part of a
     * floating point number, a bit that says which, and a bit for "divide by 100".
     */
    protected function fromRk(int $rk): int|float
    {
        if (($rk & 0x02) !== 0) {
            $number = $rk >> 2;
            // The 30 bits are signed
            $value = (float) (($number & 0x20000000) !== 0 ? $number - 0x40000000 : $number);
        } else {
            $value = $this->double("\0\0\0\0" . pack('V', $rk & 0xFFFFFFFC), 0);
        }

        return $this->toNumber((($rk & 0x01) !== 0) ? $value / 100 : $value);
    }

    protected function toNumber(float $value): int|float
    {
        return (is_finite($value) && floor($value) === $value && abs($value) < 1e15) ? (int) $value : $value;
    }

    protected function double(string $data, int $offset): float
    {
        $parts = unpack('e', substr($data, $offset, 8) . "\0\0\0\0\0\0\0\0");

        return (is_array($parts) && is_float($parts[1])) ? $parts[1] : 0.0;
    }

    protected function u16(string $data, int $offset): int
    {
        return isset($data[$offset + 1]) ? ord($data[$offset]) | (ord($data[$offset + 1]) << 8) : 0;
    }

    protected function u32(string $data, int $offset): int
    {
        return $this->u16($data, $offset) | ($this->u16($data, $offset + 2) << 16);
    }
}
