<?php
defined('CB_VALID_ENTRY') or defined('ABSPATH') or die();

use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Platform\StaffRole;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * KenedoPlatformWordpressStaffRights - CBX's permissions in WordPress's roles. A role is a WordPress role; a permission
 * is a capability of it: `quotes:view` is `cbx_quotes_view`. Opening CBX is the capability `cbx_open`, whoever has
 * manage_options (and a super admin) has every one of them.
 *
 * SEVERAL ROLES. A person has their normal role (Subscriber, Editor) and any number of CBX roles beside it. WordPress
 * merges the capabilities of several roles in the order they were given, so a `false` in one of them may or may not
 * close what another gives. CBX does not leave that to the order: a capability set to false in any of the person's
 * roles, or on the person, wins. The filter user_has_cap (filterUserHasCap()) makes current_user_can() agree.
 *
 * WordPress keeps no hierarchy of roles: no right is inherited, every depth is 0.
 *
 * The profile page keeps one role; the adapter (configbox/staff-roles.php) puts the CBX roles back after it is saved.
 *
 * Used by KenedoPlatformWordpress only; everything else asks Rovexo\CbxCore\Framework\Platform\StaffRights. Loaded
 * also before Kenedo starts (for the filter), so the capability math needs nothing of CBX.
 */
class KenedoPlatformWordpressStaffRights {

	/** The capability of opening CBX in the back office */
	const OPEN = 'cbx_open';

	/** Whoever carries it sees only their own sales partners */
	const REGIONAL = 'configbox_regional_manager';

	/** What full administrators have */
	const FULL = 'manage_options';

	const PREFIX = 'cbx_';

	/** The capabilities from before 4.2 that the conversion reads and then takes away: capability => permissions */
	const BEFORE = array(
		'configbox_settings' => array('settings:manage'),
		'configbox_approvals' => array('customers:approve', 'orders:approve'),
		'configbox_price_quotes' => array('quotes:price'),
		'configbox_recommendations' => array('conversations:manage'),
	);

	/** The areas of the everyday work, for the roles that open CBX. Not the conversations: what visitors wrote is for the full administrators */
	const EVERYDAY = array('catalog:manage', 'materials:manage', 'quotes:manage', 'orders:manage', 'payments:manage', 'customers:manage');

	/** WordPress's own role for people who edit pages: it gets nothing of CBX */
	const EDITOR = 'editor';

	/**
	 * @param string $permission quotes:view
	 * @return string cbx_quotes_view
	 */
	public static function getCapability($permission) {
		return self::PREFIX.str_replace(array(':', '-'), '_', strtolower((string) $permission));
	}

	/**
	 * @param string $permission
	 * @return string[]|null area and level
	 */
	protected static function parse($permission) {
		$parts = explode(':', (string) $permission);
		return (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') ? $parts : null;
	}

	/**
	 * @param WP_User|int $user
	 * @return bool Whether the account may do everything
	 */
	public static function isFull($user) {
		$user = ($user instanceof WP_User) ? $user : get_userdata((int) $user);
		if (!$user || !$user->ID) {
			return false;
		}
		if (is_multisite() && is_super_admin($user->ID)) {
			return true;
		}
		foreach (self::getCapabilitySets($user) as $capabilities) {
			if (!empty($capabilities[self::FULL])) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The capabilities of each of the person's roles and their own ones, as stored: no filter, no merge.
	 *
	 * @param WP_User $user
	 * @return array<string, array<string, bool>> role slug (or '' for the person's own) => capabilities
	 */
	protected static function getCapabilitySets(WP_User $user) {
		$sets = array();
		$roles = wp_roles();
		foreach ((array) $user->roles as $slug) {
			$role = $roles->get_role($slug);
			if ($role) {
				$sets[$slug] = (array) $role->capabilities;
			}
		}
		// The person's own capabilities; WordPress keeps the role names among them
		$own = array_diff_key((array) $user->caps, $sets);
		if ($own) {
			$sets[''] = $own;
		}
		return $sets;
	}

	/**
	 * @param WP_User $user
	 * @param string  $capability
	 * @return bool|null true when a role gives it, false when any denies it, NULL when none says anything
	 */
	protected static function findState(WP_User $user, $capability) {
		$state = null;
		foreach (self::getCapabilitySets($user) as $capabilities) {
			if (!array_key_exists($capability, $capabilities)) {
				continue;
			}
			if (!$capabilities[$capability]) {
				return false;
			}
			$state = true;
		}
		return $state;
	}

	/**
	 * @param string $permission
	 * @param int    $accountId
	 * @return bool
	 */
	public function holds($permission, $accountId) {
		$user = get_userdata((int) $accountId);
		return $user ? self::userHolds($user, (string) $permission) : false;
	}

	/**
	 * @param WP_User $user
	 * @param string  $permission
	 * @return bool
	 */
	public static function userHolds(WP_User $user, $permission) {

		if (!$user->ID) {
			return false;
		}

		if (self::isFull($user)) {
			return true;
		}

		$parsed = self::parse($permission);

		if (!$parsed) {
			return false;
		}

		list($area, $level) = $parsed;
		$answer = self::findState($user, self::getCapability($permission));

		if ($answer === false) {
			return false;
		}

		// Manage includes view - and somebody denied the view of an area does not manage it either
		if ($level === 'view' && $answer !== true) {
			return self::findState($user, self::getCapability($area.':manage')) === true;
		}

		if ($level === 'manage' && $answer === true) {
			return self::findState($user, self::getCapability($area.':view')) !== false;
		}

		return ($answer === true);
	}

	/**
	 * @param WP_User|int $user
	 * @return bool Whether the account may open CBX in the back office
	 */
	public static function userOpensCbx($user) {
		$user = ($user instanceof WP_User) ? $user : get_userdata((int) $user);
		if (!$user || !$user->ID) {
			return false;
		}
		return self::isFull($user) || self::findState($user, self::OPEN) === true;
	}

	/**
	 * user_has_cap: CBX's capabilities as CBX decides them - full administrators have every one, a false in any role
	 * wins, manage includes view. Other capabilities are left to WordPress.
	 *
	 * @param array<string, bool> $allCaps
	 * @param string[]            $caps
	 * @param array               $args
	 * @param WP_User             $user
	 * @return array<string, bool>
	 */
	public static function filterUserHasCap($allCaps, $caps, $args, $user) {

		if (!($user instanceof WP_User) || !$user->ID) {
			return $allCaps;
		}

		foreach ((array) $caps as $capability) {
			if (!is_string($capability) || strpos($capability, self::PREFIX) !== 0) {
				continue;
			}
			if ($capability === self::OPEN) {
				$allCaps[$capability] = self::userOpensCbx($user);
				continue;
			}
			$permission = self::getPermissionOfCapability($capability);
			if ($permission !== '') {
				$allCaps[$capability] = self::userHolds($user, $permission);
			}
		}

		return $allCaps;
	}

	/**
	 * @param string $capability cbx_quotes_view
	 * @return string quotes:view; '' when it is no permission of CBX
	 */
	protected static function getPermissionOfCapability($capability) {
		$rest = substr((string) $capability, strlen(self::PREFIX));
		$at = strrpos($rest, '_');
		if ($rest === '' || $at === false) {
			return '';
		}
		return substr($rest, 0, $at).':'.substr($rest, $at + 1);
	}

	/**
	 * @return string[] Every permission of CBX, the store's own areas included
	 */
	protected function getPermissions() {
		return Cbx::get(Permissions::class)->getAll();
	}

	/**
	 * @return object[] id, title, depth, rights, isFull, opensCbx, signsInOnWebsite, onlyOwnPartners, people, fingerprint
	 */
	public function listRoles() {

		$wpRoles = wp_roles();
		$counts = count_users();
		$people = isset($counts['avail_roles']) ? (array) $counts['avail_roles'] : array();
		$permissions = $this->getPermissions();
		$roles = array();

		foreach ($wpRoles->roles as $slug => $definition) {

			$capabilities = isset($definition['capabilities']) ? (array) $definition['capabilities'] : array();
			$title = translate_user_role((string) $definition['name']);

			$role = new stdClass();
			$role->id = (string) $slug;
			$role->title = $title;
			$role->depth = 0;
			$role->isFull = !empty($capabilities[self::FULL]);
			$role->opensCbx = ($role->isFull || !empty($capabilities[self::OPEN]));
			$role->signsInOnWebsite = ($role->isFull || !empty($capabilities['read']));
			$role->onlyOwnPartners = (!$role->isFull && !empty($capabilities[self::REGIONAL]));
			$role->people = isset($people[$slug]) ? (int) $people[$slug] : 0;
			$role->rights = array();

			foreach ($permissions as $permission) {
				$capability = self::getCapability($permission);
				if (array_key_exists($capability, $capabilities)) {
					$role->rights[$permission] = array('state' => $capabilities[$capability] ? StaffRights::GIVEN : StaffRights::DENIED, 'from' => $title);
				}
			}

			$role->fingerprint = $this->getFingerprint($capabilities);
			$roles[] = $role;
		}

		return $roles;
	}

	/**
	 * @param array<string, bool> $capabilities Of one role
	 * @return string What changes when the role's CBX capabilities change
	 */
	protected function getFingerprint(array $capabilities) {
		$own = array();
		foreach ($capabilities as $capability => $granted) {
			if (strpos((string) $capability, self::PREFIX) === 0 || $capability === self::REGIONAL) {
				$own[] = $capability.' '.($granted ? 1 : 0);
			}
		}
		sort($own);
		return hash('sha256', implode("\n", $own));
	}

	/**
	 * @param string   $slug
	 * @param string[] $permissions
	 * @param string   $fingerprint
	 * @return bool False when the role was changed in WordPress since, or is not there
	 */
	public function saveRole($slug, array $permissions, $fingerprint) {

		$role = get_role((string) $slug);

		if (!$role || !empty($role->capabilities[self::FULL])) {
			return false;
		}

		if ((string) $fingerprint !== '' && $fingerprint !== $this->getFingerprint((array) $role->capabilities)) {
			return false;
		}

		$all = $this->getPermissions();

		// Whoever manages an area views it: written out, so that a role plugin shows it too
		foreach ($permissions as $permission) {
			$parsed = self::parse($permission);
			if ($parsed && $parsed[1] === 'manage' && in_array($parsed[0].':view', $all, true)) {
				$permissions[] = $parsed[0].':view';
			}
		}

		foreach ($all as $permission) {

			$capability = self::getCapability($permission);
			$own = array_key_exists($capability, $role->capabilities) ? (bool) $role->capabilities[$capability] : null;

			// Denied in WordPress (a role plugin): left as it is
			if ($own === false) {
				continue;
			}

			if (in_array($permission, $permissions, true)) {
				if ($own !== true) {
					$role->add_cap($capability, true);
				}
			}
			elseif ($own === true) {
				$role->remove_cap($capability);
			}
		}

		return true;
	}

	/**
	 * @param string $title
	 * @param string $place StaffRole::BACK_OFFICE or StaffRole::WEBSITE
	 * @param bool   $onlyOwnPartners
	 * @return string|int The new role's slug; 0 when WordPress refused
	 */
	public function createRole($title, $place, $onlyOwnPartners = false) {

		$title = trim((string) $title);

		if ($title === '') {
			return 0;
		}

		$base = self::PREFIX.str_replace('-', '_', sanitize_title($title));
		if ($base === self::PREFIX) {
			$base = self::PREFIX.'role';
		}

		// A slug that is taken gets a number, as WordPress does for posts: two roles may have the same title
		$slug = $base;
		for ($number = 2; wp_roles()->is_role($slug); $number++) {
			$slug = $base.'_'.$number;
		}

		$capabilities = array('read' => true);

		if ($place !== StaffRole::WEBSITE || $onlyOwnPartners) {
			$capabilities[self::OPEN] = true;
		}
		if ($onlyOwnPartners) {
			$capabilities[self::REGIONAL] = true;
		}

		return add_role($slug, $title, $capabilities) ? $slug : 0;
	}

	/**
	 * @param string $slug
	 * @param string $title
	 * @return bool
	 */
	public function renameRole($slug, $title) {

		$title = trim((string) $title);
		$wpRoles = wp_roles();
		$slug = (string) $slug;

		if ($title === '' || !isset($wpRoles->roles[$slug]) || !empty($wpRoles->roles[$slug]['capabilities'][self::FULL])) {
			return false;
		}

		// WordPress has no function for it: the roles are one option
		$wpRoles->roles[$slug]['name'] = $title;
		$wpRoles->role_names[$slug] = $title;
		if (isset($wpRoles->role_objects[$slug])) {
			$wpRoles->role_objects[$slug]->name = $title;
		}

		if ($wpRoles->use_db) {
			update_option($wpRoles->role_key, $wpRoles->roles);
		}

		return true;
	}

	/**
	 * @param string $permission
	 * @return int[] The accounts that have it, full administrators included
	 */
	public function getAccountIdsWith($permission) {

		$slugs = array();
		$parsed = self::parse((string) $permission);
		$names = array((string) $permission);
		if ($parsed && $parsed[1] === 'view') {
			$names[] = $parsed[0].':manage';
		}

		foreach ($this->listRoles() as $role) {
			foreach ($names as $name) {
				if ($role->isFull || (isset($role->rights[$name]) && $role->rights[$name]['state'] !== StaffRights::DENIED)) {
					$slugs[$role->id] = $role->id;
				}
			}
		}

		$candidates = $slugs ? array_map('intval', get_users(array('role__in' => array_values($slugs), 'fields' => 'ID'))) : array();

		if (is_multisite()) {
			foreach (get_super_admins() as $login) {
				$user = get_user_by('login', $login);
				if ($user) {
					$candidates[] = (int) $user->ID;
				}
			}
		}

		$accountIds = array();

		foreach (array_unique($candidates) as $accountId) {
			// Another of their roles may deny it
			if ($this->holds($permission, $accountId)) {
				$accountIds[] = $accountId;
			}
		}

		sort($accountIds);
		return $accountIds;
	}

	/**
	 * @param object $role As listRoles() gives them
	 * @return bool
	 */
	protected function concernsCbx($role) {
		return ($role->isFull || $role->opensCbx || $role->onlyOwnPartners || $role->rights);
	}

	/**
	 * @return string[] The slugs of the roles that concern CBX and are not those of full administrators: the CBX roles
	 */
	public function getCbxRoleSlugs() {
		$slugs = array();
		foreach ($this->listRoles() as $role) {
			if (!$role->isFull && $this->concernsCbx($role)) {
				$slugs[] = $role->id;
			}
		}
		return $slugs;
	}

	/**
	 * @return object[] id, name, username, email, roleIds, isBlocked, isFull, lastVisit, fingerprint
	 */
	public function listPeople() {

		$slugs = array();

		foreach ($this->listRoles() as $role) {
			if ($this->concernsCbx($role)) {
				$slugs[] = $role->id;
			}
		}

		$accountIds = $slugs ? array_map('intval', get_users(array('role__in' => $slugs, 'fields' => 'ID'))) : array();

		return $this->loadPeople($accountIds);
	}

	/**
	 * @param int $accountId
	 * @return object|null As listPeople() gives them
	 */
	public function getPerson($accountId) {
		$people = $this->loadPeople(array((int) $accountId));
		return $people ? $people[0] : null;
	}

	/**
	 * @param int[] $accountIds
	 * @return object[]
	 */
	protected function loadPeople(array $accountIds) {

		$accountIds = array_values(array_filter(array_unique(array_map('intval', $accountIds))));

		if (!$accountIds) {
			return array();
		}

		$people = array();

		foreach (get_users(array('include' => $accountIds, 'orderby' => 'display_name', 'order' => 'ASC')) as $user) {

			$roleIds = array_values(array_map('strval', (array) $user->roles));
			$sorted = $roleIds;
			sort($sorted);

			$people[] = (object) array(
				'id'          => (int) $user->ID,
				'name'        => (string) $user->display_name,
				'username'    => (string) $user->user_login,
				'email'       => (string) $user->user_email,
				'roleIds'     => $roleIds,
				// WordPress has no blocked accounts
				'isBlocked'   => false,
				'isFull'      => self::isFull($user),
				// Nor does it note the last sign-in
				'lastVisit'   => '',
				'fingerprint' => hash('sha256', implode(',', $sorted)),
			);
		}

		return $people;
	}

	/**
	 * Gives an account exactly these of the CBX roles. Its other roles stay, and so do those of full administrators.
	 * It always keeps a normal role beside them: the site's default role (Subscriber) when it has none.
	 *
	 * @param int      $accountId
	 * @param string[] $roleIds
	 * @param string   $fingerprint
	 * @return bool False when the account's roles were changed in WordPress since
	 * @throws ValidationException When WordPress does not let the person of the request change the account
	 */
	public function setRoles($accountId, array $roleIds, $fingerprint) {

		$person = $this->getPerson($accountId);

		if (!$person || ((string) $fingerprint !== '' && $fingerprint !== $person->fingerprint)) {
			return false;
		}

		if (function_exists('current_user_can') && get_current_user_id() && !current_user_can('promote_user', (int) $accountId)) {
			throw new ValidationException(sprintf(KText::_('PERMISSIONS_HOST_REFUSED', 'The website did not take the change: %s'), KText::_('PERMISSIONS_WP_NOT_ALLOWED', 'you may not change the roles of this account.')));
		}

		$wanted = array_map('strval', $roleIds);
		$cbxRoles = $this->getCbxRoleSlugs();
		$user = new WP_User((int) $accountId);
		$changed = false;

		foreach ($cbxRoles as $slug) {
			$has = in_array($slug, (array) $user->roles, true);
			if (in_array($slug, $wanted, true) && !$has) {
				$user->add_role($slug);
				$changed = true;
			}
			elseif (!in_array($slug, $wanted, true) && $has) {
				$user->remove_role($slug);
				$changed = true;
			}
		}

		// A normal role beside the CBX roles, and first: WordPress's profile page preselects the first role, and one it
		// does not offer would leave its choice empty
		if (!array_diff((array) $user->roles, $cbxRoles)) {
			$keep = (array) $user->roles;
			$default = (string) get_option('default_role', 'subscriber');
			$user->set_role(wp_roles()->is_role($default) ? $default : 'subscriber');
			foreach ($keep as $slug) {
				$user->add_role($slug);
			}
			$changed = true;
		}

		if ($changed && function_exists('clean_user_cache')) {
			clean_user_cache($user);
		}

		return true;
	}

	/**
	 * Gives every role the permissions that come closest to what it could do before 4.2, and takes the old capabilities
	 * away. Roles that open CBX (edit_pages) get the everyday areas - but not WordPress's Editors, whose work is the
	 * pages of the website: they get nothing. A
	 * role that has one of the new permissions already is left as it is. Called once, by
	 * the update script.
	 *
	 * @param bool $managersDecideRequests What the store let its regional sales managers do
	 * @param bool $managersReleasePrices
	 * @return array<string, string[]> role title => the permissions it was given
	 */
	public function convertFromBefore($managersDecideRequests, $managersReleasePrices) {

		$wpRoles = wp_roles();
		$given = array();

		// An old capability no role carries a decision about counts as given to whoever opens CBX
		$decided = array();
		foreach (array_keys(self::BEFORE) as $capability) {
			foreach ($wpRoles->roles as $definition) {
				if (isset($definition['capabilities'][$capability])) {
					$decided[$capability] = true;
				}
			}
		}

		foreach (array_keys($wpRoles->roles) as $slug) {

			$role = $wpRoles->get_role($slug);
			$capabilities = (array) $role->capabilities;

			if (!empty($capabilities[self::FULL]) || $this->hasOwnRights($capabilities)) {
				continue;
			}

			$opensCbx = (!empty($capabilities['edit_pages']) && $slug !== self::EDITOR);
			$regional = !empty($capabilities[self::REGIONAL]);
			$wanted = array();

			if ($regional) {
				$wanted = array('customers:manage', 'quotes:manage', 'orders:manage');
			}
			elseif ($opensCbx) {
				$wanted = self::EVERYDAY;
			}

			foreach (self::BEFORE as $capability => $permissions) {

				if (array_key_exists($capability, $capabilities) && !$capabilities[$capability]) {
					continue;
				}

				if ($slug === self::EDITOR && !$regional) {
					continue;
				}

				// The settings and the recommendations are screens of the back office: a role that does not open CBX gets nothing
				// for them. Deciding and pricing are done on the website, too.
				if (!$opensCbx && !$regional && in_array($capability, array('configbox_settings', 'configbox_recommendations'), true)) {
					continue;
				}

				$had = !empty($capabilities[$capability]) || (($opensCbx || $regional) && empty($decided[$capability]) && $capability !== 'configbox_recommendations');

				if (!$had || ($regional && !in_array($capability, array('configbox_approvals', 'configbox_price_quotes'), true))) {
					continue;
				}

				if ($regional && (($capability === 'configbox_approvals' && !$managersDecideRequests) || ($capability === 'configbox_price_quotes' && !$managersReleasePrices))) {
					continue;
				}

				$wanted = array_merge($wanted, $permissions);
			}

			$title = translate_user_role((string) $wpRoles->roles[$slug]['name']);

			foreach (array_unique($wanted) as $permission) {
				$parsed = self::parse($permission);
				$names = ($parsed[1] === 'manage') ? array($permission, $parsed[0].':view') : array($permission);
				foreach ($names as $name) {
					$role->add_cap(self::getCapability($name), true);
					$given[$title][] = $name;
				}
			}

			if ($regional || $opensCbx) {
				$role->add_cap(self::OPEN, true);
			}
		}

		foreach (array_keys($wpRoles->roles) as $slug) {
			$role = $wpRoles->get_role($slug);
			foreach (array_keys(self::BEFORE) as $capability) {
				if (array_key_exists($capability, (array) $role->capabilities)) {
					$role->remove_cap($capability);
				}
			}
		}

		return $given;
	}

	/**
	 * @param array<string, bool> $capabilities
	 * @return bool Whether somebody gave or denied the role one of CBX's permissions
	 */
	protected function hasOwnRights(array $capabilities) {
		foreach (array_keys($capabilities) as $capability) {
			if (strpos((string) $capability, self::PREFIX) === 0 && $capability !== self::OPEN) {
				return true;
			}
		}
		return false;
	}

}
