<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxControllerCommerce2Checkout — the streamlined, self-service buyer checkout.
 *
 * This is the buyer's "Check out" path from the cart-exit screen: a single-page, multi-section checkout
 * (shipping → billing → payment → review) that ends by freezing the cart into a cbx_order. It is SELF-ONLY —
 * author == customer == the logged-in party. The agent path (raise a document FOR a customer) stays on
 * commerce2exit; it never routes here.
 *
 * Everything the client posts is re-validated here before the freeze (never trust client state): cart
 * ownership + non-empty, a billing address the party actually owns, and an enabled payment provider. Then
 * Commerce2FreezeService::freeze runs (targetType 'order') and Commerce2PaymentService::startPayment hands off
 * to the chosen pluggable provider — which decides what happens next (settle offline, show instructions,
 * redirect to a hosted page, or mount an on-page / 3DS flow via the payment bridge).
 *
 * @see Commerce2FreezeService::freeze
 * @see Commerce2PaymentService
 * @see ConfigboxControllerCommerce2Exit (the exit hub + the self-quote / agent paths)
 * @see [[configbox-commerce2-mode-gate]]
 */
class ConfigboxControllerCommerce2Checkout extends KenedoController {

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

	function display() {

		if ($this->refuseWherePricesOnRequest()) { return; }

		$this->getDefaultView()->display();
	}

	/**
	 * A customer whose prices come with a quote (ConfigboxConfiguratorApiHelper::mayOrderWithoutQuote()) has no
	 * checkout: there is no price to order at yet. Sends them to the cart exit, where they request a quote.
	 *
	 * @return bool true when refused (the caller returns)
	 */
	protected function refuseWherePricesOnRequest() {

		if (ConfigboxConfiguratorApiHelper::mayOrderWithoutQuote()) {
			return false;
		}

		KenedoPlatform::p()->sendSystemMessage(KText::_('PRICES_ON_REQUEST_ORDER_REFUSED', 'Your prices come with a quote, so this cart cannot be ordered directly. Request a quote – once the store has released its prices, you can accept it.'));
		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=commerce2exit&cart_id='.KRequest::getInt('cart_id'), false));
		$this->redirect();
		return true;
	}

	/**
	 * Shared entry gate. Returns a context object {cartId, partyId} on success, or false after redirecting the
	 * visitor away (mode off, not logged in, or not their cart). Callers must `return` immediately on false.
	 * (Same shape as ConfigboxControllerCommerce2Exit::guard — checkout also needs cart ownership.)
	 *
	 * @return object|false
	 */
	protected function guard() {

		// 1. The mode gate — Commerce 2 is invisible when off; and where the host runs checkout (Magento: an accepted quote goes into Magento's cart), there is no ConfigBox checkout.
		if (ConfigboxCommerce2Settings::isEnabled() == false || ConfigboxCommerce2Settings::hostOwnsCheckout()) {
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return false;
		}

		// 2. Must be a logged-in CMS user.
		if (KenedoPlatform::p()->isLoggedIn() == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_NOT_LOGGED_IN'));
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return false;
		}

		// 2a. Prices on request: no order without a quote.
		if ($this->refuseWherePricesOnRequest()) {
			return false;
		}

		// 3. Resolve (or lazily create) the party for the current user — author == customer for a self checkout.
		$partyId = ConfigboxCommerce2Party::resolveOrCreateCurrentParty();

		// 4. Cart ownership.
		$cartId = KRequest::getInt('cart_id');
		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		if (!$cartId || $cartModel->cartBelongsToUser($cartId) == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_CART_NOT_YOURS'));
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return false;
		}

		$ctx = new stdClass();
		$ctx->cartId = (int) $cartId;
		$ctx->partyId = (int) $partyId;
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

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');

		// 0. A sales partner whose prices come on request orders nothing, not even for itself - the
		//    same rule as the cart exit (ConfigboxControllerCommerce2Exit) and accepting a quote.
		$orderBlocker = ConfigboxCommerce2Partner::getPricingOrderBlocker((int) $ctx->partyId);
		if ($orderBlocker !== '') {
			KenedoPlatform::p()->sendSystemMessage($orderBlocker);
			$this->redirectToCheckout($ctx->cartId);
			return;
		}

		// 1. Empty-cart re-check (a cart emptied in another tab mid-checkout must not produce an empty order).
		$cart = $cartModel->getCartDetails($ctx->cartId);
		if (!$cart || empty($cart->positions)) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_CHECKOUT_CART_EMPTY'));
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return;
		}

		// 2./3. The addresses - billing is a hard requirement for a real order (see resolveAddressIds())
		list($billingId, $shippingId) = self::resolveAddressIds($ctx->partyId);
		if (!$billingId) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_CHECKOUT_BILLING_REQUIRED'));
			$this->redirectToCheckout($ctx->cartId);
			return;
		}

		// 4. Payment provider — must be an enabled (published + installed + configured) cbx_payment_provider row.
		$providerModel = KenedoModel::getModel('ConfigboxModelPaymentProvider');
		$providerRow = $providerModel->getEnabledProvider(KRequest::getInt('payment_provider_id'));
		if (!$providerRow) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_CHECKOUT_PAYMENT_REQUIRED'));
			$this->redirectToCheckout($ctx->cartId);
			return;
		}

		// 5. Freeze the cart into an order (self checkout: author == customer). The order starts
		//    pending/unpaid; the payment provider decides what happens next.
		$spec = new stdClass();
		$spec->cartId = $ctx->cartId;
		$spec->targetType = 'order';
		$spec->authorPartyId = $ctx->partyId;
		$spec->customerPartyId = $ctx->partyId;
		$spec->billingAddressId = (int) $billingId;
		$spec->shippingAddressId = (int) $shippingId;
		$spec->createdByPartyId = $ctx->partyId;
		$spec->source = 'native';

		try {
			$orderId = Commerce2FreezeService::freeze($spec);
		}
		catch (KenedoValidationException $e) {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage());
			$this->redirectToCheckout($ctx->cartId);
			return;
		}
		catch (Exception $e) {
			KLog::log('Commerce 2 checkout freeze failed: '.$e->getMessage(), 'error');
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_FREEZE_FAILED'));
			$this->redirectToCheckout($ctx->cartId);
			return;
		}

		// 6. Start the payment through the chosen provider, then act on the result.
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_order` WHERE `id` = ".(int) $orderId);
		$order = $db->loadObject();

		$result = Commerce2PaymentService::startPayment($providerRow, $order, $this->paymentUrls($orderId));

		$this->handlePaymentResult($result, $orderId);
	}

	/**
	 * The billing and delivery address the posted checkout form names, as the order will get them - the one
	 * place placeOrder() and summary() read them, so the summary is priced for the addresses the order gets.
	 *
	 *  - Delivery: the chosen saved address (shipping_address_id), when it is the party's.
	 *  - Billing: with "Same as shipping" ticked (same_as_billing) the delivery address; otherwise the chosen
	 *    billing address, when it is the party's.
	 *  - Without a delivery address, the billing address is delivered to.
	 *
	 * Before, a ticked "Same as shipping" took the billing radio group's (hidden) choice for both, so the
	 * address chosen for delivery was dropped whenever it was not the first one.
	 *
	 * @param int $partyId
	 * @return int[] [billingId, shippingId], 0 where there is none
	 */
	public static function resolveAddressIds($partyId) {

		$addrModel = KenedoModel::getModel('ConfigboxModelAddress');

		$shippingId = KRequest::getInt('shipping_address_id');
		if ($shippingId && $addrModel->addressBelongsToParty($shippingId, $partyId) == false) {
			$shippingId = 0;
		}

		if (KRequest::getInt('same_as_billing') === 1 && $shippingId) {
			$billingId = $shippingId;
		}
		else {
			$billingId = KRequest::getInt('billing_address_id');
			if ($billingId && $addrModel->addressBelongsToParty($billingId, $partyId) == false) {
				$billingId = 0;
			}
		}

		if (!$shippingId) {
			$shippingId = $billingId;
		}

		return array((int) $billingId, (int) $shippingId);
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

		list($billingId, $shippingId) = self::resolveAddressIds($ctx->partyId);

		$view = KenedoView::getView('ConfigboxViewCommerce2Checkout');
		$view->prepareSummaryVars($ctx->cartId, $ctx->partyId, $billingId, $shippingId);

		$this->sendJsonResponse(array(
			'success'  => true,
			'errors'   => array(),
			'messages' => array(),
			'data'     => array(
				'html'  => $view->getViewOutput('summary'),
				'gross' => cbprice($view->figures->gross),
			),
		));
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
				$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=commerce2payment&task=bridge&order_id='.(int) $orderId, false));
				$this->redirect();
				return;

			case Commerce2PaymentResult::ACTION_FAILED:
				KenedoPlatform::p()->sendSystemMessage($result->message ? $result->message : KText::_('COMMERCE2_PAYMENT_START_FAILED'));
				// The order is already frozen (pending/unpaid); send the buyer to it so it isn't lost.
				$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $orderId), false));
				$this->redirect();
				return;

			case Commerce2PaymentResult::ACTION_COMPLETE:
			case Commerce2PaymentResult::ACTION_DISPLAY:
			default:
				KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_CHECKOUT_ORDER_PLACED'), 'notice');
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
	 * @param int $orderId
	 * @return string[] {returnUrl, webhookUrl, cancelUrl}
	 */
	protected function paymentUrls($orderId) {
		return array(
			'returnUrl'  => $this->absoluteUrl('index.php?option=com_configbox&controller=commerce2payment&task=handleReturn&order_id='.(int) $orderId),
			'webhookUrl' => $this->absoluteUrl('index.php?option=com_configbox&controller=commerce2payment&task=webhook&output_mode=view_only'),
			'cancelUrl'  => $this->absoluteUrl('index.php?option=com_configbox&controller=commerce2order&task=showOrder&order_id='.(int) $orderId),
		);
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

	protected function redirectToCheckout($cartId) {
		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=commerce2checkout&cart_id='.(int) $cartId, false));
		$this->redirect();
	}

}
