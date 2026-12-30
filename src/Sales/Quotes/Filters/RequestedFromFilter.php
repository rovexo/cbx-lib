<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes\Filters;

use KText;

/**
 * Requested (or, without a request, made) on this day or later.
 */
class RequestedFromFilter extends DayFilter
{
    public function getKey(): string
    {
        return 'requested_from';
    }

    public function getLabel(): string
    {
        return (string) KText::_('QUOTE_FILTER_REQUESTED_FROM', 'Requested from');
    }

    public function getPosition(): int
    {
        return 900;
    }

    protected function getColumn(): string
    {
        return 'COALESCE(q.`requested_at`, q.`created_at`)';
    }
}
