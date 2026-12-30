<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

/**
 * What a check, Check now, a nudge or the development entitlement answers: whether it worked, a code and a
 * sentence. The record callers always got.
 */
class CheckResult
{
    /**
     * @return array{ok: bool, code: string, message: string}
     */
    public static function of(bool $ok, string $code, string $message): array
    {
        return ['ok' => $ok, 'code' => $code, 'message' => $message];
    }
}
