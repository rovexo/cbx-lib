<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Cache;

/**
 * A service that keeps what it read from the cache or the database for the request, and can drop it.
 *
 * Such a service tells ProcessMemory about itself in its constructor (`$memory->add($this)`). When the
 * cache is purged, or a process that serves several requests starts the next one, ProcessMemory::forget()
 * reaches every one of them - also a store's own class, which nobody else knows of.
 */
interface Forgettable
{
    /**
     * Drops what was read: the next question reads again.
     */
    public function forget(): void;
}
