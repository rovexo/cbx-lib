<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

/**
 * JSON. The body is the encoded text; make one from data with `Responses::json()`.
 *
 * A refusal or failure in the shape of the API contract (RFC 9457) has the type
 * `application/problem+json`: `ConfigboxApiResponse::problem(...)->toResponse()` makes it.
 */
class JsonResponse extends Response
{
    public const TYPE_JSON = 'application/json';

    public const TYPE_PROBLEM = 'application/problem+json';

    protected function getDefaultContentType(): string
    {
        return self::TYPE_JSON;
    }
}
