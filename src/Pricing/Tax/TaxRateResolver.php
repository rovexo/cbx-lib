<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use KenedoObserver;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Store\Places\Countries;
use Rovexo\CbxCore\Store\TimeZones\StoreDays;

/**
 * Which taxes a tax class charges at a place.
 *
 * WHICH PLACE: the most specific place with a rate of its own wins (city, county, state, country) - and its second
 * tax with it; rates are never added. Then, for a class that names an EU rate category, the EU rate table for the
 * country (ConfigboxEuVatRates), then the class's default rate.
 *
 * What a rate is made of and what it comes to on an amount: TaxComponents.
 *
 * Event (a store steps in): onConfigboxResolveTaxRate(&$result, $taxClassId, $place) - $result is the record
 * {components, rate, source, countryCode}, $place {countryId, stateId, countyId, cityId, countryCode, date, skip}.
 * Change rate/components/source; keep rate = TaxComponents::combine(components).
 *
 * @see docs/technical/com_configbox_tax_treatment.md, docs/admin-guide/commerce/set-up-taxes.md
 */
class TaxRateResolver
{
    /** @var array<string, ResolvedTaxRate|null> What resolve() found in this request, by what was asked */
    protected array $resolved = [];

    public function __construct(
        protected TaxComponents $components,
        protected EuVatRates $euRates,
        protected Countries $countries,
        protected TaxRateTable $rateTable,
        protected StoreDays $days
    ) {
    }

    /**
     * The taxes of a tax class at a place.
     *
     * @param string $date Y-m-d, for the EU rate table; today when empty
     * @param array<array-key, string> $skip Tax kinds a customer is exempt from: TaxComponents::SECONDARY drops the
     *                                       second tax
     * @return ResolvedTaxRate|null Null for no such class
     */
    #[LegacyName('ConfigboxTaxRates::resolve')]
    public function resolve(
        int $taxClassId,
        int $countryId,
        int $stateId = 0,
        int $countyId = 0,
        int $cityId = 0,
        string $date = '',
        array $skip = []
    ): ?ResolvedTaxRate {
        $date = ($date !== '') ? substr($date, 0, 10) : $this->days->today();
        $skip = array_values($skip);
        $key = implode('|', [$taxClassId, $countryId, $stateId, $countyId, $cityId, $date, implode(',', $skip)]);

        if (array_key_exists($key, $this->resolved)) {
            return $this->resolved[$key];
        }

        $classes = $this->rateTable->get();
        $class = $classes[$taxClassId] ?? null;

        if (!is_array($class) || !isset($class['tax_rate'])) {
            return $this->resolved[$key] = null;
        }

        $country = $this->placeIn($class, 'country_override', $countryId);
        $state = $this->placeIn($country, 'state_override', $stateId);
        $county = $this->placeIn($state, 'county_tax_rate', $countyId);
        $city = $this->placeIn($county, 'city_tax_rate', $cityId);

        $countryCode = $countryId ? $this->countryCode($countryId) : '';

        $found = null;
        $source = 'default';
        foreach (['city' => $city, 'county' => $county, 'state' => $state, 'country' => $country] as $level => $place) {
            if (isset($place['tax_rate'])) {
                $found = $place;
                $source = $level;
                break;
            }
        }

        // The EU rate table, for a class that names its category
        $category = (new Row($class))->string('eu_rate_category');
        if ($found === null && !empty($category) && $countryCode !== '') {
            $euRate = $this->euRate($countryCode, $category, $date);
            if ($euRate !== null) {
                $found = ['tax_rate' => $euRate];
                $source = 'eu_table';
            }
        }

        $result = new \stdClass();
        $result->components = $this->components->fromEntry($found ?? $class, $skip);
        $result->rate = $this->components->combine($result->components);
        $result->source = $source;
        $result->countryCode = $countryCode;

        $place = (object) [
            'countryId' => $countryId, 'stateId' => $stateId, 'countyId' => $countyId, 'cityId' => $cityId,
            'countryCode' => $countryCode, 'date' => $date, 'skip' => $skip,
        ];
        KenedoObserver::triggerEvent('onConfigboxResolveTaxRate', [&$result, $taxClassId, $place]);

        return $this->resolved[$key] = ResolvedTaxRate::fromRecord($result);
    }

    /**
     * Forgets what resolve() remembered (after a rate changed in this request).
     */
    #[LegacyName('ConfigboxTaxRates::forget')]
    public function forget(): void
    {
        $this->resolved = [];
        // Asked for here and not in the constructor: the customer's taxes are worked out with this service
        Cbx::get(CustomerTaxes::class)->forget();
    }

    /**
     * A place's own entry among the entries of the place it is in.
     *
     * @param array<array-key, mixed> $entry The tax class's entry, or a place's
     * @param string $list Where the entry keeps the places below it (country_override, state_override, ...)
     * @return array<array-key, mixed> Empty for a place without an entry
     */
    protected function placeIn(array $entry, string $list, int $id): array
    {
        $places = $entry[$list] ?? null;
        $place = is_array($places) ? ($places[$id] ?? null) : null;

        return is_array($place) ? $place : [];
    }

    /**
     * @return string ISO alpha-2 in capitals, '' for a country the store does not have
     */
    protected function countryCode(int $countryId): string
    {
        $country = Row::of($this->countries->get($countryId));

        return ($country !== null) ? strtoupper($country->string('country_2_code')) : '';
    }

    /**
     * The rate of a category in a member state on a day, from the EU rate table.
     *
     * @return float|null Null for a country that is not a member state
     */
    protected function euRate(string $countryCode, string $category, string $date): ?float
    {
        return $this->euRates->rateFor($countryCode, $category, $date);
    }
}
