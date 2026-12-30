<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

use Error;

/**
 * Ends the task that runs with a response: a view that finds the visitor has to sign in first, a model
 * that knows the page's address has moved, a controller that redirects after it stored. The kernel
 * catches it and answers with the response; what the task had echoed until then is dropped.
 *
 *     throw new TaskEnded(Cbx::get(Responses::class)->redirect($loginUrl));
 *
 * Code of the component that also runs on a host whose own dispatch does not go through the kernel yet
 * calls `Cbx::get(Kernel::class)->endTask($response)` instead: it throws this when the kernel runs the
 * task, and answers the old way (through the platform) when it does not.
 *
 * It is no failure, and so it is no Exception: it extends Error, which a `catch (Exception)` lets pass.
 * Tasks are full of those (a save in a try block, the redirect after it), and none of them may take the
 * end of the task for a failed save. A block that catches everything has to hand it on:
 *
 *     catch (TaskEnded $ended) {
 *         throw $ended;
 *     }
 *     catch (Throwable $e) {
 *         ...
 *     }
 *
 * The kernel knows of every end that was made through it (endTask(), a redirect, the platform's
 * endRequest()): when a block took one anyway, the task still ends with that response, and the log
 * names the task so that the block can be found.
 *
 * Nothing is logged for it otherwise.
 */
class TaskEnded extends Error
{
    public function __construct(protected Response $response)
    {
        parent::__construct('The task ended with a response (status ' . $response->getStatus() . ').', $response->getStatus());
    }

    public function getResponse(): Response
    {
        return $this->response;
    }
}
