<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Shipments;

use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Delivery\DeliveryOption;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierAccounts;
use Rovexo\CbxCore\Sales\Shipping\Carriers\CarrierModules;
use Rovexo\CbxCore\Sales\Shipping\Carriers\TracksShipments;

/**
 * Which of the store's carrier accounts can say where a shipment is.
 */
class ShipmentAccounts
{
    public function __construct(protected Database $database, protected CarrierAccounts $accounts, protected CarrierModules $modules)
    {
    }

    /**
     * The account of that carrier, by the names of the module and the account; without a carrier's name the account
     * whose service the buyer chose in the checkout.
     *
     * @return int The account's id, 0 for none: the shipment then has a link at most
     */
    public function findFor(int $orderId, string $carrier): int
    {
        $wanted = $this->simplify($carrier);
        $chosen = $this->getChosenInCheckout($orderId);
        $byName = 0;

        foreach ($this->accounts->getActive() as $account) {
            $module = $this->modules->find($account->moduleKey);
            if (!$module instanceof TracksShipments) {
                continue;
            }
            // The buyer's choice wins: with a multi-carrier service the name says "USPS" and the account is EasyPost's
            if ($account->id === $chosen['account'] && ($wanted === '' || $wanted === $this->simplify($chosen['carrier']))) {
                return $account->id;
            }
            if ($wanted !== '' && $byName === 0 && \in_array($wanted, [$account->moduleKey, $this->simplify($module->getTitle()), $this->simplify($account->title)], true)) {
                $byName = $account->id;
            }
        }

        return $byName;
    }

    /**
     * @return array{account: int, carrier: string}
     */
    protected function getChosenInCheckout(int $orderId): array
    {
        $json = $this->database->getValue(
            'SELECT `product_snapshot` FROM `#__cbx_order_line` WHERE `order_id` = :id AND `line_kind` = :kind LIMIT 1',
            ['id' => $orderId, 'kind' => DeliveryOption::LINE_KIND]
        );
        $snapshot = \json_decode((string) $json, true);
        $row = new Row(\is_array($snapshot) ? $snapshot : []);
        $extra = $row->raw('extra');

        return ['account' => (new Row(\is_array($extra) ? $extra : []))->int('carrierAccountId'), 'carrier' => $row->string('carrier')];
    }

    /** "Canada Post" and "canada-post" are the same carrier */
    protected function simplify(string $name): string
    {
        return (string) \preg_replace('/[^\p{L}\p{N}]+/u', '', \mb_strtolower($name));
    }
}
