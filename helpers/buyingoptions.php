<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxBuyingOptions - what the visitor can do with a product or a cart: order, ask for a quote, or neither.
 *
 * THE one answer behind every buying button of the storefront: "Add to cart" and "Add to a quote" in the
 * configurator (views/finishbuttons), the cart's way out and a phone's bottom bar (views/cart), "Buy" in the product
 * list and "Buy as shown" on the product page (ConfigboxStorefrontCatalogHelper), and the cart exit screen.
 *
 * It decides nothing on its own. Whether somebody may order or ask for a quote is said by
 * ConfigboxCommerce2DirectOrder (getBlocker(), getQuoteRequestBlocker()) - the same two the server asks on every
 * request that orders or quotes. A hidden button is a courtesy, never the protection; and a store that adds a reason
 * of its own (events onConfigBoxGetOrderBlocker, onConfigBoxGetQuoteBlocker) changes buttons and server alike.
 *
 * Somebody who is not signed in is treated as a member of the default customer group - the group their prices come
 * from too (ConfigboxUserHelper::getGroupId()). After the sign-in their own group decides. With Commerce off
 * everything is as the classic flow has it.
 *
 * Three questions: forProduct() for one product - what a host's own product page asks -, forConfigurator() for
 * ConfigBox's finish buttons, forCart() for a cart. Only forCart() looks at a cart.
 */
class ConfigboxBuyingOptions {

	/**
	 * What this visitor may do with a cart.
	 *
	 * @param object|null $cart ConfigboxModelCart::getCartDetails(); null for the person alone
	 * @return object {known (bool: signed in, with Commerce on), mayOrder, mayQuote, needsLogin (bool: the
	 *                store lets nobody ask for a quote without signing in - ConfigboxGuestAccount::isAllowed() -, so
	 *                the quote button signs the visitor in first), orderBlocker,
	 *                quoteBlocker (the sentence, '' for none), blockedMessage (the one sentence to show where
	 *                neither applies)}
	 */
	public static function forCart($cart = null) {

		$options = self::newOptions();

		if (KenedoPlatform::p()->isAdminArea()) {
			return $options;
		}

		if (ConfigboxCommerce2Settings::isEnabled() == false) {

			// The classic flow keeps its own switches and buttons. Only a cart whose price is not settled closes its
			// checkout; what is left then is the classic quotation.
			if ($cart && self::needsStorePrice($cart)) {
				$options->known = KenedoPlatform::p()->isLoggedIn();
				$options->orderBlocker = ConfigboxCommerce2DirectOrder::getPricesOnRequestSentence();
				$options->quoteBlocker = self::cartLeadsToQuote($cart) ? '' : KText::_('COMMERCE2_QUOTE_REQUEST_NOT_FOR_GROUP', 'Your account cannot request quotes online. Please contact us.');
				self::complete($options);
				$options->needsLogin = false;
			}

			return $options;
		}

		$options->known = KenedoPlatform::p()->isLoggedIn();
		$options->orderBlocker = ConfigboxCommerce2DirectOrder::getBlocker($cart, self::getPartyId());
		$options->quoteBlocker = ConfigboxCommerce2DirectOrder::getQuoteRequestBlocker();

		return self::complete($options);
	}

	/**
	 * What this visitor may do with one product: the answer for a product page, also the host's own (Magento).
	 * Plain PHP, no view and no cart involved. What it depends on, and nothing else:
	 *
	 *   the store     - Commerce off / on trial / live, sales partners on, the store's "Pricing of new quotes"
	 *   the product   - "Show Prices" of the one-off price, with the store setting it may follow
	 *   the visitor   - signed in or not; inside a PunchOut session or not
	 *   their group   - see prices, checkout, quotation request, "Prices in quotes"; the default customer group for
	 *                   everybody who is not signed in, the company's for somebody of a company
	 *   their company - an approved sales partner: "May place orders" and its "Pricing" (signed in only)
	 *   observers     - onConfigBoxGetOrderBlocker, onConfigBoxGetQuoteBlocker
	 *   the language  - the sentences only
	 *
	 * So for everybody who is not signed in the answer is the same per product (PunchOut aside): a cached page may
	 * carry it. After a sign-in the group or the company changes it.
	 *
	 * @param int $productId 0 for the person alone
	 * @return object as forCart()
	 */
	public static function forProduct($productId) {

		// Without Commerce there are no quotes to add to; somebody from a purchasing system takes the cart back there,
		// whoever they are here.
		if (ConfigboxCommerce2Settings::isEnabled() == false || KenedoPlatform::p()->isAdminArea() || ConfigboxPunchoutHelper::getActiveSession() !== null) {
			$options = self::newOptions();
			$options->mayQuote = false;
			return $options;
		}

		$options = self::forCart();

		if ($options->orderBlocker === '' && $productId && ConfigboxCommerce2DirectOrder::productsHidePrices(array((int) $productId))) {
			$options->orderBlocker = ConfigboxCommerce2DirectOrder::getPricesOnRequestSentence();
		}

		return self::complete($options);
	}

	/**
	 * Whether the store has to name the price before a cart - or a saved cart, a requested quotation - can be ordered:
	 * the visitor may not see prices, their quotes are priced on request (Commerce on), or a product in it hides its
	 * price, so the calculated amount is one nobody was shown or one the store has still to set.
	 *
	 * THE one check of the classic flow, where it has two effects:
	 *  - no checkout (ConfigboxPermissionHelper::isPermittedAction('checkoutOrder'): the cart's button, cart/checkoutCart,
	 *    the checkout page, placing the order);
	 *  - no automatic quotation: with Commerce on the request goes to the Commerce quote, with Commerce off it waits for
	 *    the store as "Quotation requested" (controllers rfq and quotation), without an amount for the customer.
	 *
	 * Not affected: a quotation the store has sent (its record names the price), orders that are placed, the back office.
	 * Event onConfigBoxCartNeedsStorePrice has the last word: an observer that sets false for a cart gives it the
	 * classic checkout and quotation back.
	 *
	 * @param object $cart ConfigboxModelCart::getCartDetails() or getCartData(), or an order record
	 * @return bool
	 */
	public static function needsStorePrice($cart) {

		if (KenedoPlatform::p()->isAdminArea()) {
			return false;
		}

		// An order record carries its cart's id, a cart does not
		if (isset($cart->cart_id)) {
			$needsPrice = (ConfigboxConfiguratorApiHelper::mayShowRecordPrices($cart) == false);
		}
		elseif (ConfigboxConfiguratorApiHelper::canSeePricing() == false || self::pricesComeWithQuote()) {
			$needsPrice = true;
		}
		else {
			$needsPrice = isset($cart->positions)
				? ConfigboxCommerce2DirectOrder::cartHidesPrices($cart)
				: ConfigboxCommerce2DirectOrder::positionsHidePrices((int) $cart->id);
		}

		KenedoObserver::triggerEvent('onConfigBoxCartNeedsStorePrice', array(&$needsPrice, $cart));

		return (bool) $needsPrice;
	}

	/**
	 * What somebody reads whose classic checkout is refused.
	 *
	 * @param object $cart As in needsStorePrice()
	 * @return string
	 */
	public static function getNoCheckoutSentence($cart) {

		if (self::needsStorePrice($cart) == false) {
			return KText::_('You cannot checkout this cart anymore.');
		}

		if (ConfigboxPermissionHelper::canRequestQuotation()) {
			return ConfigboxCommerce2DirectOrder::getPricesOnRequestSentence();
		}

		return self::getNeitherSentence(KenedoPlatform::p()->isLoggedIn());
	}

	/**
	 * Which finish buttons ConfigBox's own configurator page has: forProduct(), and what ConfigBox's cart adds.
	 *
	 * "Add to a quote" where a quote may be asked for. "Add to cart" where the cart leads somewhere: the product may
	 * be ordered straight away, or the classic cart still offers something (its checkout, quotation or saving the
	 * cart, where the store shows those buttons). A quote does not count: that has its own button here.
	 *
	 * @param int $productId The product configured; 0 = leave the product's own price switches out
	 * @return array quote, cart (bool), quoteNeedsLogin (bool: the quote button signs a visitor in first),
	 *               message (the sentence instead of buttons where there is neither, else ''; somebody not signed
	 *               in gets a sign-in link with it)
	 */
	public static function forConfigurator($productId = 0) {

		$options = self::forProduct($productId);
		$cart = $options->mayOrder || self::classicCartOffersSomething($productId);

		return array(
			'quote' => $options->mayQuote,
			'cart' => $cart,
			'quoteNeedsLogin' => $options->needsLogin,
			'message' => ($cart || $options->mayQuote) ? '' : $options->blockedMessage,
		);
	}

	/**
	 * Whether "Buy" (product list) and "Buy as shown" (product page) apply: the visitor can order the product, ask
	 * for a quote from the cart, or the classic cart offers something.
	 *
	 * @param int $productId
	 * @return bool
	 */
	public static function offersBuying($productId) {

		$options = self::forProduct($productId);

		return $options->mayOrder || $options->mayQuote || self::classicCartOffersSomething($productId);
	}

	/**
	 * The words on the cart's button to the Commerce checkout and quotes.
	 *
	 * @param object $options          forCart()
	 * @param bool   $pricesOnRequest  The cart says that prices come with a quote
	 * @param bool   $isPreview        Not read any more: the cart never shows a "preview" button beside the classic
	 *                                 ones (ConfigboxCommerce2Settings::showsClassicCartButtons()). Kept for callers.
	 * @return string
	 */
	public static function getCartExitLabel($options, $pricesOnRequest = false, $isPreview = false) {

		if ($pricesOnRequest || ($options->mayQuote && $options->mayOrder == false)) {
			return KText::_('COMMERCE2_STORE_EXIT_SELF_QUOTE');
		}

		if ($options->mayOrder && $options->mayQuote == false) {
			return KText::_('Checkout');
		}

		return KText::_('COMMERCE2_STORE_EXIT_CTA');
	}

	/**
	 * Why a cart has no total, where a product in it hides its price - with what to do about it, where the visitor
	 * can ask for a quote. A customer group that sees no prices reads that they come with the quote, as it cannot check
	 * out. '' where there is a total, and where the page says already that prices come with a quote.
	 *
	 * @param object $cart ConfigboxModelCart::getCartDetails()
	 * @return string
	 */
	public static function getNoTotalSentence($cart) {

		if (ConfigboxPermissionHelper::canSeePricing() == false) {
			return (self::needsStorePrice($cart) && self::cartLeadsToQuote($cart)) ? KText::_('PRICES_ON_REQUEST_NOTE', 'Prices on request – you receive them with your quote.') : '';
		}

		if (ConfigboxConfiguratorApiHelper::canSeePricing() == false || ConfigboxConfiguratorApiHelper::mayShowCartTotal($cart)) {
			return '';
		}

		if (self::cartLeadsToQuote($cart)) {
			return KText::_('CART_NO_TOTAL_QUOTE', 'There is no total, because not every price is shown here. You receive it with your quote.');
		}

		return KText::_('CART_NO_TOTAL', 'There is no total, because not every price is shown here.');
	}

	/**
	 * What somebody reads who signed in to ask for a quote and may not: what they can do instead.
	 *
	 * @param int $productId
	 * @return string
	 */
	public static function getNoQuoteSentence($productId = 0) {

		$options = self::forProduct($productId);

		if ($options->known && $options->mayQuote == false) {

			$offered = self::forConfigurator($productId);

			if (!empty($offered['cart'])) {
				return KText::_('QUOTE_NOT_AVAILABLE_USE_CART', 'You cannot request quotes online with your account. Please put your configuration in the cart instead.');
			}

			return $options->blockedMessage;
		}

		return '';
	}

	/**
	 * Whether the classic cart has a button for this customer: its checkout, its quotation, or saving the cart. Asked
	 * with Commerce on only. Where the store names the price first - the customer may not see prices, their quotes are
	 * priced on request (pricesComeWithQuote()), or the product hides its price - the classic cart offers nothing, not
	 * even saving it: those configurations go to a quote (needsStorePrice()).
	 *
	 * @param int $productId 0 = leave the product's price switches out
	 * @return bool
	 */
	protected static function classicCartOffersSomething($productId = 0) {

		if (ConfigboxCommerce2Settings::showsClassicCartButtons() == false) {
			return false;
		}

		if (ConfigboxConfiguratorApiHelper::canSeePricing() == false || self::pricesComeWithQuote() || ($productId && ConfigboxCommerce2DirectOrder::productsHidePrices(array((int) $productId)))) {
			return false;
		}

		if (ConfigboxPermissionHelper::canSaveOrder()) {
			return true;
		}

		return ConfigboxPermissionHelper::canRequestQuotation()
			|| (ConfigboxPermissionHelper::canCheckoutOrder() && ConfigboxCommerce2Partner::mayPlaceOrders(self::getPartyId()));
	}

	/**
	 * Whether the signed-in person's quotes are priced by the store (Commerce on, "Pricing" of their sales partner, their
	 * customer group's "Prices in quotes" or the store's "Pricing of new quotes" on request): they order nothing
	 * directly, the classic cart included.
	 *
	 * @return bool
	 */
	protected static function pricesComeWithQuote() {

		if (ConfigboxCommerce2Settings::isEnabled() == false) {
			return false;
		}

		return Commerce2QuoteService::resolvePricingMode(self::getPartyId()) !== 'auto';
	}

	/**
	 * @param object $cart
	 * @return bool Whether this visitor can ask for a quote of the cart
	 */
	protected static function cartLeadsToQuote($cart) {

		if (ConfigboxPunchoutHelper::getActiveSession() !== null) {
			return false;
		}

		if (ConfigboxCommerce2Settings::isEnabled()) {
			return ConfigboxCommerce2DirectOrder::getQuoteRequestBlocker() === '';
		}

		return ConfigboxPermissionHelper::isPermittedAction('requestQuote', $cart);
	}

	/**
	 * Whether this person orders on account - without paying first: the Commerce checkout places the order at once,
	 * unpaid, with an invoice to follow, and asks for no payment method. THE one answer; the checkout's page and its
	 * server both ask it.
	 *
	 *   - Anybody of an approved sales partner: always.
	 *   - Somebody of an approved direct-customer company whose customer group has "Company accounts may order
	 *     without paying first" (order_on_account) on.
	 *   - Everybody else (private customers, also of such a group; companies of other groups): no - a method that
	 *     pays online is paid before the order exists (ConfigboxCommerce2Provisional), offline methods as offered.
	 *
	 * A store changes the answer per order with the event onConfigboxCommerceOrderOnAccount(&$onAccount, $partyId,
	 * $company, $cart): $company is the cbx_company row or null, $cart the cart being ordered or null.
	 *
	 * Approvals come first either way: above a company member's limit the order waits as a quote for an approver.
	 *
	 * @param int         $partyId the person who orders
	 * @param object|null $cart    ConfigboxModelCart::getCartDetails(), for observers
	 * @return bool
	 */
	public static function ordersOnAccount($partyId, $cart = null) {

		$partyId = (int) $partyId;
		$onAccount = false;
		$company = null;

		if ($partyId) {
			$company = ConfigboxCommerce2Company::getCompanyForParty($partyId);

			if (ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId)) {
				$onAccount = true;
			}
			elseif ($company && $company->status === 'approved' && $company->company_type === ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER && (int) $company->customer_group_id) {
				$db = KenedoPlatform::getDb();
				$db->setPreparedQuery("SELECT `order_on_account` FROM `#__configbox_groups` WHERE `id` = :id", array('id' => (int) $company->customer_group_id));
				$onAccount = ((int) $db->loadResult() === 1);
			}
		}

		KenedoObserver::triggerEvent('onConfigboxCommerceOrderOnAccount', array(&$onAccount, $partyId, $company, $cart));

		return (bool) $onAccount;
	}

	/**
	 * Notes on an order whether it was placed on account (cbx_order.ordered_on_account, since 3.8.366), so the back
	 * office shows the way of payment the order was placed with - not what today's settings would say.
	 *
	 * @param int  $orderId
	 * @param bool $onAccount
	 */
	public static function recordOnAccount($orderId, $onAccount) {

		if (!ConfigboxUpdateHelper::tableFieldExists('#__cbx_order', 'ordered_on_account')) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_order` SET `ordered_on_account` = :onAccount WHERE `id` = :id",
			array('onAccount' => $onAccount ? 1 : 0, 'id' => (int) $orderId));
		$db->query();
	}

	/**
	 * @return int The signed-in person's party, 0 for somebody who has none yet
	 */
	protected static function getPartyId() {
		return (int) ConfigboxCommerce2Party::getCurrentPartyId();
	}

	/**
	 * @return object Options with everything open
	 */
	protected static function newOptions() {

		$options = new stdClass();
		$options->known = false;
		$options->mayOrder = true;
		$options->mayQuote = true;
		$options->needsLogin = false;
		$options->orderBlocker = '';
		$options->quoteBlocker = '';
		$options->blockedMessage = '';

		return $options;
	}

	/**
	 * Sets what follows from the two blockers. Where neither applies there is one sentence: the store's own reason
	 * (from its observer) if it has one, else the general one - the blockers' own sentences each point to the other
	 * way, which is closed as well.
	 *
	 * @param object $options
	 * @return object
	 */
	protected static function complete($options) {

		$options->mayOrder = ($options->orderBlocker === '');
		$options->mayQuote = ($options->quoteBlocker === '');
		$options->needsLogin = ($options->mayQuote && $options->known == false && ConfigboxGuestAccount::isAllowed(ConfigboxGuestAccount::PURPOSE_QUOTE) == false);
		$options->blockedMessage = '';

		if ($options->mayOrder == false && $options->mayQuote == false) {
			if (ConfigboxPermissionHelper::canRequestQuotation()) {
				$options->blockedMessage = $options->quoteBlocker;
			}
			else {
				$options->blockedMessage = self::getNeitherSentence($options->known);
			}
		}

		return $options;
	}

	/**
	 * @param bool $isSignedIn
	 * @return string What somebody reads who can neither order nor ask for a quote
	 */
	protected static function getNeitherSentence($isSignedIn) {

		if ($isSignedIn) {
			return KText::_('BUYING_NEITHER_ALLOWED', 'Your account can\'t order or request quotes online. Please contact us.');
		}

		return KText::_('BUYING_NEITHER_ALLOWED_GUEST', 'You can\'t order or request quotes online without signing in. Please contact us if you have no account.');
	}

}
