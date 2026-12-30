<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes\Filters;

use KText;
use Rovexo\CbxCore\Sales\Quotes\QuoteListCondition;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilter;

/**
 * Only the quotes that wait for their prices.
 */
class AwaitingFilter extends QuoteListFilter
{
    public function getKey(): string
    {
        return 'awaiting';
    }

    public function getLabel(): string
    {
        return (string) KText::_('QUOTE_FILTER_AWAITING', 'Price requested only');
    }

    public function getInput(): string
    {
        return self::INPUT_CHECKBOX;
    }

    public function getPosition(): int
    {
        return 330;
    }

    public function getCondition(int|string $value, array $filters): ?QuoteListCondition
    {
        return new QuoteListCondition("q.`status` = 'requested'");
    }
}
