<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Area;

use ConfigboxSavedCarts;
use KText;
use Rovexo\CbxCore\Agents\Access\StoreAgentSettings;
use Rovexo\CbxCore\Customer\AccountSecurity\SecuritySupport;
use Rovexo\CbxCore\Customer\CompanyAccounts\CompanyAccountOffer;
use Rovexo\CbxCore\Customer\CompanyAccounts\CompanyAccountStates;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Store\Licence\Addons;

/**
 * The tabs of the customer area.
 */
class CustomerAreaTabs
{
    /** The tabs of the area, in order - the logical names; labels come from get() */
    public const TABS = ['overview', 'quotes', 'orders', 'savedcarts', 'approvals', 'addresses', 'company', 'agents', 'security'];

    public function __construct(
        protected CompanyAccountOffer $offer,
        protected StoreAgentSettings $agentSettings,
        protected SecuritySupport $securitySupport,
        protected Addons $addons
    ) {
    }

    /**
     * @return array<string, string> Tab => label, in the order they show
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::getTabs')]
    public function get(): array
    {
        $tabs = [
            'overview' => KText::_('COMMERCE2_PARTNER_TAB_OVERVIEW', 'Overview'),
            'quotes' => KText::_('COMMERCE2_PARTNER_TAB_QUOTES', 'Quotes'),
            'orders' => KText::_('COMMERCE2_PARTNER_TAB_ORDERS', 'Orders'),
            'savedcarts' => KText::_('SAVED_CARTS_TAB', 'Saved carts'),
            'approvals' => KText::_('COMMERCE2_CUSTOMER_TAB_APPROVALS', 'Approvals'),
            'addresses' => KText::_('COMMERCE2_CUSTOMER_TAB_ADDRESSES', 'Addresses'),
            'company' => KText::_('COMMERCE2_PARTNER_TAB_COMPANY', 'Company'),
        ];

        // What AI agents did for the account - the `ai` add-on; without it, like the agents
        if ($this->hasAiAddon()) {
            $tabs['activity'] = KText::_('AGENTLOG_TITLE', 'Agent activity');
        }

        // "AI agents": how to let an assistant work with this account. Not there where the store closed the
        // door to customers' assistants.
        if ($this->agentSettings->isSwitchedOn()) {
            $tabs['agents'] = KText::_('AGENT_PAGE_TITLE', 'AI agents');
        }

        // "Account": password, "Your data" and, where the platform has them, authenticator app, backup codes
        // and passkeys
        if ($this->isAccountPageOffered()) {
            $tabs['security'] = KText::_('ACCOUNT_TAB_TITLE', 'Account');
        }

        // Only where this person may save carts, or has saved one
        if (!$this->areSavedCartsOffered()) {
            unset($tabs['savedcarts']);
        }

        return $tabs;
    }

    /**
     * The tabs one person has. Approvals are what a company account brings. Company is there for a member of
     * one, where the store offers company accounts, and for somebody whose request is waiting or was answered.
     *
     * @param string $companyState CompanyAccountStates::getOfPerson()
     * @return array<string, string> Tab => label
     */
    #[LegacyName('ConfigboxCommerce2CustomerArea::getTabsOf')]
    public function getOf(bool $isMember, string $companyState): array
    {
        $tabs = $this->get();

        if (!$isMember) {
            unset($tabs['approvals']);

            if (!$this->offer->isEnabled() && $companyState !== CompanyAccountStates::PENDING && $companyState !== CompanyAccountStates::REJECTED) {
                unset($tabs['company']);
            }
        }

        return $tabs;
    }

    protected function hasAiAddon(): bool
    {
        return $this->addons->has(Addons::AI);
    }

    protected function isAccountPageOffered(): bool
    {
        return $this->securitySupport->isAccountPageOffered();
    }

    protected function areSavedCartsOffered(): bool
    {
        return (bool) ConfigboxSavedCarts::isOffered();
    }
}
