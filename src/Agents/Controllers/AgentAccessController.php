<?php

namespace Rovexo\CbxCore\Agents\Controllers;

use ConfigboxAgentAccess;
use ConfigboxAgentPermission;
use ConfigboxApiActivityHelper;
use ConfigboxCommerce2CustomerArea;
use ConfigboxCommerce2Mandate;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2Settings;
use ConfigboxCustomerApiKeys;
use ConfigboxCustomerWebhooks;
use ConfigboxFormTokenHelper;
use ConfigboxUserHelper;
use ConfigboxWebhookHelper;
use ConfigboxXhrFormHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use KSession;
use Rovexo\CbxCore\Agents\Controllers\AgentAccessController as ConfigboxControllerAgentaccess;
use Rovexo\CbxCore\Agents\Views\AgentAccessView as ConfigboxViewAgentaccess;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_map;
use function reset;
use function sprintf;
use function str_replace;
use function strtoupper;
use function trim;

/**
 * ConfigboxControllerAgentaccess — the storefront page "AI agents": what an AI assistant can do in
 * this shop, how to connect one, the request to be enabled (where the store enables accounts on
 * request), the person's connections and the limits they set for them.
 *
 * The page of its own is for customers who buy directly. Somebody of a sales partner has the same
 * content as the section "AI agents" of the partner area and is sent there; the forms of both post
 * to the tasks here and come back to where they were sent from.
 *
 * @see ConfigboxAgentAccess
 * @see docs/technical/com_configbox_agent_access_and_order_approval.md
 */
#[LegacyName('ConfigboxControllerAgentaccess')]
class AgentAccessController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'agentaccess';

	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewAgentaccess
	 */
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

		if ($this->getCustomerId() === 0) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('AGENT_PAGE_SIGN_IN_FIRST', 'Please sign in to see how to use an AI assistant with your account.'), 'notice');
			$this->setRedirect(ConfigboxCommerce2Partner::getLoginUrl(ConfigboxAgentAccess::getStandaloneLink()));
			$this->redirect();
			return;
		}

		// Somebody of a sales partner works in the partner area: the section is there.
		if (ConfigboxCommerce2Settings::isEnabled() && ConfigboxCommerce2Partner::isCurrentUserInArea()) {
			$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('agents'), false));
			$this->redirect();
			return;
		}

		// Everybody else who has the customer area finds it there, as a tab.
		if (ConfigboxCommerce2CustomerArea::isCurrentUserInArea()) {
			$this->setRedirect(KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('agents'), false));
			$this->redirect();
			return;
		}

		$this->getDefaultView()->display();
	}

	/**
	 * @return int The signed-in customer's ConfigBox user id - from the session, never from the
	 *             request. 0 for a visitor.
	 */
	protected function getCustomerId() {

		if (KenedoPlatform::p()->isLoggedIn() == false) {
			return 0;
		}

		$user = ConfigboxUserHelper::getUser();

		return ($user && (int) $user->is_temporary === 0) ? (int) ConfigboxUserHelper::getUserId() : 0;
	}

	/**
	 * @return int The customer's id for a task that changes something: 0 - and the refusal answered -
	 *             unless the request was sent with POST by somebody signed in, with the form token.
	 */
	protected function guard() {

		$cbUserId = $this->getCustomerId();
		$isPost = (isset($_SERVER['REQUEST_METHOD']) && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST');

		if ($cbUserId === 0 || $isPost == false) {

			if (ConfigboxXhrFormHelper::isXhr()) {
				$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer(KText::_('AGENT_PAGE_SIGN_IN_FIRST', 'Please sign in to see how to use an AI assistant with your account.')));
				return 0;
			}

			$this->setRedirect(KLink::getRoute(ConfigboxAgentAccess::getStandaloneLink(), false));
			$this->redirect();
			return 0;
		}

		if (ConfigboxXhrFormHelper::hasValidToken() == false) {
			$this->refuse(ConfigboxFormTokenHelper::getRefusalMessage());
			return 0;
		}

		return $cbUserId;
	}

	/** Back to the page the form was sent from: the partner area's section or the page of its own. */
	protected function redirectBack($anchor = '') {
		$this->setRedirect(KLink::getRoute(ConfigboxAgentAccess::getPageLink(), false).(($anchor !== '') ? '#'.$anchor : ''));
		$this->redirect();
	}

	/**
	 * It worked: the page's script (configbox/xhrforms) is told to show the section as it is now, the
	 * plain form goes back to it with the sentence as a message.
	 *
	 * @param string $message
	 * @param string $anchor Where on the page the plain form comes back to
	 */
	protected function done($message, $anchor = '') {

		if (ConfigboxXhrFormHelper::isXhr()) {
			$this->sendJsonResponse(ConfigboxXhrFormHelper::getDoneAnswer($message, ConfigboxAgentAccess::getPageLink()));
			return;
		}

		KenedoPlatform::p()->sendSystemMessage($message, 'notice');
		$this->redirectBack($anchor);
	}

	/**
	 * It was refused: the script marks the fields named, the plain form goes back with the sentence.
	 *
	 * @param string   $message
	 * @param string[] $issues field name => message
	 * @param string   $anchor
	 */
	protected function refuse($message, array $issues = array(), $anchor = '') {

		if (ConfigboxXhrFormHelper::isXhr()) {
			$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer($message, $issues));
			return;
		}

		KenedoPlatform::p()->sendSystemMessage($message, 'error');
		$this->redirectBack($anchor);
	}

	/** The request to be enabled for AI agent use. */
	function request() {

		$cbUserId = $this->guard();
		if (!$cbUserId) { return; }

		$fields = array(
			'company_name' => KRequest::getString('agent_company', ''),
			'software'     => KRequest::getString('agent_software', ''),
			'purpose'      => KRequest::getString('agent_purpose', ''),
			'intent'       => KRequest::getKeyword('agent_intent', 'read'),
		);

		try {
			ConfigboxAgentAccess::fileRequest($cbUserId, $fields);
			KSession::delete('agent_access_request');
		}
		catch (KenedoValidationException $e) {
			// What was typed comes back with the message (the script keeps it in the form anyway).
			if (!ConfigboxXhrFormHelper::isXhr()) {
				KSession::set('agent_access_request', $fields);
			}
			$this->refuse($e->getMessage(), ConfigboxXhrFormHelper::getIssues($e, array('company_name' => 'agent_company', 'software' => 'agent_software', 'purpose' => 'agent_purpose', 'intent' => 'agent_intent')), 'agent-access-status');
			return;
		}
		catch (Exception $e) {
			KLog::log('Filing the AI agent request of customer '.$cbUserId.' failed: '.$e->getMessage(), 'error');
			if (!ConfigboxXhrFormHelper::isXhr()) {
				KSession::set('agent_access_request', $fields);
			}
			$this->refuse(KText::_('AGENT_REQUEST_FAILED', 'Your request could not be sent. Please try again or contact us.'), array(), 'agent-access-status');
			return;
		}

		$this->done(KText::_('AGENT_REQUEST_SENT', 'Thank you - we have your request and will write to you as soon as it is decided.'), 'agent-access-status');
	}

	/** What one of the customer's connections may order by itself. Both fields empty: no limit. */
	function saveLimits() {

		$cbUserId = $this->guard();
		if (!$cbUserId) { return; }

		$perOrder = trim(KRequest::getString('order_limit_net', ''));
		$perMonth = trim(KRequest::getString('order_limit_month_net', ''));

		// A figure, or nothing: something else is not silently read as "no limit". Each refused field
		// is marked where it stands, with what was typed (ConfigboxViewAgentaccess::$limitsRefusal).
		$issues = array();

		if ($perOrder !== '' && ConfigboxCommerce2Mandate::normaliseLimit($perOrder) === null) {
			$issues['order_limit_net'] = KText::_('AGENT_LIMIT_ORDER_INVALID', 'Please enter the largest single order as an amount above zero, or leave the field empty for no limit.');
		}

		if ($perMonth !== '' && ConfigboxCommerce2Mandate::normaliseLimit($perMonth) === null) {
			$issues['order_limit_month_net'] = KText::_('AGENT_LIMIT_MONTH_INVALID', 'Please enter the total per month as an amount above zero, or leave the field empty for no limit.');
		}

		if ($issues) {

			if (ConfigboxXhrFormHelper::isXhr()) {
				$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer(reset($issues), $issues));
				return;
			}

			KSession::set(ConfigboxViewAgentaccess::LIMITS_REFUSAL_SESSION_KEY, array(
				'token_id' => KRequest::getInt('token_id'),
				'issues'   => $issues,
				'values'   => array('order_limit_net' => $perOrder, 'order_limit_month_net' => $perMonth),
			));
			$this->redirectBack('agent-access-connections');
			return;
		}

		if (ConfigboxAgentAccess::saveConnectionLimits(KRequest::getInt('token_id'), $cbUserId, $perOrder, $perMonth)) {
			$this->done(($perOrder === '' && $perMonth === '')
				? KText::_('AGENT_LIMITS_REMOVED', 'Saved - this assistant has no limit of its own now.')
				: KText::_('AGENT_LIMITS_SAVED', 'Saved. An order above a limit waits in your account until you have approved it yourself.'), 'agent-access-connections');
			return;
		}

		$this->refuse(KText::_('That access was already turned off, or is not yours.'), array(), 'agent-access-connections');
	}

	/** What the customer calls one of their agents. */
	function rename() {

		$cbUserId = $this->guard();
		if (!$cbUserId) { return; }

		try {
			$renamed = ConfigboxAgentAccess::renameConnection(KRequest::getInt('token_id'), $cbUserId, KRequest::getString('agent_name', ''));
		}
		catch (KenedoValidationException $e) {

			$issues = ConfigboxXhrFormHelper::getIssues($e, array('agent_name' => 'agent_name'));

			// Without the page's script: marked at the field of that agent, with what was typed.
			if (!ConfigboxXhrFormHelper::isXhr()) {
				KSession::set(ConfigboxViewAgentaccess::LIMITS_REFUSAL_SESSION_KEY, array(
					'token_id' => KRequest::getInt('token_id'),
					'issues'   => $issues ? $issues : array('agent_name' => $e->getMessage()),
					'values'   => array('agent_name' => KRequest::getString('agent_name', '')),
				));
				$this->redirectBack('agent-access-connections');
				return;
			}

			$this->refuse($e->getMessage(), $issues, 'agent-access-connections');
			return;
		}

		if ($renamed) {
			$this->done(KText::_('AGENT_NAME_SAVED', 'Saved - the agent has its new name, in its activity too.'), 'agent-access-connections');
			return;
		}

		$this->refuse(KText::_('AGENT_NOT_YOURS', 'That agent is not connected to your account.'), array(), 'agent-access-connections');
	}

	/** What one of the customer's agents may do (ConfigboxAgentPermission). */
	function savePermission() {

		$cbUserId = $this->guard();
		if (!$cbUserId) { return; }

		try {
			$saved = ConfigboxAgentPermission::save(KRequest::getInt('token_id'), $cbUserId, KRequest::getKeyword('agent_permission', ''));
		}
		catch (KenedoValidationException $e) {
			$this->refuse($e->getMessage(), ConfigboxXhrFormHelper::getIssues($e, array('agent_permission' => 'agent_permission')), 'agent-access-connections');
			return;
		}

		if ($saved) {
			$this->done(KText::_('AGENT_LEVEL_SAVED', 'Saved - the agent may do that from its next step on.'), 'agent-access-connections');
			return;
		}

		$this->refuse(KText::_('AGENT_NOT_YOURS', 'That agent is not connected to your account.'), array(), 'agent-access-connections');
	}

	/**
	 * Issue an API key. The key is shown once: it goes into the session for the next view of the
	 * section and is gone after it. A refusal comes back to the form with its fields marked.
	 */
	function issueKey() {

		$cbUserId = $this->guard();
		if (!$cbUserId) { return; }

		$values = array(
			'name'         => KRequest::getString('api_key_name', ''),
			'holder_id'    => KRequest::getInt('api_key_holder', $cbUserId),
			'level'        => KRequest::getString('api_key_preset', ''),
			'expires_days' => KRequest::getInt('api_key_days', ConfigboxCustomerApiKeys::DEFAULT_DAYS),
			'allowed_ips'  => KRequest::getString('api_key_ips', ''),
			'scopes'       => KRequest::getArray('api_key_scopes', array()),
		);

		try {
			$issued = ConfigboxCustomerApiKeys::issue($cbUserId, $values['holder_id'], $values['name'], $values['level'], $values['expires_days'], $values['allowed_ips'], array_map('strval', (array) $values['scopes']));
		}
		catch (KenedoValidationException $e) {
			$issues = array();
			foreach ($e->getIssues() as $issue) {
				$issues['api_key_'.str_replace(array('level', 'expires_days', 'allowed_ips', 'holder_id'), array('preset', 'days', 'ips', 'holder'), (string) $issue['field'])] = (string) $issue['message'];
			}
			KSession::set(ConfigboxCustomerApiKeys::SESSION_REFUSAL, array('message' => $e->getMessage(), 'values' => $values));
			$this->refuse($e->getMessage(), $issues, 'agent-access-api-keys');
			return;
		}

		KSession::set(ConfigboxCustomerApiKeys::SESSION_ISSUED, array('id' => $issued['id'], 'token' => $issued['token'], 'name' => $values['name'], 'expires' => $issued['expires']));
		$this->done(KText::_('API_KEY_ISSUED', 'Your API key is ready. Copy it now - it is not shown again.'), 'agent-access-api-keys');
	}

	/** Revoke one of the API keys this person manages. */
	function revokeKey() {

		$cbUserId = $this->guard();
		if (!$cbUserId) { return; }

		if (ConfigboxCustomerApiKeys::revokeFor(KRequest::getInt('token_id'), $cbUserId)) {
			$this->done(KText::_('API_KEY_REVOKED', 'The key no longer works.'), 'agent-access-api-keys');
			return;
		}

		$this->refuse(KText::_('API_KEY_NOT_YOURS', 'That key was already revoked, or is not one you manage.'), array(), 'agent-access-api-keys');
	}

	// ---------------------------------------------------------------------------------------------
	// Webhooks (ConfigboxCustomerWebhooks)
	// ---------------------------------------------------------------------------------------------

	/**
	 * Make a webhook. Its signing secret is shown once: it goes into the session for the next view of
	 * the section and is gone after it. A refusal comes back to the form with its fields marked.
	 */
	function createWebhook() {

		$cbUserId = $this->guard();
		if (!$cbUserId) { return; }

		$values = array(
			'url'    => trim(KRequest::getString('webhook_url', '')),
			'title'  => trim(KRequest::getString('webhook_name', '')),
			'events' => array_map('strval', (array) KRequest::getArray('webhook_events', array())),
		);

		try {
			$made = ConfigboxCustomerWebhooks::create($cbUserId, $values['url'], $values['events'], ConfigboxCustomerApiKeys::isPartnerPerson($cbUserId), $values['title']);
		}
		catch (KenedoValidationException $e) {
			$issues = array();
			foreach ($e->getIssues() as $issue) {
				$field = isset($issue['field']) ? (string) $issue['field'] : '';
				$issues[($field === 'url') ? 'webhook_url' : (($field === 'title') ? 'webhook_name' : 'webhook_events[]')] = (string) $issue['message'];
			}
			// Without the page's script the form comes back open, marked, with what was typed (the
			// script marks the fields itself and never shows the section again for a refusal).
			if (!ConfigboxXhrFormHelper::isXhr()) {
				KSession::set(ConfigboxCustomerWebhooks::SESSION_REFUSAL, array('message' => $e->getMessage(), 'issues' => $issues, 'values' => $values));
			}
			$this->refuse($e->getMessage(), $issues, 'agent-access-webhooks');
			return;
		}

		KSession::delete(ConfigboxCustomerWebhooks::SESSION_REFUSAL);

		KSession::set(ConfigboxCustomerWebhooks::SESSION_CREATED, array('id' => $made['id'], 'secret' => $made['secret']));
		$this->done(KText::_('CWH_CREATED', 'Your webhook is set up. Copy its signing secret now - it is not shown again.'), 'agent-access-webhooks');
	}

	/** Pause one of the person's webhooks: nothing is sent to it until it is switched on again. */
	function pauseWebhook() {

		$cbUserId = $this->guard();
		if (!$cbUserId) { return; }

		if (ConfigboxCustomerWebhooks::setActiveFor(KRequest::getInt('webhook_id'), $cbUserId, false)) {
			$this->done(KText::_('CWH_PAUSED', 'Paused. Events are kept for it and sent once you switch it on again.'), 'agent-access-webhooks');
			return;
		}

		$this->refuse(KText::_('CWH_NOT_YOURS', 'That webhook is not one of yours.'), array(), 'agent-access-webhooks');
	}

	/** Switch a paused webhook on again - unless the store paused it. */
	function resumeWebhook() {

		$cbUserId = $this->guard();
		if (!$cbUserId) { return; }

		if (!ConfigboxCustomerWebhooks::mayUse($cbUserId)) {
			$this->refuse(KText::_('CWH_NOT_ALLOWED', 'Webhooks are not available for your account.'), array(), 'agent-access-webhooks');
			return;
		}

		if (ConfigboxCustomerWebhooks::setActiveFor(KRequest::getInt('webhook_id'), $cbUserId, true)) {
			$this->done(KText::_('CWH_RESUMED', 'Switched on. What waited is sent with the next deliveries.'), 'agent-access-webhooks');
			return;
		}

		$this->refuse(KText::_('CWH_STORE_PAUSED', 'We paused this webhook. Please contact us to switch it on again.'), array(), 'agent-access-webhooks');
	}

	/** Delete one of the person's webhooks, with its delivery log. */
	function deleteWebhook() {

		$cbUserId = $this->guard();
		if (!$cbUserId) { return; }

		if (ConfigboxCustomerWebhooks::delete(KRequest::getInt('webhook_id'), $cbUserId)) {
			$this->done(KText::_('CWH_DELETED', 'The webhook is deleted. Nothing more is sent to it.'), 'agent-access-webhooks');
			return;
		}

		$this->refuse(KText::_('CWH_NOT_YOURS', 'That webhook is not one of yours.'), array(), 'agent-access-webhooks');
	}

	/** Send the test event to one of the person's webhooks now, and say what came back. */
	function testWebhook() {

		$cbUserId = $this->guard();
		if (!$cbUserId) { return; }

		if (!ConfigboxCustomerWebhooks::mayUse($cbUserId)) {
			$this->refuse(KText::_('CWH_NOT_ALLOWED', 'Webhooks are not available for your account.'), array(), 'agent-access-webhooks');
			return;
		}

		try {
			$delivery = ConfigboxCustomerWebhooks::sendTest(KRequest::getInt('webhook_id'), $cbUserId);
		}
		catch (Exception $e) {
			KLog::log('Sending the test event of a customer webhook failed: '.$e->getMessage(), ConfigboxWebhookHelper::LOG_CHANNEL);
			$delivery = array('status' => ConfigboxWebhookHelper::STATUS_FAILED, 'response_status' => null, 'response_excerpt' => '');
		}

		if ($delivery === null) {
			$this->refuse(KText::_('CWH_NOT_YOURS', 'That webhook is not one of yours.'), array(), 'agent-access-webhooks');
			return;
		}

		// Either way the section is shown again, with the outcome at the webhook and in its log.
		$ok = ((string) $delivery['status'] === ConfigboxWebhookHelper::STATUS_OK);
		$answer = !empty($delivery['response_status']) ? (string) (int) $delivery['response_status'] : KText::_('CWH_NO_ANSWER', 'no answer');
		$message = $ok
			? sprintf(KText::_('CWH_TEST_OK', 'The test event arrived - your receiver answered %s.'), $answer)
			: sprintf(KText::_('CWH_TEST_FAILED', 'Your receiver did not take the test event - %s. It is in the delivery log.'), $answer);

		KSession::set(ConfigboxCustomerWebhooks::SESSION_TEST, array('id' => KRequest::getInt('webhook_id'), 'ok' => $ok, 'message' => $message, 'excerpt' => $ok ? '' : (string) $delivery['response_excerpt']));
		$this->done($message, 'agent-access-webhooks');
	}

	/** Turn one of the customer's connections off - what the account page's button does, coming back here. */
	function turnOff() {

		$cbUserId = $this->guard();
		if (!$cbUserId) { return; }

		if (ConfigboxApiActivityHelper::revokeForCustomer(KRequest::getInt('token_id'), $cbUserId)) {
			$this->done(KText::_('That assistant can no longer use your account.'), 'agent-access-connections');
			return;
		}

		$this->refuse(KText::_('That access was already turned off, or is not yours.'), array(), 'agent-access-connections');
	}

}
