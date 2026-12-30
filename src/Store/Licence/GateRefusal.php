<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

/**
 * Why the licence does not let a back-office task run, and what the caller answers in its place.
 */
class GateRefusal
{
    /** The catalog is locked for changes: answer 403 LICENCE_EXPIRED with the message */
    public const CATALOG_LOCKED = 'catalog_locked';

    /** The screen of an add-on the licence lacks was opened: show the "not in your licence" card */
    public const CARD = 'card';

    /** Any other task of an add-on the licence lacks: answer 403 ADDON_REQUIRED */
    public const ADDON_REQUIRED = 'addon_required';

    /**
     * @param string $kind    One of the constants
     * @param string $addon   The add-on that is missing; '' for a locked catalog
     * @param string $message What to say for a locked catalog; '' otherwise
     */
    public function __construct(public readonly string $kind, public readonly string $addon = '', public readonly string $message = '')
    {
    }
}
