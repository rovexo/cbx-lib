<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes\Filters;

use KText;
use Rovexo\CbxCore\Sales\Quotes\QuoteListCondition;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilter;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilters;

/**
 * The regional sales manager of the quote's sales partner. Not offered where there is nobody to choose - to a
 * regional sales manager, or in a store without one.
 */
class ManagerFilter extends QuoteListFilter
{
    public function __construct(protected QuoteListFilters $filters)
    {
    }

    public function getKey(): string
    {
        return 'manager';
    }

    public function getLabel(): string
    {
        return (string) KText::_('QUOTE_FACT_MANAGER', 'Regional sales manager');
    }

    public function getChoices(): array
    {
        return $this->filters->getRememberedChoices()['managers'];
    }

    public function getDefault(): int|string
    {
        return 0;
    }

    public function getPosition(): int
    {
        return 400;
    }

    public function isOfferedIn(string $list): bool
    {
        return $this->getChoices() !== [];
    }

    public function clean(string $value): int|string
    {
        // Any id: the choices cost a query, and an id nobody has finds no quote
        return (int) $value;
    }

    public function getCondition(int|string $value, array $filters): ?QuoteListCondition
    {
        return new QuoteListCondition('sp.`regional_sales_manager_id` = :manager', ['manager' => (int) $value]);
    }
}
