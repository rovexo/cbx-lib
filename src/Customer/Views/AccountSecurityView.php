<?php

namespace Rovexo\CbxCore\Customer\Views;

use ConfigboxAccountSecurity;
use ConfigboxFormTokenHelper;
use ConfigboxLoginHelper;
use ConfigboxPrivacy;
use ConfigboxUserHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AccountSecurity\SignInRequirement;
use Rovexo\CbxCore\Customer\Views\AccountSecurityView as ConfigboxViewAccountsecurity;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * ConfigboxViewAccountsecurity - the storefront's "Account security" section: the password, the
 * authenticator app, backup codes, passkeys, and the "Protect your account" prompt after sign-in.
 *
 * Two homes, one content template (tmpl/content.php), as the AI agents section:
 *   - the page of its own (tmpl/default.php) for customers without an area,
 *   - the tab "Account security" of the partner area and the customer area, which render `content`
 *     inside their own frame ($embedded).
 *
 * Driven by assets/javascript/accountSecurity.js; the tasks are ConfigboxControllerAccountsecurity's.
 *
 * @see ConfigboxAccountSecurity
 */
#[LegacyName('ConfigboxViewAccountsecurity')]
class AccountSecurityView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'accountsecurity';

	/** The browser's title is the page's (KenedoView::display()). */
	public $setsDocumentTitle = true;

	/** Inside an area's tab the area's title stays. */
	function getDocumentTitleText() {
		return $this->embedded ? '' : (string) $this->getPageTitle();
	}

	public $component = 'com_configbox';
	public $controllerName = 'accountsecurity';

	/** @var string "You downloaded your data on … You can download it again from …" while the customer has to wait
	 *              (ConfigboxPrivacy::getCustomerDownloadWait()), '' when they may download - part 'yourdata' */
	public $dataDownloadWaitText = '';

	/** @var bool Shown inside an area: no page title of its own */
	public $embedded = false;

	/** @var bool Whether the platform has an authenticator app and backup codes */
	public $supportsSecondFactor = false;

	/** @var bool Whether the platform has passkeys */
	public $supportsPasskeys = false;

	/** @var array[] The customer's factors (ConfigboxAccountSecurity::getFactors()) */
	public $factors = array();

	/** @var array[] Only the authenticator apps */
	public $apps = array();

	/** @var array[] Only the passkeys */
	public $passkeys = array();

	/** @var array[] Factors only the platform's own pages manage (an e-mail code, a security key) */
	public $otherFactors = array();

	/** @var array|null The backup codes entry */
	public $backupCodes = null;

	/** @var string '' | recommended | required - the "Protect your account" introduction (ConfigboxAccountSecurity::getPromptMode()) */
	public $promptMode = '';

	/** @var bool Whether the prompt was asked for (after sign-in) */
	public $showPrompt = false;

	/** @var string Where "Not now" and "Continue" go, base64url (as the request carried it) */
	public $returnEncoded = '';

	/** @var string Where "Continue" goes once set up */
	public $urlContinue = '';

	/** @var bool Whether they just signed in with a backup code: the part 'backupused' asks about the old device */
	public $usedBackupCode = false;

	/** @var bool Whether the store asked this customer to set up again after a reset */
	public $setupRequested = false;

	/** @var string The policy for this account (optional | recommended | required) */
	public $policy = '';

	/** @var bool Whether the password alone does not sign in: with a passkey only, that depends on the store's setting */
	public $asksSecondStep = false;

	/** @var string Where the password form goes: the script's task, which answers a plain post with a page */
	public $urlChangePassword = '';

	/** @var string The page of its own's "Back to my account" */
	public $urlAccount = '';

	/** @var bool Whether the platform has the authenticator app or passkeys (ConfigboxAccountSecurity::isAvailable()).
	 *            Without, the page holds the password and "Your data" only. */
	public $securityAvailable = true;

	/** @var string The form token (ConfigboxFormTokenHelper) */
	public $formToken = '';

	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		if (ConfigboxAccountSecurity::isAvailable() == false) {
			return KText::_('ACCOUNT_PLAIN_TITLE', 'Your account');
		}
		return KText::_('ACCOUNT_SECURITY_TITLE', 'Account security');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/commerce2-partner.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/accountsecurity.css';
		return $urls;
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/accountSecurity::initSection';
		// Its "Your data" part: Download my data (ConfigboxControllerPrivacy).
		$calls[] = 'configbox/dataDownload::initEach';
		return $calls;
	}

	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'commerce2-partner-view';
		$classes[] = 'account-security-view';
		return $classes;
	}

	function prepareTemplateVars() {

		$cbUserId = (int) ConfigboxUserHelper::getUserId();

		$wait = ConfigboxPrivacy::getCustomerDownloadWait($cbUserId);
		$this->dataDownloadWaitText = $wait ? ConfigboxPrivacy::describeCustomerDownloadWait($wait) : '';

		$this->securityAvailable = ConfigboxAccountSecurity::isAvailable();
		$this->supportsSecondFactor = ConfigboxAccountSecurity::supportsSecondFactor();
		$this->supportsPasskeys = ConfigboxAccountSecurity::supportsPasskeys();
		$this->factors = ConfigboxAccountSecurity::getFactors($cbUserId);

		foreach ($this->factors as $factor) {
			switch ($factor['kind']) {
				case 'authenticator': $this->apps[] = $factor; break;
				case 'passkey':       $this->passkeys[] = $factor; break;
				case 'backup_codes':  $this->backupCodes = $factor; break;
				default:              $this->otherFactors[] = $factor;
			}
		}

		$this->asksSecondStep = Cbx::get(SignInRequirement::class)->needsSecondStep(ConfigboxAccountSecurity::getPlatformUserId($cbUserId));
		$this->policy = ConfigboxAccountSecurity::getPolicyFor($cbUserId);
		$this->promptMode = ConfigboxAccountSecurity::getPromptMode($cbUserId);
		// Required: the introduction stays, whether the address asked for it or not.
		$this->showPrompt = $this->securityAvailable && ($this->promptMode === ConfigboxAccountSecurity::POLICY_REQUIRED) || (KRequest::getInt('prompt') === 1 && $this->promptMode !== '');

		$state = ConfigboxAccountSecurity::getState($cbUserId);
		$this->setupRequested = ($state && !empty($state->setup_requested_at) && !ConfigboxAccountSecurity::isProtected($cbUserId));

		$this->returnEncoded = KRequest::getString('return', '');
		$return = ConfigboxLoginHelper::toSafeReturnUrl(KLink::base64UrlDecode($this->returnEncoded));
		if ($return === '') {
			$areas = ConfigboxLoginHelper::getAreaLinks();
			$return = $areas ? $areas[0]['url'] : KLink::getRoute('index.php?option=com_configbox&view=user', false);
		}
		$this->urlContinue = $return;
		$this->usedBackupCode = (KRequest::getInt('backup') === 1 && $this->backupCodes !== null);

		$this->urlAccount = KLink::getRoute('index.php?option=com_configbox&view=user', false);
		$this->urlChangePassword = KLink::getRoute('index.php?option=com_configbox&controller=accountsecurity&task=changePassword&output_mode=view_only', false);
		$this->formToken = ConfigboxFormTokenHelper::getToken();

		$this->addViewCssClasses();
	}

}
