<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2FreezeService — turn a live cart into a frozen Commerce 2 document (quote or order).
 *
 * Phase 1 reuses the battle-tested legacy live cart (cbx_carts / cart_positions /
 * cart_position_configurations) rather than building a cbx_ cart mirror. This service reads the fully
 * assembled cart details (via ConfigboxModelCart::getCartDetails(), which already resolves products,
 * per-question selections, prices, weights and tax), then FREEZES them into the new document tree:
 *
 *   cbx_quote|cbx_order            (the document; author/customer parties, frozen address snapshots, totals)
 *     └─ cbx_{quote,order}_line    (one per cart position; product_snapshot json, per-line price + tax)
 *          └─ cbx_{…}_line_config  (one per answered question; question_snapshot json, value, price)
 *     └─ cbx_{…}_tax_rate          (frozen per-jurisdiction rate rows for re-derivation/audit)
 *
 * ONE code path; the only branch is which document/line/config/tax tables it targets.
 *
 * The document is written through its KenedoModel (validation + number + timestamps); the frozen child rows
 * are bulk-inserted directly (they are immutable snapshot data, exactly as ConfigboxModelOrderRecord freezes
 * the legacy order). Everything runs inside one DB transaction.
 *
 * See docs/cb4-specs/com_configbox_commerce2_spec.md §5.
 */
class Commerce2FreezeService {

	/**
	 * Freeze a cart into a new quote or order.
	 *
	 * @param object $spec  {
	 *     cartId:              int     the legacy cart to freeze (required),
	 *     targetType:          string  'quote' | 'order' (required),
	 *     authorPartyId:       int     who raised it (agent, or the buyer for a self-quote) (required),
	 *     customerPartyId:     int     who it is for (== author on a self-transaction) (required),
	 *     billingAddressId:    int|null,
	 *     shippingAddressId:   int|null,
	 *     createdByPartyId:    int|null,
	 *     source:              string  'native' | 'legacy_import' (default 'native'),
	 *     status:              string|null  initial status (default per doc type),
	 *     validUntil:          string|null  (quotes only),
	 *     pricingMode:         string|null  'auto' | 'on_request' (quotes only, default 'auto'),
	 *     customerReference:   string|null  the buyer's own reference, e.g. a PO number,
	 *     buyerNote:           string|null,
	 *     provisional:         bool    (orders only) an order paid online that waits for the money: hidden, a
	 *                                  placeholder number, the cart left open (ConfigboxCommerce2Provisional),
	 *     buyer:               object|null  "I'm buying as" (ConfigboxBuyerType::resolve()) - frozen on the document as
	 *                                  buyer_type; its company name and VAT ID go onto the billing address snapshot,
	 *                                  a private person's snapshots carry no VAT ID. Null: the customer's kept or
	 *                                  fixed buyer type, where there is one,
	 *     buyerSource:         string|null  where the buyer type came from (default: the resolved one's source),
	 * }
	 * @return int the new document id
	 * @throws ConfigboxCommerceAlreadyOrdered when the cart became a quote or an order already
	 * @throws Exception on bad input or a storage failure (the transaction is rolled back)
	 */
	public static function freeze($spec) {

		$spec = (object) $spec;

		self::requireParams($spec, array('cartId', 'targetType', 'authorPartyId', 'customerPartyId'));

		if ($spec->targetType !== 'quote' && $spec->targetType !== 'order') {
			throw new Exception('Commerce2FreezeService: targetType must be "quote" or "order".');
		}
		$isQuote = ($spec->targetType === 'quote');

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		$cart = $cartModel->getCartDetails((int) $spec->cartId);
		if (!$cart) {
			throw new Exception('Commerce2FreezeService: cart "'.$spec->cartId.'" not found or empty.');
		}

		// The whole cart, or - spec->positionIds - only some of its positions.
		$positions = self::pickPositions($cart, isset($spec->positionIds) ? $spec->positionIds : null);

		// A whole cart becomes one document; a single position taken out of it leaves the cart open, and so does an
		// order that waits for its payment (it is refused all the same once the cart became something).
		$wholeCart = !isset($spec->positionIds) || $spec->positionIds === null;
		$closesCart = $wholeCart && empty($spec->provisional);

		// Codes made only now, or that failed in the cart - before the transaction: another system may be asked
		ConfigboxConfigurationCodes::prepareForDocument($positions);

		// The VAT ID the document is taxed with: checked again now when its VIES answer is older than the window, before
		// the transaction - a slow service holds no locks (ConfigboxVatIdValidation)
		ConfigboxVatIdValidation::prepareForDocument($spec);

		$db = KenedoPlatform::getDb();
		$db->startTransaction();

		try {

			if ($wholeCart) {
				self::claimCart((int) $spec->cartId, $closesCart);
			}

			// --- 1. The document ------------------------------------------------------------------------
			$docModel = KenedoModel::getModel($isQuote ? 'ConfigboxModelQuote' : 'ConfigboxModelSalesOrder');

			$doc = self::buildDocumentRecord($docModel, $spec, $cart, $isQuote);
			$docModel->prepareForStorage($doc);
			// store() throws on failure since the exceptions conversion (which is also when this call
			// was accidentally dropped ALONG WITH its old === false check - no document row, and every
			// line insert died on the quote_id/order_id foreign key).
			$isQuote ? $docModel->storeMadeFromCart($doc) : $docModel->store($doc);
			$docId = $doc->id;

			// --- 2. Lines + per-line config -------------------------------------------------------------
			// How the document's customer is taxed - from the document's own addresses (the buyer), not
			// from whoever's cart it is (a partner employee or staff raising it for a customer)
			$treatment = self::documentTreatment($cart, $doc);
			$sums = self::writeLines($cart, $positions, (int) $docId, $isQuote, 0, $treatment);
			$totalNet = $sums['net'];
			$totalTax = $sums['tax'];

			// --- 2a. The delivery: a line of its own (Rovexo\CbxCore\Sales\Delivery\DeliveryFreeze - which delivery the
			// document gets, its line, the order's note of it). Nothing while the store's switch is off. Where no method
			// fits the order's address and the store takes the order all the same (Settings, Shipping: "When no method fits
			// the address"), there is no line and the order says that the cost is told later.
			$frozenDelivery = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Delivery\DeliveryFreeze::class)->freeze($spec, $cart, $doc, $treatment, $isQuote);
			// As it was written (a store's observer may have changed it: onCbxDeliveryBeforeFreeze)
			$totalNet += $frozenDelivery ? $frozenDelivery->net : 0.0;
			$totalTax += $frozenDelivery ? $frozenDelivery->tax : 0.0;

			// --- 3. Roll the frozen line totals up onto the document ------------------------------------
			$totalDiscount = isset($doc->total_discount) ? (float) $doc->total_discount : 0.0;
			$totalGross = $totalNet + $totalTax;

			// The totals + the engine-owned JSON columns (address snapshots, tax_breakdown) are written here
			// with a direct updateObject, NOT via the model's store() above: those JSON columns have no Kenedo
			// property, so store()'s base-data loop (which only writes columns that HAVE a property) skips
			// them. This is the same reason the model reads/writes JSON columns by hand.
			$update = new stdClass();
			$update->id = $docId;
			$update->total_net = round($totalNet, 4);
			$update->total_tax = round($totalTax, 4);
			$update->total_gross = round($totalGross, 4);
			$update->total_discount = round($totalDiscount, 4);
			$update->tax_breakdown = self::buildTaxBreakdown($isQuote ? 'quote' : 'order', (int) $docId, self::documentJurisdiction($treatment, $cart));
			// How it is taxed (domestic, intra-EU, export ...) - see ConfigboxTaxTreatment
			$update->tax_treatment = $treatment->kind;
			$update->billing_address_snapshot = $doc->billing_address_snapshot;
			$update->shipping_address_snapshot = $doc->shipping_address_snapshot;
			// Who buys, frozen ("I'm buying as" - ConfigboxBuyerType): never changes with the customer afterwards
			if (!empty($doc->buyer_type) && ConfigboxUpdateHelper::tableFieldExists($isQuote ? '#__cbx_quote' : '#__cbx_order', 'buyer_type')) {
				$update->buyer_type = $doc->buyer_type;
				$update->buyer_type_source = $doc->buyer_type_source;
			}
			// The VAT ID check it was taxed with: status, consultation number, date, "not verified"
			foreach (ConfigboxVatIdValidation::getDocumentColumns($treatment) as $column => $value) {
				$update->$column = $value;
			}
			// Where it is taxed, the One-Stop Shop, the customer's tax exemption (3.8.406 / 3.8.407)
			foreach (ConfigboxTaxTreatment::getDocumentColumns($treatment, $isQuote ? '#__cbx_quote' : '#__cbx_order') as $column => $value) {
				$update->$column = $value;
			}
			// An order paid online waits for the money, invisible (ConfigboxCommerce2Provisional)
			if (!$isQuote && !empty($spec->provisional)) {
				$update->awaiting_payment = 1;
				$update->checkout_state = ConfigboxCommerce2Provisional::buildState((int) $spec->cartId);
			}
			$db->updateObject(($isQuote ? '#__cbx_quote' : '#__cbx_order'), $update, 'id');

			// The document's currency (ConfigboxDocumentCurrency::forNewDocument) and its rate, frozen: the lines
			// were written in the base currency and are converted at the rate here.
			$currency = ConfigboxDocumentCurrency::forNewDocument((int) $spec->authorPartyId, (int) $spec->customerPartyId, isset($spec->currencyId) ? $spec->currencyId : null);
			$rate = ConfigboxDocumentCurrency::setForNewDocument($isQuote ? 'quote' : 'order', (int) $docId, $currency);
			self::recordEurRate($isQuote ? '#__cbx_quote' : '#__cbx_order', (int) $docId);

			// The cart's customer-group discount on these positions becomes the document's discount, split
			// over its tax rates by net share (ConfigboxDocumentDiscount). The lines keep their regular price.
			$cartDiscount = round(ConfigboxDocumentDiscount::ofCartPositions($positions) * $rate, 2);
			ConfigboxDocumentDiscount::setCartDiscount($isQuote ? 'quote' : 'order', (int) $docId, $cartDiscount);
			if ($cartDiscount != 0.0) {
				ConfigboxDocumentDiscount::apply($isQuote ? 'quote' : 'order', (int) $docId, $cartDiscount);
			}

			// The lines at their list prices - what the calculation said, kept whatever prices follow.
			ConfigboxLinePrices::refreshListTotals($isQuote ? 'quote' : 'order', (int) $docId);

			// What a sales partner earns on it - the percentages are frozen onto the lines here.
			Commerce2CommissionService::applyToDocument($isQuote ? 'quote' : 'order', $docId);

			// The claimed cart says what it became
			if ($closesCart) {
				self::nameCartDocument((int) $spec->cartId, $isQuote ? 'quote' : 'order', (int) $docId);
			}

			$db->commitTransaction();

			if ($closesCart) {
				self::$cartsClosedNow[] = (int) $spec->cartId;
			}

			// The conversations these lines came out of (one that waits for its payment counts once it is paid)
			ConfigboxChatOutcomeHelper::noteDocument($isQuote ? 'quote' : 'order', (int) $docId, self::getPositionIds($positions));

			// An order (not one that waits for its online payment): the webhook (after the commit; inside an outer
			// transaction its delivery waits for that commit) and its e-mails (ConfigboxCommerce2OrderMail). One that
			// waits for its payment is announced when it is promoted (ConfigboxCommerce2Provisional::finishPromotion()).
			if (!$isQuote && empty($spec->provisional)) {
				// Placed by an AI assistant (cbx_shop_place_order): which one, before the webhook reads the order
				// (no-op for a person)
				ConfigboxAgentAccess::stamp('#__cbx_order', (int) $docId);
				ConfigboxWebhookEvents::orderCreated((int) $docId);
				ConfigboxCommerce2OrderMail::orderCreated((int) $docId, 'order');
			}

			// A sale to a consumer abroad counts towards the EUR 10,000 threshold (ConfigboxOss)
			if (!$isQuote && !empty($treatment->deliveryCountryCode) && $treatment->kind === ConfigboxTaxTreatment::STANDARD) {
				ConfigboxOss::forgetThreshold();
			}

			return (int) $docId;
		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			throw $e;
		}
	}

	/**
	 * @param object[] $positions Cart positions
	 * @return int[]
	 */
	protected static function getPositionIds($positions) {
		$ids = array();
		foreach ($positions as $position) {
			$ids[] = (int) $position->id;
		}
		return $ids;
	}

	/**
	 * Notes on a cart that it became an order - for an order that was provisional while it waited for its payment
	 * (ConfigboxCommerce2Provisional::finishPromotion()).
	 *
	 * @param int    $cartId
	 * @param string $docType quote | order
	 * @param int    $docId
	 */
	public static function closeCart($cartId, $docType, $docId) {
		self::markCartClosed((int) $cartId, (string) $docType, (int) $docId);
	}

	/**
	 * Claims a cart for the document it becomes, inside the caller's transaction: of several requests for the same cart
	 * (two windows, a repeated click) one makes the document. The others wait here until it is committed and are
	 * told which document it is.
	 *
	 * @param int  $cartId
	 * @param bool $close Whether the cart closes now; false only makes sure it is open (an order that waits for its payment)
	 * @throws ConfigboxCommerceAlreadyOrdered
	 */
	public static function claimCart($cartId, $close = true) {

		$db = KenedoPlatform::getDb();

		// Locks the cart's row until the transaction ends, and reads what was committed last
		$db->setPreparedQuery("SELECT `cbx_closed_at`, `cbx_closed_doc_type`, `cbx_closed_doc_id` FROM `#__cbx_carts` WHERE `id` = :id FOR UPDATE", array('id' => (int) $cartId));
		$cart = $db->loadObject();

		if ($cart && $cart->cbx_closed_at !== null) {
			$became = self::getCartClosure($cartId);
			throw new ConfigboxCommerceAlreadyOrdered((string) $cart->cbx_closed_doc_type, (int) $cart->cbx_closed_doc_id, $became ? $became['number'] : '#'.(int) $cart->cbx_closed_doc_id);
		}

		if ($close) {
			$db->setPreparedQuery("UPDATE `#__cbx_carts` SET `cbx_closed_at` = :at WHERE `id` = :id", array('at' => gmdate('Y-m-d H:i:s'), 'id' => (int) $cartId));
			$db->query();
		}
	}

	/**
	 * @param int    $cartId  A cart claimed in this transaction (claimCart())
	 * @param string $docType quote | order
	 * @param int    $docId
	 */
	public static function nameCartDocument($cartId, $docType, $docId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_carts` SET `cbx_closed_doc_type` = :type, `cbx_closed_doc_id` = :doc WHERE `id` = :id",
			array('type' => (string) $docType, 'doc' => (int) $docId, 'id' => (int) $cartId));
		$db->query();
	}

	/**
	 * @return string The store's next order number (O-000123), used up by asking
	 */
	public static function nextOrderNumber() {
		return self::nextNumber('#__cbx_order', 'order_number', 'O');
	}

	/** @var int[] The carts this request turned into a document - see getCartsClosedNow(). */
	protected static $cartsClosedNow = array();

	/**
	 * Notes on a cart that it became a quote or an order. Never throws: the document exists either way.
	 *
	 * @param int    $cartId
	 * @param string $docType quote | order
	 * @param int    $docId
	 * @return void
	 */
	protected static function markCartClosed($cartId, $docType, $docId) {

		try {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__cbx_carts` SET `cbx_closed_at` = ?, `cbx_closed_doc_type` = ?, `cbx_closed_doc_id` = ? WHERE `id` = ?",
				array(gmdate('Y-m-d H:i:s'), (string) $docType, (int) $docId, (int) $cartId));
			$db->query();

			self::$cartsClosedNow[] = (int) $cartId;
		}
		catch (Throwable $e) {
			KLog::log('Commerce2FreezeService could not mark cart '.(int) $cartId.' as closed: '.$e->getMessage(), 'error');
		}
	}

	/**
	 * What a cart became, if it became anything.
	 *
	 * @param int $cartId
	 * @return array|null type (quote | order | saved), id, number, closedAt (UTC) - null for a cart that is open
	 */
	public static function getCartClosure($cartId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `cbx_closed_at`, `cbx_closed_doc_type`, `cbx_closed_doc_id` FROM `#__cbx_carts` WHERE `id` = ?", array((int) $cartId));
		$row = $db->loadObject();

		if (!$row || $row->cbx_closed_at === null) {
			return null;
		}

		// The kept copy of a saved cart (ConfigboxSavedCarts) is closed too
		if ((string) $row->cbx_closed_doc_type === ConfigboxSavedCarts::DOC_TYPE) {
			return array('type' => ConfigboxSavedCarts::DOC_TYPE, 'id' => (int) $row->cbx_closed_doc_id, 'number' => '#'.(int) $row->cbx_closed_doc_id, 'closedAt' => (string) $row->cbx_closed_at);
		}

		$type = ((string) $row->cbx_closed_doc_type === 'order') ? 'order' : 'quote';

		$db->setPreparedQuery("SELECT `".($type === 'order' ? 'order_number' : 'quote_number')."` FROM `".($type === 'order' ? '#__cbx_order' : '#__cbx_quote')."` WHERE `id` = ?", array((int) $row->cbx_closed_doc_id));
		$number = $db->loadResult();

		return array(
			'type'     => $type,
			'id'       => (int) $row->cbx_closed_doc_id,
			'number'   => ($number !== null && $number !== '') ? (string) $number : '#'.(int) $row->cbx_closed_doc_id,
			'closedAt' => (string) $row->cbx_closed_at,
		);
	}

	/**
	 * The carts this request itself turned into a document: a call that closes a cart is not a call
	 * that wrote into a closed one.
	 *
	 * @param bool $forget Empty the list after reading - a long-lived process serves many calls.
	 * @return int[]
	 */
	public static function getCartsClosedNow($forget = false) {

		$carts = self::$cartsClosedNow;

		if ($forget) {
			self::$cartsClosedNow = array();
		}

		return $carts;
	}

	/**
	 * Adds cart positions to a quote that exists as further lines, and brings the quote's totals and
	 * what a sales partner earns on it up to date. The lines are frozen exactly as freeze() freezes
	 * them - it is the same code.
	 *
	 * Whether the quote may still take lines is the caller's question (Commerce2QuoteService::
	 * addPositionToQuote() asks it); this only writes.
	 *
	 * @param int   $quoteId
	 * @param int   $cartId
	 * @param int[] $positionIds The positions of that cart to add
	 * @return int[] The ids of the lines added
	 * @throws Exception when the cart or one of the positions is not there, or on a storage failure
	 */
	public static function appendToQuote($quoteId, $cartId, array $positionIds) {

		$quoteId = (int) $quoteId;

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		$cart = $cartModel->getCartDetails((int) $cartId);
		if (!$cart) {
			throw new Exception('Commerce2FreezeService: cart "'.$cartId.'" not found or empty.');
		}

		$positions = self::pickPositions($cart, $positionIds);

		ConfigboxConfigurationCodes::prepareForDocument($positions);

		$db = KenedoPlatform::getDb();
		$db->startTransaction();

		try {

			$db->setQuery("SELECT COALESCE(MAX(`ordering`) + 1, 0) FROM `#__cbx_quote_line` WHERE `quote_id` = ".$quoteId);
			$firstOrdering = (int) $db->loadResult();

			$db->setQuery("SELECT COALESCE(MAX(`id`), 0) FROM `#__cbx_quote_line` WHERE `quote_id` = ".$quoteId);
			$lastLineId = (int) $db->loadResult();

			// The lines join the quote's treatment, decided when it was frozen
			$treatment = ConfigboxTaxTreatment::forQuote($quoteId);
			self::writeLines($cart, $positions, $quoteId, true, $firstOrdering, $treatment);

			// The new lines in the quote's currency, at the rate the quote was made at.
			$db->setQuery("SELECT `currency_rate` FROM `#__cbx_quote` WHERE `id` = ".$quoteId);
			$quoteRate = (float) $db->loadResult();
			if ($quoteRate > 0 && $quoteRate != 1.0) {
				ConfigboxDocumentCurrency::scaleLines('quote', $quoteId, $quoteRate, $lastLineId);
			}
			else {
				$quoteRate = 1.0;
			}

			// The totals are the sums of ALL the quote's lines, the ones it had included.
			$db->setQuery("SELECT COALESCE(SUM(`line_total_net`), 0) AS `net`, COALESCE(SUM(`tax_amount`), 0) AS `tax` FROM `#__cbx_quote_line` WHERE `quote_id` = ".$quoteId);
			$sums = $db->loadObject();

			$update = new stdClass();
			$update->id = $quoteId;
			$update->total_net = round((float) $sums->net, 4);
			$update->total_tax = round((float) $sums->tax, 4);
			$update->total_gross = round((float) $sums->net + (float) $sums->tax, 4);
			$update->tax_breakdown = self::buildTaxBreakdown('quote', $quoteId, self::documentJurisdiction($treatment, $cart));
			$db->updateObject('#__cbx_quote', $update, 'id');

			// The positions' share of their cart's discount adds to the quote's; the whole of it is split
			// over the lines as they are now.
			$addedDiscount = round(ConfigboxDocumentDiscount::ofCartPositions($positions) * $quoteRate, 2);
			$db->setPreparedQuery("SELECT COALESCE(`cart_discount`, `total_discount`) FROM `#__cbx_quote` WHERE `id` = :id", array('id' => $quoteId));
			ConfigboxDocumentDiscount::setCartDiscount('quote', $quoteId, round((float) $db->loadResult() + $addedDiscount, 2));
			// The cart's discount and the quote's own percentage, over the lines as they are now.
			ConfigboxDocumentDiscount::reapply('quote', $quoteId);
			ConfigboxLinePrices::refreshListTotals('quote', $quoteId);

			// A line more: the quote changed (the new lines carry their own times from the insert).
			ConfigboxCommerceTouch::quote($quoteId);

			// Freezes the percentages onto the new lines and adds up what the partner earns.
			Commerce2CommissionService::applyToDocument('quote', $quoteId);

			$db->setQuery("SELECT `id` FROM `#__cbx_quote_line` WHERE `quote_id` = ".$quoteId." AND `id` > ".$lastLineId." ORDER BY `id`");
			$lineIds = $db->loadResultList();

			$db->commitTransaction();

			ConfigboxChatOutcomeHelper::noteDocument('quote', $quoteId, self::getPositionIds($positions));

			return array_map('intval', $lineIds ? $lineIds : array());
		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			throw $e;
		}
	}

	/**
	 * The positions of a cart a document is made of: all of them, or the ones named.
	 *
	 * @param object     $cart        ConfigboxModelCart::getCartDetails()
	 * @param int[]|null $positionIds null for the whole cart
	 * @return object[]
	 * @throws Exception when a position named is not (a finished one) in the cart, or there is none at all
	 */
	protected static function pickPositions($cart, $positionIds) {

		$all = !empty($cart->positions) ? $cart->positions : array();

		if ($positionIds === null) {
			$positions = array_values((array) $all);
		}
		else {
			$positions = array();

			foreach (array_unique(array_map('intval', (array) $positionIds)) as $positionId) {

				$found = null;

				foreach ($all as $position) {
					if ((int) $position->id === $positionId) {
						$found = $position;
						break;
					}
				}

				if ($found === null) {
					throw new Exception('Commerce2FreezeService: position "'.$positionId.'" is not in cart "'.$cart->id.'".');
				}

				$positions[] = $found;
			}
		}

		if (!$positions) {
			throw new Exception('Commerce2FreezeService: cart "'.$cart->id.'" has nothing to make a document of.');
		}

		return $positions;
	}

	/**
	 * Freezes cart positions as the lines of a document: the line, one configuration row per answered
	 * question, an order's materials and the line's tax rate. The one place lines come to exist -
	 * freeze() and appendToQuote() both write through it.
	 *
	 * @param object   $cart          ConfigboxModelCart::getCartDetails()
	 * @param object[] $positions     The positions to freeze, in order
	 * @param int      $docId
	 * @param bool     $isQuote
	 * @param int      $firstOrdering The ordering of the first line written
	 * @return float[] net, tax - the sums of the lines written
	 */
	protected static function writeLines($cart, $positions, $docId, $isQuote, $firstOrdering, $treatment) {

		$db = KenedoPlatform::getDb();

		$lineTable   = $isQuote ? '#__cbx_quote_line' : '#__cbx_order_line';
		$lineFk      = $isQuote ? 'quote_id' : 'order_id';
		$configTable = $isQuote ? '#__cbx_quote_line_config' : '#__cbx_order_line_config';
		$taxTable    = $isQuote ? '#__cbx_quote_tax_rate' : '#__cbx_order_tax_rate';
		$taxFk       = $isQuote ? 'quote_id' : 'order_id';

		$totalNet = 0.0;
		$totalTax = 0.0;
		$lineOrdering = (int) $firstOrdering;

		foreach ($positions as $position) {

			$line = self::buildLineRecord($position, $docId, $lineFk, $lineOrdering++, $treatment);
			$db->insertObject($lineTable, $line, 'id');
			$lineId = $line->id;

			$totalNet += (float) $line->line_total_net;
			$totalTax += (float) $line->tax_amount;

			// Freeze one config row per answered question on this position.
			$configOrdering = 0;
			if (!empty($position->selections)) {
				foreach ($position->selections as $selection) {
					$config = self::buildConfigRecord($selection, $lineId, $configOrdering++);
					$db->insertObject($configTable, $config, 'id');
				}
			}

			// The line's materials, for an ORDER of a product whose list is ready. A quote's
			// materials stay a preview - the definitions may improve before it becomes an order.
			// Not without the bill of materials add-on: orders placed meanwhile can be filled in later
			// (the backfill offer when it returns, decision D7).
			if (!$isQuote && ConfigboxBomHelper::isAvailable()) {
				ConfigboxBomHelper::freezeForCommerce2Line($docId, $lineId, $position);
			}

			ConfigboxConfigurationCodes::markUsedOnDocument($position);

			// Freeze the applicable per-jurisdiction tax rate for this line (Phase 1: one combined rate
			// row derived from the line's resolved tax; the full multi-jurisdiction split is a later phase).
			if ((float) $line->tax_amount != 0.0) {
				$rate = self::buildTaxRateRow($line, $docId, $lineId, $taxFk, self::documentJurisdiction($treatment, $cart));
				$db->insertObject($taxTable, $rate, 'id');
			}
		}

		return array('net' => $totalNet, 'tax' => $totalTax);
	}

	// ================================================================================================
	// Record builders
	// ================================================================================================

	/** Build the document record (a complete KenedoModel record — every base property key set). */
	protected static function buildDocumentRecord($docModel, $spec, $cart, $isQuote) {

		$doc = self::emptyRecord($docModel);

		$doc->id = null;
		$doc->author_party_id = (int) $spec->authorPartyId;
		$doc->customer_party_id = (int) $spec->customerPartyId;
		$doc->created_by_party_id = isset($spec->createdByPartyId) ? (int) $spec->createdByPartyId : (int) $spec->authorPartyId;
		$doc->billing_address_id = isset($spec->billingAddressId) ? (int) $spec->billingAddressId : null;
		$doc->shipping_address_id = isset($spec->shippingAddressId) ? (int) $spec->shippingAddressId : null;
		$doc->currency = ConfigboxCurrencyHelper::getBaseCurrency()->code;
		$doc->source = isset($spec->source) ? $spec->source : 'native';

		// What the buyer says about the document: their own reference (a PO number) and a note.
		$reference = isset($spec->customerReference) ? trim((string) $spec->customerReference) : '';
		$note = isset($spec->buyerNote) ? trim((string) $spec->buyerNote) : '';
		$doc->customer_reference = ($reference !== '') ? mb_substr($reference, 0, 255) : null;
		$doc->buyer_note = ($note !== '') ? $note : null;
		$costCenter = isset($spec->costCenter) ? trim((string) $spec->costCenter) : '';
		$doc->cost_center = ($costCenter !== '') ? mb_substr($costCenter, 0, 64) : null;

		// A sales partner that names no customer: allowed or not is the store's call, made in ONE place
		// for every way a document comes to exist (it throws where the customer has to be named).
		$doc->customer_undisclosed = ConfigboxCommerce2Partner::resolveUndisclosedCustomer($doc->author_party_id, $doc->customer_party_id) ? 1 : 0;

		// Human-facing document number (unique, atomic — see nextNumber()).
		if ($isQuote) {
			$doc->quote_number = self::nextNumber('#__cbx_quote', 'quote_number', 'Q');
			$doc->status = isset($spec->status) ? $spec->status : 'draft';
			$doc->valid_until = isset($spec->validUntil) ? $spec->validUntil : null;
			$doc->converted_order_id = null;
			// How the quote gets its prices - decided by Commerce2QuoteService, recorded here.
			$doc->pricing_mode = (isset($spec->pricingMode) && ConfigboxCommerceEnums::isValid('quotePricingMode', $spec->pricingMode)) ? $spec->pricingMode : 'auto';
			$doc->released_at = null;
			$doc->released_by_user_id = null;
			$doc->released_in_back_office = 0;
		}
		else {
			// An order that waits for its online payment uses up no number: it gets one when it is paid
			$doc->order_number = !empty($spec->provisional) ? ConfigboxCommerce2Provisional::placeholderNumber() : self::nextOrderNumber();
			$doc->status = isset($spec->status) ? $spec->status : 'pending';
			$doc->paid = 0;
			$doc->paid_on = null;
			$doc->origin_quote_id = null;
			$doc->import_batch_id = isset($spec->importBatchId) ? $spec->importBatchId : null;
		}

		// Frozen address snapshots (the record of truth; the *_address_id pointers are provenance only).
		$doc->billing_address_snapshot = self::addressSnapshot($doc->billing_address_id);
		$doc->shipping_address_snapshot = self::addressSnapshot($doc->shipping_address_id);

		// "I'm buying as" (ConfigboxBuyerType): what the buyer said, else what the customer's account says
		$buyer = !empty($spec->buyer) ? $spec->buyer : ConfigboxBuyerType::resolve((int) $doc->customer_party_id, null, 'display');
		if ($buyer && $buyer->type !== '') {
			$doc->buyer_type = $buyer->type;
			$doc->buyer_vat_given = !$buyer->fixed;
			$doc->buyer_type_source = !empty($spec->buyerSource) ? (string) $spec->buyerSource : ((string) $buyer->source !== '' ? (string) $buyer->source : 'store');
			$doc->billing_address_snapshot = ConfigboxBuyerType::applyToSnapshot($doc->billing_address_snapshot, $buyer, true);
			$doc->shipping_address_snapshot = ConfigboxBuyerType::applyToSnapshot($doc->shipping_address_snapshot, $buyer, false);
		}

		return $doc;
	}

	/**
	 * The VAT treatment of a document's customer (ConfigboxTaxTreatment). The document's own address
	 * snapshots name the buyer: delivery country and postcode from the shipping address (else the
	 * billing one), the buyer's country and VAT ID from the billing address (else the shipping one, else
	 * the customer party's tax_id). A document without addresses falls back to the cart's customer and
	 * the place in their account.
	 *
	 * @param object $cart ConfigboxModelCart::getCartDetails()
	 * @param object $doc  The document record (address snapshots as JSON, customer_party_id)
	 * @return object see ConfigboxTaxTreatment::build(), with deliveryCountryId, deliveryStateId, deliveryCountyId and
	 *                deliveryCityId, 0 where not known (an address's: ConfigboxAddressPlace::find())
	 */
	public static function documentTreatment($cart, $doc) {

		$billing = !empty($doc->billing_address_snapshot) ? json_decode($doc->billing_address_snapshot, true) : null;
		$shipping = !empty($doc->shipping_address_snapshot) ? json_decode($doc->shipping_address_snapshot, true) : null;
		$billing = (is_array($billing) && !empty($billing['country_code'])) ? $billing : null;
		$shipping = (is_array($shipping) && !empty($shipping['country_code'])) ? $shipping : null;

		if (!$billing && !$shipping) {
			$userInfo = !empty($cart->userInfo) ? $cart->userInfo : ConfigboxUserHelper::getUser(isset($cart->user_id) ? $cart->user_id : null);
			$treatment = ConfigboxTaxTreatment::forCustomer($userInfo);

			// The account's place, down to the state, county and city - the one its delivery and payment fees
			// are taxed for (ConfigboxUserHelper::getTaxRate()). As forCustomer(): the billing place when the
			// account has no delivery country.
			$prefix = !empty($userInfo->shipping_country_id) ? 'shipping_' : 'billing_';
			foreach (array('Country', 'State', 'County', 'City') as $level) {
				$key = $prefix.strtolower($level).'_id';
				$treatment->{'delivery'.$level.'Id'} = !empty($userInfo->{$key}) ? (int) $userInfo->{$key} : 0;
			}

			return $treatment;
		}

		$shipping = $shipping ?: $billing;
		$billing = $billing ?: $shipping;

		$vatId = !empty($billing['tax_id']) ? (string) $billing['tax_id'] : (!empty($shipping['tax_id']) ? (string) $shipping['tax_id'] : '');
		// A private person is never taxed as a business, whatever VAT ID the account has (ConfigboxBuyerType); a company
		// that gave no VAT ID with its choice is charged VAT
		$buyerType = isset($doc->buyer_type) ? ConfigboxBuyerType::normalize($doc->buyer_type) : '';
		if ($buyerType === ConfigboxBuyerType::TYPE_PRIVATE) {
			$vatId = '';
		}
		elseif ($vatId === '' && !empty($doc->customer_party_id) && empty($doc->buyer_vat_given)) {
			$vatId = ConfigboxTaxTreatment::getCustomerVatId((int) $doc->customer_party_id);
		}

		$buyer = new stdClass();
		$buyer->shipping_country_id = (int) ConfigboxCountryHelper::getCountryIdByCountry2Code(strtoupper((string) $shipping['country_code']));
		$buyer->billing_country_id = (int) ConfigboxCountryHelper::getCountryIdByCountry2Code(strtoupper((string) $billing['country_code']));
		$buyer->shipping_postal_code = isset($shipping['postal_code']) ? (string) $shipping['postal_code'] : '';
		$buyer->billing_postal_code = isset($billing['postal_code']) ? (string) $billing['postal_code'] : '';
		$buyer->vat_number = $vatId;

		// The delivery state, county and city, where the store knows them: a tax class may have a rate of its
		// own there (lineTax()). One the store does not know stays 0 - taxed by the place around it.
		$place = ConfigboxAddressPlace::find($shipping);

		// Who buys - for a tax exemption of theirs or their group's (ConfigboxTaxExemption): the customer's account,
		// else the company's they buy for
		$customer = ConfigboxTaxExemption::customerOfParty(!empty($doc->customer_party_id) ? (int) $doc->customer_party_id : 0);
		$buyer->id = $customer['customerId'];
		$buyer->group_id = $customer['groupId'];
		$buyer->shipping_state_id = (int) $place['stateId'];

		$treatment = ConfigboxTaxTreatment::forCustomer($buyer);

		$treatment->deliveryCountryId = (int) $buyer->shipping_country_id;
		$treatment->deliveryStateId = (int) $place['stateId'];
		$treatment->deliveryCountyId = (int) $place['countyId'];
		$treatment->deliveryCityId = (int) $place['cityId'];

		return $treatment;
	}

	/**
	 * The store's state (#__cbx_states) an address's subdivision names: by its ISO 3166-2 code within
	 * the country - written in full (`US-CA`) or without the country (`CA`).
	 *
	 * @param int    $countryId       The address's country
	 * @param string $subdivisionCode As the address carries it
	 * @return int 0 when there is none or it does not resolve
	 */
	public static function stateIdForSubdivision($countryId, $subdivisionCode) {

		$code = strtoupper(trim((string) $subdivisionCode));

		if ((int) $countryId === 0 || $code === '') {
			return 0;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT s.`id`
			FROM `#__cbx_states` AS s
			JOIN `#__cbx_countries` AS c ON c.`id` = s.`country_id`
			WHERE s.`country_id` = :country AND (s.`iso_code` = :code OR s.`iso_code` = CONCAT(c.`country_2_code`, '-', :bare))
			ORDER BY (s.`iso_code` = :exact) DESC, s.`id`
			LIMIT 1", array('country' => (int) $countryId, 'code' => $code, 'bare' => $code, 'exact' => $code));

		return (int) $db->loadResult();
	}

	/**
	 * The VAT treatment a document frozen from this cart with these addresses would get - the same decision
	 * freeze() takes, for a screen that shows the figures before anything is frozen (the checkout summary).
	 *
	 * @param object $cart              ConfigboxModelCart::getCartDetails()
	 * @param int    $billingAddressId  cbx_address id, 0 for none
	 * @param int    $shippingAddressId cbx_address id, 0 for none
	 * @param int    $customerPartyId   whose tax_id stands in for an address without one
	 * @return object see ConfigboxTaxTreatment::build()
	 */
	public static function treatmentForAddresses($cart, $billingAddressId, $shippingAddressId, $customerPartyId) {
		return self::treatmentForSnapshots($cart,
			$billingAddressId ? self::addressSnapshot((int) $billingAddressId) : null,
			$shippingAddressId ? self::addressSnapshot((int) $shippingAddressId) : null,
			$customerPartyId);
	}

	/**
	 * As treatmentForAddresses(), for addresses given as snapshots - also one that is not saved yet (an
	 * address typed at checkout: its country, state and postal code decide as a saved one's would).
	 *
	 * @param object      $cart              ConfigboxModelCart::getCartDetails()
	 * @param string|null $billingSnapshot   JSON as addressSnapshot() writes it, null for none
	 * @param string|null $shippingSnapshot  JSON as addressSnapshot() writes it, null for none
	 * @param int         $customerPartyId   whose tax_id stands in for an address without one
	 * @param object|null $buyer             "I'm buying as" (ConfigboxBuyerType::resolve()), applied to the snapshots
	 * @return object see ConfigboxTaxTreatment::build()
	 */
	public static function treatmentForSnapshots($cart, $billingSnapshot, $shippingSnapshot, $customerPartyId, $buyer = null) {
		$doc = new stdClass();
		$doc->billing_address_snapshot = $billingSnapshot;
		$doc->shipping_address_snapshot = $shippingSnapshot;
		$doc->customer_party_id = (int) $customerPartyId;
		if ($buyer && $buyer->type !== '') {
			$doc->buyer_type = $buyer->type;
			$doc->buyer_vat_given = !$buyer->fixed;
			$doc->billing_address_snapshot = ConfigboxBuyerType::applyToSnapshot($doc->billing_address_snapshot, $buyer, true);
			$doc->shipping_address_snapshot = ConfigboxBuyerType::applyToSnapshot($doc->shipping_address_snapshot, $buyer, false);
		}
		return self::documentTreatment($cart, $doc);
	}

	/**
	 * The tax rate and amount of one cart position on a document with this VAT treatment. A cart is priced
	 * in the session of whoever built it, a document is taxed by its customer - so the treatment wins, both
	 * ways:
	 *  - VAT-free under the EU rules (intra-Community supply, export): no tax.
	 *  - Taxed under the EU rules (domestic, standard): the rate of the line's tax class for the place of
	 *    delivery, applied to the line's net - also when the session that priced the cart paid none (a
	 *    staff member or partner with a VAT ID of their own). Where that rate is the one the cart used, the
	 *    cart's amount stays, so the cents match what the cart showed.
	 *  - A store outside the EU, or nothing decided: the cart's own tax, as before.
	 *
	 * @param object      $position  a cart position (baseTotalUnreducedNet/Tax, productData->taxRate/taxclass_id)
	 * @param object|null $treatment ConfigboxTaxTreatment's answer for the document's customer
	 * @return array {rate: float, tax: float}
	 */
	public static function lineTax($position, $treatment) {

		$net = self::positionNet($position);
		$cartTax = round((float) (isset($position->baseTotalUnreducedTax) ? $position->baseTotalUnreducedTax : 0), 4);
		$taxClassId = isset($position->productData->taxclass_id) ? (int) $position->productData->taxclass_id : 0;

		// A net that is not the cart's own (a host-priced product, positionNet()) has no cart tax that fits
		// it: the tax is the rate's share of that net.
		if (abs($net - round((float) $position->baseTotalUnreducedNet, 4)) > 0.00005 && !empty($position->productData->taxRate)) {
			$cartTax = round($net * (float) $position->productData->taxRate / 100, 4);
		}

		// The rate the cart applied, where there is one: derived from the rounded tax, 19 % on 33.33 comes
		// out as 18.9919 - and documents print the rate next to the tax amount.
		$cartRate = ($net != 0.0) ? round(($cartTax / $net) * 100, 4) : 0;
		if ($cartTax != 0.0 && !empty($position->productData->taxRate)) {
			$cartRate = round((float) $position->productData->taxRate, 4);
		}

		// Where the line is taxed (ConfigboxOss) - '' where no tax is due or nothing was decided
		$taxationCountry = ($treatment && !empty($treatment->taxationCountryCode)) ? (string) $treatment->taxationCountryCode : '';

		// A tax-exempt customer (ConfigboxTaxExemption) pays none, in a store in the EU or outside it
		if ($treatment && $treatment->kind === ConfigboxTaxTreatment::CUSTOMER_EXEMPT) {
			return array('rate' => 0, 'tax' => 0.0, 'components' => array(), 'taxationCountry' => '');
		}

		// The taxes of the class at the document's place, a second tax included (ConfigboxTaxRates) - for a store
		// outside the EU only where the state is known (else the cart's own tax, as always)
		$placeTaxes = null;
		$useplace = ($treatment && $treatment->kind !== '' && (!empty($treatment->euRules) || !empty($treatment->deliveryStateId)));
		if ($useplace && !$treatment->exempt) {
			$placeTaxes = self::placeTaxesFor($taxClassId, $treatment);
		}

		// A store outside the EU, delivering to a state the store has on its list: the rate the classic
		// checkout takes for that place (ConfigboxPrices::getTaxRateForPlace() - the class's state rate where
		// there is one; VAT-free where the old rule says so). Without a known state, the cart's own tax.
		if ($treatment && $treatment->kind !== '' && empty($treatment->euRules) && !empty($treatment->deliveryStateId)) {
			// A VAT-free country with states (Canada marked as free): no rate was looked up, and none is due
			if ($treatment->exempt || !$placeTaxes) {
				return array('rate' => 0, 'tax' => 0.0, 'components' => array(), 'taxationCountry' => $taxationCountry);
			}
			$rate = round((float) $placeTaxes->rate, 4);
			if ($cartTax != 0.0 && abs($rate - $cartRate) < 0.0001) {
				return array('rate' => $cartRate, 'tax' => $cartTax, 'components' => $placeTaxes->components, 'taxationCountry' => $taxationCountry);
			}
			return array('rate' => $rate, 'tax' => ConfigboxTaxRates::taxOn($net, $rate, $placeTaxes->components, 4), 'components' => $placeTaxes->components, 'taxationCountry' => $taxationCountry);
		}

		if (!$treatment || $treatment->kind === '' || empty($treatment->euRules)) {
			// The cart's own tax - its taxes as the session's place has them (ConfigboxTaxRates)
			$components = ($cartTax != 0.0 && $taxClassId) ? self::sessionComponents($taxClassId, $cartRate) : array();
			return array('rate' => $cartRate, 'tax' => $cartTax, 'components' => $components, 'taxationCountry' => $taxationCountry);
		}

		if ($treatment->exempt) {
			return array('rate' => 0, 'tax' => 0.0, 'components' => array(), 'taxationCountry' => '');
		}

		$rate = round((float) $placeTaxes->rate, 4);

		if ($cartTax != 0.0 && abs($rate - $cartRate) < 0.0001) {
			return array('rate' => $cartRate, 'tax' => $cartTax, 'components' => $placeTaxes->components, 'taxationCountry' => $taxationCountry);
		}

		// A rate of several taxes: each on its own, rounded to the cent (ConfigboxTaxRates::taxOn()); one tax as always
		return array('rate' => $rate, 'tax' => ConfigboxTaxRates::taxOn($net, $rate, $placeTaxes->components, 4), 'components' => $placeTaxes->components, 'taxationCountry' => $taxationCountry);
	}

	/**
	 * The taxes a rate the cart applied is made of, as the session's customer is taxed (ConfigboxTaxRates) - where they
	 * add up to that rate; else none (one tax).
	 *
	 * @param int   $taxClassId
	 * @param float $cartRate
	 * @return array[]
	 */
	protected static function sessionComponents($taxClassId, $cartRate) {
		$user = ConfigboxUserHelper::getUser();
		$taxes = ConfigboxPrices::taxesForTreatment((int) $taxClassId, ConfigboxTaxTreatment::forCustomer($user), $user->shipping_country_id, $user->shipping_state_id, $user->shipping_county_id, $user->shipping_city_id);
		return (abs(round($taxes->rate, 4) - (float) $cartRate) < 0.0001) ? $taxes->components : array();
	}

	/**
	 * The rate of a tax class at the place a document's goods go to: the class's rate for the delivery country,
	 * or for its state, county or city where the class has a rate of its own there and the place is known
	 * (documentTreatment()). For a treatment that is not exempt under the EU rules.
	 *
	 * Northern Ireland (XI) has no country row of its own - the class's default rate applies there, as for a
	 * customer whose country is not known. A store outside the EU: VAT-free where the old rule says so.
	 *
	 * @param int    $taxClassId
	 * @param object $treatment ConfigboxTaxTreatment's answer
	 * @return float
	 */
	protected static function placeRateFor($taxClassId, $treatment) {
		return round((float) self::placeTaxesFor($taxClassId, $treatment)->rate, 4);
	}

	/**
	 * placeRateFor() with the taxes the rate is made of (ConfigboxTaxRates): {rate, components, source, countryCode}.
	 * Taxed in the country the treatment names (taxationCountryCode - the store's own for a consumer abroad while the
	 * One-Stop Shop does not apply, ConfigboxOss), without the taxes a partial exemption spares.
	 *
	 * @param int    $taxClassId
	 * @param object $treatment
	 * @return object
	 */
	public static function placeTaxesFor($taxClassId, $treatment) {

		if (!empty($treatment->euRules)) {
			$code = (string) $treatment->deliveryCountryCode;
			$countryId = ($code !== '' && $code !== 'XI') ? (int) ConfigboxCountryHelper::getCountryIdByCountry2Code($code) : 0;
		}
		else {
			$countryId = !empty($treatment->deliveryCountryId) ? (int) $treatment->deliveryCountryId : 0;
			// A store outside the EU: VAT-free where the old price rule says so
			if (ConfigboxTaxTreatment::forPlace($countryId, (string) $treatment->buyerVatId)->exempt) {
				return (object) array('rate' => 0.0, 'components' => array(), 'source' => 'exempt', 'countryCode' => '');
			}
			$treatment = clone $treatment;
			$treatment->exempt = false;
		}

		$stateId = ($countryId && !empty($treatment->deliveryStateId)) ? (int) $treatment->deliveryStateId : 0;
		$countyId = ($stateId && !empty($treatment->deliveryCountyId)) ? (int) $treatment->deliveryCountyId : 0;
		$cityId = ($countyId && !empty($treatment->deliveryCityId)) ? (int) $treatment->deliveryCityId : 0;

		return ConfigboxPrices::taxesForTreatment((int) $taxClassId, $treatment, $countryId, $stateId, $countyId, $cityId);
	}

	/**
	 * A cart's delivery or payment method taxed for the place the document's lines are taxed for (lineTax()).
	 * The cart priced it for the place in the customer's account, the document may go to an address elsewhere.
	 *
	 * @param object|null $fee       $cart->delivery or $cart->payment
	 * @param object|null $treatment ConfigboxTaxTreatment's answer for the document's customer
	 * @return object|null The fee itself where its tax fits, else a copy with that place's tax
	 */
	public static function feeFor($fee, $treatment) {

		if (!$fee || !$treatment) {
			return $fee;
		}

		if ($treatment->exempt) {
			$rate = 0.0;
		}
		// Nothing decided, or a store outside the EU and no known state: the cart's own tax, as for the lines
		elseif ($treatment->kind === '' || (empty($treatment->euRules) && empty($treatment->deliveryStateId))) {
			return $fee;
		}
		else {
			$rate = self::placeRateFor(!empty($fee->taxclass_id) ? (int) $fee->taxclass_id : 0, $treatment);
		}

		if (abs($rate - (float) $fee->taxRate) < 0.0001) {
			return $fee;
		}

		$fee = clone $fee;
		$fee->taxRate = $rate;
		$fee->priceTax = ConfigboxDiscountSplit::lineTax($fee->priceNet, $rate);
		$fee->priceGross = $fee->priceNet + $fee->priceTax;

		return $fee;
	}

	/**
	 * Taxes the frozen lines of a document again for another VAT treatment - a quote given to a customer
	 * in another country or of another VAT status. The same decision as lineTax() takes at the freeze,
	 * from what the line kept (its tax class, its net per price layer): exempt lines carry no tax, taxed
	 * ones the class's rate for the delivery country; a line whose rate stays keeps its amounts to the
	 * cent. Every layer's tax follows from its net (the calculated price, the store's own price, the
	 * line's effective price), and the tax rows are written anew for the new place of delivery.
	 *
	 * The caller brings the document's totals, list totals, discount split, tax per rate and the sales
	 * partner's layer up to date afterwards (ConfigboxLinePrices::afterPricesChanged()). The treatment
	 * is recorded on the document here.
	 *
	 * A treatment without a decision (a store outside the EU and no known state: the cart's own tax applied)
	 * changes nothing - there is no cart left to take the tax from.
	 *
	 * @param string $docType   quote | order
	 * @param int    $docId
	 * @param object $treatment ConfigboxTaxTreatment's answer for the document's customer now
	 * @return bool whether the lines were taxed again - false when they are taxed so already (needsRetax())
	 */
	public static function retaxDocument($docType, $docId, $treatment) {

		// The VAT ID check the treatment now rests on, whether or not the lines change
		ConfigboxVatIdValidation::recordOnDocument($docType, (int) $docId, $treatment);

		if (!self::needsRetax($docType, $docId, $treatment)) {
			return false;
		}

		$docId = (int) $docId;
		$targets = array();
		foreach (self::linesOf($docType, $docId) as $line) {
			list($rate, $status, $components) = self::frozenLineTarget($line, $treatment);
			$targets[(int) $line->id] = array('rate' => $rate, 'status' => $status, 'reason' => (string) $treatment->kind,
				'components' => $components, 'taxationCountry' => ($rate != 0.0 && !empty($treatment->taxationCountryCode)) ? (string) $treatment->taxationCountryCode : null);
		}

		self::writeLineTaxes($docType, $docId, $targets, self::documentJurisdiction($treatment, new stdClass()));

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `".self::retaxTables($docType)['doc']."` SET `tax_treatment` = :kind WHERE `id` = :id", array('kind' => (string) $treatment->kind, 'id' => $docId));
		$db->query();

		// Where it is taxed now, the One-Stop Shop, the exemption (3.8.406 / 3.8.407)
		ConfigboxTaxTreatment::writeDocumentColumns($treatment, self::retaxTables($docType)['doc'], $docId);

		return true;
	}

	/**
	 * Other tax rates for some of a document's frozen lines - the store changed a rate (ConfigboxQuoteTaxRates). The
	 * net prices, the VAT treatment and the other lines stay. As with retaxDocument(), the caller brings the totals up
	 * to date (ConfigboxLinePrices::afterPricesChanged()).
	 *
	 * @param string  $docType      quote | order
	 * @param int     $docId
	 * @param float[] $rates        the new rate by line id
	 * @param string  $jurisdiction The delivery country's id for the tax rows, where the document has none yet
	 */
	public static function changeLineRates($docType, $docId, array $rates, $jurisdiction = '') {

		$t = self::retaxTables($docType);
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `jurisdiction` FROM `".$t['tax']."` WHERE `".$t['fk']."` = :docId AND `line_id` IS NOT NULL ORDER BY `id` LIMIT 1", array('docId' => (int) $docId));
		$recorded = (string) $db->loadResult();

		$targets = array();
		foreach ($rates as $lineId => $rate) {
			$targets[(int) $lineId] = array('rate' => (float) $rate, 'status' => null, 'reason' => null);
		}

		self::writeLineTaxes($docType, (int) $docId, $targets, ($recorded !== '') ? $recorded : (string) $jurisdiction);
	}

	/**
	 * Writes the tax of frozen lines, and the document's tax rows anew from all its lines.
	 *
	 * @param string  $docType      quote | order
	 * @param int     $docId
	 * @param array[] $targets      by line id: rate, status and reason (null keeps the line's). Other lines stay.
	 * @param string  $jurisdiction what the tax rows say
	 */
	protected static function writeLineTaxes($docType, $docId, array $targets, $jurisdiction) {

		$t = self::retaxTables($docType);
		$docId = (int) $docId;
		$db = KenedoPlatform::getDb();
		$lines = self::linesOf($docType, $docId);

		// A rate of several taxes: each on its own, rounded to the cent (ConfigboxTaxRates::taxOn())
		$taxOf = function ($net, $rate, $components = null) {
			return ($net === null || $net === '') ? null : ConfigboxTaxRates::taxOn($net, $rate, $components, 4);
		};

		foreach ($lines as $line) {

			if (!isset($targets[(int) $line->id])) {
				continue;
			}

			$target = $targets[(int) $line->id];
			$rate = (float) $target['rate'];
			$sets = array();
			$params = array('id' => (int) $line->id);

			if ($target['status'] !== null) {
				$sets = array('`tax_status` = :status', '`taxability_reason` = :reason');
				$params['status'] = $target['status'];
				$params['reason'] = $target['reason'];
			}

			// The taxes the rate is made of and where it is taxed (3.8.404): as the target says, else the line's own
			// while they still add up to its rate - a rate changed by the store without them is one tax
			if (property_exists($line, 'tax_components')) {
				if (array_key_exists('components', $target)) {
					$line->tax_components = ($rate != 0.0) ? ConfigboxTaxRates::encode($target['components']) : null;
					$line->taxation_country = isset($target['taxationCountry']) ? $target['taxationCountry'] : null;
				}
				elseif ($line->tax_components !== null && abs(ConfigboxTaxRates::combine((array) ConfigboxTaxRates::decode($line->tax_components)) - $rate) > 0.0001) {
					$line->tax_components = null;
				}
				$sets[] = '`tax_components` = :components';
				$sets[] = '`taxation_country` = :taxationCountry';
				$params['components'] = $line->tax_components;
				$params['taxationCountry'] = $line->taxation_country;
			}

			// The same rate (and taxed as before): the amounts stay, to the cent (lineTax() does the same).
			if (self::frozenLineKeepsTax($line, $rate) == false) {
				$line->tax_rate = $rate;
				$line->taxable_amount = $line->line_total_net;
				$components = property_exists($line, 'tax_components') ? ConfigboxTaxRates::decode($line->tax_components) : null;
				$line->tax_amount = $taxOf($line->line_total_net, $rate, $components);
				$sets[] = '`tax_rate` = :rate';
				$sets[] = '`taxable_amount` = `line_total_net`';
				$sets[] = '`tax_amount` = :tax';
				$params['rate'] = $rate;
				$params['tax'] = (float) $line->tax_amount;

				// The price layers (ConfigboxLinePrices): the calculated price's and the store's own price's
				// tax and gross from their net. The partner's layer follows in afterPricesChanged().
				foreach (array('list', 'approver') as $layer) {
					$net = $line->{$layer.'_line_net'};
					if ($net === null || $net === '') {
						continue;
					}
					$tax = $taxOf($net, $rate, $components);
					$sets[] = '`'.$layer.'_tax_amount` = :'.$layer.'_tax';
					$sets[] = '`'.$layer.'_line_gross` = :'.$layer.'_gross';
					$params[$layer.'_tax'] = $tax;
					$params[$layer.'_gross'] = round((float) $net + $tax, 4);
				}
			}

			if ($sets) {
				$db->setPreparedQuery("UPDATE `".$t['line']."` SET ".implode(', ', $sets)." WHERE `id` = :id", $params);
				$db->query();
			}
		}

		// The tax rows anew: one per taxed line, for the new place of delivery. The discount's rows (no
		// line) go too - ConfigboxDocumentDiscount::apply() writes them again from these.
		$db->setPreparedQuery("DELETE FROM `".$t['tax']."` WHERE `".$t['fk']."` = :docId", array('docId' => $docId));
		$db->query();

		foreach ($lines as $line) {
			if ((float) $line->tax_amount != 0.0) {
				$row = self::buildTaxRateRow($line, $docId, (int) $line->id, $t['fk'], $jurisdiction);
				$db->insertObject($t['tax'], $row, 'id');
			}
		}
	}

	/**
	 * Whether a document's frozen lines are taxed otherwise than this treatment taxes them: another
	 * rate or VAT status on a line, tax rows for another place of delivery, or another treatment on
	 * record. Measured against the lines themselves - not against the customer's details, which may have
	 * changed since (a VAT ID entered on another quote).
	 *
	 * @param string $docType   quote | order
	 * @param int    $docId
	 * @param object $treatment ConfigboxTaxTreatment's answer for the document's customer now
	 * @return bool false also for a treatment without a decision (see retaxDocument())
	 */
	public static function needsRetax($docType, $docId, $treatment) {

		// A store outside the EU: only a known state decides a rate (lineTax() has the same rule)
		if (!$treatment || (string) $treatment->kind === '' || (empty($treatment->euRules) && empty($treatment->deliveryStateId))) {
			return false;
		}

		$t = self::retaxTables($docType);
		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("SELECT `tax_treatment` FROM `".$t['doc']."` WHERE `id` = :id", array('id' => (int) $docId));
		if ((string) $db->loadResult() !== (string) $treatment->kind) {
			return true;
		}

		// Taxed in another country than recorded (the One-Stop Shop applies now, or no longer)
		if (ConfigboxUpdateHelper::tableFieldExists($t['doc'], 'taxation_country')) {
			$db->setPreparedQuery("SELECT `taxation_country` FROM `".$t['doc']."` WHERE `id` = :id", array('id' => (int) $docId));
			$recorded = $db->loadResult();
			if ($recorded !== null && (string) $recorded !== (string) $treatment->taxationCountryCode) {
				return true;
			}
		}

		foreach (self::linesOf($docType, (int) $docId) as $line) {
			list($rate, $status) = self::frozenLineTarget($line, $treatment);
			if ((string) $line->tax_status !== $status || self::frozenLineKeepsTax($line, $rate) == false) {
				return true;
			}
		}

		// A treatment that names no country (a customer whose country is not known) says nothing about the rows.
		$jurisdiction = self::documentJurisdiction($treatment, new stdClass());
		if ($jurisdiction === '') {
			return false;
		}
		$db->setPreparedQuery("SELECT COUNT(*) FROM `".$t['tax']."` WHERE `".$t['fk']."` = :docId AND `line_id` IS NOT NULL AND `jurisdiction` <> :jurisdiction",
			array('docId' => (int) $docId, 'jurisdiction' => $jurisdiction));
		return ((int) $db->loadResult() > 0);
	}

	/**
	 * What a frozen line's tax is under a treatment - the decision lineTax() takes for a cart's line.
	 *
	 * @return array [rate (float), tax_status (exempt|taxable)]
	 */
	protected static function frozenLineTarget($line, $treatment) {
		if ($treatment->exempt && (!empty($treatment->euRules) || $treatment->kind === ConfigboxTaxTreatment::CUSTOMER_EXEMPT)) {
			return array(0.0, 'exempt', array());
		}
		$taxes = self::placeTaxesFor(self::taxClassOfLine($line), $treatment);
		return array(round((float) $taxes->rate, 4), $treatment->exempt ? 'exempt' : 'taxable', $taxes->components);
	}

	/** Whether a frozen line keeps its tax amounts at this rate: the rate it has, and taxed as it was. */
	protected static function frozenLineKeepsTax($line, $rate) {
		return ((float) $line->tax_amount != 0.0 || $rate == 0.0) && abs($rate - (float) $line->tax_rate) < 0.0001;
	}

	public static function linesOf($docType, $docId) {
		$t = self::retaxTables($docType);
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `".$t['line']."` WHERE `".$t['fk']."` = :docId ORDER BY `ordering`, `id`", array('docId' => (int) $docId));
		return (array) $db->loadObjectList();
	}

	protected static function retaxTables($docType) {
		$isQuote = ($docType === 'quote');
		return array(
			'doc'  => $isQuote ? '#__cbx_quote' : '#__cbx_order',
			'line' => $isQuote ? '#__cbx_quote_line' : '#__cbx_order_line',
			'tax'  => $isQuote ? '#__cbx_quote_tax_rate' : '#__cbx_order_tax_rate',
			'fk'   => $isQuote ? 'quote_id' : 'order_id',
		);
	}

	/**
	 * The tax class a frozen line was priced with: its own record of it, else its product snapshot's.
	 *
	 * @param object $line A quote or order line
	 * @return int 0 when neither says
	 */
	public static function taxClassOfLine($line) {
		if (isset($line->tax_category) && $line->tax_category !== null && $line->tax_category !== '') {
			return (int) $line->tax_category;
		}
		$product = !empty($line->product_snapshot) ? json_decode($line->product_snapshot, true) : null;
		return (is_array($product) && !empty($product['taxclass_id'])) ? (int) $product['taxclass_id'] : 0;
	}

	/**
	 * A cart's figures as a document with this VAT treatment will freeze them: per position (net, tax, rate,
	 * gross) at the regular price, the cart's customer-group discount on them (ConfigboxDocumentDiscount -
	 * the same split over the tax rates the frozen document gets), the totals after it and the tax per rate.
	 * Everything that shows what an order WILL charge reads these - the checkout summary, the Commerce cart
	 * and exit screen, the agent checkout, the storefront cart answers - so what the buyer (or their agent)
	 * reads is what the order gets.
	 *
	 * @param object[]    $positions cart positions
	 * @param object|null $treatment
	 * @return object {lines: {net, tax, rate, gross}[] keyed like $positions (regular price), subtotal (the
	 *                lines' net), discount (positive, 0 for none), discountGross (the discount with the tax it
	 *                takes off), net (after the discount), tax, gross, taxesByRate: {rate, amount}[] by rate
	 *                ascending after the discount - lines without tax add nothing}
	 */
	public static function figuresForTreatment($positions, $treatment) {
		$lines = self::linesInBase($positions, $treatment);
		return self::figuresFromLines($lines, ConfigboxDocumentDiscount::ofCartPositions($positions));
	}

	/**
	 * The figures of figuresForTreatment() in a currency, to the cent what the document will say: every line's
	 * net times the currency's rate and its tax from that net, as ConfigboxDocumentCurrency::scaleLines() does it
	 * (a converted tax, rounded before, comes out a cent off), and the discount converted and split over them.
	 *
	 * @param object $figures figuresForTreatment()'s answer (base currency)
	 * @param float  $rate
	 * @return object
	 */
	public static function figuresIn($figures, $rate) {
		if ((float) $rate == 1.0) {
			return $figures;
		}
		$rate = (float) $rate;
		$lines = array();
		foreach ($figures->lines as $key => $line) {
			$net = round($line->net * $rate, 4);
			$tax = ((float) $line->tax != 0.0) ? ConfigboxTaxRates::taxOn($net, $line->rate, isset($line->components) ? $line->components : null, 4) : 0.0;
			$lines[$key] = (object) array('net' => $net, 'tax' => $tax, 'rate' => $line->rate, 'gross' => $net + $tax,
				'components' => isset($line->components) ? $line->components : array());
		}
		return self::figuresFromLines($lines, round($figures->discount * $rate, 2));
	}

	/**
	 * What a cart shows before checkout, and on which address it assumes (previewBasis() says it in
	 * words): the VAT treatment and the figures a document frozen from it would get, for the addresses
	 * given - or, where none is chosen yet, for the customer's default delivery and billing address
	 * (defaultAddressIds()); a customer without one is taxed as their account says (documentTreatment()).
	 *
	 * @param object $cart              ConfigboxModelCart::getCartDetails()
	 * @param int    $partyId           the buyer (whose addresses, whose tax_id)
	 * @param int    $billingAddressId  0: the default
	 * @param int    $shippingAddressId 0: the default
	 * @param object[]|null $positions  only these positions (the agent checkout's lines), all if null
	 * @return object {treatment, figures (base currency), billingAddressId, shippingAddressId, assumed (bool:
	 *                the addresses are the defaults, nothing was chosen)}
	 */
	public static function preview($cart, $partyId, $billingAddressId = 0, $shippingAddressId = 0, $positions = null) {

		$assumed = (!$billingAddressId && !$shippingAddressId);
		if ($assumed) {
			list($billingAddressId, $shippingAddressId) = self::defaultAddressIds((int) $partyId);
		}
		$shippingAddressId = $shippingAddressId ?: $billingAddressId;
		$billingAddressId = $billingAddressId ?: $shippingAddressId;

		$out = new stdClass();
		$out->billingAddressId = (int) $billingAddressId;
		$out->shippingAddressId = (int) $shippingAddressId;
		$out->assumed = $assumed;
		$out->treatment = self::treatmentForAddresses($cart, (int) $billingAddressId, (int) $shippingAddressId, (int) $partyId);
		$out->figures = self::figuresForTreatment(($positions !== null) ? $positions : (!empty($cart->positions) ? $cart->positions : array()), $out->treatment);
		return $out;
	}

	/**
	 * Which address the tax of a preview() is for, in words and as data - shown with the tax wherever a
	 * cart is priced before an address is chosen (the cart page, the exit screen, the agent and storefront
	 * cart answers), so nobody takes a VAT-free export price for the domestic one or the other way round.
	 *
	 * @param object $preview preview()
	 * @return array {addressId (0: none), place ("Vienna, Austria", '' for none), countryCode, assumed (the
	 *               default, nothing chosen), treatment (ConfigboxTaxTreatment kind), exempt, note (the
	 *               exemption note, '' for none), text (the sentence to show)}
	 */
	public static function previewBasis($preview) {

		$addressId = (int) $preview->shippingAddressId;
		$place = '';
		$countryCode = '';

		// An address that is not saved yet (the agent checkout's): its city and country come with the preview
		$row = !empty($preview->unsavedAddress) ? (object) $preview->unsavedAddress : null;
		if (!$row && $addressId) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `city`, `country_code` FROM `#__cbx_address` WHERE `id` = :id", array('id' => $addressId));
			$row = $db->loadObject();
		}
		if ($row) {
			$countryCode = strtoupper((string) $row->country_code);
			$country = ConfigboxCountryHelper::getCountry((int) ConfigboxCountryHelper::getCountryIdByCountry2Code($countryCode));
			$place = implode(', ', array_filter(array(trim((string) $row->city), $country ? ConfigboxCountryHelper::getLocalizedName($countryCode, (string) $country->country_name) : $countryCode), 'strlen'));
		}

		// A PunchOut cart has no checkout here - it goes back to the buyer's purchasing system, which
		// orders it. "Worked out again for the address you choose at checkout" promised a step that never comes.
		$punchOut = class_exists('ConfigboxPunchoutHelper') && ConfigboxPunchoutHelper::getActiveSession() !== null;

		if ($punchOut) {
			$text = ($place === '')
				? KText::_('COMMERCE2_TAX_BASIS_PUNCHOUT_ACCOUNT', 'Tax as for the country in your customer account. Your purchasing system receives the cart with these figures.')
				: sprintf(KText::_('COMMERCE2_TAX_BASIS_PUNCHOUT', 'Tax for delivery to %s. Your purchasing system receives the cart with these figures.'), $place);
		}
		elseif ($place === '' && !KenedoPlatform::p()->isLoggedIn()) {
			$text = KText::_('COMMERCE2_TAX_BASIS_VISITOR', 'Tax as for our own country. It is worked out again for the address you enter at checkout.');
		}
		elseif ($place === '') {
			$text = KText::_('COMMERCE2_TAX_BASIS_ACCOUNT', 'Tax as for the country in your customer account. It is worked out again for the address you choose at checkout.');
		}
		elseif ($preview->assumed) {
			$text = sprintf(KText::_('COMMERCE2_TAX_BASIS_DEFAULT', 'Tax for delivery to %s, your default address. It is worked out again for the address you choose at checkout.'), $place);
		}
		else {
			$text = sprintf(KText::_('COMMERCE2_TAX_BASIS_CHOSEN', 'Tax for delivery to %s.'), $place);
		}

		return array(
			'addressId'   => ($place !== '') ? $addressId : 0,
			'place'       => $place,
			'countryCode' => $countryCode,
			'assumed'     => (bool) $preview->assumed,
			'treatment'   => (string) $preview->treatment->kind,
			'exempt'      => (bool) $preview->treatment->exempt,
			'note'        => (string) $preview->treatment->note,
			'text'        => $text,
		);
	}

	/**
	 * A customer's default addresses, as a document made without a choice gets them: the default delivery
	 * and billing address (each standing in for the other), else the first saved address - the person's own,
	 * and for a member without any, the company's in the same order (ConfigboxModelAddress::getUsableAddresses()).
	 *
	 * @param int $partyId
	 * @param int $authorPartyId who makes the document, where that is somebody else: a sales partner gets its
	 *                           customer's own addresses only, not those of the company the customer works at
	 * @return int[] billing id, shipping id - 0, 0 for a customer without addresses
	 */
	public static function defaultAddressIds($partyId, $authorPartyId = 0) {

		$byOwner = array();
		foreach (KenedoModel::getModel('ConfigboxModelAddress')->getUsableAddresses($partyId) as $address) {
			if ($address->is_company_address && $authorPartyId && (int) $authorPartyId !== (int) $partyId) {
				continue;
			}
			$byOwner[(int) $address->party_id][(int) $address->id] = $address;
		}

		if (!$byOwner) {
			return array(0, 0);
		}

		$addresses = reset($byOwner);
		$owner = reset($addresses);
		$billing = isset($addresses[(int) $owner->default_billing_address_id]) ? (int) $owner->default_billing_address_id : 0;
		$shipping = isset($addresses[(int) $owner->default_shipping_address_id]) ? (int) $owner->default_shipping_address_id : 0;

		if (!$billing && !$shipping) {
			$billing = $shipping = min(array_keys($addresses));
		}

		return array($billing ?: $shipping, $shipping ?: $billing);
	}

	/**
	 * THE place a frozen line's net is read from a cart position (the position's total for its quantity, in
	 * the base currency). Everything that freezes or previews a line - its unit price, its tax
	 * (lineTax()), the checkout figures, the discount split and the currency conversion that follow - goes
	 * through here, so a host that prices a product itself (Magento's own price instead of ConfigBox's)
	 * hooks in at this one point and the rest follows. On Magento the cart position has the host's price in
	 * its totals already (ConfigboxModelCart::getCartDetails()), the cart's discount included.
	 *
	 * @param object $position a cart position
	 * @return float
	 */
	public static function positionNet($position) {
		return round((float) $position->baseTotalUnreducedNet, 4);
	}

	/**
	 * The lines of figuresForTreatment() in the base currency: each position's net and its tax under the
	 * treatment, as the freeze writes the line.
	 *
	 * @return object[] {net, tax, rate, gross} keyed like $positions
	 */
	protected static function linesInBase($positions, $treatment) {
		$lines = array();
		foreach ($positions as $key => $position) {
			$net = self::positionNet($position);
			$tax = self::lineTax($position, $treatment);
			$lines[$key] = (object) array('net' => $net, 'tax' => $tax['tax'], 'rate' => $tax['rate'], 'gross' => $net + $tax['tax'],
				'components' => isset($tax['components']) ? $tax['components'] : array());
		}
		return $lines;
	}

	/**
	 * The totals over some lines with a discount on them - grouped and split exactly as
	 * ConfigboxDocumentDiscount::apply() does on the frozen document (ConfigboxDocumentDiscount::shares()).
	 *
	 * @param object[] $lines    {net, tax, rate, gross}
	 * @param float    $discount positive
	 * @return object see figuresForTreatment()
	 */
	protected static function figuresFromLines(array $lines, $discount) {

		$out = new stdClass();
		$out->lines = $lines;
		$out->subtotal = 0.0;
		$lineTax = 0.0;
		$netByRate = array();
		$taxByRate = array();

		foreach ($lines as $line) {
			$key = ConfigboxDiscountSplit::rateKey(((float) $line->tax != 0.0) ? $line->rate : 0);
			$netByRate[$key] = (isset($netByRate[$key]) ? $netByRate[$key] : 0.0) + (float) $line->net;
			$taxByRate[$key] = (isset($taxByRate[$key]) ? $taxByRate[$key] : 0.0) + (float) $line->tax;
			$out->subtotal += (float) $line->net;
			$lineTax += (float) $line->tax;
		}

		$shares = ConfigboxDocumentDiscount::shares($discount, $netByRate, $taxByRate);

		$out->discount = $shares->discount;
		$out->discountGross = round($shares->discount - $shares->discountTax, 4);
		$out->net = round($out->subtotal - $shares->discount, 4);
		$out->tax = round($lineTax + $shares->discountTax, 4);
		$out->gross = $out->net + $out->tax;

		ksort($taxByRate, SORT_NUMERIC);
		$out->taxesByRate = array();
		foreach ($taxByRate as $key => $amount) {
			if ((float) $key == 0.0) {
				continue;
			}
			$amount += isset($shares->rows[$key]) ? $shares->rows[$key]['taxOff'] : 0.0;
			$taxable = $netByRate[$key] - (isset($shares->rows[$key]) ? abs((float) $shares->rows[$key]['discount']) : 0.0);
			$out->taxesByRate[] = array('rate' => (float) $key, 'amount' => round($amount, 4), 'taxable' => round($taxable, 4));
		}

		// A rate made of several taxes (GST + PST ...) is shown as those taxes (ConfigboxTaxRates)
		$out->taxesByRate = ConfigboxTaxRates::expand($out->taxesByRate, ConfigboxTaxRates::componentsByRateOf(array_map(function ($line) {
			return array('rate' => ((float) $line->tax != 0.0) ? $line->rate : 0, 'components' => isset($line->components) ? $line->components : null,
				'net' => (float) $line->net, 'tax' => (float) $line->tax);
		}, $lines)));

		return $out;
	}

	/**
	 * Build one frozen line record from a cart position.
	 * @param object      $position
	 * @param int         $docId
	 * @param string      $lineFk
	 * @param int         $ordering
	 * @param object|null $treatment ConfigboxTaxTreatment's answer for the document's customer
	 */
	protected static function buildLineRecord($position, $docId, $lineFk, $ordering, $treatment = null) {

		$qty = max(1, (int) $position->quantity);

		// A position's totals are FOR ITS QUANTITY already (ConfigboxModelCartposition multiplies them
		// before they get here). Taking the total for the unit price and multiplying again charged a
		// line of two for four - invisible as long as every line had a quantity of one.
		$lineTotalNet = self::positionNet($position);
		$unitNet = round($lineTotalNet / $qty, 4);
		$taxable = $lineTotalNet;

		// Taxed by the document's customer, not by the session that priced the cart - both ways (lineTax())
		$lineTaxed = self::lineTax($position, $treatment);
		$lineTax = $lineTaxed['tax'];
		$rate = $lineTaxed['rate'];

		$line = new stdClass();
		$line->id = null;
		$line->{$lineFk} = (int) $docId;
		$line->ordering = (int) $ordering;
		$line->product_id = (int) $position->prod_id;
		$line->product_snapshot = self::productSnapshot($position);
		$line->quantity = $qty;
		$line->unit_price_net = $unitNet;
		$line->line_total_net = $lineTotalNet;
		$line->price_override_net = null;
		$line->override_reason = null;
		$line->overridden_by_party_id = null;
		// The list layer (ConfigboxLinePrices): what the calculation said, never overwritten.
		$line->list_line_net = $lineTotalNet;
		$line->list_tax_amount = $lineTax;
		$line->list_line_gross = round($lineTotalNet + $lineTax, 4);
		$line->tax_category = isset($position->productData->taxclass_id) ? (string) $position->productData->taxclass_id : null;
		$line->tax_status = ($treatment && $treatment->exempt) ? 'exempt' : 'taxable';
		$line->taxable_amount = $taxable;
		$line->tax_rate = $rate;
		$line->tax_amount = $lineTax;
		// The taxes the rate is made of (GST + PST ...; NULL for one tax) and the country it is of (3.8.404)
		$line->tax_components = ((float) $lineTax != 0.0) ? ConfigboxTaxRates::encode(isset($lineTaxed['components']) ? $lineTaxed['components'] : null) : null;
		$line->taxation_country = !empty($lineTaxed['taxationCountry']) ? (string) $lineTaxed['taxationCountry'] : null;
		$line->tax_behavior = 'exclusive';
		$line->taxability_reason = ($treatment && $treatment->kind !== '') ? $treatment->kind : null;
		$line->custom_fields = null;
		// The configuration code, or why there is none - frozen, so a code on a document keeps meaning what it meant
		foreach (ConfigboxConfigurationCodes::getDocumentColumns($position) as $column => $value) {
			$line->$column = $value;
		}
		$line->commission_pct = null;
		$line->commission_amount = null;
		$line->overage_pct = null;
		$line->partner_unit_price_net = null;
		$line->overage_amount = null;
		$line->created_at = self::now();
		$line->updated_at = self::now();

		// Order-only columns (harmless extras on quote inserts — insertObject only writes real columns).
		if ($lineFk === 'order_id') {
			$line->origin_line_item_id = null;
			$line->import_adjustment_net = null;
		}

		return $line;
	}

	/** Build one frozen config row from a cart position selection. */
	protected static function buildConfigRecord($selection, $lineId, $ordering) {

		$config = new stdClass();
		$config->id = null;
		$config->line_id = (int) $lineId;
		$config->ordering = (int) $ordering;
		$config->question_id = isset($selection->questionId) ? (int) $selection->questionId : null;
		// The stored selection is the answer id for answer-taking questions, a value for free-entry ones.
		$config->answer_id = self::getAnswerIdOf($config->question_id, isset($selection->selection) ? $selection->selection : null);
		$config->question_snapshot = self::questionSnapshot($selection);
		$config->value = isset($selection->selection) ? (string) $selection->selection : null;
		$config->output_value = isset($selection->outputValue) ? (string) $selection->outputValue : null;
		$config->price_net = round((float) (isset($selection->basePriceNet) ? $selection->basePriceNet : 0), 4);
		$config->weight = round((float) (isset($selection->weight) ? $selection->weight : 0), 3);
		$config->show_in_overviews = (!empty($selection->showInOverviews)) ? 1 : 0;
		$config->created_at = self::now();
		$config->updated_at = self::now();

		return $config;
	}

	/**
	 * The answer a stored selection stands for: only an answer of that very question. A number the customer typed may
	 * be the id of some other question's answer.
	 *
	 * @param int|null $questionId
	 * @param mixed    $selection
	 * @return int|null null for a value the customer entered
	 */
	protected static function getAnswerIdOf($questionId, $selection) {

		if (!$questionId || !is_scalar($selection) || !ctype_digit((string) $selection)) {
			return null;
		}

		$answerId = (int) $selection;
		return ($answerId > 0 && (int) ConfigboxAssignmentsHelper::getQuestionIdForAnswer($answerId) === (int) $questionId) ? $answerId : null;
	}

	/** Build a single combined frozen tax-rate row for a line (Phase 1). */
	protected static function buildTaxRateRow($line, $docId, $lineId, $taxFk, $jurisdiction) {
		$row = new stdClass();
		$row->id = null;
		$row->{$taxFk} = (int) $docId;
		$row->line_id = (int) $lineId;
		$row->jurisdiction = (string) $jurisdiction;
		$row->tax_name = KText::_('COMMERCE2_TAXNAME_DEFAULT');
		$row->rate = (float) $line->tax_rate;
		$row->taxable_amount = (float) $line->taxable_amount;
		$row->tax_amount = (float) $line->tax_amount;
		$row->taxation_country = isset($line->taxation_country) ? $line->taxation_country : null;
		return $row;
	}

	// ================================================================================================
	// Snapshots (engine-owned JSON) + helpers
	// ================================================================================================

	protected static function productSnapshot($position) {
		$pd = isset($position->productData) ? $position->productData : new stdClass();
		return json_encode(array(
			'product_id' => (int) $position->prod_id,
			'title'      => isset($position->productTitle) ? $position->productTitle : (isset($pd->title) ? $pd->title : ''),
			'sku'        => isset($pd->sku) ? $pd->sku : '',
			'image'      => isset($pd->prod_image) ? $pd->prod_image : '',
			'base_price_net' => isset($pd->basePriceNet) ? (float) $pd->basePriceNet : 0,
			'taxclass_id'    => isset($pd->taxclass_id) ? $pd->taxclass_id : null,
			'weight'         => isset($position->weight) ? (float) $position->weight : 0,
			// The size of one piece and how pieces are packed: a quote's shipping is priced from its lines
			'size'           => isset($position->size) ? array($position->size->length, $position->size->width, $position->size->height) : null,
			'size_unit'      => (string) CbSettings::getInstance()->get('dimensionunits'),
			'parcel_pieces'  => isset($pd->parcel_pieces) ? max(1, (int) $pd->parcel_pieces) : 1,
			'parcel_padding' => isset($pd->parcel_padding) ? (float) $pd->parcel_padding : 0,
			'parcel_weight'  => isset($pd->parcel_weight) ? (float) $pd->parcel_weight : 0,
			// What the customer was told: the delivery time and whether the line is made to their specification (no
			// right of withdrawal) - frozen, so a later change to the product does not rewrite an order
			'dispatch_time'  => isset($pd->dispatch_time) ? (int) $pd->dispatch_time : 0,
			'made_to_spec'   => ConfigboxWithdrawal::isProductMadeToSpec((int) $position->prod_id),
		), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	}

	protected static function questionSnapshot($selection) {
		return json_encode(array(
			'question_id'    => isset($selection->questionId) ? (int) $selection->questionId : null,
			'question_type'  => isset($selection->type) ? $selection->type : null,
			'question_title' => isset($selection->questionTitle) ? $selection->questionTitle : '',
		), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	}

	/** Snapshot a cbx_address row into JSON (the frozen record of truth for a document). */
	public static function addressSnapshot($addressId) {
		if (empty($addressId)) {
			return null;
		}
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_address` WHERE `id` = ".(int) $addressId);
		$addr = $db->loadObject();
		if (!$addr) {
			return null;
		}
		// With the VAT ID: what its VIES check said when the document was made (ConfigboxVatIdValidation)
		$fields = array('recipient_name','organization','phone','email','line1','line2','city','postal_code',
			'country_code','subdivision_code','tax_id','tax_id_type','tax_id_validation_status','tax_id_validated_at','tax_id_validation_ref');
		$out = array('address_id' => (int) $addressId);
		foreach ($fields as $f) {
			$out[$f] = isset($addr->$f) ? $addr->$f : null;
		}
		// The state, county and city chosen from the store's lists: what the tax rate depends on
		$out += ConfigboxAddressPlace::getRegion($addr->custom_fields);

		// The fields a store added to the address, with their labels and texts as they read now
		$storeFields = ConfigboxAddressStoreFields::getSnapshotFields($addressId);
		if ($storeFields) {
			$out['store_fields'] = $storeFields;
		}
		return json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	}

	/**
	 * Freezes the euro rate of a document's currency on its day (eur_rate, 3.8.406): what the EUR 10,000 threshold of
	 * the One-Stop Shop counts it at (ConfigboxOss::inEur()).
	 *
	 * @param string $table #__cbx_quote | #__cbx_order
	 * @param int    $docId
	 */
	public static function recordEurRate($table, $docId) {
		if (!ConfigboxUpdateHelper::tableFieldExists($table, 'eur_rate')) {
			return;
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `currency` FROM `".$table."` WHERE `id` = :id", array('id' => (int) $docId));
		$currency = (string) $db->loadResult();
		$db->setPreparedQuery("UPDATE `".$table."` SET `eur_rate` = :rate WHERE `id` = :id",
			array('rate' => ConfigboxOss::eurPerUnit($currency, gmdate('Y-m-d')), 'id' => (int) $docId));
		$db->query();
	}

	/**
	 * A document's tax_breakdown JSON, built from its frozen lines: one entry per rate with the net amount
	 * taxed at it and the tax - so a document with 19 % and 7 % lines has two. Call it after the lines are
	 * written or repriced; it never patches an earlier breakdown.
	 *
	 * @param string $docType      quote|order
	 * @param int    $docId
	 * @param string $jurisdiction What the rows of the lines say (the delivery country id), '' if unknown
	 * @return string JSON list of {jurisdiction, name, rate, taxable, amount}, by rate ascending; empty for a
	 *                tax-free document
	 */
	public static function buildTaxBreakdown($docType, $docId, $jurisdiction) {

		$isQuote = ($docType === 'quote');
		$lineTable = $isQuote ? '#__cbx_quote_line' : '#__cbx_order_line';
		$fk = $isQuote ? 'quote_id' : 'order_id';

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT ROUND(`tax_rate`, 2) AS `rate`, SUM(`line_total_net`) AS `taxable`, SUM(`tax_amount`) AS `amount`
			FROM `".$lineTable."`
			WHERE `".$fk."` = :docId AND `tax_amount` <> 0
			GROUP BY ROUND(`tax_rate`, 2)
			ORDER BY ROUND(`tax_rate`, 2)", array('docId' => (int) $docId));

		$byRate = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$byRate[ConfigboxDiscountSplit::rateKey($row->rate)] = array('taxable' => (float) $row->taxable, 'amount' => (float) $row->amount);
		}

		// A discount on the whole document (ConfigboxDocumentDiscount): its rows - one per rate, no line -
		// take each rate's share off the taxable amount and the tax.
		$db->setPreparedQuery("
			SELECT `rate`, SUM(`taxable_amount`) AS `taxable`, SUM(`tax_amount`) AS `amount`
			FROM `".($isQuote ? '#__cbx_quote_tax_rate' : '#__cbx_order_tax_rate')."`
			WHERE `".$fk."` = :docId AND `line_id` IS NULL
			GROUP BY `rate`", array('docId' => (int) $docId));
		foreach ((array) $db->loadObjectList() as $row) {
			$key = ConfigboxDiscountSplit::rateKey($row->rate);
			if (isset($byRate[$key])) {
				$byRate[$key]['taxable'] += (float) $row->taxable;
				$byRate[$key]['amount'] += (float) $row->amount;
			}
		}

		$out = array();
		foreach ($byRate as $key => $row) {
			$out[] = array(
				'jurisdiction' => (string) $jurisdiction,
				'name'         => KText::_('COMMERCE2_TAXNAME_DEFAULT'),
				'rate'         => round((float) $key, 2),
				'taxable'      => round($row['taxable'], 4),
				'amount'       => round($row['amount'], 4),
			);
		}

		// A rate made of several taxes: one entry per tax, with its name (ConfigboxTaxRates)
		$out = ConfigboxTaxRates::expand($out, ConfigboxTaxRates::componentsOfDocument($docType, (int) $docId));
		foreach ($out as $index => $entry) {
			if (isset($entry['kind'])) {
				$out[$index]['name'] = ($entry['name'] !== '') ? $entry['name'] : KText::_('COMMERCE2_TAXNAME_DEFAULT');
				unset($out[$index]['kind'], $out[$index]['compound']);
			}
		}

		return json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	}

	/**
	 * Where a document is taxed: the delivery country (id) its VAT treatment was decided for - the
	 * document's own address, not the session that priced the cart. Northern Ireland (XI) is recorded as
	 * the UK's row, the country its address carries. Without a decided country: the cart's.
	 *
	 * @param object|null $treatment ConfigboxTaxTreatment's answer for the document
	 * @param object      $cart
	 * @return string country id, '' if unknown
	 */
	protected static function documentJurisdiction($treatment, $cart) {
		$code = ($treatment && !empty($treatment->deliveryCountryCode)) ? (string) $treatment->deliveryCountryCode : '';
		if ($code !== '') {
			$countryId = (int) ConfigboxCountryHelper::getCountryIdByCountry2Code($code === 'XI' ? 'GB' : $code);
			if ($countryId) {
				return (string) $countryId;
			}
		}
		return self::cartJurisdiction($cart);
	}

	protected static function cartJurisdiction($cart) {
		if (!empty($cart->userInfo) && !empty($cart->userInfo->shipping_country_id)) {
			return (string) $cart->userInfo->shipping_country_id;
		}
		return '';
	}

	/**
	 * Generate the next human document number, atomically. Uses an INSERT..SELECT-guarded counter row in the
	 * sysvar KV so concurrent freezes never collide (unlike MAX()+1). Format: <prefix>-<zero-padded seq>.
	 */
	protected static function nextNumber($table, $column, $prefix) {
		$db = KenedoPlatform::getDb();
		$key = 'number_seq_'.trim($table, '#_');

		// Ensure the counter row exists, then bump it atomically and read it back in one round-trip.
		$db->setQuery("INSERT INTO `#__cbx_commerce2_sysvar` (`k`, `v`) VALUES ('".$db->getEscaped($key)."', '0')
			ON DUPLICATE KEY UPDATE `v` = LAST_INSERT_ID(CAST(`v` AS UNSIGNED) + 1)");
		$db->query();
		$seq = (int) $db->insertid();

		// On the very first insert LAST_INSERT_ID() isn't set by our expression; fall back to 1.
		if ($seq === 0) {
			$db->setQuery("UPDATE `#__cbx_commerce2_sysvar` SET `v` = '1' WHERE `k` = '".$db->getEscaped($key)."'");
			$db->query();
			$seq = 1;
		}

		return $prefix.'-'.str_pad((string) $seq, 6, '0', STR_PAD_LEFT);
	}

	/** A record with every non-external property key present (store() requires a complete record). */
	protected static function emptyRecord($model) {
		$rec = new stdClass();
		foreach ($model->getProperties() as $name => $prop) {
			if ($prop->getPropertyDefinition('storeExternally')) {
				continue;
			}
			$rec->$name = $prop->getPropertyDefinition('default', null);
		}
		return $rec;
	}

	protected static function now() {
		return KenedoTimeHelper::getFormattedOnly('now', 'datetime');
	}

	protected static function requireParams($spec, $keys) {
		foreach ($keys as $key) {
			if (!isset($spec->$key) || $spec->$key === '') {
				throw new Exception('Commerce2FreezeService: required parameter "'.$key.'" is missing.');
			}
		}
	}

}

/**
 * The cart or the quote became a document already: somebody was faster, or it was asked for twice. Carries the document to
 * show instead - the order, where a quote became one.
 */
class ConfigboxCommerceAlreadyOrdered extends KenedoValidationException {

	/** @var string quote | order | saved (the kept copy of a saved cart) */
	public $documentType;

	/** @var int */
	public $documentId;

	/**
	 * @param string $type   quote | order
	 * @param int    $id
	 * @param string $number
	 * @param string $message What the person reads, '' for a plain sentence that names the document
	 */
	public function __construct($type, $id, $number, $message = '') {

		if ($type === 'quote') {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT o.`id`, o.`order_number` FROM `#__cbx_quote` AS q JOIN `#__cbx_order` AS o ON o.`id` = q.`converted_order_id` WHERE q.`id` = :id", array('id' => (int) $id));
			$order = $db->loadObject();
			if ($order) {
				list($type, $id, $number) = array('order', $order->id, $order->order_number);
			}
		}

		$this->documentType = $type;
		$this->documentId = (int) $id;

		parent::__construct($message !== '' ? $message : 'This became '.$type.' '.$number.' already. It cannot be ordered or quoted a second time.');
	}

	/**
	 * @return string The document's page, for the person who is signed in
	 */
	public function getDocumentLink() {
		if ($this->documentType === ConfigboxSavedCarts::DOC_TYPE) {
			return ConfigboxSavedCarts::getListLink();
		}
		return ConfigboxCommerce2Partner::getDocumentLink($this->documentType, $this->documentId);
	}
}
