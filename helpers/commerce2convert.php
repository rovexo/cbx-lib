<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ConvertService — turn an accepted quote into an order.
 *
 * B2B convention (see docs/cb4-specs/com_configbox_commerce2_spec.md §5.1): the order is a FAITHFUL COPY of
 * the frozen quote — same prices, same line/product/question snapshots, same tax rows — NOT re-priced to
 * "today". Honours the quote's valid_until. A deliberate re-quote (prices moved / quote expired) is a
 * separate action that starts a fresh quote, never a silent re-price here.
 *
 * Correctness points baked in:
 *   - parent-first cloning with an id-map: lines are cloned first (capturing new ids), then configs are
 *     re-parented to the NEW line id (never the stale quote-line id);
 *   - every frozen snapshot / total is copied VERBATIM (no recompute — that would defeat the freeze);
 *   - idempotent + double-conversion-proof: guarded by the quote's status and the UNIQUE(converted_order_id)
 *     / UNIQUE(origin_quote_id) constraints, all inside one transaction.
 */
class Commerce2ConvertService {

	/**
	 * Convert a quote to an order.
	 *
	 * With $provisional the copy is an order that waits for its online payment (ConfigboxCommerce2Provisional): a
	 * placeholder number, hidden, and NOT linked to the quote - the quote stays open, a second Pay makes a second
	 * copy, and only the copy that gets paid becomes the quote's order (linkPaidCopy()). No webhook, no won deal yet.
	 *
	 * With $treatment the order is taxed for it - a quote that names no address, ordered in its checkout for the
	 * address chosen there (VAT follows the destination). Its net prices and discount stay; only the tax and the totals
	 * follow, inside the same transaction, so the order's webhook and everything after it carry the order's own tax.
	 *
	 * @param int         $quoteId
	 * @param bool        $provisional
	 * @param object|null $treatment ConfigboxTaxTreatment's answer for the order's addresses; null: the quote's tax
	 * @param array       $orderFields What the caller knows of the order already (a host's payment method:
	 *                                 payment_provider_key), written before order.created goes out so the webhook says it.
	 *                                 Only these columns: payment_provider_key, host_order_ref.
	 * @return int the new order id
	 * @throws Exception if the quote is missing, already converted, or a write fails (rolled back)
	 */
	public static function convert($quoteId, $provisional = false, $treatment = null, array $orderFields = array()) {

		$quoteId = (int) $quoteId;
		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = ".$quoteId);
		$quote = $db->loadObject();
		if (!$quote) {
			throw new Exception('Commerce2ConvertService: quote "'.$quoteId.'" not found.');
		}

		$db->startTransaction();

		try {

			// One order per quote: a second request waits for the first one here and is told its order (the UNIQUE
			// keys back this up at the DB level).
			$db->setPreparedQuery("SELECT `converted_order_id` FROM `#__cbx_quote` WHERE `id` = :id FOR UPDATE", array('id' => $quoteId));
			if ((int) $db->loadResult() || $quote->status === 'converted') {
				throw new ConfigboxCommerceAlreadyOrdered('quote', $quoteId, (string) $quote->quote_number);
			}

			// --- 1. The order (verbatim copy of the quote's frozen header) ------------------------------
			$order = self::orderFromQuote($quote, $provisional);
			$db->insertObject('#__cbx_order', $order, 'id');
			$orderId = (int) $order->id;

			// What the customer accepted when the quote was ordered (an order that waited for an approval) goes with it
			ConfigboxLegalAcceptance::copyToOrder($quoteId, $orderId);

			// --- 2. Clone lines parent-first, building a quote-line-id -> order-line-id map -------------
			$lineIdMap = array();

			$db->setQuery("SELECT * FROM `#__cbx_quote_line` WHERE `quote_id` = ".$quoteId." ORDER BY `ordering`, `id`");
			$quoteLines = $db->loadObjectList();

			if ($quoteLines) {
				foreach ($quoteLines as $ql) {
					$ol = self::orderLineFromQuoteLine($ql, $orderId);
					$db->insertObject('#__cbx_order_line', $ol, 'id');
					$lineIdMap[(int) $ql->id] = (int) $ol->id;
				}
			}

			// --- 3. Clone configs, re-parented to the NEW order-line id (never the stale quote-line id) --
			if (!empty($lineIdMap)) {
				$quoteLineIds = array_keys($lineIdMap);
				$db->setQuery("SELECT * FROM `#__cbx_quote_line_config` WHERE `line_id` IN (".implode(',', array_map('intval', $quoteLineIds)).") ORDER BY `line_id`, `ordering`, `id`");
				$quoteConfigs = $db->loadObjectList();

				if ($quoteConfigs) {
					foreach ($quoteConfigs as $qc) {
						$newLineId = $lineIdMap[(int) $qc->line_id];
						$oc = self::copyRow($qc, array('line_id' => $newLineId));
						$db->insertObject('#__cbx_order_line_config', $oc, 'id');
					}
				}
			}

			// --- 4. Clone the frozen tax-rate rows (re-parent to the order + the mapped line) -----------
			$db->setQuery("SELECT * FROM `#__cbx_quote_tax_rate` WHERE `quote_id` = ".$quoteId." ORDER BY `id`");
			$quoteTaxRows = $db->loadObjectList();
			if ($quoteTaxRows) {
				foreach ($quoteTaxRows as $qt) {
					$overrides = array('order_id' => $orderId);
					unset($qt->quote_id);
					$mappedLine = (!empty($qt->line_id) && isset($lineIdMap[(int) $qt->line_id])) ? $lineIdMap[(int) $qt->line_id] : null;
					$overrides['line_id'] = $mappedLine;
					$ot = self::copyRow($qt, $overrides);
					$db->insertObject('#__cbx_order_tax_rate', $ot, 'id');
				}
			}

			// --- 4a. The quote's delivery line came with the lines: the order's own row names the method too (the
			//         orders list's column "Delivery" - Rovexo\CbxCore\Sales\Delivery\DeliveryLines)
			\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Delivery\DeliveryLines::class)->noteOnOrder($orderId);

			// --- 4b. Taxed for the address it goes to, where the quote named none ------------------------
			if ($treatment) {
				Commerce2QuoteService::retaxForAddress('order', $orderId, $treatment);
			}

			// --- 5. A copy that waits for its payment: hidden, the quote open (linkPaidCopy() links them) --
			if ($provisional) {
				$db->setPreparedQuery("UPDATE `#__cbx_order` SET `awaiting_payment` = 1, `checkout_state` = :state WHERE `id` = :id",
					array('state' => ConfigboxCommerce2Provisional::buildState(0, $quoteId), 'id' => $orderId));
				$db->query();
				$db->commitTransaction();
				return $orderId;
			}

			// --- 5. Link the two documents and mark the quote converted (both sides, one transaction) ---
			$orderUpdate = new stdClass();
			$orderUpdate->id = $orderId;
			$orderUpdate->origin_quote_id = $quoteId;
			foreach (array('payment_provider_key' => 64, 'host_order_ref' => 64) as $field => $length) {
				if (isset($orderFields[$field]) && (string) $orderFields[$field] !== '') {
					$orderUpdate->$field = mb_substr((string) $orderFields[$field], 0, $length);
				}
			}
			$db->updateObject('#__cbx_order', $orderUpdate, 'id');

			$quoteUpdate = new stdClass();
			$quoteUpdate->id = $quoteId;
			$quoteUpdate->converted_order_id = $orderId;
			$quoteUpdate->status = 'converted';
			$db->updateObject('#__cbx_quote', $quoteUpdate, 'id');
			ConfigboxCommerceTouch::quote($quoteId);

			$db->commitTransaction();

			// After the commit (or, inside an outer transaction, its delivery waits for that commit).
			ConfigboxWebhookEvents::orderCreated($orderId, $quoteId);

			// A sales partner's quote that became an order: its customer bought - the partner's deal is won,
			// whoever accepted it (the partner, its customer, an approver, the store, an assistant).
			Commerce2DealService::markWonOnConversion($quoteId);

			// Its e-mails, written once the request is done (ConfigboxCommerce2OrderMail)
			ConfigboxCommerce2OrderMail::orderCreated($orderId, 'quote');

			return $orderId;
		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			throw $e;
		}
	}

	/**
	 * The paid copy of a quote (convert() with $provisional, promoted by its payment) becomes the quote's order: the
	 * two are linked and the quote is converted, the webhook goes out and a sales partner's deal is won - what convert()
	 * does at once for an order that needs no payment first.
	 *
	 * Never throws on the quote's state: the money is in and the order exists whatever happened to the quote meanwhile.
	 * A quote that became another order already (a second tab paid too) is left as it is and the order stands alone,
	 * logged for the store.
	 *
	 * @param int $orderId The promoted order
	 * @param int $quoteId The quote it was copied from
	 * @return bool Whether the quote is this order's now
	 */
	public static function linkPaidCopy($orderId, $quoteId) {

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("UPDATE `#__cbx_quote` SET `converted_order_id` = :order, `status` = 'converted' WHERE `id` = :quote AND `converted_order_id` IS NULL",
			array('order' => (int) $orderId, 'quote' => (int) $quoteId));
		$db->query();

		if ((int) $db->getAffectedRows() !== 1) {
			KLog::log('Commerce order '.(int) $orderId.' was paid for quote '.(int) $quoteId.', which is another order already: the order stands on its own.', 'error');
			return false;
		}

		$db->setPreparedQuery("UPDATE `#__cbx_order` SET `origin_quote_id` = :quote WHERE `id` = :order", array('quote' => (int) $quoteId, 'order' => (int) $orderId));
		$db->query();
		ConfigboxCommerceTouch::quote((int) $quoteId);

		ConfigboxWebhookEvents::orderCreated((int) $orderId, (int) $quoteId);
		Commerce2DealService::markWonOnConversion((int) $quoteId);

		return true;
	}

	// ================================================================================================
	// Builders
	// ================================================================================================

	/**
	 * Build the order header from the quote header — copying frozen values verbatim.
	 *
	 * @param object $quote
	 * @param bool   $provisional A copy that waits for its payment: a placeholder number, the store's next one is not used up
	 * @return object
	 */
	protected static function orderFromQuote($quote, $provisional = false) {

		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		$order = new stdClass();
		$order->id = null;
		$order->order_number = $provisional ? ConfigboxCommerce2Provisional::placeholderNumber() : self::nextOrderNumber();
		$order->author_party_id = (int) $quote->author_party_id;
		$order->customer_party_id = (int) $quote->customer_party_id;
		$order->created_by_party_id = isset($quote->created_by_party_id) ? $quote->created_by_party_id : null;
		$order->billing_address_id = isset($quote->billing_address_id) ? $quote->billing_address_id : null;
		$order->shipping_address_id = isset($quote->shipping_address_id) ? $quote->shipping_address_id : null;
		$order->billing_address_snapshot = isset($quote->billing_address_snapshot) ? $quote->billing_address_snapshot : null;
		$order->shipping_address_snapshot = isset($quote->shipping_address_snapshot) ? $quote->shipping_address_snapshot : null;
		$order->status = 'pending';
		$order->customer_reference = isset($quote->customer_reference) ? $quote->customer_reference : null;
		$order->buyer_note = isset($quote->buyer_note) ? $quote->buyer_note : null;
		$order->cost_center = isset($quote->cost_center) ? $quote->cost_center : null;
		$order->customer_undisclosed = !empty($quote->customer_undisclosed) ? 1 : 0;
		$order->paid = 0;
		$order->paid_on = null;
		$order->origin_quote_id = null; // set after insert (step 5), together with the quote side
		$order->currency = $quote->currency;
		// The quote's currency and the rate it was made at - an order is in the currency its quote was in.
		$order->currency_id = isset($quote->currency_id) ? $quote->currency_id : null;
		$order->currency_rate = isset($quote->currency_rate) ? $quote->currency_rate : null;
		$order->total_net = $quote->total_net;
		$order->total_tax = $quote->total_tax;
		$order->total_gross = $quote->total_gross;
		$order->total_discount = $quote->total_discount;
		$order->tax_breakdown = isset($quote->tax_breakdown) ? $quote->tax_breakdown : null;
		$order->tax_treatment = isset($quote->tax_treatment) ? $quote->tax_treatment : null;
		// Who buys, as the quote was requested ("I'm buying as", ConfigboxBuyerType) - no switch when it is accepted
		if (!empty($quote->buyer_type) && ConfigboxUpdateHelper::tableFieldExists('#__cbx_order', 'buyer_type')) {
			$order->buyer_type = $quote->buyer_type;
			$order->buyer_type_source = 'quote';
		}
		// The VAT ID check the quote was taxed with (ConfigboxVatIdValidation)
		foreach (array('vat_id_check_id', 'vat_id_check_status', 'vat_id_check_ref', 'vat_id_checked_at') as $column) {
			$order->$column = isset($quote->$column) ? $quote->$column : null;
		}
		$order->vat_id_not_verified = !empty($quote->vat_id_not_verified) ? 1 : 0;
		// Where it was taxed, the One-Stop Shop, the exemption (3.8.406 / 3.8.407)
		foreach (array('taxation_country', 'delivery_country', 'oss_scheme', 'eur_rate', 'tax_exemption_id', 'tax_exemption_ref') as $column) {
			if (property_exists($quote, $column)) {
				$order->$column = $quote->$column;
			}
		}
		$order->commission_pct = isset($quote->commission_pct) ? $quote->commission_pct : null;
		// What the sales partner earns travels with the document; the lines carry theirs (copyRow).
		$order->sales_partner_id = isset($quote->sales_partner_id) ? $quote->sales_partner_id : null;
		$order->commission_total = isset($quote->commission_total) ? $quote->commission_total : null;
		$order->overage_total = isset($quote->overage_total) ? $quote->overage_total : null;
		$order->partner_total_net = isset($quote->partner_total_net) ? $quote->partner_total_net : null;
		// The prices in layers (ConfigboxLinePrices) and the discount's parts (ConfigboxDocumentDiscount):
		// the lines carry theirs through copyRow, the header columns are named here.
		foreach (array('partner_total_tax', 'partner_total_gross', 'list_total_net', 'list_total_tax', 'list_total_gross', 'cart_discount', 'discount_pct') as $column) {
			$order->$column = isset($quote->$column) ? $quote->$column : null;
		}
		$order->source = 'native';
		$order->import_batch_id = null;

		// An AI agent asked to turn the quote into this order (Commerce2QuoteService::accept()).
		if (!empty($quote->agent_accepted_at) && ConfigboxUpdateHelper::tableFieldExists('#__cbx_order', 'agent_label')) {
			$order->agent_client_id = isset($quote->agent_client_id) ? $quote->agent_client_id : null;
			$order->agent_token_id = isset($quote->agent_token_id) ? $quote->agent_token_id : null;
			$order->agent_label = isset($quote->agent_label) ? $quote->agent_label : null;
		}

		// The store approved the agent's order before it was checked out (a customer who pays first -
		// ConfigboxAgentAccess::decideStoreApproval()): the order carries that decision as well.
		if (isset($quote->store_approval_status) && (string) $quote->store_approval_status === 'approved' && ConfigboxUpdateHelper::tableFieldExists('#__cbx_order', 'store_approval_decided_at')) {
			$order->store_approval_note = $quote->store_approval_note;
			$order->store_approval_decided_at = $quote->store_approval_decided_at;
			$order->store_approval_decided_by_user_id = $quote->store_approval_decided_by_user_id;
			if (isset($quote->store_approval_decided_in_back_office) && ConfigboxUpdateHelper::tableFieldExists('#__cbx_order', 'store_approval_decided_in_back_office')) {
				$order->store_approval_decided_in_back_office = $quote->store_approval_decided_in_back_office;
			}
		}

		$order->created_at = $now;
		$order->updated_at = $now;

		return $order;
	}

	/** Build an order line from a quote line — verbatim, plus origin_line_item_id lineage. */
	protected static function orderLineFromQuoteLine($ql, $orderId) {
		$ol = self::copyRow($ql, array(
			'order_id' => (int) $orderId,
			'origin_line_item_id' => (int) $ql->id,
			'import_adjustment_net' => null,
		));
		// Drop the quote-specific FK column carried over by copyRow's blanket copy.
		unset($ol->quote_id);
		return $ol;
	}

	/**
	 * Copy a loaded DB row into a fresh insert object: all columns except the PK, with overrides applied and
	 * fresh timestamps. Snapshots/prices/etc. are carried VERBATIM (the whole point of a faithful clone).
	 *
	 * @param object $row
	 * @param array  $overrides  column => value to set/replace
	 * @return object
	 */
	protected static function copyRow($row, $overrides = array()) {
		$copy = new stdClass();
		foreach (get_object_vars($row) as $col => $val) {
			if ($col === 'id') {
				continue;
			}
			$copy->$col = $val;
		}
		foreach ($overrides as $col => $val) {
			$copy->$col = $val;
		}
		$copy->id = null;
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		if (property_exists($copy, 'created_at')) {
			$copy->created_at = $now;
		}
		if (property_exists($copy, 'updated_at')) {
			$copy->updated_at = $now;
		}
		return $copy;
	}

	/** Atomic order-number generator (shares the sysvar counter scheme with the freeze service). */
	protected static function nextOrderNumber() {
		$db = KenedoPlatform::getDb();
		$key = 'number_seq_cbx_order';
		$db->setQuery("INSERT INTO `#__cbx_commerce2_sysvar` (`k`, `v`) VALUES ('".$db->getEscaped($key)."', '0')
			ON DUPLICATE KEY UPDATE `v` = LAST_INSERT_ID(CAST(`v` AS UNSIGNED) + 1)");
		$db->query();
		$seq = (int) $db->insertid();
		if ($seq === 0) {
			$db->setQuery("UPDATE `#__cbx_commerce2_sysvar` SET `v` = '1' WHERE `k` = '".$db->getEscaped($key)."'");
			$db->query();
			$seq = 1;
		}
		return 'O-'.str_pad((string) $seq, 6, '0', STR_PAD_LEFT);
	}

}
