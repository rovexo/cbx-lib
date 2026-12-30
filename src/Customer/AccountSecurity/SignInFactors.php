<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * A customer's sign-in factors: the host's, with the dates ConfigBox noted where the host keeps none, and with
 * a name where the host kept a language key.
 *
 * A store replaces this class with `CbxCustom\Customer\AccountSecurity\SignInFactors`.
 */
class SignInFactors
{
    public function __construct(
        protected CustomerHostAccounts $accounts,
        protected SecuritySupport $support,
        protected HostFactors $host,
        protected FactorUses $uses,
        protected FactorNames $names
    ) {
    }

    /**
     * @param int $customerId 0 for the customer of the request
     * @return array<array-key, array<array-key, mixed>> The host's factors (id, kind, title, createdAt,
     *         lastUsedAt, remaining, checkedHere), numbered as the host numbers them; none for somebody without
     *         an account and where the host has no second step
     */
    #[LegacyName('ConfigboxAccountSecurity::getFactors')]
    public function getOf(int $customerId): array
    {
        $hostAccountId = $this->accounts->getIdOf($customerId);

        if (empty($hostAccountId) || !$this->support->isAvailable()) {
            return [];
        }

        $factors = $this->host->getOf($hostAccountId);
        $uses = $this->uses->getOf($hostAccountId);

        foreach ($factors as $at => $factor) {
            $use = $uses[$this->uses->hash(self::toText($factor['id'] ?? null))] ?? null;

            if ($use !== null) {
                if (($factor['lastUsedAt'] ?? null) === '' && !empty($use->raw('last_used_at'))) {
                    $factor['lastUsedAt'] = $use->string('last_used_at');
                }

                if (($factor['createdAt'] ?? null) === '' && !empty($use->raw('created_at'))) {
                    $factor['createdAt'] = $use->string('created_at');
                }
            }

            // A name the host stored as a language key it could not translate (Joomla's passkey plugin labels an
            // unnamed passkey PLG_SYSTEM_WEBAUTHN_LBL_DEFAULT_AUTHENTICATOR_LABEL on the site)
            if ($this->names->isUntranslatedKey(self::toText($factor['title'] ?? null))) {
                $factor['title'] = (($factor['kind'] ?? null) === 'passkey')
                    ? $this->names->getDefaultPasskeyName(self::toText($factor['createdAt'] ?? null))
                    : $this->names->getKindLabel(self::toText($factor['kind'] ?? null));
            }

            $factors[$at] = $factor;
        }

        return $factors;
    }

    /**
     * @param int $customerId 0 for the customer of the request
     * @return bool Whether the account has an authenticator app, a passkey or another second factor (backup
     *              codes alone are none)
     */
    #[LegacyName('ConfigboxAccountSecurity::isProtected')]
    public function isProtected(int $customerId): bool
    {
        foreach ($this->getOf($customerId) as $factor) {
            if (($factor['kind'] ?? null) !== 'backup_codes') {
                return true;
            }
        }

        return false;
    }

    protected static function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
