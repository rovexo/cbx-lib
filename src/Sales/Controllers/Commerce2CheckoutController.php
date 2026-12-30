<?php

namespace Rovexo\CbxCore\Sales\Controllers;

use Commerce2FreezeService;
use Commerce2PaymentResult;
use Commerce2PaymentService;
use Commerce2QuoteService;
use ConfigboxAddressPlace;
use ConfigboxAddressStoreFields;
use ConfigboxBuyerType;
use ConfigboxBuyingOptions;
use ConfigboxChatAdvisorHelper;
use ConfigboxCheckoutIssues;
use ConfigboxCommerce2ApprovalRequired;
use ConfigboxCommerce2DirectOrder;
use ConfigboxCommerce2Mandate;
use ConfigboxCommerce2OrderMail;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2Party;
use ConfigboxCommerce2Provisional;
use ConfigboxCommerce2Settings;
use ConfigboxCommerceAlreadyOrdered;
use ConfigboxCommerceTouch;
use ConfigboxConfiguratorApiHelper;
use ConfigboxCountryHelper;
use ConfigboxDocumentCurrency;
use ConfigboxGuestAccount;
use ConfigboxLegalAcceptance;
use ConfigboxRateLimitHelper;
use ConfigboxStepAddresses;
use ConfigboxStorefrontCommerceHelper;
use ConfigboxTracking;
use ConfigboxWithdrawal;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Controllers\Commerce2CheckoutController as ConfigboxControllerCommerce2Checkout;
use Rovexo\CbxCore\Sales\Controllers\Commerce2ExitController as ConfigboxControllerCommerce2Exit;
use Rovexo\CbxCore\Sales\Models\CartModel as ConfigboxModelCart;
use Rovexo\CbxCore\Sales\Views\Commerce2CheckoutView as ConfigboxViewCommerce2Checkout;
use stdClass;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AddressRecipients;
use Rovexo\CbxCore\Sales\Delivery\DeliveryChoiceRefused;
use Rovexo\CbxCore\Sales\Delivery\DeliveryMethods;

use function array_column;
use function array_filter;
use function array_intersect_key;
use function array_map;
use function array_merge;
use function count;
use function filter_var;
use function implode;
use function in_array;
use function is_array;
use function ltrim;
use function rtrim;
use function strpos;
use function strtoupper;
use function trim;

/**
 * ConfigboxControllerCommerce2Checkout — the streamlined, self-service buyer checkout.
 *
 * This is the buyer's "Check out" path from the cart-exit screen: a single-page, multi-section checkout
 * (shipping → billing → payment → review) that ends by freezing the cart into a cbx_order. It is SELF-ONLY —
 * author == customer == the logged-in party. The agent path (raise a document FOR a customer) stays on
 * commerce2exit; it never routes here.
 *
 * Everything the client posts is re-validated here before the freeze (never trust client state): cart
 * ownership + non-empty, a billing address the party actually owns or a complete new address (stored in the
 * party's address book before the order is frozen - getAddressChoice()), and an enabled payment provider. Then
 * Commerce2FreezeService::freeze runs (targetType 'order') and Commerce2PaymentService::startPayment hands off
 * to the chosen pluggable provider — which decides what happens next (settle offline, show instructions,
 * redirect to a hosted page, or mount an on-page / 3DS flow via the payment bridge).
 *
 * @see Commerce2FreezeService::freeze
 * @see Commerce2PaymentService
 * @see ConfigboxControllerCommerce2Exit (the exit hub + the self-quote / agent paths)
 * @see [[configbox-commerce2-mode-gate]]
 */
#[LegacyName('ConfigboxControllerCommerce2Checkout')]
class Commerce2CheckoutController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2checkout';

	/**
	 * @return ConfigboxModelCart
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCart');
	}

	/**
	 * @return ConfigboxViewCommerce2Checkout
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewCommerce2Checkout');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * The checkout page. Goes through guard() like every task: a signed-out visitor signs in and comes back,
	 * somebody who may not order the cart straight away goes to the cart exit with the reason - never an
	 * error page.
	 */
	function display() {

		// Opened by its old address (?controller=commerce2checkout&cart_id=12, &quote_id=7): on to its readable one
		$address = ConfigboxStepAddresses::getReadableAddress('commerce2checkout');
		if ($address !== '') {
			$this->setRedirect($address);
			$this->redirect();
			return;
		}

		$ctx = $this->guard();
		if ($ctx === false) { return; }

		// A payment of this cart (or quote) that was made while nobody was looking (the tab closed after paying, no
		// webhook yet): asked for now, and the customer goes to the order it became
		if ($this->redirectToPaidOrder($ctx)) { return; }

		if ($this->refuseCheckoutIssues($ctx)) { return; }

		$view = $this->getDefaultView();
		$view->display();

		// The assistant, where the store lets it help here
		echo ConfigboxChatAdvisorHelper::getPanelHtml('checkout', $view);
	}

	/**
	 * To the order a payment of this cart or quote made meanwhile, if one did.
	 *
	 * @param object $ctx guard()'s
	 * @return bool Whether it redirected
	 */
	protected function redirectToPaidOrder($ctx) {

		$paidOrderId = $ctx->quoteId ? $this->settleOpenQuotePayments($ctx->quoteId) : $this->settleOpenPayments($ctx->cartId, $ctx->partyId);
		if (!$paidOrderId) {
			return false;
		}

		$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $paidOrderId, '', array('placed' => 1)), false));
		$this->redirect();
		return true;
	}

	/**
	 * Asks the providers how the open payments of this cart's provisional orders stand
	 * (ConfigboxCommerce2Provisional::reconcile()).
	 *
	 * @param int $cartId
	 * @param int $partyId
	 * @return int The order a payment turned out paid for, 0 for none
	 */
	protected function settleOpenPayments($cartId, $partyId) {
		foreach (ConfigboxCommerce2Provisional::getOpenForCart($cartId, $partyId) as $order) {
			if (ConfigboxCommerce2Provisional::reconcile($order) === 'paid') {
				return (int) $order->id;
			}
		}
		return 0;
	}

	/**
	 * The same for the copies of a quote that wait for their payment.
	 *
	 * @param int $quoteId
	 * @return int The order a payment turned out paid for, 0 for none
	 */
	protected function settleOpenQuotePayments($quoteId) {
		foreach (ConfigboxCommerce2Provisional::getOpenForQuote($quoteId) as $order) {
			if (ConfigboxCommerce2Provisional::reconcile($order) === 'paid') {
				return (int) $order->id;
			}
		}
		return 0;
	}

	/**
	 * Somebody who may not order this cart straight away (ConfigboxCommerce2DirectOrder::getBlocker(): prices
	 * on request or hidden - the group's or a product's -, a customer group without checkout, or a sales
	 * partner that may not place orders) has no checkout. Sends them to the cart exit with the reason, where they request a quote.
	 *
	 * @param int $cartId
	 * @param int $partyId
	 * @return bool true when refused (the caller returns)
	 */
	protected function refuseDirectOrder($cartId, $partyId) {

		$cart = KenedoModel::getModel('ConfigboxModelCart')->getCartDetails((int) $cartId);
		$blocker = ConfigboxCommerce2DirectOrder::getBlocker($cart, (int) $partyId);

		if ($blocker === '') {
			return false;
		}

		// Sent away by placing the order: the quote request puts a visitor's details back
		if ($this->isPost()) {
			ConfigboxGuestAccount::keepEntries();
		}

		KenedoPlatform::p()->sendSystemMessage($blocker, 'warning');
		$this->setRedirect(KLink::getRoute(ConfigboxStepAddresses::getExitLink($cartId, ConfigboxStepAddresses::WAY_QUOTE), false));
		$this->redirect();
		return true;
	}

	/**
	 * A cart with a selection that cannot be ordered any more (ConfigboxCheckoutIssues: a date that is outside its
	 * limits by now) goes back to the cart page, which names it and leads to the question. A refused placeOrder keeps
	 * what was typed - the addresses, the method - for the checkout the customer comes back to. Asked after
	 * redirectToPaidOrder(): a cart that is paid already is an order. A quote's checkout is not asked.
	 *
	 * @param object $ctx guard()'s
	 * @return bool true when refused (the caller returns)
	 */
	protected function refuseCheckoutIssues($ctx) {

		$issues = $ctx->quoteId ? array() : ConfigboxCheckoutIssues::getForCart($ctx->cartId);

		if (count($issues) === 0) {
			return false;
		}

		// Sent away by placing the order: what was typed is there again when they come back to the checkout
		if ($this->isPost()) {
			ConfigboxGuestAccount::keepEntries(true);
		}

		KenedoPlatform::p()->sendSystemMessage(ConfigboxCheckoutIssues::getSentence($issues), 'error');
		$this->setRedirect(ConfigboxConfiguratorApiHelper::getCartUrl($ctx->cartId));
		$this->redirect();
		return true;
	}

	/**
	 * Shared entry gate. Returns a context object {cartId, quoteId, partyId, quote} on success, or false after
	 * redirecting the visitor away (mode off, not logged in - to sign in and back -, not their cart, or a cart they
	 * may not order straight away; for a quote's checkout (quote_id): guardQuote()). Callers must `return`
	 * immediately on false.
	 * (Same shape as ConfigboxControllerCommerce2Exit::guard — checkout also needs cart ownership.)
	 *
	 * @return object|false
	 */
	protected function guard() {

		// The address without a cart's id is the visitor's current cart
		ConfigboxStepAddresses::useCurrentCart();

		// 1. The mode gate — Commerce 2 is invisible when off; and where the host runs checkout (Magento: an accepted quote goes into Magento's cart), there is no ConfigBox checkout.
		if (ConfigboxCommerce2Settings::isEnabled() == false || ConfigboxCommerce2Settings::hostOwnsCheckout()) {
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return false;
		}

		// 2. A visitor orders their cart without signing in (ConfigboxGuestAccount: placing the order makes their
		//    account). A quote belongs to an account, and a store may ask for the sign-in: then they sign in and come back.
		$isGuest = (KenedoPlatform::p()->isLoggedIn() == false);
		if ($isGuest && (KRequest::getInt('quote_id') || ConfigboxGuestAccount::isAllowed(ConfigboxGuestAccount::PURPOSE_ORDER) == false)) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_SIGN_IN_TO_CHECK_OUT', 'Please sign in to check out or request a quote.'), 'notice');
			$back = KRequest::getInt('quote_id') ? Commerce2QuoteService::checkoutLink(KRequest::getInt('quote_id')) : ConfigboxStepAddresses::getCheckoutLink(KRequest::getInt('cart_id'));
			$this->setRedirect(ConfigboxCommerce2Partner::getLoginUrl($back));
			$this->redirect();
			return false;
		}

		// 3. Resolve (or lazily create) the party for the current user — author == customer for a self checkout.
		//    Refused for a regional sales manager: their account works for the store and buys nothing here.
		try {
			$partyId = $isGuest ? 0 : ConfigboxCommerce2Party::resolveOrCreateCurrentParty();
		}
		catch (KenedoValidationException $e) {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return false;
		}

		// A quote accepted in the checkout: its own gate
		if (KRequest::getInt('quote_id')) {
			return $this->guardQuote(KRequest::getInt('quote_id'), (int) $partyId);
		}

		// 4. Cart ownership.
		$cartId = KRequest::getInt('cart_id');
		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		if (!$cartId || $cartModel->cartBelongsToUser($cartId) == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_CART_NOT_YOURS'), 'error');
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return false;
		}

		// A cart that became a quote or an order is done: that document's page
		$became = Commerce2FreezeService::getCartClosure($cartId);
		if ($became) {
			$document = new ConfigboxCommerceAlreadyOrdered($became['type'], $became['id'], $became['number']);
			$this->setRedirect(KLink::getRoute($document->getDocumentLink(), false));
			$this->redirect();
			return false;
		}

		// 5. Only somebody who may order this cart straight away checks out - the summary's figures too.
		if ($this->refuseDirectOrder($cartId, $partyId)) {
			return false;
		}

		$ctx = new stdClass();
		$ctx->cartId = (int) $cartId;
		$ctx->quoteId = 0;
		$ctx->quote = null;
		$ctx->partyId = (int) $partyId;
		$ctx->isGuest = $isGuest;
		return $ctx;
	}

	/**
	 * The gate of a quote's checkout ("Accept and check out" on the quote page, the e-mail's link, an assistant's
	 * checkoutUrl): a quote the person may see and may accept now - Commerce2QuoteService::getAcceptBlocker() (prices
	 * released, not expired, not ordered yet, the group may order) and ConfigboxCommerce2Partner's order permission.
	 * A pending approval is decided on the quote page. Anything else goes back to the quote page with the reason.
	 *
	 * @param int $quoteId
	 * @param int $partyId
	 * @return object|false {cartId: 0, quoteId, partyId, quote}
	 */
	protected function guardQuote($quoteId, $partyId) {

		$quote = KenedoModel::getModel('ConfigboxModelQuote')->getQuoteForParty((int) $quoteId, (int) $partyId);

		if (!$quote) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_QUOTE_NOT_YOURS'), 'error');
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return false;
		}

		// Ordered already, by this checkout's payment or otherwise: the order it became
		if (!empty($quote->converted_order_id)) {
			$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', (int) $quote->converted_order_id), false));
			$this->redirect();
			return false;
		}

		$blocker = Commerce2QuoteService::getAcceptBlocker($quote);
		if ($blocker === '') {
			$blocker = ConfigboxCommerce2Partner::getPermissionOrderBlocker((int) $partyId);
		}
		if ($blocker === '' && (string) $quote->approval_status === ConfigboxCommerce2Mandate::APPROVAL_PENDING) {
			$blocker = KText::_('COMMERCE2_APPROVAL_ALREADY_WAITING', 'This order is already waiting for an approval.');
		}

		if ($blocker !== '') {
			KenedoPlatform::p()->sendSystemMessage($blocker, 'error');
			$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', (int) $quoteId), false));
			$this->redirect();
			return false;
		}

		$ctx = new stdClass();
		$ctx->cartId = 0;
		$ctx->quoteId = (int) $quoteId;
		$ctx->quote = $quote;
		$ctx->partyId = (int) $partyId;
		$ctx->isGuest = false;
		return $ctx;
	}

	/**
	 * Place the order: re-validate all posted state server-side, then freeze the cart into a cbx_order and
	 * redirect to the order confirmation page. On any validation failure, send a friendly message and redirect
	 * back to the checkout so the buyer can fix it.
	 */
	function placeOrder() {

		$ctx = $this->guard();
		if ($ctx === false) { return; }

		// Paid in another window, and nobody has told us yet: that order, not a second one
		if ($this->redirectToPaidOrder($ctx)) { return; }

		if ($ctx->quoteId) {
			$this->placeQuoteOrder($ctx);
			return;
		}

		if ($this->refuseCheckoutIssues($ctx)) { return; }

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');

		// 1. Empty-cart re-check (a cart emptied in another tab mid-checkout must not produce an empty order).
		$cart = $cartModel->getCartDetails($ctx->cartId);
		if (!$cart || empty($cart->positions)) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_CHECKOUT_CART_EMPTY'), 'error');
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return;
		}

		// 2./3. The addresses - billing is a hard requirement for a real order (see getAddressChoice()). A new
		//       address typed at checkout must be complete; it is stored only once the order can be placed.
		try {
			list($billing, $shipping) = self::getAddressChoice($ctx->partyId);
		}
		catch (KenedoValidationException $e) {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
			$this->redirectToCheckout($ctx->cartId);
			return;
		}
		if (!$billing) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_CHECKOUT_BILLING_REQUIRED'), 'error');
			$this->redirectToCheckout($ctx->cartId);
			return;
		}
		foreach (array($billing, $shipping) as $address) {
			$addressIssues = is_array($address) ? self::getNewAddressIssues($address) : self::getSavedAddressIssues((int) $address);
			if ($addressIssues && is_array($address)) {
				// A new address: each message at its field (the delivery's fields, unless the billing address is another one)
				$prefix = (KRequest::getInt('shipping_address_new') === 1 && $address === $shipping) ? 'ship_' : 'bill_';
				$this->refuseFields($ctx->cartId, self::getFieldIssues($addressIssues, $prefix));
				return;
			}
			if ($addressIssues) {
				// A saved address has no field on the page: the notice above the form's button
				$this->refuseFields($ctx->cartId, array(array('field' => '', 'message' => self::getNewAddressRefusal($addressIssues))));
				return;
			}
		}

		// "I'm buying as" (ConfigboxBuyerType): required where it is asked; "a company" needs its name
		$buyer = ConfigboxBuyerType::resolve($ctx->isGuest ? 0 : (int) $ctx->partyId, ConfigboxBuyerType::getPosted(), 'checkout');
		$buyerIssues = ConfigboxBuyerType::getIssues($buyer);
		if ($buyerIssues) {
			$this->refuseFields($ctx->cartId, $buyerIssues);
			return;
		}

		// 3a. The delivery method, where the store offers them in the checkout (Rovexo\CbxCore\Sales\Delivery). The page
		//     is never trusted: the options are asked again for the address and the cart as they are now, and the posted
		//     choice has to be one of them. What is wrong is said at the Delivery section; nothing is made or charged.
		$delivery = null;
		$deliveryOn = Cbx::get(DeliveryMethods::class)->isEnabled();
		if ($deliveryOn) {
			try {
				$delivery = $this->chooseDelivery($ctx, $cart, $billing, $shipping, $buyer);
			}
			catch (DeliveryChoiceRefused $e) {
				$this->refuseFields($ctx->cartId, array(array('field' => 'delivery_option', 'message' => self::getDeliveryRefusal($e))));
				return;
			}
			catch (KenedoValidationException $e) {
				// A store's observer refused the choice (onCbxDeliveryChosen)
				$this->refuseFields($ctx->cartId, array(array('field' => 'delivery_option', 'message' => $e->getMessage())));
				return;
			}
		}

		// The order's e-mails need an address: an account without one gave it in the field, a visitor with their details
		if ($ctx->isGuest) {
			$guestDetails = ConfigboxGuestAccount::getPosted();
			$guestIssues = ConfigboxGuestAccount::getIssues($guestDetails);
			if ($guestIssues) {
				$this->refuseFields($ctx->cartId, self::getFieldIssues($guestIssues));
				return;
			}
		}
		elseif ($this->takeContactEmail($ctx->partyId) === false) {
			$this->redirectToCheckout($ctx->cartId);
			return;
		}

		// 4. Payment provider — must be an enabled (published + installed + configured) cbx_payment_provider row.
		//    Somebody who orders on account (a sales partner; a company whose group says so) chooses none: the
		//    order is placed at once and invoiced (ConfigboxBuyingOptions::ordersOnAccount()).
		$onAccount = ConfigboxBuyingOptions::ordersOnAccount($ctx->partyId, $cart);
		$providerModel = KenedoModel::getModel('ConfigboxModelPaymentProvider');
		$providerRow = $onAccount ? null : $providerModel->getEnabledProvider(KRequest::getInt('payment_provider_id'));
		if (!$providerRow && !$onAccount) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_CHECKOUT_PAYMENT_REQUIRED'), 'error');
			$this->redirectToCheckout($ctx->cartId);
			return;
		}

		// 4'. The store's texts accepted (the box in the review, where the store asks for it - never trusted to the page)
		if (ConfigboxLegalAcceptance::isMissingInRequest()) {
			KenedoPlatform::p()->sendSystemMessage(ConfigboxLegalAcceptance::getRefusal(), 'error');
			$this->redirectToCheckout($ctx->cartId);
			return;
		}

		// 4''. The customer agreed to the total the page showed. Another one by now (the store changed a price, the cart
		//      changed in another window): nothing is ordered, the page shows the new total and says so
		$newTotal = $this->getChangedTotal($ctx, $billing, $shipping);
		if ($newTotal !== '') {
			KenedoPlatform::p()->sendSystemMessage(sprintf(KText::_('CBX_DELIVERY_PRESS_AGAIN_TOTAL', 'Your total is now %s. Please check it and press the button again.'), $newTotal), 'error');
			$this->redirectToCheckout($ctx->cartId);
			return;
		}

		// 4a. Everything else is checked: a visitor's account, and this browser signed in to it
		if ($ctx->isGuest) {
			try {
				$ctx->partyId = ConfigboxGuestAccount::create($guestDetails, ConfigboxGuestAccount::PURPOSE_ORDER);
			}
			catch (KenedoValidationException $e) {
				KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
				$this->redirectToCheckout($ctx->cartId);
				return;
			}
			catch (Exception $e) {
				KLog::log('The account of a visitor at the checkout failed: '.$e->getMessage(), 'error');
				KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_GUEST_ACCOUNT_FAILED', 'Your details could not be saved just now. Please try again in a moment.'), 'error');
				$this->redirectToCheckout($ctx->cartId);
				return;
			}
		}

		// 4b. "I'm buying as" is kept on the customer now, before the order is placed: it is their latest answer and
		//     starts their next checkout and quote request even if this order does not go through (the payment fails,
		//     a step below refuses). The order freezes its own copy ($spec->buyer). A store's observer may refuse it
		//     (onConfigboxBuyerTypeBeforeStore) - with its own message, not the address's.
		try {
			ConfigboxBuyerType::storeForParty((int) $ctx->partyId, $buyer, 'checkout');
		}
		catch (KenedoValidationException $e) {
			KenedoPlatform::p()->sendSystemMessage(ConfigboxBuyerType::getRefusalMessage($e), 'error');
			$this->redirectToCheckout($ctx->cartId);
			return;
		}

		// 4c. A new address goes into the buyer's address book (one row where it is both billing and delivery)
		try {
			$billingId = self::storeNewAddress($billing, $ctx->partyId);
			$shippingId = ($shipping === $billing) ? $billingId : self::storeNewAddress($shipping, $ctx->partyId);
			// A company's name and VAT ID go onto the billing address
			ConfigboxBuyerType::copyToAddress((int) $billingId, $buyer);
		}
		catch (KenedoValidationException $e) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_CHECKOUT_NEW_ADDRESS_INCOMPLETE', 'Please enter the new address in full: street and number, postal code, city and country.'), 'error');
			$this->redirectToCheckout($ctx->cartId);
			return;
		}
		catch (Exception $e) {
			KLog::log('Commerce 2 checkout could not store a new address: '.$e->getMessage(), 'error');
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_ADDRESS_SAVE_FAILED'), 'error');
			$this->redirectToCheckout($ctx->cartId);
			return;
		}

		// 5. Freeze the cart into an order (self checkout: author == customer). A method that does not pay online
		//    (invoice, bank transfer) places the order now, pending/unpaid. A method that pays online gets a
		//    PROVISIONAL order: invisible, no number, the cart left open - it becomes the order once the payment
		//    succeeded (ConfigboxCommerce2Provisional). Above the buyer's company limit it is a quote that waits
		//    for an approval instead (ConfigboxCommerce2DirectOrder::place()), as accepting a quote would be.
		$spec = new stdClass();
		$spec->cartId = $ctx->cartId;
		$spec->targetType = 'order';
		$spec->authorPartyId = $ctx->partyId;
		$spec->customerPartyId = $ctx->partyId;
		$spec->billingAddressId = (int) $billingId;
		$spec->shippingAddressId = (int) $shippingId;
		$spec->createdByPartyId = $ctx->partyId;
		$spec->source = 'native';
		// Who buys, frozen on the order (ConfigboxBuyerType) - a store's observer below can change it
		$spec->buyer = $buyer;
		$spec->buyerSource = $buyer->fixed ? $buyer->source : 'checkout';
		// The delivery the buyer chose, checked above; the freeze writes it as a line of the order. Not set while the
		// store offers no delivery methods: the order is as it always was.
		if ($deliveryOn) {
			$spec->delivery = $delivery ?: false;
		}

		$paysOnline = !$onAccount && ConfigboxCommerce2Provisional::paysOnline($providerRow);

		try {
			// A store steps in here: changes the spec, or refuses with a KenedoValidationException (its message is
			// shown). $providerRow is null for an order on account.
			KenedoObserver::triggerEvent('onConfigboxCommerceBeforePlaceOrder', array(&$spec, $providerRow, $paysOnline));

			$orderId = $paysOnline ? $this->freezeForPayment($spec) : ConfigboxCommerce2DirectOrder::place($spec);
		}
		catch (ConfigboxCommerceAlreadyOrdered $e) {
			// Asked for twice (two windows, a repeated click): the document that is there
			$this->setRedirect(KLink::getRoute($e->getDocumentLink(), false));
			$this->redirect();
			return;
		}
		catch (ConfigboxCommerce2ApprovalRequired $e) {
			// Not a refusal: the order waits as a quote, and the approvers know. Payment follows the approval. What was
			// accepted goes with the quote, and on to the order it becomes (ConfigboxLegalAcceptance::copyToOrder()).
			$this->recordAcceptance('quote', (int) $e->quoteId, $ctx->partyId, $this->getCartMadeToSpec($cart));
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'notice');
			$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $e->quoteId), false));
			$this->redirect();
			return;
		}
		catch (KenedoValidationException $e) {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
			$this->redirectToCheckout($ctx->cartId);
			return;
		}
		catch (Exception $e) {
			KLog::log('Commerce 2 checkout freeze failed: '.$e->getMessage(), 'error');
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_FREEZE_FAILED'), 'error');
			$this->redirectToCheckout($ctx->cartId);
			return;
		}

		// 6. Start the payment through the chosen provider, then act on the result.
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_order` WHERE `id` = ".(int) $orderId);
		$order = $db->loadObject();

		ConfigboxTracking::rememberVisitor('order', (int) $orderId);
		ConfigboxBuyingOptions::recordOnAccount((int) $orderId, $onAccount);
		$this->recordAcceptance('order', (int) $orderId, $ctx->partyId, $this->getCartMadeToSpec($cart));

		if (!$paysOnline) {
			ConfigboxCommerce2Provisional::withdrawOthers((int) $orderId, $ctx->cartId, $ctx->partyId);
			KenedoObserver::triggerEvent('onConfigboxCommerceOrderPlaced', array((int) $orderId, $onAccount ? 'on_account' : 'offline'));
		}

		// On account: no payment now. The order page shows it unpaid with the amount due (and Pay now where a card
		// method is offered); the order page says thank you itself (placed=1)
		if ($onAccount) {
			$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $orderId, '', array('placed' => 1)), false));
			$this->redirect();
			return;
		}

		$result = Commerce2PaymentService::startPayment($providerRow, $order, $this->paymentUrls($orderId, $order));

		$this->handlePaymentResult($result, $orderId);
	}

	/**
	 * Compares the total the page showed (the form's shown_total, ConfigboxViewCommerce2Checkout::getShownTotal()) with
	 * the total now, worked out as summary() does for the page.
	 *
	 * @param object    $ctx      guard()
	 * @param int|array $billing  getAddressChoice()
	 * @param int|array $shipping
	 * @return string The new total as the page writes it; '' for the same one, and where the form has no such field (a
	 *                store's own template, a program)
	 */
	protected function getChangedTotal($ctx, $billing, $shipping) {

		$shown = trim(KRequest::getString('shown_total', ''));
		if ($shown === '') {
			return '';
		}

		$view = KenedoView::getView('ConfigboxViewCommerce2Checkout');
		$view->prepareBuyerType($ctx->isGuest ? 0 : (int) $ctx->partyId, ConfigboxBuyerType::getPosted());
		$view->prepareSummaryVars($ctx->cartId, $ctx->partyId, $billing, $shipping);

		return ($view->getShownTotal() === $shown) ? '' : $view->formatPrice($view->figures->gross);
	}

	/**
	 * The delivery an order is placed with: the posted choice (delivery_option), checked against the options for the
	 * delivery address, the cart and the buyer as they are now (DeliveryMethods::choose()).
	 *
	 * @param object    $ctx      guard()
	 * @param object    $cart     ConfigboxModelCart::getCartDetails()
	 * @param int|array $billing  getAddressChoice()
	 * @param int|array $shipping
	 * @param object    $buyer    ConfigboxBuyerType::resolve()
	 * @return \Rovexo\CbxCore\Sales\Delivery\DeliveryOption|null
	 * @throws DeliveryChoiceRefused
	 * @throws KenedoValidationException A store's observer refused it
	 */
	protected function chooseDelivery($ctx, $cart, $billing, $shipping, $buyer) {

		// The context as the page's summary has it: the same tax treatment, the same address
		$view = KenedoView::getView('ConfigboxViewCommerce2Checkout');
		$view->buyer = $buyer;
		$view->cart = $cart;
		$view->hasItems = true;
		$view->prepareSummaryVars($ctx->cartId, $ctx->isGuest ? 0 : (int) $ctx->partyId, $billing, $shipping);

		return Cbx::get(DeliveryMethods::class)->choose($view->deliveryOffer->context, trim(KRequest::getString('delivery_option', '')));
	}

	/**
	 * What the Delivery section says when an order cannot be placed with the choice it came with.
	 *
	 * @param DeliveryChoiceRefused $refusal
	 * @return string
	 */
	protected static function getDeliveryRefusal($refusal) {

		$offer = $refusal->offer;
		$country = ($offer->context->countryName !== '') ? $offer->context->countryName : KText::_('CBX_DELIVERY_THIS_ADDRESS', 'this address');

		switch ($refusal->reason) {
			case DeliveryChoiceRefused::NO_METHOD:
				return sprintf(KText::_('CBX_DELIVERY_NONE_TITLE', 'We can\'t offer delivery to %s online.'), $country);
			case DeliveryChoiceRefused::GONE:
				return sprintf(KText::_('CBX_DELIVERY_GONE', '%1$s isn\'t offered for %2$s.'), trim(KRequest::getString('delivery_option_title', '')) ?: KText::_('CBX_DELIVERY_THE_METHOD', 'The delivery method you chose'), $country);
			case DeliveryChoiceRefused::NO_ADDRESS:
				return KText::_('CBX_DELIVERY_ENTER_ADDRESS', 'Enter your delivery address to see delivery options.');
			default:
				return KText::_('CBX_DELIVERY_CHOOSE', 'Choose how you want your order delivered.');
		}
	}

	/**
	 * Place the order of a quote accepted in the checkout. Its lines and prices are the quote's (no repricing); the
	 * addresses chosen here go onto the order, the quote keeps its own. The same rules as any order:
	 *  - on account (ConfigboxBuyingOptions::ordersOnAccount() for the person accepting - for a sales partner's quote
	 *    accepted by its customer, the customer's group decides) or a method that does not pay online: the quote is
	 *    accepted now (Commerce2QuoteService::accept()) and the order page opens;
	 *  - a method that pays online: Commerce2QuoteService::acceptForPayment() makes a copy that waits for the payment,
	 *    and the quote stays open until the payment went through. A cancelled payment comes back here, the quote as it
	 *    was.
	 * Above the person's order limit the quote waits for an approval (unless it was approved already - that counts).
	 *
	 * @param object $ctx guardQuote()
	 */
	/**
	 * The address the order's e-mails go to. The person who places the order hears of it (Commerce2OrderMail) at their
	 * own address (ConfigboxCommerce2Party::getContactEmail()); where they have one the page only shows it and a posted
	 * contact_email is ignored. An account without one typed it: it is checked here and kept on the person, so this
	 * order's mails and the next ones use it.
	 *
	 * @param int $partyId
	 * @return bool false when an address is needed and the one posted is missing or not valid (a message is set)
	 */
	protected function takeContactEmail($partyId) {

		if (ConfigboxCommerce2Party::getContactEmail($partyId) !== '') {
			return true;
		}

		$email = trim(KRequest::getString('contact_email', ''));
		if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			KenedoPlatform::p()->sendSystemMessage($email === ''
				? KText::_('COMMERCE2_FIELD_EMAIL_MISSING', 'Enter your e-mail address.')
				: KText::_('COMMERCE2_FIELD_EMAIL_INVALID', 'Enter a valid e-mail address, like name@example.com.'), 'error');
			return false;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_party` SET `email` = :email WHERE `id` = :id AND (`email` IS NULL OR `email` = '')", array('email' => $email, 'id' => (int) $partyId));
		$db->query();
		return true;
	}

	protected function placeQuoteOrder($ctx) {

		$quote = $ctx->quote;

		try {
			list($billing, $shipping) = self::getAddressChoice($ctx->partyId, (int) $quote->customer_party_id);
		}
		catch (KenedoValidationException $e) {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
			$this->redirectToQuoteCheckout($ctx->quoteId);
			return;
		}
		if (!$billing) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_CHECKOUT_BILLING_REQUIRED'), 'error');
			$this->redirectToQuoteCheckout($ctx->quoteId);
			return;
		}
		foreach (array($billing, $shipping) as $address) {
			$addressIssues = is_array($address) ? self::getNewAddressIssues($address) : self::getSavedAddressIssues((int) $address);
			if ($addressIssues) {
				ConfigboxGuestAccount::keepIssues(array(array('field' => '', 'message' => self::getNewAddressRefusal($addressIssues))));
				$this->redirectToQuoteCheckout($ctx->quoteId);
				return;
			}
		}

		if ($this->takeContactEmail($ctx->partyId) === false) {
			$this->redirectToQuoteCheckout($ctx->quoteId);
			return;
		}

		if (ConfigboxLegalAcceptance::isMissingInRequest()) {
			KenedoPlatform::p()->sendSystemMessage(ConfigboxLegalAcceptance::getRefusal(), 'error');
			$this->redirectToQuoteCheckout($ctx->quoteId);
			return;
		}

		$onAccount = ConfigboxBuyingOptions::ordersOnAccount($ctx->partyId, null);
		$providerRow = $onAccount ? null : KenedoModel::getModel('ConfigboxModelPaymentProvider')->getEnabledProvider(KRequest::getInt('payment_provider_id'));
		if (!$providerRow && !$onAccount) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_CHECKOUT_PAYMENT_REQUIRED'), 'error');
			$this->redirectToQuoteCheckout($ctx->quoteId);
			return;
		}

		// A quote that names an address was taxed for it: an address that taxes it differently would change its
		// figures, so it is refused. A quote that names none was taxed provisionally (by the account of whoever raised
		// it); its tax follows the address chosen here - VAT follows the destination - while its net prices and
		// discount stay (retaxed on the order below, previewed in summary()).
		$namesAddress = Commerce2QuoteService::namesAddress($quote);
		$treatment = Commerce2QuoteService::treatmentForAddresses($quote, $billing, $shipping);
		if ($namesAddress && Commerce2FreezeService::needsRetax('quote', $ctx->quoteId, $treatment) && !Commerce2QuoteService::isQuotedAddress($quote, $billing, $shipping)) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_QUOTE_CHECKOUT_TAXED_DIFFERENTLY', 'This address is taxed differently from the quote, so its prices would change. Choose another address, or copy the quote into a new quote.'), 'error');
			$this->redirectToQuoteCheckout($ctx->quoteId);
			return;
		}

		try {
			$billingId = self::storeNewAddress($billing, $ctx->partyId);
			$shippingId = ($shipping === $billing) ? $billingId : self::storeNewAddress($shipping, $ctx->partyId);
		}
		catch (Exception $e) {
			KLog::log('Commerce 2 quote checkout could not store a new address: '.$e->getMessage(), 'error');
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_CHECKOUT_NEW_ADDRESS_INCOMPLETE', 'Please enter the new address in full: street and number, postal code, city and country.'), 'error');
			$this->redirectToQuoteCheckout($ctx->quoteId);
			return;
		}

		$paysOnline = !$onAccount && ConfigboxCommerce2Provisional::paysOnline($providerRow);

		// For a store's observer: a quote's checkout carries quoteId (no cartId)
		$spec = new stdClass();
		$spec->quoteId = $ctx->quoteId;
		$spec->targetType = 'order';
		$spec->authorPartyId = $ctx->partyId;
		$spec->customerPartyId = (int) $quote->customer_party_id;
		$spec->billingAddressId = (int) $billingId;
		$spec->shippingAddressId = (int) ($shippingId ?: $billingId);
		$spec->createdByPartyId = $ctx->partyId;
		$spec->source = 'native';

		try {
			KenedoObserver::triggerEvent('onConfigboxCommerceBeforePlaceOrder', array(&$spec, $providerRow, $paysOnline));

			// A quote that names no address is taxed for the one chosen as it becomes the order
			$orderTreatment = $namesAddress ? null : $treatment;
			$orderId = $paysOnline
				? Commerce2QuoteService::acceptForPayment($ctx->quoteId, $ctx->partyId, false, $orderTreatment)
				: Commerce2QuoteService::accept($ctx->quoteId, $ctx->partyId, null, false, false, $orderTreatment);
		}
		catch (ConfigboxCommerceAlreadyOrdered $e) {
			// Asked for twice (two windows, a repeated click): the document that is there
			$this->setRedirect(KLink::getRoute($e->getDocumentLink(), false));
			$this->redirect();
			return;
		}
		catch (ConfigboxCommerce2ApprovalRequired $e) {
			$this->recordAcceptance('quote', (int) $ctx->quoteId, $ctx->partyId, $this->getQuoteMadeToSpec($ctx->quoteId));
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'notice');
			$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $ctx->quoteId), false));
			$this->redirect();
			return;
		}
		catch (KenedoValidationException $e) {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
			$this->redirectToQuoteCheckout($ctx->quoteId);
			return;
		}
		catch (Exception $e) {
			KLog::log('Commerce 2 quote checkout failed: '.$e->getMessage(), 'error');
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_ACCEPT_FAILED'), 'error');
			$this->redirectToQuoteCheckout($ctx->quoteId);
			return;
		}

		$orderId = (int) $orderId;

		// The addresses chosen here are the order's; the quote keeps its own. Who buys is the quote's (no switch at acceptance)
		self::applyAddresses($orderId, (int) $billingId, (int) ($shippingId ?: $billingId), ConfigboxBuyerType::forQuote($quote));

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_order` WHERE `id` = ".$orderId);
		$order = $db->loadObject();

		// A quote without an address: the order is taxed for the address chosen (net prices and discount as quoted).
		// convert() did it; an order an approver's own acceptance made (Mandate::decide()) is taxed here, before any payment.
		if (!$namesAddress && Commerce2QuoteService::retaxForAddress('order', $orderId, Commerce2FreezeService::documentTreatment(new stdClass(), $order))) {
			$db->setQuery("SELECT * FROM `#__cbx_order` WHERE `id` = ".$orderId);
			$order = $db->loadObject();
		}

		ConfigboxTracking::rememberVisitor('order', $orderId);
		ConfigboxBuyingOptions::recordOnAccount($orderId, $onAccount);
		$this->recordAcceptance('order', $orderId, $ctx->partyId, $this->getQuoteMadeToSpec($ctx->quoteId));

		// Made already (on account, a method that does not pay online, or an approver's own acceptance)
		if (!ConfigboxCommerce2Provisional::isProvisional($order)) {
			ConfigboxCommerce2Provisional::withdrawOthers($orderId, 0, $ctx->partyId, $ctx->quoteId);
			KenedoObserver::triggerEvent('onConfigboxCommerceOrderPlaced', array($orderId, $onAccount ? 'on_account' : 'offline'));
			if ($onAccount || !$providerRow) {
				$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $orderId, '', array('placed' => 1)), false));
				$this->redirect();
				return;
			}
		}

		$result = Commerce2PaymentService::startPayment($providerRow, $order, $this->paymentUrls($orderId, $order));

		$this->handlePaymentResult($result, $orderId);
	}

	/**
	 * What the customer accepted with this order (ConfigboxLegalAcceptance): the box ticked (where the store asks for
	 * it) and the version of the texts, and the products the review said are made to their specification. A failure
	 * here is logged, never in the customer's way - the order is placed.
	 *
	 * @param string $docType order | quote (an order that waits for an approval)
	 * @param int    $docId
	 * @param int    $partyId
	 * @param int[]  $madeToSpecProductIds
	 */
	protected function recordAcceptance($docType, $docId, $partyId, array $madeToSpecProductIds) {
		try {
			// The review told consumers only about products made to their specification (a business has no right of withdrawal)
			if ($docType === 'order' && $madeToSpecProductIds) {
				$order = ConfigboxCommerce2OrderMail::getOrder((int) $docId);
				if ($order && !ConfigboxWithdrawal::isConsumerOrder($order)) {
					$madeToSpecProductIds = array();
				}
			}
			ConfigboxLegalAcceptance::record($docType, (int) $docId, (int) $partyId, ConfigboxLegalAcceptance::CHANNEL_STOREFRONT,
				ConfigboxLegalAcceptance::isAcceptedInRequest(), $madeToSpecProductIds);
		}
		catch (Exception $e) {
			KLog::log('The acceptance of the legal texts for '.$docType.' '.(int) $docId.' could not be recorded: '.$e->getMessage(), 'error');
		}
	}

	/**
	 * @param object $cart ConfigboxModelCart::getCartDetails()
	 * @return int[] Its products made to the customer's specification - those the review named
	 */
	protected function getCartMadeToSpec($cart) {
		$productIds = array();
		foreach ((array) $cart->positions as $position) {
			$productIds[] = (int) $position->prod_id;
		}
		return ConfigboxWithdrawal::filterMadeToSpec($productIds);
	}

	/**
	 * @param int $quoteId
	 * @return int[] The quote's products made to the customer's specification
	 */
	protected function getQuoteMadeToSpec($quoteId) {
		$productIds = array();
		foreach (KenedoModel::getModel('ConfigboxModelQuote')->getQuoteLines((int) $quoteId) as $line) {
			$productIds[] = (int) $line->product_id;
		}
		return ConfigboxWithdrawal::filterMadeToSpec($productIds);
	}

	/**
	 * The addresses chosen in a quote's checkout, on the order made from it (ids and snapshots). The quote's tax
	 * holds for them (placeQuoteOrder() checked it).
	 *
	 * @param int         $orderId
	 * @param int         $billingId
	 * @param int         $shippingId
	 * @param object|null $buyer The quote's buyer type (ConfigboxBuyerType::forQuote()): a company's name and VAT ID on the
	 *                           billing snapshot, a private person's snapshots without a VAT ID
	 */
	protected static function applyAddresses($orderId, $billingId, $shippingId, $buyer = null) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_order` SET `billing_address_id` = :billing_id, `shipping_address_id` = :shipping_id,
			`billing_address_snapshot` = :billing, `shipping_address_snapshot` = :shipping WHERE `id` = :id",
			array(
				'billing_id'  => $billingId ?: null,
				'shipping_id' => $shippingId ?: null,
				'billing'     => ConfigboxBuyerType::applyToSnapshot(Commerce2FreezeService::addressSnapshot($billingId), $buyer, true),
				'shipping'    => ConfigboxBuyerType::applyToSnapshot(Commerce2FreezeService::addressSnapshot($shippingId), $buyer, false),
				'id'          => (int) $orderId,
			));
		$db->query();
		ConfigboxCommerceTouch::order((int) $orderId);
	}

	/**
	 * The provisional order an online payment pays for (ConfigboxCommerce2Provisional). A buyer with an order limit
	 * whom this order takes above it goes the approval's way instead: the provisional order is dropped (no payment
	 * was started for it) and ConfigboxCommerce2DirectOrder::place() parks a quote - payment follows the approval.
	 *
	 * @param object $spec Commerce2FreezeService::freeze()'s spec
	 * @return int The order id
	 * @throws ConfigboxCommerce2ApprovalRequired above the limit
	 * @throws Exception
	 */
	protected function freezeForPayment($spec) {

		$spec->provisional = true;
		$orderId = (int) Commerce2FreezeService::freeze($spec);

		$mandate = ConfigboxCommerce2Mandate::getMandate((int) $spec->authorPartyId, true);
		if ($mandate['perOrder'] === null && $mandate['perMonth'] === null && $mandate['connectionPerMonth'] === null) {
			return $orderId;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_order` WHERE `id` = ".$orderId);
		$order = $db->loadObject();

		if (!ConfigboxCommerce2Mandate::getExcess((int) $spec->authorPartyId, ConfigboxDocumentCurrency::toBase($order->total_net, $order), true)) {
			return $orderId;
		}

		ConfigboxCommerce2Provisional::discard($orderId);
		$spec->provisional = false;

		return (int) ConfigboxCommerce2DirectOrder::place($spec);
	}

	/**
	 * The billing and delivery address the posted checkout form chooses, as the order will get them - the one
	 * place placeOrder() and summary() read them, so the summary is priced for the addresses the order gets.
	 * Each is a saved address of the party (its id) or a new address typed into the form (its fields - not
	 * checked and not stored here: summary() prices it as it stands, placeOrder() checks and stores it).
	 *
	 *  - Delivery: with shipping_address_new=1 the new address (fields ship_*), else the chosen saved address
	 *    (shipping_address_id): the person's own or their company's.
	 *  - Billing: with "Same as shipping" ticked (same_as_billing) the delivery address; otherwise with
	 *    billing_address_new=1 the new address (fields bill_*), else the chosen saved one.
	 *  - Without a delivery address, the billing address is delivered to.
	 *
	 * The form says which one is meant (the *_address_new switches the page's script keeps in step with "Add a
	 * new address"): a saved address stays chosen in the form while one is typed, and fields of a closed
	 * "Add a new address" are posted too.
	 *
	 * @param int $partyId
	 * @param int $customerPartyId A quote's customer (a quote's checkout): their own addresses may be chosen too
	 * @return array [billing, shipping]: each an address id, a new address's fields (array), or 0 for none
	 * @throws KenedoValidationException when a chosen saved address is not one the person may use
	 *                                   (Commerce2QuoteService::usableAddressId())
	 */
	public static function getAddressChoice($partyId, $customerPartyId = 0) {

		// A quote's checkout: a sales partner ordering its customer's quote may use the customer's addresses too
		$customerPartyId = $customerPartyId ?: $partyId;
		$saved = function($name) use ($partyId, $customerPartyId) {
			return (int) Commerce2QuoteService::usableAddressId(KRequest::getInt($name), $partyId, $customerPartyId);
		};

		$shipping = (KRequest::getInt('shipping_address_new') === 1) ? self::getPostedNewAddress('ship') : $saved('shipping_address_id');

		if (KRequest::getInt('same_as_billing') === 1 && $shipping) {
			$billing = $shipping;
		}
		else {
			$billing = (KRequest::getInt('billing_address_new') === 1) ? self::getPostedNewAddress('bill') : $saved('billing_address_id');
		}

		if (!$shipping) {
			$shipping = $billing;
		}

		return array($billing, $shipping);
	}

	/**
	 * A new address as the checkout form posts it, trimmed, the country and state codes in upper case.
	 *
	 * @param string $prefix ship or bill
	 * @return array recipient_name, organization, line1, line2, postal_code, city, country_code, subdivision_code,
	 *               county_id (a county of the store's list, 0 for none), and store_fields (the store's own fields of the address, name => value)
	 */
	protected static function getPostedNewAddress($prefix) {

		$fields = array();
		foreach (array('recipient_name', 'organization', 'line1', 'line2', 'postal_code', 'city', 'country_code', 'subdivision_code') as $key) {
			$fields[$key] = trim(KRequest::getString($prefix.'_'.$key, ''));
		}
		// A visitor has told their name already (ConfigboxGuestAccount): it is the recipient's unless they name another
		if ($fields['recipient_name'] === '' && $fields['line1'] !== '') {
			$details = ConfigboxGuestAccount::getPosted();
			$fields['recipient_name'] = trim($details['guest_first_name'].' '.$details['guest_last_name']);
		}
		$fields['country_code'] = strtoupper($fields['country_code']);
		$fields['subdivision_code'] = strtoupper($fields['subdivision_code']);
		$fields['county_id'] = KRequest::getInt($prefix.'_county_id');
		$fields['store_fields'] = ConfigboxAddressStoreFields::getFromRequest(ConfigboxAddressStoreFields::FORM_CHECKOUT, $prefix.'_');

		return $fields;
	}

	/**
	 * What keeps a new address from being used: the address book's rules (street, city, country -
	 * ConfigboxStorefrontCommerceHelper::getAddressIssues()), a recipient where the account has no name
	 * (AddressRecipients), the postal code the checkout asks for, a
	 * country of the store's list and a state of that country's list (or none).
	 *
	 * @param array $fields as getPostedNewAddress() answers
	 * @return array[] field, label, message - empty when the address can be used
	 */
	public static function getNewAddressIssues(array $fields) {

		$issues = ConfigboxStorefrontCommerceHelper::getAddressIssues($fields);

		// Who it is for, where the account has no name
		$recipients = Cbx::get(AddressRecipients::class);
		if ($recipients->isMissing($fields)) {
			array_unshift($issues, array('field' => 'recipient_name', 'label' => 'Recipient', 'message' => $recipients->getFieldMessage(), 'isSentence' => true));
		}

		if ($fields['postal_code'] === '') {
			$issues[] = array('field' => 'postal_code', 'label' => 'Postal code', 'message' => KText::_('COMMERCE2_FIELD_ISSUE_REQUIRED', 'Fill in this field.'));
		}

		$countryId = ($fields['country_code'] !== '') ? (int) ConfigboxCountryHelper::getCountryIdByCountry2Code($fields['country_code']) : 0;
		if ($fields['country_code'] !== '' && !$countryId) {
			$issues[] = array('field' => 'country_code', 'label' => 'Country', 'message' => KText::_('COMMERCE2_ADDRESS_ISSUE_COUNTRY', 'Please choose the country.'));
		}

		if ($fields['subdivision_code'] !== '') {
			$lists = ConfigboxCountryHelper::getSubdivisionLists();
			$codes = isset($lists[$fields['country_code']]) ? array_column($lists[$fields['country_code']], 0) : array();
			if (!in_array($fields['subdivision_code'], $codes, true)) {
				$issues[] = array('field' => 'subdivision_code', 'label' => 'State', 'message' => KText::_('COMMERCE2_FIELD_ISSUE_REQUIRED', 'Fill in this field.'));
			}
		}

		// The county of a state the store keeps counties for: one of them, or none unless the store requires it
		$counties = ConfigboxAddressPlace::getCountyLists();
		$counties = isset($counties[$fields['subdivision_code']]) ? array_column($counties[$fields['subdivision_code']], 0) : array();
		$countyId = isset($fields['county_id']) ? (int) $fields['county_id'] : 0;
		if ($counties && !in_array($countyId, $counties, true) && ($countyId || ConfigboxAddressPlace::getCountyMode() === 'required')) {
			$issues[] = array('field' => 'county_id', 'label' => 'County', 'message' => KText::_('COMMERCE2_FIELD_ISSUE_REQUIRED', 'Fill in this field.'));
		}

		// The fields the store added to the address
		return array_merge($issues, ConfigboxAddressStoreFields::getIssues(ConfigboxAddressStoreFields::FORM_CHECKOUT, isset($fields['store_fields']) ? $fields['store_fields'] : array()));
	}

	/**
	 * What keeps a chosen saved address from being used: nobody it is for (AddressRecipients), or a required field of the store's own that it has no value for
	 * and that was left empty, or filled in wrongly, in the checkout (the part 'addressmissing').
	 *
	 * @param int $addressId
	 * @return array[] field, label, message, isStoreField or isSentence - empty when the address can be used
	 */
	protected static function getSavedAddressIssues($addressId) {

		$recipients = Cbx::get(AddressRecipients::class);
		if ($recipients->isMissingIn((int) $addressId)) {
			return array(array('field' => 'recipient_name', 'label' => 'Recipient', 'message' => $recipients->getChosenAddressMessage(), 'isSentence' => true));
		}

		return ConfigboxAddressStoreFields::getIssues(ConfigboxAddressStoreFields::FORM_CHECKOUT, ConfigboxAddressStoreFields::getMissingFromRequest($addressId));
	}

	/**
	 * What the checkout says when a new address cannot be used. The stock fields have one sentence for all of them;
	 * the store's own fields are named. A message that is a sentence of its own (isSentence) stands as it is.
	 *
	 * @param array[] $issues As getNewAddressIssues() answers
	 * @return string
	 */
	protected static function getNewAddressRefusal(array $issues) {

		$namedIssues = array_filter($issues, function($issue) { return !empty($issue['isStoreField']) || !empty($issue['isSentence']); });

		if (count($namedIssues) === count($issues) && $namedIssues) {
			return implode(' ', array_map(function($issue) { return (empty($issue['isSentence']) ? $issue['label'].': ' : '').$issue['message']; }, $namedIssues));
		}

		return KText::_('COMMERCE2_CHECKOUT_NEW_ADDRESS_INCOMPLETE', 'Please enter the new address in full: street and number, postal code, city and country.');
	}

	/**
	 * The address id the order gets: a saved one, completed with the store's own required fields it lacked
	 * (ConfigboxAddressStoreFields::fillMissing()); a new one stored in the party's address book - or, where the book holds the very same address already (the customer placed the order once and came
	 * back to the checkout), that one.
	 *
	 * @param int|array $address an address id or a new address's fields (checked with getNewAddressIssues())
	 * @param int       $partyId
	 * @return int
	 * @throws KenedoValidationException
	 */
	protected static function storeNewAddress($address, $partyId) {

		if (!is_array($address)) {
			ConfigboxAddressStoreFields::fillMissing((int) $address, ConfigboxAddressStoreFields::getMissingFromRequest((int) $address));
			return (int) $address;
		}

		$stateId = Commerce2FreezeService::stateIdForSubdivision((int) ConfigboxCountryHelper::getCountryIdByCountry2Code($address['country_code']), $address['subdivision_code']);
		$countyId = isset($address['county_id']) ? (int) $address['county_id'] : 0;

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__cbx_address`
			WHERE `party_id` = :party AND `recipient_name` = :recipient AND `organization` = :organization AND `line1` = :line1
			AND `line2` = :line2 AND `postal_code` = :postal AND `city` = :city AND `country_code` = :country AND `subdivision_code` = :state
			ORDER BY `id`", array(
				'party' => (int) $partyId, 'recipient' => $address['recipient_name'], 'organization' => $address['organization'],
				'line1' => $address['line1'], 'line2' => $address['line2'], 'postal' => $address['postal_code'], 'city' => $address['city'],
				'country' => $address['country_code'], 'state' => $address['subdivision_code'],
			));
		$sameAddresses = (array) $db->loadResultList();
		$storeFields = isset($address['store_fields']) ? $address['store_fields'] : array();
		foreach ($sameAddresses as $sameId) {
			// The same in the store's own fields too, or it is another address
			$values = $storeFields ? array_intersect_key(ConfigboxAddressStoreFields::getValues((int) $sameId), $storeFields) : array();
			if (array_map('strval', $values) !== array_map('strval', array_intersect_key($storeFields, $values))) {
				continue;
			}
			// ... and in its county, which the tax can depend on. One kept without a county gets the one chosen now.
			$keptCountyId = (int) ConfigboxStorefrontCommerceHelper::getAddressPlace((int) $sameId)['countyId'];
			if ($keptCountyId === 0 && $countyId) {
				ConfigboxStorefrontCommerceHelper::setAddressRegion((int) $sameId, $stateId, $countyId);
			}
			if ($keptCountyId === 0 || $keptCountyId === $countyId) {
				return (int) $sameId;
			}
		}

		// The state's and county's place in the store's lists goes with it, as the address book's own form keeps it
		$address['state_id'] = $stateId;
		$address['county_id'] = $countyId;

		return (int) ConfigboxStorefrontCommerceHelper::saveAddressForParty((int) $partyId, $address);
	}

	/**
	 * The checkout's order summary for the addresses now chosen in the form (XHR, output_mode=view_only):
	 * the VAT of the order depends on them (ConfigboxTaxTreatment) - a delivery outside the EU is VAT-free,
	 * so is one to a business in another EU country with its VAT ID. Answers {success, errors, messages,
	 * data: {html, gross}}: the summary's figures as the page renders them, and the total for the mobile
	 * summary toggle.
	 */
	function summary() {

		$ctx = $this->guard();
		if ($ctx === false) { return; }

		try {
			list($billing, $shipping) = self::getAddressChoice($ctx->partyId, $ctx->quote ? (int) $ctx->quote->customer_party_id : 0);
		}
		catch (KenedoValidationException $e) {
			// The page keeps the figures it shows; placing the order says why
			$this->sendJsonResponse(array('success' => false, 'errors' => array($e->getMessage()), 'messages' => array(), 'data' => array()));
			return;
		}

		$view = KenedoView::getView('ConfigboxViewCommerce2Checkout');
		// The cart-exit screen's lines have their picture and main selections
		$view->showLineDetails = (KRequest::getInt('line_details') === 1);
		// The quote request's summary: nothing about delivery is asked or added
		$view->deliveryForQuote = (KRequest::getString('delivery_for') === 'quote');
		// "I'm buying as" as the page has it now: the prices, the tax and the texts follow it
		$view->quote = $ctx->quoteId ? $ctx->quote : null;
		$view->prepareBuyerType($ctx->isGuest ? 0 : (int) $ctx->partyId, ConfigboxBuyerType::getPosted());
		if ($ctx->quoteId) {
			// A quote's figures are fixed - except the tax of a quote that names no address, which follows the one chosen
			$view->prepareQuoteSummaryVars($ctx->quote, $billing, $shipping);
		}
		else {
			$view->prepareSummaryVars($ctx->cartId, $ctx->partyId, $billing, $shipping);
		}
		// The delivery line under the totals; whether the buyer is a consumer (the review shows the withdrawal policy and the
		// made-to-spec notice to consumers only - the page's script follows `consumer`)
		$view->prepareLegalVars();
		$view->prepareConsumer($billing, (int) $ctx->partyId);

		// The Delivery section for the address, the buyer and the choice as they are now - only where the store offers
		// delivery methods (the answer is as it was otherwise)
		$delivery = $view->getDeliveryAnswer();

		$this->sendJsonResponse(array(
			'success'  => true,
			'errors'   => array(),
			'messages' => array(),
			'data'     => ($delivery ? array('delivery' => $delivery) : array()) + array(
				'html'     => $view->getViewOutput('summary'),
				'gross'    => $view->formatPrice($view->figures->gross),
				// The review's line prices, net or with VAT as the summary now shows them
				'linePrices' => $view->getLinePrices(),
				'consumer' => (bool) $view->isConsumer,
				// "I'm buying as": the type that holds, the VAT ID's notice (part commerce2buyertype/vatnotice), the
				// summary's reserved line
				'buyerType'      => $view->buyer ? (string) $view->buyer->type : '',
				'buyerVatNotice' => $view->getBuyerTypeHtml('vatnotice'),
				'priceNote'      => $view->priceNote,
			),
		));
	}

	/**
	 * The check of a visitor's details before the form is sent (configbox/guestdetails, XHR): the message shows at the
	 * field, the page stays. For the checkout and the quote request alike. Nothing is made or kept; sending the form
	 * checks again. Answers {success, errors, messages, data: {issues: {field: {code, message}}}}.
	 */
	function checkGuestDetails() {

		if (ConfigboxCommerce2Settings::isEnabled() == false || KenedoPlatform::p()->isLoggedIn()) {
			$this->sendJsonResponse(array('success' => true, 'errors' => array(), 'messages' => array(), 'data' => array('issues' => new stdClass())));
			return;
		}

		$limit = ConfigboxRateLimitHelper::hit('guest_check');
		$issues = $limit['allowed']
			? ConfigboxGuestAccount::getIssues(ConfigboxGuestAccount::getPosted())
			: array('guest_email' => array('code' => 'TOO_MANY', 'message' => KText::_('COMMERCE2_GUEST_TOO_MANY', 'Too many attempts. Please try again later, or sign in.')));

		$this->sendJsonResponse(array('success' => true, 'errors' => array(), 'messages' => array(), 'data' => array('issues' => (object) $issues)));
	}

	/**
	 * Turn a provider's Commerce2PaymentResult into the right response:
	 *  - complete / display  → confirmation page (offline instructions render from the ledger there).
	 *  - redirect            → send the browser to the provider-hosted page.
	 *  - embedded / action_required → the payment bridge view, which mounts the provider's client flow
	 *    (on-page card fields, a 3DS/challenge window, a wallet sheet, …).
	 *  - failed              → back to the checkout with the message.
	 */
	protected function handlePaymentResult($result, $orderId) {

		switch ($result->action) {

			case Commerce2PaymentResult::ACTION_REDIRECT:
				$this->setRedirect($result->redirectUrl);
				$this->redirect();
				return;

			case Commerce2PaymentResult::ACTION_EMBEDDED:
			case Commerce2PaymentResult::ACTION_ACTION_REQUIRED:
				// Hand off to the bridge view (renders the provider's on-page / 3DS flow). It carries the order
				// id; the client payload is stashed for the bridge to read from the ledger's latest attempt.
				$this->setRedirect(KLink::getRoute(ConfigboxStepAddresses::getPaymentLink($orderId), false));
				$this->redirect();
				return;

			case Commerce2PaymentResult::ACTION_FAILED:
				// No order for a payment that never started: back to the checkout, the cart as it was
				if ($this->isProvisional($orderId)) {
					// The checkout's notice says that it failed; a reason the customer can act on is said with it
					if ($result->message && $result->message !== KText::_('COMMERCE2_PAYMENT_START_FAILED')) {
						KenedoPlatform::p()->sendSystemMessage($result->message, 'error');
					}
					$this->redirectBackFromPayment($orderId, 'failed');
					return;
				}
				KenedoPlatform::p()->sendSystemMessage($result->message ? $result->message : KText::_('COMMERCE2_PAYMENT_START_FAILED'), 'error');
				// The order is already frozen (pending/unpaid); send the buyer to it so it isn't lost.
				$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $orderId), false));
				$this->redirect();
				return;

			case Commerce2PaymentResult::ACTION_COMPLETE:
			case Commerce2PaymentResult::ACTION_DISPLAY:
			default:
				// An online payment that settles out of sight (a callback): the payment page waits for it - the
				// order exists once it is paid
				if ($this->isProvisional($orderId)) {
					$this->setRedirect(KLink::getRoute(ConfigboxStepAddresses::getPaymentLink($orderId), false));
					$this->redirect();
					return;
				}
				// The order page says thank you itself (placed=1), no message above it
				$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $orderId, '', array('placed' => 1)), false));
				$this->redirect();
				return;
		}
	}

	/**
	 * The absolute return / webhook / cancel URLs handed to a provider for this order.
	 *
	 * These leave our process entirely — a PSP stores them and sends the CUSTOMER'S BROWSER (or its
	 * own servers) to them later. So they have to be what they claim: absolute, and plain.
	 *
	 * They were neither. `KLink::getRoute($url, true)`'s second argument is `$encode`, not "absolute",
	 * so this asked for HTML-ENCODED output — ampersands as `&amp;` — and got Joomla's usual RELATIVE
	 * route. Stripe refuses a Checkout Session outright with `url_invalid` / "Not a valid URL" on
	 * `success_url`, which is how this surfaced: the hosted flow could never have completed. A provider
	 * that is more forgiving is worse, because it sends the customer to a URL that half works.
	 *
	 * The cancel URL is the payment's cancel task with the order's nonce (ConfigboxCommerce2Provisional::cancelLink()):
	 * the ledger records the cancel, and the customer is back where they were - in the checkout, the cart as it was.
	 *
	 * @param int         $orderId
	 * @param object|null $order The cbx_order row (read when not given)
	 * The webhook address goes through ConfigboxPaymentUrls::publicWebhookUrl(): a store's public address for payment
	 * messages replaces the site's there, and only there.
	 *
	 * @return string[] {returnUrl, webhookUrl, cancelUrl}
	 */
	protected function paymentUrls($orderId, $order = null) {
		if (!$order) {
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT * FROM `#__cbx_order` WHERE `id` = ".(int) $orderId);
			$order = $db->loadObject();
		}
		return array(
			'returnUrl'  => $this->absoluteUrl('index.php?option=com_configbox&controller=commerce2payment&task=handleReturn&order_id='.(int) $orderId),
			'webhookUrl' => ConfigboxStorefrontCommerceHelper::paymentWebhookUrl(),
			'cancelUrl'  => $this->absoluteUrl(ConfigboxCommerce2Provisional::cancelLink($order)),
		);
	}

	/**
	 * @param int $orderId
	 * @return bool Whether the order still waits for its online payment
	 */
	protected function isProvisional($orderId) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `awaiting_payment` FROM `#__cbx_order` WHERE `id` = ".(int) $orderId);
		return ((int) $db->loadResult() === 1);
	}

	/**
	 * Back to the checkout a provisional order came from - its cart's or its quote's.
	 *
	 * @param int    $orderId A provisional order
	 * @param string $payment cancelled | failed
	 */
	protected function redirectBackFromPayment($orderId, $payment) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_order` WHERE `id` = ".(int) $orderId);
		$link = ConfigboxCommerce2Provisional::checkoutLink($db->loadObject(), $payment);
		if ($link === '') {
			$this->redirectToCheckout(KRequest::getInt('cart_id'), $payment);
			return;
		}
		$this->setRedirect(KLink::getRoute($link, false));
		$this->redirect();
	}

	/**
	 * Route an internal URL and make it absolute, without HTML entity encoding.
	 *
	 * Defensive about the two shapes a route comes back in: SEF gives a root-relative path
	 * (`/en/component/...`), SEF-off gives a bare `index.php?...` with no leading slash. Gluing the
	 * base onto the second without a separator is how you get `https://example.comindex.php`.
	 *
	 * @param string $url internal `index.php?option=…` URL
	 * @return string
	 */
	protected function absoluteUrl($url) {

		$route = KLink::getRoute($url, false);

		// Already absolute (a platform may return one) — nothing to do.
		if (strpos($route, 'http://') === 0 || strpos($route, 'https://') === 0) {
			return $route;
		}

		return rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/'.ltrim($route, '/');
	}

	/**
	 * @return bool
	 */
	protected function isPost() {
		return (isset($_SERVER['REQUEST_METHOD']) && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST');
	}

	/**
	 * Sends the customer back to the checkout with what is wrong at its fields: the page says each message at its field
	 * and brings the first one into view (ConfigboxGuestAccount::keepIssues(), configbox/fielderrors), in place of a
	 * message above the form. What was typed is there again.
	 *
	 * @param int     $cartId
	 * @param array[] $issues Each with field (the control's name in the form) and message
	 */
	protected function refuseFields($cartId, array $issues) {
		ConfigboxGuestAccount::keepIssues($issues);
		$this->redirectToCheckout($cartId);
	}

	/**
	 * Issues as the checks answer them, named as the form names its controls.
	 *
	 * @param array[] $issues A list with field and message (an address's), or field name => issue (a visitor's details)
	 * @param string  $prefix What the form puts in front of the field's name (ship_, bill_)
	 * @return array[] field, message
	 */
	public static function getFieldIssues(array $issues, $prefix = '') {

		$named = array();

		foreach ($issues as $key => $issue) {
			$field = isset($issue['field']) ? (string) $issue['field'] : (string) $key;
			$named[] = array('field' => $prefix.$field, 'message' => isset($issue['message']) ? (string) $issue['message'] : '');
		}

		return $named;
	}

	/**
	 * @param int    $cartId
	 * @param string $payment cancelled | failed: the checkout says so above the form ("No money was taken"), '' says nothing
	 */
	protected function redirectToCheckout($cartId, $payment = '') {
		// Sent back with a message: what was typed is there again, for a visitor and a signed-in customer alike
		if ($this->isPost()) {
			ConfigboxGuestAccount::keepEntries(true);
		}
		$this->setRedirect(KLink::getRoute(ConfigboxStepAddresses::getCheckoutLink($cartId, $payment), false));
		$this->redirect();
	}

	/**
	 * @param int $quoteId
	 */
	protected function redirectToQuoteCheckout($quoteId) {
		$this->setRedirect(KLink::getRoute(Commerce2QuoteService::checkoutLink($quoteId), false));
		$this->redirect();
	}

	/**
	 * The address of this page (ConfigboxStepAddresses): .../checkout, .../checkout/quote/7 for a quote's checkout,
	 * the cart's id in it only for another cart than the visitor's current one. Its forms and requests keep
	 * their plain addresses.
	 *
	 * @param string[] $queryParameters
	 * @return string[]
	 */
	function getUrlSegments(&$queryParameters) {
		return ConfigboxStepAddresses::getUrlSegments($queryParameters);
	}

}
