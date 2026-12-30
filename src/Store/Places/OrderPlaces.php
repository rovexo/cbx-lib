<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Places;

use KenedoObject;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Sales\Orders\OrderTexts;

/**
 * The places as a classic order keeps them: an order copies the country, state, county and city of its addresses
 * when it is placed (#__cbx_classic_order_countries and the like), so that it reads the same after the store
 * changed or removed them. A record is the row as the database gives it (every value a text) in a KenedoObject.
 * Read from the tables each time.
 */
class OrderPlaces
{
    public function __construct(protected Database $database, protected OrderTexts $orderTexts)
    {
    }

    /**
     * The order's own copy of a country.
     *
     * custom_translatable_1 and custom_translatable_2 are the order's copies of the store's two translatable fields
     * (see Countries::get()).
     *
     * @return object|null Null for no id, no order, and an order that keeps no copy of the country
     */
    #[LegacyName('ConfigboxCountryHelper::getOrderCountry')]
    public function getCountry(int $countryId, int $orderId): ?object
    {
        if ($countryId === 0 || $orderId === 0) {
            return null;
        }

        $country = $this->read('SELECT * FROM `#__cbx_classic_order_countries` WHERE `order_id` = :orderId AND `id` = :id', $orderId, $countryId);

        if ($country === null) {
            return null;
        }

        $country->custom_translatable_1 = $this->orderTexts->get($orderId, 'configbox_strings', 42, $countryId);
        $country->custom_translatable_2 = $this->orderTexts->get($orderId, 'configbox_strings', 43, $countryId);

        return $country;
    }

    /**
     * The order's own copy of a state.
     */
    #[LegacyName('ConfigboxCountryHelper::getOrderState')]
    public function getState(int $stateId, int $orderId): ?object
    {
        if ($stateId === 0 || $orderId === 0) {
            return null;
        }

        return $this->read('SELECT * FROM `#__cbx_classic_order_states` WHERE `order_id` = :orderId AND `id` = :id', $orderId, $stateId);
    }

    /**
     * The order's own copy of a county.
     */
    #[LegacyName('ConfigboxCountryHelper::getOrderCounty')]
    public function getCounty(int $countyId, int $orderId): ?object
    {
        if ($countyId === 0 || $orderId === 0) {
            return null;
        }

        return $this->read('SELECT * FROM `#__cbx_classic_order_counties` WHERE `order_id` = :orderId AND `id` = :id', $orderId, $countyId);
    }

    /**
     * The order's own copy of a city.
     */
    #[LegacyName('ConfigboxCountryHelper::getOrderCity')]
    public function getCity(int $cityId, int $orderId): ?object
    {
        if ($cityId === 0 || $orderId === 0) {
            return null;
        }

        return $this->read('SELECT * FROM `#__cbx_classic_order_cities` WHERE `id` = :id AND `order_id` = :orderId', $orderId, $cityId);
    }

    /**
     * @param string $query With the placeholders :orderId and :id
     */
    protected function read(string $query, int $orderId, int $id): ?KenedoObject
    {
        $record = $this->database->getRow($query, ['orderId' => $orderId, 'id' => $id]);

        return ($record !== null) ? new KenedoObject($record) : null;
    }
}
