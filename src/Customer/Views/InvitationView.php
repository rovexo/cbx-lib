<?php

namespace Rovexo\CbxCore\Customer\Views;

use ConfigboxCommerce2Mandate;
use ConfigboxCommerce2Partner;
use ConfigboxInvitationHelper;
use ConfigboxPasswordRules;
use ConfigboxStoreHelper;
use ConfigboxUserHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Customer\Views\InvitationView as ConfigboxViewInvitation;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function sprintf;

/**
 * ConfigboxViewInvitation — the page an invitation's link opens.
 *
 * `state`:
 *   welcome  the store, the company, the person's e-mail address (to read), and the form: a password,
 *            twice, with the rules ticking off as they type. Where the host sets passwords itself
 *            ($hostSetsPassword) there are no password fields - one button, and what happens next.
 *   done     accepted, but not signed in: the host's mail with the set-password link is on its way,
 *            or the person had an account already and signs in with their own password.
 *   dead     the link does not work (used, expired, withdrawn, or never sent): ask for a new one.
 *   busy     too many tries from this address: wait a little.
 *
 * Shares the partner area's stylesheet (the same cards and form fields).
 */
#[LegacyName('ConfigboxViewInvitation')]
class InvitationView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'invitation';

	public $component = 'com_configbox';
	public $controllerName = 'invitation';

	/** @var string welcome | done | dead | busy */
	public $state = 'dead';

	/** @var object|null The invitation (ConfigboxInvitationHelper::getInvitation) */
	public $invitation;

	/** @var string The link's token - posted back with the form, by the form's own address */
	public $token = '';

	/** @var string host_mail | reset_needed | existing_account (state done) */
	public $outcome = '';

	/** @var string[] What is wrong with the password that was sent: rule key => text */
	public $errors = array();

	/** @var string What went wrong that is not about the password */
	public $failure = '';

	/** @var array[] ConfigboxPasswordRules::getRules() */
	public $rules = array();

	/** @var bool Whether the host sets the password (its own mail) instead of this page */
	public $hostSetsPassword = false;

	public $storeName = '';
	public $purpose = '';
	public $urlForm = '';
	public $urlLogin = '';
	public $urlReset = '';
	public $urlHome = '';
	public $storeEmail = '';

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	/** @var bool A supervisor's invitation to somebody with an account: signed in as that account now */
	public $signedInAsInvitee = false;

	/** @var string The sign-in page, coming back to this invitation */
	public $urlSignInHere = '';

	function getPageTitle() {
		return ($this->state === 'welcome' || $this->state === 'done' || $this->state === 'join')
			? sprintf(KText::_('INVITATION_PAGE_TITLE', 'Welcome to %s'), $this->storeName)
			: KText::_('INVITATION_DEAD_TITLE', 'This invitation link does not work any more');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/commerce2-partner.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/kenedo/external/tom-select-2.6.2/css/tom-select.bootstrap5.css';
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
		$classes[] = 'cb-invitation-state-'.$this->state;
		return $classes;
	}

	function prepareTemplateVars() {

		$this->storeName = ConfigboxInvitationHelper::getStoreName();
		$this->urlHome = KenedoPlatform::p()->getUrlBase();

		$store = ConfigboxStoreHelper::getStoreRecord();
		$this->storeEmail = ($store && !empty($store->shopemailsales)) ? (string) $store->shopemailsales : '';

		if ($this->invitation) {

			// What the page says the invitation is for - the mail's sentence, without who sent it.
			if ((string) $this->invitation->kind === ConfigboxInvitationHelper::KIND_SALES_PARTNER) {
				$this->purpose = sprintf(KText::_('INVITATION_PAGE_PURPOSE_PARTNER', 'You are invited to the partner area, where you sign in for %s.'), (string) $this->invitation->company_name);
			}
			elseif (!empty($this->invitation->company_id)) {
				$roles = ConfigboxCommerce2Mandate::getRoles();
				$role = isset($roles[(string) $this->invitation->role]) ? $roles[(string) $this->invitation->role] : '';
				$this->purpose = sprintf(KText::_('INVITATION_PAGE_PURPOSE_COMPANY', 'You are invited to the customer account of %1$s. Your role there: %2$s.'), (string) $this->invitation->company_name, $role);
			}
			else {
				$this->purpose = KText::_('INVITATION_PAGE_PURPOSE_SINGLE', 'You are invited to a customer account.');
			}
		}

		if ($this->state === 'welcome') {
			$this->hostSetsPassword = ConfigboxInvitationHelper::hostSetsPassword();
			$this->rules = ConfigboxPasswordRules::getRules();
			// The form goes back to the address it was opened at - token in the path.
			$this->urlForm = KLink::getRoute(ConfigboxInvitationHelper::getPageLink($this->token), false);
		}

		// Joining with the account one has: signed in as it, or asked to sign in and come back here.
		if ($this->state === 'join') {
			$this->urlForm = KLink::getRoute(ConfigboxInvitationHelper::getPageLink($this->token), false);
			$this->urlSignInHere = ConfigboxCommerce2Partner::getLoginUrl(ConfigboxInvitationHelper::getPageLink($this->token));
			$cbUserId = (int) ConfigboxUserHelper::getUserId();
			$this->signedInAsInvitee = KenedoPlatform::p()->isLoggedIn() && $cbUserId && ConfigboxInvitationHelper::findAccountWithoutLinking((string) $this->invitation->email) === $cbUserId;
		}

		if ($this->state === 'done') {
			$this->urlLogin = ConfigboxCommerce2Partner::getLoginUrl(ConfigboxInvitationHelper::getLandingLink($this->invitation));
			$this->urlReset = (string) KenedoPlatform::p()->getPasswordResetLink();
		}

		KenedoPlatform::p()->setDocumentTitle($this->getPageTitle());

		$this->addViewCssClasses();
	}

}
