<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\Menu;

/**
 * The menu's entries of the classic checkout. While Commerce is off it is how the store sells and stands under the
 * catalogue; with Commerce on, its orders, customers and e-mails move into a folded group at the very bottom, there
 * while the store moves over. Not where the host has the checkout (CoreMenu asks).
 */
class ClassicCheckoutMenu
{
    public function __construct(protected TaxMenuItems $tax)
    {
    }

    /**
     * @return array<string, array<string, mixed>> The sections while the classic checkout is the store's only one
     */
    public function getSections(): array
    {
        return [
            'shop' => ['items' => $this->getOrdersAndCustomers()
                + ['adminpayments' => ['title' => 'PAYMENTS_LEDGER_TITLE', 'controller' => 'adminpayments']]
                + $this->tax->getItems()
                + ['adminreviews' => ['title' => 'Reviews', 'controller' => 'adminreviews']]],
            // Payment methods, shipping and countries are set up once: they are lists inside "Settings"
            'shopsetup' => ['items' => ['adminuserfields' => ['title' => 'Customer Fields', 'controller' => 'adminuserfields']]
                + $this->getNotifications()],
        ];
    }

    /**
     * @return array<string, mixed> The folded group for a store that sells with Commerce
     */
    public function getLegacySection(): array
    {
        return ['listClass' => 'cb-menu-list-legacycheckout', 'items' => [
            'adminlegacycheckout' => [
                'title'    => ['ADMIN_MENU_LEGACY_CHECKOUT', 'Legacy checkout'],
                'hint'     => ['ADMIN_MENU_LEGACY_CHECKOUT_HINT', 'Orders and customers of the checkout this store used before Commerce. Still here while you move over.'],
                'children' => $this->getOrdersAndCustomers() + $this->getNotifications(),
            ],
        ]];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function getOrdersAndCustomers(): array
    {
        return [
            'adminorders'    => ['title' => 'Orders', 'controller' => 'adminorders'],
            'admincustomers' => ['title' => 'Customers', 'controller' => 'admincustomers'],
        ];
    }

    /**
     * @return array<string, array<string, mixed>> The e-mails about an order's status
     */
    protected function getNotifications(): array
    {
        return ['adminnotifications' => ['title' => 'Notifications', 'controller' => 'adminnotifications']];
    }
}
