<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxViewCommerce2Guestdetails - "Your details" of a visitor who orders or asks for a quote without signing in:
 * the e-mail address, the name and the telephone number their customer account is made with (ConfigboxGuestAccount).
 *
 * Not routed on its own: the checkout (views/commerce2checkout) and the quote request (views/commerce2exit) render it
 * into their forms, and so does the configurator's dialog "Add to a quote": all show the same block and a store overrides
 * it once. configbox/guestdetails checks the address before the form is sent and opens the sign-in in place.
 */
class ConfigboxViewCommerce2Guestdetails extends KenedoView {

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
		$this->emailHint = ($this->purpose === ConfigboxGuestAccount::PURPOSE_QUOTE)
			? KText::_('COMMERCE2_GUEST_EMAIL_HINT_QUOTE', 'We send your quote and the access to your customer account here.')
			: KText::_('COMMERCE2_GUEST_EMAIL_HINT_ORDER', 'We send your order confirmation and the access to your customer account here.');
	}

	/**
	 * @param string $field
	 * @return string What the visitor typed into a field before, '' for nothing
	 */
	function getEntry($field) {
		return isset($this->entries[$field]) ? (string) $this->entries[$field] : '';
	}

}
