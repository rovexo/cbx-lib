<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console;

/**
 * Where a command says what it did. Each console prints it in its own manner.
 *
 * TWO KINDS OF OUTPUT. What a script reads - a value, JSON, a key - goes out with data(), exactly as it is.
 * Everything else is for people and may be coloured, wrapped or left out.
 *
 * error() only says something. How the command ended is its exit code (Command::run()).
 */
abstract class Output
{
    /** The heading over what a command prints. WP-CLI prints none. */
    abstract public function title(string $text): void;

    abstract public function section(string $text): void;

    abstract public function text(string $text): void;

    abstract public function success(string $text): void;

    abstract public function note(string $text): void;

    abstract public function warning(string $text): void;

    abstract public function error(string $text): void;

    abstract public function newLine(): void;

    /**
     * A line for a script, on standard output, unchanged.
     */
    abstract public function data(string $text): void;

    /**
     * A line on standard error, unchanged.
     */
    abstract public function errorLine(string $text): void;

    /**
     * @param array<string> $headings Each heading by the name a script knows the column by, which WP-CLI prints
     *                                (`['id' => 'ID']`); without a name the heading is the name
     * @param list<list<string>> $rows
     * @param array<int, int> $wrapAt The position of a column => the width its text is broken at, where the console does
     *                                not fit a table to the screen itself
     */
    abstract public function table(array $headings, array $rows, array $wrapAt = []): void;

    abstract public function startProgress(int $steps): void;

    abstract public function advanceProgress(): void;

    abstract public function endProgress(): void;

    /**
     * @return bool Whether the answer was yes. Where nobody can answer: $default.
     */
    abstract public function confirm(string $question, bool $default): bool;

    /**
     * Asks for something that must not be seen on the screen.
     */
    abstract public function askHidden(string $question): string;

    /**
     * Whether more was asked for: -v on Symfony's consoles, --debug on WP-CLI.
     */
    abstract public function isVerbose(): bool;

    /**
     * Whether a program reads what is printed for people too, a table for `cut -f`: then nothing is cut or added.
     */
    public function isReadByProgram(): bool
    {
        return false;
    }

    /**
     * Names and values under each other.
     *
     * @param array<string, string|int|float> $facts
     */
    public function facts(array $facts): void
    {
        $width = 0;

        foreach (\array_keys($facts) as $name) {
            $width = \max($width, \mb_strlen((string) $name));
        }

        foreach ($facts as $name => $value) {
            $this->text($name . \str_repeat(' ', $width - \mb_strlen((string) $name)) . ' : ' . $value);
        }
    }

    /**
     * Things under each other, each with a mark in front.
     *
     * @param array<string> $items
     */
    public function items(array $items): void
    {
        foreach ($items as $item) {
            $this->text(' * ' . $item);
        }
    }

    /**
     * The lines the describe...() methods of ConfigboxCliHelper give back.
     *
     * @param array<array{level: string, text: string}> $lines
     */
    public function lines(array $lines): void
    {
        foreach ($lines as $line) {
            match ($line['level']) {
                'success' => $this->success($line['text']),
                'warning' => $this->warning($line['text']),
                'error' => $this->error($line['text']),
                'note' => $this->note($line['text']),
                default => $this->text($line['text']),
            };
        }
    }

    /**
     * A list in the form that was asked for (Description::formats()).
     *
     * @param string $format One of Description::FORMATS
     * @param array<string, string> $columns The key of a column, as csv, json and yaml name it => its heading in the table
     * @param list<array<string, string|int|float|bool|null>> $rows By the keys of the columns
     * @param array<string, int> $cutAt In the table on a screen: the key of a column => how many characters of a value it shows
     * @param array<string, int> $wrapAt The key of a column => as in table()
     */
    public function rows(string $format, array $columns, array $rows, array $cutAt = [], array $wrapAt = []): void
    {
        if ($format !== 'table') {
            $this->data((new ListFormats())->write($format, \array_keys($columns), $rows));

            return;
        }

        $cells = [];

        foreach ($rows as $row) {
            $line = [];

            foreach (\array_keys($columns) as $key) {
                $value = (string) ($row[$key] ?? '');
                $width = $this->isReadByProgram() ? 0 : ($cutAt[$key] ?? 0);
                $line[] = ($width > 3 && \mb_strlen($value) > $width) ? \mb_substr($value, 0, $width - 3) . '...' : $value;
            }

            $cells[] = $line;
        }

        $positions = \array_flip(\array_keys($columns));
        $widths = [];

        foreach ($wrapAt as $key => $width) {
            $widths[$positions[$key]] = $width;
        }

        $this->table($columns, $cells, $widths);
    }
}
