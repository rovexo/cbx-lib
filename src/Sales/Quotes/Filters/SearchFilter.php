<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes\Filters;

use KText;
use Rovexo\CbxCore\Sales\Quotes\QuoteListCondition;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilter;

/**
 * Part of the quote number, or a sales partner's code.
 */
class SearchFilter extends QuoteListFilter
{
    public function getKey(): string
    {
        return 'q';
    }

    public function getLabel(): string
    {
        return (string) KText::_('QUOTE_FILTER_SEARCH', 'Quote number or partner code');
    }

    public function getInput(): string
    {
        return self::INPUT_SEARCH;
    }

    public function getPosition(): int
    {
        return 700;
    }

    public function getCondition(int|string $value, array $filters): ?QuoteListCondition
    {
        return new QuoteListCondition(
            'q.`quote_number` LIKE :q OR sp.`partner_code` = :code',
            ['q' => '%' . $value . '%', 'code' => $value]
        );
    }
}
