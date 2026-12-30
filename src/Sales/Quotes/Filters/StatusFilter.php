<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes\Filters;

use ConfigboxCommerceEnums;
use KText;
use Rovexo\CbxCore\Sales\Quotes\QuoteListCondition;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilter;

/**
 * The quote's status. "Price requested only" (AwaitingFilter) wins over it.
 */
class StatusFilter extends QuoteListFilter
{
    public function getKey(): string
    {
        return 'status';
    }

    public function getLabel(): string
    {
        return (string) KText::_('Status');
    }

    public function getChoices(): array
    {
        $choices = [];

        foreach ((array) ConfigboxCommerceEnums::quoteStatus() as $status => $label) {
            $choices[$status] = \is_scalar($label) ? (string) $label : '';
        }

        return $choices;
    }

    public function getPosition(): int
    {
        return 300;
    }

    public function getCondition(int|string $value, array $filters): ?QuoteListCondition
    {
        if (!empty($filters['awaiting'])) {
            return null;
        }

        return new QuoteListCondition('q.`status` = :status', ['status' => $value]);
    }
}
