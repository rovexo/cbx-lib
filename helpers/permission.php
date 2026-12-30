<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\Permissions\BackOfficePermissions;
use Rovexo\CbxCore\Customer\Permissions\ConfiguratorAccess;
use Rovexo\CbxCore\Customer\Permissions\CustomerGroupPermissions;
use Rovexo\CbxCore\Customer\Permissions\OldCallArguments;
use Rovexo\CbxCore\Sales\Cart\CartActions;

/**
 * ConfigboxPermissionHelper - the name from before the namespaces: who may do what. Every method forwards to a
 * service; new code asks for that.
 *
 * Rovexo\CbxCore\Customer\Permissions:
 *   CustomerGroupPermissions  what a customer's group lets them do (maySeePrices(), maySaveCarts(), mayCheckOut(),
 *                             mayRequestQuotations(), isBusinessGroup())
 *   BackOfficePermissions     what an account of the website may do with the store's data, as the host's permissions
 *                             say (maySeeOrders(), mayEditOrders(), mayQuickEdit(), mayDownloadInvoices() ...)
 *   ConfiguratorAccess        whether the request may use the configurator at all (isAllowed(), forget())
 * Rovexo\CbxCore\Sales\Cart:
 *   CartActions               whether something may be done with a cart or an order record (isPermitted())
 *
 * What callers always passed (ids as text, NULL, FALSE) is read here as it was (OldCallArguments), and what comes
 * back is TRUE or FALSE as before.
 *
 * The protected static $canUseConfigurator, the class's memory of canUseConfigurator(), is gone: ConfiguratorAccess
 * remembers, and its forget() makes it decide again.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxPermissionHelper {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	// ================================================================================================
	// What a customer's group lets them do
	// ================================================================================================

	/**
	 * @param int|null $userId ConfigBox user id (leave empty for the current user)
	 * @return bool Whether the customer's group shows prices
	 * @see CustomerGroupPermissions::maySeePrices()
	 */
	static function canSeePricing($userId = NULL) {
		return Cbx::get(CustomerGroupPermissions::class)->maySeePrices(OldCallArguments::toCustomerId($userId));
	}

	/**
	 * @param int|null $userId ConfigBox user id (leave empty for the current user)
	 * @return bool Whether the customer's group may save carts
	 * @see CustomerGroupPermissions::maySaveCarts()
	 */
	static function canSaveOrder($userId = NULL) {
		return Cbx::get(CustomerGroupPermissions::class)->maySaveCarts(OldCallArguments::toCustomerId($userId));
	}

	/**
	 * @param int|null $userId ConfigBox user id (leave empty for the current user)
	 * @return bool Whether the customer's group may check out
	 * @see CustomerGroupPermissions::mayCheckOut()
	 */
	static function canCheckoutOrder($userId = NULL) {
		return Cbx::get(CustomerGroupPermissions::class)->mayCheckOut(OldCallArguments::toCustomerId($userId));
	}

	/**
	 * @param int|null $userId ConfigBox user id (leave empty for the current user)
	 * @return bool Whether the customer's group may ask for quotations
	 * @see CustomerGroupPermissions::mayRequestQuotations()
	 */
	static function canRequestQuotation($userId = NULL) {
		return Cbx::get(CustomerGroupPermissions::class)->mayRequestQuotations(OldCallArguments::toCustomerId($userId));
	}

	/**
	 * @param int|null $userId ConfigBox user id (leave empty for the current user)
	 * @return bool Whether the customer's group is a B2B group
	 * @see CustomerGroupPermissions::isBusinessGroup()
	 */
	static function canGetB2BMode($userId = NULL) {
		return Cbx::get(CustomerGroupPermissions::class)->isBusinessGroup(OldCallArguments::toCustomerId($userId));
	}

	// ================================================================================================
	// What an account of the website may do, as the host's permissions say
	// ================================================================================================

	/**
	 * @param int|null $userId The host's id of the account (leave empty for the current user)
	 * @return bool
	 * @see BackOfficePermissions::mayEditTemplates()
	 */
	static function canEditTemplates($userId = NULL) {
		return Cbx::get(BackOfficePermissions::class)->mayEditTemplates(OldCallArguments::toAccountId($userId));
	}

	/**
	 * @param int|null $userId The host's id of the account (leave empty for the current user)
	 * @return bool
	 * @see BackOfficePermissions::mayEditConnectors()
	 */
	static function canEditConnectors($userId = NULL) {
		return Cbx::get(BackOfficePermissions::class)->mayEditConnectors(OldCallArguments::toAccountId($userId));
	}

	/**
	 * @param int|null $userId The host's id of the account (leave empty for the current user)
	 * @return bool Whether the account gets the edit buttons on storefront pages
	 * @see BackOfficePermissions::mayQuickEdit()
	 */
	static function canQuickEdit($userId = NULL) {
		return Cbx::get(BackOfficePermissions::class)->mayQuickEdit(OldCallArguments::toAccountId($userId));
	}

	/**
	 * @param int|null $userId The host's id of the account (leave empty for the current user)
	 * @return bool Whether the account may see orders that are not its own
	 * @see BackOfficePermissions::maySeeOrders()
	 */
	static function canSeeOrders($userId = NULL) {
		return Cbx::get(BackOfficePermissions::class)->maySeeOrders(OldCallArguments::toAccountId($userId));
	}

	/**
	 * @param int|null $userId The host's id of the account (leave empty for the current user)
	 * @return bool
	 * @see BackOfficePermissions::mayDownloadInvoices()
	 */
	static function canDownloadInvoices($userId = NULL) {
		return Cbx::get(BackOfficePermissions::class)->mayDownloadInvoices(OldCallArguments::toAccountId($userId));
	}

	/**
	 * @param int|null $userId The host's id of the account (leave empty for the current user)
	 * @return bool
	 * @see BackOfficePermissions::mayUploadInvoices()
	 */
	static function canUploadInvoices($userId = NULL) {
		return Cbx::get(BackOfficePermissions::class)->mayUploadInvoices(OldCallArguments::toAccountId($userId));
	}

	/**
	 * @param int|null $userId The host's id of the account (leave empty for the current user)
	 * @return bool
	 * @see BackOfficePermissions::mayChangeInvoices()
	 */
	static function canChangeInvoices($userId = NULL) {
		return Cbx::get(BackOfficePermissions::class)->mayChangeInvoices(OldCallArguments::toAccountId($userId));
	}

	/**
	 * @param int|null $userId The host's id of the account (leave empty for the current user)
	 * @return bool
	 * @see BackOfficePermissions::mayEditVisualization()
	 */
	static function canEditVisualization($userId = NULL) {
		return Cbx::get(BackOfficePermissions::class)->mayEditVisualization(OldCallArguments::toAccountId($userId));
	}

	/**
	 * Whether the person may have a missing configuration code of a quote or order made again.
	 *
	 * @return bool
	 * @see BackOfficePermissions::mayMakeConfigurationCodes()
	 */
	static function canMakeConfigurationCodes() {
		return Cbx::get(BackOfficePermissions::class)->mayMakeConfigurationCodes();
	}

	/**
	 * @param int|null $userId The host's id of the account (leave empty for the current user)
	 * @return bool Whether the account may change or remove orders that are not its own
	 * @see BackOfficePermissions::mayEditOrders()
	 */
	static function canEditOrders($userId = NULL) {
		return Cbx::get(BackOfficePermissions::class)->mayEditOrders(OldCallArguments::toAccountId($userId));
	}

	// ================================================================================================
	// The configurator, the cart
	// ================================================================================================

	/**
	 * Whether the current request may use the configurator at all: everybody, unless the setting
	 * `configurator_requires_login` is on. Then the admin area, a CLI process, a visitor signed in on the platform and
	 * a request that acts as a registered customer. The answer is kept for the request.
	 *
	 * @return bool
	 * @see ConfiguratorAccess::isAllowed()
	 * @see ConfigboxUserHelper::syncWithPlatformUser()
	 * @see ConfigboxControllerConfiguratorpage::execute()
	 */
	static function canUseConfigurator() {
		return Cbx::get(ConfiguratorAccess::class)->isAllowed();
	}

	/**
	 * @param string $action editOrder, addToOrder, saveOrder, checkoutOrder, requestQuote, removeCart, goBackToCart,
	 *                       placeOrder, removeOrderRecord
	 * @param object $cartDetails The cart's details or an order record
	 * @return bool False also for what is no action at all (TRUE, an object)
	 * @see CartActions::isPermitted()
	 */
	static function isPermittedAction($action,$cartDetails) {
		$name = OldCallArguments::toAction($action);
		return $name !== null && Cbx::get(CartActions::class)->isPermitted($name, $cartDetails);
	}

}
