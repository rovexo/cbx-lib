<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes\Filters;

use KText;
use Rovexo\CbxCore\Sales\Quotes\QuoteListCondition;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilter;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilters;

/**
 * The country of the quote's sales partner. Not offered while no sales partner with a quote has a country.
 */
class CountryFilter extends QuoteListFilter
{
    public function __construct(protected QuoteListFilters $filters)
    {
    }

    public function getKey(): string
    {
        return 'country';
    }

    public function getLabel(): string
    {
        return (string) KText::_('QUOTE_FILTER_COUNTRY', 'Sales partner\'s country');
    }

    public function getChoices(): array
    {
        return $this->filters->getRememberedChoices()['countries'];
    }

    public function getPosition(): int
    {
        return 1500;
    }

    public function isOfferedIn(string $list): bool
    {
        return $this->getChoices() !== [];
    }

    public function clean(string $value): int|string
    {
        // Any country code: the choices cost a query
        $value = \mb_substr($value, 0, 100);

        return \preg_match('/^[A-Za-z]{2}$/', $value) ? \strtoupper($value) : '';
    }

    public function getCondition(int|string $value, array $filters): ?QuoteListCondition
    {
        return new QuoteListCondition('sp.`country_code` = :country', ['country' => $value]);
    }
}
