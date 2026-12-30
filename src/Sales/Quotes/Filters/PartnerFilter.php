<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes\Filters;

use KText;
use Rovexo\CbxCore\Sales\Quotes\QuoteListCondition;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilter;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilters;

/**
 * The sales partner who raised the quote.
 */
class PartnerFilter extends QuoteListFilter
{
    public function __construct(protected QuoteListFilters $filters)
    {
    }

    public function getKey(): string
    {
        return 'partner';
    }

    public function getLabel(): string
    {
        return (string) KText::_('QUOTE_FACT_PARTNER', 'Sales partner');
    }

    public function getChoices(): array
    {
        return $this->filters->getRememberedChoices()['partners'];
    }

    public function getDefault(): int|string
    {
        return 0;
    }

    public function getPosition(): int
    {
        return 500;
    }

    public function clean(string $value): int|string
    {
        // Any id: the choices cost a query, and an id nobody has finds no quote
        return (int) $value;
    }

    public function getCondition(int|string $value, array $filters): ?QuoteListCondition
    {
        return new QuoteListCondition('q.`sales_partner_id` = :partner', ['partner' => (int) $value]);
    }
}
