<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdmindashboard extends KenedoController {

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * Ignoring a setup check is stored.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'ignoreSetupCheck' => KenedoController::GUARD_FORM,
			// Asks the site for its own test files and keeps the answer - nothing of the store changes, so a plain link does.
			'checkPrivateFolders' => KenedoController::GUARD_NONE,
		);
	}

	/**
	 * @return ConfigboxModelDashboard
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelDashboard');
	}

	/**
	 * @return ConfigboxViewAdmindashboard
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdmindashboard');
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewList() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewForm() {
		return NULL;
	}

	function removeFileStructureWarning() {

		// This task had no authorization call at all. Joomla's admin area still gated it - an anonymous
		// request gets a 403 from the host - but that is the host's login, not ConfigBox's permission:
		// any logged-in backend user could dismiss the warning whether or not they may manage ConfigBox.
		$this->isAuthorized() or $this->abortUnauthorized();

		$db = KenedoPlatform::getDb();
		$query = "DELETE FROM `#__configbox_system_vars` WHERE `key` = 'folder_movings'";
		$db->setQuery($query);
		$db->query();

		// It also answered with an empty body, which a caller cannot tell apart from a crash.
		ConfigboxApiResponse::ok(array('dismissed' => true))->send();

	}

	/**
	 * "Check again" of the dashboard's private folders item: asks the website again whether the private folders
	 * can be opened from the web (ConfigboxPrivateFolders), then back to the dashboard.
	 */
	function checkPrivateFolders() {

		$this->isAuthorized() or $this->abortUnauthorized();

		ConfigboxPrivateFolders::getStatus(true);

		KenedoPlatform::p()->redirect(KLink::getRoute('index.php?option=com_configbox&controller=admindashboard', false));
	}

	// ================================================================================================
	// Setup checklist (ConfigboxSetupChecks) - what the store asks of whoever may change its settings
	// ================================================================================================

	/**
	 * @return bool Whether the user may act on the checklist: change ConfigBox's settings. Answered
	 *              with a 403 otherwise.
	 */
	protected function mayActOnSetupChecks() {

		$this->isAuthorized() or $this->abortUnauthorized();

		// These tasks change the store (and, for groups, the host's permissions): never from a plain link.
		if (!isset($_SERVER['REQUEST_METHOD']) || strtoupper((string) $_SERVER['REQUEST_METHOD']) !== 'POST') {
			ConfigboxApiResponse::forbidden('POST_REQUIRED', KText::_('SETUP_CHECK_NOT_PERMITTED', 'Only somebody who may change the settings can do this.'))->send();
			return false;
		}

		// ...nor from a form another site posts through the admin's browser: the card carries this session's token.
		if (ConfigboxFormTokenHelper::requestHasValidToken() == false) {
			ConfigboxApiResponse::forbidden('INVALID_TOKEN', ConfigboxFormTokenHelper::getRefusalMessage())->send();
			return false;
		}

		if (ConfigboxBackOfficePermissions::canEditSettings() == false) {
			ConfigboxApiResponse::forbidden('NOT_PERMITTED', KText::_('SETUP_CHECK_NOT_PERMITTED', 'Only somebody who may change the settings can do this.'))->send();
			return false;
		}

		return true;
	}

	/**
	 * Ignore a checklist item (ignored=1) or bring it back (ignored=0). Parameters: key, ignored.
	 */
	function ignoreSetupCheck() {

		if ($this->mayActOnSetupChecks() == false) {
			return;
		}

		$key = KRequest::getKeyword('key', '');
		$ignored = (KRequest::getInt('ignored', 1) === 1);

		ConfigboxSetupChecks::setIgnored($key, $ignored);

		ConfigboxApiResponse::ok(array('key' => $key, 'ignored' => $ignored, 'ignoredKeys' => ConfigboxSetupChecks::getIgnoredKeys()))->send();
	}

	/**
	 * Create the user groups the store's kinds of account are missing, and put the regional sales
	 * managers' logins into theirs. Only for a Super User: the groups it makes may log in to the
	 * administrator.
	 */
	function createPlatformGroups() {

		if ($this->mayActOnSetupChecks() == false) {
			return;
		}

		if (KenedoPlatform::p()->getBackOfficeAccessLevel(KenedoPlatform::p()->getBackOfficeUserId()) !== 'full') {
			ConfigboxApiResponse::forbidden('NOT_PERMITTED', KText::_('SETUP_CHECK_GROUPS_SUPER_USER', 'Only a Super User can create user groups.'))->send();
			return;
		}

		$result = ConfigboxSetupGroups::createMissing();

		if ($result['failed']) {
			ConfigboxApiResponse::serverError('GROUPS_NOT_CREATED', sprintf(KText::_('SETUP_CHECK_GROUPS_FAILED', 'These groups could not be created: %s'), implode(', ', $result['failed'])))->send();
			return;
		}

		ConfigboxApiResponse::ok($result + array('missing' => ConfigboxSetupGroups::getMissingRoles()))->send();
	}

	/**
	 * Create the storefront's missing menu items, in the main menu of each language.
	 */
	function createMenuItems() {

		if ($this->mayActOnSetupChecks() == false) {
			return;
		}

		$result = ConfigboxSetupMenu::createMissing();

		if ($result['failed']) {
			ConfigboxApiResponse::serverError('MENU_ITEMS_NOT_CREATED', sprintf(KText::_('SETUP_CHECK_MENU_FAILED', 'These menu items could not be created: %s'), implode('; ', $result['failed'])))->send();
			return;
		}

		ConfigboxApiResponse::ok($result + array('missing' => count(ConfigboxSetupMenu::getMissing())))->send();
	}

}
