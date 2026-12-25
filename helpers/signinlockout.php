<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxSignInLockout - an account that had too many wrong passwords is locked for a while.
 *
 * WHY, BESIDE THE LIMIT PER ADDRESS. The rate limit `signin` (ConfigboxRateLimitHelper) counts the tries
 * of one address, and is generous on purpose (offices share an address). Somebody who guesses slowly, or
 * from many addresses, is never stopped by it. This counts the wrong passwords of the ACCOUNT instead:
 * by default 10 within 15 minutes lock it for 15 minutes. Generous too - a customer who mistypes a few
 * times never notices it.
 *
 * What is counted: every password ConfigBox checks to sign somebody in - the storefront's sign-in page and
 * modal (user/loginUser) and the AI agent's sign-in card (oauth/login) - both go through
 * ConfigboxLoginHelper::attemptSignIn(). Passkeys and the codes of the second step are not passwords and
 * are not counted here (the second step has its own limit, `signin_second_step`).
 *
 * The rules:
 *  - While locked, the RIGHT password is refused too (SIGNIN_LOCKED), with a message that says to try
 *    later or reset the password. The password is not even checked then.
 *  - What was typed that names no account is counted and locked the same way (subject `login:<hash>`),
 *    so the answers do not tell whether an address has an account. The address is kept only as a hash.
 *  - A right password resets the count. A new password (the reset by e-mail code, the account page, the
 *    back office) ends a lock: ConfigboxUserHelper::changeUserPassword() calls clearForPlatformUser().
 *  - Staff see a lock, or wrong passwords counted lately, on the customer record and can lift it.
 *  - The settings are system variables, shown in Settings > Customer sign-in (loadSetting()/storeSetting()):
 *      signin_lockout_attempts        wrong passwords that lock (default 10; 0 switches the lock off)
 *      signin_lockout_window_minutes  within how many minutes they must come (default 15)
 *      signin_lockout_minutes         how long the lock lasts (default 15)
 *
 * Events (KenedoObserver):
 *  - onConfigboxSignInLocked($platformUserId, $cbUserId, $lockedUntil, $failures) - an account was locked
 *    just now. $platformUserId is '' and $cbUserId 0 when what was typed names no account. $lockedUntil is
 *    UTC 'Y-m-d H:i:s'.
 *  - onConfigboxSignInUnlocked($platformUserId, $cbUserId, $how) - a lock or count was lifted before its
 *    time: $how `staff` (on the customer record) or `password` (a new password was set).
 *
 * @see docs/technical/com_configbox_account_security.md, "Locking an account after wrong passwords"
 */
class ConfigboxSignInLockout {

	const VAR_ATTEMPTS = 'signin_lockout_attempts';
	const VAR_WINDOW = 'signin_lockout_window_minutes';
	const VAR_MINUTES = 'signin_lockout_minutes';

	const DEFAULT_ATTEMPTS = 10;
	const DEFAULT_WINDOW_MINUTES = 15;
	const DEFAULT_LOCK_MINUTES = 15;

	/** Rows whose last wrong password is older than this, and that are not locked, are removed (prune()) */
	const KEEP_DAYS = 2;

	// ================================================================================================
	// Settings
	// ================================================================================================

	/**
	 * @return int Wrong passwords within the window that lock an account; 0 = the lock is off
	 */
	public static function getAttempts() {
		return self::readSetting(self::VAR_ATTEMPTS, self::DEFAULT_ATTEMPTS, 0, 1000);
	}

	/**
	 * @return int Minutes within which the wrong passwords must come
	 */
	public static function getWindowMinutes() {
		return self::readSetting(self::VAR_WINDOW, self::DEFAULT_WINDOW_MINUTES, 1, 1440);
	}

	/**
	 * @return int Minutes a lock lasts
	 */
	public static function getLockMinutes() {
		return self::readSetting(self::VAR_MINUTES, self::DEFAULT_LOCK_MINUTES, 1, 1440);
	}

	/**
	 * @return bool
	 */
	public static function isSwitchedOn() {
		return self::getAttempts() > 0;
	}

	/**
	 * @param string $key
	 * @param int $default
	 * @param int $min
	 * @param int $max
	 * @return int
	 */
	protected static function readSetting($key, $default, $min, $max) {
		$stored = trim((string) ConfigboxSystemVars::getVar($key));
		if ($stored === '' || !preg_match('#^\d+$#', $stored)) {
			return $default;
		}
		return max($min, min($max, (int) $stored));
	}

	/**
	 * Settings screen: the value in effect for one of the three fields (a field's name is its system variable).
	 *
	 * @param KenedoProperty $property
	 * @param object|null $record
	 * @return int
	 */
	public static function loadSetting($property, $record = null) {
		switch ($property->propertyName) {
			case self::VAR_ATTEMPTS:
				return self::getAttempts();
			case self::VAR_WINDOW:
				return self::getWindowMinutes();
			case self::VAR_MINUTES:
				return self::getLockMinutes();
		}
		return 0;
	}

	/**
	 * Settings screen: stores one of the three fields, when it differs from what is in effect.
	 *
	 * @param mixed $value
	 * @param KenedoProperty $property
	 * @param object|null $data
	 * @return void
	 */
	public static function storeSetting($value, $property, $data = null) {

		if ($value === null || trim((string) $value) === '') {
			return;
		}

		$key = $property->propertyName;
		$ranges = array(self::VAR_ATTEMPTS => array(0, 1000), self::VAR_WINDOW => array(1, 1440), self::VAR_MINUTES => array(1, 1440));

		if (!isset($ranges[$key])) {
			return;
		}

		$value = max($ranges[$key][0], min($ranges[$key][1], (int) $value));

		if ($value !== (int) self::loadSetting($property)) {
			ConfigboxSystemVars::setVar($key, (string) $value);
		}
	}

	// ================================================================================================
	// Counting and locking
	// ================================================================================================

	/**
	 * What the count is kept under: the account, when what was typed names one (so its e-mail address
	 * and its login name count together), else a hash of what was typed.
	 *
	 * @param string $login          What was typed as e-mail address or login name
	 * @param string|int $platformUserId The account it names, '' or 0 for none
	 * @return string
	 */
	public static function getSubject($login, $platformUserId) {
		if ((string) $platformUserId !== '' && (string) $platformUserId !== '0') {
			return 'account:'.$platformUserId;
		}
		return 'login:'.hash('sha256', mb_strtolower(trim((string) $login)));
	}

	/**
	 * @param string $subject getSubject()
	 * @return int Seconds the lock still lasts, 0 when not locked (or the lock is switched off)
	 */
	public static function getSecondsLeft($subject) {

		if (!self::isSwitchedOn()) {
			return 0;
		}

		$row = self::getRow($subject);

		if (!$row || empty($row->locked_until)) {
			return 0;
		}

		$left = strtotime($row->locked_until.' UTC') - time();

		return ($left > 0) ? (int) $left : 0;
	}

	/**
	 * Counts one wrong password; locks when it was one too many.
	 *
	 * @param string $subject getSubject()
	 * @param string|int $platformUserId '' for none
	 * @return bool Whether the account is locked now
	 */
	public static function recordFailure($subject, $platformUserId) {

		$attempts = self::getAttempts();

		if ($attempts <= 0) {
			return false;
		}

		$db = KenedoPlatform::getDb();
		$now = gmdate('Y-m-d H:i:s');
		$windowStart = gmdate('Y-m-d H:i:s', time() - self::getWindowMinutes() * 60);

		try {

			// A failure outside the window starts the count again. MySQL assigns left to right: `failures`
			// is set while `first_failure_at` still holds the old value.
			$db->setPreparedQuery("
				INSERT INTO `#__configbox_signin_lockouts` (`subject`, `platform_user_id`, `failures`, `first_failure_at`, `last_failure_at`)
				VALUES (:subject, :platformUserId, 1, :now, :now)
				ON DUPLICATE KEY UPDATE
					`failures` = IF(`first_failure_at` IS NULL OR `first_failure_at` < :windowStart, 1, `failures` + 1),
					`first_failure_at` = IF(`first_failure_at` IS NULL OR `first_failure_at` < :windowStart, :now, `first_failure_at`),
					`last_failure_at` = :now,
					`platform_user_id` = :platformUserId
			", array('subject' => $subject, 'platformUserId' => (string) $platformUserId, 'now' => $now, 'windowStart' => $windowStart));
			$db->query();

			$row = self::getRow($subject);

			if (mt_rand(1, 100) === 1) {
				self::prune();
			}

		}
		catch (Exception $e) {
			// A counter that cannot count must not stop people from signing in.
			KLog::log('Sign-in lock: counting failed: '.$e->getMessage(), 'error');
			return false;
		}

		if (!$row || (int) $row->failures < $attempts) {
			return false;
		}

		$lockedUntil = gmdate('Y-m-d H:i:s', time() + self::getLockMinutes() * 60);

		// The count starts over with the lock: after it, the full number of tries again.
		$db->setPreparedQuery("
			UPDATE `#__configbox_signin_lockouts`
			SET `locked_at` = :now, `locked_until` = :lockedUntil, `failures` = 0, `first_failure_at` = NULL
			WHERE `subject` = :subject
		", array('now' => $now, 'lockedUntil' => $lockedUntil, 'subject' => $subject));
		$db->query();

		$cbUserId = ((string) $platformUserId !== '') ? self::getCbUserId($platformUserId) : 0;

		KLog::log('Sign-in lock: '.(((string) $platformUserId !== '') ? 'account '.$platformUserId : 'an e-mail address without an account').' locked until '.$lockedUntil.' UTC after '.(int) $row->failures.' wrong passwords.', 'warning');

		KenedoObserver::triggerEvent('onConfigboxSignInLocked', array((string) $platformUserId, (int) $cbUserId, $lockedUntil, (int) $row->failures));

		return true;
	}

	/**
	 * Forgets the count and any lock - after a right password.
	 *
	 * @param string $subject
	 */
	public static function clear($subject) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("DELETE FROM `#__configbox_signin_lockouts` WHERE `subject` = :subject", array('subject' => $subject));
		$db->query();
	}

	/**
	 * Ends an account's lock and count before its time.
	 *
	 * @param string|int $platformUserId
	 * @param string $how staff | password
	 * @return bool Whether there was anything to lift
	 */
	public static function clearForPlatformUser($platformUserId, $how) {

		if ((string) $platformUserId === '' || (string) $platformUserId === '0') {
			return false;
		}

		// The platform's own lock of the account, where it keeps one (Magento locks a customer after its own number of
		// failures): an unlock or a new password lifts that one too. Optional hook, not on the interface.
		$platform = KenedoPlatform::p();
		if (method_exists($platform, 'clearPlatformSignInLock')) {
			$platform->clearPlatformSignInLock($platformUserId);
		}

		$subject = self::getSubject('', $platformUserId);

		if (!self::getRow($subject)) {
			return false;
		}

		self::clear($subject);

		KenedoObserver::triggerEvent('onConfigboxSignInUnlocked', array((string) $platformUserId, (int) self::getCbUserId($platformUserId), (string) $how));

		return true;
	}

	/**
	 * What the customer record shows: a lock, or wrong passwords counted within the window.
	 *
	 * @param int $cbUserId
	 * @return array|null locked (bool), lockedUntil (UTC), failures (int), since (UTC), attempts (int); null when there is nothing to show
	 */
	public static function getStateForUser($cbUserId) {

		$platformUserId = ConfigboxAccountSecurity::getPlatformUserId($cbUserId);

		if (!$platformUserId) {
			return null;
		}

		$row = self::getRow(self::getSubject('', $platformUserId));

		if (!$row) {
			return null;
		}

		$locked = (!empty($row->locked_until) && strtotime($row->locked_until.' UTC') > time());
		$windowStart = time() - self::getWindowMinutes() * 60;
		$counting = (!empty($row->first_failure_at) && (int) $row->failures > 0 && strtotime($row->first_failure_at.' UTC') >= $windowStart);

		if (!$locked && !$counting) {
			return null;
		}

		return array(
			'locked' => $locked,
			'lockedUntil' => $locked ? (string) $row->locked_until : '',
			'failures' => $counting ? (int) $row->failures : 0,
			'since' => $counting ? (string) $row->first_failure_at : '',
			'attempts' => self::getAttempts(),
		);
	}

	/**
	 * @return string What a person is told while the account is locked - the same whether it exists or not
	 */
	public static function getLockedMessage() {
		return KText::_('LOGIN_ACCOUNT_LOCKED', 'Too many wrong passwords for this account, so it is locked for a while. Please try again later, or reset your password.');
	}

	/** Removes rows nobody needs any more. */
	public static function prune() {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			DELETE FROM `#__configbox_signin_lockouts`
			WHERE `last_failure_at` < :before AND (`locked_until` IS NULL OR `locked_until` < :now)
		", array('before' => gmdate('Y-m-d H:i:s', time() - self::KEEP_DAYS * 86400), 'now' => gmdate('Y-m-d H:i:s')));
		$db->query();
	}

	/**
	 * @param string $subject
	 * @return object|null
	 */
	protected static function getRow($subject) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__configbox_signin_lockouts` WHERE `subject` = :subject", array('subject' => $subject));
		$row = $db->loadObject();
		return $row ? $row : null;
	}

	/**
	 * @param string|int $platformUserId
	 * @return int The ConfigBox customer of the account, 0 when none
	 */
	protected static function getCbUserId($platformUserId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_users` WHERE `platform_user_id` = :platformUserId AND `is_temporary` = 0 ORDER BY `id` LIMIT 1", array('platformUserId' => (string) $platformUserId));
		return (int) $db->loadResult();
	}

}
