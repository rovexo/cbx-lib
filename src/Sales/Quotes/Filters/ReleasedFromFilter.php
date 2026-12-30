<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes\Filters;

use KText;

/**
 * Prices released on this day or later.
 */
class ReleasedFromFilter extends DayFilter
{
    public function getKey(): string
    {
        return 'released_from';
    }

    public function getLabel(): string
    {
        return (string) KText::_('QUOTE_FILTER_RELEASED_FROM', 'Released from');
    }

    public function getPosition(): int
    {
        return 1100;
    }

    protected function getColumn(): string
    {
        return 'q.`released_at`';
    }
}
