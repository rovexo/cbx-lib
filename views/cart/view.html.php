<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewCart extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'cart';

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	/**
	 * @var string $pageCssClasses String holding all CSS classes to be used in one of the wrapping divs
	 * @see prepareTemplateVars
	 */
	public $pageCssClasses;

	/**
	 * @var string HTML attributes that should be in the view's wrapper div
	 */
	public $viewAttributes;

	/**
	 * @var string Checkout-view fragment URL when the session's order awaits a fresh payment after
	 *             a dead attempt — the page then reopens the checkout where the customer left it
	 *             (payments docs §15). Empty otherwise.
	 */
	public $resumeCheckoutUrl = '';

	/**
	 * @var int Cart ID
	 */
	public $cartId;

	/**
	 * @var ConfigboxCartData $cart Object holding cart data (using printr, JDump or similar is recommended)
	 * @see ConfigboxModelCart::getCartDetails()
	 */
	public $cart;

	/**
	 * @var boolean $displayPricing Indicates if pricing shall be shown: the customer group may see prices and they are
	 *      not given in a quote (ConfigboxConfiguratorApiHelper::canSeePricing()).
	 */
	public $displayPricing;

	/**
	 * @var boolean $showPricesOnRequest Whether the cart says that prices come with a quote, and leads to the quote
	 *      instead of the checkout (ConfigboxConfiguratorApiHelper::showsPricesOnRequestNote()).
	 */
	public $showPricesOnRequest = false;

	/**
	 * @var object $position Helper object to make life easier in template 'positioncontrols'. Is set during looping
	 * through the cart's positions
	 */
	public $position;

	/**
	 * @var array[] $positionUrls Array holding URLs for various actions like removing/copying/editing a position.
	 * Array is grouped per position.
	 */
	public $positionUrls;

	/**
	 * @var string[] $quantityFields Holds HTML for each position's quantity input (visibility and type of input depends
	 * on the products settings for quantity, see backend GUI for reference)
	 */
	public $quantityFields;

	/**
	 * @var boolean $canEditOrder The system looks if the cart is already connected to an order and tells if it can be edited
	 */
	public $canEditOrder;

	/**
	 * @var string $urlPositionFormAction The URL to use for form submissions on the cart page
	 */
	public $urlPositionFormAction;

	/**
	 * @var boolean $showContinueButton Indicates if there should be a continue button
	 */
	public $showContinueButton;

	/**
	 * @var string $urlContinueShopping URL for 'Continue Shopping' links. Depends on ConfigBox setting in section 'Checkout'
	 */
	public $urlContinueShopping;

	/**
	 * @var string[] $positionImages The HTML for the product images or visualizations, listed by position ID.
	 */
	public $positionImages;

	/**
	 * @var string $urlPrintCart The URL for the print view
	 */
	public $urlPrintCart;

	/**
	 * @var bool $showPageHeading If the page heading should be shown (In Joomla that is controlled by the menu item parameters)
	 */
	public $showPageHeading;

	/**
	 * @var string $pageHeading The page heading
	 */
	public $pageHeading;

	/**
	 * @var boolean $canSaveOrder Indicates if the cart can be saved
	 */
	public $canSaveOrder;

	/**
	 * @var boolean $canCheckout Indicates if the user can checkout this cart
	 */
	public $canCheckout;

	/**
	 * @var boolean $canRequestQuote Indicates if the cart be used for a quote request
	 */
	public $canRequestQuote;

	/**
	 * @var string $urlSaveOrder URL to save an order
	 */
	public $urlSaveOrder;

	/**
	 * @var string $urlCheckout URL to checkout a cart
	 */
	public $urlCheckout;

	/**
	 * @var string $urlGetQuotation URL to request a quote
	 */
	public $urlGetQuotation;

	/**
	 * @var boolean Whether to additively show the Commerce 2 cart-exit entry (only when that subsystem's mode
	 * is eval|live; false by default so the classic cart is unchanged). @see ConfigboxCommerce2Settings
	 */
	public $showCommerce2Exit = false;

	/**
	 * @var string URL to the Commerce 2 cart-exit-choice screen (set only when $showCommerce2Exit is true).
	 */
	public $urlCommerce2Exit = '';

	/**
	 * @var object|null With Commerce on: the figures the quote or order made from this cart would get, for
	 *                  the customer's default address (Commerce2FreezeService::preview()). Null otherwise -
	 *                  the classic figures render unchanged.
	 */
	public $commercePreview = null;

	/** @var object|null $commercePreview's figures in the currency shown */
	public $commerceFigures = null;

	/** @var array|null Which address the tax is for (Commerce2FreezeService::previewBasis()) */
	public $commerceTaxBasis = null;

	/**
	 * @var bool Whether this visitor came from a purchasing system (PunchOut) and returns the cart there
	 *           instead of checking out.
	 */
	public $inPunchout = false;

	/**
	 * @var string URL that sends the cart back to the purchasing system (set only when $inPunchout is true).
	 */
	public $urlPunchoutReturn = '';

	/**
	 * @var string URL to the checkout view
	 */
	public $urlCheckoutView;

	/**
	 * @var string URL for reloading the cart summary
	 */
	public $urlCartSummary;

	/**
	 * @var boolean $isB2b Indicates if B2B mode is on. Simply depends on group settings, it's read from the cart data.
	 */
	public $isB2b;

	/**
	 * @var boolean Indicates if delivery is disabled. See backend settings
	 */
	public $deliveryIsDisabled;

	/**
	 * @var float Total one time amount (incl. delivery and payment fee)
	 */
	public $totalPayable;

	/**
	 * @var string $quantityFieldCssClass;
	 */
	public $quantityFieldCssClass;

	/**
	 * @var bool Indicates if GA Enhanced Ecommerce Tracking should be used
	 */
	public $useGaEnhancedTracking;

	/**
	 * @var array Meta data used for GA Enhanced Ecommerce Tracking
	 */
	public $cartMetaData;

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/cart.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/checkout.css';

		if (ConfigboxChatAdvisorHelper::isConfigured()) {
			$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/chatadvisor.css';
		}

		return $urls;
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/cart::initCartPage';

		if (ConfigboxChatAdvisorHelper::isConfigured()) {
			$calls[] = 'configbox/chatadvisor::initPanel';
		}

		if (CbSettings::getInstance()->get('use_ga_enhanced_ecommerce') == '1') {
			$calls[] = 'configbox/ga::initEcCartPage';
		}

		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/cart::initCartPageEach';
		return $calls;
	}

	/**
	 * @var bool Whether this render may release the cart from a checkout that was never finished.
	 *
	 * True for the cart PAGE, where arriving means the visitor is back in their basket. FALSE for the
	 * summary fragment: the checkout view reloads that underneath itself every time the delivery or
	 * payment choice changes (assets/javascript/checkout.js), while checkout is legitimately open and
	 * the order record it wrote is the one the customer is about to place. Both renders come through
	 * prepareTemplateVars(), and only the caller knows which is which.
	 *
	 * @see ConfigboxControllerCart::reloadCartSummary()
	 * @see ConfigboxModelCart::releaseAbandonedCheckout()
	 */
	public $mayReleaseAbandonedCheckout = true;

	/** Set when a cart_id was given that this visitor may not see. @see prepareTemplateVars() */
	public $cartNotFound = false;

	/** The cart_id that was refused, so the sign-in round-trip can come back to it. */
	public $cartNotFoundId = 0;

	function display() {

		$this->prepareTemplateVars();

		// A cart_id that is not this visitor's. A signed-out visitor gets the login first (they may
		// well be the owner, just not signed in yet on this device - the common case when an assistant
		// hands them the link); a signed-in visitor who still does not own it is simply told it does
		// not exist, which is what the order links do and what keeps cart ids from being enumerable.
		if ($this->cartNotFound) {

			$user = ConfigboxUserHelper::getUser();

			if ($user && (int) $user->is_temporary === 1) {
				// Built from the cart id rather than read back off the request: this is the canonical
				// URL of the cart they were sent to, so the round-trip lands exactly where they meant
				// to go regardless of how they got here (pretty route, query string, another language).
				$return = ConfigboxConfiguratorApiHelper::getCartUrl($this->cartNotFoundId);
				$loginUrl = KLink::getRoute('index.php?option=com_configbox&view=user&layout=login', false);
				if ($return) {
					$loginUrl .= (strpos($loginUrl, '?') === false ? '?' : '&').'return_success='.rawurlencode($return);
				}
				KenedoPlatform::p()->redirect($loginUrl);
				return;
			}

			$this->renderView('notfound');
			return;
		}

		// Do the empty cart template if we got an empty cart
		if (empty($this->cart) || empty($this->cart->positions)) {
			$this->renderView('emptycart');
			return;
		}
		else {
			$this->renderView();
		}

	}

	function prepareTemplateVars() {

		// Get the cart model
		$cartModel = KenedoModel::getModel('ConfigboxModelCart');

		// Set robots meta tag
		KenedoPlatform::p()->setMetaTag('robots', 'noindex');

		// The post-payment resume (payments docs §15): when the session's order is placed but its
		// payment died, the checkout is not over — the customer comes back HERE, and the page
		// reopens the checkout in the state they left it (address saved, selections stored) so they
		// can retry or switch the payment method. Only offered on an empty cart: new cart content
		// means a new purchase intent, and the normal cart flow takes precedence.
		$this->resumeCheckoutUrl = '';
		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$sessionOrderId = (int) $orderModel->getId();
		if ($sessionOrderId) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery(
				"SELECT o.`status`, (SELECT p.`state` FROM `#__configbox_payments` p WHERE p.`order_id` = o.`id` ORDER BY p.`id` DESC LIMIT 1) AS payment_state
				 FROM `#__cbcheckout_order_records` o WHERE o.`id` = :id",
				array('id' => $sessionOrderId));
			$orderInfo = $db->loadObject();
			if ($orderInfo
				&& in_array((int) $orderInfo->status, array(15, 9), true)
				&& in_array((string) $orderInfo->payment_state, array('failed', 'canceled', 'expired'), true)) {
				$this->resumeCheckoutUrl = KLink::getRoute(
					'index.php?option=com_configbox&view=checkout&output_mode=view_only&order_id='.$sessionOrderId,
					false);
			}
		}

		// Check if GA tracking should used
		$this->useGaEnhancedTracking = (CbSettings::getInstance()->get('use_ga_enhanced_ecommerce') == '1');


		// Get page heading stuff
		$params = KenedoPlatform::p()->getAppParameters();
		$this->showPageHeading = ($params->get('show_page_heading', 1) && $params->get('page_title','') != '');
		$this->pageHeading = $params->get('page_title','');

		// Prepare urls
		$this->urlPrintCart = KLink::getRoute('index.php?option=com_configbox&view=cart&tmpl=component&print=1');
		$this->urlPositionFormAction = KLink::getRoute('index.php?option=com_configbox&view=cart');

		$listId = CbSettings::getInstance()->get('continue_list_id');
		if ($listId) {
			$this->showContinueButton = true;
			$this->urlContinueShopping = KLink::getRoute('index.php?option=com_configbox&view=productlist&list_id='.intval($listId));
		}
		else {
			$this->showContinueButton = false;
			$this->urlContinueShopping = '';
		}

		// Get the cart ID
		$cartId = KRequest::getInt('cart_id');
		if ($cartId) {
			// A cart addressed by id is now a link a CUSTOMER follows - from their account page, or
			// handed to them by their AI assistant (`url` in the cart projection). So a cart that is
			// not theirs must answer like the equivalent order link does (views/userorder: "this does
			// not exist"), not with an exception page. The id in the URL grants nothing; this check is
			// the whole access control, and cartBelongsToUser() fails closed on a missing cart, a cart
			// with no owner and a signed-out visitor alike.
			if ($cartModel->cartBelongsToUser($cartId) == false) {
				$this->cartNotFound = true;
				$this->cartNotFoundId = $cartId;
				return;
			}
			$this->cartId = $cartId;
		}
		else {
			$sessionCartId = $cartModel->getSessionCartId();
			if ($sessionCartId) {

				// Placing an order clears the session's cart id - but the custom session's whole-blob
				// write can lose that update to a concurrent request (the advisor widget polls during
				// checkout), which writes the old cart id back. Rendering the resurrected cart is a
				// dead end: its order is already placed, so there is no checkout button and, with a
				// non-empty cart, no post-payment resume either. A placed order naming this cart as
				// its source means the cart is consumed - drop it and let the empty-cart view take
				// over (which is where the resume offer lives).
				//
				// "Consumed" is the permission layer's question, NOT a status test of our own. An
				// order record exists from the moment checkout OPENS - controllers/cart.php writes one
				// with the 'checked out' code, status 1 - and 8 (Saved) and 11 (Quotation sent) name
				// live carts too, so anything that reads "a record exists" as "ordered" throws away
				// carts that are still the customer's. addToOrder carries exactly the still-open set
				// (0,1,8,11,12,14) in ObserverOrders::onConfigBoxGetActionPermission, and unlike
				// checkoutOrder/saveOrder/requestQuote it has no shop-wide gate in front of it in
				// ConfigboxPermissionHelper. A status no connector answers for leaves the cart alone,
				// which is the established meaning of "no opinion" here.
				$sessionCartDetails = $cartModel->getCartDetails($sessionCartId);

				// A session id pointing at a cart that no longer exists never reaches the observer -
				// it dereferences ->status. Fall through and let the rest of the view deal with it.
				if ($sessionCartDetails && ConfigboxPermissionHelper::isPermittedAction('addToOrder', $sessionCartDetails) == false) {
					$cartModel->resetCart();
				}
				else {
					$this->cartId = $sessionCartId;
				}

			}
		}

		// Do the empty cart template if nothing was found
		if (empty($this->cartId)) {
			return;
		}

		// A checkout that was opened and never finished leaves its order record behind, and while
		// that record stands this cart is not a basket: `editOrder` refuses it, so canEditOrder
		// below comes out false, the template drops its edit/remove/copy controls, and the chat
		// advisor is handed no cart tools either. Loading the cart PAGE says checkout is not open -
		// which is also how ConfigBox itself sends a cancelled payment back, since checkoutpspbridge
		// points its cancel and failure URLs at this very view. Released before the cart is read, so
		// everything below sees the basket the visitor actually has.
		if ($this->mayReleaseAbandonedCheckout) {
			$cartModel->releaseAbandonedCheckout($this->cartId);
		}

		$this->cart = $this->withHtmlSafeOutputValues($cartModel->getCartDetails($this->cartId));
		$this->cartMetaData = array();

		// Collect meta data for GA tracking
		foreach ($this->cart->positions as $positionId => $position) {
			$this->cartMetaData[] = array(
				'positionId'=> $position->id,
				'prodTitle'	=> hsc($position->productTitle),
				'prodId'	=> hsc($position->productData->sku ? $position->productData->sku : $position->productData->id),
			);
		}

		// Do the empty cart template if we got an empty cart
		if (empty($this->cart) || empty($this->cart->positions)) {
			return;
		}

		$this->totalPayable = $this->cart->totalGross;

		if ($this->cart->delivery) {
			$this->totalPayable += $this->cart->delivery->priceGross;
		}

		if ($this->cart->payment) {
			$this->totalPayable += $this->cart->payment->priceGross;
		}

		// For convenience, store if we deal with B2B mode
		$this->isB2b = ConfigboxPrices::groupShowsNet($this->cart->groupData->b2b_mode);

		// Prepare all permissions
		$this->canCheckout = ConfigboxPermissionHelper::isPermittedAction('checkoutOrder', $this->cart);
		$this->canEditOrder = ConfigboxPermissionHelper::isPermittedAction('editOrder', $this->cart);
		$this->canSaveOrder	= ConfigboxPermissionHelper::isPermittedAction('saveOrder', $this->cart);
		$this->canRequestQuote = ConfigboxPermissionHelper::isPermittedAction('requestQuote', $this->cart);

		$this->deliveryIsDisabled = CbSettings::getInstance()->get('disable_delivery');
		$this->displayPricing = ConfigboxConfiguratorApiHelper::canSeePricing();
		$this->showPricesOnRequest = ConfigboxConfiguratorApiHelper::showsPricesOnRequestNote();

		// Prepare cart button URLs
		$this->urlGetQuotation = KLink::getRoute('index.php?option=com_configbox&view=rfq&cart_id='.$this->cart->id, false);
		$this->urlSaveOrder = KLink::getRoute('index.php?option=com_configbox&view=saveorder&cart_id='.$this->cart->id, false);
		$this->urlCheckout = KLink::getRoute('index.php?option=com_configbox&controller=cart&task=checkoutCart&cart_id='.$this->cart->id, false);

		$this->urlCheckoutView = KLink::getRoute('index.php?option=com_configbox&view=checkout&output_mode=view_only', false);
		$this->urlCartSummary = KLink::getRoute('index.php?option=com_configbox&controller=cart&task=reloadCartSummary&output_mode=view_only', false);

		// Prepare position button urls
		$this->positionUrls = array();
		foreach ($this->cart->positions as $positionId=>$position) {
			$this->positionUrls[$positionId]['urlRemove'] = KLink::getRoute('index.php?option=com_configbox&controller=cart&task=removeCartPosition&cart_position_id='.intval($position->id));
			$this->positionUrls[$positionId]['urlEdit'] = KLink::getRoute('index.php?option=com_configbox&controller=cart&task=editCartPosition&cart_position_id='.intval($position->id));
			$this->positionUrls[$positionId]['urlCopy'] = KLink::getRoute('index.php?option=com_configbox&controller=cart&task=copyCartPosition&cart_position_id='.intval($position->id));
		}
		unset($position);

		$attributes = array(
			'data-cart-id' => intval($this->cartId),
			'data-url-checkout-view' => KLink::getRoute('index.php?option=com_configbox&view=checkout&output_mode=view_only'),
			'data-url-cart-summary' => $this->urlCartSummary,
		);

		$viewAttributes = array();
		foreach ($attributes as $key=>$value) {
			$viewAttributes[] = $key . '="'.hsc($value).'"';
		}
		$this->viewAttributes = implode(' ', $viewAttributes);


		$this->quantityFieldCssClass = 'quantity-textfield';

		$this->positionImages = array();
		foreach($this->cart->positions as $position) {
			$this->positionImages[$position->id] = ConfigboxProductImageHelper::getProductImageHtml($position);
		}
		unset($position);

		// A visitor who came from a purchasing system does not check out here: the cart goes back there.
		if (ConfigboxPunchoutHelper::getActiveSession() !== null) {
			$this->inPunchout = true;
			$this->urlPunchoutReturn = KLink::getRoute('index.php?option=com_configbox&controller=punchout&task=returnCart', false);
		}

		// Commerce 2 (parallel, switchable subsystem). Purely additive: when the mode is off — the default —
		// $showCommerce2Exit stays false and the classic cart renders byte-identically. When on, the cart
		// template additively renders a link into the new cart-exit-choice screen. See [[configbox-commerce2-mode-gate]].
		if (ConfigboxCommerce2Settings::isEnabled()) {
			$this->showCommerce2Exit = true;
			$this->urlCommerce2Exit = KLink::getRoute('index.php?option=com_configbox&controller=commerce2exit&cart_id='.$this->cart->id, false);

			// The cart becomes a Commerce quote or order, taxed by that document's address - not by the
			// session that priced the cart. Until an address is chosen, the figures are for the customer's
			// default one and the page says so. Also when the cart page reloads its summary after a quantity
			// change (cart.js asks with commerce_figures=1) - not for the fragment the classic checkout
			// reloads (it has its own address step).
			if ($this->displayPricing && ($this->mayReleaseAbandonedCheckout || KRequest::getInt('commerce_figures', 0) === 1)) {
				$preview = ConfigboxConfiguratorApiHelper::commerceCartPreview($this->cart, $this->cart->positions);
				if ($preview) {
					$this->commercePreview = $preview;
					$this->commerceFigures = Commerce2FreezeService::figuresIn($preview->figures, (float) ConfigboxCurrencyHelper::getCurrency()->multiplicator);
					$this->commerceTaxBasis = Commerce2FreezeService::previewBasis($preview);
					$this->totalPayable = $this->commerceFigures->gross
						+ ($this->cart->delivery ? $this->cart->delivery->priceGross : 0)
						+ ($this->cart->payment ? $this->cart->payment->priceGross : 0);
				}
			}
		}

	}

	/**
	 * The cart with every selection's outputValue made HTML-safe, for the template to print as it is:
	 * a text answer is what the customer typed, so it is escaped - unless the question type declares
	 * HTML output (ConfigboxQuestion::outputIsHtml()). Done here rather than in the template so a
	 * template override that prints outputValue is safe as well.
	 *
	 * Works on copies: the cart details are cached by the cart model for the request, and other
	 * readers of them (the JSON answers) want the plain text.
	 *
	 * @param ConfigboxCartData|null $cart
	 * @return ConfigboxCartData|null
	 */
	protected function withHtmlSafeOutputValues($cart) {

		if (empty($cart) || empty($cart->positions)) {
			return $cart;
		}

		$cart = clone $cart;
		$positions = array();

		foreach ($cart->positions as $positionId => $position) {

			$position = clone $position;
			$selections = array();

			foreach ((array) $position->selections as $key => $selection) {
				$selection = clone $selection;
				$selection->outputValue = ConfigboxQuestion::getOutputValueHtml($selection->type, $selection->outputValue);
				$selections[$key] = $selection;
			}

			$position->selections = $selections;
			$positions[$positionId] = $position;
		}

		$cart->positions = $positions;

		return $cart;

	}

}
