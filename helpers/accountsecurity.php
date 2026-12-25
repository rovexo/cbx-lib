<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxAccountSecurity - the second sign-in step, passkeys and the "Account security" section.
 *
 * THE FACTORS ARE THE PLATFORM'S. An authenticator app, backup codes and passkeys are kept where the
 * host keeps them (Joomla: com_users' multi-factor authentication and plg_system_webauthn), reached
 * through the account security methods of KenedoPlatform (getSignInFactors(), checkSecondFactorCode(),
 * getPasskeySignInOptions() ...). A factor set up here is asked for by the host's login too, and one set
 * up there works here. This class adds what ConfigBox decides on its own:
 *
 *   who must      the store's setting per kind of account (staff, sales partners, company accounts,
 *                 personal accounts): optional | recommended | required - getPolicyFor()
 *   the sign-in   between the password and the second step the sign-in waits in ConfigBox's session
 *                 (startPendingSignIn()); nothing is signed in to the host until the step passed -
 *                 see ConfigboxLoginHelper::attemptSignIn() / completeSignIn()
 *   limits        failed tries per pending sign-in and per account (ConfigboxRateLimitHelper)
 *   the prompt    after sign-in: "Protect your account" (getPromptMode()), dismissable unless required
 *   the reset     staff remove everything (resetFactors()): logged with who, when and why, the
 *                 customer gets an e-mail and is asked to set up again
 *
 * Its own tables (3.8.146): #__configbox_signin_security (prompt dismissed, set-up requested),
 * #__configbox_signin_security_resets (the reset log), #__configbox_signin_factor_use (last use of
 * factors the host keeps no date for). No secret is ever stored, logged or sent by this class.
 *
 * @see docs/technical/com_configbox_account_security.md
 */
class ConfigboxAccountSecurity {

	const KIND_STAFF = 'staff';
	const KIND_PARTNER = 'partner';
	const KIND_COMPANY = 'company';
	const KIND_PERSONAL = 'personal';

	const KINDS = array(self::KIND_STAFF, self::KIND_PARTNER, self::KIND_COMPANY, self::KIND_PERSONAL);

	const POLICY_OPTIONAL = 'optional';
	const POLICY_RECOMMENDED = 'recommended';
	const POLICY_REQUIRED = 'required';

	/** How long a sign-in waits for its second step, in seconds */
	const PENDING_SECONDS = 600;

	/** Wrong codes one pending sign-in may take before it has to start over */
	const PENDING_MAX_TRIES = 5;

	/** KSession key of the sign-in that waits for its second step */
	const SESSION_PENDING = 'cbx_signin_pending';

	/** KSession key of a passkey sign-in (without password) that was started */
	const SESSION_PASSKEY_SIGNIN = 'cbx_passkey_signin';

	/** @var array|null platform user id => true, the back-office users */
	protected static $staffIds = null;

	// ================================================================================================
	// What the platform offers
	// ================================================================================================

	/**
	 * @return bool Whether the platform has an authenticator app and backup codes
	 */
	public static function supportsSecondFactor() {
		$support = KenedoPlatform::p()->getAccountSecuritySupport();
		return !empty($support['secondFactor']);
	}

	/**
	 * @return bool Whether the platform has passkeys
	 */
	public static function supportsPasskeys() {
		$support = KenedoPlatform::p()->getAccountSecuritySupport();
		return !empty($support['passkeys']);
	}

	/**
	 * Whether customers have the Account page (tab "Account" in the areas, link on the account page): password, "Your
	 * data" (the GDPR data download) and - where isAvailable() - the second sign-in step and passkeys. Always, since the
	 * data download must be reachable on every store; a customization can override it.
	 *
	 * @return bool
	 */
	public static function isAccountPageOffered() {
		return true;
	}

	/**
	 * @return bool Whether the authenticator app or passkeys exist here - the security sections of the Account page and
	 *              the second sign-in step. The Account page itself (password, "Your data") is there either way, see
	 *              isAccountPageOffered().
	 */
	public static function isAvailable() {
		return self::supportsSecondFactor() || self::supportsPasskeys();
	}

	// ================================================================================================
	// The store's setting: who must have a second step
	// ================================================================================================

	/**
	 * @return string[] policy => label
	 */
	public static function getPolicies() {
		return array(
			self::POLICY_OPTIONAL => KText::_('ACCOUNT_SECURITY_POLICY_OPTIONAL', 'Optional - offered in the account'),
			self::POLICY_RECOMMENDED => KText::_('ACCOUNT_SECURITY_POLICY_RECOMMENDED', 'Recommended - suggested after signing in'),
			self::POLICY_REQUIRED => KText::_('ACCOUNT_SECURITY_POLICY_REQUIRED', 'Required - must be set up to continue'),
		);
	}

	/**
	 * @return string[] kind => label
	 */
	public static function getKindLabels() {
		return array(
			self::KIND_STAFF => KText::_('ACCOUNT_SECURITY_KIND_STAFF', 'Store staff'),
			self::KIND_PARTNER => KText::_('ACCOUNT_SECURITY_KIND_PARTNER', 'Sales partners'),
			self::KIND_COMPANY => KText::_('ACCOUNT_SECURITY_KIND_COMPANY', 'Company accounts'),
			self::KIND_PERSONAL => KText::_('ACCOUNT_SECURITY_KIND_PERSONAL', 'Personal accounts'),
		);
	}

	/**
	 * @param string $kind One of KINDS
	 * @return string The key of the setting in the Commerce settings store (and its field on the Settings screen)
	 */
	public static function getPolicySettingKey($kind) {
		return 'signin_second_step_'.$kind;
	}

	/**
	 * @param string $kind One of KINDS
	 * @return string What the store set; staff default to recommended, everybody else to optional
	 */
	public static function getPolicy($kind) {
		$default = ($kind === self::KIND_STAFF) ? self::POLICY_RECOMMENDED : self::POLICY_OPTIONAL;
		$value = (string) ConfigboxCommerce2Settings::get(self::getPolicySettingKey($kind), $default);
		return array_key_exists($value, self::getPolicies()) ? $value : $default;
	}

	/**
	 * What kind of account a customer record is - the strictest that applies: somebody who works in
	 * the back office is staff, whatever else they are.
	 *
	 * @param int $cbUserId
	 * @return string One of KINDS
	 */
	public static function getAccountKind($cbUserId) {

		$user = ConfigboxUserHelper::getUser((int) $cbUserId, false, false);

		if (!$user || empty($user->platform_user_id)) {
			return self::KIND_PERSONAL;
		}

		if (self::isStaff($user->platform_user_id)) {
			return self::KIND_STAFF;
		}

		try {
			$partyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser((int) $cbUserId, false);
			if ($partyId) {
				if (ConfigboxCommerce2Partner::getPartnerForParty($partyId)) {
					return self::KIND_PARTNER;
				}
				if (ConfigboxCommerce2Mandate::getMembership($partyId)) {
					return self::KIND_COMPANY;
				}
			}
		}
		catch (Exception $e) {
			KLog::log('Could not tell the kind of account of customer '.(int) $cbUserId.': '.$e->getMessage(), 'warning');
		}

		return self::KIND_PERSONAL;
	}

	/**
	 * @param int $cbUserId
	 * @return string The policy for this customer's kind of account
	 */
	public static function getPolicyFor($cbUserId) {
		return self::getPolicy(self::getAccountKind($cbUserId));
	}

	/**
	 * @param int|string $platformUserId
	 * @return bool Whether the account may enter the back office
	 */
	protected static function isStaff($platformUserId) {

		// Magento keeps its admin users apart from its customers, in an id space of their own: admin
		// user 5 and customer 5 are different people. There a customer is never staff - Magento's own
		// Magento_TwoFactorAuth guards the admin users.
		$platform = KenedoPlatform::p();
		if (method_exists($platform, 'backOfficeUsersAreStorefrontAccounts') && !$platform->backOfficeUsersAreStorefrontAccounts()) {
			return false;
		}

		if (self::$staffIds === null) {
			self::$staffIds = array();
			try {
				foreach ((array) KenedoPlatform::p()->getBackOfficeUsers() as $backOfficeUser) {
					self::$staffIds[(string) $backOfficeUser->id] = true;
				}
			}
			catch (Exception $e) {
				KLog::log('Could not read the back-office users: '.$e->getMessage(), 'warning');
			}
		}

		return isset(self::$staffIds[(string) $platformUserId]);
	}

	// ================================================================================================
	// A customer's factors
	// ================================================================================================

	/**
	 * @param int $cbUserId
	 * @return array[] The platform's factors (InterfaceKenedoPlatform::getSignInFactors()), with the
	 *                 last use ConfigBox recorded where the platform keeps none
	 */
	public static function getFactors($cbUserId) {

		$platformUserId = self::getPlatformUserId($cbUserId);

		if (!$platformUserId || !self::isAvailable()) {
			return array();
		}

		$factors = KenedoPlatform::p()->getSignInFactors($platformUserId);
		$uses = self::getRecordedUses($platformUserId);

		foreach ($factors as &$factor) {
			$hash = self::hashFactorId($factor['id']);
			if (isset($uses[$hash])) {
				if ($factor['lastUsedAt'] === '' && !empty($uses[$hash]->last_used_at)) {
					$factor['lastUsedAt'] = (string) $uses[$hash]->last_used_at;
				}
				if ($factor['createdAt'] === '' && !empty($uses[$hash]->created_at)) {
					$factor['createdAt'] = (string) $uses[$hash]->created_at;
				}
			}
			// A name the platform stored as a language key it could not translate (Joomla's passkey plugin
			// labels an unnamed passkey PLG_SYSTEM_WEBAUTHN_LBL_DEFAULT_AUTHENTICATOR_LABEL on the site)
			if (self::isUntranslatedKey($factor['title'])) {
				$factor['title'] = ($factor['kind'] === 'passkey') ? self::getDefaultPasskeyName($factor['createdAt']) : self::getFactorKindLabel($factor['kind']);
			}
		}
		unset($factor);

		return $factors;
	}

	/**
	 * @param int $cbUserId
	 * @return bool Whether the account has an authenticator app, a passkey or another second factor
	 */
	public static function isProtected($cbUserId) {

		foreach (self::getFactors($cbUserId) as $factor) {
			if ($factor['kind'] !== 'backup_codes') {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param int $cbUserId
	 * @return int|string 0 for none (a guest, a temporary record)
	 */
	public static function getPlatformUserId($cbUserId) {
		$user = ConfigboxUserHelper::getUser((int) $cbUserId, false, false);
		if (!$user || !empty($user->is_temporary) || empty($user->platform_user_id)) {
			return 0;
		}
		return $user->platform_user_id;
	}

	/**
	 * Notes that a factor was used to sign in (or was just added) - for the "last used" of factors
	 * the platform keeps no date for.
	 *
	 * @param int|string $platformUserId
	 * @param string     $factorId
	 * @param bool       $added Whether it was just added (sets the creation date, not the use)
	 */
	public static function recordFactorUse($platformUserId, $factorId, $added = false) {

		if ((string) $factorId === '') {
			return;
		}

		$now = KenedoTimeHelper::getFormattedOnly('now', 'Y-m-d H:i:s');

		try {
			KenedoPlatform::getDb()->setPreparedQuery(
				"INSERT INTO `#__configbox_signin_factor_use` (`platform_user_id`, `factor_hash`, `last_used_at`, `created_at`)
				VALUES (:user, :hash, :used, :created)
				ON DUPLICATE KEY UPDATE `last_used_at` = IF(:added = 1, `last_used_at`, VALUES(`last_used_at`))",
				array('user' => (string) $platformUserId, 'hash' => self::hashFactorId($factorId), 'used' => $added ? null : $now, 'created' => $now, 'added' => $added ? 1 : 0)
			);
			KenedoPlatform::getDb()->query();
		}
		catch (Exception $e) {
			KLog::log('Could not record the use of a sign-in factor: '.$e->getMessage(), 'warning');
		}
	}

	/**
	 * @param int|string $platformUserId
	 * @return object[] factor hash => row
	 */
	protected static function getRecordedUses($platformUserId) {

		try {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT * FROM `#__configbox_signin_factor_use` WHERE `platform_user_id` = :user", array('user' => (string) $platformUserId));
			return $db->loadObjectList('factor_hash') ?: array();
		}
		catch (Exception $e) {
			return array();
		}
	}

	/**
	 * @param string $factorId
	 * @return string
	 */
	protected static function hashFactorId($factorId) {
		return hash('sha256', (string) $factorId);
	}

	// ================================================================================================
	// The sign-in that waits for its second step
	// ================================================================================================

	/**
	 * The password was right and the account has a second factor: the sign-in waits here, in
	 * ConfigBox's session, until the second step passed. Nothing is signed in to the platform yet.
	 *
	 * @param int        $cbUserId
	 * @param int|string $platformUserId
	 * @param bool       $remember
	 * @param string     $context  Where it started: signin | oauth
	 */
	public static function startPendingSignIn($cbUserId, $platformUserId, $remember, $context = 'signin') {
		KSession::set(self::SESSION_PENDING, array(
			'cbUserId' => (int) $cbUserId,
			'platformUserId' => (string) $platformUserId,
			'remember' => (bool) $remember,
			'context' => (string) $context,
			'expires' => time() + self::PENDING_SECONDS,
			'tries' => 0,
		));
	}

	/**
	 * @return array|null cbUserId, platformUserId, remember, context, expires, tries - null when none
	 *                    waits (or it ran out of time)
	 */
	public static function getPendingSignIn() {

		$pending = KSession::get(self::SESSION_PENDING);

		if (!is_array($pending) || empty($pending['platformUserId'])) {
			return null;
		}

		if ((int) $pending['expires'] < time()) {
			self::clearPendingSignIn();
			return null;
		}

		return $pending;
	}

	public static function clearPendingSignIn() {
		KSession::delete(self::SESSION_PENDING);
	}

	/**
	 * The ways the waiting sign-in can do its second step.
	 *
	 * @param int|string $platformUserId
	 * @return string[] Of authenticator, backup_code, passkey, elsewhere (a factor only the platform's own page checks)
	 */
	public static function getSecondStepMethods($platformUserId) {

		$methods = array();
		$hasOther = false;

		foreach (KenedoPlatform::p()->getSignInFactors($platformUserId) as $factor) {
			if ($factor['kind'] === 'authenticator') {
				$methods['authenticator'] = true;
			}
			elseif ($factor['kind'] === 'backup_codes' && (int) $factor['remaining'] > 0) {
				$methods['backup_code'] = true;
			}
			elseif ($factor['kind'] === 'passkey' && self::supportsPasskeys()) {
				$methods['passkey'] = true;
			}
			elseif ($factor['kind'] === 'other') {
				$hasOther = true;
			}
		}

		if ($hasOther && KenedoPlatform::p()->getSecondSignInStepUrl('') !== '') {
			$methods['elsewhere'] = true;
		}

		return array_keys($methods);
	}

	/**
	 * Checks the second step of the waiting sign-in.
	 *
	 * @param string $method   authenticator | backup_code | passkey
	 * @param string $value    The code, or for a passkey what the browser answered
	 * @return string ok | wrong | locked (too many tries - start again) | expired (nothing waits)
	 */
	public static function checkPendingSecondStep($method, $value) {

		$pending = self::getPendingSignIn();

		if (!$pending) {
			return 'expired';
		}

		$limit = ConfigboxRateLimitHelper::hit('signin_second_step', 'account:'.$pending['platformUserId']);

		if (!$limit['allowed'] || (int) $pending['tries'] >= self::PENDING_MAX_TRIES) {
			self::clearPendingSignIn();
			return 'locked';
		}

		$platform = KenedoPlatform::p();
		$passed = false;

		if ($method === 'passkey') {
			$passed = $platform->checkPasskeySignIn($pending['platformUserId'], (string) $value);
		}
		elseif ($method === 'authenticator' || $method === 'backup_code') {
			$passed = $platform->checkSecondFactorCode($pending['platformUserId'], $method, (string) $value);
		}

		if (!$passed) {
			$pending['tries'] = (int) $pending['tries'] + 1;
			KSession::set(self::SESSION_PENDING, $pending);
			if ($pending['tries'] >= self::PENDING_MAX_TRIES) {
				self::clearPendingSignIn();
				return 'locked';
			}
			return 'wrong';
		}

		return 'ok';
	}

	// ================================================================================================
	// The prompt after signing in
	// ================================================================================================

	/**
	 * Whether to show "Protect your account" to a customer who just signed in.
	 *
	 * @param int $cbUserId
	 * @return string '' (no), recommended (with "Not now"), required (no way around it)
	 */
	public static function getPromptMode($cbUserId) {

		$cbUserId = (int) $cbUserId;

		if (!$cbUserId || !self::isAvailable() || !self::getPlatformUserId($cbUserId) || self::isProtected($cbUserId)) {
			return '';
		}

		$policy = self::getPolicyFor($cbUserId);

		if ($policy === self::POLICY_REQUIRED) {
			return self::POLICY_REQUIRED;
		}

		$state = self::getState($cbUserId);
		$requested = ($state && !empty($state->setup_requested_at));

		if ($policy === self::POLICY_RECOMMENDED || $requested) {
			$dismissed = ($state && !empty($state->prompt_dismissed_at));
			// Asked again after a reset, even when "Not now" was said before it.
			if ($dismissed && (!$requested || strcmp((string) $state->prompt_dismissed_at, (string) $state->setup_requested_at) >= 0)) {
				return '';
			}
			return self::POLICY_RECOMMENDED;
		}

		return '';
	}

	/**
	 * @param int $cbUserId
	 * @return bool Whether the customer must set up a second step before they may use their account
	 */
	public static function isSetupRequired($cbUserId) {
		return self::getPromptMode($cbUserId) === self::POLICY_REQUIRED;
	}

	/**
	 * "Not now". Refused while the store requires a second step.
	 *
	 * @param int $cbUserId
	 * @return bool
	 */
	public static function dismissPrompt($cbUserId) {

		if (self::isSetupRequired($cbUserId)) {
			return false;
		}

		self::writeState($cbUserId, array('prompt_dismissed_at' => KenedoTimeHelper::getFormattedOnly('now', 'Y-m-d H:i:s')));

		return true;
	}

	/**
	 * @param int $cbUserId
	 * @return object|null The #__configbox_signin_security row
	 */
	public static function getState($cbUserId) {

		try {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT * FROM `#__configbox_signin_security` WHERE `user_id` = :id", array('id' => (int) $cbUserId));
			return $db->loadObject() ?: null;
		}
		catch (Exception $e) {
			return null;
		}
	}

	/**
	 * @param int   $cbUserId
	 * @param array $values column => value
	 */
	protected static function writeState($cbUserId, array $values) {

		$values['updated_at'] = KenedoTimeHelper::getFormattedOnly('now', 'Y-m-d H:i:s');
		$columns = array_keys($values);
		$params = array('user_id' => (int) $cbUserId);
		$updates = array();

		foreach ($columns as $column) {
			$params[$column] = $values[$column];
			$updates[] = '`'.$column.'` = VALUES(`'.$column.'`)';
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("INSERT INTO `#__configbox_signin_security` (`user_id`, `".implode('`, `', $columns)."`)
			VALUES (:user_id, :".implode(', :', $columns).")
			ON DUPLICATE KEY UPDATE ".implode(', ', $updates), $params);
		$db->query();
	}

	// ================================================================================================
	// Where the section is
	// ================================================================================================

	/**
	 * @return string The link of the page of its own, before routing - it sends people with an area
	 *                on to their area's tab (ConfigboxControllerAccountsecurity::display()).
	 */
	public static function getPageLink() {
		return 'index.php?option=com_configbox&view=accountsecurity';
	}

	/**
	 * The account security section of the signed-in customer: the "Account security" tab of their
	 * area, or the page of its own.
	 *
	 * @param string $returnUrl Where the prompt's "Not now" and the finished set-up go (an address of this site)
	 * @param bool   $prompt    With the "Protect your account" introduction
	 * @return string Routed
	 */
	public static function getPageUrl($returnUrl = '', $prompt = false) {

		$query = array();
		if ($prompt) {
			$query['prompt'] = '1';
		}
		$return = ConfigboxLoginHelper::toSafeReturnUrl($returnUrl);
		if ($return !== '') {
			$query['return'] = KLink::base64UrlEncode($return);
		}

		if (ConfigboxCommerce2Partner::isCurrentUserInArea()) {
			$link = ConfigboxCommerce2Partner::getAreaLink('security', $query);
		}
		elseif (ConfigboxCommerce2CustomerArea::isCurrentUserInArea()) {
			$link = ConfigboxCommerce2CustomerArea::getAreaLink('security', $query);
		}
		else {
			$link = 'index.php?option=com_configbox&view=accountsecurity'.($query ? '&'.http_build_query($query) : '');
		}

		return KLink::getRoute($link, false);
	}

	// ================================================================================================
	// The reset from the back office
	// ================================================================================================

	/**
	 * Removes every factor of a customer's (authenticator apps, backup codes, passkeys) for somebody
	 * who lost access. Logged with who, when and why; the customer gets an e-mail and is asked to set
	 * up again at their next sign-in (required where the store requires it).
	 *
	 * @param int    $cbUserId
	 * @param string $reason   Why - required
	 * @return array ok (bool), message (string, why not), removed (string[] what was removed, by name)
	 */
	public static function resetFactors($cbUserId, $reason) {

		$cbUserId = (int) $cbUserId;
		$reason = trim((string) $reason);
		$platformUserId = self::getPlatformUserId($cbUserId);

		if (!$platformUserId) {
			return array('ok' => false, 'message' => KText::_('ACCOUNT_SECURITY_RESET_NO_ACCOUNT', 'This person has no shop account to reset.'), 'removed' => array());
		}

		if ($reason === '') {
			return array('ok' => false, 'message' => KText::_('ACCOUNT_SECURITY_RESET_REASON_MISSING', 'Please say why the sign-in security is reset.'), 'removed' => array());
		}

		$removed = array();
		foreach (self::getFactors($cbUserId) as $factor) {
			$removed[] = self::getFactorKindLabel($factor['kind']).($factor['kind'] !== 'backup_codes' && $factor['title'] !== '' ? ' ('.$factor['title'].')' : '');
		}

		if (KenedoPlatform::p()->removeAllSignInFactors($platformUserId) == false) {
			return array('ok' => false, 'message' => KText::_('ACCOUNT_SECURITY_RESET_FAILED', 'The sign-in security could not be reset. Please try again.'), 'removed' => array());
		}

		$platform = KenedoPlatform::p();
		$actorId = (string) $platform->getBackOfficeUserId();
		$actorName = ($actorId !== '' && $actorId !== '0') ? ConfigboxBackOfficeAccounts::getFullName($actorId) : '';
		if ($actorId === '' || $actorId === '0') {
			// No back-office user in this request: the website's account (getUserFullName() names that one)
			$actorId = (string) $platform->getUserId();
			$actorName = ($actorId !== '' && $actorId !== '0') ? trim((string) $platform->getUserFullName($actorId)) : '';
		}
		if ($actorName === '') {
			$actorName = (PHP_SAPI === 'cli') ? 'Command line' : 'Store staff';
		}

		$now = KenedoTimeHelper::getFormattedOnly('now', 'Y-m-d H:i:s');
		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("INSERT INTO `#__configbox_signin_security_resets` (`user_id`, `platform_user_id`, `reset_by_user_id`, `reset_by_name`, `reason`, `removed`, `created_at`)
			VALUES (:user, :platformUser, :actor, :actorName, :reason, :removed, :created)",
			array('user' => $cbUserId, 'platformUser' => (string) $platformUserId, 'actor' => $actorId, 'actorName' => mb_substr($actorName, 0, 250), 'reason' => $reason, 'removed' => implode("\n", $removed), 'created' => $now));
		$db->query();

		$db->setPreparedQuery("DELETE FROM `#__configbox_signin_factor_use` WHERE `platform_user_id` = :user", array('user' => (string) $platformUserId));
		$db->query();

		self::writeState($cbUserId, array('setup_requested_at' => $now));

		// A customer locked out by wrong codes starts again too.
		ConfigboxRateLimitHelper::reset('signin_second_step', 'account:'.$platformUserId);
		ConfigboxRateLimitHelper::reset('signin_second_step', 'setup:'.$platformUserId);

		KLog::log('Sign-in security of customer '.$cbUserId.' reset by '.$actorName.' ('.$actorId.'). Removed: '.(count($removed) ? implode(', ', $removed) : 'nothing').'.', 'custom_account_security');

		ConfigboxAccountSecurityMail::sendResetNotice($cbUserId);

		return array('ok' => true, 'message' => '', 'removed' => $removed);
	}

	/**
	 * @param int $cbUserId
	 * @return object[] The resets of this customer, newest first (created_at, reset_by_name, reason, removed)
	 */
	public static function getResets($cbUserId) {

		try {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT * FROM `#__configbox_signin_security_resets` WHERE `user_id` = :id ORDER BY `created_at` DESC, `id` DESC", array('id' => (int) $cbUserId));
			return $db->loadObjectList() ?: array();
		}
		catch (Exception $e) {
			return array();
		}
	}

	/**
	 * @param string $kind authenticator | backup_codes | passkey | other
	 * @return string
	 */
	public static function getFactorKindLabel($kind) {
		switch ($kind) {
			case 'authenticator': return KText::_('ACCOUNT_SECURITY_KIND_AUTHENTICATOR', 'Authenticator app');
			case 'backup_codes':  return KText::_('ACCOUNT_SECURITY_KIND_BACKUP_CODES', 'Backup codes');
			case 'passkey':       return KText::_('ACCOUNT_SECURITY_KIND_PASSKEY', 'Passkey');
		}
		return KText::_('ACCOUNT_SECURITY_KIND_OTHER', 'Other sign-in check');
	}

	/**
	 * The name of a passkey the customer did not name: "Passkey added on <date>" in the reader's language and date
	 * format (ACCOUNT_SECURITY_PASSKEY_DEFAULT_NAME), the same on every platform.
	 *
	 * @param string $utc When it was added, 'Y-m-d H:i:s' UTC; 'NOW' for now; '' when unknown ("Passkey")
	 * @return string
	 */
	public static function getDefaultPasskeyName($utc = 'NOW') {
		if ((string) $utc === '') {
			return self::getFactorKindLabel('passkey');
		}
		return sprintf(KText::_('ACCOUNT_SECURITY_PASSKEY_DEFAULT_NAME', 'Passkey added on %s'), KenedoTimeHelper::getFormatted($utc, 'date'));
	}

	/**
	 * @param string $title A factor's name as the platform keeps it
	 * @return bool Whether it is a language key of a platform's extension that was never translated
	 *              (PLG_..., COM_..., MOD_..., LIB_..., TPL_..., JLIB_..., JGLOBAL_...), not a name
	 */
	public static function isUntranslatedKey($title) {
		return (preg_match('/^(PLG|COM|MOD|LIB|TPL|JLIB|JGLOBAL)_[A-Z0-9_]+$/', trim((string) $title)) === 1);
	}

	/**
	 * @param string $utc 'Y-m-d H:i:s' UTC or ''
	 * @return string The date and time for people, '' for none
	 */
	public static function formatDate($utc) {
		return ((string) $utc === '') ? '' : KenedoTimeHelper::getFormatted($utc);
	}

}

/**
 * The e-mails of account security.
 */
class ConfigboxAccountSecurityMail extends ConfigboxCommerce2PartnerMail {

	/** What onConfigboxCommerceBeforeMail calls these mails ($mail['type']) */
	const MAIL_TYPE = 'account_security';

	/**
	 * @param string $link A storefront page's link before routing.
	 * @return string Its absolute address, wherever it is asked from (the OAuth card, a mail).
	 */
	public static function storefrontUrl($link) {
		return self::getStorefrontUrl($link);
	}

	/**
	 * Tells a customer that staff reset their sign-in security - so somebody who did not ask for it
	 * knows at once.
	 *
	 * @param int $cbUserId
	 * @return bool
	 */
	public static function sendResetNotice($cbUserId) {

		$user = ConfigboxUserHelper::getUser((int) $cbUserId, false, false);

		if (!$user || empty($user->billing_email)) {
			return false;
		}

		try {
			$shopData = ConfigboxStoreHelper::getStoreRecord();
			$shopName = ($shopData && !empty($shopData->shopname)) ? (string) $shopData->shopname : (string) KenedoPlatform::p()->getMailerFromName();
			$name = trim($user->billing_first_name.' '.$user->billing_last_name);
			$values = array('{name}' => ($name !== '') ? $name : (string) $user->billing_email, '{shop_name}' => $shopName);

			$lines = array(
				ConfigboxMailHelper::fillPlaceholders(KText::_('ACCOUNT_SECURITY_MAIL_RESET_HELLO', 'Hello {name},'), $values),
				'',
				strtr(KText::_('ACCOUNT_SECURITY_MAIL_RESET_TEXT', 'the sign-in security of your account at {shop_name} was reset by our staff: your authenticator app, backup codes and passkeys were removed. From now on you sign in with your e-mail address and password only.'), $values),
				'',
				KText::_('ACCOUNT_SECURITY_MAIL_RESET_SETUP', 'Please set up your account security again after you signed in:'),
				self::getStorefrontUrl(ConfigboxAccountSecurity::getPageLink()),
				'',
				KText::_('ACCOUNT_SECURITY_MAIL_RESET_NOT_YOU', 'If you did not ask for this, please contact us right away and change your password.'),
			);

			return self::send((string) $user->billing_email, strtr(KText::_('ACCOUNT_SECURITY_MAIL_RESET_SUBJECT', 'Your sign-in security at {shop_name} was reset'), $values), implode("\n", $lines));
		}
		catch (Exception $e) {
			KLog::log('The e-mail about the reset sign-in security of customer '.(int) $cbUserId.' could not be sent: '.$e->getMessage(), 'error');
			return false;
		}
	}

}
