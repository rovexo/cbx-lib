<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxControllerCommerce2Exit — the storefront hub for the parallel Commerce 2 cart-exit flow.
 *
 * Reached from the cart page ONLY when the Commerce 2 mode is eval|live (the cart button is itself gated).
 * Presents the three exit paths and performs each by calling the single freeze engine:
 *   1. checkoutOrder() — buyer checks out their own cart      → cbx_order   (author == customer == buyer)
 *   2. selfQuote()     — buyer requests a quote for themselves → cbx_quote   (author == customer == buyer)
 *   3. agentQuote()    — a sales agent raises a doc FOR a bound customer → author = agent, customer = bound
 *
 * Every task, and the screen itself, runs guard() first: it enforces the mode gate, requires a logged-in CMS
 * user (a signed-out visitor is sent to sign in and back), resolves (or lazily creates) the author party,
 * and verifies cart ownership. Ordering straight away and raising a quote follow the customer group's
 * switches and the products' price switches (ConfigboxCommerce2DirectOrder); acting for a customer needs a
 * sales partner's person (ConfigboxCommerce2Party::isAgent()). Address ids from the request are validated
 * against the *customer* party before being handed to freeze() (which snapshots addresses by id with no
 * party scoping of its own) — this is the authorization boundary for the frozen document.
 *
 * @see Commerce2FreezeService::freeze()
 * @see ConfigboxCommerce2Party
 * @see [[configbox-commerce2-mode-gate]]
 */
class ConfigboxControllerCommerce2Exit extends KenedoController {

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * Quoting the cart is a form of the cart page.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'selfQuote'  => KenedoController::GUARD_FORM,
			'agentQuote' => KenedoController::GUARD_FORM,
		);
	}

	/**
	 * @return ConfigboxModelCart
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCart');
	}

	/**
	 * @return ConfigboxViewCommerce2Exit
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewCommerce2Exit');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * The exit screen. Goes through guard() like every task: the view expects somebody signed in with a
	 * cart of their own, so anybody else is sent where they can go on - a signed-out visitor to the sign-in
	 * page, which brings them back here (the cart button is shown to guests too) - rather than to an
	 * error page.
	 */
	function display() {

		// Opened by its old address (?controller=commerce2exit&cart_id=12): on to its readable one
		$address = ConfigboxStepAddresses::getReadableAddress('commerce2exit');
		if ($address !== '') {
			$this->setRedirect($address);
			$this->redirect();
			return;
		}

		$ctx = $this->guard();
		if ($ctx === false) { return; }

		$this->getDefaultView()->display();
	}

	/**
	 * The address of this page (ConfigboxStepAddresses): .../cart/checkout-or-quote, the cart's id in it only for
	 * another cart than the visitor's current one.
	 *
	 * @param string[] $queryParameters
	 * @return string[]
	 */
	function getUrlSegments(&$queryParameters) {
		return ConfigboxStepAddresses::getUrlSegments($queryParameters);
	}

	/**
	 * Shared entry gate for every task. Returns a context object {cartId, authorPartyId} on success, or false
	 * after redirecting the visitor away (mode off, not logged in, or not their cart). Callers must `return`
	 * immediately when this returns false.
	 *
	 * @return object|false
	 */
	protected function guard() {

		// The address without a cart's id is the visitor's current cart
		ConfigboxStepAddresses::useCurrentCart();

		// 1. The mode gate — Commerce 2 is invisible when off.
		if (ConfigboxCommerce2Settings::isEnabled() == false) {
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return false;
		}

		// 2. Must be a logged-in CMS user (agents and buyers both authenticate through the host CMS). Anybody
		//    else signs in and comes back to this screen with their cart.
		if (KenedoPlatform::p()->isLoggedIn() == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_SIGN_IN_TO_CHECK_OUT', 'Please sign in to check out or request a quote.'), 'notice');
			$this->setRedirect(ConfigboxCommerce2Partner::getLoginUrl(ConfigboxStepAddresses::getExitLink(KRequest::getInt('cart_id'))));
			$this->redirect();
			return false;
		}

		// 3. Resolve (or lazily create) the party for the current user — the document author.
		//    Refused for a regional sales manager: their account works for the store and buys nothing here.
		try {
			$authorPartyId = ConfigboxCommerce2Party::resolveOrCreateCurrentParty();
		}
		catch (KenedoValidationException $e) {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage());
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return false;
		}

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
		$ctx->authorPartyId = (int) $authorPartyId;
		return $ctx;
	}

	/**
	 * Agent-only: bind the cart to a customer the agent owns, so the agent-quote path knows who the document
	 * is for. Writes the two additive bookkeeping columns on #__configbox_carts.
	 */
	function bindCustomer() {

		$ctx = $this->guard();
		if ($ctx === false) { return; }

		$customerPartyId = KRequest::getInt('customer_party_id');

		// Only an agent may bind, and only to a customer they own.
		if (ConfigboxCommerce2Party::isAgent($ctx->authorPartyId) == false
			|| ConfigboxCommerce2Party::agentOwnsCustomer($customerPartyId, $ctx->authorPartyId) == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_CUSTOMER_NOT_YOURS'));
			$this->redirectToExit($ctx->cartId);
			return;
		}

		$this->setCartBinding($ctx->cartId, $ctx->authorPartyId, $customerPartyId);
		KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_CUSTOMER_BOUND'), 'notice');
		$this->redirectToExit($ctx->cartId);
	}

	/**
	 * Agent-only: create a bare customer party owned by the agent (the "add new customer" picker affordance),
	 * bind it to the cart, and return to the exit screen.
	 */
	function addCustomer() {

		$ctx = $this->guard();
		if ($ctx === false) { return; }

		// Only a sales partner's people (and staff) keep customers - ConfigboxCommerce2Party::isAgent(). Before,
		// any signed-in customer could create one here and was an "agent" from then on.
		if (ConfigboxCommerce2Party::isAgent($ctx->authorPartyId) == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_NOT_AN_AGENT'));
			$this->redirectToExit($ctx->cartId);
			return;
		}

		$displayName = trim((string) KRequest::getString('customer_display_name', ''));
		if ($displayName === '') {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_CUSTOMER_NAME_REQUIRED'));
			$this->redirectToExit($ctx->cartId);
			return;
		}

		$email = trim((string) KRequest::getString('customer_email', ''));
		$isAnon = (KRequest::getInt('customer_is_anonymous') == 1);

		try {
			$customerPartyId = ConfigboxCommerce2Party::createCustomerForAgent($ctx->authorPartyId, $displayName, $email, $isAnon);
		}
		catch (KenedoValidationException $e) {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage());
			$this->redirectToExit($ctx->cartId);
			return;
		}
		catch (Exception $e) {
			KLog::log('Commerce 2 add-customer failed: '.$e->getMessage(), 'error');
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_CUSTOMER_ADD_FAILED'));
			$this->redirectToExit($ctx->cartId);
			return;
		}

		$this->setCartBinding($ctx->cartId, $ctx->authorPartyId, $customerPartyId);
		KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_CUSTOMER_ADDED'), 'notice');
		$this->redirectToExit($ctx->cartId);
	}

	/**
	 * Exit path 1 — regular checkout: freeze the buyer's own cart into a cbx_order.
	 */
	function checkoutOrder() {

		$ctx = $this->guard();
		if ($ctx === false) { return; }

		if ($this->refuseOrderWhereHostOwnsCheckout($ctx->cartId)) { return; }

		if ($this->refuseDirectOrder($ctx->cartId, $ctx->authorPartyId)) { return; }

		$this->freezeAndGo($ctx->cartId, 'order', $ctx->authorPartyId, $ctx->authorPartyId);
	}

	/**
	 * Exit path 2 — self-quote: freeze the buyer's own cart into a cbx_quote.
	 */
	function selfQuote() {

		$ctx = $this->guard();
		if ($ctx === false) { return; }

		if ($this->refuseQuoteRequest($ctx->cartId)) { return; }

		$this->freezeAndGo($ctx->cartId, 'quote', $ctx->authorPartyId, $ctx->authorPartyId);
	}

	/**
	 * Exit path 3 — agent raises a document for a bound customer. target_type ('quote'|'order') is posted;
	 * defaults to 'quote' (the common agent case). The customer comes from the cart binding, not the request.
	 */
	function agentQuote() {

		$ctx = $this->guard();
		if ($ctx === false) { return; }

		if (ConfigboxCommerce2Party::isAgent($ctx->authorPartyId) == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_NOT_AN_AGENT'));
			$this->redirectToExit($ctx->cartId);
			return;
		}

		$customerPartyId = $this->getCartCustomerPartyId($ctx->cartId);
		if (!$customerPartyId || ConfigboxCommerce2Party::agentOwnsCustomer($customerPartyId, $ctx->authorPartyId) == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_PICK_CUSTOMER_FIRST'));
			$this->redirectToExit($ctx->cartId);
			return;
		}

		$targetType = (KRequest::getString('target_type') === 'order') ? 'order' : 'quote';

		if ($targetType === 'order' && $this->refuseOrderWhereHostOwnsCheckout($ctx->cartId)) { return; }

		if ($targetType === 'order' && $this->refuseDirectOrder($ctx->cartId, $ctx->authorPartyId)) { return; }

		if ($targetType === 'quote' && $this->refuseQuoteRequest($ctx->cartId)) { return; }

		$this->freezeAndGo($ctx->cartId, $targetType, $ctx->authorPartyId, (int) $customerPartyId);
	}

	/**
	 * Where the host runs checkout (Magento), a cart leaves this screen only as a QUOTE: orders are the host's,
	 * and an accepted quote reaches them through the host's cart. Sends the visitor back with a message.
	 *
	 * @param int $cartId
	 * @return bool true when refused (the caller returns)
	 */
	protected function refuseOrderWhereHostOwnsCheckout($cartId) {
		if (ConfigboxCommerce2Settings::hostOwnsCheckout() == false) {
			return false;
		}
		KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_HOST_OWNS_CHECKOUT_QUOTE_ONLY', 'On this store an order is placed through the store\'s own cart: raise a quote here, and accept it to put it into the cart.'));
		$this->redirectToExit($cartId);
		return true;
	}

	/**
	 * Where this customer may not order the cart straight away (ConfigboxCommerce2DirectOrder::getBlocker():
	 * prices on request or hidden - the group's or a product's -, a group without checkout, or a sales partner
	 * that may not place orders), a cart leaves this screen only as a QUOTE. Sends the visitor back with the reason.
	 *
	 * @param int $cartId
	 * @param int $partyId The person ordering
	 * @return bool true when refused (the caller returns)
	 */
	protected function refuseDirectOrder($cartId, $partyId) {
		$cart = KenedoModel::getModel('ConfigboxModelCart')->getCartDetails((int) $cartId);
		$blocker = ConfigboxCommerce2DirectOrder::getBlocker($cart, (int) $partyId);
		if ($blocker === '') {
			return false;
		}
		KenedoPlatform::p()->sendSystemMessage($blocker);
		$this->redirectToExit($cartId);
		return true;
	}

	/**
	 * Where the customer group may not request quotes (ConfigboxCommerce2DirectOrder::getQuoteRequestBlocker()),
	 * no quote is raised from this screen either.
	 *
	 * @param int $cartId
	 * @return bool true when refused (the caller returns)
	 */
	protected function refuseQuoteRequest($cartId) {
		$blocker = ConfigboxCommerce2DirectOrder::getQuoteRequestBlocker();
		if ($blocker === '') {
			return false;
		}
		KenedoPlatform::p()->sendSystemMessage($blocker);
		$this->redirectToExit($cartId);
		return true;
	}

	/**
	 * Make the quote or order with the requested billing/shipping addresses - refused when they are not ones
	 * the author may use (Commerce2QuoteService::usableAddressId()) - and redirect to the resulting document,
	 * or back to the exit screen with the error on failure.
	 *
	 * @param int    $cartId
	 * @param string $targetType 'quote' | 'order'
	 * @param int    $authorPartyId
	 * @param int    $customerPartyId
	 */
	protected function freezeAndGo($cartId, $targetType, $authorPartyId, $customerPartyId) {

		// A QUOTE goes through the quote service, which decides how it is priced (calculated at once, or
		// a request the store releases) and checks the customer and the addresses itself.
		if ($targetType === 'quote') {

			try {
				$docId = Commerce2QuoteService::createFromCart(array(
					'cartId'            => (int) $cartId,
					'authorPartyId'     => (int) $authorPartyId,
					'customerPartyId'   => (int) $customerPartyId,
					'billingAddressId'  => KRequest::getInt('billing_address_id'),
					'shippingAddressId' => KRequest::getInt('shipping_address_id'),
					'customerReference' => KRequest::getString('customer_reference', ''),
					'buyerNote'         => KRequest::getString('buyer_note', ''),
				));
			}
			catch (ConfigboxCommerceAlreadyOrdered $e) {
				// Asked for twice (two windows, a repeated click): the document that is there
				$this->setRedirect(KLink::getRoute($e->getDocumentLink(), false));
				$this->redirect();
				return;
			}
			catch (KenedoValidationException $e) {
				KenedoPlatform::p()->sendSystemMessage($e->getMessage());
				$this->redirectToExit($cartId);
				return;
			}
			catch (Exception $e) {
				KLog::log('Commerce 2 quote failed: '.$e->getMessage(), 'error');
				KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_FREEZE_FAILED'));
				$this->redirectToExit($cartId);
				return;
			}

			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_QUOTE_CREATED'), 'notice');
			$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $docId), false));
			$this->redirect();
			return;
		}

		// An ORDER: the callers asked refuseDirectOrder() whether this person may place one.

		try {
			$billingId = Commerce2QuoteService::usableAddressId(KRequest::getInt('billing_address_id'), $authorPartyId, $customerPartyId);
			$shippingId = Commerce2QuoteService::usableAddressId(KRequest::getInt('shipping_address_id'), $authorPartyId, $customerPartyId);
		}
		catch (KenedoValidationException $e) {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage());
			$this->redirectToExit($cartId);
			return;
		}

		$spec = new stdClass();
		$spec->cartId = (int) $cartId;
		$spec->targetType = $targetType;
		$spec->authorPartyId = (int) $authorPartyId;
		$spec->customerPartyId = (int) $customerPartyId;
		$spec->billingAddressId = $billingId;
		$spec->shippingAddressId = $shippingId;
		$spec->createdByPartyId = (int) $authorPartyId;
		$spec->source = 'native';
		$spec->customerReference = KRequest::getString('customer_reference', '');
		$spec->buyerNote = KRequest::getString('buyer_note', '');

		try {
			// Within the buyer's limits the order; above them a quote that waits for an approval.
			$docId = ConfigboxCommerce2DirectOrder::place($spec);
		}
		catch (ConfigboxCommerceAlreadyOrdered $e) {
			// Asked for twice (two windows, a repeated click): the document that is there
			$this->setRedirect(KLink::getRoute($e->getDocumentLink(), false));
			$this->redirect();
			return;
		}
		catch (ConfigboxCommerce2ApprovalRequired $e) {
			// Not a refusal: the order waits as a quote, and the approvers know.
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'notice');
			$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $e->quoteId), false));
			$this->redirect();
			return;
		}
		catch (KenedoValidationException $e) {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage());
			$this->redirectToExit($cartId);
			return;
		}
		catch (Exception $e) {
			KLog::log('Commerce 2 freeze failed: '.$e->getMessage(), 'error');
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_FREEZE_FAILED'));
			$this->redirectToExit($cartId);
			return;
		}

		// Placed without a payment step: on account, an invoice follows
		ConfigboxBuyingOptions::recordOnAccount((int) $docId, true);

		// The new order's own page - for a sales partner the one inside the partner area
		KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_ORDER_CREATED'), 'notice');
		$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $docId), false));
		$this->redirect();
	}

	/** Write the two additive Commerce-2 bookkeeping columns onto the legacy cart row (direct SQL — they are
	 * not ConfigBox cart-model properties). */
	protected function setCartBinding($cartId, $authorPartyId, $customerPartyId) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("UPDATE `#__configbox_carts`
			SET `cbx_author_party_id` = ".(int) $authorPartyId.", `cbx_customer_party_id` = ".(int) $customerPartyId."
			WHERE `id` = ".(int) $cartId);
		$db->query();
	}

	/** Read the customer party id bound to a cart (0 if none). */
	protected function getCartCustomerPartyId($cartId) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `cbx_customer_party_id` FROM `#__configbox_carts` WHERE `id` = ".(int) $cartId);
		return (int) $db->loadResult();
	}

	protected function redirectToExit($cartId) {
		$this->setRedirect(KLink::getRoute(ConfigboxStepAddresses::getExitLink($cartId), false));
		$this->redirect();
	}

}
