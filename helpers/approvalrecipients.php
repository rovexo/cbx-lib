<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxApprovalRecipients — who decides the store's approvals and is told about them: user
 * ACCOUNTS, nothing else (3.8.285 - groups and e-mail-only addresses are gone).
 *
 * Per kind of approval (ConfigboxApprovals::getStoreTypes()) the store lists accounts; a row "default"
 * stands for every kind that names nobody of its own. Being listed is what lets an account decide
 * (ConfigboxApprovals::mayDecideStore() asks isListed() before the platform's permission), so the
 * lists may name any account of the site.
 *
 * Kept in the Commerce settings store, key `approval_recipients`, as JSON:
 *   {"default": {"users": [12, 40]}, "ai_agent": {"users": [44]}, ...}
 *
 * The website group: an account added to a list is put into the group chosen as "Website group for
 * approvers" (ConfigboxSetupGroups role store_approvers) - it only decides who sees the Approvals menu
 * item. An account taken off every list leaves that group again, when the store had put it there
 * (ConfigboxSetupGroups::isAutomatic()) and it is no quote pricer in the same group. A Super User is
 * put into it only by a Super User (the bulk tool's rule). setConfig() does both (syncGroup()).
 *
 * The quote waiting for prices has no fall-back to "default": nobody was told about those before, so
 * nobody is unless the store names somebody for them (Settings › Quotes, ConfigboxQuotePricing).
 *
 * Telling: notify() sends one e-mail per person, built in that person's language and with times in
 * their zone (an account's own language and zone, else the customer record behind the address, else
 * the store's).
 *
 * The platform answers (optional methods, asked through method_exists, so a platform without them
 * simply offers no accounts): getPlatformUsersWithCapability(), getPlatformGroupMemberIds(),
 * getPlatformUserContact(), getPlatformUserIdByEmail(), searchPlatformUsers(), listPlatformGroups().
 *
 * @see docs/technical/com_configbox_approvals.md
 */
class ConfigboxApprovalRecipients {

	const SETTING_KEY = 'approval_recipients';

	const DEFAULT_ROW = 'default';

	/** The kinds that fall back to the default row when they name nobody. */
	const NO_FALLBACK = array(ConfigboxApprovals::TYPE_PRICE_RELEASE);

	/** The website group listed accounts are put into (ConfigboxSetupGroups role). */
	const GROUP_ROLE = 'store_approvers';

	/** System variable: what the move to accounts only (3.8.285) converted and dropped, until shown. */
	const NOTICE_VAR = 'approval_recipients_conversion_notice';

	/** @var object[] platform user id => contact, per request */
	protected static $accounts = array();

	/** @var array|null */
	protected static $config = null;

	// ================================================================================================
	// The setting
	// ================================================================================================

	/**
	 * @return array[] row (default or a kind) => users
	 */
	public static function getConfig() {

		if (self::$config !== null) {
			return self::$config;
		}

		$config = array();

		foreach (self::readRaw() as $row => $entry) {
			$config[(string) $row] = self::cleanEntry($entry);
		}

		return self::$config = $config;
	}

	/**
	 * The setting as stored, rows of before included (groups, emails) - for the conversion.
	 *
	 * @return array[]
	 */
	protected static function readRaw() {
		$decoded = json_decode((string) ConfigboxCommerce2Settings::get(self::SETTING_KEY, ''), true);
		return is_array($decoded) ? $decoded : array();
	}

	/**
	 * Writes the lists, and puts the accounts added into the approvers' website group and takes the
	 * accounts no list names any more out of it (syncGroup()).
	 *
	 * @param array[] $config As getConfig() gives it
	 */
	public static function setConfig(array $config) {

		$before = self::getListedUserIds();
		$clean = array();

		foreach ($config as $row => $entry) {
			$entry = self::cleanEntry($entry);
			if ($entry['users']) {
				$clean[(string) $row] = $entry;
			}
		}

		ConfigboxCommerce2Settings::set(self::SETTING_KEY, json_encode((object) $clean));
		self::$config = null;
		ConfigboxApprovals::flushCache();

		self::syncGroup($before, self::getListedUserIds());
	}

	/**
	 * @param string $row
	 * @param array  $entry users
	 */
	public static function setRow($row, array $entry) {
		$config = self::getConfig();
		$config[(string) $row] = $entry;
		self::setConfig($config);
	}

	/**
	 * @param mixed $entry
	 * @return array users (ids, once each)
	 */
	public static function cleanEntry($entry) {

		$entry = is_array($entry) ? $entry : array();
		$out = array('users' => array());

		foreach ((isset($entry['users']) ? (array) $entry['users'] : array()) as $id) {
			$id = is_numeric($id) ? (int) $id : trim((string) $id);
			if ($id !== 0 && $id !== '' && !in_array($id, $out['users'], true)) {
				$out['users'][] = $id;
			}
		}

		return $out;
	}

	/**
	 * What a kind uses: its own row, else the default row (except the kinds without a fall-back).
	 *
	 * @param string $type
	 * @return array users, inherited (bool: taken from the default row)
	 */
	public static function getEffectiveEntry($type) {

		$config = self::getConfig();
		$own = isset($config[$type]) ? $config[$type] : self::cleanEntry(array());

		if ($own['users'] || in_array($type, self::NO_FALLBACK, true)) {
			return $own + array('inherited' => false);
		}

		$default = isset($config[self::DEFAULT_ROW]) ? $config[self::DEFAULT_ROW] : self::cleanEntry(array());

		return $default + array('inherited' => true);
	}

	/**
	 * @return string[] Every account any list names (ids as strings)
	 */
	public static function getListedUserIds() {

		$ids = array();

		foreach (self::getConfig() as $entry) {
			foreach ($entry['users'] as $userId) {
				$ids[(string) $userId] = (string) $userId;
			}
		}

		return array_values($ids);
	}

	/**
	 * Whether a list names the account - which lets it decide the store's approvals.
	 *
	 * @param int|string $platformUserId
	 * @return bool
	 */
	public static function isListed($platformUserId) {
		return $platformUserId && in_array((string) $platformUserId, self::getListedUserIds(), true);
	}

	// ================================================================================================
	// The website group
	// ================================================================================================

	/**
	 * Puts the accounts added into the approvers' website group, takes the ones no list names any more
	 * out of it.
	 *
	 * @param string[] $before
	 * @param string[] $after
	 */
	protected static function syncGroup(array $before, array $after) {

		foreach (array_diff($after, $before) as $userId) {
			self::placeInGroup($userId, self::GROUP_ROLE);
		}

		foreach (array_diff($before, $after) as $userId) {
			self::releaseFromGroup($userId, self::GROUP_ROLE);
		}
	}

	/**
	 * The website group a list puts its accounts into: the one chosen in the settings, else the one the
	 * store's setup made - none when the settings chose "None".
	 *
	 * @param string $role store_approvers or pricers
	 * @return int|string 0 for none
	 */
	public static function getListGroupId($role) {

		if (ConfigboxSystemVars::getVar(ConfigboxSetupGroups::VAR_PREFIX.$role) === '') {
			return 0;
		}

		return ConfigboxSetupGroups::getGroupId($role);
	}

	/**
	 * Puts an account into the website group of a role (store_approvers, pricers), noting it as the
	 * store's doing. A Super User only when a Super User does it.
	 *
	 * @param int|string $platformUserId
	 * @param string     $role
	 * @return bool Whether it is in the group now
	 */
	public static function placeInGroup($platformUserId, $role) {

		try {

			if (!$platformUserId || ConfigboxSetupGroups::isAvailable() == false) {
				return false;
			}

			$groupId = self::getListGroupId($role);
			$platform = KenedoPlatform::p();

			if (!$groupId) {
				return false;
			}

			// The rule of the bulk tool (ConfigboxGroupAssignment): only a Super User changes a Super User's
			// groups - they hold every permission anyway, only the group's menu item is not theirs.
			if ($platform->platformUserIsSuperUser($platformUserId)) {
				$actorId = $platform->getUserId();
				if (!$actorId || !$platform->platformUserIsSuperUser($actorId)) {
					return false;
				}
			}

			$placed = ConfigboxSetupGroups::addAutomatically($platformUserId, $groupId, $role);
			ConfigboxApprovals::flushCache();
			return $placed;
		}
		catch (Throwable $e) {
			KLog::log('Putting account '.$platformUserId.' into the website group of "'.$role.'" failed: '.$e->getMessage(), 'error');
			return false;
		}
	}

	/**
	 * Takes an account out of the website group of a role - only when the store had put it there, and
	 * it is not still named for the other role whose group is the same one.
	 *
	 * @param int|string $platformUserId
	 * @param string     $role store_approvers or pricers
	 * @return bool Whether it was taken out
	 */
	public static function releaseFromGroup($platformUserId, $role) {

		try {

			if (!$platformUserId || ConfigboxSetupGroups::isAvailable() == false) {
				return false;
			}

			$groupId = self::getListGroupId($role);

			if (!$groupId || ConfigboxSetupGroups::isAutomatic($platformUserId, $groupId) == false) {
				return false;
			}

			// Still entitled through the other list that uses the same group.
			if ((string) self::getListGroupId(self::GROUP_ROLE) === (string) $groupId && self::isListed($platformUserId)) {
				return false;
			}
			if ((string) self::getListGroupId('pricers') === (string) $groupId && in_array((int) $platformUserId, ConfigboxQuotePricing::getAccountIds(), true)) {
				return false;
			}

			if (KenedoPlatform::p()->removeUserFromPlatformGroup($platformUserId, $groupId) == false) {
				return false;
			}

			ConfigboxSetupGroups::forgetAutomatic($platformUserId, $groupId);
			ConfigboxApprovals::flushCache();
			KLog::log('Account '.$platformUserId.' left the website group of "'.$role.'": no list names it any more.', 'debug');
			return true;
		}
		catch (Throwable $e) {
			KLog::log('Taking account '.$platformUserId.' out of the website group of "'.$role.'" failed: '.$e->getMessage(), 'error');
			return false;
		}
	}

	/**
	 * After the website group was changed in the settings: everybody listed goes into the new one (the
	 * old group keeps its members - the store does not know what else it is used for).
	 *
	 * @param string $role store_approvers or pricers
	 */
	public static function placeAllInGroup($role) {

		$ids = ($role === 'pricers') ? ConfigboxQuotePricing::getAccountIds() : self::getListedUserIds();

		foreach ($ids as $userId) {
			self::placeInGroup($userId, $role);
		}
	}

	// ================================================================================================
	// Who that is
	// ================================================================================================

	/**
	 * The people told about one kind - one entry per e-mail address.
	 *
	 * @param string $type
	 * @return object[] email, name, platformUserId, canDecide, language, zone
	 */
	public static function resolve($type) {

		// Quotes waiting for prices have a setting of their own: "Who prices requested quotes" (3.8.190).
		if ($type === ConfigboxApprovals::TYPE_PRICE_RELEASE) {
			return ConfigboxQuotePricing::getRecipients(null);
		}

		$entry = self::getEffectiveEntry($type);
		$out = array();

		$add = function($recipient) use (&$out) {
			$key = strtolower(trim((string) $recipient->email));
			if ($key !== '' && !isset($out[$key])) {
				$out[$key] = $recipient;
			}
		};

		foreach ($entry['users'] as $userId) {
			$account = self::getAccount($userId);
			if ($account && !$account->blocked) {
				$add(self::recipientForAccount($account));
			}
		}

		return array_values($out);
	}

	/**
	 * @param string $type
	 * @return string[] The addresses told - for the senders that only need those
	 */
	public static function getAddresses($type) {

		$addresses = array();

		foreach (self::resolve($type) as $recipient) {
			$addresses[] = $recipient->email;
		}

		return $addresses;
	}

	/**
	 * @param string $type
	 * @return object[] resolve() entries of people who can decide
	 */
	public static function getDeciders($type) {
		return array_values(array_filter(self::resolve($type), function($recipient) {
			return $recipient->canDecide;
		}));
	}

	/**
	 * A recipient for one account, as notify() takes it - for senders that pick the people themselves
	 * (ConfigboxQuotePricing). null when the account is not there or blocked.
	 *
	 * @param int|string $platformUserId
	 * @return object|null
	 */
	public static function forAccountId($platformUserId) {
		$account = $platformUserId ? self::getAccount($platformUserId) : null;
		return ($account && !$account->blocked) ? self::recipientForAccount($account) : null;
	}

	/**
	 * @param object $account getAccount()
	 * @return object
	 */
	protected static function recipientForAccount($account) {

		$recipient = new stdClass();
		$recipient->email = (string) $account->email;
		$recipient->name = (string) $account->name;
		$recipient->platformUserId = $account->id;
		$recipient->canDecide = ConfigboxApprovals::mayDecideStore($account->id);
		$recipient->language = (string) $account->language;
		$recipient->zone = self::getZoneForAccount($account);

		return $recipient;
	}

	/**
	 * A single address somebody else picked (a regional sales manager's, a buyer's) - the account
	 * behind it where there is one.
	 *
	 * @param string $email
	 * @return object
	 */
	protected static function recipientForAddress($email) {

		$userId = self::findAccountIdByEmail($email);
		$account = $userId ? self::getAccount($userId) : null;

		if ($account && !$account->blocked) {
			return self::recipientForAccount($account);
		}

		$recipient = new stdClass();
		$recipient->email = (string) $email;
		$recipient->name = '';
		$recipient->platformUserId = 0;
		$recipient->canDecide = false;
		$recipient->language = '';
		$recipient->zone = ConfigboxTimeZoneHelper::getZoneForEmail((string) $email);

		return $recipient;
	}

	/**
	 * @param object $account
	 * @return string The account's own zone, else the customer record's, else the store's
	 */
	protected static function getZoneForAccount($account) {

		$own = KenedoPlatform::p()->getUserOwnTimezoneName($account->id);

		if (ConfigboxTimeZoneHelper::isValid($own)) {
			return $own;
		}

		return ConfigboxTimeZoneHelper::getZoneForEmail((string) $account->email);
	}

	/**
	 * @param int|string $platformUserId
	 * @return object|null id, name, email, username, language ('' = not set), blocked (bool)
	 */
	public static function getAccount($platformUserId) {

		$key = (string) $platformUserId;

		if (array_key_exists($key, self::$accounts)) {
			return self::$accounts[$key];
		}

		$account = null;
		$platform = KenedoPlatform::p();

		try {
			if (method_exists($platform, 'getPlatformUserContact')) {
				$contact = $platform->getPlatformUserContact($platformUserId);
				if ($contact && !empty($contact['email'])) {
					$account = (object) array(
						'id'       => is_numeric($contact['id']) ? (int) $contact['id'] : $contact['id'],
						'name'     => (string) $contact['name'],
						'email'    => (string) $contact['email'],
						'username' => isset($contact['username']) ? (string) $contact['username'] : '',
						'language' => isset($contact['language']) ? (string) $contact['language'] : '',
						'blocked'  => !empty($contact['blocked']),
					);
				}
			}
		}
		catch (Throwable $e) {
			$account = null;
		}

		// The customer record's language where the account names none.
		if ($account && $account->language === '') {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `language_tag` FROM `#__configbox_users` WHERE `platform_user_id` = ? AND `language_tag` <> '' ORDER BY `id` LIMIT 1", array((int) $account->id));
			$account->language = (string) $db->loadResult();
		}

		return self::$accounts[$key] = $account;
	}

	/**
	 * @param string $email
	 * @return int|string The account with that address, 0 for none
	 */
	public static function findAccountIdByEmail($email) {

		$platform = KenedoPlatform::p();

		if (trim((string) $email) === '' || !method_exists($platform, 'getPlatformUserIdByEmail')) {
			return 0;
		}

		try {
			return $platform->getPlatformUserIdByEmail(trim((string) $email));
		}
		catch (Throwable $e) {
			return 0;
		}
	}

	/**
	 * @param int|string $groupId
	 * @return array The group's members (ids)
	 */
	public static function getGroupMemberIds($groupId) {

		$platform = KenedoPlatform::p();

		if (!method_exists($platform, 'getPlatformGroupMemberIds')) {
			return array();
		}

		try {
			return (array) $platform->getPlatformGroupMemberIds($groupId);
		}
		catch (Throwable $e) {
			return array();
		}
	}

	// ================================================================================================
	// What the picker offers
	// ================================================================================================

	/**
	 * @return object[] The accounts that hold the approvals permission: id, name, email - by name
	 */
	public static function getDeciderAccounts() {

		$platform = KenedoPlatform::p();

		if (!method_exists($platform, 'getPlatformUsersWithCapability')) {
			return array();
		}

		$out = array();

		try {
			foreach ((array) $platform->getPlatformUsersWithCapability(ConfigboxApprovals::CAPABILITY) as $user) {
				$user = (object) $user;
				if (!empty($user->email)) {
					$out[] = (object) array('id' => $user->id, 'name' => (string) $user->name, 'email' => (string) $user->email);
				}
			}
		}
		catch (Throwable $e) {
			KLog::log('Approvals: the platform could not list the accounts that may decide approvals. '.$e->getMessage(), 'error');
		}

		usort($out, function($a, $b) {
			return strcasecmp($a->name, $b->name);
		});

		return $out;
	}

	/**
	 * The site's accounts matching a term, for the pickers (Settings › Approvals and › Quotes, the
	 * setup assistant): any account, by name, user name or e-mail address. Where the platform cannot
	 * search its accounts, the ones that may decide approvals or price quotes already, filtered here.
	 *
	 * @param string $term
	 * @param int    $limit
	 * @return array[] value (id), text ("Name (e-mail)") - as the remote Tom Select takes them
	 */
	public static function searchAccounts($term, $limit = 30) {

		$platform = KenedoPlatform::p();
		$term = trim((string) $term);
		$users = array();

		try {
			if (method_exists($platform, 'searchPlatformUsers')) {
				$users = (array) $platform->searchPlatformUsers($term, $limit);
			}
			else {
				$byId = array();
				foreach (array_merge(self::getDeciderAccounts(), ConfigboxQuotePricing::getPricerAccounts()) as $user) {
					$user = (object) $user;
					$byId[(string) $user->id] = $user;
				}
				foreach ($byId as $user) {
					if ($term === '' || stripos($user->name.' '.$user->email, $term) !== false) {
						$users[] = $user;
					}
				}
				$users = array_slice($users, 0, $limit);
			}
		}
		catch (Throwable $e) {
			KLog::log('Approvals: the platform could not search its accounts. '.$e->getMessage(), 'error');
		}

		$out = array();

		foreach ($users as $user) {
			$user = (object) $user;
			if (!empty($user->email)) {
				// name, email and note besides value/text: the setup assistant's people picker shows them apart
				$out[] = array('value' => (string) $user->id, 'text' => self::getAccountLabel($user), 'name' => trim((string) $user->name), 'email' => (string) $user->email,
					'groups' => self::getAccountGroupsText($user->id),
					'note' => ConfigboxBackOfficeAccounts::canOpenBackOffice($user->id) ? '' : KText::_('ACCOUNT_LIST_NO_BACKOFFICE', 'Cannot open the back office'));
			}
		}

		return $out;
	}

	/**
	 * @param int|string $platformUserId
	 * @return string The website groups the account is in, by title ("Registered, Store approvers"); '' where the
	 *                platform cannot say
	 */
	public static function getAccountGroupsText($platformUserId) {

		static $titles = array();
		$platform = KenedoPlatform::p();

		if (!method_exists($platform, 'getPlatformGroupIdsOfUser')) {
			return '';
		}

		$names = array();
		try {
			foreach ((array) $platform->getPlatformGroupIdsOfUser($platformUserId) as $groupId) {
				if (!isset($titles[$groupId])) {
					$titles[$groupId] = (string) $platform->getPlatformGroupTitle($groupId);
				}
				if ($titles[$groupId] !== '') {
					$names[] = $titles[$groupId];
				}
			}
		}
		catch (Throwable $e) {
			return '';
		}

		return implode(', ', $names);
	}

	/**
	 * @param object $account id, name, email
	 * @return string "Name (e-mail)" - how the pickers and lists show an account
	 */
	public static function getAccountLabel($account) {
		$name = trim((string) $account->name);
		$email = trim((string) $account->email);
		if ($name === '') {
			return $email;
		}
		return $name.($email !== '' ? ' ('.$email.')' : '');
	}

	/**
	 * The website groups a group setting offers: every group of the site where the platform lists them
	 * (KenedoPlatform::listPlatformGroups()), else the groups the store's setup made. A group below
	 * another is indented with "— " per level, so the select shows the tree (WordPress roles are flat).
	 *
	 * @return string[] id => title
	 */
	public static function getGroupChoices() {

		$platform = KenedoPlatform::p();
		$choices = array();

		if (method_exists($platform, 'listPlatformGroups')) {
			try {
				foreach ((array) $platform->listPlatformGroups() as $group) {
					$group = (object) $group;
					$choices[(string) $group->id] = str_repeat('— ', isset($group->depth) ? (int) $group->depth : 0).(string) $group->title;
				}
				return $choices;
			}
			catch (Throwable $e) {
				$choices = array();
			}
		}

		foreach (ConfigboxSetupGroups::ROLES as $role) {
			$groupId = ConfigboxSetupGroups::getGroupId($role);
			if ($groupId) {
				$choices[(string) $groupId] = $platform->getPlatformGroupTitle($groupId);
			}
		}

		return $choices;
	}

	// ================================================================================================
	// Telling them
	// ================================================================================================

	/**
	 * Sends one e-mail per person told about a kind. $send is called once per person with the
	 * language and the time zone switched to theirs, and builds and sends that person's mail - so the
	 * subject, the text and every time in it are theirs.
	 *
	 * @param string   $type
	 * @param callable $send function(object $recipient): bool - whether it went out
	 * @param object[]|null $recipients Others than the kind's (a regional sales manager who decides)
	 * @return int How many went out
	 */
	public static function notify($type, $send, $recipients = null) {

		$recipients = ($recipients === null) ? self::resolve($type) : $recipients;
		$sent = 0;
		$language = KText::getLanguageTag();

		foreach ($recipients as $recipient) {

			try {

				if ($recipient->language !== '' && $recipient->language !== $language) {
					KText::setLanguage($recipient->language);
				}

				$zone = (string) $recipient->zone;
				KenedoTimeHelper::setOutputTimeZoneResolver(function() use ($zone) {
					return $zone;
				});

				if ($send($recipient)) {
					$sent++;
				}
			}
			catch (Throwable $e) {
				KLog::log('Telling '.$recipient->email.' about a "'.$type.'" approval failed: '.$e->getMessage(), 'error');
			}
			finally {
				if (KText::getLanguageTag() !== $language) {
					KText::setLanguage($language);
				}
				ConfigboxTimeZoneHelper::resetCache();
			}
		}

		return $sent;
	}

	/**
	 * A recipient for a single address (a regional sales manager's) - as notify() takes it.
	 *
	 * @param string $email
	 * @return object
	 */
	public static function forAddress($email) {
		return self::recipientForAddress($email);
	}

	/**
	 * The line every approval e-mail ends with: where to decide, and that somebody may have been
	 * quicker.
	 *
	 * @param object $recipient
	 * @return string
	 */
	public static function getMailFooter($recipient) {

		if (!$recipient->canDecide) {
			return KText::_('APPROVALS_MAIL_INFO_ONLY', 'You are told for your information. Approving and declining is done by the people your store named for it.');
		}

		$url = self::getPageUrl();

		return ($url !== '' ? KText::_('APPROVALS_MAIL_PAGE', 'All approvals waiting for you, also on the website:')."\n".$url."\n" : '')
			.KText::_('APPROVALS_MAIL_FIRST_WINS', 'Others were told as well. Whoever decides first decides - the page shows who already did.');
	}

	/**
	 * @return string The storefront page's absolute address, '' when it has none
	 */
	public static function getPageUrl() {
		try {
			return (string) ConfigboxAgentAccessMail::storefrontUrl(ConfigboxApprovals::getPageLink());
		}
		catch (Throwable $e) {
			return '';
		}
	}

	// ================================================================================================
	// From the e-mail lists of before (migrations 3.8.162 and 3.8.285)
	// ================================================================================================

	/**
	 * Turns the e-mail lists the settings had into the setting of 3.8.162 - addresses as they were, the
	 * move to accounts (convertToAccountsOnly(), 3.8.285) then makes accounts of them and says what it
	 * dropped. The fall-backs stay as they were - company account and AI agent requests went to the
	 * sales partner list when their own was empty, and so they go to the default row now.
	 *
	 *   partner_notify_emails          -> default (sales partner requests, company changes, and all that falls back)
	 *   company_request_notify_emails  -> direct_customer, where it named anybody
	 *   agent_notify_emails            -> ai_agent, agent_order and machine_access, where it named anybody
	 *
	 * Does nothing once the store has recipients of the new kind.
	 *
	 * @return array row => {users, emails}, what was written ([] when nothing)
	 */
	public static function importLegacyLists() {

		if (trim((string) ConfigboxCommerce2Settings::get(self::SETTING_KEY, '')) !== '') {
			return array();
		}

		$sources = array(
			self::DEFAULT_ROW                          => 'partner_notify_emails',
			ConfigboxApprovals::TYPE_DIRECT_CUSTOMER   => 'company_request_notify_emails',
			ConfigboxApprovals::TYPE_AGENT_USE         => 'agent_notify_emails',
			ConfigboxApprovals::TYPE_AGENT_ORDER       => 'agent_notify_emails',
			ConfigboxApprovals::TYPE_MACHINE_ACCESS    => 'agent_notify_emails',
		);

		$raw = array();

		foreach ($sources as $row => $key) {
			$emails = ConfigboxCommerce2PartnerMail::parseAddresses((string) ConfigboxCommerce2Settings::get($key, ''));
			if ($emails) {
				$raw[$row] = array('users' => array(), 'emails' => $emails);
			}
		}

		if ($raw) {
			ConfigboxCommerce2Settings::set(self::SETTING_KEY, json_encode((object) $raw));
			self::$config = null;
		}

		return $raw;
	}

	/**
	 * The move to accounts only (3.8.285): a row's e-mail addresses become the accounts with those
	 * addresses, a row's website groups become their members who may decide approvals (exactly who was
	 * told before - not every member: a group like Registered holds all customers). Addresses without
	 * an account (or of a blocked one) are dropped and logged. Everybody listed then goes into the
	 * approvers' website group. What was converted and dropped is kept for a notice in Settings ›
	 * Approvals (getConversionNotice()).
	 *
	 * Idempotent: a setting without groups and addresses is left as it is.
	 *
	 * @return array converted (email, name, id, row, from: email|group, couldDecide), dropped (addresses)
	 */
	public static function convertToAccountsOnly() {

		$raw = self::readRaw();
		$result = array('converted' => array(), 'dropped' => array());
		$hasOld = false;

		foreach ($raw as $entry) {
			if (is_array($entry) && (!empty($entry['emails']) || !empty($entry['groups']))) {
				$hasOld = true;
			}
		}

		if (!$hasOld) {
			return $result;
		}

		$config = array();
		$seenDropped = array();
		$seenConverted = array();

		foreach ($raw as $row => $entry) {

			$entry = is_array($entry) ? $entry : array();
			$users = self::cleanEntry($entry)['users'];
			$add = function($userId, $from, $email = '') use (&$users, &$result, &$seenConverted, $row) {
				if (in_array($userId, $users, true)) {
					return;
				}
				$users[] = $userId;
				$account = self::getAccount($userId);
				if (!isset($seenConverted[(string) $userId])) {
					$seenConverted[(string) $userId] = true;
					$result['converted'][] = array(
						'id' => $userId,
						'name' => $account ? $account->name : '',
						'email' => $account ? $account->email : $email,
						'row' => (string) $row,
						'from' => $from,
						'couldDecide' => (bool) ConfigboxApprovals::mayDecideStore($userId),
					);
				}
			};

			foreach ((isset($entry['groups']) ? (array) $entry['groups'] : array()) as $groupId) {
				foreach (self::getGroupMemberIds($groupId) as $memberId) {
					$account = self::getAccount($memberId);
					if ($account && !$account->blocked && ConfigboxApprovals::mayDecideStore($memberId)) {
						$add(is_numeric($memberId) ? (int) $memberId : $memberId, 'group');
					}
				}
			}

			$emails = isset($entry['emails']) ? (is_array($entry['emails']) ? implode("\n", $entry['emails']) : (string) $entry['emails']) : '';

			foreach (ConfigboxCommerce2PartnerMail::parseAddresses($emails) as $email) {
				$userId = self::findAccountIdByEmail($email);
				$account = $userId ? self::getAccount($userId) : null;
				if ($account && !$account->blocked) {
					$add(is_numeric($userId) ? (int) $userId : $userId, 'email', $email);
				}
				elseif (!isset($seenDropped[strtolower($email)])) {
					$seenDropped[strtolower($email)] = true;
					$result['dropped'][] = $email;
				}
			}

			$config[(string) $row] = array('users' => $users);
		}

		// Written over the raw setting: setConfig() compares with what was listed before, and the
		// accounts listed already go into the group, too (placeAllInGroup()).
		self::$config = null;
		self::setConfig($config);
		self::placeAllInGroup(self::GROUP_ROLE);

		foreach ($result['dropped'] as $email) {
			KLog::log('Approvals: the address '.$email.' was told about approvals, but belongs to no account of the site. Since 3.8.285 only accounts are told - it was dropped.', 'warning');
		}

		if ($result['converted'] || $result['dropped']) {
			$notice = self::getConversionNotice();
			$notice['converted'] = array_merge($notice['converted'], $result['converted']);
			$notice['dropped'] = array_values(array_unique(array_merge($notice['dropped'], $result['dropped'])));
			ConfigboxSystemVars::setVar(self::NOTICE_VAR, json_encode($notice));
		}

		return $result;
	}

	/**
	 * What the move to accounts only did, until it was shown once in Settings › Approvals.
	 *
	 * @return array converted, dropped (see convertToAccountsOnly())
	 */
	public static function getConversionNotice() {
		$decoded = json_decode((string) ConfigboxSystemVars::getVar(self::NOTICE_VAR), true);
		return array(
			'converted' => (is_array($decoded) && isset($decoded['converted'])) ? (array) $decoded['converted'] : array(),
			'dropped' => (is_array($decoded) && isset($decoded['dropped'])) ? (array) $decoded['dropped'] : array(),
		);
	}

	/** The notice was shown. */
	public static function clearConversionNotice() {
		ConfigboxSystemVars::setVar(self::NOTICE_VAR, '');
	}

	/**
	 * The settings of before as they read now (settings API, test automation): an e-mail list per old
	 * key is the addresses of its row's accounts.
	 *
	 * @return string[] old key => the row it reads and writes
	 */
	public static function getLegacyKeys() {
		return array(
			'partner_notify_emails'         => self::DEFAULT_ROW,
			'company_request_notify_emails' => ConfigboxApprovals::TYPE_DIRECT_CUSTOMER,
			'agent_notify_emails'           => ConfigboxApprovals::TYPE_AGENT_USE,
		);
	}

	/**
	 * @param string $legacyKey One of getLegacyKeys()
	 * @return string The addresses of the row's accounts, one per line
	 */
	public static function getLegacyList($legacyKey) {

		$rows = self::getLegacyKeys();
		$config = self::getConfig();
		$row = isset($rows[$legacyKey]) ? $rows[$legacyKey] : '';
		$entry = isset($config[$row]) ? $config[$row] : self::cleanEntry(array());
		$addresses = array();

		foreach ($entry['users'] as $userId) {
			$account = self::getAccount($userId);
			if ($account) {
				$addresses[] = $account->email;
			}
		}

		return implode("\n", $addresses);
	}

	/**
	 * Writes a row from a list of addresses, as the old setting did: each address becomes the account
	 * with that address; an address of no account is dropped (and logged) - only accounts are told.
	 * For the AI agent list, its rows for held agent orders and access for systems follow, as they
	 * always shared it.
	 *
	 * @param string $legacyKey One of getLegacyKeys()
	 * @param string $list Addresses, separated by commas or line breaks
	 * @return string[] The addresses dropped
	 */
	public static function setLegacyList($legacyKey, $list) {

		$rows = self::getLegacyKeys();

		if (!isset($rows[$legacyKey])) {
			return array();
		}

		$targets = array($rows[$legacyKey]);
		if ($legacyKey === 'agent_notify_emails') {
			$targets[] = ConfigboxApprovals::TYPE_AGENT_ORDER;
			$targets[] = ConfigboxApprovals::TYPE_MACHINE_ACCESS;
		}

		$users = array();
		$dropped = array();

		foreach (ConfigboxCommerce2PartnerMail::parseAddresses((string) $list) as $email) {
			$userId = self::findAccountIdByEmail($email);
			if ($userId) {
				$users[] = is_numeric($userId) ? (int) $userId : $userId;
			}
			else {
				$dropped[] = $email;
				KLog::log('Approvals: '.$legacyKey.' named '.$email.', which belongs to no account of the site - only accounts are told, so it was left out.', 'warning');
			}
		}

		$config = self::getConfig();

		foreach ($targets as $row) {
			$config[$row] = array('users' => $users);
		}

		self::setConfig($config);

		return $dropped;
	}

	/** Forget what this request found out. */
	public static function flushCache() {
		self::$accounts = array();
		self::$config = null;
	}

}
