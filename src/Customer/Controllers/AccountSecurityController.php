<?php

namespace Rovexo\CbxCore\Customer\Controllers;

use ConfigboxAccountSecurity;
use ConfigboxApiResponse;
use ConfigboxCommerce2CustomerArea;
use ConfigboxCommerce2Partner;
use ConfigboxFormTokenHelper;
use ConfigboxLoginHelper;
use ConfigboxPasswordRules;
use ConfigboxRateLimitHelper;
use ConfigboxStoreHelper;
use ConfigboxUserHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\OpenResets;
use Rovexo\CbxCore\Customer\Controllers\AccountSecurityController as ConfigboxControllerAccountsecurity;
use Rovexo\CbxCore\Customer\Views\AccountSecurityView as ConfigboxViewAccountsecurity;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Throwable;

use function array_values;
use function chunk_split;
use function preg_replace;
use function strlen;
use function strtoupper;
use function trim;

/**
 * ConfigboxControllerAccountsecurity - the customer's "Account security" section: password,
 * authenticator app, backup codes, passkeys, and the "Protect your account" prompt after sign-in.
 *
 * The section is the tab "Account security" of the partner area and the customer area, and a page of
 * its own (view accountsecurity) for everybody else; display() sends people to the one that is
 * theirs. The tasks answer JSON (ConfigboxApiResponse) to the section's script
 * (assets/javascript/accountSecurity.js). Every task that changes something wants a signed-in
 * customer, POST and the form token (ConfigboxFormTokenHelper) - the factors themselves are the
 * platform's (KenedoPlatform's account security methods), see ConfigboxAccountSecurity.
 *
 * @see docs/technical/com_configbox_account_security.md
 */
#[LegacyName('ConfigboxControllerAccountsecurity')]
class AccountSecurityController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'accountsecurity';

	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewAccountsecurity
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAccountsecurity');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	function display() {

		if ($this->getCustomerId() === 0) {
			$this->setRedirect(ConfigboxLoginHelper::getLoginUrl(KLink::getRoute('index.php?option=com_configbox&view=accountsecurity', false)));
			$this->redirect();
			return;
		}

		// Somebody with an area finds the section there, as a tab.
		if (ConfigboxCommerce2Partner::isCurrentUserInArea() || ConfigboxCommerce2CustomerArea::isCurrentUserInArea()) {
			$query = array();
			if (KRequest::getInt('prompt')) {
				$query['prompt'] = '1';
			}
			if (KRequest::getString('return', '') !== '') {
				$query['return'] = KRequest::getString('return', '');
			}
			$link = ConfigboxCommerce2Partner::isCurrentUserInArea() ? ConfigboxCommerce2Partner::getAreaLink('security', $query) : ConfigboxCommerce2CustomerArea::getAreaLink('security', $query);
			$this->setRedirect(KLink::getRoute($link, false));
			$this->redirect();
			return;
		}

		$this->getDefaultView()->display();
	}

	/**
	 * @return int The signed-in customer's ConfigBox user id (from the session), 0 for a visitor
	 */
	protected function getCustomerId() {

		if (KenedoPlatform::p()->isLoggedIn() == false) {
			return 0;
		}

		$user = ConfigboxUserHelper::getUser();

		return ($user && (int) $user->is_temporary === 0 && !empty($user->platform_user_id)) ? (int) ConfigboxUserHelper::getUserId() : 0;
	}

	/**
	 * @return array|null cbUserId, platformUserId - null after answering the refusal (not signed in,
	 *                    not POST, no form token, nothing to set up on this platform)
	 */
	protected function guard() {

		$cbUserId = $this->getCustomerId();
		$isPost = (isset($_SERVER['REQUEST_METHOD']) && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST');

		if ($cbUserId === 0) {
			ConfigboxLoginHelper::getLoginRequiredResponse()->send();
			return null;
		}

		if ($isPost == false || ConfigboxFormTokenHelper::requestHasValidToken() == false) {
			ConfigboxApiResponse::forbidden('FORM_TOKEN_INVALID', ConfigboxFormTokenHelper::getRefusalMessage())->send();
			return null;
		}

		if (ConfigboxAccountSecurity::isAvailable() == false) {
			ConfigboxApiResponse::notFound('NOT_AVAILABLE', KText::_('ACCOUNT_SECURITY_NOT_AVAILABLE', 'Account security settings are not available in this shop.'))->send();
			return null;
		}

		return array('cbUserId' => $cbUserId, 'platformUserId' => ConfigboxAccountSecurity::getPlatformUserId($cbUserId));
	}

	/**
	 * Begins adding an authenticator app: the secret, as a QR code (SVG, made here - no outside
	 * service sees the secret) and as text for typing in.
	 *
	 * Answers {secret, qrSvg}.
	 */
	function startAuthenticator() {

		$who = $this->guard();
		if (!$who) {
			return;
		}

		if (!ConfigboxAccountSecurity::supportsSecondFactor()) {
			ConfigboxApiResponse::notFound('NOT_AVAILABLE', KText::_('ACCOUNT_SECURITY_NOT_AVAILABLE', 'Account security settings are not available in this shop.'))->send();
			return;
		}

		$user = ConfigboxUserHelper::getUser($who['cbUserId'], false, false);
		$shopData = ConfigboxStoreHelper::getStoreRecord();
		$issuer = ($shopData && !empty($shopData->shopname)) ? (string) $shopData->shopname : (string) KenedoPlatform::p()->getMailerFromName();

		$setup = KenedoPlatform::p()->startAuthenticatorSetup($who['platformUserId'], (string) $user->billing_email, $issuer);

		ConfigboxApiResponse::ok(array(
			'secret' => trim(chunk_split((string) $setup['secret'], 4, ' ')),
			'qrSvg' => self::renderQrSvg((string) $setup['uri']),
		))->send();
	}

	/**
	 * Finishes adding the authenticator app with a code it shows. Parameters: code, title.
	 *
	 * Answers {added, backupCodes} - the backup codes only when this made the first ones (shown once);
	 * 422 with an issue on `code` when the code is not right.
	 */
	function confirmAuthenticator() {

		$who = $this->guard();
		if (!$who) {
			return;
		}

		$code = preg_replace('/\D/', '', KRequest::getString('code', ''));
		$title = trim(KRequest::getString('title', ''));

		if ($title === '') {
			$title = KText::_('ACCOUNT_SECURITY_KIND_AUTHENTICATOR', 'Authenticator app');
		}

		if (strlen($code) !== 6) {
			$message = KText::_('ACCOUNT_SECURITY_APP_CODE_SIX_DIGITS', 'Please enter the six digits your app shows.');
			ConfigboxApiResponse::validationFailed('VALIDATION_FAILED', $message)->addIssue('code', 'INVALID', $message)->send();
			return;
		}

		$limit = ConfigboxRateLimitHelper::hit('signin_second_step', 'setup:'.$who['platformUserId']);

		if (!$limit['allowed']) {
			ConfigboxApiResponse::problem(429, 'TOO_MANY_ATTEMPTS', KText::_('ACCOUNT_SECURITY_TOO_MANY_TRIES', 'Too many tries. Please wait a few minutes and start again.'))->send();
			return;
		}

		$result = KenedoPlatform::p()->confirmAuthenticatorSetup($who['platformUserId'], $code, $title);

		if (empty($result['ok'])) {
			$message = ($result['message'] === 'NO_SETUP')
				? KText::_('ACCOUNT_SECURITY_APP_START_AGAIN', 'The set-up took too long. Please start again.')
				: KText::_('ACCOUNT_SECURITY_APP_CODE_WRONG', 'That code is not right. Check that the time on your phone is correct and enter the code that is shown now.');
			ConfigboxApiResponse::validationFailed('CODE_NOT_ACCEPTED', $message)->addIssue('code', 'CODE_NOT_ACCEPTED', $message)->send();
			return;
		}

		ConfigboxAccountSecurity::recordFactorUse($who['platformUserId'], $result['factorId'], true);
		Cbx::get(OpenResets::class)->finish($who['platformUserId']);
		KLog::log('Customer '.$who['cbUserId'].' added an authenticator app.', 'custom_account_security');

		ConfigboxApiResponse::ok(array(
				'added' => true,
				'backupCodes' => array_values((array) $result['backupCodes']),
			))
			->addMeta('feedback', KText::_('ACCOUNT_SECURITY_APP_ADDED', 'Your authenticator app is set up. From now on you confirm each sign-in with a code from it.'))
			->send();
	}

	/**
	 * Makes new backup codes (the old ones stop working). Answers {codes} - shown once.
	 */
	function createBackupCodes() {

		$who = $this->guard();
		if (!$who) {
			return;
		}

		if (!ConfigboxAccountSecurity::isProtected($who['cbUserId'])) {
			ConfigboxApiResponse::conflict('NO_SECOND_STEP', KText::_('ACCOUNT_SECURITY_BACKUP_NEEDS_ONE', 'Backup codes come with an authenticator app or a passkey. Please set one up first.'))->send();
			return;
		}

		$codes = KenedoPlatform::p()->createBackupCodes($who['platformUserId']);
		KLog::log('Customer '.$who['cbUserId'].' made new backup codes.', 'custom_account_security');

		ConfigboxApiResponse::ok(array('codes' => array_values($codes)))->send();
	}

	/**
	 * Removes an authenticator app or a passkey. Parameter: factor_id. Refused when it is the last one
	 * and the store requires a second step for this account.
	 */
	function removeFactor() {

		$who = $this->guard();
		if (!$who) {
			return;
		}

		$factorId = KRequest::getString('factor_id', '');
		$factors = ConfigboxAccountSecurity::getFactors($who['cbUserId']);
		$target = null;
		$protecting = 0;

		foreach ($factors as $factor) {
			if ($factor['kind'] !== 'backup_codes') {
				$protecting++;
			}
			if ($factor['id'] === $factorId) {
				$target = $factor;
			}
		}

		if (!$target || $target['kind'] === 'backup_codes') {
			ConfigboxApiResponse::notFound('NOT_FOUND', KText::_('ACCOUNT_SECURITY_FACTOR_GONE', 'This was removed already. Please reload the page.'))->send();
			return;
		}

		if ($protecting <= 1 && ConfigboxAccountSecurity::getPolicyFor($who['cbUserId']) === ConfigboxAccountSecurity::POLICY_REQUIRED) {
			ConfigboxApiResponse::conflict('REQUIRED', KText::_('ACCOUNT_SECURITY_LAST_REQUIRED', 'Your account needs a second step. Add another authenticator app or passkey before you remove this one.'))->send();
			return;
		}

		if (KenedoPlatform::p()->removeSignInFactor($who['platformUserId'], $factorId) == false) {
			ConfigboxApiResponse::serverError('NOT_REMOVED', KText::_('ACCOUNT_SECURITY_NOT_REMOVED', 'This could not be removed. Please try again.'))->send();
			return;
		}

		KLog::log('Customer '.$who['cbUserId'].' removed a sign-in factor ('.$target['kind'].').', 'custom_account_security');

		ConfigboxApiResponse::ok(array('removed' => true))
			->addMeta('feedback', KText::_('ACCOUNT_SECURITY_REMOVED', 'Removed.'))
			->send();
	}

	/**
	 * Begins adding a passkey. Answers {options}.
	 */
	function getPasskeyOptions() {

		$who = $this->guard();
		if (!$who) {
			return;
		}

		$options = ConfigboxAccountSecurity::supportsPasskeys() ? KenedoPlatform::p()->getPasskeyRegistrationOptions($who['platformUserId']) : '';

		if ($options === '') {
			ConfigboxApiResponse::notFound('NOT_AVAILABLE', KText::_('ACCOUNT_SECURITY_PASSKEYS_NOT_AVAILABLE', 'Passkeys are not available in this shop.'))->send();
			return;
		}

		ConfigboxApiResponse::ok(array('options' => $options))->send();
	}

	/**
	 * Finishes adding a passkey. Parameters: response (the browser's answer), title.
	 */
	function addPasskey() {

		$who = $this->guard();
		if (!$who) {
			return;
		}

		// Unnamed: our own name, "Passkey added on <date>" in the customer's language - never the platform's
		// (Joomla's passkey plugin would store a language key the site cannot translate)
		$title = trim(KRequest::getString('title', ''));
		if ($title === '' || ConfigboxAccountSecurity::isUntranslatedKey($title)) {
			$title = ConfigboxAccountSecurity::getDefaultPasskeyName();
		}
		$result = KenedoPlatform::p()->savePasskey($who['platformUserId'], (string) KRequest::getVar('response', '', 'METHOD', 'raw'), $title);

		if (empty($result['ok'])) {
			ConfigboxApiResponse::validationFailed('PASSKEY_NOT_ADDED', KText::_('ACCOUNT_SECURITY_PASSKEY_NOT_ADDED', 'The passkey could not be added. Please try again.'))->send();
			return;
		}

		ConfigboxAccountSecurity::recordFactorUse($who['platformUserId'], $result['factorId'], true);
		Cbx::get(OpenResets::class)->finish($who['platformUserId']);
		KLog::log('Customer '.$who['cbUserId'].' added a passkey.', 'custom_account_security');

		ConfigboxApiResponse::ok(array(
				'added' => true,
				'backupCodes' => $this->makeFirstBackupCodes($who),
			))
			->addMeta('feedback', KText::_('ACCOUNT_SECURITY_PASSKEY_ADDED', 'Your passkey is added. You can sign in with it now, without your password.'))
			->send();
	}

	/**
	 * With the first passkey come backup codes, as with the first authenticator app: for the day the device is gone.
	 *
	 * @param array $who As guard() gives it
	 * @return string[] To show once; none when the account has codes already
	 */
	protected function makeFirstBackupCodes($who) {

		foreach (ConfigboxAccountSecurity::getFactors($who['cbUserId']) as $factor) {
			if ($factor['kind'] === 'backup_codes') {
				return array();
			}
		}

		return array_values(KenedoPlatform::p()->createBackupCodes($who['platformUserId']));
	}

	/**
	 * Renames a passkey. Parameters: factor_id, title.
	 */
	function renamePasskey() {

		$who = $this->guard();
		if (!$who) {
			return;
		}

		$title = trim(KRequest::getString('title', ''));

		// A name that is still the platform's untranslated key is replaced by ours
		if (ConfigboxAccountSecurity::isUntranslatedKey($title)) {
			$title = ConfigboxAccountSecurity::getDefaultPasskeyName();
		}

		if ($title === '') {
			$message = KText::_('ACCOUNT_SECURITY_NAME_REQUIRED', 'Please enter a name.');
			ConfigboxApiResponse::validationFailed('VALIDATION_FAILED', $message)->addIssue('title', 'REQUIRED', $message)->send();
			return;
		}

		if (KenedoPlatform::p()->renamePasskey($who['platformUserId'], KRequest::getString('factor_id', ''), $title) == false) {
			ConfigboxApiResponse::notFound('NOT_FOUND', KText::_('ACCOUNT_SECURITY_FACTOR_GONE', 'This was removed already. Please reload the page.'))->send();
			return;
		}

		ConfigboxApiResponse::ok(array('renamed' => true))->send();
	}

	/**
	 * "Not now" on the prompt. Answers {redirect} - where the customer was going. Refused while the
	 * store requires a second step.
	 */
	function dismissPrompt() {

		$who = $this->guard();
		if (!$who) {
			return;
		}

		if (ConfigboxAccountSecurity::dismissPrompt($who['cbUserId']) == false) {
			ConfigboxApiResponse::conflict('REQUIRED', KText::_('ACCOUNT_SECURITY_PROMPT_REQUIRED', 'Your account needs a second step before you can continue.'))->send();
			return;
		}

		// After a reset: they go on without a second step, where the store allows that
		Cbx::get(OpenResets::class)->finish($who['platformUserId']);

		$return = ConfigboxLoginHelper::toSafeReturnUrl(KLink::base64UrlDecode(KRequest::getString('return', '')));
		if ($return === '') {
			$areas = ConfigboxLoginHelper::getAreaLinks();
			$return = $areas ? $areas[0]['url'] : KLink::getRoute('index.php?option=com_configbox&view=user', false);
		}

		ConfigboxApiResponse::ok(array('redirect' => $return))->send();
	}

	/**
	 * Changes the password. Parameters: current_password, new_password.
	 */
	function changePassword() {

		// Sent before the page's script was ready: the answer is the section again, with the sentence.
		$page = KLink::getRoute('index.php?option=com_configbox&view=accountsecurity', false);

		$cbUserId = $this->getCustomerId();
		$isPost = (isset($_SERVER['REQUEST_METHOD']) && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST');

		if ($cbUserId === 0) {
			ConfigboxLoginHelper::getLoginRequiredResponse()->sendOrRedirect('', ConfigboxLoginHelper::getLoginUrl($page));
			return;
		}

		if ($isPost == false || ConfigboxFormTokenHelper::requestHasValidToken() == false) {
			ConfigboxApiResponse::forbidden('FORM_TOKEN_INVALID', ConfigboxFormTokenHelper::getRefusalMessage())->sendOrRedirect($page, $page);
			return;
		}

		$current = KRequest::getVar('current_password', '', 'METHOD', 'raw');
		$new = KRequest::getVar('new_password', '', 'METHOD', 'raw');

		$limit = ConfigboxRateLimitHelper::hit('signin');

		if (!$limit['allowed'] || (string) $current === '' || ConfigboxUserHelper::authenticateUser($cbUserId, (string) $current) == false) {
			$message = KText::_('ACCOUNT_SECURITY_PASSWORD_CURRENT_WRONG', 'Your current password is not right.');
			ConfigboxApiResponse::validationFailed('VALIDATION_FAILED', $message)->addIssue('current_password', 'WRONG', $message)->sendOrRedirect($page, $page);
			return;
		}

		$customer = ConfigboxUserHelper::getUser($cbUserId, false, false);
		$problem = ConfigboxPasswordRules::getProblem((string) $new, $customer ? (string) $customer->billing_email : '');

		if ((string) $new === '' || $problem !== '') {
			$message = ((string) $new === '') ? KText::_('Please enter a new password.') : $problem;
			ConfigboxApiResponse::validationFailed('VALIDATION_FAILED', $message)->addIssue('new_password', 'WEAK', $message)->sendOrRedirect($page, $page);
			return;
		}

		if (ConfigboxUserHelper::changeUserPassword($cbUserId, (string) $new) == false) {
			ConfigboxApiResponse::serverError('NOT_CHANGED', (string) ConfigboxUserHelper::$error)->sendOrRedirect($page, $page);
			return;
		}

		KLog::log('Customer '.$cbUserId.' changed their password.', 'custom_account_security');

		ConfigboxApiResponse::ok(array('changed' => true))
			->addMeta('feedback', KText::_('ACCOUNT_SECURITY_PASSWORD_CHANGED', 'Your password is changed.'))
			->sendOrRedirect($page, $page);
	}

	/**
	 * @param string $uri otpauth://
	 * @return string SVG markup, '' when it cannot be made (the secret as text still works)
	 */
	protected static function renderQrSvg($uri) {

		if ($uri === '') {
			return '';
		}

		try {
			require_once(KenedoPlatform::p()->getComponentDir('com_configbox').'/external/chillerlan/autoload.php');
			configboxChillerlanAutoload();

			$options = new \chillerlan\QRCode\QROptions(array(
				'eccLevel' => \chillerlan\QRCode\Common\EccLevel::M,
				'outputBase64' => false,
				'addQuietzone' => true,
				'svgAddXmlHeader' => false,
			));

			return (new \chillerlan\QRCode\QRCode($options))->render($uri);
		}
		catch (Throwable $e) {
			KLog::log('The QR code of an authenticator set-up could not be made: '.$e->getMessage(), 'error');
			return '';
		}
	}

}
