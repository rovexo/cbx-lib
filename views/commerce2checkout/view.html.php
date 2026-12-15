<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxViewCommerce2Checkout — the streamlined, single-page buyer checkout.
 *
 * Two-column layout: the left column steps through shipping → billing → payment → review inside ONE form
 * (a single submit carries all state to commerce2checkout::placeOrder, which re-validates everything); the
 * right column is a sticky order-summary rail. The whole thing runs on the LIVE cart (getCartDetails) and
 * the party's saved cbx_address rows; nothing is frozen until the buyer places the order.
 *
 * Re-asserts the mode + logged-in gate in prepareTemplateVars(), matching the controller guard and the rest
 * of the storefront.
 *
 * @see ConfigboxControllerCommerce2Checkout
 */
class ConfigboxViewCommerce2Checkout extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'commerce2checkout';

	/** @var int */
	public $cartId;
	/** @var object live cart details (ConfigboxModelCart::getCartDetails) */
	public $cart;
	/** @var bool whether the cart has any positions */
	public $hasItems = false;
	/** @var int the current user's party (author == customer for a self checkout) */
	public $partyId;
	/** @var object[] the party's saved addresses (cbx_address) */
	public $addresses = array();
	/** @var array[] published countries for the add-address country <select> */
	public $countryList = array();
	/** @var int the address id preselected for shipping/billing (first saved address, or 0) */
	public $defaultAddressId = 0;
	/** @var string the contact email prefill: the person's own (ConfigboxCommerce2Party::getContactEmail()), else the preselected address's */
	public $contactEmail = '';
	/** @var object[] the enabled payment providers (published + installed + configured) */
	public $paymentProviders = array();
	/** @var array[] the summary's tax per rate: list of {rate: float, amount: float}, by rate ascending */
	public $taxesByRate = array();
	/**
	 * @var object|null The summary's figures as the order will freeze them for the chosen addresses
	 * (Commerce2FreezeService::figuresForTreatment()): lines keyed like the cart's positions, net, tax, gross
	 */
	public $figures;
	/** @var object|null How the order would be taxed for the chosen addresses (ConfigboxTaxTreatment) */
	public $taxTreatment;
	/** @var array|null which address the summary's tax is for, in words (Commerce2FreezeService::previewBasis()) */
	public $taxBasis;
	/** @var int the delivery address the summary is priced for (0: none chosen) */
	public $summaryShippingAddressId = 0;
	/** @var string where the page asks for the summary again when an address changes (XHR) */
	public $urlSummary;
	/** @var bool whether item prices in the summary show net (B2B) or gross - ConfigboxPrices::showNetPrices() */
	public $showNetPrices = false;

	// Action URLs
	public $urlPlaceOrder;
	public $urlBackToCart;
	public $urlBackToExit;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_CHECKOUT_TITLE');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/commerce2-checkout.css';
		return $urls;
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/commerce2checkout::initCheckoutPage';
		return $calls;
	}

	/** Append the styling/test hook class to the wrapper (see the note in ConfigboxViewCommerce2Exit). */
	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'commerce2-checkout-view';
		return $classes;
	}

	/**
	 * The summary's figures for a cart and the addresses chosen: the VAT treatment the order would get
	 * (Commerce2FreezeService::treatmentForAddresses() - the decision the freeze takes) and each line's tax
	 * under it, so the summary shows what the order will record. Used by the page and by the XHR that
	 * renders the summary again when the buyer picks another address (layout 'summary').
	 *
	 * @param int $cartId
	 * @param int $partyId
	 * @param int $billingAddressId
	 * @param int $shippingAddressId
	 */
	public function prepareSummaryVars($cartId, $partyId, $billingAddressId, $shippingAddressId) {
		$this->cartId = (int) $cartId;
		if (empty($this->cart)) {
			$this->cart = KenedoModel::getModel('ConfigboxModelCart')->getCartDetails($this->cartId);
			$this->hasItems = (!empty($this->cart) && !empty($this->cart->positions));
		}
		$this->showNetPrices = ConfigboxPrices::showNetPrices();
		$this->summaryShippingAddressId = (int) $shippingAddressId;
		$positions = $this->hasItems ? $this->cart->positions : array();
		$this->taxTreatment = $this->hasItems ? Commerce2FreezeService::treatmentForAddresses($this->cart, $billingAddressId, $shippingAddressId, $partyId) : null;
		// In the currency the buyer sees (cbprice() prints its symbol; the figures are frozen in the base currency).
		$this->figures = Commerce2FreezeService::figuresIn(Commerce2FreezeService::figuresForTreatment($positions, $this->taxTreatment), (float) ConfigboxCurrencyHelper::getCurrency()->multiplicator);
		$this->taxesByRate = $this->figures->taxesByRate;
		$this->taxBasis = $this->taxTreatment ? Commerce2FreezeService::previewBasis((object) array(
			'shippingAddressId' => (int) ($shippingAddressId ?: $billingAddressId),
			'assumed'           => false,
			'treatment'         => $this->taxTreatment,
		)) : null;
	}

	function prepareTemplateVars() {

		// Re-assert the gate: this view is never shown when the subsystem is off or the user is not logged in.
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
		$this->showNetPrices = ConfigboxPrices::showNetPrices();

		$this->partyId = (int) ConfigboxCommerce2Party::resolveOrCreateCurrentParty();

		$addrModel = KenedoModel::getModel('ConfigboxModelAddress');
		$this->addresses = $addrModel->getAddressesForParty($this->partyId);

		$this->countryList = ConfigboxCountryHelper::getCountryList();
		if (!is_array($this->countryList)) {
			$this->countryList = array();
		}

		// The contact email is the signed-in person's own (party, else their store account) - the field used to
		// take it only from the preselected address, which usually carries none, so it stayed empty.
		$this->contactEmail = ConfigboxCommerce2Party::getContactEmail($this->partyId);

		// Preselect the default delivery address (the one the cart's tax was shown for -
		// Commerce2FreezeService::defaultAddressIds()), else the first saved one, for shipping/billing; its
		// email fills the contact email only when the person has none of their own.
		if (!empty($this->addresses)) {
			$first = $this->addresses[0];
			list(, $defaultShippingId) = Commerce2FreezeService::defaultAddressIds($this->partyId);
			foreach ($this->addresses as $address) {
				if ((int) $address->id === (int) $defaultShippingId) {
					$first = $address;
					break;
				}
			}
			$this->defaultAddressId = (int) $first->id;
			if ($this->contactEmail === '' && !empty($first->email)) {
				$this->contactEmail = $first->email;
			}
		}

		// The summary is priced for the preselected address ("Same as shipping" is ticked by default)
		$this->prepareSummaryVars($this->cartId, $this->partyId, $this->defaultAddressId, $this->defaultAddressId);

		// The enabled payment providers (published + installed + configured) drive the payment step.
		$providerModel = KenedoModel::getModel('ConfigboxModelPaymentProvider');
		$this->paymentProviders = $providerModel->getEnabledProviders();

		$base = 'index.php?option=com_configbox&controller=commerce2checkout&cart_id='.(int) $this->cartId;
		$this->urlPlaceOrder  = KLink::getRoute($base.'&task=placeOrder', false);
		$this->urlSummary     = KLink::getRoute($base.'&task=summary', false);
		$this->urlBackToCart  = KLink::getRoute('index.php?option=com_configbox&view=cart', false);
		$this->urlBackToExit  = KLink::getRoute('index.php?option=com_configbox&controller=commerce2exit&cart_id='.(int) $this->cartId, false);
	}

}
