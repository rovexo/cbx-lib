<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * Hears every event of CBX, for a host with events of its own: it passes them on to its listeners, and they do not
 * have to be written as observers of CBX.
 *
 * Only where the host brings a class: there is no default.
 */
interface HostEvents
{
    /**
     * Called after all observers, the store's included: the host sees what they made of the arguments.
     *
     * An argument the event hands over to be changed is a reference in the list. `$arguments[0] = ...` changes it for
     * CBX, also after the list was copied, as long as the entry itself is written to.
     *
     * An exception goes where an observer's goes: to the code that fired the event.
     *
     * @param string $event The name as in the list of events: onConfigBoxAddToCart
     * @param array<array-key, mixed> $arguments What the observers get, in the same order
     * @return mixed The answer to an event that asks for one; as the last to answer the host has the final word. null
     *               says nothing, and the observers' answers stay as they are
     */
    public function handleEvent(string $event, array $arguments): mixed;
}
