<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxGeolocation - asks the chosen geolocation provider (Settings > IP Geolocation tracking) where an address is.
 * ConfigboxLocationHelper::getLocationByIp() is what the shop calls; this is the part behind it.
 *
 * - An answer from a service on the internet is kept with the visitor's session, so one visitor costs one lookup.
 * - A service that fails is left alone for PAUSE_SECONDS: no visitor after the first waits for it. Changing the
 *   settings ends the pause. The last failure is kept for the Settings screen (getLastProblem()).
 * - Private and reserved addresses (a dev site, an intranet) are never sent anywhere.
 *
 * Nothing here ever stops a page: without an answer the visitor's address simply is not filled in.
 *
 * Event: onConfigboxGeolocated (&$location, $ipAddress, $providerKey)   ConfigboxLocation or null, may be changed
 */
class ConfigboxGeolocation {

	const DEFAULT_PROVIDER = 'maxmind_geoip2_db';

	/** Seconds a failing service is left alone */
	const PAUSE_SECONDS = 300;

	/** Seconds between two log entries about the same failure */
	const LOG_EVERY = 3600;

	/** System var: the last failure, JSON (at, logged_at, provider, fingerprint, message) */
	const PROBLEM_VAR = 'geolocation_problem';

	const SESSION_KEY = 'geolocation';

	/** @var array address => ConfigboxLocation|null, for this request */
	protected static $cache = array();

	/**
	 * @return ConfigboxGeolocationProvider|null null when the chosen one is not installed anymore
	 */
	public static function getProvider() {
		$key = (string) CbSettings::getInstance()->get('geolocation_type', '');
		return ConfigboxGeolocationProviderRegistry::getProvider(($key === '') ? self::DEFAULT_PROVIDER : $key);
	}

	/**
	 * Whether visitors may be looked up: when it is switched on, or when it costs and tells nobody anything (the dealer
	 * locator's country has always used a database file that is there).
	 *
	 * @return bool
	 */
	public static function isAllowed() {
		$provider = self::getProvider();
		return $provider && (CbSettings::getInstance()->get('enable_geolocation') == '1' || !$provider->sendsAddress());
	}

	/**
	 * One service's settings out of `geolocation_settings`, which holds those of all services: a line there is
	 * <service>.<setting>="value", so two services may both have a setting "key" and none ever gets another one's.
	 *
	 * @param string $providerKey
	 * @param string $blob
	 * @return string The service's own blob (ConfigboxProviderSettings), secrets as stored
	 */
	public static function getOwnBlob($providerKey, $blob) {

		$prefix = $providerKey.'.';
		$own = array();

		foreach (ConfigboxProviderSettings::parseBlob($blob) as $name => $value) {
			if (strpos($name, $prefix) === 0) {
				$own[substr($name, strlen($prefix))] = $value;
			}
		}

		return self::writeBlob($own);
	}

	/**
	 * `geolocation_settings` with one service's settings replaced, the others' as they were.
	 *
	 * @param string $providerKey
	 * @param string $ownBlob
	 * @param string $blob
	 * @return string
	 */
	public static function replaceOwnBlob($providerKey, $ownBlob, $blob) {

		$prefix = $providerKey.'.';
		$pairs = array_filter(ConfigboxProviderSettings::parseBlob($blob), function($name) use ($prefix) { return strpos($name, $prefix) !== 0; }, ARRAY_FILTER_USE_KEY);

		foreach (ConfigboxProviderSettings::parseBlob($ownBlob) as $name => $value) {
			$pairs[$prefix.$name] = $value;
		}

		return self::writeBlob($pairs);
	}

	/**
	 * @param string[] $pairs As stored: an encrypted secret stays the ciphertext it is
	 * @return string
	 */
	protected static function writeBlob(array $pairs) {
		$fields = array();
		foreach (array_keys($pairs) as $name) {
			$fields[] = array('name' => $name, 'type' => 'text');
		}
		return ConfigboxProviderSettings::buildBlobFromFields($fields, $pairs);
	}

	/**
	 * The stored settings, secrets decrypted: the provider's own fields at least at their default, and MaxMind's
	 * account ID and licence key, which are settings of their own.
	 *
	 * @param ConfigboxGeolocationProvider $provider
	 * @return KStorage
	 */
	public static function getSettings($provider) {
		$config = CbSettings::getInstance();
		return self::completeSettings($provider, self::getOwnBlob($provider->getKey(), (string) $config->get('geolocation_settings', '')), (string) $config->get('maxmind_user_id', ''), (string) ConfigboxSecretStore::decrypt((string) $config->get('maxmind_license_key', '')));
	}

	/**
	 * @param ConfigboxGeolocationProvider $provider
	 * @param string $blob The provider's own (getOwnBlob())
	 * @param string $maxMindId
	 * @param string $maxMindKey
	 * @return KStorage
	 */
	protected static function completeSettings($provider, $blob, $maxMindId, $maxMindKey) {

		$settings = ConfigboxProviderSettings::readBlob($blob);

		foreach ($provider->getConfigFields() as $field) {
			if (($field['type'] ?? '') !== 'info' && $settings->get($field['name'], null) === null) {
				$settings->set($field['name'], (string) ($field['default'] ?? ''));
			}
		}

		$settings->set('maxmind_user_id', trim($maxMindId));
		$settings->set('maxmind_license_key', trim($maxMindKey));

		return $settings;
	}

	/**
	 * Where the address is. Never throws.
	 *
	 * @param string $ipAddress
	 * @return ConfigboxLocation|null
	 */
	public static function locate($ipAddress) {

		$ipAddress = (string) $ipAddress;

		if (filter_var($ipAddress, FILTER_VALIDATE_IP) === false) {
			return null;
		}

		if (!array_key_exists($ipAddress, self::$cache)) {
			try {
				self::$cache[$ipAddress] = self::ask($ipAddress);
			}
			catch (Throwable $e) {
				KLog::log('Geolocation failed: '.$e->getMessage(), 'error');
				self::$cache[$ipAddress] = null;
			}
		}

		return self::$cache[$ipAddress];
	}

	/**
	 * @param string $ipAddress
	 * @return ConfigboxLocation|null
	 */
	protected static function ask($ipAddress) {

		$provider = self::getProvider();

		if (!$provider || ($provider->knowsOnlyThisVisitor() && $ipAddress !== ConfigboxLocationHelper::getClientAddress())) {
			return null;
		}

		$settings = self::getSettings($provider);
		$fingerprint = sha1($provider->getKey().'|'.serialize($settings));
		$location = null;

		if (!$provider->sendsAddress()) {
			$location = self::askProvider($provider, $ipAddress, $settings, $fingerprint);
		}
		elseif (self::isPublicAddress($ipAddress)) {

			$isVisitor = ($ipAddress === ConfigboxLocationHelper::getClientAddress());
			$questionKey = sha1($fingerprint.'|'.$ipAddress);
			$kept = $isVisitor ? json_decode((string) KSession::get(self::SESSION_KEY, ''), true) : null;

			if (is_array($kept) && ($kept['question'] ?? '') === $questionKey) {
				$location = self::fromArray($kept['location'] ?? null);
			}
			elseif (!self::isPaused($fingerprint)) {
				$answered = false;
				$location = self::askProvider($provider, $ipAddress, $settings, $fingerprint, $answered);
				if ($isVisitor && $answered) {
					KSession::set(self::SESSION_KEY, json_encode(array('question' => $questionKey, 'location' => $location)));
				}
			}
		}

		KenedoObserver::triggerEvent('onConfigboxGeolocated', array(&$location, $ipAddress, $provider->getKey()));

		return ($location instanceof ConfigboxLocation) ? $location : null;
	}

	/**
	 * @param ConfigboxGeolocationProvider $provider
	 * @param string $ipAddress
	 * @param KStorage $settings
	 * @param string $fingerprint
	 * @param bool $answered Set to whether the service answered, be it with "not known"
	 * @return ConfigboxLocation|null
	 */
	protected static function askProvider($provider, $ipAddress, $settings, $fingerprint, &$answered = false) {
		try {
			$problem = $provider->getConfigurationProblem($settings);
			if ($problem !== '') {
				throw new ConfigboxGeolocationException($problem);
			}
			$location = $provider->locate($ipAddress, $settings);
			$answered = true;
			return $location;
		}
		catch (Throwable $e) {
			self::noteProblem($provider, $fingerprint, $e->getMessage());
			return null;
		}
	}

	/**
	 * One lookup with the settings as they are typed on the Settings screen, nothing kept - the "Try it" button.
	 *
	 * @param string $providerKey
	 * @param string $ipAddress
	 * @param string[] $typed Provider setting => value; an untouched secret comes empty
	 * @param string $maxMindId
	 * @param string $maxMindKey '' for the stored one
	 * @return ConfigboxLocation|null null: the service does not know the address
	 * @throws ConfigboxGeolocationException With a sentence for the admin
	 */
	public static function tryOut($providerKey, $ipAddress, array $typed, $maxMindId, $maxMindKey) {

		$provider = ConfigboxGeolocationProviderRegistry::getProvider($providerKey);

		if (!$provider) {
			throw new ConfigboxGeolocationException(KText::_('GEOLOCATION_PROVIDER_GONE', 'This geolocation service is not installed.'));
		}

		if ($provider->knowsOnlyThisVisitor()) {
			$ipAddress = (string) ConfigboxLocationHelper::getClientAddress();
		}

		if (filter_var($ipAddress, FILTER_VALIDATE_IP) === false) {
			throw new ConfigboxGeolocationException(KText::_('GEOLOCATION_NO_ADDRESS', 'Enter an IP address, for example 8.8.8.8.'));
		}

		if (!$provider->knowsOnlyThisVisitor() && !self::isPublicAddress($ipAddress)) {
			throw new ConfigboxGeolocationException(KText::_('GEOLOCATION_PRIVATE_ADDRESS', 'This is an address of a private network, which has no location. Enter a public one, for example 8.8.8.8.'));
		}

		$config = CbSettings::getInstance();
		$stored = self::getOwnBlob($provider->getKey(), (string) $config->get('geolocation_settings', ''));

		if ($maxMindKey === '') {
			$maxMindKey = (string) ConfigboxSecretStore::decrypt((string) $config->get('maxmind_license_key', ''));
		}

		$blob = ConfigboxProviderSettings::buildBlobFromFields($provider->getConfigFields(), $typed, $stored);
		$settings = self::completeSettings($provider, $blob, $maxMindId, $maxMindKey);
		$problem = $provider->getConfigurationProblem($settings);

		if ($problem !== '') {
			throw new ConfigboxGeolocationException($problem);
		}

		return $provider->locate($ipAddress, $settings);
	}

	/**
	 * @param string $ipAddress
	 * @return bool
	 */
	public static function isPublicAddress($ipAddress) {
		return filter_var($ipAddress, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
	}

	// ================================================================================================
	// Failures
	// ================================================================================================

	/**
	 * The last failure of the service as it is set up now, for the Settings screen.
	 *
	 * @return array|null at (unix time), message
	 */
	public static function getLastProblem() {
		$provider = self::getProvider();
		$problem = $provider ? self::readProblem() : null;
		return ($problem && $problem['fingerprint'] === sha1($provider->getKey().'|'.serialize(self::getSettings($provider)))) ? $problem : null;
	}

	/**
	 * @return array|null
	 */
	protected static function readProblem() {
		$problem = json_decode((string) ConfigboxSystemVars::getVar(self::PROBLEM_VAR), true);
		return (is_array($problem) && isset($problem['at'], $problem['fingerprint'], $problem['message'])) ? $problem : null;
	}

	/**
	 * @param string $fingerprint Of the provider and its settings
	 * @return bool
	 */
	protected static function isPaused($fingerprint) {
		$problem = self::readProblem();
		return $problem && $problem['fingerprint'] === $fingerprint && (int) $problem['at'] > time() - self::PAUSE_SECONDS;
	}

	/**
	 * @param ConfigboxGeolocationProvider $provider
	 * @param string $fingerprint
	 * @param string $message
	 */
	protected static function noteProblem($provider, $fingerprint, $message) {

		$last = self::readProblem();
		$isSame = $last && $last['fingerprint'] === $fingerprint && $last['message'] === $message;
		$loggedAt = $isSame ? (int) ($last['logged_at'] ?? 0) : 0;

		// A failure that costs no visitor any time is written down once an hour, not on every page
		if ($isSame && $loggedAt > time() - self::LOG_EVERY && !$provider->sendsAddress()) {
			return;
		}

		if ($loggedAt <= time() - self::LOG_EVERY) {
			KLog::log('Geolocation with "'.$provider->getKey().'" does not work: '.$message, 'warning');
			$loggedAt = time();
		}

		ConfigboxSystemVars::setVar(self::PROBLEM_VAR, json_encode(array(
			'at' => time(),
			'logged_at' => $loggedAt,
			'provider' => $provider->getKey(),
			'fingerprint' => $fingerprint,
			'message' => mb_substr((string) $message, 0, 300),
		)));
	}

	/**
	 * @param array|null $data A ConfigboxLocation as it was kept with the session
	 * @return ConfigboxLocation|null
	 */
	protected static function fromArray($data) {

		if (!is_array($data)) {
			return null;
		}

		$location = new ConfigboxLocation();

		foreach (array('countryCode', 'stateFips', 'city', 'zipcode', 'metrocode', 'areacode') as $field) {
			$location->$field = $data[$field] ?? null;
		}

		$location->coords->lat = $data['coords']['lat'] ?? null;
		$location->coords->lon = $data['coords']['lon'] ?? null;

		return $location;
	}

}
