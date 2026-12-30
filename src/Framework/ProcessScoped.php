<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework;

/**
 * A service that belongs to the process, not to a request: when a host goes on to its next request
 * (Kernel::forgetRequest()) the container drops every service it made, and keeps the ones that say this.
 *
 * It has no methods: the class says it by implementing it. Three things follow for such a class:
 *
 * - It must not remember anything of a request. What it does keep of one (the kernel's pending responses,
 *   the queue for the end of the request) it lets go of itself when the request ends.
 * - What it takes in its constructor is kept with it, so those services say the same. A service of the
 *   request it needs it asks for at the time (`Cbx::get()`), as the kernel does.
 * - An object a host hands in with `Container::set()` is dropped like every other service, unless it says
 *   this: a database on the host's own connection, the host's session.
 *
 * In the component: Catalog\Search\SearchProviders, Kernel, EndOfRequest, Http\Responses, RequestMemory, and of the console
 * its CommandLine and the store's CustomCommands.
 */
interface ProcessScoped
{
}
