<?php

namespace Rovexo\CbxCore\Customer\Views;

use ConfigboxCommerce2Partner;
use ConfigboxInvitationHelper;
use ConfigboxPasswordRules;
use ConfigboxPasswordSetup;
use KenedoPlatform;
use Rovexo\CbxCore\Customer\Views\PasswordSetupView as ConfigboxViewPasswordsetup;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * ConfigboxViewPasswordsetup - the page the registration mail's link opens (ConfigboxPasswordSetup).
 *
 * `state`:
 *   form  the account's e-mail address (to read) and the password, twice, with the rules ticking off
 *         as they type (the invitation page's script and styles - configbox/invitation).
 *   dead  the link does not work (used, expired, or never sent): sign in, or reset the password.
 *   busy  too many tries from this address: wait a little.
 *
 * Template parts are the view's own (tmpl/default.php); a store overrides them in its customization folder.
 */
#[LegacyName('ConfigboxViewPasswordsetup')]
class PasswordSetupView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'passwordsetup';

	public $component = 'com_configbox';
	public $controllerName = 'passwordsetup';

	/** @var string form | dead | busy */
	public $state = 'dead';

	/** @var bool A link without an end date that is not needed any more (ConfigboxPasswordSetup::wasLasting()) */
	public $wasLasting = false;

	/** @var object|null ConfigboxPasswordSetup::getOpen() */
	public $setup;

	/** @var string The link's token - posted back to the address the form was opened at */
	public $token = '';

	/** @var string[] What is wrong with the password that was sent: rule key => text */
	public $errors = array();

	/** @var string What went wrong that is not about the password */
	public $failure = '';

	/** @var array[] ConfigboxPasswordRules::getRules() */
	public $rules = array();

	public $storeName = '';
	public $urlForm = '';
	public $urlLogin = '';
	public $urlReset = '';

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('PASSWORD_SETUP_TITLE', 'Choose your password');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/commerce2-partner.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/invitation.css';
		return $urls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/invitation::initEach';
		$calls[] = 'configbox/formissues::initEach';
		return $calls;
	}

	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'commerce2-partner-view';
		$classes[] = 'cb-invitation-view';
		$classes[] = 'cb-password-setup-view';
		$classes[] = 'cb-password-setup-state-'.$this->state;
		return $classes;
	}

	function prepareTemplateVars() {

		$this->storeName = ConfigboxInvitationHelper::getStoreName();

		if ($this->state === 'form') {
			$this->rules = ConfigboxPasswordRules::getRules();
			// The token is a field of the form too; one of the person's own session stays out of the address
			$this->urlForm = KLink::getRoute(ConfigboxPasswordSetup::getPageLink(empty($this->setup->is_own_session) ? $this->token : ''), false);
		}

		$this->urlLogin = ConfigboxCommerce2Partner::getLoginUrl(ConfigboxPasswordSetup::getLandingLink());
		$this->urlReset = (string) KenedoPlatform::p()->getPasswordResetLink();

		KenedoPlatform::p()->setDocumentTitle($this->getPageTitle());

		$this->addViewCssClasses();
	}

}
