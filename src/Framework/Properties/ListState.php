<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties;

/**
 * How a record stands, in words for the store's staff: what a list's column of the type `liststate` shows.
 */
class ListState
{
    public const OK = 'ok';
    public const ATTENTION = 'attention';
    /** Neither good nor bad: switched off, not asked yet, not offered */
    public const NEUTRAL = 'neutral';

    /**
     * @param string $detail More about it, for example an error's own message; '' for nothing
     */
    public function __construct(public readonly string $state, public readonly string $text, public readonly string $detail = '')
    {
    }
}
