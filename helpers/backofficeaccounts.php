<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxBackOfficeAccounts - the accounts of people who work IN the back office: who may be named
 * for the recommendations, what the pickers find, and how to write to them.
 *
 * Joomla and WordPress have one user table: a back-office user is an account of the website like any
 * other, and everything here answers with ConfigboxApprovalRecipients. Magento keeps two: admin users
 * (the back office) and customers (the website), each with ids of their own. There an id of a setting
 * like `recommendation_supervisor` is an ADMIN user's, the pickers offer the admin users whose role
 * opens ConfigBox, and a customer is never looked up - the same number is somebody else there.
 *
 * Use it where the named person works in the back office (ConfigboxRecommendationWorkflow::
 * getCurrentUserId() is the same side). People who decide approvals or price quotes may work on the
 * website: theirs are ConfigboxApprovalRecipients' accounts.
 *
 * @see docs/technical/com_configbox_recommendation_workflow.md ("Magento 2")
 */
class ConfigboxBackOfficeAccounts {

	/** @return bool Whether the back office has users of its own (Magento) */
	public static function areSeparate() {
		$platform = KenedoPlatform::p();
		return (method_exists($platform, 'backOfficeUsersAreStorefrontAccounts') && !$platform->backOfficeUsersAreStorefrontAccounts());
	}

	/** @return int The person at work: the admin user where the back office has its own, else the signed-in user */
	public static function getCurrentUserId() {
		$platform = KenedoPlatform::p();
		return (int) (self::areSeparate() ? $platform->getBackOfficeUserId() : $platform->getUserId());
	}

	/**
	 * @param int|string $userId
	 * @return object|null As ConfigboxApprovalRecipients::getAccount(): id, name, email, username, language, blocked
	 */
	public static function getAccount($userId) {

		if (!self::areSeparate()) {
			return ConfigboxApprovalRecipients::getAccount($userId);
		}

		$platform = KenedoPlatform::p();

		if (!(int) $userId || !method_exists($platform, 'getBackOfficeUserContact')) {
			return null;
		}

		$contact = $platform->getBackOfficeUserContact((int) $userId);

		return $contact ? (object) $contact : null;
	}

	/**
	 * The name to store or show for a back-office user - for the "who did it" of a record written in the back
	 * office (staff activity, privacy requests, a withdrawal recorded by hand ...). Pair it with getCurrentUserId():
	 * where the back office has users of its own, the platform's getUserFullName() would name the website's
	 * customer with the same number.
	 *
	 * @param int|string $userId An id from getCurrentUserId()
	 * @return string '' for nobody or an unknown id
	 */
	public static function getFullName($userId) {

		if (!(int) $userId) {
			return '';
		}

		if (!self::areSeparate()) {
			return trim((string) KenedoPlatform::p()->getUserFullName($userId));
		}

		$account = self::getAccount($userId);

		return ($account && isset($account->name)) ? trim((string) $account->name) : '';
	}

	/**
	 * For the pickers (adminpicker&task=staffaccounts).
	 *
	 * @param string $term
	 * @param int    $limit
	 * @return array[] value (id), text ("Name (e-mail)")
	 */
	public static function searchAccounts($term, $limit = 30) {

		if (!self::areSeparate()) {
			return ConfigboxApprovalRecipients::searchAccounts($term, $limit);
		}

		$term = trim((string) $term);
		$out = array();

		foreach ((array) KenedoPlatform::p()->getBackOfficeUsers() as $user) {
			if ($term === '' || mb_stripos($user->name.' '.$user->username.' '.$user->email, $term) !== false) {
				$out[] = array('value' => (string) $user->id, 'text' => ConfigboxApprovalRecipients::getAccountLabel($user));
			}
		}

		return array_slice($out, 0, $limit);
	}

	/**
	 * @param string $email
	 * @return int The account with that address, 0 for none
	 */
	public static function findAccountIdByEmail($email) {

		if (!self::areSeparate()) {
			return (int) ConfigboxApprovalRecipients::findAccountIdByEmail($email);
		}

		$email = trim((string) $email);

		foreach ((array) KenedoPlatform::p()->getBackOfficeUsers() as $user) {
			if ($email !== '' && strcasecmp((string) $user->email, $email) === 0) {
				return (int) $user->id;
			}
		}

		return 0;
	}

	/**
	 * @param int|string $userId
	 * @return object|null A recipient as ConfigboxApprovalRecipients::notify() takes it; null when the
	 *                     account is not there or blocked
	 */
	public static function getRecipient($userId) {

		if (!self::areSeparate()) {
			return ConfigboxApprovalRecipients::forAccountId($userId);
		}

		$account = self::getAccount($userId);

		if (!$account || $account->blocked) {
			return null;
		}

		return (object) array(
			'email' => $account->email,
			'name' => $account->name,
			'platformUserId' => $account->id,
			'canDecide' => false,
			'language' => $account->language,
			'zone' => ConfigboxTimeZoneHelper::getStoreZoneName(),
		);
	}

	/**
	 * @param int|string $userId
	 * @return bool Whether the account can open ConfigBox in the back office (true where the platform cannot say)
	 */
	public static function canOpenBackOffice($userId) {

		$platform = KenedoPlatform::p();

		if (self::areSeparate()) {
			foreach ((array) $platform->getBackOfficeUsers() as $user) {
				if ((int) $user->id === (int) $userId) {
					return true;
				}
			}
			return false;
		}

		return !method_exists($platform, 'isPlatformBackOfficeUser') || $platform->isPlatformBackOfficeUser($userId);
	}

	/** @return string The address the pickers search at */
	public static function getSearchUrl() {
		return KLink::getRoute('index.php?option=com_configbox&controller=adminpicker&task=staffaccounts&output_mode=view_only', false);
	}

	/** @return string Who can be picked, where that is not every account of the website; '' elsewhere */
	public static function getOfferedNote() {
		return self::areSeparate() ? KText::_('ACCOUNT_PICK_STAFF_ONLY', 'Only administration users whose role opens ConfigBox can be picked, not customers.') : '';
	}

}
