<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer;

use CbSettings;
use KenedoModel;
use KenedoTimeHelper;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Store\Places\Countries;
use Rovexo\CbxCore\Store\Places\IpLocations;
use Rovexo\CbxCore\Store\Places\States;

/**
 * The record of somebody who has none yet: every field the customers' model keeps in its table (a store's own
 * fields included), empty, with what the store presets - the default customer group, the language of the request,
 * whether the delivery address is the billing address, and the place the visitor's address is in where the store
 * has geolocation on, else the store's default country.
 *
 * It is what a visitor's record is before anything is stored, and what Customers::create() stores.
 */
class NewCustomerRecords
{
    /** Property types whose empty value is "none" (NULL), not an empty text */
    protected const NULLABLE_TYPES = ['join', 'countryselect', 'countyselect', 'stateselect', 'currencyselect'];

    public function __construct(
        protected IpLocations $ipLocations,
        protected Countries $countries,
        protected States $states
    ) {
    }

    /**
     * @return \stdClass A record with every field of the customers' table; ids the store gives are text, as the
     *                   database has them
     */
    #[LegacyName('ConfigboxUserHelper::initUserRecord')]
    public function blank(): \stdClass
    {
        $info = new \stdClass();
        $settings = CbSettings::getInstance();

        foreach (KenedoModel::getModel('ConfigboxModelCustomers')->getProperties() as $property) {
            $type = $property->getType();

            if ($type == 'groupstart' || $type == 'groupend') {
                continue;
            }

            if (\count($property->getDataKeysForBaseTable($info)) == 0) {
                continue;
            }

            $name = (string) $property->propertyName;

            $info->{$name} = ($name == 'platform_user_id' || \in_array($type, self::NULLABLE_TYPES)) ? null : '';
        }

        $info->id = null;
        $info->is_temporary = 1;
        $info->group_id = $settings->get('default_customer_group_id');
        $info->language_tag = KText::getLanguageTag();
        // Never ticked in advance: a consent is given, not assumed (ConfigboxConsentLog)
        $info->newsletter = '0';
        $info->created = KenedoTimeHelper::getFormattedOnly('NOW', 'datetime');

        // Yes, it is vice versa
        $info->shipping_same_as_billing = ($settings->get('alternate_shipping_preset')) ? 0 : 1;

        if ($settings->get('enable_geolocation')) {
            $this->addLocation($info);
        }

        if (empty($info->shipping_country_id)) {
            $info->shipping_country_id = $settings->get('default_country_id');
        }

        if (empty($info->billing_country_id)) {
            $info->billing_country_id = $settings->get('default_country_id');
        }

        return $info;
    }

    /**
     * Where the visitor's address is: city, postal code, country and state, for both addresses.
     */
    protected function addLocation(\stdClass $info): void
    {
        $location = Row::of($this->ipLocations->get());

        if ($location === null) {
            return;
        }

        if ($location->raw('city')) {
            $info->shipping_city = $location->raw('city');
            $info->billing_city = $location->raw('city');
        }

        if ($location->raw('zipcode')) {
            $info->shipping_postal_code = $location->raw('zipcode');
            $info->billing_postal_code = $location->raw('zipcode');
        }

        $countryId = null;

        if ($location->raw('countryCode')) {
            // As text, the way the database gives an id; nothing for a country the store does not list
            $countryId = $this->countries->getIdByCode($location->string('countryCode'));
            $info->shipping_country_id = ($countryId !== null) ? (string) $countryId : null;
            $info->billing_country_id = $info->shipping_country_id;
        }

        if ($location->raw('stateFips')) {
            $stateId = $this->states->getIdByFipsNumber($countryId ?? $this->presetCountryId($info), $location->string('stateFips'));
            $info->shipping_state_id = ($stateId !== null) ? (string) $stateId : null;
            $info->billing_state_id = $info->shipping_state_id;
        }
    }

    /**
     * @return int The delivery country the record has so far (none unless a store's own field presets one)
     */
    protected function presetCountryId(\stdClass $info): int
    {
        $countryId = $info->shipping_country_id ?? null;

        return \is_scalar($countryId) ? (int) $countryId : 0;
    }
}
