<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Access\ReadyRoles;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\HostGroups;
use Rovexo\CbxCore\Framework\Platform\StaffRights;

/**
 * ConfigboxSetupGroups — the host's user groups for the store's kinds of account (Joomla user groups;
 * WordPress roles and Magento customer groups once their platforms implement it). Part of the
 * dashboard's setup checklist (ConfigboxSetupChecks).
 *
 * THE KINDS (roles), and why each has a group of its own:
 *
 *   customers  "Direct customers" - people who buy for themselves. A group of their own lets the site
 *              show them pages, menus and modules the partners do not get (and the other way round).
 *              Under the group new accounts get (Registered), so they may sign in to the site.
 *   partners   "Sales partners" - the people of approved sales partners. Same reason; under
 *              Registered as well.
 *   managers   "Regional sales managers" - back-office users who look after their own sales partners
 *              only. May log in to the administrator and open ConfigBox, and carry "Regional sales manager
 *              only". Found by that permission on any group.
 *   staff      "Store staff" - of a store that set up its groups before 4.2. What staff may do is in the
 *              roles of the screen Permissions (ReadyRoles).
 *
 * Not proposed: a group for a sales partner's ADMINISTRATORS. Who administers a partner is a role
 * inside that company (ConfigboxCommerce2Mandate), it differs per company and changes there; a host
 * group would have to follow it and grants nothing the role does not already.
 *
 * WHICH GROUP IS WHOSE: the button remembers the group it made or found per kind (system variable
 * setup_platform_group_<role>). Without that, a group is found by the platform: the managers' by its
 * permission, the others by title (the translated title, the English one, and the titles earlier
 * setup scripts used: "CBX Regional Managers", "CBX Back Office").
 *
 * ACCOUNTS LAND IN THEIR GROUP at sign-in (applyToAccount(), called by ConfigboxUserHelper::onLoginUser)
 * and when they are made (ConfigboxUserHelper::createPlatformUser): somebody of an approved sales
 * partner gets "Sales partners", any other customer "Direct customers", an approver or administrator
 * of a customer's company also "Approvers" - only into a group the store set up (or the install
 * made). Somebody who applied as a sales partner and waits gets neither: the request page registers
 * and signs the visitor in with the placement suspended ($suspended) and files the request first.
 * The linked users of the regional sales managers are put into theirs by the button.
 *
 * WHAT THE STORE GAVE BY ITSELF (since 3.8.225, #__cbx_website_group_auto): when this placement (or
 * the backfill) ADDS an account to a group of a kind - the account was not in it - it notes that per
 * account and group (recordAutomatic()). Groups are otherwise never taken away, with one exception:
 * when somebody becomes a sales partner's person (ConfigboxCommerce2Partner::addPersonParty()), the
 * "Direct customers" membership the store gave them by itself is taken away again (leaveAutomatic()).
 * A membership without a note - given by an administrator, or older than 3.8.225 - is never touched,
 * and an administrator's own add or remove of a group clears the note (forgetAutomatic(),
 * ConfigboxGroupAssignment): from then on the membership is theirs.
 *
 * APPROVALS (since 3.8.162, ConfigboxApprovals):
 *
 *   approvers        "Approvers" - everybody who decides approvals on the website: the store's own
 *                    approvers (below) and the approvers of customers' companies. Under Registered.
 *                    Carries no permission itself: a company's approver decides their company's
 *                    orders and nothing of the store's.
 *   store_approvers  "Store approvers" - people who decide the STORE's approvals (account requests,
 *                    held agent orders, prices ...) without working in the back office. Under
 *                    "Approvers", and made with the permissions to decide (ReadyRoles).
 *
 * ACCESS LEVELS (Joomla; ensureAccessLevels()): "Sales partners", "Direct customers" and "Approvers",
 * each with its group and the Super Users - "Approvers" also with the store staff and the regional
 * sales managers - so a menu item can be shown to them only. The Approvals menu item uses "Approvers".
 *
 * ON INSTALL AND UPGRADE (ensureAll(), migration 3.8.162) every group and level is made where it is
 * missing - not only the ones the store's switches want. A
 * group whose parent is not there (a site that deleted Registered) is left out and remembered
 * (setup_groups_missing_parent); the setup checklist says so and what to do.
 */
class ConfigboxSetupGroups {

	const ROLES = array('customers', 'partners', 'approvers', 'store_approvers', 'pricers', 'managers', 'staff');

	/** The roles that get an access level of their own. */
	const LEVEL_ROLES = array('partners', 'customers', 'approvers', 'pricers');

	/**
	 * Kinds of a store that set its groups up before 4.2. They are found and used where they are; no new ones are
	 * made: "Quote pricing" joined the store's approvers, and staff get the roles of the screen Permissions.
	 */
	const EARLIER_ROLES = array('pricers', 'staff');

	/** Kinds whose group is given permissions when it is made: kind => ready-made role (ReadyRoles) */
	const READY_ROLES = array('store_approvers' => ReadyRoles::WEBSITE_APPROVER, 'managers' => ReadyRoles::REGIONAL_MANAGER);

	const VAR_PREFIX = 'setup_platform_group_';

	const LEVEL_VAR_PREFIX = 'setup_platform_level_';

	/** JSON list of the roles whose group could not be made for want of its parent */
	const MISSING_PARENT_VAR = 'setup_groups_missing_parent';

	/** @var string[] Test seam (testautomation approvalsProbe): roles whose parent group counts as missing */
	public static $pretendParentMissing = array();

	/**
	 * @var bool While true, applyToAccount() places nobody - set around a sales partner applicant's
	 *           registration and first sign-in, before their request is filed (the store decides their kind).
	 */
	public static $suspended = false;

	/** @var array role => group id, per request */
	protected static $memo = array();

	/**
	 * @return bool Whether the platform can set up groups (Joomla: yes; WordPress, Magento: not yet)
	 */
	public static function isAvailable() {
		return (bool) KenedoPlatform::p()->supportsPlatformGroupSetup();
	}

	/**
	 * @return string[] The kinds the store needs a group for now: direct customers while they are on,
	 *                  sales partners and their managers while partners are on, the approvers with Commerce.
	 */
	public static function getWantedRoles() {

		$roles = array();

		if (ConfigboxCommerce2CustomerArea::isEnabled()) {
			$roles[] = 'customers';
		}

		if (ConfigboxCommerce2Partner::isEnabled()) {
			$roles[] = 'partners';
			$roles[] = 'managers';
		}

		if (ConfigboxCommerce2Settings::isEnabled()) {
			$roles[] = 'approvers';
			$roles[] = 'store_approvers';
			$roles[] = 'pricers';
		}

		$roles[] = 'staff';
		$roles = array_values(array_diff($roles, self::getEarlierRoles()));

		return $roles;
	}

	/**
	 * @param string $role
	 * @return string The title a new group of that kind gets
	 */
	public static function getTitle($role) {
		switch ($role) {
			case 'customers':       return KText::_('SETUP_GROUP_CUSTOMERS', 'Direct customers');
			case 'partners':        return KText::_('SETUP_GROUP_PARTNERS', 'Sales partners');
			case 'approvers':       return KText::_('SETUP_GROUP_APPROVERS', 'Approvers');
			case 'store_approvers': return KText::_('SETUP_GROUP_STORE_APPROVERS', 'Store approvers');
			case 'pricers':         return KText::_('SETUP_GROUP_PRICERS', 'Quote pricing');
			case 'managers':        return KText::_('SETUP_GROUP_MANAGERS', 'Regional sales managers');
			default:                return KText::_('SETUP_GROUP_STAFF', 'Store staff');
		}
	}

	/**
	 * @param string $role
	 * @return string What the group is for, in a few words ("Approve requests") - the label beside its name in the
	 *                setup assistant's dialog "Create the website groups"
	 */
	public static function getKindLabel($role) {
		switch ($role) {
			case 'customers':       return KText::_('SETUP_GROUP_KIND_CUSTOMERS', 'Direct customers');
			case 'partners':        return KText::_('SETUP_GROUP_KIND_PARTNERS', 'Sales partners');
			case 'approvers':       return KText::_('SETUP_GROUP_KIND_APPROVERS', 'Approvals on the website');
			case 'store_approvers': return KText::_('SETUP_GROUP_KIND_STORE_APPROVERS', 'Approve requests');
			case 'pricers':         return KText::_('SETUP_GROUP_KIND_PRICERS', 'Price quotes');
			case 'managers':        return KText::_('SETUP_GROUP_KIND_MANAGERS', 'Regional sales managers');
			default:                return KText::_('SETUP_GROUP_KIND_STAFF', 'Store staff');
		}
	}

	/**
	 * @param string $role One of LEVEL_ROLES
	 * @return string The title of the access level of that kind
	 */
	public static function getLevelTitle($role) {
		switch ($role) {
			case 'customers': return KText::_('SETUP_LEVEL_CUSTOMERS', 'Direct customers');
			case 'partners':  return KText::_('SETUP_LEVEL_PARTNERS', 'Sales partners');
			case 'pricers':   return KText::_('SETUP_LEVEL_PRICERS', 'Quote pricing');
			default:          return KText::_('SETUP_LEVEL_APPROVERS', 'Approvers');
		}
	}

	/**
	 * @param string $role
	 * @return string Who the group is for and what it may do, for the checklist
	 */
	public static function getPurpose($role) {
		switch ($role) {
			case 'customers': return KText::_('SETUP_GROUP_CUSTOMERS_PURPOSE', 'People who buy for themselves. They can sign in to the website.');
			case 'partners':  return KText::_('SETUP_GROUP_PARTNERS_PURPOSE', 'The people of your sales partners. They can sign in to the website.');
			case 'approvers': return KText::_('SETUP_GROUP_APPROVERS_PURPOSE', 'Everybody who decides approvals on the website: your own approvers and the approvers of your customers’ companies. The Approvals page is shown to them.');
			case 'store_approvers': return KText::_('SETUP_GROUP_STORE_APPROVERS_PURPOSE', 'People who decide your store’s approvals on the website – account requests, orders of AI agents, prices – without working in the back office.');
			case 'pricers':   return KText::_('SETUP_GROUP_PRICERS_PURPOSE', 'People who price quotes that wait for prices (manual pricing), on the website – without working in the back office.');
			case 'managers':  return KText::_('SETUP_GROUP_MANAGERS_PURPOSE', 'Back-office users who look after their own sales partners only. They can open CBX, but not its settings.');
			default:          return KText::_('SETUP_GROUP_STAFF_PURPOSE', 'Your staff. They can open CBX in the back office, but not its settings.');
		}
	}

	/**
	 * @param string $role
	 * @return string[] Titles a group of that kind may carry
	 */
	protected static function getKnownTitles($role) {

		$english = array('customers' => 'Direct customers', 'partners' => 'Sales partners', 'approvers' => 'Approvers', 'store_approvers' => 'Store approvers', 'pricers' => 'Quote pricing', 'managers' => 'Regional sales managers', 'staff' => 'Store staff');
		$earlier = array('managers' => array('CBX Regional Managers'), 'staff' => array('CBX Back Office'));

		$titles = array(self::getTitle($role), isset($english[$role]) ? $english[$role] : '');

		if (isset($earlier[$role])) {
			$titles = array_merge($titles, $earlier[$role]);
		}

		return array_values(array_unique(array_filter($titles)));
	}

	/**
	 * @param string $role
	 * @return int|string The group the button remembered for the kind, if it is still there; 0 otherwise
	 */
	public static function getStoredGroupId($role) {

		$stored = ConfigboxSystemVars::getVar(self::VAR_PREFIX.$role);

		if ($stored && KenedoPlatform::p()->getPlatformGroupTitle($stored) !== '') {
			return is_numeric($stored) ? (int) $stored : $stored;
		}

		return 0;
	}

	/** Forget the groups found in this request (after the settings changed one). */
	public static function flushCache() {
		self::$memo = array();
	}

	/**
	 * @param string $role
	 * @return int|string The host's group for the kind - remembered or found; 0 when there is none
	 */
	public static function getGroupId($role) {

		if (!array_key_exists($role, self::$memo)) {
			$groupId = self::getStoredGroupId($role);
			if (!$groupId) {
				$groupId = KenedoPlatform::p()->findPlatformGroupForRole($role, self::getKnownTitles($role));
			}
			self::$memo[$role] = $groupId;
		}

		return self::$memo[$role];
	}

	/**
	 * @return string[] The kinds the store needs a group for and has none
	 */
	public static function getMissingRoles() {

		if (self::isAvailable() == false) {
			return array();
		}

		$missing = array();

		foreach (self::getWantedRoles() as $role) {
			if (!self::getGroupId($role)) {
				$missing[] = $role;
			}
		}

		return $missing;
	}

	/**
	 * @return object[] The back-office users linked to a regional sales manager who are not in the
	 *                  managers' group (id, name) - empty while there is no such group
	 */
	public static function getManagersOutsideGroup() {

		if (self::isAvailable() == false || ConfigboxCommerce2Partner::isEnabled() == false) {
			return array();
		}

		$groupId = self::getGroupId('managers');

		if (!$groupId || ConfigboxUpdateHelper::tableFieldExists('#__cbx_regional_sales_manager', 'platform_user_id') == false) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `display_name` AS `name`, `platform_user_id` FROM `#__cbx_regional_sales_manager` WHERE `platform_user_id` IS NOT NULL AND `platform_user_id` <> 0 ORDER BY `display_name`");
		$managers = (array) $db->loadObjectList();

		$outside = array();

		foreach ($managers as $manager) {
			if (KenedoPlatform::p()->isUserInPlatformGroup($manager->platform_user_id, $groupId) == false) {
				$outside[] = $manager;
			}
		}

		return $outside;
	}

	/**
	 * The button "Create the missing groups": makes the groups that are missing, remembers every
	 * group of a kind the store needs (made or found - so accounts land in them from now on), and puts
	 * the linked users of the regional sales managers into theirs. Running it again changes nothing.
	 *
	 * @param string[] $titles role => the title the owner gave the new group (the setup assistant's dialog
	 *                         "Create the website groups"); a role left out gets getTitle()
	 * @return array created (titles), assigned (number of managers put in their group), failed (titles)
	 */
	public static function createMissing(array $titles = array()) {
		return self::ensureRoles(self::getWantedRoles(), $titles);
	}

	/**
	 * What install and upgrade do (migration 3.8.162): every group of the store's setup where it is
	 * missing, whatever the switches say today, and their access levels. Running it again changes nothing.
	 *
	 * @return array created, assigned, failed (titles), missingParent (titles), levels (titles made or completed)
	 */
	public static function ensureAll() {
		return self::ensureRoles(array_values(array_diff(self::ROLES, self::getEarlierRoles())));
	}

	/**
	 * @param string[] $roles
	 * @param string[] $titles role => title of a group made now (else getTitle())
	 * @return array
	 */
	protected static function ensureRoles(array $roles, array $titles = array()) {

		$result = array('created' => array(), 'assigned' => 0, 'failed' => array(), 'missingParent' => array(), 'levels' => array(), 'granted' => array(), 'siteLogin' => array());

		if (self::isAvailable() == false) {
			return $result;
		}

		$platform = KenedoPlatform::p();
		$missingParent = array();

		// In ROLES' order: Approvers comes before Store approvers, which goes under it.
		foreach (self::ROLES as $role) {

			if (!in_array($role, $roles, true)) {
				continue;
			}

			$groupId = self::getGroupId($role);

			if (!$groupId) {

				if (self::isParentMissing($role)) {
					$missingParent[] = $role;
					$result['missingParent'][] = self::getTitle($role);
					KLog::log('Setup: the group "'.self::getTitle($role).'" was not made - the group it belongs under (Registered) is not there.', 'warning');
					continue;
				}

				$title = (isset($titles[$role]) && trim((string) $titles[$role]) !== '') ? trim((string) $titles[$role]) : self::getTitle($role);
				$groupId = $platform->createPlatformGroupForRole($role, $title);

				if ($groupId) {
					$result['created'][] = $title;
					self::giveRights($role, $groupId);
				}
				else {
					$result['failed'][] = $title;
					continue;
				}
			}

			ConfigboxSystemVars::setVar(self::VAR_PREFIX.$role, (string) $groupId);
			self::$memo[$role] = $groupId;
		}

		ConfigboxSystemVars::setVar(self::MISSING_PARENT_VAR, json_encode(array_values($missingParent)));

		foreach (self::getManagersOutsideGroup() as $manager) {
			if ($platform->addUserToPlatformGroup($manager->platform_user_id, self::getGroupId('managers'))) {
				$result['assigned']++;
			}
		}

		// A host whose roles CBX does not keep the rights of: its groups get the two capabilities to decide
		if (Cbx::get(StaffRights::class)->hasRoles() == false && method_exists($platform, 'seedCapability')) {
			foreach (array(ConfigboxApprovals::CAPABILITY => 'store_approvers', ConfigboxQuotePricing::CAPABILITY => 'pricers') as $capability => $group) {
				$result['granted'] = array_merge($result['granted'], (array) $platform->seedCapability($capability, array_values(array_filter(array(self::getGroupId($group), self::getGroupId('staff'), self::getGroupId('managers'))))));
			}
			ConfigboxApprovals::flushCache();
			ConfigboxQuotePricing::flushCache();
		}

		// The back-office groups sit under Public, which may not sign in on the website - but their
		// members decide on the storefront page Approvals as well.
		if (method_exists($platform, 'grantSiteLogin')) {
			$result['siteLogin'] = (array) $platform->grantSiteLogin(array_values(array_filter(array(self::getGroupId('staff'), self::getGroupId('managers')))));
		}

		$result['levels'] = self::ensureAccessLevels();

		return $result;
	}

	/**
	 * @param string $role
	 * @return bool Whether a new group of the kind belongs under another one that is not there. Never on a host whose
	 *              groups have no parents (WordPress's roles)
	 */
	protected static function isParentMissing($role) {

		if (in_array($role, self::$pretendParentMissing, true)) {
			return true;
		}

		$container = Cbx::container();

		if (!$container->has(HostGroups::class)) {
			return false;
		}

		$groups = $container->get(HostGroups::class);

		return $groups->hasSetupGroupParents() && !$groups->findSetupGroupParent($role);
	}

	/**
	 * @return string[] The kinds no new group is made for: none on a host without the roles of the screen Permissions
	 */
	protected static function getEarlierRoles() {
		return Cbx::get(StaffRights::class)->hasRoles() ? self::EARLIER_ROLES : array();
	}

	/**
	 * The permissions a group is made with. A group that was there keeps those it has: they are the store's.
	 *
	 * @param string     $role
	 * @param int|string $groupId
	 */
	protected static function giveRights($role, $groupId) {
		if (isset(self::READY_ROLES[$role]) && Cbx::get(StaffRights::class)->hasRoles()) {
			Cbx::get(ReadyRoles::class)->giveRights(self::READY_ROLES[$role], $groupId);
		}
	}

	/**
	 * @return string[] The roles whose group could not be made because its parent group is missing
	 */
	public static function getMissingParentRoles() {
		$roles = json_decode((string) ConfigboxSystemVars::getVar(self::MISSING_PARENT_VAR), true);
		return is_array($roles) ? array_values(array_filter(array_map('strval', $roles), function($role) {
			return !ConfigboxSetupGroups::getGroupId($role);
		})) : array();
	}

	/**
	 * Access levels for showing a menu item to one kind of account only. A platform without them
	 * (WordPress, Magento) has none to make.
	 *
	 * @return string[] The titles of the levels there are now
	 */
	public static function ensureAccessLevels() {

		$platform = KenedoPlatform::p();
		$done = array();

		if (!method_exists($platform, 'ensurePlatformAccessLevel')) {
			return $done;
		}

		foreach (self::LEVEL_ROLES as $role) {

			$groupId = self::getGroupId($role);

			if (!$groupId) {
				continue;
			}

			$groupIds = array($groupId);

			// The page for approvals is for the store's staff and managers too, and so is the one for pricing.
			if ($role === 'approvers') {
				$groupIds = array_merge($groupIds, array_filter(array(self::getGroupId('store_approvers'), self::getGroupId('staff'), self::getGroupId('managers'))));
			}
			elseif ($role === 'pricers') {
				$groupIds = array_merge($groupIds, array_filter(array(self::getGroupId('staff'), self::getGroupId('managers'))));
			}

			$levelId = (int) $platform->ensurePlatformAccessLevel(self::getLevelTitle($role), $groupIds, (int) ConfigboxSystemVars::getVar(self::LEVEL_VAR_PREFIX.$role));

			if ($levelId) {
				ConfigboxSystemVars::setVar(self::LEVEL_VAR_PREFIX.$role, (string) $levelId);
				$done[] = self::getLevelTitle($role);
			}
		}

		return $done;
	}

	/**
	 * @param string $role One of LEVEL_ROLES
	 * @return int The access level of that kind, 0 when there is none (any more)
	 */
	public static function getLevelId($role) {

		$platform = KenedoPlatform::p();
		$levelId = (int) ConfigboxSystemVars::getVar(self::LEVEL_VAR_PREFIX.$role);

		if (!$levelId || !method_exists($platform, 'getPlatformAccessLevelTitle') || $platform->getPlatformAccessLevelTitle($levelId) === '') {
			// A store without a level for quote pricing shows those pages to the approvers
			return ($role === 'pricers') ? self::getLevelId('approvers') : 0;
		}

		return $levelId;
	}

	/**
	 * @return string[] The kinds whose access level is missing (on a platform that has levels)
	 */
	public static function getMissingLevels() {

		if (!\Rovexo\CbxCore\Cbx::container()->has(\Rovexo\CbxCore\Framework\Platform\HostGroups::class) || !\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Platform\HostGroups::class)->hasAccessLevels()) {
			return array();
		}

		$missing = array();

		foreach (self::LEVEL_ROLES as $role) {
			if (self::getGroupId($role) && !self::getLevelId($role)) {
				$missing[] = $role;
			}
		}

		return $missing;
	}

	/**
	 * Puts a storefront account into the group of its kind, at sign-in. Does nothing until the store
	 * set up the groups with the button; never takes a group away.
	 *
	 * @param int|string $platformUserId
	 * @return void
	 */
	public static function applyToAccount($platformUserId) {

		try {

			if (self::$suspended || !$platformUserId || self::isAvailable() == false || ConfigboxCommerce2Settings::isEnabled() == false) {
				return;
			}

			// The site's administrators and back-office users keep the groups they have.
			if (method_exists(KenedoPlatform::p(), 'isPlatformBackOfficeUser') && KenedoPlatform::p()->isPlatformBackOfficeUser($platformUserId)) {
				return;
			}

			$partyId = (int) ConfigboxCommerce2Party::getPartyIdByPlatformUserId($platformUserId);
			$role = '';

			if ($partyId && ConfigboxCommerce2Partner::isEnabled() && ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId)) {
				$role = 'partners';
			}
			elseif ($partyId && ConfigboxCommerce2Partner::getPartnerForParty($partyId)) {
				// Was a sales partner's person (or the company is paused): neither kind until the store decides.
				$role = '';
			}
			elseif ($partyId && ConfigboxCommerce2Partner::isEnabled() && ConfigboxCommerce2Partner::getStateForParty($partyId) === 'pending') {
				// Applied as a sales partner and waits. There is no company yet, so the check above does not
				// see them - and the next sign-in made them a direct customer.
				$role = '';
			}
			elseif (ConfigboxCommerce2CustomerArea::isEnabled()) {
				$role = 'customers';
			}

			$roles = ($role !== '') ? array($role) : array();

			// An approver or administrator of a customer's company sees the Approvals page.
			if (self::isCompanyApprover($platformUserId)) {
				$roles[] = 'approvers';
			}

			foreach ($roles as $oneRole) {
				$groupId = self::getStoredGroupId($oneRole);
				if ($groupId) {
					self::addAutomatically($platformUserId, $groupId, $oneRole);
				}
			}

		}
		catch (Throwable $e) {
			// Never let this break a sign-in.
			KLog::log('Putting account '.$platformUserId.' into its group failed: '.$e->getMessage(), 'error');
		}
	}


	/**
	 * @param int|string $platformUserId
	 * @return bool Whether the account is an approver or administrator of a customer's company
	 */
	public static function isCompanyApprover($platformUserId) {
		$partyId = (int) ConfigboxCommerce2Party::getPartyIdByPlatformUserId($platformUserId);
		$membership = $partyId ? ConfigboxCommerce2Mandate::getMembership($partyId) : null;
		return $membership && in_array($membership->role, array(ConfigboxCommerce2Mandate::ROLE_APPROVER, ConfigboxCommerce2Mandate::ROLE_ADMIN), true);
	}

	// ================================================================================================
	// Memberships the store gave by itself (#__cbx_website_group_auto, 3.8.225)
	// ================================================================================================

	/**
	 * Adds the account to a group of a kind, noting it as given by the store when it was not in the
	 * group before.
	 *
	 * @param int|string $platformUserId
	 * @param int|string $groupId
	 * @param string     $role
	 * @return bool Whether the account is in the group now
	 */
	public static function addAutomatically($platformUserId, $groupId, $role) {

		$platform = KenedoPlatform::p();
		$wasIn = $platform->isUserInPlatformGroup($platformUserId, $groupId);

		if ($wasIn) {
			return true;
		}

		if ($platform->addUserToPlatformGroup($platformUserId, $groupId) == false) {
			return false;
		}

		self::recordAutomatic($platformUserId, $groupId, $role);
		return true;
	}

	/**
	 * Notes that the store put the account into the group by itself.
	 *
	 * @param int|string $platformUserId
	 * @param int|string $groupId
	 * @param string     $role
	 */
	public static function recordAutomatic($platformUserId, $groupId, $role) {

		if (ConfigboxUpdateHelper::tableExists('#__cbx_website_group_auto') == false) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("INSERT IGNORE INTO `#__cbx_website_group_auto` (`platform_user_id`, `group_id`, `role`, `added_at`) VALUES (:user, :grp, :role, :now)", array(
			'user' => (string) $platformUserId,
			'grp'  => (string) $groupId,
			'role' => (string) $role,
			'now'  => KenedoTimeHelper::getFormattedOnly('now', 'datetime'),
		));
		$db->query();
	}

	/**
	 * Clears the note - an administrator added or removed the group by hand, so the membership is theirs.
	 *
	 * @param int|string $platformUserId
	 * @param int|string $groupId
	 */
	public static function forgetAutomatic($platformUserId, $groupId) {

		if (ConfigboxUpdateHelper::tableExists('#__cbx_website_group_auto') == false) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("DELETE FROM `#__cbx_website_group_auto` WHERE `platform_user_id` = :user AND `group_id` = :grp", array(
			'user' => (string) $platformUserId,
			'grp'  => (string) $groupId,
		));
		$db->query();
	}

	/**
	 * @param int|string $platformUserId
	 * @param int|string $groupId
	 * @return bool Whether the store put the account into the group by itself (and nobody changed it since)
	 */
	public static function isAutomatic($platformUserId, $groupId) {

		if (ConfigboxUpdateHelper::tableExists('#__cbx_website_group_auto') == false) {
			return false;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_website_group_auto` WHERE `platform_user_id` = :user AND `group_id` = :grp", array(
			'user' => (string) $platformUserId,
			'grp'  => (string) $groupId,
		));

		return ((int) $db->loadResult() > 0);
	}

	/**
	 * Takes the account out of the group of a kind - only when the store put it there by itself.
	 *
	 * @param int|string $platformUserId
	 * @param string     $role e.g. customers
	 * @return bool Whether it was taken out
	 */
	public static function leaveAutomatic($platformUserId, $role) {

		try {

			$groupId = self::getStoredGroupId($role);

			if (!$platformUserId || !$groupId || self::isAutomatic($platformUserId, $groupId) == false) {
				return false;
			}

			if (KenedoPlatform::p()->removeUserFromPlatformGroup($platformUserId, $groupId) == false) {
				return false;
			}

			self::forgetAutomatic($platformUserId, $groupId);
			KLog::log('Account '.$platformUserId.' left the website group of "'.$role.'" the store had given it by itself.', 'debug');
			return true;
		}
		catch (Throwable $e) {
			KLog::log('Taking account '.$platformUserId.' out of the group of "'.$role.'" failed: '.$e->getMessage(), 'error');
			return false;
		}
	}

	/**
	 * Somebody became a sales partner's person: the "Direct customers" membership the store gave them by
	 * itself goes, and they get their group of a kind now (not only at their next sign-in).
	 *
	 * @param int|string $platformUserId
	 */
	public static function onBecamePartner($platformUserId) {

		if (!$platformUserId || self::isAvailable() == false) {
			return;
		}

		// The approval was just written: read it fresh, not from this request's memo.
		ConfigboxCommerce2Partner::flushCache();
		self::leaveAutomatic($platformUserId, 'customers');
		self::applyToAccount($platformUserId);
	}
}
