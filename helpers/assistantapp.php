<?php
defined('CB_VALID_ENTRY') or die();

/**
 * An administrator's own Claude app (Claude Code, Claude Desktop) connected to the back office.
 *
 * The app does what the assistant in the panel does, with the same tools, on the administrator's own Claude
 * subscription - so the store needs no AI provider key for it. The open back-office tab follows along
 * (ConfigboxAssistantTabs).
 *
 * WHO IT ACTS AS. The administrator who signed in to the back office and clicked "Connect". A connection carries no
 * permissions of its own: every call works as that account (KenedoPlatform actAsUser()) and asks what the account may do
 * at that moment. Blocking the account, taking a permission away or ending the connection counts from the next call.
 *
 * WHY ITS TOKENS ARE NOT API TOKENS. An app token opens the endpoint of ConfigboxControllerBackoffice and nothing else;
 * the REST API and the customers' MCP endpoint look in another table and do not know it, and the other way round.
 *
 * @see controllers/oauth.php              the sign-in, shared with the customers' assistants up to the consent
 * @see controllers/adminassistantapp.php  the consent, in the back office
 * @see controllers/backoffice.php         the MCP endpoint
 */
class ConfigboxAssistantApp {

	/** What tokens start with, so that the shared token endpoint knows whose they are */
	const CODE_PREFIX = 'cbxac_';
	const ACCESS_PREFIX = 'cbxaa_';
	const REFRESH_PREFIX = 'cbxar_';

	const REQUEST_TTL = 900;        // 15 minutes: signing in to the back office takes its time
	const CODE_TTL = 300;           // 5 minutes
	const ACCESS_TTL = 3600;        // 1 hour
	const REFRESH_TTL = 2592000;    // 30 days without use, then sign in again

	/** Sites an app may send the administrator back to. Apps on the computer itself use localhost. */
	const RETURN_HOSTS = array('claude.ai', 'claude.com');

	/** Lists behind Settings that every administrator meets as choices in the catalogue's forms: readable for all */
	const READABLE_CONTROLLERS = array('admintaxclasses', 'admincurrencies', 'admincountries', 'adminstates');

	/** @var object|null The connection this request works for */
	protected static $current = null;

	// ---- Whether it is there -------------------------------------------------------------------------------------

	/**
	 * @return bool Whether administrators of this store may connect an app at all
	 */
	public static function isAllowed() {
		return ConfigboxLicense::has(ConfigboxLicense::ADDON_AI)
			&& method_exists(KenedoPlatform::p(), 'actAsUser')
			&& ConfigboxAdminAssistantHelper::getSettings()['appsAllowed'];
	}

	/**
	 * Whether an account may have an app: it can open the ConfigBox back office. That a regional sales manager has no
	 * assistant is asked of the person at work, in approve() and open().
	 *
	 * @param int $userId The host's id
	 * @return bool
	 */
	public static function mayConnect($userId) {

		if ((int) $userId <= 0 || self::isAllowed() == false) {
			return false;
		}

		$account = ConfigboxBackOfficeAccounts::getAccount((int) $userId);

		if (!$account || !empty($account->blocked)) {
			return false;
		}

		$may = ConfigboxBackOfficeAccounts::areSeparate()
			? ConfigboxBackOfficeAccounts::canOpenBackOffice((int) $userId)
			: (KenedoPlatform::p()->isAuthorized('com_configbox.core.manage', (int) $userId, 20) == true);

		return $may;
	}

	// ---- Addresses -----------------------------------------------------------------------------------------------

	/** @return string The address an administrator gives their app; also what its tokens are for */
	public static function getResourceUri() {
		return ConfigboxOauthHelper::getIssuer().'/cbx-api/backoffice/mcp';
	}

	/** @return string */
	public static function getMetadataUrl() {
		return ConfigboxOauthHelper::getIssuer().'/cbx-api/backoffice/metadata';
	}

	/**
	 * @param string $resource
	 * @return bool Whether it is this endpoint
	 */
	public static function isResource($resource) {
		return rtrim(strtolower(trim((string) $resource)), '/') === strtolower(self::getResourceUri());
	}

	/** @return array Protected Resource Metadata (RFC 9728). No scopes: the account decides. */
	public static function getMetadata() {
		return array(
			'resource'                 => self::getResourceUri(),
			'resource_name'            => 'ConfigBox back office',
			'authorization_servers'    => array(ConfigboxOauthHelper::getIssuer()),
			'bearer_methods_supported' => array('header'),
		);
	}

	/** @return string The name the app lists this store under, made from its address */
	public static function getServerName() {
		$host = preg_replace('/^www\./', '', (string) parse_url(ConfigboxOauthHelper::getIssuer(), PHP_URL_HOST));
		return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower('cbx-'.$host)), '-');
	}

	/** @return string What an administrator runs once in a terminal */
	public static function getConnectCommand() {
		return 'claude mcp add --transport http --scope user '.self::getServerName().' '.self::getResourceUri();
	}

	/** @return string What an administrator sends to Claude instead of using a terminal */
	public static function getConnectPrompt() {
		return KText::sprintf(KText::_('ASSISTANT_APP_PROMPT', 'Please connect yourself to the back office of my online store. Add the MCP server %1$s with the address %2$s (type HTTP) for my whole user account, not only for this folder. Then start its sign-in so that my browser opens. If you cannot do one of these steps yourself, tell me in simple words what to click: I may be in the desktop app, without a terminal.'), self::getServerName(), self::getResourceUri());
	}

	/** @return string What signs the app in, after getConnectCommand() */
	public static function getSignInCommand() {
		return 'claude mcp login '.self::getServerName();
	}

	/**
	 * Back to where the code goes: the administrator's own computer, or Claude's website. Anybody can register a client
	 * under any name, so for the back office the address itself has to be one of these.
	 *
	 * @param string $redirectUri
	 * @return bool
	 */
	public static function mayReturnTo($redirectUri) {

		$host = strtolower((string) parse_url((string) $redirectUri, PHP_URL_HOST));

		if (self::isOnThisComputer($redirectUri)) {
			return true;
		}

		$hosts = self::RETURN_HOSTS;
		KenedoObserver::triggerEvent('onConfigboxGetAssistantAppHosts', array(&$hosts));

		return parse_url((string) $redirectUri, PHP_URL_SCHEME) === 'https' && in_array($host, array_map('strtolower', $hosts), true);
	}

	/**
	 * @param string $redirectUri
	 * @return bool
	 */
	public static function isOnThisComputer($redirectUri) {
		$host = strtolower((string) parse_url((string) $redirectUri, PHP_URL_HOST));
		return in_array($host, array('localhost', '127.0.0.1', '[::1]'), true);
	}

	// ---- Signing in ----------------------------------------------------------------------------------------------

	/**
	 * Keeps a checked sign-in request while the administrator signs in to the back office. In the database, because the
	 * back office has a session of its own.
	 *
	 * @param array $request client_id, client_name, redirect_uri, code_challenge, state
	 * @return string The secret that names it
	 */
	public static function keepRequest(array $request) {

		$secret = ConfigboxApiTokenHelper::randomUrlToken(32);
		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("DELETE FROM `#__cbx_assistant_app_request` WHERE `expires_at` < ?", array(self::utc()));
		$db->query();

		$db->setPreparedQuery("INSERT INTO `#__cbx_assistant_app_request` (`request_hash`, `request`, `expires_at`) VALUES (?, ?, ?)",
			array(self::hash($secret), json_encode($request), self::utc(self::REQUEST_TTL)));
		$db->query();

		return $secret;
	}

	/**
	 * @param string $secret
	 * @return array|null The request, null when it is unknown, used or expired
	 */
	public static function getRequest($secret) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `request` FROM `#__cbx_assistant_app_request` WHERE `request_hash` = ? AND `expires_at` >= ? AND `code_hash` IS NULL AND `user_id` IS NULL",
			array(self::hash($secret), self::utc()));
		$request = json_decode((string) $db->loadResult(), true);

		return is_array($request) ? $request : null;
	}

	/** @param string $secret */
	public static function forgetRequest($secret) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("DELETE FROM `#__cbx_assistant_app_request` WHERE `request_hash` = ?", array(self::hash($secret)));
		$db->query();
	}

	/**
	 * The administrator clicked "Connect".
	 *
	 * @param string $secret
	 * @param int    $userId
	 * @return string The code for the app
	 * @throws Exception
	 */
	public static function approve($secret, $userId) {

		if (self::mayConnect($userId) == false || ConfigboxCommerce2ManagerScope::isRestricted()) {
			throw new Exception(KText::_('ASSISTANT_APP_NOT_ALLOWED', 'Your account cannot connect an app to this back office.'));
		}

		$code = self::CODE_PREFIX.ConfigboxApiTokenHelper::randomUrlToken(32);
		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("
			UPDATE `#__cbx_assistant_app_request` SET `code_hash` = ?, `user_id` = ?, `expires_at` = ?
			WHERE `request_hash` = ? AND `expires_at` >= ? AND `code_hash` IS NULL AND `user_id` IS NULL",
			array(self::hash($code), (int) $userId, self::utc(self::CODE_TTL), self::hash($secret), self::utc()));
		$db->query();

		if ((int) $db->getAffectedRows() !== 1) {
			throw new Exception(KText::_('ASSISTANT_APP_REQUEST_GONE', 'This sign-in has expired. Start it again in your app.'));
		}

		return $code;
	}

	/**
	 * @param string $url   The app's return address
	 * @param array  $params
	 * @return string
	 */
	public static function getReturnUrl($url, array $params) {
		$params['iss'] = ConfigboxOauthHelper::getIssuer();
		return $url.(strpos($url, '?') === false ? '?' : '&').http_build_query(array_filter($params, function ($value) {
			return (string) $value !== '';
		}), '', '&', PHP_QUERY_RFC3986);
	}

	/**
	 * The token endpoint: a code for tokens.
	 *
	 * @param string $code
	 * @param string $clientId
	 * @param string $redirectUri
	 * @param string $verifier
	 * @return array The token response
	 * @throws Exception "invalid_grant: ..."
	 */
	public static function redeemCode($code, $clientId, $redirectUri, $verifier) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_assistant_app_request` WHERE `code_hash` = ? AND `expires_at` >= ?", array(self::hash($code), self::utc()));
		$row = $db->loadObject();
		$request = $row ? json_decode((string) $row->request, true) : null;

		if (!is_array($request)) {
			throw new Exception('invalid_grant: the authorization code is unknown, used or expired.');
		}

		// Used up by the first try, right or wrong. Of two at once only one deletes the row.
		$db->setPreparedQuery("DELETE FROM `#__cbx_assistant_app_request` WHERE `id` = ?", array((int) $row->id));
		$db->query();

		if ((int) $db->getAffectedRows() !== 1) {
			throw new Exception('invalid_grant: the authorization code has already been used.');
		}

		if (!hash_equals((string) $request['client_id'], (string) $clientId) || !hash_equals((string) $request['redirect_uri'], (string) $redirectUri)) {
			throw new Exception('invalid_grant: the authorization code was issued to a different client or address.');
		}

		if (!ConfigboxOauthHelper::verifyPkce((string) $verifier, (string) $request['code_challenge'])) {
			throw new Exception('invalid_grant: the PKCE code_verifier does not match.');
		}

		if (self::mayConnect((int) $row->user_id) == false) {
			throw new Exception('unauthorized_client: this account cannot connect an app to the back office.');
		}

		// The same app connecting again takes the place of its old connection
		$db->setPreparedQuery("UPDATE `#__cbx_assistant_app` SET `ended_at` = ?, `access_hash` = NULL, `refresh_hash` = NULL WHERE `user_id` = ? AND `client_id` = ? AND `ended_at` IS NULL",
			array(self::utc(), (int) $row->user_id, (string) $clientId));
		$db->query();

		$connection = (object) array(
			'user_id'     => (int) $row->user_id,
			'client_id'   => (string) $clientId,
			'client_name' => (string) $request['client_name'],
			'created_at'  => self::utc(),
		);
		$db->insertObject('#__cbx_assistant_app', $connection, 'id');

		KLog::log('Back-office user '.$connection->user_id.' connected the app "'.$connection->client_name.'" (connection '.$connection->id.').', 'authorization');
		KenedoObserver::triggerEvent('onAfterConnectAssistantApp', array((int) $connection->id, (int) $connection->user_id));

		return self::issueTokens((int) $connection->id, null);
	}

	/**
	 * The token endpoint: a renewal. The refresh token is exchanged with it; one that was used before ends the
	 * connection, because then two hold it.
	 *
	 * @param string $refresh
	 * @param string $clientId
	 * @return array
	 * @throws Exception "invalid_grant: ..."
	 */
	public static function redeemRefresh($refresh, $clientId) {

		$db = KenedoPlatform::getDb();
		$hash = self::hash($refresh);

		$db->setPreparedQuery("SELECT * FROM `#__cbx_assistant_app` WHERE (`refresh_hash` = ? OR `used_refresh_hash` = ?) AND `ended_at` IS NULL", array($hash, $hash));
		$row = $db->loadObject();

		if (!$row || !hash_equals((string) $row->client_id, (string) $clientId)) {
			throw new Exception('invalid_grant: the refresh token is unknown or its connection was ended.');
		}

		if (!hash_equals((string) $row->refresh_hash, $hash)) {
			self::end((int) $row->id);
			KLog::log('A used refresh token of app connection '.(int) $row->id.' was presented again; the connection was ended.', 'authorization');
			throw new Exception('invalid_grant: the refresh token was used before. Sign in again.');
		}

		if ((string) $row->refresh_expires_at < self::utc()) {
			self::end((int) $row->id);
			throw new Exception('invalid_grant: the refresh token has expired. Sign in again.');
		}

		if (self::mayConnect((int) $row->user_id) == false) {
			throw new Exception('unauthorized_client: this account cannot use the back office with an app.');
		}

		return self::issueTokens((int) $row->id, $hash);
	}

	/**
	 * @param int         $id
	 * @param string|null $usedHash The refresh token this renews
	 * @return array
	 * @throws Exception
	 */
	protected static function issueTokens($id, $usedHash) {

		$access = self::ACCESS_PREFIX.ConfigboxApiTokenHelper::randomUrlToken(32);
		$refresh = self::REFRESH_PREFIX.ConfigboxApiTokenHelper::randomUrlToken(32);
		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("
			UPDATE `#__cbx_assistant_app`
			SET `access_hash` = :access, `access_expires_at` = :accessUntil, `refresh_hash` = :refresh, `refresh_expires_at` = :refreshUntil, `used_refresh_hash` = :used
			WHERE `id` = :id AND `ended_at` IS NULL AND ".($usedHash === null ? "`refresh_hash` IS NULL" : "`refresh_hash` = :current"), array_merge(array(
			'access'       => self::hash($access),
			'accessUntil'  => self::utc(self::ACCESS_TTL),
			'refresh'      => self::hash($refresh),
			'refreshUntil' => self::utc(self::REFRESH_TTL),
			'used'         => $usedHash,
			'id'           => (int) $id,
		), $usedHash === null ? array() : array('current' => $usedHash)));
		$db->query();

		if ((int) $db->getAffectedRows() !== 1) {
			throw new Exception('invalid_grant: the refresh token has already been used.');
		}

		return array(
			'access_token'  => $access,
			'token_type'    => 'Bearer',
			'expires_in'    => self::ACCESS_TTL,
			'refresh_token' => $refresh,
		);
	}

	// ---- A call --------------------------------------------------------------------------------------------------

	/**
	 * Opens a request with an app's token: from here on it works as the administrator, for this request.
	 *
	 * @param string $token
	 * @return object|null The connection; null when the token or the account behind it does not count (any more)
	 */
	public static function open($token) {

		if (strpos((string) $token, self::ACCESS_PREFIX) !== 0) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_assistant_app` WHERE `access_hash` = ? AND `access_expires_at` >= ? AND `ended_at` IS NULL", array(self::hash($token), self::utc()));
		$connection = $db->loadObject();

		if (!$connection || self::mayConnect((int) $connection->user_id) == false) {
			return null;
		}

		KenedoPlatform::p()->actAsUser((int) $connection->user_id);
		ConfigboxCommerce2ManagerScope::forget();
		ConfigboxBackOfficePermissions::forget();

		if (ConfigboxCommerce2ManagerScope::isRestricted()) {
			return null;
		}

		$db->setPreparedQuery("UPDATE `#__cbx_assistant_app` SET `last_used_at` = ? WHERE `id` = ?", array(self::utc(), (int) $connection->id));
		$db->query();

		self::$current = $connection;

		return $connection;
	}

	/** @return object|null The connection this request works for, null in the panel and everywhere else */
	public static function getCurrent() {
		return self::$current;
	}

	/** @return bool */
	public static function isActive() {
		return self::$current !== null;
	}

	/**
	 * What of the store's records the administrator may touch: a screen the account may not open closes its entity too.
	 *
	 * @param array $entities ConfigboxMcpHelper::getAllEntities()
	 * @return array The same, cut
	 */
	public static function filterEntities(array $entities) {

		foreach (array_keys($entities) as $entity) {

			$controller = ConfigboxBackOfficeMap::getControllerForEntity($entity);

			// Without a screen of its own nobody can say who may see it: only who may change the settings
			$isOpen = ($controller !== '') ? ConfigboxBackOfficePermissions::mayOpenController($controller) : ConfigboxBackOfficePermissions::canEditSettings();

			if ($isOpen) {
				continue;
			}

			if (in_array($controller, self::READABLE_CONTROLLERS, true)) {
				$entities[$entity]['writable'] = false;
				continue;
			}

			unset($entities[$entity]);
		}

		return $entities;
	}

	/**
	 * An address the app can send files to for the administrator it works for: the app reads them from the
	 * administrator's computer, and a file does not fit into a tool call.
	 *
	 * @return array{url: string, validMinutes: int}
	 */
	public static function createUploadAddress() {

		$secret = ConfigboxApiTokenHelper::randomUrlToken(32);
		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("INSERT INTO `#__cbx_assistant_app_request` (`request_hash`, `request`, `user_id`, `expires_at`) VALUES (?, ?, ?, ?)",
			array(self::hash($secret), json_encode(array('upload' => (int) self::$current->id)), (int) self::$current->user_id, self::utc(self::REQUEST_TTL)));
		$db->query();

		return array('url' => ConfigboxOauthHelper::getIssuer().'/cbx-api/backoffice/upload?t='.$secret, 'validMinutes' => self::REQUEST_TTL / 60);
	}

	/**
	 * Opens a request at an upload address: it works as the administrator the address was made for.
	 *
	 * @param string $secret
	 * @return bool
	 */
	public static function openUpload($secret) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT `user_id`, `request` FROM `#__cbx_assistant_app_request`
			WHERE `request_hash` = ? AND `expires_at` >= ? AND `user_id` IS NOT NULL AND `code_hash` IS NULL", array(self::hash($secret), self::utc()));
		$row = $db->loadObject();
		$request = $row ? json_decode((string) $row->request, true) : null;

		// Ended meanwhile: the address is worth nothing any more
		if (empty($request['upload']) || self::isConnection((int) $request['upload'], (int) $row->user_id) == false || self::mayConnect((int) $row->user_id) == false) {
			return false;
		}

		KenedoPlatform::p()->actAsUser((int) $row->user_id);
		ConfigboxCommerce2ManagerScope::forget();
		ConfigboxBackOfficePermissions::forget();

		return true;
	}

	/**
	 * @param int $connectionId
	 * @param int $conversationId
	 */
	public static function setConversation($connectionId, $conversationId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_assistant_app` SET `conversation_id` = ? WHERE `id` = ?", array((int) $conversationId, (int) $connectionId));
		$db->query();
	}

	// ---- What the administrator does with it ---------------------------------------------------------------------

	/**
	 * @param int $userId
	 * @return object[] The administrator's connected apps, the one used last first
	 */
	public static function getConnections($userId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT `id`, `client_name`, `conversation_id`, `created_at`, `last_used_at`, `paused_at`
			FROM `#__cbx_assistant_app`
			WHERE `user_id` = ? AND `ended_at` IS NULL AND `refresh_expires_at` >= ?
			ORDER BY COALESCE(`last_used_at`, `created_at`) DESC, `id` DESC", array((int) $userId, self::utc()));
		return (array) $db->loadObjectList();
	}

	/**
	 * Everybody's connected apps, for the settings.
	 *
	 * @return object[] As getConnections(), with user_id, user_name and is_working
	 */
	public static function getAllConnections() {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT `id`, `user_id`, `client_name`, `created_at`, `last_used_at`, `paused_at`
			FROM `#__cbx_assistant_app`
			WHERE `ended_at` IS NULL AND `refresh_expires_at` >= ?
			ORDER BY COALESCE(`last_used_at`, `created_at`) DESC, `id` DESC", array(self::utc()));
		$connections = (array) $db->loadObjectList();

		foreach ($connections as $connection) {
			$account = ConfigboxBackOfficeAccounts::getAccount((int) $connection->user_id);
			$connection->user_name = $account ? (string) $account->name : '';
			$connection->is_working = self::isWorking($connection);
		}

		return $connections;
	}

	/**
	 * What the browser gets to know of an administrator's apps.
	 *
	 * @param object[] $connections
	 * @return array[] id, name, isPaused, isWorking
	 */
	public static function describeConnections($connections) {

		$apps = array();

		foreach ($connections as $connection) {
			$apps[] = array(
				'id'        => (int) $connection->id,
				'name'      => (string) $connection->client_name,
				'isPaused'  => !empty($connection->paused_at),
				'isWorking' => self::isWorking($connection),
			);
		}

		return $apps;
	}

	/**
	 * @param object $connection A row with last_used_at and paused_at
	 * @return bool Whether the app did something a moment ago
	 */
	public static function isWorking($connection) {
		return empty($connection->paused_at) && !empty($connection->last_used_at)
			&& strtotime($connection->last_used_at.' UTC') >= time() - ConfigboxAssistantAppTools::WORKING_SECONDS;
	}

	/**
	 * @param int $userId
	 * @return bool Whether the administrator has an app connected that may work
	 */
	public static function hasConnection($userId) {
		return self::isAllowed() && count(self::getConnections($userId)) > 0;
	}

	/**
	 * @param int  $id
	 * @param int|null $userId Whose app it has to be, null for anybody's
	 * @param bool $isPaused A paused app is refused until the administrator lets it go on
	 * @return bool
	 */
	public static function setPaused($id, $userId, $isPaused) {

		if (self::isConnection($id, $userId) == false) {
			return false;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_assistant_app` SET `paused_at` = ? WHERE `id` = ? AND `ended_at` IS NULL",
			array($isPaused ? self::utc() : null, (int) $id));
		$db->query();
		return true;
	}

	/**
	 * Ends a connection.
	 *
	 * @param int      $id
	 * @param int|null $userId Whose app it has to be, null for anybody's
	 * @return bool
	 */
	public static function disconnect($id, $userId) {

		if (self::isConnection($id, $userId) == false) {
			return false;
		}

		self::end($id);
		KLog::log('Back-office user '.(int) ConfigboxBackOfficeAccounts::getCurrentUserId().' ended the app connection '.(int) $id.'.', 'authorization');

		return true;
	}

	/** @param int $id */
	protected static function end($id) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_assistant_app` SET `ended_at` = ?, `access_hash` = NULL, `refresh_hash` = NULL WHERE `id` = ? AND `ended_at` IS NULL", array(self::utc(), (int) $id));
		$db->query();
		KenedoObserver::triggerEvent('onAfterDisconnectAssistantApp', array((int) $id));
	}

	/**
	 * @param int      $id
	 * @param int|null $userId null for anybody's
	 * @return bool
	 */
	protected static function isConnection($id, $userId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `user_id` FROM `#__cbx_assistant_app` WHERE `id` = ? AND `ended_at` IS NULL", array((int) $id));
		$owner = (int) $db->loadResult();
		return $owner > 0 && ($userId === null || $owner === (int) $userId);
	}

	/**
	 * @param string $secret
	 * @return string
	 */
	protected static function hash($secret) {
		return hash('sha256', (string) $secret);
	}

	/**
	 * @param int $offset Seconds from now
	 * @return string
	 */
	protected static function utc($offset = 0) {
		return gmdate('Y-m-d H:i:s', time() + $offset);
	}

}
