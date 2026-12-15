<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxViewCommerce2Exit — the Commerce 2 cart-exit-choice screen.
 *
 * Shows the live cart summary and the exit paths available to the current party: every logged-in buyer can
 * check out or self-quote; a sales agent additionally gets the customer picker + the "raise for this
 * customer" path. Billing/shipping are chosen from the relevant party's address book.
 *
 * Re-asserts the mode gate in prepareTemplateVars() — a direct hit on this view when the mode is off is
 * turned away, matching the controller guard.
 */
class ConfigboxViewCommerce2Exit extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'commerce2exit';

	/** @var int */
	public $cartId;
	/** @var object legacy cart details (ConfigboxModelCart::getCartDetails) */
	public $cart;
	/** @var int the current user's party (author) */
	public $authorPartyId;
	/** @var bool whether the current party acts as an agent */
	public $isAgent = false;
	/** @var object[] the customers this agent owns (agent only) */
	public $customers = array();
	/** @var int the customer currently bound to the cart (agent path); 0 if none */
	public $boundCustomerPartyId = 0;
	/** @var string rendered customer-picker sub-view HTML (agent only) */
	public $customerPickerHtml = '';
	/** @var object[] the buyer's own address book (for the self paths) */
	public $addresses = array();
	/** @var bool whether the cart has any positions */
	public $hasItems = false;
	/** @var bool whether this customer may order without a quote (false where prices are on request) */
	public $mayOrder = true;
	/** @var int the address the billing select starts on (the customer's default, Commerce2FreezeService::defaultAddressIds()) */
	public $defaultBillingAddressId = 0;
	/** @var int the address the delivery select starts on */
	public $defaultShippingAddressId = 0;
	/**
	 * @var string The cart's figures as a quote or order would get them, taxed for the addresses in the
	 *             selects (the checkout's summary, ConfigboxViewCommerce2Checkout layout 'summary'); '' where
	 *             prices are not shown to this customer
	 */
	public $summaryHtml = '';
	/** @var string where the page asks for the summary again when an address select changes (XHR) */
	public $urlSummary = '';

	// Action URLs
	public $urlCheckout;
	public $urlCheckoutOrder;
	public $urlSelfQuote;
	public $urlAgentQuote;
	public $urlBindCustomer;
	public $urlAddAddress;
	public $urlBackToCart;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_STORE_EXIT_TITLE');
	}

	/** Append the styling/test hook class to the wrapper (getViewAttributes already renders class="…"; a
	 * second class attribute on the template div would be invalid HTML and silently dropped). */
	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/commerce2-checkout.css';
		return $urls;
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/commerce2exit::initExitPage';
		return $calls;
	}

	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'commerce2-exit-view';
		return $classes;
	}

	function prepareTemplateVars() {

		// Re-assert the gate: this view is never shown when the subsystem is off.
		if (ConfigboxCommerce2Settings::isEnabled() == false) {
			throw new Exception('The Commerce 2 subsystem is not active.');
		}
		if (KenedoPlatform::p()->isLoggedIn() == false) {
			throw new Exception(KText::_('COMMERCE2_STORE_NOT_LOGGED_IN'));
		}

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');

		$this->cartId = KRequest::getInt('cart_id');
		if (!$this->cartId || $cartModel->cartBelongsToUser($this->cartId) == false) {
			throw new Exception(KText::_('COMMERCE2_STORE_CART_NOT_YOURS'));
		}

		$this->cart = $cartModel->getCartDetails($this->cartId);
		$this->hasItems = (!empty($this->cart) && !empty($this->cart->positions));

		$this->authorPartyId = ConfigboxCommerce2Party::resolveOrCreateCurrentParty();
		$this->isAgent = ConfigboxCommerce2Party::isAgent($this->authorPartyId);
		$this->mayOrder = ConfigboxConfiguratorApiHelper::mayOrderWithoutQuote();

		// The buyer's own address book (used by the self checkout / self-quote paths).
		$addrModel = KenedoModel::getModel('ConfigboxModelAddress');
		$this->addresses = $addrModel->getAddressesForParty($this->authorPartyId);
		list($this->defaultBillingAddressId, $this->defaultShippingAddressId) = Commerce2FreezeService::defaultAddressIds($this->authorPartyId);

		// The figures, taxed for the addresses the selects start on - the quote or order made here is taxed
		// by its address, not by the session that priced the cart. Only where this customer sees prices: not
		// on request, not with a line whose prices are hidden (projectCart() leaves its totals out then).
		$projected = $this->hasItems ? ConfigboxConfiguratorApiHelper::projectCart($this->cart) : array();
		if ($this->hasItems && $this->mayOrder && isset($projected['totals'])) {
			$summary = KenedoView::getView('ConfigboxViewCommerce2Checkout');
			$summary->cart = $this->cart;
			$summary->hasItems = true;
			$summary->prepareSummaryVars($this->cartId, $this->authorPartyId, $this->defaultBillingAddressId, $this->defaultShippingAddressId);
			$this->summaryHtml = $summary->getViewOutput('summary');
			$this->urlSummary = KLink::getRoute('index.php?option=com_configbox&controller=commerce2checkout&task=summary&cart_id='.(int) $this->cartId, false);
		}

		// Action URLs (all tasks on the commerce2exit controller, carrying the cart id). Built BEFORE the
		// agent picker below, because the picker sub-view is handed $this->urlBindCustomer — building the URLs
		// afterwards would pass it an empty action and the bind form would post to the wrong place.
		$base = 'index.php?option=com_configbox&controller=commerce2exit&cart_id='.(int) $this->cartId;
		// The buyer "Check out" path now leads into the streamlined multi-step checkout (which collects
		// addresses itself); the one-click checkoutOrder task stays for back-compat but is no longer linked.
		$this->urlCheckout      = KLink::getRoute('index.php?option=com_configbox&controller=commerce2checkout&cart_id='.(int) $this->cartId, false);
		$this->urlCheckoutOrder = KLink::getRoute($base.'&task=checkoutOrder', false);
		$this->urlSelfQuote     = KLink::getRoute($base.'&task=selfQuote', false);
		$this->urlAgentQuote    = KLink::getRoute($base.'&task=agentQuote', false);
		$this->urlBindCustomer  = KLink::getRoute($base.'&task=bindCustomer', false);
		$this->urlAddAddress    = KLink::getRoute('index.php?option=com_configbox&controller=commerce2addresses&task=display&cart_id='.(int) $this->cartId, false);
		$this->urlBackToCart    = KLink::getRoute('index.php?option=com_configbox&view=cart', false);

		// Agent extras: the customer picker + the currently-bound customer.
		if ($this->isAgent) {
			$this->customers = ConfigboxCommerce2Party::listCustomersForAgent($this->authorPartyId);
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `cbx_customer_party_id` FROM `#__configbox_carts` WHERE `id` = ".(int) $this->cartId);
			$this->boundCustomerPartyId = (int) $db->loadResult();

			// Render the customer-picker sub-view to an HTML string (the saveorder/customerform pattern).
			$picker = KenedoView::getView('ConfigboxViewCommerce2Customerpicker');
			$picker->agentPartyId = $this->authorPartyId;
			$picker->customers = $this->customers;
			$picker->boundCustomerPartyId = $this->boundCustomerPartyId;
			$picker->cartId = $this->cartId;
			$picker->urlBindCustomer = $this->urlBindCustomer;
			$picker->prepareTemplateVars();
			$this->customerPickerHtml = $picker->getViewOutput();
		}
	}

}
