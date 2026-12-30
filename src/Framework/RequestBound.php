<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework;

/**
 * An object that lives longer than a request and keeps something of it: who asked, in which language, what
 * was said to them. It tells RequestMemory about itself once (`Cbx::get(RequestMemory::class)->add($this)`)
 * and is asked to let go when a host goes on to its next request (Kernel::forgetRequest()).
 *
 * WHO NEEDS IT. Not a service the container made: those are dropped between two requests and made anew,
 * whatever they kept. It is for what the container does not hold - an object a store keeps in a place of its
 * own, a service a host handed to its own container for the life of the process, the host's platform object -
 * and for a service that says it belongs to the process (ProcessScoped).
 *
 * NOT THE SAME AS Cache\Forgettable. That one is about copies of what is stored (records, cache entries),
 * which can be dropped at any moment and are read again: forget(). This one is about the request itself,
 * which can only be let go of when it is over.
 */
interface RequestBound
{
    /**
     * Lets go of everything of the request that has ended. The next request must find nothing of it.
     */
    public function forgetRequest(): void;
}
