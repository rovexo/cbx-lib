<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use ConfigboxSavedCarts;
use KText;
use Rovexo\CbxCore\Agents\Access\StoreAgentSettings;
use Rovexo\CbxCore\Customer\AccountSecurity\SecuritySupport;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The tabs of the partner area, for the person who is signed in.
 */
class PartnerAreaTabs
{
    public function __construct(protected StoreAgentSettings $agentSettings, protected SecuritySupport $securitySupport)
    {
    }

    /**
     * @return array<string, string> Tab => label, in the order they show
     */
    #[LegacyName('ConfigboxCommerce2Partner::getTabs')]
    public function get(): array
    {
        $tabs = [
            'overview' => KText::_('COMMERCE2_PARTNER_TAB_OVERVIEW', 'Overview'),
            'quotes' => KText::_('COMMERCE2_PARTNER_TAB_QUOTES', 'Quotes'),
            'orders' => KText::_('COMMERCE2_PARTNER_TAB_ORDERS', 'Orders'),
            'customers' => KText::_('COMMERCE2_PARTNER_TAB_CUSTOMERS', 'Customers'),
            'savedcarts' => KText::_('SAVED_CARTS_TAB', 'Saved carts'),
            'company' => KText::_('COMMERCE2_PARTNER_TAB_COMPANY', 'Company'),
            // What the person's own AI assistants did here as them - their own entries, nobody else's
            'activity' => KText::_('AGENTLOG_TITLE', 'Agent activity'),
        ];

        // Only where this person may save carts, or has saved one
        if (!$this->areSavedCartsOffered()) {
            unset($tabs['savedcarts']);
        }

        // "AI agents": how to let an assistant work with this account. Not there where the store closed the
        // door to customers' assistants.
        if ($this->mayConnectAgents()) {
            $tabs['agents'] = KText::_('AGENT_PAGE_TITLE', 'AI agents');
        }

        // "Account": password, "Your data" and, where the platform has them, authenticator app, backup codes
        // and passkeys
        if ($this->isAccountPageOffered()) {
            $tabs['security'] = KText::_('ACCOUNT_TAB_TITLE', 'Account');
        }

        return $tabs;
    }

    protected function areSavedCartsOffered(): bool
    {
        return (bool) ConfigboxSavedCarts::isOffered();
    }

    protected function mayConnectAgents(): bool
    {
        return $this->agentSettings->isSwitchedOn();
    }

    protected function isAccountPageOffered(): bool
    {
        return $this->securitySupport->isAccountPageOffered();
    }
}
