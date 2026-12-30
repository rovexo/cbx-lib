<?php

namespace Rovexo\CbxCore\Sales\Views;

use CbSettings;
use Commerce2FreezeService;
use Commerce2QuoteService;
use ConfigboxBuyerType;
use ConfigboxBuyingOptions;
use ConfigboxCartData;
use ConfigboxCartQuantity;
use ConfigboxChatAdvisorHelper;
use ConfigboxCheckoutIssues;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2Party;
use ConfigboxCommerce2Settings;
use ConfigboxConfiguratorApiHelper;
use ConfigboxCurrencyHelper;
use ConfigboxDiscountSplit;
use ConfigboxGuestAccount;
use ConfigboxPermissionHelper;
use ConfigboxPrices;
use ConfigboxProductImageHelper;
use ConfigboxPunchoutHelper;
use ConfigboxQuestion;
use ConfigboxQuotePricing;
use ConfigboxStepAddresses;
use ConfigboxStorefrontCatalogHelper;
use ConfigboxTracking;
use ConfigboxUserHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Http\Responses;
use Rovexo\CbxCore\Framework\Kernel;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Controllers\CartController as ConfigboxControllerCart;
use Rovexo\CbxCore\Sales\Models\CartModel as ConfigboxModelCart;
use Rovexo\CbxCore\Sales\Views\CartView as ConfigboxViewCart;

use function abs;
use function array_filter;
use function end;
use function explode;
use function implode;
use function in_array;
use function intval;
use function ksort;
use function max;
use function number_format;
use function rawurlencode;
use function sprintf;
use function strpos;

#[LegacyName('ConfigboxViewCart')]
class CartView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'cart';

	/** @var object|null The VIES check of the customer's VAT ID for the summary (part summary_vatid), set by summary.php */
	public $summaryVatIdCheck = null;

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
	 * @var boolean $displayPricing Whether the cart shows its totals: the customer may see prices and no line hides its
	 *      price (ConfigboxConfiguratorApiHelper::mayShowCartTotal()). What a line shows is in $shownPrices.
	 */
	public $displayPricing;

	/**
	 * @var boolean $displayRecurringPricing The same for the recurring totals
	 */
	public $displayRecurringPricing = false;

	/**
	 * @var array[] $shownPrices Which prices each line shows, by position id: regular, recurring, questions,
	 *      questionsRecurring (ConfigboxConfiguratorApiHelper::getShownPrices())
	 */
	public $shownPrices = array();

	/**
	 * @var boolean $showPricesOnRequest Whether the cart says that prices come with a quote, and leads to the quote
	 *      instead of the checkout (ConfigboxConfiguratorApiHelper::showsPricesOnRequestNote()).
	 */
	public $showPricesOnRequest = false;

	/**
	 * @var array[] $positionUrls Array holding URLs for various actions like removing/copying/editing a position.
	 * Array is grouped per position.
	 */
	public $positionUrls;

	/**
	 * @var array[][] $checkoutIssues Selections that cannot be ordered any more, by position id
	 *      (ConfigboxCheckoutIssues::getForCart(), with urlChange: the way to the question). Empty for a customer
	 *      who cannot order the cart anyway.
	 */
	public $checkoutIssues = array();

	/**
	 * @var array[] $lineIssues Those of the line being shown, for the part "lineissues"
	 */
	public $lineIssues = array();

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
	 * @var string $pageHeading The page's H1: the host's page title (in Joomla the menu item's), else "Cart"
	 */
	public $pageHeading;

	/**
	 * @var int[] Per position id: the largest quantity the line may carry (ConfigboxCartQuantity::getMaximum())
	 */
	public $quantityMaximums = array();

	/**
	 * @var array|null The summary card's first exit, repeated in the phone's bottom bar: label, href, and hook (the
	 *                 card button's class - the bar's button presses that one, cart.js). Null where the cart has
	 *                 no exit to offer (PunchOut, or none permitted).
	 */
	public $primaryExit = null;

	/**
	 * @var bool Whether the cart page has the product advisor (ConfigboxControllerCart::display() renders it)
	 */
	public $showAdvisor = false;

	/**
	 * @var boolean $canSaveOrder Indicates if the cart can be saved
	 */
	public $canSaveOrder;

	/**
	 * @var boolean $canCheckout Indicates if the user can checkout this cart
	 */
	public $canCheckout;

	/**
	 * @var bool Whether the classic Save cart, Request quote and Checkout are offered: only with Commerce off -
	 * ConfigboxCommerce2Settings::showsClassicCartButtons()
	 */
	public $showClassicCartButtons = true;

	/**
	 * @var boolean $canRequestQuote Indicates if the cart be used for a quote request
	 */
	public $canRequestQuote;

	/**
	 * @var string The note above a cart made from a quote (Commerce2QuoteService::copyToCart()): it amends the
	 *             quote while the store has it returned for changes, otherwise it becomes a new quote. '' for none.
	 */
	public $quoteNote = '';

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
	 * @var object What this customer may do with the cart (ConfigboxBuyingOptions::forCart()): known, mayOrder,
	 *             mayQuote, blockedMessage
	 */
	public $buyingOptions = null;

	/**
	 * @var string Where the cart has no way out for this customer: the sentence in place of the buttons, else ''
	 */
	public $blockedMessage = '';

	/**
	 * @var string The sign-in, back to the cart, for a visitor without any way out: their own account may have
	 *             one. '' for anybody else
	 */
	public $urlSignIn = '';

	/**
	 * @var string Why the cart has no total, where a product hides its price (ConfigboxBuyingOptions::getNoTotalSentence()),
	 *             else ''
	 */
	public $noTotalSentence = '';

	/**
	 * @var bool Whether the summary card has the heading "Summary": not where the customer group sees no prices, as
	 *           nothing is summed up there - the card then only holds the cart's actions
	 */
	public $showSummaryHeading = true;

	/**
	 * @var string URL to the Commerce 2 cart-exit-choice screen (set only when $showCommerce2Exit is true).
	 */
	public $urlCommerce2Exit = '';

	/**
	 * @var string The Commerce 2 exit's label: what the customer may do there: "Checkout", "Request a quote" or both
	 *             (ConfigboxBuyingOptions::getCartExitLabel())
	 */
	public $commerce2ExitLabel = '';

	/** @var array[] The ways out of the cart besides the classic buttons (getWaysOut()); cartbuttons.php prints them */
	public $waysOut = array();

	/**
	 * @var bool Whether the cart leads straight on instead of to the exit screen: a signed-in buyer with nothing to
	 *           choose there (no sales partner or agent, so no "Who is this for?"), and no classic buttons beside it.
	 *           Then the cart has "Checkout" ($urlCommerce2Checkout) and "Request a quote" ($urlCommerce2Quote), each
	 *           only where this buyer may do it.
	 */
	public $commerce2Direct = false;

	/**
	 * @var string The Commerce checkout, where $commerce2Direct and the buyer may order (not with prices on request)
	 */
	public $urlCommerce2Checkout = '';

	/**
	 * @var string The exit screen with the quote request only (for=quote), where $commerce2Direct and the buyer may
	 *             ask for a quote
	 */
	public $urlCommerce2Quote = '';

	/**
	 * @var object|null With Commerce on: the figures the quote or order made from this cart would get, for
	 *                  the customer's default address (Commerce2FreezeService::preview()). Null otherwise -
	 *                  the classic figures render unchanged.
	 */
	public $commercePreview = null;

	/** @var object|null $commercePreview's figures in the currency shown */
	public $commerceFigures = null;

	/** @var array[] The tax rows beside $commerceFigures: {rate, amount} per rate, delivery's and payment's included */
	public $commerceTaxRows = array();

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
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/cart.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/checkout.css';

		return $urls;
	}

	function getTrackingData() {
		if (empty($this->cart) || empty($this->cart->positions)) {
			return array();
		}
		return array('events' => array(array('name' => 'view_cart', 'params' => ConfigboxTracking::getCartParams($this->cart))));
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/cart::initCartPage';
		$calls[] = 'configbox/disclosure::initOnce';

		// "Save cart for later" opens its dialog over the cart
		if (ConfigboxPermissionHelper::canSaveOrder()) {
			$calls[] = 'configbox/saveorder::initSaveCartDialog';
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
				// Ends the task with the redirect as its response; without a kernel around the task (a host
				// that still dispatches itself) the platform redirects as before
				Cbx::get(Kernel::class)->endTask(Cbx::get(Responses::class)->redirect($loginUrl));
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
				"SELECT o.`status`, (SELECT p.`state` FROM `#__cbx_classic_payments` p WHERE p.`order_id` = o.`id` ORDER BY p.`id` DESC LIMIT 1) AS payment_state
				 FROM `#__cbx_classic_order_records` o WHERE o.`id` = :id",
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

		// For templates of older versions; the tracking data is on the wrapper now, see getTrackingData()
		$this->useGaEnhancedTracking = false;


		// Get page heading stuff
		$params = KenedoPlatform::p()->getAppParameters();
		$this->pageHeading = ($params->get('page_title', '') != '') ? (string) $params->get('page_title', '') : KText::_('CART_PAGE_TITLE', 'Cart');
		$this->setDocumentTitleIfNone($this->pageHeading);

		// Prepare urls
		$this->urlPrintCart = KLink::getRoute('index.php?option=com_configbox&view=cart&tmpl=component&print=1');
		$this->urlPositionFormAction = KLink::getRoute('index.php?option=com_configbox&view=cart');

		$listId = CbSettings::getInstance()->get('continue_list_id');
		// Where the host has the product pages (Magento) no list is chosen: the link goes to the shop's start page.
		if ($listId || KenedoPlatform::p()->hostOwnsProductPages()) {
			$this->showContinueButton = true;
			$this->urlContinueShopping = ConfigboxStorefrontCatalogHelper::getProductListUrl($listId);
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
		$this->isB2b = ConfigboxPrices::groupShowsNet($this->cart->groupData->b2b_mode, ConfigboxBuyerType::getCurrent());

		// Prepare all permissions
		$this->canCheckout = ConfigboxPermissionHelper::isPermittedAction('checkoutOrder', $this->cart);
		$this->canEditOrder = ConfigboxPermissionHelper::isPermittedAction('editOrder', $this->cart);
		$this->canSaveOrder	= ConfigboxPermissionHelper::isPermittedAction('saveOrder', $this->cart);
		$this->canRequestQuote = ConfigboxPermissionHelper::isPermittedAction('requestQuote', $this->cart);
		$this->showClassicCartButtons = ConfigboxCommerce2Settings::showsClassicCartButtons();

		$this->deliveryIsDisabled = CbSettings::getInstance()->get('disable_delivery');
		$this->displayPricing = ConfigboxConfiguratorApiHelper::mayShowCartTotal($this->cart);
		$this->displayRecurringPricing = ConfigboxConfiguratorApiHelper::mayShowCartTotal($this->cart, 'recurring');
		$this->shownPrices = array();
		foreach ($this->cart->positions as $positionId => $position) {
			$this->shownPrices[$positionId] = ConfigboxConfiguratorApiHelper::getShownPrices($position->prod_id);
		}
		unset($position);
		$this->showPricesOnRequest = ConfigboxConfiguratorApiHelper::showsPricesOnRequestNote();
		$this->noTotalSentence = ConfigboxBuyingOptions::getNoTotalSentence($this->cart);
		$this->showSummaryHeading = ($this->displayPricing || $this->showPricesOnRequest || $this->noTotalSentence !== '');
		$this->buyingOptions = ConfigboxBuyingOptions::forCart($this->cart);

		// Prepare cart button URLs
		$this->urlGetQuotation = KLink::getRoute(ConfigboxStepAddresses::getQuoteRequestLink($this->cart->id), false);
		$this->urlSaveOrder = KLink::getRoute(ConfigboxStepAddresses::getSaveCartLink($this->cart->id), false);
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
			// A cart change that never reached the server (no connection)
			'data-text-failed' => KText::_('A system error occurred. Please try again later.'),
			'data-text-checkout-failed' => KText::_('CART_CHECKOUT_FAILED', 'The checkout could not be opened. Please try again.'),
			// The tab's title while the classic checkout is open (cart.js puts it in place of the page heading)
			'data-title-checkout' => KText::_('Checkout'),
			'data-text-line-removed' => KText::_('CART_LINE_REMOVED', '%s removed.'),
			'data-text-undo' => KText::_('CART_LINE_UNDO', 'Undo'),
			// Said after signing in from the cart, where the account's prices or taxes changed the total
			'data-text-prices-changed' => KText::_('COMMERCE2_GUEST_PRICES_CHANGED', 'You are signed in. The total now follows the prices and taxes of your customer account.'),
		);

		$viewAttributes = array();
		foreach ($attributes as $key=>$value) {
			$viewAttributes[] = $key . '="'.hsc($value).'"';
		}
		$this->viewAttributes = implode(' ', $viewAttributes);


		$this->quantityFieldCssClass = 'quantity-textfield';

		$this->positionImages = array();
		$this->quantityMaximums = array();
		foreach($this->cart->positions as $position) {
			$this->positionImages[$position->id] = ConfigboxProductImageHelper::getProductImageHtml($position);
			$this->quantityMaximums[$position->id] = ConfigboxCartQuantity::getMaximum($position);
		}
		unset($position);

		$this->quoteNote = $this->getQuoteNote((int) $this->cartId);

		// A visitor who came from a purchasing system does not check out here: the cart goes back there.
		if (ConfigboxPunchoutHelper::getActiveSession() !== null) {
			$this->inPunchout = true;
			$this->urlPunchoutReturn = KLink::getRoute('index.php?option=com_configbox&controller=punchout&task=returnCart', false);
		}

		$hasClassicExit = ($this->showClassicCartButtons && ($this->canCheckout || $this->canRequestQuote));

		// With Commerce on, the figures are those of the quote or order this cart would become.
		if (ConfigboxCommerce2Settings::isEnabled()) {
			// The Commerce checkout asks for the payment itself, from its own providers: the cart names no
			// classic delivery or payment method (and does not say one was preselected). Not in the summary the
			// classic checkout reloads (eval with the classic buttons) - there the methods are the classic ones.
			if ($this->mayReleaseAbandonedCheckout || KRequest::getInt('commerce_figures', 0) === 1) {
				foreach (array('delivery', 'payment') as $method) {
					if ($this->cart->$method) {
						$this->totalPayable -= $this->cart->$method->priceGross;
						// Its tax goes with it: the cart model put it in the tax rows, and a guest (no Commerce
						// preview) is shown those rows - 20 % on a 49.00 delivery the total does not contain
						$this->removeFeeTax($this->cart->$method);
						$this->cart->$method = null;
					}
				}
			}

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
					$this->cart->delivery = Commerce2FreezeService::feeFor($this->cart->delivery, $preview->treatment);
					$this->cart->payment = Commerce2FreezeService::feeFor($this->cart->payment, $preview->treatment);
					$this->commerceTaxRows = $this->getCommerceTaxRows();
					$this->totalPayable = $this->commerceFigures->gross
						+ ($this->cart->delivery ? $this->cart->delivery->priceGross : 0)
						+ ($this->cart->payment ? $this->cart->payment->priceGross : 0);
				}
			}

		}

		$this->checkoutIssues = array();
		if ($this->inPunchout || $this->canCheckout || $this->buyingOptions->mayOrder) {
			foreach (ConfigboxCheckoutIssues::getForCart($this->cart->id) as $issue) {
				// A product that is switched off cannot be changed any more, only removed
				$issue['urlChange'] = ($this->canEditOrder && $issue['questionId']) ? KLink::getRoute('index.php?option=com_configbox&controller=cart&task=editCartPosition&cart_position_id='.intval($issue['positionId']).'&page_id='.intval($issue['pageId']), false) : '';
				$this->checkoutIssues[$issue['positionId']][] = $issue;
			}
		}

		$this->waysOut = $this->getWaysOut($hasClassicExit);
		$this->describeCommerceExit();

		// Nothing left to do with the cart: the sentence in place of the buttons, also with Commerce off
		if ($this->showCommerce2Exit == false && $hasClassicExit == false && $this->inPunchout == false && $this->buyingOptions->blockedMessage !== '') {
			$this->blockedMessage = $this->buyingOptions->blockedMessage;
			if ($this->blockedMessage !== '' && $this->buyingOptions->known == false) {
				$this->urlSignIn = ConfigboxCommerce2Partner::getLoginUrl('index.php?option=com_configbox&view=cart');
			}
		}

		$this->primaryExit = $this->getPrimaryExit();

		// The product advisor follows the visitor here (ConfigboxControllerCart::display()). Its button goes
		// while the checkout is open: on a phone it would stand on the last payment option (chatadvisor.css).
		$binding = ConfigboxChatAdvisorHelper::isConfigured() ? ConfigboxChatAdvisorHelper::getPanelBinding() : null;
		$this->showAdvisor = ($binding && $binding['cartPositionId']);

	}

	/**
	 * The ways out of the cart besides the classic buttons, in the order they show: the Commerce checkout and the quote
	 * request (buttons), saving the cart and signing in (quiet links below). Each only where this person may do it
	 * (ConfigboxBuyingOptions, ConfigboxPermissionHelper); the server asks again on every one of them.
	 * The event onConfigboxGetCartWaysOut lets a store add, change or take away one.
	 *
	 * @param bool $hasClassicExit The classic Checkout or Request a quote stands above (Commerce on trial)
	 * @return array[] key => {kind: button|link, label, barLabel, href, cssClass (with the hook class), icon (a name of
	 *                 ConfigboxStorefrontIconHelper or ''), attributes: name => value}
	 */
	protected function getWaysOut($hasClassicExit) {

		$ways = array();

		if ($this->inPunchout) {
			return $ways;
		}

		$isCommerce = ConfigboxCommerce2Settings::isEnabled();
		$isLoggedIn = KenedoPlatform::p()->isLoggedIn();
		if ($isCommerce && $this->buyingOptions->mayOrder && $this->showPricesOnRequest == false) {

			// A sales partner's person and staff say who the order is for first, everybody else is in the checkout at once
			$isAgent = ConfigboxCommerce2Party::isAgent((int) ConfigboxCommerce2Party::getCurrentPartyId());
			$link = $isAgent ? ConfigboxStepAddresses::getExitLink($this->cart->id, ConfigboxStepAddresses::WAY_CHECKOUT) : ConfigboxStepAddresses::getCheckoutLink($this->cart->id);

			$ways['checkout'] = array(
				'kind' => 'button',
				'label' => KText::_('Checkout'),
				'barLabel' => KText::_('CART_PHONEBAR_CHECKOUT', 'Checkout'),
				'href' => KLink::getRoute($link, false),
				'cssClass' => 'button-commerce2-checkout-direct',
				'icon' => 'arrow-right',
				'attributes' => ($isLoggedIn || ConfigboxGuestAccount::isAllowed(ConfigboxGuestAccount::PURPOSE_ORDER)) ? array() : array('data-cb-sign-in-first' => '1'),
			);
		}

		if ($isCommerce && $this->buyingOptions->mayQuote) {
			$ways['quote'] = array(
				'kind' => 'button',
				'label' => KText::_('CART_REQUEST_QUOTE', 'Request a quote'),
				'barLabel' => KText::_('CART_REQUEST_QUOTE', 'Request a quote'),
				'href' => KLink::getRoute(ConfigboxStepAddresses::getExitLink($this->cart->id, ConfigboxStepAddresses::WAY_QUOTE), false),
				'cssClass' => 'button-commerce2-quote-direct',
				'icon' => '',
				'attributes' => ($isLoggedIn || ConfigboxGuestAccount::isAllowed(ConfigboxGuestAccount::PURPOSE_QUOTE)) ? array() : array('data-cb-sign-in-first' => '1'),
			);
		}

		if ($this->canSaveOrder && ($isCommerce || $this->showClassicCartButtons)) {
			// Opens the dialog "Save your cart" over the cart (configbox/saveorder); the page is the way without JavaScript
			$ways['save'] = array(
				'kind' => 'link',
				'label' => KText::_('CART_SAVE_FOR_LATER', 'Save cart for later'),
				'barLabel' => '',
				'href' => $this->urlSaveOrder,
				'cssClass' => 'cb-cart-save button-save-order',
				'icon' => '',
				'attributes' => array('data-cb-save-cart' => '', 'data-cart-id' => (int) $this->cart->id, 'aria-haspopup' => 'dialog'),
			);
		}

		// Where nothing else is open the sentence has its own sign-in button (cartbuttons.php)
		if ($isCommerce && $isLoggedIn == false && ($hasClassicExit || isset($ways['checkout']) || isset($ways['quote']))) {
			$ways['signin'] = array(
				'kind' => 'link',
				'lead' => KText::_('SAVE_CART_HAVE_ACCOUNT', 'Already have an account?'),
				'label' => KText::_('LOGIN_SUBMIT', 'Sign in'),
				'barLabel' => '',
				'href' => ConfigboxCommerce2Partner::getLoginUrl('index.php?option=com_configbox&view=cart'),
				'cssClass' => 'cb-cart-sign-in-link',
				'icon' => '',
				'attributes' => array('data-cb-cart-sign-in' => '', 'aria-haspopup' => 'dialog'),
			);
		}

		KenedoObserver::triggerEvent('onConfigboxGetCartWaysOut', array(&$ways, $this->cart));

		return $ways;
	}

	/**
	 * The same for a store's own copy of the parts cartbuttons.php and commerce2buttons.php of before: the two addresses,
	 * and the first one as "the exit".
	 */
	protected function describeCommerceExit() {

		$this->urlCommerce2Checkout = isset($this->waysOut['checkout']) ? $this->waysOut['checkout']['href'] : '';
		$this->urlCommerce2Quote = isset($this->waysOut['quote']) ? $this->waysOut['quote']['href'] : '';
		$this->showCommerce2Exit = ($this->urlCommerce2Checkout !== '' || $this->urlCommerce2Quote !== '');
		$this->commerce2Direct = $this->showCommerce2Exit;

		if ($this->showCommerce2Exit) {
			$first = $this->waysOut[($this->urlCommerce2Checkout !== '') ? 'checkout' : 'quote'];
			$this->urlCommerce2Exit = $first['href'];
			$this->commerce2ExitLabel = $first['label'];
		}
	}

	/**
	 * Takes a delivery or payment fee's tax out of the cart's tax rows ($this->cart->taxes), for a fee the
	 * page does not charge. ConfigboxModelCart::addGroupedTaxes() adds the fee's priceTax to the row of its
	 * rate; this takes the same amount off again, and drops a row that is left with nothing.
	 *
	 * Without it the summary of a Commerce cart without a preview (a guest) printed the classic delivery's tax
	 * while its net and payable amount left the delivery out: tax 313.80 on a net of 1,520.00, total 1,824.00.
	 *
	 * @param object $fee $this->cart->delivery or $this->cart->payment
	 * @return void
	 */
	protected function removeFeeTax($fee) {

		if (!$fee || empty($this->cart->taxes) || (float) $fee->taxRate == 0.0) {
			return;
		}

		$key = number_format((float) $fee->taxRate, 2, '.', '');

		if (!isset($this->cart->taxes[$key])) {
			return;
		}

		$this->cart->taxes[$key]['regular'] -= (float) $fee->priceTax;

		if (abs($this->cart->taxes[$key]['regular']) < 0.005 && abs((float) $this->cart->taxes[$key]['recurring']) < 0.005) {
			unset($this->cart->taxes[$key]);
		}
		elseif (abs($this->cart->taxes[$key]['regular']) < 0.005) {
			$this->cart->taxes[$key]['regular'] = 0;
		}

	}

	/**
	 * The tax rows of the summary with Commerce on: the lines' tax and, at the rate of each, the tax on
	 * delivery and payment - so the rows add up to the payable amount.
	 *
	 * @return array[] {rate, amount}, lowest rate first
	 */
	protected function getCommerceTaxRows() {

		$amounts = array();
		$names = array();

		foreach ($this->commerceFigures->taxesByRate as $tax) {
			// A tax with a name of its own (GST, PST ...: ConfigboxTaxRates) is a row of its own
			$name = isset($tax['name']) ? (string) $tax['name'] : '';
			$key = ConfigboxDiscountSplit::rateKey($tax['rate']).(($name !== '') ? '|'.$name : '');
			$amounts[$key] = (isset($amounts[$key]) ? $amounts[$key] : 0.0) + (float) $tax['amount'];
			$names[$key] = $name;
		}

		foreach (array_filter(array($this->cart->delivery, $this->cart->payment)) as $fee) {
			if ((float) $fee->priceTax == 0.0) {
				continue;
			}
			$key = ConfigboxDiscountSplit::rateKey($fee->taxRate);
			$amounts[$key] = (isset($amounts[$key]) ? $amounts[$key] : 0.0) + (float) $fee->priceTax;
		}

		if (!array_filter($names)) {
			ksort($amounts, SORT_NUMERIC);
		}

		$rows = array();
		foreach ($amounts as $key => $amount) {
			$rows[] = array('rate' => (float) explode('|', (string) $key)[0], 'amount' => $amount, 'name' => isset($names[$key]) ? $names[$key] : '');
		}

		return $rows;
	}

	/**
	 * The summary card's first exit (views/cart/tmpl/cartbuttons.php decides the same way): the classic
	 * Checkout, else Request a quote, else the Commerce exit.
	 *
	 * @return array|null label, barLabel (what the phone's bottom bar has room for), href, hook; null in PunchOut or
	 *                    when no exit is offered
	 */
	protected function getPrimaryExit() {

		if ($this->inPunchout) {
			return null;
		}

		if ($this->showClassicCartButtons && $this->canCheckout) {
			return array('label' => KText::_('Checkout'), 'barLabel' => KText::_('Checkout'), 'href' => $this->urlCheckout, 'hook' => 'button-checkout');
		}

		if ($this->showClassicCartButtons && $this->canRequestQuote) {
			return array('label' => KText::_('CART_REQUEST_QUOTE', 'Request a quote'), 'barLabel' => KText::_('CART_REQUEST_QUOTE', 'Request a quote'), 'href' => $this->urlGetQuotation, 'hook' => 'button-get-quotation');
		}

		foreach ($this->waysOut as $way) {
			if ($way['kind'] === 'button') {
				$hooks = explode(' ', $way['cssClass']);
				return array('label' => $way['label'], 'barLabel' => $way['barLabel'], 'href' => $way['href'], 'hook' => (string) end($hooks));
			}
		}

		return null;
	}

	/**
	 * What the cart says about the quote it was made from. Only a cart made to amend a quote carries one
	 * (copyToCart() with $amend). While the store has that quote returned for changes, asking for a quote
	 * gives it the cart's lines - same number, next revision; once the quote has moved on, the request raises
	 * a new quote (Commerce2QuoteService::amendFromCart()). The note says which of the two will happen.
	 *
	 * @param int $cartId
	 * @return string '' when the cart amends no quote
	 */
	protected function getQuoteNote($cartId) {

		$quoteId = $cartId ? Commerce2QuoteService::getQuoteAmendedByCart($cartId) : 0;
		$quote = $quoteId ? ConfigboxQuotePricing::getQuoteRow($quoteId) : null;

		if (!$quote) {
			return '';
		}

		if ($quote->status === Commerce2QuoteService::DECLINE_RETURN) {
			return sprintf(KText::_('CART_AMENDS_QUOTE', 'This cart amends quote %s. Asking for a quote sends it to the store again as revision %s.'), $quote->quote_number, max(1, (int) $quote->revision) + 1);
		}

		return sprintf(KText::_('CART_BASED_ON_QUOTE', 'This cart is based on quote %s. Requesting a quote creates a new one.'), $quote->quote_number);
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
