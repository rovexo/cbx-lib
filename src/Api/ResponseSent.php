<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api;

use Exception;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Thrown to unwind out of dispatch() once a response has already been written.
 *
 * NOT a KenedoException on purpose: dispatch() catches those and turns them into a response body, so
 * a typed one here would append a second JSON document to the first. dispatch() catches THIS type
 * first and simply returns.
 *
 * It was declared in `controllers/apiv1.php`, after the API controller, as `ConfigboxApiResponseSent`. The old
 * name is an alias of this class and stays.
 */
#[LegacyName('ConfigboxApiResponseSent')]
class ResponseSent extends Exception
{
}
