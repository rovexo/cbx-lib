<?php

namespace Rovexo\CbxCore\Customer\Views;

use ConfigboxAccountSecurity;
use ConfigboxFormIssuesHelper;
use ConfigboxGuestAccount;
use ConfigboxLoginHelper;
use Rovexo\CbxCore\Customer\Views\Commerce2GuestDetailsView as ConfigboxViewCommerce2Guestdetails;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * ConfigboxViewCommerce2Guestdetails - "Your details" of a visitor who orders or asks for a quote without signing in:
 * the e-mail address, the name and the telephone number their customer account is made with (ConfigboxGuestAccount).
 *
 * Not routed on its own: the checkout (views/commerce2checkout) and the quote request (views/commerce2exit) render it
 * into their forms, and so does the configurator's dialog "Add to a quote": all show the same block and a store overrides
 * it once. configbox/guestdetails checks the address before the form is sent and switches the block to the sign-in.
 *
 * The sign-in stands in the same card (part 'signin', with 'signin_password', 'signin_second', 'signin_recover'), hidden
 * until it is used. Its fields belong to forms of their own - a form cannot stand in the page's form - which the page
 * prints after its own form: getSignInFormsHtml() (part 'signinforms'). The fields name their form with the HTML
 * attribute form="...", so a password manager sees e-mail and password as one sign-in form from the page load.
 */
#[LegacyName('ConfigboxViewCommerce2Guestdetails')]
class Commerce2GuestDetailsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2guestdetails';

	public $component = 'com_configbox';
	public $controllerName = 'commerce2checkout';

	/** @var string ConfigboxGuestAccount::PURPOSE_ORDER or PURPOSE_QUOTE; set by the page */
	public $purpose = ConfigboxGuestAccount::PURPOSE_ORDER;
	/** @var bool Whether the block is a card of its own (the checkout) or stands in the page's card (the quote request); set by the page */
	public $isCard = true;
	/** @var string Where the sign-in leads back to, unrouted; set by the page */
	public $returnLink = '';
	/** @var string The same as an address, for a page whose link nobody knows here (the dialog's) */
	public $returnUrl = '';
	/** @var string[] What the visitor typed before the page sent them back, field => value (ConfigboxGuestAccount::takeEntries()); set by the page */
	public $entries = array();

	/**
	 * @var string|null The auto-fill group of the details' fields (the autocomplete attribute's "shipping" or "billing",
	 *      or a "section-..." name): fields of one group are filled together. null: "shipping" where the page asks for an
	 *      address too (an order), '' elsewhere; set by the page for another one
	 */
	public $autofillSection = null;
	/** @var bool Whether the labels stand inside the fields (.cb-float-fields around the block; the dialog "Add to a quote"); set by the page */
	public $floatingLabels = false;
	/** @var string ' placeholder=" "' for the fields while the labels stand inside them, else '' */
	public $placeholderAttribute = '';

	/** @var string This page again, for after the sign-in in place */
	public $urlReturn = '';
	/** @var string The sign-in page, which leads back here (without the script) */
	public $urlSignIn = '';
	/** @var bool Whether the block asks for the company: the quote request does, an order has it in its address */
	public $asksCompany = false;
	/** @var string Where configbox/guestdetails checks the details (commerce2checkout::checkGuestDetails()) */
	public $urlCheck = '';
	/** @var string What goes to the address */
	public $emailHint = '';

	/** @var string Where the sign-in is posted (user/loginUser) */
	public $urlLoginTask = '';
	/** @var string The data-msg-* attributes of the sign-in form (ConfigboxFormIssuesHelper) */
	public $loginFormAttributes = '';
	/** @var bool Whether "Sign in with a passkey" is offered (the platform has passkeys) */
	public $offerPasskeySignIn = false;
	/**
	 * @var string[] The ids of the sign-in's forms (part 'signinforms'), by what they do: signin, second (the second
	 * step), help (no passkey or app any more), recover_request and recover_change (a forgotten password). The fields in the card name them in form="...".
	 */
	public $signInFormIds = array(
		'signin' => 'cb_guest_signin_form',
		'second' => 'cb_guest_second_form',
		'help' => 'cb_guest_help_form',
		'recover_request' => 'cb_guest_recover_request_form',
		'recover_change' => 'cb_guest_recover_change_form',
	);

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars() {

		$this->urlReturn = ($this->returnLink !== '') ? KLink::getRoute($this->returnLink, false) : $this->returnUrl;
		$this->urlSignIn = ConfigboxLoginHelper::getLoginUrl($this->urlReturn);
		$this->urlCheck = KLink::getRoute('index.php?option=com_configbox&controller=commerce2checkout&task=checkGuestDetails', false);

		$this->asksCompany = ($this->purpose === ConfigboxGuestAccount::PURPOSE_QUOTE);

		if ($this->autofillSection === null) {
			$this->autofillSection = ($this->purpose === ConfigboxGuestAccount::PURPOSE_ORDER) ? 'shipping' : '';
		}
		// A label inside its field needs a placeholder to know the field is empty (:placeholder-shown)
		$this->placeholderAttribute = $this->floatingLabels ? ' placeholder=" "' : '';
		$this->emailHint = ($this->purpose === ConfigboxGuestAccount::PURPOSE_QUOTE)
			? KText::_('COMMERCE2_GUEST_EMAIL_HINT_QUOTE', 'We send your quote and the access to your customer account here.')
			: KText::_('COMMERCE2_GUEST_EMAIL_HINT_ORDER', 'We send your order confirmation and the access to your customer account here.');

		// The sign-in in the card (the same task and checks as the sign-in page's, views/user prepareLoginForm())
		$this->urlLoginTask = KLink::getRoute('index.php?option=com_configbox&controller=user&task=loginUser&output_mode=view_only', false);
		$this->offerPasskeySignIn = ConfigboxAccountSecurity::supportsPasskeys();
		$this->loginFormAttributes = ConfigboxFormIssuesHelper::getFormAttributes(array(
			'required' => KText::_('LOGIN_FIELD_REQUIRED', 'Fill in this field.'),
			'email' => KText::_('LOGIN_EMAIL_INVALID', 'That e-mail address does not look right.'),
		));
	}

	/**
	 * The sign-in's own forms, empty but for their hidden fields: the page prints them after its own form (a form in a
	 * form is dropped by the browser). Call after prepareTemplateVars().
	 *
	 * @return string HTML (part 'signinforms')
	 */
	function getSignInFormsHtml() {
		return $this->getViewOutput('signinforms');
	}

	/**
	 * What a field's autocomplete attribute says: its token in the block's auto-fill group.
	 *
	 * @param string $token given-name, family-name, email, organization, tel ...
	 * @return string e.g. "shipping given-name"
	 */
	function getAutocomplete($token) {
		return trim((string) $this->autofillSection.' '.$token);
	}

	/**
	 * @param string $field
	 * @return string What the visitor typed into a field before, '' for nothing
	 */
	function getEntry($field) {
		return isset($this->entries[$field]) ? (string) $this->entries[$field] : '';
	}

}
