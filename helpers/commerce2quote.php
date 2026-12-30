<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2QuoteService — the life of a quote after the cart: how it gets its prices, who may see
 * it, and how it becomes an order.
 *
 * TWO WAYS A QUOTE IS PRICED.
 *
 *   auto        The calculation prices it the moment it is raised. The buyer sees the figures at once
 *               and can accept until `valid_until`.
 *   on_request  The quote is a REQUEST. Its lines are frozen with what the calculation said, but the
 *               buyer is shown none of it: the status is `requested`, and somebody at the store
 *               releases the prices - as calculated, or changed line by line - which is when the
 *               validity starts and the buyer may accept.
 *
 * Which one applies is decided ONCE, in resolvePricingMode(), and recorded on the quote:
 *
 *   1. a buyer whose customer group may not see prices always gets `on_request` - a quote must not
 *      be the way around the group's price gate;
 *   2. otherwise an approved sales partner's own setting, when it is not "as the store says";
 *   3. otherwise the store setting (`quote_pricing_mode`, default `auto`).
 *
 * THE PRICE GATE IS IN THE DATA. projectQuote() leaves the money keys OUT of a requested quote shown
 * to its buyer - absent, not zero - the same rule the configurator projections follow. Every buyer
 * surface (the storefront pages, the PDF, the storefront MCP tools) reads the quote through here, so
 * there is no second place to forget it.
 *
 * @see docs/internal/specs/com_configbox_agentic_procurement_spec.md
 */
class Commerce2QuoteService {

	const DEFAULT_VALIDITY_DAYS = 30;

	/** decline(): the store says no - final; the buyer may still copy the quote into a new request. */
	const DECLINE_FINAL = 'declined';

	/** decline(): sent back for changes - the buyer may amend it and ask again (same number, next revision). */
	const DECLINE_RETURN = 'returned';

	/** The longest message the store can send with a decline. */
	const STORE_MESSAGE_MAX_LENGTH = 5000;

	/** The longest order reference a buyer can give (the column's width). */
	const REFERENCE_MAX_LENGTH = 255;

	/** The longest cost centre a buyer can give (the column's width). */
	const COST_CENTER_MAX_LENGTH = 64;

	// ================================================================================================
	// Settings
	// ================================================================================================

	/** @return string auto | on_request - what the store prices quotes by when nothing narrower says. */
	public static function getStorePricingMode() {

		$mode = ConfigboxCommerce2Settings::get('quote_pricing_mode', 'auto');

		return ConfigboxCommerceEnums::isValid('quotePricingMode', $mode) ? $mode : 'auto';
	}

	/** @return int How many days a quote stays acceptable once it has prices. */
	public static function getValidityDays() {

		$days = (int) ConfigboxCommerce2Settings::get('quote_validity_days', self::DEFAULT_VALIDITY_DAYS);

		return ($days > 0) ? $days : self::DEFAULT_VALIDITY_DAYS;
	}

	/**
	 * Today in the store's time zone (Settings > Time zones, else the website's) - the calendar a quote's
	 * validity is counted in. A quote valid until 2027-01-31 can be accepted until the end of that day in
	 * the store's zone, wherever the buyer or the server is.
	 *
	 * @return string Y-m-d
	 */
	public static function storeToday() {
		return KenedoTimeHelper::getFormattedIn('now', 'Y-m-d', ConfigboxTimeZoneHelper::getStoreZoneName());
	}

	/**
	 * @return string Y-m-d - the validity of a quote that gets its prices today: the store's number of days
	 *                from today, in the store's zone.
	 */
	public static function defaultValidUntil() {
		$day = new DateTime(self::storeToday().' 12:00:00', new DateTimeZone('UTC'));
		$day->modify('+'.self::getValidityDays().' days');
		return $day->format('Y-m-d');
	}

	/**
	 * How a quote raised by this party, signed in as this ConfigBox user, gets its prices.
	 *
	 * @param int $authorPartyId The person raising it.
	 * @param int $cbUserId      Their ConfigBox user (decides the customer group); 0 = the current one.
	 * @return string auto | on_request
	 */
	public static function resolvePricingMode($authorPartyId, $cbUserId = 0) {

		if (ConfigboxPermissionHelper::canSeePricing($cbUserId ? (int) $cbUserId : null) == false) {
			return self::pickPricingMode(false, null);
		}

		$customerGroup = ConfigboxUserHelper::getGroupData(ConfigboxUserHelper::getGroupId($cbUserId ? (int) $cbUserId : null));

		return self::pickPricingMode(true, ConfigboxCommerce2Partner::getApprovedPartnerForParty($authorPartyId), $customerGroup);
	}

	/**
	 * The levels of the quote pricing, in order: a customer group that may not see prices, the sales
	 * partner's own choice, the customer group's ("Prices in quotes"), the store's. What resolvePricingMode()
	 * decides with, and what the forms say is in effect (ConfigboxInheritedValues::partnerPricingMode(),
	 * groupQuotePricing()).
	 *
	 * @param bool        $canSeePricing Whether the buyer's customer group may see prices
	 * @param object|null $partner       The sales partner's cbx_company row, null for none
	 * @param object|null $customerGroup The buyer's customer group (ConfigboxUserHelper::getGroupData()), null for none
	 * @return string auto | on_request
	 */
	public static function pickPricingMode($canSeePricing, $partner, $customerGroup = null) {

		if (!$canSeePricing) {
			return 'on_request';
		}

		if ($partner && isset($partner->pricing_mode) && ConfigboxCommerceEnums::isValid('quotePricingMode', $partner->pricing_mode)) {
			return $partner->pricing_mode;
		}

		if ($customerGroup && isset($customerGroup->quote_pricing_mode) && ConfigboxCommerceEnums::isValid('quotePricingMode', $customerGroup->quote_pricing_mode)) {
			return $customerGroup->quote_pricing_mode;
		}

		return self::getStorePricingMode();
	}

	// ================================================================================================
	// Raising
	// ================================================================================================

	/**
	 * Raise a quote from a cart.
	 *
	 * @param object|array $spec {
	 *     cartId:            int  (required)
	 *     authorPartyId:     int  the person raising it (required)
	 *     customerPartyId:   int  who it is for; defaults to the author (a quote for oneself)
	 *     billingAddressId:  int|null
	 *     shippingAddressId: int|null
	 *     customerReference: string|null  the buyer's own reference
	 *     buyerNote:         string|null
	 *     cbUserId:          int  the author's ConfigBox user; 0 = the current one
	 *     positionIds:       int[]|null  only these positions of the cart; null = the whole cart
	 *     buyer:             object|null "I'm buying as" (ConfigboxBuyerType::resolve()); null: the customer's kept one
	 * }
	 * @return int the quote id
	 * @throws KenedoValidationException when the customer or an address is not the author's to use
	 * @throws Exception on a storage failure
	 */
	public static function createFromCart($spec) {

		$spec = (object) $spec;

		$authorPartyId = isset($spec->authorPartyId) ? (int) $spec->authorPartyId : 0;
		$customerPartyId = !empty($spec->customerPartyId) ? (int) $spec->customerPartyId : $authorPartyId;

		// A cart that amends a quote the store sent back: that quote gets these lines (amendFromCart()).
		$amendsQuoteId = self::getQuoteAmendedByCart((int) $spec->cartId);
		if ($amendsQuoteId) {
			return self::amendFromCart($amendsQuoteId, $spec, $authorPartyId);
		}

		self::assertMayActFor($authorPartyId, $customerPartyId);

		$mode = self::resolvePricingMode($authorPartyId, isset($spec->cbUserId) ? (int) $spec->cbUserId : 0);

		// A product whose prices are hidden is priced by the store too: a calculated figure on the quote
		// would show what the product's own "Show prices" withholds (fails closed, like the storefront).
		if ($mode === 'auto' && ConfigboxCommerce2DirectOrder::positionsHidePrices((int) $spec->cartId, isset($spec->positionIds) ? $spec->positionIds : null)) {
			$mode = 'on_request';
		}

		$freeze = new stdClass();
		$freeze->cartId = (int) $spec->cartId;
		$freeze->targetType = 'quote';
		$freeze->authorPartyId = $authorPartyId;
		$freeze->customerPartyId = $customerPartyId;
		$freeze->createdByPartyId = $authorPartyId;
		$freeze->billingAddressId = self::usableAddressId(isset($spec->billingAddressId) ? $spec->billingAddressId : null, $authorPartyId, $customerPartyId);
		$freeze->shippingAddressId = self::usableAddressId(isset($spec->shippingAddressId) ? $spec->shippingAddressId : null, $authorPartyId, $customerPartyId);
		$freeze->source = 'native';
		$freeze->pricingMode = $mode;
		$freeze->customerReference = isset($spec->customerReference) ? $spec->customerReference : null;
		$freeze->buyerNote = isset($spec->buyerNote) ? $spec->buyerNote : null;
		$freeze->costCenter = isset($spec->costCenter) ? $spec->costCenter : null;
		// The currency asked for (an id or ISO code of an enabled currency); null decides as
		// ConfigboxDocumentCurrency::forNewDocument() says.
		$freeze->currencyId = isset($spec->currencyId) ? $spec->currencyId : null;
		// "I'm buying as" (ConfigboxBuyerType), as the request said it - frozen into the quote, carried into its order
		if (!empty($spec->buyer)) {
			$freeze->buyer = $spec->buyer;
			$freeze->buyerSource = $spec->buyer->fixed ? $spec->buyer->source : 'quote_request';
		}

		if (isset($spec->positionIds) && $spec->positionIds !== null) {
			$freeze->positionIds = (array) $spec->positionIds;
		}

		if ($mode === 'on_request') {
			// A request has no validity yet: the clock starts when the store names its prices.
			$freeze->status = 'requested';
			$freeze->validUntil = null;
		}
		else {
			$freeze->validUntil = self::defaultValidUntil();
		}

		$quoteId = Commerce2FreezeService::freeze($freeze);

		if ($mode === 'on_request') {
			self::markRequested((int) $quoteId);
		}

		ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::QUOTE_REQUESTED, (int) $quoteId, array(), array(), 'requested');
		self::tellObservers('onConfigboxCommerceQuoteRequested', array((int) $quoteId, 1));

		if ($mode === 'on_request') {
			self::tellPricers((int) $quoteId);
		}

		// The access e-mail of an account made with the request (nothing for anybody else)
		ConfigboxGuestAccount::sendOwedMail($authorPartyId);

		return (int) $quoteId;
	}

	/**
	 * Notes when the buyer asked for prices (requested_at - 3.8.190).
	 *
	 * @param int $quoteId
	 */
	protected static function markRequested($quoteId) {

		if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_quote', 'requested_at') == false) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_quote` SET `requested_at` = :now WHERE `id` = :id", array('now' => KenedoTimeHelper::getFormattedOnly('now', 'datetime'), 'id' => (int) $quoteId));
		$db->query();
	}

	/**
	 * Tells the store's observers what happened to a quote. It has happened: what goes wrong in an observer is logged
	 * and changes nothing about it.
	 *
	 * @param string $event
	 * @param array  $arguments
	 */
	public static function tellObservers($event, array $arguments) {
		try {
			KenedoObserver::triggerEvent($event, $arguments);
		}
		catch (Throwable $e) {
			KLog::log('An observer of '.$event.' failed ('.json_encode($arguments).'): '.$e->getMessage(), 'error');
		}
	}

	/**
	 * Tells the people who price quotes. Never throws: the request stands either way.
	 *
	 * @param int $quoteId
	 */
	protected static function tellPricers($quoteId) {
		try {
			ConfigboxQuotePricing::notifyRequested((int) $quoteId);
		}
		catch (Throwable $e) {
			KLog::log('Telling the pricers about quote '.(int) $quoteId.' failed: '.$e->getMessage(), 'error');
		}
	}

	// ================================================================================================
	// Copying and amending (the buyer's side)
	// ================================================================================================

	/**
	 * Puts the configurations of a quote into a new cart of the current visitor - each line configured
	 * as it was (answers the catalogue no longer accepts are left at the defaults), in its quantity.
	 *
	 * Copy: the cart is an ordinary one - asking for a quote from it raises a new quote.
	 * Amend ($amend, a quote the store returned for changes): the cart remembers the quote, and asking
	 * for a quote from it gives THAT quote the cart's lines - same number, next revision, prices asked
	 * for again (amendFromCart()).
	 *
	 * @param int  $quoteId
	 * @param int  $partyId The person (the quote must be one they can see)
	 * @param bool $amend
	 * @return array cartId, lines (title, quantity, cartPositionId | problem), linesCopied
	 * @throws KenedoNotFoundException when the quote is not theirs to see
	 * @throws KenedoValidationException when it cannot be amended
	 */
	public static function copyToCart($quoteId, $partyId, $amend = false) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = ".(int) $quoteId." AND ".self::visibilityCondition((int) $partyId));
		$quote = $db->loadObject();

		if (!$quote) {
			throw new KenedoNotFoundException('There is no quote with ID '.(int) $quoteId.' for this customer.');
		}

		if ($amend && $quote->status !== self::DECLINE_RETURN) {
			throw new KenedoValidationException(KText::_('QUOTE_AMEND_ONLY_RETURNED', 'Only a quote the store sent back for changes can be amended. Copy it into a new quote instead.'));
		}

		$db->setQuery("SELECT * FROM `#__cbx_quote_line` WHERE `quote_id` = ".(int) $quote->id." ORDER BY `ordering`, `id`");
		$lines = (array) $db->loadObjectList();

		if (!$lines) {
			throw new KenedoValidationException(KText::_('QUOTE_COPY_NO_LINES', 'This quote has no lines to copy.'));
		}

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		$cartId = (int) $cartModel->createCart();
		$cartModel->setSessionCartId($cartId);
		$cartModel->forgetMemoizedData();

		$positionModel = KenedoModel::getModel('ConfigboxModelCartPosition');
		$report = array();
		$copied = 0;

		foreach ($lines as $line) {

			$snapshot = json_decode((string) $line->product_snapshot, true);
			$entry = array(
				'title'    => (is_array($snapshot) && isset($snapshot['title'])) ? (string) $snapshot['title'] : '#'.(int) $line->product_id,
				'quantity' => (int) $line->quantity,
			);

			try {

				// Gone, or switched off (its questions are not loaded then, and the copy failed on the first of them)
				$product = ((int) $line->product_id > 0) ? ConfigboxCacheHelper::getProduct((int) $line->product_id) : null;
				if (!$product || (string) $product->published !== '1') {
					throw new Exception(KText::_('QUOTE_COPY_PRODUCT_GONE', 'This product is no longer offered.'));
				}

				$db->setQuery("SELECT `question_id`, `value` FROM `#__cbx_quote_line_config` WHERE `line_id` = ".(int) $line->id." AND `question_id` IS NOT NULL ORDER BY `ordering`, `id`");
				$selections = array();
				foreach ((array) $db->loadObjectList() as $config) {
					if ((string) $config->value !== '') {
						$selections[(int) $config->question_id] = (string) $config->value;
					}
				}

				$positionId = (int) $positionModel->createPosition($cartId, (int) $line->product_id, null, $selections);

				$db->setPreparedQuery("UPDATE `#__cbx_cart_positions` SET `finished` = 1, `quantity` = :quantity WHERE `id` = :id", array('quantity' => max(1, (int) $line->quantity), 'id' => $positionId));
				$db->query();

				$entry['cartPositionId'] = $positionId;
				$copied++;
			}
			catch (Exception $e) {
				$entry['problem'] = $e->getMessage();
			}

			$report[] = $entry;
		}

		if ($amend) {
			$db->setPreparedQuery("UPDATE `#__cbx_carts` SET `cbx_amends_quote_id` = :quote WHERE `id` = :cart", array('quote' => (int) $quote->id, 'cart' => $cartId));
			$db->query();
		}

		$cartModel->forgetMemoizedData();

		KLog::log('Quote '.$quote->quote_number.' '.($amend ? 'put into cart '.$cartId.' to be amended' : 'copied into cart '.$cartId).' by party '.(int) $partyId.' ('.$copied.' of '.count($lines).' line(s)).', 'debug');

		return array('cartId' => $cartId, 'lines' => $report, 'linesCopied' => $copied, 'quoteNumber' => (string) $quote->quote_number, 'amends' => (bool) $amend);
	}

	/**
	 * @param int $cartId
	 * @return int The quote this cart amends, 0 for none (or before 3.8.190)
	 */
	public static function getQuoteAmendedByCart($cartId) {

		if (!$cartId || ConfigboxUpdateHelper::tableFieldExists('#__cbx_carts', 'cbx_amends_quote_id') == false) {
			return 0;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `cbx_amends_quote_id` FROM `#__cbx_carts` WHERE `id` = :id", array('id' => (int) $cartId));

		return (int) $db->loadResult();
	}

	/**
	 * Gives a returned quote the lines of the cart that amends it: what it was is kept as a revision
	 * (#__cbx_quote_revision), the lines are replaced, and it asks for prices again - same number, the
	 * next revision, the store's earlier message moved into the revision.
	 *
	 * @param int    $quoteId
	 * @param object $spec          createFromCart()'s
	 * @param int    $authorPartyId The person amending
	 * @return int The quote's id
	 * @throws KenedoValidationException when the quote cannot be amended (any more)
	 */
	protected static function amendFromCart($quoteId, $spec, $authorPartyId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = ".(int) $quoteId." AND ".self::visibilityCondition((int) $authorPartyId));
		$quote = $db->loadObject();

		if (!$quote || $quote->status !== self::DECLINE_RETURN) {
			// The cart's mark is stale (the quote moved on): the cart becomes an ordinary request.
			$db->setPreparedQuery("UPDATE `#__cbx_carts` SET `cbx_amends_quote_id` = NULL WHERE `id` = :id", array('id' => (int) $spec->cartId));
			$db->query();
			return self::createFromCart($spec);
		}

		$cart = KenedoModel::getModel('ConfigboxModelCart')->getCartDetails((int) $spec->cartId);
		$positionIds = array();
		foreach (($cart && !empty($cart->positions)) ? $cart->positions : array() as $position) {
			$positionIds[] = (int) $position->id;
		}
		if (isset($spec->positionIds) && $spec->positionIds !== null) {
			$positionIds = array_values(array_intersect($positionIds, array_map('intval', (array) $spec->positionIds)));
		}

		if (!$positionIds) {
			throw new KenedoValidationException(KText::_('QUOTE_AMEND_EMPTY', 'The cart is empty - there is nothing to send with the amended quote.'));
		}

		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$revision = max(1, (int) $quote->revision);

		$db->startTransaction();

		try {

			// Sent once: a second request for the same cart waits here and gets this quote
			Commerce2FreezeService::claimCart((int) $spec->cartId);

			// What it was, before it changes.
			$db->setPreparedQuery("INSERT INTO `#__cbx_quote_revision` (`quote_id`, `revision`, `lines_snapshot`, `total_net`, `currency`, `status`, `store_message`, `declined_at`, `declined_by_user_id`, `declined_in_back_office`, `requested_at`, `created_at`)
				VALUES (:quote, :revision, :lines, :total, :currency, :status, :message, :declinedAt, :declinedBy, :declinedInBackOffice, :requestedAt, :now)", array(
				'quote'       => (int) $quote->id,
				'revision'    => $revision,
				'lines'       => json_encode(self::projectLines('#__cbx_quote_line', 'quote_id', '#__cbx_quote_line_config', (int) $quote->id, true), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
				'total'       => $quote->total_net,
				'currency'    => $quote->currency,
				'status'      => $quote->status,
				'message'     => $quote->store_message,
				'declinedAt'  => $quote->declined_at,
				'declinedBy'  => $quote->declined_by_user_id,
				'declinedInBackOffice' => $quote->declined_in_back_office,
				'requestedAt' => $quote->requested_at ? $quote->requested_at : $quote->created_at,
				'now'         => $now,
			));
			$db->query();

			$db->setQuery("DELETE FROM `#__cbx_quote_tax_rate` WHERE `quote_id` = ".(int) $quote->id);
			$db->query();
			$db->setQuery("DELETE FROM `#__cbx_quote_line` WHERE `quote_id` = ".(int) $quote->id);
			$db->query();

			// The amended quote is priced afresh, like a copy: the lines come from the cart at today's prices
			// (the approver's and the partner's line prices went with the old lines), and the store's quote
			// discount and the old cart's discount go too - appendToQuote() adds the new cart's discount to
			// what is there, so it must start from nothing. updateObject() skips NULLs: by hand.
			$db->setPreparedQuery("UPDATE `#__cbx_quote` SET `cart_discount` = 0, `total_discount` = 0, `discount_pct` = NULL,
				`released_at` = NULL, `released_by_user_id` = NULL, `released_in_back_office` = 0 WHERE `id` = :id", array('id' => (int) $quote->id));
			$db->query();

			Commerce2FreezeService::appendToQuote((int) $quote->id, (int) $spec->cartId, $positionIds);

			$params = array('now' => $now, 'revision' => $revision + 1, 'id' => (int) $quote->id);
			$note = '';
			if (isset($spec->buyerNote) && trim((string) $spec->buyerNote) !== '') {
				$note = ', `buyer_note` = :note';
				$params['note'] = trim((string) $spec->buyerNote);
			}

			// updateObject() skips NULLs - the store's answer is cleared by hand.
			$db->setPreparedQuery("UPDATE `#__cbx_quote` SET `status` = 'requested', `revision` = :revision, `requested_at` = :now, `valid_until` = NULL,
				`store_message` = NULL, `declined_at` = NULL, `declined_by_user_id` = NULL, `declined_in_back_office` = NULL".$note." WHERE `id` = :id", $params);
			$db->query();
			ConfigboxCommerceTouch::quote((int) $quote->id);

			// The cart became this quote.
			Commerce2FreezeService::nameCartDocument((int) $spec->cartId, 'quote', (int) $quote->id);
			$db->setPreparedQuery("UPDATE `#__cbx_carts` SET `cbx_amends_quote_id` = NULL WHERE `id` = :cart", array('cart' => (int) $spec->cartId));
			$db->query();

			$db->commitTransaction();
		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		KLog::log('Quote '.$quote->quote_number.' amended by party '.(int) $authorPartyId.' - revision '.($revision + 1).', '.count($positionIds).' line(s).', 'debug');

		ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::QUOTE_REQUESTED, (int) $quote->id, array(), array('revision' => $revision + 1), 'requested-r'.($revision + 1));
		self::tellObservers('onConfigboxCommerceQuoteRequested', array((int) $quote->id, $revision + 1));

		self::tellPricers((int) $quote->id);

		return (int) $quote->id;
	}

	/**
	 * @param int $quoteId
	 * @return array[] The revisions before the current one, oldest first: revision, lines, totalNet,
	 *                 currency, status, storeMessage, declinedAt, declinedBy (name), requestedAt
	 */
	public static function getRevisions($quoteId) {

		if (ConfigboxUpdateHelper::tableExists('#__cbx_quote_revision') == false) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_quote_revision` WHERE `quote_id` = :id ORDER BY `revision`, `id`", array('id' => (int) $quoteId));
		$out = array();

		foreach ((array) $db->loadObjectList() as $row) {
			$out[] = array(
				'revision'     => (int) $row->revision,
				'lines'        => self::decode($row->lines_snapshot),
				'totalNet'     => self::decimal($row->total_net),
				'currency'     => (string) $row->currency,
				'status'       => (string) $row->status,
				'storeMessage' => ($row->store_message !== null) ? (string) $row->store_message : null,
				'declinedAt'   => $row->declined_at,
				'declinedBy'   => ConfigboxQuotePricing::getDeclinerName($row),
				'requestedAt'  => $row->requested_at,
			);
		}

		return $out;
	}

	// ================================================================================================
	// Adding to a quote that exists
	// ================================================================================================

	/**
	 * The quotes somebody can still put a configuration in: for somebody of a sales partner those of their
	 * company, for anybody else the ones they raised for themselves - that nobody has committed to yet.
	 *
	 * "Open for lines" means, all of it:
	 *   - it is a quote of the person's sales partner company, or else one they raised and that is for them
	 *     (not one they merely can see: a colleague's, or one the store's staff made for them),
	 *   - it is still being put together: a draft with automatic pricing, a price request (manual pricing)
	 *     where the store names them - and the quote is priced the way a quote raised NOW would be,
	 *     so a line added to it gets its price the same way the others did,
	 *   - it has not expired,
	 *   - nobody is being asked to approve it.
	 * A quote that was sent with the store's prices, accepted, declined or turned into an order is
	 * closed: changing its lines would change what somebody already agreed to or is deciding on.
	 *
	 * @param int $authorPartyId The person
	 * @param int $cbUserId      Their ConfigBox user; 0 = the current one
	 * @param int $limit         The most to return, newest first; 0 = all
	 * @param string|null $mode  The pricing of the line to add (resolveLinePricingMode()); null = the person's own
	 * @return object[] id, quote_number, status, customer_party_id, customer_undisclosed, customer_reference, customer_name, total_net, line_count, created_at
	 */
	public static function getQuotesOpenForLines($authorPartyId, $cbUserId = 0, $limit = 0, $mode = null) {

		$partner = ConfigboxCommerce2Partner::getApprovedPartnerForParty((int) $authorPartyId);

		if ((int) $authorPartyId === 0) {
			return array();
		}

		$mode = ($mode === null) ? self::resolvePricingMode((int) $authorPartyId, (int) $cbUserId) : $mode;

		if ($partner) {
			$whose = "q.`sales_partner_id` = ".(int) $partner->id;
			// An employee who sees only their own quotes adds to their own quotes only.
			if (ConfigboxCommerce2PartnerTeam::seesAllDocuments((int) $authorPartyId) == false) {
				$whose .= ' AND '.ConfigboxCommerce2PartnerTeam::ownDocumentsCondition((int) $authorPartyId, 'q.');
			}
		}
		else {
			$whose = "q.`author_party_id` = ".(int) $authorPartyId." AND q.`customer_party_id` = ".(int) $authorPartyId." AND q.`sales_partner_id` IS NULL";
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT q.`id`, q.`quote_number`, q.`status`, q.`customer_party_id`, q.`customer_undisclosed`, q.`customer_reference`, q.`total_net`, q.`created_at`,
				p.`display_name` AS `customer_name`,
				(SELECT COUNT(*) FROM `#__cbx_quote_line` AS l WHERE l.`quote_id` = q.`id`) AS `line_count`
			FROM `#__cbx_quote` AS q
			LEFT JOIN `#__cbx_party` AS p ON p.`id` = q.`customer_party_id`
			WHERE ".$whose."
				AND q.`status` = :status
				AND q.`pricing_mode` = :mode
				AND (q.`valid_until` IS NULL OR q.`valid_until` >= :today)
				AND (q.`approval_status` IS NULL OR q.`approval_status` != :pending)
			ORDER BY q.`created_at` DESC, q.`id` DESC", array(
				'status'  => ($mode === 'on_request') ? 'requested' : 'draft',
				'mode'    => $mode,
				'today'   => self::storeToday(),
				'pending' => ConfigboxCommerce2Mandate::APPROVAL_PENDING,
			), 0, (int) $limit);
		$rows = $db->loadObjectList();

		return $rows ? $rows : array();
	}

	/**
	 * Puts one cart position into a quote as a further line. The position is frozen by the same code
	 * that freezes a whole cart, and the quote's totals and the partner's earnings follow.
	 *
	 * @param int $quoteId
	 * @param int $authorPartyId The person adding it
	 * @param int $cartId
	 * @param int $positionId    A finished position of that cart
	 * @param int $cbUserId      The person's ConfigBox user; 0 = the current one
	 * @throws KenedoValidationException when the quote is not one the person can still add to
	 * @throws Exception on a storage failure
	 */
	public static function addPositionToQuote($quoteId, $authorPartyId, $cartId, $positionId, $cbUserId = 0) {

		$lineMode = self::resolveLinePricingMode((int) $authorPartyId, (int) $cartId, (int) $positionId, (int) $cbUserId);

		if (self::isOpenForLines($quoteId, $authorPartyId, $cbUserId, $lineMode) == false) {

			// A product that hides its prices does not join a quote with calculated prices - its own quote is
			// priced by the store (createFromCart()).
			if ($lineMode === 'on_request' && self::resolvePricingMode((int) $authorPartyId, (int) $cbUserId) === 'auto' && self::isOpenForLines($quoteId, $authorPartyId, $cbUserId, 'auto')) {
				throw new KenedoValidationException(KText::_('COMMERCE2_QUOTE_LINE_PRICES_ON_REQUEST', 'This product\'s prices are given on request, so it cannot go into a quote with calculated prices. Start a new quote for it.'));
			}

			throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_QUOTE_CLOSED_FOR_LINES', 'Nothing can be added to that quote any more. Choose another one or start a new quote.'));
		}

		Commerce2FreezeService::appendToQuote((int) $quoteId, (int) $cartId, array((int) $positionId));
	}

	/**
	 * How a quote of one cart position gets its price: as the person's quotes do, and by the store wherever the
	 * product hides its prices - the rule createFromCart() raises a new quote by.
	 *
	 * @param int $authorPartyId
	 * @param int $cartId
	 * @param int $positionId
	 * @param int $cbUserId 0 = the current one
	 * @return string auto | on_request
	 */
	public static function resolveLinePricingMode($authorPartyId, $cartId, $positionId, $cbUserId = 0) {

		$mode = self::resolvePricingMode((int) $authorPartyId, (int) $cbUserId);

		return ($mode === 'auto' && ConfigboxCommerce2DirectOrder::positionsHidePrices((int) $cartId, array((int) $positionId))) ? 'on_request' : $mode;
	}

	/**
	 * Whether a quote is one this person can still add to - the check behind a quote id that comes from a request.
	 *
	 * @param int    $quoteId
	 * @param int    $authorPartyId
	 * @param int    $cbUserId
	 * @param string $mode auto | on_request
	 * @return bool
	 */
	protected static function isOpenForLines($quoteId, $authorPartyId, $cbUserId, $mode) {

		foreach (self::getQuotesOpenForLines($authorPartyId, $cbUserId, 0, $mode) as $quote) {
			if ((int) $quote->id === (int) $quoteId) {
				return true;
			}
		}

		return false;
	}

	/**
	 * A person may raise a document for themselves, or - as an agent - for a customer they keep.
	 *
	 * @param int $authorPartyId
	 * @param int $customerPartyId
	 * @throws KenedoValidationException
	 */
	public static function assertMayActFor($authorPartyId, $customerPartyId) {

		if ((int) $authorPartyId === 0) {
			throw new KenedoValidationException('A document needs somebody who raises it.');
		}

		if ((int) $customerPartyId === (int) $authorPartyId) {
			// Throws when this is a sales partner that has to name its customer.
			ConfigboxCommerce2Partner::resolveUndisclosedCustomer($authorPartyId, $customerPartyId);
			return;
		}

		if (ConfigboxCommerce2Party::agentOwnsCustomer($customerPartyId, $authorPartyId) == false) {
			throw new KenedoValidationException('That customer is not one of yours.');
		}

		// Owning a customer from before is not enough once a company's standing with the store is on
		// record: a partner that is waiting, rejected or suspended does not raise documents for others.
		$partner = ConfigboxCommerce2Partner::getPartnerForParty($authorPartyId);

		if ($partner && $partner->status !== ConfigboxCommerce2Partner::STATUS_APPROVED) {
			throw new KenedoValidationException('Your company is not approved as a sales partner (status: '.$partner->status.'), so it cannot raise documents for customers.');
		}

		// Nor does anybody outside a sales partner - owning a customer from before does not make an agent
		// (ConfigboxCommerce2Party::isAgent()); the store's staff may.
		if (!$partner && ConfigboxCommerce2Party::isStaffParty($authorPartyId) == false) {
			throw new KenedoValidationException(KText::_('COMMERCE2_STORE_NOT_AN_AGENT'));
		}
	}

	/**
	 * An address id from a caller, kept only when the author may use it for this customer: the author's own
	 * or their company's (ConfigboxModelAddress::mayUseAddress()), and for a customer that customer's own.
	 *
	 * @param int|null $addressId
	 * @param int      $authorPartyId
	 * @param int      $customerPartyId
	 * @return int|null
	 * @throws KenedoValidationException when an id was given and may not be used - silently dropping it
	 *                                   would put a document in the world with no address and no warning.
	 */
	public static function usableAddressId($addressId, $authorPartyId, $customerPartyId) {

		$addressId = (int) $addressId;

		if ($addressId === 0) {
			return null;
		}

		$model = KenedoModel::getModel('ConfigboxModelAddress');
		$isCustomersOwn = ((int) $customerPartyId !== (int) $authorPartyId && $model->addressBelongsToParty($addressId, $customerPartyId));

		if ($isCustomersOwn == false && $model->mayUseAddress($addressId, $authorPartyId) == false) {
			throw new KenedoValidationException(KText::_('COMMERCE2_ADDRESS_NOT_YOURS', 'That address is not one of yours, or it was removed already.'));
		}

		return $addressId;
	}

	// ================================================================================================
	// Reading
	// ================================================================================================

	/**
	 * The SQL condition for "a quote or order this person may see": raised by them or their company,
	 * raised for them or their company, raised for a customer they keep - or raised by anybody for the
	 * sales partner they work at. A partner's documents are the company's, not the employee's who
	 * happened to raise them: colleagues see them, and they stay when that employee leaves.
	 *
	 * Unless the partner says otherwise: an EMPLOYEE (not a supervisor) of a partner whose employees see
	 * only their own documents (ConfigboxCommerce2PartnerTeam::seesAllDocuments()) sees the quotes and
	 * orders they raised or bought themselves - nothing their colleagues raised, nothing the company
	 * raised in its own name. Every read path that goes through here narrows with it: the partner area's
	 * lists and counts, the document pages and PDFs, /v1/my, the MCP tools, approvals, spec search.
	 * "Their own" includes what they are asked to approve and what they decided - for that the condition
	 * needs to know the table: pass `$document` wherever it is known (see
	 * ConfigboxCommerce2PartnerTeam::ownDocumentsCondition()).
	 *
	 * @param int    $partyId
	 * @param string $alias    Table alias, with the dot (or '').
	 * @param string $document quote | order - the table the alias stands for; '' when not known.
	 * @return string
	 */
	public static function visibilityCondition($partyId, $alias = '', $document = '') {

		$condition = self::partyVisibilityCondition($partyId, $alias, $document);

		// An order that waits for its online payment is nobody's yet (ConfigboxCommerce2Provisional)
		if ($document === 'order') {
			$condition = "(".$condition." AND ".ConfigboxCommerce2Provisional::sqlVisible($alias).")";
		}

		return $condition;
	}

	/**
	 * visibilityCondition() for the people alone: who may see a document, provisional orders included - for the
	 * payment of one's own order that waits for its money (ConfigboxModelSalesOrder::getPayableOrderForParty()).
	 *
	 * @param int    $partyId
	 * @param string $alias
	 * @param string $document
	 * @return string
	 */
	public static function partyVisibilityCondition($partyId, $alias = '', $document = '') {

		$acting = ConfigboxCommerce2Party::getActingPartyIds($partyId);

		if (!$acting) {
			return '0';
		}

		// A sales partner's employee who sees only their own documents.
		if (ConfigboxCommerce2PartnerTeam::seesAllDocuments($partyId) == false) {
			return ConfigboxCommerce2PartnerTeam::ownDocumentsCondition($partyId, $alias, $document);
		}

		// The members of a buying company see each other's documents - that is what the company account is.
		$acting = array_values(array_unique(array_merge($acting, ConfigboxCommerce2Mandate::getColleagueIds($partyId))));

		$in = implode(',', $acting);

		$partner = ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId);
		$ofPartner = $partner ? " OR ".$alias."`sales_partner_id` = ".(int) $partner->id : '';

		return "(".$alias."`author_party_id` IN (".$in.") OR ".$alias."`customer_party_id` IN (".$in.")"
			." OR ".$alias."`customer_party_id` IN (SELECT `id` FROM `#__cbx_party` WHERE `owner_agent_party_id` IN (".$in."))".$ofPartner.")";
	}

	/**
	 * Whether the buyer of this quote may be shown its money yet.
	 *
	 * @param object $quote A cbx_quote row.
	 * @return bool
	 */
	public static function pricesAreReleased($quote) {

		if ($quote->status === 'requested') {
			return false;
		}

		// A manual-pricing request the store returned or declined without ever releasing prices
		// (3.8.190): the calculated figures are still no offer.
		if (in_array($quote->status, array(self::DECLINE_FINAL, self::DECLINE_RETURN), true)
			&& isset($quote->pricing_mode) && $quote->pricing_mode === 'on_request' && empty($quote->released_at)) {
			return false;
		}

		return true;
	}

	/** @var int[] Memo of groupIdOfParty(), by party id */
	protected static $groupIdOfParty = array();

	/**
	 * Whether the customer group that orders a quote has checkout switched off (Enable checkout) - then the
	 * quote does not become an order by accepting it (getAcceptBlocker()).
	 *
	 * The group that orders: the END CUSTOMER's, where the quote is for somebody else (a sales partner's
	 * quote for a customer) and that customer has a group - their account's (their company's group
	 * included, ConfigboxUserHelper::getGroupId()) or, for a customer without an account, their company
	 * record's. Otherwise the group of the person who raised it (the partner's own group for a partner's
	 * quote, the buyer's for a quote of their own).
	 *
	 * @param object $quote A cbx_quote row
	 * @return bool
	 */
	public static function buyerGroupMayNotOrder($quote) {

		$customerId = isset($quote->customer_party_id) ? (int) $quote->customer_party_id : 0;
		$authorId = isset($quote->author_party_id) ? (int) $quote->author_party_id : 0;

		$groupId = ($customerId && $customerId !== $authorId) ? self::groupIdOfParty($customerId) : 0;

		if (!$groupId) {
			$groupId = self::groupIdOfParty($authorId);
		}

		if (!$groupId) {
			return false;
		}

		$group = ConfigboxUserHelper::getGroupData($groupId);

		return ($group && empty($group->enable_checkout_order));
	}

	/**
	 * The customer group of a party: its ConfigBox account's, else its company record's. 0 for none.
	 *
	 * @param int $partyId
	 * @return int
	 */
	protected static function groupIdOfParty($partyId) {

		$partyId = (int) $partyId;

		if ($partyId === 0) {
			return 0;
		}

		if (isset(self::$groupIdOfParty[$partyId])) {
			return self::$groupIdOfParty[$partyId];
		}

		$groupId = 0;
		$cbUserIds = ConfigboxCommerce2Party::getCbUserIdsForParty($partyId);

		if ($cbUserIds) {
			$groupId = (int) ConfigboxUserHelper::getGroupId((int) max($cbUserIds));
		}
		else {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `customer_group_id` FROM `#__cbx_company` WHERE `party_id` = :party LIMIT 1", array('party' => $partyId));
			$groupId = (int) $db->loadResult();
		}

		return self::$groupIdOfParty[$partyId] = $groupId;
	}

	/**
	 * Whether a quote can be accepted right now, and if not, why - in a sentence for the buyer.
	 *
	 * @param object $quote
	 * @return string '' when it can be accepted
	 */
	public static function getAcceptBlocker($quote, $storeApproved = false) {

		if ($quote->status === 'converted' || !empty($quote->converted_order_id)) {
			return KText::_('COMMERCE2_QUOTE_BLOCKER_CONVERTED', 'This quote was already accepted.');
		}

		// An AI agent ordered it and the store has not looked at it yet (ConfigboxAgentAccess).
		if ($storeApproved == false && isset($quote->store_approval_status) && $quote->store_approval_status === ConfigboxAgentAccess::STORE_PENDING) {
			return KText::_('COMMERCE2_QUOTE_BLOCKER_STORE_APPROVAL', 'This order was placed by an AI agent and waits for our approval. We will write to you as soon as it is decided.');
		}

		// INTERIM, until the hand-off to the host's cart exists (commerce2-sales-partners-on-magento-proposal.md,
		// build step 3): where the host runs checkout, accept() must not reach convert(), which would make a
		// ConfigBox order the host knows nothing about. Remove with step 3.
		//
		// The one way through: an AI agent's order where the store lets agents place host orders - it
		// becomes a host order (accept(), placeHostOrderForQuote()), not a bare ConfigBox one. Whether it
		// IS the agent's order is settled in accept() once the stamp is known; a person accepting the
		// quote an agent prepared ends up at the same sentence there. The other way through: a purchasing
		// system's purchase order for the cart this quote froze.
		if (ConfigboxCommerce2Settings::hostOwnsCheckout() && !ConfigboxPunchoutOrderHelper::placesHostOrderFor($quote) && !(ConfigboxCommerce2Settings::agentsMayPlaceHostOrders() && (ConfigboxAgentAccess::getActingAgent() || !empty($quote->agent_accepted_at)))) {
			return KText::_('COMMERCE2_QUOTE_BLOCKER_HOST_CHECKOUT_PENDING', 'This quote cannot be accepted online yet. Please contact us to order it.');
		}

		if ($quote->status === 'requested') {
			return KText::_('COMMERCE2_QUOTE_BLOCKER_REQUESTED', 'The prices of this quote have not been released yet.');
		}

		if ($quote->status === 'declined') {
			return KText::_('COMMERCE2_QUOTE_BLOCKER_DECLINED', 'This quote was declined.');
		}

		if ($quote->status === self::DECLINE_RETURN) {
			return KText::_('COMMERCE2_QUOTE_BLOCKER_RETURNED', 'The store sent this quote back for changes. Amend it and ask for prices again.');
		}

		// A customer group without checkout orders nothing - not by accepting a quote either: "customer
		// groups without checkout cannot order, just getting quotes. The rest is handled off the
		// application" (Martin, 2026-12-16). They still see the quote and its PDF. The store's own
		// approval of an order (storeApproved) is staff and is not asked.
		if ($storeApproved == false && self::buyerGroupMayNotOrder($quote)) {
			return KText::_('COMMERCE2_QUOTE_BLOCKER_NO_CHECKOUT', 'To order, please contact us.');
		}

		// Past its validity the prices are no longer held: it cannot be accepted, only copied into a new
		// quote, which prices it afresh. An acceptance that came in time and only waits for an approval
		// (the buyer's approver, or the store's look at an agent's order) still goes through at the
		// quoted prices - acceptedBeforeExpiry().
		if (($quote->status === 'expired' || self::hasExpired($quote)) && !self::acceptedBeforeExpiry($quote)) {
			return self::getExpiredSentence($quote);
		}

		return '';
	}

	/**
	 * What a buyer reads about a quote that ran out - the same on the page, in the API and to an assistant.
	 *
	 * @param object $quote
	 * @return string
	 */
	public static function getExpiredSentence($quote) {

		$date = self::validUntilDate($quote);

		if ($date === '') {
			return KText::_('COMMERCE2_QUOTE_BLOCKER_EXPIRED', 'This quote has expired and can no longer be accepted. Copy it into a new quote - its prices are then worked out again.');
		}

		return sprintf(
			KText::_('COMMERCE2_QUOTE_BLOCKER_EXPIRED_ON', 'This quote expired on %s and can no longer be accepted. Copy it into a new quote - its prices are then worked out again.'),
			KenedoTimeHelper::getFormattedOnly($date, 'date')
		);
	}

	/**
	 * @param object $quote
	 * @return string The validity date (Y-m-d), '' for none
	 */
	public static function validUntilDate($quote) {

		if (empty($quote->valid_until) || substr((string) $quote->valid_until, 0, 4) === '0000') {
			return '';
		}

		return substr((string) $quote->valid_until, 0, 10);
	}

	/**
	 * @param object $quote
	 * @return bool Whether its validity date has passed - the end of that day in the store's time zone.
	 */
	public static function hasExpired($quote) {

		$date = self::validUntilDate($quote);

		if ($date === '') {
			return false;
		}

		return $date < self::storeToday();
	}

	/**
	 * @param object $quote
	 * @return bool Whether the quote ran out: past its validity (or marked so), not ordered, and no
	 *              acceptance from within its validity waits on an approval - it can only be copied.
	 */
	public static function isExpired($quote) {
		return empty($quote->converted_order_id)
			&& ($quote->status === 'expired' || (in_array($quote->status, array('draft', 'sent'), true) && self::hasExpired($quote)))
			&& !self::acceptedBeforeExpiry($quote);
	}

	/**
	 * Whether the buyer accepted the quote while it was valid, and the acceptance only waits for somebody
	 * to approve it: the buyer's own approver (above their order limit, approval_requested_at) or the
	 * store's look at an order an AI agent placed (store_approval_requested_at). Martin: "If acceptance
	 * happened before expiry, the price won't get recalculated" - the approval may then come after the
	 * validity date, and the order is made at the quoted prices.
	 *
	 * A purchase order (PunchOut) or a person accepting on their own counts at the moment it arrives.
	 *
	 * @param object $quote
	 * @return bool
	 */
	public static function acceptedBeforeExpiry($quote) {

		$date = self::validUntilDate($quote);

		if ($date === '') {
			return false;
		}

		$zone = ConfigboxTimeZoneHelper::getStoreZoneName();
		$inTime = function($time) use ($date, $zone) {
			return !empty($time) && substr((string) $time, 0, 4) !== '0000' && KenedoTimeHelper::getFormattedIn((string) $time, 'Y-m-d', $zone) <= $date;
		};

		$waits = array(ConfigboxCommerce2Mandate::APPROVAL_PENDING, ConfigboxCommerce2Mandate::APPROVAL_APPROVED);

		if (isset($quote->approval_status) && in_array((string) $quote->approval_status, $waits, true) && isset($quote->approval_requested_at) && $inTime($quote->approval_requested_at)) {
			return true;
		}

		if (isset($quote->store_approval_status) && in_array((string) $quote->store_approval_status, array(ConfigboxAgentAccess::STORE_PENDING, ConfigboxAgentAccess::STORE_APPROVED), true)
			&& isset($quote->store_approval_requested_at) && $inTime($quote->store_approval_requested_at)) {
			return true;
		}

		return false;
	}

	/** @var bool Whether markExpiredQuotes() ran in this request */
	protected static $expiredMarked = false;

	/**
	 * Gives the quotes whose validity ran out the status `expired` - so every list, filter, count and API
	 * that reads the status says so. Draft and sent quotes past their date that no acceptance waits on
	 * (acceptedBeforeExpiry()); once per request. Called before quotes are listed and by the cleanup.
	 *
	 * @param bool $force Run again in this request
	 * @return int How many quotes it marked
	 */
	public static function markExpiredQuotes($force = false) {

		if (self::$expiredMarked && !$force) {
			return 0;
		}
		self::$expiredMarked = true;

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_quote` WHERE `status` IN ('draft', 'sent') AND `valid_until` IS NOT NULL AND `valid_until` < :today AND `converted_order_id` IS NULL",
			array('today' => self::storeToday()));
		$rows = $db->loadObjectList();

		$ids = array();
		$was = array();
		foreach ($rows ? $rows : array() as $row) {
			if (self::validUntilDate($row) !== '' && !self::acceptedBeforeExpiry($row)) {
				$ids[] = (int) $row->id;
				$was[(int) $row->id] = (string) $row->status;
			}
		}

		if (!$ids) {
			return 0;
		}

		$db->setQuery("UPDATE `#__cbx_quote` SET `status` = 'expired' WHERE `id` IN (".implode(',', $ids).") AND `status` IN ('draft', 'sent')");
		$db->query();
		ConfigboxCommerceTouch::quote($ids);

		foreach ($ids as $id) {
			ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::QUOTE_EXPIRED, $id, array('status' => array($was[$id], 'expired')), array(), 'expired');
		}

		KLog::log('Quotes past their validity marked expired: '.implode(', ', $ids).'.', 'debug');

		return count($ids);
	}

	/**
	 * A quote as a program reads it: one shape for the storefront MCP tools, the webhooks and the PDF.
	 *
	 * Money is decimal strings. With $forBuyer, a quote whose prices are not released carries NO money
	 * keys at all (`pricesReleased: false` says why they are missing).
	 *
	 * @param int  $quoteId
	 * @param bool $forBuyer false = the store's own view, prices always present
	 * @return array|null null when there is no such quote
	 */
	public static function projectQuote($quoteId, $forBuyer = true) {
		return self::withAgentFacts($quoteId, self::projectQuoteBase($quoteId, $forBuyer));
	}

	/**
	 * projectQuote() for one reader: the customer of a sales partner reads the partner's prices, everybody
	 * else the store's (ConfigboxLinePrices::viewerOf()).
	 *
	 * @param int $quoteId
	 * @param int $partyId The reader
	 * @return array|null
	 */
	public static function projectQuoteForParty($quoteId, $partyId) {

		$projection = self::projectQuote($quoteId, true);

		if (!$projection || !isset($projection['totals'])) {
			return $projection;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = :id", array('id' => (int) $quoteId));
		$row = $db->loadObject();

		if ($row && ConfigboxLinePrices::viewerOf($row, (int) $partyId) === ConfigboxLinePrices::VIEWER_PARTNER_CUSTOMER) {
			return ConfigboxLinePrices::atCustomerPrices($projection, 'quote');
		}

		return $projection;
	}

	/**
	 * Adds what an AI agent had to do with a quote: which one raised it, and the store's approval of
	 * the order it placed.
	 *
	 * @param int        $quoteId
	 * @param array|null $projection
	 * @return array|null
	 */
	protected static function withAgentFacts($quoteId, $projection) {

		if (!is_array($projection)) {
			return $projection;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = ".(int) $quoteId);
		$row = $db->loadObject();

		if (!$row) {
			return $projection;
		}

		$label = ConfigboxAgentAccess::getAgentLabel($row);

		if ($label !== '') {
			$projection['placedByAgent'] = $label;
		}

		$storeApproval = ConfigboxAgentAccess::projectStoreApproval($row);

		if ($storeApproval) {
			$projection['storeApproval'] = $storeApproval;
		}

		return $projection;
	}

	/**
	 * @see projectQuote()
	 */
	protected static function projectQuoteBase($quoteId, $forBuyer = true) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = ".(int) $quoteId);
		$quote = $db->loadObject();

		if (!$quote) {
			return null;
		}

		$showPrices = (!$forBuyer || self::pricesAreReleased($quote));

		$out = array(
			'quoteId'           => (int) $quote->id,
			'quoteNumber'       => (string) $quote->quote_number,
			'status'            => (string) $quote->status,
			'pricingMode'       => (string) $quote->pricing_mode,
			'pricesReleased'    => self::pricesAreReleased($quote),
			'acceptable'        => (self::getAcceptBlocker($quote) === ''),
			// Past its validity: it can no longer be accepted, only copied into a new quote (priced again).
			'expired'           => self::isExpired($quote),
			'validUntil'        => (!empty($quote->valid_until) && substr((string) $quote->valid_until, 0, 4) !== '0000') ? substr((string) $quote->valid_until, 0, 10) : null,
			'createdAt'         => $quote->created_at,
			'updatedAt'         => $quote->updated_at,
			'releasedAt'        => $quote->released_at,
			'requestedAt'       => isset($quote->requested_at) ? $quote->requested_at : null,
			'revision'          => isset($quote->revision) ? (int) $quote->revision : 1,
			// What the store wrote back when it declined the request or returned it for changes - for the
			// buyer. (The store's internal note is NOT here, and must never be: this projection is what
			// every buyer and partner surface reads.)
			'storeMessage'      => (isset($quote->store_message) && $quote->store_message !== null && in_array($quote->status, array(self::DECLINE_FINAL, self::DECLINE_RETURN), true)) ? (string) $quote->store_message : null,
			'declinedAt'        => (isset($quote->declined_at) && in_array($quote->status, array(self::DECLINE_FINAL, self::DECLINE_RETURN), true)) ? $quote->declined_at : null,
			'mayAmend'          => ($quote->status === self::DECLINE_RETURN),
			'currency'          => (string) $quote->currency,
			'customerReference' => ($quote->customer_reference !== null) ? (string) $quote->customer_reference : null,
			'costCenter'        => (isset($quote->cost_center) && $quote->cost_center !== null) ? (string) $quote->cost_center : null,
			'approval'          => ConfigboxCommerce2Mandate::projectApproval($quote),
			'note'              => ($quote->buyer_note !== null) ? (string) $quote->buyer_note : null,
			'raisedBy'          => self::projectParty((int) $quote->author_party_id),
			'customer'          => self::projectParty((int) $quote->customer_party_id),
			'isForACustomer'    => ((int) $quote->author_party_id !== (int) $quote->customer_party_id || !empty($quote->customer_undisclosed)),
			'customerUndisclosed' => !empty($quote->customer_undisclosed),
			'billingAddress'    => ConfigboxAddressStoreFields::getPublicSnapshot($quote->billing_address_snapshot),
			'shippingAddress'   => ConfigboxAddressStoreFields::getPublicSnapshot($quote->shipping_address_snapshot),
			'orderId'           => !empty($quote->converted_order_id) ? (int) $quote->converted_order_id : null,
			'lines'             => self::projectLines('#__cbx_quote_line', 'quote_id', '#__cbx_quote_line_config', (int) $quote->id, $showPrices),
		);

		if ($showPrices) {
			$out['totals'] = array(
				'net'      => self::decimal($quote->total_net),
				'tax'      => self::decimal($quote->total_tax),
				// The tax per rate, from the quote's frozen rates - the rate goes wherever a tax amount is shown.
				'taxes'    => self::getTaxesByRate('quote', (int) $quote->id),
				'gross'    => self::decimal($quote->total_gross),
				'discount' => self::decimal($quote->total_discount),
				// A discount on the whole quote, per tax rate (ConfigboxDocumentDiscount) - empty without one.
				'discountByRate' => ConfigboxDocumentDiscount::getByRate('quote', (int) $quote->id),
			);
		}

		if (!$out['acceptable']) {
			$out['whyNotAcceptable'] = self::getAcceptBlocker($quote);
		}

		return $out;
	}

	/**
	 * The frozen lines of a quote or an order, with what was configured on each.
	 *
	 * @param string $lineTable
	 * @param string $fk
	 * @param string $configTable
	 * @param int    $docId
	 * @param bool   $showPrices
	 * @return array[]
	 */
	public static function projectLines($lineTable, $fk, $configTable, $docId, $showPrices) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `".$lineTable."` WHERE `".$fk."` = ".(int) $docId." ORDER BY `ordering`, `id`");
		$lines = $db->loadObjectList();

		if (!$lines) {
			return array();
		}

		$ids = array();
		foreach ($lines as $line) {
			$ids[] = (int) $line->id;
		}

		$db->setQuery("SELECT * FROM `".$configTable."` WHERE `line_id` IN (".implode(',', $ids).") ORDER BY `line_id`, `ordering`, `id`");
		$configs = $db->loadObjectList();

		$byLine = array();
		foreach ($configs ? $configs : array() as $config) {
			$byLine[(int) $config->line_id][] = $config;
		}

		$out = array();

		foreach ($lines as $line) {

			$product = self::decode($line->product_snapshot);

			$selections = array();

			foreach (isset($byLine[(int) $line->id]) ? $byLine[(int) $line->id] : array() as $config) {

				if ((int) $config->show_in_overviews !== 1) {
					continue;
				}

				$question = self::decode($config->question_snapshot);

				$selection = array(
					'questionId' => $config->question_id !== null ? (int) $config->question_id : null,
					'question'   => isset($question['question_title']) ? (string) $question['question_title'] : '',
					'value'      => (string) $config->output_value,
				);

				// What a single choice costs is the list price's composition: beside the store's own price for
				// the line it does not add up, and it is the store's business (ConfigboxLinePrices).
				if ($showPrices && (float) $config->price_net != 0.0 && ($line->price_override_net === null || $line->price_override_net === '')) {
					$selection['priceNet'] = self::decimal($config->price_net);
				}

				$selections[] = $selection;
			}

			$row = array(
				'lineId'     => (int) $line->id,
				'productId'  => $line->product_id !== null ? (int) $line->product_id : null,
				'title'      => isset($product['title']) ? (string) $product['title'] : '',
				'sku'        => isset($product['sku']) ? (string) $product['sku'] : '',
				'configurationCode' => (isset($line->configuration_code) && $line->configuration_code !== null) ? (string) $line->configuration_code : null,
				'quantity'   => (int) $line->quantity,
				'selections' => $selections,
				'updatedAt'  => $line->updated_at,
				// 'product', or 'delivery' for the document's delivery method (Rovexo\CbxCore\Sales\Delivery) - then
				// with 'delivery': the method as the document froze it
				'kind'       => (isset($line->line_kind) && $line->line_kind === 'delivery') ? 'delivery' : 'product',
			);

			if ($row['kind'] === 'delivery') {
				$row['delivery'] = array(
					'method'        => isset($product['methodTitle']) ? (string) $product['methodTitle'] : '',
					'methodId'      => !empty($product['methodId']) ? (int) $product['methodId'] : null,
					'carrier'       => isset($product['carrier']) ? (string) $product['carrier'] : '',
					'deliveryDays'  => isset($product['deliveryDays']) ? (int) $product['deliveryDays'] : null,
					'isPickup'      => !empty($product['isPickup']),
					'pickupAddress' => isset($product['pickupAddress']) ? (string) $product['pickupAddress'] : '',
					'pickupNote'    => isset($product['pickupNote']) ? (string) $product['pickupNote'] : '',
					'note'          => isset($product['note']) ? (string) $product['note'] : '',
				);
			}

			if ($showPrices) {
				$row['unitPriceNet'] = self::decimal(self::effectiveUnitNet($line));
				$row['lineTotalNet'] = self::decimal($line->line_total_net);
				$row['taxRate'] = self::decimal($line->tax_rate, 4);
				$row['taxAmount'] = self::decimal($line->tax_amount);
			}

			$out[] = $row;
		}

		return $out;
	}

	/**
	 * The tax of a quote or an order per rate - what a document shows next to each tax amount ("Tax 19%
	 * € 266.00"), one entry per rate when the document carries several.
	 *
	 * Read from the document's frozen tax-rate rows (cbx_quote_tax_rate / cbx_order_tax_rate), never from
	 * today's tax settings: a document keeps the rates it was made with. A document whose lines have no
	 * rate rows (older imports) falls back to the rates frozen on its lines. Rates are grouped at two
	 * decimals - a line's rate is derived from its tax and net amounts, so 18.9999 and 19.0000 are the
	 * same rate. Lines without tax (reverse charge, tax-free countries) carry no row and add nothing, so
	 * a tax-free document gives an empty list.
	 *
	 * @param string $docType 'quote' or 'order'
	 * @param int    $docId
	 * @return array[] list of {name: string, rate: string, taxable: string, amount: string}, by rate ascending;
	 *                 rate is a percentage as a decimal string ("19.00"), taxable the net amount taxed at it,
	 *                 amount the tax - decimal strings in the document's
	 *                 currency, name the tax name frozen with the rate (e.g. "Tax", in the language the
	 *                 document was made in)
	 */
	public static function getTaxesByRate($docType, $docId) {

		$isQuote = ($docType === 'quote');
		$fk = $isQuote ? 'quote_id' : 'order_id';
		$rateTable = $isQuote ? '#__cbx_quote_tax_rate' : '#__cbx_order_tax_rate';
		$lineTable = $isQuote ? '#__cbx_quote_line' : '#__cbx_order_line';

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT ROUND(`rate`, 2) AS `rate`, MIN(`tax_name`) AS `name`, SUM(`taxable_amount`) AS `taxable`, SUM(`tax_amount`) AS `amount`
			FROM `".$rateTable."`
			WHERE `".$fk."` = :docId AND `tax_amount` <> 0
			GROUP BY ROUND(`rate`, 2)
			ORDER BY ROUND(`rate`, 2)", array('docId' => (int) $docId));
		$rows = $db->loadObjectList();

		if (empty($rows)) {
			$db->setPreparedQuery("
				SELECT ROUND(`tax_rate`, 2) AS `rate`, '' AS `name`, SUM(`taxable_amount`) AS `taxable`, SUM(`tax_amount`) AS `amount`
				FROM `".$lineTable."`
				WHERE `".$fk."` = :docId AND `tax_amount` <> 0 AND `tax_rate` IS NOT NULL
				GROUP BY ROUND(`tax_rate`, 2)
				ORDER BY ROUND(`tax_rate`, 2)", array('docId' => (int) $docId));
			$rows = $db->loadObjectList();
		}

		$out = array();
		foreach ((array) $rows as $row) {
			$out[] = array(
				'name'   => ($row->name !== null && $row->name !== '') ? (string) $row->name : KText::_('COMMERCE2_TAXNAME_DEFAULT'),
				'rate'    => self::rateDecimal($row->rate),
				'taxable' => self::decimal($row->taxable),
				'amount'  => self::decimal($row->amount),
			);
		}

		// A rate made of several taxes (GST + PST ...): one entry per tax, with its own name (ConfigboxTaxRates)
		$expanded = ConfigboxTaxRates::expand($out, ConfigboxTaxRates::componentsOfDocument($docType, (int) $docId));
		if ($expanded !== $out) {
			foreach ($expanded as $index => $entry) {
				if (isset($entry['kind'])) {
					$expanded[$index] = array(
						'name'    => ($entry['name'] !== '') ? $entry['name'] : KText::_('COMMERCE2_TAXNAME_DEFAULT'),
						'rate'    => self::rateDecimal($entry['rate']),
						'taxable' => self::decimal($entry['taxable']),
						'amount'  => self::decimal($entry['amount']),
						'kind'    => $entry['kind'],
					);
				}
			}
			$out = $expanded;
		}

		return $out;
	}

	/**
	 * The label of one tax amount on a document: the rate with it ("VAT 19%"; a store outside the VAT
	 * world renames COMMERCE2_STORE_TAX_AT_RATE in its language overrides).
	 *
	 * @param string|float $rate percentage
	 * @return string
	 */
	public static function taxAtRateLabel($rate, $name = '') {
		// A tax with a name of its own (GST, PST, HST ...: ConfigboxTaxRates) is called by it
		$name = trim((string) $name);
		if (!self::isDefaultTaxName($name)) {
			return sprintf(KText::_('TAX_NAMED_AT_RATE', '%s %s'), $name, cbtaxrate((float) $rate));
		}
		return sprintf(KText::_('COMMERCE2_STORE_TAX_AT_RATE', 'VAT %s'), cbtaxrate((float) $rate));
	}

	/**
	 * A tax line of a summary that shows prices net or with tax: "VAT 19%" under a net total, "incl. 19 % VAT" when the
	 * prices include it - the checkout's summary and the payment page's "Your order".
	 *
	 * @param array $tax     One of getTaxesByRate(): rate, amount, name
	 * @param bool  $showNet The prices are shown without tax (ConfigboxPrices::groupShowsNet())
	 * @return string
	 */
	public static function taxLineLabel($tax, $showNet) {
		$name = isset($tax['name']) ? trim((string) $tax['name']) : '';
		if ($showNet) {
			return self::taxAtRateLabel($tax['rate'], $name);
		}
		if (!self::isDefaultTaxName($name)) {
			return sprintf(KText::_('CHECKOUT_TAX_NAMED_INCL_AT_RATE', 'incl. %1$s %2$s'), cbtaxrate((float) $tax['rate']), $name);
		}
		return sprintf(KText::_('CHECKOUT_TAX_INCL_AT_RATE', 'incl. %s VAT'), cbtaxrate((float) $tax['rate']));
	}

	/**
	 * Whether a tax's name is the usual one, not a name of its own (GST, PST ...: ConfigboxTaxRates).
	 *
	 * A document freezes its tax rows with the name COMMERCE2_TAXNAME_DEFAULT had in the language of the moment it was
	 * frozen ("Tax", "Steuer"). Read in another language that name is not the default of that language, and the page
	 * called the tax by it ("Tax 19%" on a German page). So the default's text in every language pack - and in the
	 * store's language overrides - counts as the default.
	 *
	 * @param string $name
	 * @return bool
	 */
	public static function isDefaultTaxName($name) {
		$name = trim((string) $name);
		if ($name === '' || $name === KText::_('COMMERCE2_TAXNAME_DEFAULT')) {
			return true;
		}
		return in_array($name, self::getDefaultTaxNames(), true);
	}

	/** @var string[]|null getDefaultTaxNames() of this request */
	protected static $defaultTaxNames = null;

	/**
	 * The text of COMMERCE2_TAXNAME_DEFAULT in every language pack and language override of the store. Read from the
	 * files once and kept in the CBX cache (purged with it).
	 *
	 * @return string[]
	 */
	protected static function getDefaultTaxNames() {

		if (self::$defaultTaxNames !== null) {
			return self::$defaultTaxNames;
		}

		$cacheKey = 'commerce2_default_tax_names';
		$cached = ConfigboxCacheHelper::getFromCache($cacheKey);
		if (is_array($cached)) {
			self::$defaultTaxNames = $cached;
			return $cached;
		}

		$files = array_merge(
			glob(KenedoPlatform::p()->getComponentDir('com_configbox').'/language/*/*.ini') ?: array(),
			glob(KenedoPlatform::p()->getDirCustomization().'/language_overrides/*/overrides.ini') ?: array()
		);

		$names = array();
		foreach ($files as $file) {
			$content = (string) @file_get_contents($file);
			if (preg_match('/^\s*COMMERCE2_TAXNAME_DEFAULT\s*=\s*"([^"]*)"/m', $content, $match)) {
				$names[] = trim($match[1]);
			}
		}
		$names = array_values(array_unique(array_filter($names, 'strlen')));

		ConfigboxCacheHelper::writeToCache($cacheKey, $names);
		self::$defaultTaxNames = $names;
		return $names;
	}

	/**
	 * @param int $partyId
	 * @return array|null id, name, and the company for a person who belongs to a sales partner.
	 */
	public static function projectParty($partyId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `kind`, `display_name`, `email`, `phone`, `tax_id`, `platform_user_id` FROM `#__cbx_party` WHERE `id` = ".(int) $partyId);
		$party = $db->loadObject();

		if (!$party) {
			return null;
		}

		// Somebody with a login often has no e-mail on the party itself: the account holds it.
		if (($party->email === null || $party->email === '') && !empty($party->platform_user_id)) {
			$db->setQuery("SELECT `billing_email` FROM `#__cbx_users` WHERE `platform_user_id` = ".(int) $party->platform_user_id." AND `is_temporary` = 0 ORDER BY `id` LIMIT 1");
			$accountEmail = (string) $db->loadResult();
			$party->email = ($accountEmail !== '') ? $accountEmail : null;
		}

		$out = array(
			'partyId' => (int) $party->id,
			'kind'    => (string) $party->kind,
			'name'    => (string) $party->display_name,
			'email'   => ($party->email !== null) ? (string) $party->email : null,
			'phone'   => ($party->phone !== null) ? (string) $party->phone : null,
			'taxId'   => ($party->tax_id !== null) ? (string) $party->tax_id : null,
		);

		$partner = ConfigboxCommerce2Partner::getPartnerForParty((int) $party->id);

		if ($partner && (int) $partner->party_id !== (int) $party->id) {
			$out['company'] = (string) $partner->company_name;
		}

		return $out;
	}

	// ================================================================================================
	// Releasing prices (the store's side)
	// ================================================================================================

	/**
	 * Release the prices of a requested quote, changing lines first where the store wants to.
	 *
	 * A line's override is its UNIT net price; the line total, its tax (at the line's frozen rate) and
	 * the quote totals follow. A line without an override keeps what the calculation said.
	 *
	 * @param int      $quoteId
	 * @param array    $unitNetByLineId  line id => unit net price (a string or number); missing or '' = keep
	 * @param string   $validUntil       'Y-m-d', or '' for the store's default validity from today
	 * @param int      $releasedByUserId The host user releasing (0 from the CLI)
	 * @param string   $reason           Why prices were changed, stored on each overridden line
	 * @return array The quote, as the store sees it (projectQuote with prices).
	 * @throws KenedoNotFoundException|KenedoValidationException
	 */
	public static function release($quoteId, array $unitNetByLineId = array(), $validUntil = '', $releasedByUserId = 0, $reason = '') {

		$quoteId = (int) $quoteId;
		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = ".$quoteId);
		$quote = $db->loadObject();

		if (!$quote) {
			throw new KenedoNotFoundException('There is no quote with ID '.$quoteId.'.');
		}

		if ($quote->status !== 'requested') {
			throw new KenedoValidationException('Quote '.$quote->quote_number.' is not waiting for prices (status: '.$quote->status.'). Only a requested quote can be released.');
		}

		$validUntil = trim((string) $validUntil);

		if ($validUntil === '') {
			$validUntil = self::defaultValidUntil();
		}
		elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $validUntil) || strtotime($validUntil) === false) {
			throw new KenedoValidationException(
				'The validity date must look like 2027-01-31.',
				array(array('field' => 'valid_until', 'label' => 'Valid until', 'message' => 'The validity date must look like 2027-01-31.'))
			);
		}
		elseif ($validUntil < self::storeToday()) {
			throw new KenedoValidationException(
				'The validity date is in the past.',
				array(array('field' => 'valid_until', 'label' => 'Valid until', 'message' => 'The validity date is in the past.'))
			);
		}

		$db->setQuery("SELECT * FROM `#__cbx_quote_line` WHERE `quote_id` = ".$quoteId." ORDER BY `ordering`, `id`");
		$lines = $db->loadObjectList();
		$lines = $lines ? $lines : array();

		// Validate every override before writing any.
		$overrides = array();

		foreach ($unitNetByLineId as $lineId => $value) {

			if ($value === null || trim((string) $value) === '') {
				continue;
			}

			$normalised = str_replace(',', '.', trim((string) $value));

			if (!is_numeric($normalised) || (float) $normalised < 0) {
				throw new KenedoValidationException(
					'"'.$value.'" is not a price.',
					array(array('field' => 'line_'.(int) $lineId, 'label' => 'Unit price', 'message' => '"'.$value.'" is not a price.'))
				);
			}

			$overrides[(int) $lineId] = round((float) $normalised, 4);
		}

		$knownIds = array();
		foreach ($lines as $line) {
			$knownIds[] = (int) $line->id;
		}

		foreach (array_keys($overrides) as $lineId) {
			if (!in_array($lineId, $knownIds, true)) {
				throw new KenedoValidationException('Line '.$lineId.' is not a line of quote '.$quote->quote_number.'.');
			}
		}

		// A price of the store's own needs the store to allow them (Settings > Quotes): without, a quote is
		// released at its calculated prices - a price sent that differs is refused, not quietly dropped.
		if (ConfigboxLinePrices::staffMaySetPrices() == false) {
			foreach ($lines as $line) {
				$lineId = (int) $line->id;
				if (array_key_exists($lineId, $overrides) && $overrides[$lineId] != round((float) $line->unit_price_net, 4)) {
					$text = KText::_('LINE_PRICES_STAFF_OFF', 'Your store does not let anybody set their own line prices: quotes keep the calculated prices (Settings > Quotes).');
					throw new KenedoValidationException($text, array(array('field' => ConfigboxLinePrices::fieldName($lineId), 'label' => KText::_('COMMERCE2_QUOTE_UNIT_PRICE_NET', 'Unit price, net'), 'message' => $text)));
				}
			}
		}

		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		$db->startTransaction();

		try {

			$repricedLineIds = array();

			foreach ($lines as $line) {

				$lineId = (int) $line->id;

				if (!array_key_exists($lineId, $overrides)) {
					continue;
				}

				// The calculated price sent back unchanged takes an own price off; any other is the store's
				// own price (ConfigboxLinePrices - the list price stays on the line).
				$unit = ($overrides[$lineId] == round((float) $line->unit_price_net, 4)) ? null : $overrides[$lineId];

				if (ConfigboxLinePrices::applyStorePrice($line, $unit, $releasedByUserId, $now, $reason)) {
					$repricedLineIds[] = $lineId;
				}
			}

			$db->setQuery("SELECT COALESCE(SUM(`line_total_net`), 0) AS `net`, COALESCE(SUM(`tax_amount`), 0) AS `tax` FROM `#__cbx_quote_line` WHERE `quote_id` = ".$quoteId);
			$sums = $db->loadObject();
			$totalNet = (float) $sums->net;
			$totalTax = (float) $sums->tax;

			// The tax per rate again, from the repriced lines - every rate, not just a one-rate quote.
			$breakdown = self::decode($quote->tax_breakdown);
			$jurisdiction = (is_array($breakdown) && isset($breakdown[0]['jurisdiction'])) ? (string) $breakdown[0]['jurisdiction'] : '';

			$update = new stdClass();
			$update->id = $quoteId;
			$update->status = 'sent';
			$update->valid_until = $validUntil;
			$update->released_at = $now;
			$backOfficeUserId = self::getAnsweringBackOfficeUserId($releasedByUserId);
			$inBackOffice = $backOfficeUserId ? 1 : 0;
			$releasedByUserId = $backOfficeUserId ?: $releasedByUserId;
			$update->released_by_user_id = $releasedByUserId ? (int) $releasedByUserId : null;
			$update->released_in_back_office = $inBackOffice;
			$update->total_net = round($totalNet, 4);
			$update->total_tax = round($totalTax, 4);
			$update->total_gross = round($totalNet + $totalTax, 4);
			$update->tax_breakdown = Commerce2FreezeService::buildTaxBreakdown('quote', $quoteId, $jurisdiction);
			$db->updateObject('#__cbx_quote', $update, 'id');

			// The quote's discount - the cart's amount and its own percentage - over the lines at their new prices.
			ConfigboxDocumentDiscount::reapply('quote', $quoteId);
			ConfigboxLinePrices::refreshListTotals('quote', $quoteId);

			// Other prices, other earnings (same percentages - they were frozen when it was raised).
			Commerce2CommissionService::applyToDocument('quote', $quoteId);

			// The repriced lines and the quote; lines whose price stayed keep their time.
			ConfigboxCommerceTouch::quote($quoteId);
			ConfigboxCommerceTouch::quoteLine($repricedLineIds);

			$db->commitTransaction();

		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		KLog::log('Quote '.$quote->quote_number.' released by user '.(int) $releasedByUserId.' ('.count($overrides).' line price(s) given).', 'debug');

		$projection = self::projectQuote($quoteId, false);

		ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::QUOTE_PRICES_RELEASED, (int) $quoteId, array(), array('reason' => ($reason !== '') ? (string) $reason : null), $now);
		self::tellObservers('onConfigboxCommerceQuotePricesReleased', array((int) $quoteId, (int) $releasedByUserId));

		// The buyer is told - once, here: a release happens once per request (only a requested quote
		// can be released), and saving prices without releasing them tells nobody.
		ConfigboxQuotePricing::notifyBuyerOfRelease((int) $quoteId);

		return $projection;
	}

	/**
	 * Where the back office has users of its own (Magento's admin), an answer given there is the admin user's: the
	 * platform's account is nobody in that request. Not for an API token or the command line (no back-office user),
	 * nor for somebody acting for another (ConfigboxApprovals::actAs()).
	 *
	 * @param int $byUserId The host user who answers, 0 for none
	 * @return int The back-office user whose answer it is; 0 when it is the host user's or nobody's
	 */
	protected static function getAnsweringBackOfficeUserId($byUserId) {

		return \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Approvals\AnsweringBackOfficeUser::class)->getId((int) $byUserId);
	}

	/**
	 * Answer a quote request without prices: declined for good (DECLINE_FINAL), or sent back for
	 * changes (DECLINE_RETURN) - the buyer may then amend it and ask again. The message is for the
	 * buyer: it is on their quote page and in the e-mail they get.
	 *
	 * @param int    $quoteId
	 * @param string $message  Required - what the problem is
	 * @param string $outcome  DECLINE_FINAL | DECLINE_RETURN
	 * @param int    $byUserId The host user deciding (0 from the CLI)
	 * @return array The quote, as the store sees it
	 * @throws KenedoNotFoundException|KenedoValidationException
	 */
	public static function decline($quoteId, $message, $outcome = self::DECLINE_FINAL, $byUserId = 0) {

		$quoteId = (int) $quoteId;
		$message = trim((string) $message);
		$outcome = ($outcome === self::DECLINE_RETURN) ? self::DECLINE_RETURN : self::DECLINE_FINAL;

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = ".$quoteId);
		$quote = $db->loadObject();

		if (!$quote) {
			throw new KenedoNotFoundException('There is no quote with ID '.$quoteId.'.');
		}

		if ($quote->status !== 'requested') {
			throw new KenedoValidationException('Quote '.$quote->quote_number.' is not waiting for prices (status: '.$quote->status.'). Only a requested quote can be declined or returned.');
		}

		if ($message === '') {
			$text = KText::_('QUOTE_DECLINE_MESSAGE_REQUIRED', 'Write the customer what the problem is - the message goes to them with the decision.');
			throw new KenedoValidationException($text, array(array('field' => 'store_message', 'label' => KText::_('QUOTE_DECLINE_MESSAGE', 'Message to the customer'), 'message' => $text)));
		}

		if (mb_strlen($message) > self::STORE_MESSAGE_MAX_LENGTH) {
			$message = mb_substr($message, 0, self::STORE_MESSAGE_MAX_LENGTH);
		}

		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$backOfficeUserId = self::getAnsweringBackOfficeUserId($byUserId);
		$byUserId = $backOfficeUserId ?: $byUserId;

		$db->setPreparedQuery("UPDATE `#__cbx_quote` SET `status` = :status, `store_message` = :message, `declined_at` = :now, `declined_by_user_id` = :by, `declined_in_back_office` = :inBackOffice WHERE `id` = :id AND `status` = 'requested'", array(
			'status'  => $outcome,
			'message' => $message,
			'now'     => $now,
			'by'      => $byUserId ? (int) $byUserId : null,
			'inBackOffice' => $backOfficeUserId ? 1 : 0,
			'id'      => $quoteId,
		));
		$db->query();
		ConfigboxCommerceTouch::quote($quoteId);

		KLog::log('Quote '.$quote->quote_number.' '.$outcome.' by user '.(int) $byUserId.'.', 'debug');

		$projection = self::projectQuote($quoteId, false);

		ConfigboxWebhookEvents::emit(($outcome === self::DECLINE_RETURN) ? ConfigboxWebhookEvents::QUOTE_RETURNED : ConfigboxWebhookEvents::QUOTE_DECLINED, $quoteId, array(), array('message' => $message), $now);
		self::tellObservers(($outcome === self::DECLINE_RETURN) ? 'onConfigboxCommerceQuoteReturned' : 'onConfigboxCommerceQuoteDeclined', array($quoteId, $message, (int) $byUserId));

		try {
			ConfigboxQuotePricing::notifyBuyerOfDecline($quoteId);
		}
		catch (Throwable $e) {
			KLog::log('Telling the buyer that quote '.$quote->quote_number.' was '.$outcome.' failed: '.$e->getMessage(), 'error');
		}

		return $projection;
	}

	// ================================================================================================
	// Accepting (the buyer's side)
	// ================================================================================================

	/**
	 * Everything that decides whether a quote may become an order now, before it is made: the quote can be accepted
	 * (getAcceptBlocker()), the person may order, an AI agent's stamp, the person's order limit (above it the quote is
	 * parked for the approvers - ConfigboxCommerce2ApprovalRequired) and the store's look at an agent's order. The
	 * buyer's reference is written on the quote. accept() and acceptForPayment() both go through it.
	 *
	 * @param object      $quote             The cbx_quote row (the agent stamp is updated on it)
	 * @param int         $partyId
	 * @param string|null $customerReference
	 * @param bool        $mandateChecked
	 * @param bool        $storeApproved
	 * @return int|null An order id when an approver accepting it decided it (ConfigboxCommerce2Mandate::decide()), else null
	 * @throws KenedoValidationException|ConfigboxCommerce2ApprovalRequired
	 */
	protected static function clearForOrder($quote, $partyId, $customerReference, $mandateChecked, $storeApproved) {

		$quoteId = (int) $quote->id;
		$db = KenedoPlatform::getDb();

		$blocker = self::getAcceptBlocker($quote, $storeApproved);

		// Accepted in another window a moment ago: whoever asks again is told which order it became
		if ($blocker !== '' && !empty($quote->converted_order_id)) {
			throw new ConfigboxCommerceAlreadyOrdered('quote', $quoteId, (string) $quote->quote_number, $blocker);
		}

		if ($blocker !== '') {

			// Say it on the record too, so the list stops offering a quote that ran out.
			if ($quote->status !== 'expired' && self::hasExpired($quote) && empty($quote->converted_order_id) && !self::acceptedBeforeExpiry($quote)) {
				$db->setQuery("UPDATE `#__cbx_quote` SET `status` = 'expired' WHERE `id` = ".$quoteId." AND `status` IN ('draft', 'sent')");
				$db->query();
				if ((int) $db->getAffectedRows() > 0) {
					ConfigboxCommerceTouch::quote($quoteId);
				}
			}

			throw new KenedoValidationException($blocker);
		}

		$orderBlocker = ConfigboxCommerce2Partner::getPermissionOrderBlocker($partyId);

		if ($orderBlocker !== '') {
			throw new KenedoValidationException($orderBlocker);
		}

		// WHO ASKS TO TURN IT INTO AN ORDER: an AI agent, or the person. Written on the quote now, so it
		// is still known when somebody approves a parked order later - the order then carries the
		// agent's stamp, and the store's own approval (below) knows it is an agent's order.
		$agent = ConfigboxAgentAccess::getActingAgent();
		$hasStamp = property_exists($quote, 'agent_accepted_at');

		if ($hasStamp && $mandateChecked == false && $storeApproved == false) {

			if ($agent) {

				// The store declined this very order: an agent does not simply ask again.
				if ((string) $quote->store_approval_status === ConfigboxAgentAccess::STORE_DECLINED) {
					throw new KenedoValidationException(trim(KText::_('COMMERCE2_QUOTE_STORE_DECLINED', 'The store declined this order when an AI agent placed it. The customer can order it themselves in the shop, or ask the store.').' '.(string) $quote->store_approval_note));
				}

				// Where the order will be a host order, everything that would stop it is said NOW, to the
				// agent - not later to the staff member approving it, nor after the customer approved it.
				// The platform builds the order without placing it (account, products, prices, shipping).
				if (ConfigboxCommerce2Settings::hostOwnsCheckout()) {
					KenedoPlatform::p()->checkHostOrderForQuote($quoteId, $partyId);
				}

				ConfigboxAgentAccess::stamp('#__cbx_quote', $quoteId, true);
				$quote->agent_accepted_at = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
			}
			elseif (!empty($quote->agent_accepted_at) && (string) $quote->approval_status !== ConfigboxCommerce2Mandate::APPROVAL_PENDING
				&& (string) $quote->store_approval_status !== ConfigboxAgentAccess::STORE_APPROVED) {
				// The person orders it themselves after all: it is their order, not the agent's. Not so for the agent's order
				// the store approved, which its customer checks out and pays: that stays the agent's order.
				$db->setQuery("UPDATE `#__cbx_quote` SET `agent_accepted_at` = NULL WHERE `id` = ".$quoteId);
				$db->query();
				ConfigboxCommerceTouch::quote($quoteId);
				$quote->agent_accepted_at = null;
			}
		}

		// What the person - or the assistant acting for them - may order alone. Above it the quote is
		// parked and the approvers are told; the exception says so, it does not refuse.
		if ($mandateChecked == false) {

			if ((string) $quote->approval_status === ConfigboxCommerce2Mandate::APPROVAL_PENDING) {

				// Somebody who may approve it accepting it IS the approval. Where its requester pays first the approval
				// makes no order (Mandate::decide()): the quote is approved now and this acceptance goes on with it.
				if (ConfigboxCommerce2Mandate::getDecisionBlocker($quote, $partyId, true) === '') {
					$decidedOrderId = (int) ConfigboxCommerce2Mandate::decide($quoteId, $partyId, true, '', true);
					if ($decidedOrderId) {
						return $decidedOrderId;
					}
					$quote->approval_status = ConfigboxCommerce2Mandate::APPROVAL_APPROVED;
				}
				else {
					throw new KenedoValidationException(KText::_('COMMERCE2_APPROVAL_ALREADY_WAITING', 'This order is already waiting for an approval.'));
				}
			}

			// An approval given for this quote counts: its prices are fixed, so the amount approved is the amount
			// ordered (net prices and discount are the quote's). No second one.
			$excess = ((string) $quote->approval_status === ConfigboxCommerce2Mandate::APPROVAL_APPROVED)
				? null
				: ConfigboxCommerce2Mandate::getExcess($partyId, ConfigboxDocumentCurrency::toBase($quote->total_net, $quote), true);

			if ($excess) {

				if ($customerReference !== null && trim((string) $customerReference) !== '') {
					$db->setQuery("UPDATE `#__cbx_quote` SET `customer_reference` = '".$db->getEscaped(mb_substr(trim((string) $customerReference), 0, 255))."' WHERE `id` = ".$quoteId);
					$db->query();
					ConfigboxCommerceTouch::quote($quoteId);
				}

				ConfigboxCommerce2Mandate::requestApproval($quoteId, $partyId, $excess);

				throw new ConfigboxCommerce2ApprovalRequired($quoteId, $excess);
			}
		}

		if ($customerReference !== null && trim((string) $customerReference) !== '') {
			$db->setQuery("UPDATE `#__cbx_quote` SET `customer_reference` = '".$db->getEscaped(mb_substr(trim((string) $customerReference), 0, 255))."' WHERE `id` = ".$quoteId);
			$db->query();
			ConfigboxCommerceTouch::quote($quoteId);
		}

		// THE STORE'S OWN LOOK AT AN AGENT'S ORDER, after the customer's side is settled (their limits
		// first, the store second). Where the store holds agent orders the quote is parked once more -
		// for the store this time - and becomes the order when staff approve it. Nothing is numbered,
		// reserved or paid before that: there is no order yet.
		// Approved by the store already (its customer pays first and checks the approved order out): it counts.
		$storeSaidYes = (isset($quote->store_approval_status) && (string) $quote->store_approval_status === ConfigboxAgentAccess::STORE_APPROVED);
		if ($storeApproved == false && $storeSaidYes == false && $hasStamp && !empty($quote->agent_accepted_at) && ConfigboxAgentAccess::holdsAgentOrders()) {
			throw new ConfigboxCommerce2ApprovalRequired($quoteId, ConfigboxAgentAccess::requestStoreApproval($quoteId, $partyId));
		}

		return null;
	}

	/**
	 * A quote accepted in the checkout and paid online (ConfigboxControllerCommerce2Checkout with quote_id): the same
	 * checks as accept() (clearForOrder()), then a copy that waits for its payment (Commerce2ConvertService::convert()
	 * with $provisional). The quote stays open; it becomes accepted with the order once the payment went through
	 * (finishPaidQuote()). A cancelled payment leaves the quote as it was.
	 *
	 * @param int  $quoteId
	 * @param int  $partyId        The person accepting
	 * @param bool $mandateChecked The quote's approval was given already (checkoutApprovalCounts())
	 * @param object|null $treatment The tax for the addresses chosen, for a quote that names none (Commerce2ConvertService::convert())
	 * @return int The provisional order id - or, where the person is the approver of the quote's pending approval and
	 *             accepting it decided it, the order that made (not provisional: the caller sends them to it)
	 * @throws KenedoNotFoundException|KenedoValidationException|ConfigboxCommerce2ApprovalRequired
	 */
	public static function acceptForPayment($quoteId, $partyId, $mandateChecked = false, $treatment = null) {

		$quote = self::loadForAccept($quoteId, $partyId);

		if (ConfigboxCommerce2Settings::hostOwnsCheckout()) {
			throw new KenedoValidationException(KText::_('COMMERCE2_QUOTE_BLOCKER_HOST_CHECKOUT_PENDING', 'This quote cannot be accepted online yet. Please contact us to order it.'));
		}

		$decided = self::clearForOrder($quote, $partyId, null, $mandateChecked, false);
		if ($decided !== null) {
			return $decided;
		}

		return (int) Commerce2ConvertService::convert((int) $quote->id, true, $treatment);
	}

	/**
	 * The checks of accepting a quote, before its checkout (an assistant's cbx_shop_accept_quote for a customer who
	 * pays first): clearForOrder() - above the order limit the quote is parked for the approvers, an assistant's
	 * order for the store - without making an order. The checkout makes it.
	 *
	 * @param int $quoteId
	 * @param int $partyId
	 * @return int|null An order id where an approver accepting it decided it, else null
	 * @throws KenedoNotFoundException|KenedoValidationException|ConfigboxCommerce2ApprovalRequired
	 */
	public static function prepareCheckout($quoteId, $partyId) {
		return self::clearForOrder(self::loadForAccept($quoteId, $partyId), $partyId, null, false, false);
	}

	/**
	 * The paid copy of a quote became its order (ConfigboxCommerce2Provisional::finishPromotion()): the quote is
	 * accepted now, as accept() would have done it.
	 *
	 * @param int $orderId
	 * @param int $quoteId
	 */
	public static function finishPaidQuote($orderId, $quoteId) {

		if (!Commerce2ConvertService::linkPaidCopy($orderId, $quoteId)) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = :id", array('id' => (int) $quoteId));
		$quote = $db->loadObject();
		if ($quote) {
			self::carryApproval($quote, $orderId);
		}

		KLog::log('Quote '.(int) $quoteId.' accepted in the checkout and paid -> order '.(int) $orderId.'.', 'debug');

		ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::QUOTE_ACCEPTED, (int) $quoteId, array(), array('orderId' => (int) $orderId), 'accepted');
		self::tellObservers('onConfigboxCommerceQuoteAccepted', array((int) $quoteId, (int) $orderId));
	}

	/**
	 * An approved quote's approver goes onto its order (approved_by_party_id).
	 *
	 * @param object $quote
	 * @param int    $orderId
	 */
	protected static function carryApproval($quote, $orderId) {
		if ((string) $quote->approval_status !== ConfigboxCommerce2Mandate::APPROVAL_APPROVED || empty($quote->approval_decided_by_party_id)) {
			return;
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_order` SET `approved_by_party_id` = :by WHERE `id` = :id AND `approved_by_party_id` IS NULL",
			array('by' => (int) $quote->approval_decided_by_party_id, 'id' => (int) $orderId));
		$db->query();
		ConfigboxCommerceTouch::order((int) $orderId);
	}

	/**
	 * The link of a quote's checkout (ConfigboxControllerCommerce2Checkout with quote_id): its lines and prices as
	 * quoted, the addresses prefilled from it.
	 *
	 * @param int $quoteId
	 * @return string internal URL (not routed)
	 */
	/**
	 * @param object $quote
	 * @return bool whether the quote names an address with a country - what its tax was worked out for. A quote
	 *              without one was taxed provisionally; in its checkout the tax follows the address chosen.
	 */
	public static function namesAddress($quote) {

		foreach (array('billing_address_snapshot', 'shipping_address_snapshot') as $key) {
			$address = !empty($quote->$key) ? json_decode((string) $quote->$key, true) : null;
			if (is_array($address) && !empty($address['country_code'])) {
				return true;
			}
		}

		return false;
	}

	/**
	 * How a quote is taxed for other addresses (its checkout): ConfigboxTaxTreatment's answer.
	 *
	 * @param object    $quote
	 * @param int|array $billing  a saved address's id, or a typed address's fields
	 * @param int|array $shipping the same; empty: the billing address
	 * @return object
	 */
	public static function treatmentForAddresses($quote, $billing, $shipping) {

		$snapshot = function($address) {
			if (is_array($address)) {
				return json_encode($address, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
			}
			return $address ? Commerce2FreezeService::addressSnapshot((int) $address) : null;
		};

		$doc = clone $quote;
		$doc->billing_address_snapshot = $snapshot($billing);
		$doc->shipping_address_snapshot = $snapshot($shipping ?: $billing);

		return Commerce2FreezeService::documentTreatment(new stdClass(), $doc);
	}

	/**
	 * Whether an address chosen in a quote's checkout is the one the quote was made for. Its tax is part of the offer
	 * then and holds as it was quoted - also where the store would find another rate for the place today.
	 *
	 * @param object    $quote
	 * @param int|array $billing  as treatmentForAddresses()
	 * @param int|array $shipping
	 * @return bool
	 */
	public static function isQuotedAddress($quote, $billing, $shipping) {

		$quoted = json_decode((string) ($quote->shipping_address_snapshot ?: $quote->billing_address_snapshot), true);
		$chosen = $shipping ?: $billing;
		$chosen = is_array($chosen) ? $chosen : json_decode((string) Commerce2FreezeService::addressSnapshot((int) $chosen), true);

		if (!is_array($quoted) || !is_array($chosen)) {
			return false;
		}

		foreach (array('line1', 'postal_code', 'city', 'country_code', 'subdivision_code') as $key) {
			if (mb_strtolower(trim((string) ($quoted[$key] ?? ''))) !== mb_strtolower(trim((string) ($chosen[$key] ?? '')))) {
				return false;
			}
		}

		// The same street and city in another county than the quote names
		if (!empty($quoted['county_id']) && ConfigboxAddressPlace::find($quoted) != ConfigboxAddressPlace::find($chosen)) {
			return false;
		}

		$before = Commerce2FreezeService::documentTreatment(new stdClass(), $quote);
		$now = static::treatmentForAddresses($quote, $billing, $shipping);

		return ((string) $before->kind === (string) $now->kind && (bool) $before->exempt === (bool) $now->exempt);
	}

	/**
	 * A document taxed again for a treatment: every line's tax, the tax rows, the discount's split and the totals.
	 * The net prices and the discount stay (Commerce2FreezeService::retaxDocument(), ConfigboxLinePrices::
	 * afterPricesChanged()).
	 *
	 * @param string $docType quote | order
	 * @param int    $docId
	 * @param object $treatment
	 * @return bool whether anything changed
	 */
	public static function retaxForAddress($docType, $docId, $treatment) {

		if (!Commerce2FreezeService::retaxDocument($docType, (int) $docId, $treatment)) {
			return false;
		}

		ConfigboxLinePrices::afterPricesChanged($docType, (int) $docId);

		return true;
	}

	/**
	 * An approval given for a quote that is not ordered yet covers the amount approved. When the quote's prices or tax
	 * change before it is ordered (a partner's customer prices, another customer), the approval no longer counts: it is
	 * withdrawn, and accepting the quote asks the limits again (clearForOrder()). Its request stays on record. The same
	 * goes for the store's approval of an AI agent's order (ConfigboxAgentAccess::decideStoreApproval() for a customer
	 * who pays first): it is taken back, and the agent's next accept waits for the store again.
	 *
	 * @param int $quoteId
	 * @return bool whether an approval was withdrawn
	 */
	public static function withdrawApproval($quoteId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_quote` SET `approval_status` = NULL, `approval_decided_by_party_id` = NULL, `approval_decided_at` = NULL, `approval_decision_note` = NULL
			WHERE `id` = :id AND `approval_status` = :approved AND `converted_order_id` IS NULL",
			array('id' => (int) $quoteId, 'approved' => ConfigboxCommerce2Mandate::APPROVAL_APPROVED));
		$db->query();
		$withdrawn = ((int) $db->getAffectedRows() > 0);

		if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_quote', 'store_approval_status')) {
			$db->setPreparedQuery("UPDATE `#__cbx_quote` SET `store_approval_status` = NULL, `store_approval_requested_at` = NULL, `store_approval_decided_at` = NULL, `store_approval_decided_by_user_id` = NULL, `store_approval_note` = NULL
				WHERE `id` = :id AND `store_approval_status` = :approved AND `converted_order_id` IS NULL",
				array('id' => (int) $quoteId, 'approved' => ConfigboxAgentAccess::STORE_APPROVED));
			$db->query();
			$withdrawn = ((int) $db->getAffectedRows() > 0) || $withdrawn;
		}

		if ($withdrawn) {
			ConfigboxCommerceTouch::quote((int) $quoteId);
		}

		return $withdrawn;
	}

	/**
	 * @param int $quoteId
	 * @return string The quote's checkout (.../checkout/quote/7), before routing
	 */
	public static function checkoutLink($quoteId) {
		return ConfigboxStepAddresses::getQuoteCheckoutLink($quoteId);
	}

	/**
	 * Whether the quote is on its way to the checkout: Pay was pressed in its checkout before (a copy waits for its
	 * payment, or waited), or its approval - the company's or the store's - was given and it waits to be checked out
	 * (Mandate::decide(), ConfigboxAgentAccess::decideStoreApproval() for somebody who pays first). The quote page and the lists say "Continue to checkout" then.
	 *
	 * @param int $quoteId
	 * @return bool
	 */
	public static function checkoutStarted($quoteId) {

		if (ConfigboxCommerce2Provisional::getLatestForQuote((int) $quoteId) !== null) {
			return true;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_quote` WHERE `id` = :id AND (`approval_status` = :approved OR `store_approval_status` = :storeApproved) AND `converted_order_id` IS NULL",
			array('id' => (int) $quoteId, 'approved' => ConfigboxCommerce2Mandate::APPROVAL_APPROVED, 'storeApproved' => ConfigboxAgentAccess::STORE_APPROVED));

		return (int) $db->loadResult() > 0;
	}

	/**
	 * Days until a quote's validity runs out, in the store's calendar: 0 on its last day.
	 *
	 * @param object $quote
	 * @return int|null null for a quote without a validity date, or one past it
	 */
	public static function daysLeft($quote) {
		$date = self::validUntilDate($quote);
		if ($date === '' || self::hasExpired($quote)) {
			return null;
		}
		$today = new DateTime(self::storeToday().' 12:00:00', new DateTimeZone('UTC'));
		$until = new DateTime($date.' 12:00:00', new DateTimeZone('UTC'));
		return (int) $today->diff($until)->days;
	}

	/**
	 * How long the quote can still be ordered, as the quote page says it ("3 days left", "Last day today"). '' for a
	 * quote without a validity date.
	 *
	 * @param object $quote
	 * @return string
	 */
	public static function daysLeftText($quote) {
		$days = self::daysLeft($quote);
		if ($days === null) {
			return '';
		}
		if ($days === 0) {
			return KText::_('COMMERCE2_QUOTE_VALID_LAST_DAY', 'Last day today');
		}
		if ($days === 1) {
			return KText::_('COMMERCE2_QUOTE_VALID_ONE_DAY_LEFT', '1 day left');
		}
		return sprintf(KText::_('COMMERCE2_QUOTE_VALID_DAYS_LEFT', '%s days left'), $days);
	}

	/**
	 * The quote row for accepting, if the person may see it.
	 *
	 * @param int $quoteId
	 * @param int $partyId
	 * @return object
	 * @throws KenedoNotFoundException
	 */
	protected static function loadForAccept($quoteId, $partyId) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = ".(int) $quoteId." AND ".self::visibilityCondition($partyId, '', 'quote'));
		$quote = $db->loadObject();
		if (!$quote) {
			throw new KenedoNotFoundException('There is no quote with ID '.(int) $quoteId.'.');
		}
		return $quote;
	}

	/**
	 * Accept a quote: it becomes an order, at the quote's frozen prices.
	 *
	 * @param int         $quoteId
	 * @param int         $partyId            The person accepting.
	 * @param string|null $customerReference  The buyer's order reference; null keeps the quote's.
	 * @param bool        $mandateChecked     The approver's own mandate was checked (ConfigboxCommerce2Mandate::decide()).
	 * @param bool        $storeApproved      The store approved an agent's order (ConfigboxAgentAccess::decideStoreApproval()).
	 * @param object|null $treatment          The tax for the addresses chosen in its checkout, for a quote that names none
	 *                                        (Commerce2ConvertService::convert()); null: the quote's tax.
	 * @return int the order id
	 * @throws KenedoNotFoundException   when the quote is not theirs to see (same answer as "does not exist")
	 * @throws KenedoValidationException when it cannot be accepted, with the reason
	 */
	public static function accept($quoteId, $partyId, $customerReference = null, $mandateChecked = false, $storeApproved = false, $treatment = null) {

		$quoteId = (int) $quoteId;
		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = ".$quoteId." AND ".self::visibilityCondition($partyId, '', 'quote'));
		$quote = $db->loadObject();

		if (!$quote) {
			throw new KenedoNotFoundException('There is no quote with ID '.$quoteId.'.');
		}

		$decided = self::clearForOrder($quote, $partyId, $customerReference, $mandateChecked, $storeApproved);
		if ($decided !== null) {
			return $decided;
		}

		if (ConfigboxCommerce2Settings::hostOwnsCheckout()) {

			// Only an agent's order or a purchasing system's gets here (getAcceptBlocker()), and an agent's
			// only while still stamped: a person who orders the quote themselves cleared the stamp above and
			// completes it in the shop.
			if (!ConfigboxPunchoutOrderHelper::placesHostOrderFor($quote) && (empty($quote->agent_accepted_at) || !ConfigboxCommerce2Settings::agentsMayPlaceHostOrders())) {
				throw new KenedoValidationException(KText::_('COMMERCE2_QUOTE_BLOCKER_HOST_CHECKOUT_PENDING', 'This quote cannot be accepted online yet. Please contact us to order it.'));
			}

			// The host places the order and the ConfigBox order is its mirror (convert() plus the host's
			// number, host_order_ref). Exactly once per quote: a retry or a second approval click gets the
			// order that is there.
			$orderId = (int) KenedoPlatform::p()->placeHostOrderForQuote($quoteId, $partyId);
		}
		else {
			$orderId = (int) Commerce2ConvertService::convert($quoteId, false, $treatment);
		}

		// Who signed it off, when somebody other than the requester did - now, or earlier on the quote (the
		// requester orders an approved quote in its checkout).
		if ($mandateChecked && !empty($quote->approval_requested_by_party_id)) {
			$db->setQuery("UPDATE `#__cbx_order` SET `approved_by_party_id` = ".(int) $partyId." WHERE `id` = ".$orderId);
			$db->query();
			ConfigboxCommerceTouch::order($orderId);
		}
		else {
			self::carryApproval($quote, $orderId);
		}

		KLog::log('Quote '.$quote->quote_number.' accepted by party '.(int) $partyId.' -> order '.$orderId.'.', 'debug');

		ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::QUOTE_ACCEPTED, (int) $quoteId, array(), array('orderId' => (int) $orderId), 'accepted');
		self::tellObservers('onConfigboxCommerceQuoteAccepted', array((int) $quoteId, (int) $orderId));

		return $orderId;
	}

	// ================================================================================================
	// Small things
	// ================================================================================================

	/**
	 * The unit price a line actually carries: the store's override when it gave one.
	 *
	 * @param object $line
	 * @return float
	 */
	/**
	 * Put the buyer's cost centre on a quote that is not an order yet. Empty leaves it as it is.
	 *
	 * @param int         $quoteId
	 * @param string|null $costCenter
	 */
	public static function setCostCenter($quoteId, $costCenter) {

		$costCenter = trim((string) $costCenter);

		if ($costCenter === '') {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("UPDATE `#__cbx_quote` SET `cost_center` = '".$db->getEscaped(mb_substr($costCenter, 0, 64))."' WHERE `id` = ".(int) $quoteId." AND `converted_order_id` IS NULL");
		$db->query();

		if ((int) $db->getAffectedRows() > 0) {
			ConfigboxCommerceTouch::quote($quoteId);
		}
	}

	/**
	 * The buyer's own order reference and cost centre on a quote that is not an order yet - the
	 * quote page's two fields and cbx_shop_set_quote_details, with ONE set of rules for both.
	 *
	 * null leaves a value as it is, '' takes it off. A value that is too long is refused, not cut:
	 * the buyer finds their reference on the order exactly as they typed it, or is told.
	 *
	 * @param int         $quoteId
	 * @param int         $partyId    The person acting; the quote must be theirs to see.
	 * @param string|null $reference  Their order reference (purchase order number), at most 255 characters.
	 * @param string|null $costCenter Their cost centre, at most 64 characters.
	 * @return object The quote row as it is now.
	 * @throws KenedoNotFoundException   when the quote is not theirs to see
	 * @throws KenedoValidationException with one issue per field (customer_reference, cost_center),
	 *                                   or one without a field when the quote is already an order
	 */
	public static function setBuyerDetails($quoteId, $partyId, $reference, $costCenter) {

		$quoteId = (int) $quoteId;
		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = ".$quoteId." AND ".self::visibilityCondition((int) $partyId));
		$quote = $db->loadObject();

		if (!$quote) {
			throw new KenedoNotFoundException('There is no quote with ID '.$quoteId.'.');
		}

		// Nothing to change - whatever state the quote is in.
		if ($reference === null && $costCenter === null) {
			return $quote;
		}

		if ($quote->status === 'converted' || !empty($quote->converted_order_id)) {
			throw new KenedoValidationException(KText::_('COMMERCE2_QUOTE_DETAILS_CLOSED', 'This quote is already an order - its reference and cost centre can no longer be changed here.'));
		}

		$fields = array(
			'customer_reference' => array($reference, self::REFERENCE_MAX_LENGTH, KText::_('COMMERCE2_STORE_YOUR_ORDER_REFERENCE', 'Your order reference (optional)')),
			'cost_center'        => array($costCenter, self::COST_CENTER_MAX_LENGTH, KText::_('COMMERCE2_STORE_COST_CENTER_OPTIONAL', 'Cost centre (optional)')),
		);

		$issues = array();
		$sets = array();
		$params = array('id' => $quoteId);

		foreach ($fields as $column => list($value, $maxLength, $label)) {

			if ($value === null) {
				continue;
			}

			$value = trim((string) $value);

			if (mb_strlen($value) > $maxLength) {
				$issues[] = array('field' => $column, 'label' => $label, 'message' => sprintf(KText::_('COMMERCE2_FIELD_TOO_LONG', 'Please use at most %s characters.'), $maxLength));
				continue;
			}

			$sets[] = "`".$column."` = :".$column;
			$params[$column] = ($value === '') ? null : $value;
		}

		if ($issues) {
			throw new KenedoValidationException('', $issues);
		}

		if ($sets) {
			$db->setPreparedQuery("UPDATE `#__cbx_quote` SET ".implode(', ', $sets)." WHERE `id` = :id AND `converted_order_id` IS NULL", $params);
			$db->query();

			// Only a real change makes it a newer quote.
			if ((int) $db->getAffectedRows() > 0) {
				ConfigboxCommerceTouch::quote($quoteId);
			}
		}

		$db->setQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = ".$quoteId);

		return $db->loadObject();
	}

	/** The quote statuses in which a sales partner may still change who the quote is for. */
	const CUSTOMER_CHANGEABLE_STATUSES = array('draft', 'requested', 'sent', 'returned');

	/**
	 * A sales partner's quote: the customer's details updated, or the quote given to another customer
	 * (one the partner keeps, a new one, or nobody named where the store allows that) - the partner's
	 * "Edit" on the quote's customer block.
	 *
	 * One way for both, because both re-derive the same things: the customer, whether it is undisclosed,
	 * the addresses (another customer's quote carries that customer's default addresses, never the
	 * previous one's) and the VAT treatment. The lines were taxed for the customer when the quote was
	 * frozen; a change that taxes them differently (another country, a VAT ID that makes the supply
	 * VAT-free, or the reverse) taxes them again for the customer now
	 * (Commerce2FreezeService::retaxDocument()): every line's rate and tax, every price layer's, the tax
	 * rows, the discount's split, the totals and the tax per rate, and what the sales partner charges
	 * with tax. The net prices stay. Not while an approval of the quote is pending - its approver is
	 * looking at these figures.
	 *
	 * @param int        $quoteId
	 * @param int        $partyId        The person of the sales partner
	 * @param int|string $customerChoice A customer's party id, 'new', or 0 (nobody named)
	 * @param array      $details        display_name, kind, email, phone, tax_id - only the keys given are
	 *                                   changed; ignored for "nobody named"
	 * @return object {customerId: int the customer the quote is for now, retaxed: bool whether the lines
	 *                 were taxed again}
	 * @throws KenedoNotFoundException when the quote is not one the person works on
	 * @throws KenedoValidationException when the change is not allowed
	 */
	public static function setCustomer($quoteId, $partyId, $customerChoice, array $details) {

		$quoteId = (int) $quoteId;
		$partyId = (int) $partyId;

		if (ConfigboxCommerce2PartnerTeam::mayWorkOnPartnerQuote($quoteId, $partyId) == false) {
			throw new KenedoNotFoundException('There is no quote with ID '.$quoteId.'.');
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = :id", array('id' => $quoteId));
		$quote = $db->loadObject();

		if (!$quote) {
			throw new KenedoNotFoundException('There is no quote with ID '.$quoteId.'.');
		}

		if (!in_array((string) $quote->status, self::CUSTOMER_CHANGEABLE_STATUSES, true) || !empty($quote->converted_order_id)) {
			throw new KenedoValidationException(KText::_('COMMERCE2_QUOTE_CUSTOMER_CLOSED', 'The customer of this quote can no longer be changed.'));
		}

		$authorPartyId = (int) $quote->author_party_id;
		$oldCustomerId = (int) $quote->customer_party_id;

		$db->startTransaction();

		try {

			if ($customerChoice === 'new') {
				$customerId = (int) ConfigboxCommerce2Party::saveCustomerForAgent($partyId, $details);
			}
			elseif ((int) $customerChoice > 0) {
				$customerId = (int) $customerChoice;
				// Checks the customer is one of the company's before anything is written.
				$customerId = (int) ConfigboxCommerce2Party::saveCustomerForAgent($partyId, $details, $customerId);
			}
			else {
				// Nobody named: the quote is the author's own (resolveUndisclosedCustomer() says whether the store allows it).
				$customerId = $authorPartyId;
			}

			self::assertMayActFor($authorPartyId, $customerId);

			$update = new stdClass();
			$update->id = $quoteId;
			$update->customer_party_id = $customerId;
			$update->customer_undisclosed = ConfigboxCommerce2Partner::resolveUndisclosedCustomer($authorPartyId, $customerId) ? 1 : 0;

			// The addresses go with the customer: another one's are its own defaults, nobody named has none.
			if ($customerId !== $oldCustomerId) {
				list($billingId, $shippingId) = ($customerId === $authorPartyId) ? array(0, 0) : Commerce2FreezeService::defaultAddressIds($customerId, $authorPartyId);
				$update->billing_address_id = $billingId ?: null;
				$update->shipping_address_id = $shippingId ?: null;
				$update->billing_address_snapshot = Commerce2FreezeService::addressSnapshot($billingId);
				$update->shipping_address_snapshot = Commerce2FreezeService::addressSnapshot($shippingId);
			}
			else {
				$update->billing_address_snapshot = $quote->billing_address_snapshot;
				$update->shipping_address_snapshot = $quote->shipping_address_snapshot;
			}

			// Taxed as the lines are, or taxed again for the customer now - measured against the lines, not
			// against the customer's details, which may have changed elsewhere since.
			$now = Commerce2FreezeService::documentTreatment(new stdClass(), $update);
			$retax = Commerce2FreezeService::needsRetax('quote', $quoteId, $now);

			// The same customer at the address the quote names, VAT charged or not as before: the tax was offered so and
			// stays, also where the store would find another rate for the place today (isQuotedAddress())
			if ($customerId === $oldCustomerId && self::namesAddress($update) && (string) $now->kind === (string) $quote->tax_treatment) {
				$retax = false;
			}

			if ($retax && ((string) $quote->approval_status === ConfigboxCommerce2Mandate::APPROVAL_PENDING
					|| (string) $quote->store_approval_status === ConfigboxAgentAccess::STORE_PENDING)) {
				throw new KenedoValidationException(KText::_('COMMERCE2_QUOTE_CUSTOMER_APPROVAL_PENDING', 'This customer is taxed differently, so the totals of the quote would change while its approval is pending. Wait for the decision, then change the customer.'));
			}

			// Columns written only when they change - updateObject() leaves out what is NULL.
			$sets = array('`customer_party_id` = :customer', '`customer_undisclosed` = :undisclosed');
			$params = array('id' => $quoteId, 'customer' => $customerId, 'undisclosed' => (int) $update->customer_undisclosed);

			if ($customerId !== $oldCustomerId) {
				$sets[] = '`billing_address_id` = :billing_id';
				$sets[] = '`shipping_address_id` = :shipping_id';
				$sets[] = '`billing_address_snapshot` = :billing_snapshot';
				$sets[] = '`shipping_address_snapshot` = :shipping_snapshot';
				$params['billing_id'] = $update->billing_address_id;
				$params['shipping_id'] = $update->shipping_address_id;
				$params['billing_snapshot'] = $update->billing_address_snapshot;
				$params['shipping_snapshot'] = $update->shipping_address_snapshot;
			}

			$db->setPreparedQuery("UPDATE `#__cbx_quote` SET ".implode(', ', $sets)." WHERE `id` = :id AND `converted_order_id` IS NULL", $params);
			$db->query();

			// The lines first, then everything that is summed up from them.
			$retaxed = $retax && Commerce2FreezeService::retaxDocument('quote', $quoteId, $now);
			if ($retaxed) {
				ConfigboxLinePrices::afterPricesChanged('quote', $quoteId);
				// Other totals: an approval given for the old ones no longer counts
				self::withdrawApproval($quoteId);
			}

			$db->commitTransaction();
		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		ConfigboxCommerceTouch::quote($quoteId);

		return (object) array('customerId' => $customerId, 'retaxed' => $retaxed);
	}

	public static function effectiveUnitNet($line) {
		return ($line->price_override_net !== null && $line->price_override_net !== '') ? (float) $line->price_override_net : (float) $line->unit_price_net;
	}

	/** @return string A decimal string - money never travels as a JSON number. */
	/**
	 * A tax rate as a decimal string: two decimals, three or four only where the rate has them (9.975 stays 9.975).
	 *
	 * @param float|string $value
	 * @return string
	 */
	public static function rateDecimal($value) {
		$text = number_format(round((float) $value, 4), 4, '.', '');
		return preg_replace('/(\.\d\d\d*?)0+$/', '$1', $text);
	}

	public static function decimal($value, $decimals = 2) {
		return number_format((float) $value, $decimals, '.', '');
	}

	/** @return array|null */
	public static function decode($json) {

		if ($json === null || $json === '') {
			return null;
		}

		$decoded = json_decode((string) $json, true);

		return is_array($decoded) ? $decoded : null;
	}

}
