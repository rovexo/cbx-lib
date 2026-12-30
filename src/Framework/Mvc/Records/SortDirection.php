<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Records;

/**
 * Which way a list is sorted: `ASC` or `DESC`, whatever a caller or an address says.
 */
class SortDirection
{
    public const ASCENDING = 'ASC';
    public const DESCENDING = 'DESC';

    /**
     * @param mixed $direction As given ('desc', 'ASC', nothing ...); what is no direction is ascending
     */
    public function of(mixed $direction): string
    {
        return \is_string($direction) && \strtoupper(\trim($direction)) === self::DESCENDING ? self::DESCENDING : self::ASCENDING;
    }
}
