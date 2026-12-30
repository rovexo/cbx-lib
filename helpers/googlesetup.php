<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\Cookie;
use Rovexo\CbxCore\Framework\Http\Cookies;

/**
 * ConfigboxGoogleSetup - registers in Google Analytics 4 and Google Tag Manager what conversion tracking needs there
 * (screen Conversion tracking > Google set-up).
 *
 * The store signs in with an OAuth client of its own; nothing passes through anybody else's server. Client secret and
 * tokens are stored encrypted (#__cbx_tracking_google, one row).
 *
 * WHAT IS CREATED is one list, getDefinitions(). It drives the check, the creating, the instructions for doing it by
 * hand and the container file for importing. Existing entries are never changed or deleted.
 *
 * TAG MANAGER is written to in a workspace of its own (WORKSPACE_NAME); the website changes only with publish().
 *
 * The type names of Tag Manager's GA4 tag (`gaawe`) and of data layer variables (`v`) are not in Google's
 * documentation. They come from a container export.
 *
 * CUSTOMIZATION
 * - onConfigboxGoogleSetupDefinitions(&$definitions): add, change or remove entries.
 * - onConfigboxGoogleSetupEndpoints(&$endpoints): other addresses, e.g. a proxy.
 */
class ConfigboxGoogleSetup {

	const WORKSPACE_NAME = 'ConfigBox';
	const PREFIX = 'ConfigBox - ';
	const STATE_COOKIE = 'cbx_google_setup';
	const STATE_LIFETIME = 900;

	/** Tag Manager's built-in trigger "Initialization - All Pages" */
	const TRIGGER_INITIALIZATION = '2147479573';

	/** Fields of the dataLayer's `ecommerce` that the events tag names itself */
	const ECOMMERCE_FIELDS = array('currency', 'value', 'transaction_id');

	const SCOPES = array(
		'https://www.googleapis.com/auth/analytics.edit',
		'https://www.googleapis.com/auth/tagmanager.edit.containers',
		'https://www.googleapis.com/auth/tagmanager.edit.containerversions',
		'https://www.googleapis.com/auth/tagmanager.publish',
	);

	/** @return string[] auth, token, revoke, analytics, tagmanager */
	protected static function getEndpoints() {
		$endpoints = array(
			'auth'       => 'https://accounts.google.com/o/oauth2/v2/auth',
			'token'      => 'https://oauth2.googleapis.com/token',
			'revoke'     => 'https://oauth2.googleapis.com/revoke',
			'analytics'  => 'https://analyticsadmin.googleapis.com/v1beta/',
			'tagmanager' => 'https://tagmanager.googleapis.com/tagmanager/v2/',
		);
		KenedoObserver::triggerEvent('onConfigboxGoogleSetupEndpoints', array(&$endpoints));
		return $endpoints;
	}

	/* ---- What has to be there ---- */

	/**
	 * @return array[] key => system (ga4|gtm), kind, title, parameter, group (entries shown as one line) and what the kind
	 *                 needs: scope (dimension); tag, trigger and variable are in the Tag Manager API's form in `body`
	 */
	public static function getDefinitions() {

		$definitions = array();

		foreach (array(
			'customer_group' => array(KText::_('GOOGLE_SETUP_DIM_CUSTOMER_GROUP', 'Customer group'), 'USER'),
			'buyer_role'     => array(KText::_('GOOGLE_SETUP_DIM_BUYER_ROLE', 'Buyer role'), 'USER'),
			'buyer_type'     => array(KText::_('GOOGLE_SETUP_DIM_BUYER_TYPE', 'Buyer type'), 'USER'),
			'sales_channel'  => array(KText::_('GOOGLE_SETUP_DIM_SALES_CHANNEL', 'Sold by'), 'EVENT'),
		) as $parameter => $spec) {
			$definitions['dimension_'.$parameter] = array('system' => 'ga4', 'kind' => 'dimension', 'title' => $spec[0], 'parameter' => $parameter, 'scope' => $spec[1]);
		}

		foreach (array(
			'generate_lead'  => KText::_('GOOGLE_SETUP_KEY_LEAD', 'Quote requested'),
			'quote_accepted' => KText::_('GOOGLE_SETUP_KEY_ACCEPTED', 'Quote accepted'),
		) as $event => $title) {
			$definitions['key_event_'.$event] = array('system' => 'ga4', 'kind' => 'key_event', 'title' => $title, 'parameter' => $event);
		}

		$definitions['built_in_event'] = array('system' => 'gtm', 'kind' => 'built_in', 'title' => 'Event', 'parameter' => 'event', 'group' => 'variables');

		foreach (array('event_id', 'ga4_sender', 'user_id', 'customer_group', 'buyer_role', 'buyer_type', 'sales_channel') as $name) {
			$definitions['variable_'.$name] = array('system' => 'gtm', 'kind' => 'variable', 'title' => self::PREFIX.$name, 'parameter' => $name, 'group' => 'variables', 'body' => array(
				'name' => self::PREFIX.$name,
				'type' => 'v',
				'parameter' => array(
					self::param('integer', 'dataLayerVersion', '2'),
					self::param('boolean', 'setDefaultValue', 'false'),
					self::param('template', 'name', $name),
				),
			));
		}

		// Tag Manager sends e-commerce data by itself only with the event names Google knows. Quotes and the configurator's steps need it named (products do not help: Google's tag leaves them out there).
		foreach (self::ECOMMERCE_FIELDS as $name) {
			$definitions['variable_'.$name] = array('system' => 'gtm', 'kind' => 'variable', 'title' => self::PREFIX.$name, 'parameter' => 'ecommerce.'.$name, 'group' => 'variables', 'body' => array(
				'name' => self::PREFIX.$name,
				'type' => 'v',
				'parameter' => array(
					self::param('integer', 'dataLayerVersion', '2'),
					self::param('boolean', 'setDefaultValue', 'false'),
					self::param('template', 'name', 'ecommerce.'.$name),
				),
			));
		}

		$names = array_unique(array_merge(ConfigboxTracking::getBrowserEventNames(), array('purchase', 'refund', 'generate_lead', 'quote_accepted')));
		$definitions['trigger_events'] = array('system' => 'gtm', 'kind' => 'trigger', 'title' => self::PREFIX.'events', 'parameter' => 'ga4_sender = browser', 'body' => array(
			'name' => self::PREFIX.'events',
			'type' => 'customEvent',
			'customEventFilter' => array(self::condition('matchRegex', '{{_event}}', '^('.implode('|', array_map('preg_quote', $names)).')$')),
			'filter' => array(self::condition('equals', '{{'.self::PREFIX.'ga4_sender}}', 'browser')),
		));

		$measurementId = ConfigboxTracking::getMeasurementId();

		$definitions['tag_google'] = array('system' => 'gtm', 'kind' => 'tag', 'title' => 'Google tag', 'parameter' => $measurementId, 'body' => array(
			'name' => self::PREFIX.'Google tag',
			'type' => 'googtag',
			'parameter' => array(self::param('template', 'tagId', $measurementId)),
			'firingTriggerId' => array(self::TRIGGER_INITIALIZATION),
		));

		$definitions['tag_events'] = array('system' => 'gtm', 'kind' => 'tag', 'title' => self::PREFIX.'GA4 events', 'parameter' => '{{Event}}', 'trigger' => 'trigger_events', 'body' => array(
			'name' => self::PREFIX.'GA4 events',
			'type' => 'gaawe',
			'parameter' => array(
				self::param('template', 'eventName', '{{Event}}'),
				self::param('template', 'measurementIdOverride', $measurementId),
				self::param('boolean', 'sendEcommerceData', 'true'),
				self::param('template', 'getEcommerceDataFrom', 'dataLayer'),
				self::table('eventSettingsTable', 'parameter', 'parameterValue', array_merge(array('event_id', 'sales_channel', 'user_id'), self::ECOMMERCE_FIELDS)),
				self::table('userProperties', 'name', 'value', array('customer_group', 'buyer_role', 'buyer_type')),
			),
		));

		KenedoObserver::triggerEvent('onConfigboxGoogleSetupDefinitions', array(&$definitions));
		return $definitions;
	}

	protected static function param($type, $key, $value) {
		return array('type' => $type, 'key' => $key, 'value' => (string) $value);
	}

	protected static function condition($type, $left, $right) {
		return array('type' => $type, 'parameter' => array(self::param('template', 'arg0', $left), self::param('template', 'arg1', $right)));
	}

	/** A tag's table of names and data layer variables */
	protected static function table($key, $nameKey, $valueKey, array $names) {
		$rows = array();
		foreach ($names as $name) {
			$rows[] = array('type' => 'map', 'map' => array(self::param('template', $nameKey, $name), self::param('template', $valueKey, '{{'.self::PREFIX.$name.'}}')));
		}
		return array('type' => 'list', 'key' => $key, 'list' => $rows);
	}

	/* ---- Connection ---- */

	/** @return object The stored row; empty strings before the first use */
	public static function getConnection() {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_tracking_google` WHERE `id` = 1");
		$row = $db->loadObject();
		if (!$row) {
			$db->setQuery("INSERT IGNORE INTO `#__cbx_tracking_google` (`id`) VALUES (1)");
			$db->query();
			$db->setQuery("SELECT * FROM `#__cbx_tracking_google` WHERE `id` = 1");
			$row = $db->loadObject();
		}
		return $row;
	}

	protected static function saveConnection(array $values) {
		self::getConnection();
		$sets = array();
		foreach (array_keys($values) as $column) {
			$sets[] = '`'.$column.'` = :'.$column;
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_tracking_google` SET ".implode(', ', $sets)." WHERE `id` = 1", $values);
		$db->query();
	}

	/** @return bool */
	public static function isConnected() {
		return ((string) self::getConnection()->refresh_token !== '');
	}

	/** @return bool Whether property and container are chosen */
	public static function hasTargets() {
		$connection = self::getConnection();
		return ((string) $connection->property !== '' && (string) $connection->container !== '');
	}

	/** @return bool Whether everything was there and live when the store last looked (check()) */
	public static function isFinished() {
		$connection = self::getConnection();
		return (self::isConnected() && self::hasTargets() && $connection->entries_complete && (string) $connection->workspace === '');
	}

	/** @return bool Whether there was a connection that Google has ended; disconnect() leaves none behind */
	public static function hasConnectionEnded() {
		return (!self::isConnected() && (string) self::getConnection()->connected_at !== '');
	}

	/** @return string The address the store enters at Google */
	public static function getRedirectUri() {
		return rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/cbx-api/googlesetup/callback';
	}

	/**
	 * Keeps the OAuth client and starts the sign-in. The state is good for one answer, from this browser (cookie).
	 *
	 * @param string $clientId
	 * @param string $clientSecret empty keeps the stored one
	 * @param string $returnUrl    The back-office page to come back to
	 * @return string Google's address to go to
	 * @throws KenedoValidationException
	 */
	public static function startSignIn($clientId, $clientSecret, $returnUrl) {

		$clientId = trim($clientId);
		$clientSecret = trim($clientSecret);
		$connection = self::getConnection();

		if (!preg_match('/^[\w.\-]+\.apps\.googleusercontent\.com$/', $clientId)) {
			throw new KenedoValidationException(KText::_('GOOGLE_SETUP_CLIENT_ID_INVALID', 'This is not a client ID. It ends with .apps.googleusercontent.com.'));
		}
		if ($clientSecret === '' && ((string) $connection->client_secret === '' || $clientId !== $connection->client_id)) {
			throw new KenedoValidationException(KText::_('GOOGLE_SETUP_SECRET_MISSING', 'Please enter the client secret.'));
		}

		$state = bin2hex(random_bytes(24));
		$verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');

		$values = array(
			'client_id' => $clientId,
			'oauth_state' => hash('sha256', $state),
			'oauth_expires' => time() + self::STATE_LIFETIME,
			'oauth_verifier' => ConfigboxSecretStore::encrypt($verifier),
			'return_url' => $returnUrl,
		);
		if ($clientSecret !== '') {
			$values['client_secret'] = ConfigboxSecretStore::encrypt($clientSecret);
		}
		self::saveConnection($values);
		self::setStateCookie($state, time() + self::STATE_LIFETIME);

		$endpoints = self::getEndpoints();
		return $endpoints['auth'].'?'.http_build_query(array(
			'client_id' => $clientId,
			'redirect_uri' => self::getRedirectUri(),
			'response_type' => 'code',
			'scope' => implode(' ', self::SCOPES),
			'access_type' => 'offline',
			'prompt' => 'consent',
			'state' => $state,
			'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
			'code_challenge_method' => 'S256',
		));
	}

	protected static function setStateCookie($value, $expires) {
		$isHttps = (strpos(KenedoPlatform::p()->getUrlBase(), 'https://') === 0);
		Cbx::get(Cookies::class)->set(new Cookie(self::STATE_COOKIE, $value, $expires, '/', '', $isHttps));
	}

	/**
	 * Google's answer to the sign-in.
	 *
	 * @param string $state
	 * @param string $code
	 * @param string $error Google's word when the person refused
	 * @return array{url: string, result: string} Where to go back to ('' when the answer is nobody's), and connected | refused | incomplete | failed
	 */
	public static function finishSignIn($state, $code, $error) {

		$connection = self::getConnection();
		$cookie = isset($_COOKIE[self::STATE_COOKIE]) ? (string) $_COOKIE[self::STATE_COOKIE] : '';

		if ($state === '' || (string) $connection->oauth_state === '' || (int) $connection->oauth_expires < time()
			|| !hash_equals((string) $connection->oauth_state, hash('sha256', $state)) || !hash_equals($cookie, $state)) {
			return array('url' => '', 'result' => 'failed');
		}

		$verifier = (string) ConfigboxSecretStore::decrypt((string) $connection->oauth_verifier);
		self::saveConnection(array('oauth_state' => null, 'oauth_expires' => null, 'oauth_verifier' => null));
		self::setStateCookie('', time() - 3600);
		$url = (string) $connection->return_url;

		if ($error !== '' || $code === '') {
			return array('url' => $url, 'result' => 'refused');
		}

		$endpoints = self::getEndpoints();
		$answer = self::http('POST', $endpoints['token'], array('Content-Type: application/x-www-form-urlencoded'), http_build_query(array(
			'grant_type' => 'authorization_code',
			'code' => $code,
			'client_id' => $connection->client_id,
			'client_secret' => ConfigboxSecretStore::decrypt((string) $connection->client_secret),
			'redirect_uri' => self::getRedirectUri(),
			'code_verifier' => $verifier,
		)));

		if ($answer['status'] !== 200 || empty($answer['data']['refresh_token'])) {
			KLog::log('Google set-up: the sign-in failed: HTTP '.$answer['status'].' '.self::getErrorText($answer), 'error');
			return array('url' => $url, 'result' => 'failed');
		}
		// Google's consent page has a box per permission
		if (isset($answer['data']['scope']) && array_diff(self::SCOPES, explode(' ', $answer['data']['scope']))) {
			return array('url' => $url, 'result' => 'incomplete');
		}

		self::saveConnection(array(
			'refresh_token' => ConfigboxSecretStore::encrypt($answer['data']['refresh_token']),
			'access_token' => ConfigboxSecretStore::encrypt($answer['data']['access_token']),
			'access_expires' => time() + (int) $answer['data']['expires_in'] - 60,
			'connected_at' => gmdate('Y-m-d H:i:s'),
		));

		return array('url' => $url, 'result' => 'connected');
	}

	/** Gives the access back to Google and forgets it. What was created stays; the OAuth client is kept for next time. */
	public static function disconnect() {
		$token = (string) ConfigboxSecretStore::decrypt((string) self::getConnection()->refresh_token);
		if ($token !== '') {
			$endpoints = self::getEndpoints();
			self::http('POST', $endpoints['revoke'], array('Content-Type: application/x-www-form-urlencoded'), http_build_query(array('token' => $token)));
		}
		self::saveConnection(array('refresh_token' => null, 'access_token' => null, 'access_expires' => null, 'connected_at' => null,
			'property' => null, 'property_name' => null, 'container' => null, 'container_name' => null, 'workspace' => null, 'trigger_ids' => null, 'entries_complete' => 0));
	}

	/* ---- Google's APIs ---- */

	/**
	 * @return array{status: int, data: array}
	 */
	protected static function http($method, $url, array $headers, $body = null) {
		$request = curl_init($url);
		curl_setopt_array($request, array(
			CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers,
			CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 20,
		));
		if ($body !== null) {
			curl_setopt($request, CURLOPT_POSTFIELDS, $body);
		}
		$response = curl_exec($request);
		$data = is_string($response) ? json_decode($response, true) : null;
		return array('status' => (int) curl_getinfo($request, CURLINFO_HTTP_CODE), 'data' => is_array($data) ? $data : array());
	}

	protected static function getErrorText(array $answer) {
		$error = isset($answer['data']['error']) ? $answer['data']['error'] : '';
		if (is_array($error)) {
			return isset($error['message']) ? (string) $error['message'] : '';
		}
		return trim((string) $error.' '.(isset($answer['data']['error_description']) ? $answer['data']['error_description'] : ''));
	}

	protected static function getAccessToken() {

		$connection = self::getConnection();
		if ((string) $connection->refresh_token === '') {
			throw new ConfigboxGoogleSetupException(KText::_('GOOGLE_SETUP_NOT_CONNECTED', 'Please connect your Google account first.'), 401);
		}
		if ((int) $connection->access_expires > time()) {
			return (string) ConfigboxSecretStore::decrypt((string) $connection->access_token);
		}

		$endpoints = self::getEndpoints();
		$answer = self::http('POST', $endpoints['token'], array('Content-Type: application/x-www-form-urlencoded'), http_build_query(array(
			'grant_type' => 'refresh_token',
			'refresh_token' => ConfigboxSecretStore::decrypt((string) $connection->refresh_token),
			'client_id' => $connection->client_id,
			'client_secret' => ConfigboxSecretStore::decrypt((string) $connection->client_secret),
		)));

		if ($answer['status'] !== 200 || empty($answer['data']['access_token'])) {
			if (isset($answer['data']['error']) && $answer['data']['error'] === 'invalid_grant') {
				self::saveConnection(array('refresh_token' => null, 'access_token' => null, 'access_expires' => null));
				throw new ConfigboxGoogleSetupException(KText::_('GOOGLE_SETUP_ACCESS_ENDED', 'Google no longer accepts this connection. Please connect again.'), 401);
			}
			throw new ConfigboxGoogleSetupException(self::describeError($answer), $answer['status']);
		}

		self::saveConnection(array(
			'access_token' => ConfigboxSecretStore::encrypt($answer['data']['access_token']),
			'access_expires' => time() + (int) $answer['data']['expires_in'] - 60,
		));
		return (string) $answer['data']['access_token'];
	}

	/**
	 * @param string $api  analytics | tagmanager
	 * @param string $path Below the API's address
	 * @return array
	 * @throws ConfigboxGoogleSetupException
	 */
	protected static function call($api, $method, $path, $body = null) {
		$endpoints = self::getEndpoints();
		$answer = self::http($method, $endpoints[$api].$path, array('Authorization: Bearer '.self::getAccessToken(), 'Content-Type: application/json'),
			($body !== null) ? json_encode($body) : (($method === 'POST') ? '{}' : null));
		if ($answer['status'] < 200 || $answer['status'] > 299) {
			throw new ConfigboxGoogleSetupException(self::describeError($answer), $answer['status']);
		}
		return $answer['data'];
	}

	/** All pages of a list */
	protected static function callList($api, $path, $key) {
		$items = array();
		$page = '';
		do {
			$answer = self::call($api, 'GET', $path.($page !== '' ? (strpos($path, '?') === false ? '?' : '&').'pageToken='.rawurlencode($page) : ''));
			$items = array_merge($items, isset($answer[$key]) ? (array) $answer[$key] : array());
			$page = isset($answer['nextPageToken']) ? (string) $answer['nextPageToken'] : '';
		} while ($page !== '');
		return $items;
	}

	protected static function describeError(array $answer) {
		if ($answer['status'] === 0) {
			return KText::_('GOOGLE_SETUP_ERROR_CONNECTION', 'Google could not be reached. Please try again.');
		}
		if ($answer['status'] === 429) {
			return KText::_('GOOGLE_SETUP_ERROR_QUOTA', 'Google allows only a few requests at a time. Please wait two minutes and try again.');
		}
		return sprintf(KText::_('GOOGLE_SETUP_ERROR_ANSWER', 'Google answered: %s'), self::getErrorText($answer) ?: 'HTTP '.$answer['status']);
	}

	/* ---- Where to ---- */

	/** @return string[] properties/1 => name */
	public static function getProperties() {
		$out = array();
		foreach (self::callList('analytics', 'accountSummaries?pageSize=200', 'accountSummaries') as $account) {
			foreach (isset($account['propertySummaries']) ? $account['propertySummaries'] : array() as $property) {
				$out[$property['property']] = $property['displayName'].' ('.$account['displayName'].')';
			}
		}
		return $out;
	}

	/** @return string[] accounts/1/containers/2 => name (GTM-...). Web containers only. */
	public static function getContainers() {
		$out = array();
		foreach (self::callList('tagmanager', 'accounts', 'account') as $account) {
			foreach (self::callList('tagmanager', $account['path'].'/containers', 'container') as $container) {
				if (in_array('web', array_map('strtolower', isset($container['usageContext']) ? $container['usageContext'] : array()), true) && strpos($container['publicId'], 'GTM-') === 0) {
					$out[$container['path']] = $container['name'].' ('.$container['publicId'].')';
				}
			}
		}
		return $out;
	}

	/**
	 * @param string $property  a key of getProperties()
	 * @param string $container a key of getContainers()
	 * @throws ConfigboxGoogleSetupException
	 */
	public static function chooseTargets($property, $container) {

		$properties = self::getProperties();
		$containers = self::getContainers();
		if (!isset($properties[$property]) || !isset($containers[$container])) {
			throw new ConfigboxGoogleSetupException(KText::_('GOOGLE_SETUP_CHOOSE_BOTH', 'Please choose a property and a container.'), 422);
		}

		// The settings follow the choice: events must go where the entries are
		$ids = array();
		foreach (self::callList('analytics', $property.'/dataStreams', 'dataStreams') as $stream) {
			if (!empty($stream['webStreamData']['measurementId'])) {
				$ids[] = $stream['webStreamData']['measurementId'];
			}
		}
		if (empty($ids)) {
			throw new ConfigboxGoogleSetupException(KText::_('GOOGLE_SETUP_NO_STREAM', 'This property has no web data stream. Create one in Google Analytics first.'), 422);
		}
		$measurementId = in_array(ConfigboxTracking::getMeasurementId(), $ids, true) ? ConfigboxTracking::getMeasurementId() : $ids[0];
		preg_match('/\((GTM-[A-Z0-9]+)\)$/', $containers[$container], $match);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_config_tracking` SET `tracking_measurement_id` = :measurement, `tracking_gtm_container_id` = :container", array('measurement' => $measurementId, 'container' => $match[1]));
		$db->query();
		ConfigboxCacheHelper::purgeCache();
		CbSettings::reload();

		self::saveConnection(array('property' => $property, 'property_name' => $properties[$property], 'container' => $container, 'container_name' => $containers[$container], 'workspace' => null, 'trigger_ids' => null, 'entries_complete' => 0));
	}

	/* ---- Checking and creating ---- */

	/**
	 * What is there and what is missing.
	 *
	 * @return array{entries: bool[], unpublished: bool, finished: bool} entries: key => exists
	 * @throws ConfigboxGoogleSetupException
	 */
	public static function check() {

		$connection = self::getConnection();
		$definitions = self::getDefinitions();

		$dimensions = array();
		foreach (self::callList('analytics', $connection->property.'/customDimensions?pageSize=200', 'customDimensions') as $dimension) {
			$dimensions[] = $dimension['scope'].':'.$dimension['parameterName'];
		}
		$keyEvents = array_column(self::callList('analytics', $connection->property.'/keyEvents?pageSize=200', 'keyEvents'), 'eventName');

		$workspace = self::findWorkspace();
		$content = self::getContainerContent($workspace);
		$triggerIds = array();

		$entries = array();
		foreach ($definitions as $key => $definition) {
			$exists = false;
			switch ($definition['kind']) {
				case 'dimension': $exists = in_array($definition['scope'].':'.$definition['parameter'], $dimensions, true); break;
				case 'key_event': $exists = in_array($definition['parameter'], $keyEvents, true); break;
				case 'built_in':  $exists = in_array($definition['parameter'], $content['builtIn'], true); break;
				default:
					foreach ($content[$definition['kind']] as $item) {
						$same = ($item['name'] === $definition['body']['name']) || ($definition['body']['type'] === 'googtag' && self::isSameGoogleTag($item, $definition['parameter']));
						if ($same) {
							$exists = true;
							if ($definition['kind'] === 'trigger') {
								$triggerIds[$key] = $item['triggerId'];
							}
						}
					}
			}
			$entries[$key] = $exists;
		}

		$complete = !in_array(false, $entries, true);
		self::saveConnection(array('workspace' => $workspace, 'trigger_ids' => json_encode($triggerIds), 'entries_complete' => $complete ? 1 : 0));

		return array('entries' => $entries, 'unpublished' => ($workspace !== null), 'finished' => ($complete && $workspace === null));
	}

	/** A Google tag whose ID comes from a variable counts too: a second one would count every visit twice. */
	protected static function isSameGoogleTag(array $tag, $measurementId) {
		if ($tag['type'] !== 'googtag') {
			return false;
		}
		foreach (isset($tag['parameter']) ? $tag['parameter'] : array() as $parameter) {
			if ($parameter['key'] === 'tagId') {
				return ($parameter['value'] === $measurementId || strpos($parameter['value'], '{{') !== false);
			}
		}
		return false;
	}

	/** @return string|null The path of our workspace, if there is one */
	protected static function findWorkspace() {
		foreach (self::callList('tagmanager', self::getConnection()->container.'/workspaces', 'workspace') as $workspace) {
			if ($workspace['name'] === self::WORKSPACE_NAME) {
				return $workspace['path'];
			}
		}
		return null;
	}

	/** @return array variable, trigger, tag: objects; builtIn: types. From our workspace, else what is live. */
	protected static function getContainerContent($workspace) {
		if ($workspace !== null) {
			$content = array(
				'variable' => self::callList('tagmanager', $workspace.'/variables', 'variable'),
				'trigger' => self::callList('tagmanager', $workspace.'/triggers', 'trigger'),
				'tag' => self::callList('tagmanager', $workspace.'/tags', 'tag'),
			);
			$builtIn = self::callList('tagmanager', $workspace.'/built_in_variables', 'builtInVariable');
		}
		else {
			try {
				$version = self::call('tagmanager', 'GET', self::getConnection()->container.'/versions:live');
			}
			catch (ConfigboxGoogleSetupException $e) {
				if ($e->getCode() !== 404) {
					throw $e;
				}
				$version = array();	// never published
			}
			foreach (array('variable', 'trigger', 'tag', 'builtInVariable') as $key) {
				$version[$key] = isset($version[$key]) ? $version[$key] : array();
			}
			$content = array('variable' => $version['variable'], 'trigger' => $version['trigger'], 'tag' => $version['tag']);
			$builtIn = $version['builtInVariable'];
		}
		$content['builtIn'] = array_map(function($item) { return strtolower($item['type']); }, $builtIn);
		return $content;
	}

	/**
	 * Creates one missing entry.
	 *
	 * @param string $key of getDefinitions()
	 * @throws ConfigboxGoogleSetupException
	 */
	public static function create($key) {

		$definitions = self::getDefinitions();
		if (!isset($definitions[$key])) {
			throw new ConfigboxGoogleSetupException(KText::_('GOOGLE_SETUP_UNKNOWN_ENTRY', 'There is no such entry. Please check again.'), 404);
		}
		$definition = $definitions[$key];
		$connection = self::getConnection();

		if ($definition['system'] === 'ga4') {
			try {
				if ($definition['kind'] === 'dimension') {
					$body = array('parameterName' => $definition['parameter'], 'displayName' => self::getDisplayName($definition), 'scope' => $definition['scope']);
					try {
						self::call('analytics', 'POST', $connection->property.'/customDimensions', $body);
					}
					catch (ConfigboxGoogleSetupException $e) {
						// Google documents "alphanumeric" and not whether accented or other letters count
						if ($e->getCode() !== 400 || !preg_match('/[^\x20-\x7E]/', $body['displayName'])) {
							throw $e;
						}
						$body['displayName'] = ucfirst(str_replace('_', ' ', $definition['parameter']));
						self::call('analytics', 'POST', $connection->property.'/customDimensions', $body);
					}
				}
				else {
					self::call('analytics', 'POST', $connection->property.'/keyEvents', array('eventName' => $definition['parameter'], 'countingMethod' => 'ONCE_PER_EVENT'));
				}
			}
			catch (ConfigboxGoogleSetupException $e) {
				if ($e->getCode() !== 409) {	// created meanwhile
					throw $e;
				}
			}
			return;
		}

		$workspace = (string) $connection->workspace;
		if ($workspace === '') {
			$workspace = self::findWorkspace();
			if ($workspace === null) {
				$created = self::call('tagmanager', 'POST', $connection->container.'/workspaces', array('name' => self::WORKSPACE_NAME, 'description' => 'Conversion tracking of the store, made by ConfigBox'));
				$workspace = $created['path'];
			}
			self::saveConnection(array('workspace' => $workspace));
		}

		if ($definition['kind'] === 'built_in') {
			self::call('tagmanager', 'POST', $workspace.'/built_in_variables?type='.rawurlencode($definition['parameter']));
			return;
		}

		$body = $definition['body'];
		$triggerIds = (array) json_decode((string) $connection->trigger_ids, true);
		if (isset($definition['trigger'])) {
			if (empty($triggerIds[$definition['trigger']])) {
				throw new ConfigboxGoogleSetupException(KText::_('GOOGLE_SETUP_TRIGGER_FIRST', 'The trigger this tag needs is missing. Please check again.'), 409);
			}
			$body['firingTriggerId'] = array((string) $triggerIds[$definition['trigger']]);
		}

		$created = self::call('tagmanager', 'POST', $workspace.'/'.$definition['kind'].'s', $body);
		if ($definition['kind'] === 'trigger') {
			$triggerIds[$key] = $created['triggerId'];
			self::saveConnection(array('trigger_ids' => json_encode($triggerIds)));
		}
	}

	/** Google takes letters, digits, spaces and underscores, starting with a letter */
	protected static function getDisplayName(array $definition) {
		$name = trim(preg_replace('/[^\p{L}\p{N}_ ]+/u', ' ', $definition['title']));
		return mb_substr(preg_match('/^\p{L}/u', $name) ? $name : $definition['parameter'], 0, 82);
	}

	/**
	 * Makes our workspace the live version of the container. The workspace is gone afterwards - Google's rule.
	 *
	 * @throws ConfigboxGoogleSetupException
	 */
	public static function publish() {
		// What is live lags a little behind the publishing, so whether nothing is missing is asked before
		self::check();
		$workspace = (string) self::getConnection()->workspace ?: null;
		if ($workspace === null) {
			throw new ConfigboxGoogleSetupException(KText::_('GOOGLE_SETUP_NOTHING_TO_PUBLISH', 'There is nothing to publish.'), 409);
		}
		$created = self::call('tagmanager', 'POST', $workspace.':create_version', array('name' => 'ConfigBox conversion tracking'));
		if (!empty($created['compilerError']) || empty($created['containerVersion']['path'])) {
			throw new ConfigboxGoogleSetupException(KText::_('GOOGLE_SETUP_VERSION_FAILED', 'Tag Manager could not make a version of the workspace. Please open it there: it names the entry that is wrong.'), 502);
		}
		self::saveConnection(array('workspace' => null, 'trigger_ids' => null));
		self::call('tagmanager', 'POST', $created['containerVersion']['path'].':publish');
	}

	/** @return string Our workspace in Tag Manager, or the container */
	public static function getTagManagerUrl() {
		$connection = self::getConnection();
		return ((string) $connection->container !== '') ? 'https://tagmanager.google.com/#/container/'.((string) $connection->workspace ?: $connection->container.'/workspaces') : 'https://tagmanager.google.com/';
	}

	/** @return string The property's Realtime report */
	public static function getRealtimeUrl() {
		$number = preg_replace('/\D/', '', (string) self::getConnection()->property);
		return 'https://analytics.google.com/analytics/web/'.($number !== '' ? '#/p'.$number.'/realtime/overview' : '');
	}

	/** @return string[] Where step 1 sends the reader in Google Cloud: project, analytics, tagmanager, signin, clients */
	public static function getCloudUrls() {
		$base = 'https://console.cloud.google.com/';
		return array(
			'project'    => $base.'projectcreate',
			'analytics'  => $base.'apis/library/analyticsadmin.googleapis.com',
			'tagmanager' => $base.'apis/library/tagmanager.googleapis.com',
			'branding'   => $base.'auth/branding',
			'audience'   => $base.'auth/audience',
			'clients'    => $base.'auth/clients',
		);
	}

	/* ---- By hand ---- */

	/** @return array A file for Tag Manager's "Import Container", with everything of getDefinitions() for it */
	public static function getContainerFile() {

		$ids = array('accountId' => '0', 'containerId' => '0');
		$version = $ids + array('containerVersionId' => '0', 'name' => 'ConfigBox conversion tracking', 'container' => $ids + array('name' => 'ConfigBox', 'publicId' => 'GTM-XXXXXXX', 'usageContext' => array('WEB')), 'tag' => array(), 'trigger' => array(), 'variable' => array(), 'builtInVariable' => array());
		$triggerIds = array();
		$number = 0;

		foreach (self::getDefinitions() as $key => $definition) {
			if ($definition['system'] !== 'gtm') {
				continue;
			}
			if ($definition['kind'] === 'built_in') {
				$version['builtInVariable'][] = $ids + array('type' => strtoupper($definition['parameter']), 'name' => $definition['title']);
				continue;
			}
			$id = (string) ++$number;
			$body = $definition['body'];
			if ($definition['kind'] === 'trigger') {
				$triggerIds[$key] = $id;
				$body['type'] = self::toExportName($body['type']);
			}
			if (isset($definition['trigger'], $triggerIds[$definition['trigger']])) {
				$body['firingTriggerId'] = array($triggerIds[$definition['trigger']]);
			}
			foreach (array('parameter', 'filter', 'customEventFilter') as $list) {
				if (isset($body[$list])) {
					$body[$list] = self::toExportTypes($body[$list]);
				}
			}
			$version[$definition['kind']][] = $ids + array($definition['kind'].'Id' => $id) + $body;
		}

		return array('exportFormatVersion' => 2, 'exportTime' => gmdate('Y-m-d H:i:s'), 'containerVersion' => $version);
	}

	/** The API writes customEvent where an export writes CUSTOM_EVENT */
	protected static function toExportName($name) {
		return strtoupper(preg_replace('/(?<!^)[A-Z]/', '_$0', $name));
	}

	protected static function toExportTypes(array $items) {
		foreach ($items as &$item) {
			$item['type'] = self::toExportName($item['type']);
			foreach (array('parameter', 'list', 'map') as $key) {
				if (isset($item[$key])) {
					$item[$key] = self::toExportTypes($item[$key]);
				}
			}
		}
		return $items;
	}

}

/** Something Google refused, in words for the back office. The code is the HTTP status. */
class ConfigboxGoogleSetupException extends Exception {}
