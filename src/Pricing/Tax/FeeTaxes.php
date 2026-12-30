<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use KLog;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;

/**
 * The tax on what an order adds to its products - a delivery or payment fee - for the address the order goes to:
 * whether the address pays tax at all, and the rate of a fee's tax class there.
 *
 * TaxTreatments decides whether tax is due; the rate is the one a product of the tax class gets at the delivery
 * address (PlaceTaxes).
 */
class FeeTaxes
{
    public function __construct(
        protected TaxTreatments $treatments,
        protected DocumentTaxTreatments $documentTreatments,
        protected PlaceTaxes $placeTaxes
    ) {
    }

    /**
     * Whether a customer's order is VAT-free (TaxTreatments has the rules).
     *
     * @param object|null $address The customer's record or an order's address
     * @param int $orderId A classic order: the treatment recorded on it answers (older orders keep the rule they
     *                     were placed with); 0 to decide from the address as things are now
     */
    #[LegacyName('ConfigboxUserHelper::isVatFree')]
    public function isVatFree(?object $address, int $orderId = 0): bool
    {
        if ($orderId !== 0) {
            return $this->documentTreatments->forClassicOrder($orderId)->exempt;
        }

        return $this->treatments->forCustomer($address)->exempt;
    }

    /**
     * The tax rate on a delivery or payment fee at the customer's delivery address - the rate of the country the
     * customer is taxed in (OneStopShop), with a second tax, without the taxes a partial exemption spares.
     *
     * No tax class means no tax: payment and delivery methods may have none, so that is a legitimate record, not a
     * lookup failure. Only a NAMED class that is not there is an error (logged, and the rate is 0).
     *
     * @param object $address The customer's record or an order's address
     * @param bool $checkVatFree False to get the rate the address would pay if it were not VAT-free
     * @return float|int Percent; the whole number 0 where no tax is due, as it always was
     */
    #[LegacyName('ConfigboxUserHelper::getTaxRate')]
    public function getRate(int $taxClassId, object $address, bool $checkVatFree = true): float|int
    {
        // If this is VAT free, tax rate is zero in any case
        if ($checkVatFree && $this->isVatFree($address)) {
            return 0;
        }

        if ($taxClassId === 0) {
            return 0;
        }

        $treatment = $this->treatments->forCustomer($address)->record;

        if (!$checkVatFree) {
            $treatment = clone $treatment;
            $this->set($treatment, 'exempt', false);
        }

        if ($this->placeTaxes->findRate($taxClassId, 0, 0, 0, 0) === null) {
            KLog::log('Could not find tax rate for tax class id: ' . $taxClassId, 'error', KText::_('Could not find tax rate for tax class id: "' . $taxClassId . '"'));

            return 0;
        }

        $place = new Row(\get_object_vars($address));
        $taxes = $this->placeTaxes->forTreatment(
            $taxClassId,
            $treatment,
            $place->int('shipping_country_id'),
            $place->int('shipping_state_id'),
            $place->int('shipping_county_id'),
            $place->int('shipping_city_id')
        );

        // The rate as the resolver's record has it
        $rate = (new Row(\get_object_vars($taxes->record)))->raw('rate');

        return (\is_int($rate) || \is_float($rate)) ? $rate : $taxes->rate;
    }

    /**
     * A treatment's record is a plain object whose fields are not declared here.
     */
    protected function set(object $record, string $field, mixed $value): void
    {
        $record->{$field} = $value;
    }
}
