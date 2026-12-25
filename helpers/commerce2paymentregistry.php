<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2PaymentProviderRegistry — discovers and resolves pluggable payment providers.
 *
 * Providers are folders under `payment_providers/<key>/` in the component, with a customization-dir override
 * (`getDirCustomization().'/payment_providers'`) winning over the default — the same two-dir merge the legacy
 * ConfigboxPspHelper uses for psp_connectors. Each folder has a `provider.php` defining a class that
 * implements Commerce2PaymentProvider.
 *
 * The one place a provider KEY is turned into an object. The key is sanitized against path traversal before
 * it ever builds a filesystem path (the legacy guard: strip '/', '\', '..', DIRECTORY_SEPARATOR) — the key
 * can come from the DB or a request, so this is a security boundary, not a convenience.
 *
 * @see Commerce2PaymentProvider
 * @see docs/cb4-specs/com_configbox_commerce2_payment_plan.md
 */
class Commerce2PaymentProviderRegistry {

	/** @var Commerce2PaymentProvider[] per-request cache, keyed by sanitized provider key */
	protected static $cache = array();

	protected static function getDefaultDir() {
		return KenedoPlatform::p()->getComponentDir('com_configbox').'/payment_providers';
	}

	protected static function getCustomDir() {
		return KenedoPlatform::p()->getDirCustomization().'/payment_providers';
	}

	/**
	 * Sanitize a provider key so it can never escape the payment_providers dir. Mirrors the legacy connector
	 * sanitization; also lowercases + whitelists to [a-z0-9_] so the folder/class derivation is deterministic.
	 *
	 * @param string $key
	 * @return string the safe key, or '' if nothing valid remains
	 */
	public static function sanitizeKey($key) {
		$key = (string) $key;
		$key = str_replace(array('/', '\\', '..', DIRECTORY_SEPARATOR), '', $key);
		$key = strtolower($key);
		$key = preg_replace('/[^a-z0-9_]/', '', $key);
		return $key;
	}

	/**
	 * All available provider keys (folders), default + custom merged, natural-case sorted. This is the set an
	 * operator can enable in the admin — NOT the set currently enabled (that is cbx_payment_provider rows).
	 *
	 * @return string[]
	 */
	public static function getProviderKeys() {
		$default = KenedoFileHelper::getFolders(self::getDefaultDir());
		$custom  = KenedoFileHelper::getFolders(self::getCustomDir());
		$keys = array_unique(array_merge($default ? $default : array(), $custom ? $custom : array()));
		natcasesort($keys);
		return array_values($keys);
	}

	/**
	 * Resolve a provider key to its instance (cached). Custom dir wins over default. Returns null (and logs)
	 * if the key is invalid, the file is missing, the class is absent, or the class does not implement the
	 * interface — callers must handle null (a mis-typed/removed provider must not fatal a checkout).
	 *
	 * @param string $key
	 * @return Commerce2PaymentProvider|null
	 */
	public static function getProvider($key) {

		$key = self::sanitizeKey($key);
		if ($key === '') {
			return null;
		}
		if (isset(self::$cache[$key])) {
			return self::$cache[$key];
		}

		$folder = self::getProviderFolder($key);
		$file = $folder.'/provider.php';
		// No folder at all: not a CBX provider - an order the host's checkout took keeps the host's payment code
		// (Magento's `checkmo`, a WooCommerce gateway), and agent and PunchOut orders on such a host ask with it.
		// Nothing is wrong there, so nothing is logged as an error. A folder without provider.php is a broken one.
		if (!is_dir($folder)) {
			KLog::log('"'.$key.'" is not a Commerce 2 payment provider (no folder) - a payment method of the host, most likely.', 'debug');
			return null;
		}
		if (!is_file($file)) {
			KLog::log('Commerce 2 payment provider "'.$key.'" has no provider.php ("'.$file.'").', 'error');
			return null;
		}

		require_once($file);

		// Derive the class name from the key: commerce2 provider<Key> -> Commerce2Provider<Ucfirst>.
		$className = 'Commerce2Provider'.ucfirst($key);
		if (class_exists($className) == false) {
			KLog::log('Commerce 2 payment provider class "'.$className.'" not found for key "'.$key.'".', 'error');
			return null;
		}

		$instance = new $className();
		if (($instance instanceof Commerce2PaymentProvider) == false) {
			KLog::log('Commerce 2 payment provider class "'.$className.'" does not implement Commerce2PaymentProvider.', 'error');
			return null;
		}

		self::$cache[$key] = $instance;
		return $instance;
	}

	/**
	 * The full filesystem folder for a provider key (custom dir wins). Key is sanitized here too, so this is
	 * safe to call with a raw value.
	 *
	 * @param string $key
	 * @return string
	 */
	public static function getProviderFolder($key) {
		$key = self::sanitizeKey($key);
		$custom = self::getCustomDir().'/'.$key;
		if (is_dir($custom)) {
			return $custom;
		}
		return self::getDefaultDir().'/'.$key;
	}

	/** Clear the per-request instance cache (used by tests). */
	public static function flushCache() {
		self::$cache = array();
	}

}
