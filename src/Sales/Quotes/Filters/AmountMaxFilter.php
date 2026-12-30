<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes\Filters;

use KText;
use Rovexo\CbxCore\Sales\Quotes\QuoteListCondition;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilter;

/**
 * A net total of this amount or less.
 */
class AmountMaxFilter extends QuoteListFilter
{
    public function getKey(): string
    {
        return 'amount_max';
    }

    public function getLabel(): string
    {
        return (string) KText::_('QUOTE_FILTER_AMOUNT_MAX', 'Net amount up to');
    }

    public function getInput(): string
    {
        return self::INPUT_AMOUNT;
    }

    public function getPosition(): int
    {
        return 1400;
    }

    public function getCondition(int|string $value, array $filters): ?QuoteListCondition
    {
        return new QuoteListCondition('q.`total_net` <= :amountMax', ['amountMax' => (float) $value]);
    }
}
