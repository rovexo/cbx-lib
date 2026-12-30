<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Numbers;

use KText;
use Rovexo\CbxCore\Framework\Properties\Types\NumberProperty;

/**
 * Reads the numbers people type and writes them the way they type them: 1.234,50 in German, 1,234.50 in English.
 *
 * - A text that can only be read one way is read that way, whatever the language: 1.234,50 and 12,5 are comma notation,
 *   1,234.50 and 12.5 point notation.
 * - A text that reads both ways (1,960 or 1.960) takes the decimal mark of the person's language.
 * - Thousands separators are dropped; so are blanks, apostrophes (Swiss 1'234.50), currency symbols and units.
 *
 * The script of the calculation matrix reads the same way (`readNumber()` in assets/javascript/calcmatrix.js).
 */
class NumberNotation
{
    /**
     * @param string|null $mark The decimal mark to read with, '.' or ','; null for the one that applies now
     *
     * @return float 0 for what has no figure in it: ask hasFigure() where that makes a difference
     */
    public function read(mixed $value, ?string $mark = null): float
    {
        if (\is_int($value) || \is_float($value)) {
            return (float) $value;
        }

        $text = \is_scalar($value) ? \trim((string) $value) : '';

        // What PHP and spreadsheets write for very small and very large numbers, always with a point
        if (\preg_match('/^[-+]?(\d+\.?\d*|\.\d+)e[-+]?\d+$/i', $text) === 1) {
            return (float) $text;
        }

        $text = (string) \preg_replace('/[^0-9.,\-+]/', '', $text);
        if (!$this->hasFigure($text)) {
            return 0.0;
        }

        $mark ??= $this->isPlain() ? '.' : $this->getMark();
        $other = ($mark === ',') ? '.' : ',';

        return $this->readWith($text, $mark) ?? $this->readWith($text, $other) ?? $this->readBroken($text, $mark, $other);
    }

    public function hasFigure(mixed $value): bool
    {
        return \is_scalar($value) && \preg_match('/\d/', (string) $value) === 1;
    }

    /**
     * The number a list is filtered by. A number with a point can come from a program: it is taken as it is.
     */
    public function readFilter(mixed $value): float
    {
        return \is_numeric($value) ? (float) $value : $this->read($value);
    }

    /**
     * A stored number (5.000 from a DECIMAL column) as a form would send it, so that it is read back as the same number:
     * in German, 5.000 is five thousand.
     *
     * @return mixed What is no plain number with decimals comes back as it is
     */
    public function writeForRequest(mixed $value): mixed
    {
        if ($this->isPlain() || !(\is_string($value) || \is_float($value))) {
            return $value;
        }

        $text = \is_float($value) ? \rtrim(\rtrim(\number_format($value, 10, '.', ''), '0'), '.') : $value;

        return (\preg_match('/^[-+]?\d+\.\d+$/', $text) === 1) ? $this->writeMark($text) : $value;
    }

    /**
     * @param string $number A plain number with a point
     */
    public function writeMark(string $number): string
    {
        return \str_replace('.', $this->getMark(), $number);
    }

    public function write(float $number, int $decimals, bool $grouped): string
    {
        return \number_format($number, $decimals, $this->getMark(), $grouped ? KText::_('DIGIT_GROUPING_SYMBOL', ',') : '');
    }

    /**
     * Does something with values that come from a program or from the database: plain numbers with a point, whatever the
     * person's language is.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function readPlainly(callable $work): mixed
    {
        // The switch is where stores' code knows it
        $before = NumberProperty::$readPlainNumbers;
        NumberProperty::$readPlainNumbers = true;

        try {
            return $work();
        } finally {
            NumberProperty::$readPlainNumbers = $before;
        }
    }

    public function isPlain(): bool
    {
        return NumberProperty::$readPlainNumbers;
    }

    public function getMark(): string
    {
        return KText::_('DECIMAL_MARK', '.');
    }

    /**
     * Thousands come in groups of three after a first group that does not start with 0: 0,123 and 1,23 have none.
     *
     * @return float|null null: the text is no number in this notation
     */
    protected function readWith(string $text, string $mark): ?float
    {
        $group = ($mark === ',') ? '.' : ',';
        $pattern = \sprintf('/^[-+]?(?:[1-9]\d{0,2}(?:%s\d{3})+|\d*)(?:%s\d+)?$/', \preg_quote($group, '/'), \preg_quote($mark, '/'));

        if (\preg_match($pattern, $text) !== 1) {
            return null;
        }

        $plain = \str_replace([$group, $mark], ['', '.'], $text);

        return \is_numeric($plain) ? (float) $plain : null;
    }

    /**
     * No notation fits (1.2.3 or 12,34,5): the last mark of the language is the decimal one, everything else goes.
     */
    protected function readBroken(string $text, string $mark, string $other): float
    {
        $plain = \str_replace([$other, $mark], ['', '.'], $text);

        return (float) \preg_replace('/\.(?=.*\.)/', '', $plain);
    }
}
