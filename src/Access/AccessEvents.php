<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access;

use Rovexo\CbxCore\Framework\Events\Observers;

/**
 * The events of the permissions, for a store's code that wants to step in.
 */
class AccessEvents
{
    /**
     * @see AccessCheck
     */
    public function afterDecision(Actor $actor, string $permission, bool $allowed): bool
    {
        Observers::triggerEvent(AccessCheck::EVENT_DECIDED, [$actor, $permission, &$allowed]);

        return $allowed;
    }
}
