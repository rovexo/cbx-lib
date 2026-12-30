<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Store\Places\AddressLines;
use Rovexo\CbxCore\Store\Places\Cities;
use Rovexo\CbxCore\Store\Places\Counties;
use Rovexo\CbxCore\Store\Places\Countries;
use Rovexo\CbxCore\Store\Places\CountryNames;
use Rovexo\CbxCore\Store\Places\OrderPlaces;
use Rovexo\CbxCore\Store\Places\PlaceSelects;
use Rovexo\CbxCore\Store\Places\States;

/**
 * ConfigboxCountryHelper - the name from before the namespaces: the store's countries, states, counties and cities,
 * the copies a classic order keeps of them, the dropdowns an address picks them with and two lines of a printed
 * address. Every method forwards to a service; new code asks for that.
 *
 * Rovexo\CbxCore\Store\Places:
 *   Countries     the store's countries: the published ones, one by its id, id <-> ISO code <-> name (getPublished(),
 *                 get(), getIdByCode(), getCode(), getName(), getIdsOfZone() ...)
 *   CountryNames  a country's name in the reader's language (localize())
 *   States        states and provinces (get(), getPublished(), exists(), existIn(), getIdByFipsNumber(),
 *                 getSubdivisionLists() ...)
 *   Counties      counties (get(), getPublished(), exists(), existIn(), getName())
 *   Cities        cities (get(), getPublishedRows(), exists(), existIn(), areUsed(), getName())
 *   OrderPlaces   the copies a classic order keeps (getCountry(), getState(), getCounty(), getCity())
 *   PlaceSelects  the dropdowns and the city field of an address form (getCountrySelect(), getStateSelect() ...)
 *   AddressLines  the name lines and the region line of a printed address (getNameLines(), getRegionLine())
 *
 * What callers always passed (ids as text, NULL, FALSE) is cast here, and what comes back is what always came back:
 * records as the database gives them, an id as text, '' or NULL where it was '' or NULL. Attributes of a dropdown
 * that are no list (NULL, TRUE) are no attributes.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxCountryHelper {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	// ================================================================================================
	// Countries
	// ================================================================================================

	/**
	 * @return object[]|ConfigboxCountryData[] The published countries, their names in the reader's language
	 * @see Countries::getPublished()
	 */
	static function getCountries() {
		return Cbx::get(Countries::class)->getPublished();
	}

	/**
	 * @return string[][] As getCountries(), each country as an array
	 * @see Countries::getPublishedRows()
	 */
	static function getCountryList() {
		return Cbx::get(Countries::class)->getPublishedRows();
	}

	/**
	 * A country's name in the reader's language ("Österreich" on a German page) where PHP knows it, else
	 * the store's name. For display only - never store it (records keep the store's name).
	 *
	 * @param string $country2Code ISO 3166-1 alpha-2
	 * @param string $storeName    The name the store keeps (the fallback)
	 * @return string
	 * @see CountryNames::localize()
	 */
	static function getLocalizedName($country2Code, $storeName) {
		return Cbx::get(CountryNames::class)->localize((string) $country2Code, (string) $storeName);
	}

	/**
	 * @param int $countryId
	 * @return bool Whether the store has the country and it is published
	 * @see Countries::exists()
	 */
	static function countryIdExists($countryId) {
		return Cbx::get(Countries::class)->exists(is_scalar($countryId) ? (int) $countryId : 0);
	}

	/**
	 * A country's name by the store's record id, in the language of the page, mail or document it is
	 * printed on (see getLocalizedName()). For display only - never store it or compare with it.
	 *
	 * @param int $id
	 * @return string '' for no or an unknown country
	 * @see Countries::getName()
	 */
	static function getCountryName($id) {
		return Cbx::get(Countries::class)->getName(is_scalar($id) ? (int) $id : 0);
	}

	/**
	 * @param int $id
	 * @return string|null The ISO code; '' for no id, NULL for an unknown one
	 * @see Countries::getCode()
	 */
	static function getCountry2Code($id) {
		if (!$id) return '';
		// Text that is no number was record 0, which is not there
		$id = is_scalar($id) ? (int) $id : 0;
		return ($id !== 0) ? Cbx::get(Countries::class)->getCode($id) : NULL;
	}

	/**
	 * Gives you country IDs for the given $zoneId
	 * @param int $zoneId
	 * @return string[] The ids as the database gives them
	 * @see Countries::getIdsOfZone()
	 */
	static function getZoneCountries($zoneId) {
		return Cbx::get(Countries::class)->getIdsOfZone(is_scalar($zoneId) ? (int) $zoneId : 0);
	}

	/**
	 * @param string $country2code
	 * @return null|string The id as the database gives it (text), NULL when no published country has the code
	 * @see Countries::getIdByCode()
	 */
	static function getCountryIdByCountry2Code($country2code) {
		$id = Cbx::get(Countries::class)->getIdByCode((string) $country2code);
		return ($id !== null) ? (string) $id : NULL;
	}

	/**
	 * @param int $countryId
	 * @return ConfigboxCountryData|null The same object for the whole request
	 * @see Countries::get()
	 */
	static function &getCountry($countryId) {
		$country = Cbx::get(Countries::class)->get(is_scalar($countryId) ? (int) $countryId : 0);
		return $country;
	}

	// ================================================================================================
	// States, counties, cities
	// ================================================================================================

	/**
	 * @param int $countryId
	 * @return object[] The country's published states
	 * @see States::getPublished()
	 */
	static function getStateList($countryId) {
		return Cbx::get(States::class)->getPublished(is_scalar($countryId) ? (int) $countryId : 0);
	}

	/**
	 * @param int $stateId
	 * @return null|object The same object for the whole request
	 * @see States::get()
	 */
	static function &getState($stateId) {
		$state = Cbx::get(States::class)->get(is_scalar($stateId) ? (int) $stateId : 0);
		return $state;
	}

	/**
	 * @param int $stateId
	 * @param int $countryId Anything empty for any country
	 * @return bool
	 * @see States::exists()
	 */
	static function stateIdExists($stateId, $countryId) {
		$country = is_scalar($countryId) ? (int) $countryId : 0;
		// Text that is no number was a country no state is in (-1: an id that is not there)
		return Cbx::get(States::class)->exists(is_scalar($stateId) ? (int) $stateId : 0, ($countryId && $country === 0) ? -1 : $country);
	}

	/**
	 * @param int $countryId
	 * @return bool Whether the country has published states
	 * @see States::existIn()
	 */
	static function hasStates($countryId) {
		return Cbx::get(States::class)->existIn(is_scalar($countryId) ? (int) $countryId : 0);
	}

	/**
	 * @param int $id
	 * @return string|null '' for no id, NULL for an unknown one
	 * @see States::getName()
	 */
	static function getStateName($id) {
		if (!$id) return '';
		// Text that is no number was record 0, which is not there
		$id = is_scalar($id) ? (int) $id : 0;
		return ($id !== 0) ? Cbx::get(States::class)->getName($id) : NULL;
	}

	/**
	 * @param int $countryId
	 * @param string $fipsNumber
	 * @return string|null The state's id as the database gives it (text)
	 * @see States::getIdByFipsNumber()
	 */
	static function getStateIdByFipsNumber($countryId, $fipsNumber) {
		$id = Cbx::get(States::class)->getIdByFipsNumber((int) $countryId, (string) $fipsNumber);
		return ($id !== null) ? (string) $id : NULL;
	}

	/**
	 * @param int $countryId
	 * @return string|null The id of the country's first published state, as the database gives it (text)
	 * @see States::getFirstId()
	 */
	static function getFirstState($countryId) {
		$id = Cbx::get(States::class)->getFirstId((int) $countryId);
		return ($id !== null) ? (string) $id : NULL;
	}

	/**
	 * The states or provinces a Commerce address can name, per country: the published states that carry an
	 * ISO 3166-2 code.
	 *
	 * @return array[] country_2_code => list of [iso_code, name], in the store's order
	 * @see States::getSubdivisionLists()
	 */
	static function getSubdivisionLists() {
		return Cbx::get(States::class)->getSubdivisionLists();
	}

	/**
	 * @param int|null $stateId NULL for the counties of every state
	 * @return object[] The published counties
	 * @see Counties::getPublished()
	 */
	static function getCountyList($stateId = NULL) {
		return Cbx::get(Counties::class)->getPublished(($stateId !== NULL) ? (int) $stateId : null);
	}

	/**
	 * @param int $countyId
	 * @return null|object The same object for the whole request
	 * @see Counties::get()
	 */
	static function &getCounty($countyId) {
		$county = Cbx::get(Counties::class)->get(is_scalar($countyId) ? (int) $countyId : 0);
		return $county;
	}

	/**
	 * @param int $countyId
	 * @return bool
	 * @see Counties::exists()
	 */
	static function countyIdExists($countyId) {
		return Cbx::get(Counties::class)->exists(is_scalar($countyId) ? (int) $countyId : 0);
	}

	/**
	 * @param int $stateId
	 * @return bool Whether the state has published counties
	 * @see Counties::existIn()
	 */
	static function hasCounties($stateId) {
		return Cbx::get(Counties::class)->existIn(is_scalar($stateId) ? (int) $stateId : 0);
	}

	/**
	 * @param int $id
	 * @return string|null '' for no id, NULL for an unknown one
	 * @see Counties::getName()
	 */
	static function getCountyName($id) {
		if (!$id) return '';
		// Text that is no number was record 0, which is not there
		$id = is_scalar($id) ? (int) $id : 0;
		return ($id !== 0) ? Cbx::get(Counties::class)->getName($id) : NULL;
	}

	/**
	 * @param int|null $countyId Anything empty for the cities of every county
	 * @return string[][] The published cities, each as an array
	 * @see Cities::getPublishedRows()
	 */
	static function getCityList($countyId = NULL) {
		return Cbx::get(Cities::class)->getPublishedRows($countyId ? (int) $countyId : null);
	}

	/**
	 * @param int $id
	 * @return null|object
	 * @see Cities::get()
	 */
	static function getCity($id) {
		return Cbx::get(Cities::class)->get(is_scalar($id) ? (int) $id : 0);
	}

	/**
	 * @param int $cityId
	 * @param int $countyId Anything empty for any county
	 * @return bool
	 * @see Cities::exists()
	 */
	static function cityIdExists($cityId, $countyId) {
		$county = is_scalar($countyId) ? (int) $countyId : 0;
		// Text that is no number was a county no city is in (-1: an id that is not there)
		return Cbx::get(Cities::class)->exists(is_scalar($cityId) ? (int) $cityId : 0, ($countyId && $county === 0) ? -1 : $county);
	}

	/**
	 * @param int $countyId
	 * @return bool Whether the county has published cities
	 * @see Cities::existIn()
	 */
	static function hasCities($countyId) {
		return Cbx::get(Cities::class)->existIn(is_scalar($countyId) ? (int) $countyId : 0);
	}

	/**
	 * @return bool Whether the store lists any published city
	 * @see Cities::areUsed()
	 */
	static function systemUsesCities() {
		return Cbx::get(Cities::class)->areUsed();
	}

	/**
	 * @param int $id
	 * @return string|null '' for no id, NULL for an unknown one
	 * @see Cities::getName()
	 */
	static function getCityName($id) {
		if (!$id) return '';
		// Text that is no number was record 0, which is not there
		$id = is_scalar($id) ? (int) $id : 0;
		return ($id !== 0) ? Cbx::get(Cities::class)->getName($id) : NULL;
	}

	// ================================================================================================
	// What a classic order keeps
	// ================================================================================================

	/**
	 * @param int $countryId
	 * @param int $orderId
	 * @return null|object|ConfigboxCountryData
	 * @see OrderPlaces::getCountry()
	 */
	static function getOrderCountry($countryId, $orderId) {
		return Cbx::get(OrderPlaces::class)->getCountry(is_scalar($countryId) ? (int) $countryId : 0, is_scalar($orderId) ? (int) $orderId : 0);
	}

	/**
	 * @param int $stateId
	 * @param int $orderId
	 * @return null|object
	 * @see OrderPlaces::getState()
	 */
	static function getOrderState($stateId, $orderId) {
		return Cbx::get(OrderPlaces::class)->getState(is_scalar($stateId) ? (int) $stateId : 0, is_scalar($orderId) ? (int) $orderId : 0);
	}

	/**
	 * @param int $countyId
	 * @param int $orderId
	 * @return null|object
	 * @see OrderPlaces::getCounty()
	 */
	static function getOrderCounty($countyId, $orderId) {
		return Cbx::get(OrderPlaces::class)->getCounty(is_scalar($countyId) ? (int) $countyId : 0, is_scalar($orderId) ? (int) $orderId : 0);
	}

	/**
	 * @param int $cityId
	 * @param int $orderId
	 * @return null|object
	 * @see OrderPlaces::getCity()
	 */
	static function getOrderCity($cityId, $orderId) {
		return Cbx::get(OrderPlaces::class)->getCity(is_scalar($cityId) ? (int) $cityId : 0, is_scalar($orderId) ? (int) $orderId : 0);
	}

	// ================================================================================================
	// Printed addresses
	// ================================================================================================

	/**
	 * The first lines of a printed address: the recipient, then the company - each once.
	 *
	 * @param string $recipientName
	 * @param string $organization
	 * @return string[] one or two lines, none empty
	 * @see AddressLines::getNameLines()
	 */
	static function getAddressNameLines($recipientName, $organization) {
		return Cbx::get(AddressLines::class)->getNameLines((string) $recipientName, (string) $organization);
	}

	/**
	 * The last line of a printed address: the state or province and the country by name.
	 *
	 * @param string $countryCode     ISO 3166-1 alpha-2
	 * @param string $subdivisionCode ISO 3166-2, or empty
	 * @return string e.g. "Bayern, Germany" - empty when both codes are
	 * @see AddressLines::getRegionLine()
	 */
	static function getRegionLine($countryCode, $subdivisionCode = '') {
		return Cbx::get(AddressLines::class)->getRegionLine((string) $countryCode, (string) $subdivisionCode);
	}

	// ================================================================================================
	// The dropdowns of an address form
	// ================================================================================================

	/**
	 * @param string $name
	 * @param int $selected
	 * @param null|string $nullOptionLabel
	 * @param null|string $stateSelectId
	 * @param null|array|string $selectClasses
	 * @param string[] $attributes
	 * @param bool $useChosen   This indicates you show it as chosen drop-down. It will not do initialization for you.
	 *                          It only handles the nullOptionLabel for you.
	 * @return string
	 * @see PlaceSelects::getCountrySelect()
	 */
	static function createCountrySelect(
		$name,
		$selected = 0,
		$nullOptionLabel = NULL,
		$stateSelectId = NULL,
		$selectClasses = NULL,
		$attributes = array(),
		$useChosen = false
	)
	{
		return Cbx::get(PlaceSelects::class)->getCountrySelect(
			(string) $name,
			is_string($selected) ? $selected : (is_scalar($selected) ? (string) (int) $selected : null),
			($nullOptionLabel !== NULL) ? (string) $nullOptionLabel : null,
			($stateSelectId !== NULL) ? (string) $stateSelectId : null,
			is_array($selectClasses) ? implode(' ', $selectClasses) : (string) $selectClasses,
			is_array($attributes) ? $attributes : array(),
			(bool) $useChosen
		);
	}

	/**
	 * @param string $name
	 * @param int $selectedId
	 * @param int $countryId
	 * @param null|string $nulloptionlabel Not used: the first option is "Select a state" or the reason there is none
	 * @param null|string $countySelectId
	 * @param null|array|string $selectClasses
	 * @param string[] $attributes
	 * @return string
	 * @see PlaceSelects::getStateSelect()
	 */
	static function createStateSelect($name, $selectedId = 0, $countryId = 0, $nulloptionlabel = NULL, $countySelectId = NULL, $selectClasses = NULL, $attributes = array()) {
		$country = is_scalar($countryId) ? (int) $countryId : 0;
		return Cbx::get(PlaceSelects::class)->getStateSelect(
			(string) $name,
			is_string($selectedId) ? $selectedId : (is_scalar($selectedId) ? (string) (int) $selectedId : null),
			// Text that is no number was a country without states (-1: an id that is not there)
			($countryId && $country === 0) ? -1 : $country,
			($countySelectId !== NULL) ? (string) $countySelectId : null,
			is_array($selectClasses) ? implode(' ', $selectClasses) : (string) $selectClasses,
			is_array($attributes) ? $attributes : array()
		);
	}

	/**
	 * @param string $name
	 * @param int $selected
	 * @param int|null $stateId NULL lists the counties of every state
	 * @param null|string $nulloptionlabel
	 * @param null|string $citySelectId
	 * @param null|array|string $selectClasses
	 * @param string[] $attributes
	 * @return string
	 * @see PlaceSelects::getCountySelect()
	 */
	static function createCountySelect($name, $selected, $stateId, $nulloptionlabel = NULL, $citySelectId = NULL, $selectClasses = NULL, $attributes = array()) {
		return Cbx::get(PlaceSelects::class)->getCountySelect(
			(string) $name,
			is_string($selected) ? $selected : (is_scalar($selected) ? (string) (int) $selected : null),
			($stateId !== NULL) ? (int) $stateId : null,
			($nulloptionlabel !== NULL) ? (string) $nulloptionlabel : null,
			($citySelectId !== NULL) ? (string) $citySelectId : null,
			is_array($selectClasses) ? implode(' ', $selectClasses) : (string) $selectClasses,
			is_array($attributes) ? $attributes : array()
		);
	}

	/**
	 * @param string $name
	 * @param int $selected
	 * @param null|string $nullOptionLabel Not used: the dropdown never had a "please choose" from here
	 * @param null|int $countyId
	 * @param string $cityName
	 * @return string A dropdown where the county has cities, else a text field
	 * @see PlaceSelects::getCityField()
	 */
	static function getCityInputField($name, $selected = 0, $nullOptionLabel = NULL, $countyId = NULL, $cityName = '') {
		return Cbx::get(PlaceSelects::class)->getCityField(
			(string) $name,
			is_string($selected) ? $selected : (is_scalar($selected) ? (string) (int) $selected : null),
			is_scalar($countyId) ? (int) $countyId : 0,
			(string) $cityName
		);
	}

	/**
	 * @param string $name
	 * @param string $cityName
	 * @return string
	 * @see PlaceSelects::getCityTextInput()
	 */
	static function getCityTextInput($name, $cityName) {
		return Cbx::get(PlaceSelects::class)->getCityTextInput((string) $name, (string) $cityName);
	}

	/**
	 * @param string $name
	 * @param int $selected
	 * @param int $countyId
	 * @param null|string $nullOptionLabel
	 * @param null|string $selectClasses
	 * @param string[] $attributes
	 * @return string
	 * @see PlaceSelects::getCitySelect()
	 */
	static function getCitySelect($name, $selected, $countyId, $nullOptionLabel = NULL, $selectClasses = NULL, $attributes = array()) {
		return Cbx::get(PlaceSelects::class)->getCitySelect(
			(string) $name,
			is_string($selected) ? $selected : (is_scalar($selected) ? (string) (int) $selected : null),
			is_scalar($countyId) ? (int) $countyId : 0,
			($nullOptionLabel !== NULL) ? (string) $nullOptionLabel : null,
			is_array($selectClasses) ? implode(' ', $selectClasses) : (string) $selectClasses,
			is_array($attributes) ? $attributes : array()
		);
	}

	/**
	 * @param int $countryId
	 * @return string[] State id => name, 0 => "Select a state" or the reason there is none
	 * @see PlaceSelects::getStateOptions()
	 */
	static function getStateSelectOptions($countryId = 0) {
		$country = is_scalar($countryId) ? (int) $countryId : 0;
		// Text that is no number was a country without states (-1: an id that is not there)
		return Cbx::get(PlaceSelects::class)->getStateOptions(($countryId && $country === 0) ? -1 : $country);
	}

	/**
	 * @param int $stateId
	 * @return string[] County id => name, 0 => "Select county" or the reason there is none
	 * @see PlaceSelects::getCountyOptions()
	 */
	static function getCountySelectOptions($stateId = 0) {
		$state = is_scalar($stateId) ? (int) $stateId : 0;
		// Text that is no number was a state without counties (-1: an id that is not there)
		return Cbx::get(PlaceSelects::class)->getCountyOptions(($stateId && $state === 0) ? -1 : $state);
	}

}
