<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxPasswordRules — what a password somebody chooses on a ConfigBox page has to meet. THE one
 * validator: the server checks with check() (or getProblem(), one sentence), and the page shows the same rules as live hints from
 * getRules() (assets/javascript/invitation.js mirrors each rule by its `key`).
 *
 * Medium-strict, on purpose without "one symbol, one capital" rules - length does the work:
 *
 *   length    at least 10 characters (more when the host asks for more), at most 128
 *   letter    at least one letter
 *   digit     at least one digit
 *   personal  not the e-mail address, and not the part of it before the @
 *   common    not one of the passwords everybody tries first (COMMON, compared without case)
 *
 * The host's own rules count too where it has some: a platform with getHostPasswordRules() (Joomla:
 * Users > Options > Password Options) can raise the minimum length and ask for a number of digits,
 * symbols, capitals and small letters. Whichever is stricter applies; a host rule ConfigBox does not
 * have itself is added as a rule of its own, so the page can show it.
 *
 * The password itself is never stored, logged or echoed by anything in here.
 */
class ConfigboxPasswordRules {

	const MIN_LENGTH = 10;
	const MAX_LENGTH = 128;

	/**
	 * The passwords tried first by anybody guessing - the ones long enough to pass the length rule
	 * (a shorter one is refused for its length anyway), written in lower case.
	 */
	const COMMON = array(
		'1234567890', '12345678910', '123456789012', '0123456789', '0987654321', '9876543210',
		'1234567891', '1q2w3e4r5t', '1q2w3e4r5t6y', 'q1w2e3r4t5', 'qwertyuiop', 'qwerty12345', 'qwerty123456',
		'qwertyuiop1', 'qwertyuiop123', 'qwertz12345', '1qaz2wsx3edc', 'zaq12wsx34', 'asdfghjkl1', 'asdfghjkl123',
		'password12', 'password123', 'password1234', 'password12345', 'passw0rd123', 'p@ssw0rd123', 'password01',
		'passwort123', 'passwort1234', 'hallo12345', 'welcome123', 'welcome1234', 'welcome12345', 'letmein123',
		'letmein1234', 'iloveyou123', 'iloveyou12', 'admin12345', 'admin123456', 'administrator1', 'changeme123',
		'changeme1234', 'abc1234567', 'abcd123456', 'abcde12345', 'a123456789', 'a1b2c3d4e5', 'abc123abc123',
		'1234567890a', '123456789a', 'qwerty1234', 'football123', 'monkey12345', 'dragon12345', 'sunshine123',
		'princess123', 'superman123', 'master12345', 'michael123', 'trustno1234', 'test123456', 'test1234567',
		'testtest123', 'secret12345', 'login12345', 'summer2024', 'summer2025', 'summer2026', 'winter2024',
		'winter2025', 'winter2026', 'sommer2025', 'sommer2026', 'geheim12345', 'configbox123', 'configbox1',
	);

	/**
	 * What the host asks on top (Joomla's password options), normalised. All zero on a host without rules.
	 *
	 * @return int[] minLength, minDigits, minSymbols, minUppercase, minLowercase
	 */
	public static function getHostRules() {

		$rules = array('minLength' => 0, 'minDigits' => 0, 'minSymbols' => 0, 'minUppercase' => 0, 'minLowercase' => 0);

		try {
			$platform = KenedoPlatform::p();
			if (method_exists($platform, 'getHostPasswordRules')) {
				foreach ((array) $platform->getHostPasswordRules() as $key => $value) {
					if (isset($rules[$key])) {
						$rules[$key] = max(0, (int) $value);
					}
				}
			}
		}
		catch (\Throwable $e) {
			KLog::log('Could not read the host\'s password rules: '.$e->getMessage(), 'warning');
		}

		return $rules;
	}

	/**
	 * @return int The shortest password accepted: ConfigBox's own minimum, or the host's when that is longer.
	 */
	public static function getMinLength() {
		$host = self::getHostRules();
		return min(self::MAX_LENGTH, max(self::MIN_LENGTH, $host['minLength']));
	}

	/**
	 * The rules as the page shows them, in order. `key` names the rule (the script and the tests go
	 * by it), `text` is what the person reads, `min` is the number the rule asks for where it has one.
	 *
	 * @return array[] key, text, min
	 */
	public static function getRules() {

		$host = self::getHostRules();
		$minLength = self::getMinLength();
		$minDigits = max(1, $host['minDigits']);

		$rules = array();

		$rules[] = array('key' => 'length', 'min' => $minLength, 'text' => sprintf(KText::_('PASSWORD_RULE_LENGTH', 'At least %s characters'), $minLength));
		$rules[] = array('key' => 'letter', 'min' => 1, 'text' => KText::_('PASSWORD_RULE_LETTER', 'At least one letter'));
		$rules[] = array('key' => 'digit', 'min' => $minDigits, 'text' => ($minDigits > 1)
			? sprintf(KText::_('PASSWORD_RULE_DIGITS', 'At least %s digits'), $minDigits)
			: KText::_('PASSWORD_RULE_DIGIT', 'At least one digit'));

		if ($host['minUppercase'] > 0) {
			$rules[] = array('key' => 'uppercase', 'min' => $host['minUppercase'], 'text' => sprintf(KText::_('PASSWORD_RULE_UPPERCASE', 'Capital letters, at least %s'), $host['minUppercase']));
		}

		if ($host['minLowercase'] > 0) {
			$rules[] = array('key' => 'lowercase', 'min' => $host['minLowercase'], 'text' => sprintf(KText::_('PASSWORD_RULE_LOWERCASE', 'Small letters, at least %s'), $host['minLowercase']));
		}

		if ($host['minSymbols'] > 0) {
			$rules[] = array('key' => 'symbol', 'min' => $host['minSymbols'], 'text' => sprintf(KText::_('PASSWORD_RULE_SYMBOL', 'Special characters, at least %s'), $host['minSymbols']));
		}

		$rules[] = array('key' => 'personal', 'min' => 0, 'text' => KText::_('PASSWORD_RULE_PERSONAL', 'Not your e-mail address'));
		$rules[] = array('key' => 'common', 'min' => 0, 'text' => KText::_('PASSWORD_RULE_COMMON', 'Not a password that is easy to guess'));

		return $rules;
	}

	/**
	 * Which rules a password does not meet.
	 *
	 * @param string $password
	 * @param string $email The person's e-mail address ('' when there is none to compare with)
	 * @return string[] The keys of the rules that failed, in the order of getRules(); 'too_long' for a
	 *                  password above MAX_LENGTH. Empty = the password is fine.
	 */
	public static function getFailedRules($password, $email = '') {

		$password = (string) $password;
		$length = mb_strlen($password);
		$failed = array();

		foreach (self::getRules() as $rule) {

			switch ($rule['key']) {

				case 'length':
					$ok = ($length >= $rule['min']);
					break;

				case 'letter':
					$ok = (preg_match('/\p{L}/u', $password) === 1);
					break;

				case 'digit':
					$ok = (preg_match_all('/\d/', $password) >= $rule['min']);
					break;

				case 'uppercase':
					$ok = (preg_match_all('/\p{Lu}/u', $password) >= $rule['min']);
					break;

				case 'lowercase':
					$ok = (preg_match_all('/\p{Ll}/u', $password) >= $rule['min']);
					break;

				case 'symbol':
					$ok = (preg_match_all('/[^\p{L}\p{N}\s]/u', $password) >= $rule['min']);
					break;

				case 'personal':
					$ok = !self::isPersonal($password, $email);
					break;

				case 'common':
					$ok = !in_array(mb_strtolower($password), self::COMMON, true);
					break;

				default:
					$ok = true;
			}

			if (!$ok) {
				$failed[] = $rule['key'];
			}
		}

		if ($length > self::MAX_LENGTH) {
			$failed[] = 'too_long';
		}

		return $failed;
	}

	/**
	 * The check a form runs: what to tell the person, per failed rule.
	 *
	 * @param string $password
	 * @param string $email
	 * @return string[] rule key => message; empty when the password is fine
	 */
	public static function check($password, $email = '') {

		$failed = self::getFailedRules($password, $email);

		if (!$failed) {
			return array();
		}

		$texts = array();

		foreach (self::getRules() as $rule) {
			$texts[$rule['key']] = $rule['text'];
		}

		$texts['too_long'] = sprintf(KText::_('PASSWORD_RULE_TOO_LONG', 'At most %s characters'), self::MAX_LENGTH);

		$messages = array();

		foreach ($failed as $key) {
			$messages[$key] = $texts[$key];
		}

		return $messages;
	}

	/**
	 * The check in one sentence, for a form that has one message per field. Where the host owns its
	 * customers' passwords (Magento), the host's rule counts instead of ConfigBox's: two sets of rules
	 * would contradict each other.
	 *
	 * @param string $password
	 * @param string $email
	 * @return string What is wrong, '' when the password is fine
	 */
	public static function getProblem($password, $email = '') {

		if (ConfigboxInvitationHelper::hostSetsPassword()) {
			$platform = KenedoPlatform::p();
			return $platform->passwordMeetsStandards((string) $password) ? '' : $platform->getPasswordStandardsText();
		}

		return self::toSentences(self::check($password, $email));
	}

	/**
	 * What a form says next to the field before anything is sent: the rules with a number or a kind of
	 * character. The two about easy passwords are told only to the person they concern.
	 *
	 * @return string
	 */
	public static function getHint() {

		if (ConfigboxInvitationHelper::hostSetsPassword()) {
			return KenedoPlatform::p()->getPasswordStandardsText();
		}

		$texts = array();

		foreach (self::getRules() as $rule) {
			if ($rule['min'] > 0) {
				$texts[] = $rule['text'];
			}
		}

		return self::toSentences($texts);
	}

	/**
	 * @param string[] $texts
	 * @return string
	 */
	protected static function toSentences(array $texts) {
		return $texts ? implode('. ', $texts).'.' : '';
	}

	/**
	 * @param string $password
	 * @param string $email
	 * @return bool Whether the password is the e-mail address or the part before its @ (case ignored)
	 */
	protected static function isPersonal($password, $email) {

		$email = mb_strtolower(trim((string) $email));

		if ($email === '') {
			return false;
		}

		$password = mb_strtolower((string) $password);
		$local = (string) strstr($email, '@', true);

		return ($password === $email || ($local !== '' && $password === $local));
	}

}
