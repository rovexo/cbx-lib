<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity;

use KenedoTimeHelper;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * What a sign-in factor is called and how its dates read: the label of each kind, the name of a passkey nobody
 * named, and whether a name the host kept is a language key it never translated.
 *
 * It needs no other service: the platforms ask it while they list an account's factors.
 *
 * A store replaces this class with `CbxCustom\Customer\AccountSecurity\FactorNames`.
 */
class FactorNames
{
    /**
     * @param string $kind authenticator | backup_codes | passkey | other
     */
    #[LegacyName('ConfigboxAccountSecurity::getFactorKindLabel')]
    public function getKindLabel(string $kind): string
    {
        switch ($kind) {
            case 'authenticator':
                return (string) KText::_('ACCOUNT_SECURITY_KIND_AUTHENTICATOR', 'Authenticator app');
            case 'backup_codes':
                return (string) KText::_('ACCOUNT_SECURITY_KIND_BACKUP_CODES', 'Backup codes');
            case 'passkey':
                return (string) KText::_('ACCOUNT_SECURITY_KIND_PASSKEY', 'Passkey');
        }

        return (string) KText::_('ACCOUNT_SECURITY_KIND_OTHER', 'Other sign-in check');
    }

    /**
     * The name of a passkey the customer did not name: "Passkey added on <date>" in the reader's language and
     * date format, the same on every host.
     *
     * @param string $utc When it was added, 'Y-m-d H:i:s' UTC; 'NOW' for now; '' when unknown ("Passkey")
     */
    #[LegacyName('ConfigboxAccountSecurity::getDefaultPasskeyName')]
    public function getDefaultPasskeyName(string $utc = 'NOW'): string
    {
        if ($utc === '') {
            return $this->getKindLabel('passkey');
        }

        return \sprintf((string) KText::_('ACCOUNT_SECURITY_PASSKEY_DEFAULT_NAME', 'Passkey added on %s'), (string) KenedoTimeHelper::getFormatted($utc, 'date'));
    }

    /**
     * @param string $title A factor's name as the host keeps it
     * @return bool Whether it is a language key of a host's extension that was never translated (PLG_..., COM_...,
     *              MOD_..., LIB_..., TPL_..., JLIB_..., JGLOBAL_...), not a name
     */
    #[LegacyName('ConfigboxAccountSecurity::isUntranslatedKey')]
    public function isUntranslatedKey(string $title): bool
    {
        return \preg_match('/^(PLG|COM|MOD|LIB|TPL|JLIB|JGLOBAL)_[A-Z0-9_]+$/', \trim($title)) === 1;
    }

    /**
     * @param string $utc 'Y-m-d H:i:s' UTC or ''
     * @return string The date and time for people, '' for none
     */
    #[LegacyName('ConfigboxAccountSecurity::formatDate')]
    public function formatDate(string $utc): string
    {
        return ($utc === '') ? '' : (string) KenedoTimeHelper::getFormatted($utc);
    }
}
