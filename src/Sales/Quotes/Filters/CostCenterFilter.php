<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes\Filters;

use KText;
use Rovexo\CbxCore\Sales\Quotes\QuoteListCondition;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilter;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilters;

/**
 * Part of the buyer's cost centre. The back office's list shows it; the storefront page takes it in its address.
 */
class CostCenterFilter extends QuoteListFilter
{
    public function getKey(): string
    {
        return 'cost_center';
    }

    public function getLabel(): string
    {
        return (string) KText::_('COMMERCE2_LABEL_COST_CENTER', 'Cost centre');
    }

    public function getInput(): string
    {
        return self::INPUT_TEXT;
    }

    public function getPosition(): int
    {
        return 1700;
    }

    public function isOfferedIn(string $list): bool
    {
        return $list === QuoteListFilters::LIST_BACK_OFFICE;
    }

    public function getCondition(int|string $value, array $filters): ?QuoteListCondition
    {
        return new QuoteListCondition('q.`cost_center` LIKE :costCenter', ['costCenter' => '%' . $value . '%']);
    }
}
