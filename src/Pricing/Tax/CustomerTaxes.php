<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use CbSettings;
use Rovexo\CbxCore\Customer\Customers;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\HostPrices;

/**
 * The taxes the customer of this request pays in a tax class - what every price shown gross adds and every price
 * entered gross takes off.
 *
 * Whether the customer pays tax is TaxTreatments' call, on the whole customer record (billing country and postcode
 * included). The place lookup then follows the treatment (PlaceTaxes): the delivery country's rate, or the store's own
 * country's for a consumer abroad while the One-Stop Shop does not apply.
 *
 * Magento: for a product the visitor configures on Magento's page, Magento's own rate is the answer (HostProductRates).
 * Anywhere else - an AI agent over MCP, the admin, the console - ConfigBox's own tax class rate applies, as on the other
 * platforms.
 *
 * A list of 1,000 products asks this for each of them, and the treatment behind it costs a millisecond or two: the
 * answer is kept for this request, for this tax class and this customer record as it is now (any change to the
 * record - address, VAT ID, group - is another key, and so is a change of the One-Stop Shop setting). What else it
 * reads drops it where it changes: a new VIES answer, the threshold counted again, a changed tax rate or exemption
 * (forget()).
 */
class CustomerTaxes
{
    /** @var array<string, CustomerTax> What getTaxes() found in this request: tax class and customer record => taxes */
    protected array $taxes = [];

    /** @var array<int, float> What getGrossKeepFactor() found in this request, per tax class */
    protected array $grossKeepFactors = [];

    public function __construct(
        protected TaxTreatments $treatments,
        protected PlaceTaxes $placeTaxes,
        protected TaxComponents $components,
        protected OneStopShop $oneStopShop,
        protected Customers $customers,
        protected HostProductRates $hostRates,
        protected ?HostPrices $hostPrices = null
    ) {
    }

    /**
     * The taxes the current customer pays in a tax class: the combined rate getRate() answers, and the taxes it is
     * made of (TaxComponents - GST + PST ...; none where no tax is due or on Magento's own rate).
     *
     * @param int $taxClassId See Settings > Tax classes
     * @param int $productId The product the price belongs to, for a host that taxes its products itself; 0 where none is
     *                       known
     */
    #[LegacyName('ConfigboxPrices::getTaxes')]
    public function getTaxes(int $taxClassId, int $productId = 0): CustomerTax
    {
        $hostRate = $this->hostRates->getRate($productId);

        if ($hostRate !== null) {
            return CustomerTax::fromRecord((object) ['rate' => $hostRate, 'components' => []]);
        }

        $user = $this->customers->get();
        $memoKey = $taxClassId . '|' . CbSettings::getInstance()->get('oss_mode') . '|' . $this->getRecordKey($user);

        return $this->taxes[$memoKey] ?? ($this->taxes[$memoKey] = $this->decide($taxClassId, $user));
    }

    /**
     * A key for the customer record as it is now: every field counts, since the treatment and a store's observer
     * (onConfigboxDecideTaxTreatment) get the whole record. A page asks for it once per price, so it is made the
     * cheap way (a third of the time md5(json_encode()) took).
     */
    protected function getRecordKey(?object $user): string
    {
        try {
            return \hash('xxh3', \serialize($user));
        } catch (\Throwable) {
            // A record that carries something that cannot be written down (a store's closure)
            return \md5((string) \json_encode($user));
        }
    }

    /**
     * @param int $taxClassId See Settings > Tax classes
     * @param int $productId See getTaxes()
     * @return float|int Percent; the whole number 0 for a customer who pays no tax, as it always was
     */
    #[LegacyName('ConfigboxPrices::getTaxRate')]
    public function getRate(int $taxClassId, int $productId = 0): float|int
    {
        return $this->getTaxes($taxClassId, $productId)->rate;
    }

    /**
     * The tax of a line (a position's net, price times quantity) in a tax class for the current customer: rounded once
     * to the cent - a rate of several taxes each tax on its own (TaxComponents::taxOn()).
     *
     * @param float|null $rate The rate the line is taxed at, if not the class's for the customer
     * @param int $productId See getTaxes()
     */
    #[LegacyName('ConfigboxPrices::getLineTax')]
    public function getLineTax(float $net, int $taxClassId, ?float $rate = null, int $productId = 0): float
    {
        $taxes = $this->getTaxes($taxClassId, $productId);

        return $this->components->taxOn($net, $rate ?? (float) $taxes->rate, $taxes->components, DiscountSplit::MINOR_UNIT_DECIMALS);
    }

    /**
     * Forgets what getTaxes() remembered (TaxRateResolver::forget(), TaxExemptions, VatIdChecks and
     * DistanceSalesThreshold call it, after a rate, an exemption, a VIES answer or the threshold's count changed in
     * this request).
     */
    #[LegacyName('ConfigboxPrices::forgetTaxRates')]
    public function forget(): void
    {
        $this->taxes = [];
    }

    /**
     * The factor of OneStopShop::getGrossKeepFactor() for the session's customer - 1 unless the setting
     * `oss_keep_gross` is on and the customer is a consumer in another member state taxed at their country's rate.
     * Kept per tax class for the request. Always 1 where the host has the taxes of prices.
     */
    #[LegacyName('ConfigboxPrices::grossKeepFactor')]
    public function getGrossKeepFactor(int $taxClassId): float
    {
        if (!CbSettings::getInstance()->get('oss_keep_gross') || $this->hostPrices !== null) {
            return 1.0;
        }

        if (!isset($this->grossKeepFactors[$taxClassId])) {
            $treatment = $this->treatments->forCustomer($this->customers->get());
            $this->grossKeepFactors[$taxClassId] = $this->oneStopShop->getGrossKeepFactor($taxClassId, $treatment->record);
        }

        return $this->grossKeepFactors[$taxClassId];
    }

    /**
     * @param object|null $user The customer's record (Customers::get()); null for nobody
     */
    protected function decide(int $taxClassId, ?object $user): CustomerTax
    {
        $treatment = $this->treatments->forCustomer($user);

        // A tax-exempt customer (TaxExemptions) pays none, in a store in the EU or outside it
        if ($treatment->kind === TaxTreatment::CUSTOMER_EXEMPT) {
            return $this->none();
        }

        $address = Row::of($user) ?? new Row([]);
        $record = $treatment->record;

        if (!$this->treatments->storeAppliesEuRules()) {
            // A store outside the EU keeps the price rule it always had (getRateForPlace() with the VAT ID).
            if ($this->treatments->forPlace($address->int('shipping_country_id'), $address->string('vat_number'))->exempt) {
                return $this->none();
            }
            // NB: this passed $user->county (the county NAME, always intval 0) for ages - the county_id is what the
            // lookup needs (the price rule decided above; the treatment only brings a partial exemption)
            $record = (object) \array_replace(\get_object_vars($record), ['exempt' => false]);
        } elseif ($treatment->exempt) {
            // VAT-free or not is TaxTreatments' call, on the whole customer record
            return $this->none();
        }

        $taxes = $this->placeTaxes->forTreatment(
            $taxClassId,
            $record,
            $address->int('shipping_country_id'),
            $address->int('shipping_state_id'),
            $address->int('shipping_county_id'),
            $address->int('shipping_city_id')
        );

        // The rate and the taxes as the place's record has them (a store's observer may have left its own there)
        $found = new Row(get_object_vars($taxes->record));

        return CustomerTax::fromRecord((object) ['rate' => $found->raw('rate'), 'components' => $found->raw('components')]);
    }

    /**
     * No tax due.
     */
    protected function none(): CustomerTax
    {
        return CustomerTax::fromRecord((object) ['rate' => 0, 'components' => []]);
    }
}
