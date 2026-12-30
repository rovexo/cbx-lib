<?php

namespace Rovexo\CbxCore\Api\Controllers;

use ConfigboxAccountSecurity;
use ConfigboxAccountSecurityMail;
use ConfigboxAgentAccess;
use ConfigboxAgentAccessMail;
use ConfigboxAgentPermission;
use ConfigboxApiTokenHelper;
use ConfigboxApprovals;
use ConfigboxAssistantApp;
use ConfigboxCacheHelper;
use ConfigboxClientAssertion;
use ConfigboxCommerce2Mandate;
use ConfigboxCurrencyHelper;
use ConfigboxLoginHelper;
use ConfigboxOauthHelper;
use ConfigboxRateLimitHelper;
use ConfigboxSignInLockout;
use ConfigboxStorefrontCommerceHelper;
use ConfigboxUserHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Api\Controllers\OAuthController as ConfigboxControllerOauth;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function base64_decode;
use function count;
use function explode;
use function file_get_contents;
use function hash_equals;
use function htmlspecialchars;
use function implode;
use function in_array;
use function is_array;
use function json_decode;
use function json_encode;
use function nl2br;
use function preg_match;
use function preg_replace;
use function preg_split;
use function rawurldecode;
use function rawurlencode;
use function stripos;
use function strpos;
use function substr;
use function trim;

/**
 * The OAuth 2.1 authorization-server endpoints (Phase 2, Stage 2).
 *
 * Reached at /cbx-api/oauth/<task> (the non-v1 cbx-api route), plus the two RFC metadata documents at
 * /.well-known/... which the system plugin routes here. All PRE-AUTH: these endpoints are the thing
 * that ISSUES credentials, so they carry no bearer token. The logic - PKCE, code issuance, token
 * exchange - lives in ConfigboxOauthHelper; this class is the HTTP edge.
 *
 * TWO NATURES on one controller:
 *   - authorize / consent are BROWSER-facing: they render an HTML consent page and 303-redirect
 *     through the host login and back. The route sets output_mode=view_only, so the page renders
 *     with no site chrome, which is exactly right for a consent screen.
 *   - token / register / the metadata are MACHINE-facing: form or JSON in, JSON out.
 *
 * @see helpers/oauth.php
 */
#[LegacyName('ConfigboxControllerOauth')]
class OAuthController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'oauth';

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * Dynamic client registration (RFC 7591) is called by AI clients from anywhere, with no session;
	 * the consent screen checks its own state.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'register' => KenedoController::GUARD_NONE,
		);
	}

	protected function getDefaultModel() { return null; }
	protected function getDefaultView() { return null; }
	protected function getDefaultViewList() { return null; }
	protected function getDefaultViewForm() { return null; }

	/**
	 * These endpoints authorize themselves - a token endpoint that required a login could never be
	 * reached by the client that needs a token. Each task does its own validation.
	 *
	 * @param string $task
	 * @return bool
	 */
	public function isAuthorized($task = '') {
		return true;
	}

	// ------------------------------------------------------------------------------------------------
	// Metadata (GET, JSON)
	// ------------------------------------------------------------------------------------------------

	/** Authorization Server Metadata (RFC 8414). */
	public function asMetadata() {
		$this->sendJson(ConfigboxOauthHelper::buildAsMetadata());
	}

	/** Protected Resource Metadata (RFC 9728). */
	public function prMetadata() {
		$this->sendJson(ConfigboxOauthHelper::buildPrMetadata());
	}

	/** The same for the back office, where Claude looks before anybody signs in: /.well-known/oauth-protected-resource/cbx-api/backoffice/mcp */
	public function backOfficePrMetadata() {
		$this->sendJson(ConfigboxAssistantApp::getMetadata());
	}

	// ------------------------------------------------------------------------------------------------
	// authorize (GET, browser)
	// ------------------------------------------------------------------------------------------------

	/**
	 * The authorization endpoint. Fresh requests carry the OAuth params; a continuation after the
	 * login round-trip carries only `request_id` (the params were stashed server-side).
	 */
	public function authorize() {

		$requestId = KRequest::getString('request_id', '');

		if ($requestId !== '') {
			$request = ConfigboxOauthHelper::loadRequest($requestId);
			if ($request === null) {
				$this->renderError('Your sign-in link has expired. Please start again from your assistant.');
				return;
			}
		}
		else {
			$request = $this->validateAuthorizeRequest();
			if ($request === null) {
				return; // validateAuthorizeRequest already answered (error page or redirect)
			}
			$requestId = ConfigboxOauthHelper::stashRequest($request);
		}

		// Authentication is CONFIGBOX'S storefront identity, not the host platform's. A storefront
		// customer is a ConfigBox user that need not be a host-login account at all (on Joomla they are
		// created without a frontend-login usergroup, so the host login refuses them outright).
		//
		// A guest is shown THIS server's own sign-in card rather than being sent to the shop's login
		// page. Two reasons. UX: the card is the same focused, chrome-less screen as the consent step
		// that follows, so signing in and granting access read as one flow instead of a detour through
		// the storefront with navigation that leads away from it. Robustness: the shop's login page is
		// a menu item that a given store may not have published, and an authorization flow must not
		// depend on the shop's menu configuration. Credentials still go through exactly the same
		// ConfigBox login the storefront uses - see login().
		if ($this->currentCustomerId() <= 0) {
			$this->renderLogin($requestId, $request);
			return;
		}

		$this->renderConsent($requestId, $request);
	}

	// ------------------------------------------------------------------------------------------------
	// login (POST, browser) - the sign-in step of the authorization flow
	// ------------------------------------------------------------------------------------------------

	/**
	 * Signs a customer in from the authorize flow's own card, then continues to consent.
	 *
	 * It does NOT reimplement authentication: the sequence below (resolve by e-mail, authenticate,
	 * log in, then merge the guest's cart/orders into the now-identified customer) is the same one
	 * ConfigboxControllerUser::loginUser() runs, which is the canonical copy - the storefront's own
	 * login. Keeping the sequence identical is what makes signing in here equivalent to signing in on
	 * the shop, cart merge included.
	 */
	public function login() {

		$requestId = KRequest::getString('request_id', '');
		$nonce     = KRequest::getString('nonce', '');
		$email     = KRequest::getString('email', '');
		$password  = KRequest::getString('password', '');

		$request = ConfigboxOauthHelper::loadRequest($requestId);
		if ($request === null) {
			$this->renderError('Your sign-in request has expired. Please start again from your assistant.');
			return;
		}

		// Same CSRF guard as consent: the per-request nonce, which only a page this server rendered
		// for this request can carry.
		if (!hash_equals((string) $request['nonce'], $nonce)) {
			$this->renderError('This request could not be verified. Please start again from your assistant.');
			return;
		}

		// The storefront's own sign-in (ConfigboxLoginHelper::attemptSignIn()): the rate limit, the
		// platform login, the guest's cart and orders carried over - and the second step when the
		// account has one, which this card asks for itself (secondStep()).
		$result = ConfigboxLoginHelper::attemptSignIn($email, $password, false, 'oauth');

		if ($result === ConfigboxLoginHelper::SIGNIN_LIMITED) {
			$this->renderLogin($requestId, $request, KText::_('LOGIN_TOO_MANY_ATTEMPTS', 'Too many sign-in attempts. Please wait a few minutes and try again.'));
			return;
		}

		if ($result === ConfigboxLoginHelper::SIGNIN_LOCKED) {
			$this->renderLogin($requestId, $request, ConfigboxSignInLockout::getLockedMessage());
			return;
		}

		if ($result === ConfigboxLoginHelper::SIGNIN_SECOND_STEP) {
			$this->renderSecondStep($requestId, $request);
			return;
		}

		// The password was right: the person may know why they cannot connect an assistant.
		if ($result === ConfigboxLoginHelper::SIGNIN_SUSPENDED) {
			$this->renderLogin($requestId, $request, ConfigboxCommerce2Mandate::getSuspendedMessage());
			return;
		}

		if ($result !== ConfigboxLoginHelper::SIGNIN_OK) {
			// ONE message for every failure - unknown e-mail, wrong password, blocked account. Saying
			// which half was right tells a prober whether an address is a customer here.
			$this->renderLogin($requestId, $request, KText::_('Those details did not match an account. Please check your e-mail address and password.'));
			return;
		}

		// Signing in succeeded but produced no real customer (a temporary record) - refuse rather than
		// carry on toward a token that would fall back to public pricing.
		if ($this->currentCustomerId() <= 0) {
			$this->renderError('Your account could not be matched to a customer record in this store. Please contact the store.');
			return;
		}

		$this->renderConsent($requestId, $request);
	}

	/**
	 * The second sign-in step of the card: a code from the authenticator app or a backup code
	 * (method), for the sign-in login() left waiting. Then on to consent, as after a sign-in without
	 * one. Too many wrong codes, or a sign-in that waited too long: back to the e-mail and password.
	 */
	public function secondStep() {

		$requestId = KRequest::getString('request_id', '');
		$nonce     = KRequest::getString('nonce', '');

		$request = ConfigboxOauthHelper::loadRequest($requestId);
		if ($request === null) {
			$this->renderError('Your sign-in request has expired. Please start again from your assistant.');
			return;
		}

		if (!hash_equals((string) $request['nonce'], $nonce)) {
			$this->renderError('This request could not be verified. Please start again from your assistant.');
			return;
		}

		$method = (KRequest::getKeyword('method', '') === 'backup_code') ? 'backup_code' : 'authenticator';
		$code = preg_replace('/\s+/', '', KRequest::getString('code', ''));

		// "Use a backup code instead": the card again, the other way - no code was tried.
		if (KRequest::getInt('switch') === 1) {
			if (ConfigboxAccountSecurity::getPendingSignIn()) {
				$this->renderSecondStep($requestId, $request, $method);
			}
			else {
				$this->renderLogin($requestId, $request, KText::_('LOGIN_SECOND_STEP_EXPIRED', 'Your sign-in took too long. Please sign in again.'));
			}
			return;
		}

		switch (ConfigboxAccountSecurity::checkPendingSecondStep($method, $code)) {

			case 'ok':
				if (ConfigboxLoginHelper::completePendingSignIn(true) == false || $this->currentCustomerId() <= 0) {
					$this->renderError('Your account could not be matched to a customer record in this store. Please contact the store.');
					return;
				}
				$this->renderConsent($requestId, $request);
				return;

			case 'wrong':
				$this->renderSecondStep($requestId, $request, $method, KText::_('LOGIN_SECOND_STEP_WRONG', 'That code is not right. Please try again.'));
				return;

			case 'locked':
				$this->renderLogin($requestId, $request, KText::_('LOGIN_SECOND_STEP_LOCKED', 'Too many wrong codes. Please sign in again in a few minutes.'));
				return;

			default:
				$this->renderLogin($requestId, $request, KText::_('LOGIN_SECOND_STEP_EXPIRED', 'Your sign-in took too long. Please sign in again.'));
		}
	}

	/**
	 * The signed-in storefront customer's ConfigBox user id, or 0 when the session is a guest.
	 *
	 * ConfigBox always has a "current user" - a guest gets a temporary record - so mere existence is
	 * not authentication. A real, signed-in customer is one whose record is not temporary; that is the
	 * gate for issuing a code, and consent() re-reads it after the login round-trip (the login merges
	 * the guest's cart/orders and changes the session's user id, so it must not be cached).
	 *
	 * @return int
	 */
	protected function currentCustomerId() {
		$user = ConfigboxUserHelper::getUser();
		if ($user && (int) $user->is_temporary === 0) {
			return (int) ConfigboxUserHelper::getUserId();
		}
		return 0;
	}

	/**
	 * Validates a fresh authorize request. Returns the request array, or null after answering with an
	 * error (a page when redirecting would be unsafe, a redirect once the redirect_uri is trusted).
	 *
	 * @return array|null
	 */
	protected function validateAuthorizeRequest() {

		$clientId    = KRequest::getString('client_id', '');
		$redirectUri = KRequest::getString('redirect_uri', '');
		$responseType = KRequest::getString('response_type', '');
		$challenge   = KRequest::getString('code_challenge', '');
		$method      = KRequest::getString('code_challenge_method', '');
		$scope       = KRequest::getString('scope', '');
		$state       = KRequest::getString('state', '');
		$resource    = KRequest::getString('resource', '');

		// Before the redirect_uri is trusted, errors go to a PAGE - redirecting an unvalidated URI is
		// the open-redirect hole.
		$client = ConfigboxOauthHelper::getClient($clientId);
		if ($client === null) {
			$this->renderError('Unknown application. This store does not recognise the client "'.htmlspecialchars($clientId, ENT_QUOTES).'".');
			return null;
		}

		if (!ConfigboxOauthHelper::clientAllowsRedirect($client, $redirectUri)) {
			$this->renderError('This application asked to return you to an address it is not registered for. For your safety the request was refused.');
			return null;
		}

		// From here the redirect_uri is trusted, so protocol errors go BACK to it as OAuth errors.
		if ($responseType !== 'code') {
			$this->redirectError($redirectUri, 'unsupported_response_type', 'Only response_type=code is supported.', $state);
			return null;
		}
		if ($method !== 'S256' || $challenge === '') {
			$this->redirectError($redirectUri, 'invalid_request', 'PKCE with code_challenge_method=S256 is required.', $state);
			return null;
		}

		// An administrator's own app for the back office: the back office signs them in and asks (ConfigboxAssistantApp).
		if (ConfigboxAssistantApp::isResource($resource)) {
			$this->continueInBackOffice(array(
				'client_id'      => $clientId,
				'client_name'    => ConfigboxOauthHelper::sanitiseClientName($client->client_name),
				'redirect_uri'   => $redirectUri,
				'code_challenge' => $challenge,
				'state'          => $state,
			));
			return null;
		}

		if (!ConfigboxOauthHelper::validateResource($resource)) {
			$this->redirectError($redirectUri, 'invalid_target', 'The resource must be this store\'s MCP endpoint: '.ConfigboxOauthHelper::getResourceUri(), $state);
			return null;
		}

		try {
			$scopes = ConfigboxOauthHelper::parseScopeString($scope);
		}
		catch (Exception $e) {
			$this->redirectError($redirectUri, 'invalid_scope', $e->getMessage(), $state);
			return null;
		}

		return array(
			'client_id'      => $clientId,
			// Cleaned on the way out as well as at registration: older registrations are still on file.
			'client_name'    => ConfigboxOauthHelper::sanitiseClientName($client->client_name),
			'redirect_uri'   => $redirectUri,
			'code_challenge' => $challenge,
			'scope'          => implode(' ', $scopes),
			'state'          => $state,
			'resource'       => $resource,
			'nonce'          => ConfigboxApiTokenHelper::randomUrlToken(16),
		);
	}

	/**
	 * Sends the administrator to the back office with a checked request. Its own sign-in applies there, with whatever
	 * second step the platform has.
	 *
	 * @param array $request
	 * @return void
	 */
	protected function continueInBackOffice(array $request) {

		if (ConfigboxAssistantApp::isAllowed() == false) {
			$this->renderError(KText::_('ASSISTANT_APP_OFF', 'This store does not let apps connect to its back office. An administrator can switch it on in the settings, under “Administrators\' own Claude apps”.'));
			return;
		}

		if (ConfigboxAssistantApp::mayReturnTo($request['redirect_uri']) == false) {
			$this->renderError(KText::_('ASSISTANT_APP_HOST_REFUSED', 'This app wants to send you to a website that is not one of Claude\'s. The connection was refused.'));
			return;
		}

		$secret = ConfigboxAssistantApp::keepRequest($request);

		KenedoPlatform::p()->redirect(ConfigboxApprovals::getBackOfficeUrl('index.php?option=com_configbox&controller=adminassistantapp&request='.rawurlencode($secret)));
	}

	// ------------------------------------------------------------------------------------------------
	// consent (POST, browser)
	// ------------------------------------------------------------------------------------------------

	/**
	 * The consent decision. Allow issues a code and redirects to the client; Deny redirects with
	 * access_denied. The per-request nonce (in the stash and the form) is the CSRF guard.
	 */
	public function consent() {

		$requestId = KRequest::getString('request_id', '');
		$nonce     = KRequest::getString('nonce', '');
		$decision  = KRequest::getString('decision', '');

		$request = ConfigboxOauthHelper::loadRequest($requestId);
		if ($request === null) {
			$this->renderError('Your sign-in request has expired. Please start again from your assistant.');
			return;
		}

		if (!hash_equals((string) $request['nonce'], $nonce)) {
			$this->renderError('This request could not be verified. Please start again from your assistant.');
			return;
		}

		// The customer, re-read now (not from the stash): the login round-trip changes the session's
		// ConfigBox user id, so the id that mattered at authorize time is stale. A guest here means the
		// session was lost or never signed in between rendering consent and submitting it; refuse
		// rather than mint a token that would fall back to public pricing.
		$cbUserId = $this->currentCustomerId();
		if ($cbUserId <= 0) {
			$this->renderError('You are no longer signed in. Please start again from your assistant.');
			return;
		}

		if ($decision !== 'allow') {
			ConfigboxOauthHelper::forgetRequest($requestId);
			$this->redirectError($request['redirect_uri'], 'access_denied', 'The customer declined.', $request['state']);
			return;
		}

		// The account may not use an agent (the card said so and offered no Allow button; this is the
		// same question asked again where it counts).
		if (ConfigboxAgentAccess::isSwitchedOn() && !ConfigboxAgentAccess::mayUseAgents((int) $cbUserId)) {
			$this->renderPage($this->agentAccessBody((int) $cbUserId));
			return;
		}

		// The connection gets everything this customer is permitted, as the consent card listed it.
		$request['scope'] = implode(' ', ConfigboxOauthHelper::getPermittedScopes((int) $cbUserId));

		// What the customer lets this assistant order by itself. Only read where the connection may
		// order at all; empty means no ceiling of the assistant's own.
		$orderScope = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_SHOP, ConfigboxApiTokenHelper::LEVEL_ORDER);
		$orderLimit = in_array($orderScope, preg_split('/[\s,]+/', trim((string) $request['scope'])), true)
			? ConfigboxCommerce2Mandate::normaliseLimit(KRequest::getString('order_limit_net', ''))
			: null;

		// What the customer called the agent and what they let it do (ConfigboxAgentPermission). A client
		// that posts the decision alone gets the default name and as much as is allowed.
		ConfigboxAgentPermission::rememberConsent(
			(string) $request['client_id'], (int) $cbUserId,
			ConfigboxAgentPermission::normalise(KRequest::getKeyword('agent_permission', '')),
			KRequest::getString('agent_name', '')
		);

		$code = ConfigboxOauthHelper::issueCode(
			$request['client_id'], (int) $cbUserId, $request['redirect_uri'],
			$request['code_challenge'], $request['scope'], $request['resource'], $orderLimit
		);

		ConfigboxOauthHelper::forgetRequest($requestId);

		$sep = strpos($request['redirect_uri'], '?') === false ? '?' : '&';
		$url = $request['redirect_uri'].$sep.'code='.rawurlencode($code);
		if ($request['state'] !== '') {
			$url .= '&state='.rawurlencode($request['state']);
		}
		// RFC 9207: who is answering. See buildAsMetadata().
		$url .= '&iss='.rawurlencode(ConfigboxOauthHelper::getIssuer());
		KenedoPlatform::p()->redirect($url);
	}

	// ------------------------------------------------------------------------------------------------
	// token (POST, JSON out)
	// ------------------------------------------------------------------------------------------------

	/** The token endpoint: authorization_code and refresh_token grants. */
	public function token() {

		$grantType = KRequest::getString('grant_type', '');
		$clientId  = KRequest::getString('client_id', '');

		// Open to the internet and able to mint credentials: counted per address.
		$rate = ConfigboxRateLimitHelper::hit('oauth_token');

		if (!$rate['allowed']) {
			KenedoPlatform::p()->setResponseHeader('Retry-After', (string) $rate['retryAfter']);
			$this->sendOauthError('slow_down', 'Too many token requests. Try again in '.$rate['retryAfter'].' seconds.', 429);
			return;
		}

		try {

			if ($grantType === 'client_credentials') {

				$clientSecret = KRequest::getString('client_secret', '');

				// client_secret_basic: the pair in the Authorization header.
				$header = isset($_SERVER['HTTP_AUTHORIZATION']) ? (string) $_SERVER['HTTP_AUTHORIZATION'] : (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION']) ? (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] : '');

				if (stripos($header, 'Basic ') === 0) {
					$pair = explode(':', (string) base64_decode(substr($header, 6)), 2);
					if (count($pair) === 2) {
						$clientId = rawurldecode($pair[0]);
						$clientSecret = rawurldecode($pair[1]);
					}
				}

				// private_key_jwt (RFC 7523 §2.2): a JWT signed with the system's key instead of a secret.
				$assertionType = KRequest::getString('client_assertion_type', '');

				if ($assertionType !== '') {
					if ($assertionType !== ConfigboxClientAssertion::TYPE) {
						throw new Exception('invalid_client: client_assertion_type must be '.ConfigboxClientAssertion::TYPE.'.');
					}
					$client = ConfigboxClientAssertion::verify(KRequest::getString('client_assertion', ''), $clientId);
					$this->sendJson(ConfigboxOauthHelper::issueForMachineClient('', '', KRequest::getString('scope', ''), $client), 200, true);
					return;
				}

				$this->sendJson(ConfigboxOauthHelper::issueForMachineClient($clientId, $clientSecret, KRequest::getString('scope', '')), 200, true);
				return;
			}

			if ($grantType === 'authorization_code') {

				if (strpos(KRequest::getString('code', ''), ConfigboxAssistantApp::CODE_PREFIX) === 0) {
					$this->sendJson(ConfigboxAssistantApp::redeemCode(
						KRequest::getString('code', ''), $clientId,
						KRequest::getString('redirect_uri', ''), KRequest::getString('code_verifier', '')
					), 200, true);
					return;
				}

				$row = ConfigboxOauthHelper::redeemCode(
					KRequest::getString('code', ''), $clientId,
					KRequest::getString('redirect_uri', ''), KRequest::getString('code_verifier', '')
				);
				$this->sendJson(ConfigboxOauthHelper::issueTokens($clientId, (int) $row->cb_user_id, (string) $row->scope, (string) $row->resource, isset($row->order_limit_net) ? $row->order_limit_net : null), 200, true);
				return;
			}

			if ($grantType === 'refresh_token') {

				if (strpos(KRequest::getString('refresh_token', ''), ConfigboxAssistantApp::REFRESH_PREFIX) === 0) {
					$this->sendJson(ConfigboxAssistantApp::redeemRefresh(KRequest::getString('refresh_token', ''), $clientId), 200, true);
					return;
				}

				$this->sendJson(ConfigboxOauthHelper::redeemRefresh(KRequest::getString('refresh_token', ''), $clientId), 200, true);
				return;
			}

			$this->sendOauthError('unsupported_grant_type', 'Supported grant types: authorization_code, refresh_token, client_credentials.', 400);
		}
		catch (Exception $e) {
			// The helper throws "error_code: message"; split it into the OAuth error shape.
			$message = $e->getMessage();
			$code = 'invalid_grant';
			if (strpos($message, ':') !== false) {
				list($maybeCode, $rest) = explode(':', $message, 2);
				if (preg_match('/^[a-z_]+$/', trim($maybeCode))) {
					$code = trim($maybeCode);
					$message = trim($rest);
				}
			}
			$this->sendOauthError($code, $message, ($code === 'invalid_client') ? 401 : 400);
		}
	}

	// ------------------------------------------------------------------------------------------------
	// register (POST JSON, DCR)
	// ------------------------------------------------------------------------------------------------

	/** Dynamic client registration (RFC 7591). */
	public function register() {

		$rate = ConfigboxRateLimitHelper::hit('oauth_register');

		if (!$rate['allowed']) {
			KenedoPlatform::p()->setResponseHeader('Retry-After', (string) $rate['retryAfter']);
			$this->sendOauthError('slow_down', 'Too many registrations from this address. Try again in '.$rate['retryAfter'].' seconds.', 429);
			return;
		}

		$body = json_decode($this->getRawBody(), true);

		if (!is_array($body)) {
			$this->sendOauthError('invalid_client_metadata', 'The request body must be a JSON object.', 400);
			return;
		}

		$name = isset($body['client_name']) ? (string) $body['client_name'] : 'AI assistant';
		$redirectUris = isset($body['redirect_uris']) && is_array($body['redirect_uris']) ? $body['redirect_uris'] : array();

		try {
			$this->sendJson(ConfigboxOauthHelper::registerClient($name, $redirectUris), 201, true);
		}
		catch (Exception $e) {
			$this->sendOauthError('invalid_redirect_uri', $e->getMessage(), 400);
		}
	}

	// ------------------------------------------------------------------------------------------------
	// Output helpers
	// ------------------------------------------------------------------------------------------------

	/**
	 * @param array $data
	 * @param int   $status
	 * @param bool  $noStore Whether to send Cache-Control: no-store (token responses must).
	 * @return void
	 */
	protected function sendJson(array $data, $status = 200, $noStore = false) {
		KenedoPlatform::p()->setResponseStatus($status);
		KenedoPlatform::p()->setDocumentMimeType('application/json');
		if ($noStore) {
			KenedoPlatform::p()->setResponseHeader('Cache-Control', 'no-store');
			KenedoPlatform::p()->setResponseHeader('Pragma', 'no-cache');
		}
		echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	}

	/**
	 * @param string $error
	 * @param string $description
	 * @param int    $status
	 * @return void
	 */
	protected function sendOauthError($error, $description, $status) {
		$this->sendJson(array('error' => $error, 'error_description' => $description), $status, true);
	}

	/**
	 * Redirects to the client's redirect_uri carrying an OAuth error (used once the redirect_uri is
	 * validated).
	 *
	 * @return void
	 */
	protected function redirectError($redirectUri, $error, $description, $state) {
		$sep = strpos($redirectUri, '?') === false ? '?' : '&';
		$url = $redirectUri.$sep.'error='.rawurlencode($error).'&error_description='.rawurlencode($description);
		if ($state !== '') {
			$url .= '&state='.rawurlencode($state);
		}
		// RFC 9207: an error response names its issuer like a successful one.
		$url .= '&iss='.rawurlencode(ConfigboxOauthHelper::getIssuer());
		KenedoPlatform::p()->redirect($url);
	}

	/**
	 * The raw request body (for the JSON register endpoint).
	 *
	 * @return string
	 */
	protected function getRawBody() {
		$body = file_get_contents('php://input');
		return $body === false ? '' : $body;
	}

	/**
	 * The sign-in card - the authorization flow's own login step.
	 *
	 * Deliberately the same standalone card as the consent screen that follows: one visual flow, no
	 * site chrome and no navigation to wander off into, which is what every OAuth provider does and
	 * what a customer arriving from their assistant expects.
	 *
	 * It says what is asking, so the customer knows what they are signing in FOR - a sign-in box
	 * with no context is exactly the shape a phishing page takes. See clientIdentityHtml() for how.
	 *
	 * @param string      $requestId
	 * @param array       $request
	 * @param string|null $error A message to show above the form after a failed attempt.
	 * @return void
	 */
	protected function renderLogin($requestId, array $request, $error = null) {

		$loginUrl   = htmlspecialchars(ConfigboxOauthHelper::getEndpoint('login'), ENT_QUOTES);

		$errorHtml = '';
		if ($error !== null) {
			$errorHtml = '<p class="error" role="alert">'.htmlspecialchars($error, ENT_QUOTES).'</p>';
		}

		$body = '
			<div class="card">
				<h1>'.htmlspecialchars(KText::_('Sign in'), ENT_QUOTES).'</h1>
				<p class="lead">'.htmlspecialchars(KText::_('OAUTH_LOGIN_LEAD', 'An application wants to act in this store as you. Sign in to continue.'), ENT_QUOTES).'</p>
				'.$this->clientIdentityHtml($request).'
				'.$errorHtml.'
				<form method="post" action="'.$loginUrl.'">
					<label for="cb-oauth-email">'.htmlspecialchars(KText::_('Email Address'), ENT_QUOTES).'</label>
					<input id="cb-oauth-email" type="email" name="email" autocomplete="username" autofocus required />

					<label for="cb-oauth-password">'.htmlspecialchars(KText::_('Password'), ENT_QUOTES).'</label>
					<input id="cb-oauth-password" type="password" name="password" autocomplete="current-password" required />

					<input type="hidden" name="request_id" value="'.htmlspecialchars($requestId, ENT_QUOTES).'" />
					<input type="hidden" name="nonce" value="'.htmlspecialchars((string) $request['nonce'], ENT_QUOTES).'" />

					<div class="buttons buttons-single">
						<button type="submit" class="btn btn-primary">'.htmlspecialchars(KText::_('Sign in'), ENT_QUOTES).'</button>
					</div>
				</form>
				<p class="note">'.htmlspecialchars(KText::_('You are signing in to this store. Your password is never shared with the application.'), ENT_QUOTES).'</p>
			</div>';

		$this->renderPage($body);
	}

	/**
	 * The consent page. A standalone, theme-aware HTML page naming the client and exactly what it is
	 * asking for, with Allow / Deny. No site chrome (the route is view_only), which is right for a
	 * security prompt.
	 *
	 * @param string $requestId
	 * @param array  $request
	 * @return void
	 */
	/**
	 * The card's second step: the code from the authenticator app, or a backup code.
	 *
	 * @param string $requestId
	 * @param array  $request
	 * @param string $method authenticator | backup_code
	 * @param string|null $error
	 */
	protected function renderSecondStep($requestId, array $request, $method = 'authenticator', $error = null) {

		$url = htmlspecialchars(ConfigboxOauthHelper::getEndpoint('secondStep'), ENT_QUOTES);
		$isBackup = ($method === 'backup_code');

		$errorHtml = ($error !== null) ? '<p class="error" role="alert">'.htmlspecialchars($error, ENT_QUOTES).'</p>' : '';

		$hidden = '<input type="hidden" name="request_id" value="'.htmlspecialchars($requestId, ENT_QUOTES).'" />'
			.'<input type="hidden" name="nonce" value="'.htmlspecialchars((string) $request['nonce'], ENT_QUOTES).'" />';

		$body = '
			<div class="card cb-oauth-second-step">
				<h1>'.htmlspecialchars(KText::_('LOGIN_SECOND_STEP_TITLE', 'Confirm it is you'), ENT_QUOTES).'</h1>
				<p class="lead">'.htmlspecialchars($isBackup ? KText::_('LOGIN_SECOND_STEP_LEAD_BACKUP', 'Enter one of your backup codes. Each code works once.') : KText::_('LOGIN_SECOND_STEP_LEAD_APP', 'Open your authenticator app and enter the six-digit code it shows for this shop.'), ENT_QUOTES).'</p>
				'.$this->clientIdentityHtml($request).'
				'.$errorHtml.'
				<form method="post" action="'.$url.'">
					<label for="cb-oauth-code">'.htmlspecialchars($isBackup ? KText::_('LOGIN_SECOND_STEP_CODE_BACKUP', 'Backup code') : KText::_('LOGIN_SECOND_STEP_CODE_APP', 'Code from your app'), ENT_QUOTES).'</label>
					<input id="cb-oauth-code" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" autofocus required />
					<input type="hidden" name="method" value="'.($isBackup ? 'backup_code' : 'authenticator').'" />
					'.$hidden.'
					<div class="buttons buttons-single">
						<button type="submit" class="btn btn-primary">'.htmlspecialchars(KText::_('LOGIN_SECOND_STEP_SUBMIT', 'Confirm and sign in'), ENT_QUOTES).'</button>
					</div>
				</form>
				<form method="post" action="'.$url.'" class="cb-oauth-second-switch">
					<input type="hidden" name="method" value="'.($isBackup ? 'authenticator' : 'backup_code').'" />
					<input type="hidden" name="switch" value="1" />
					'.$hidden.'
					<button type="submit" class="btn btn-link">'.htmlspecialchars($isBackup ? KText::_('LOGIN_SECOND_STEP_USE_APP', 'Use the authenticator app instead') : KText::_('LOGIN_SECOND_STEP_USE_BACKUP', 'Use a backup code instead'), ENT_QUOTES).'</button>
				</form>
				<p class="note">'.htmlspecialchars(KText::_('OAUTH_SECOND_STEP_LOST', 'You have no passkey, app or backup code any more? Sign in on the website and ask for help there.'), ENT_QUOTES).'</p>
			</div>';

		$this->renderPage($body);
	}

	protected function renderConsent($requestId, array $request) {

		// WHO MAY USE AN AGENT HERE. A store that enables accounts on request shows the way to the
		// request instead of a consent it would not honour.
		$cbUserId = (int) $this->currentCustomerId();

		// The store requires a second sign-in step for this account and it has none: no connection is
		// granted on the password alone. The customer sets it up first, in the shop.
		if ($cbUserId > 0 && ConfigboxAccountSecurity::isSetupRequired($cbUserId)) {
			$this->renderPage('<div class="card"><h1>'.htmlspecialchars(KText::_('ACCOUNT_SECURITY_PROMPT_TITLE', 'Protect your account'), ENT_QUOTES).'</h1>'
				.'<p class="lead">'.htmlspecialchars(KText::_('OAUTH_SECOND_STEP_REQUIRED', 'This store asks for a second step when you sign in, and your account has none yet. Please set up an authenticator app or a passkey under Account security in the shop, then start again from your assistant.'), ENT_QUOTES).'</p>'
				.'<div class="buttons buttons-single"><a class="btn btn-primary" href="'.htmlspecialchars(ConfigboxAccountSecurityMail::storefrontUrl(ConfigboxAccountSecurity::getPageLink()), ENT_QUOTES).'">'.htmlspecialchars(KText::_('ACCOUNT_SECURITY_TITLE', 'Account security'), ENT_QUOTES).'</a></div></div>');
			return;
		}

		if ($cbUserId > 0 && ConfigboxAgentAccess::isSwitchedOn() && !ConfigboxAgentAccess::mayUseAgents($cbUserId)) {
			$this->renderPage($this->agentAccessBody($cbUserId));
			return;
		}

		$scopes = array();
		$mayWrite = false;
		$mayOrder = false;

		// The card lists what the connection will actually get: everything this customer is permitted
		// (see ConfigboxOauthHelper::getPermittedScopes()), not just what the client asked for.
		$granted = ($cbUserId > 0) ? implode(' ', ConfigboxOauthHelper::getPermittedScopes($cbUserId)) : $request['scope'];

		foreach (preg_split('/[\s,]+/', trim($granted)) as $scope) {

			if ($scope === '') { continue; }

			if ($scope === ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_SHOP, ConfigboxApiTokenHelper::LEVEL_ORDER)) {
				$mayOrder = true;
				$mayWrite = true;
			}
			elseif ($scope === ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_SHOP, ConfigboxApiTokenHelper::LEVEL_MANAGE)) {
				$mayWrite = true;
			}
			else {
				$scopes[] = KText::_('Browse products and see your prices');
			}
		}

		// One line per thing being consented to.
		if ($mayWrite) {

			$scopes[] = KText::_('Configure products and manage your cart on your behalf');

			// Quotes exist on a Commerce 2 store only - a consent screen lists what can actually happen.
			if (ConfigboxStorefrontCommerceHelper::isAvailable()) {
				$scopes[] = KText::_('Request quotes for you - a quote binds nobody');
			}
		}

		// The binding act, spelled out as such and last (the consent card styles it as the line not to skim past).
		if ($mayOrder) {
			$scopes[] = ConfigboxStorefrontCommerceHelper::isAvailable()
				? KText::_('Place orders and accept quotes in your name - these are binding purchases')
				: KText::_('Place orders in your name, once this shop takes orders from assistants');
		}

		$this->renderPage($this->consentBody($this->clientIdentityHtml($request), $scopes, $requestId, (string) $request['nonce'], $mayOrder && ConfigboxStorefrontCommerceHelper::isAvailable(), $this->agentChoicesHtml($cbUserId, $request)));
	}

	/**
	 * The consent card's two questions about the agent: its name (filled in with the default) and what it
	 * may do - the four levels of ConfigboxAgentPermission, the highest allowed chosen, the ones above it
	 * greyed out with why.
	 *
	 * @param int   $cbUserId
	 * @param array $request
	 * @return string '' for nobody signed in (the plain list stands then)
	 */
	protected function agentChoicesHtml($cbUserId, array $request) {

		if ((int) $cbUserId <= 0) {
			return '';
		}

		$token = (object) array('id' => 0, 'name' => (string) (isset($request['client_name']) ? $request['client_name'] : ''), 'client_id' => (string) $request['client_id'], 'cb_user_id' => (int) $cbUserId);
		$row = ConfigboxAgentAccess::ensureConnection($token);
		$name = $row ? (string) $row->name : '';

		$maximum = ConfigboxAgentPermission::getMaximum($cbUserId);
		$chosen = ($row && isset($row->connection_key)) ? ConfigboxAgentPermission::getChosen((string) $row->connection_key) : null;
		$checked = ($chosen === null) ? $maximum['level'] : ConfigboxAgentPermission::lower($chosen, $maximum['level']);
		$descriptions = ConfigboxAgentPermission::getDescriptions();

		$levels = '';

		foreach (ConfigboxAgentPermission::getLabels() as $level => $label) {

			$allowed = (ConfigboxAgentPermission::getRank($level) <= ConfigboxAgentPermission::getRank($maximum['level']));
			$why = (!$allowed && isset($maximum['why'][$level])) ? '<span class="why">'.htmlspecialchars($maximum['why'][$level], ENT_QUOTES).'</span>' : '';

			$levels .= '<label class="level'.($allowed ? '' : ' is-unavailable').'">'
				.'<input type="radio" name="agent_permission" value="'.htmlspecialchars($level, ENT_QUOTES).'"'.(($level === $checked) ? ' checked="checked"' : '').($allowed ? '' : ' disabled="disabled"').' />'
				.'<span><strong>'.htmlspecialchars($label, ENT_QUOTES).'</strong><span class="what">'.htmlspecialchars($descriptions[$level], ENT_QUOTES).'</span>'.$why.'</span>'
				.'</label>';
		}

		return '
					<div class="agent-name">
						<label for="agent-name">'.htmlspecialchars(KText::_('AGENT_NAME_ASK', 'Give this agent a name'), ENT_QUOTES).'</label>
						<input type="text" id="agent-name" name="agent_name" maxlength="'.(int) ConfigboxAgentAccess::NAME_MAX_LENGTH.'" value="'.htmlspecialchars($name, ENT_QUOTES).'" />
						<p class="note">'.htmlspecialchars(KText::_('OAUTH_AGENT_NAME_HELP', 'So you can tell your agents apart on your account page, in their activity and on the quotes and orders they prepare. You can connect several.'), ENT_QUOTES).'</p>
					</div>
					<fieldset class="levels">
						<legend>'.htmlspecialchars(KText::_('AGENT_LEVEL_TITLE', 'What it may do'), ENT_QUOTES).'</legend>
						<p class="note">'.htmlspecialchars(KText::_('OAUTH_AGENT_LEVEL_HELP', 'Each step includes the ones before it. You can change it on your account page at any time.'), ENT_QUOTES).'</p>
						'.$levels.'
					</fieldset>';
	}

	/**
	 * Who is asking, as far as this server knows - for the sign-in and the consent card.
	 *
	 * Two lines, and the difference between them is the point:
	 *
	 *   "It calls itself"          the name the client sent when it registered itself. Anybody can
	 *                              register under any name, so it is shown as a claim, with a sentence
	 *                              saying so - never as the heading of the card or the subject of a
	 *                              sentence the store appears to be saying.
	 *   "It will send you back to" the host of the redirect address. This one the server does know:
	 *                              the code only ever goes to an address the client registered,
	 *                              matched byte for byte. A name that says one company above a host
	 *                              that belongs to another is the thing a customer should notice. A
	 *                              loopback address is an application on the customer's own device and
	 *                              is said in words - "127.0.0.1" tells a customer nothing.
	 *
	 * @param array $request The stashed authorize request (client_name, redirect_uri).
	 * @return string HTML
	 */
	protected function clientIdentityHtml(array $request) {

		$name = ConfigboxOauthHelper::sanitiseClientName(isset($request['client_name']) ? $request['client_name'] : '');
		$host = ConfigboxOauthHelper::getRedirectHost(isset($request['redirect_uri']) ? $request['redirect_uri'] : '');

		if ($host === '') {
			$host = KText::_('OAUTH_CLIENT_ON_DEVICE', 'an application on your own device');
		}

		return '
				<dl class="who">
					<dt>'.htmlspecialchars(KText::_('OAUTH_CLIENT_CALLS_ITSELF', 'It calls itself'), ENT_QUOTES).'</dt>
					<dd><strong>'.htmlspecialchars($name, ENT_QUOTES).'</strong></dd>
					<dt>'.htmlspecialchars(KText::_('OAUTH_CLIENT_RETURNS_TO', 'It will send you back to'), ENT_QUOTES).'</dt>
					<dd><strong>'.htmlspecialchars($host, ENT_QUOTES).'</strong></dd>
				</dl>
				<p class="note who-note">'.htmlspecialchars(KText::_('OAUTH_CLIENT_NAME_UNVERIFIED', 'The application chose this name itself. The store has not checked it.'), ENT_QUOTES).'</p>';
	}

	/**
	 * The card somebody sees instead of the consent when their account may not use an agent: what the
	 * store's rule is, where they stand, and the way to the request.
	 *
	 * @param int $cbUserId
	 * @return string The page's body HTML.
	 */
	protected function agentAccessBody($cbUserId) {

		$state = ConfigboxAgentAccess::getState($cbUserId);
		$pageUrl = htmlspecialchars(ConfigboxAgentAccessMail::storefrontUrl(ConfigboxAgentAccess::getPageLink()), ENT_QUOTES);
		$button = '';
		$note = '';

		switch ($state) {

			case 'blocked':
				$title = KText::_('OAUTH_AGENT_BLOCKED_TITLE', 'AI agents are switched off for your account');
				$lead = KText::_('OAUTH_AGENT_BLOCKED_LEAD', 'This store has switched off the use of AI agents for your account. Please contact us if you think this is a mistake. You can keep shopping yourself as before.');
				break;

			case 'company_denied':
				$title = KText::_('OAUTH_AGENT_COMPANY_DENIED_TITLE', 'Your company does not let you use AI agents');
				$lead = KText::_('OAUTH_AGENT_COMPANY_DENIED_LEAD', 'The administrator of your company account has not allowed you to set up AI agents in this shop. Please ask them. You can keep shopping yourself as before.');
				break;

			case 'pending':
				$title = KText::_('OAUTH_AGENT_PENDING_TITLE', 'Your request is waiting for our decision');
				$lead = KText::_('OAUTH_AGENT_PENDING_LEAD', 'This store lets customers use AI agents on request. We have your request and will write to you as soon as it is decided. Then start the connection from your assistant again.');
				$button = KText::_('OAUTH_AGENT_SEE_REQUEST', 'See my request');
				break;

			case 'rejected':
				$request = ConfigboxAgentAccess::getLatestRequest($cbUserId);
				$title = KText::_('OAUTH_AGENT_REJECTED_TITLE', 'Your request was declined');
				$lead = KText::_('OAUTH_AGENT_REJECTED_LEAD', 'This store lets customers use AI agents on request, and we declined your last request. You can send a new one.');
				$note = ($request && trim((string) $request->decision_note) !== '') ? (string) $request->decision_note : '';
				$button = KText::_('OAUTH_AGENT_REQUEST_AGAIN', 'Send a new request');
				break;

			case 'not_allowed':
				// A level of the cascade says no for this account: nothing to ask for. The sentence says which.
				$title = KText::_('AGENT_PAGE_STATE_NOT_ALLOWED_TITLE', 'AI agents are not available for your account');
				$lead = ConfigboxAgentAccess::getReason($cbUserId).' '.KText::_('AGENT_PAGE_STATE_NOT_ALLOWED_TEXT', 'You keep shopping yourself as before. Please contact us if you would like to use an agent.');
				break;

			default:
				$title = KText::_('OAUTH_AGENT_REQUEST_TITLE', 'This store lets customers use AI agents on request');
				$lead = KText::_('OAUTH_AGENT_REQUEST_LEAD', 'Your account is not enabled for it yet. Tell us in a few words what you want to use the assistant for - we will write to you as soon as it is decided. Then start the connection from your assistant again.');
				$button = KText::_('OAUTH_AGENT_REQUEST_BUTTON', 'Request the use of AI agents');
		}

		return '
			<div class="card agent-access agent-access-'.htmlspecialchars($state, ENT_QUOTES).'">
				<h1>'.htmlspecialchars($title, ENT_QUOTES).'</h1>
				<p class="lead">'.htmlspecialchars($lead, ENT_QUOTES).'</p>'
				.(($note !== '') ? '<div class="who who-note"><dt>'.htmlspecialchars(KText::_('OAUTH_AGENT_STORE_MESSAGE', 'Our message'), ENT_QUOTES).'</dt><dd>'.nl2br(htmlspecialchars($note, ENT_QUOTES)).'</dd></div>' : '')
				.(($button !== '') ? '<div class="buttons buttons-single"><a class="btn btn-primary" href="'.$pageUrl.'">'.htmlspecialchars($button, ENT_QUOTES).'</a></div>' : '')
				.'<p class="note">'.htmlspecialchars(KText::_('OAUTH_AGENT_NOTHING_CONNECTED', 'Nothing was connected. You can close this window.'), ENT_QUOTES).'</p>
			</div>';
	}

	/**
	 * @param string $identityHtml clientIdentityHtml()
	 * @return string The consent page's body HTML.
	 */
	protected function consentBody($identityHtml, array $scopes, $requestId, $nonce, $askOrderLimit = false, $agentChoicesHtml = '') {

		// The one thing the customer can dial down rather than only allow or deny: how much the
		// assistant may spend on one order before it has to come back to them.
		$limitHtml = '';

		if ($askOrderLimit) {
			$currency = htmlspecialchars((string) ConfigboxCurrencyHelper::getBaseCurrency()->code, ENT_QUOTES);
			$limitHtml = '
					<div class="limit">
						<label for="order-limit-net">'.htmlspecialchars(KText::_('OAUTH_ORDER_LIMIT_LABEL', 'It may place an order by itself up to'), ENT_QUOTES).'</label>
						<div class="limit-input"><input type="text" inputmode="decimal" id="order-limit-net" name="order_limit_net" placeholder="'.htmlspecialchars(KText::_('OAUTH_ORDER_LIMIT_PLACEHOLDER', 'no limit'), ENT_QUOTES).'" /> <span>'.$currency.' '.htmlspecialchars(KText::_('OAUTH_ORDER_LIMIT_NET', 'net, per order'), ENT_QUOTES).'</span></div>
						<p class="note">'.htmlspecialchars(KText::_('OAUTH_ORDER_LIMIT_HELP_OPTIONAL', 'Optional. A larger order is not placed: it waits in your account until you have approved it yourself. Leave empty to set no limit - you can set or change limits on your account page at any time.'), ENT_QUOTES).'</p>
					</div>';
		}

		$consentUrl = htmlspecialchars(ConfigboxOauthHelper::getIssuer().'/cbx-api/oauth/consent', ENT_QUOTES);

		$items = '';
		foreach ($scopes as $line) {
			$items .= '<li>'.htmlspecialchars($line, ENT_QUOTES).'</li>';
		}

		// This promise is now backed by a real control: the account page lists connected assistants
		// with what they have been doing and a button that turns one off (revocation takes effect on
		// the next call). It said "ask the store" while that screen did not exist - a consent prompt
		// must not claim a control the product lacks.
		$revokeNote = KText::_('It shops as you and sees your prices. It cannot see other customers or the store\'s back office. You can see what it has done, and turn it off, on your account page at any time.');

		// The shop's own addition, in the CUSTOMER's language - it is a translatable setting
		// (langType 130) precisely because a person reads it here, at the moment they decide whether
		// to trust an assistant with their account. Empty on a store that has not set one, which is
		// the default and leaves the standard note standing alone.
		$shopNote = trim((string) ConfigboxCacheHelper::getTranslation('#__cbx_strings', 130, 1));

		$shopNoteHtml = ($shopNote === '')
			? ''
			: '<p class="note">'.htmlspecialchars($shopNote, ENT_QUOTES).'</p>';

		return '
			<div class="card">
				<h1>'.htmlspecialchars(KText::_('Allow access?'), ENT_QUOTES).'</h1>
				<p class="lead">'.htmlspecialchars(KText::_('OAUTH_CONSENT_LEAD', 'An application is asking to act in this store as you.'), ENT_QUOTES).'</p>
				'.$identityHtml.'
				'.(($agentChoicesHtml === '') ? '<p class="lead">'.htmlspecialchars(KText::_('OAUTH_CONSENT_CAN', 'It will be able to:'), ENT_QUOTES).'</p>
				<ul>'.$items.'</ul>' : '').'
				<p class="note">'.htmlspecialchars($revokeNote, ENT_QUOTES).'</p>
				'.$shopNoteHtml.'
				<form method="post" action="'.$consentUrl.'">
					<input type="hidden" name="request_id" value="'.htmlspecialchars($requestId, ENT_QUOTES).'" />
					<input type="hidden" name="nonce" value="'.htmlspecialchars($nonce, ENT_QUOTES).'" />'.$agentChoicesHtml.$limitHtml.'
					<div class="buttons">
						<button type="submit" name="decision" value="deny" class="btn btn-secondary">'.htmlspecialchars(KText::_('Deny'), ENT_QUOTES).'</button>
						<button type="submit" name="decision" value="allow" class="btn btn-primary">'.htmlspecialchars(KText::_('Allow'), ENT_QUOTES).'</button>
					</div>
				</form>
			</div>';
	}

	/**
	 * Renders a full standalone HTML page - theme-aware, self-contained - around a body fragment.
	 *
	 * @param string $bodyHtml
	 * @return void
	 */
	protected function renderPage($bodyHtml) {

		KenedoPlatform::p()->setDocumentMimeType('text/html');

		echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
			.'<meta name="viewport" content="width=device-width, initial-scale=1">'
			.'<meta name="robots" content="noindex, nofollow">'
			.'<title>'.htmlspecialchars(KText::_('Authorize'), ENT_QUOTES).'</title>'
			.'<style>'
			.':root{--bg:#f4f5f7;--card:#fff;--ink:#1a1d21;--muted:#5b636c;--line:#e2e5e9;--accent:#2563eb;--accent-ink:#fff}'
			.'@media (prefers-color-scheme:dark){:root{--bg:#0e1116;--card:#171b21;--ink:#e6e9ee;--muted:#9aa4af;--line:#2a2f37;--accent:#5b8cff;--accent-ink:#0e1116}}'
			.'*{box-sizing:border-box}body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:var(--bg);color:var(--ink);font:16px/1.55 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;padding:24px}'
			.'.card{background:var(--card);border:1px solid var(--line);border-radius:14px;max-width:440px;width:100%;padding:30px 30px 26px;box-shadow:0 8px 30px -12px rgba(0,0,0,.25)}'
			.'h1{font-size:22px;margin:0 0 14px}.lead{margin:0 0 14px}ul{margin:0 0 16px;padding-left:20px}li{margin:6px 0}'
			.'.note{font-size:13.5px;color:var(--muted);margin:0 0 22px}'
			.'.who{display:grid;grid-template-columns:auto 1fr;gap:4px 14px;margin:0 0 8px;padding:12px 14px;border:1px solid var(--line);border-radius:8px;background:var(--bg)}'
			.'.who dt{color:var(--muted);font-size:13.5px}.who dd{margin:0;overflow-wrap:anywhere}.who-note{margin-bottom:16px}'
			.'.buttons{display:flex;gap:10px;justify-content:flex-end}'
			// A single-action form (sign in) gets a full-width button - the shape a login is expected
			// to have, and a bigger target. The consent dialog keeps its right-aligned Deny/Allow pair.
			.'.buttons-single{display:block;margin-top:4px}.buttons-single .btn{width:100%;padding:12px 18px}'
			.'form+.note{margin-top:16px;margin-bottom:0}'
			.'label{display:block;font-size:13.5px;font-weight:600;margin:0 0 6px}'
			.'input[type=email],input[type=password]{display:block;width:100%;font:inherit;padding:10px 12px;margin:0 0 16px;'
				.'border:1px solid var(--line);border-radius:8px;background:var(--bg);color:var(--ink)}'
			.'input[type=email]:focus,input[type=password]:focus{outline:2px solid var(--accent);outline-offset:1px;border-color:var(--accent)}'
			.'.error{background:rgba(220,38,38,.1);border:1px solid rgba(220,38,38,.45);color:#b91c1c;'
				.'padding:10px 12px;border-radius:8px;font-size:14px;margin:0 0 16px}'
			.'@media (prefers-color-scheme:dark){.error{color:#fca5a5}}'
			.'.btn{font:inherit;font-weight:600;padding:10px 18px;border-radius:8px;border:1px solid var(--line);cursor:pointer;background:var(--card);color:var(--ink)}'
			.'.btn-primary{background:var(--accent);border-color:var(--accent);color:var(--accent-ink)}'
			.'a.btn{display:block;text-align:center;text-decoration:none}.agent-access .buttons-single{margin:0 0 18px}.agent-access .note{margin:0}'
			.'div.who dt{font-weight:600}'
			// The agent's name and what it may do (agentChoicesHtml()).
			.'.agent-name input{display:block;width:100%;font:inherit;padding:10px 12px;margin:0 0 6px;border:1px solid var(--line);border-radius:8px;background:var(--bg);color:var(--ink)}'
			.'.agent-name input:focus{outline:2px solid var(--accent);outline-offset:1px;border-color:var(--accent)}'
			.'.agent-name .note{margin-bottom:16px}'
			.'fieldset.levels{border:0;margin:0 0 16px;padding:0;min-width:0}fieldset.levels legend{font-size:13.5px;font-weight:600;margin:0 0 4px;padding:0}fieldset.levels .note{margin:0 0 8px}'
			.'label.level{display:flex;gap:10px;align-items:flex-start;font-weight:400;font-size:14.5px;margin:0 0 6px;padding:9px 12px;border:1px solid var(--line);border-radius:8px;cursor:pointer}'
			.'label.level:has(input:checked){border-color:var(--accent)}label.level input{margin-top:4px}'
			.'label.level strong{display:block}label.level .what{display:block;color:var(--muted);font-size:13px}'
			.'label.level.is-unavailable{cursor:not-allowed;color:var(--muted);border-style:dashed}label.level .why{display:block;font-size:13px;color:#b45309}'
			.'@media (prefers-color-scheme:dark){label.level .why{color:#fbbf24}}'
			// The per-order limit: styled like the other fields, and only there while Order is chosen.
			.'.limit{margin:0 0 16px}.limit label{display:block;font-size:13.5px;font-weight:600;margin:0 0 4px}'
			.'.limit-input{display:flex;gap:8px;align-items:center}.limit-input input{flex:0 1 12rem;min-width:0;font:inherit;padding:8px 10px;border:1px solid var(--line);border-radius:8px;background:var(--bg);color:var(--ink)}'
			.'.limit-input input:focus{outline:2px solid var(--accent);outline-offset:1px;border-color:var(--accent)}'
			.'form:has(input[name=agent_permission]):not(:has(input[name=agent_permission][value=orders]:checked)) .limit{display:none}'
			.'</style></head><body>'.$bodyHtml.'</body></html>';
	}

	/**
	 * An error page - shown when redirecting would be unsafe (unknown client, bad redirect_uri).
	 *
	 * @param string $message
	 * @return void
	 */
	protected function renderError($message) {
		KenedoPlatform::p()->setResponseStatus(400);
		$this->renderPage('<div class="card"><h1>'.htmlspecialchars(KText::_('Something went wrong'), ENT_QUOTES).'</h1><p class="lead">'.htmlspecialchars($message, ENT_QUOTES).'</p></div>');
	}

}
