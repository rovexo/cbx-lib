<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Runtime;

/**
 * The stored entitlement, checked: the payload of the token in the system variable `licence_entitlement` when
 * it verifies for this installation (its identity and its host), else nothing and the reason.
 *
 * Read once per request and remembered until forget(). A token that belongs to another address or key of this
 * store (a copied database, a new key) is somebody else's: on a development site a new one is pulled at once,
 * elsewhere the daily check does it after the response (DailyCheck::isDue()).
 */
class StoredEntitlement
{
    /** Whether the stored token was looked at in this request */
    protected bool $read = false;

    /** @var array<array-key, mixed>|null The verified payload */
    protected ?array $payload = null;

    /** Why the stored token was refused, '' when it was not */
    protected string $error = '';

    /** The stored token belongs to another address or key of this store */
    protected bool $identityChanged = false;

    /** A check because of a changed identity was already tried in this request */
    protected bool $identityRefreshTried = false;

    public function __construct(
        protected LicenceVariables $variables,
        protected InstallationIdentity $identity,
        protected InstallationAddress $address,
        protected TokenVerifier $verifier,
        protected LicenceServer $server,
        protected Runtime $runtime
    ) {
    }

    /**
     * @return array<array-key, mixed>|null The verified stored entitlement's payload, or null
     */
    #[LegacyName('ConfigboxLicense::getEntitlement')]
    public function get(): ?array
    {
        if ($this->read) {
            return $this->payload;
        }

        $this->read = true;
        $this->payload = null;
        $this->error = '';
        $this->identityChanged = false;

        $token = (string) $this->variables->get(LicenceVariables::ENTITLEMENT);

        if ($token === '') {
            return null;
        }

        $identity = $this->identity->get();

        $payload = $this->verifier->verify($token, [
            'aud' => $identity['identity'],
            'host' => $this->address->getSiteHost(),
        ]);

        if ($payload === null) {
            $this->error = $this->verifier->getLastError();

            // Another address or key of this store (a copied database, a new key): the token is somebody
            // else's. Pull a new one - at once on a development site, whose test entitlement a copied slot
            // must not lose for a whole request; elsewhere after the response.
            if (\strpos($this->error, 'BAD_AUD') === 0 || \strpos($this->error, 'BAD_HOST') === 0) {
                $this->identityChanged = true;

                // Never from the console: a command is no evidence of where the installation lives, and a
                // check there must not rebind the token (`configbox:licence:refresh` checks explicitly, for
                // the recorded address).
                if (!$this->runtime->isConsole() && $this->server->isDevModeOn() && !$this->identityRefreshTried && $this->server->getUrl() !== '') {
                    $this->identityRefreshTried = true;

                    if ($this->checkForChangedIdentity()) {
                        // The check made everything forget and read the new token already
                        return $this->get();
                    }
                }
            }

            return null;
        }

        return $this->payload = $payload;
    }

    /**
     * @return string Why the stored entitlement was refused (`CODE: message`), '' when it was not
     */
    #[LegacyName('ConfigboxLicense::getStoredError')]
    public function getError(): string
    {
        $this->get();

        return $this->error;
    }

    /**
     * @return bool Whether the token looked at last belongs to another address or key of this store. Does not
     *              look at the token itself, and stays as it is through forget()
     */
    public function hasChangedIdentity(): bool
    {
        return $this->identityChanged;
    }

    /**
     * Forgets the payload and the reason: the next question checks the stored token again. That the identity
     * changed, and that a check for it was tried, stay known for the request.
     */
    public function forget(): void
    {
        $this->read = false;
        $this->payload = null;
        $this->error = '';
    }

    /**
     * Pulls a new token for the changed identity, at once.
     *
     * The check is asked from the container at this moment and not in the constructor: it needs this class
     * (through what it makes forget and the add-ons it notes), so one of the two has to ask late.
     *
     * @return bool Whether a token was stored
     */
    protected function checkForChangedIdentity(): bool
    {
        return Cbx::get(LicenceCheck::class)->refresh('key_changed')['ok'];
    }
}
