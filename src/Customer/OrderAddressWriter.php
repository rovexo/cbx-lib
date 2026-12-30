<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer;

use KenedoObserver;
use KenedoPlatform;
use KenedoTimeHelper;
use KLog;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Pricing\Tax\DocumentTaxTreatments;
use Rovexo\CbxCore\Sales\Orders\OrderTexts;
use Rovexo\CbxCore\Store\Places\Cities;
use Rovexo\CbxCore\Store\Places\Counties;
use Rovexo\CbxCore\Store\Places\Countries;
use Rovexo\CbxCore\Store\Places\States;

/**
 * Gives a classic order its address: a copy of the customer's record (#__cbx_classic_order_users) and copies of
 * the countries, states, counties, cities and salutations it names, so the order reads the same after the store
 * changed them. The order's VAT treatment follows the address and is recorded with it.
 *
 * Reading an order's address is OrderAddresses'; this class tells it what it stored.
 */
class OrderAddressWriter
{
    /** The fields of both addresses, without their billing_ / shipping_ prefix */
    protected const ADDRESS_FIELDS = [
        'company_name', 'first_name', 'last_name', 'salutation_id', 'address_line_1', 'address_line_2', 'postal_code',
        'city', 'country_id', 'state_id', 'county_id', 'city_id', 'email', 'phone',
    ];

    public function __construct(
        protected Customers $customers,
        protected OrderAddresses $orderAddresses,
        protected AddressDetails $details,
        protected Countries $countries,
        protected States $states,
        protected Counties $counties,
        protected Cities $cities,
        protected Salutations $salutations,
        protected DocumentTaxTreatments $documentTreatments,
        protected OrderTexts $orderTexts
    ) {
    }

    /**
     * Stores the address of a classic order.
     *
     * @param int $orderId #__cbx_classic_order_records id
     * @param object|null $customer The customer's record to copy; null for the customer of the request
     * @param bool $wasUpdated Whether the stored address gets its details (AddressDetails) and the event
     *                         onConfigBoxUpdateOrderAddress (address, order id) is fired
     * @param string|null $comment The customer's comment on the order, as the request brought it; null leaves the
     *                             order's comment alone
     * @return bool False when the address could not be stored
     */
    #[LegacyName('ConfigboxUserHelper::setOrderAddress')]
    public function set(int $orderId, ?object $customer = null, bool $wasUpdated = true, ?string $comment = null): bool
    {
        $record = $this->copy($customer ?? $this->customers->get());
        $address = new Row(\get_object_vars($record));

        // Set the order id for storing in the order_ table
        $record->order_id = $orderId;
        $record->created = KenedoTimeHelper::getNormalizedTime('NOW', 'datetime');

        // Store the copies of location and salutation data
        foreach (['country_id', 'state_id', 'county_id', 'city_id', 'salutation_id'] as $field) {
            $billing = $address->raw('billing_' . $field);
            $shipping = $address->raw('shipping_' . $field);

            if ($billing) {
                $this->copyNamed($field, \is_scalar($billing) ? (int) $billing : 0, $orderId);
            }

            if ($shipping && $shipping != $billing) {
                $this->copyNamed($field, \is_scalar($shipping) ? (int) $shipping : 0, $orderId);
            }
        }

        // I've seen multiple order address rows at times, removing them
        $db = KenedoPlatform::getDb();
        $db->setQuery('DELETE FROM #__cbx_classic_order_users WHERE `id` != ' . $address->int('id') . ' AND `order_id` = ' . $orderId);
        $db->query();

        // Store the record
        if ($db->insertObject('#__cbx_classic_order_users', $record, 'id') == false) {
            $error = $db->getErrorMsg();
            $internalMessage = 'Could not set order user record. SQL error is "' . (\is_scalar($error) ? (string) $error : '') . '". Record is ' . \var_export($record, true);
            KLog::log($internalMessage, 'error', KText::_('A system error occured during storing your order\'s address information'));

            return false;
        }

        if ($comment !== null) {
            $db->setQuery("UPDATE `#__cbx_classic_order_records` SET `comment` = '" . $db->getEscaped($comment) . "' WHERE `id` = " . $orderId);
            $db->query();
        }

        // The order's VAT treatment follows its address (domestic, intra-EU, export ...)
        $this->documentTreatments->recordForClassicOrder($orderId, $record);

        $this->orderAddresses->remember($orderId, $record);

        if ($wasUpdated) {
            $this->details->add($record, $orderId);
            KenedoObserver::triggerEvent('onConfigBoxUpdateOrderAddress', [$record, $orderId]);
        }

        return true;
    }

    /**
     * Copies a country into an order (#__cbx_classic_order_countries), with the texts of its two translatable fields.
     *
     * @return bool False for a country the store does not have, or when the copy could not be stored
     */
    #[LegacyName('ConfigboxUserHelper::storeOrderCountryData')]
    public function copyCountry(int $countryId, int $orderId): bool
    {
        $country = $this->countries->get($countryId);

        if ($country === null) {
            return false;
        }

        $copy = \get_object_vars($country);
        unset($copy['custom_translatable_1'], $copy['custom_translatable_2']);

        if (!$this->insert('#__cbx_classic_order_countries', $copy, $orderId)) {
            return false;
        }

        $this->orderTexts->copy($orderId, '#__configbox_strings', 42, $countryId);
        $this->orderTexts->copy($orderId, '#__configbox_strings', 43, $countryId);

        return true;
    }

    /**
     * Copies a state into an order (#__cbx_classic_order_states).
     *
     * @return bool False for a state the store does not have, or when the copy could not be stored
     */
    #[LegacyName('ConfigboxUserHelper::storeOrderStateData')]
    public function copyState(int $stateId, int $orderId): bool
    {
        $state = $this->states->get($stateId);

        return $state !== null && $this->insert('#__cbx_classic_order_states', \get_object_vars($state), $orderId);
    }

    /**
     * Copies a county into an order (#__cbx_classic_order_counties).
     *
     * @return bool False for a county the store does not have, or when the copy could not be stored
     */
    #[LegacyName('ConfigboxUserHelper::storeOrderCountyData')]
    public function copyCounty(int $countyId, int $orderId): bool
    {
        $county = $this->counties->get($countyId);

        return $county !== null && $this->insert('#__cbx_classic_order_counties', \get_object_vars($county), $orderId);
    }

    /**
     * Copies a city into an order (#__cbx_classic_order_cities).
     *
     * @return bool False for a city the store does not have, or when the copy could not be stored
     */
    #[LegacyName('ConfigboxUserHelper::storeOrderCityData')]
    public function copyCity(int $cityId, int $orderId): bool
    {
        $city = $this->cities->get($cityId);

        return $city !== null && $this->insert('#__cbx_classic_order_cities', \get_object_vars($city), $orderId);
    }

    /**
     * Copies a salutation into an order (#__cbx_classic_order_salutations), with its title in every language.
     *
     * @return bool False for a salutation the store does not have, or when the copy could not be stored
     */
    #[LegacyName('ConfigboxUserHelper::storeOrderSalutationData')]
    public function copySalutation(int $salutationId, int $orderId): bool
    {
        $salutation = $this->salutations->get($salutationId);

        if ($salutation === null) {
            return false;
        }

        $copy = \get_object_vars($salutation);
        unset($copy['title']);

        if (!$this->insert('#__cbx_classic_order_salutations', $copy, $orderId)) {
            return false;
        }

        $this->orderTexts->copy($orderId, '#__configbox_strings', 55, $salutationId);

        return true;
    }

    /**
     * Copies what an address field names into the order.
     *
     * @param string $field One of the id fields of an address, without its billing_ / shipping_ prefix
     */
    protected function copyNamed(string $field, int $id, int $orderId): void
    {
        match ($field) {
            'country_id' => $this->copyCountry($id, $orderId),
            'state_id' => $this->copyState($id, $orderId),
            'county_id' => $this->copyCounty($id, $orderId),
            'city_id' => $this->copyCity($id, $orderId),
            default => $this->copySalutation($id, $orderId),
        };
    }

    /**
     * What an order keeps of a customer's record: who they are, both addresses - the delivery address is the billing
     * address where the record says so - and the store's four own fields.
     */
    protected function copy(?object $customer): \stdClass
    {
        $record = new \stdClass();

        if ($customer === null) {
            return $record;
        }

        $source = new Row(\get_object_vars($customer));

        foreach (['id', 'platform_user_id', 'language_tag', 'vat_number', 'shipping_same_as_billing', 'group_id', 'newsletter'] as $field) {
            $record->{$field} = $source->raw($field);
        }

        if (!$source->has('custom_1')) {
            KLog::log('Missing custom_1 in user data. This is the backtrace: ' . \var_export(\debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS), true), 'warning');
        }

        foreach (['custom_1', 'custom_2', 'custom_3', 'custom_4'] as $field) {
            $record->{$field} = $source->raw($field);
        }

        foreach (self::ADDRESS_FIELDS as $field) {
            $record->{'billing_' . $field} = $source->raw('billing_' . $field);
        }

        // Duplicate billing to delivery info if same delivery
        $deliveryFrom = ($source->raw('shipping_same_as_billing') == 1) ? 'billing_' : 'shipping_';

        foreach (self::ADDRESS_FIELDS as $field) {
            $record->{'shipping_' . $field} = $source->raw($deliveryFrom . $field);
        }

        return $record;
    }

    /**
     * @param array<string, mixed> $copy The store's record of a place or a salutation
     */
    protected function insert(string $table, array $copy, int $orderId): bool
    {
        $record = (object) $copy;
        $record->order_id = $orderId;

        return (bool) KenedoPlatform::getDb()->insertObject($table, $record);
    }
}
