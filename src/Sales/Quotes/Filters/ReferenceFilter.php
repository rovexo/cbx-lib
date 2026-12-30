<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes\Filters;

use KText;
use Rovexo\CbxCore\Sales\Quotes\QuoteListCondition;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilter;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilters;

/**
 * Part of the buyer's own reference. The back office's list shows it; the storefront page takes it in its address.
 */
class ReferenceFilter extends QuoteListFilter
{
    public function getKey(): string
    {
        return 'reference';
    }

    public function getLabel(): string
    {
        return (string) KText::_('COMMERCE2_LABEL_CUSTOMER_REFERENCE', 'Customer reference');
    }

    public function getInput(): string
    {
        return self::INPUT_TEXT;
    }

    public function getPosition(): int
    {
        return 1600;
    }

    public function isOfferedIn(string $list): bool
    {
        return $list === QuoteListFilters::LIST_BACK_OFFICE;
    }

    public function getCondition(int|string $value, array $filters): ?QuoteListCondition
    {
        return new QuoteListCondition('q.`customer_reference` LIKE :reference', ['reference' => '%' . $value . '%']);
    }
}
