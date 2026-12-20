<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Class ConfigboxTimeZoneHelper
 *
 * Which time zone a person sees times in. Everything ConfigBox stores is UTC (PHP writes through
 * KenedoTimeHelper::nowUtc() / getFormattedOnly(), MySQL's session runs at +00:00 - see
 * KenedoDatabase::createDatabaseLink()); this class only decides the zone a stored time is SHOWN in.
 *
 * A customer (any ConfigBox user record - a signed-in customer, or a guest who already gave an address):
 *   1. the zone they chose themselves (`configbox_users`.`timezone`, on the customer forms)
 *   2. the zone of where they are: their billing state's zone, else the built-in table for states of
 *      countries with several zones, else their country's zone (both editable under Countries and
 *      States), else the country's only zone when it has one
 *   3. the browser's zone (the `cbx_tz` cookie, set by configbox/timezone.js, kept in the session)
 *   4. the store's default zone (Settings, Time zones; empty = the platform site's zone)
 * Back-office staff: their own zone in the platform's user account, else 3, else 4.
 * Somebody else - the recipient of an e-mail, the customer a PDF is for: getCustomerZoneName() /
 * getZoneForEmail() WITHOUT the browser (it is the actor's browser, not theirs).
 *
 * Registered with KenedoTimeHelper as the resolver of the request's output zone (helpers/init.php), so
 * every KenedoTimeHelper::getFormatted() shows the reader's zone without each caller asking.
 *
 * Technical doc: docs/technical/com_configbox_time_zones.md
 */
class ConfigboxTimeZoneHelper {

	/** The cookie configbox/timezone.js writes the browser's zone into. */
	const COOKIE_NAME = 'cbx_tz';

	/** Where the browser's zone is remembered, so a request without the cookie still knows it. */
	const SESSION_KEY = 'browser_timezone';

	/** @var string[] Zone per ConfigBox user id, for this request */
	protected static $customerZones = array();

	/**
	 * The resolver KenedoTimeHelper asks for the zone of the request's reader.
	 * @return string
	 */
	public static function getReaderZoneName() {

		if (KenedoPlatform::p()->isAdminArea()) {
			return self::getStaffZoneName();
		}

		$cbUserId = (int) KSession::get('user_id', 0, 'com_configbox');

		if ($cbUserId) {
			return self::getCustomerZoneName($cbUserId, true);
		}

		// A back-office user browsing the storefront without a customer record of their own
		$platformUserId = (int) KenedoPlatform::p()->getUserId();
		if ($platformUserId) {
			$own = KenedoPlatform::p()->getUserOwnTimezoneName($platformUserId);
			if (self::isValid($own)) {
				return $own;
			}
		}

		$browser = self::getBrowserZoneName();
		return ($browser !== '') ? $browser : self::getStoreZoneName();
	}

	/**
	 * Back-office staff: the zone in their platform account, else the browser's, else the store's.
	 * @param int|null $platformUserId NULL for the current user
	 * @return string
	 */
	public static function getStaffZoneName($platformUserId = null) {

		$own = KenedoPlatform::p()->getUserOwnTimezoneName($platformUserId);
		if (self::isValid($own)) {
			return $own;
		}

		if ($platformUserId === null) {
			$browser = self::getBrowserZoneName();
			if ($browser !== '') {
				return $browser;
			}
		}

		return self::getStoreZoneName();
	}

	/**
	 * A customer's zone: their own choice, else where they are (billing state/country), else - only when
	 * they are the one making the request - the browser's, else the store's.
	 *
	 * @param int $cbUserId ConfigBox user id
	 * @param bool $withBrowser TRUE only for the reader of the request (an e-mail's recipient is not)
	 * @return string
	 */
	public static function getCustomerZoneName($cbUserId, $withBrowser = false) {

		$cacheKey = (int) $cbUserId.'-'.($withBrowser ? 1 : 0);
		if (isset(self::$customerZones[$cacheKey])) {
			return self::$customerZones[$cacheKey];
		}

		$zone = '';

		if ($cbUserId) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `timezone`, `billing_country_id`, `billing_state_id` FROM `#__configbox_users` WHERE `id` = :id", array('id' => (int) $cbUserId));
			$row = $db->loadObject();

			if ($row) {
				if (self::isValid((string) $row->timezone)) {
					$zone = (string) $row->timezone;
				}
				else {
					$zone = self::getZoneForPlace((int) $row->billing_country_id, (int) $row->billing_state_id);
				}
			}
		}

		if ($zone === '' && $withBrowser) {
			$zone = self::getBrowserZoneName();
		}

		if ($zone === '') {
			$zone = self::getStoreZoneName();
		}

		self::$customerZones[$cacheKey] = $zone;
		return $zone;
	}

	/**
	 * The zone of an e-mail's recipient: the customer with that address, else the store's (a shop manager's
	 * address, an invitee without an account yet).
	 * @param string $email
	 * @return string
	 */
	public static function getZoneForEmail($email) {
		$cbUserId = ($email !== '') ? (int) ConfigboxUserHelper::getUserIdByEmail($email) : 0;
		return $cbUserId ? self::getCustomerZoneName($cbUserId) : self::getStoreZoneName();
	}

	/**
	 * Forget what was resolved in this request - after the customer changed their zone or address.
	 */
	public static function resetCache() {
		self::$customerZones = array();
		KenedoTimeHelper::setOutputTimeZoneResolver(array('ConfigboxTimeZoneHelper', 'getReaderZoneName'));
	}

	/**
	 * The store's default zone: Settings, Time zones - or, when that is empty, the website's zone
 * (KenedoPlatform::getSiteTimezoneName(), the one way to it).
	 * @return string
	 */
	public static function getStoreZoneName() {

		$setting = (string) CbSettings::getInstance()->get('timezone_default');
		if (self::isValid($setting)) {
			return $setting;
		}

		// The platform layer's answer - may also be a fixed-offset Etc/GMT±N (WordPress set to a bare "UTC+2")
		$site = (string) KenedoPlatform::p()->getSiteTimezoneName();
		return KenedoTimeHelper::isValidTimeZoneName($site) ? $site : 'UTC';
	}

	/**
	 * The zone of a place: the state's own zone, else the built-in one for the state, else the country's own
	 * zone, else the country's only zone (a country with one zone maps itself). '' when nothing decides it -
	 * a country with several zones and no (known) state.
	 *
	 * @param int $countryId
	 * @param int $stateId
	 * @return string
	 */
	public static function getZoneForPlace($countryId, $stateId = 0) {

		if (!$countryId) {
			return '';
		}

		$db = KenedoPlatform::getDb();

		$countryCode = '';
		$countryZone = '';
		$db->setPreparedQuery("SELECT `country_2_code`, `timezone` FROM `#__configbox_countries` WHERE `id` = :id", array('id' => (int) $countryId));
		$country = $db->loadObject();
		if ($country) {
			$countryCode = strtoupper((string) $country->country_2_code);
			$countryZone = (string) $country->timezone;
		}

		if ($stateId) {
			$db->setPreparedQuery("SELECT `iso_code`, `name`, `timezone` FROM `#__configbox_states` WHERE `id` = :id AND `country_id` = :country", array('id' => (int) $stateId, 'country' => (int) $countryId));
			$state = $db->loadObject();
			if ($state) {
				if (self::isValid((string) $state->timezone)) {
					return (string) $state->timezone;
				}
				$builtIn = self::getBuiltInZoneForState($countryCode, (string) $state->iso_code, (string) $state->name);
				if ($builtIn !== '') {
					return $builtIn;
				}
			}
		}

		if (self::isValid($countryZone)) {
			return $countryZone;
		}

		return self::getSingleZoneOfCountry($countryCode);
	}

	/**
	 * @param string $countryCode ISO 3166-1 alpha-2
	 * @return string The country's zone if it has exactly one, else ''
	 */
	public static function getSingleZoneOfCountry($countryCode) {
		if (strlen($countryCode) !== 2) {
			return '';
		}
		try {
			$zones = DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, strtoupper($countryCode));
		}
		catch (Throwable $e) {
			return '';
		}
		return (is_array($zones) && count($zones) === 1) ? (string) $zones[0] : '';
	}

	/**
	 * The browser's zone - from the cookie configbox/timezone.js sets, remembered in the session.
	 * @return string '' when the browser has not told us yet
	 */
	public static function getBrowserZoneName() {

		$cookie = isset($_COOKIE[self::COOKIE_NAME]) ? (string) $_COOKIE[self::COOKIE_NAME] : '';
		if ($cookie !== '' && self::isValid($cookie)) {
			if (KSession::get(self::SESSION_KEY, '', 'com_configbox') !== $cookie) {
				KSession::set(self::SESSION_KEY, $cookie, 'com_configbox');
			}
			return $cookie;
		}

		$remembered = (string) KSession::get(self::SESSION_KEY, '', 'com_configbox');
		return self::isValid($remembered) ? $remembered : '';
	}

	/**
	 * The zone a form preselects for the current visitor: what the resolution says for them.
	 * @param string $current The value the record already has
	 * @return string
	 */
	public static function getPreselectedZoneName($current = '') {
		if (self::isValid($current)) {
			return $current;
		}
		return KenedoTimeHelper::getOutputTimeZoneName();
	}

	/**
	 * The "Time zone" select for editing an account that exists - in the back office, or the customer's own
	 * profile. An account without a zone of its own keeps "Automatic" until somebody picks one: preselecting
	 * the zone it resolves to (or the browser's, which in the back office is the member of staff's) would
	 * write that zone on every save, a choice nobody made.
	 *
	 * @param string $current The record's own zone ('' or NULL: automatic)
	 * @param string $name
	 * @param string $id
	 * @param string $cssClasses
	 * @param string[] $attributes More HTML attributes of the select (aria-*)
	 * @return string HTML
	 */
	public static function getRecordSelectHtml($current, $name = 'timezone', $id = 'timezone', $cssClasses = 'form-select', $attributes = array()) {
		$selected = self::isValid((string) $current) ? (string) $current : '';
		$emptyLabel = KText::_('TIMEZONE_CUSTOMER_AUTOMATIC', 'Automatic - by address, browser or store default');
		return self::getSelectHtml($name, $id, $selected, $cssClasses, true, false, $emptyLabel, $attributes);
	}

	/**
	 * The "Time zone" select of an account form (registration, application, invitation, profile), preselected
	 * with what the resolution says for the current visitor - so nobody has to touch it.
	 *
	 * @param string $current The zone the record has already ('' for a new account)
	 * @param string $name
	 * @param string $id
	 * @param string $cssClasses
	 * @param string[] $attributes More HTML attributes of the select (aria-*)
	 * @return string HTML
	 */
	public static function getAccountSelectHtml($current, $name = 'timezone', $id = 'timezone', $cssClasses = 'form-select', $attributes = array()) {
		$selected = self::getPreselectedZoneName($current);
		$isGuess = !self::isValid($current) && self::getBrowserZoneName() === '' && $selected === self::getStoreZoneName();
		return self::getSelectHtml($name, $id, $selected, $cssClasses, false, $isGuess, null, $attributes);
	}

	/**
	 * @param string $name
	 * @return bool A zone name PHP knows - an IANA name or UTC. Offsets ("+02:00") are refused: they have
	 *              no summer time, so a stored offset would be wrong half of the year.
	 */
	public static function isValid($name) {
		if (!is_string($name) || $name === '') {
			return false;
		}
		static $known = null;
		if ($known === null) {
			$known = array_flip(DateTimeZone::listIdentifiers());
		}
		return isset($known[$name]);
	}

	/**
	 * The posted zone of a form field, '' when missing or not a zone.
	 * @param string $fieldName
	 * @return string
	 */
	public static function getZoneFromRequest($fieldName = 'timezone') {
		$value = trim((string) KRequest::getString($fieldName, ''));
		return self::isValid($value) ? $value : '';
	}

	/**
	 * Stores a customer's own zone. '' clears it (back to "decided by where you are").
	 * @param int $cbUserId
	 * @param string $zone
	 */
	public static function setCustomerZone($cbUserId, $zone) {
		if (!$cbUserId) {
			return;
		}
		$zone = self::isValid($zone) ? $zone : null;
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__configbox_users` SET `timezone` = :zone WHERE `id` = :id", array('zone' => $zone, 'id' => (int) $cbUserId));
		$db->query();
		self::resetCache();
	}

	/**
	 * The zone posted with an account form ("timezone"), stored on the customer's record - for the forms that
	 * do not go through the customer model (partner application, company account request, invitation,
	 * registration). Does nothing when the form had no valid zone.
	 * @param int $cbUserId
	 * @param string $fieldName
	 */
	public static function storeFromRequest($cbUserId, $fieldName = 'timezone') {
		$zone = self::getZoneFromRequest($fieldName);
		if ($zone !== '' && $cbUserId) {
			self::setCustomerZone($cbUserId, $zone);
		}
	}

	/**
	 * Every zone, grouped by region, for a select: region label => [zone name => "City (UTC+01:00)"].
	 * @return array[]
	 */
	public static function getZoneOptions() {

		static $options = null;
		if ($options !== null) {
			return $options;
		}

		$regions = self::getRegionLabels();
		$now = new DateTime('now', new DateTimeZone('UTC'));
		$options = array();

		// The city as the reader's language writes it ("Wien", not "Vienna"): ICU's exemplar city (pattern
		// VVV). English keeps the zone's own name, which is English already.
		$locale = str_replace('-', '_', (string) KText::getLanguageTag());
		$localCities = class_exists('IntlDateFormatter') && stripos($locale, 'en') !== 0;

		foreach (DateTimeZone::listIdentifiers() as $name) {

			$parts = explode('/', $name, 2);
			$region = $parts[0];
			$place = isset($parts[1]) ? str_replace(array('_', '/'), array(' ', ' / '), $parts[1]) : $name;
			if ($localCities && isset($parts[1])) {
				$city = self::getLocalCity($name, $locale);
				if ($city !== '') {
					$place = $city;
				}
			}
			$groupLabel = isset($regions[$region]) ? $regions[$region] : $region;

			$offset = (new DateTimeZone($name))->getOffset($now);
			$label = $place.' (UTC'.(($offset < 0) ? '-' : '+').sprintf('%02d:%02d', intdiv(abs($offset), 3600), intdiv(abs($offset) % 3600, 60)).')';

			$options[$groupLabel][$name] = $label;
		}

		return $options;
	}

	/**
	 * A zone's city in a language, '' where ICU has none of its own (it answers "Unknown City" in that
	 * language, or the zone id) - the caller keeps the zone's own name then.
	 *
	 * @param string $zone   IANA zone name
	 * @param string $locale e.g. de_DE
	 * @return string
	 */
	protected static function getLocalCity($zone, $locale) {
		static $unknown = array();
		try {
			if (!isset($unknown[$locale])) {
				$probe = new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, 'Etc/Unknown', null, 'VVV');
				$unknown[$locale] = (string) $probe->format(0);
			}
			$formatter = new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, $zone, null, 'VVV');
			$city = (string) $formatter->format(0);
		}
		catch (Throwable $e) {
			return '';
		}
		if ($city === '' || $city === $unknown[$locale] || strpos($city, '/') !== false) {
			return '';
		}
		return $city;
	}

	/**
	 * @return string[] IANA region => label
	 */
	protected static function getRegionLabels() {
		return array(
			'Africa'     => KText::_('TIMEZONE_REGION_AFRICA', 'Africa'),
			'America'    => KText::_('TIMEZONE_REGION_AMERICA', 'Americas'),
			'Antarctica' => KText::_('TIMEZONE_REGION_ANTARCTICA', 'Antarctica'),
			'Arctic'     => KText::_('TIMEZONE_REGION_ARCTIC', 'Arctic'),
			'Asia'       => KText::_('TIMEZONE_REGION_ASIA', 'Asia'),
			'Atlantic'   => KText::_('TIMEZONE_REGION_ATLANTIC', 'Atlantic'),
			'Australia'  => KText::_('TIMEZONE_REGION_AUSTRALIA', 'Australia'),
			'Europe'     => KText::_('TIMEZONE_REGION_EUROPE', 'Europe'),
			'Indian'     => KText::_('TIMEZONE_REGION_INDIAN', 'Indian Ocean'),
			'Pacific'    => KText::_('TIMEZONE_REGION_PACIFIC', 'Pacific'),
			'UTC'        => KText::_('TIMEZONE_REGION_UTC', 'Universal'),
		);
	}

	/**
	 * Zone choices as a flat list (zone name => "Europe / Vienna (UTC+01:00)") - for KenedoProperty dropdowns,
	 * which take no option groups.
	 * @return string[]
	 */
	public static function getZoneChoices() {
		$choices = array();
		foreach (self::getZoneOptions() as $group => $zones) {
			foreach ($zones as $name => $label) {
				$choices[$name] = ($name === 'UTC') ? $label : $group.' / '.$label;
			}
		}
		return $choices;
	}

	/**
	 * The property definition of a "time zone" field of an admin form (store default, country, state,
	 * customer): a searchable dropdown of every zone, empty allowed.
	 *
	 * @param string $name Column
	 * @param string $label
	 * @param string $tooltip
	 * @param string $emptyLabel What the empty choice means on this form
	 * @param int $positionForm
	 * @param string $apiTitle
	 * @param string $apiDescription
	 * @return array
	 */
	public static function getPropertyDefinition($name, $label, $tooltip, $emptyLabel, $positionForm, $apiTitle, $apiDescription) {
		return array(
			'name' => $name,
			'label' => $label,
			'tooltip' => $tooltip,
			'type' => 'dropdown',
			'dataType' => 'varchar(64)',
			'nullable' => true,
			'choices' => array('' => $emptyLabel) + self::getZoneChoices(),
			'searchable' => true,
			'default' => '',
			'required' => 0,
			'positionForm' => $positionForm,
			'apiTitle' => $apiTitle,
			'apiDescription' => $apiDescription,
		);
	}

	/**
	 * A searchable "Time zone" select (configbox/timezone.js turns it into a Tom Select), grouped by region.
	 *
	 * @param string $name Field name
	 * @param string $id Element id
	 * @param string $selected Zone to preselect
	 * @param string $cssClasses
	 * @param bool $allowEmpty Offer "decided by where you are" as an empty first option
	 * @param bool $isGuess The preselection is only the store's default: configbox/timezone.js puts the browser's zone in
	 * @param string|null $emptyLabel Text of the empty option (default: "Decided by my address")
	 * @param string[] $attributes More HTML attributes of the select (aria-*)
	 * @return string HTML
	 */
	public static function getSelectHtml($name, $id, $selected, $cssClasses = 'form-select', $allowEmpty = false, $isGuess = false, $emptyLabel = null, $attributes = array()) {

		$attributeText = '';
		foreach ($attributes as $key => $value) {
			$attributeText .= ' '.hsc($key).'="'.hsc((string) $value).'"';
		}

		$html = '<select name="'.hsc($name).'" id="'.hsc($id).'" class="'.hsc($cssClasses).' cb-timezone-select" data-always-search="1" data-cb-timezone="1" data-cb-timezone-guess="'.($isGuess ? '1' : '0').'"'.$attributeText.'>';

		if ($allowEmpty) {
			$html .= '<option value="">'.hsc(($emptyLabel !== null) ? $emptyLabel : KText::_('TIMEZONE_FROM_ADDRESS', 'Decided by my address')).'</option>';
		}

		foreach (self::getZoneOptions() as $group => $zones) {
			$html .= '<optgroup label="'.hsc($group).'">';
			foreach ($zones as $zone => $label) {
				$html .= '<option value="'.hsc($zone).'"'.(($zone === $selected) ? ' selected="selected"' : '').'>'.hsc($label).'</option>';
			}
			$html .= '</optgroup>';
		}

		$html .= '</select>';

		return $html;
	}

	/**
	 * The built-in zone of a state of a country that spans several zones. Matched by ISO 3166-2 code where
	 * the store's state list has one, else by name. '' when the table does not know the state.
	 *
	 * @param string $countryCode ISO 3166-1 alpha-2
	 * @param string $isoCode The state's ISO 3166-2 code (US-NY), may be empty
	 * @param string $name The state's name
	 * @return string
	 */
	public static function getBuiltInZoneForState($countryCode, $isoCode, $name) {

		$table = self::getBuiltInStateZones();
		$countryCode = strtoupper($countryCode);

		if (!isset($table[$countryCode])) {
			return '';
		}

		$isoCode = strtoupper(trim($isoCode));
		if ($isoCode !== '' && isset($table[$countryCode][$isoCode])) {
			return $table[$countryCode][$isoCode];
		}

		$key = self::normaliseStateName($name);
		if ($key !== '' && isset($table[$countryCode][$key])) {
			return $table[$countryCode][$key];
		}

		return isset($table[$countryCode]['*']) ? $table[$countryCode]['*'] : '';
	}

	/**
	 * @param string $name
	 * @return string Lower case, ASCII letters only - "Moscow City" and "moscow-city" match
	 */
	public static function normaliseStateName($name) {
		$name = strtolower(trim((string) $name));
		if (function_exists('iconv')) {
			$ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', $name);
			if ($ascii !== false) {
				$name = $ascii;
			}
		}
		return preg_replace('/[^a-z]/', '', $name);
	}

	/**
	 * Zones of the states of countries with several zones. Keys: ISO 3166-2 codes (as the US and Canadian
	 * state lists carry them) and normalised names (the other lists have no codes). '*' is the zone for a
	 * state the table does not name - only where most of the country shares one zone.
	 *
	 * Where a state itself spans zones (Florida's panhandle, Texas' far west, ...) it gets the zone where
	 * most of its people live. Stores fix their own cases in the state's form.
	 *
	 * @return array[] country code => [state key => zone]
	 */
	public static function getBuiltInStateZones() {

		$us = array(
			'America/New_York' => array('CT', 'DC', 'DE', 'FL', 'GA', 'IN', 'KY', 'MA', 'MD', 'ME', 'MI', 'NC', 'NH', 'NJ', 'NY', 'OH', 'PA', 'RI', 'SC', 'VA', 'VT', 'WV'),
			'America/Chicago' => array('AL', 'AR', 'IA', 'IL', 'KS', 'LA', 'MN', 'MO', 'MS', 'ND', 'NE', 'OK', 'SD', 'TN', 'TX', 'WI'),
			'America/Denver' => array('CO', 'ID', 'MT', 'NM', 'UT', 'WY'),
			'America/Phoenix' => array('AZ'),
			'America/Los_Angeles' => array('CA', 'NV', 'OR', 'WA'),
			'America/Anchorage' => array('AK'),
			'Pacific/Honolulu' => array('HI'),
			'America/Puerto_Rico' => array('PR', 'VI'),
			'Pacific/Guam' => array('GU', 'MP'),
			'Pacific/Pago_Pago' => array('AS'),
		);
		$usNames = array(
			'connecticut' => 'CT', 'districtofcolumbia' => 'DC', 'delaware' => 'DE', 'florida' => 'FL', 'georgia' => 'GA',
			'indiana' => 'IN', 'kentucky' => 'KY', 'massachusetts' => 'MA', 'maryland' => 'MD', 'maine' => 'ME',
			'michigan' => 'MI', 'northcarolina' => 'NC', 'newhampshire' => 'NH', 'newjersey' => 'NJ', 'newyork' => 'NY',
			'ohio' => 'OH', 'pennsylvania' => 'PA', 'rhodeisland' => 'RI', 'southcarolina' => 'SC', 'virginia' => 'VA',
			'vermont' => 'VT', 'westvirginia' => 'WV', 'alabama' => 'AL', 'arkansas' => 'AR', 'iowa' => 'IA',
			'illinois' => 'IL', 'kansas' => 'KS', 'louisiana' => 'LA', 'minnesota' => 'MN', 'missouri' => 'MO',
			'mississippi' => 'MS', 'northdakota' => 'ND', 'nebraska' => 'NE', 'oklahoma' => 'OK', 'southdakota' => 'SD',
			'tennessee' => 'TN', 'texas' => 'TX', 'wisconsin' => 'WI', 'colorado' => 'CO', 'idaho' => 'ID',
			'montana' => 'MT', 'newmexico' => 'NM', 'utah' => 'UT', 'wyoming' => 'WY', 'arizona' => 'AZ',
			'california' => 'CA', 'nevada' => 'NV', 'oregon' => 'OR', 'washington' => 'WA', 'alaska' => 'AK',
			'hawaii' => 'HI', 'puertorico' => 'PR',
		);

		$ca = array(
			'America/St_Johns' => array('NL'),
			'America/Halifax' => array('NB', 'NS', 'PE'),
			'America/Toronto' => array('ON', 'QC'),
			'America/Winnipeg' => array('MB'),
			'America/Regina' => array('SK'),
			'America/Edmonton' => array('AB', 'NT'),
			'America/Vancouver' => array('BC'),
			'America/Whitehorse' => array('YT'),
			'America/Iqaluit' => array('NU'),
		);
		$caNames = array(
			'newfoundlandandlabrador' => 'NL', 'newfoundland' => 'NL', 'newbrunswick' => 'NB', 'novascotia' => 'NS',
			'princeedwardisland' => 'PE', 'ontario' => 'ON', 'quebec' => 'QC', 'manitoba' => 'MB', 'saskatchewan' => 'SK',
			'alberta' => 'AB', 'northwestterritories' => 'NT', 'britishcolumbia' => 'BC', 'yukon' => 'YT',
			'yukonterritory' => 'YT', 'nunavut' => 'NU',
		);

		$table = array();
		foreach (array('US' => array($us, $usNames), 'CA' => array($ca, $caNames)) as $country => $sets) {
			$byCode = array();
			foreach ($sets[0] as $zone => $codes) {
				foreach ($codes as $code) {
					$byCode[$code] = $zone;
					$table[$country][$country.'-'.$code] = $zone;
				}
			}
			foreach ($sets[1] as $nameKey => $code) {
				$table[$country][$nameKey] = $byCode[$code];
			}
		}

		$table['AU'] = array(
			'AU-NSW' => 'Australia/Sydney', 'AU-VIC' => 'Australia/Melbourne', 'AU-ACT' => 'Australia/Sydney',
			'AU-TAS' => 'Australia/Hobart', 'AU-QLD' => 'Australia/Brisbane', 'AU-SA' => 'Australia/Adelaide',
			'AU-NT' => 'Australia/Darwin', 'AU-WA' => 'Australia/Perth',
			'newsouthwales' => 'Australia/Sydney', 'victoria' => 'Australia/Melbourne', 'australiancapitalterritory' => 'Australia/Sydney',
			'tasmania' => 'Australia/Hobart', 'queensland' => 'Australia/Brisbane', 'southaustralia' => 'Australia/Adelaide',
			'northernterritory' => 'Australia/Darwin', 'westernaustralia' => 'Australia/Perth',
		);

		$table['BR'] = array(
			'acre' => 'America/Rio_Branco', 'amazonas' => 'America/Manaus', 'rondonia' => 'America/Porto_Velho',
			'roraima' => 'America/Boa_Vista', 'matogrosso' => 'America/Cuiaba', 'matogrossodosul' => 'America/Campo_Grande',
			'para' => 'America/Belem', 'amapa' => 'America/Belem', 'tocantins' => 'America/Araguaina',
			'maranhao' => 'America/Fortaleza', 'piaui' => 'America/Fortaleza', 'ceara' => 'America/Fortaleza',
			'riograndedonorte' => 'America/Fortaleza', 'paraiba' => 'America/Fortaleza', 'pernambuco' => 'America/Recife',
			'alagoas' => 'America/Maceio', 'sergipe' => 'America/Maceio', 'bahia' => 'America/Bahia',
			'*' => 'America/Sao_Paulo',
		);

		$table['MX'] = array(
			'bajacalifornia' => 'America/Tijuana', 'bajacaliforniasur' => 'America/Mazatlan', 'sinaloa' => 'America/Mazatlan',
			'nayarit' => 'America/Mazatlan', 'sonora' => 'America/Hermosillo', 'chihuahua' => 'America/Chihuahua',
			'quintanaroo' => 'America/Cancun',
			'*' => 'America/Mexico_City',
		);

		$table['RU'] = array(
			'kaliningrad' => 'Europe/Kaliningrad',
			'samara' => 'Europe/Samara', 'udmurt' => 'Europe/Samara', 'astrakhan' => 'Europe/Astrakhan',
			'saratov' => 'Europe/Saratov', 'ulyanovsk' => 'Europe/Ulyanovsk',
			'bashkortostan' => 'Asia/Yekaterinburg', 'chelyabinsk' => 'Asia/Yekaterinburg', 'kurgan' => 'Asia/Yekaterinburg',
			'orenburg' => 'Asia/Yekaterinburg', 'perm' => 'Asia/Yekaterinburg', 'permskiykray' => 'Asia/Yekaterinburg',
			'komipermyak' => 'Asia/Yekaterinburg', 'sverdlovsk' => 'Asia/Yekaterinburg', 'tyumen' => 'Asia/Yekaterinburg',
			'khantymansiy' => 'Asia/Yekaterinburg', 'yamalnenets' => 'Asia/Yekaterinburg',
			'omsk' => 'Asia/Omsk',
			'novosibirsk' => 'Asia/Novosibirsk', 'tomsk' => 'Asia/Tomsk', 'altaiskykrai' => 'Asia/Barnaul', 'gornoaltay' => 'Asia/Barnaul',
			'kemerovo' => 'Asia/Novokuznetsk', 'krasnoyarsk' => 'Asia/Krasnoyarsk', 'krasnoyarskiykray' => 'Asia/Krasnoyarsk',
			'khakass' => 'Asia/Krasnoyarsk', 'tuva' => 'Asia/Krasnoyarsk', 'evenk' => 'Asia/Krasnoyarsk', 'taymyr' => 'Asia/Krasnoyarsk',
			'irkutsk' => 'Asia/Irkutsk', 'buryat' => 'Asia/Irkutsk', 'ustordaburyat' => 'Asia/Irkutsk',
			'chita' => 'Asia/Chita', 'zabaykalskiykray' => 'Asia/Chita', 'aginskyburyatskyao' => 'Asia/Chita',
			'amur' => 'Asia/Yakutsk', 'sakha' => 'Asia/Yakutsk',
			'khabarovsk' => 'Asia/Vladivostok', 'primorye' => 'Asia/Vladivostok', 'yevrey' => 'Asia/Vladivostok',
			'sakhalin' => 'Asia/Sakhalin', 'magadan' => 'Asia/Magadan',
			'kamchatka' => 'Asia/Kamchatka', 'kamchatskiykray' => 'Asia/Kamchatka', 'koryak' => 'Asia/Kamchatka', 'chukot' => 'Asia/Anadyr',
			'*' => 'Europe/Moscow',
		);

		return $table;
	}

}
