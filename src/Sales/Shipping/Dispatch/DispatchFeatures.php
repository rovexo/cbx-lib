<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use CbSettings;
use ConfigboxCommerce2ManagerScope;
use ConfigboxCommerce2OrderMail;
use ConfigboxCommerce2Settings;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierAccount;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierAccounts;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierModule;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierModules;
use Rovexo\CbxCore\Sales\Shipping\Carriers\TracksShipments;

/**
 * What of the dispatch a store can use. A store without any carrier account packs, prints and marks as shipped; labels,
 * prices, customs papers, pick-ups and the status of parcels show only with an account that can do them.
 */
class DispatchFeatures
{
    public function __construct(protected Database $database, protected CarrierAccounts $accounts, protected CarrierModules $modules)
    {
    }

    /**
     * @return bool Whether the store dispatches with CBX at all. Where the host shop has the checkout (Magento), it has
     *              the shipping too
     */
    public function isOn(): bool
    {
        $value = CbSettings::getInstance()->get('dispatch_enabled');

        // A database from before the setting: on
        return ($value === null || (string) $value !== '0') && !ConfigboxCommerce2Settings::hostOwnsCheckout();
    }

    /** @return bool Whether this person may see it: the store's staff, not a regional sales manager */
    public function isForCurrentUser(): bool
    {
        return $this->isOn() && !ConfigboxCommerce2ManagerScope::isRestricted();
    }

    /** @return bool Whether the store has the e-mail "Your order is on its way" switched on: what the tick starts with */
    public function tellsCustomers(): bool
    {
        return (bool) ConfigboxCommerce2OrderMail::isEnabled(ConfigboxCommerce2OrderMail::CUSTOMER_SHIPPED);
    }

    /**
     * @return array<int, CarrierAccount> Accounts labels can be bought with, by id
     */
    public function getLabelAccounts(): array
    {
        return $this->getAccountsThat(MakesLabels::class);
    }

    /**
     * @return array<int, CarrierAccount> Accounts a pick-up can be booked with, by id
     */
    public function getPickupAccounts(): array
    {
        return $this->getAccountsThat(BooksPickups::class);
    }

    public function hasLabels(): bool
    {
        return $this->getLabelAccounts() !== [];
    }

    /** @return bool Whether some carrier says, or said, where parcels are */
    public function hasTracking(): bool
    {
        return $this->getAccountsThat(TracksShipments::class) !== []
            || $this->database->getValue('SELECT `id` FROM `#__cbx_shipments` WHERE `account_id` IS NOT NULL LIMIT 1') !== null;
    }

    public function getModule(int $accountId): ?CarrierModule
    {
        $account = ($accountId > 0) ? $this->accounts->find($accountId) : null;

        return ($account !== null) ? $this->modules->find($account->moduleKey) : null;
    }

    /**
     * @param class-string $interface
     * @return array<int, CarrierAccount>
     */
    protected function getAccountsThat(string $interface): array
    {
        $able = [];
        foreach ($this->accounts->getActive() as $account) {
            if ($this->modules->find($account->moduleKey) instanceof $interface) {
                $able[$account->id] = $account;
            }
        }

        return $able;
    }
}
