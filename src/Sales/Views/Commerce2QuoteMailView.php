<?php

namespace Rovexo\CbxCore\Sales\Views;

use ConfigboxMailHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Views\Commerce2QuoteMailView as ConfigboxViewCommerce2Quotemail;

/**
 * ConfigboxViewCommerce2Quotemail - the body of the e-mails about a quote request (ConfigboxQuotePricing). The frame
 * (logo, the store's address) is the e-mail template's (ConfigboxMailHelper::frame()).
 *
 * Templates:
 *   requested  to the people who price quotes: a quote waits for prices
 *   released   to the person who asked: the prices are set
 *   declined   to the person who asked: the store declined the request, or sent it back for changes ($this->kind)
 * Parts (each overridable alone in the customization folder, $this->renderView()): facts, lines.
 *
 * Built for mail clients: tables and inline styles. ConfigboxQuotePricing sets everything the templates need, in the
 * recipient's language; the event onConfigboxCommerceBeforeQuoteMail has the finished mail.
 */
#[LegacyName('ConfigboxViewCommerce2Quotemail')]
class Commerce2QuoteMailView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2quotemail';

	public $component = 'com_configbox';
	public $controllerName = '';

	/** @var string requested | released | declined | returned */
	public $kind = '';

	/** @var object The #__cbx_quote row */
	public $quote;

	/** @var string */
	public $subject = '';

	/** @var string What happened, one sentence (not in "requested") */
	public $intro = '';

	/** @var string[] Label => text, the empty ones left out */
	public $facts = array();

	/** @var array[] In "requested": title, code, quantity (ConfigboxQuotePricing::getDetail()) */
	public $lines = array();

	/** @var string In "declined": the store's message, plain text */
	public $storeMessage = '';

	/** @var string In "declined": what the person can do next */
	public $nextText = '';

	/** @var string In "requested": the small print below the button */
	public $footer = '';

	/** @var string */
	public $buttonUrl = '';
	public $buttonLabel = '';

	/** @var string The colours of the mails, as ConfigboxMailHelper uses them */
	public $accent = ConfigboxMailHelper::ACCENT;
	public $muted = '#454C57';
	public $rule = '#D5D8CF';

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars() {
	}

}
