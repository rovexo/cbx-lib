<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxRateLimitHelper — a fixed-window request counter for the endpoints that answer callers
 * the store did not introduce: the token-less catalogue tier of the MCP endpoint, OAuth client
 * registration and the token endpoint, and PunchOut setup.
 *
 * WHY HERE AND NOT "IN THE WEB SERVER". A store runs on whatever host its owner has, and most of
 * them cannot configure nginx. A limit that exists only where an operator set one up does not exist
 * for most installs - and these endpoints went live to the open internet the day the store did.
 *
 * Fixed windows in one table (`#__cbx_rate_limits`: bucket, window_start, hits), one
 * INSERT ... ON DUPLICATE KEY UPDATE per request. A fixed window lets a burst of twice the limit
 * straddle a boundary; that is fine for what this is for (keeping a crawler from costing the store
 * its database), and it is one statement instead of a read-modify-write that races.
 *
 * The limits are system variables, so a store changes one without a code change:
 *   rate_limit_<name> = "<hits>/<seconds>"   e.g. rate_limit_mcp_public = "120/60";  "0" switches it off
 *
 * @see ConfigboxControllerApiv1::mcp()
 */
class ConfigboxRateLimitHelper {

	/** name => array(hits, seconds). What a store that set nothing gets. */
	const DEFAULTS = array(
		'mcp_public'     => array(60, 60),    // token-less catalogue reads, per address
		'mcp_token'      => array(600, 60),   // an authenticated connection, per token
		'customer_key'   => array(120, 60),   // a customer's own API key (ConfigboxCustomerApiKeys), per key, every endpoint
		'oauth_register' => array(10, 3600),  // dynamic client registration, per address
		'oauth_token'    => array(60, 60),    // the token endpoint, per address
		'punchout_setup' => array(30, 60),    // PunchOut session setup, per address
		'catalog_feed'   => array(30, 60),    // the public product feed, per address
		'invitation'     => array(30, 600),   // an invitation's landing page (opening and accepting), per address
		'signin'         => array(300, 600),  // sign-in attempts with a password or a passkey, per address (generous: offices share one address)
		'staff_signin'   => array(20, 900),   // passwords of the staff sign-in on the website, per user name
		'signin_second_step' => array(10, 900), // codes and passkeys of the second sign-in step, per account
		'locator_search' => array(60, 300),   // the dealer locator's postal code and location lookups, per address
		'locator_contact' => array(5, 3600),  // messages to sales partners from the dealer locator, per address
		'guest_account'  => array(30, 3600),  // accounts made for visitors at the checkout or a quote request, per address
		'guest_check'    => array(60, 600),   // "does this address have an account" at the checkout, per address
		'review'         => array(5, 3600),   // product reviews written on the storefront, per address
		'tracking'       => array(300, 60),   // events the storefront reports for conversion tracking, per address (offices share one)
		'visualization'  => array(120, 60),   // generated images that have to be made, per address
		'configuration_link' => array(60, 600), // links made for a configuration, per address
		'configuration_link_open' => array(120, 60), // short links opened, per address (against trying out codes)
		'webmcp'         => array(120, 60),   // calls of the assistant in the visitor's browser, per configuration
		'data_export'    => array(3, 3600),   // "Download my data" in the customer's account, per customer
	);

	/** How long counters are kept before prune() removes them, in seconds. */
	const KEEP_SECONDS = 7200;

	/**
	 * Count this request and say whether it is still within the limit.
	 *
	 * @param string $name    One of DEFAULTS' keys (or a custom name with its own system variable).
	 * @param string $subject Who is counted - an address, a token id. '' = the caller's address.
	 * @return array allowed (bool), limit (int), remaining (int), retryAfter (int seconds, 0 when allowed)
	 */
	public static function hit($name, $subject = '') {

		list($limit, $seconds) = self::getLimit($name);

		if ($limit <= 0 || $seconds <= 0) {
			return array('allowed' => true, 'limit' => 0, 'remaining' => 0, 'retryAfter' => 0);
		}

		$subject = ($subject === '') ? self::getClientAddress() : (string) $subject;
		$now = time();
		$windowStart = $now - ($now % $seconds);

		// The subject is hashed: an address is personal data, and a counter does not need to read it back.
		$bucket = mb_substr($name, 0, 40).':'.substr(hash('sha256', $subject), 0, 40);

		$db = KenedoPlatform::getDb();

		try {

			$db->setQuery("INSERT INTO `#__cbx_rate_limits` (`bucket`, `window_start`, `hits`)
				VALUES ('".$db->getEscaped($bucket)."', ".(int) $windowStart.", 1)
				ON DUPLICATE KEY UPDATE `hits` = `hits` + 1");
			$db->query();

			$db->setQuery("SELECT `hits` FROM `#__cbx_rate_limits` WHERE `bucket` = '".$db->getEscaped($bucket)."' AND `window_start` = ".(int) $windowStart);
			$hits = (int) $db->loadResult();

			// Housekeeping rides along on roughly one request in two hundred.
			if (mt_rand(1, 200) === 1) {
				self::prune();
			}

		}
		catch (Exception $e) {
			// A limiter that cannot count must not take the endpoint down with it.
			KLog::log('Rate limit counter failed for "'.$name.'": '.$e->getMessage(), 'error');
			return array('allowed' => true, 'limit' => $limit, 'remaining' => $limit, 'retryAfter' => 0);
		}

		$allowed = ($hits <= $limit);

		return array(
			'allowed'    => $allowed,
			'limit'      => $limit,
			'remaining'  => max(0, $limit - $hits),
			'retryAfter' => $allowed ? 0 : max(1, $windowStart + $seconds - $now),
		);
	}

	/**
	 * @param string $name
	 * @return int[] array(hits, seconds); array(0, 0) when switched off.
	 */
	public static function getLimit($name) {

		$stored = trim((string) ConfigboxSystemVars::getVar('rate_limit_'.$name));

		if ($stored === '0') {
			return array(0, 0);
		}

		if (preg_match('#^(\d+)\s*/\s*(\d+)$#', $stored, $match)) {
			return array((int) $match[1], (int) $match[2]);
		}

		return isset(self::DEFAULTS[$name]) ? self::DEFAULTS[$name] : array(0, 0);
	}

	/**
	 * Forget one subject's counters (e.g. after staff reset an account's sign-in security).
	 *
	 * @param string $name
	 * @param string $subject As given to hit()
	 */
	public static function reset($name, $subject) {
		$bucket = mb_substr($name, 0, 40).':'.substr(hash('sha256', (string) $subject), 0, 40);
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("DELETE FROM `#__cbx_rate_limits` WHERE `bucket` = :bucket", array('bucket' => $bucket));
		$db->query();
	}

	/** Remove counters nobody will read again. */
	public static function prune() {

		$db = KenedoPlatform::getDb();
		$db->setQuery("DELETE FROM `#__cbx_rate_limits` WHERE `window_start` < ".(int) (time() - self::KEEP_SECONDS));
		$db->query();
	}

	/**
	 * The caller's address, as the web server saw it.
	 *
	 * REMOTE_ADDR only. X-Forwarded-For is whatever the caller typed unless a trusted proxy set it,
	 * and a limiter keyed on a header the caller controls limits nobody. A store behind a proxy
	 * configures the proxy to pass the real address as REMOTE_ADDR (nginx `real_ip`, Apache
	 * `mod_remoteip`) - which is also what its access log needs.
	 *
	 * @return string
	 */
	public static function getClientAddress() {
		return isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : 'cli';
	}

}
