<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Access\MenuFilter;
use Rovexo\CbxCore\Cbx;

/**
 * ConfigboxBackOfficePermissions - the name from before the permissions by area: which parts of the back office a user
 * may work in. Every method forwards; new code asks Rovexo\CbxCore\Access\AccessCheck for a permission by its name
 * (`settings:manage`, `customers:approve`), and names what a screen needs in Rovexo\CbxCore\Access\ScreenPermissions.
 *
 * Gone: CONTROLLERS, CAPABILITIES, TASKS_ASKED_ELSEWHERE, getCapabilityOfController(), getRefusal() and
 * assertMayRunTask() - the gate is Rovexo\CbxCore\Access\TaskPermissionGate.
 *
 * @see docs/technical/com_configbox_permissions.md
 */
class ConfigboxBackOfficePermissions {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const SETTINGS = 'settings';
	const APPROVALS = 'approvals';
	const RECOMMENDATIONS = 'recommendations';

	/**
	 * @param string $capability settings, approvals or recommendations. Nobody has anything else
	 * @return bool
	 * @see AccessCheck::mayAnyOf()
	 */
	public static function can($capability) {

		if ($capability === self::APPROVALS) {
			return ConfigboxApprovals::mayDecideStore();
		}

		if ($capability === self::RECOMMENDATIONS) {
			return ConfigboxRecommendationWorkflow::maySeeList();
		}

		return is_string($capability) && isset(MenuFilter::CAPABILITIES[$capability]) && Cbx::get(AccessCheck::class)->mayAnyOf(MenuFilter::CAPABILITIES[$capability]);
	}

	/** @return bool Whether the current back-office user may change the store's settings */
	public static function canEditSettings() {
		return self::can(self::SETTINGS);
	}

	/**
	 * @param string $controllerName As in the address (adminconfig, admincountries ...)
	 * @return bool Whether the current user may open that screen
	 * @see MenuFilter::mayOpen()
	 */
	public static function mayOpenController($controllerName) {
		return Cbx::get(MenuFilter::class)->mayOpen((string) $controllerName);
	}

	/**
	 * Takes the entries out of a menu definition that lead to a screen the current user may not open.
	 *
	 * @param array[] $sections As ConfigboxAdminMenuHelper::getCoreMenuDefinition() answers; changed in place
	 * @see MenuFilter::filterSections()
	 */
	public static function filterMenuDefinition(&$sections) {
		$sections = Cbx::get(MenuFilter::class)->filterSections($sections);
	}

	/**
	 * Forgets what the current user may do: the request goes on as somebody else.
	 *
	 * @see AccessCheck::forget()
	 */
	public static function forget() {
		Cbx::get(AccessCheck::class)->forget();
	}

	/** @see AccessCheck::forget() */
	public static function flushCache() {
		self::forget();
	}

}
