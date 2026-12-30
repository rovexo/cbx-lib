<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * What the host offers to protect a sign-in: an authenticator app with backup codes, passkeys, both or
 * neither. The host is asked every time (HostFactors says why).
 *
 * A store replaces this class with `CbxCustom\Customer\AccountSecurity\SecuritySupport`.
 */
class SecuritySupport
{
    public function __construct(protected HostFactors $host)
    {
    }

    /**
     * @return bool Whether the host has an authenticator app and backup codes
     */
    #[LegacyName('ConfigboxAccountSecurity::supportsSecondFactor')]
    public function hasSecondFactor(): bool
    {
        return $this->host->getSupport()['secondFactor'];
    }

    /**
     * @return bool Whether the host has passkeys
     */
    #[LegacyName('ConfigboxAccountSecurity::supportsPasskeys')]
    public function hasPasskeys(): bool
    {
        return $this->host->getSupport()['passkeys'];
    }

    /**
     * Whether customers have the Account page (tab "Account" in the areas, link on the account page): password,
     * "Your data" (the data download) and, where isAvailable(), the second sign-in step and passkeys. Always: the
     * data download must be reachable on every store. A store's class says otherwise.
     */
    #[LegacyName('ConfigboxAccountSecurity::isAccountPageOffered')]
    public function isAccountPageOffered(): bool
    {
        return true;
    }

    /**
     * @return bool Whether the authenticator app or passkeys exist here: the security sections of the Account
     *              page and the second sign-in step. The Account page itself is there either way
     */
    #[LegacyName('ConfigboxAccountSecurity::isAvailable')]
    public function isAvailable(): bool
    {
        return $this->hasSecondFactor() || $this->hasPasskeys();
    }
}
