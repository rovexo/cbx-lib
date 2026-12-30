<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * Who must have a second sign-in step: the store's setting per kind of account (Settings, Sign-in security).
 *
 * Staff are recommended one unless the store says otherwise; for everybody else it is optional.
 *
 * A store replaces this class with `CbxCustom\Customer\AccountSecurity\SignInPolicies`.
 */
class SignInPolicies
{
    /** Offered in the account */
    public const OPTIONAL = 'optional';

    /** Suggested after signing in, with "Not now" */
    public const RECOMMENDED = 'recommended';

    /** Must be set up to continue */
    public const REQUIRED = 'required';

    public function __construct(protected CommerceSettings $settings, protected AccountKinds $kinds)
    {
    }

    /**
     * @return array<string, string> policy => label
     */
    #[LegacyName('ConfigboxAccountSecurity::getPolicies')]
    public function getLabels(): array
    {
        return [
            self::OPTIONAL => (string) KText::_('ACCOUNT_SECURITY_POLICY_OPTIONAL', 'Optional - offered in the account'),
            self::RECOMMENDED => (string) KText::_('ACCOUNT_SECURITY_POLICY_RECOMMENDED', 'Recommended - suggested after signing in'),
            self::REQUIRED => (string) KText::_('ACCOUNT_SECURITY_POLICY_REQUIRED', 'Required - must be set up to continue'),
        ];
    }

    /**
     * @param string $kind One of AccountKinds::ALL
     * @return string The key of the setting in the Commerce settings (and its field on the Settings screen)
     */
    #[LegacyName('ConfigboxAccountSecurity::getPolicySettingKey')]
    public function getSettingKey(string $kind): string
    {
        return 'signin_second_step_' . $kind;
    }

    /**
     * @param string $kind One of AccountKinds::ALL
     * @return string What the store set; staff default to recommended, everybody else to optional. A value
     *                that is no policy counts as not set
     */
    #[LegacyName('ConfigboxAccountSecurity::getPolicy')]
    public function get(string $kind): string
    {
        $default = ($kind === AccountKinds::STAFF) ? self::RECOMMENDED : self::OPTIONAL;
        $value = (string) $this->settings->get($this->getSettingKey($kind), $default);

        return \array_key_exists($value, $this->getLabels()) ? $value : $default;
    }

    /**
     * @param int $customerId 0 for the customer of the request
     * @return string The policy for this customer's kind of account
     */
    #[LegacyName('ConfigboxAccountSecurity::getPolicyFor')]
    public function getFor(int $customerId): string
    {
        return $this->get($this->kinds->getOf($customerId));
    }
}
