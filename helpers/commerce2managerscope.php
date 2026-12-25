<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxCommerce2ManagerScope — what a regional sales manager may see and do in the back office.
 *
 * THE ONE PLACE. A regional sales manager's record can be linked to a back-office user
 * (`platform_user_id` on #__cbx_regional_sales_manager). A linked user who is not a full
 * administrator is RESTRICTED: in every Commerce screen they see only the sales partners assigned to
 * them, and what hangs off those partners - their employees and account requests, customers, quotes,
 * orders, territories and rates. Everything that decides or enforces that is in this class:
 *
 *   who         getCurrentManagerId(), isRestricted()
 *   what        getVisiblePartnerIds(), getVisiblePartyIds(), getVisibleRequestIds()
 *   in SQL      getPartnerCondition() and friends - for the hand-written queries of the helpers
 *               and views; getWheresForTable() - which KenedoModel adds to EVERY getRecord() and
 *               getRecords(), so no model, list, form, join dropdown or export can forget it
 *   on a task   assertMayRunTask() - called by KenedoController::execute() for every back-office
 *               task: the screens a restricted user may open at all (default: none), and the
 *               record ids a request names (id, ids, partner_id, employee_id ...)
 *   on a write  assertMayStore(), assertMayDelete() - called by KenedoModel::store() / delete()
 *   in the menu getMenuDefinition() - a menu of what they can use, nothing else
 *   by switch   may() - what the store lets its managers do for their own partners (Settings >
 *               Sales partners > "Regional sales managers may"): SWITCHES, and where each bites -
 *               TASK_SWITCHES (a task), FIELD_SWITCHES (a field of a record), TABLE_SWITCHES (adding
 *               and deleting rows). Switched off, the manager still SEES the thing.
 *
 * Do not add a check of your own next to a query: add the table to TABLES, the screen to SCREENS.
 *
 * WHO IS RESTRICTED (isRestricted()):
 *   - the host's highest privilege (getBackOfficeAccessLevel() 'full': Joomla Super User) - never;
 *   - a user the host marks as regional sales manager only ('regional_manager': Joomla's
 *     "Regional sales manager only" permission) - always, with or without a linked record; without
 *     one they see no sales partner at all (the link went missing: closed, not open);
 *   - any other back-office user ('standard') - while linked to a manager's record.
 * Nobody is restricted on the command line, and nobody on a platform that does not say who its
 * back-office user is (getBackOfficeUserId() 0).
 *
 * API tokens are out of scope: the entity API and the MCP server authenticate by bearer token, a
 * token is minted on a screen a restricted user cannot open and is bound to no back-office user.
 *
 * @see docs/technical/com_configbox_regional_manager_scope.md
 * @see docs/internal/specs/regional-manager-view.md
 */
class ConfigboxCommerce2ManagerScope {

	/**
	 * The Commerce tables and how a row belongs to a sales partner. KenedoModel reads this for every
	 * model on one of these tables; a table that is not here is not narrowed.
	 *
	 *   by       partner  the column holds a company id that must be one of the manager's partners
	 *            party    the column holds a party id that must be one of the visible parties
	 *            parties  each of the columns holds a visible party id
	 *            request  an employee row: of one of the partners, or a request in their territories
	 *            manager  the manager's own record
	 *            via      the column leads to a row of `table`, which decides
	 *            none     store-wide data: read by everybody, never written by a restricted user
	 *   write    whether a restricted user may store / delete rows (of their own partners)
	 *   insert   whether they may add rows
	 */
	const TABLES = array(
		'#__cbx_company'                 => array('by' => 'partner', 'column' => 'id', 'write' => true, 'insert' => false, 'delete' => false),
		'#__cbx_company_user'            => array('by' => 'request', 'write' => true, 'insert' => false, 'delete' => true),
		'#__cbx_quote'                   => array('by' => 'partner', 'column' => 'sales_partner_id', 'write' => true, 'insert' => false, 'delete' => false),
		'#__cbx_quote_line'              => array('by' => 'via', 'column' => 'quote_id', 'table' => '#__cbx_quote', 'write' => false),
		'#__cbx_quote_tax_rate'          => array('by' => 'via', 'column' => 'quote_id', 'table' => '#__cbx_quote', 'write' => false),
		'#__cbx_quote_line_config'       => array('by' => 'via', 'column' => 'line_id', 'table' => '#__cbx_quote_line', 'write' => false),
		'#__cbx_order'                   => array('by' => 'partner', 'column' => 'sales_partner_id', 'write' => true, 'insert' => false, 'delete' => false),
		'#__cbx_order_line'              => array('by' => 'via', 'column' => 'order_id', 'table' => '#__cbx_order', 'write' => false),
		'#__cbx_order_tax_rate'          => array('by' => 'via', 'column' => 'order_id', 'table' => '#__cbx_order', 'write' => false),
		'#__cbx_order_line_config'       => array('by' => 'via', 'column' => 'line_id', 'table' => '#__cbx_order_line', 'write' => false),
		'#__cbx_payment'                 => array('by' => 'via', 'column' => 'order_id', 'table' => '#__cbx_order', 'write' => false),
		'#__cbx_party'                   => array('by' => 'party', 'column' => 'id', 'write' => true, 'insert' => false, 'delete' => false),
		'#__cbx_address'                 => array('by' => 'party', 'column' => 'party_id', 'write' => true, 'insert' => true, 'delete' => true),
		'#__cbx_party_relationship'      => array('by' => 'parties', 'columns' => array('from_party_id', 'to_party_id'), 'write' => false),
		'#__cbx_sales_partner_territory' => array('by' => 'partner', 'column' => 'sales_partner_id', 'write' => true, 'insert' => true, 'delete' => true),
		'#__cbx_sales_partner_product'   => array('by' => 'partner', 'column' => 'sales_partner_id', 'write' => true, 'insert' => true, 'delete' => true),
		'#__cbx_regional_sales_manager'  => array('by' => 'manager', 'write' => false),
		// An invitation into one of their partners' companies. Written by ConfigboxInvitationHelper, which
		// refuses a restricted user any other company (and an invitation without one).
		'#__cbx_invitation'              => array('by' => 'partner', 'column' => 'company_id', 'write' => true, 'insert' => true, 'delete' => false),
		'#__cbx_product_group_rate'      => array('by' => 'none', 'write' => false),
		'#__cbx_payment_provider'        => array('by' => 'none', 'write' => false),
	);

	/** Reading tasks every listed screen with a table has. */
	const READ_TASKS = array('display', 'edit', 'getRecord', 'getRecords');

	/** The tasks that store a record. */
	const STORE_TASKS = array('store', 'apply', 'save');

	/** The tasks that delete records. */
	const DELETE_TASKS = array('delete', 'remove', 'ajaxDelete', 'ajaxRemove');

	/**
	 * The back-office screens a restricted user may open, by controller, and what they may do there.
	 * A controller that is not here refuses them every back-office task.
	 *
	 *   table     the table the screen's record ids (`id`, `ids`, `cid`) belong to
	 *   tasks     the tasks they may run ('*' for all of them)
	 *   params    further request parameters that name a record: parameter => table
	 *   children  parameters naming rows that must hang off the record another parameter names:
	 *             parameter => array(table, column the id is in, column of the parent, parent parameter,
	 *             and `keys` when the ids are the keys of a posted array)
	 *   plain     parameters that look like a record id and are none a manager could misuse (the
	 *             gate sets or ignores them)
	 *
	 * THE RULE FOR A NEW TASK. A task of a screen's own (anything but the generic read, store and
	 * delete tasks) is refused when its request carries a parameter that looks like a record id -
	 * `id`, `ids`, `cid`, or a name ending in `_id` / `_ids` - which the screen does not declare under
	 * `params`, `children` or `plain`. So a new task that takes a record id has to say here what the
	 * id is, and gets it checked; forgetting to is a refusal, not a hole. A parameter that names a
	 * record under another kind of name (the map's `partner`) is not recognised by that rule and
	 * must be declared all the same.
	 */
	const SCREENS = array(
		'managerhome'   => array('tasks' => '*'),
		'adminhelp'     => array('tasks' => '*'),
		'companies'     => array(
			'table'  => '#__cbx_company',
			// decideAgentRequest: a request to use an AI agent, where the store lets the managers decide
			// them - the controller checks that the account is one of theirs (ConfigboxAgentAccess::mayDecideRequest()).
			// bulkSetCustomerGroup: the list's bulk action, for their own partners (the `ids` are checked
			// like any record id) and behind the switch of the conditions. The website groups
			// (bulkChangeWebsiteGroup) are never theirs.
			// companyForm: the form of the company an account request asks for (ConfigboxCompanyFromRequest).
			'tasks'  => array('display', 'edit', 'getRecord', 'getRecords', 'store', 'apply', 'save', 'decide', 'companyForm', 'decideAgentRequest', 'addPerson', 'removePerson', 'summary', 'territoryOverlaps', 'addTerritory', 'regions', 'sendWelcome', 'declineChangeRequest', 'resetPersonSignIn', 'bulkSetCustomerGroup'),
			'params' => array('partner_id' => '#__cbx_company', 'existing_partner_id' => '#__cbx_company', 'match_partner_id' => '#__cbx_company', 'employee_id' => '#__cbx_company_user'),
			// The person taken out of a company is one of that company's people.
			'children' => array(
				'person_party_id' => array('table' => '#__cbx_company_user', 'column' => 'party_id', 'parentColumn' => 'company_id', 'parentParam' => 'partner_id'),
			),
			// Set by the gate itself on `decide`. group_id: the customer group of bulkSetCustomerGroup.
			'plain' => array('regional_sales_manager_id', 'group_id'),
		),
		'companyusers'  => array(
			'table' => '#__cbx_company_user',
			'tasks' => array('display', 'edit', 'getRecord', 'getRecords', 'delete', 'remove', 'ajaxDelete', 'ajaxRemove'),
		),
		'quotes'        => array(
			'table' => '#__cbx_quote',
			'tasks' => array('display', 'edit', 'getRecord', 'getRecords', 'store', 'apply', 'save', 'releasePrices', 'declineQuote', 'saveInternalNote', 'downloadPdf', 'setLinePrices'),
			// The prices released are those of the quote's own lines: unit_price[<line id>].
			'children' => array(
				'unit_price' => array('table' => '#__cbx_quote_line', 'column' => 'id', 'parentColumn' => 'quote_id', 'parentParam' => 'id', 'keys' => true),
			),
		),
		'salesorders'   => array(
			'table' => '#__cbx_order',
			'tasks' => array('display', 'edit', 'getRecord', 'getRecords', 'store', 'apply', 'save'),
		),
		'parties'       => array(
			'table' => '#__cbx_party',
			// bulkSetCustomerGroup as for the companies; group_id is the customer group.
			'tasks' => array('display', 'edit', 'getRecord', 'getRecords', 'store', 'apply', 'save', 'bulkSetCustomerGroup'),
			'plain' => array('group_id'),
		),
		'addresses'     => array(
			'table' => '#__cbx_address',
			'tasks' => array('display', 'edit', 'getRecord', 'getRecords', 'store', 'apply', 'save', 'delete', 'remove', 'ajaxDelete', 'ajaxRemove'),
		),
		'partyrelationships' => array(
			'table' => '#__cbx_party_relationship',
			'tasks' => array('display', 'edit', 'getRecord', 'getRecords'),
		),
		'salespartnerterritories' => array(
			'table' => '#__cbx_sales_partner_territory',
			'tasks' => array('display', 'edit', 'getRecord', 'getRecords', 'store', 'apply', 'save', 'delete', 'remove', 'ajaxDelete', 'ajaxRemove'),
		),
		'salespartnerproducts' => array(
			'table' => '#__cbx_sales_partner_product',
			'tasks' => array('display', 'edit', 'getRecord', 'getRecords', 'store', 'apply', 'save', 'delete', 'remove', 'ajaxDelete', 'ajaxRemove'),
		),
		// Invitations: those into their partners' companies. `id` is the invitation sent again or
		// withdrawn, `company_id` the company somebody is invited into (the dialog and the task).
		'invitations' => array(
			'table'  => '#__cbx_invitation',
			'tasks'  => array('display', 'listing', 'form', 'invite', 'resend', 'withdraw'),
			'params' => array('company_id' => '#__cbx_company'),
		),
		// A request for a system access, where the store lets managers decide requests: the task asks
		// ConfigboxMachineAccess::mayDecide() for the one named by `access_id` (the store's setting and
		// the manager of the customer's company), so the id needs no table here.
		'machineaccesses' => array(
			'tasks' => array('decide'),
			'plain' => array('access_id'),
		),
		// The recommendations from the conversations with the AI assistant - for a manager who is named
		// for them (supervisor, a group's people, an assignee; ConfigboxRecommendationWorkflow). The
		// controller checks every recommendation against who may see and change it, so the ids need no
		// table here.
		'adminchatrecommendations' => array(
			'tasks' => array('display', 'detailAjax', 'statusAjax', 'assignAjax', 'deadlineAjax', 'noteAjax', 'createAjax', 'vendorReviseAjax', 'vendorSendAjax', 'vendorKeepAjax'),
			'plain' => array('recommendation_id', 'user_id', 'rec'),
		),
		'salespartnermap' => array(
			'tasks'  => array('display', 'data', 'figures'),
			// The partner the map opens with.
			'params' => array('partner' => '#__cbx_company'),
		),
	);

	/** The screens that send a restricted user to their home instead of refusing them. */
	const HOME_INSTEAD = array('admin', 'admindashboard');

	/**
	 * What the store can allow or forbid its regional sales managers, for their own sales partners.
	 * Each is a Commerce setting `manager_may_<name>` (ConfigboxCommerce2Settings), '1' unless the
	 * store switched it off - so a store that never opened the settings group allows all of them,
	 * which is what managers could do before the switches existed. A switch added later can start
	 * off instead (SWITCH_DEFAULTS).
	 */
	const SWITCHES = array('commission', 'overage', 'conditions', 'status', 'territories', 'requests', 'release_prices', 'invite', 'security_reset');

	/**
	 * The switches that are off until the store switches them on. `security_reset`: resetting the
	 * second sign-in step of a partner's people takes away a protection, so it is the administration's
	 * unless the store hands it over (ConfigboxAccountSecurity::resetFactors()).
	 */
	const SWITCH_DEFAULTS = array('security_reset' => '0');

	/**
	 * The tasks a switch closes: controller => task => switch. A task that is not here follows
	 * SCREENS alone.
	 */
	const TASK_SWITCHES = array(
		'companies' => array('decide' => 'requests', 'companyForm' => 'requests', 'decideAgentRequest' => 'requests', 'declineChangeRequest' => 'requests', 'addTerritory' => 'territories', 'resetPersonSignIn' => 'security_reset', 'bulkSetCustomerGroup' => 'conditions'),
		'parties' => array('bulkSetCustomerGroup' => 'conditions'),
		'quotes' => array('releasePrices' => 'release_prices', 'declineQuote' => 'release_prices', 'setLinePrices' => 'release_prices'),
		'machineaccesses' => array('decide' => 'requests'),
		'invitations' => array('form' => 'invite', 'invite' => 'invite', 'resend' => 'invite', 'withdraw' => 'invite'),
		'salespartnerterritories' => array(
			'store' => 'territories', 'apply' => 'territories', 'save' => 'territories',
			'delete' => 'territories', 'remove' => 'territories', 'ajaxDelete' => 'territories', 'ajaxRemove' => 'territories',
		),
	);

	/**
	 * The fields of a record a switch closes: table => field => switch. With the switch off the form
	 * shows the field's value instead of an input (KenedoProperty definition `readOnly`), a request
	 * that changes it anyway is refused (assertMayChangeFields()), and a store keeps the stored value.
	 * `territories` is no column: the company's territories as the form holds them.
	 */
	const FIELD_SWITCHES = array(
		'#__cbx_company' => array(
			'override_commission' => 'commission', 'commission_percent' => 'commission',
			'override_overage' => 'overage', 'overage_percent' => 'overage',
			'customer_group_id' => 'conditions', 'pricing_mode' => 'conditions', 'may_place_orders' => 'conditions', 'customer_disclosure' => 'conditions', 'employee_visibility' => 'conditions', 'partner_line_prices' => 'conditions', 'agent_access' => 'conditions',
			'preferred_currency_id' => 'conditions',
			'status' => 'status', 'decision_note' => 'status',
			'territories' => 'territories',
		),
		'#__cbx_sales_partner_product' => array(
			'commission_percent' => 'commission', 'overage_percent' => 'overage',
		),
	);

	/** The fields of FIELD_SWITCHES that are no column of their table. */
	const DERIVED_FIELDS = array('territories');

	/**
	 * The tables whose rows a manager adds and deletes only with every one of these switches on
	 * (changing a row they may see follows FIELD_SWITCHES). A row of per-product rates carries the
	 * commission and the share of the overage, so adding or removing one takes both.
	 */
	const TABLE_SWITCHES = array(
		'#__cbx_sales_partner_territory' => array('territories'),
		'#__cbx_sales_partner_product'   => array('commission', 'overage'),
		'#__cbx_invitation'              => array('invite'),
	);

	/** @var array|null What this request found out: userId, level, managerId, restricted */
	protected static $state = null;

	/** @var int[]|null */
	protected static $partnerIds = null;

	/** @var int[]|null */
	protected static $partyIds = null;

	/** @var int[]|null */
	protected static $requestIds = null;

	// ----------------------------------------------------------------------------------------------
	// Who
	// ----------------------------------------------------------------------------------------------

	/**
	 * @return array userId, level (full | standard | regional_manager), managerId, restricted
	 */
	/** @var int|null The user to scope for instead of the request's (ConfigboxApprovals::actAs()); null: the request's */
	public static $actingUserId = null;

	protected static function getState() {

		if (self::$state !== null) {
			return self::$state;
		}

		$state = array('userId' => 0, 'level' => 'full', 'managerId' => 0, 'restricted' => false);

		if (self::$actingUserId !== null) {
			// Somebody named decides in this request (ConfigboxApprovals::actAs()). Where the back office has accounts
			// of its own (Magento), that is a storefront account: never look its id up among the back-office users.
			// "full" here is only the regional scope (nobody's sales partners are narrowed), NOT a permission: actAs()
			// is for tests, and a live caller has to check the person's rights itself.
			$platform = KenedoPlatform::p();
			if (method_exists($platform, 'backOfficeUsersAreStorefrontAccounts') && !$platform->backOfficeUsersAreStorefrontAccounts()) {
				return self::$state = $state;
			}
			$state['userId'] = (int) self::$actingUserId;
		}
		elseif (substr(PHP_SAPI, 0, 3) == 'cli') {
			// A command-line process is the server's operator (KenedoController::isAuthorized()).
			return self::$state = $state;
		}
		else {
			try {
				$state['userId'] = (int) KenedoPlatform::p()->getBackOfficeUserId();
			}
			catch (Throwable $e) {
				$state['userId'] = 0;
			}
		}

		if ($state['userId'] === 0) {
			return self::$state = $state;
		}

		$state['managerId'] = self::getManagerIdForUser($state['userId']);

		$level = (string) KenedoPlatform::p()->getBackOfficeAccessLevel($state['userId']);
		$state['level'] = in_array($level, array('full', 'standard', 'regional_manager'), true) ? $level : 'standard';

		$state['restricted'] = ($state['level'] === 'regional_manager' || ($state['level'] === 'standard' && $state['managerId'] > 0));

		return self::$state = $state;
	}

	/**
	 * @param int $backOfficeUserId
	 * @return int The regional sales manager's record linked to that user, 0 for none
	 */
	public static function getManagerIdForUser($backOfficeUserId) {

		$backOfficeUserId = (int) $backOfficeUserId;

		if ($backOfficeUserId === 0 || self::hasLinkColumn() == false) {
			return 0;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__cbx_regional_sales_manager` WHERE `platform_user_id` = ".$backOfficeUserId." LIMIT 1");

		return (int) $db->loadResult();
	}

	/**
	 * The link column arrives with migration 3.8.54. The scope is asked on every back-office request,
	 * the one that applies the migration included.
	 *
	 * @return bool
	 */
	protected static function hasLinkColumn() {

		static $has = null;

		if ($has === null) {
			$has = (ConfigboxUpdateHelper::tableExists('#__cbx_regional_sales_manager') && ConfigboxUpdateHelper::tableFieldExists('#__cbx_regional_sales_manager', 'platform_user_id'));
		}

		return $has;
	}

	/** @return int The back-office user of this request, 0 for nobody (and on the command line) */
	public static function getCurrentUserId() {
		return self::getState()['userId'];
	}

	/**
	 * @return int The regional sales manager's record linked to the current back-office user - also
	 *             for a full administrator, who is not restricted but has "their" partners too
	 */
	public static function getCurrentManagerId() {
		return self::getState()['managerId'];
	}

	/** @return bool Whether the current user sees only their own sales partners */
	public static function isRestricted() {
		return self::getState()['restricted'];
	}

	/** Forgets whose scope it is: the request goes on as somebody else. */
	public static function forget() {
		self::$state = null;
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
	 */
	public static function may($what) {

		if (self::isRestricted() == false) {
			return true;
		}

		return self::isSwitchedOn($what);
	}

	/**
	 * @param string $what One of SWITCHES
	 * @return bool What the store's setting says, whoever asks
	 */
	public static function isSwitchedOn($what) {

		if (!in_array($what, self::SWITCHES, true)) {
			return false;
		}

		$default = isset(self::SWITCH_DEFAULTS[$what]) ? self::SWITCH_DEFAULTS[$what] : '1';

		return (ConfigboxCommerce2Settings::get(self::getSwitchSettingKey($what), $default) !== '0');
	}

	/**
	 * @param string $what One of SWITCHES
	 * @return string The key of the switch in the Commerce settings (and the name of its field on the Settings screen)
	 */
	public static function getSwitchSettingKey($what) {
		return 'manager_may_'.$what;
	}

	/**
	 * @param string $what One of SWITCHES
	 * @return string What the switch allows, as the Settings screen calls it
	 */
	public static function getSwitchLabel($what) {

		switch ($what) {
			case 'commission':     return KText::_('COMMERCE2_MANAGER_MAY_COMMISSION', 'Change a sales partner\'s commission');
			case 'overage':        return KText::_('COMMERCE2_MANAGER_MAY_OVERAGE', 'Change a sales partner\'s share of the overage');
			case 'conditions':     return KText::_('COMMERCE2_MANAGER_MAY_CONDITIONS', 'Change a sales partner\'s prices and conditions');
			case 'status':         return KText::_('COMMERCE2_MANAGER_MAY_STATUS', 'Suspend a sales partner and set it active again');
			case 'territories':    return KText::_('COMMERCE2_MANAGER_MAY_TERRITORIES', 'Assign sales territories');
			case 'requests':       return KText::_('COMMERCE2_MANAGER_MAY_REQUESTS', 'Approve and decline account requests');
			case 'release_prices': return KText::_('COMMERCE2_MANAGER_MAY_RELEASE_PRICES', 'Release the prices of quotes');
			case 'invite':         return KText::_('COMMERCE2_MANAGER_MAY_INVITE', 'Invite people to a sales partner\'s account');
			case 'security_reset': return KText::_('COMMERCE2_MANAGER_MAY_SECURITY_RESET', 'Reset the second sign-in step of a sales partner\'s people');
		}

		return (string) $what;
	}

	/** @return string The short line under a field, or in place of a button, a manager may not use */
	public static function getLockedHint() {
		return KText::_('COMMERCE2_MANAGER_LOCKED_HINT', 'Only the administration of your store can change this.');
	}

	/**
	 * @param string $what One of SWITCHES
	 * @return string What a manager is told when they try the thing anyway
	 */
	public static function getSwitchRefusal($what) {
		return sprintf(KText::_('COMMERCE2_MANAGER_SWITCH_REFUSED', 'Regional sales managers cannot do this in this store - %s. Ask the administration of your store if you need it.'), self::getSwitchLabel($what));
	}

	/**
	 * @param string $tableName
	 * @return string[] field => switch: the fields of that table the current user may not change
	 */
	public static function getLockedFields($tableName) {

		if (!isset(self::FIELD_SWITCHES[$tableName]) || self::isRestricted() == false) {
			return array();
		}

		$locked = array();

		foreach (self::FIELD_SWITCHES[$tableName] as $field => $switch) {
			if (self::isSwitchedOn($switch) == false) {
				$locked[$field] = $switch;
			}
		}

		return $locked;
	}

	/**
	 * @param string $tableName
	 * @return bool Whether the current user may add and delete rows of that table, as far as the switches go
	 */
	public static function mayAddAndDeleteRows($tableName) {

		if (!isset(self::TABLE_SWITCHES[$tableName])) {
			return true;
		}

		foreach (self::TABLE_SWITCHES[$tableName] as $switch) {
			if (self::may($switch) == false) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Marks the fields the current user may not change as read-only in a model's property
	 * definitions: the form then shows their value and the hint instead of an input. For the
	 * models whose table is in FIELD_SWITCHES, at the end of getPropertyDefinitions().
	 *
	 * @param string  $tableName
	 * @param array[] $propDefs By reference
	 */
	public static function lockPropertyDefinitions($tableName, &$propDefs) {

		foreach (array_keys(self::getLockedFields($tableName)) as $field) {
			if (isset($propDefs[$field])) {
				$propDefs[$field]['readOnly'] = true;
				$propDefs[$field]['readOnlyHint'] = self::getLockedHint();
			}
		}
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
	 */
	public static function assertMayChangeFields($model, $data) {

		$tableName = (string) $model->getTableName();
		$locked = self::getLockedFields($tableName);

		if (count($locked) == 0) {
			return;
		}

		$key = $model->getTableKey();
		$id = isset($data->$key) ? (int) $data->$key : 0;

		// A new row: whether it may be added at all is assertMayStore()'s question.
		if ($id === 0) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `".$tableName."` WHERE `".$key."` = ".$id);
		$stored = $db->loadObject();

		if (!$stored) {
			return;
		}

		foreach ($locked as $field => $switch) {

			$sent = property_exists($data, $field) ? $data->$field : null;

			if (in_array($field, self::DERIVED_FIELDS, true)) {

				if ($field === 'territories' && $sent !== null) {

					$db->setQuery("SELECT `country_code`, `region_code` FROM `#__cbx_sales_partner_territory` WHERE `sales_partner_id` = ".$id);
					$current = array();

					foreach ((array) $db->loadObjectList() as $row) {
						$current[] = ((string) $row->region_code !== '') ? strtoupper((string) $row->region_code) : strtoupper((string) $row->country_code);
					}

					$wanted = KenedoPropertySalesterritories::cleanCodes($sent);
					sort($current);
					sort($wanted);

					if ($current !== $wanted) {
						self::refuseField($model, $field, $switch);
					}
				}

				// Not carried: the property leaves the rows alone.
				$data->$field = null;
				continue;
			}

			if (!property_exists($stored, $field)) {
				continue;
			}

			if ($sent !== null && self::sameValue($sent, $stored->$field) == false) {
				self::refuseField($model, $field, $switch);
			}

			$data->$field = $stored->$field;
		}
	}

	/**
	 * @param mixed $sent
	 * @param mixed $stored
	 * @return bool Whether a submitted value says the same as the stored one (5 and 5.00, '' and NULL, 0 and nothing chosen)
	 */
	protected static function sameValue($sent, $stored) {

		if (!is_scalar($sent)) {
			return false;
		}

		$sent = trim((string) $sent);
		$stored = trim((string) $stored);

		if (($sent === '' || $sent === '0') && ($stored === '' || $stored === '0')) {
			return true;
		}

		if (is_numeric($sent) && is_numeric($stored)) {
			return (abs((float) $sent - (float) $stored) < 0.00001);
		}

		return ($sent === $stored);
	}

	/**
	 * @param KenedoModel $model
	 * @param string      $field
	 * @param string      $switch
	 * @throws KenedoValidationException
	 */
	protected static function refuseField($model, $field, $switch) {

		KLog::log('Regional sales manager scope: back-office user '.self::getCurrentUserId().' (manager record '.self::getCurrentManagerId().') tried to change "'.$field.'" of '.$model->getTableName().', which the store does not let its regional sales managers change ('.self::getSwitchSettingKey($switch).').', 'authorization');

		$properties = $model->getProperties();

		if (isset($properties[$field])) {
			throw KenedoValidationException::forProperty($properties[$field], self::getSwitchRefusal($switch));
		}

		throw new KenedoValidationException(self::getSwitchRefusal($switch));
	}

	// ----------------------------------------------------------------------------------------------
	// What
	// ----------------------------------------------------------------------------------------------

	/**
	 * @return int[] The companies (sales partners) assigned to the current manager. Empty for a
	 *               restricted user without a linked record. Meaningful for a restricted user only.
	 */
	public static function getVisiblePartnerIds() {

		if (self::$partnerIds === null) {
			self::$partnerIds = self::getPartnerIdsOfManager(self::getCurrentManagerId());
		}

		return self::$partnerIds;
	}

	/**
	 * @param int $managerId
	 * @return int[] The companies assigned to that manager
	 */
	public static function getPartnerIdsOfManager($managerId) {

		$managerId = (int) $managerId;

		if ($managerId === 0) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__cbx_company` WHERE `regional_sales_manager_id` = ".$managerId." ORDER BY `id`");

		return array_map('intval', (array) $db->loadResultList());
	}

	/**
	 * The account requests the current manager decides on: the people who ask for an account and
	 * name a country in which one of the manager's partners has a territory. (A request names no
	 * company of the store - the country is all it says about where it belongs.)
	 *
	 * @return int[] ids of #__cbx_company_user rows without a company
	 */
	public static function getVisibleRequestIds() {

		if (self::$requestIds === null) {
			self::$requestIds = self::getRequestIdsOfPartners(self::getVisiblePartnerIds());
		}

		return self::$requestIds;
	}

	/**
	 * @param int[] $partnerIds
	 * @return int[] The account requests (rows of #__cbx_company_user without a company) that name
	 *               a country in which one of these partners has a territory - whole or in part
	 */
	public static function getRequestIdsOfPartners(array $partnerIds) {

		$partnerIds = array_values(array_filter(array_map('intval', $partnerIds)));

		if (count($partnerIds) == 0) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT DISTINCT `country_code` FROM `#__cbx_sales_partner_territory` WHERE `sales_partner_id` IN (".implode(',', $partnerIds).")");
		$countries = array_map('strtoupper', (array) $db->loadResultList());

		if (count($countries) == 0) {
			return array();
		}

		$db->setQuery("SELECT `id`, `company_info` FROM `#__cbx_company_user` WHERE `company_id` IS NULL");
		$ids = array();

		foreach ((array) $db->loadObjectList() as $row) {
			$info = json_decode((string) $row->company_info, true);
			$country = (is_array($info) && isset($info['country_code'])) ? strtoupper(trim((string) $info['country_code'])) : '';
			if ($country !== '' && in_array($country, $countries, true)) {
				$ids[] = (int) $row->id;
			}
		}

		return $ids;
	}

	/**
	 * The parties the current manager sees: their partners' own parties, the customers those
	 * partners keep, the people who work for them and the people whose request they decide on.
	 *
	 * @return int[]
	 */
	public static function getVisiblePartyIds() {

		if (self::$partyIds !== null) {
			return self::$partyIds;
		}

		$ids = array();
		$partnerIds = self::getVisiblePartnerIds();
		$db = KenedoPlatform::getDb();

		if (count($partnerIds)) {

			$db->setQuery("SELECT `party_id` FROM `#__cbx_company` WHERE `id` IN (".implode(',', $partnerIds).") AND `party_id` IS NOT NULL");
			$companyPartyIds = array_map('intval', (array) $db->loadResultList());
			$ids = $companyPartyIds;

			if (count($companyPartyIds)) {

				$db->setQuery("SELECT `id` FROM `#__cbx_party` WHERE `owner_agent_party_id` IN (".implode(',', $companyPartyIds).")");
				$ids = array_merge($ids, (array) $db->loadResultList());

				$db->setQuery("SELECT `from_party_id` FROM `#__cbx_party_relationship` WHERE `to_party_id` IN (".implode(',', $companyPartyIds).")");
				$ids = array_merge($ids, (array) $db->loadResultList());
			}

			$db->setQuery("SELECT `party_id` FROM `#__cbx_company_user` WHERE `company_id` IN (".implode(',', $partnerIds).")");
			$ids = array_merge($ids, (array) $db->loadResultList());
		}

		$requestIds = self::getVisibleRequestIds();

		if (count($requestIds)) {
			$db->setQuery("SELECT `party_id` FROM `#__cbx_company_user` WHERE `id` IN (".implode(',', $requestIds).")");
			$ids = array_merge($ids, (array) $db->loadResultList());
		}

		self::$partyIds = array_values(array_unique(array_filter(array_map('intval', $ids))));

		return self::$partyIds;
	}

	// ----------------------------------------------------------------------------------------------
	// In SQL
	// ----------------------------------------------------------------------------------------------

	/**
	 * @param string $columnReference A column, quoted as the query needs it (sp.`id`)
	 * @param int[]  $ids
	 * @return string `column IN (ids)`, or a condition nothing matches when there are none
	 */
	protected static function in($columnReference, array $ids) {
		return count($ids) ? $columnReference.' IN ('.implode(',', array_map('intval', $ids)).')' : '0 = 1';
	}

	/**
	 * For a hand-written query: the condition that keeps a restricted user to their own partners.
	 * Always usable - for everybody else it is a condition everything matches.
	 *
	 *     "... WHERE sp.`status` != 'rejected' AND ".ConfigboxCommerce2ManagerScope::getPartnerCondition('sp.`id`')
	 *
	 * @param string $columnReference The column holding the company id, quoted (sp.`id`, d.`sales_partner_id`)
	 * @return string
	 */
	public static function getPartnerCondition($columnReference) {
		return self::isRestricted() ? self::in($columnReference, self::getVisiblePartnerIds()) : '1 = 1';
	}

	/**
	 * The same for a column holding a party id.
	 *
	 * @param string $columnReference
	 * @return string
	 */
	public static function getPartyCondition($columnReference) {
		return self::isRestricted() ? self::in($columnReference, self::getVisiblePartyIds()) : '1 = 1';
	}

	/**
	 * The same for the employees and account requests (#__cbx_company_user).
	 *
	 * @param string $alias The table's alias in the query, '' for none
	 * @return string
	 */
	public static function getRequestCondition($alias = '') {

		if (self::isRestricted() == false) {
			return '1 = 1';
		}

		$prefix = ($alias !== '') ? '`'.preg_replace('/[^A-Za-z0-9_]/', '', $alias).'`.' : '';

		return '('.self::in($prefix.'`company_id`', self::getVisiblePartnerIds()).' OR '.self::in($prefix.'`id`', self::getVisibleRequestIds()).')';
	}

	/**
	 * The same for the regional sales managers: a restricted user sees their own record.
	 *
	 * @param string $columnReference The column holding the manager id
	 * @return string
	 */
	public static function getManagerCondition($columnReference) {
		return self::isRestricted() ? self::in($columnReference, array_filter(array(self::getCurrentManagerId()))) : '1 = 1';
	}

	/**
	 * The conditions KenedoModel adds to every read of a model on $tableName. Empty for a table that
	 * is not a Commerce table and for a user who is not restricted.
	 *
	 * @param string $tableName The model's table, with the #__ prefix placeholder
	 * @param string $alias     The alias the model's query gives the table
	 * @return string[] SQL conditions, to be ANDed
	 */
	public static function getWheresForTable($tableName, $alias) {

		if (!isset(self::TABLES[$tableName]) || self::isRestricted() == false) {
			return array();
		}

		$condition = self::getTableCondition($tableName, preg_replace('/[^A-Za-z0-9_]/', '', (string) $alias));

		return ($condition === '') ? array() : array($condition);
	}

	/**
	 * @param string $tableName
	 * @param string $alias
	 * @return string The condition for a restricted user, '' for a table everybody reads
	 */
	protected static function getTableCondition($tableName, $alias) {

		$rule = self::TABLES[$tableName];
		$prefix = ($alias !== '') ? '`'.$alias.'`.' : '';

		switch ($rule['by']) {

			case 'partner':
				return self::in($prefix.'`'.$rule['column'].'`', self::getVisiblePartnerIds());

			case 'party':
				return self::in($prefix.'`'.$rule['column'].'`', self::getVisiblePartyIds());

			case 'parties':
				$conditions = array();
				foreach ($rule['columns'] as $column) {
					$conditions[] = self::in($prefix.'`'.$column.'`', self::getVisiblePartyIds());
				}
				return '('.implode(' AND ', $conditions).')';

			case 'request':
				return self::getRequestCondition($alias);

			case 'manager':
				return self::in($prefix.'`id`', array_filter(array(self::getCurrentManagerId())));

			case 'via':
				// The parent decides: the same question one table up, as a subquery.
				$parentAlias = 'scope_'.substr(md5($rule['table']), 0, 6);
				$parentCondition = self::getTableCondition($rule['table'], $parentAlias);
				return $prefix.'`'.$rule['column'].'` IN (SELECT `'.$parentAlias.'`.`id` FROM `'.$rule['table'].'` AS `'.$parentAlias.'` WHERE '.$parentCondition.')';
		}

		return '';
	}

	/**
	 * @param string $tableName One of TABLES
	 * @param int    $id
	 * @return bool Whether the current user may see that row. True for everybody who is not restricted.
	 */
	public static function isVisible($tableName, $id) {

		if (self::isRestricted() == false) {
			return true;
		}

		if (!isset(self::TABLES[$tableName])) {
			return false;
		}

		$condition = self::getTableCondition($tableName, 'scoped');
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `".$tableName."` AS `scoped` WHERE `scoped`.`id` = ".(int) $id.(($condition !== '') ? ' AND '.$condition : ''));

		return ((int) $db->loadResult() > 0);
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
	 * @param string $controllerName As in the address (companies, quotes, adminconfig ...)
	 * @param string $task           The task, by its declared name
	 * @throws Exception 403 for a screen or task that is not theirs, 404 for a record that is not
	 */
	public static function assertMayRunTask($controllerName, $task) {

		if (self::isRestricted() == false) {
			return;
		}

		// Regional sales managers are the sales partner portal (spec §3.1). Without it a manager stays
		// restricted - never the whole store - and every screen answers with the licence notice.
		if (!ConfigboxLicense::has(ConfigboxLicense::ADDON_PORTAL)) {
			$notice = ConfigboxLicense::getNotLicensedNotice(ConfigboxLicense::ADDON_PORTAL);
			throw new Exception($notice['title'].'. '.KText::_('LICENCE_MANAGER_ASK_ADMIN', 'Please ask an administrator of this store.'), 403);
		}

		$controllerName = strtolower((string) $controllerName);

		if (in_array($controllerName, self::HOME_INSTEAD, true) && $task === 'display') {
			KenedoPlatform::p()->redirect(KLink::getRoute(self::getHomeLink(), false));
			return;
		}

		if (!isset(self::SCREENS[$controllerName])) {
			self::refuseScreen($controllerName, $task);
		}

		$screen = self::SCREENS[$controllerName];

		// Leaving a form (the Cancel button) only leads back to the list.
		if ($task === 'cancel') {
			return;
		}

		if ($screen['tasks'] !== '*' && !in_array($task, $screen['tasks'], true)) {
			self::refuseScreen($controllerName, $task);
		}

		// What the store does not let its managers do (Settings > Sales partners).
		if (isset(self::TASK_SWITCHES[$controllerName][$task]) && self::isSwitchedOn(self::TASK_SWITCHES[$controllerName][$task]) == false) {
			self::refuseSwitch($controllerName, $task, self::TASK_SWITCHES[$controllerName][$task]);
		}

		$table = isset($screen['table']) ? $screen['table'] : '';

		if ($table !== '') {

			$ids = array_merge(self::getRequestIds('id'), self::getRequestIds('ids'), self::getRequestIds('cid'));

			// A form without a record is the "add" form, and storing without one adds a record.
			$needsRecord = (in_array($task, self::STORE_TASKS, true) || $task === 'edit');

			if ($needsRecord && count($ids) == 0 && empty(self::TABLES[$table]['insert'])) {
				self::refuseScreen($controllerName, $task);
			}

			// Adding a row, or deleting one, of a table the switches close.
			if ((($needsRecord && count($ids) == 0) || in_array($task, self::DELETE_TASKS, true)) && self::mayAddAndDeleteRows($table) == false) {
				self::refuseSwitch($controllerName, $task, self::getClosedTableSwitch($table));
			}

			foreach ($ids as $id) {
				if (self::isVisible($table, $id) == false) {
					self::refuseRecord($controllerName, $task, $id);
				}
			}
		}

		if (!empty($screen['params'])) {
			foreach ($screen['params'] as $parameter => $parameterTable) {
				foreach (self::getRequestIds($parameter) as $id) {
					if (self::isVisible($parameterTable, $id) == false) {
						self::refuseRecord($controllerName, $task, $id);
					}
				}
			}
		}

		// Rows that must belong to the record the request names: a person of that company, a line
		// of that quote. The services behind these tasks look for them under the parent as well;
		// this refuses the request instead of letting it quietly do nothing.
		if (!empty($screen['children'])) {
			foreach ($screen['children'] as $parameter => $rule) {

				$childIds = empty($rule['keys']) ? self::getRequestIds($parameter) : self::getRequestKeys($parameter);

				if (count($childIds) == 0) {
					continue;
				}

				$parentId = (int) KRequest::getInt($rule['parentParam'], 0);
				$db = KenedoPlatform::getDb();
				$db->setQuery("SELECT DISTINCT `".$rule['column']."` FROM `".$rule['table']."` WHERE `".$rule['parentColumn']."` = ".$parentId." AND `".$rule['column']."` IN (".implode(',', $childIds).")");
				$found = array_map('intval', (array) $db->loadResultList());

				foreach ($childIds as $childId) {
					if (!in_array($childId, $found, true)) {
						self::refuseRecord($controllerName, $task, $childId);
					}
				}
			}
		}

		// A task of the screen's own may only carry record ids the screen declares (see SCREENS).
		if (!in_array($task, self::READ_TASKS, true) && !in_array($task, self::STORE_TASKS, true) && !in_array($task, self::DELETE_TASKS, true)) {

			$declared = array_merge(
				array('id', 'ids', 'cid'),
				array_keys(isset($screen['params']) ? $screen['params'] : array()),
				array_keys(isset($screen['children']) ? $screen['children'] : array()),
				isset($screen['plain']) ? $screen['plain'] : array(),
				// Approving for a new company sends that company's form: its fields, a store's own ones included.
				// What the manager may not set is ignored (ConfigboxCompanyFromRequest::readPosted()).
				($controllerName === 'companies' && $task === 'decide') ? array_keys(ConfigboxCompanyFromRequest::getFormProperties(ConfigboxApprovals::TYPE_SALES_PARTNER)) : array()
			);

			foreach (array_keys(array_merge($_GET, $_POST)) as $parameter) {

				$parameter = (string) $parameter;
				$looksLikeId = (in_array($parameter, array('id', 'ids', 'cid'), true) || preg_match('/_ids?$/', $parameter) === 1);

				if ($looksLikeId && !in_array($parameter, $declared, true) && count(self::getRequestIds($parameter))) {
					KLog::log('Regional sales manager scope: the task "'.$task.'" of "'.$controllerName.'" was sent the parameter "'.$parameter.'", which looks like a record id and is not declared for that screen in ConfigboxCommerce2ManagerScope::SCREENS.', 'authorization');
					self::refuseScreen($controllerName, $task);
				}
			}

			// A screen without a table has no use for a bare record id either.
			if ($table === '' && count(array_merge(self::getRequestIds('id'), self::getRequestIds('ids'), self::getRequestIds('cid')))) {
				self::refuseScreen($controllerName, $task);
			}
		}

		// A company a manager adds by approving a request is theirs to look after.
		if ($controllerName === 'companies' && $task === 'decide') {
			KRequest::setVar('regional_sales_manager_id', self::getCurrentManagerId());
		}
	}

	/**
	 * @param string $parameter
	 * @return int[] The record ids a request parameter names: one id, a list separated by commas, or an array. Without zeros.
	 */
	protected static function getRequestIds($parameter) {

		$value = KRequest::getVar($parameter, null);

		if ($value === null || $value === '') {
			return array();
		}

		if (!is_array($value)) {
			$value = explode(',', (string) $value);
		}

		$ids = array();

		array_walk_recursive($value, function($item) use (&$ids) {
			$ids[] = (int) $item;
		});

		return array_values(array_unique(array_filter($ids)));
	}

	/**
	 * @param string $parameter
	 * @return int[] The keys of a posted array (unit_price[<line id>]), as record ids. Without zeros.
	 */
	protected static function getRequestKeys($parameter) {

		$value = KRequest::getVar($parameter, null);

		if (!is_array($value)) {
			return array();
		}

		return array_values(array_unique(array_filter(array_map('intval', array_keys($value)))));
	}

	/**
	 * @param string $controllerName
	 * @param string $task
	 * @throws Exception 403
	 */
	protected static function refuseScreen($controllerName, $task) {
		KLog::log('Regional sales manager scope: back-office user '.self::getCurrentUserId().' (manager record '.self::getCurrentManagerId().') was refused the task "'.$task.'" of "'.$controllerName.'".', 'authorization');
		throw new Exception(KText::_('COMMERCE2_MANAGER_SCOPE_NOT_PERMITTED', 'You are signed in as a regional sales manager. This part of ConfigBox is not open to you - you work with your own sales partners, their customers, quotes and orders.'), 403);
	}

	/**
	 * @param string $controllerName
	 * @param string $task
	 * @param string $switch One of SWITCHES
	 * @throws Exception 403
	 */
	protected static function refuseSwitch($controllerName, $task, $switch) {
		KLog::log('Regional sales manager scope: back-office user '.self::getCurrentUserId().' (manager record '.self::getCurrentManagerId().') was refused the task "'.$task.'" of "'.$controllerName.'" - the store does not let its regional sales managers do that ('.self::getSwitchSettingKey($switch).').', 'authorization');
		throw new Exception(self::getSwitchRefusal($switch), 403);
	}

	/**
	 * @param string $tableName One of TABLE_SWITCHES
	 * @return string The first of the table's switches that is off, '' when all are on
	 */
	protected static function getClosedTableSwitch($tableName) {

		foreach (isset(self::TABLE_SWITCHES[$tableName]) ? self::TABLE_SWITCHES[$tableName] : array() as $switch) {
			if (self::isSwitchedOn($switch) == false) {
				return $switch;
			}
		}

		return '';
	}

	/**
	 * @param string $controllerName
	 * @param string $task
	 * @param int    $id
	 * @throws Exception 404 - a record of somebody else's partner is answered like one that does not exist
	 */
	protected static function refuseRecord($controllerName, $task, $id) {
		KLog::log('Regional sales manager scope: back-office user '.self::getCurrentUserId().' (manager record '.self::getCurrentManagerId().') asked for record '.(int) $id.' with the task "'.$task.'" of "'.$controllerName.'", which is not one of theirs.', 'authorization');
		throw new Exception(KText::_('COMMERCE2_MANAGER_SCOPE_NOT_FOUND', 'This record was not found among your sales partners.'), 404);
	}

	/**
	 * The buttons of a list or a form, without those a restricted user may not use. KenedoView runs
	 * every screen's tasks through this, so a button the controller would refuse is not offered.
	 *
	 * @param string  $controllerName
	 * @param array[] $tasks As KenedoModel::getListingTasks() / getDetailsTasks() answer
	 * @return array[]
	 */
	public static function filterPageTasks($controllerName, $tasks) {

		if (self::isRestricted() == false || !is_array($tasks)) {
			return $tasks;
		}

		$controllerName = strtolower((string) $controllerName);
		$screen = isset(self::SCREENS[$controllerName]) ? self::SCREENS[$controllerName] : array('tasks' => array());
		$mayInsert = (isset($screen['table']) && !empty(self::TABLES[$screen['table']]['insert']));
		$mayAddAndDelete = (!isset($screen['table']) || self::mayAddAndDeleteRows($screen['table']));
		$kept = array();

		foreach ($tasks as $task) {

			$name = isset($task['task']) ? (string) $task['task'] : '';

			// What a switch of the store closes is not offered either.
			if (isset(self::TASK_SWITCHES[$controllerName][$name]) && self::isSwitchedOn(self::TASK_SWITCHES[$controllerName][$name]) == false) {
				continue;
			}

			if ($mayAddAndDelete == false && ($name === 'add' || in_array($name, self::DELETE_TASKS, true))) {
				continue;
			}

			// Leaving a form is always possible; "add" opens the form without a record.
			if ($name === 'cancel') {
				$kept[] = $task;
			}
			elseif ($name === 'add') {
				if ($mayInsert && ($screen['tasks'] === '*' || in_array('edit', $screen['tasks'], true))) {
					$kept[] = $task;
				}
			}
			elseif ($screen['tasks'] === '*' || in_array($name, $screen['tasks'], true)) {
				$kept[] = $task;
			}
		}

		return $kept;
	}

	// ----------------------------------------------------------------------------------------------
	// On a write
	// ----------------------------------------------------------------------------------------------

	/** @var bool whileAddingRequestedCompany() runs */
	protected static $addingRequestedCompany = false;

	/**
	 * A regional sales manager adds no companies - except the one an account request they decide on asks for.
	 * Runs $store with that one exception: the new company is theirs to look after, whatever $store was given.
	 * Only ConfigboxCompanyFromRequest::create() uses it, after the approval checked that the request is theirs.
	 *
	 * @param callable $store
	 * @return mixed What $store answers
	 */
	public static function whileAddingRequestedCompany($store) {

		$before = self::$addingRequestedCompany;
		self::$addingRequestedCompany = true;

		try {
			return call_user_func($store);
		}
		finally {
			self::$addingRequestedCompany = $before;
			// The new company belongs to what they see from now on.
			self::flushCache();
		}
	}

	/**
	 * Refuses a restricted user a write that is not theirs, and keeps what they may not change.
	 * KenedoModel::store() calls this first. Nothing happens for other users and other tables.
	 *
	 * @param KenedoModel $model
	 * @param object      $data The record about to be stored; pinned fields are put back on it
	 * @throws KenedoValidationException
	 */
	public static function assertMayStore($model, $data) {

		$tableName = (string) $model->getTableName();

		if (!isset(self::TABLES[$tableName]) || self::isRestricted() == false) {
			return;
		}

		$rule = self::TABLES[$tableName];
		$key = $model->getTableKey();
		$id = isset($data->$key) ? (int) $data->$key : 0;

		// The company of an account request they approve, and the party that stands for it on documents.
		if (self::$addingRequestedCompany && $id === 0 && in_array($tableName, array('#__cbx_company', '#__cbx_party'), true)) {
			if ($tableName === '#__cbx_company') {
				$data->regional_sales_manager_id = self::getCurrentManagerId();
			}
			return;
		}

		if (empty($rule['write']) || ($id === 0 && empty($rule['insert']))) {
			throw new KenedoValidationException(KText::_('COMMERCE2_MANAGER_SCOPE_NO_WRITE', 'As a regional sales manager you cannot add or change this.'));
		}

		// What the store's switches close: a new row of such a table, and the fields of an existing one.
		if ($id === 0 && self::mayAddAndDeleteRows($tableName) == false) {
			throw new KenedoValidationException(self::getSwitchRefusal(self::getClosedTableSwitch($tableName)));
		}

		// A table that is written as a whole with one switch (territories, invitations).
		if ($id !== 0 && !isset(self::FIELD_SWITCHES[$tableName]) && self::mayAddAndDeleteRows($tableName) == false) {
			throw new KenedoValidationException(self::getSwitchRefusal(self::getClosedTableSwitch($tableName)));
		}

		self::assertMayChangeFields($model, $data);

		if ($id !== 0 && self::isVisible($tableName, $id) == false) {
			throw new KenedoValidationException(KText::_('COMMERCE2_MANAGER_SCOPE_NOT_FOUND', 'This record was not found among your sales partners.'));
		}

		// What the row hangs off has to be theirs as well - a row cannot be moved to, or added
		// under, somebody else's partner.
		if (($rule['by'] === 'partner' && $rule['column'] !== 'id') || ($rule['by'] === 'party' && $rule['column'] !== 'id')) {

			$column = $rule['column'];
			$parentId = isset($data->$column) ? (int) $data->$column : 0;
			$visible = ($rule['by'] === 'partner') ? self::getVisiblePartnerIds() : self::getVisiblePartyIds();

			if (!in_array($parentId, $visible, true)) {
				throw new KenedoValidationException(KText::_('COMMERCE2_MANAGER_SCOPE_NOT_FOUND', 'This record was not found among your sales partners.'));
			}
		}

		// Who looks after a company, and what kind of company it is, is the store's decision.
		if ($tableName === '#__cbx_company') {

			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `regional_sales_manager_id`, `company_type` FROM `#__cbx_company` WHERE `id` = ".$id);
			$stored = $db->loadObject();

			if ($stored) {
				$data->regional_sales_manager_id = $stored->regional_sales_manager_id;
				$data->company_type = $stored->company_type;
			}
		}

		// A customer stays with the company that keeps it.
		if ($tableName === '#__cbx_party') {

			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `owner_agent_party_id`, `platform_user_id`, `kind` FROM `#__cbx_party` WHERE `id` = ".$id);
			$stored = $db->loadObject();

			if ($stored) {
				$data->owner_agent_party_id = $stored->owner_agent_party_id;
				$data->platform_user_id = $stored->platform_user_id;
				$data->kind = $stored->kind;
			}
		}
	}

	/**
	 * Refuses a restricted user a deletion that is not theirs. KenedoModel::delete() calls this first.
	 *
	 * @param KenedoModel $model
	 * @param int|int[]   $ids
	 * @throws KenedoValidationException
	 */
	public static function assertMayDelete($model, $ids) {

		$tableName = (string) $model->getTableName();

		if (!isset(self::TABLES[$tableName]) || self::isRestricted() == false) {
			return;
		}

		if (empty(self::TABLES[$tableName]['delete'])) {
			throw new KenedoValidationException(KText::_('COMMERCE2_MANAGER_SCOPE_NO_WRITE', 'As a regional sales manager you cannot add or change this.'));
		}

		if (self::mayAddAndDeleteRows($tableName) == false) {
			throw new KenedoValidationException(self::getSwitchRefusal(self::getClosedTableSwitch($tableName)));
		}

		foreach ((array) $ids as $id) {
			if (self::isVisible($tableName, (int) $id) == false) {
				throw new KenedoValidationException(KText::_('COMMERCE2_MANAGER_SCOPE_NOT_FOUND', 'This record was not found among your sales partners.'));
			}
		}
	}

	// ----------------------------------------------------------------------------------------------
	// In the menu, and at home
	// ----------------------------------------------------------------------------------------------

	/** @return string The manager's home, before routing */
	public static function getHomeLink() {
		return 'index.php?option=com_configbox&controller=managerhome';
	}

	/**
	 * The back-office menu of a restricted user: their home, the Commerce screens narrowed to their
	 * partners, the help. In the shape ConfigboxAdminMenuHelper::getCoreMenuDefinition() answers
	 * with. Site customizations (onConfigboxGetAdminMenu) do not add to it - a screen of a site's own
	 * is not in SCREENS and would refuse them.
	 *
	 * @return array[]
	 */
	public static function getMenuDefinition() {

		$sections = array();

		$sections['home'] = array('items' => array(
			'managerhome' => array('title' => array('COMMERCE2_MANAGER_HOME_TITLE', 'My sales partners'), 'controller' => 'managerhome'),
		));

		if (ConfigboxCommerce2Settings::isEnabled()) {

			$commerce = array(
				'quotes'      => array('title' => 'COMMERCE2_MENU_QUOTES', 'controller' => 'quotes'),
				'salesorders' => array('title' => 'COMMERCE2_MENU_ORDERS', 'controller' => 'salesorders'),
				'companies'   => array('title' => array('COMMERCE2_MENU_COMPANIES', 'Companies'), 'controller' => 'companies'),
				'invitations' => array('title' => array('INVITATION_TITLE', 'Invitations'), 'controller' => 'invitations'),
			);

			if (ConfigboxCommerce2Partner::isEnabled()) {
				$commerce['accountrequests'] = array(
					'title' => array('COMMERCE2_TITLE_ACCOUNT_REQUESTS', 'Account requests'),
					'url'   => KLink::getRoute(ConfigboxViewCompanies::getRequestsLink(), false),
					'ajax'  => true,
					'badge' => ConfigboxViewCompanies::countPendingRequests(),
				);
				$commerce['salespartnermap'] = array('title' => array('COMMERCE2_TITLE_SALES_PARTNER_MAP', 'Sales territories'), 'controller' => 'salespartnermap');
			}

			$commerce['parties'] = array('title' => 'COMMERCE2_MENU_PARTIES', 'controller' => 'parties');

			$sections['commerce2'] = array('listClass' => 'cb-menu-list-commerce2', 'items' => array(
				'commerce2' => array('title' => 'COMMERCE2_MENU_GROUP', 'children' => $commerce),
			));
		}

		// Named for the recommendations (supervisor, a group's people, an assignee): their list.
		if (ConfigboxRecommendationWorkflow::maySeeList()) {
			$sections['assistant'] = array('items' => array(
				'adminchatrecommendations' => array('title' => 'Recommendations', 'controller' => 'adminchatrecommendations'),
			));
		}

		$sections['system'] = array('items' => array(
			'adminhelp' => array('title' => 'Help', 'controller' => 'adminhelp'),
		));

		return $sections;
	}

	// ----------------------------------------------------------------------------------------------
	// The link
	// ----------------------------------------------------------------------------------------------

	/**
	 * The back-office users a manager's record can be linked to, as the host names them.
	 *
	 * @return string[] user id => "Name (username)"
	 */
	public static function getBackOfficeUserChoices() {

		static $choices = null;

		if ($choices !== null) {
			return $choices;
		}

		$choices = array();

		try {
			$users = (array) KenedoPlatform::p()->getBackOfficeUsers();
		}
		catch (Throwable $e) {
			KLog::log('Regional sales manager scope: the platform could not list its back-office users. '.$e->getMessage(), 'error');
			$users = array();
		}

		foreach ($users as $user) {
			$name = trim((string) $user->name);
			$login = trim((string) (!empty($user->username) ? $user->username : $user->email));
			$choices[(int) $user->id] = ($name !== '' && $name !== $login) ? $name.' ('.$login.')' : $login;
		}

		return $choices;
	}

	/** Forget what this request has found out (after a manager's record or a company was stored). */
	public static function flushCache() {
		self::$state = null;
		self::$partnerIds = null;
		self::$partyIds = null;
		self::$requestIds = null;
	}

}
