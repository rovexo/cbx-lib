<?php

class ConfigboxLocationHelper {

	protected static $isoCodeFipsMap;

	static public function getCoordsByIp($ipAddress = NULL) {

		if ($ipAddress === NULL) {
			$ipAddress = self::getClientIpV4Address();
		}

		$location = self::getLocationByIp($ipAddress);

		if (!$location) {
			return false;
		}
		else {
			return $location->coords;
		}

	}

	static public function getCountryCodeByIp($ipAddress = NULL) {

		if ($ipAddress === NULL) {
			$ipAddress = self::getClientIpV4Address();
		}

		$location = self::getLocationByIp($ipAddress);

		if (!$location) {
			return false;
		}
		else {
			return $location->countryCode;
		}

	}

	static public function getCityByIp($ipAddress = NULL) {

		if ($ipAddress === NULL) {
			$ipAddress = self::getClientIpV4Address();
		}

		$location = self::getLocationByIp($ipAddress);

		if (!$location) {
			return false;
		}
		else {
			return $location->city;
		}

	}

	static public function getZipCodeByIp($ipAddress = NULL) {

		if ($ipAddress === NULL) {
			$ipAddress = self::getClientIpV4Address();
		}

		$location = self::getLocationByIp($ipAddress);

		if (!$location) {
			return false;
		}
		else {
			return $location->zipcode;
		}

	}

	/**
	 * @param string $ipAddress optional - figures it out if empty
	 * @return ConfigboxLocation|bool Location object or false on failure
	 */
	static public function getLocationByIp($ipAddress = NULL) {

		if ($ipAddress === NULL) {
			$ipAddress = self::getClientIpV4Address();
		}

		if (function_exists('overrideGetLocationByIp')) {
			$location = overrideGetLocationByIp($ipAddress);

			// NULL as response means that the regular location service should be used
			if ($location === NULL) {
				$location = ConfigboxGeolocation::locate($ipAddress);
			}
			elseif($location === false) {
				return false;
			}
			else {
				$structureOk = self::checkLocationObjectStructure($location);
				if ($structureOk == false) {
					return false;
				}
			}
		}
		else {
			$location = ConfigboxGeolocation::locate($ipAddress);
		}

		if (!$location) {
			return false;
		}
		else {
			return $location;
		}

	}

	static protected function checkLocationObjectStructure($locationObject) {

		$fields = array('countryCode','stateFips','city','zipcode','coords','metrocode','areacode');

		$missingFields = array();

		foreach ($fields as $field) {
			if (!isset($locationObject->$field)) {
				$missingFields[] = $field;
			}
		}

		if (!isset($locationObject->coords->lat)) {
			$missingFields[] = 'coords->lat';
		}
		if (!isset($locationObject->coords->lon)) {
			$missingFields[] = 'coords->lon';
		}

		if (count($missingFields)) {
			$message = 'Location object is missing the properties '.implode(',',$missingFields).'. Check your override function overrideGetLocationByIp().';
			KLog::log($message,'warning');
			return false;
		}
		else {
			return true;
		}
	}

	/**
	 * The visitor's IP address (IPv4 or IPv6 - the name is historical), or null outside a web request.
	 *
	 * REMOTE_ADDR - the address the web server got the connection from - and nothing the visitor can type.
	 * Headers like Client-IP, X-Forwarded-For or Forwarded are whatever the caller sent unless a proxy of the
	 * store's own set them; this used to take them first, so anybody could choose the address that was logged,
	 * geolocated, put on the session row and handed to payment providers (mpay24's notification check
	 * compares it). Same rule as ConfigboxRateLimitHelper::getClientAddress().
	 *
	 * Only when REMOTE_ADDR is one of the store's TRUSTED PROXIES (Settings > Data protection > Trusted
	 * proxies: addresses or CIDR ranges, IPv4 and IPv6) is X-Forwarded-For read - from the right, because each
	 * proxy appends the address it got the request from: the first entry that is not a trusted proxy itself is
	 * the visitor. Everything to the left of it was sent by the visitor and is not believed.
	 *
	 * @return string|null
	 */
	static public function getClientIpV4Address() {
		return self::getClientAddress();
	}

	/**
	 * @see getClientIpV4Address()
	 * @param array|null $server $_SERVER, or another array of the same shape (tests)
	 * @param string[]|null $trustedProxies null = the setting
	 * @return string|null
	 */
	static public function getClientAddress($server = null, $trustedProxies = null) {

		if ($server === null) {
			$server = $_SERVER;
		}

		$remote = isset($server['REMOTE_ADDR']) ? trim((string) $server['REMOTE_ADDR']) : '';

		if ($remote === '') {
			return null;
		}

		if ($trustedProxies === null) {
			$trustedProxies = self::getTrustedProxies();
		}

		if (!$trustedProxies || !self::isTrustedProxy($remote, $trustedProxies) || empty($server['HTTP_X_FORWARDED_FOR'])) {
			return $remote;
		}

		$hops = array_reverse(array_map('trim', explode(',', (string) $server['HTTP_X_FORWARDED_FOR'])));

		foreach ($hops as $hop) {

			// "1.2.3.4:5678" and "[::1]:5678" - some proxies add the port
			if (preg_match('/^\[([0-9a-fA-F:.]+)\](:[0-9]+)?$/', $hop, $m)) {
				$hop = $m[1];
			}
			elseif (preg_match('/^([0-9.]+):[0-9]+$/', $hop, $m)) {
				$hop = $m[1];
			}

			if (filter_var($hop, FILTER_VALIDATE_IP) === false) {
				// Not an address: whatever is left of it cannot be believed either.
				break;
			}

			if (!self::isTrustedProxy($hop, $trustedProxies)) {
				return $hop;
			}

			$remote = $hop;
		}

		// Every hop was a trusted proxy (or garbage followed): the leftmost one believed.
		return $remote;
	}

	/** @var string[]|null The trusted proxies, read once per request */
	protected static $trustedProxies = null;

	/** @var bool True while the setting is being read (the settings' own query may ask for the address) */
	protected static $readingTrustedProxies = false;

	/**
	 * The setting "Trusted proxies" as a list of addresses and CIDR ranges. Never fails: a request too early to
	 * read settings (or one whose settings query is what is asking) trusts no proxy.
	 *
	 * @return string[]
	 */
	public static function getTrustedProxies() {

		if (self::$trustedProxies !== null) {
			return self::$trustedProxies;
		}

		if (self::$readingTrustedProxies) {
			return array();
		}

		self::$readingTrustedProxies = true;

		try {
			$value = (string) CbSettings::getInstance()->get('trusted_proxies', '');
			self::$trustedProxies = self::parseProxyList($value);
		}
		catch (Throwable $e) {
			self::$trustedProxies = array();
		}

		self::$readingTrustedProxies = false;

		return self::$trustedProxies;
	}

	/**
	 * @param string $value Addresses or CIDR ranges, separated by commas, spaces or line breaks
	 * @return string[] The valid entries
	 */
	public static function parseProxyList($value) {

		$entries = preg_split('/[\s,;]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY);
		$valid = array();

		foreach ($entries as $entry) {
			$parts = explode('/', $entry, 2);
			if (filter_var($parts[0], FILTER_VALIDATE_IP) === false) {
				continue;
			}
			if (isset($parts[1]) && !ctype_digit($parts[1])) {
				continue;
			}
			$valid[] = $entry;
		}

		return $valid;
	}

	/**
	 * Whether the address is one of the proxies (an exact address or inside a CIDR range; IPv4 and IPv6).
	 *
	 * @param string $address
	 * @param string[] $proxies
	 * @return bool
	 */
	public static function isTrustedProxy($address, $proxies) {

		$packed = @inet_pton((string) $address);

		if ($packed === false) {
			return false;
		}

		foreach ($proxies as $proxy) {

			$parts = explode('/', (string) $proxy, 2);
			$net = @inet_pton($parts[0]);

			if ($net === false || strlen($net) !== strlen($packed)) {
				continue;
			}

			$bits = isset($parts[1]) ? (int) $parts[1] : strlen($net) * 8;
			$bits = max(0, min($bits, strlen($net) * 8));

			$bytes = intdiv($bits, 8);
			$rest = $bits % 8;

			if (substr($packed, 0, $bytes) !== substr($net, 0, $bytes)) {
				continue;
			}

			if ($rest === 0) {
				return true;
			}

			$mask = (0xFF << (8 - $rest)) & 0xFF;

			if ((ord($packed[$bytes]) & $mask) === (ord($net[$bytes]) & $mask)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The FIPS code of a US state or Canadian province, which the states are found by.
	 *
	 * @param string $countryCode US or CA
	 * @param string $stateCode CA, not US-CA; '' when the service gave none
	 * @param string $stateName Used without a code: the name of one of the store's states, or its beginning ("Yukon")
	 * @return string|null
	 */
	public static function getStateFips($countryCode, $stateCode, $stateName = '') {

		if ($stateCode !== '') {
			return self::getFipsNumberFromIsoCode($stateCode);
		}

		if ($stateName === '') {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT s.`fips_number` FROM `#__configbox_states` AS s
			INNER JOIN `#__configbox_countries` AS c ON c.`id` = s.`country_id`
			WHERE c.`country_2_code` = :country AND s.`fips_number` != '' AND (s.`name` = :name OR s.`name` LIKE :start)
			ORDER BY s.`name` = :exact DESC LIMIT 1", array('country' => $countryCode, 'name' => $stateName, 'start' => addcslashes($stateName, '%_\\').' %', 'exact' => $stateName));
		$fips = $db->loadResult();

		return $fips ? (string) $fips : null;
	}

	protected static function getFipsNumberFromIsoCode($iso3166_2Code) {

		if (!self::$isoCodeFipsMap) {

			self::$isoCodeFipsMap = array (
				'AB' => '01',
				'BC' => '02',
				'MB' => '03',
				'NB' => '04',
				'NL' => '05',
				'NT' => '13',
				'NS' => '07',
				'NU' => '14',
				'ON' => '08',
				'PE' => '09',
				'QC' => '10',
				'SK' => '11',
				'YT' => '12',
				'AK' => '02',
				'AL' => '01',
				'AZ' => '04',
				'AR' => '05',
				'CA' => '06',
				'CO' => '08',
				'CT' => '09',
				'DE' => '10',
				'DC' => '11',
				'FL' => '12',
				'GA' => '13',
				'HI' => '15',
				'ID' => '16',
				'IL' => '17',
				'IN' => '18',
				'IA' => '19',
				'KS' => '20',
				'KY' => '21',
				'LA' => '22',
				'ME' => '23',
				'MD' => '24',
				'MA' => '25',
				'MI' => '26',
				'MN' => '27',
				'MS' => '28',
				'MO' => '29',
				'MT' => '30',
				'NE' => '31',
				'NV' => '32',
				'NH' => '33',
				'NJ' => '34',
				'NM' => '35',
				'NY' => '36',
				'NC' => '37',
				'ND' => '38',
				'OH' => '39',
				'OK' => '40',
				'OR' => '41',
				'PA' => '42',
				'PR' => '43',
				'RI' => '44',
				'SC' => '45',
				'SD' => '46',
				'TN' => '47',
				'TX' => '48',
				'UT' => '49',
				'VT' => '50',
				'VA' => '51',
				'WA' => '53',
				'WV' => '54',
				'WI' => '55',
				'WY' => '56',
			);
		}
		return (isset(self::$isoCodeFipsMap[$iso3166_2Code])) ? self::$isoCodeFipsMap[$iso3166_2Code] : NULL;

	}

}