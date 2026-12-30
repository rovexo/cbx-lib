<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes\Filters;

use KText;
use Rovexo\CbxCore\Sales\Quotes\QuoteListCondition;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilter;

/**
 * Priced automatically, or by hand.
 */
class PricingFilter extends QuoteListFilter
{
    public function getKey(): string
    {
        return 'pricing';
    }

    public function getLabel(): string
    {
        return (string) KText::_('QUOTE_FILTER_PRICING', 'Pricing');
    }

    public function getChoices(): array
    {
        return [
            'auto' => (string) KText::_('QUOTE_PRICING_AUTOMATIC', 'Automatic pricing'),
            'on_request' => (string) KText::_('QUOTE_PRICING_MANUAL', 'Manual pricing'),
        ];
    }

    public function getPosition(): int
    {
        return 100;
    }

    public function clean(string $value): int|string
    {
        // Without the choices' texts: a request is cleaned on pages that do not load them
        return \in_array($value, ['auto', 'on_request'], true) ? $value : '';
    }

    public function getCondition(int|string $value, array $filters): ?QuoteListCondition
    {
        return new QuoteListCondition('q.`pricing_mode` = :pricing', ['pricing' => $value]);
    }
}
