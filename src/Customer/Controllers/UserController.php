<?php

namespace Rovexo\CbxCore\Customer\Controllers;

use ConfigboxAccountSecurity;
use ConfigboxApiActivityHelper;
use ConfigboxApiResponse;
use ConfigboxCommerce2Mandate;
use ConfigboxCurrencyHelper;
use ConfigboxDocumentCurrency;
use ConfigboxGuestAccount;
use ConfigboxLoginHelper;
use ConfigboxPasswordRules;
use ConfigboxPermissionHelper;
use ConfigboxRateLimitHelper;
use ConfigboxSignInLockout;
use ConfigboxStoreHelper;
use ConfigboxTimeZoneHelper;
use ConfigboxUserHelper;
use KenedoPlatform;
use KRequest;
use KSession;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\OpenResets;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\SignInHelp;
use Rovexo\CbxCore\Customer\AccountSecurity\SecurityPages;
use Rovexo\CbxCore\Customer\AccountSecurity\SignInRequirement;
use Rovexo\CbxCore\Customer\Controllers\UserController as ConfigboxControllerUser;
use Rovexo\CbxCore\Customer\Views\UserView as ConfigboxViewUser;
use Rovexo\CbxCore\Customer\AccountSecurity\AccountLinks;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\FrameworkException as KenedoException;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Http\Routes as KenedoRouterHelper;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function array_keys;
use function base64_decode;
use function count;
use function filter_var;
use function implode;
use function in_array;
use function is_array;
use function json_decode;
use function json_encode;
use function mb_strlen;
use function preg_match;
use function rawurldecode;
use function time;
use function trim;

#[LegacyName('ConfigboxControllerUser')]
class UserController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'user';

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * Signing in and out, registering and saving the customer form are used by API clients too (the
	 * runtime API, headless shops) and by the forms that work without JavaScript: GUARD_API - a POST,
	 * refused when a browser sends it from another site (no signing a visitor into somebody else's
	 * account, no changing their address from elsewhere). The later steps of signing in prove the
	 * visitor by their code or passkey and are not guarded. Leaving the second sign-in step changes the
	 * session (GUARD_FORM, its page's script sends the token).
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'loginUser'        => KenedoController::GUARD_API,
			'logoutUser'       => KenedoController::GUARD_API,
			'registerUser'     => KenedoController::GUARD_API,
			'store'            => KenedoController::GUARD_API,
			'cancelSecondStep' => KenedoController::GUARD_FORM,
			'askForSignInHelp' => KenedoController::GUARD_FORM,
		);
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewUser
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewUser');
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

	/**
	 * Turns off one of THIS customer's connected AI assistants.
	 *
	 * The whole point of the screen this serves: a customer does it themselves and need not ask the store.
	 *
	 * Ownership is enforced in ConfigboxApiActivityHelper::revokeForCustomer(), as one scoped UPDATE
	 * rather than a read-compare-write here - a token is addressable by a small integer, and "revoke
	 * id 41" from a signed-in customer must never reach somebody else's credential. A foreign or
	 * unknown id gets the same message as a stale one, so the form cannot be used to discover which
	 * token ids exist.
	 *
	 * @return void
	 */
	function revokeApiToken() {

		$tokenId = KRequest::getInt('token_id', 0);

		// The acting customer, from the session - never from the request. A signed-out visitor has a
		// temporary user and owns no tokens, so revokeForCustomer() would refuse anyway; this is the
		// clearer answer.
		$user = ConfigboxUserHelper::getUser();

		if (!$user || (int) $user->is_temporary === 1) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('Please sign in first.'), 'error');
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=user', false));
			$this->redirect();
			return;
		}

		$revoked = ConfigboxApiActivityHelper::revokeForCustomer($tokenId, (int) ConfigboxUserHelper::getUserId());

		if ($revoked) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('That assistant can no longer use your account.'), 'message');
		}
		else {
			KenedoPlatform::p()->sendSystemMessage(KText::_('That access was already turned off, or is not yours.'), 'error');
		}

		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=user', false));
		$this->redirect();
	}

	function removeOrder() {
		
		// Get and sanitize record ids
		$cids = KRequest::getArray('cid');
		foreach ($cids as &$cid) {
			$cid = (int)$cid;
		}
		
		// Bounce if no ids where found
		if (count($cids) == 0) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('No orders chosen for removal.'), 'warning');
			return false;
		}
		
		// Get the store ID
		$storeId = ConfigboxStoreHelper::getStoreId();
		
		// Find the records that the user should be able to reach
		$db = KenedoPlatform::getDb();
		$query = "SELECT `id`, `user_id`, `status` FROM `#__cbx_classic_order_records` WHERE `id` IN (".implode(',',$cids).")";
		if ($storeId != 1) {
			$query .= " AND store_id = ".(int)$storeId;
		}
		$db->setQuery($query);
		$removalItems = $db->loadObjectList('id');
		
		// Bounce if nothing is there
		if (!$removalItems) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('No orders chosen for removal.'), 'warning');
			return false;
		}
		
		// Get the user's id
		$userId = ConfigboxUserHelper::getUserId();
		
		// Loop through the orders and see if the user can actually remove them
		foreach ($removalItems as $item) {
			if ((int) $userId === 0 || (int) $item->user_id !== (int) $userId) {
				$platformUserId = KenedoPlatform::p()->getUserId();
				if (ConfigboxPermissionHelper::canEditOrders($platformUserId) == false) {
					KenedoPlatform::p()->sendSystemMessage(KText::_('You cannot remove orders of other customers.'), 'error');
					return false;
				}
			}
			if (ConfigboxPermissionHelper::isPermittedAction('removeOrderRecord', $item) == false) {
				$platformUserId = KenedoPlatform::p()->getUserId();
				if (ConfigboxPermissionHelper::canEditOrders($platformUserId) == false) {
					KenedoPlatform::p()->sendSystemMessage(KText::sprintf('You cannot remove order %s because if its status.',$item->id), 'error');
					return false;
				}
			}
				
		}
		
		// Get the ids of the order records
		$orderIds = array_keys($removalItems);
		
		// Get the model and try to remove them. delete() THROWS on refusal since the exceptions
		// conversion - the `$success == false` branch it replaced was dead code, so a refused
		// deletion rendered the host's error page instead of this feedback.
		$model = KenedoModel::getModel('ConfigboxModelOrders');

		try {
			$model->delete($orderIds);
			KenedoPlatform::p()->sendSystemMessage(KText::_('Order removed.'), 'message');
		}
		catch (KenedoException $e) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('An error occurred during order deletion. Please try again later.'), 'error');
		}
		
		// Redirect to the customer account page
		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=user',false));
		$this->redirect();

		return true;
	}

	function store() {

		// Get the default model
		$model = KenedoModel::getModel('ConfigboxModelCustomers');

		// Make a normalized data object from HTTP request data
		$data = $model->getDataFromRequest(KRequest::getKeyword('form_type', 'profile'));

		// The visitor's own record only - not the one a posted id names (see the helper). The back office
		// edits customers through admincustomers; should its form ever post here, staff keep their say.
		if (KenedoPlatform::p()->isAdminArea() == false) {
			ConfigboxUserHelper::pinCustomerDataToCurrentUser($data);
		}

		// Prepare the data
		$model->prepareForStorage($data);

		// See what kind of customer form we deal with
		$formType = KRequest::getKeyword('form_type', 'profile');

		// Validating and storing both report a refusal by throwing; the base class helpers turn each
		// into the same envelope every other endpoint answers - 422 with field-level
		// validationIssues (the model's issues ride the exception, field names intact), 500 with the
		// apology - so the customer form reads the one shape the choke point already understands.
		try {
			$model->validateData($data, $formType);
			$model->store($data);
		}
		catch (KenedoValidationException $e) {

			$this->sendValidationFailure($e);
			return;

		}
		catch (KenedoSystemException $e) {

			$this->sendSystemFailure($e, 'STORE_FAILED', KText::_('A system error occurred. Please try again later.'));
			return;

		}

		ConfigboxApiResponse::ok(array('id' => (int) $data->id))
			->addMeta('feedback', KText::_('Record saved.'))
			->send();

	}

	/**
	 * Signs in - into the platform and ConfigBox (ConfigboxLoginHelper::attemptSignIn()). The sign-in
	 * page, the sign-in modal and any API client post here.
	 *
	 * Answers the envelope:
	 *  - 422 VALIDATION_FAILED with validationIssues on `email` / `password` when one is empty
	 *  - 401 LOGIN_FAILED with an issue on `password` when the two do not match an account
	 *  - 429 TOO_MANY_ATTEMPTS when this address tried too often
	 *  - 429 ACCOUNT_LOCKED with an issue on `password` when the account had too many wrong passwords
	 *    and is locked for a while (ConfigboxSignInLockout) - the right password too, and an address
	 *    without an account the same way
	 *  - 403 ACCOUNT_SUSPENDED (no field issue) when the password was right but an
	 *    administrator of the person's company suspended the account
	 *  - 200 with loggedIn false and secondStep {methods} when the password was right and the account
	 *    has a second factor: the sign-in waits for verifySecondStep() (or signInWithPasskey() style
	 *    passkey step, or continueSecondStepElsewhere())
	 *  - 200 with loggedIn, userId, name, redirect (where to go now: `return_success` when it is an
	 *    address of this site, else the account page - or the account security prompt first, when the
	 *    store wants this account to set up a second step), areas, and the platform's form token (the
	 *    platform may start a new session on sign-in, which makes the token of the page stale)
	 *
	 * The return URLs are still carried by the form; the CLIENT navigates, which is the only way the
	 * page, the modal and a plain API client can share one response.
	 */
	/**
	 * A return address the form carries (return_success, return_failure), as the form sent it - older
	 * forms URL-encode it. Where a plain form post (without JavaScript) is sent on to; see
	 * ConfigboxApiResponse::sendOrRedirect(), which also checks that it is an address of this site.
	 *
	 * @param string $name
	 * @return string
	 */
	protected function getReturnUrl($name) {
		$url = KRequest::getString($name, '');
		if (preg_match('#^(https?%3A|index\.php%3F|%2F)#i', $url)) {
			$url = rawurldecode($url);
		}
		return $url;
	}

	/**
	 * Where a sign-in sent without JavaScript goes when it did not work: the form's return_failure, else
	 * the sign-in page.
	 *
	 * @return string
	 */
	protected function getLoginFailureUrl() {
		$url = $this->getReturnUrl('return_failure');
		return ($url !== '') ? $url : KLink::getRoute('index.php?option=com_configbox&view=user&layout=login', false);
	}

	function loginUser() {

		$email = trim(KRequest::getString('username',''));
		$password = KRequest::getString('password','');
		$remember = (KRequest::getInt('remember', 0) === 1);

		// Either email or username can be used
		if ($email === '') {
			$email = trim(KRequest::getString('email',''));
		}

		if ($email === '' || $password === '') {
			$response = ConfigboxApiResponse::validationFailed('VALIDATION_FAILED', KText::_('LOGIN_FILL_IN_BOTH', 'Please enter your e-mail address and your password.'));
			if ($email === '') {
				$response->addIssue('email', 'REQUIRED', KText::_('LOGIN_ENTER_EMAIL', 'Please enter your e-mail address.'));
			}
			if ($password === '') {
				$response->addIssue('password', 'REQUIRED', KText::_('LOGIN_ENTER_PASSWORD', 'Please enter your password.'));
			}
			$response->sendOrRedirect($this->getReturnUrl('return_success'), $this->getLoginFailureUrl());
			return;
		}

		$outcome = ConfigboxLoginHelper::attemptSignIn($email, $password, $remember);

		if ($outcome === ConfigboxLoginHelper::SIGNIN_LIMITED) {
			$this->sendTooManyAttempts();
			return;
		}

		// Too many wrong passwords for the account: the same answer whether the address has one or not.
		if ($outcome === ConfigboxLoginHelper::SIGNIN_LOCKED) {
			$message = ConfigboxSignInLockout::getLockedMessage();
			ConfigboxApiResponse::problem(429, 'ACCOUNT_LOCKED', $message)
				->addIssue('password', 'ACCOUNT_LOCKED', $message)
				->sendOrRedirect('', $this->getLoginFailureUrl());
			return;
		}

		if ($outcome === ConfigboxLoginHelper::SIGNIN_SECOND_STEP) {
			$this->sendSecondStepAnswer();
			return;
		}

		// The password was right, but the person's company suspended the account: say so - they can
		// do nothing about it here, only their administrator can.
		if ($outcome === ConfigboxLoginHelper::SIGNIN_SUSPENDED) {
			$message = ConfigboxCommerce2Mandate::getSuspendedMessage();
			// Above the form, not on the password: the password was right.
			ConfigboxApiResponse::forbidden('ACCOUNT_SUSPENDED', $message)->sendOrRedirect($this->getReturnUrl('return_success'), $this->getLoginFailureUrl());
			return;
		}

		if ($outcome !== ConfigboxLoginHelper::SIGNIN_OK) {
			$message = KText::_('Login failed. Please check your email address and password.');
			ConfigboxApiResponse::unauthenticated('LOGIN_FAILED', $message)
				->addIssue('password', 'LOGIN_FAILED', $message)
				->sendOrRedirect($this->getReturnUrl('return_success'), $this->getLoginFailureUrl());
			return;
		}

		$this->sendSignedInAnswer();

	}

	/**
	 * The answer of a sign-in that succeeded (loginUser, verifySecondStep, signInWithPasskey).
	 */
	protected function sendSignedInAnswer($usedBackupCode = false) {

		$platform = KenedoPlatform::p();

		$requested = KRequest::getString('return_success', '');
		// Older forms sent the address URL-encoded.
		if (preg_match('#^https?%3A#i', $requested)) {
			$requested = rawurldecode($requested);
		}
		$redirect = ConfigboxLoginHelper::toSafeReturnUrl($requested);
		if ($redirect === '') {
			$areas = ConfigboxLoginHelper::getAreaLinks();
			$redirect = ConfigboxLoginHelper::toSafeReturnUrl($areas ? $areas[0]['url'] : KLink::getRoute('index.php?option=com_configbox&view=user', false));
		}

		$securityPrompt = ConfigboxAccountSecurity::getPromptMode(ConfigboxUserHelper::getUserId());
		$next = ConfigboxLoginHelper::getAfterSignInUrl($redirect);

		// The page where the lost device is removed, on the way to where they were going
		if ($usedBackupCode && $securityPrompt === '') {
			$securityPrompt = 'backup';
			$page = Cbx::get(SecurityPages::class)->getUrl($redirect, false);
			$next = $page.((strpos($page, '?') === false) ? '?' : '&').'backup=1';
		}

		ConfigboxApiResponse::ok(array(
				'loggedIn' => true,
				'userId'   => ConfigboxUserHelper::getUserId(),
				'name'     => ConfigboxLoginHelper::getSignedInName(),
				'redirect' => $next,
				// '' | recommended | required | backup (a backup code was used) - the modal leaves for the prompt instead of staying on the page
				'securityPrompt' => $securityPrompt,
				'areas'    => ConfigboxLoginHelper::getAreaLinks(),
				'csrfToken' => array('name' => (string) $platform->getCsrfTokenName(), 'value' => (string) $platform->getCsrfTokenValue()),
				// A light page of this site in the new session - the modal reads the host's account control from it.
				'refreshUrl' => ConfigboxLoginHelper::getOwnLoginUrl(),
			))
			->addMeta('feedback', KText::_('You have been successfully logged in.'))
			->sendOrRedirect($next, $this->getLoginFailureUrl());
	}

	/**
	 * The answer when the password was right and the second step waits: which ways the account has.
	 */
	protected function sendSecondStepAnswer() {

		$pending = ConfigboxAccountSecurity::getPendingSignIn();

		ConfigboxApiResponse::ok(array(
				'loggedIn' => false,
				'secondStep' => array(
					'methods' => $pending ? ConfigboxAccountSecurity::getSecondStepMethods($pending['platformUserId']) : array(),
				),
			))
			->addMeta('feedback', KText::_('LOGIN_SECOND_STEP_LEAD', 'Your account is protected with a second step. Enter the code from your authenticator app.'))
			->sendOrRedirect($this->getLoginFailureUrl(), $this->getLoginFailureUrl());
	}

	protected function sendTooManyAttempts() {
		ConfigboxApiResponse::problem(429, 'TOO_MANY_ATTEMPTS', KText::_('LOGIN_TOO_MANY_ATTEMPTS', 'Too many sign-in attempts. Please wait a few minutes and try again.'))->sendOrRedirect('', $this->getLoginFailureUrl());
	}

	/**
	 * The second step of a sign-in that waits for it (loginUser answered secondStep): a code of the
	 * authenticator app, a backup code, or what the browser answered for a passkey.
	 *
	 * Parameters: method (authenticator | backup_code | passkey), code (the code) or response (the
	 * passkey's answer, base64 JSON), return_success.
	 *
	 * Answers 200 like loginUser when it passed; 401 SECOND_STEP_FAILED with an issue on `code` when
	 * it did not; 401 SECOND_STEP_EXPIRED when nothing waits (any more), or after too many wrong codes
	 * (SECOND_STEP_LOCKED) - then the sign-in starts again with the password.
	 */
	function verifySecondStep() {

		$method = KRequest::getKeyword('method', 'authenticator');
		$value = ($method === 'passkey') ? (string) KRequest::getVar('response', '', 'METHOD', 'raw') : KRequest::getString('code', '');

		$result = ConfigboxAccountSecurity::checkPendingSecondStep($method, $value);

		if ($result === 'expired') {
			ConfigboxApiResponse::unauthenticated('SECOND_STEP_EXPIRED', KText::_('LOGIN_SECOND_STEP_EXPIRED', 'Your sign-in took too long. Please sign in again.'))->send();
			return;
		}

		if ($result === 'locked') {
			ConfigboxApiResponse::unauthenticated('SECOND_STEP_LOCKED', KText::_('LOGIN_SECOND_STEP_LOCKED', 'Too many wrong codes. Please sign in again in a few minutes.'))->send();
			return;
		}

		if ($result !== 'ok') {
			$message = ($method === 'passkey')
				? KText::_('LOGIN_SECOND_STEP_PASSKEY_FAILED', 'The passkey was not accepted. Please try again or use a code.')
				: KText::_('LOGIN_SECOND_STEP_WRONG_CODE', 'That code is not right. Please check it and try again.');
			ConfigboxApiResponse::unauthenticated('SECOND_STEP_FAILED', $message)->addIssue('code', 'SECOND_STEP_FAILED', $message)->send();
			return;
		}

		$pending = ConfigboxAccountSecurity::getPendingSignIn();

		if (ConfigboxLoginHelper::completePendingSignIn(true) == false) {
			ConfigboxApiResponse::unauthenticated('LOGIN_FAILED', KText::_('Login failed. Please check your email address and password.'))->send();
			return;
		}

		if ($pending && $method === 'passkey') {
			$this->recordPasskeyUse($pending['platformUserId']);
		}

		if ($pending) {
			Cbx::get(OpenResets::class)->finishUnlessStolen($pending['platformUserId']);
		}

		$this->sendSignedInAnswer($method === 'backup_code');
	}

	/**
	 * The passkey challenge for the second step of the sign-in that waits.
	 * Answers {options} (PublicKeyCredentialRequestOptions as JSON text), or 401 SECOND_STEP_EXPIRED.
	 */
	function getSecondStepPasskeyOptions() {

		$pending = ConfigboxAccountSecurity::getPendingSignIn();

		if (!$pending) {
			ConfigboxApiResponse::unauthenticated('SECOND_STEP_EXPIRED', KText::_('LOGIN_SECOND_STEP_EXPIRED', 'Your sign-in took too long. Please sign in again.'))->send();
			return;
		}

		$options = KenedoPlatform::p()->getPasskeySignInOptions($pending['platformUserId']);

		ConfigboxApiResponse::ok(array('options' => $options))->send();
	}

	/**
	 * For a factor only the platform's own page can check (an e-mail code, a security key of the
	 * platform's multi-factor authentication): signs in WITHOUT telling the platform the step passed,
	 * and answers the platform's page as `redirect` - the platform keeps the user there until it did.
	 */
	function continueSecondStepElsewhere() {

		$pending = ConfigboxAccountSecurity::getPendingSignIn();

		if (!$pending || !in_array('elsewhere', ConfigboxAccountSecurity::getSecondStepMethods($pending['platformUserId']), true)) {
			ConfigboxApiResponse::unauthenticated('SECOND_STEP_EXPIRED', KText::_('LOGIN_SECOND_STEP_EXPIRED', 'Your sign-in took too long. Please sign in again.'))->send();
			return;
		}

		if (ConfigboxLoginHelper::completePendingSignIn(false) == false) {
			ConfigboxApiResponse::unauthenticated('LOGIN_FAILED', KText::_('Login failed. Please check your email address and password.'))->send();
			return;
		}

		$return = ConfigboxLoginHelper::toSafeReturnUrl(KRequest::getString('return_success', ''));

		ConfigboxApiResponse::ok(array(
			'loggedIn' => true,
			'redirect' => KenedoPlatform::p()->getSecondSignInStepUrl($return),
		))->send();
	}

	/**
	 * "Ask for help" at the second step: no passkey, app or backup code any more. The password was right (a sign-in
	 * waits), so whoever may reset the account is told. Parameter: stolen (0 or 1). The waiting sign-in is over then.
	 *
	 * @see SignInHelp::ask()
	 */
	function askForSignInHelp() {

		$pending = ConfigboxAccountSecurity::getPendingSignIn();

		if (!$pending) {
			ConfigboxApiResponse::unauthenticated('SECOND_STEP_EXPIRED', KText::_('LOGIN_SECOND_STEP_EXPIRED', 'Your sign-in took too long. Please sign in again.'))->send();
			return;
		}

		Cbx::get(SignInHelp::class)->ask($pending['platformUserId'], KRequest::getInt('stolen') === 1);
		ConfigboxAccountSecurity::clearPendingSignIn();

		ConfigboxApiResponse::ok(array('asked' => true))
			->addMeta('feedback', KText::_('LOGIN_HELP_ASKED', 'Your request was sent. Somebody will get in touch with you. After that you get an e-mail with a link that works for 24 hours.'))
			->send();
	}

	/** "Back to sign in" from the second step: the waiting sign-in is dropped. */
	function cancelSecondStep() {
		ConfigboxAccountSecurity::clearPendingSignIn();
		ConfigboxApiResponse::ok(array('cancelled' => true))->send();
	}

	/**
	 * "Sign in with a passkey" (no password): the challenge for the account of the e-mail address.
	 * The platform's passkeys are bound to an account (Joomla's are not discoverable), so the address
	 * comes first, as on the platform's own login.
	 *
	 * Answers {options}; 404 NO_PASSKEY when the address has none (one message whether the address
	 * is unknown or simply has no passkey).
	 */
	function getPasskeySignInOptions() {

		KSession::delete(ConfigboxAccountSecurity::SESSION_PASSKEY_SIGNIN);

		if (!ConfigboxAccountSecurity::supportsPasskeys()) {
			ConfigboxApiResponse::notFound('NO_PASSKEY', KText::_('LOGIN_PASSKEY_NOT_AVAILABLE', 'Signing in with a passkey is not available here.'))->send();
			return;
		}

		$limit = ConfigboxRateLimitHelper::hit('signin');
		if (!$limit['allowed']) {
			$this->sendTooManyAttempts();
			return;
		}

		$email = trim(KRequest::getString('email', ''));

		if ($email === '') {
			ConfigboxApiResponse::validationFailed('VALIDATION_FAILED', KText::_('LOGIN_PASSKEY_ENTER_EMAIL', 'Enter your e-mail address first, then choose to sign in with a passkey.'))
				->addIssue('email', 'REQUIRED', KText::_('LOGIN_ENTER_EMAIL', 'Please enter your e-mail address.'))
				->send();
			return;
		}

		$platform = KenedoPlatform::p();
		$cbUserId = (int) ConfigboxUserHelper::getUserIdByEmail($email);
		$user = $cbUserId ? ConfigboxUserHelper::getUser($cbUserId, NULL, false) : NULL;
		$platformUserId = ($user && !empty($user->platform_user_id)) ? $user->platform_user_id : $platform->getUserIdByUsername($email);
		if (!$user || empty($user->platform_user_id)) {
			$cbUserId = 0;
		}

		$options = $platformUserId ? $platform->getPasskeySignInOptions($platformUserId) : '';

		if ($options === '') {
			ConfigboxApiResponse::notFound('NO_PASSKEY', KText::_('LOGIN_PASSKEY_NONE', 'There is no passkey for this e-mail address. Please sign in with your password.'))->send();
			return;
		}

		KSession::set(ConfigboxAccountSecurity::SESSION_PASSKEY_SIGNIN, array(
			'platformUserId' => (string) $platformUserId,
			'cbUserId' => $cbUserId,
			'expires' => time() + ConfigboxAccountSecurity::PENDING_SECONDS,
		));

		ConfigboxApiResponse::ok(array('options' => $options))->send();
	}

	/**
	 * "Sign in with a passkey": checks what the browser answered and signs in - a passkey counts as
	 * both steps, as on the platform's own login.
	 *
	 * Parameters: response (base64 JSON of the assertion), return_success.
	 */
	function signInWithPasskey() {

		$started = KSession::get(ConfigboxAccountSecurity::SESSION_PASSKEY_SIGNIN);
		KSession::delete(ConfigboxAccountSecurity::SESSION_PASSKEY_SIGNIN);

		if (!is_array($started) || empty($started['platformUserId']) || (int) $started['expires'] < time()) {
			ConfigboxApiResponse::unauthenticated('PASSKEY_EXPIRED', KText::_('LOGIN_PASSKEY_EXPIRED', 'The passkey sign-in took too long. Please try again.'))->send();
			return;
		}

		$limit = ConfigboxRateLimitHelper::hit('signin_second_step', 'account:'.$started['platformUserId']);
		$response = (string) KRequest::getVar('response', '', 'METHOD', 'raw');

		if (!$limit['allowed'] || KenedoPlatform::p()->checkPasskeySignIn($started['platformUserId'], $response) == false) {
			$message = KText::_('LOGIN_PASSKEY_FAILED', 'The passkey was not accepted. Please try again or sign in with your password.');
			ConfigboxApiResponse::unauthenticated('PASSKEY_FAILED', $message)->addIssue('email', 'PASSKEY_FAILED', $message)->send();
			return;
		}

		ConfigboxAccountSecurity::clearPendingSignIn();

		if (ConfigboxLoginHelper::completeSignIn($started['platformUserId'], (int) $started['cbUserId'], false, true) == false) {
			ConfigboxApiResponse::unauthenticated('LOGIN_FAILED', KText::_('Login failed. Please check your email address and password.'))->send();
			return;
		}

		$this->recordPasskeyUse($started['platformUserId']);
		Cbx::get(OpenResets::class)->finishUnlessStolen($started['platformUserId']);

		$this->sendSignedInAnswer();
	}

	/**
	 * Notes the last use of the passkey that just signed somebody in. Which one it was is in the
	 * browser's answer: its credential id.
	 *
	 * @param int|string $platformUserId
	 */
	protected function recordPasskeyUse($platformUserId) {

		$data = json_decode((string) base64_decode((string) KRequest::getVar('response', '', 'METHOD', 'raw')), true);

		if (!is_array($data) || empty($data['rawId'])) {
			return;
		}

		ConfigboxAccountSecurity::recordFactorUse($platformUserId, 'passkey:'.$data['rawId']);
	}

	/**
	 * The sign-in form for the sign-in modal (assets/javascript/loginModal.js): the same markup as the
	 * sign-in page (views/user/tmpl/loginform.php). Answers {html, loggedIn}; somebody signed in
	 * already gets loggedIn true and the "signed in as" panel instead of the form.
	 */
	function getLoginForm() {

		$view = KenedoView::getView('ConfigboxViewUser');
		$view->prepareLoginForm(KRequest::getString('return_success', ''), true);

		ConfigboxApiResponse::ok(array(
			'html' => $view->getViewOutput('loginform'),
			'loggedIn' => $view->isLoggedIn,
		))->send();

	}

	/**
	 * Logs out the current user from the platform (and ConfigBox)
	 */
	function logoutUser() {

		KenedoPlatform::p()->logout();

		ConfigboxApiResponse::ok(array('loggedOut' => true))->send();

	}
	
	function registerUser() {

		$userId = ConfigboxUserHelper::getUserId();
		if ($userId == 0) {
			$userId = ConfigboxUserHelper::createNewUser();
			ConfigboxUserHelper::setUserId($userId);
		}

		$userData = ConfigboxUserHelper::getUser($userId);

		$userData->billing_email = KRequest::getString('email','');
		$userData->billing_first_name = KRequest::getString('firstname','');
		$userData->billing_last_name = KRequest::getString('lastname','');

		$password 	= KRequest::getString('password');
		$password2 	= KRequest::getString('passwordconf');

		// One answer, whoever asked - same design as loginUser: the response is data, and the
		// register form carries the return URLs the CLIENT navigates to.
		if (trim($userData->billing_email) == '' || !filter_var($userData->billing_email, FILTER_VALIDATE_EMAIL)) {
			ConfigboxApiResponse::validationFailed('REGISTRATION_INVALID', KText::_('Please provide a valid email address.'))
				->addIssue('email', 'INVALID_VALUE', KText::_('Please provide a valid email address.'))
				->sendOrRedirect($this->getReturnUrl('return_success'), $this->getReturnUrl('return_failure'));
			return;
		}

		if ($password == '') {
			ConfigboxApiResponse::validationFailed('REGISTRATION_INVALID', KText::_('Please pick a password.'))
				->addIssue('password', 'REQUIRED', KText::_('Please pick a password.'))
				->sendOrRedirect($this->getReturnUrl('return_success'), $this->getReturnUrl('return_failure'));
			return;
		}

		$passwordProblem = ConfigboxPasswordRules::getProblem($password, $userData->billing_email);

		if ($passwordProblem !== '') {
			ConfigboxApiResponse::validationFailed('REGISTRATION_INVALID', $passwordProblem)
				->addIssue('password', 'WEAK', $passwordProblem)
				->sendOrRedirect($this->getReturnUrl('return_success'), $this->getReturnUrl('return_failure'));
			return;
		}

		if ($password != $password2) {
			ConfigboxApiResponse::validationFailed('REGISTRATION_INVALID', KText::_('The password confirmation does not match the password.'))
				->addIssue('passwordconf', 'INVALID_VALUE', KText::_('The password confirmation does not match the password.'))
				->sendOrRedirect($this->getReturnUrl('return_success'), $this->getReturnUrl('return_failure'));
			return;
		}

		$response = ConfigboxUserHelper::registerPlatformUser($userData, $password);

		if ($response == false) {
			ConfigboxApiResponse::validationFailed('REGISTRATION_FAILED', ConfigboxUserHelper::$error)->sendOrRedirect($this->getReturnUrl('return_success'), $this->getReturnUrl('return_failure'));
			return;
		}

		$loginResponse = KenedoPlatform::p()->login($response->username);

		// Not every host tells ConfigBox of the sign-in in this request (Magento does with the next one), and what
		// follows is stored on the customer's record
		if ($loginResponse) {
			ConfigboxUserHelper::syncWithPlatformUser(true);
		}

		// The "Time zone" of the form (preselected from the browser) - on the account's record: the sign-in
		// settles on a record of its own, not always the one the visitor had before. Without the sign-in,
		// on the record the platform user is linked to.
		$accountUserId = $loginResponse ? (int) ConfigboxUserHelper::getUserId() : (int) ConfigboxUserHelper::getUserIdByPlatformUserId((int) $response->platformUserId);
		ConfigboxTimeZoneHelper::storeFromRequest($accountUserId);

		// The "Preferred currency" of the form - an enabled one, else nothing (the store's default).
		$preferred = KRequest::getString('preferred_currency_id', '');
		if ($preferred !== '' && $accountUserId) {
			try {
				$currencyId = ConfigboxDocumentCurrency::normalizePreference($preferred);
				$db = KenedoPlatform::getDb();
				$db->setPreparedQuery("UPDATE `#__cbx_users` SET `preferred_currency_id` = :cid WHERE `id` = :id", array('cid' => $currencyId, 'id' => $accountUserId));
				$db->query();
				if ($loginResponse) {
					ConfigboxCurrencyHelper::applyPreferredCurrency($accountUserId);
				}
			}
			catch (KenedoValidationException $e) {
				KLog::log('Registration: preferred currency "'.$preferred.'" refused - '.$e->getMessage(), 'warning');
			}
		}

		if ($loginResponse == false) {
			// The account exists, only the automatic sign-in failed - tell the client so it can
			// send the visitor to the login page instead of the account page.
			ConfigboxApiResponse::ok(array(
					'registered' => true,
					'loggedIn'   => false,
				))
				->addMeta('feedback', KText::_('Could not login after registration.'))
				->sendOrRedirect($this->getReturnUrl('return_success'), $this->getReturnUrl('return_failure'));
			return;
		}

		ConfigboxApiResponse::ok(array(
				'registered' => true,
				'loggedIn'   => true,
				'userId'     => ConfigboxUserHelper::getUserId(),
			))
			->addMeta('feedback', KText::_('Thank you for registering. You are now registered and logged in.'))
			->sendOrRedirect($this->getReturnUrl('return_success'), $this->getReturnUrl('return_failure'));

	}
	
	function sendPasswordChangeVerificationCode() {
		
		$emailAddress = KRequest::getString('email','');
		$verificationCode = ConfigboxUserHelper::getPassword(16);
		
		$userId = ConfigboxUserHelper::getUserIdByEmail($emailAddress);

		if ($userId && Cbx::get(AccountLinks::class)->mayMailPasswordTo((int) ConfigboxAccountSecurity::getPlatformUserId($userId), (string) $emailAddress) === false) {
			$userId = 0;
		}

		if (!$userId) {
			$jsonResponse = new stdClass();
			$jsonResponse->success = false;
			$jsonResponse->errorMessage = KText::_('There is no customer account with that email address.');
			echo json_encode($jsonResponse);
			return;
		}
		
		KSession::set('passwordChangeUserId', $userId);
		KSession::set('passwordChangeVerificationCode', $verificationCode);
		
		$shopData = ConfigboxStoreHelper::getStoreRecord();
		
		$emailSubject = KText::sprintf('PASSWORD_CHANGE_VERIFICATION_CODE_EMAIL_SUBJECT', $shopData->shopname);
		$emailBody = KText::sprintf('PASSWORD_CHANGE_VERIFICATION_CODE_EMAIL_TEXT', $verificationCode);
		
		$emailView = KenedoView::getView('ConfigboxViewEmailtemplate');
		$emailView->prepareTemplateVars();
		$emailView->emailContent = $emailBody;
		$emailBody = $emailView->getViewOutput('default');

		// Use shop data email sales (and fall back to platform's mailer address
		$fromEmail = $shopData->shopemailsales;

		if (empty($fromEmail)) {
			$fromEmail = KenedoPlatform::p()->getMailerFromEmail();
		}

		// Use shop data company name (and fall back to platform's mailer name
		$fromName = $shopData->shopname;

		if (empty($fromName)) {
			$fromName = KenedoPlatform::p()->getMailerFromName();
		}

		$email = new stdClass();
		$email->toEmail		= $emailAddress;
		$email->fromEmail	= $fromEmail;
		$email->fromName	= $fromName;
		$email->subject		= $emailSubject;
		$email->body 		= $emailBody;
		$email->attachments	= array();
		$email->cc			= NULL;
		$email->bcc			= NULL;
		
		$dispatchResponse = KenedoPlatform::p()->sendEmail($email->fromEmail, $email->fromName, $email->toEmail, $email->subject, $email->body, true, $email->cc, $email->bcc, $email->attachments);
		
		$jsonResponse = new stdClass();
		
		if ($dispatchResponse !== true) {
			
			$jsonResponse->success = false;
			$jsonResponse->errorMessage = KText::_('We could not send you a verification code because the email dispatch failed. Please contact us to solve this issue.');
			
			// Log error message to errors
			KLog::log('Password change verification code email could not be sent. Recipient was "'.$email->toEmail.'". Sender email was "'.$email->fromEmail.'". Email body char count was "'.mb_strlen($email->body).'".', 'error');
		}
		else {
			$jsonResponse->success = true;
		}
		
		echo json_encode($jsonResponse);
		
	}
	
	function changePasswordWithCode() {
		
		// Prepare the response object
		$jsonResponse = new stdClass();
		$jsonResponse->errors = array();
		
		// Get the input
		$verificationCode = trim(KRequest::getString('code'));
		$password = trim(KRequest::getVar('password'));

		// The person the code was sent to: the new password must not be their address
		$customer = ConfigboxUserHelper::getUser((int) KSession::get('passwordChangeUserId', 0), false, false);
		$passwordProblem = ConfigboxPasswordRules::getProblem($password, $customer ? (string) $customer->billing_email : '');

		// Check if the verification code was supplied
		if ($verificationCode == '') {
			$jsonResponse->success = false;
			$jsonResponse->errors[] = array(
				'fieldName'=>'verification_code',
				'code'=>'no_code',
				'message'=>KText::_('Please enter the verification code you received by email.'),
			);
		}
		// Check if the codes match
		elseif ($verificationCode != KSession::get('passwordChangeVerificationCode')) {
			$jsonResponse->success = false;

			$jsonResponse->errors[] = array(
				'fieldName'=>'verification_code',
				'code'=>'code_mismatch',
				'message'=>KText::_('The verification code is not correct. Please check and try again. You can also request a new code.'),
			);

		}

		// Check if the new password was supplied
		if ($password == '') {
			$jsonResponse->success = false;
			$jsonResponse->errors[] = array(
				'fieldName'=>'new_password',
				'code'=>'no_password',
				'message'=>KText::_('Please enter a new password.'),
			);
		}
		// Check if the new password is ok
		elseif ($passwordProblem !== '') {
			$jsonResponse->success = false;
			$jsonResponse->errors[] = array(
					'fieldName'=>'new_password',
					'code'=>'bad_password',
					'message'=>$passwordProblem,
			);
		}

		// Stop if we got problems so far
		if (count($jsonResponse->errors)) {
			echo json_encode($jsonResponse);
			return;
		}

		// Get the user ID from the verification info
		$userId = KSession::get('passwordChangeUserId');
		
		// Change the password
		$success = ConfigboxUserHelper::changeUserPassword($userId, $password);
		
		// Do the final setup of the response
		if ($success == true) {

			// The code came by e-mail: the address is theirs
			ConfigboxGuestAccount::confirm(ConfigboxAccountSecurity::getPlatformUserId($userId));

			// Log the user in if requested
			if (KRequest::getInt('login')) {				

				$isAuthenticated = ConfigboxUserHelper::authenticateUser($userId, $password);
				$platformUserId = ConfigboxAccountSecurity::getPlatformUserId($userId);

				// A code by e-mail replaces the password, not the second step: an account with an
				// authenticator app or a passkey still has to pass it (the form shows the step).
				if ($isAuthenticated && $platformUserId && Cbx::get(SignInRequirement::class)->needsSecondStep($platformUserId)) {
					ConfigboxAccountSecurity::startPendingSignIn($userId, $platformUserId, false);
					$jsonResponse->secondStep = array('methods' => ConfigboxAccountSecurity::getSecondStepMethods($platformUserId));
				}
				elseif ($isAuthenticated && $platformUserId) {
					ConfigboxLoginHelper::completeSignIn($platformUserId, $userId, false, false);
				}
			}
			
			$jsonResponse->success = true;
			
			KSession::delete('passwordChangeUserId');
			KSession::delete('passwordChangeVerificationCode');
			
		}
		else {
			$jsonResponse->success = false;
			$jsonResponse->errors[] = array(
					'fieldName'=>'',
					'code'=>'change_password_failure',
					'message'=>ConfigboxUserHelper::$error,
			);
		}
		
		// Do the response
		echo json_encode($jsonResponse);
		return;
		
	}

	function getUrlSegments(&$queryParameters) {

		// Get the right language (either from query string or from current platform language)
		$langTag = (!empty($queryParameters['lang'])) ? $queryParameters['lang'] : KenedoPlatform::p()->getLanguageTag();

		// A layout of this view can have a menu item of its own, and if it has, that item is the URL
		// to use. This matters most for the login layout: the account page is routinely restricted
		// to logged-in users, so routing every layout through it left a guest looking at the
		// platform's own login screen instead of the shop's - the one page a visitor who is not
		// logged in has to be able to open. A menu item pointing straight at the layout is public,
		// and now it is what we route to.
		if (!empty($queryParameters['layout'])) {

			$layout = $queryParameters['layout'];
			$id = KenedoRouterHelper::getItemIdByLink('index.php?option=com_configbox&view=user&layout='.$layout, $langTag);

			if ($id) {
				$queryParameters['Itemid'] = $id;
				unset($queryParameters['layout'], $queryParameters['view']);
				return array();
			}

		}

		// Menu item check, if there is none, we add view name
		$id = KenedoRouterHelper::getItemIdByLink('index.php?option=com_configbox&view=user', $langTag);

		if ($id) {
			$queryParameters['Itemid'] = $id;
			unset($queryParameters['view']);

			// The edit profile screen has a word of its own behind the account page. Without an account page in the
			// menu the layout stays a parameter: the word alone would be read as a product.
			if (($queryParameters['layout'] ?? '') === 'editprofile') {
				unset($queryParameters['layout']);
				return array('edit');
			}

			return array();
		}
		else {
			unset($queryParameters['view']);
			return array('user');
		}

	}

}
