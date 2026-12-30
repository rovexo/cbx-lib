<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Delivery;

use Commerce2FreezeService;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Pricing\Tax\PlaceTaxes;
use Rovexo\CbxCore\Pricing\Tax\TaxComponents;
use Rovexo\CbxCore\Pricing\Tax\TaxTreatment;
use Rovexo\CbxCore\Store\StoreRecords;

/**
 * The tax rate on a delivery: the method's tax class at the rate of the delivery country, as the order's lines are
 * taxed (Commerce2FreezeService::placeTaxesFor()); none where the order carries none (an EU company with a checked
 * VAT ID, an export, a tax-exempt customer). A pick-up is handed over at the store: the rate of the store's country.
 */
class DeliveryTaxes
{
    public function __construct(protected PlaceTaxes $placeTaxes, protected StoreRecords $stores, protected TaxComponents $components)
    {
    }

    /**
     * Taxes an option for the order it would go onto: its rate, tax and gross, and what the rate is made of.
     *
     * @param object|null $treatment ConfigboxTaxTreatment's answer for the order's addresses, null where not decided
     */
    public function apply(DeliveryOption $option, ?object $treatment): void
    {
        $option->taxComponents = null;
        $option->taxationCountry = '';

        // The rate the source gave it (the classic checkout's, for the customer's account) where nothing else is known
        $classicRate = $option->taxRate;

        if ($option->taxClassId === 0) {
            $option->setPrice($option->net, 0.0);

            return;
        }

        if ($treatment === null) {
            $option->setPrice($option->net, $classicRate);

            return;
        }

        $facts = new Row(\get_object_vars($treatment));

        if ($option->isPickup) {
            $option->setPrice($option->net, $this->getPickupRate($option, $facts, $classicRate));

            return;
        }

        if ($facts->bool('exempt')) {
            $option->setPrice($option->net, 0.0);

            return;
        }

        // Nothing decided, or a store outside the EU and no known state: the classic tax, as for the lines
        if ($facts->string('kind') === '' || (!$facts->bool('euRules') && $facts->int('deliveryStateId') === 0)) {
            $option->setPrice($option->net, $classicRate);

            return;
        }

        $taxes = $this->getPlaceTaxes($option->taxClassId, $treatment);
        $option->setPrice($option->net, $taxes->float('rate'));
        $option->taxComponents = ($option->tax !== 0.0) ? $taxes->stringOrNull('encodedComponents') : null;
        $option->taxationCountry = $taxes->string('countryCode');
    }

    /**
     * A pick-up: the goods are handed over at the store, so its country's rate applies - also for a delivery address
     * abroad. A customer who is exempt by certificate pays none.
     */
    protected function getPickupRate(DeliveryOption $option, Row $treatment, float $classicRate): float
    {
        if ($treatment->string('kind') === TaxTreatment::CUSTOMER_EXEMPT) {
            return 0.0;
        }

        $store = Row::of($this->stores->get());
        $rate = ($store !== null) ? $this->placeTaxes->findRate($option->taxClassId, $store->int('country_id'), $store->int('state_id'), 0, 0) : null;

        return $rate ?? $classicRate;
    }

    /**
     * The tax class's taxes where the order's lines are taxed: rate, countryCode, encodedComponents.
     */
    protected function getPlaceTaxes(int $taxClassId, object $treatment): Row
    {
        $taxes = Commerce2FreezeService::placeTaxesFor($taxClassId, $treatment);
        $values = \is_object($taxes) ? \get_object_vars($taxes) : [];
        $components = $values['components'] ?? null;
        $values['encodedComponents'] = $this->components->encode(\is_array($components) ? $components : null);

        return new Row($values);
    }
}
