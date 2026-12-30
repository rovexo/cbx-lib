<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes\Filters;

use KText;
use Rovexo\CbxCore\Sales\Quotes\QuoteListCondition;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilter;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilters;

/**
 * The account that released the quote's prices.
 */
class ReleasedByFilter extends QuoteListFilter
{
    public function __construct(protected QuoteListFilters $filters)
    {
    }

    public function getKey(): string
    {
        return 'released_by';
    }

    public function getLabel(): string
    {
        return (string) KText::_('COMMERCE2_QUOTE_LABEL_RELEASED_BY', 'Prices released by');
    }

    public function getChoices(): array
    {
        return $this->filters->getRememberedChoices()['releasedBy'];
    }

    public function getDefault(): int|string
    {
        return 0;
    }

    public function getPosition(): int
    {
        return 800;
    }

    public function clean(string $value): int|string
    {
        // Any id: the choices cost a query, and an id nobody has finds no quote
        return (int) $value;
    }

    public function getCondition(int|string $value, array $filters): ?QuoteListCondition
    {
        return new QuoteListCondition('q.`released_by_user_id` = :releasedBy', ['releasedBy' => (int) $value]);
    }
}
