<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Kernel;
use Rovexo\CbxCore\Framework\Platform\OldPlatform;

/**
 * WordPress's platform class from before the contracts. The plugin's host (Rovexo\CbxWordpress\WordPressHost) hands it
 * over as its old platform. On the way to the contracts it shrinks one contract at a time: a method deleted here is
 * answered by the plugin's service for that contract (OldPlatform passes the call on).
 */
class KenedoPlatformWordpress extends OldPlatform implements InterfaceKenedoPlatform {

	/**
	 * @var bool True while authenticate() checks a password for ConfigBox's own sign-in - the plugin's
	 *           second-step guard on the `authenticate` filter must not refuse that check (ConfigBox
	 *           asks for the second step itself before it signs in).
	 */
	public static $checkingPasswordForConfigbox = false;

	/**
	 * @var bool Kept for code that sets it: counts as \Rovexo\CbxWordpress\WordPressAccountSecurity::$signInGuardInstalled,
	 *           which the plugin sets when it guards WordPress's own sign-in.
	 */
	public static $signInGuardInstalled = false;

	/**
	 * The store team's pages and the dealer locator: view => the word of its address. Kept here for code that names it
	 * (the component's ConfigboxAddressWords, a store's own).
	 *
	 * @see \Rovexo\CbxWordpress\StorefrontAddresses::STOREFRONT_PAGE_PATHS
	 */
	const STOREFRONT_PAGE_PATHS = \Rovexo\CbxWordpress\StorefrontAddresses::STOREFRONT_PAGE_PATHS;

	/**
	 * @var KenedoDatabaseWordpress
	 */
	protected $db;

	public function &getDb() {
		if (!$this->db) {
			require_once(__DIR__.'/database.php');
			$this->db = new KenedoDatabaseWordpress();
		}

		return $this->db;
	}

	//TODO: Test
	public function redirect($url, $httpCode = 303) {
		// A kernel that catches the ends of tasks takes the redirect as the task's response, and this call does
		// not come back. Otherwise the process ends below, as it always did. @see Kernel::catchesTaskEnds()
		Cbx::get(Kernel::class)->endTaskWithRedirect((string) $url, (int) $httpCode);

		if (headers_sent()) {
			echo '<script type="text/javascript">window.location="'.$url.'"</script>';
			return;
		}

		// The request ends here, as on Joomla and Magento. Without that WordPress went on and built the page
		// the form was posted to (the home page), and a ConfigBox block on it took the queued message meant
		// for the target page. wp_redirect() answers false when a filter cancelled the redirect.
		if (wp_redirect($url, $httpCode) && !(defined('WP_CLI') && WP_CLI)) {
			exit;
		}

	}

	/**
	 * @inheritDoc
	 */
	public function endRequest($code = 0) {
		// A kernel that catches the ends of tasks takes what the task echoed as its whole response, and this call
		// does not come back. Otherwise the process ends below, as it always did. @see Kernel::catchesTaskEnds()
		Cbx::get(Kernel::class)->endTaskWithOutput();

		exit($code);
	}

	/** The session key of the queued messages */
	const SYSTEM_MESSAGES_KEY = \Rovexo\CbxWordpress\WordPressMessages::SYSTEM_MESSAGES_KEY;

	public function triggerEvent($eventName, $data) {
		return array(true);
	}

	/**
	 * The account this request works as: the one actAsUser() named, else WordPress's signed-in user (0 for a visitor).
	 *
	 * @return int
	 */
	protected function getCurrentUserId() {
		return \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Platform\HostUsers::class)->getUserId();
	}

	/**
	 * @return WP_User|false The account this request works as (see getCurrentUserId())
	 */
	protected function getCurrentUser() {
		return $this->getHostUsers()->getCurrentUser();
	}

	/**
	 * current_user_can() for the account this request works as.
	 *
	 * @param string $capability
	 * @return bool
	 */
	protected function currentUserCan($capability) {
		return $this->getHostUsers()->currentUserCan((string) $capability);
	}

	/**
	 * @return \Rovexo\CbxWordpress\WordPressHostUsers The host's accounts, which keep the account the request works as
	 */
	protected function getHostUsers() {
		return \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Platform\HostUsers::class);
	}

	/** The user meta of the profile's time zone */
	const USER_TIMEZONE_META = \Rovexo\CbxWordpress\WordPressHostUsers::USER_TIMEZONE_META;

	/**
	 * The WordPress login for a new account with this e-mail address: the address itself - the store's
	 * rule, every registration and every account made in wp-admin (the adapter's "Add New User" takes
	 * it from here) signs in with its address and nobody picks a user name. Only an address WordPress
	 * cannot take as a login (over its 60 characters, a character sanitize_user() drops, such as "+",
	 * or a login that exists already) falls back to the address's local part, made unique with a
	 * number.
	 *
	 * @param string $email
	 * @return string
	 */
	public function getLoginNameForEmail($email) {
		return $this->getHostUsers()->getLoginNameForEmail((string) $email);
	}

	// ================================================================================================
	// Store setup (dashboard checklist). Groups are WordPress ROLES, named by their slug: customers and
	// partners a role with `read` (like Subscriber); managers the adapter's cbx_regional_manager (the
	// capability configbox_regional_manager, which getBackOfficeAccessLevel() reads); staff
	// cbx_back_office (edit_pages, configbox_settings denied - canBackOfficeUser()). An account gets a
	// role added, never one taken away. The storefront menu: WordPressStorefrontMenu.
	// @see docs/technical/com_configbox_setup_checklist.md ("What a platform implements")
	// ================================================================================================

	/** The role slugs the checklist creates. @see \Rovexo\CbxWordpress\WordPressHostGroups */
	const SETUP_ROLE_SLUGS = \Rovexo\CbxWordpress\WordPressHostGroups::SETUP_ROLE_SLUGS;

	/** @see \Rovexo\CbxWordpress\WordPressStorefrontMenu, which answers the StorefrontMenu contract */
	const SETUP_MENU_CLASS = \Rovexo\CbxWordpress\WordPressStorefrontMenu::SETUP_MENU_CLASS;
	const SETUP_MENU_OFF_CLASS = \Rovexo\CbxWordpress\WordPressStorefrontMenu::SETUP_MENU_OFF_CLASS;
	const SETUP_MENU_ROLE_AUDIENCES = \Rovexo\CbxWordpress\WordPressStorefrontMenu::SETUP_MENU_ROLE_AUDIENCES;
	const LEGAL_NAVIGATION_CLASS = \Rovexo\CbxWordpress\WordPressStorefrontMenu::LEGAL_NAVIGATION_CLASS;

}
