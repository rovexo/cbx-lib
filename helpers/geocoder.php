<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxGeocoder — turns an address or a postal code into coordinates, and coordinates back into a
 * country and postal code. What the dealer locator needs (ConfigboxPartnerLocator): where to put a
 * sales partner's pin, and how far a visitor's postal code is from each partner.
 *
 * TWO SERVICES, chosen in the settings (Sales partners > Dealer locator):
 *   google  Google's Geocoding API, with the store's Google Maps key. The key must allow the Geocoding
 *           API and must not be restricted to the site's web address (these requests come from the
 *           server). When Google refuses, the lookup falls back to OpenStreetMap.
 *   osm     OpenStreetMap's Nominatim (nominatim.openstreetmap.org). Free, no key, at most one request
 *           a second (its usage policy) - which the cache below makes plenty for a locator.
 *   none    nothing is sent anywhere: partners need coordinates entered by hand, and a visitor's
 *           postal code is matched against the partners' own postal codes.
 *
 * WHAT IS SENT: only the address or postal code asked about (and, for the reverse lookup, the
 * coordinates). The request comes from the server, so a visitor's IP address never reaches the service.
 *
 * THE CACHE (`#__cbx_geocode_cache`): one row per question, keyed by a hash of service + question. A
 * place that was found is kept for CACHE_DAYS_FOUND days, a miss for CACHE_DAYS_MISSED (so a typo does
 * not cost a request every time it is typed again). A failed request (timeout, refused) is not cached.
 *
 * Fail-soft throughout: every method returns null when it cannot answer, and logs why.
 */
class ConfigboxGeocoder {

	const SERVICE_GOOGLE = 'google';
	const SERVICE_OSM = 'osm';
	const SERVICE_NONE = 'none';

	const CACHE_DAYS_FOUND = 180;
	const CACHE_DAYS_MISSED = 1;

	const URL_OSM = 'https://nominatim.openstreetmap.org';
	const URL_GOOGLE = 'https://maps.googleapis.com/maps/api/geocode/json';

	/** @var array[] What was sent in this request (url, service) - for tests and the CLI's report */
	public static $requests = array();

	/** @var float When this process last asked Nominatim (its policy: one request a second) */
	protected static $lastOsmRequest = 0.0;

	/**
	 * @return string[] service => label, for the setting
	 */
	public static function getServices() {
		return array(
			self::SERVICE_OSM => KText::_('LOCATOR_GEOCODER_OSM', 'OpenStreetMap (free, no key needed)'),
			self::SERVICE_GOOGLE => KText::_('LOCATOR_GEOCODER_GOOGLE', 'Google (uses your Google Maps key)'),
			self::SERVICE_NONE => KText::_('LOCATOR_GEOCODER_NONE', 'None - I enter the coordinates myself'),
		);
	}

	/**
	 * Coordinates for an address. Any part may be empty; the country makes the answer reliable.
	 *
	 * @param array $address street, postal, city, region, country (two-letter code)
	 * @param string|null $service null: the store's setting
	 * @return array|null lat, lng, countryCode, postalCode, place, service
	 */
	public static function geocode(array $address, $service = null) {

		$service = ($service === null) ? ConfigboxPartnerLocator::getGeocoder() : $service;

		$parts = array();
		foreach (array('street', 'postal', 'city', 'region', 'country') as $key) {
			$parts[$key] = trim(preg_replace('/\s+/u', ' ', (string) ($address[$key] ?? '')));
		}
		$parts['country'] = strtoupper($parts['country']);

		// A country alone is a question too (its middle); nothing at all is none.
		if ($parts['street'] === '' && $parts['postal'] === '' && $parts['city'] === '' && strlen($parts['country']) !== 2) {
			return null;
		}

		if ($service === self::SERVICE_NONE) {
			return null;
		}

		$question = 'forward|'.mb_strtolower(implode('|', $parts));

		return self::cached($service, $question, function($service) use ($parts) {
			return ($service === self::SERVICE_GOOGLE) ? self::googleForward($parts) : self::osmForward($parts);
		});
	}

	/**
	 * The country and postal code at a point - what the locator fills in after the browser said where
	 * the visitor is.
	 *
	 * @param float $lat
	 * @param float $lng
	 * @param string|null $service
	 * @return array|null lat, lng, countryCode, postalCode, place, service
	 */
	public static function reverse($lat, $lng, $service = null) {

		$service = ($service === null) ? ConfigboxPartnerLocator::getGeocoder() : $service;

		if ($service === self::SERVICE_NONE || !self::isValidPoint($lat, $lng)) {
			return null;
		}

		// Rounded to about 100 m: close enough for a postal code, and nearby visitors share a cache row.
		$lat = round((float) $lat, 3);
		$lng = round((float) $lng, 3);

		return self::cached($service, 'reverse|'.$lat.'|'.$lng, function($service) use ($lat, $lng) {
			return ($service === self::SERVICE_GOOGLE) ? self::googleReverse($lat, $lng) : self::osmReverse($lat, $lng);
		});
	}

	/**
	 * @param mixed $lat
	 * @param mixed $lng
	 * @return bool
	 */
	public static function isValidPoint($lat, $lng) {
		return is_numeric($lat) && is_numeric($lng)
			&& (float) $lat >= -90 && (float) $lat <= 90 && (float) $lng >= -180 && (float) $lng <= 180
			&& !((float) $lat == 0 && (float) $lng == 0);
	}

	/**
	 * Great-circle distance.
	 *
	 * @return float kilometres
	 */
	public static function distanceKm($lat1, $lng1, $lat2, $lng2) {
		$rad = M_PI / 180;
		$a = sin(($lat2 - $lat1) * $rad / 2) ** 2 + cos($lat1 * $rad) * cos($lat2 * $rad) * sin(($lng2 - $lng1) * $rad / 2) ** 2;
		return 6371.0 * 2 * atan2(sqrt($a), sqrt(1 - $a));
	}

	// ============================================================================================
	// The cache
	// ============================================================================================

	/**
	 * @param string $service
	 * @param string $question
	 * @param callable $ask function($service): array|null|false - false: the request failed (not cached)
	 * @return array|null
	 */
	protected static function cached($service, $question, callable $ask) {

		$hash = sha1($service.'|'.$question);
		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("SELECT * FROM `#__cbx_geocode_cache` WHERE `query_hash` = :hash", array('hash' => $hash));
		$row = $db->loadObject();

		if ($row) {
			$days = $row->found ? self::CACHE_DAYS_FOUND : self::CACHE_DAYS_MISSED;
			if (strtotime($row->created_at.' UTC') > time() - $days * 86400) {
				return $row->found ? self::rowToPlace($row) : null;
			}
		}

		$place = $ask($service);

		// Google said no (key without the Geocoding API, a referrer restriction, over quota): ask OpenStreetMap.
		if ($place === false && $service === self::SERVICE_GOOGLE) {
			return self::cached(self::SERVICE_OSM, $question, function() use ($question, $ask) {
				return $ask(self::SERVICE_OSM);
			});
		}

		if ($place === false) {
			return null;
		}

		$db->setPreparedQuery("REPLACE INTO `#__cbx_geocode_cache` (`query_hash`, `query`, `provider`, `found`, `latitude`, `longitude`, `country_code`, `postal_code`, `place`, `created_at`)
			VALUES (:hash, :query, :provider, :found, :lat, :lng, :country, :postal, :place, UTC_TIMESTAMP())", array(
			'hash' => $hash,
			'query' => mb_substr($question, 0, 500),
			'provider' => $service,
			'found' => $place ? 1 : 0,
			'lat' => $place ? $place['lat'] : null,
			'lng' => $place ? $place['lng'] : null,
			'country' => $place ? ($place['countryCode'] ?: null) : null,
			'postal' => $place ? (mb_substr((string) $place['postalCode'], 0, 32) ?: null) : null,
			'place' => $place ? (mb_substr((string) $place['place'], 0, 255) ?: null) : null,
		));
		$db->query();

		return $place ?: null;
	}

	protected static function rowToPlace($row) {
		return array(
			'lat' => (float) $row->latitude,
			'lng' => (float) $row->longitude,
			'countryCode' => (string) $row->country_code,
			'postalCode' => (string) $row->postal_code,
			'place' => (string) $row->place,
			'service' => (string) $row->provider,
		);
	}

	/**
	 * Old rows out. Called by the CLI's geocoding run.
	 */
	public static function prune() {
		$db = KenedoPlatform::getDb();
		$db->setQuery("DELETE FROM `#__cbx_geocode_cache` WHERE (`found` = 1 AND `created_at` < UTC_TIMESTAMP() - INTERVAL ".(int) self::CACHE_DAYS_FOUND." DAY)
			OR (`found` = 0 AND `created_at` < UTC_TIMESTAMP() - INTERVAL ".(int) self::CACHE_DAYS_MISSED." DAY)");
		$db->query();
	}

	// ============================================================================================
	// OpenStreetMap Nominatim
	// ============================================================================================

	protected static function osmForward(array $parts) {

		$query = array('format' => 'jsonv2', 'limit' => 1, 'addressdetails' => 1);

		if ($parts['country'] !== '') {
			$query['countrycodes'] = strtolower($parts['country']);
		}

		// A country alone: the country itself, not a place of that name.
		if ($parts['street'] === '' && $parts['postal'] === '' && $parts['city'] === '') {
			$query['q'] = $parts['country'];
			$query['featureType'] = 'country';
		}

		// Structured search: a postal code alone is found as one (a free-text "4020" is a house number somewhere).
		if ($parts['street'] !== '') {
			$query['street'] = $parts['street'];
		}
		if ($parts['city'] !== '') {
			$query['city'] = $parts['city'];
		}
		if ($parts['postal'] !== '') {
			$query['postalcode'] = $parts['postal'];
		}

		$answer = self::osmRequest('/search', $query);

		// Not found with the street (a misspelt or new street): the postal code and city still give the place.
		if (is_array($answer) && !$answer && isset($query['street'])) {
			unset($query['street']);
			$answer = self::osmRequest('/search', $query);
		}

		if (!is_array($answer)) {
			return false;
		}

		return $answer ? self::osmPlace($answer[0]) : null;
	}

	protected static function osmReverse($lat, $lng) {

		$answer = self::osmRequest('/reverse', array('format' => 'jsonv2', 'lat' => $lat, 'lon' => $lng, 'zoom' => 16, 'addressdetails' => 1));

		if (!is_array($answer)) {
			return false;
		}

		return isset($answer['lat']) ? self::osmPlace($answer) : null;
	}

	protected static function osmPlace(array $item) {

		$address = isset($item['address']) && is_array($item['address']) ? $item['address'] : array();
		$place = $address['city'] ?? $address['town'] ?? $address['village'] ?? $address['municipality'] ?? '';

		return array(
			'lat' => round((float) $item['lat'], 6),
			'lng' => round((float) $item['lon'], 6),
			'countryCode' => strtoupper((string) ($address['country_code'] ?? '')),
			'postalCode' => (string) ($address['postcode'] ?? ''),
			'place' => (string) $place,
			'service' => self::SERVICE_OSM,
		);
	}

	/**
	 * @return array|false the decoded answer, false when the request failed
	 */
	protected static function osmRequest($path, array $query) {

		// One request a second (the service's usage policy) - within this process; the cache and the
		// rate limit of the locator's own endpoints keep visitors far below it.
		$wait = 1.05 - (microtime(true) - self::$lastOsmRequest);
		if ($wait > 0) {
			usleep((int) ($wait * 1000000));
		}
		self::$lastOsmRequest = microtime(true);

		$language = str_replace('_', '-', (string) KText::getLanguageTag());

		return self::request(self::URL_OSM.$path.'?'.http_build_query($query), self::SERVICE_OSM, array(
			// The policy asks for an identifying User-Agent: the software and the site it runs on.
			'User-Agent: ConfigBox-dealer-locator/1.0 (+'.self::siteAddress().')',
			'Accept-Language: '.$language.', en;q=0.5',
		));
	}

	// ============================================================================================
	// Google
	// ============================================================================================

	protected static function googleForward(array $parts) {

		$components = array();
		if ($parts['country'] !== '') {
			$components[] = 'country:'.$parts['country'];
		}
		if ($parts['postal'] !== '') {
			$components[] = 'postal_code:'.$parts['postal'];
		}

		$query = array('key' => ConfigboxPartnerLocator::getGoogleKey());
		$address = trim(implode(', ', array_filter(array($parts['street'], $parts['city']))));
		if ($address !== '') {
			$query['address'] = $address;
		}
		if ($components) {
			$query['components'] = implode('|', $components);
		}

		return self::googlePlace(self::request(self::URL_GOOGLE.'?'.http_build_query($query), self::SERVICE_GOOGLE));
	}

	protected static function googleReverse($lat, $lng) {
		$query = array('key' => ConfigboxPartnerLocator::getGoogleKey(), 'latlng' => $lat.','.$lng, 'result_type' => 'postal_code|locality');
		return self::googlePlace(self::request(self::URL_GOOGLE.'?'.http_build_query($query), self::SERVICE_GOOGLE));
	}

	/**
	 * @param array|false $answer
	 * @return array|null|false
	 */
	protected static function googlePlace($answer) {

		if (!is_array($answer) || !isset($answer['status'])) {
			return false;
		}

		if ($answer['status'] === 'ZERO_RESULTS') {
			return null;
		}

		if ($answer['status'] !== 'OK' || empty($answer['results'][0]['geometry']['location'])) {
			KLog::log('Google geocoding said '.$answer['status'].(isset($answer['error_message']) ? ': '.$answer['error_message'] : '').' - asking OpenStreetMap instead.', 'warning');
			return false;
		}

		$result = $answer['results'][0];
		$found = array('country' => '', 'postal_code' => '', 'locality' => '');
		foreach ((array) ($result['address_components'] ?? array()) as $component) {
			foreach (array_keys($found) as $type) {
				if (in_array($type, (array) $component['types'], true) && $found[$type] === '') {
					$found[$type] = ($type === 'country') ? (string) $component['short_name'] : (string) $component['long_name'];
				}
			}
		}

		return array(
			'lat' => round((float) $result['geometry']['location']['lat'], 6),
			'lng' => round((float) $result['geometry']['location']['lng'], 6),
			'countryCode' => strtoupper($found['country']),
			'postalCode' => $found['postal_code'],
			'place' => $found['locality'],
			'service' => self::SERVICE_GOOGLE,
		);
	}

	// ============================================================================================
	// Transport
	// ============================================================================================

	/**
	 * @return array|false
	 */
	protected static function request($url, $service, array $headers = array()) {

		// The key stays out of what is kept.
		self::$requests[] = array('service' => $service, 'url' => preg_replace('/([?&]key=)[^&]+/', '$1…', $url));

		if (!function_exists('curl_init')) {
			KLog::log('Geocoding needs the PHP extension curl, which this server does not have.', 'error');
			return false;
		}

		$handle = curl_init($url);
		curl_setopt_array($handle, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 4,
			CURLOPT_TIMEOUT => 8,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_HTTPHEADER => array_merge(array('Accept: application/json'), $headers),
		));

		$raw = curl_exec($handle);
		$status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
		$error = curl_error($handle);

		if ($raw === false || $status !== 200) {
			KLog::log('Geocoding with '.$service.' failed (HTTP '.$status.($error ? ', '.$error : '').').', 'warning');
			return false;
		}

		$decoded = json_decode((string) $raw, true);

		if (!is_array($decoded)) {
			KLog::log('Geocoding with '.$service.' answered something that is not JSON.', 'warning');
			return false;
		}

		return $decoded;
	}

	protected static function siteAddress() {
		$url = preg_replace('#/administrator/?$#', '', rtrim((string) KenedoPlatform::p()->getUrlBase(), '/'));
		if ($url === '' || strpos($url, '.invalid') !== false) {
			$store = ConfigboxStoreHelper::getStoreRecord();
			$url = ($store && !empty($store->shopwebsite)) ? (string) $store->shopwebsite : 'https://www.configbox.at';
		}
		return $url;
	}

}
