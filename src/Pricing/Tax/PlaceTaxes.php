<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Store\Places\Countries;

/**
 * The taxes a tax class charges where the goods go - for a customer whose tax treatment is known
 * (forTreatment()), for a place and a VAT ID and nothing else (getRateForPlace()), or for the place alone, before
 * anybody asks whether the customer pays tax at all (findRate()).
 *
 * Every live price asks here: products and the cart through CustomerTaxes, Commerce quotes and orders
 * (Commerce2FreezeService), delivery and payment fees (ConfigboxUserHelper::getTaxRate()).
 *
 * Whether tax is due is TaxTreatments' call, the rate at a place TaxRateResolver's; this puts the two together.
 */
class PlaceTaxes
{
    public function __construct(protected TaxTreatments $treatments, protected TaxRateResolver $rates, protected Countries $countries)
    {
    }

    /**
     * The taxes a tax class charges a customer with this treatment at their place of delivery (TaxRateResolver):
     * none when the treatment is VAT-free; the rate of the country the treatment is taxed in (taxationCountryCode -
     * the store's own for a consumer abroad while the One-Stop Shop does not apply), down to the delivery state,
     * county and city where that is the delivery country; without the taxes a partial exemption spares.
     *
     * @param object|null $treatment The record of a TaxTreatment (ConfigboxTaxTreatment's answer); null: none known
     * @param int $countryId Delivery place
     * @param string $date For the EU rate table, today if empty
     * @return ResolvedTaxRate Rate 0, no components and the source 'exempt' when none is due
     */
    #[LegacyName('ConfigboxPrices::taxesForTreatment')]
    public function forTreatment(
        int $taxClassId,
        ?object $treatment,
        int $countryId,
        int $stateId = 0,
        int $countyId = 0,
        int $cityId = 0,
        string $date = ''
    ): ResolvedTaxRate {
        $answer = Row::of($treatment);

        if (!$taxClassId || ($answer !== null && $answer->raw('exempt'))) {
            return $this->none();
        }

        $taxationCode = ($answer !== null && !empty($answer->raw('taxationCountryCode'))) ? $answer->string('taxationCountryCode') : '';
        $deliveryCode = ($answer !== null && !empty($answer->raw('deliveryCountryCode'))) ? $answer->string('deliveryCountryCode') : '';

        // Taxed in another country than the goods go to: that country's own rate, no state of it known
        if ($taxationCode !== '' && $taxationCode !== $deliveryCode && $taxationCode !== 'XI') {
            $countryId = $this->countries->getIdByCode($taxationCode) ?? 0;
            $stateId = $countyId = $cityId = 0;
        }

        $skip = ($answer !== null && !empty($answer->raw('exemptTaxes'))) ? \array_filter((array) $answer->raw('exemptTaxes'), 'is_string') : [];

        return $this->rates->resolve($taxClassId, $countryId, $stateId, $countyId, $cityId, $date, $skip) ?? $this->none();
    }

    /**
     * The rate a tax class charges at a place a delivery goes to, for a buyer of whom the VAT ID is all that is
     * known: none where the delivery is VAT-free (export, intra-Community supply ... - TaxTreatments::forPlace()),
     * else the rate of the country the treatment is taxed in (OneStopShop), a second tax included.
     *
     * @return float|int Percent; the whole number 0 for a VAT-free delivery, as it always was
     */
    #[LegacyName('ConfigboxPrices::getTaxRateForPlace')]
    public function getRateForPlace(int $taxClassId, int $countryId, int $stateId, int $countyId, int $cityId, string $vatId): float|int
    {
        $treatment = $this->treatments->forPlace($countryId, $vatId);

        if ($treatment->exempt) {
            return 0;
        }

        return $this->forTreatment($taxClassId, $treatment->record, $countryId, $stateId, $countyId, $cityId)->rate;
    }

    /**
     * The rate set for a tax class at a place, before anybody asks whether the customer pays tax at all.
     *
     * The most specific place with a rate of its own wins: city, county, state, country, then the class's
     * default rate (admin guide, commerce/set-up-taxes.md). Rates are never added - a US store enters the
     * combined rate (state + county + city) on the most specific place. 0 is a rate: a tax-free city in a
     * taxed state. A place whose field is empty has no rate and is passed over.
     *
     * A classic order reads its own frozen rates by the same rule
     * (ConfigboxModelOrderrecord::getOrderRecordTaxRate()).
     *
     * @return float|null The taxes there, a second tax included - the combined rate is what is charged. Null when
     *         there is no such tax class
     */
    #[LegacyName('ConfigboxPrices::findRateForPlace')]
    public function findRate(int $taxClassId, int $countryId, int $stateId, int $countyId, int $cityId): ?float
    {
        return $this->rates->resolve($taxClassId, $countryId, $stateId, $countyId, $cityId)?->rate;
    }

    /**
     * No tax due: for no tax class, and for a treatment that is VAT-free.
     */
    protected function none(): ResolvedTaxRate
    {
        return ResolvedTaxRate::fromRecord((object) ['rate' => 0.0, 'components' => [], 'source' => 'exempt', 'countryCode' => '']);
    }
}
