<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console;

/**
 * Writes a list for a script: csv, json, yaml, or how many entries it has. The same on every console.
 */
class ListFormats
{
    /**
     * @param list<string> $keys The columns, in their order
     * @param list<array<string, string|int|float|bool|null>> $rows
     */
    public function write(string $format, array $keys, array $rows): string
    {
        $rows = \array_map(static function (array $row) use ($keys): array {
            $sorted = [];

            foreach ($keys as $key) {
                $sorted[$key] = $row[$key] ?? null;
            }

            return $sorted;
        }, $rows);

        return match ($format) {
            'csv' => $this->writeCsv($keys, $rows),
            'yaml' => $this->writeYaml($rows),
            'count' => (string) \count($rows),
            default => $this->toJson($rows),
        };
    }

    /**
     * @param list<string> $keys
     * @param list<array<string, string|int|float|bool|null>> $rows
     */
    protected function writeCsv(array $keys, array $rows): string
    {
        $lines = [$this->toCsvLine($keys)];

        foreach ($rows as $row) {
            $lines[] = $this->toCsvLine(\array_values($row));
        }

        return \implode("\n", $lines);
    }

    /**
     * @param list<string|int|float|bool|null> $values
     */
    protected function toCsvLine(array $values): string
    {
        return \implode(',', \array_map(static function (string|int|float|bool|null $value): string {
            $text = (string) $value;

            return (\preg_match('/[",\s\\\\]/', $text) === 1) ? '"' . \str_replace('"', '""', $text) . '"' : $text;
        }, $values));
    }

    /**
     * A text in JSON is a text in YAML too, so nothing needs quoting rules of its own.
     *
     * @param list<array<string, string|int|float|bool|null>> $rows
     */
    protected function writeYaml(array $rows): string
    {
        $text = '---';

        foreach ($rows as $row) {
            $mark = "\n- ";

            foreach ($row as $key => $value) {
                $text .= $mark . (\preg_match('/^[A-Za-z]\w*$/', $key) === 1 ? $key : $this->toJson($key)) . ': ' . $this->toJson($value);
                $mark = "\n  ";
            }
        }

        return ($rows === []) ? $text . "\n[]" : $text;
    }

    protected function toJson(mixed $value): string
    {
        return \json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }
}
