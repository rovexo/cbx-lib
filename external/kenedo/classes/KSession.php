<?php
/**
 * ConfigBox's own session: one row per visitor in `#__configbox_session`, the whole session serialized
 * into its `data` column, found again through the `cb_...` cookie.
 *
 * HOW CONCURRENT REQUESTS ARE KEPT FROM LOSING EACH OTHER'S WRITES. A request loads the row on its first
 * get()/set()/delete() and works on its own copy in self::$data; nothing is locked while it runs, so
 * any number of requests on one session run side by side (the configurator, embeds and the advisor all
 * fire parallel XHRs, and one slow request must never queue the visitor's other tabs behind it).
 *
 * What makes that safe is how the copy goes back. onShutdown() does NOT store its copy - a request that
 * loaded the session before a login and finished after it would put its pre-login copy back and the
 * `user_id` would be gone (that was the bug: the last request to finish won the entire blob). Instead
 * it works out what THIS request changed - key by key, against the row as it was loaded - reads the
 * row as it is NOW, applies only those changes to it and stores the result, guarded by a
 * compare-and-swap on the row's content so that two requests finishing in the same instant cannot
 * interleave between the read and the write (the loser of that race reads again and re-applies).
 *
 * The unit is one key in one context. Two requests changing DIFFERENT keys both keep their change;
 * two requests changing the SAME key resolve to whichever finishes last, as before. Changes are found
 * by comparing values, not by watching set(), so writing self::$data directly, or mutating an object
 * that get() handed out, is picked up just the same.
 *
 * No request-long lock, on purpose - see acquireLock().
 *
 * EXPIRY. A session not used for self::$maxAge seconds is over. That is decided when a session is
 * LOADED - a row found expired is replaced by an empty one on the spot - so it is exact and does not
 * depend on anything having cleaned up. Removing the rows nobody comes back for is housekeeping, and
 * runs on one request in self::$purgeEveryNthRequest (see purgeExpiredSessions()). It used to be a
 * DELETE on every request, as the only thing standing between a visitor and an expired session.
 *
 * Likewise `updated`: a request that changed nothing does not write "still alive" on every page view,
 * only once the row's stamp is older than self::$keepAliveInterval - so browsing costs this table one
 * SELECT per request instead of a DELETE, a SELECT and an UPDATE.
 */
class KSession {

	static $data = array();
	static $instance;
	static protected $sessionName;
	static protected $sessionId;
	static protected $maxAge = 86400;
	static protected $lockName = '';

	static $lockIsAcquired = NULL;

	/**
	 * @var string|null The row's `data` exactly as this request loaded it - what onShutdown() compares
	 * against to learn what the request changed. NULL as long as no session row was loaded (nothing
	 * touched the session yet, the session got terminated or the session table is not there yet).
	 */
	static protected $loadedData = NULL;

	/**
	 * @var bool onShutdown() gets registered once per request, however often the session starts
	 * (terminateSession() makes it start a second time).
	 */
	static protected $shutdownIsRegistered = false;

	/**
	 * @var int How often onShutdown() re-reads the row and re-applies its changes when another request
	 * stored in between. Each miss means some other request DID get its write in, so running out takes
	 * that many competing writes within a few milliseconds.
	 */
	static protected $maxStoreAttempts = 10;

	/**
	 * @var int The row's `updated` as this request loaded it (0 for none)
	 */
	static protected $loadedUpdated = 0;

	/**
	 * @var int Seconds. A request that did not change the session refreshes the row's `updated` only if
	 * the stamp is older than this. Has to stay far below self::$maxAge: a session can be taken for up
	 * to this much older than it is.
	 */
	static protected $keepAliveInterval = 300;

	/** @var string|null The session id this request sent the cookie for (it is sent once per request) */
	static protected $cookieSentFor = null;

	/**
	 * @var int Expired rows get removed on (on average) one request in this many. 1 for every request,
	 * 0 for never (when a cron job calls purgeExpiredSessions() instead).
	 */
	static protected $purgeEveryNthRequest = 100;

	protected function __construct() {
		if (self::$shutdownIsRegistered == false) {
			register_shutdown_function(array('KSession', 'onShutdown'));
			self::$shutdownIsRegistered = true;
		}
		self::onStartup();
	}

	/**
	 * Returns the value for given key
	 * @param string $key
	 * @param mixed $fallback Value to return if no value for key was found
	 * @param string $context Name space (optional)
	 * @return mixed|null
	 */
	static function get($key, $fallback = NULL, $context = 'default') {
		if (!self::$instance) {
			self::$instance = new KSession();
		}

		if (isset(self::$data[$context][$key])) {
			return self::$data[$context][$key];
		}
		else {
			return $fallback;
		}
	}

	/**
	 * Returns all session data
	 * @return array
	 */
	static function getProperties() {
		if (!self::$instance) {
			self::$instance = new KSession();
		}

		return isset(self::$data) ? self::$data : array();
	}

	/**
	 * Sets a value in session
	 * @param string $key Key to store value for
	 * @param mixed $value Value to store
	 * @param string $context Namespace (optional)
	 */
	static function set($key, $value, $context = 'default') {
		if (!self::$instance) {
			self::$instance = new KSession();
		}

		self::$data[$context][$key] = $value;
	}

	/**
	 * Deletes the value for given key
	 * @param string $key Key to delete
	 * @param string $context Namespace (optional)
	 */
	static function delete($key, $context = 'default') {
		if (!self::$instance) {
			self::$instance = new KSession();
		}

		if (isset(self::$data[$context][$key])) {
			unset(self::$data[$context][$key]);
		}
	}

	/**
	 * Resets all data in session. That is all data this request knows about: keys another request adds
	 * while this one runs are not this request's to drop, and stay.
	 */
	static function reset() {
		if (!self::$instance) {
			self::$instance = new KSession();
		}
		self::$data = array();
	}

	/**
	 * Terminates the session (also expires the session cookie).
	 *
	 * The session is gone afterwards, for this request as well: onShutdown() stores nothing for it, and
	 * the next get()/set()/delete() starts a new one - new id, new cookie, new row. (It used to keep the
	 * dead session's instance around, so anything set() after a terminate went into a row that was
	 * already deleted and was silently lost.)
	 *
	 * A request on the same session that is still running elsewhere finds the row gone when it finishes
	 * and stores nothing either - a logout is not undone by a slow request that started before it.
	 *
	 * @return bool
	 */
	static function terminateSession() {

		self::$data = array();

		$sessionName = self::getSessionName();
		$sessionId = self::$sessionId;

		if (!$sessionId) {
			self::onStartup();
			$sessionId = self::$sessionId;
		}

		unset($_COOKIE[$sessionName]);

		// Make the cookie expire
		if (version_compare(phpversion(), '7.3', '>=')) {

			setcookie(self::$sessionName, self::$sessionId, array(
				'expires'=>time() - 10000,
				'path'=>'/',
				'domain'=>'',
				'secure'=>KenedoPlatform::p()->requestUsesHttps(),
				'httponly'=>true,
				'samesite'=> KenedoPlatform::p()->requestUsesHttps() ? 'None' : 'Lax',
			));

		}
		else {
			$sameSiteTrick = KenedoPlatform::p()->requestUsesHttps() ? '/;SameSite=None' : '/;SameSite=Lax';
			setcookie(self::$sessionName, self::$sessionId, time() - 10000, $sameSiteTrick, '', KenedoPlatform::p()->requestUsesHttps(), true);
		}

		// Forget the session, so nothing gets stored for it at shutdown and the next use starts a new one
		self::$instance = NULL;
		self::$sessionId = NULL;
		self::$loadedData = NULL;
		self::$data = array();

		try {
			$db = KenedoPlatform::getDb();
			$query = "DELETE FROM `#__configbox_session` WHERE `id` = '".$db->getEscaped($sessionId)."'";
			$db->setQuery($query);
			$db->query();
		}
		catch (Exception $e) {
			return false;
		}

		return true;

	}

	/**
	 * Sends the session cookie, valid for the session's lifetime from now.
	 *
	 * LIFETIME. A session ends after self::$maxAge seconds without a request (one day); the row is refused
	 * after that and nothing can be continued with the id - the cart of a visitor who is not signed in,
	 * the sign-in itself and every other session value are gone with it. The cookie used to be set for a
	 * YEAR on the first request and never renewed, so it outlived its session 364 times over and only
	 * served to recognise the browser. Now it lasts as long as the session can (maxAge plus the keep-alive
	 * interval, because the row's stamp is refreshed at most that often) and is renewed whenever the row's
	 * stamp is (onStartup()). Nothing reads the cookie for anything but loading the session: carts of
	 * signed-in customers belong to their account, not to the cookie. It is strictly necessary (HttpOnly,
	 * no tracking), so it needs no consent; the GDPR guide's cookie list names it.
	 */
	protected static function sendCookie() {

		self::$cookieSentFor = self::$sessionId;

		$expiry = time() + self::$maxAge + self::$keepAliveInterval;

		setcookie(self::$sessionName, self::$sessionId, array(
			'expires'=>$expiry,
			'path'=>'/',
			'domain'=>'',
			'secure'=>KenedoPlatform::p()->requestUsesHttps(),
			'httponly'=>true,
			'samesite'=> KenedoPlatform::p()->requestUsesHttps() ? 'None' : 'Lax',
		));

	}

	/**
	 * @return int Seconds the session cookie is valid for after the request that last renewed it
	 */
	public static function getCookieLifetime() {
		return self::$maxAge + self::$keepAliveInterval;
	}

	/**
	 * @return string Session name to use
	 */
	public static function getSessionName() {
		$sessionName = 'cb_'.md5(__FILE__);
		return $sessionName;
	}

	public static function onStartup() {

		// Get session name
		self::$sessionName = self::getSessionName();

		// Get or create the session id
		if (!empty($_COOKIE[self::$sessionName])) {
			// Checks the cookie's value. It used to test self::$sessionId - before the cookie was copied
			// into it - so it could never see the value it was written for. Not being a string covers
			// a cookie sent as `cb_...[]=x`, which PHP hands over as an array.
			if (is_string($_COOKIE[self::$sessionName]) == false || $_COOKIE[self::$sessionName] == '1') {
				throw new Exception('Session ID is invalid. Please delete the session cookie and try again.', 1);
			}
			self::$sessionId = $_COOKIE[self::$sessionName];
		}
		else {

			self::$sessionId = uniqid(md5(microtime()),true);

			// The answer is out and there is no cookie: nobody can come back to this session - a background job
			// the host runs after answering (wp-cron.php). It lives for this request only, without a row.
			if (headers_sent() && php_sapi_name() !== 'cli') {
				self::$data = array();
				self::$loadedData = NULL;
				return;
			}

			self::sendCookie();

		}

		$db = KenedoPlatform::getDb();

		// Load the current session entry
		try {
			$query = "SELECT * FROM `#__configbox_session` WHERE `id` = '".$db->getEscaped(self::$sessionId)."'";
			$db->setQuery($query);
			$record = $db->loadAssoc();
		}
		catch (Exception $e) {
			// In case CB is currently being installed and a session get/set triggered startup, we won't have the
			// session table yet. In that case we skip session setup
			self::$data = array();
			self::$loadedData = NULL;
			return;
		}

		// An expired session is over, whether or not the purge got to its row yet. The row goes right
		// here (the condition keeps a row that another request renewed this instant), and the session
		// starts over under the id the visitor's cookie holds anyway.
		if ($record && $record['updated'] < time() - self::$maxAge) {
			$query = "DELETE FROM `#__configbox_session` WHERE `id` = '".$db->getEscaped(self::$sessionId)."' AND `updated` < ".intval(time() - self::$maxAge);
			$db->setQuery($query);
			$db->query();
			$record = NULL;
		}

		self::$loadedUpdated = ($record) ? (int) $record['updated'] : time();

		// THE COOKIE SLIDES WITH THE ROW. When this request is the one that refreshes the row's stamp
		// (keep-alive, see storeChanges()), the cookie gets the same new lease - so it ends when the
		// session does, a day after the last visit, and not a year after the first.
		// A cookie whose session was over (a new row starts under its id below) gets a new lease as well -
		// which also replaces the one-year cookies of earlier versions on the visitor's next session.
		if (!headers_sent() && self::$cookieSentFor !== self::$sessionId && (!$record || $record['updated'] < time() - self::$keepAliveInterval)) {
			self::sendCookie();
		}

		if (!$record) {
			// Either init if there is none..
			$ip = ConfigboxLocationHelper::getClientIpV4Address();
			$userAgent = !empty($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : 'unknown';

			// IGNORE: two requests arriving together on a cookie whose row is gone (expired, say) both
			// get here, and the second one's INSERT must not die on the primary key.
			$query = "INSERT IGNORE INTO `#__configbox_session` (`id`, `data`, `ip_address`, `user_agent`, `updated`) VALUES ('".$db->getEscaped(self::$sessionId)."', '', '".$db->getEscaped($ip)."', '".$db->getEscaped($userAgent)."', '".(int)time()."' )";
			$db->setQuery($query);
			$db->query();

			self::$data = array();
			self::$loadedData = '';


		}
		else {
			// ..or unserialize existing data

			self::$loadedData = (string) $record['data'];

			if ($record['data'] == '') {
				self::$data = array();
			}
			else {

				$sessionData = unserialize($record['data']);

				if ($sessionData === false) {
					KLog::log('Could not unserialize session data. Serialized string was "'.$record['data'].'".', 'error');
					throw new Exception('Could not load session data. Corrupted data found');
				}
				else {
					self::$data = $sessionData;
				}

			}

		}

	}

	static public function onShutdown() {

		// Release any acquired locks
		if (self::lockIsAcquired() === true) {
			$success = self::releaseLock();
			// Log on problems
			if ($success == false) {
				$messageLog = 'An error occurred while releasing a lock. Lock name was "'.self::$lockName.'".';
				$messageFeedback = 'A database server error occurred during releasing a lock. See error and database log file for more information.';
				KLog::log($messageLog, 'db_error');
				KLog::log($messageLog, 'error', $messageFeedback);
			}
		}

		// Abort if CB got uninstalled in the runtime. Set in Joomla's uninstall procedure
		if (defined('CONFIGBOX_GOT_UNINSTALLED')) {
			return;
		}

		// Nothing to store if no session row was loaded: nothing touched the session, it got terminated
		// or the session table does not exist yet
		if (!self::$sessionId || self::$loadedData === NULL) {
			return;
		}

		try {
			self::storeChanges();
		}
		catch (Exception $e) {
			KLog::log('Could not store session record because of a DB error: "'.$e->getMessage().'".', 'error', 'Could not store session record.');
		}

		// Housekeeping, on a share of the requests - see the class comment
		if (self::$purgeEveryNthRequest > 0 && mt_rand(1, self::$purgeEveryNthRequest) == 1) {
			try {
				self::purgeExpiredSessions();
			}
			catch (Exception $e) {
				KLog::log('Could not remove expired session records because of a DB error: "'.$e->getMessage().'".', 'error');
			}
		}

	}

	/**
	 * Removes the rows of sessions that have expired. Nothing depends on it for correctness - an
	 * expired session is refused when it is loaded - it only keeps the table from growing with the
	 * sessions of visitors who never return. Called on a share of the requests by onShutdown(); can be
	 * called from a cron job instead.
	 *
	 * Deletes in limited batches, so that the first purge after a long gap (or on a big store) is not
	 * one statement holding locks on a hundred thousand rows; what is left goes with the next call.
	 *
	 * @param int $batchSize Rows to delete at most
	 * @return int Number of rows removed
	 * @throws Exception on DB errors
	 */
	static public function purgeExpiredSessions($batchSize = 5000) {

		$db = KenedoPlatform::getDb();
		$query = "DELETE FROM `#__configbox_session` WHERE `updated` < ".intval(time() - self::$maxAge)." LIMIT ".intval($batchSize);
		$db->setQuery($query);
		$db->query();

		return (int) $db->getAffectedRows();

	}

	/**
	 * Writes what this request changed into the session row - see the class comment for the why.
	 *
	 * Safe to call more than once: what got stored becomes the new baseline, so a second call only
	 * stores what changed since the first.
	 *
	 * @throws Exception on DB errors or if the session data cannot be serialized
	 */
	static protected function storeChanges() {

		$db = KenedoPlatform::getDb();
		$quotedId = "'".$db->getEscaped(self::$sessionId)."'";

		$changes = self::getChanges();

		// The common case, a request that only read: leave `data` alone, and say "still alive" only
		// once the row's stamp is getting old - not with a write on every page view
		if (count($changes['set']) == 0 && count($changes['delete']) == 0) {
			if (self::$loadedUpdated < time() - self::$keepAliveInterval) {
				$query = "UPDATE `#__configbox_session` SET `updated` = ".intval(time())." WHERE `id` = ".$quotedId;
				$db->setQuery($query);
				$db->query();
				self::$loadedUpdated = time();
			}
			return;
		}

		for ($attempt = 1; $attempt <= self::$maxStoreAttempts; $attempt++) {

			// The row as it is now. The hash is made by the DB server, so that the comparison in the
			// UPDATE below is the server comparing its own two answers - no matter what charset the
			// column and the connection have.
			$query = "SELECT `data`, MD5(`data`) AS `data_hash` FROM `#__configbox_session` WHERE `id` = ".$quotedId;
			$db->setQuery($query);
			$record = $db->loadAssoc();

			// Row gone: the session was terminated (or expired) while this request ran. A logout is not
			// to be undone by a request that started before it, so there is nothing to store.
			if (!$record) {
				return;
			}

			$currentData = self::unserializeData((string) $record['data']);
			$mergedData = self::applyChanges($currentData, $changes);
			$mergedString = self::serializeData($mergedData);

			// Another request stored the very same changes already
			if ($mergedString === (string) $record['data']) {
				$query = "UPDATE `#__configbox_session` SET `updated` = ".intval(time())." WHERE `id` = ".$quotedId;
				$db->setQuery($query);
				$db->query();
				self::$loadedData = self::serializeData(self::$data);
				return;
			}

			// Store, but only if the row still is what was just read. The last attempt drops the
			// condition: this request's changes on a row read a moment ago beat not storing them.
			$isLastAttempt = ($attempt == self::$maxStoreAttempts);

			$query = "UPDATE `#__configbox_session` SET `data` = '".$db->getEscaped($mergedString)."', `updated` = ".intval(time())." WHERE `id` = ".$quotedId;
			if ($isLastAttempt == false) {
				$query .= " AND MD5(`data`) = '".$db->getEscaped($record['data_hash'])."'";
			}
			$db->setQuery($query);
			$db->query();

			// `data` is different from what the row had, so a row counts as affected exactly when the
			// condition held
			if ($db->getAffectedRows() > 0) {
				self::$loadedData = self::serializeData(self::$data);
				return;
			}

			if ($isLastAttempt) {
				// No row affected without the condition: the row vanished between the read and the write
				return;
			}

		}

	}

	/**
	 * What this request did to the session, as the differences between self::$data and the row as it
	 * was loaded. Compares the serialized values, so it does not matter how a value got changed.
	 *
	 * @return array[] 'set' => [context][key] = value, 'delete' => [context][key] = true
	 * @throws Exception if the session data cannot be serialized
	 */
	static protected function getChanges() {

		$changes = array('set' => array(), 'delete' => array());

		$data = is_array(self::$data) ? self::$data : array();

		// Shortcut for the request that changed nothing
		if (self::serializeData($data) === self::$loadedData) {
			return $changes;
		}

		$loaded = self::unserializeData(self::$loadedData);

		foreach ($data as $context => $values) {
			foreach ((array) $values as $key => $value) {
				$isNew = (isset($loaded[$context]) == false || is_array($loaded[$context]) == false || array_key_exists($key, $loaded[$context]) == false);
				if ($isNew || serialize($value) !== serialize($loaded[$context][$key])) {
					$changes['set'][$context][$key] = $value;
				}
			}
		}

		foreach ($loaded as $context => $values) {
			foreach ((array) $values as $key => $value) {
				if (isset($data[$context]) == false || is_array($data[$context]) == false || array_key_exists($key, $data[$context]) == false) {
					$changes['delete'][$context][$key] = true;
				}
			}
		}

		return $changes;

	}

	/**
	 * @param array $data Session data to apply the changes to
	 * @param array[] $changes See getChanges()
	 * @return array $data with the changes applied
	 */
	static protected function applyChanges($data, $changes) {

		foreach ($changes['set'] as $context => $values) {
			if (isset($data[$context]) == false || is_array($data[$context]) == false) {
				$data[$context] = array();
			}
			foreach ($values as $key => $value) {
				$data[$context][$key] = $value;
			}
		}

		foreach ($changes['delete'] as $context => $keys) {
			if (isset($data[$context]) == false || is_array($data[$context]) == false) {
				continue;
			}
			foreach ($keys as $key => $unused) {
				unset($data[$context][$key]);
			}
			if (count($data[$context]) == 0) {
				unset($data[$context]);
			}
		}

		return $data;

	}

	/**
	 * @param array $data
	 * @return string What goes into the `data` column - the empty string for no data at all
	 * @throws Exception if serializing failed
	 */
	static protected function serializeData($data) {

		if (!$data) {
			return '';
		}

		$string = serialize($data);

		if ($string === false) {
			KLog::log('Serialization of session data did not work. Data was '.var_export($data, true).'".', 'error');
			throw new Exception('Could not serialize session data');
		}

		return $string;

	}

	/**
	 * @param string $string Content of the `data` column
	 * @return array Session data - empty if there is none or if it cannot be read
	 */
	static protected function unserializeData($string) {

		if ($string == '') {
			return array();
		}

		$data = unserialize($string);

		return is_array($data) ? $data : array();

	}

	public static function lockIsAcquired() {
		return (self::$lockIsAcquired == true);
	}

	/**
	 * Takes a per-session DB lock that makes other requests on the same session wait for this one.
	 *
	 * NOT USED BY THE SESSION ITSELF, AND NOT NEEDED FOR ITS CONSISTENCY. Nothing in core calls this;
	 * onShutdown() merges this request's changes into the row instead of holding a lock while the
	 * request runs (see the class comment). Do not "fix" lost session writes by calling it at
	 * startup: it turns every visitor's parallel requests into a queue, which is exactly what the
	 * releaseLock() calls in customization controllers were written to get out of.
	 *
	 * It stays for code that wants to serialize a critical section of its own per visitor.
	 * onShutdown() releases a lock that is still held.
	 *
	 * @return bool
	 */
	public static function acquireLock() {

		if (self::$lockIsAcquired == true) {
			return true;
		}

		// Note that since MySQL 5.7.5 lock names cannot be longer than 64 characters.
		// A bad lock name will lead to timeouts in typical circumstances.
		// Using 32 is for a safety margin in case a lot of escaping is needed
		self::$lockName = substr('lock_'.self::$sessionId, 0, 32);

		$db = KenedoPlatform::getDb();
		$query = "SELECT GET_LOCK('".$db->getEscaped(self::$lockName)."', 20)";
		$db->setQuery($query);
		$response = $db->loadResult();

		if ($response == '1') {
			KLog::log('Lock acquired ('.self::$lockName.')','debug');
			self::$lockIsAcquired = true;
			return true;
		}
		elseif ($response === '0') {
			$messageLog = 'Timeout on acquiring a lock. This happens when a website visitor makes multiple requests and the server cannot keep up handling them. Lock name was "'.self::$lockName.'".';
			KLog::log($messageLog, 'db_error');
			KLog::log($messageLog, 'error');
			return false;
		}
		elseif($response === NULL) {
			$messageLog = 'An error occurred while setting a lock. Lock name was "'.self::$lockName.'".';
			KLog::log($messageLog, 'db_error');
			KLog::log($messageLog, 'error');
			return false;
		}
		else {
			$messageLog = 'Unexpected response received. Response was '.var_export($response, true);
			KLog::log($messageLog, 'db_error');
			KLog::log($messageLog, 'error');
			return false;
		}

	}

	/**
	 * Releases the lock taken with acquireLock(). Does nothing (and returns true) if none is held -
	 * which is the normal case, see acquireLock() - so existing calls made "to let parallel requests
	 * through" are harmless and no longer necessary.
	 *
	 * @return bool
	 */
	public static function releaseLock() {

		if (self::$lockIsAcquired != true) {
			return true;
		}

		if (empty(self::$lockName)) {
			$message = 'releaseLock was called, but no lock name is defined.';
			KLog::log($message, 'error');
			return false;
		}

		$db = KenedoPlatform::getDb();
		$query = "SELECT RELEASE_LOCK('".$db->getEscaped(self::$lockName)."')";
		$db->setQuery($query);
		$response = $db->loadResult();

		if ($response == '1') {
			KLog::log('Lock released ('.self::$lockName.')','debug');
			self::$lockIsAcquired = false;
			return true;
		}
		elseif ($response === '0') {
			KLog::log('Tried to release lock, DB server states that the lock was not acquired in this thread. Lock name is "'.self::$lockName.'".', 'db_error');
			self::$lockIsAcquired = false;
			return false;
		}
		elseif ($response === NULL) {
			KLog::log('Tried to release lock, DB server states that the lock does not exist (if you see a preceding log entry containing RELEASE_LOCK, then that error has occurred.). Lock name is "'.self::$lockName.'".', 'db_error');
			self::$lockIsAcquired = false;
			return false;
		}
		else {
			$messageLog = 'Unexpected response received. Response was '.var_export($response, true);
			KLog::log($messageLog, 'db_error');
			KLog::log($messageLog, 'error');
			return false;
		}

	}

}
