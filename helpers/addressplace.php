<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Where a Commerce address is, in the store's own lists of countries, states, counties and cities - what its tax
 * rate depends on (ConfigboxPrices::findRateForPlace(): the most specific place with a rate of its own wins).
 *
 * An address keeps ISO codes for country and state and its city as text. The state, county and city chosen from the
 * store's lists are kept with it (custom_fields, ConfigboxStorefrontCommerceHelper::setAddressRegion()) and copied
 * onto every document (Commerce2FreezeService::addressSnapshot()).
 *
 * Everything that taxes a document or shows what one will cost asks find(): cart, checkout summary, quote, order and
 * the agents' answers. They cannot differ.
 */
class ConfigboxAddressPlace {

	/**
	 * The place of an address. What was chosen from the store's lists counts, as long as it fits: a county of the
	 * address's state, a city of that county with the name the address has. Else the typed city is looked up among the
	 * published cities of the state (of the county, where one was chosen), whatever the case of its letters. It counts
	 * only where there is exactly one of that name - between two counties with a city of the same name nothing is
	 * guessed, the state's rate applies.
	 *
	 * The event `onConfigboxFindAddressPlace` (&$place, $address) lets a store decide otherwise, e.g. by postal code.
	 *
	 * @param array $address country_code, subdivision_code, city and, where known, state_id, county_id, city_id (an
	 *                       address snapshot, or the fields of an address that is not saved yet)
	 * @return int[] countryId, stateId, countyId, cityId - 0 where not known
	 */
	public static function find(array $address) {

		$text = function($key) use ($address) {
			return isset($address[$key]) && is_scalar($address[$key]) ? trim((string) $address[$key]) : '';
		};

		$place = array('countryId' => 0, 'stateId' => 0, 'countyId' => 0, 'cityId' => 0);
		$place['countryId'] = (int) ConfigboxCountryHelper::getCountryIdByCountry2Code(strtoupper($text('country_code')));

		if ($place['countryId']) {
			$place['stateId'] = static::findState($place['countryId'], $text('subdivision_code'), (int) $text('state_id'));
		}

		if ($place['stateId']) {
			list($place['countyId'], $place['cityId']) = static::findCountyAndCity($place['stateId'], (int) $text('county_id'), (int) $text('city_id'), $text('city'));
		}

		KenedoObserver::triggerEvent('onConfigboxFindAddressPlace', array(&$place, $address));

		return $place;
	}

	/**
	 * @param int    $countryId
	 * @param string $code    The address's ISO 3166-2 code, '' for none
	 * @param int    $stateId The state chosen from the store's list, 0 for none
	 * @return int
	 */
	protected static function findState($countryId, $code, $stateId) {

		$byCode = Commerce2FreezeService::stateIdForSubdivision($countryId, $code);

		// The code decides. Most states of the store's list have none: there the chosen one is the only way to know.
		if ($byCode || $code !== '' || !$stateId) {
			return $byCode;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_states` WHERE `id` = :state AND `country_id` = :country", array('state' => $stateId, 'country' => $countryId));

		return (int) $db->loadResult();
	}

	/**
	 * @param int    $stateId
	 * @param int    $countyId The county chosen, 0 for none
	 * @param int    $cityId   The city chosen, 0 for none
	 * @param string $cityName As the address has it
	 * @return int[] county id, city id
	 */
	protected static function findCountyAndCity($stateId, $countyId, $cityId, $cityName) {

		$db = KenedoPlatform::getDb();

		if ($countyId) {
			$db->setPreparedQuery("SELECT `id` FROM `#__configbox_counties` WHERE `id` = :county AND `state_id` = :state", array('county' => $countyId, 'state' => $stateId));
			$countyId = (int) $db->loadResult();
		}

		if ($cityName === '') {
			return array($countyId, 0);
		}

		// A city unpublished since it was chosen still counts for the address that has it
		$db->setPreparedQuery("SELECT c.`id`, c.`county_id`
			FROM `#__configbox_cities` AS c
			JOIN `#__configbox_counties` AS n ON n.`id` = c.`county_id`
			WHERE n.`state_id` = :state AND (:county = 0 OR n.`id` = :county2) AND TRIM(c.`city_name`) = :name
			AND ((c.`published` = '1' AND n.`published` = '1') OR c.`id` = :city)
			ORDER BY c.`id`", array('state' => $stateId, 'county' => $countyId, 'county2' => $countyId, 'name' => $cityName, 'city' => $countyId ? $cityId : 0));
		$cities = (array) $db->loadObjectList();

		foreach ($cities as $city) {
			if ($countyId && (int) $city->id === $cityId) {
				return array($countyId, $cityId);
			}
		}

		if (count($cities) === 1) {
			return array((int) $cities[0]->county_id, (int) $cities[0]->id);
		}

		return array($countyId, 0);
	}

	/**
	 * What an address remembers of the store's lists, for its copy on a document.
	 *
	 * @param string|null $customFields The address's custom_fields
	 * @return array state_id, county_id, county_name, city_id - only those it has
	 */
	public static function getRegion($customFields) {

		$extras = json_decode((string) $customFields, true);

		return array_filter(array_intersect_key(is_array($extras) ? $extras : array(), array_flip(array('state_id', 'county_id', 'county_name', 'city_id'))));
	}

	/**
	 * Whether the storefront's address forms have a county: as Customer fields says ("Account" column) - and in any
	 * case where the store has tax rates for counties or cities, which need it.
	 *
	 * It stays optional unless Customer fields requires it: a store may list only the counties with a rate of their
	 * own, and a customer from another one has nothing to choose.
	 *
	 * @return string hidden | optional | required
	 */
	public static function getCountyMode() {

		$modes = ConfigboxStorefrontCommerceHelper::getAccountFieldModes();

		return ($modes['county'] === 'hidden' && static::hasLocalRates()) ? 'optional' : $modes['county'];
	}

	/**
	 * @return bool Whether a tax class has a rate for a county or a city
	 */
	protected static function hasLocalRates() {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `tax_class_id` FROM `#__configbox_tax_class_rates` WHERE `tax_rate` IS NOT NULL AND (`county_id` IS NOT NULL OR `city_id` IS NOT NULL) LIMIT 1");
		return ((int) $db->loadResult() > 0);
	}

	/**
	 * The counties a new address in the checkout can name, per state.
	 *
	 * @return array[] the state's ISO 3166-2 code => list of [county id, name]; empty where the forms have no county
	 */
	public static function getCountyLists() {

		if (static::getCountyMode() === 'hidden') {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT s.`iso_code`, n.`id`, n.`county_name`
			FROM `#__configbox_counties` AS n
			JOIN `#__configbox_states` AS s ON s.`id` = n.`state_id`
			WHERE n.`published` = '1' AND s.`published` = '1' AND s.`iso_code` <> ''
			ORDER BY s.`iso_code`, n.`ordering`, n.`county_name`");

		$lists = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$lists[strtoupper($row->iso_code)][] = array((int) $row->id, $row->county_name);
		}

		return $lists;
	}

}
