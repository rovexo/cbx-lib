<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Kernel;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\BackOfficeUserChoices;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\FieldLocks;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ManagerIdentity;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ManagerMenu;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ManagerSentHome;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ManagerSwitches;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\PageTaskFilter;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\RecordVisibility;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ScopeConditions;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ScopeMemory;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ScopeScreens;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ScopeTables;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\SwitchTexts;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\TaskGate;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\VisibleIds;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\WriteGate;

/**
 * ConfigboxCommerce2ManagerScope — what a regional sales manager may see and do in the back office.
 *
 * The names from before the namespaces. The work is done by the services in
 * Rovexo\CbxCore\Store\BackOffice\ManagerScope: every method here forwards to the service named in
 * its @see line. New code takes the service in its constructor; existing code and customizations
 * keep working through this class.
 *
 * A regional sales manager's record can be linked to a back-office user (`platform_user_id` on
 * #__cbx_regional_sales_manager). A linked user who is not a full administrator is RESTRICTED: in
 * every Commerce screen they see only the sales partners assigned to them, and what hangs off those
 * partners - their employees and account requests, customers, quotes, orders, territories and rates.
 *
 *   who         getCurrentManagerId(), isRestricted()                          ManagerIdentity
 *   what        getVisiblePartnerIds(), getVisiblePartyIds() ...               VisibleIds
 *   in SQL      getPartnerCondition() and friends, getWheresForTable() -       ScopeConditions
 *               which KenedoModel adds to EVERY getRecord() and getRecords()
 *   a record    isVisible()                                                    RecordVisibility
 *   on a task   assertMayRunTask() - called by KenedoController::execute()     TaskGate
 *               for every back-office task; filterPageTasks()                  PageTaskFilter
 *   on a write  assertMayStore(), assertMayDelete() - called by                WriteGate
 *               KenedoModel::store() / delete(); assertMayChangeFields()       FieldLocks
 *   in the menu getMenuDefinition()                                            ManagerMenu
 *   by switch   may() - what the store lets its managers do for their own      ManagerSwitches
 *               partners (Settings > Sales partners > "Regional sales
 *               managers may")
 *
 * Do not add a check of your own next to a query: add the table to TABLES (ScopeTables), the screen
 * to SCREENS (ScopeScreens).
 *
 * THE CONSTANTS are the services' own, under their old names: KenedoModel, the menu and the settings
 * screen read them here.
 *
 * @see docs/technical/com_configbox_regional_manager_scope.md
 * @see docs/internal/specs/regional-manager-view.md
 */
class ConfigboxCommerce2ManagerScope {

	/** Marks a class that only forwards to services in src/ */
	const CBX_FACADE = true;

	/** @see ScopeTables::TABLES */
	const TABLES = ScopeTables::TABLES;

	/** @see ScopeScreens::READ_TASKS */
	const READ_TASKS = ScopeScreens::READ_TASKS;

	/** @see ScopeScreens::STORE_TASKS */
	const STORE_TASKS = ScopeScreens::STORE_TASKS;

	/** @see ScopeScreens::DELETE_TASKS */
	const DELETE_TASKS = ScopeScreens::DELETE_TASKS;

	/** @see ScopeScreens::SCREENS */
	const SCREENS = ScopeScreens::SCREENS;

	/** @see ScopeScreens::HOME_INSTEAD */
	const HOME_INSTEAD = ScopeScreens::HOME_INSTEAD;

	/** @see ManagerSwitches::SWITCHES */
	const SWITCHES = ManagerSwitches::SWITCHES;

	/** @see ManagerSwitches::SWITCH_DEFAULTS */
	const SWITCH_DEFAULTS = ManagerSwitches::SWITCH_DEFAULTS;

	/** @see ManagerSwitches::TASK_SWITCHES */
	const TASK_SWITCHES = ManagerSwitches::TASK_SWITCHES;

	/** @see ManagerSwitches::FIELD_SWITCHES */
	const FIELD_SWITCHES = ManagerSwitches::FIELD_SWITCHES;

	/** @see ManagerSwitches::DERIVED_FIELDS */
	const DERIVED_FIELDS = ManagerSwitches::DERIVED_FIELDS;

	/** @see ManagerSwitches::TABLE_SWITCHES */
	const TABLE_SWITCHES = ManagerSwitches::TABLE_SWITCHES;

	/**
	 * The user to scope for instead of the request's (ConfigboxApprovals::actAs()); null: the request's.
	 * A property cannot forward: the services read it here when they work out who asks (ScopeActor). Whoever
	 * sets it calls forget() or flushCache() afterwards, as before.
	 *
	 * A whole number, also as a text. Any other value names somebody who is no account: they see nothing.
	 *
	 * @var int|string|null
	 * @see \Rovexo\CbxCore\Store\BackOffice\ManagerScope\ScopeActor
	 */
	public static $actingUserId = null;

	// ----------------------------------------------------------------------------------------------
	// Who
	// ----------------------------------------------------------------------------------------------

	/**
	 * @param int $backOfficeUserId
	 * @return int The regional sales manager's record linked to that user, 0 for none
	 * @see ManagerIdentity::getManagerIdOfUser()
	 */
	public static function getManagerIdForUser($backOfficeUserId) {
		return Cbx::get(ManagerIdentity::class)->getManagerIdOfUser((int) $backOfficeUserId);
	}

	/**
	 * @return int The back-office user of this request, 0 for nobody (and on the command line)
	 * @see ManagerIdentity::getUserId()
	 */
	public static function getCurrentUserId() {
		return Cbx::get(ManagerIdentity::class)->getUserId();
	}

	/**
	 * @return int The regional sales manager's record linked to the current back-office user - also
	 *             for a full administrator, who is not restricted but has "their" partners too
	 * @see ManagerIdentity::getManagerId()
	 */
	public static function getCurrentManagerId() {
		return Cbx::get(ManagerIdentity::class)->getManagerId();
	}

	/**
	 * @return bool Whether the current user sees only their own sales partners
	 * @see ManagerIdentity::isRestricted()
	 */
	public static function isRestricted() {
		return Cbx::get(ManagerIdentity::class)->isRestricted();
	}

	/**
	 * Forgets whose scope it is and what they see: the request goes on as somebody else. The same as
	 * flushCache(): the sales partners, requests and people looked up are forgotten as well.
	 *
	 * @see ScopeMemory::forgetActor()
	 */
	public static function forget() {
		Cbx::get(ScopeMemory::class)->forgetActor();
	}

	// ----------------------------------------------------------------------------------------------
	// By switch
	// ----------------------------------------------------------------------------------------------

	/**
	 * Whether the current user may do one of the things the store can forbid its regional sales
	 * managers. Always true for a user who is not restricted - the switches are about managers.
	 *
	 * @param string $what One of SWITCHES
	 * @return bool
	 * @see ManagerSwitches::may()
	 */
	public static function may($what) {

		// No switches any more: permissions of the manager's role, as for everybody else
		$permissions = array('requests' => Permissions::CUSTOMERS_APPROVE, 'release_prices' => Permissions::QUOTES_PRICE);

		if (is_string($what) && isset($permissions[$what])) {
			return Cbx::get(AccessCheck::class)->may($permissions[$what]);
		}

		// What is no text is no switch
		return Cbx::get(ManagerSwitches::class)->may(is_string($what) ? $what : '');
	}

	/**
	 * @param string $what One of SWITCHES
	 * @return bool What the store's setting says, whoever asks
	 * @see ManagerSwitches::isSwitchedOn()
	 */
	public static function isSwitchedOn($what) {
		return Cbx::get(ManagerSwitches::class)->isSwitchedOn(is_string($what) ? $what : '');
	}

	/**
	 * @param string $what One of SWITCHES
	 * @return string The key of the switch in the Commerce settings (and the name of its field on the Settings screen)
	 * @see ManagerSwitches::getSettingKey()
	 */
	public static function getSwitchSettingKey($what) {
		return Cbx::get(ManagerSwitches::class)->getSettingKey((string) $what);
	}

	/**
	 * @param string $what One of SWITCHES
	 * @return string What the switch allows, as the Settings screen calls it
	 * @see SwitchTexts::getLabel()
	 */
	public static function getSwitchLabel($what) {
		// TRUE named the first switch, as the loose comparison of the class from before did
		return Cbx::get(SwitchTexts::class)->getLabel(($what === true) ? 'commission' : (string) $what);
	}

	/**
	 * @return string The short line under a field, or in place of a button, a manager may not use
	 * @see SwitchTexts::getLockedHint()
	 */
	public static function getLockedHint() {
		return Cbx::get(SwitchTexts::class)->getLockedHint();
	}

	/**
	 * @param string $what One of SWITCHES
	 * @return string What a manager is told when they try the thing anyway
	 * @see SwitchTexts::getRefusal()
	 */
	public static function getSwitchRefusal($what) {
		return Cbx::get(SwitchTexts::class)->getRefusal(($what === true) ? 'commission' : (string) $what);
	}

	/**
	 * @param string $tableName
	 * @return string[] field => switch: the fields of that table the current user may not change
	 * @see ManagerSwitches::getLockedFields()
	 */
	public static function getLockedFields($tableName) {
		return Cbx::get(ManagerSwitches::class)->getLockedFields(is_string($tableName) ? $tableName : '');
	}

	/**
	 * @param string $tableName
	 * @return bool Whether the current user may add and delete rows of that table, as far as the switches go
	 * @see ManagerSwitches::mayAddAndDeleteRows()
	 */
	public static function mayAddAndDeleteRows($tableName) {
		return Cbx::get(ManagerSwitches::class)->mayAddAndDeleteRows(is_string($tableName) ? $tableName : '');
	}

	/**
	 * Marks the fields the current user may not change as read-only in a model's property
	 * definitions: the form then shows their value and the hint instead of an input. For the
	 * models whose table is in FIELD_SWITCHES, at the end of getPropertyDefinitions().
	 *
	 * @param string  $tableName
	 * @param array[] $propDefs By reference
	 * @see FieldLocks::lockPropertyDefinitions()
	 */
	public static function lockPropertyDefinitions($tableName, &$propDefs) {

		if (!is_array($propDefs)) {
			return;
		}

		Cbx::get(FieldLocks::class)->lockPropertyDefinitions(is_string($tableName) ? $tableName : '', $propDefs);
	}

	/**
	 * Refuses a record that changes a field the current user may not change, and puts the stored
	 * value on the record for every such field - so what is prepared, validated and stored is the
	 * record as the store left it. The store pipeline calls this before anything else
	 * (ConfigboxEntityApiHelper::runStorePipeline()), and assertMayStore() once more for a caller
	 * that goes around the pipeline. A field the request does not carry (NULL - the form shows a
	 * locked field as text) is simply kept. Nothing happens for other users and other tables.
	 *
	 * @param KenedoModel $model
	 * @param object      $data
	 * @throws KenedoValidationException
	 * @see FieldLocks::assertMayChange()
	 */
	public static function assertMayChangeFields($model, $data) {
		Cbx::get(FieldLocks::class)->assertMayChange($model, $data);
	}

	// ----------------------------------------------------------------------------------------------
	// What
	// ----------------------------------------------------------------------------------------------

	/**
	 * @return int[] The companies (sales partners) assigned to the current manager. Empty for a
	 *               restricted user without a linked record. Meaningful for a restricted user only.
	 * @see VisibleIds::getPartnerIds()
	 */
	public static function getVisiblePartnerIds() {
		return Cbx::get(VisibleIds::class)->getPartnerIds();
	}

	/**
	 * @param int $managerId
	 * @return int[] The companies assigned to that manager
	 * @see VisibleIds::getPartnerIdsOf()
	 */
	public static function getPartnerIdsOfManager($managerId) {
		return Cbx::get(VisibleIds::class)->getPartnerIdsOf((int) $managerId);
	}

	/**
	 * The account requests the current manager decides on: the people who ask for an account and
	 * name a country in which one of the manager's partners has a territory. (A request names no
	 * company of the store - the country is all it says about where it belongs.)
	 *
	 * @return int[] ids of #__cbx_company_user rows without a company
	 * @see VisibleIds::getRequestIds()
	 */
	public static function getVisibleRequestIds() {
		return Cbx::get(VisibleIds::class)->getRequestIds();
	}

	/**
	 * @param int[] $partnerIds
	 * @return int[] The account requests (rows of #__cbx_company_user without a company) that name
	 *               a country in which one of these partners has a territory - whole or in part
	 * @see VisibleIds::getRequestIdsOf()
	 */
	public static function getRequestIdsOfPartners(array $partnerIds) {
		return Cbx::get(VisibleIds::class)->getRequestIdsOf($partnerIds);
	}

	/**
	 * The parties the current manager sees: their partners' own parties, the customers those
	 * partners keep, the people who work for them and the people whose request they decide on.
	 *
	 * @return int[]
	 * @see VisibleIds::getPartyIds()
	 */
	public static function getVisiblePartyIds() {
		return Cbx::get(VisibleIds::class)->getPartyIds();
	}

	// ----------------------------------------------------------------------------------------------
	// In SQL
	// ----------------------------------------------------------------------------------------------

	/**
	 * For a hand-written query: the condition that keeps a restricted user to their own partners.
	 * Always usable - for everybody else it is a condition everything matches.
	 *
	 *     "... WHERE sp.`status` != 'rejected' AND ".ConfigboxCommerce2ManagerScope::getPartnerCondition('sp.`id`')
	 *
	 * @param string $columnReference The column holding the company id, quoted (sp.`id`, d.`sales_partner_id`)
	 * @return string
	 * @see ScopeConditions::getPartnerCondition()
	 */
	public static function getPartnerCondition($columnReference) {
		return Cbx::get(ScopeConditions::class)->getPartnerCondition((string) $columnReference);
	}

	/**
	 * The same for a column holding a party id.
	 *
	 * @param string $columnReference
	 * @return string
	 * @see ScopeConditions::getPartyCondition()
	 */
	public static function getPartyCondition($columnReference) {
		return Cbx::get(ScopeConditions::class)->getPartyCondition((string) $columnReference);
	}

	/**
	 * The same for the employees and account requests (#__cbx_company_user).
	 *
	 * @param string $alias The table's alias in the query, '' for none
	 * @return string
	 * @see ScopeConditions::getRequestCondition()
	 */
	public static function getRequestCondition($alias = '') {

		// What is neither a text nor a number (NULL, FALSE) was an alias without a name, which no query accepts.
		// It stays one: such a call gets a condition that fails, not one without an alias.
		if ($alias === null || $alias === false) {
			return str_replace('`cbx_alias_without_a_name`.', '``.', Cbx::get(ScopeConditions::class)->getRequestCondition('cbx_alias_without_a_name'));
		}

		return Cbx::get(ScopeConditions::class)->getRequestCondition((string) $alias);
	}

	/**
	 * The same for the regional sales managers: a restricted user sees their own record.
	 *
	 * @param string $columnReference The column holding the manager id
	 * @return string
	 * @see ScopeConditions::getManagerCondition()
	 */
	public static function getManagerCondition($columnReference) {
		return Cbx::get(ScopeConditions::class)->getManagerCondition((string) $columnReference);
	}

	/**
	 * The conditions KenedoModel adds to every read of a model on $tableName. Empty for a table that
	 * is not a Commerce table and for a user who is not restricted.
	 *
	 * @param string $tableName The model's table, with the #__ prefix placeholder
	 * @param string $alias     The alias the model's query gives the table
	 * @return string[] SQL conditions, to be ANDed
	 * @see ScopeConditions::getWheresForTable()
	 */
	public static function getWheresForTable($tableName, $alias) {
		return Cbx::get(ScopeConditions::class)->getWheresForTable(is_string($tableName) ? $tableName : '', (string) $alias);
	}

	/**
	 * @param string $tableName One of TABLES
	 * @param int    $id
	 * @return bool Whether the current user may see that row. True for everybody who is not restricted.
	 * @see RecordVisibility::isVisible()
	 */
	public static function isVisible($tableName, $id) {
		return Cbx::get(RecordVisibility::class)->isVisible(is_string($tableName) ? $tableName : '', (int) $id);
	}

	// ----------------------------------------------------------------------------------------------
	// On a task
	// ----------------------------------------------------------------------------------------------

	/**
	 * Refuses a back-office task a restricted user may not run, or one that names a record that is
	 * not theirs. KenedoController::execute() calls this for every back-office task, after the
	 * host's own permission check - so it covers the generic record tasks, each screen's own tasks
	 * and their JSON answers alike. Nothing happens for a user who is not restricted.
	 *
	 * The dashboard and the back office's start page send a restricted user to their home instead: the
	 * service says so with an exception (ManagerSentHome), and this method ends the task with its response,
	 * through the platform when no kernel runs the task - as it always did.
	 *
	 * @param string $controllerName As in the address (companies, quotes, adminconfig ...)
	 * @param string $task           The task, by its declared name
	 * @throws Exception 403 for a screen or task that is not theirs, 404 for a record that is not
	 * @see TaskGate::assertMayRun()
	 */
	public static function assertMayRunTask($controllerName, $task) {

		// A task that is neither a text nor a number never was one of a screen's tasks: it stays none ("\0" names no task)
		$taskName = (is_scalar($task) || $task === null) ? (string) $task : "\0";

		try {
			Cbx::get(TaskGate::class)->assertMayRun((string) $controllerName, $taskName);
		}
		catch (ManagerSentHome $home) {
			// Ends the task before it starts, with the redirect as its response (through the platform when no kernel runs it)
			Cbx::get(Kernel::class)->endTask($home->getResponse());
		}
	}

	/**
	 * The buttons of a list or a form, without those a restricted user may not use. KenedoView runs
	 * every screen's tasks through this, so a button the controller would refuse is not offered.
	 *
	 * @param string  $controllerName
	 * @param array[] $tasks As KenedoModel::getListingTasks() / getDetailsTasks() answer
	 * @return array[]
	 * @see PageTaskFilter::filter()
	 */
	public static function filterPageTasks($controllerName, $tasks) {

		// What is no list comes back as it came
		if (!is_array($tasks)) {
			return $tasks;
		}

		return Cbx::get(PageTaskFilter::class)->filter((string) $controllerName, $tasks);
	}

	// ----------------------------------------------------------------------------------------------
	// On a write
	// ----------------------------------------------------------------------------------------------

	/**
	 * A regional sales manager adds no companies - except the one an account request they decide on asks for.
	 * Runs $store with that one exception: the new company is theirs to look after, whatever $store was given.
	 * Only ConfigboxCompanyFromRequest::create() uses it, after the approval checked that the request is theirs.
	 *
	 * @param callable $store
	 * @return mixed What $store answers
	 * @see WriteGate::whileAddingRequestedCompany()
	 */
	public static function whileAddingRequestedCompany($store) {
		return Cbx::get(WriteGate::class)->whileAddingRequestedCompany($store);
	}

	/**
	 * Refuses a restricted user a write that is not theirs, and keeps what they may not change.
	 * KenedoModel::store() calls this first. Nothing happens for other users and other tables.
	 *
	 * @param KenedoModel $model
	 * @param object      $data The record about to be stored; pinned fields are put back on it
	 * @throws KenedoValidationException
	 * @see WriteGate::assertMayStore()
	 */
	public static function assertMayStore($model, $data) {
		Cbx::get(WriteGate::class)->assertMayStore($model, $data);
	}

	/**
	 * Refuses a restricted user a deletion that is not theirs. KenedoModel::delete() calls this first.
	 *
	 * @param KenedoModel $model
	 * @param int|int[]   $ids
	 * @throws KenedoValidationException
	 * @see WriteGate::assertMayDelete()
	 */
	public static function assertMayDelete($model, $ids) {
		Cbx::get(WriteGate::class)->assertMayDelete($model, (array) $ids);
	}

	// ----------------------------------------------------------------------------------------------
	// In the menu, and at home
	// ----------------------------------------------------------------------------------------------

	/**
	 * @return string The manager's home, before routing
	 * @see ScopeScreens::getHomeLink()
	 */
	public static function getHomeLink() {
		return Cbx::get(ScopeScreens::class)->getHomeLink();
	}

	/**
	 * The back-office menu of a restricted user: their home, the Commerce screens narrowed to their
	 * partners, the help. In the shape ConfigboxAdminMenuHelper::getCoreMenuDefinition() answers
	 * with. Site customizations (onConfigboxGetAdminMenu) do not add to it - a screen of a site's own
	 * is not in SCREENS and would refuse them.
	 *
	 * @return array[]
	 * @see ManagerMenu::getDefinition()
	 */
	public static function getMenuDefinition() {
		return Cbx::get(ManagerMenu::class)->getDefinition();
	}

	// ----------------------------------------------------------------------------------------------
	// The link
	// ----------------------------------------------------------------------------------------------

	/**
	 * The back-office users a manager's record can be linked to, as the host names them.
	 *
	 * @return string[] user id => "Name (username)"
	 * @see BackOfficeUserChoices::get()
	 */
	public static function getBackOfficeUserChoices() {
		return Cbx::get(BackOfficeUserChoices::class)->get();
	}

	/**
	 * Forget what this request has found out (after a manager's record or a company was stored).
	 *
	 * @see ScopeMemory::forget()
	 */
	public static function flushCache() {
		Cbx::get(ScopeMemory::class)->forget();
	}

}
