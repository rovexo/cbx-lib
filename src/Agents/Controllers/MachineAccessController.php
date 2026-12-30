<?php

namespace Rovexo\CbxCore\Agents\Controllers;

use ConfigboxAgentAccess;
use ConfigboxFormTokenHelper;
use ConfigboxMachineAccess;
use ConfigboxPunchoutHelper;
use ConfigboxUserHelper;
use ConfigboxXhrFormHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use KSession;
use Rovexo\CbxCore\Agents\Controllers\MachineAccessController as ConfigboxControllerMachineaccess;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function in_array;
use function sprintf;
use function strtoupper;

/**
 * ConfigboxControllerMachineaccess - the customer's tasks for system accesses (purchasing and ERP
 * systems), posted from the "Systems" part of the AI agents section (views/agentaccess/tmpl/systems.php)
 * in the customer area, the partner area or the page of its own. Every task comes back to that page.
 *
 * Who may do what is ConfigboxMachineAccess's to say (getContext(), mayManage()); the tasks only
 * check that a signed-in customer posted the form with its token.
 *
 * @see ConfigboxMachineAccess
 */
#[LegacyName('ConfigboxControllerMachineaccess')]
class MachineAccessController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'machineaccess';

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * A new secret, the sign-in method and the limits change the access.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'secret'   => KenedoController::GUARD_FORM,
			'signin'   => KenedoController::GUARD_FORM,
			'settings' => KenedoController::GUARD_FORM,
		);
	}

	/** Field names of the form => the service's names. */
	const FIELD_MAP = array(
		'name'                  => 'machine_name',
		'software'              => 'machine_software',
		'purpose'               => 'machine_purpose',
		'contact_name'          => 'machine_contact_name',
		'contact_email'         => 'machine_contact_email',
		'volume'                => 'machine_volume',
		'powers'                => 'machine_powers',
		'order_limit_net'       => 'machine_order_limit_net',
		'order_limit_month_net' => 'machine_order_limit_month_net',
		'punchout'              => 'machine_punchout',
		'ip_allowlist'          => 'machine_ip_allowlist',
	);

	/** Where a refused form's values wait for the next rendering (plain form only). */
	const FORM_SESSION_KEY = 'machine_access_form';

	protected function getDefaultModel() {
		return NULL;
	}

	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAgentaccess');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	function display() {
		$this->redirectBack();
	}

	/** @return int The signed-in customer's id, from the session; 0 for a visitor. */
	protected function getCustomerId() {

		if (KenedoPlatform::p()->isLoggedIn() == false) {
			return 0;
		}

		$user = ConfigboxUserHelper::getUser();

		return ($user && (int) $user->is_temporary === 0) ? (int) ConfigboxUserHelper::getUserId() : 0;
	}

	/** @return int The customer for a task that changes something, or 0 (and the refusal answered). */
	protected function guard() {

		$cbUserId = $this->getCustomerId();
		$isPost = (isset($_SERVER['REQUEST_METHOD']) && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST');

		if ($cbUserId === 0 || $isPost == false) {
			$this->refuse(KText::_('AGENT_PAGE_SIGN_IN_FIRST', 'Please sign in to see how to use an AI assistant with your account.'));
			return 0;
		}

		if (ConfigboxXhrFormHelper::hasValidToken() == false) {
			$this->refuse(ConfigboxFormTokenHelper::getRefusalMessage());
			return 0;
		}

		return $cbUserId;
	}

	protected function redirectBack() {
		$this->setRedirect(KLink::getRoute(ConfigboxAgentAccess::getPageLink(), false).'#machine-access');
		$this->redirect();
	}

	protected function done($message) {

		if (ConfigboxXhrFormHelper::isXhr()) {
			$this->sendJsonResponse(ConfigboxXhrFormHelper::getDoneAnswer($message, ConfigboxAgentAccess::getPageLink()));
			return;
		}

		KenedoPlatform::p()->sendSystemMessage($message, 'notice');
		$this->redirectBack();
	}

	protected function refuse($message, array $issues = array()) {

		if (ConfigboxXhrFormHelper::isXhr()) {
			$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer($message, $issues));
			return;
		}

		KenedoPlatform::p()->sendSystemMessage($message, 'error');
		$this->redirectBack();
	}

	/** Ask for an access - or set it up at once, where the store allows systems always. */
	function request() {

		$cbUserId = $this->guard();
		if (!$cbUserId) { return; }

		$fields = array();
		foreach (self::FIELD_MAP as $name => $formName) {
			$fields[$name] = KRequest::getString($formName, '');
		}

		try {
			$result = ConfigboxMachineAccess::request($cbUserId, $fields);
			KSession::delete(self::FORM_SESSION_KEY);
		}
		catch (KenedoValidationException $e) {
			if (!ConfigboxXhrFormHelper::isXhr()) {
				KSession::set(self::FORM_SESSION_KEY, $fields);
			}
			$this->refuse($e->getMessage(), ConfigboxXhrFormHelper::getIssues($e, self::FIELD_MAP));
			return;
		}
		catch (Exception $e) {
			KLog::log('Setting up a system access for customer '.$cbUserId.' failed: '.$e->getMessage(), 'error');
			$this->refuse(KText::_('MACHINE_ACCESS_FAILED', 'That did not work. Please try again or contact us.'));
			return;
		}

		$this->done($result['created']
			? KText::_('MACHINE_ACCESS_CREATED_MESSAGE', 'The access is set up. Copy the secret now - it is shown only this once.')
			: KText::_('MACHINE_ACCESS_REQUESTED_MESSAGE', 'Thank you - we have your request and will write to you as soon as it is decided.'));
	}

	/** A new secret (the first one after the store approved, or one that replaces the old). */
	function secret() {

		$cbUserId = $this->guard();
		if (!$cbUserId) { return; }

		$which = KRequest::getKeyword('which', 'client');
		$which = in_array($which, array('punchout', 'api_key'), true) ? $which : 'client';
		$overlap = ConfigboxPunchoutHelper::normaliseOverlap(KRequest::getInt('overlap', 0));

		try {
			ConfigboxMachineAccess::newSecret(KRequest::getInt('access_id'), $cbUserId, $which, $overlap);
		}
		catch (Exception $e) {
			$this->refuse($e->getMessage());
			return;
		}

		if ($which === 'api_key') {
			$this->done(KText::_('MACHINE_ACCESS_API_KEY_MESSAGE', 'Here is the new API key. Copy it now - it is shown only this once. The old one does not work any more.'));
			return;
		}

		$this->done($overlap
			? KText::_('MACHINE_ACCESS_SECRET_OVERLAP_MESSAGE', 'Here is the new secret. Copy it now - it is shown only this once. The old one keeps working until the time shown below.')
			: KText::_('MACHINE_ACCESS_SECRET_MESSAGE', 'Here is the new secret. Copy it now - it is shown only this once. The old one does not work any more.'));
	}

	/** How the system signs in: secret, key (private_key_jwt) or API key. */
	function signin() {

		$cbUserId = $this->guard();
		if (!$cbUserId) { return; }

		$method = KRequest::getKeyword('auth_method', '');

		try {
			ConfigboxMachineAccess::setSignIn(KRequest::getInt('access_id'), $cbUserId, $method, array(
				'public_key_pem' => KRequest::getVar('public_key_pem', '', 'METHOD'),
				'jwks_url'       => KRequest::getString('jwks_url', ''),
			));
		}
		catch (KenedoValidationException $e) {
			$this->refuse($e->getMessage(), ConfigboxXhrFormHelper::getIssues($e));
			return;
		}
		catch (Exception $e) {
			KLog::log('Changing how system access '.KRequest::getInt('access_id').' signs in failed: '.$e->getMessage(), 'error');
			$this->refuse(KText::_('MACHINE_ACCESS_FAILED', 'That did not work. Please try again or contact us.'));
			return;
		}

		$messages = array(
			ConfigboxMachineAccess::AUTH_SECRET  => KText::_('MACHINE_ACCESS_SIGNIN_SECRET_MESSAGE', 'The system signs in with a secret now. Copy it - it is shown only this once.'),
			ConfigboxMachineAccess::AUTH_KEY     => KText::_('MACHINE_ACCESS_SIGNIN_KEY_MESSAGE', 'The system signs in with its key now. A secret or API key it used before does not work any more.'),
			ConfigboxMachineAccess::AUTH_API_KEY => KText::_('MACHINE_ACCESS_SIGNIN_API_KEY_MESSAGE', 'The system signs in with an API key now. Copy it - it is shown only this once.'),
		);

		$this->done($messages[$method]);
	}

	/** Limits and addresses of an access. */
	function settings() {

		$cbUserId = $this->guard();
		if (!$cbUserId) { return; }

		$accessId = KRequest::getInt('access_id');

		try {
			ConfigboxMachineAccess::saveSettings($accessId, $cbUserId, array(
				'order_limit_net'       => KRequest::getString('order_limit_net', ''),
				'order_limit_month_net' => KRequest::getString('order_limit_month_net', ''),
				'ip_allowlist'          => KRequest::getString('ip_allowlist', ''),
			));
		}
		catch (KenedoValidationException $e) {
			$this->refuse($e->getMessage(), ConfigboxXhrFormHelper::getIssues($e));
			return;
		}

		$this->done(KText::_('MACHINE_ACCESS_SETTINGS_SAVED', 'Saved.'));
	}

	/** End an access, or withdraw a request that waits. */
	function revoke() {

		$cbUserId = $this->guard();
		if (!$cbUserId) { return; }

		try {
			$access = ConfigboxMachineAccess::revoke(KRequest::getInt('access_id'), 'customer', $cbUserId);
		}
		catch (Exception $e) {
			$this->refuse($e->getMessage());
			return;
		}

		$this->done(sprintf(KText::_('MACHINE_ACCESS_ENDED_MESSAGE', 'The access of %s has ended. The system cannot sign in any more.'), $access->name));
	}

	/**
	 * "Check the setup": every gate the system's calls pass, in words. JSON for the page's button;
	 * nothing is changed.
	 */
	function check() {

		$cbUserId = $this->getCustomerId();
		$access = ConfigboxMachineAccess::get(KRequest::getInt('access_id'));

		if (!$cbUserId || !ConfigboxMachineAccess::mayManage($access, $cbUserId)) {
			$this->sendJsonResponse(array('success' => false, 'checks' => array()));
			return;
		}

		$checks = ConfigboxMachineAccess::checkSetup($access);
		$ok = true;
		foreach ($checks as $check) {
			$ok = $ok && $check['ok'];
		}

		$this->sendJsonResponse(array('success' => true, 'ok' => $ok, 'checks' => $checks, 'lastUsed' => ConfigboxMachineAccess::getLastUsed($access)));
	}

}
