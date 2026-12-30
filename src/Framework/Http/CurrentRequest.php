<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

use Rovexo\CbxCore\Cbx;

/**
 * The request that is being answered now, asked for at the time it is needed.
 *
 * A service is made once and shared, and the request changes under it: the kernel gives a task that the
 * console or an MCP tool runs a request of its own (`Kernel::dispatch()`), and a host that serves many
 * requests per process has a new one each time. So a shared service does not keep the `Request` it was
 * made with. It takes this class in its constructor and asks when it reads:
 *
 *     public function __construct(protected CurrentRequest $currentRequest) {}
 *     ...
 *     $address = $this->currentRequest->get()->getServer('REMOTE_ADDR');
 *
 * What it gives is the container's request (`Cbx::get(Request::class)`, the one `KRequest` reads). The
 * kernel is the one place that changes it (`Kernel::withRequest()`), and puts the one from before back.
 *
 * Something that lives for one request only - a controller's task, a view - may ask for the `Request`
 * itself.
 */
class CurrentRequest
{
    public function get(): Request
    {
        return Cbx::get(Request::class);
    }
}
