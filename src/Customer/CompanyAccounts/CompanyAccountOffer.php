<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\CompanyAccounts;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Commerce\CommerceMode;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * Whether the store sells to direct customers, and how one of them gets a company account.
 *
 * A company account is what turns a person into a member of a company that buys for itself. How a customer
 * gets one is the store's setting `company_accounts_mode`:
 *
 *   open     (the default) anybody signed in sets one up at once and administers it.
 *   request  the company page is an application. Sending it files an account request, which waits in the back
 *            office's Account requests. The store approves it (which makes the company, or puts the person
 *            into one it keeps already) or declines it with a note. Until then there is no company: the
 *            person orders as a private person.
 */
class CompanyAccountOffer
{
    /** Anybody signed in sets a company account up themselves */
    public const OPEN = 'open';

    /** A company account is asked for, and the store decides */
    public const ON_REQUEST = 'request';

    /** The Commerce setting: `0` for a store that sells through its sales partners only */
    public const SETTING_ENABLED = 'customers_enabled';

    /** The Commerce setting: open | request */
    public const SETTING_MODE = 'company_accounts_mode';

    public function __construct(protected CommerceSettings $settings, protected CommerceMode $commerceMode)
    {
    }

    /**
     * Whether this store sells to direct customers - people and companies who buy for themselves, not through
     * a sales partner. On by default; switched off in Settings > Direct customers, for a store that sells
     * through its sales partners only.
     *
     * Off means, and only means: nobody is offered a company account any more - the request page, the request
     * and set-up forms, the storefront tool and the "Open a customer account" link on the sign-in page are
     * gone, and the direct-customer settings hide. Nobody is locked out: signed-in customers keep their area
     * with their quotes and orders, members keep their company, a request that waits can still be decided,
     * and the shop's own registration stays as it is.
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::isEnabled')]
    public function isEnabled(): bool
    {
        return $this->settings->get(self::SETTING_ENABLED, '1') !== '0';
    }

    /**
     * @return bool Whether a customer can get a company account here now - set one up or ask for one
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::offersCompanyAccounts')]
    public function isOpenToCustomers(): bool
    {
        return $this->commerceMode->isEnabled() && $this->isEnabled();
    }

    /**
     * @return array<string, string> Mode => label, for the settings field
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::getModes')]
    public function getModes(): array
    {
        return [
            self::OPEN => KText::_('COMMERCE2_COMPANY_MODE_OPEN', 'Open to everyone - a customer sets up the company account themselves'),
            self::ON_REQUEST => KText::_('COMMERCE2_COMPANY_MODE_REQUEST', 'On request - a customer applies and you approve'),
        ];
    }

    /**
     * @return string open | request - how a customer gets a company account
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::getCompanyAccountMode')]
    public function getMode(): string
    {
        return ($this->settings->get(self::SETTING_MODE, self::OPEN) === self::ON_REQUEST) ? self::ON_REQUEST : self::OPEN;
    }

    /**
     * @return bool Whether a company account has to be asked for
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::isOnRequest')]
    public function isOnRequest(): bool
    {
        return $this->commerceMode->isEnabled() && $this->getMode() === self::ON_REQUEST;
    }
}
