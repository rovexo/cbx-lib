<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Sales\Checkout\HostCheckout;
use Rovexo\CbxCore\Sales\Commerce\CommerceMode;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * ConfigboxCommerce2Settings - the name from before the namespaces: the Commerce settings, the Commerce mode and
 * what a host that runs checkout itself does with orders. Every method forwards to a service; new code asks for
 * that.
 *
 * Rovexo\CbxCore\Sales\Commerce:
 *   CommerceSettings  the settings by name (get(), set(), has(), forget()): #__cbx_commerce2_sysvar, read once per
 *                     request
 *   CommerceMode      off, eval or live (get(), isEnabled(), isLive(), showsClassicCartButtons(), set())
 * Rovexo\CbxCore\Sales\Checkout:
 *   HostCheckout      whether the host runs checkout, and whether an AI agent's order or a purchase order becomes
 *                     an order of the host's shop by itself (isRunByHost(), agentsPlaceHostOrders(),
 *                     purchaseOrdersBecomeHostOrders(), forget())
 *
 * What callers always passed (a name or a value that is a number, NULL as the value, a default that is no text) is
 * read here as it was. One thing changed: a value written as a number or TRUE is read back as its text in the same
 * request, too - it always was from the next request on.
 *
 * The protected statics $cache and $mayPlaceHostOrders, the class's memory, are gone: CommerceSettings and
 * HostCheckout remember, and their forget() makes them ask again.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxCommerce2Settings {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	/**
	 * @return string off | eval | live. What is stored and is none of them counts as off
	 * @see CommerceMode::get()
	 */
	public static function getMode() {
		return Cbx::get(CommerceMode::class)->get();
	}

	/**
	 * @return bool Whether Commerce is on at all (for evaluation or live)
	 * @see CommerceMode::isEnabled()
	 */
	public static function isEnabled() {
		return Cbx::get(CommerceMode::class)->isEnabled();
	}

	/**
	 * @return bool Whether the store has switched over to Commerce
	 * @see CommerceMode::isLive()
	 */
	public static function isLive() {
		return Cbx::get(CommerceMode::class)->isLive();
	}

	/**
	 * @return bool Whether the cart offers the classic buttons (Save cart, Request quote, Checkout): with Commerce off
	 * @see CommerceMode::showsClassicCartButtons()
	 */
	public static function showsClassicCartButtons() {
		return Cbx::get(CommerceMode::class)->showsClassicCartButtons();
	}

	/**
	 * @return bool Whether the host platform runs checkout (Magento)
	 * @see HostCheckout::isRunByHost()
	 */
	public static function hostOwnsCheckout() {
		return Cbx::get(HostCheckout::class)->isRunByHost();
	}

	/**
	 * @return bool Whether an AI agent's order becomes an order in the host shop by itself
	 * @see HostCheckout::agentsPlaceHostOrders()
	 */
	public static function agentsMayPlaceHostOrders() {
		return Cbx::get(HostCheckout::class)->agentsPlaceHostOrders();
	}

	/**
	 * @return bool Whether a purchasing system's purchase order becomes an order in the host shop by itself
	 * @see HostCheckout::purchaseOrdersBecomeHostOrders()
	 */
	public static function purchaseOrdersBecomeHostOrders() {
		return Cbx::get(HostCheckout::class)->purchaseOrdersBecomeHostOrders();
	}

	/**
	 * @param string $mode one of off | eval | live
	 * @return bool true on success, false if $mode is not a valid mode (what is no text never is)
	 * @see CommerceMode::set()
	 */
	public static function setMode($mode) {
		return is_string($mode) && Cbx::get(CommerceMode::class)->set($mode);
	}

	/**
	 * @param string $key
	 * @param string|null $default Returned when the key is absent - as it was passed, a number as a number
	 * @return string|null
	 * @see CommerceSettings::get()
	 */
	public static function get($key, $default = null) {

		if ($default === null || is_string($default)) {
			return Cbx::get(CommerceSettings::class)->get((string) $key, $default);
		}

		$settings = Cbx::get(CommerceSettings::class);

		return $settings->has((string) $key) ? $settings->get((string) $key) : $default;
	}

	/**
	 * @param string $key
	 * @param string|null $value NULL empties the setting (the table keeps '', this request reads NULL)
	 * @return void
	 * @see CommerceSettings::set()
	 */
	public static function set($key, $value) {
		Cbx::get(CommerceSettings::class)->set((string) $key, ($value === null || is_string($value)) ? $value : (string) $value);
	}

	/**
	 * Makes the next question read the table again.
	 *
	 * @see CommerceSettings::forget()
	 */
	public static function flushCache() {
		Cbx::get(CommerceSettings::class)->forget();
	}

}
