<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxCommerce2DirectOrder - who may order a cart straight away in Commerce, and how that order is placed.
 *
 * "Straight from the cart" is the Commerce checkout ("Check out now"), the cart exit's order paths
 * (ConfigboxControllerCommerce2Exit::checkoutOrder(), agentQuote() with target order) and the storefront
 * MCP's cbx_shop_place_order. Accepting a quote is not: its prices are the ones the store put in it.
 *
 * The same switches decide as for the classic cart (ConfigboxPermissionHelper::isPermittedAction()), and
 * they FAIL CLOSED - a price nobody was shown is never ordered at:
 *
 *  - the customer group may not see prices (enable_see_pricing), or this customer's quotes are priced by
 *    hand (quote pricing mode on_request) - Commerce2QuoteService::resolvePricingMode() decides both;
 *  - a product in the cart hides its prices (its three-state "Show prices", resolved through the store
 *    default - ConfigboxConfiguratorApiHelper::productPriceVisibility());
 *  - the customer group may not check out (enable_checkout_order);
 *  - the person works for a sales partner that may not place orders ("May place orders" off, or not
 *    active) - for itself no more than for a customer.
 *
 * Such a customer requests a quote instead. Where the group may not request quotes either
 * (enable_request_quotation), getQuoteRequestBlocker() says so.
 *
 * Above a buyer's company limit an order straight from the cart is not refused: place() takes it through
 * a quote that is accepted at once, which is what parks it for an approval (ConfigboxCommerce2Mandate) -
 * exactly as an accepted quote would be.
 *
 * The buttons that lead here ask the same two methods through ConfigboxBuyingOptions, so a button never offers what
 * is refused. A store adds a reason of its own in onConfigBoxGetOrderBlocker and onConfigBoxGetQuoteBlocker.
 *
 * @see ConfigboxPermissionHelper::isPermittedAction() the classic cart's gate
 * @see ConfigboxBuyingOptions the buttons
 * @see Commerce2QuoteService::accept()
 */
class ConfigboxCommerce2DirectOrder {

	/**
	 * Why this customer may not order a cart straight away. '' when they may.
	 *
	 * @param object|null $cart     ConfigboxModelCart::getCartDetails(); null checks the customer alone
	 * @param int         $partyId  The person ordering (decides their sales partner's pricing mode)
	 * @param int         $cbUserId Their ConfigBox user (decides the customer group); 0 = the current one
	 * @return string The sentence to show
	 */
	public static function getBlocker($cart, $partyId, $cbUserId = 0) {

		$userId = $cbUserId ? (int) $cbUserId : null;

		if (Commerce2QuoteService::resolvePricingMode((int) $partyId, (int) $cbUserId) !== 'auto' || ($cart && self::cartHidesPrices($cart))) {
			return self::getPricesOnRequestSentence();
		}

		if (ConfigboxPermissionHelper::canCheckoutOrder($userId) == false) {
			return KText::_('COMMERCE2_DIRECT_ORDER_NOT_FOR_GROUP', 'Your account cannot order straight from the cart. Request a quote instead – once you accept it, it becomes your order.');
		}

		$blocker = ConfigboxCommerce2Partner::getPermissionOrderBlocker((int) $partyId);

		// A reason of the store's own - asked only where nothing else stands against it, so it can close, not open.
		if ($blocker === '') {
			KenedoObserver::triggerEvent('onConfigBoxGetOrderBlocker', array(&$blocker, $cart, (int) $partyId, $userId));
		}

		return (string) $blocker;
	}

	/**
	 * Why a sales partner may not order for this customer: the customer's group does not check out - the same
	 * rule as for accepting a quote raised for them (Commerce2QuoteService::buyerGroupMayNotOrder()). '' when they
	 * may, and for an order of the partner's own.
	 *
	 * @param int $authorPartyId   The person ordering
	 * @param int $customerPartyId Who it is for
	 * @return string
	 */
	public static function getCustomerBlocker($authorPartyId, $customerPartyId) {

		if (!(int) $customerPartyId || (int) $customerPartyId === (int) $authorPartyId) {
			return '';
		}

		if (Commerce2QuoteService::buyerGroupMayNotOrder((object) array('author_party_id' => (int) $authorPartyId, 'customer_party_id' => (int) $customerPartyId))) {
			return KText::_('COMMERCE2_ORDER_NOT_FOR_CUSTOMER_GROUP', 'For this customer you can raise quotes only. To order one, please contact us.');
		}

		return '';
	}

	/**
	 * @return string What a customer whose prices come with a quote reads when they try to order directly
	 */
	public static function getPricesOnRequestSentence() {
		return KText::_('PRICES_ON_REQUEST_ORDER_REFUSED', 'Your prices come with a quote, so this cart cannot be ordered directly. Request a quote – once the store has released its prices, you can accept it.');
	}

	/**
	 * Why this customer may not request a quote: their customer group does not allow it (Enable
	 * Quotation Request). '' when they may.
	 *
	 * @param int $cbUserId 0 = the current one
	 * @return string
	 */
	public static function getQuoteRequestBlocker($cbUserId = 0) {

		if (ConfigboxPermissionHelper::canRequestQuotation($cbUserId ? (int) $cbUserId : null) == false) {
			return KText::_('COMMERCE2_QUOTE_REQUEST_NOT_FOR_GROUP', 'Your account cannot request quotes online. Please contact us.');
		}

		$blocker = '';

		// A reason of the store's own, as in getBlocker()
		KenedoObserver::triggerEvent('onConfigBoxGetQuoteBlocker', array(&$blocker, $cbUserId ? (int) $cbUserId : null));

		return (string) $blocker;
	}

	/**
	 * Whether a line of the cart is a product that hides its prices. Its figures then are no price
	 * anybody was shown: the cart is not ordered at them, and a quote of it is priced by the store.
	 *
	 * @param object $cart ConfigboxModelCart::getCartDetails()
	 * @return bool
	 */
	public static function cartHidesPrices($cart) {

		$productIds = array();

		foreach ((!empty($cart->positions) ? $cart->positions : array()) as $position) {
			$productIds[] = (int) $position->prod_id;
		}

		return self::productsHidePrices($productIds);
	}

	/**
	 * Whether one of these products hides its prices (fails closed: an unknown product hides them).
	 *
	 * @param int[] $productIds
	 * @return bool
	 */
	public static function productsHidePrices(array $productIds) {

		foreach ($productIds as $productId) {
			$visibility = ConfigboxConfiguratorApiHelper::productPriceVisibility((int) $productId);
			if (empty($visibility['prices'])) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a cart position (or, with none named, any position of the cart) is a product that hides
	 * its prices - read from the positions table, for callers that hold ids rather than the cart.
	 *
	 * @param int        $cartId
	 * @param int[]|null $positionIds null = every position of the cart
	 * @return bool
	 */
	public static function positionsHidePrices($cartId, $positionIds = null) {

		$db = KenedoPlatform::getDb();

		if ($positionIds === null) {
			$db->setPreparedQuery("SELECT `prod_id` FROM `#__cbx_cart_positions` WHERE `cart_id` = :cart", array('cart' => (int) $cartId));
		}
		else {
			$ids = array_map('intval', (array) $positionIds);
			if (!$ids) {
				return false;
			}
			$db->setPreparedQuery("SELECT `prod_id` FROM `#__cbx_cart_positions` WHERE `cart_id` = :cart AND `id` IN (:ids)", array('cart' => (int) $cartId, 'ids' => $ids));
		}

		return self::productsHidePrices(array_map('intval', (array) $db->loadResultList()));
	}

	/**
	 * Places the order of a cart. Somebody with an order limit - their company's, per order or per
	 * month - orders through a quote that is accepted at once: within the limit it becomes the order,
	 * above it the quote waits for an approval and ConfigboxCommerce2ApprovalRequired says so (the
	 * approvers are told). The one path, so ordering from the cart cannot slip past a limit accepting a
	 * quote would have met. Everybody else's cart is frozen into the order directly, as before.
	 *
	 * The caller has checked getBlocker() and the addresses.
	 *
	 * @param object $spec Commerce2FreezeService::freeze()'s spec of an order: cartId, authorPartyId,
	 *                     customerPartyId, billingAddressId, shippingAddressId, customerReference,
	 *                     buyerNote, costCenter
	 * @return int The order id
	 * @throws ConfigboxCommerce2ApprovalRequired above the limit - the quote is parked, not refused
	 * @throws KenedoValidationException when the cart cannot be ordered, with the reason
	 * @throws Exception on a storage failure
	 */
	public static function place($spec) {

		$authorPartyId = (int) $spec->authorPartyId;

		$customerBlocker = self::getCustomerBlocker($authorPartyId, (int) $spec->customerPartyId);
		if ($customerBlocker !== '') {
			throw new KenedoValidationException($customerBlocker);
		}

		$mandate = ConfigboxCommerce2Mandate::getMandate($authorPartyId);

		if ($mandate['perOrder'] === null && $mandate['perMonth'] === null) {
			return (int) Commerce2FreezeService::freeze($spec);
		}

		$quoteId = Commerce2QuoteService::createFromCart(array(
			'cartId'            => (int) $spec->cartId,
			'authorPartyId'     => $authorPartyId,
			'customerPartyId'   => (int) $spec->customerPartyId,
			'billingAddressId'  => !empty($spec->billingAddressId) ? (int) $spec->billingAddressId : null,
			'shippingAddressId' => !empty($spec->shippingAddressId) ? (int) $spec->shippingAddressId : null,
			'customerReference' => isset($spec->customerReference) ? $spec->customerReference : null,
			'buyerNote'         => isset($spec->buyerNote) ? $spec->buyerNote : null,
			'costCenter'        => isset($spec->costCenter) ? $spec->costCenter : null,
		));

		return (int) Commerce2QuoteService::accept($quoteId, $authorPartyId);
	}

}
