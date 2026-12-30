<?php

namespace Rovexo\CbxCore\Sales\Controllers;

use Commerce2FreezeService;
use Commerce2QuoteService;
use ConfigboxBuyerType;
use ConfigboxBuyingOptions;
use ConfigboxChatAdvisorHelper;
use ConfigboxCheckoutIssues;
use ConfigboxCommerce2ApprovalRequired;
use ConfigboxCommerce2DirectOrder;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2Party;
use ConfigboxCommerce2Settings;
use ConfigboxCommerceAlreadyOrdered;
use ConfigboxConfiguratorApiHelper;
use ConfigboxGuestAccount;
use ConfigboxSavedCarts;
use ConfigboxStepAddresses;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Controllers\Commerce2CheckoutController as ConfigboxControllerCommerce2Checkout;
use Rovexo\CbxCore\Sales\Controllers\Commerce2ExitController as ConfigboxControllerCommerce2Exit;
use Rovexo\CbxCore\Sales\Models\CartModel as ConfigboxModelCart;
use Rovexo\CbxCore\Sales\Views\Commerce2ExitView as ConfigboxViewCommerce2Exit;
use stdClass;

use function count;
use function strtolower;
use function trim;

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
#[LegacyName('ConfigboxControllerCommerce2Exit')]
class Commerce2ExitController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2exit';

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

		// The address of the former choice page, or a way that is not open to this person: on to where they can go on
		$cart = KenedoModel::getModel('ConfigboxModelCart')->getCartDetails($ctx->cartId);
		if (!empty($cart->positions)) {
			$way = ConfigboxStepAddresses::getRequestedWay();
			$options = ConfigboxBuyingOptions::forCart($cart);
			$target = ConfigboxStepAddresses::getExitTarget($ctx->cartId, $way, $options, ConfigboxCommerce2Party::isAgent($ctx->authorPartyId));
			if ($target !== '') {
				// Asked for by its address and not open to this person: they read why
				if ($way === ConfigboxStepAddresses::WAY_QUOTE && !$options->mayQuote && (string) $options->quoteBlocker !== '') {
					KenedoPlatform::p()->sendSystemMessage($options->quoteBlocker, 'warning');
				}
				$this->setRedirect(KLink::getRoute($target, false));
				$this->redirect();
				return;
			}
		}

		$view = $this->getDefaultView();
		$view->display();

		// The assistant, where the store lets it help here
		echo ConfigboxChatAdvisorHelper::getPanelHtml('quoterequest', $view);
	}

	/**
	 * The way out of the cart a request is about: the address says it, else the task.
	 *
	 * @return string ConfigboxStepAddresses::WAY_CHECKOUT, WAY_QUOTE or ''
	 */
	protected function getWay() {

		$way = ConfigboxStepAddresses::getRequestedWay();

		if ($way !== '') {
			return $way;
		}

		switch (strtolower(KRequest::getKeyword('task', ''))) {
			case 'selfquote':
				return ConfigboxStepAddresses::WAY_QUOTE;
			case 'checkoutorder':
				return ConfigboxStepAddresses::WAY_CHECKOUT;
			case 'agentquote':
				return (KRequest::getString('target_type') === 'order') ? ConfigboxStepAddresses::WAY_CHECKOUT : ConfigboxStepAddresses::WAY_QUOTE;
		}

		return '';
	}

	/**
	 * The address of this page (ConfigboxStepAddresses): .../cart/quote or .../cart/checkout, the cart's id in it only
	 * for another cart than the visitor's current one.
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

		// 2. A visitor asks for a quote without signing in (ConfigboxGuestAccount: sending the request makes their
		//    account). Where the store wants the sign-in first they sign in and come back with their cart.
		$isGuest = (KenedoPlatform::p()->isLoggedIn() == false);
		if ($isGuest && ConfigboxGuestAccount::isAllowed(ConfigboxGuestAccount::PURPOSE_QUOTE) == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_SIGN_IN_TO_CHECK_OUT', 'Please sign in to check out or request a quote.'), 'notice');
			$this->setRedirect(ConfigboxCommerce2Partner::getLoginUrl(ConfigboxStepAddresses::getExitLink(KRequest::getInt('cart_id'), $this->getWay())));
			$this->redirect();
			return false;
		}

		// 3. Resolve (or lazily create) the party for the current user — the document author.
		//    Refused for a regional sales manager: their account works for the store and buys nothing here.
		try {
			$authorPartyId = $isGuest ? 0 : ConfigboxCommerce2Party::resolveOrCreateCurrentParty();
		}
		catch (KenedoValidationException $e) {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return false;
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

		// A saved cart is opened first, then ordered or quoted
		if (ConfigboxSavedCarts::isKeptCopy($cartId)) {
			$this->setRedirect(KLink::getRoute(ConfigboxSavedCarts::getListLink(), false));
			$this->redirect();
			return false;
		}

		$ctx = new stdClass();
		$ctx->cartId = (int) $cartId;
		$ctx->authorPartyId = (int) $authorPartyId;
		$ctx->isGuest = $isGuest;
		return $ctx;
	}

	/**
	 * Agent-only: bind the cart to a customer the agent owns, so the agent-quote path knows who the document
	 * is for. Writes the two additive bookkeeping columns on #__cbx_carts.
	 */
	function bindCustomer() {

		$ctx = $this->guard();
		if ($ctx === false) { return; }

		$customerPartyId = KRequest::getInt('customer_party_id');

		// Only an agent may bind, and only to a customer they own.
		if (ConfigboxCommerce2Party::isAgent($ctx->authorPartyId) == false
			|| ConfigboxCommerce2Party::agentOwnsCustomer($customerPartyId, $ctx->authorPartyId) == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_CUSTOMER_NOT_YOURS'), 'error');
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

		// Only a sales partner's people (and staff) keep customers - ConfigboxCommerce2Party::isAgent().
		if (ConfigboxCommerce2Party::isAgent($ctx->authorPartyId) == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_NOT_AN_AGENT'), 'error');
			$this->redirectToExit($ctx->cartId);
			return;
		}

		$displayName = trim((string) KRequest::getString('customer_display_name', ''));
		if ($displayName === '') {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_CUSTOMER_NAME_REQUIRED'), 'error');
			$this->redirectToExit($ctx->cartId);
			return;
		}

		$email = trim((string) KRequest::getString('customer_email', ''));
		$isAnon = (KRequest::getInt('customer_is_anonymous') == 1);

		try {
			$customerPartyId = ConfigboxCommerce2Party::createCustomerForAgent($ctx->authorPartyId, $displayName, $email, $isAnon);
		}
		catch (KenedoValidationException $e) {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
			$this->redirectToExit($ctx->cartId);
			return;
		}
		catch (Exception $e) {
			KLog::log('Commerce 2 add-customer failed: '.$e->getMessage(), 'error');
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_CUSTOMER_ADD_FAILED'), 'error');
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

		// A visitor has no addresses to order with: the checkout asks for them
		if ($ctx->isGuest) {
			$this->setRedirect(KLink::getRoute(ConfigboxStepAddresses::getCheckoutLink($ctx->cartId), false));
			$this->redirect();
			return;
		}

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

		// "I'm buying as" (ConfigboxBuyerType): asked in the request as in the checkout, frozen into the quote
		$buyer = ConfigboxBuyerType::resolve($ctx->isGuest ? 0 : (int) $ctx->authorPartyId, ConfigboxBuyerType::getPosted(), 'quote_request');
		$buyerIssues = ConfigboxBuyerType::getIssues($buyer);
		if ($buyerIssues) {
			if ($ctx->isGuest) {
				ConfigboxGuestAccount::keepEntries();
			}
			// Said at the fields, the first one in view (configbox/fielderrors)
			ConfigboxGuestAccount::keepIssues($buyerIssues);
			$this->redirectToExit($ctx->cartId);
			return;
		}

		if ($ctx->isGuest && $this->makeGuestAccount($ctx) === false) { return; }

		try {
			ConfigboxBuyerType::storeForParty((int) $ctx->authorPartyId, $buyer, 'quote_request');
		}
		catch (KenedoValidationException $e) {
			KenedoPlatform::p()->sendSystemMessage(ConfigboxBuyerType::getRefusalMessage($e), 'error');
			$this->redirectToExit($ctx->cartId);
			return;
		}

		$this->freezeAndGo($ctx->cartId, 'quote', $ctx->authorPartyId, $ctx->authorPartyId, $buyer);
	}

	/**
	 * The account of a visitor who asks for a quote, made when nothing else stands against the request; this browser is
	 * signed in to it. Sets the context's party.
	 *
	 * @param object $ctx guard()'s
	 * @return bool false after sending the visitor back with the reason
	 */
	protected function makeGuestAccount($ctx) {

		// Emptied in another tab meanwhile, or a quote already
		$cart = KenedoModel::getModel('ConfigboxModelCart')->getCartDetails($ctx->cartId);
		if (empty($cart->positions)) {
			$this->redirectToExit($ctx->cartId);
			return false;
		}
		$became = Commerce2FreezeService::getCartClosure($ctx->cartId);
		if ($became) {
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return false;
		}

		try {
			$details = ConfigboxGuestAccount::getPosted();
			$issues = ConfigboxGuestAccount::getIssues($details);
			if ($issues) {
				// Said at the fields, the first one in view (configbox/fielderrors)
				ConfigboxGuestAccount::keepEntries();
				ConfigboxGuestAccount::keepIssues(ConfigboxControllerCommerce2Checkout::getFieldIssues($issues));
				$this->redirectToExit($ctx->cartId);
				return false;
			}
			$ctx->authorPartyId = ConfigboxGuestAccount::create($details, ConfigboxGuestAccount::PURPOSE_QUOTE);
			return true;
		}
		catch (KenedoValidationException $e) {
			$message = $e->getMessage();
		}
		catch (Exception $e) {
			KLog::log('The account of a visitor asking for a quote failed: '.$e->getMessage(), 'error');
			$message = KText::_('COMMERCE2_GUEST_ACCOUNT_FAILED', 'Your details could not be saved just now. Please try again in a moment.');
		}

		ConfigboxGuestAccount::keepEntries();
		KenedoPlatform::p()->sendSystemMessage($message, 'error');
		$this->redirectToExit($ctx->cartId);
		return false;
	}

	/**
	 * Exit path 3 — agent raises a document for a bound customer. target_type ('quote'|'order') is posted;
	 * defaults to 'quote' (the common agent case). The customer comes from the cart binding, not the request.
	 */
	function agentQuote() {

		$ctx = $this->guard();
		if ($ctx === false) { return; }

		if (ConfigboxCommerce2Party::isAgent($ctx->authorPartyId) == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_NOT_AN_AGENT'), 'error');
			$this->redirectToExit($ctx->cartId);
			return;
		}

		$customerPartyId = $this->getCartCustomerPartyId($ctx->cartId);
		if (!$customerPartyId || ConfigboxCommerce2Party::agentOwnsCustomer($customerPartyId, $ctx->authorPartyId) == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_PICK_CUSTOMER_FIRST'), 'error');
			$this->redirectToExit($ctx->cartId);
			return;
		}

		$targetType = (KRequest::getString('target_type') === 'order') ? 'order' : 'quote';

		if ($targetType === 'order' && $this->refuseOrderWhereHostOwnsCheckout($ctx->cartId)) { return; }

		if ($targetType === 'order' && $this->refuseDirectOrder($ctx->cartId, $ctx->authorPartyId, (int) $customerPartyId)) { return; }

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
		KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_HOST_OWNS_CHECKOUT_QUOTE_ONLY', 'On this store an order is placed through the store\'s own cart: raise a quote here, and accept it to put it into the cart.'), 'warning');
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
	 * @param int $customerPartyId Who a sales partner orders for; 0 for an order of their own
	 * @return bool true when refused (the caller returns)
	 */
	protected function refuseDirectOrder($cartId, $partyId, $customerPartyId = 0) {
		$cart = KenedoModel::getModel('ConfigboxModelCart')->getCartDetails((int) $cartId);
		$blocker = ConfigboxCommerce2DirectOrder::getBlocker($cart, (int) $partyId);
		if ($blocker === '') {
			$blocker = ConfigboxCommerce2DirectOrder::getCustomerBlocker((int) $partyId, (int) $customerPartyId);
		}
		if ($blocker === '') {
			// A date that is outside its limits by now: back to the cart, where it can be changed
			$issues = ConfigboxCheckoutIssues::getForCart((int) $cartId);
			if (count($issues) === 0) {
				return false;
			}
			KenedoPlatform::p()->sendSystemMessage(ConfigboxCheckoutIssues::getSentence($issues), 'error');
			$this->setRedirect(ConfigboxConfiguratorApiHelper::getCartUrl((int) $cartId));
			$this->redirect();
			return true;
		}
		KenedoPlatform::p()->sendSystemMessage($blocker, 'warning');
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
		KenedoPlatform::p()->sendSystemMessage($blocker, 'error');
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
	 * @param object|null $buyer "I'm buying as" (ConfigboxBuyerType::resolve()) for a request of the buyer's own; null:
	 *                           the customer's kept or fixed buyer type
	 */
	protected function freezeAndGo($cartId, $targetType, $authorPartyId, $customerPartyId, $buyer = null) {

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
					'buyer'             => $buyer,
				));
			}
			catch (ConfigboxCommerceAlreadyOrdered $e) {
				// Asked for twice (two windows, a repeated click): the document that is there
				$this->setRedirect(KLink::getRoute($e->getDocumentLink(), false));
				$this->redirect();
				return;
			}
			catch (KenedoValidationException $e) {
				KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
				$this->redirectToExit($cartId);
				return;
			}
			catch (Exception $e) {
				KLog::log('Commerce 2 quote failed: '.$e->getMessage(), 'error');
				KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_FREEZE_FAILED'), 'error');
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
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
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
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
			$this->redirectToExit($cartId);
			return;
		}
		catch (Exception $e) {
			KLog::log('Commerce 2 freeze failed: '.$e->getMessage(), 'error');
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_FREEZE_FAILED'), 'error');
			$this->redirectToExit($cartId);
			return;
		}

		// Placed without a payment step: on account, an invoice follows
		ConfigboxBuyingOptions::recordOnAccount((int) $docId, true);

		// The new order's own page - for a sales partner the one inside the partner area. It says thank you itself (placed=1)
		$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $docId, '', array('placed' => 1)), false));
		$this->redirect();
	}

	/** Write the two additive Commerce-2 bookkeeping columns onto the legacy cart row (direct SQL — they are
	 * not ConfigBox cart-model properties). */
	protected function setCartBinding($cartId, $authorPartyId, $customerPartyId) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("UPDATE `#__cbx_carts`
			SET `cbx_author_party_id` = ".(int) $authorPartyId.", `cbx_customer_party_id` = ".(int) $customerPartyId."
			WHERE `id` = ".(int) $cartId);
		$db->query();
	}

	/** Read the customer party id bound to a cart (0 if none). */
	protected function getCartCustomerPartyId($cartId) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `cbx_customer_party_id` FROM `#__cbx_carts` WHERE `id` = ".(int) $cartId);
		return (int) $db->loadResult();
	}

	protected function redirectToExit($cartId) {
		$this->setRedirect(KLink::getRoute(ConfigboxStepAddresses::getExitLink($cartId, $this->getWay()), false));
		$this->redirect();
	}

}
