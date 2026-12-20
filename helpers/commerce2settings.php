<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxCommerce2Settings — the single place that reads/writes the Commerce 2 KV store
 * (`#__cbx_commerce2_sysvar`, a simple (k, v) table).
 *
 * Its only non-counter key so far is `mode` — the eval→switch lifecycle flag whose values come from
 * ConfigboxCommerceEnums::commerceMode() (off | eval | live). Commerce 2 is a parallel, switchable subsystem
 * that shares nothing with the legacy cbcheckout flow, so everything about it — including whether its admin
 * screens and storefront paths are reachable at all — is gated on this flag. Default is 'off' (seeded by the
 * 3.6.0 migration), so the new system stays completely invisible until an operator switches it on.
 *
 * The document-number counter keys (number_seq_*) also live in this table but are managed directly by
 * Commerce2FreezeService::nextNumber() with an atomic UPDATE; they are intentionally NOT exposed here.
 *
 * @see docs/cb4-specs/com_configbox_commerce2_spec.md §7 (eval→switch lifecycle)
 */
class ConfigboxCommerce2Settings {

	/** Per-request cache of the whole KV so repeated getMode()/isEnabled() calls hit the DB once. */
	protected static $cache = null;

	/**
	 * The Commerce 2 lifecycle mode: 'off' (legacy only), 'eval' (new system live for evaluation alongside
	 * the old), or 'live' (switched over). Always returns a valid enum value — an unknown/NULL stored value
	 * degrades to 'off' so a corrupt row can never accidentally expose the new system.
	 *
	 * @return string One of the ConfigboxCommerceEnums::commerceMode() keys.
	 */
	public static function getMode() {

		$mode = self::get('mode', 'off');

		$valid = array_keys(ConfigboxCommerceEnums::commerceMode());
		if (!in_array($mode, $valid, true)) {
			return 'off';
		}

		return $mode;
	}

	/**
	 * Whether the Commerce 2 subsystem is active at all (mode is 'eval' or 'live'). This is the gate the admin
	 * menu and storefront entry points check before exposing anything Commerce-2.
	 *
	 * @return bool
	 */
	public static function isEnabled() {
		return self::getMode() !== 'off';
	}

	/**
	 * Whether Commerce 2 has been switched over as the live system (mode is 'live'). During 'eval' the new
	 * system is reachable for evaluation but the old flow is still the default checkout.
	 *
	 * @return bool
	 */
	public static function isLive() {
		return self::getMode() === 'live';
	}

	/**
	 * Whether the cart offers the classic flow's buttons (Save cart, Request quote, Checkout) besides the
	 * Commerce 2 one. Off: there is no Commerce 2, so yes. Live: no - the store has switched over. Eval: the
	 * store's choice (key `classic_cart_buttons`, default yes, set on the Commerce 2 switch screen), so a
	 * store can try the new checkout on its own - and a demo shows one way to check out, not two.
	 *
	 * @return bool
	 */
	public static function showsClassicCartButtons() {

		switch (self::getMode()) {
			case 'live':
				return false;
			case 'eval':
				return self::get('classic_cart_buttons', '1') !== '0';
			default:
				return true;
		}
	}

	/**
	 * Whether the host platform runs checkout (Magento): an accepted quote then goes into the host's
	 * cart instead of becoming a ConfigBox order here, and ConfigBox's checkout, payment and exit
	 * pages, its payment/checkout/invoice settings and the storefront order tools are not offered.
	 * Independent of the mode - a store can be live on Commerce 2 with the host owning checkout.
	 *
	 * @return bool
	 */
	public static function hostOwnsCheckout() {
		return (bool) KenedoPlatform::p()->hostOwnsCheckout();
	}

	/**
	 * Whether an AI agent's order becomes an order in the host shop by itself, where the host runs
	 * checkout (Magento): the store switched it on (`agent_host_orders`) AND chose a payment and a
	 * shipping method the platform still offers. Read with method_exists() by
	 * ConfigboxStorefrontCommerce::getHostFacts(); false where the host does not run checkout, and
	 * wherever the platform cannot place a host order (no placeHostOrderForQuote()).
	 *
	 * @return bool
	 */
	public static function agentsMayPlaceHostOrders() {

		// Asked for every quote a list shows (getAcceptBlocker()), and the answer asks the shop for its
		// carriers: once per request. set() of one of its keys clears it.
		return self::mayPlaceHostOrders('agent');
	}

	/**
	 * Whether a purchasing system's purchase order becomes an order in the host shop, where the host runs
	 * checkout: `punchout_host_orders` with its own payment and shipping method - as
	 * agentsMayPlaceHostOrders(), and independent of it.
	 *
	 * @return bool
	 */
	public static function purchaseOrdersBecomeHostOrders() {
		return self::mayPlaceHostOrders('punchout');
	}

	/** @var bool[] mayPlaceHostOrders() of this request, by origin */
	protected static $mayPlaceHostOrders = array();

	/**
	 * @param string $origin agent | punchout - the settings are named after it
	 * @return bool
	 */
	protected static function mayPlaceHostOrders($origin) {
		if (!isset(self::$mayPlaceHostOrders[$origin])) {
			self::$mayPlaceHostOrders[$origin] = self::readMayPlaceHostOrders($origin);
		}
		return self::$mayPlaceHostOrders[$origin];
	}

	/**
	 * @param string $origin
	 * @return bool
	 */
	protected static function readMayPlaceHostOrders($origin) {

		$platform = KenedoPlatform::p();

		if (!self::hostOwnsCheckout() || !method_exists($platform, 'placeHostOrderForQuote')) {
			return false;
		}

		if ((string) self::get($origin.'_host_orders', '0') !== '1') {
			return false;
		}

		$payment = (string) self::get($origin.'_host_payment_method', '');
		$shipping = (string) self::get($origin.'_host_shipping_method', '');

		if ($payment === '' || $shipping === '') {
			return false;
		}

		$payments = method_exists($platform, 'getHostAgentPaymentMethods') ? $platform->getHostAgentPaymentMethods() : array();
		$shippings = method_exists($platform, 'getHostAgentShippingMethods') ? $platform->getHostAgentShippingMethods() : array();

		return array_key_exists($payment, $payments) && array_key_exists($shipping, $shippings);
	}

	/**
	 * Set the lifecycle mode, validating membership in the enum. This is what the backend switch screen calls.
	 * Also stamps `switched_at` when moving TO 'live' (the lifecycle marker the deferred import wizard reads).
	 *
	 * @param string $mode one of off | eval | live
	 * @return bool true on success, false if $mode is not a valid mode
	 */
	public static function setMode($mode) {

		$valid = array_keys(ConfigboxCommerceEnums::commerceMode());
		if (!in_array($mode, $valid, true)) {
			return false;
		}

		$previous = self::getMode();
		self::set('mode', $mode);

		if ($mode === 'live' && $previous !== 'live') {
			self::set('switched_at', KenedoTimeHelper::getFormattedOnly('now', 'Y-m-d H:i:s'));
		}

		return true;
	}

	/**
	 * Read one KV value. Reads the whole table once per request and caches it.
	 *
	 * @param string $key
	 * @param string|null $default Returned when the key is absent.
	 * @return string|null
	 */
	public static function get($key, $default = null) {

		if (self::$cache === null) {
			self::load();
		}

		return array_key_exists($key, self::$cache) ? self::$cache[$key] : $default;
	}

	/**
	 * Write one KV value (upsert) and refresh the cache. Used by the future import wizard / switch UI to flip
	 * the mode; not called during a normal request.
	 *
	 * @param string $key
	 * @param string $value
	 * @return void
	 */
	public static function set($key, $value) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("INSERT INTO `#__cbx_commerce2_sysvar` (`k`, `v`) VALUES ('".$db->getEscaped($key)."', '".$db->getEscaped($value)."')
			ON DUPLICATE KEY UPDATE `v` = VALUES(`v`)");
		$db->query();

		if (strpos($key, 'agent_host_') === 0 || strpos($key, 'punchout_host_') === 0) {
			self::$mayPlaceHostOrders = array();
		}

		if (self::$cache === null) {
			self::load();
		}
		else {
			self::$cache[$key] = $value;
		}
	}

	/**
	 * Load the whole KV table into the per-request cache. Tolerant of the table not existing yet (a very old
	 * DB where the 3.6.0 migration hasn't run) — treats that as an empty store, so getMode() returns 'off'.
	 *
	 * @return void
	 */
	protected static function load() {

		self::$cache = array();

		$db = KenedoPlatform::getDb();

		if (ConfigboxUpdateHelper::tableExists('#__cbx_commerce2_sysvar') == false) {
			return;
		}

		$db->setQuery("SELECT `k`, `v` FROM `#__cbx_commerce2_sysvar`");
		$rows = $db->loadObjectList();

		if ($rows) {
			foreach ($rows as $row) {
				self::$cache[$row->k] = $row->v;
			}
		}
	}

	/** Clear the per-request cache (after a mode switch that must be reflected mid-request). */
	public static function flushCache() {
		self::$cache = null;
	}

}
