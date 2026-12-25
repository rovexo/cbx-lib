<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxRecommendationWorkflow - who works on the recommendations from the conversations with the
 * AI assistant, and how (3.8.290).
 *
 *   Martin: "Make them similar to picking approvers [...] a setting where you can pick that all goes to
 *   a supervisor [...] he can dismiss any or assign them to the right person [...] and set a deadline.
 *   Each recommendation shall have a status (open, in progress, ready for review and completed) and
 *   notes from the person working on it."
 *
 * THE PEOPLE - user accounts, picked like the approvers (Settings › AI assistant, kept in the Commerce
 * settings store):
 *   recipients       per audience (catalog, product-owner, developers, team) a list of accounts. The
 *                    software vendor is no audience of people: it is the Insights Hub relay.
 *   supervisor       one account; with "Route all recommendations through a supervisor" switched on,
 *                    new recommendations go to them only, and they hand them out. One, not several:
 *                    the supervisor is the single person who triages, so two of them would assign the
 *                    same item twice and each wait for the other. Whoever holds the permission "See all
 *                    recommendations" (and a Super User) can step in for them - that is the stand-in.
 *   vendor reviewer  who reads what goes to the software vendor before it is sent, while the automatic
 *                    relay is off. Defaults to the supervisor.
 *
 * TWO MODES:
 *   supervised  New items go to the supervisor only (the dashboard panel and a daily e-mail of new
 *               ones). They dismiss or assign, with a deadline. The assignee works it (in progress,
 *               ready for review, notes); the supervisor completes it or sends it back.
 *   direct      Each item goes to its audience's recipients. They take it (assign to themselves or to
 *               anybody), dismiss it, set the status, add notes and complete it.
 *
 * THE STATUSES: open, in_progress, ready_for_review, completed, dismissed (with a reason). Every change
 * is in the history (#__configbox_chat_recommendation_history). The analysis (ConfigboxChatReconcilerHelper)
 * reopens a completed one when visitors hit it again (`reopened_at`).
 *
 * EVERY WRITER GOES THROUGH HERE - the back office, the entity API (ConfigboxModelChatRecommendations::
 * store() hands its changes to afterApiStore()), the reconciler. So the history, the e-mails and the
 * webhook (recommendation.status_changed) are the same whichever way a change came.
 *
 * @see docs/technical/com_configbox_recommendation_workflow.md
 */
class ConfigboxRecommendationWorkflow {

	const STATUS_OPEN = 'open';
	const STATUS_IN_PROGRESS = 'in_progress';
	const STATUS_REVIEW = 'ready_for_review';
	const STATUS_COMPLETED = 'completed';
	const STATUS_DISMISSED = 'dismissed';

	/** The statuses that still want somebody to act */
	const ACTIVE_STATUSES = array(self::STATUS_OPEN, self::STATUS_IN_PROGRESS, self::STATUS_REVIEW);

	const STATUSES = array(self::STATUS_OPEN, self::STATUS_IN_PROGRESS, self::STATUS_REVIEW, self::STATUS_COMPLETED, self::STATUS_DISMISSED);

	/** The audiences people work on. The software vendor's are sent, not worked. */
	const AUDIENCES = array('catalog', 'product-owner', 'developers', 'team');

	const AUDIENCE_VENDOR = 'vendor';

	/** The component permission (configbox.recommendations): see and work on every recommendation */
	const CAPABILITY = 'recommendations';

	const SETTING_RECIPIENTS = 'recommendation_recipients';
	const SETTING_SUPERVISED = 'recommendation_supervised';
	const SETTING_SUPERVISOR = 'recommendation_supervisor';
	const SETTING_VENDOR_REVIEWER = 'recommendation_vendor_reviewer';

	/** System variable: what the move to accounts converted and dropped, until shown */
	const NOTICE_VAR = 'recommendation_recipients_conversion_notice';

	/** System variable: when the daily e-mail of new recommendations last went out (UTC) */
	const DIGEST_VAR = 'recommendation_digest_last';

	/** The vendor review */
	const VENDOR_PENDING = 'pending';
	const VENDOR_SENT = 'sent';
	const VENDOR_DISMISSED = 'dismissed';

	/** @var array|null */
	protected static $recipients = null;

	/** @var int|null Who acts, when not the signed-in user (tests, the CLI) */
	protected static $actingUserId = null;

	/**
	 * @var bool A write through the entity API (HTTP or MCP) by a token with no person behind it. The
	 *           token's scope (conversations: write) was checked before the model was reached, so it acts
	 *           with an admin's rights; the history names it "API".
	 */
	protected static $viaApiToken = false;

	/** @var array[] The e-mails this request sent: to, subject, body, kind, sent */
	public static $dispatched = array();

	// ================================================================================================
	// Settings
	// ================================================================================================

	/**
	 * @return array[] audience => {users: int[]}
	 */
	public static function getRecipientConfig() {

		if (self::$recipients !== null) {
			return self::$recipients;
		}

		$decoded = json_decode((string) ConfigboxCommerce2Settings::get(self::SETTING_RECIPIENTS, ''), true);
		$config = array();

		foreach (self::AUDIENCES as $audience) {
			$config[$audience] = array('users' => array());
			if (is_array($decoded) && isset($decoded[$audience])) {
				$config[$audience] = self::cleanEntry($decoded[$audience]);
			}
		}

		return self::$recipients = $config;
	}

	/**
	 * @param mixed $entry {users: [...]} or a plain list of ids
	 * @return array{users: int[]}
	 */
	public static function cleanEntry($entry) {

		if (is_object($entry)) {
			$entry = json_decode(json_encode($entry), true);
		}

		$ids = (is_array($entry) && isset($entry['users']) && is_array($entry['users'])) ? $entry['users'] : (is_array($entry) && !isset($entry['users']) ? $entry : array());
		$out = array();

		foreach ($ids as $id) {
			if (is_numeric($id) && (int) $id > 0 && !in_array((int) $id, $out, true)) {
				$out[] = (int) $id;
			}
		}

		return array('users' => $out);
	}

	/**
	 * @param array $config audience => {users}
	 */
	public static function setRecipientConfig(array $config) {

		$clean = array();

		foreach (self::AUDIENCES as $audience) {
			if (isset($config[$audience])) {
				$entry = self::cleanEntry($config[$audience]);
				if ($entry['users']) {
					$clean[$audience] = $entry;
				}
			}
		}

		ConfigboxCommerce2Settings::set(self::SETTING_RECIPIENTS, $clean ? json_encode($clean) : '');
		self::flushCache();
	}

	/**
	 * @param string $audience
	 * @return int[]
	 */
	public static function getRecipientIds($audience) {
		$config = self::getRecipientConfig();
		return isset($config[$audience]) ? $config[$audience]['users'] : array();
	}

	/**
	 * @param int $userId
	 * @return string[] The audiences the account is a recipient of
	 */
	public static function getAudiencesOf($userId) {

		$out = array();

		foreach (self::getRecipientConfig() as $audience => $entry) {
			if ($userId && in_array((int) $userId, $entry['users'], true)) {
				$out[] = $audience;
			}
		}

		return $out;
	}

	/** @return int The supervisor's account, 0 for none */
	public static function getSupervisorId() {
		return (int) ConfigboxCommerce2Settings::get(self::SETTING_SUPERVISOR, '0');
	}

	/** @return bool Whether everything goes through the supervisor (the switch is on and somebody is named) */
	public static function isSupervised() {
		return ConfigboxCommerce2Settings::get(self::SETTING_SUPERVISED, '0') === '1' && self::getSupervisorId() > 0;
	}

	/** @return int Who reviews what goes to the software vendor: the one named, else the supervisor */
	public static function getVendorReviewerId() {

		$id = (int) ConfigboxCommerce2Settings::get(self::SETTING_VENDOR_REVIEWER, '0');

		if ($id > 0) {
			return $id;
		}

		return self::isSupervised() ? self::getSupervisorId() : 0;
	}

	/**
	 * The settings form's loadValue for the supervisor fields (Settings › AI assistant).
	 *
	 * @param KenedoProperty $property
	 * @param object|null $record
	 * @return string
	 */
	public static function loadSetting($property, $record = null) {

		switch ($property->propertyName) {
			case 'recommendation_supervised':
				return (ConfigboxCommerce2Settings::get(self::SETTING_SUPERVISED, '0') === '1') ? '1' : '0';
			case 'recommendation_supervisor':
				$id = self::getSupervisorId();
				return $id ? (string) $id : '';
			case 'recommendation_vendor_reviewer':
				$id = (int) ConfigboxCommerce2Settings::get(self::SETTING_VENDOR_REVIEWER, '0');
				return $id ? (string) $id : '';
		}

		return '';
	}

	/**
	 * The settings form's storeValue for the supervisor fields.
	 *
	 * @param mixed $value
	 * @param KenedoProperty $property
	 * @param object|null $data
	 * @return bool
	 */
	public static function storeSetting($value, $property, $data = null) {

		if ($value === null) {
			return true;
		}

		switch ($property->propertyName) {
			case 'recommendation_supervised':
				ConfigboxCommerce2Settings::set(self::SETTING_SUPERVISED, ((string) $value === '1') ? '1' : '0');
				break;
			case 'recommendation_supervisor':
				ConfigboxCommerce2Settings::set(self::SETTING_SUPERVISOR, (string) max(0, (int) $value));
				break;
			case 'recommendation_vendor_reviewer':
				ConfigboxCommerce2Settings::set(self::SETTING_VENDOR_REVIEWER, (string) max(0, (int) $value));
				break;
		}

		self::flushCache();

		return true;
	}

	public static function flushCache() {
		self::$recipients = null;
		ConfigboxCommerce2Settings::flushCache();
	}

	/**
	 * Acts as another account than the signed-in one (tests, the CLI). null goes back.
	 *
	 * @param int|null $userId
	 */
	public static function actAs($userId) {
		self::$actingUserId = ($userId === null) ? null : (int) $userId;
	}

	/**
	 * The entity API's store() says a token without a person is writing (see $viaApiToken).
	 *
	 * @param bool $on
	 */
	public static function setViaApiToken($on) {
		self::$viaApiToken = (bool) $on;
	}

	/** @return int */
	public static function getCurrentUserId() {

		if (self::$actingUserId !== null) {
			return self::$actingUserId;
		}

		return ConfigboxBackOfficeAccounts::getCurrentUserId();
	}

	/**
	 * @param int $userId
	 * @return string
	 */
	public static function getUserName($userId) {

		if (!$userId) {
			return self::$viaApiToken ? 'API' : '';
		}

		$account = ConfigboxBackOfficeAccounts::getAccount($userId);

		if ($account && $account->name !== '') {
			return $account->name;
		}

		// Where the back office has users of its own, the website's account with that id is somebody else.
		$name = ConfigboxBackOfficeAccounts::areSeparate() ? '' : trim((string) KenedoPlatform::p()->getUserFullName((int) $userId));

		return ($name !== '') ? $name : '#'.(int) $userId;
	}

	// ================================================================================================
	// Who may do what
	// ================================================================================================

	/**
	 * Sees and works on every recommendation: the command line, a Super User, and whoever holds the
	 * permission "See all recommendations". A regional sales manager never by the permission - only
	 * by being named (supervisor, recipient, assignee).
	 *
	 * @param int|null $userId
	 * @return bool
	 */
	public static function isAdmin($userId = null) {

		if ($userId === null && self::$actingUserId === null && (self::$viaApiToken || substr(PHP_SAPI, 0, 3) == 'cli')) {
			return true;
		}

		$userId = ($userId === null) ? self::getCurrentUserId() : (int) $userId;

		if (!$userId) {
			return false;
		}

		$platform = KenedoPlatform::p();

		try {

			if ($platform->platformUserIsSuperUser($userId)) {
				return true;
			}

			if ($platform->getBackOfficeAccessLevel($userId) === 'regional_manager') {
				return false;
			}

			// Granted, never assumed: the platforms let everybody who opens ConfigBox pass an action
			// nobody has decided yet - for the visitors' words that is no default.
			if (!self::isPermissionDecided()) {
				return false;
			}

			return (bool) $platform->canBackOfficeUser(self::CAPABILITY, $userId);
		}
		catch (Throwable $e) {
			KLog::log('Recommendations: the platform could not say whether user '.$userId.' may see all recommendations, taken as no. '.$e->getMessage(), 'error');
			return false;
		}
	}

	/** @var bool|null */
	protected static $permissionDecided = null;

	/**
	 * Whether anybody ever granted or denied "See all recommendations" (Joomla: the component's
	 * permissions name configbox.recommendations; WordPress: a role carries configbox_recommendations).
	 * Magento's ACL has no "undecided" - a role has the resource or not.
	 *
	 * @return bool
	 */
	public static function isPermissionDecided() {

		if (self::$permissionDecided !== null) {
			return self::$permissionDecided;
		}

		$platform = KenedoPlatform::getName();

		try {

			if ($platform === 'joomla') {
				$db = KenedoPlatform::getDb();
				$db->setQuery("SELECT `rules` FROM `#__assets` WHERE `name` = 'com_configbox' LIMIT 1");
				$rules = json_decode((string) $db->loadResult(), true);
				return self::$permissionDecided = (is_array($rules) && array_key_exists('configbox.'.self::CAPABILITY, $rules));
			}

			if ($platform === 'wordpress' && function_exists('wp_roles')) {
				foreach (wp_roles()->roles as $role) {
					if (isset($role['capabilities']['configbox_'.self::CAPABILITY])) {
						return self::$permissionDecided = true;
					}
				}
				return self::$permissionDecided = false;
			}
		}
		catch (Throwable $e) {
			return self::$permissionDecided = false;
		}

		return self::$permissionDecided = true;
	}

	/**
	 * @param int|null $userId
	 * @return bool Whether the account is the supervisor while supervision is on
	 */
	public static function isSupervisor($userId = null) {
		$userId = ($userId === null) ? self::getCurrentUserId() : (int) $userId;
		return $userId > 0 && self::isSupervised() && $userId === self::getSupervisorId();
	}

	/**
	 * @param int|null $userId
	 * @return bool Whether the account reviews what goes to the software vendor
	 */
	public static function isVendorReviewer($userId = null) {
		$userId = ($userId === null) ? self::getCurrentUserId() : (int) $userId;
		return $userId > 0 && $userId === self::getVendorReviewerId();
	}

	/**
	 * The list opens for whoever has something on it: admins, the supervisor, the vendor reviewer,
	 * recipients (in direct mode; in supervised mode only what is assigned to them), assignees and the
	 * people who created recommendations.
	 *
	 * @param int|null $userId
	 * @return bool
	 */
	public static function maySeeList($userId = null) {

		if (self::isAdmin($userId)) {
			return true;
		}

		$userId = ($userId === null) ? self::getCurrentUserId() : (int) $userId;

		if (!$userId) {
			return false;
		}

		if (self::isSupervisor($userId) || self::isVendorReviewer($userId)) {
			return true;
		}

		if (!self::isSupervised() && self::getAudiencesOf($userId)) {
			return true;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__configbox_chat_recommendations` WHERE `assigned_to_id` = :a OR `created_by_id` = :c", array('a' => $userId, 'c' => $userId));

		return ((int) $db->loadResult() > 0);
	}

	/**
	 * The SQL condition (on table alias r) for the recommendations an account sees.
	 *
	 * @param int|null $userId
	 * @return array{0: string, 1: array} condition, parameters
	 */
	public static function getVisibilityCondition($userId = null) {

		if (self::isAdmin($userId)) {
			return array('1 = 1', array());
		}

		$userId = ($userId === null) ? self::getCurrentUserId() : (int) $userId;

		if (!$userId) {
			return array('1 = 0', array());
		}

		if (self::isSupervisor($userId)) {
			return array('1 = 1', array());
		}

		$parts = array('r.`assigned_to_id` = :visUser', 'r.`created_by_id` = :visCreator');
		$params = array('visUser' => $userId, 'visCreator' => $userId);

		if (!self::isSupervised()) {
			$audiences = self::getAudiencesOf($userId);
			if ($audiences) {
				$parts[] = 'r.`stakeholder` IN (:visAudiences)';
				$params['visAudiences'] = $audiences;
			}
		}

		if (self::isVendorReviewer($userId)) {
			$parts[] = "r.`stakeholder` = 'vendor'";
		}

		return array('('.implode(' OR ', $parts).')', $params);
	}

	/**
	 * @param object $rec
	 * @param int|null $userId
	 * @return bool
	 */
	public static function maySee($rec, $userId = null) {

		if (self::isAdmin($userId)) {
			return true;
		}

		$userId = ($userId === null) ? self::getCurrentUserId() : (int) $userId;

		if (!$userId) {
			return false;
		}

		if (self::isSupervisor($userId)) {
			return true;
		}

		if ((int) $rec->assigned_to_id === $userId || (int) $rec->created_by_id === $userId) {
			return true;
		}

		if ($rec->stakeholder === self::AUDIENCE_VENDOR && self::isVendorReviewer($userId)) {
			return true;
		}

		return !self::isSupervised() && in_array((string) $rec->stakeholder, self::getAudiencesOf($userId), true);
	}

	/**
	 * Assigns, sets the deadline, dismisses, completes, reopens: the supervisor (or in direct mode the
	 * audience's recipients and the assignee), and admins.
	 *
	 * @param object $rec
	 * @param int|null $userId
	 * @return bool
	 */
	public static function mayManage($rec, $userId = null) {

		if (self::isAdmin($userId)) {
			return true;
		}

		$userId = ($userId === null) ? self::getCurrentUserId() : (int) $userId;

		if (!$userId) {
			return false;
		}

		if (self::isSupervisor($userId)) {
			return true;
		}

		if ($rec->stakeholder === self::AUDIENCE_VENDOR) {
			return self::isVendorReviewer($userId);
		}

		if (self::isSupervised()) {
			// Who created one by hand manages it like the supervisor would.
			return (int) $rec->created_by_id === $userId;
		}

		return (int) $rec->assigned_to_id === $userId
			|| (int) $rec->created_by_id === $userId
			|| in_array((string) $rec->stakeholder, self::getAudiencesOf($userId), true);
	}

	/**
	 * Works on it: in progress, ready for review, notes. Who manages it, and the assignee.
	 *
	 * @param object $rec
	 * @param int|null $userId
	 * @return bool
	 */
	public static function mayWork($rec, $userId = null) {

		if (self::mayManage($rec, $userId)) {
			return true;
		}

		$userId = ($userId === null) ? self::getCurrentUserId() : (int) $userId;

		return $userId > 0 && (int) $rec->assigned_to_id === $userId;
	}

	/**
	 * Creates recommendations of their own: admins, the supervisor, and in direct mode the recipients.
	 *
	 * @param int|null $userId
	 * @return bool
	 */
	public static function mayCreate($userId = null) {

		if (self::isAdmin($userId) || self::isSupervisor($userId)) {
			return true;
		}

		$userId = ($userId === null) ? self::getCurrentUserId() : (int) $userId;

		return $userId > 0 && !self::isSupervised() && (bool) self::getAudiencesOf($userId);
	}

	/**
	 * The statuses an account may set on a recommendation now, in the order of the workflow.
	 *
	 * @param object $rec
	 * @param int|null $userId
	 * @return string[]
	 */
	public static function getAllowedStatuses($rec, $userId = null) {

		$out = array();
		$manage = self::mayManage($rec, $userId);
		$work = self::mayWork($rec, $userId);

		// Completed or dismissed: it can only be reopened - by who manages it.
		if (!in_array((string) $rec->status, self::ACTIVE_STATUSES, true)) {
			return $manage ? array(self::STATUS_OPEN) : array();
		}

		// The software vendor's are not worked on here: they are sent (completing them) or kept back.
		// While one waits for its review, Send and Keep it back are the only ways out.
		if ($rec->stakeholder === self::AUDIENCE_VENDOR) {
			if (self::awaitsVendorReview($rec) && !ConfigboxChatVendorRelayHelper::isEnabled()) {
				return array();
			}
			return $manage ? array(self::STATUS_COMPLETED, self::STATUS_DISMISSED) : array();
		}

		foreach (self::STATUSES as $status) {

			if ($status === $rec->status) {
				continue;
			}

			switch ($status) {
				case self::STATUS_OPEN:
					// Reopening is the manager's; the assignee may put it back to open while working.
					$ok = $manage || ($work && in_array($rec->status, self::ACTIVE_STATUSES, true));
					break;
				case self::STATUS_IN_PROGRESS:
				case self::STATUS_REVIEW:
					$ok = $work && ($manage || in_array($rec->status, self::ACTIVE_STATUSES, true));
					break;
				case self::STATUS_COMPLETED:
				case self::STATUS_DISMISSED:
					$ok = $manage;
					break;
				default:
					$ok = false;
			}

			if ($ok) {
				$out[] = $status;
			}
		}

		return $out;
	}

	// ================================================================================================
	// Reading
	// ================================================================================================

	/**
	 * @param int $id
	 * @return object|null
	 */
	public static function getRecommendation($id) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__configbox_chat_recommendations` WHERE `id` = :id", array('id' => (int) $id));
		$rec = $db->loadObject();
		return $rec ?: null;
	}

	/**
	 * A recommendation with all it carries: evidence, notes, history, the relay's record.
	 *
	 * @param int $id
	 * @return object|null
	 */
	public static function getDetail($id) {

		$rec = self::getRecommendation($id);

		if (!$rec) {
			return null;
		}

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("SELECT * FROM `#__configbox_chat_recommendation_evidence` WHERE `recommendation_id` = :id ORDER BY `created_at` ASC, `id` ASC", array('id' => (int) $id));
		$rec->evidence = (array) $db->loadObjectList();

		$db->setPreparedQuery("SELECT * FROM `#__configbox_chat_recommendation_notes` WHERE `recommendation_id` = :id ORDER BY `created_at` ASC, `id` ASC", array('id' => (int) $id));
		$rec->notes = (array) $db->loadObjectList();

		$db->setPreparedQuery("SELECT * FROM `#__configbox_chat_recommendation_history` WHERE `recommendation_id` = :id ORDER BY `created_at` ASC, `id` ASC", array('id' => (int) $id));
		$rec->history = (array) $db->loadObjectList();

		$rec->relay = null;
		try {
			$db->setPreparedQuery("SELECT * FROM `#__configbox_chat_recommendation_relays` WHERE `recommendation_id` = :id", array('id' => (int) $id));
			$rec->relay = $db->loadObject() ?: null;
		}
		catch (Exception $e) {
			$rec->relay = null;
		}

		return $rec;
	}

	/**
	 * The list as an account sees it, filtered.
	 *
	 * @param array $filters status (a status, 'active' or 'all'), audience, assignee (user id, 'me',
	 *                       'none'), overdue (bool), source ('ai', 'person'), review (bool: ready for
	 *                       review), vendor ('pending', 'sent', 'dismissed', 'all' for all of the
	 *                       software vendor's, 'none' for all but those)
	 * @param int|null $userId
	 * @return object[] each with `evidenceCount`, `noteCount`, `quote` (the first visitor quote)
	 */
	public static function getList(array $filters = array(), $userId = null) {

		list($condition, $params) = self::getVisibilityCondition($userId);
		$userId = ($userId === null) ? self::getCurrentUserId() : (int) $userId;

		$where = array($condition);

		$status = isset($filters['status']) ? (string) $filters['status'] : 'active';

		if ($status === 'active' || $status === '') {
			$where[] = 'r.`status` IN (:fStatuses)';
			$params['fStatuses'] = self::ACTIVE_STATUSES;
		}
		elseif (in_array($status, self::STATUSES, true)) {
			$where[] = 'r.`status` = :fStatus';
			$params['fStatus'] = $status;
		}

		if (!empty($filters['audience']) && ($filters['audience'] === self::AUDIENCE_VENDOR || in_array($filters['audience'], self::AUDIENCES, true))) {
			$where[] = 'r.`stakeholder` = :fAudience';
			$params['fAudience'] = (string) $filters['audience'];
		}

		if (isset($filters['assignee']) && $filters['assignee'] !== '') {
			if ($filters['assignee'] === 'me') {
				$where[] = 'r.`assigned_to_id` = :fAssignee';
				$params['fAssignee'] = $userId;
			}
			elseif ($filters['assignee'] === 'none') {
				$where[] = 'r.`assigned_to_id` IS NULL';
			}
			elseif ((int) $filters['assignee'] > 0) {
				$where[] = 'r.`assigned_to_id` = :fAssignee';
				$params['fAssignee'] = (int) $filters['assignee'];
			}
		}

		if (!empty($filters['overdue'])) {
			$where[] = 'r.`deadline` IS NOT NULL AND r.`deadline` < :fToday AND r.`status` IN (:fOverdueStatuses)';
			$params['fToday'] = self::today();
			$params['fOverdueStatuses'] = self::ACTIVE_STATUSES;
		}

		if (!empty($filters['source'])) {
			$where[] = ($filters['source'] === 'person') ? 'r.`created_by_id` IS NOT NULL' : 'r.`created_by_id` IS NULL';
		}

		if (!empty($filters['id'])) {
			$where[] = 'r.`id` = :fId';
			$params['fId'] = (int) $filters['id'];
		}

		// Humans / Agents / Both - the journal's switch (who the evidence came from).
		if (!empty($filters['evidenceSource'])) {
			$where[] = ConfigboxAgentJournalHelper::getRecommendationCondition($filters['evidenceSource'], 'r.');
		}

		// The software vendor's by where they stand (getVendorState()); 'none' leaves them out.
		if (!empty($filters['vendor'])) {

			$sent = "(r.`vendor_review` = 'sent' OR (r.`vendor_review` IS NULL AND r.`relayed_at` IS NOT NULL))";

			switch ($filters['vendor']) {
				case 'none':
					$where[] = "r.`stakeholder` <> 'vendor'";
					break;
				case self::VENDOR_PENDING:
					$where[] = "r.`stakeholder` = 'vendor' AND (r.`vendor_review` = 'pending' OR (r.`vendor_review` IS NULL AND r.`relayed_at` IS NULL)) AND r.`status` IN (:fVendorStatuses)";
					$params['fVendorStatuses'] = self::ACTIVE_STATUSES;
					break;
				case self::VENDOR_SENT:
					$where[] = "r.`stakeholder` = 'vendor' AND ".$sent;
					break;
				case self::VENDOR_DISMISSED:
					$where[] = "r.`stakeholder` = 'vendor' AND r.`vendor_review` = 'dismissed'";
					break;
				default:
					$where[] = "r.`stakeholder` = 'vendor'";
			}
		}

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("
		SELECT r.*,
			(SELECT COUNT(*) FROM `#__configbox_chat_recommendation_evidence` e WHERE e.`recommendation_id` = r.`id`) AS `evidenceCount`,
			(SELECT COUNT(*) FROM `#__configbox_chat_recommendation_notes` n WHERE n.`recommendation_id` = r.`id`) AS `noteCount`,
			(SELECT e2.`quote` FROM `#__configbox_chat_recommendation_evidence` e2 WHERE e2.`recommendation_id` = r.`id` AND e2.`quote` IS NOT NULL AND e2.`quote` <> '' ORDER BY e2.`created_at` DESC, e2.`id` DESC LIMIT 1) AS `quote`
		FROM `#__configbox_chat_recommendations` r
		WHERE ".implode(' AND ', $where)."
		ORDER BY FIELD(r.`status`, 'ready_for_review', 'open', 'in_progress', 'completed', 'dismissed'), r.`ratio` DESC, r.`effect` DESC, r.`id` DESC
		LIMIT 500", $params);

		return (array) $db->loadObjectList();
	}

	/**
	 * The counts the dashboard panel and the list's head show, for one account.
	 *
	 * @param int|null $userId
	 * @return array{mine: int[], overdueMine: int, review: int, newForSupervisor: int, overdueAll: int, vendorPending: int, audience: int, total: int}
	 *              mine: status => count of the items assigned to the account
	 */
	public static function getSummary($userId = null) {

		$userId = ($userId === null) ? self::getCurrentUserId() : (int) $userId;
		$db = KenedoPlatform::getDb();
		$today = self::today();

		$out = array('mine' => array_fill_keys(self::ACTIVE_STATUSES, 0), 'overdueMine' => 0, 'review' => 0, 'newForSupervisor' => 0,
			'overdueAll' => 0, 'vendorPending' => 0, 'audience' => 0, 'total' => 0, 'supervisor' => false, 'vendorReviewer' => false);

		if (!$userId) {
			return $out;
		}

		$db->setPreparedQuery("
		SELECT `status`, COUNT(*) AS n, SUM(`deadline` IS NOT NULL AND `deadline` < :today) AS overdue
		FROM `#__configbox_chat_recommendations`
		WHERE `assigned_to_id` = :user AND `status` IN (:statuses)
		GROUP BY `status`", array('today' => $today, 'user' => $userId, 'statuses' => self::ACTIVE_STATUSES));

		foreach ((array) $db->loadObjectList() as $row) {
			$out['mine'][(string) $row->status] = (int) $row->n;
			$out['overdueMine'] += (int) $row->overdue;
		}

		$manager = self::isSupervisor($userId) || self::isAdmin($userId);
		$out['supervisor'] = self::isSupervisor($userId);

		if ($manager) {

			$db->setPreparedQuery("
			SELECT
				SUM(`status` = 'ready_for_review') AS review,
				SUM(`status` = 'open' AND `assigned_to_id` IS NULL AND `stakeholder` <> 'vendor') AS fresh,
				SUM(`status` IN (:statuses) AND `deadline` IS NOT NULL AND `deadline` < :today) AS overdue
			FROM `#__configbox_chat_recommendations`", array('statuses' => self::ACTIVE_STATUSES, 'today' => $today));
			$row = $db->loadObject();

			$out['review'] = (int) $row->review;
			$out['newForSupervisor'] = (int) $row->fresh;
			$out['overdueAll'] = (int) $row->overdue;
		}
		elseif (!self::isSupervised()) {

			$audiences = self::getAudiencesOf($userId);

			if ($audiences) {
				$db->setPreparedQuery("
				SELECT COUNT(*) FROM `#__configbox_chat_recommendations`
				WHERE `stakeholder` IN (:audiences) AND `status` = 'open' AND `assigned_to_id` IS NULL", array('audiences' => $audiences));
				$out['audience'] = (int) $db->loadResult();
			}
		}

		// Items a person created and handed out come back to them for review in either mode.
		if (!$manager) {
			$db->setPreparedQuery("SELECT COUNT(*) FROM `#__configbox_chat_recommendations` WHERE `created_by_id` = :user AND `status` = 'ready_for_review' AND (`assigned_to_id` IS NULL OR `assigned_to_id` <> :user2)", array('user' => $userId, 'user2' => $userId));
			$out['review'] = (int) $db->loadResult();
		}

		if (self::isVendorReviewer($userId) || $manager) {
			$out['vendorReviewer'] = self::isVendorReviewer($userId);
			$db->setQuery("SELECT COUNT(*) FROM `#__configbox_chat_recommendations` WHERE `stakeholder` = 'vendor' AND `vendor_review` = 'pending' AND `status` IN ('open', 'in_progress', 'ready_for_review')");
			$out['vendorPending'] = (int) $db->loadResult();
		}

		$out['total'] = array_sum($out['mine']) + $out['review'] + $out['newForSupervisor'] + $out['audience'] + $out['vendorPending'];

		return $out;
	}

	/**
	 * The items the panel lists for an account: theirs that need them, newest deadline first.
	 *
	 * @param int|null $userId
	 * @param int $limit
	 * @return object[]
	 */
	public static function getPanelItems($userId = null, $limit = 6) {

		$userId = ($userId === null) ? self::getCurrentUserId() : (int) $userId;

		if (!$userId) {
			return array();
		}

		$parts = array('(r.`assigned_to_id` = :u1 AND r.`status` IN (:active))');
		$params = array('u1' => $userId, 'active' => self::ACTIVE_STATUSES);

		// The supervisor - and who stands in for them (Super Users, the permission) - sees what waits for them.
		if (self::isSupervisor($userId) || self::isAdmin($userId)) {
			$parts[] = "r.`status` = 'ready_for_review'";
			$parts[] = "(r.`status` = 'open' AND r.`assigned_to_id` IS NULL AND r.`stakeholder` <> 'vendor')";
		}
		else {
			$parts[] = "(r.`created_by_id` = :u2 AND r.`status` = 'ready_for_review')";
			$params['u2'] = $userId;
			if (!self::isSupervised() && ($audiences = self::getAudiencesOf($userId))) {
				$parts[] = "(r.`stakeholder` IN (:audiences) AND r.`status` = 'open' AND r.`assigned_to_id` IS NULL)";
				$params['audiences'] = $audiences;
			}
		}

		if (self::isVendorReviewer($userId)) {
			$parts[] = "(r.`stakeholder` = 'vendor' AND r.`vendor_review` = 'pending' AND r.`status` IN (:active2))";
			$params['active2'] = self::ACTIVE_STATUSES;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
		SELECT r.* FROM `#__configbox_chat_recommendations` r
		WHERE ".implode(' OR ', $parts)."
		ORDER BY (r.`deadline` IS NOT NULL AND r.`deadline` < :today) DESC, r.`status` = 'ready_for_review' DESC, r.`deadline` IS NULL, r.`deadline` ASC, r.`ratio` DESC, r.`id` DESC
		LIMIT ".(int) $limit, $params + array('today' => self::today()));

		return (array) $db->loadObjectList();
	}

	/**
	 * @param object $rec
	 * @return bool Whether its deadline has passed while it still wants work
	 */
	public static function isOverdue($rec) {
		return !empty($rec->deadline) && in_array((string) $rec->status, self::ACTIVE_STATUSES, true) && (string) $rec->deadline < self::today();
	}

	/** @return string Today in the store's zone, Y-m-d */
	public static function today() {
		try {
			$now = new DateTime('now', new DateTimeZone(ConfigboxTimeZoneHelper::getStoreZoneName()));
		}
		catch (Exception $e) {
			$now = new DateTime('now');
		}
		return $now->format('Y-m-d');
	}

	/**
	 * @param object $rec
	 * @return bool Whether a vendor recommendation waits for somebody to read it before it is sent
	 */
	public static function awaitsVendorReview($rec) {
		return $rec->stakeholder === self::AUDIENCE_VENDOR && (string) $rec->vendor_review === self::VENDOR_PENDING
			&& in_array((string) $rec->status, self::ACTIVE_STATUSES, true);
	}

	/**
	 * Where a recommendation for the software vendor stands.
	 *
	 * @param object $rec
	 * @return string VENDOR_PENDING, VENDOR_SENT, VENDOR_DISMISSED or '' for one that is no vendor's or was
	 *                settled without them
	 */
	public static function getVendorState($rec) {

		if ($rec->stakeholder !== self::AUDIENCE_VENDOR) {
			return '';
		}

		$review = (string) $rec->vendor_review;

		if ($review === self::VENDOR_DISMISSED || $review === self::VENDOR_SENT) {
			return $review;
		}

		if ($review === '' && $rec->relayed_at !== null) {
			return self::VENDOR_SENT;
		}

		return in_array((string) $rec->status, self::ACTIVE_STATUSES, true) ? self::VENDOR_PENDING : '';
	}

	/**
	 * Marks the vendor recommendations that wait for review: new ones, while the automatic relay is
	 * off. Called after each analysis sweep and when the list opens; cheap.
	 */
	public static function markVendorReviewDue() {

		if (ConfigboxChatVendorRelayHelper::isEnabled()) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("
		UPDATE `#__configbox_chat_recommendations` SET `vendor_review` = 'pending'
		WHERE `stakeholder` = 'vendor' AND `vendor_review` IS NULL AND `relayed_at` IS NULL
			AND `status` IN ('open', 'in_progress', 'ready_for_review')");
		$db->query();
	}

	/**
	 * @return array<string, string> status => label
	 */
	public static function getStatusLabels() {
		return array(
			self::STATUS_OPEN        => KText::_('RECOMMENDATION_STATUS_OPEN', 'Open'),
			self::STATUS_IN_PROGRESS => KText::_('RECOMMENDATION_STATUS_IN_PROGRESS', 'In progress'),
			self::STATUS_REVIEW      => KText::_('RECOMMENDATION_STATUS_READY_FOR_REVIEW', 'Ready for review'),
			self::STATUS_COMPLETED   => KText::_('RECOMMENDATION_STATUS_COMPLETED', 'Completed'),
			self::STATUS_DISMISSED   => KText::_('RECOMMENDATION_STATUS_DISMISSED', 'Dismissed'),
		);
	}

	/**
	 * @param string $status
	 * @return string
	 */
	public static function getStatusLabel($status) {
		$labels = self::getStatusLabels();
		return isset($labels[$status]) ? $labels[$status] : (string) $status;
	}

	/**
	 * @return array<string, string> audience => label (the vendor included)
	 */
	public static function getAudienceLabels() {
		$out = array();
		foreach (ConfigboxChatOutreachHelper::getStakeholders() as $key => $stakeholder) {
			$out[$key] = $stakeholder['title'];
		}
		return $out;
	}

	// ================================================================================================
	// Changing
	// ================================================================================================

	/**
	 * Sets the status.
	 *
	 * @param int $id
	 * @param string $status
	 * @param string $note Why - required to dismiss and to send back from review
	 * @param string $source admin|agent|api|reconciler
	 * @param bool $checked The caller checked who may do it already (keeping one back from the vendor)
	 * @return object The row as it is now
	 * @throws KenedoValidationException|Exception
	 */
	public static function setStatus($id, $status, $note = '', $source = 'admin', $checked = false) {

		$rec = self::requireRecommendation($id);
		$status = (string) $status;
		$note = trim((string) $note);

		if (!in_array($status, self::STATUSES, true)) {
			throw new KenedoValidationException(KText::_('RECOMMENDATION_STATUS_UNKNOWN', 'That status does not exist.'));
		}

		if ($status === $rec->status) {
			return $rec;
		}

		if (!$checked && $source !== 'reconciler' && !in_array($status, self::getAllowedStatuses($rec), true)) {
			throw new KenedoValidationException(KText::_('RECOMMENDATION_STATUS_NOT_YOURS', 'You cannot set this status on this recommendation.'));
		}

		if ($status === self::STATUS_DISMISSED && $note === '' && $source !== 'reconciler') {
			throw self::refuse('note', KText::_('RECOMMENDATION_DISMISS_NEEDS_REASON', 'Say why it is dismissed.'));
		}

		if ($source !== 'reconciler') {
			self::checkChange('status', $rec, array('status' => $status, 'note' => $note));
		}

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::nowUtc();

		$db->setPreparedQuery("
		UPDATE `#__configbox_chat_recommendations` SET
			`status` = :status, `status_note` = :note, `status_changed_at` = :now, `status_source` = :source, `updated_at` = :now2
		WHERE `id` = :id", array(
			'status' => $status,
			'note' => ($note !== '') ? $note : null,
			'now' => $now,
			'source' => in_array($source, array('admin', 'agent', 'api', 'reconciler'), true) ? $source : 'admin',
			'now2' => $now,
			'id' => (int) $rec->id,
		));
		$db->query();

		self::addHistory($rec->id, 'status', $rec->status, $status, $note);

		$after = self::getRecommendation($rec->id);

		self::afterStatusChange($rec, $after, $note);

		return $after;
	}

	/**
	 * Assigns to an account (0 clears), optionally with a deadline and a note to the assignee.
	 *
	 * @param int $id
	 * @param int $userId
	 * @param string|null $deadline Y-m-d, '' clears, null leaves it
	 * @param string $note
	 * @return object
	 * @throws KenedoValidationException|Exception
	 */
	public static function assign($id, $userId, $deadline = null, $note = '') {

		$rec = self::requireRecommendation($id);
		$actor = self::getCurrentUserId();
		$userId = (int) $userId;

		// Taking it yourself is working on it; giving it to somebody else is managing it.
		$may = ($userId === $actor && $userId > 0) ? self::mayWork($rec) || self::mayManage($rec) : self::mayManage($rec);

		// In direct mode a recipient of the audience takes it.
		if (!$may && $userId === $actor && !self::isSupervised() && in_array((string) $rec->stakeholder, self::getAudiencesOf($actor), true)) {
			$may = true;
		}

		if (!$may) {
			throw new KenedoValidationException(KText::_('RECOMMENDATION_ASSIGN_NOT_YOURS', 'You cannot hand out this recommendation.'));
		}

		$account = null;

		if ($userId) {
			$account = ConfigboxBackOfficeAccounts::getAccount($userId);
			if (!$account || $account->blocked) {
				throw self::refuse('assigned_to_id', KText::_('RECOMMENDATION_ASSIGN_UNKNOWN', 'That account does not exist or is blocked.'));
			}
		}

		// Everything is checked before the first write, or a wrong date would leave the person changed.
		$problem = ($deadline !== null) ? self::getDeadlineProblem($deadline, (string) $rec->deadline) : '';

		self::checkChange('assign', $rec, array('assigned_to_id' => $userId, 'deadline' => $deadline, 'note' => (string) $note),
			($problem !== '') ? array(array('field' => 'deadline', 'label' => '', 'message' => $problem)) : array());

		$db = KenedoPlatform::getDb();
		$changed = false;

		if ((int) $rec->assigned_to_id !== $userId) {

			$name = $account ? ($account->name !== '' ? $account->name : $account->email) : '';

			$db->setPreparedQuery("UPDATE `#__configbox_chat_recommendations` SET `assigned_to_id` = :u, `assigned_to_name` = :n, `last_reminded_at` = NULL, `updated_at` = :now WHERE `id` = :id",
				array('u' => $userId ?: null, 'n' => $name, 'now' => KenedoTimeHelper::nowUtc(), 'id' => (int) $rec->id));
			$db->query();

			self::addHistory($rec->id, 'assigned', (string) $rec->assigned_to_name, $name, $note);
			$changed = true;
		}

		if ($deadline !== null) {
			self::writeDeadline($rec, $deadline);
		}

		$after = self::getRecommendation($rec->id);

		if ($changed && $userId && $userId !== $actor) {
			self::mailAssigned($after, $note);
		}

		if ($changed) {
			self::emitWebhook($rec, $after, 'assigned');
		}

		return $after;
	}

	/**
	 * @param int $id
	 * @param string $deadline Y-m-d, '' clears
	 * @return object
	 */
	public static function setDeadline($id, $deadline) {

		$rec = self::requireRecommendation($id);

		if (!self::mayManage($rec)) {
			throw new KenedoValidationException(KText::_('RECOMMENDATION_DEADLINE_NOT_YOURS', 'You cannot set the deadline of this recommendation.'));
		}

		self::checkChange('deadline', $rec, array('deadline' => (string) $deadline));

		self::writeDeadline($rec, $deadline);

		return self::getRecommendation($rec->id);
	}

	/**
	 * A refusal that names the field it is about, so that the screen shows it there.
	 *
	 * @param string $field title, stakeholder, note, assigned_to_id, deadline
	 * @param string $message
	 * @return KenedoValidationException
	 */
	protected static function refuse($field, $message) {
		return new KenedoValidationException($message, array(array('field' => $field, 'label' => '', 'message' => $message)));
	}

	/**
	 * What is wrong with a deadline: it is no date, or a day that has passed. A deadline that stays as it is
	 * may lie in the past - handing an overdue one to somebody else changes the person only.
	 *
	 * @param string $deadline Y-m-d, '' for none
	 * @param string $current The deadline it has now
	 * @return string '' when nothing is
	 */
	protected static function getDeadlineProblem($deadline, $current = '') {

		$deadline = trim((string) $deadline);

		if ($deadline === '' || $deadline === (string) $current) {
			return '';
		}

		if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $deadline, $parts) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
			return KText::_('RECOMMENDATION_DEADLINE_INVALID', 'Pick a date for the deadline.');
		}

		if ($deadline < self::today()) {
			return KText::_('RECOMMENDATION_DEADLINE_PASSED', 'That day has passed. Pick a later one.');
		}

		return '';
	}

	/**
	 * Asks the store's own code whether a change may be saved (event onConfigboxCheckRecommendationChange).
	 * It adds to $issues: field, label, message.
	 *
	 * @param string $change status, assign, deadline, note, create, vendor-revise, vendor-send, vendor-keep
	 * @param object|null $rec The recommendation before the change, null for a new one
	 * @param array $data What is about to be saved
	 * @param array[] $issues Problems found already
	 * @throws KenedoValidationException
	 */
	protected static function checkChange($change, $rec, array $data, array $issues = array()) {

		KenedoObserver::triggerEvent('onConfigboxCheckRecommendationChange', array(&$issues, $change, $rec, $data));

		if ($issues) {
			throw new KenedoValidationException('', $issues);
		}
	}

	/**
	 * @param object $rec
	 * @param string $deadline
	 */
	protected static function writeDeadline($rec, $deadline) {

		$deadline = trim((string) $deadline);
		$problem = self::getDeadlineProblem($deadline, (string) $rec->deadline);

		if ($problem !== '') {
			throw self::refuse('deadline', $problem);
		}

		if ((string) $rec->deadline === $deadline) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__configbox_chat_recommendations` SET `deadline` = :d, `last_reminded_at` = NULL, `updated_at` = :now WHERE `id` = :id",
			array('d' => ($deadline !== '') ? $deadline : null, 'now' => KenedoTimeHelper::nowUtc(), 'id' => (int) $rec->id));
		$db->query();

		self::addHistory($rec->id, 'deadline', $rec->deadline, ($deadline !== '') ? $deadline : null, '');
	}

	/**
	 * Adds a note to the thread.
	 *
	 * @param int $id
	 * @param string $text
	 * @return object The note row
	 */
	public static function addNote($id, $text) {

		$rec = self::requireRecommendation($id);

		if (!self::mayWork($rec)) {
			throw new KenedoValidationException(KText::_('RECOMMENDATION_NOTE_NOT_YOURS', 'You cannot add notes to this recommendation.'));
		}

		$text = trim((string) $text);

		if ($text === '') {
			throw self::refuse('note', KText::_('RECOMMENDATION_NOTE_EMPTY', 'Write the note first.'));
		}

		self::checkChange('note', $rec, array('note' => $text));

		$userId = self::getCurrentUserId();
		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("
		INSERT INTO `#__configbox_chat_recommendation_notes` (`recommendation_id`, `user_id`, `user_name`, `note`, `created_at`)
		VALUES (:id, :u, :n, :note, :now)", array('id' => (int) $rec->id, 'u' => $userId, 'n' => self::getUserName($userId), 'note' => $text, 'now' => KenedoTimeHelper::nowUtc()));
		$db->query();

		$noteId = (int) $db->insertid();

		$db->setPreparedQuery("UPDATE `#__configbox_chat_recommendations` SET `updated_at` = :now WHERE `id` = :id", array('now' => KenedoTimeHelper::nowUtc(), 'id' => (int) $rec->id));
		$db->query();

		$db->setPreparedQuery("SELECT * FROM `#__configbox_chat_recommendation_notes` WHERE `id` = :id", array('id' => $noteId));

		return $db->loadObject();
	}

	/**
	 * A recommendation a person writes - it behaves exactly like one from the analysis.
	 *
	 * @param array $data title, body, stakeholder, effect (1-5), effort (1-5), severity (low|medium|high),
	 *                    evidence_notes, assigned_to_id, deadline
	 * @return object
	 * @throws KenedoValidationException
	 */
	public static function create(array $data) {

		if (!self::mayCreate()) {
			throw new KenedoValidationException(KText::_('RECOMMENDATION_CREATE_NOT_YOURS', 'You cannot add recommendations.'));
		}

		$title = trim(isset($data['title']) ? (string) $data['title'] : '');
		$audience = isset($data['stakeholder']) ? (string) $data['stakeholder'] : '';
		$issues = array();

		if ($title === '') {
			$issues[] = array('field' => 'title', 'label' => '', 'message' => KText::_('RECOMMENDATION_CREATE_TITLE_MISSING', 'Give it a title.'));
		}

		$audiences = array_merge(self::AUDIENCES, array(self::AUDIENCE_VENDOR));

		if (!in_array($audience, $audiences, true)) {
			$issues[] = array('field' => 'stakeholder', 'label' => '', 'message' => KText::_('RECOMMENDATION_CREATE_AUDIENCE_MISSING', 'Choose who it is for.'));
		}

		// A recipient in direct mode writes for their own audiences.
		if (!self::isAdmin() && !self::isSupervisor() && !in_array($audience, self::getAudiencesOf(self::getCurrentUserId()), true)) {
			$issues[] = array('field' => 'stakeholder', 'label' => '', 'message' => KText::_('RECOMMENDATION_CREATE_AUDIENCE_NOT_YOURS', 'You can add recommendations for your own groups only.'));
		}

		// The person and the deadline, too, before anything is written: refused after the insert, the
		// recommendation would be there and a second try would add it twice.
		if (!empty($data['assigned_to_id'])) {
			$account = ConfigboxBackOfficeAccounts::getAccount((int) $data['assigned_to_id']);
			if (!$account || $account->blocked) {
				$issues[] = array('field' => 'assigned_to_id', 'label' => '', 'message' => KText::_('RECOMMENDATION_ASSIGN_UNKNOWN', 'That account does not exist or is blocked.'));
			}
		}

		$problem = self::getDeadlineProblem(isset($data['deadline']) ? (string) $data['deadline'] : '');

		if ($problem !== '') {
			$issues[] = array('field' => 'deadline', 'label' => '', 'message' => $problem);
		}

		self::checkChange('create', null, $data, $issues);

		$effect = isset($data['effect']) ? max(1, min(5, (int) $data['effect'])) : 3;
		$effort = isset($data['effort']) ? max(1, min(5, (int) $data['effort'])) : 3;
		$severity = (isset($data['severity']) && in_array($data['severity'], array('low', 'medium', 'high'), true)) ? $data['severity'] : null;
		$userId = self::getCurrentUserId();
		$now = KenedoTimeHelper::nowUtc();

		$rec = new stdClass();
		$rec->stakeholder = $audience;
		$rec->title = mb_substr($title, 0, 255);
		$rec->body = (isset($data['body']) && trim((string) $data['body']) !== '') ? trim((string) $data['body']) : null;
		$rec->evidence_notes = (isset($data['evidence_notes']) && trim((string) $data['evidence_notes']) !== '') ? trim((string) $data['evidence_notes']) : null;
		$rec->severity = $severity;
		$rec->effect = $effect;
		$rec->effort = $effort;
		$rec->ratio = round($effect / $effort, 2);
		$rec->blocks_purchase = !empty($data['blocks_purchase']) ? '1' : '0';
		$rec->status = self::STATUS_OPEN;
		$rec->status_source = 'admin';
		$rec->status_changed_at = $now;
		$rec->occurrences = 1;
		$rec->first_seen_at = $now;
		$rec->created_at = $now;
		$rec->updated_at = $now;
		$rec->source = 'human';
		$rec->created_by_id = $userId ?: null;
		$rec->created_by_name = self::getUserName($userId);

		if ($audience === self::AUDIENCE_VENDOR && !ConfigboxChatVendorRelayHelper::isEnabled()) {
			$rec->vendor_review = self::VENDOR_PENDING;
		}

		$db = KenedoPlatform::getDb();
		$db->insertObject('#__configbox_chat_recommendations', $rec, 'id');

		self::addHistory($rec->id, 'created', null, self::STATUS_OPEN, '');

		$deadline = isset($data['deadline']) ? (string) $data['deadline'] : null;

		if (!empty($data['assigned_to_id'])) {
			self::assign($rec->id, (int) $data['assigned_to_id'], $deadline);
		}
		elseif ($deadline !== null && $deadline !== '') {
			self::writeDeadline(self::getRecommendation($rec->id), $deadline);
		}

		$after = self::getRecommendation($rec->id);
		self::emitWebhook(null, $after, 'created');

		return $after;
	}

	/**
	 * The reconciler reopens a completed recommendation when visitors hit it again.
	 *
	 * @param int $id
	 * @param string $note
	 */
	public static function reopenFromEvidence($id, $note) {

		$rec = self::getRecommendation($id);

		if (!$rec || $rec->status !== self::STATUS_COMPLETED) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::nowUtc();

		$db->setPreparedQuery("
		UPDATE `#__configbox_chat_recommendations` SET
			`status` = 'open', `status_note` = :note, `status_changed_at` = :now, `status_source` = 'reconciler', `reopened_at` = :now2, `updated_at` = :now3
		WHERE `id` = :id", array('note' => $note, 'now' => $now, 'now2' => $now, 'now3' => $now, 'id' => (int) $id));
		$db->query();

		self::addHistory($id, 'status', self::STATUS_COMPLETED, self::STATUS_OPEN, $note, 0, '');

		$after = self::getRecommendation($id);
		self::emitWebhook($rec, $after, 'status');
	}

	/**
	 * Writes a history row.
	 *
	 * @param int $id
	 * @param string $event status|assigned|deadline|created|vendor_sent|vendor_dismissed|edited
	 * @param string|null $from
	 * @param string|null $to
	 * @param string $note
	 * @param int|null $userId null: the current user
	 * @param string|null $userName
	 */
	public static function addHistory($id, $event, $from, $to, $note = '', $userId = null, $userName = null) {

		$userId = ($userId === null) ? self::getCurrentUserId() : (int) $userId;
		$userName = ($userName === null) ? self::getUserName($userId) : (string) $userName;

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
		INSERT INTO `#__configbox_chat_recommendation_history` (`recommendation_id`, `user_id`, `user_name`, `event`, `from_value`, `to_value`, `note`, `created_at`)
		VALUES (:id, :u, :n, :event, :from, :to, :note, :now)", array(
			'id' => (int) $id,
			'u' => (int) $userId,
			'n' => (string) $userName,
			'event' => (string) $event,
			'from' => ($from !== null && $from !== '') ? mb_substr((string) $from, 0, 255) : null,
			'to' => ($to !== null && $to !== '') ? mb_substr((string) $to, 0, 255) : null,
			'note' => (trim((string) $note) !== '') ? trim((string) $note) : null,
			'now' => KenedoTimeHelper::nowUtc(),
		));
		$db->query();
	}

	/**
	 * What an API write changed, put through the workflow: history, e-mails, webhook. The write itself
	 * was stored by the model; this does what the back office does on top.
	 *
	 * @param object|null $before
	 * @param int $id
	 */
	public static function afterApiStore($before, $id) {

		$after = self::getRecommendation($id);

		if (!$after) {
			return;
		}

		if ($before === null) {
			self::addHistory($id, 'created', null, (string) $after->status, '');
			self::emitWebhook(null, $after, 'created');
			return;
		}

		if ((string) $before->status !== (string) $after->status) {
			self::addHistory($id, 'status', $before->status, $after->status, (string) $after->status_note);
			self::afterStatusChange($before, $after, (string) $after->status_note);
		}

		if ((int) $before->assigned_to_id !== (int) $after->assigned_to_id) {

			$name = $after->assigned_to_id ? self::getUserName((int) $after->assigned_to_id) : '';

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__configbox_chat_recommendations` SET `assigned_to_name` = :n, `last_reminded_at` = NULL WHERE `id` = :id", array('n' => $name, 'id' => (int) $id));
			$db->query();

			self::addHistory($id, 'assigned', (string) $before->assigned_to_name, $name, '');

			if ($after->assigned_to_id && (int) $after->assigned_to_id !== self::getCurrentUserId()) {
				self::mailAssigned(self::getRecommendation($id), '');
			}
		}

		if ((string) $before->deadline !== (string) $after->deadline) {
			self::addHistory($id, 'deadline', $before->deadline, $after->deadline, '');
		}
	}

	/**
	 * Tells who needs to know about a status change, and the webhook.
	 *
	 * @param object $before
	 * @param object $after
	 * @param string $note
	 */
	protected static function afterStatusChange($before, $after, $note) {

		$actor = self::getCurrentUserId();

		if ($after->status === self::STATUS_REVIEW) {
			// The supervisor - else who created it by hand.
			$to = self::isSupervised() ? self::getSupervisorId() : (int) $after->created_by_id;
			if ($to && $to !== $actor) {
				self::mailReadyForReview($after, $to, $note);
			}
		}

		if ($after->status === self::STATUS_COMPLETED) {
			$told = array();
			foreach (array((int) $after->created_by_id, self::isSupervised() ? self::getSupervisorId() : 0, (int) $after->assigned_to_id) as $to) {
				if ($to && $to !== $actor && !in_array($to, $told, true)) {
					self::mailCompleted($after, $to, $note);
					$told[] = $to;
				}
			}
		}

		// Sent back from review: the assignee hears why.
		if ($before->status === self::STATUS_REVIEW && in_array($after->status, array(self::STATUS_IN_PROGRESS, self::STATUS_OPEN), true)) {
			$to = (int) $after->assigned_to_id;
			if ($to && $to !== $actor) {
				self::mailSentBack($after, $to, $note);
			}
		}

		self::emitWebhook($before, $after, 'status');
	}

	/**
	 * recommendation.status_changed (and .assigned, .created) - fail-soft.
	 *
	 * @param object|null $before
	 * @param object $after
	 * @param string $what status|assigned|created
	 */
	protected static function emitWebhook($before, $after, $what) {

		try {

			$event = ($what === 'created') ? ConfigboxWebhookEvents::RECOMMENDATION_CREATED
				: (($what === 'assigned') ? ConfigboxWebhookEvents::RECOMMENDATION_ASSIGNED : ConfigboxWebhookEvents::RECOMMENDATION_STATUS_CHANGED);

			$changes = array();

			if ($before !== null && $what === 'status') {
				$changes['status'] = array((string) $before->status, (string) $after->status);
			}

			if ($before !== null && $what === 'assigned') {
				$changes['assigned_to_id'] = array($before->assigned_to_id !== null ? (int) $before->assigned_to_id : null, $after->assigned_to_id !== null ? (int) $after->assigned_to_id : null);
			}

			ConfigboxWebhookEvents::emit($event, (int) $after->id, $changes, array('by' => self::getUserName(self::getCurrentUserId())), $what.':'.microtime(true));
		}
		catch (Throwable $e) {
			KLog::log('Recommendations: the webhook for #'.(int) $after->id.' failed: '.$e->getMessage(), 'error');
		}
	}

	/**
	 * @param int $id
	 * @return object
	 * @throws KenedoNotFoundException|KenedoValidationException
	 */
	protected static function requireRecommendation($id) {

		$rec = self::getRecommendation($id);

		if (!$rec) {
			throw new KenedoNotFoundException(KText::_('RECOMMENDATION_NOT_FOUND', 'This recommendation does not exist.'));
		}

		if (!self::maySee($rec)) {
			throw new KenedoValidationException(KText::_('RECOMMENDATION_NOT_YOURS', 'This recommendation is not yours to see.'));
		}

		return $rec;
	}

	// ================================================================================================
	// The software vendor
	// ================================================================================================

	/**
	 * Edits what goes to the software vendor: title, text, the question that sums it up, and the
	 * visitor quotes - each kept, changed (a name taken out) or removed. Stored on the recommendation
	 * itself, so whatever sends it later - by hand or the automatic relay - sends the reviewed text.
	 *
	 * @param int $id
	 * @param array $data title, body, customer_question, quotes (evidence id => text; '' removes the quote)
	 * @return object
	 */
	public static function reviseForVendor($id, array $data) {

		$rec = self::requireRecommendation($id);

		if ($rec->stakeholder !== self::AUDIENCE_VENDOR || !self::mayManage($rec)) {
			throw new KenedoValidationException(KText::_('RECOMMENDATION_VENDOR_NOT_YOURS', 'You cannot change what goes to the software vendor.'));
		}

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::nowUtc();
		$title = isset($data['title']) ? trim((string) $data['title']) : (string) $rec->title;

		if ($title === '') {
			throw self::refuse('title', KText::_('RECOMMENDATION_CREATE_TITLE_MISSING', 'Give it a title.'));
		}

		self::checkChange('vendor-revise', $rec, $data);

		$texts = array(
			'title' => mb_substr($title, 0, 255),
			'body' => isset($data['body']) ? ((trim((string) $data['body']) !== '') ? (string) $data['body'] : null) : $rec->body,
			'customer_question' => isset($data['customer_question']) ? ((trim((string) $data['customer_question']) !== '') ? mb_substr((string) $data['customer_question'], 0, 500) : null) : $rec->customer_question,
		);

		$textChanged = false;
		foreach ($texts as $key => $value) {
			// A browser sends line breaks its own way: no change.
			if (trim(str_replace("\r\n", "\n", (string) $value)) !== trim(str_replace("\r\n", "\n", (string) $rec->$key))) {
				$textChanged = true;
			}
		}

		if ($textChanged) {
			$db->setPreparedQuery("
			UPDATE `#__configbox_chat_recommendations` SET `title` = :t, `body` = :b, `customer_question` = :q, `updated_at` = :now WHERE `id` = :id", array(
				't' => $texts['title'],
				'b' => $texts['body'],
				'q' => $texts['customer_question'],
				'now' => $now,
				'id' => (int) $rec->id,
			));
			$db->query();
		}

		$changedQuotes = 0;

		if (isset($data['quotes']) && is_array($data['quotes'])) {

			$db->setPreparedQuery("SELECT `id`, `quote` FROM `#__configbox_chat_recommendation_evidence` WHERE `recommendation_id` = :id", array('id' => (int) $rec->id));
			$existing = array();
			foreach ((array) $db->loadObjectList() as $row) {
				$existing[(int) $row->id] = $row->quote;
			}

			foreach ($data['quotes'] as $evidenceId => $text) {

				$evidenceId = (int) $evidenceId;
				$text = trim((string) $text);

				if (!array_key_exists($evidenceId, $existing) || (string) $existing[$evidenceId] === $text) {
					continue;
				}

				$db->setPreparedQuery("UPDATE `#__configbox_chat_recommendation_evidence` SET `quote` = :q, `redacted_at` = :now WHERE `id` = :id AND `recommendation_id` = :rid",
					array('q' => ($text !== '') ? $text : null, 'now' => $now, 'id' => $evidenceId, 'rid' => (int) $rec->id));
				$db->query();
				$changedQuotes++;
			}
		}

		// Saved without a change: nothing for the history.
		if (!$textChanged && !$changedQuotes) {
			return $rec;
		}

		if (!$textChanged) {
			$db->setPreparedQuery("UPDATE `#__configbox_chat_recommendations` SET `updated_at` = :now WHERE `id` = :id", array('now' => $now, 'id' => (int) $rec->id));
			$db->query();
		}

		self::addHistory($rec->id, 'edited', null, null, $changedQuotes ? sprintf(KText::_('RECOMMENDATION_HISTORY_QUOTES_EDITED', '%s visitor quotes changed or removed for the software vendor.'), $changedQuotes) : '');

		return self::getRecommendation($rec->id);
	}

	/**
	 * Sends one recommendation to the software vendor, by hand - the reviewed text, now.
	 *
	 * @param int $id
	 * @return array{ok: bool, hubId: int|null, message: string, rec: object}
	 */
	public static function sendToVendor($id) {

		$rec = self::requireRecommendation($id);

		if ($rec->stakeholder !== self::AUDIENCE_VENDOR || !self::mayManage($rec)) {
			throw new KenedoValidationException(KText::_('RECOMMENDATION_VENDOR_NOT_YOURS', 'You cannot change what goes to the software vendor.'));
		}

		self::checkChange('vendor-send', $rec, array());

		$result = ConfigboxRecommendationVendorSend::sendOne((int) $rec->id);

		if ($result['ok']) {
			self::markSentToVendor($rec, $result['hubId']);
		}

		$result['rec'] = self::getRecommendation($rec->id);

		return $result;
	}

	/**
	 * Notes that one reached the software vendor. Completed here: the store's part is done with that.
	 * `updated_at` is left alone, so the relay does not count this change as one to send again.
	 *
	 * @param object $rec As it was before
	 * @param int|null $hubId The vendor's number for it
	 */
	protected static function markSentToVendor($rec, $hubId) {

		$db = KenedoPlatform::getDb();
		$userId = self::getCurrentUserId();
		$now = KenedoTimeHelper::nowUtc();

		$db->setPreparedQuery("
		UPDATE `#__configbox_chat_recommendations` SET
			`vendor_review` = 'sent', `vendor_reviewed_by_id` = :u, `vendor_reviewed_by_name` = :n, `vendor_reviewed_at` = :now,
			`status` = 'completed', `status_changed_at` = :now2, `status_source` = 'admin'
		WHERE `id` = :id", array('u' => $userId ?: null, 'n' => self::getUserName($userId), 'now' => $now, 'now2' => $now, 'id' => (int) $rec->id));
		$db->query();

		self::addHistory($rec->id, 'vendor_sent', null, ($hubId !== null) ? '#'.$hubId : null, '');

		if ($rec->status !== self::STATUS_COMPLETED) {
			self::addHistory($rec->id, 'status', $rec->status, self::STATUS_COMPLETED, '');
		}
	}

	/**
	 * Sends several to the software vendor - in as few requests as they fit in, not one each, so the limits
	 * of the vendor's hub are not in the way (ConfigboxRecommendationVendorSend::sendMany()). Each is checked
	 * and settled on its own: what is refused or could not be sent stays where it is.
	 *
	 * @param int[] $ids
	 * @return array{done: int[], failed: array<int, string>} failed: id => why
	 */
	public static function sendManyToVendor(array $ids) {

		$ready = array();
		$result = array('done' => array(), 'failed' => array());

		foreach ($ids as $id) {
			try {
				$rec = self::requireRecommendation($id);
				if ($rec->stakeholder !== self::AUDIENCE_VENDOR || !self::mayManage($rec)) {
					throw new KenedoValidationException(KText::_('RECOMMENDATION_VENDOR_NOT_YOURS', 'You cannot change what goes to the software vendor.'));
				}
				if (!self::awaitsVendorReview($rec)) {
					throw new KenedoValidationException(KText::_('RECOMMENDATION_VENDOR_NOT_WAITING', 'It does not wait to be sent any more.'));
				}
				self::checkChange('vendor-send', $rec, array());
				$ready[(int) $rec->id] = $rec;
			}
			catch (KenedoValidationException $e) {
				$result['failed'][(int) $id] = self::getProblemText($e);
			}
			catch (KenedoNotFoundException $e) {
				$result['failed'][(int) $id] = $e->getMessage();
			}
		}

		if ($ready) {

			$sending = ConfigboxRecommendationVendorSend::sendMany(array_keys($ready));

			foreach ($sending['sent'] as $id => $hubId) {
				self::markSentToVendor($ready[$id], $hubId);
				$result['done'][] = $id;
			}

			$result['failed'] += $sending['failed'];
		}

		return $result;
	}

	/**
	 * Dismisses several with one reason - or keeps several from the software vendor. Each is checked on its own:
	 * what may not be dismissed stays as it is.
	 *
	 * @param int[] $ids
	 * @param string $reason
	 * @param bool $fromVendor true: keepFromVendor(), false: the status dismissed
	 * @return array{done: int[], failed: array<int, string>} failed: id => why
	 * @throws KenedoValidationException without a reason
	 */
	public static function dismissMany(array $ids, $reason, $fromVendor = false) {

		if (trim((string) $reason) === '') {
			throw self::refuse('note', $fromVendor
				? KText::_('RECOMMENDATION_KEEP_NEEDS_REASON', 'Say why it stays here.')
				: KText::_('RECOMMENDATION_DISMISS_NEEDS_REASON', 'Say why it is dismissed.'));
		}

		$result = array('done' => array(), 'failed' => array());

		foreach ($ids as $id) {
			try {
				if ($fromVendor) {
					self::keepFromVendor($id, $reason);
				}
				else {
					self::setStatus($id, self::STATUS_DISMISSED, $reason);
				}
				$result['done'][] = (int) $id;
			}
			catch (KenedoValidationException $e) {
				$result['failed'][(int) $id] = self::getProblemText($e);
			}
			catch (KenedoNotFoundException $e) {
				$result['failed'][(int) $id] = $e->getMessage();
			}
		}

		return $result;
	}

	/**
	 * @param KenedoValidationException $e
	 * @return string What is wrong, in one line
	 */
	protected static function getProblemText(KenedoValidationException $e) {
		$messages = array_filter(array_column($e->getIssues(), 'message'));
		return $messages ? implode(' ', $messages) : $e->getMessage();
	}

	/**
	 * Keeps one from the software vendor: dismissed with a reason, and stamped as settled for the relay,
	 * so turning the automatic relay on later does not send it after all (unless visitors bring new
	 * evidence for it - then it is a changed recommendation).
	 *
	 * @param int $id
	 * @param string $reason
	 * @return object
	 */
	public static function keepFromVendor($id, $reason) {

		$rec = self::requireRecommendation($id);

		if ($rec->stakeholder !== self::AUDIENCE_VENDOR || !self::mayManage($rec)) {
			throw new KenedoValidationException(KText::_('RECOMMENDATION_VENDOR_NOT_YOURS', 'You cannot change what goes to the software vendor.'));
		}

		if (trim((string) $reason) === '') {
			throw self::refuse('note', KText::_('RECOMMENDATION_KEEP_NEEDS_REASON', 'Say why it stays here.'));
		}

		self::checkChange('vendor-keep', $rec, array('note' => (string) $reason));

		$after = self::setStatus($rec->id, self::STATUS_DISMISSED, $reason, 'admin', true);

		$userId = self::getCurrentUserId();
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
		UPDATE `#__configbox_chat_recommendations` SET
			`vendor_review` = 'dismissed', `vendor_reviewed_by_id` = :u, `vendor_reviewed_by_name` = :n, `vendor_reviewed_at` = :now, `relayed_at` = `updated_at`
		WHERE `id` = :id", array('u' => $userId ?: null, 'n' => self::getUserName($userId), 'now' => KenedoTimeHelper::nowUtc(), 'id' => (int) $after->id));
		$db->query();

		self::addHistory($rec->id, 'vendor_dismissed', null, null, $reason);

		return self::getRecommendation($rec->id);
	}

	// ================================================================================================
	// E-mails
	// ================================================================================================

	/**
	 * @param int $id
	 * @return string The back office's address of the recommendation
	 */
	public static function getItemUrl($id) {
		return ConfigboxApprovals::getBackOfficeUrl('index.php?option=com_configbox&controller=adminchatrecommendations&rec='.(int) $id);
	}

	/**
	 * One e-mail to one account, in their language and zone, in the store's frame.
	 *
	 * @param int $userId
	 * @param string $kind assigned|review|overdue|completed|sent_back|new
	 * @param callable $build function(object $recipient): array{0: string subject, 1: string[] lines}
	 * @return bool
	 */
	protected static function mailTo($userId, $kind, $build) {

		$recipient = ConfigboxBackOfficeAccounts::getRecipient($userId);

		if (!$recipient || $recipient->email === '') {
			return false;
		}

		$sent = ConfigboxApprovalRecipients::notify('recommendation_'.$kind, function($recipient) use ($build, $kind) {

			list($subject, $lines) = $build($recipient);

			$shopData = ConfigboxStoreHelper::getStoreRecord();
			$fromEmail = ($shopData && !empty($shopData->shopemailsales)) ? $shopData->shopemailsales : KenedoPlatform::p()->getMailerFromEmail();
			$fromName = ($shopData && !empty($shopData->shopname)) ? $shopData->shopname : KenedoPlatform::p()->getMailerFromName();
			$body = implode("\n", $lines);
			$ok = false;

			if (empty($fromEmail)) {
				KLog::log('This site has no sender address configured - the recommendation e-mail "'.$subject.'" was not sent.', 'error');
			}
			else {
				try {
					$ok = (bool) KenedoPlatform::p()->sendEmail($fromEmail, $fromName, $recipient->email, $subject, ConfigboxMailHelper::frameText($body), true);
				}
				catch (Exception $e) {
					KLog::log('The recommendation e-mail "'.$subject.'" to '.$recipient->email.' failed: '.$e->getMessage(), 'error');
				}
			}

			self::$dispatched[] = array('to' => $recipient->email, 'subject' => $subject, 'body' => $body, 'kind' => $kind, 'sent' => $ok);

			return $ok;

		}, array($recipient));

		return $sent > 0;
	}

	/**
	 * The lines every e-mail about one recommendation carries.
	 *
	 * @param object $rec
	 * @return string[]
	 */
	protected static function getItemLines($rec) {

		$audiences = self::getAudienceLabels();
		$lines = array(
			'"'.$rec->title.'"',
			KText::_('RECOMMENDATION_MAIL_FOR', 'For').': '.(isset($audiences[$rec->stakeholder]) ? $audiences[$rec->stakeholder] : $rec->stakeholder),
			KText::_('RECOMMENDATION_MAIL_STATUS', 'Status').': '.self::getStatusLabel($rec->status),
		);

		if (!empty($rec->deadline)) {
			$lines[] = KText::_('RECOMMENDATION_MAIL_DEADLINE', 'Deadline').': '.KenedoTimeHelper::getFormattedOnly($rec->deadline.' 12:00:00', 'date');
		}

		if ($rec->body) {
			$lines[] = '';
			$lines[] = mb_strimwidth(trim(strip_tags((string) $rec->body)), 0, 600, '…');
		}

		$url = self::getItemUrl($rec->id);

		if ($url !== '') {
			$lines[] = '';
			$lines[] = KText::_('RECOMMENDATION_MAIL_OPEN', 'Open it in the back office:');
			$lines[] = $url;
		}

		return $lines;
	}

	protected static function mailAssigned($rec, $note) {
		return self::mailTo((int) $rec->assigned_to_id, 'assigned', function($recipient) use ($rec, $note) {
			$by = self::getUserName(self::getCurrentUserId());
			$lines = array(
				sprintf(KText::_('RECOMMENDATION_MAIL_ASSIGNED_INTRO', '%s handed a recommendation from your website\'s visitors to you.'), ($by !== '' ? $by : KText::_('RECOMMENDATION_MAIL_SOMEBODY', 'Somebody'))),
				'',
			);
			if (trim($note) !== '') {
				$lines[] = KText::_('RECOMMENDATION_MAIL_NOTE', 'Note').': '.$note;
				$lines[] = '';
			}
			$lines = array_merge($lines, self::getItemLines($rec), array('', KText::_('RECOMMENDATION_MAIL_ASSIGNED_WHAT', 'Set it to In progress when you start, add notes as you go, and set it to Ready for review when you are done.')));
			return array(sprintf(KText::_('RECOMMENDATION_MAIL_ASSIGNED_SUBJECT', 'For you: %s'), $rec->title), $lines);
		});
	}

	protected static function mailReadyForReview($rec, $to, $note) {
		return self::mailTo($to, 'review', function($recipient) use ($rec, $note) {
			$by = self::getUserName(self::getCurrentUserId());
			$lines = array(sprintf(KText::_('RECOMMENDATION_MAIL_REVIEW_INTRO', '%s finished a recommendation and asks you to review it.'), ($by !== '' ? $by : KText::_('RECOMMENDATION_MAIL_SOMEBODY', 'Somebody'))), '');
			if (trim($note) !== '') {
				$lines[] = KText::_('RECOMMENDATION_MAIL_NOTE', 'Note').': '.$note;
				$lines[] = '';
			}
			$lines = array_merge($lines, self::getItemLines($rec), array('', KText::_('RECOMMENDATION_MAIL_REVIEW_WHAT', 'Set it to Completed if it is done, or send it back with a note.')));
			return array(sprintf(KText::_('RECOMMENDATION_MAIL_REVIEW_SUBJECT', 'Ready for review: %s'), $rec->title), $lines);
		});
	}

	protected static function mailCompleted($rec, $to, $note) {
		return self::mailTo($to, 'completed', function($recipient) use ($rec, $note) {
			$by = self::getUserName(self::getCurrentUserId());
			$lines = array(sprintf(KText::_('RECOMMENDATION_MAIL_COMPLETED_INTRO', '%s marked a recommendation as completed.'), ($by !== '' ? $by : KText::_('RECOMMENDATION_MAIL_SOMEBODY', 'Somebody'))), '');
			if (trim($note) !== '') {
				$lines[] = KText::_('RECOMMENDATION_MAIL_NOTE', 'Note').': '.$note;
				$lines[] = '';
			}
			return array(sprintf(KText::_('RECOMMENDATION_MAIL_COMPLETED_SUBJECT', 'Completed: %s'), $rec->title), array_merge($lines, self::getItemLines($rec)));
		});
	}

	protected static function mailSentBack($rec, $to, $note) {
		return self::mailTo($to, 'sent_back', function($recipient) use ($rec, $note) {
			$by = self::getUserName(self::getCurrentUserId());
			$lines = array(sprintf(KText::_('RECOMMENDATION_MAIL_SENT_BACK_INTRO', '%s sent a recommendation back to you.'), ($by !== '' ? $by : KText::_('RECOMMENDATION_MAIL_SOMEBODY', 'Somebody'))), '');
			if (trim($note) !== '') {
				$lines[] = KText::_('RECOMMENDATION_MAIL_NOTE', 'Note').': '.$note;
				$lines[] = '';
			}
			return array(sprintf(KText::_('RECOMMENDATION_MAIL_SENT_BACK_SUBJECT', 'Sent back to you: %s'), $rec->title), array_merge($lines, self::getItemLines($rec)));
		});
	}

	// ================================================================================================
	// The daily reminders
	// ================================================================================================

	/**
	 * Once a day: each assignee hears about their overdue items (one e-mail per person), the
	 * supervisor about everybody's overdue items and the new ones waiting for them, and in direct mode
	 * each audience's recipients about new unassigned ones. The scheduled job of its own,
	 * ConfigboxScheduledJobsHelper::JOB_RECOMMENDATION_REMINDERS (hourly, with or without the AI
	 * assistant), and the end of every analysis sweep call it - an item is reminded of at most once a
	 * day (`last_reminded_at`), so hourly runs from both send one e-mail a day.
	 *
	 * @param string|null $today Y-m-d (tests), null for today in the store's zone
	 * @return array{assignees: int, supervisor: int, digest: int}
	 */
	public static function sendReminders($today = null) {

		$today = ($today === null) ? self::today() : (string) $today;
		$result = array('assignees' => 0, 'supervisor' => 0, 'digest' => 0);
		$db = KenedoPlatform::getDb();
		$dayStart = $today.' 00:00:00';

		// 1. Assignees: their overdue items not reminded of today.
		$db->setPreparedQuery("
		SELECT * FROM `#__configbox_chat_recommendations`
		WHERE `status` IN (:statuses) AND `deadline` IS NOT NULL AND `deadline` < :today AND `assigned_to_id` IS NOT NULL
			AND (`last_reminded_at` IS NULL OR `last_reminded_at` < :dayStart)
		ORDER BY `deadline` ASC", array('statuses' => self::ACTIVE_STATUSES, 'today' => $today, 'dayStart' => $dayStart));

		$byAssignee = array();
		$overdue = (array) $db->loadObjectList();

		foreach ($overdue as $rec) {
			$byAssignee[(int) $rec->assigned_to_id][] = $rec;
		}

		foreach ($byAssignee as $userId => $items) {
			if (self::mailOverdue($userId, $items, false)) {
				$result['assignees']++;
			}
		}

		// 2. The supervisor: everybody's overdue items (the same ones), in one e-mail.
		if (self::isSupervised() && $overdue) {
			if (self::mailOverdue(self::getSupervisorId(), $overdue, true)) {
				$result['supervisor']++;
			}
		}

		if ($overdue) {
			$ids = array();
			foreach ($overdue as $rec) {
				$ids[] = (int) $rec->id;
			}
			$db->setPreparedQuery("UPDATE `#__configbox_chat_recommendations` SET `last_reminded_at` = ? WHERE `id` IN (?)", array(KenedoTimeHelper::nowUtc(), $ids));
			$db->query();
		}

		// 3. New ones since the last digest - once a day.
		$last = (string) ConfigboxSystemVars::getVar(self::DIGEST_VAR);

		if ($last === '' || substr($last, 0, 10) < $today) {
			$result['digest'] = self::sendDigest($last);
			ConfigboxSystemVars::setVar(self::DIGEST_VAR, KenedoTimeHelper::nowUtc());
		}

		return $result;
	}

	/**
	 * @param int $userId
	 * @param object[] $items
	 * @param bool $forSupervisor
	 * @return bool
	 */
	protected static function mailOverdue($userId, array $items, $forSupervisor) {

		return self::mailTo($userId, 'overdue', function($recipient) use ($items, $forSupervisor) {

			$lines = array(
				$forSupervisor
					? sprintf(KText::_('RECOMMENDATION_MAIL_OVERDUE_SUPERVISOR_INTRO', '%s recommendations are past their deadline.'), count($items))
					: sprintf(KText::_('RECOMMENDATION_MAIL_OVERDUE_INTRO', '%s of your recommendations are past their deadline.'), count($items)),
				'',
			);

			foreach ($items as $rec) {
				$lines[] = '- "'.$rec->title.'" - '.KText::_('RECOMMENDATION_MAIL_DEADLINE', 'Deadline').' '.KenedoTimeHelper::getFormattedOnly($rec->deadline.' 12:00:00', 'date')
					.($forSupervisor && $rec->assigned_to_name !== '' ? ' ('.$rec->assigned_to_name.')' : '');
				$url = self::getItemUrl($rec->id);
				if ($url !== '') {
					$lines[] = '  '.$url;
				}
			}

			$lines[] = '';
			$lines[] = $forSupervisor
				? KText::_('RECOMMENDATION_MAIL_OVERDUE_SUPERVISOR_WHAT', 'Ask the people working on them, move the deadline, or hand them to somebody else.')
				: KText::_('RECOMMENDATION_MAIL_OVERDUE_WHAT', 'Finish them, or add a note and ask for a new deadline.');

			return array(sprintf(KText::_('RECOMMENDATION_MAIL_OVERDUE_SUBJECT', 'Past their deadline: %s recommendations'), count($items)), $lines);
		});
	}

	/**
	 * The new recommendations since $since: to the supervisor, or per audience to its recipients.
	 *
	 * @param string $since UTC; '' for the last day
	 * @return int E-mails sent
	 */
	protected static function sendDigest($since) {

		$since = ($since !== '') ? $since : gmdate('Y-m-d H:i:s', time() - 86400);
		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("
		SELECT * FROM `#__configbox_chat_recommendations`
		WHERE `created_at` >= :since AND `status` = 'open' AND `assigned_to_id` IS NULL AND `stakeholder` <> 'vendor'
		ORDER BY `ratio` DESC, `id` ASC", array('since' => $since));
		$fresh = (array) $db->loadObjectList();

		if (!$fresh) {
			return 0;
		}

		$sent = 0;
		$plan = array();

		if (self::isSupervised()) {
			$plan[self::getSupervisorId()] = $fresh;
		}
		else {
			foreach ($fresh as $rec) {
				foreach (self::getRecipientIds((string) $rec->stakeholder) as $userId) {
					$plan[$userId][] = $rec;
				}
			}
		}

		foreach ($plan as $userId => $items) {
			$ok = self::mailTo($userId, 'new', function($recipient) use ($items) {
				$lines = array(sprintf(KText::_('RECOMMENDATION_MAIL_NEW_INTRO', '%s new recommendations from the conversations with your website\'s visitors wait for you.'), count($items)), '');
				foreach ($items as $rec) {
					$lines[] = '- "'.$rec->title.'" - '.KText::_('RECOMMENDATION_MAIL_PAYOFF', 'Payoff').' '.number_format((float) $rec->ratio, 1).'x';
				}
				$url = ConfigboxApprovals::getBackOfficeUrl('index.php?option=com_configbox&controller=adminchatrecommendations');
				if ($url !== '') {
					$lines[] = '';
					$lines[] = KText::_('RECOMMENDATION_MAIL_NEW_WHAT', 'Hand them out, take them or dismiss them here:');
					$lines[] = $url;
				}
				return array(sprintf(KText::_('RECOMMENDATION_MAIL_NEW_SUBJECT', 'New recommendations: %s'), count($items)), $lines);
			});
			if ($ok) {
				$sent++;
			}
		}

		return $sent;
	}

	// ================================================================================================
	// From the e-mail contacts of before (3.8.290) and the permission
	// ================================================================================================

	/**
	 * The contacts of before (ai_contact_<audience>_email) become the audience's recipients: an address
	 * of an account becomes that account, others are dropped. The software vendor's contact is not
	 * converted. Does nothing once recipients exist. What happened is kept for a notice in Settings.
	 *
	 * @return array{converted: string[], dropped: string[]}
	 */
	public static function convertContactsToAccounts() {

		$result = array('converted' => array(), 'dropped' => array());

		if (trim((string) ConfigboxCommerce2Settings::get(self::SETTING_RECIPIENTS, '')) !== '') {
			return $result;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__configbox_config_ai` LIMIT 1");
		$row = $db->loadObject();

		if (!$row) {
			return $result;
		}

		$config = array();

		foreach (ConfigboxChatOutreachHelper::STAKEHOLDERS as $audience => $definition) {

			if (!in_array($audience, self::AUDIENCES, true)) {
				continue;
			}

			$key = 'ai_contact_'.$definition['settingSuffix'].'_email';
			$email = isset($row->$key) ? trim((string) $row->$key) : '';

			if ($email === '') {
				continue;
			}

			$userId = ConfigboxBackOfficeAccounts::findAccountIdByEmail($email);
			$account = $userId ? ConfigboxBackOfficeAccounts::getAccount($userId) : null;

			if ($account && !$account->blocked) {
				$config[$audience] = array('users' => array((int) $account->id));
				$result['converted'][] = $email;
			}
			else {
				$result['dropped'][] = $email;
				KLog::log('3.8.290: the recommendation contact "'.$email.'" ('.$audience.') belongs to no account of this website and was dropped.', 'warning');
			}
		}

		if ($config) {
			self::setRecipientConfig($config);
		}

		if ($result['converted'] || $result['dropped']) {
			ConfigboxSystemVars::setVar(self::NOTICE_VAR, json_encode($result));
		}

		return $result;
	}

	/** @return array{converted: string[], dropped: string[]} */
	public static function getConversionNotice() {
		$decoded = json_decode((string) ConfigboxSystemVars::getVar(self::NOTICE_VAR), true);
		return array(
			'converted' => (is_array($decoded) && isset($decoded['converted'])) ? (array) $decoded['converted'] : array(),
			'dropped' => (is_array($decoded) && isset($decoded['dropped'])) ? (array) $decoded['dropped'] : array(),
		);
	}

	public static function clearConversionNotice() {
		ConfigboxSystemVars::setVar(self::NOTICE_VAR, '');
	}

	/**
	 * Decides the permission "See all recommendations" - granted to nobody - where nobody decided it
	 * yet. Undecided, the platforms let every back-office user pass; before 3.8.290 only Super Users
	 * (WordPress: administrators) saw the recommendations, and that is what deciding keeps.
	 *
	 * @return bool Whether it was decided now
	 */
	public static function decidePermission() {

		$platform = KenedoPlatform::getName();

		if ($platform === 'joomla') {

			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `id`, `rules` FROM `#__assets` WHERE `name` = 'com_configbox' LIMIT 1");
			$asset = $db->loadObject();

			if (!$asset) {
				return false;
			}

			$rules = json_decode((string) $asset->rules);
			$rules = is_object($rules) ? $rules : new stdClass();
			$action = 'configbox.'.self::CAPABILITY;

			if (property_exists($rules, $action)) {
				return false;
			}

			$rules->$action = new stdClass();

			$db->setPreparedQuery("UPDATE `#__assets` SET `rules` = :rules WHERE `id` = :id", array('rules' => json_encode($rules), 'id' => (int) $asset->id));
			$db->query();

			return true;
		}

		if ($platform === 'wordpress' && function_exists('get_role')) {

			$capability = 'configbox_'.self::CAPABILITY;

			foreach (wp_roles()->roles as $role) {
				if (isset($role['capabilities'][$capability])) {
					return false;
				}
			}

			// Administrators pass anyway (manage_options); naming it on their role decides it.
			$administrator = get_role('administrator');
			if ($administrator) {
				$administrator->add_cap($capability, true);
				return true;
			}
		}

		// Magento: an ACL resource in the module (Rovexo_Cbx::recommendations) - nobody has a
		// resource before the store grants it, so nothing is to decide.
		return false;
	}

}
