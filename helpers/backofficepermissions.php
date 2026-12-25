<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxBackOfficePermissions — what a back-office user may do in ConfigBox BEYOND opening it.
 *
 * Opening the back office is the host's "manage ConfigBox" permission (KenedoController::isAuthorized()).
 * This class is about the finer question: which PARTS of it. A part is a CAPABILITY - a short name
 * every platform maps onto its own permission system through one method,
 * InterfaceKenedoPlatform::canBackOfficeUser($capability, $userId):
 *
 *   Joomla     a component permission in the admin wrapper's access.xml (configbox.<capability>)
 *   WordPress  a capability (configbox_<capability>)        - not mapped yet, answers yes
 *   Magento    an ACL resource in the module's acl.xml      - not mapped yet, answers yes
 *
 * THE ONE PLACE. Which screen needs which capability is declared in CONTROLLERS below and nowhere
 * else; KenedoController::execute() asks assertMayRunTask() for every back-office task, and the menu
 * (ConfigboxAdminMenuHelper) asks mayOpenController() for every entry. Do not add a check of your
 * own to a controller: add the controller here.
 *
 * Today there is ONE capability, `settings`. The proposal for the rest (catalog, materials, sales,
 * customers ...) is docs/internal/specs/backend-permissions-proposal.md; this class is built so that
 * adding them is adding names and rows, not another mechanism.
 *
 * WHO ALWAYS PASSES: a command-line process (the server's operator), and the host's unrestricted
 * administrator (getBackOfficeAccessLevel() 'full' - a Joomla Super User).
 * WHO NEVER PASSES `settings`: a regional sales manager (ConfigboxCommerce2ManagerScope::isRestricted()),
 * whatever the host says - the scope's allow-list has no settings screen, and the two layers agree.
 *
 * @see docs/technical/com_configbox_backoffice_permissions.md
 */
class ConfigboxBackOfficePermissions {

	/** Change the store's settings: the Settings screen and every list kept inside it. */
	const SETTINGS = 'settings';

	/**
	 * Decide the store's approvals (ConfigboxApprovals) - in the back office and on the website's
	 * Approvals page. Unlike `settings`, a regional sales manager may hold it: they decide those of
	 * their own sales partners (the scope narrows what they see). Asked through
	 * ConfigboxApprovals::mayDecideStore(), which also serves accounts that never see the back office.
	 */
	const APPROVALS = 'approvals';

	/**
	 * See and work on the recommendations from the conversations with the AI assistant
	 * (ConfigboxRecommendationWorkflow). The platform permission (configbox.recommendations, "See all
	 * recommendations") opens all of them; being the supervisor, a recipient of a group or the assignee
	 * opens one's own - so the screen is asked through ConfigboxRecommendationWorkflow::maySeeList(), which
	 * also serves a regional sales manager who is named (and never one by the permission alone).
	 */
	const RECOMMENDATIONS = 'recommendations';

	/** Every capability there is. A platform is asked about these names and no others. */
	const CAPABILITIES = array(self::SETTINGS, self::APPROVALS, self::RECOMMENDATIONS);

	/**
	 * The capability a back-office screen needs, by controller. A controller that is not here needs
	 * none beyond the back-office login.
	 *
	 * `settings` is the Settings screen (adminconfig) and what is set up inside it or belongs to it:
	 * the lists it embeds (currencies, tax classes, salutations, customer groups, payment methods and
	 * Commerce's payment providers, shippers, zones, shipping methods, countries, states, counties,
	 * cities, connectors), the licence key, the setup wizard, the setup assistant and the Commerce on/off switch.
	 */
	const CONTROLLERS = array(
		'adminconfig'           => self::SETTINGS,
		'adminstaffaudit'       => self::SETTINGS,
		'admintrackingevents'   => self::SETTINGS,
		'admingooglesetup'      => self::SETTINGS,
		'admincurrencies'       => self::SETTINGS,
		'admintaxclasses'       => self::SETTINGS,
		'admineuvatrates'       => self::SETTINGS,
		'adminsalutations'      => self::SETTINGS,
		'admindealstages'       => self::SETTINGS,
		'admincustomergroups'   => self::SETTINGS,
		'adminpaymentmethods'   => self::SETTINGS,
		'adminpaymentproviders' => self::SETTINGS,
		'adminshippers'         => self::SETTINGS,
		'adminzones'            => self::SETTINGS,
		'adminshippingmethods'  => self::SETTINGS,
		'admincountries'        => self::SETTINGS,
		'adminstates'           => self::SETTINGS,
		'admincounties'         => self::SETTINGS,
		'admincities'           => self::SETTINGS,
		'adminconnectors'       => self::SETTINGS,
		'adminlicense'          => self::SETTINGS,
		'adminpostinstall'      => self::SETTINGS,
		'adminsetupassistant'   => self::SETTINGS,
		'commerce2switch'       => self::SETTINGS,
		'admincustomerwebhooks' => self::SETTINGS,
		// A key works on its own and can carry the right to change the settings
		'adminapitokens'        => self::SETTINGS,
		'adminchatrecommendations' => self::RECOMMENDATIONS,
	);

	/** @var bool[] capability => answer, for the current user of this request */
	protected static $memo = array();

	/** Forgets what the current user may do: the request goes on as somebody else. */
	public static function forget() {
		self::$memo = array();
	}

	/**
	 * Whether the back-office user of this request has a capability.
	 *
	 * @param string $capability One of CAPABILITIES
	 * @return bool
	 */
	public static function can($capability) {

		$capability = (string) $capability;

		if (isset(self::$memo[$capability])) {
			return self::$memo[$capability];
		}

		// Not a capability: nobody has it. A typing mistake must not open a screen.
		if (!in_array($capability, self::CAPABILITIES, true)) {
			return self::$memo[$capability] = false;
		}

		// A command-line process is the server's operator (KenedoController::isAuthorized()).
		if (substr(PHP_SAPI, 0, 3) == 'cli') {
			return self::$memo[$capability] = true;
		}

		// Approvals: anybody's, website accounts included - a regional sales manager's narrowed by the scope.
		if ($capability === self::APPROVALS) {
			return self::$memo[$capability] = ConfigboxApprovals::mayDecideStore();
		}

		// Recommendations: whoever has some on their list (ConfigboxRecommendationWorkflow::maySeeList()).
		if ($capability === self::RECOMMENDATIONS) {
			return self::$memo[$capability] = ConfigboxRecommendationWorkflow::maySeeList();
		}

		// A regional sales manager works with their sales partners and nothing else.
		if (ConfigboxCommerce2ManagerScope::isRestricted()) {
			return self::$memo[$capability] = false;
		}

		try {
			$can = (bool) KenedoPlatform::p()->canBackOfficeUser($capability);
		}
		catch (Throwable $e) {
			KLog::log('Back-office permissions: the platform could not say whether the current user has "'.$capability.'" and the answer is taken as no. '.$e->getMessage(), 'error');
			$can = false;
		}

		return self::$memo[$capability] = $can;
	}

	/** @return bool Whether the current back-office user may change the store's settings */
	public static function canEditSettings() {
		return self::can(self::SETTINGS);
	}

	/**
	 * @param string $controllerName As in the address (adminconfig, admincountries ...)
	 * @return string The capability the screen needs, '' for none
	 */
	public static function getCapabilityOfController($controllerName) {
		$controllerName = strtolower((string) $controllerName);
		return isset(self::CONTROLLERS[$controllerName]) ? self::CONTROLLERS[$controllerName] : '';
	}

	/**
	 * @param string $controllerName
	 * @return bool Whether the current user may open that screen, as far as capabilities go
	 */
	public static function mayOpenController($controllerName) {
		$capability = self::getCapabilityOfController($controllerName);
		return ($capability === '') ? true : self::can($capability);
	}

	/**
	 * Refuses a back-office task of a screen the current user has no capability for.
	 * KenedoController::execute() calls this for every back-office task, after the host's own
	 * permission check - so it covers a screen's form, its store and delete tasks and its JSON
	 * answers alike. Leaving a form (cancel) is refused too: there is no form they could be on.
	 *
	 * @param string $controllerName
	 * @param string $task
	 * @throws Exception 403
	 */
	public static function assertMayRunTask($controllerName, $task) {

		$capability = self::getCapabilityOfController($controllerName);

		if ($capability === '' || self::can($capability)) {
			return;
		}

		KLog::log('Back-office permissions: back-office user '.(int) ConfigboxCommerce2ManagerScope::getCurrentUserId().' was refused the task "'.$task.'" of "'.$controllerName.'" - it needs "'.$capability.'".', 'authorization');

		throw new Exception(self::getRefusal($capability), 403);
	}

	/**
	 * @param string $capability
	 * @return string What a user without it is told
	 */
	public static function getRefusal($capability) {
		if ($capability === self::RECOMMENDATIONS) {
			return KText::_('BACKOFFICE_PERMISSION_RECOMMENDATIONS_REFUSED', 'There are no recommendations for you. They are shown to the supervisor, the people named for each group and whoever they are handed to.');
		}
		return KText::_('BACKOFFICE_PERMISSION_SETTINGS_REFUSED', 'You do not have permission to change the ConfigBox settings. Ask an administrator of this site if you need it.');
	}

	/**
	 * Takes the entries out of a menu definition that lead to a screen the current user may not
	 * open. For ConfigboxAdminMenuHelper, before titles are translated and links routed. An entry
	 * names its screen by `controller`; one that only has a `url` says what it needs with `capability`.
	 *
	 * @param array[] $sections As ConfigboxAdminMenuHelper::getCoreMenuDefinition() answers; changed in place
	 */
	public static function filterMenuDefinition(&$sections) {

		foreach ($sections as $sectionId => $section) {
			if (is_array($section) && isset($section['items']) && is_array($section['items'])) {
				$sections[$sectionId]['items'] = self::filterMenuItems($section['items']);
			}
		}
	}

	/**
	 * @param array[] $items
	 * @return array[]
	 */
	protected static function filterMenuItems($items) {

		$kept = array();

		foreach ($items as $id => $item) {

			if (!is_array($item)) {
				$kept[$id] = $item;
				continue;
			}

			if (!empty($item['capability']) && self::can($item['capability']) == false) {
				continue;
			}

			if (!empty($item['controller']) && self::mayOpenController($item['controller']) == false) {
				continue;
			}

			if (!empty($item['children']) && is_array($item['children'])) {
				$item['children'] = self::filterMenuItems($item['children']);
			}

			$kept[$id] = $item;
		}

		return $kept;
	}

	/** Forget what this request has found out. */
	public static function flushCache() {
		self::$memo = array();
	}

}
