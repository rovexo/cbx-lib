<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Models;

use ConfigboxAssignmentsHelper;
use ConfigboxCacheHelper;
use ConfigboxCurrencyHelper;
use ConfigboxDeliveryMethodData;
use ConfigboxUserData;
use ConfigboxUserHelper;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Compat\StoreCall;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Pricing\PriceThenOrdering;
use stdClass;

/**
 * The shipping methods of the classic checkout: those of the delivery country's zones that take the weight.
 *
 * What it gives has the fields of ConfigboxDeliveryMethodData.
 */
#[LegacyName('ConfigboxModelDelivery')]
class DeliveryModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'delivery';

    /**
     * @return array<array-key, stdClass> The published methods with their titles, by id. New objects each time: a price is worked out in them
     * @see ConfigboxDeliveryMethodData
     */
    public function getDeliveryOptionsData()
    {
        $rows = ConfigboxCacheHelper::getFromCache('deliveryOptions');

        if (!\is_array($rows)) {
            $rows = Cbx::get(Database::class)->getRows("SELECT * FROM `#__cbx_shipping_methods` WHERE `published` = '1'");
            ConfigboxCacheHelper::writeToCache('deliveryOptions', $rows);
        }

        $options = [];

        foreach (\is_array($rows) ? $rows : [] as $row) {
            $option = (object) (array) $row;
            $option->shipperTitle = ConfigboxCacheHelper::getTranslation('#__cbx_strings', 44, $option->shipper_id);
            $option->rateTitle = ConfigboxCacheHelper::getTranslation('#__cbx_strings', 45, $option->id);
            // One text under two names: a store that changes the one changes the other
            $option->title = &$option->rateTitle;
            $options[\is_numeric($option->id) ? (int) $option->id : 0] = $option;
        }

        return $options;
    }

    /**
     * @param int $cartId
     * @param ConfigboxUserData|null $orderAddress
     * @param float $weight
     * @param array<array-key, mixed> $maxDimensions
     * @param bool $cheapestOnly
     * @return list<stdClass> Cheapest first
     * @see ConfigboxDeliveryMethodData
     */
    public function getDeliveryOptions($cartId, $orderAddress, $weight, $maxDimensions, $cheapestOnly = false)
    {
        if (!$orderAddress || !$orderAddress->shipping_country_id) {
            return [];
        }

        $options = [];

        foreach ($this->getOptionsForCountry($orderAddress->shipping_country_id, $weight) as $option) {
            $this->addPrice($option, ConfigboxUserHelper::getTaxRate($option->taxclass_id, $orderAddress));

            $change = $this->getStoreFunction();

            if (\is_callable($change)) {
                StoreCall::callWith($change, [&$option, &$cartId, &$orderAddress, &$weight, &$maxDimensions]);
            }

            // The store's function can take one out
            if (empty($option->deactivated)) {
                $options[] = $option;
                ConfigboxCurrencyHelper::appendCurrencyPrices($option);
            }

            unset($option);
        }

        $options = Cbx::get(PriceThenOrdering::class)->sort($options);

        return $cheapestOnly ? \array_slice($options, 0, 1) : $options;
    }

    /**
     * @return string The function in system_overrides that can change a method or take it out
     */
    protected function getStoreFunction(): string
    {
        return 'manipulateDeliveryOption';
    }

    /**
     * @param int $countryId
     * @param float $weight
     * @return list<stdClass>
     */
    protected function getOptionsForCountry($countryId, $weight): array
    {
        $all = $this->getDeliveryOptionsData();
        $options = [];

        foreach (ConfigboxAssignmentsHelper::getZoneIdsForCountryId($countryId) as $zoneId) {
            foreach (ConfigboxAssignmentsHelper::getZoneShippingMethodIds($zoneId) as $optionId) {
                $option = $all[$optionId];

                if (($option->minweight && $weight < $option->minweight) || ($option->maxweight && $weight > $option->maxweight)) {
                    continue;
                }

                $options[] = $option;
            }
        }

        return $options;
    }

    /**
     * @param float $taxRate
     */
    protected function addPrice(stdClass $option, $taxRate): void
    {
        $option->taxRate = $taxRate;
        $option->basePriceNet = $option->price;
        $option->basePriceTax = \round($option->price * (float) $taxRate / 100, 2);
        $option->basePriceGross = $option->price + $option->basePriceTax;
        unset($option->price);
    }
}
