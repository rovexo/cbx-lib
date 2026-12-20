<?php
class ConfigboxCountryHelper {

	private static $cache;

	/**
	 * @return object[]|ConfigboxCountryData[]
	 */
	static function getCountries() {

		$query = "
				SELECT c.*
				FROM `#__configbox_countries` AS c
				WHERE c.published = '1' 
				ORDER BY c.ordering, c.country_name";

		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		$countries = $db->loadObjectList();

		if ($countries) {
			foreach ($countries as &$country) {
				$country->custom_translatable_1 = ConfigboxCacheHelper::getTranslation('#__configbox_strings', 42, $country->id);
				$country->custom_translatable_2 = ConfigboxCacheHelper::getTranslation('#__configbox_strings', 43, $country->id);
			}
		}

		// The names as the reader's language writes them - for the pickers that list them
		return self::localizeList($countries);
	}

	/**
	 * @return string[][]
	 */
	static function getCountryList() {

		$query = "
				SELECT c.*
				FROM `#__configbox_countries` AS c
				WHERE c.published = '1' 
				ORDER BY c.ordering, c.country_name";

		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		$countries = $db->loadAssocList();

		if ($countries) {
			foreach ($countries as &$country) {
				$country['custom_translatable_1'] = ConfigboxCacheHelper::getTranslation('#__configbox_strings', 42, $country['id']);
				$country['custom_translatable_2'] = ConfigboxCacheHelper::getTranslation('#__configbox_strings', 43, $country['id']);
			}
		}

		// The names as the reader's language writes them - for the pickers that list them
		return self::localizeList($countries);
	}

	/**
	 * The locale whose country names a list should show, '' to keep the store's own names. The country
	 * table holds one, English, name per country; English keeps it (it is English already, and the store
	 * chose it - ICU would rename some, "Russian Federation" to "Russia").
	 *
	 * @return string e.g. de_DE, '' for English or without the intl extension
	 */
	protected static function getDisplayLocale() {
		if (!class_exists('Locale')) {
			return '';
		}
		$locale = str_replace('-', '_', (string) KText::getLanguageTag());
		return (stripos($locale, 'en') === 0) ? '' : $locale;
	}

	/**
	 * A country's name in the reader's language ("Österreich" on a German page) where PHP knows it, else
	 * the store's name. For display only - never store it (records keep the store's name).
	 *
	 * @param string $country2Code ISO 3166-1 alpha-2
	 * @param string $storeName    The name the store keeps (the fallback)
	 * @return string
	 */
	static function getLocalizedName($country2Code, $storeName) {
		$locale = self::getDisplayLocale();
		$code = strtoupper(trim((string) $country2Code));
		if ($locale === '' || $code === '') {
			return (string) $storeName;
		}
		$local = (string) Locale::getDisplayRegion('-'.$code, $locale);
		// An unknown code comes back as itself - the store's name is better then
		return ($local !== '' && $local !== $code) ? $local : (string) $storeName;
	}

	/**
	 * Puts the names of a country list in the reader's language and sorts it the way that language
	 * sorts ("Österreich" with the O's) - the storefront's pickers listed "Austria" on a German page, so
	 * typing "Österr" found nothing. The store's ordering stays first.
	 *
	 * @param array $countries Rows (objects or arrays) with country_2_code, country_name, ordering
	 * @return array
	 */
	protected static function localizeList($countries) {
		$locale = self::getDisplayLocale();
		if ($locale === '' || !is_array($countries) || !$countries) {
			return $countries;
		}
		foreach ($countries as &$country) {
			if (is_array($country)) {
				$country['country_name'] = self::getLocalizedName($country['country_2_code'] ?? '', $country['country_name']);
			}
			else {
				$country->country_name = self::getLocalizedName($country->country_2_code ?? '', $country->country_name);
			}
		}
		unset($country);
		$collator = class_exists('Collator') ? new Collator($locale) : null;
		usort($countries, function($a, $b) use ($collator) {
			$a = (array) $a;
			$b = (array) $b;
			$byOrdering = (int) ($a['ordering'] ?? 0) <=> (int) ($b['ordering'] ?? 0);
			if ($byOrdering !== 0) {
				return $byOrdering;
			}
			return $collator ? $collator->compare($a['country_name'], $b['country_name']) : strcmp($a['country_name'], $b['country_name']);
		});
		return $countries;
	}

	static function getCountyList( $stateId = NULL) {

		$query = "
		SELECT *
		FROM `#__configbox_counties`
		WHERE `published` = '1'";

		if ($stateId !== NULL) {
			$query .= " AND `state_id` = ".intval($stateId);
		}

		$query .= " ORDER BY `ordering`, `county_name`";

		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		$counties = $db->loadObjectList();

		return $counties;
	}

	static function getCityList( $countyId = NULL ) {

		$query = "SELECT * FROM `#__configbox_cities` WHERE `published` = '1'";

		if ($countyId) {
			$query .= " AND `county_id` = ".intval($countyId);
		}

		$query .= " ORDER BY `ordering`, `city_name`";

		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		$cities = $db->loadAssocList();

		return $cities;
	}

	static function countryIdExists($countryId) {

		$country = self::getCountry($countryId);
		if (!$country || $country->published == 0) {
			return false;
		}
		else {
			return true;
		}

	}

	static function stateIdExists($stateId, $countryId) {

		$state = self::getState($stateId);
		if (!$state || $state->published == 0 || ($countryId && $state->country_id != $countryId)) {
			return false;
		}
		else {
			return true;
		}
	}

	static function countyIdExists($countyId) {

		$county = self::getCounty($countyId);
		if (!$county || $county->published == 0) {
			return false;
		}
		else {
			return true;
		}

	}

	static function hasStates($countryId) {
		if (!$countryId) {
			return false;
		}

		$query = "SELECT `id` FROM `#__configbox_states` WHERE `country_id` = ".intval($countryId). " AND `published` = '1' LIMIT 1";
		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		$has = $db->loadResult();

		if ($has) {
			return true;
		}
		else {
			return false;
		}

	}

	static function hasCounties($stateId) {

		if (!$stateId) {
			return false;
		}

		$query = "SELECT `id` FROM `#__configbox_counties` WHERE `state_id` = ".intval($stateId). " AND `published` = '1' LIMIT 1";
		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		$has = $db->loadResult();

		if ($has) {
			return true;
		}
		else {
			return false;
		}
	}

	static function hasCities($countyId) {

		if (!$countyId) {
			return false;
		}

		$query = "SELECT `id` FROM `#__configbox_cities` WHERE `county_id` = ".intval($countyId). " AND `published` = '1' LIMIT 1";
		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		$has = $db->loadResult();

		if ($has) {
			return true;
		}
		else {
			return false;
		}
	}

	static function systemUsesCities() {

		if (!isset(self::$cache['systemUsesCities'])) {
			$query = "SELECT `id` FROM `#__configbox_cities` WHERE `published` = '1' LIMIT 1";
			$db = KenedoPlatform::getDb();
			$db->setQuery($query);
			self::$cache['systemUsesCities'] = ($db->loadResult() == NULL) ? false : true;
		}

		return self::$cache['systemUsesCities'];

	}

	static function cityIdExists($cityId, $countyId) {

		$city = self::getCity($cityId);
		if (!$city || $city->published == 0 || ($countyId && $city->county_id != $countyId)) {
			return false;
		}
		else {
			return true;
		}
	}


	/**
	 * The first lines of a printed address: the recipient, then the company - each once. A company
	 * address often names the company as its recipient too (nobody in particular), and printing both
	 * would show the company twice.
	 *
	 * @param string $recipientName
	 * @param string $organization
	 * @return string[] one or two lines, none empty
	 */
	static function getAddressNameLines($recipientName, $organization) {

		$recipientName = trim((string) $recipientName);
		$organization = trim((string) $organization);

		$lines = array();
		if ($recipientName !== '') {
			$lines[] = $recipientName;
		}
		if ($organization !== '' && mb_strtolower($organization) !== mb_strtolower($recipientName)) {
			$lines[] = $organization;
		}
		return $lines;
	}

	/**
	 * The last line of a printed address: the state or province and the country by name. Commerce
	 * addresses carry ISO codes (`DE-BY`, `DE`). A state the store's geography names is printed by its
	 * name; a subdivision code it does not know (`FR-33`) is left out - a code means nothing on an
	 * envelope. An unknown country code is still printed as it is. The country is named in the reader's
	 * language.
	 *
	 * @param string $countryCode     ISO 3166-1 alpha-2
	 * @param string $subdivisionCode ISO 3166-2, or empty
	 * @return string e.g. "Bayern, Germany" - empty when both codes are
	 */
	static function getRegionLine($countryCode, $subdivisionCode = '') {

		$countryCode = trim((string) $countryCode);
		$subdivisionCode = trim((string) $subdivisionCode);
		$db = KenedoPlatform::getDb();
		$parts = array();

		if ($subdivisionCode !== '') {
			$db->setQuery("SELECT `name` FROM `#__configbox_states` WHERE `iso_code` = '".$db->getEscaped($subdivisionCode)."' LIMIT 1");
			$name = trim((string) $db->loadResult());
			if ($name !== '') {
				$parts[] = $name;
			}
		}

		if ($countryCode !== '') {
			$db->setQuery("SELECT `country_name` FROM `#__configbox_countries` WHERE `country_2_code` = '".$db->getEscaped($countryCode)."' LIMIT 1");
			$name = $db->loadResult();
			$parts[] = self::getLocalizedName($countryCode, ($name) ? $name : $countryCode);
		}

		return implode(', ', $parts);

	}

	/**
	 * A country's name by the store's record id, in the language of the page, mail or document it is
	 * printed on (see getLocalizedName()). For display only - never store it or compare with it.
	 *
	 * @param int $id
	 * @return string '' for no or an unknown country
	 */
	static function getCountryName($id) {

		if (!$id) return '';

		$query = "SELECT `country_name`, `country_2_code` FROM `#__configbox_countries` WHERE `id` = ".(int)$id;

		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		$country = $db->loadObject();

		return $country ? self::getLocalizedName($country->country_2_code, $country->country_name) : '';

	}

	static function getStateName($id) {

		if (!$id) return '';

		$query = "SELECT `name` FROM `#__configbox_states` WHERE `id` = ".(int)$id;

		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		return $db->loadResult();

	}

	static function getCountyName($id) {

		if (!$id) return '';

		$query = "SELECT `county_name` FROM `#__configbox_counties` WHERE `id` = ".(int)$id;

		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		return $db->loadResult();

	}

	static function getCityName($id) {

		if (!$id) return '';

		$query = "SELECT `city_name` FROM `#__configbox_cities` WHERE `id` = ".(int)$id;

		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		return $db->loadResult();

	}

	static function getCountry2Code($id) {

		if (!$id) return '';


		$query = "SELECT `country_2_code` FROM `#__configbox_countries` WHERE `id` = ".(int)$id;

		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		return $db->loadResult();

	}

	/**
	 * Gives you country IDs for the given $zoneId
	 * @param int $zoneId
	 * @return int[]
	 */
	static function getZoneCountries($zoneId) {
		if (!$zoneId) {
			KLog::log(__METHOD__.': No zone ID passed','debug');
			return array();
		}
		$query = "SELECT `id` FROM `#__configbox_countries` WHERE `zone_id` = ".(int)$zoneId." AND `published` = '1'";

		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		return $db->loadResultList();

	}

	/**
	 * @param string $country2code
	 * @return null|int
	 */
	static function getCountryIdByCountry2Code($country2code) {
		$db = KenedoPlatform::getDb();
		$query = "SELECT `id` FROM `#__configbox_countries` WHERE `country_2_code` = '".$db->getEscaped($country2code)."' AND `published` = '1'";
		$db->setQuery($query);
		return $db->loadResult();
	}

	static function getStateIdByFipsNumber($countryId, $fipsNumber) {
		$db = KenedoPlatform::getDb();
		$query = "SELECT `id` FROM `#__configbox_states` WHERE `country_id` = ".(int)$countryId." AND `fips_number` = '".$db->getEscaped($fipsNumber)."' AND `published` = '1'";
		$db->setQuery($query);
		return $db->loadResult();
	}

	static function getFirstState($countryId) {
		$db = KenedoPlatform::getDb();
		$query = "SELECT `id` FROM `#__configbox_states` WHERE `country_id` = ".(int)$countryId." AND `published` = '1' ORDER BY `ordering` LIMIT 1";
		$db->setQuery($query);
		return $db->loadResult();
	}

	/**
	 * @param int $countryId
	 * @return null|object|ConfigboxCountryData
	 */
	static function &getCountry($countryId) {
		if (!$countryId) {
			$return = NULL;
			return $return;
		}

		if (!isset(self::$cache['countries'][$countryId])) {
			$db = KenedoPlatform::getDb();
			$query = "SELECT * FROM `#__configbox_countries` WHERE `id` = ".(int)$countryId;
			$db->setQuery($query);
			self::$cache['countries'][$countryId] = $db->loadObject();

			if (self::$cache['countries'][$countryId]) {
				self::$cache['countries'][$countryId]->custom_translatable_1 = ConfigboxCacheHelper::getTranslation('#__configbox_strings', 42, $countryId);
				self::$cache['countries'][$countryId]->custom_translatable_1 = ConfigboxCacheHelper::getTranslation('#__configbox_strings', 43, $countryId);
			}
		}

		return self::$cache['countries'][$countryId];

	}

	/**
	 * @param int $countryId
	 * @param int $orderId
	 * @return null|object|ConfigboxCountryData
	 */
	static function getOrderCountry($countryId, $orderId) {
		if (!$countryId || !$orderId) {
			return NULL;
		}

		$db = KenedoPlatform::getDb();
		$query = "SELECT * FROM `#__cbcheckout_order_countries` WHERE `order_id` = ".intval($orderId)." AND `id` = ".intval($countryId);
		$db->setQuery($query);
		$country = $db->loadObject();
		if (!$country) {
			return NULL;
		}
		else {
			$country->custom_translatable_1 = ConfigboxCacheHelper::getOrderTranslation($orderId, 'configbox_strings', 42, $countryId);
			$country->custom_translatable_1 = ConfigboxCacheHelper::getOrderTranslation($orderId, 'configbox_strings', 43, $countryId);
			return $country;
		}
	}

	/**
	 * @param int $countyId
	 * @return object $country
	 */
	static function &getCounty($countyId) {
		if (!$countyId) {
			$return = NULL;
			return $return;
		}

		if (!isset(self::$cache['counties'][$countyId])) {
			$db = KenedoPlatform::getDb();
			$query = "SELECT * FROM `#__configbox_counties` WHERE `id` = ".(int)$countyId." LIMIT 1";
			$db->setQuery($query);
			self::$cache['counties'][$countyId] = $db->loadObject();
		}
		if (!isset(self::$cache['counties'][$countyId])) {
			$return = NULL;
			return $return;
		}
		else {
			return self::$cache['counties'][$countyId];
		}

	}

	static function getOrderCounty($countyId, $orderId) {
		if (!$countyId || !$orderId) {
			return NULL;
		}

		$db = KenedoPlatform::getDb();
		$query = "SELECT * FROM `#__cbcheckout_order_counties` WHERE `order_id` = ".intval($orderId)." AND `id` = ".intval($countyId);
		$db->setQuery($query);
		$county = $db->loadObject();
		if (!$county) {
			return NULL;
		}
		else {
			return $county;
		}
	}

	static function getCity($id) {

		if (!$id) return NULL;

		$query = "SELECT * FROM `#__configbox_cities` WHERE `id` = ".intval($id);
		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		return $db->loadObject();

	}

	static function getOrderCity($cityId, $orderId) {

		if (!$cityId || !$orderId) return NULL;

		$query = "SELECT * FROM `#__cbcheckout_order_cities` WHERE `id` = ".intval($cityId)." AND `order_id` = ".intval($orderId);
		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		return $db->loadObject();

	}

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
		$options = array();

		// use nullOption for placeholder in chosen drop-down
		if ($nullOptionLabel) {
			if ($useChosen) {
				$options[0] = "";
				$attributes['data-placeholder'] = $nullOptionLabel;
			}
			else {
				$options[0] = $nullOptionLabel;
			}
		}
		else {
			// system uses chosen drop-down and placeholder is set
			if ($useChosen && isset($attributes['data-placeholder'])) {
				$options[0] = "";
			}
		}

		$countries = self::getCountryList();

		foreach ($countries as &$country) {
			$options[$country['id']] = $country['country_name'];
		}

		if(is_array($selectClasses) && !empty($selectClasses)){
			$selectClasses = implode(" ", $selectClasses);
		}

		if ($stateSelectId) {
			$selectClass = 'updates-states chosen-dropdown ' . $selectClasses;
			$attributes2 = array('data-state-select-id' => $stateSelectId);
			if(!empty($attributes)) $attributes2 = array_merge($attributes, $attributes2);
		}
		else {
			$selectClass = 'chosen-dropdown ' . $selectClasses;
			if(!empty($attributes)) $attributes2 = $attributes;
			else $attributes2 = array();
		}

		$selectBox = KenedoHtml::getSelectField($name, $options, $selected, NULL, false, $selectClass, NULL, $attributes2);

		return $selectBox;

	}

	static function createStateSelect($name, $selectedId = 0, $countryId = 0, $nulloptionlabel = NULL, $countySelectId = NULL, $selectClasses = NULL, $attributes = array()) {

		$options = self::getStateSelectOptions($countryId);

		if ($countySelectId) {
			$selectClass = 'updates-counties chosen-dropdown';
			$attributes['data-county-select-id'] = $countySelectId;
		}
		else {
			$selectClass = 'chosen-dropdown';
		}

		// The cascade rebuild (customerform.js resetOptions) keeps a "please choose" option and
		// reads its label from here - the initial markup's own placeholder may say something else
		// ("Select a country first") that would be wrong once a country IS chosen.
		$attributes['data-placeholder'] = KText::_('Select a state');
		$attributes['data-placeholder-without-parent'] = KText::_('Select a country first');

		if ($selectClasses) {
			$selectClass .= ' '.$selectClasses;
		}

		$selectBox = KenedoHtml::getSelectField($name, $options, $selectedId, NULL, false, $selectClass, NULL, $attributes);
		return $selectBox;

	}


	static function createCountySelect($name, $selected, $stateId, $nulloptionlabel = NULL, $citySelectId = NULL, $selectClasses = NULL, $attributes = array()) {

		$options = array();

		if ($nulloptionlabel) {
			$options[0] = $nulloptionlabel;
		}

		$counties = self::getCountyList($stateId);
		foreach ($counties as &$county) {
			$options[$county->id] = $county->county_name;
		}

		if ($citySelectId) {
			$selectClass = 'updates-cities chosen-dropdown';
			$attributes['data-city-select-id'] = $citySelectId;
		}
		else {
			$selectClass = 'chosen-dropdown';
		}

		// See createStateSelect - the cascade rebuild reads its placeholder label from here.
		if ($nulloptionlabel) {
			$attributes['data-placeholder'] = $nulloptionlabel;
		}

		if ($selectClasses) {
			$selectClass .= ' '.$selectClasses;
		}

		$selectBox = KenedoHtml::getSelectField($name, $options, $selected, NULL, false, $selectClass, NULL, $attributes);

		return $selectBox;

	}

	static function getCityInputField($name, $selected = 0, $nullOptionLabel = NULL, $countyId = NULL, $cityName = '') {

		if ($countyId && self::getCityList($countyId)) {
			return self::getCitySelect($name, $selected, $countyId, $nullOptionLabel = NULL);
		}
		else {
			return self::getCityTextInput($name, $cityName);
		}

	}

	static function getCityTextInput($name, $cityName) {
		$input = '<input class="form-control" type="text" name="'.$name.'" id="'.$name.'" placeholder="'.KText::_('City').'" value="'.hsc($cityName).'" />';
		return $input;
	}

	static function getCitySelect($name, $selected, $countyId, $nullOptionLabel = NULL, $selectClasses = NULL, $attributes = array()) {

		$selectClass = 'chosen-dropdown'.($selectClasses ? ' '.$selectClasses : '');

		// See createStateSelect - the cascade rebuild (customerform.js resetOptions) reads its
		// "please choose" label from here once a county is chosen.
		if ($nullOptionLabel) {
			$attributes['data-placeholder'] = $nullOptionLabel;
		}

		if (!$countyId) {
			$options = array(KText::_('Select county first'));
			$selectBox = KenedoHtml::getSelectField($name, $options, $selected, NULL, false, $selectClass, NULL, $attributes);
			return $selectBox;
		}

		$options = array();
		if ($nullOptionLabel) {
			$options[0] = $nullOptionLabel;
		}

		$cities = self::getCityList($countyId);

		foreach ($cities as &$city) {
			$options[$city['id']] = $city['city_name'];
		}

		$selectBox = KenedoHtml::getSelectField($name, $options, $selected, NULL, false, $selectClass, NULL, $attributes);

		return $selectBox;

	}

	static function getStateSelectOptions($countryId = 0) {

		$options = array();

		if ($countryId) {
			$states = self::getStateList($countryId);

			if ($states) {
				$options[0] = KText::_('Select a state');

				foreach ($states as &$state) {
					$options[$state->id] = $state->name;
				}
			}
			else {
				$options[0] = KText::_('No state data');
			}

		}
		else {
			$options[0] = KText::_('Select a country first');
		}

		return $options;

	}

	static function getCountySelectOptions($stateId = 0) {

		$options = array();

		if ($stateId) {
			$counties = self::getCountyList($stateId);

			if ($counties) {
				$options[0] = KText::_('Select county');

				foreach ($counties as &$county) {
					$options[$county->id] = $county->county_name;
				}
			}
			else {
				$options[0] = KText::_('No county data');
			}

		}
		else {
			$options[0] = KText::_('Select a state first');
		}

		return $options;

	}

	/**
	 * The states or provinces a Commerce address can name, per country: the published states that carry an
	 * ISO 3166-2 code - the code is what a Commerce address stores (`subdivision_code`, e.g. `US-CA`). A
	 * country without such states has no entry, and its address form asks for no state.
	 *
	 * @return array[] country_2_code => list of [iso_code, name], in the store's order
	 */
	static function getSubdivisionLists() {

		$db = KenedoPlatform::getDb();
		$db->setQuery("
			SELECT c.`country_2_code`, s.`iso_code`, s.`name`
			FROM `#__configbox_states` AS s
			INNER JOIN `#__configbox_countries` AS c ON c.`id` = s.`country_id`
			WHERE s.`published` = '1' AND s.`iso_code` <> ''
			ORDER BY c.`country_2_code`, s.`ordering`, s.`name`");

		$lists = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$lists[$row->country_2_code][] = array($row->iso_code, $row->name);
		}

		return $lists;
	}

	static function getStateList($countryId) {

		$db = KenedoPlatform::getDb();
		$query = "SELECT * FROM `#__configbox_states` WHERE `country_id` = ".intval($countryId)." AND `published` = '1'";
		$db->setQuery($query);
		return $db->loadObjectList();

	}

	/**
	 * @param int $stateId
	 * @return null|object
	 */
	static function &getState($stateId) {

		if (!$stateId) {
			$var = NULL;
			return $var;
		}

		if (!isset(self::$cache['states'][$stateId])) {
			$query = "SELECT * FROM `#__configbox_states` WHERE `id` = ".intval($stateId);
			$db = KenedoPlatform::getDb();
			$db->setQuery($query);
			self::$cache['states'][$stateId] = $db->loadObject();
		}

		return self::$cache['states'][$stateId];

	}

	static function getOrderState($stateId, $orderId) {

		if (!$stateId || !$orderId) {
			return NULL;
		}

		$db = KenedoPlatform::getDb();
		$query = "SELECT * FROM `#__cbcheckout_order_states` WHERE `order_id` = ".intval($orderId)." AND `id` = ".intval($stateId);
		$db->setQuery($query);
		$state = $db->loadObject();
		if (!$state) {
			return NULL;
		}
		else {
			return $state;
		}
	}

}
