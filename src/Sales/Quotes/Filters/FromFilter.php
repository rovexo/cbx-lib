<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes\Filters;

use KText;
use Rovexo\CbxCore\Sales\Quotes\QuoteListCondition;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilter;

/**
 * Raised by a sales partner, or by a direct customer.
 */
class FromFilter extends QuoteListFilter
{
    public function getKey(): string
    {
        return 'from';
    }

    public function getLabel(): string
    {
        return (string) KText::_('QUOTE_FILTER_FROM', 'From');
    }

    public function getChoices(): array
    {
        return [
            'partners' => (string) KText::_('QUOTE_FILTER_FROM_PARTNERS', 'Sales partners'),
            'direct' => (string) KText::_('QUOTE_FILTER_FROM_DIRECT', 'Direct customers'),
        ];
    }

    public function getPosition(): int
    {
        return 200;
    }

    public function clean(string $value): int|string
    {
        // Without the choices' texts: a request is cleaned on pages that do not load them
        return \in_array($value, ['partners', 'direct'], true) ? $value : '';
    }

    public function getCondition(int|string $value, array $filters): ?QuoteListCondition
    {
        return new QuoteListCondition(($value === 'partners') ? 'q.`sales_partner_id` IS NOT NULL' : 'q.`sales_partner_id` IS NULL');
    }
}
