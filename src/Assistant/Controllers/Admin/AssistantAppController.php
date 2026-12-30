<?php

namespace Rovexo\CbxCore\Assistant\Controllers\Admin;

use ConfigboxApiResponse;
use ConfigboxAssistantApp;
use ConfigboxAssistantAppTools;
use ConfigboxAssistantTabs;
use ConfigboxBackOfficeAccounts;
use ConfigboxBackOfficePermissions;
use ConfigboxBuilderSession;
use Exception;
use KenedoLanguageHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Assistant\Controllers\Admin\AssistantAppController as ConfigboxControllerAdminassistantapp;
use Rovexo\CbxCore\Assistant\Views\Admin\AssistantAppView as ConfigboxViewAdminassistantapp;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function in_array;
use function is_array;
use function json_decode;

/**
 * The browser's side of an administrator's own Claude app (ConfigboxAssistantApp): the question whether to connect it,
 * the open tabs that follow it, and pausing or ending it.
 *
 * The name starts with "admin", so every task needs the back office's permission; in the builder on the storefront the
 * administrator is the one it was opened for, as in ConfigboxControllerAdminassistant.
 */
#[LegacyName('ConfigboxControllerAdminassistantapp')]
class AssistantAppController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminassistantapp';

	/** @return string[] */
	protected function getTaskGuards() {
		return array(
			'connect'    => KenedoController::GUARD_FORM,
			'decline'    => KenedoController::GUARD_FORM,
			'report'     => KenedoController::GUARD_FORM,
			'leave'      => KenedoController::GUARD_FORM,
			'setPaused'  => KenedoController::GUARD_FORM,
			'disconnect' => KenedoController::GUARD_FORM,
		);
	}

	/**
	 * @param string $task
	 * @return bool
	 */
	public function isAuthorized($task = '') {

		// Connecting is asked in the back office only, where the platform has signed the administrator in
		if (in_array($task, array('', 'display', 'connect', 'decline'), true)) {
			return parent::isAuthorized($task);
		}

		return ConfigboxBuilderSession::actAsAdministrator() || parent::isAuthorized($task);
	}

	protected function getDefaultModel() {
		return NULL;
	}

	/** @return ConfigboxViewAdminassistantapp */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdminassistantapp');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/** "Connect": back to the app with a code. */
	function connect() {

		$this->isAuthorized('connect') or $this->abortUnauthorized();

		$secret = KRequest::getString('request', '');
		$request = ConfigboxAssistantApp::getRequest($secret);

		// The page itself says what is wrong
		if ($request === null || ConfigboxAssistantApp::mayReturnTo($request['redirect_uri']) == false) {
			$this->display();
			return;
		}

		try {
			$code = ConfigboxAssistantApp::approve($secret, ConfigboxBackOfficeAccounts::getCurrentUserId());
		}
		catch (Exception $e) {
			$this->display();
			return;
		}

		KenedoPlatform::p()->redirect(ConfigboxAssistantApp::getReturnUrl($request['redirect_uri'], array('code' => $code, 'state' => $request['state'])));
	}

	/** "Cancel": the app is told so. */
	function decline() {

		$this->isAuthorized('decline') or $this->abortUnauthorized();

		$secret = KRequest::getString('request', '');
		$request = ConfigboxAssistantApp::getRequest($secret);

		if ($request === null || ConfigboxAssistantApp::mayReturnTo($request['redirect_uri']) == false) {
			$this->display();
			return;
		}

		ConfigboxAssistantApp::forgetRequest($secret);

		KenedoPlatform::p()->redirect(ConfigboxAssistantApp::getReturnUrl($request['redirect_uri'], array('error' => 'access_denied', 'error_description' => 'The administrator declined.', 'state' => $request['state'])));
	}

	/** An open tab says what it shows and how far it has come, and gets the app's next steps. */
	function report() {

		$this->isAuthorized('report') or $this->abortUnauthorized();

		$userId = ConfigboxBackOfficeAccounts::getCurrentUserId();
		$connections = ConfigboxAssistantApp::isAllowed() ? ConfigboxAssistantApp::getConnections($userId) : array();

		if (!$connections) {
			ConfigboxApiResponse::ok(array('isConnected' => false))->send();
			return;
		}

		$screen = json_decode(KRequest::getVar('screen', '', 'METHOD', 'raw'), true);
		$since = KRequest::getString('lastEventId', '');

		// The steps are worded for the page that asks (ConfigboxAdminAssistantHelper::describeEvents()):
		// in its language, where the shop has it switched on - otherwise as the request comes.
		$locale = (is_array($screen) && isset($screen['locale']) && is_string($screen['locale'])) ? $screen['locale'] : '';

		if ($locale !== '' && $locale !== KText::getLanguageTag() && in_array($locale, KenedoLanguageHelper::getActiveLanguageTags(), true)) {
			KText::setLanguage($locale);
		}

		$steps = ConfigboxAssistantAppTools::getSteps($userId, ($since === '') ? null : (int) $since);

		$isFollowing = ConfigboxAssistantTabs::keepReport($userId, KRequest::getString('tab', ''), KRequest::getKeyword('surface', ''), array(
			'isUsed'      => KRequest::getInt('isUsed', 0) === 1,
			// A new tab has done all that was before it
			'lastEventId' => ($since === '') ? $steps['lastEventId'] : (int) $since,
			'screen'      => is_array($screen) ? $screen : null,
			'place'       => (array) json_decode(KRequest::getString('place', '[]'), true),
		));

		$apps = ConfigboxAssistantApp::describeConnections($connections);
		$answer = array('isConnected' => true, 'isFollowing' => $isFollowing, 'isPaused' => $apps[0]['isPaused'], 'apps' => $apps) + $steps;

		// A page that has just been loaded shows what happened before it
		if (KRequest::getInt('withHistory', 0) === 1) {
			$answer['history'] = ConfigboxAssistantAppTools::getLatestSteps($userId);
		}

		ConfigboxApiResponse::ok($answer)->send();
	}

	/** A tab closes or loads another page. */
	function leave() {
		$this->isAuthorized('leave') or $this->abortUnauthorized();
		ConfigboxAssistantTabs::leave(ConfigboxBackOfficeAccounts::getCurrentUserId(), KRequest::getString('tab', ''));
		ConfigboxApiResponse::ok(array())->send();
	}

	/** @return int|null Whose apps this administrator may pause and end: their own, or with the settings anybody's */
	protected function getOwnerFilter() {
		return ConfigboxBackOfficePermissions::canEditSettings() ? null : ConfigboxBackOfficeAccounts::getCurrentUserId();
	}

	/** Pauses an app, or lets it go on. */
	function setPaused() {

		$this->isAuthorized('setPaused') or $this->abortUnauthorized();

		if (ConfigboxAssistantApp::setPaused(KRequest::getInt('id', 0), $this->getOwnerFilter(), KRequest::getInt('paused', 0) === 1) == false) {
			ConfigboxApiResponse::notFound('CONNECTION_UNKNOWN', KText::_('ASSISTANT_APP_UNKNOWN', 'This connection does not exist any more.'))->send();
			return;
		}

		ConfigboxApiResponse::ok(array('isPaused' => KRequest::getInt('paused', 0) === 1))->send();
	}

	/** Ends a connection. */
	function disconnect() {

		$this->isAuthorized('disconnect') or $this->abortUnauthorized();

		if (ConfigboxAssistantApp::disconnect(KRequest::getInt('id', 0), $this->getOwnerFilter()) == false) {
			ConfigboxApiResponse::notFound('CONNECTION_UNKNOWN', KText::_('ASSISTANT_APP_UNKNOWN', 'This connection does not exist any more.'))->send();
			return;
		}

		ConfigboxApiResponse::ok(array())->send();
	}

}
