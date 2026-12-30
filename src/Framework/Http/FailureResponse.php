<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

/**
 * What the kernel answers when a task failed and the request asked for data (`output_mode=view_only`):
 * the failure as problem details, with its status. A task does not make one; it refuses with
 * `ConfigboxApiResponse::problem(...)` or throws.
 *
 * It is a kind of its own because it goes out as it is: the `onBeforeRender` observers never saw the
 * answer to a failed task, and still do not.
 */
class FailureResponse extends JsonResponse
{
    protected function getDefaultContentType(): string
    {
        return self::TYPE_PROBLEM;
    }
}
