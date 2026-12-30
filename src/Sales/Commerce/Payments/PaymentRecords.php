<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce\Payments;

use KenedoDatabase;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The rows that leave the payment services whole: a provider row (to the caller, and its settings to the
 * provider) and a ledger row handed to a provider for a refund or a cancellation.
 *
 * With the database class from before the interfaces: these rows go out as they are read, whole numbers as
 * numbers - a store's own provider and the callers of providerRowForOrder() read them that way. The database
 * interface gives every value as text.
 *
 * A store replaces this class with `CbxCustom\Sales\Commerce\Payments\PaymentRecords`.
 */
class PaymentRecords
{
    /**
     * @return object|null The row of `#__cbx_payment`
     */
    public function getPayment(int $paymentId): ?object
    {
        $db = $this->getLegacyDatabase();
        $db->setPreparedQuery('SELECT * FROM `#__cbx_payment` WHERE `id` = :id', ['id' => $paymentId]);
        $row = $db->loadObject();

        return \is_object($row) ? $row : null;
    }

    /**
     * @return object|null The row of `#__cbx_payment_provider` of that provider: a published one before an
     *                     unpublished one, the oldest first
     */
    public function getProviderRowOfKey(string $providerKey): ?object
    {
        $db = $this->getLegacyDatabase();
        $db->setPreparedQuery(
            'SELECT * FROM `#__cbx_payment_provider` WHERE `provider_key` = :key ORDER BY `published` DESC, `id` LIMIT 1',
            ['key' => $providerKey]
        );
        $row = $db->loadObject();

        return \is_object($row) ? $row : null;
    }

    /**
     * The published provider row an order's payment goes through: the row its latest attempt was begun with, so a
     * store with two rows of one provider (two accounts, or one for agents and one for the checkout) settles with
     * the keys the payment was made with. Without an attempt, the first published row of the order's provider.
     *
     * @param int    $orderId     The order
     * @param string $providerKey The order's `payment_provider_key`
     */
    #[LegacyName('Commerce2PaymentService::providerRowForOrder')]
    public function getProviderRowOfOrder(int $orderId, string $providerKey): ?object
    {
        $db = $this->getLegacyDatabase();
        $db->setPreparedQuery(
            'SELECT `provider`.* FROM `#__cbx_payment` AS `payment`
            JOIN `#__cbx_payment_provider` AS `provider` ON `provider`.`id` = `payment`.`provider_id`
            WHERE `payment`.`order_id` = :order AND `provider`.`provider_key` = :providerKey AND `provider`.`published` = 1
            ORDER BY `payment`.`id` DESC LIMIT 1',
            ['order' => $orderId, 'providerKey' => $providerKey]
        );
        $row = $db->loadObject();

        if (\is_object($row)) {
            return $row;
        }

        $db->setPreparedQuery(
            'SELECT * FROM `#__cbx_payment_provider` WHERE `provider_key` = :providerKey AND `published` = 1 ORDER BY `id` LIMIT 1',
            ['providerKey' => $providerKey]
        );
        $row = $db->loadObject();

        return \is_object($row) ? $row : null;
    }

    /**
     * The database class from before the interfaces, for the rows that go out whole as they are read.
     *
     * @return KenedoDatabase
     */
    protected function getLegacyDatabase()
    {
        return KenedoPlatform::getDb();
    }
}
