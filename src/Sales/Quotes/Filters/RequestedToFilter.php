<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes\Filters;

use KText;

/**
 * Requested (or, without a request, made) on this day or earlier.
 */
class RequestedToFilter extends DayFilter
{
    public function getKey(): string
    {
        return 'requested_to';
    }

    public function getLabel(): string
    {
        return (string) KText::_('QUOTE_FILTER_REQUESTED_TO', 'Requested until');
    }

    public function getPosition(): int
    {
        return 1000;
    }

    protected function getColumn(): string
    {
        return 'COALESCE(q.`requested_at`, q.`created_at`)';
    }

    protected function isUntil(): bool
    {
        return true;
    }
}
