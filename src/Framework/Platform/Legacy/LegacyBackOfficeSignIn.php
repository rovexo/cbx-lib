<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\BackOfficeSignIn;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;

/**
 * The check of the back office's own users as the platform object gives it.
 */
class LegacyBackOfficeSignIn implements BackOfficeSignIn, OptionalCapability
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    public static function isSupportedBy(LegacyPlatform $platform): bool
    {
        return $platform->has('checkBackOfficePassword');
    }

    public function checkBackOfficePassword(string $userName, string $password): array
    {
        $answer = new Row($this->platform->array('checkBackOfficePassword', $userName, $password));
        $userId = $answer->int('userId');
        $outcome = $answer->string('outcome');

        if ($outcome === self::OK && $userId > 0) {
            return ['outcome' => self::OK, 'userId' => $userId];
        }

        return ['outcome' => ($outcome === self::HOST_ONLY) ? self::HOST_ONLY : self::REFUSED, 'userId' => 0];
    }

    public function getBackOfficeSecondStep(int $userId): array
    {
        $answer = new Row($this->platform->array('getBackOfficeSecondStep', $userId));
        $ways = $answer->raw('ways');

        // Only a clear "no" does without the second step
        return ['needed' => $answer->raw('needed') !== false, 'ways' => \is_array($ways) ? LegacyPlatform::toStrings($ways) : []];
    }

    public function checkBackOfficeCode(int $userId, string $way, string $code): bool
    {
        return $this->platform->bool('checkBackOfficeCode', $userId, $way, $code);
    }

    public function getBackOfficeKeyRequest(int $userId): array
    {
        $answer = new Row($this->platform->array('getBackOfficeKeyRequest', $userId));

        return ['options' => $answer->string('options'), 'challenge' => $answer->string('challenge')];
    }

    public function checkBackOfficeKey(int $userId, string $answer, string $challenge): bool
    {
        return $this->platform->bool('checkBackOfficeKey', $userId, $answer, $challenge);
    }

    public function getBackOfficeUserMark(int $userId): string
    {
        return $this->platform->string('getBackOfficeUserMark', $userId);
    }

    public function workAsBackOfficeUser(int $userId): void
    {
        $this->platform->run('workAsBackOfficeUser', $userId);
    }
}
