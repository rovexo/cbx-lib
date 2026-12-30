<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Pricing\Currency\CurrencyContext;
use Rovexo\CbxCore\Pricing\Currency\CurrencyRepository;

/**
 * Writes prices: the amount in the reader's number marks, the currency symbol where the reader's
 * language puts it.
 */
class PriceFormatter
{
    protected const DEFAULT_PATTERN = '{symbol} {amount}';

    /** @var array<string, array{0: string, 1: string, 2: string}> Per language tag: decimal mark, digit grouping symbol, pattern */
    protected array $styles = [];

    public function __construct(
        protected NumberFormatter $numbers,
        protected CurrencyContext $currencyContext,
        protected CurrencyRepository $currencies
    ) {
    }

    /**
     * A price in the currency the visitor sees: "€ 20.00", or "20,00 €" in a language whose
     * pattern puts the symbol after the amount.
     *
     * @param bool $symbol With the currency symbol or without
     * @param bool $emptyOnZero A zero price gives an empty string
     */
    #[LegacyName('ConfigboxCurrencyHelper::getFormatted')]
    public function format(float $price, bool $symbol = true, bool $emptyOnZero = false, int $decimals = 2): string
    {
        if ($emptyOnZero && $price == 0) {
            return '';
        }

        // The marks and the pattern in one lookup: a configurator page formats thousands of prices
        $style = $this->styles[KText::getLanguageTag()] ?? $this->getStyle();
        $amount = number_format($price, $decimals, $style[0], $style[1]);

        if (!$symbol) {
            return $amount;
        }

        $currencySymbol = $this->currencyContext->get()->symbol ?? '';

        if ($amount[0] === '-') {
            return '-' . str_replace(['{symbol}', '{amount}'], [$currencySymbol, substr($amount, 1)], $style[2]);
        }

        return str_replace(['{symbol}', '{amount}'], [$currencySymbol, $amount], $style[2]);
    }

    /**
     * @return array{0: string, 1: string, 2: string} The current language's decimal mark, digit grouping symbol and pattern
     */
    protected function getStyle(): array
    {
        $marks = $this->numbers->getMarks();
        $pattern = (string) KText::_('CURRENCY_FORMAT_PATTERN', self::DEFAULT_PATTERN);
        // A pack that loses a placeholder must not lose the amount
        $complete = strpos($pattern, '{amount}') !== false && strpos($pattern, '{symbol}') !== false;

        return $this->styles[KText::getLanguageTag()] = [$marks[0], $marks[1], $complete ? $pattern : self::DEFAULT_PATTERN];
    }

    /**
     * An amount of a document in the document's own currency - never the visitor's. The amount is
     * in that currency already (documents freeze their amounts with their currency); this prints
     * it with that currency's symbol, or its ISO code when the store no longer has the currency.
     *
     * @param string $isoCode The document's currency (ISO 4217)
     * @return string e.g. "CHF 1,234.50"
     */
    #[LegacyName('ConfigboxCurrencyHelper::getFormattedIn')]
    public function formatIn(float $price, string $isoCode, int $decimals = 2): string
    {
        $currency = $this->currencies->find($isoCode);
        $symbol = ($currency !== null && $currency->symbol !== '') ? $currency->symbol : $isoCode;

        return $this->applyPattern($symbol, $this->numbers->format($price, $decimals));
    }

    /**
     * An amount with the symbol given, for screens that know which symbol to print (the dashboards).
     *
     * @param string $symbol Printed as is: escape it for HTML before you pass it
     * @return string e.g. "€ 3,800" or "3.800 €"
     */
    #[LegacyName('ConfigboxCurrencyHelper::getFormattedWithSymbol')]
    public function formatWithSymbol(float $price, string $symbol, int $decimals = 2): string
    {
        return $this->applyPattern($symbol, $this->numbers->format($price, $decimals));
    }

    /**
     * Where the current language writes the currency symbol: the language pack's
     * CURRENCY_FORMAT_PATTERN with {symbol} and {amount} in it. The back office's charts read the
     * same pattern (commerceDashboard.js), so both sides agree.
     */
    #[LegacyName('ConfigboxCurrencyHelper::getCurrencyPattern')]
    public function getPattern(): string
    {
        return ($this->styles[KText::getLanguageTag()] ?? $this->getStyle())[2];
    }

    /**
     * Symbol and formatted amount put together the way the current language writes prices. A
     * negative amount keeps its minus in front of the whole price: "-€ 172.20" and "-172,20 €",
     * never "€ -172.20".
     *
     * @param string $symbol The currency symbol (or ISO code)
     * @param string $amount The amount, formatted already
     */
    #[LegacyName('ConfigboxCurrencyHelper::applyCurrencyPattern')]
    public function applyPattern(string $symbol, string $amount): string
    {
        $minus = '';

        if ($amount !== '' && $amount[0] === '-') {
            $minus = '-';
            $amount = substr($amount, 1);
        }

        return $minus . str_replace(['{symbol}', '{amount}'], [$symbol, $amount], $this->getPattern());
    }
}
