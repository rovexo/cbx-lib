<?php

namespace Rovexo\CbxCore\Configurator\Views;

use ConfigboxBuyingOptions;
use ConfigboxCommerce2Settings;
use ConfigboxPunchoutHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Configurator\Views\FinishButtonsView as ConfigboxViewFinishbuttons;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

use function trim;

/**
 * The configurator's finish buttons - "Add to cart" and "Add to a quote" - for any template.
 *
 * Asks WHICH finish buttons a visitor gets (ConfigboxBuyingOptions::forConfigurator(): the cart, a quote,
 * both or none, and whether the quote asks a visitor to sign in first) and gives them the trigger classes
 * the configurator's scripts act on. Everything a button does lives elsewhere:
 *
 *   - .trigger-add-to-cart   configbox/configurator::onAddToCart
 *   - .trigger-add-to-quote  configbox/commerce2quotedialog (sign-in, the quote dialog), registered by
 *                            the configurator page whenever quotes are offered
 *
 * Both run configurator.prepareToFinish() first: pending entries are sent, a missing answer or a rejected
 * entry is reported and the question brought into view - through the reveal contract, so a template that
 * collapses its questions (an accordion, a wizard) opens the right one.
 *
 * So a custom configurator template, or a view rendered inside one, places the buttons and styles them,
 * and implements none of it:
 *
 *     echo KenedoView::getView('ConfigboxViewFinishbuttons')
 *         ->setButtonClasses('my-btn', 'my-btn-primary', 'my-btn-secondary')
 *         ->getHtml();
 *
 * The buttons only work inside a configurator page (the scripts above are its own).
 */
#[LegacyName('ConfigboxViewFinishbuttons')]
class FinishButtonsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'finishbuttons';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var bool "Add to a quote" is offered
	 */
	public $showQuote = false;

	/**
	 * @var bool "Add to cart" is offered - where the cart leads somewhere for this customer
	 */
	public $showCart = true;

	/**
	 * @var bool A visitor who is not signed in: "Add to a quote" signs them in first
	 */
	public $quoteNeedsLogin = false;

	/**
	 * @var string Classes of both buttons
	 */
	public $buttonClasses = 'btn';

	/**
	 * @var string Classes of the main button: the cart's, or the quote's where there is no cart
	 */
	public $primaryClasses = 'btn-primary';

	/**
	 * @var string Classes of the other button
	 */
	public $secondaryClasses = 'btn-outline-secondary';

	/**
	 * @var bool A cart and a document icon before the labels
	 */
	public $showIcons = false;

	/**
	 * @var string '' for every button this visitor gets; 'cart' or 'quote' for that one alone, where
	 *             it is offered (a template that places the two in different spots)
	 */
	public $only = '';

	/**
	 * @var string All classes of the cart button, trigger classes included
	 */
	public $cartClasses = '';

	/**
	 * @var string All classes of the quote button, trigger classes included
	 */
	public $quoteClasses = '';

	/**
	 * @var string The quote button's classes as the only button, and beside the cart button: a sign-in on the page
	 *             may take the cart button away or bring it (configbox/commerce2quotedialog). Printed for somebody
	 *             not signed in as data-alone-class and data-beside-class.
	 */
	public $quoteAloneClasses = '';

	/** @var string See $quoteAloneClasses */
	public $quoteBesideClasses = '';

	/**
	 * @var bool Somebody not signed in: a button they do not have now and may have after the sign-in. The template
	 *           keeps it in a <template>, from where configbox/commerce2quotedialog takes it.
	 */
	public $offerQuoteAfterSignIn = false;

	/** @var bool See $offerQuoteAfterSignIn */
	public $offerCartAfterSignIn = false;

	/**
	 * @var bool A sign-in link beside $blockedMessage: their own account may allow more
	 */
	public $showSignIn = false;

	/**
	 * @var string What stands here where this customer gets neither button ('' for nothing)
	 */
	public $blockedMessage = '';

	/**
	 * @var int The product configured (its own price switches count), 0 for none in particular
	 */
	public $productId = 0;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	/**
	 * @param string $buttonClasses    Classes of both buttons
	 * @param string $primaryClasses   Classes of the main button
	 * @param string $secondaryClasses Classes of the other one
	 * @return static
	 */
	function setButtonClasses($buttonClasses, $primaryClasses, $secondaryClasses) {
		$this->buttonClasses = $buttonClasses;
		$this->primaryClasses = $primaryClasses;
		$this->secondaryClasses = $secondaryClasses;
		return $this;
	}

	/**
	 * @param string $button 'cart' or 'quote' to render that button alone, '' for all of them
	 * @return static
	 */
	function setOnly($button) {
		$this->only = $button;
		return $this;
	}

	/**
	 * @param bool $showIcons
	 * @return static
	 */
	function setShowIcons($showIcons) {
		$this->showIcons = (bool) $showIcons;
		return $this;
	}

	/**
	 * @param int $productId
	 * @return static
	 */
	function setProductId($productId) {
		$this->productId = (int) $productId;
		return $this;
	}

	function prepareTemplateVars() {

		$options = ConfigboxBuyingOptions::forConfigurator($this->productId);

		$this->showQuote = !empty($options['quote']) && $this->only !== 'cart';
		$this->showCart = !empty($options['cart']) && $this->only !== 'quote';
		$this->quoteNeedsLogin = !empty($options['quoteNeedsLogin']);
		// Their own group may allow what the default one does not: the missing buttons are ready for the sign-in
		$isGuest = (ConfigboxCommerce2Settings::isEnabled() && KenedoPlatform::p()->isLoggedIn() == false && ConfigboxPunchoutHelper::getActiveSession() === null);
		$this->offerQuoteAfterSignIn = ($isGuest && $this->only !== 'cart' && $this->showQuote == false);
		$this->offerCartAfterSignIn = ($isGuest && $this->only !== 'quote' && $this->showCart == false);
		$this->showSignIn = $isGuest;

		// Once, where a template places the two buttons apart
		$this->blockedMessage = ($this->only !== 'quote') ? (string) $options['message'] : '';

		// The quote button is the secondary one wherever the cart is offered, also when placed alone
		$this->cartClasses = trim($this->buttonClasses.' '.$this->primaryClasses.' cb-page-nav-finish add-to-cart-button trigger-add-to-cart trigger-ga-track-add-to-cart');
		$quoteTriggers = ' cb-page-nav-quote add-to-quote-button trigger-add-to-quote';
		$this->quoteAloneClasses = trim($this->buttonClasses.' '.$this->primaryClasses.$quoteTriggers);
		$this->quoteBesideClasses = trim($this->buttonClasses.' '.$this->secondaryClasses.$quoteTriggers);
		$this->quoteClasses = !empty($options['cart']) ? $this->quoteBesideClasses : $this->quoteAloneClasses;

	}

}
