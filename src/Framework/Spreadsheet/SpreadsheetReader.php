<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Spreadsheet;

/**
 * Reads an uploaded table - the first sheet of an Excel workbook (.xlsx, .xls) or a CSV file - as rows of
 * plain values.
 *
 * Another format: a class `CbxCustom\Framework\Spreadsheet\SpreadsheetReader` in the customization
 * folder's `src/` that extends this one and adds to getReaders().
 */
class SpreadsheetReader
{
    public function __construct(protected XlsxReader $xlsx, protected XlsReader $xls, protected CsvReader $csv)
    {
    }

    /**
     * @param string $file Where the file is
     * @param string $name What it is called, when the path does not end in its kind (an upload's temporary file)
     * @return list<list<mixed>> Rows of cell values; null for an empty cell
     * @throws SpreadsheetException When the file is none of the kinds read, or cannot be read
     */
    public function read(string $file, string $name = ''): array
    {
        $extension = strtolower(pathinfo(($name !== '') ? $name : $file, PATHINFO_EXTENSION));
        $readers = $this->getReaders();

        if (!isset($readers[$extension])) {
            throw new SpreadsheetException('No reader for .' . $extension, SpreadsheetException::UNKNOWN_FORMAT);
        }

        if (!is_file($file) || !is_readable($file)) {
            throw new SpreadsheetException('Cannot read ' . basename($file));
        }

        return $readers[$extension]($file);
    }

    /**
     * @return list<string> The kinds of file read, as file endings without the dot
     */
    public function getExtensions(): array
    {
        return array_keys($this->getReaders());
    }

    /**
     * @return array<string, callable(string): list<list<mixed>>> By file ending, what reads a file of the kind
     */
    protected function getReaders(): array
    {
        return [
            'xlsx' => fn (string $file): array => $this->xlsx->read($file),
            'xls' => fn (string $file): array => $this->xls->read($file),
            'csv' => fn (string $file): array => $this->csv->read($file),
        ];
    }
}
