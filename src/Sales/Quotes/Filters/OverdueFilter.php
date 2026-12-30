<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes\Filters;

use Commerce2QuoteService;
use KText;
use Rovexo\CbxCore\Sales\Quotes\QuoteListCondition;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilter;

/**
 * Only the quotes past their validity: expired, or a draft or a sent one whose last day is before the store's today.
 */
class OverdueFilter extends QuoteListFilter
{
    public function getKey(): string
    {
        return 'overdue';
    }

    public function getLabel(): string
    {
        return (string) KText::_('QUOTE_FILTER_OVERDUE', 'Past their validity only');
    }

    public function getInput(): string
    {
        return self::INPUT_CHECKBOX;
    }

    public function getPosition(): int
    {
        return 360;
    }

    public function getCondition(int|string $value, array $filters): ?QuoteListCondition
    {
        $today = Commerce2QuoteService::storeToday();

        return new QuoteListCondition(
            "q.`status` = 'expired' OR (q.`status` IN ('draft', 'sent') AND q.`valid_until` IS NOT NULL AND q.`valid_until` < :today)",
            ['today' => \is_scalar($today) ? (string) $today : '']
        );
    }
}
