<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Writes numbers the way the reader's language does: decimal mark and digit grouping.
 *
 * For reading only, never for a field or a file a machine reads.
 */
class NumberFormatter
{
    /** @var array<string, array{0: string, 1: string}> Per language tag: decimal mark, digit grouping symbol */
    protected array $marks = [];

    /**
     * The current language's decimal mark and digit grouping symbol, translated once per language
     * and request: a configurator page formats thousands of prices.
     *
     * @return array{0: string, 1: string}
     */
    public function getMarks(): array
    {
        $tag = KText::getLanguageTag();

        return $this->marks[$tag] ?? ($this->marks[$tag] = [
            (string) KText::_('DECIMAL_MARK', '.'),
            (string) KText::_('DIGIT_GROUPING_SYMBOL', ','),
        ]);
    }

    /**
     * A number in the current language's marks with a fixed count of decimals: "1,234.50".
     */
    public function format(float $number, int $decimals = 2): string
    {
        $marks = $this->getMarks();

        return number_format($number, $decimals, $marks[0], $marks[1]);
    }

    /**
     * A number with decimals and no trailing zeros: "197,46" in German, "197.46" in English.
     *
     * @param bool $trimZeros false: always $maxDecimals decimals ("2.0")
     */
    #[LegacyName('ConfigboxCurrencyHelper::getFormattedDecimal')]
    public function formatDecimal(float $number, int $maxDecimals = 4, bool $trimZeros = true): string
    {
        $marks = $this->getMarks();
        $text = number_format($number, $maxDecimals, '.', '');

        if ($trimZeros && strpos($text, '.') !== false) {
            $text = rtrim(rtrim($text, '0'), '.');
        }
        if ($text === '' || $text === '-0') {
            $text = '0';
        }

        $parts = explode('.', $text);
        $whole = ($parts[0] === '-0') ? '-0' : number_format((float) $parts[0], 0, '', $marks[1]);

        return $whole . (isset($parts[1]) ? $marks[0] . $parts[1] : '');
    }

    /**
     * A whole number (a quantity) in the current language's digit grouping: "99,999" or "99.999".
     */
    #[LegacyName('ConfigboxCurrencyHelper::getFormattedInteger')]
    public function formatInteger(int $number): string
    {
        return $this->format($number, 0);
    }

    /**
     * A tax rate: whole rates without decimals, others with two - or three or four where the rate
     * has them (Quebec's QST is 9.975 %).
     *
     * @param bool $symbol With a % sign or without
     */
    #[LegacyName('ConfigboxCurrencyHelper::getFormattedTaxRate')]
    public function formatTaxRate(float $rate, bool $symbol = true): string
    {
        $rate = round($rate, 4);

        if ($rate - floor($rate) == 0) {
            $decimals = 0;
        } elseif (round($rate, 2) == $rate) {
            $decimals = 2;
        } else {
            $decimals = (round($rate, 3) == $rate) ? 3 : 4;
        }

        return $this->format($rate, $decimals) . ($symbol ? '%' : '');
    }
}
