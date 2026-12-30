<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform\Standalone;

use ConfigboxSignInFactorStore;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\AccountSecurity;

/**
 * Authenticator apps, backup codes and passkeys for a host that keeps none of its customers': they are in CBX's own
 * store (ConfigboxSignInFactorStore, table #__cbx_signin_factors).
 *
 * A host extends it and says how the sessions of an account end. As long as the host has a sign-in form of its own that
 * lets the password alone in, isOn() answers no: a second step somebody can walk around is worse than none.
 *
 * @see docs/technical/com_configbox_account_security.md ("ConfigBox's own factor store")
 */
abstract class StoredAccountSecurity implements AccountSecurity
{
    protected ?ConfigboxSignInFactorStore $store = null;

    abstract public function endAllSessions(int $platformUserId): void;

    /**
     * Whether every sign-in form of the host asks for the second step. Where it does not, everything here answers as on a
     * host without account security.
     */
    protected function isOn(): bool
    {
        return true;
    }

    public function getAccountSecuritySupport(): array
    {
        $support = Row::of($this->isOn() ? ConfigboxSignInFactorStore::getSupport() : []) ?? new Row([]);

        return ['secondFactor' => $support->bool('secondFactor'), 'passkeys' => $support->bool('passkeys')];
    }

    public function getSignInFactors(int $platformUserId): array
    {
        return $this->isOn() ? \array_values($this->getStore()->getSignInFactors($platformUserId)) : [];
    }

    public function needsSecondSignInStep(int $platformUserId): bool
    {
        return $this->isOn() && $this->getStore()->needsSecondSignInStep($platformUserId);
    }

    public function startAuthenticatorSetup(int $platformUserId, string $accountLabel, string $issuer): array
    {
        $setup = new Row($this->isOn() ? $this->getStore()->startAuthenticatorSetup($platformUserId, $accountLabel, $issuer) : []);

        return ['secret' => $setup->string('secret'), 'uri' => $setup->string('uri')];
    }

    public function confirmAuthenticatorSetup(int $platformUserId, string $code, string $title): array
    {
        $answer = new Row($this->isOn() ? $this->getStore()->confirmAuthenticatorSetup($platformUserId, $code, $title) : []);

        return [
            'ok' => $answer->bool('ok'),
            'factorId' => $answer->string('factorId'),
            'backupCodes' => $this->toCodes($answer->raw('backupCodes')),
            'message' => $answer->string('message'),
        ];
    }

    public function createBackupCodes(int $platformUserId): array
    {
        return $this->isOn() ? $this->toCodes($this->getStore()->createBackupCodes($platformUserId)) : [];
    }

    public function checkSecondFactorCode(int $platformUserId, string $kind, string $code): bool
    {
        return $this->isOn() && $this->getStore()->checkSecondFactorCode($platformUserId, $kind, $code);
    }

    public function removeSignInFactor(int $platformUserId, string $factorId): bool
    {
        return $this->isOn() && $this->getStore()->removeSignInFactor($platformUserId, $factorId);
    }

    public function removeAllSignInFactors(int $platformUserId): bool
    {
        return $this->isOn() && $this->getStore()->removeAllSignInFactors($platformUserId);
    }

    public function getPasskeyRegistrationOptions(int $platformUserId): string
    {
        return $this->isOn() ? (string) $this->getStore()->getPasskeyRegistrationOptions($platformUserId) : '';
    }

    public function savePasskey(int $platformUserId, string $response, string $title): array
    {
        $answer = new Row($this->isOn() ? $this->getStore()->savePasskey($platformUserId, $response, $title) : []);

        return ['ok' => $answer->bool('ok'), 'factorId' => $answer->string('factorId'), 'message' => $answer->string('message')];
    }

    public function renamePasskey(int $platformUserId, string $factorId, string $title): bool
    {
        return $this->isOn() && $this->getStore()->renamePasskey($platformUserId, $factorId, $title);
    }

    public function getPasskeySignInOptions(int $platformUserId): string
    {
        return $this->isOn() ? (string) $this->getStore()->getPasskeySignInOptions($platformUserId) : '';
    }

    public function checkPasskeySignIn(int $platformUserId, string $response): bool
    {
        return $this->isOn() && $this->getStore()->checkPasskeySignIn($platformUserId, $response);
    }

    public function confirmSecondSignInStep(): void
    {
        if ($this->isOn()) {
            $this->getStore()->confirmSecondSignInStep();
        }
    }

    /**
     * Every factor of the store is checked on CBX's sign-in page.
     */
    public function getSecondSignInStepUrl(string $returnUrl): string
    {
        return '';
    }

    /**
     * @return list<string>
     */
    protected function toCodes(mixed $codes): array
    {
        return \array_values(\array_map(static fn (mixed $code): string => \is_scalar($code) ? (string) $code : '', \is_array($codes) ? $codes : []));
    }

    protected function getStore(): ConfigboxSignInFactorStore
    {
        return $this->store ??= new ConfigboxSignInFactorStore(KenedoPlatform::p());
    }
}
