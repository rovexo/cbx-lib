<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes\Filters;

use KText;

/**
 * Prices released on this day or earlier.
 */
class ReleasedToFilter extends DayFilter
{
    public function getKey(): string
    {
        return 'released_to';
    }

    public function getLabel(): string
    {
        return (string) KText::_('QUOTE_FILTER_RELEASED_TO', 'Released until');
    }

    public function getPosition(): int
    {
        return 1200;
    }

    protected function getColumn(): string
    {
        return 'q.`released_at`';
    }

    protected function isUntil(): bool
    {
        return true;
    }
}
