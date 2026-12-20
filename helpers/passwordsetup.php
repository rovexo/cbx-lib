<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxPasswordSetup - the link a new customer chooses their own password with.
 *
 * WHY. An account the shop makes for somebody (the classic checkout, a quote request, the store's
 * "save order" - ConfigboxModelCustomers::registerPlatformUser()) gets a random password nobody knows.
 * The registration mail used to carry that password in plain text; it carries this link instead
 * (ConfigboxUserHelper::sendRegistrationEmail()). Same pattern as an invitation (ConfigboxInvitationHelper).
 *
 * HOW. A random 256-bit token, of which `#__cbx_password_setup` keeps only the SHA-256, valid for
 * getValidityDays() and once. Opening the link (GET, ConfigboxControllerPasswordsetup) shows the form and
 * changes nothing - mail scanners open links. Sending the form (POST) with a password that meets
 * ConfigboxPasswordRules sets it through the host (ConfigboxInvitationHelper::setHostPassword()), burns
 * the token and signs the person in.
 *
 * A HOST THAT OWNS THE PASSWORD FLOW (ConfigboxInvitationHelper::hostSetsPassword(), Magento) makes no
 * link: its own mail lets the person choose the password, and ours says so.
 *
 * Setting: password_setup_validity_days (Commerce settings store; default 7).
 *
 * @see docs/technical/com_configbox_emails.md
 */
class ConfigboxPasswordSetup {

	const DEFAULT_VALIDITY_DAYS = 7;

	/** The Commerce setting a store changes the validity with, in days */
	const SETTING_VALIDITY = 'password_setup_validity_days';

	/**
	 * @return int
	 */
	public static function getValidityDays() {
		$days = (int) ConfigboxCommerce2Settings::get(self::SETTING_VALIDITY, (string) self::DEFAULT_VALIDITY_DAYS);
		return ($days > 0) ? $days : self::DEFAULT_VALIDITY_DAYS;
	}

	/**
	 * @param string $token
	 * @return string
	 */
	public static function hashToken($token) {
		return hash('sha256', (string) $token);
	}

	/**
	 * A new link for a shop account - the token is returned once and never stored.
	 *
	 * @param int    $cbUserId    ConfigBox user id
	 * @param string $languageTag The language the page opens in ('' the current one)
	 * @return string The absolute address, '' where the host sets passwords itself or nothing could be stored
	 */
	public static function createLink($cbUserId, $languageTag = '') {

		if ((int) $cbUserId <= 0 || ConfigboxInvitationHelper::hostSetsPassword()) {
			return '';
		}

		$token = bin2hex(random_bytes(32));
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$expires = gmdate('Y-m-d H:i:s', time() + self::getValidityDays() * 86400);

		try {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("INSERT INTO `#__cbx_password_setup` (`user_id`, `token_hash`, `created_at`, `expires_at`) VALUES (:user, :hash, :now, :expires)",
				array('user' => (int) $cbUserId, 'hash' => self::hashToken($token), 'now' => $now, 'expires' => $expires));
			$db->query();
		}
		catch (Exception $e) {
			KLog::log('Could not store a password link for customer '.(int) $cbUserId.': '.$e->getMessage(), 'error');
			return '';
		}

		return ConfigboxInvitationHelper::getStorefrontUrl(self::getPageLink($token), $languageTag);
	}

	/**
	 * @param string $token
	 * @return string The storefront page, unrouted
	 */
	public static function getPageLink($token = '') {
		return 'index.php?option=com_configbox&controller=passwordsetup'.(($token !== '') ? '&token='.rawurlencode((string) $token) : '');
	}

	/**
	 * Where somebody goes once the password is set: the customer area with Commerce, else the account page.
	 *
	 * @return string Unrouted
	 */
	public static function getLandingLink() {
		return ConfigboxCommerce2Settings::isEnabled() ? ConfigboxCommerce2CustomerArea::getAreaLink() : 'index.php?option=com_configbox&view=user';
	}

	/**
	 * The open link of a token, with the account's e-mail address and names.
	 *
	 * @param string $token
	 * @return object|null id, user_id, email, first_name, last_name, platform_user_id - null when the link
	 *                     does not work (unknown, used, expired)
	 */
	public static function getOpen($token) {

		if (preg_match('/^[a-f0-9]{64}$/', (string) $token) !== 1) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT s.`id`, s.`user_id`, u.`billing_email` AS `email`, u.`billing_first_name` AS `first_name`,
				u.`billing_last_name` AS `last_name`, u.`platform_user_id`
			FROM `#__cbx_password_setup` AS s
			JOIN `#__configbox_users` AS u ON u.`id` = s.`user_id`
			WHERE s.`token_hash` = :hash AND s.`used_at` IS NULL AND s.`expires_at` > :now",
			array('hash' => self::hashToken($token), 'now' => gmdate('Y-m-d H:i:s')));
		$row = $db->loadObject();

		return ($row && (int) $row->platform_user_id > 0) ? $row : null;
	}

	/**
	 * Sets the password a person chose with their link, and signs them in.
	 *
	 * @param string $token
	 * @param string $password
	 * @param string $password2
	 * @return array outcome (dead | invalid | failed | signed_in | set), errors (rule key => text), setup (the row)
	 */
	public static function setPassword($token, $password, $password2) {

		$result = array('outcome' => 'dead', 'errors' => array(), 'setup' => null);

		$setup = self::getOpen($token);

		if (!$setup) {
			return $result;
		}

		$result['setup'] = $setup;

		$errors = ConfigboxPasswordRules::check((string) $password, (string) $setup->email);

		if (!$errors && (string) $password !== (string) $password2) {
			$errors['repeat'] = KText::_('INVITATION_PASSWORD_REPEAT_MISMATCH', 'The two passwords are not the same.');
		}

		if ($errors) {
			$result['outcome'] = 'invalid';
			$result['errors'] = $errors;
			return $result;
		}

		// The link works once: whoever gets the row first has it.
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_password_setup` SET `used_at` = :now WHERE `id` = :id AND `used_at` IS NULL",
			array('now' => gmdate('Y-m-d H:i:s'), 'id' => (int) $setup->id));
		$db->query();

		if ((int) $db->getAffectedRows() !== 1) {
			$result['setup'] = null;
			return $result;
		}

		$stored = ConfigboxInvitationHelper::setHostPassword((int) $setup->platform_user_id, (string) $password);

		if (!$stored['ok']) {
			// Handed back: the person can try again with the same link.
			$db->setPreparedQuery("UPDATE `#__cbx_password_setup` SET `used_at` = NULL WHERE `id` = :id", array('id' => (int) $setup->id));
			$db->query();
			KLog::log('Customer '.(int) $setup->user_id.' could not set a password with the link: '.$stored['code'].'.', 'error');
			$result['outcome'] = 'failed';
			return $result;
		}

		// Every other link of the account stops working: the password is chosen.
		$db->setPreparedQuery("UPDATE `#__cbx_password_setup` SET `used_at` = :now WHERE `user_id` = :user AND `used_at` IS NULL",
			array('now' => gmdate('Y-m-d H:i:s'), 'user' => (int) $setup->user_id));
		$db->query();

		$result['outcome'] = ConfigboxUserHelper::loginUser((int) $setup->user_id) ? 'signed_in' : 'set';

		return $result;
	}

}
