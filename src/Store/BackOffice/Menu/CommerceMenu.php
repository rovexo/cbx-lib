<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\Menu;

use ConfigboxCommerce2SettingsFields;
use ConfigboxPunchoutHelper;
use KLink;
use Rovexo\CbxCore\Access\MenuFilter;
use Rovexo\CbxCore\Access\NamedPeople;
use Rovexo\CbxCore\Agents\Orders\StoreApprovalQueue;
use Rovexo\CbxCore\Agents\Orders\StoreApprovalSettings;
use Rovexo\CbxCore\Customer\AccountRequests\AccountRequestKinds;
use Rovexo\CbxCore\Customer\Partners\PartnerProgram;
use Rovexo\CbxCore\Framework\Compat\StoreCall;
use Rovexo\CbxCore\Sales\Checkout\HostCheckout;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchFeatures;
use Rovexo\CbxCore\Store\Licence\Addons;

/**
 * The menu's group "Commerce", while Commerce is on. A regional sales manager has a menu of their own (ManagerMenu), so
 * nothing here asks for one.
 */
class CommerceMenu
{
    public function __construct(
        protected HostCheckout $checkout,
        protected DispatchFeatures $dispatch,
        protected TaxMenuItems $tax,
        protected StoreApprovalQueue $agentOrders,
        protected StoreApprovalSettings $agentOrderSettings,
        protected AccountRequestKinds $accountRequests,
        protected PartnerProgram $partners,
        protected Addons $addons,
        protected MenuFilter $permissions,
        protected NamedPeople $people
    ) {
    }

    /**
     * @param bool $hasCheckout Whether the checkout is CBX's and not the host's
     * @return array<string, array<string, mixed>>
     */
    public function getItems(bool $hasCheckout): array
    {
        return $this->getSales($hasCheckout)
            + $this->tax->getItems()
            + $this->getAgentOrders()
            + $this->getCompanies()
            + $this->getAccountRequests()
            + $this->getSalesPartners()
            + ['parties' => ['title' => 'COMMERCE2_MENU_PARTIES', 'controller' => 'parties']]
            + $this->getCustomerForm($hasCheckout);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function getSales(bool $hasCheckout): array
    {
        $items = [
            'quotes'      => ['title' => 'COMMERCE2_MENU_QUOTES', 'controller' => 'quotes'],
            'salesorders' => ['title' => 'COMMERCE2_MENU_ORDERS', 'controller' => 'salesorders'],
        ];

        // Packing and handing over: not where the host ships, nor in a store that switched it off
        if ($this->dispatch->isForCurrentUser()) {
            $items['admindispatch'] = ['title' => ['CBX_DISPATCH', 'Dispatch'], 'controller' => 'admindispatch'];
        }

        if ($hasCheckout) {
            // The payments of Commerce's orders; the classic checkout's list is linked from there
            $items['commercepayments'] = ['title' => 'PAYMENTS_LEDGER_TITLE', 'controller' => 'commercepayments'];

            // Also lists in the settings, but a new store looks for them here. Not where the host's checkout takes the payments.
            if (!$this->checkout->isRunByHost()) {
                $items['admincarrieraccounts'] = ['title' => ['CBX_CARRIERS', 'Carriers'], 'controller' => 'admincarrieraccounts'];
                $items['adminpaymentproviders'] = ['title' => 'COMMERCE2_PAYMENT_MENU', 'controller' => 'adminpaymentproviders'];
            }
        }

        return $items;
    }

    /**
     * @return array<string, array<string, mixed>> The orders AI agents placed that wait for the store: for whoever decides them, while
     *                                             the store holds such orders and as long as one still waits
     */
    protected function getAgentOrders(): array
    {
        if (!$this->people->mayDecideAgentOrders()) {
            return [];
        }

        $waiting = $this->agentOrders->count();

        if ($waiting === 0 && !$this->agentOrderSettings->holdsAgentOrders()) {
            return [];
        }

        return ['agentorders' => [
            'title' => ['AGENT_ORDERS_MENU', 'Agent orders to approve'],
            'url'   => KLink::getRoute($this->agentOrders->getLink(), false),
            'ajax'  => true,
            'badge' => $waiting,
        ]];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function getCompanies(): array
    {
        $items = [
            'companies'       => ['title' => ['COMMERCE2_MENU_COMPANIES', 'Companies'], 'controller' => 'companies'],
            // Of a sales partner's employees and of direct customers alike, so it is there without sales partners too
            'invitations'     => ['title' => ['INVITATION_TITLE', 'Invitations'], 'controller' => 'invitations'],
            // Purchasing and ERP systems that work for a company
            'machineaccesses' => ['title' => ['MACHINE_ACCESS_ADMIN_TITLE', 'System accesses'], 'controller' => 'machineaccesses'],
        ];

        if ($this->offersPunchout()) {
            $items['punchoutadmin'] = ['title' => ['PUNCHOUT_ADMIN_TITLE', 'PunchOut and purchase orders'], 'controller' => 'punchoutadmin'];
        }

        return $items;
    }

    /**
     * @return array<string, array<string, mixed>> The one list of people who asked for an account. The badge counts them.
     */
    protected function getAccountRequests(): array
    {
        if (!$this->accountRequests->isQueueOpen() || !($this->permissions->mayOpen('companies') || $this->people->mayOpenRequests())) {
            return [];
        }

        $link = $this->askCompaniesView('getRequestsLink');

        return ['accountrequests' => [
            'title' => ['COMMERCE2_TITLE_ACCOUNT_REQUESTS', 'Account requests'],
            'url'   => KLink::getRoute(\is_string($link) ? $link : '', false),
            'ajax'  => true,
            'badge' => $this->askCompaniesView('countPendingRequests'),
        ]];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function getSalesPartners(): array
    {
        $items = [];

        if ($this->partners->isEnabled()) {
            $items['salespartnermap'] = ['title' => ['COMMERCE2_TITLE_SALES_PARTNER_MAP', 'Sales territories'], 'controller' => 'salespartnermap'];
            $items['regionalsalesmanagers'] = ['title' => ['COMMERCE2_TITLE_REGIONAL_SALES_MANAGERS', 'Regional sales managers'], 'controller' => 'regionalsalesmanagers'];
        }

        // The stages partners move their deals through: with the store's switch, whatever the licence
        if ($this->partners->isSwitchedOn()) {
            $items['admindealstages'] = ['title' => ['DEAL_STAGES_TITLE', 'Deal stages'], 'controller' => 'admindealstages'];
        }

        // Switched off: the entry leads to where they are switched on. Without the licence, LicenceMenu adds one of its own.
        if (!$this->partners->isEnabled() && $this->addons->has(Addons::PORTAL)) {
            $items['salespartnersettings'] = [
                'title'      => ['COMMERCE2_MENU_SALES_PARTNERS', 'Sales partners'],
                'url'        => $this->getSettingsLink('sales_partners_start'),
                'capability' => 'settings',
                'ajax'       => true,
                'hint'       => ['COMMERCE2_MENU_SALES_PARTNERS_OFF_TITLE', 'Sales partners are switched off. Open to switch them on.'],
                'note'       => ['COMMERCE2_MENU_OFF', 'off'],
                'muted'      => true,
                'cssClasses' => 'cb-menu-item-off',
            ];
        }

        return $items;
    }

    /**
     * @return array<string, array<string, mixed>> The fields customers fill in, and what they write about what they bought
     */
    protected function getCustomerForm(bool $hasCheckout): array
    {
        if (!$hasCheckout) {
            return [];
        }

        return [
            'adminuserfields' => ['title' => 'Customer Fields', 'controller' => 'adminuserfields'],
            'adminreviews'    => ['title' => 'Reviews', 'controller' => 'adminreviews'],
        ];
    }

    protected function offersPunchout(): bool
    {
        return (bool) ConfigboxPunchoutHelper::isAvailable();
    }

    /**
     * @param string $group The settings group to unfold
     */
    protected function getSettingsLink(string $group): string
    {
        return (string) ConfigboxCommerce2SettingsFields::getSettingsLink($group);
    }

    /**
     * Asks the view of the companies' list, which a store may have replaced, as ManagerMenu does.
     *
     * @return mixed What the view answers; null without the view
     */
    protected function askCompaniesView(string $method): mixed
    {
        $ask = ['ConfigboxViewCompanies', $method];

        return \is_callable($ask) ? StoreCall::call($ask) : null;
    }
}
