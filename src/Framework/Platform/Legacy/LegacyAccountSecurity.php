<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Legacy;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\AccountSecurity;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;

/**
 * The second sign-in step and passkeys as the platform object from before the interfaces gives them.
 */
class LegacyAccountSecurity implements AccountSecurity, OptionalCapability
{
    public function __construct(protected LegacyPlatform $platform)
    {
    }

    /**
     * Whether a platform has a second sign-in step or passkeys: what decides if the container has
     * AccountSecurity.
     */
    public static function isSupportedBy(LegacyPlatform $platform): bool
    {
        $support = new Row($platform->array('getAccountSecuritySupport'));

        return $support->bool('secondFactor') || $support->bool('passkeys');
    }

    public function getAccountSecuritySupport(): array
    {
        $support = new Row($this->platform->array('getAccountSecuritySupport'));

        return ['secondFactor' => $support->bool('secondFactor'), 'passkeys' => $support->bool('passkeys')];
    }

    public function getSignInFactors(int $platformUserId): array
    {
        $factors = [];

        foreach ($this->platform->array('getSignInFactors', $platformUserId) as $factor) {
            if (\is_array($factor)) {
                $factors[] = LegacyPlatform::toRecord($factor);
            } elseif (\is_object($factor)) {
                $factors[] = \get_object_vars($factor);
            }
        }

        return $factors;
    }

    public function needsSecondSignInStep(int $platformUserId): bool
    {
        return $this->platform->bool('needsSecondSignInStep', $platformUserId);
    }

    public function startAuthenticatorSetup(int $platformUserId, string $accountLabel, string $issuer): array
    {
        $setup = new Row($this->platform->array('startAuthenticatorSetup', $platformUserId, $accountLabel, $issuer));

        return ['secret' => $setup->string('secret'), 'uri' => $setup->string('uri')];
    }

    public function confirmAuthenticatorSetup(int $platformUserId, string $code, string $title): array
    {
        $answer = new Row($this->platform->array('confirmAuthenticatorSetup', $platformUserId, $code, $title));
        $backupCodes = $answer->raw('backupCodes');

        return [
            'ok' => $answer->bool('ok'),
            'factorId' => $answer->string('factorId'),
            'backupCodes' => \is_array($backupCodes) ? LegacyPlatform::toStrings($backupCodes) : [],
            'message' => $answer->string('message'),
        ];
    }

    public function createBackupCodes(int $platformUserId): array
    {
        return LegacyPlatform::toStrings($this->platform->array('createBackupCodes', $platformUserId));
    }

    public function checkSecondFactorCode(int $platformUserId, string $kind, string $code): bool
    {
        return $this->platform->bool('checkSecondFactorCode', $platformUserId, $kind, $code);
    }

    public function removeSignInFactor(int $platformUserId, string $factorId): bool
    {
        return $this->platform->bool('removeSignInFactor', $platformUserId, $factorId);
    }

    public function removeAllSignInFactors(int $platformUserId): bool
    {
        return $this->platform->bool('removeAllSignInFactors', $platformUserId);
    }

    public function getPasskeyRegistrationOptions(int $platformUserId): string
    {
        // json_encode() gives FALSE for what it cannot write
        return $this->platform->string('getPasskeyRegistrationOptions', $platformUserId);
    }

    public function savePasskey(int $platformUserId, string $response, string $title): array
    {
        $answer = new Row($this->platform->array('savePasskey', $platformUserId, $response, $title));

        return ['ok' => $answer->bool('ok'), 'factorId' => $answer->string('factorId'), 'message' => $answer->string('message')];
    }

    public function renamePasskey(int $platformUserId, string $factorId, string $title): bool
    {
        return $this->platform->bool('renamePasskey', $platformUserId, $factorId, $title);
    }

    public function getPasskeySignInOptions(int $platformUserId): string
    {
        return $this->platform->string('getPasskeySignInOptions', $platformUserId);
    }

    public function checkPasskeySignIn(int $platformUserId, string $response): bool
    {
        return $this->platform->bool('checkPasskeySignIn', $platformUserId, $response);
    }

    public function confirmSecondSignInStep(): void
    {
        $this->platform->run('confirmSecondSignInStep');
    }

    public function endAllSessions(int $platformUserId): void
    {
        $this->platform->run('endAllSessions', $platformUserId);
    }

    public function getSecondSignInStepUrl(string $returnUrl): string
    {
        return $this->platform->string('getSecondSignInStepUrl', $returnUrl);
    }
}
