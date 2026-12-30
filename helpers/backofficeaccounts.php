<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccountPicker;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;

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
 * The name from before the namespaces. It only forwards: the work is in `Store\BackOffice\BackOfficeAccounts` (who
 * they are) and `BackOfficeAccountPicker` (what the pickers find). A store replaces those with a class at the same
 * path under `CbxCustom\` in its customization folder.
 *
 * @see docs/technical/com_configbox_recommendation_workflow.md ("Magento 2")
 */
class ConfigboxBackOfficeAccounts {

	/** Says that this is the component's forwarding class, not a store's copy of the old class */
	const CBX_FACADE = true;

	/** @return bool Whether the back office has users of its own (Magento) */
	public static function areSeparate() {
		return Cbx::get(BackOfficeAccounts::class)->areSeparate();
	}

	/** @return int The person at work: the admin user where the back office has its own, else the signed-in user */
	public static function getCurrentUserId() {
		return Cbx::get(BackOfficeAccounts::class)->getCurrentUserId();
	}

	/**
	 * @param int|string $userId
	 * @return object|null As ConfigboxApprovalRecipients::getAccount(): id, name, email, username, language, blocked
	 */
	public static function getAccount($userId) {
		return Cbx::get(BackOfficeAccounts::class)->getAccount((is_string($userId) || is_array($userId) || is_object($userId)) ? $userId : (int) $userId);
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
		return Cbx::get(BackOfficeAccounts::class)->getFullName((is_string($userId) || is_array($userId) || is_object($userId)) ? $userId : (int) $userId);
	}

	/**
	 * For the pickers (adminpicker&task=staffaccounts).
	 *
	 * @param string $term
	 * @param int    $limit
	 * @return array[] value (id), text ("Name (e-mail)")
	 */
	public static function searchAccounts($term, $limit = 30) {
		return Cbx::get(BackOfficeAccountPicker::class)->search((string) $term, is_float($limit) ? (int) $limit : $limit);
	}

	/**
	 * @param string $email
	 * @return int The account with that address, 0 for none
	 */
	public static function findAccountIdByEmail($email) {
		return Cbx::get(BackOfficeAccountPicker::class)->findIdByEmail((string) $email);
	}

	/**
	 * @param int|string $userId
	 * @return object|null A recipient as ConfigboxApprovalRecipients::notify() takes it; null when the
	 *                     account is not there or blocked
	 */
	public static function getRecipient($userId) {
		return Cbx::get(BackOfficeAccounts::class)->getRecipient((is_string($userId) || is_array($userId) || is_object($userId)) ? $userId : (int) $userId);
	}

	/**
	 * @param int|string $userId
	 * @return bool Whether the account can open ConfigBox in the back office (true where the platform cannot say)
	 */
	public static function canOpenBackOffice($userId) {
		return Cbx::get(BackOfficeAccounts::class)->canOpenBackOffice((is_string($userId) || is_array($userId) || is_object($userId)) ? $userId : (int) $userId);
	}

	/** @return string The address the pickers search at */
	public static function getSearchUrl() {
		return Cbx::get(BackOfficeAccountPicker::class)->getSearchUrl();
	}

	/** @return string Who can be picked, where that is not every account of the website; '' elsewhere */
	public static function getOfferedNote() {
		return Cbx::get(BackOfficeAccountPicker::class)->getOfferedNote();
	}

}
