<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer;

use KenedoLanguageHelper;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Store\Places\Cities;
use Rovexo\CbxCore\Store\Places\Counties;
use Rovexo\CbxCore\Store\Places\Countries;
use Rovexo\CbxCore\Store\Places\OrderPlaces;
use Rovexo\CbxCore\Store\Places\States;

/**
 * What a customer's record says in words beside its ids: the name of the preferred language, and for the billing
 * and the delivery address the country's codes and name, the state's code and name, the county, the city picked
 * from a list, the salutation and the gender that goes with it.
 *
 * The record a caller hands in is changed; adding twice is fine. For the address a classic order keeps, the
 * details come from the copies the order made (OrderPlaces, Salutations::getOfOrder()), so the order reads the
 * same after the store changed a country or a salutation.
 */
class AddressDetails
{
    public function __construct(
        protected Countries $countries,
        protected States $states,
        protected Counties $counties,
        protected Cities $cities,
        protected OrderPlaces $orderPlaces,
        protected Salutations $salutations
    ) {
    }

    /**
     * Adds the details to a customer's record or to an order's address.
     *
     * As it always was: an id that finds nothing leaves the county, the picked city, the salutation and the gender
     * without a value (null); the country and state fields are '' then.
     *
     * @param object $record The record as the database gives it; it is changed
     * @param int $orderId The classic order whose copies are read; 0 for the store's own lists
     */
    #[LegacyName('ConfigboxUserHelper::augmentUserRecord')]
    public function add(object $record, int $orderId = 0): void
    {
        $row = new Row(\get_object_vars($record));

        // Name of the customer's preferred language
        $languageName = '';

        if ($row->raw('language_tag')) {
            $language = KenedoLanguageHelper::getLanguageByTag($row->raw('language_tag'));
            if (\is_object($language)) {
                $languageName = (new Row(\get_object_vars($language)))->raw('label');
            }
        }

        $this->set($record, 'language_name', $languageName);

        foreach (['shipping', 'billing'] as $address) {
            $this->addCountry($record, $row, $address, $orderId);
        }

        foreach (['shipping' => 'delivery', 'billing' => 'billing'] as $address => $addressInWords) {
            $this->addState($record, $row, $address, $addressInWords, $orderId);
        }

        foreach (['shipping', 'billing'] as $address) {
            $this->addCounty($record, $row, $address, $orderId);
        }

        foreach (['shipping', 'billing'] as $address) {
            $this->addCity($record, $row, $address, $orderId);
        }

        foreach (['shipping', 'billing'] as $address) {
            $this->addSalutation($record, $row, $address, $orderId);
        }
    }

    protected function addCountry(object $record, Row $row, string $address, int $orderId): void
    {
        $code2 = $code3 = $name = '';
        $countryId = $this->id($row, $address . '_country_id');

        if ($countryId !== null) {
            $country = Row::of(($orderId !== 0) ? $this->orderPlaces->getCountry($countryId, $orderId) : $this->countries->get($countryId));

            if ($country !== null) {
                $code2 = $country->raw('country_2_code');
                $code3 = $country->raw('country_3_code');
                $name = $country->raw('country_name');
            }
        }

        $this->set($record, $address . '_country_2_code', $code2);
        $this->set($record, $address . '_country_3_code', $code3);
        $this->set($record, $address . '_country_name', $name);
    }

    /**
     * @param string $addressInWords How the log names the address
     */
    protected function addState(object $record, Row $row, string $address, string $addressInWords, int $orderId): void
    {
        $code = $fips = $name = '';
        $stateId = $this->id($row, $address . '_state_id');

        if ($stateId !== null) {
            // An order made before states were copied has none of its own: the store's
            $state = Row::of((($orderId !== 0) ? $this->orderPlaces->getState($stateId, $orderId) : null) ?? $this->states->get($stateId));

            if ($state !== null) {
                $code = $state->raw('iso_code');
                $fips = $state->raw('fips_number');
                $name = $state->raw('name');
            } else {
                KLog::log(
                    'State data not found for ' . $addressInWords . ' state ID "' . $row->string($address . '_state_id') . '". var_export on state ID gives us '
                    . \var_export($row->raw($address . '_state_id'), true) . '. Whole user data is ' . \var_export($record, true),
                    'error'
                );
            }
        }

        $this->set($record, $address . '_state_code', $code);
        $this->set($record, $address . '_state_fips', $fips);
        $this->set($record, $address . '_state_name', $name);
    }

    protected function addCounty(object $record, Row $row, string $address, int $orderId): void
    {
        $countyId = $this->id($row, $address . '_county_id');

        if ($countyId === null) {
            $this->set($record, $address . '_county', '');

            return;
        }

        $county = Row::of(($orderId !== 0) ? $this->orderPlaces->getCounty($countyId, $orderId) : $this->counties->get($countyId));

        $this->set($record, $address . '_county', $county?->raw('county_name'));
    }

    /**
     * A city that was typed stays; one picked from the store's list replaces it.
     */
    protected function addCity(object $record, Row $row, string $address, int $orderId): void
    {
        $cityId = $this->id($row, $address . '_city_id');

        if ($cityId === null) {
            return;
        }

        $city = Row::of(($orderId !== 0) ? $this->orderPlaces->getCity($cityId, $orderId) : $this->cities->get($cityId));

        $this->set($record, $address . '_city', $city?->raw('city_name'));
    }

    protected function addSalutation(object $record, Row $row, string $address, int $orderId): void
    {
        $salutationId = $this->id($row, $address . '_salutation_id');

        if ($salutationId === null) {
            // No salutation: the gender the record has, male where it has none
            $this->set($record, $address . '_salutation', '');
            $this->set($record, $address . '_gender', !empty($row->raw($address . '_gender')) ? $row->raw($address . '_gender') : 1);

            return;
        }

        $salutation = Row::of(($orderId !== 0) ? $this->salutations->getOfOrder($salutationId, $orderId) : $this->salutations->get($salutationId));

        $this->set($record, $address . '_salutation', $salutation?->raw('title'));
        $this->set($record, $address . '_gender', $salutation?->raw('gender'));
    }

    /**
     * @return int|null The id a field holds; null where the field is empty (nothing is looked up then). A value
     *                  that is no number is the id 0, which finds nothing.
     */
    protected function id(Row $row, string $field): ?int
    {
        $value = $row->raw($field);

        if (!$value) {
            return null;
        }

        return \is_scalar($value) ? (int) $value : 0;
    }

    /**
     * Records are plain objects whose fields are not declared anywhere.
     */
    protected function set(object $record, string $field, mixed $value): void
    {
        $record->{$field} = $value;
    }
}
