<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

/**
 * How the host sends a response of CBX: the last step of a request.
 *
 *     $response = Cbx::get(Kernel::class)->handle($request);
 *     Cbx::get(ResponseDelivery::class)->deliver($response);
 *
 * What a host has to do with each kind:
 *
 * - RedirectResponse: keep getMessage() for the next page (when there is one), then send the browser on.
 * - FileResponse: send it alone (`$response->send()`); no page of the host around it, nothing after it. One with
 *   getStream() is written while it is sent. A host that can only hand over a finished text takes getBody(), once:
 *   it runs the function and gives what it wrote.
 * - CapturedResponse with isComplete(): the output of a task that ended the request itself. Send it alone. With
 *   wasStreamed() the task has sent its output already: nothing may follow.
 * - EmptyResponse: nothing to show; its status counts.
 * - everything else: the body goes into the host's page, or out alone, as the request asks for it
 *   (`Request::getOutputMode()`), with the response's status and headers.
 *
 * A cache of the host's keeps a response only when isPublic() is true and getMaxAge() is more than 0, for that many
 * seconds, with one copy for each combination of what getVariesBy() names. Everything else is one visitor's own or
 * says nothing: no cache may keep it. getKeepingHeaders() is the same as headers, `send()` sends them.
 *
 * A body that goes into the host's page passes the observers of `onBeforeRender` first
 * (`KenedoObserver::triggerEvent('onBeforeRender', [&$body])`), except that of a FailureResponse.
 *
 * It may end the process. CBX itself never does after it has given out a response. A host that has responses of its
 * own (a Laravel controller) may turn the response into one of those instead of calling this.
 */
interface ResponseDelivery
{
    public function deliver(Response $response): void;
}
