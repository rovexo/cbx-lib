<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Platform\StaffPerson;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Platform\StaffRole;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * KenedoPlatformMagento2StaffRights - CBX's permissions in Magento's admin roles. A role is an admin role
 * (authorization_role, role_type G); a permission is an ACL resource below Rovexo_Cbx::configbox, `quotes:view`
 * being Rovexo_Cbx::perm_quotes_view (getResource()). The module's etc/acl.xml names the component's permissions,
 * and Rovexo\Cbx\Plugin\Acl\OwnAreas adds the areas of a store's customization, so Magento's own role editor shows
 * them all and keeps their rules when somebody saves a role there.
 *
 * READ FROM THE RULES, NOT THROUGH MAGENTO'S ACL. A resource Magento's ACL does not know yet (an area a
 * customization added after a role was saved) inherits from its parent there, which would give it to every role that
 * opens CBX. CBX counts a permission as given only where the role's rule for it says allow.
 *
 * ONE ROLE PER PERSON. An admin user has exactly one role in Magento. CBX gives a person one role, and makes a role
 * with what several have (combineRoles()) where somebody needs more than one.
 *
 * FULL ADMINISTRATORS are roles with all resources (Magento_Backend::all). Their rights are not changed here, and
 * nobody is made one or stops being one here.
 *
 * NO WEBSITE ROLES. Admin users only sign in to the back office. They are also the people named for requests under
 * Permissions > Who handles what; customers are not.
 *
 * Used by KenedoPlatformMagento2 only; everything else asks Rovexo\CbxCore\Framework\Platform\StaffRights.
 */
class KenedoPlatformMagento2StaffRights {

	/** Everything in Magento */
	const FULL = 'Magento_Backend::all';

	/** Magento's back office itself. Magento's role editor allows it to every role with anything ticked */
	const BACK_OFFICE = 'Magento_Backend::admin';

	/** The menu entry that leads to CBX */
	const ENTRY = 'Rovexo_Cbx::administration';

	/** CBX in Magento's back office, and its menu */
	const OPENS = array('Rovexo_Cbx::configbox', 'Rovexo_Cbx::administration');

	/** Whoever carries it sees only their own sales partners */
	const REGIONAL = 'Rovexo_Cbx::regional_manager_only';

	/** May change admin roles in Magento */
	const EDIT_ROLES = 'Magento_User::acl_roles';

	/** May change admin users in Magento */
	const EDIT_USERS = 'Magento_User::acl_users';

	/** The resources of CBX before 4.2, and what takes their place */
	const BEFORE = array(
		'Rovexo_Cbx::settings' => array('settings:manage'),
		'Rovexo_Cbx::approvals' => array('customers:approve', 'orders:approve'),
		'Rovexo_Cbx::price_quotes' => array('quotes:price'),
		'Rovexo_Cbx::recommendations' => array('conversations:manage'),
	);

	/** The areas of the everyday work, for the roles that open CBX. Not the conversations: what visitors wrote is for the full administrators */
	const EVERYDAY = array('catalog:manage', 'materials:manage', 'quotes:manage', 'orders:manage', 'payments:manage', 'customers:manage');

	/** Magento's user type of admin users in authorization_role (Magento\Authorization\Model\UserContextInterface::USER_TYPE_ADMIN) */
	const USER_TYPE_ADMIN = 2;

	/** @var array<int, string[]>|null role id => the resources its rules allow; for the request */
	protected $allowed = null;

	/**
	 * @param string $permission quotes:view
	 * @return string Rovexo_Cbx::perm_quotes_view
	 */
	public static function getResource($permission) {
		return 'Rovexo_Cbx::perm_'.str_replace(Permissions::SEPARATOR, '_', (string) $permission);
	}

	/**
	 * @return array<string, string> Every permission there is => its resource
	 */
	protected function getResources() {
		$resources = array();
		foreach (Cbx::get(Permissions::class)->getAll() as $permission) {
			$resources[$permission] = self::getResource($permission);
		}
		return $resources;
	}

	/** @return KenedoDatabaseMagento2 */
	protected function getDb() {
		return KenedoPlatform::getDb();
	}

	/** @return \Magento\Framework\ObjectManagerInterface */
	protected function getObjectManager() {
		return \Magento\Framework\App\ObjectManager::getInstance();
	}

	/**
	 * @return array<int, string[]> Every admin role => the resources its rules allow
	 */
	protected function loadAllowed() {

		if ($this->allowed !== null) {
			return $this->allowed;
		}

		$db = $this->getDb();
		$db->setQuery("SELECT r.`role_id`, ru.`resource_id`
			FROM `authorization_role` AS r
			LEFT JOIN `authorization_rule` AS ru ON ru.`role_id` = r.`role_id` AND ru.`permission` = 'allow'
			WHERE r.`role_type` = 'G' AND r.`user_type` = '".self::USER_TYPE_ADMIN."'
			ORDER BY r.`role_id`, ru.`resource_id`");

		$allowed = array();

		foreach ($db->loadObjectList() ?: array() as $row) {
			$allowed[(int) $row->role_id] = isset($allowed[(int) $row->role_id]) ? $allowed[(int) $row->role_id] : array();
			if ($row->resource_id !== null) {
				$allowed[(int) $row->role_id][] = (string) $row->resource_id;
			}
		}

		return $this->allowed = $allowed;
	}

	/** Magento's rules may have changed: the next question reads them again */
	public function forget() {
		$this->allowed = null;
	}

	/**
	 * @param int $accountId admin_user.user_id
	 * @return int The account's role; 0 for an account without one, or none that is active
	 */
	protected function getRoleOfAccount($accountId, $onlyActive = true) {
		$db = $this->getDb();
		$db->setPreparedQuery("SELECT ur.`parent_id` FROM `admin_user` AS u
			JOIN `authorization_role` AS ur ON ur.`user_id` = u.`user_id` AND ur.`role_type` = 'U' AND ur.`user_type` = '".self::USER_TYPE_ADMIN."'
			WHERE u.`user_id` = :id".($onlyActive ? " AND u.`is_active` = 1" : ''),
			array('id' => (int) $accountId));
		return (int) $db->loadResult();
	}

	/**
	 * @param int    $accountId
	 * @param string $resource
	 * @return bool Whether the account is active and its role allows the resource, or everything
	 */
	public function accountHasResource($accountId, $resource) {
		$roleId = $this->getRoleOfAccount($accountId);
		$allowed = $this->loadAllowed();
		return $roleId && isset($allowed[$roleId]) && (in_array(self::FULL, $allowed[$roleId], true) || in_array((string) $resource, $allowed[$roleId], true));
	}

	/**
	 * @param int[]|string[] $resources Of one role
	 * @param string $permission
	 * @return bool `manage` counts for `view`
	 */
	protected function allowsPermission(array $resources, $permission) {

		if (in_array(self::FULL, $resources, true) || in_array(self::getResource($permission), $resources, true)) {
			return true;
		}

		$parsed = Permissions::parse((string) $permission);

		return ($parsed && $parsed[1] === Permissions::LEVEL_VIEW && in_array(self::getResource($parsed[0].Permissions::SEPARATOR.Permissions::LEVEL_MANAGE), $resources, true));
	}

	/**
	 * @param string $permission
	 * @param int    $accountId
	 * @return bool
	 */
	public function holds($permission, $accountId) {

		$roleId = $this->getRoleOfAccount($accountId);
		$allowed = $this->loadAllowed();

		return ($roleId && isset($allowed[$roleId]) && Cbx::get(Permissions::class)->exists((string) $permission) && $this->allowsPermission($allowed[$roleId], (string) $permission));
	}

	/**
	 * @param int $accountId
	 * @return bool Whether the account's role opens CBX
	 */
	public function opensCbx($accountId) {
		foreach (array_merge(array(self::FULL), self::OPENS) as $resource) {
			if ($this->accountHasResource($accountId, $resource)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param int $roleId
	 * @param string[] $resources What its rules allow
	 * @return string Changes when the rules of CBX's resources change, or whether it has all
	 */
	protected function getFingerprint($roleId, array $resources) {
		$own = array_values(array_filter($resources, static function ($resource) {
			return ($resource === self::FULL || strpos($resource, 'Rovexo_Cbx::') === 0);
		}));
		sort($own);
		return md5((int) $roleId.'|'.implode(',', $own));
	}

	/**
	 * @return array<int, int> role id => how many admin users have it
	 */
	protected function countPeople() {
		$db = $this->getDb();
		$db->setQuery("SELECT `parent_id`, COUNT(*) AS `people` FROM `authorization_role`
			WHERE `role_type` = 'U' AND `user_type` = '".self::USER_TYPE_ADMIN."' GROUP BY `parent_id`");
		$people = array();
		foreach ($db->loadObjectList() ?: array() as $row) {
			$people[(int) $row->parent_id] = (int) $row->people;
		}
		return $people;
	}

	/**
	 * @return StaffRole[] Every admin role, by name
	 */
	public function listRoles() {

		$allowed = $this->loadAllowed();
		$permissions = Cbx::get(Permissions::class)->getAll();
		$people = $this->countPeople();

		$db = $this->getDb();
		$db->setQuery("SELECT `role_id`, `role_name` FROM `authorization_role`
			WHERE `role_type` = 'G' AND `user_type` = '".self::USER_TYPE_ADMIN."' ORDER BY `role_name`, `role_id`");

		$roles = array();

		foreach ($db->loadObjectList() ?: array() as $row) {

			$roleId = (int) $row->role_id;
			$resources = isset($allowed[$roleId]) ? $allowed[$roleId] : array();
			$isFull = in_array(self::FULL, $resources, true);
			$rights = array();

			if (!$isFull) {
				foreach ($permissions as $permission) {
					if ($this->allowsPermission($resources, $permission)) {
						$rights[$permission] = array('state' => StaffRights::GIVEN, 'from' => (string) $row->role_name);
					}
				}
			}

			$roles[] = new StaffRole(
				$roleId,
				(string) $row->role_name,
				0,
				$rights,
				$isFull,
				$isFull || (bool) array_intersect(self::OPENS, $resources),
				false,
				!$isFull && in_array(self::REGIONAL, $resources, true),
				isset($people[$roleId]) ? $people[$roleId] : 0,
				$this->getFingerprint($roleId, $resources)
			);
		}

		return $roles;
	}

	/**
	 * @param int|string $roleId
	 * @return StaffRole|null
	 */
	protected function getRole($roleId) {
		foreach ($this->listRoles() as $role) {
			if ((int) $role->id === (int) $roleId) {
				return $role;
			}
		}
		return null;
	}

	/**
	 * Writes the rules of CBX's permissions of one role: allow for those it is given, deny for the other ones, as
	 * Magento's role editor writes them. The role's other rules stay as they are (completeRules()).
	 *
	 * @param int      $roleId
	 * @param string[] $permissions Given
	 * @param string[] $alsoAllow Other resources of CBX to allow (to open it)
	 * @param string[] $remove Resources whose rules go
	 */
	protected function writeRules($roleId, array $permissions, array $alsoAllow = array(), array $remove = array()) {

		$resources = $this->getResources();
		$rows = array();

		foreach ($resources as $permission => $resource) {
			$rows[$resource] = in_array($permission, $permissions, true) ? 'allow' : 'deny';
		}

		foreach ($alsoAllow as $resource) {
			$rows[$resource] = 'allow';
		}

		$db = $this->getDb();

		if ($permissions || $alsoAllow) {
			$db->setQuery("SELECT `resource_id` FROM `authorization_rule` WHERE `role_id` = ".(int) $roleId);
			$rows = $this->completeRules($rows, array_diff($db->loadResultList() ?: array(), $remove), $this->getKnownResources());
		}

		$db->startTransaction();

		try {
			$gone = array_merge(array_keys($rows), $remove);
			$db->setQuery("DELETE FROM `authorization_rule` WHERE `role_id` = ".(int) $roleId." AND `resource_id` IN ('".implode("','", array_map('addslashes', $gone))."')");
			$db->query();

			foreach ($rows as $resource => $permission) {
				$db->setPreparedQuery("INSERT INTO `authorization_rule` (`role_id`, `resource_id`, `privileges`, `permission`) VALUES (:role, :resource, NULL, :permission)",
					array('role' => (int) $roleId, 'resource' => $resource, 'permission' => $permission));
				$db->query();
			}

			$db->commitTransaction();
		}
		catch (\Throwable $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		$this->afterChange($roleId);
	}

	/**
	 * What a role needs around CBX's rules, as Magento's role editor writes it: the back office is allowed, and what the
	 * role has no rule for is denied. Below a parent that is allowed, a resource without a rule would be allowed as well.
	 *
	 * @param array<string, string> $rows Resource => allow or deny
	 * @param string[] $present The resources the role has a rule for
	 * @param string[] $known Every resource of the shop
	 * @return array<string, string>
	 */
	protected function completeRules(array $rows, array $present, array $known) {

		$rows[self::BACK_OFFICE] = 'allow';

		foreach (array_diff($known, $present, array_keys($rows)) as $resource) {
			$rows[$resource] = 'deny';
		}

		return $rows;
	}

	/**
	 * Read without the roles and their rules (Acl\Builder): those come out of a cache that may not know a role made in
	 * this request yet.
	 *
	 * @return string[] Every resource Magento and its modules have
	 */
	protected function getKnownResources() {

		$acl = $this->getObjectManager()->get('Magento\Framework\AclFactory')->create();
		$this->getObjectManager()->get('Magento\Framework\Acl\Loader\ResourceLoader')->populateAcl($acl);

		return array_map('strval', $acl->getResources());
	}

	/**
	 * Magento reads its roles and rules anew, also in this request. They are taken out by name: cleaning by tag alone may
	 * leave the list from before to the process that cleaned.
	 *
	 * @param int $roleId 0 for none
	 */
	protected function forgetAcl($roleId) {

		try {
			$cache = $this->getObjectManager()->get('Magento\Framework\Acl\Data\CacheInterface');

			// The names of Magento\Authorization\Model\Acl\Loader\Role and Rule; the last one holds one role's rules
			$cache->remove('authorization_role_cached_data');
			$cache->remove('authorization_rule_cached_data');

			if ($roleId) {
				$cache->remove(hash('sha256', 'authorization_rule_cached_data_'.(int) $roleId));
			}

			$cache->clean();
			$this->getObjectManager()->get('Magento\Framework\Acl\Builder')->resetRuntimeAcl();
		}
		catch (\Throwable $e) {
			KLog::log('Magento\'s ACL cache could not be cleaned after a change of CBX permissions: '.$e->getMessage(), 'warning');
		}
	}

	/**
	 * Magento's ACL is cached, and every signed-in admin user of the role keeps theirs in the session: both are read
	 * again (reload_acl_flag, as Magento's own role editor does).
	 *
	 * @param int $roleId 0 for none
	 * @param int[] $accountIds Further accounts to reload
	 */
	protected function afterChange($roleId, array $accountIds = array()) {

		$db = $this->getDb();
		$ids = array_map('intval', $accountIds);

		if ($roleId) {
			$db->setQuery("SELECT `user_id` FROM `authorization_role` WHERE `role_type` = 'U' AND `user_type` = '".self::USER_TYPE_ADMIN."' AND `parent_id` = ".(int) $roleId);
			$ids = array_merge($ids, array_map('intval', $db->loadResultList() ?: array()));
		}

		if ($ids) {
			$db->setQuery("UPDATE `admin_user` SET `reload_acl_flag` = 1 WHERE `user_id` IN (".implode(',', array_unique($ids)).")");
			$db->query();
		}

		$this->forgetAcl($roleId);
		$this->forget();
	}

	/**
	 * @param string[] $permissions
	 * @return string[] With `view` for every `manage`: written out, so that Magento's role editor shows it too
	 */
	protected function withViews(array $permissions) {
		$all = Cbx::get(Permissions::class)->getAll();
		foreach ($permissions as $permission) {
			$parsed = Permissions::parse((string) $permission);
			if ($parsed && $parsed[1] === Permissions::LEVEL_MANAGE && in_array($parsed[0].Permissions::SEPARATOR.Permissions::LEVEL_VIEW, $all, true)) {
				$permissions[] = $parsed[0].Permissions::SEPARATOR.Permissions::LEVEL_VIEW;
			}
		}
		return array_values(array_unique(array_intersect(array_map('strval', $permissions), $all)));
	}

	/**
	 * @param string[] $permissions
	 * @return bool Whether one of them is an area's, which is worked on in the back office
	 */
	protected function hasArea(array $permissions) {
		foreach ($permissions as $permission) {
			$parsed = Permissions::parse((string) $permission);
			if ($parsed && in_array($parsed[1], array(Permissions::LEVEL_VIEW, Permissions::LEVEL_MANAGE), true)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param int|string $roleId
	 * @param string[]   $permissions
	 * @param string     $fingerprint
	 * @return bool False when the role was changed in Magento since, is not there or has all resources
	 */
	public function saveRole($roleId, array $permissions, $fingerprint) {

		$this->forget();
		$role = $this->getRole($roleId);

		if (!$role || $role->isFull || ((string) $fingerprint !== '' && $fingerprint !== $role->fingerprint)) {
			return false;
		}

		$permissions = $this->withViews($permissions);

		// An area is worked on in the back office: its people open CBX there. What somebody decided in Magento stays otherwise
		$this->writeRules((int) $role->id, $permissions, $this->hasArea($permissions) ? self::OPENS : array());

		return true;
	}

	/**
	 * @param string $title
	 * @param string $place StaffRole::BACK_OFFICE; a role for the website is not made: admin users never sign in there
	 * @param bool   $onlyOwnPartners
	 * @return int The new role; 0 when none was made
	 * @throws ValidationException
	 */
	public function createRole($title, $place, $onlyOwnPartners) {

		if ($place !== StaffRole::BACK_OFFICE) {
			return 0;
		}

		$roleId = $this->makeRole($title);
		$this->writeRules($roleId, array(), $onlyOwnPartners ? array_merge(self::OPENS, array(self::REGIONAL)) : self::OPENS);

		return $roleId;
	}

	/**
	 * @param string $title
	 * @return int The new admin role, without rules yet
	 * @throws ValidationException
	 */
	protected function makeRole($title) {

		$title = $this->checkTitle($title, 0);

		try {
			/** @var \Magento\Authorization\Model\Role $role */
			$role = $this->getObjectManager()->create('Magento\Authorization\Model\Role');
			$role->setRoleName($title)
				->setUserType((string) self::USER_TYPE_ADMIN)
				->setUserId(0)
				->setRoleType('G')
				->setParentId(0)
				->setTreeLevel(1)
				->setSortOrder(0)
				->save();
		}
		catch (\Throwable $e) {
			throw $this->refusal('title', sprintf(KText::_('PERMISSIONS_HOST_REFUSED', 'The website did not take the change: %s'), $e->getMessage()));
		}

		$this->forgetAcl((int) $role->getId());
		$this->forget();

		return (int) $role->getId();
	}

	/**
	 * @param string $title
	 * @param int    $roleId The role it is for; 0 for a new one
	 * @return string The title, trimmed
	 * @throws ValidationException Empty, or another role has it
	 */
	protected function checkTitle($title, $roleId) {

		$title = trim((string) $title);

		if ($title === '') {
			throw $this->refusal('title', KText::_('PERMISSIONS_ROLE_NEEDS_NAME', 'Give the role a name.'));
		}

		$db = $this->getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `authorization_role` WHERE `role_type` = 'G' AND `role_name` = :title AND `role_id` <> :id",
			array('title' => $title, 'id' => (int) $roleId));

		if ((int) $db->loadResult() > 0) {
			throw $this->refusal('title', KText::_('PERMISSIONS_ROLE_NAME_TAKEN', 'Another role has this name already.'));
		}

		return $title;
	}

	/**
	 * @param string $field
	 * @param string $message
	 * @return ValidationException
	 */
	protected function refusal($field, $message) {
		return new ValidationException($message, array(array('field' => $field, 'label' => '', 'message' => $message)));
	}

	/**
	 * @param int|string $roleId
	 * @param string     $title
	 * @return bool False for a role that is not there
	 * @throws ValidationException Empty, or another role has it
	 */
	public function renameRole($roleId, $title) {

		if (!$this->getRole($roleId)) {
			return false;
		}

		$title = $this->checkTitle($title, (int) $roleId);

		$db = $this->getDb();
		$db->setPreparedQuery("UPDATE `authorization_role` SET `role_name` = :title WHERE `role_id` = :id AND `role_type` = 'G'",
			array('title' => $title, 'id' => (int) $roleId));
		$db->query();
		$this->forget();

		return true;
	}

	/**
	 * @param int[]|string[] $roleIds
	 * @param string         $title
	 * @return int The new role with everything the roles have, Magento's own resources included
	 * @throws ValidationException
	 */
	public function combineRoles(array $roleIds, $title) {

		$allowed = $this->loadAllowed();
		$resources = array();

		foreach ($roleIds as $roleId) {
			if (!isset($allowed[(int) $roleId])) {
				throw $this->refusal('roles', KText::_('PERMISSIONS_ROLE_GONE', 'This role is not there any more.'));
			}
			$resources = array_merge($resources, $allowed[(int) $roleId]);
		}

		$resources = array_values(array_unique($resources));

		// Asked before there is a role: without them it could not be completed (completeRules())
		$this->getKnownResources();
		$newId = $this->makeRole($title);

		$db = $this->getDb();
		$db->startTransaction();

		try {
			foreach ($resources as $resource) {
				$db->setPreparedQuery("INSERT INTO `authorization_rule` (`role_id`, `resource_id`, `privileges`, `permission`) VALUES (:role, :resource, NULL, 'allow')",
					array('role' => $newId, 'resource' => $resource));
				$db->query();
			}
			$db->commitTransaction();
		}
		catch (\Throwable $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		// CBX's resources a role does not allow are written as denied, as Magento's role editor does
		$permissions = array();
		foreach ($this->getResources() as $permission => $resource) {
			if (in_array($resource, $resources, true)) {
				$permissions[] = $permission;
			}
		}
		$this->writeRules($newId, $permissions, array_values(array_intersect(array_merge(self::OPENS, array(self::REGIONAL)), $resources)));

		return $newId;
	}

	/**
	 * @param string $permission
	 * @return int[] Active admin users who hold it, full administrators included
	 */
	public function getAccountIdsWith($permission) {

		if (!Cbx::get(Permissions::class)->exists((string) $permission)) {
			return array();
		}

		$roleIds = array();
		foreach ($this->loadAllowed() as $roleId => $resources) {
			if ($this->allowsPermission($resources, (string) $permission)) {
				$roleIds[] = (int) $roleId;
			}
		}

		if (!$roleIds) {
			return array();
		}

		$db = $this->getDb();
		$db->setQuery("SELECT u.`user_id` FROM `admin_user` AS u
			JOIN `authorization_role` AS ur ON ur.`user_id` = u.`user_id` AND ur.`role_type` = 'U' AND ur.`user_type` = '".self::USER_TYPE_ADMIN."'
			WHERE u.`is_active` = 1 AND ur.`parent_id` IN (".implode(',', $roleIds).")
			ORDER BY u.`user_id`");

		return array_map('intval', $db->loadResultList() ?: array());
	}

	/**
	 * @return StaffPerson[] The admin users whose role concerns CBX, blocked ones included
	 */
	public function listPeople() {

		$roleIds = array();

		foreach ($this->listRoles() as $role) {
			if ($role->concernsCbx()) {
				$roleIds[] = (int) $role->id;
			}
		}

		if (!$roleIds) {
			return array();
		}

		$db = $this->getDb();
		$db->setQuery("SELECT DISTINCT `user_id` FROM `authorization_role` WHERE `role_type` = 'U' AND `user_type` = '".self::USER_TYPE_ADMIN."' AND `parent_id` IN (".implode(',', $roleIds).")");

		return $this->loadPeople(array_map('intval', $db->loadResultList() ?: array()));
	}

	/**
	 * @param int $accountId
	 * @return StaffPerson|null Any admin user, also one without a role
	 */
	public function getPerson($accountId) {
		$people = $this->loadPeople(array((int) $accountId));
		return $people ? $people[0] : null;
	}

	/**
	 * @param int[] $accountIds
	 * @return StaffPerson[] By name
	 */
	protected function loadPeople(array $accountIds) {

		if (!$accountIds) {
			return array();
		}

		$allowed = $this->loadAllowed();
		$db = $this->getDb();
		$db->setQuery("SELECT u.`user_id`, u.`firstname`, u.`lastname`, u.`username`, u.`email`, u.`is_active`, u.`logdate`, ur.`parent_id`
			FROM `admin_user` AS u
			LEFT JOIN `authorization_role` AS ur ON ur.`user_id` = u.`user_id` AND ur.`role_type` = 'U' AND ur.`user_type` = '".self::USER_TYPE_ADMIN."'
			WHERE u.`user_id` IN (".implode(',', array_map('intval', $accountIds)).")
			ORDER BY u.`firstname`, u.`lastname`, u.`username`");

		$people = array();

		foreach ($db->loadObjectList() ?: array() as $row) {
			$roleIds = $row->parent_id ? array((int) $row->parent_id) : array();
			$people[] = new StaffPerson(
				(int) $row->user_id,
				trim($row->firstname.' '.$row->lastname),
				(string) $row->username,
				(string) $row->email,
				$roleIds,
				((int) $row->is_active !== 1),
				($roleIds && isset($allowed[$roleIds[0]]) && in_array(self::FULL, $allowed[$roleIds[0]], true)),
				// Magento writes logdate in UTC
				($row->logdate === null) ? '' : (string) $row->logdate,
				md5(implode(',', $roleIds))
			);
		}

		return $people;
	}

	/**
	 * @param int            $accountId
	 * @param int[]|string[] $roleIds Exactly one: an admin user has one role in Magento
	 * @param string         $fingerprint
	 * @return bool False when the person's role was changed in Magento since
	 * @throws ValidationException None or several roles; a full administrator's role
	 */
	public function setRoles($accountId, array $roleIds, $fingerprint) {

		$roleIds = array_values(array_unique(array_map('intval', $roleIds)));

		if (count($roleIds) !== 1) {
			throw $this->refusal('roles', KText::_('PERMISSIONS_ONE_ROLE_ONLY', 'A person has one role on this website.'));
		}

		$person = $this->getPerson($accountId);
		$role = $this->getRole($roleIds[0]);

		if (!$person || !$role) {
			throw $this->refusal('roles', KText::_('PERMISSIONS_ROLE_GONE', 'This role is not there any more.'));
		}

		if ((string) $fingerprint !== '' && $fingerprint !== $person->fingerprint) {
			return false;
		}

		if ($person->roleIds === $roleIds) {
			return true;
		}

		// Neither given nor taken here: only Magento's own screen makes somebody a full administrator or stops it
		if ($person->isFull || $role->isFull) {
			throw $this->refusal('roles', KText::_('PERMISSIONS_FULL_IN_MAGENTO', 'Full administrators are made and changed in Magento, under System, Permissions: All Users and User Roles.'));
		}

		// What Magento's own admin user form writes (Magento\User\Model\ResourceModel\User::_createUserRole())
		$db = $this->getDb();
		$db->startTransaction();

		try {
			// Only the admin user's: an integration's role has a user_id of the same numbers
			$db->setQuery("DELETE FROM `authorization_role` WHERE `role_type` = 'U' AND `user_type` = '".self::USER_TYPE_ADMIN."' AND `user_id` = ".(int) $accountId);
			$db->query();
			$db->setPreparedQuery("INSERT INTO `authorization_role` (`parent_id`, `tree_level`, `sort_order`, `role_type`, `user_id`, `user_type`, `role_name`)
				VALUES (:parent, 2, 0, 'U', :user, :type, :name)",
				array('parent' => $roleIds[0], 'user' => (int) $accountId, 'type' => (string) self::USER_TYPE_ADMIN, 'name' => $person->username));
			$db->query();
			$db->commitTransaction();
		}
		catch (\Throwable $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		$this->afterChange(0, array((int) $accountId));

		return true;
	}

	/**
	 * Gives every role the permissions that come closest to what it could do before 4.2, and takes the old resources
	 * out of the rules. A role that has one of the new permissions already, or all resources, is left as it is.
	 *
	 * The menu entry of CBX decides. The menu's own resource says nothing about that: Magento
	 * allows it along with anything ticked below it. Nor do the resources beside the entry: the module's setup gave them
	 * to every role with the menu's own. So a role without the entry is given nothing, unless it is a regional sales
	 * manager's, which somebody has to choose.
	 *
	 * Called once, by the update script.
	 *
	 * @param bool $managersDecideRequests What the store let its regional sales managers do
	 * @param bool $managersReleasePrices
	 * @return array<string, string[]> role name => the permissions it was given
	 */
	public function convertFromBefore($managersDecideRequests, $managersReleasePrices) {

		$this->forget();
		$given = array();

		foreach ($this->listRoles() as $role) {

			$resources = $this->loadAllowed()[(int) $role->id] ?? array();
			$hasNew = (bool) array_filter($resources, static function ($resource) {
				return (strpos($resource, 'Rovexo_Cbx::perm_') === 0);
			});

			if ($role->isFull || $hasNew) {
				continue;
			}

			$opensCbx = in_array(self::ENTRY, $resources, true);
			$regional = $role->onlyOwnPartners;
			$wanted = $regional ? array('customers:manage', 'quotes:manage', 'orders:manage') : ($opensCbx ? self::EVERYDAY : array());

			foreach (self::BEFORE as $resource => $permissions) {

				if (!in_array($resource, $resources, true)) {
					continue;
				}

				$decides = in_array($resource, array('Rovexo_Cbx::approvals', 'Rovexo_Cbx::price_quotes'), true);

				// A regional sales manager had neither the settings nor the conversations
				if ($regional ? !$decides : !$opensCbx) {
					continue;
				}

				if ($regional && (($resource === 'Rovexo_Cbx::approvals' && !$managersDecideRequests) || ($resource === 'Rovexo_Cbx::price_quotes' && !$managersReleasePrices))) {
					continue;
				}

				$wanted = array_merge($wanted, $permissions);
			}

			$wanted = $this->withViews($wanted);
			$this->writeRules((int) $role->id, $wanted, array(), array_keys(self::BEFORE));

			if ($wanted) {
				$given[$role->title] = $wanted;
			}
		}

		return $given;
	}

	/**
	 * @return \Magento\User\Model\User|null The admin user of the request
	 */
	protected function getSignedInUser() {
		try {
			$auth = $this->getObjectManager()->get('Magento\Backend\Model\Auth\Session');
			return ($auth->isLoggedIn() && $auth->getUser()) ? $auth->getUser() : null;
		}
		catch (\Throwable $e) {
			return null;
		}
	}

	/**
	 * @param string $password
	 * @return bool Whether it is the password of the admin user of the request
	 */
	public function confirmPassword($password) {

		$user = $this->getSignedInUser();

		if (!$user || (string) $password === '') {
			return false;
		}

		try {
			// Counts a wrong password towards Magento's lock of the account, as Magento's own forms do
			return (bool) $user->verifyIdentity((string) $password);
		}
		catch (\Throwable $e) {
			return false;
		}
	}

	/**
	 * @param int $accountId
	 * @param int $otherAccountId
	 * @return bool May change admin users, and the other one is no full administrator unless the account is one
	 */
	public function mayChangeAccount($accountId, $otherAccountId) {

		$other = $this->getPerson($otherAccountId);

		if (!$other || !$this->accountHasResource($accountId, self::EDIT_USERS)) {
			return false;
		}

		return (!$other->isFull || $this->accountHasResource($accountId, self::FULL));
	}

	/**
	 * @param string $email
	 * @return int The admin user with the address; 0 for none
	 */
	public function findAccount($email) {
		$db = $this->getDb();
		$db->setPreparedQuery("SELECT `user_id` FROM `admin_user` WHERE LOWER(`email`) = :email ORDER BY `user_id` LIMIT 1",
			array('email' => strtolower(trim((string) $email))));
		return (int) $db->loadResult();
	}

	/**
	 * Makes an admin user without a role, who signs in with the address as user name. Magento sends no e-mail.
	 *
	 * @param string $email
	 * @param string $firstName
	 * @param string $lastName
	 * @param string $languageTag de-DE
	 * @param string $password
	 * @param int    $knownId An admin user an earlier try made: it only gets the password
	 * @return int
	 * @throws ValidationException What Magento does not take, on the field `password` where it is about that
	 */
	public function makeAccount($email, $firstName, $lastName, $languageTag, $password, $knownId) {

		/** @var \Magento\User\Model\User $user */
		$user = $this->getObjectManager()->create('Magento\User\Model\User');

		if ($knownId) {
			$user->load((int) $knownId);
			if (!$user->getId()) {
				throw $this->refusal('email', KText::_('PERMISSIONS_PERSON_GONE', 'This account is not there any more.'));
			}
		}
		else {
			$locale = str_replace('-', '_', (string) $languageTag);
			$validLocale = false;
			try {
				$validLocale = $this->getObjectManager()->get('Magento\Framework\Validator\Locale')->isValid($locale);
			}
			catch (\Throwable $e) {
				// Magento's default below
			}
			$user->setData(array(
				'username' => (string) $email,
				'firstname' => ((string) $firstName !== '') ? (string) $firstName : (string) $email,
				'lastname' => ((string) $lastName !== '') ? (string) $lastName : '-',
				'email' => (string) $email,
				'interface_locale' => $validLocale ? $locale : 'en_US',
				'is_active' => 1,
			));
		}

		$user->setPassword((string) $password);
		$user->setPasswordConfirmation((string) $password);

		$errors = $user->validate();

		if ($errors !== true) {
			throw $this->accountRefusal(array_map('strval', (array) $errors));
		}

		// Magento checks its password rules when it saves
		try {
			$user->save();
		}
		catch (\Throwable $e) {
			throw $this->accountRefusal(preg_split('/\R/', $e->getMessage()));
		}

		return (int) $user->getId();
	}

	/**
	 * @param string[] $messages What Magento said
	 * @return ValidationException On the field `password` where it is about that
	 */
	protected function accountRefusal(array $messages) {

		$messages = array_values(array_filter(array_map('trim', $messages)));
		$aboutPassword = (bool) array_filter($messages, static function ($message) {
			return (stripos($message, 'password') !== false);
		});

		if ($aboutPassword) {
			return $this->refusal('password', KText::_('INVITATION_PASSWORD_REFUSED', 'This password was not accepted. Please choose another one.').' '.implode(' ', $messages));
		}

		return $this->refusal('email', sprintf(KText::_('PERMISSIONS_HOST_REFUSED', 'The website did not take the change: %s'), implode(' ', $messages)));
	}
}
