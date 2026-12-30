<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2CommissionService — what a sales partner earns on a quote or an order.
 *
 * TWO THINGS A PARTNER EARNS
 *   commission  a share of the net value of what it sells, at the store's price
 *   overage     a share of what it sells for ABOVE the store's price - which exists only where the
 *               partner said what it charges its customer (`partner_unit_price_net` on the line)
 *
 * FIVE PLACES A PERCENTAGE CAN BE SET - the most specific one that is filled in wins, and commission
 * and overage are resolved independently of each other:
 *   1. this partner for this product   cbx_sales_partner_product
 *   2. the product, for the partner's  cbx_product_group_rate - the group is the partner company's
 *      customer group                  (cbx_company.customer_group_id), not its customer's
 *   3. the product                     cbx_products.partner_commission_percent / partner_overage_percent
 *   4. the partner                     cbx_company.commission_percent / overage_percent - while
 *                                      override_commission / override_overage is on
 *   5. the store                       settings partner_commission_percent / partner_overage_percent
 * The product ranks above the partner because a product percentage says something about the margin
 * of the thing sold; where a partner is meant to earn its own rate on such a product, level 1 says so.
 *
 * FROZEN WITH THE DOCUMENT. The percentages are written onto each line when the document is raised
 * and never looked up again for it - a rate changed later applies to later documents. The AMOUNTS
 * follow the line: they are recalculated when the store releases other prices and when the partner
 * sets what it charges.
 *
 * REFUNDS. Where the store says so (setting partner_refund_deduction), a refund books a deduction with the day of the
 * refund (Sales\Commission\RefundDeductions); the order's own commission stays as it was earned.
 *
 * Money stays where it is: nothing here pays anybody. The figures are what the store and the partner
 * settle by.
 *
 * @see docs/internal/specs/com_configbox_agentic_procurement_spec.md
 */
class Commerce2CommissionService {

	/**
	 * @return float[] commissionPercent, overagePercent - the store's defaults.
	 */
	public static function getStoreRates() {
		return array(
			'commissionPercent' => self::percent(ConfigboxCommerce2Settings::get('partner_commission_percent', 0)),
			'overagePercent'    => self::percent(ConfigboxCommerce2Settings::get('partner_overage_percent', 0)),
		);
	}

	/** The five levels, most specific first - the order resolveRates() picks in. */
	const LEVELS = array('partner_product', 'product_group', 'product', 'partner', 'store');

	/**
	 * The percentages that apply to one partner selling one product.
	 *
	 * @param object|null $partner   A cbx_company row (null: no partner in particular - only the product
	 *                               and the store count)
	 * @param int         $productId 0 = no product in particular (the partner's general rates)
	 * @param string|null $below     One of LEVELS: leave that level and the more specific ones out - what
	 *                               would apply if that level were empty. The admin forms say so next to
	 *                               the field (getFallbackHint()).
	 * @return array commissionPercent, overagePercent (floats), commissionSource, overageSource
	 *               (partner_product | product_group | product | partner | store)
	 */
	public static function resolveRates($partner, $productId, $below = null) {

		$levels = self::getRateLevels($partner, $productId);

		$order = self::LEVELS;

		if ($below !== null && in_array($below, $order, true)) {
			$order = array_slice($order, array_search($below, $order, true) + 1);
		}

		$out = array();

		foreach (array('commission', 'overage') as $what) {
			foreach ($order as $level) {
				if (isset($levels[$level]) && $levels[$level][$what] !== null && $levels[$level][$what] !== '') {
					$out[$what.'Percent'] = self::percent($levels[$level][$what]);
					$out[$what.'Source'] = $level;
					break;
				}
			}
		}

		return $out;
	}

	/**
	 * What each level says for one partner and one product - null where a level says nothing. The store
	 * level always has a value.
	 *
	 * @param object|null $partner   A cbx_company row
	 * @param int         $productId
	 * @return array level => array(commission, overage); levels that do not apply are left out
	 */
	public static function getRateLevels($partner, $productId) {

		$store = self::getStoreRates();

		$levels = array(
			'store'   => array('commission' => $store['commissionPercent'], 'overage' => $store['overagePercent']),
			'partner' => array(
				// A company's own percentage counts while its switch is on - the column alone says nothing.
				'commission' => ($partner && !empty($partner->override_commission) && isset($partner->commission_percent)) ? $partner->commission_percent : null,
				'overage'    => ($partner && !empty($partner->override_overage) && isset($partner->overage_percent)) ? $partner->overage_percent : null,
			),
		);

		$productId = (int) $productId;

		if ($productId) {

			$db = KenedoPlatform::getDb();

			$db->setQuery("SELECT `partner_commission_percent` AS `commission`, `partner_overage_percent` AS `overage` FROM `#__cbx_products` WHERE `id` = ".$productId);
			$product = $db->loadAssoc();
			$levels['product'] = $product ? $product : array('commission' => null, 'overage' => null);

			if ($partner && !empty($partner->id)) {
				$db->setQuery("SELECT `commission_percent` AS `commission`, `overage_percent` AS `overage` FROM `#__cbx_sales_partner_product`
					WHERE `sales_partner_id` = ".(int) $partner->id." AND `product_id` = ".$productId);
				$own = $db->loadAssoc();
				$levels['partner_product'] = $own ? $own : array('commission' => null, 'overage' => null);
			}

			if ($partner && !empty($partner->customer_group_id)) {
				$db->setPreparedQuery(
					"SELECT `commission_percent` AS `commission`, `overage_percent` AS `overage` FROM `#__cbx_product_group_rate` WHERE `product_id` = :product AND `group_id` = :group",
					array('product' => $productId, 'group' => (int) $partner->customer_group_id)
				);
				$group = $db->loadAssoc();
				$levels['product_group'] = $group ? $group : array('commission' => null, 'overage' => null);
			}

		}

		return $levels;
	}

	/**
	 * Writes what the partner earns onto a document and its lines. Call it whenever the lines' prices
	 * changed - and once when the document is raised, which is when the percentages are frozen.
	 *
	 * A document nobody's partner raised is left alone (all figures stay NULL).
	 *
	 * @param string $type  quote | order
	 * @param int    $docId
	 */
	public static function applyToDocument($type, $docId) {

		$docTable = ($type === 'order') ? '#__cbx_order' : '#__cbx_quote';
		$lineTable = ($type === 'order') ? '#__cbx_order_line' : '#__cbx_quote_line';
		$fk = ($type === 'order') ? 'order_id' : 'quote_id';
		$docId = (int) $docId;

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `".$docTable."` WHERE `id` = ".$docId);
		$doc = $db->loadObject();

		if (!$doc) {
			return;
		}

		if (!empty($doc->sales_partner_id)) {
			$partner = ConfigboxCommerce2Partner::getPartner((int) $doc->sales_partner_id);
		}
		else {
			$partner = ConfigboxCommerce2Partner::getApprovedPartnerForParty((int) $doc->author_party_id);
		}

		if (!$partner) {
			return;
		}

		$db->setQuery("SELECT * FROM `".$lineTable."` WHERE `".$fk."` = ".$docId." ORDER BY `ordering`, `id`");
		$lines = $db->loadObjectList();
		$lines = $lines ? $lines : array();

		$commissionTotal = 0.0;
		$overageTotal = 0.0;
		$partnerTotalNet = 0.0;
		$partnerTotalTax = 0.0;
		$hasPartnerPrice = false;
		$totalNet = 0.0;

		foreach ($lines as $line) {

			$update = new stdClass();
			$update->id = (int) $line->id;

			if ($line->commission_pct === null || $line->overage_pct === null) {
				// First time: freeze the percentages onto the line.
				// The delivery line (Rovexo\CbxCore\Sales\Delivery) earns nothing: commissions are on the goods
				$rates = (isset($line->line_kind) && $line->line_kind === 'delivery')
					? array('commissionPercent' => 0, 'overagePercent' => 0)
					: self::resolveRates($partner, (int) $line->product_id);
				$line->commission_pct = $rates['commissionPercent'];
				$line->overage_pct = $rates['overagePercent'];
				$update->commission_pct = $line->commission_pct;
				$update->overage_pct = $line->overage_pct;
			}

			$quantity = (int) $line->quantity;
			$unit = Commerce2QuoteService::effectiveUnitNet($line);
			$lineNet = (float) $line->line_total_net;

			$update->commission_amount = round($lineNet * (float) $line->commission_pct / 100, 4);

			if ($line->partner_unit_price_net !== null && $line->partner_unit_price_net !== '') {
				$hasPartnerPrice = true;
				// Overage: what the partner charges above its buy price - the store's own price where it set
				// one, else the list price (effectiveUnitNet()).
				$above = max(0.0, (float) $line->partner_unit_price_net - $unit) * $quantity;
				$update->overage_amount = round($above * (float) $line->overage_pct / 100, 4);
				// The partner's layer (ConfigboxLinePrices): never below its buy price. Since 3.8.230 that
				// cannot arise any more - a quote the buyer has keeps its prices until it expires, the store
				// can only lower them (ConfigboxLinePrices::setStorePrices()), and a new pricing is a copy
				// without the partner's prices - so the max() only guards documents from before.
				$partnerNet = round(max($unit, (float) $line->partner_unit_price_net) * $quantity, 4);
				$partnerTax = ConfigboxLinePrices::taxOf($line, $partnerNet);
				$update->partner_line_net = $partnerNet;
				$update->partner_tax_amount = $partnerTax;
				$update->partner_line_gross = round($partnerNet + $partnerTax, 4);
				$partnerTotalNet += $partnerNet;
				$partnerTotalTax += $partnerTax;
			}
			else {
				$update->overage_amount = 0;
				$partnerTotalNet += $lineNet;
				$partnerTotalTax += (float) $line->tax_amount;
			}

			$db->updateObject($lineTable, $update, 'id');

			$commissionTotal += $update->commission_amount;
			$overageTotal += $update->overage_amount;
			$totalNet += $lineNet;
		}

		$update = new stdClass();
		$update->id = $docId;
		$update->sales_partner_id = (int) $partner->id;
		$update->commission_total = round($commissionTotal, 4);
		$update->overage_total = round($overageTotal, 4);
		$update->partner_total_net = $hasPartnerPrice ? round($partnerTotalNet, 4) : null;
		$update->partner_total_tax = $hasPartnerPrice ? round($partnerTotalTax, 4) : null;
		$update->partner_total_gross = $hasPartnerPrice ? round($partnerTotalNet + $partnerTotalTax, 4) : null;
		// The effective percentage over the whole document (the lines may differ).
		$update->commission_pct = ($totalNet > 0) ? round($commissionTotal / $totalNet * 100, 2) : null;
		$db->updateObject($docTable, $update, 'id');

		// A sales partner's new quote starts its deal: open, at the first stage (Commerce2DealService).
		if ($docTable === '#__cbx_quote') {
			Commerce2DealService::initDeal($docId);
		}

		// updateObject() skips NULLs: a document whose partner took all its prices off loses its totals here.
		if (!$hasPartnerPrice) {
			$db->setQuery("UPDATE `".$docTable."` SET `partner_total_net` = NULL, `partner_total_tax` = NULL, `partner_total_gross` = NULL WHERE `id` = ".$docId);
			$db->query();
		}
	}

	/**
	 * The partner says what it charges its customer, line by line. That price is the partner's own
	 * business - it changes nothing about what the store charges - but it is what the customer copy of
	 * the quote prints, and what an overage is calculated from.
	 *
	 * @param int   $quoteId
	 * @param int   $partyId         The person acting (must be one of the partner's people).
	 * @param array $unitNetByLineId line id => net unit price; '' or null takes the price off again
	 * @return array Commerce2CommissionService::getEarnings('quote', …)
	 * @throws KenedoNotFoundException   when the quote is not theirs to see
	 * @throws KenedoValidationException when it cannot be priced, or a price is below the store's
	 */
	public static function setCustomerPrices($quoteId, $partyId, array $unitNetByLineId) {

		$quoteId = (int) $quoteId;
		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = ".$quoteId." AND ".Commerce2QuoteService::visibilityCondition((int) $partyId));
		$quote = $db->loadObject();

		$partner = ConfigboxCommerce2Partner::getApprovedPartnerForParty((int) $partyId);

		if (!$quote || !$partner || (int) $quote->sales_partner_id !== (int) $partner->id) {
			throw new KenedoNotFoundException('There is no quote with ID '.$quoteId.'.');
		}

		// The store's word, its customer group's or its own (ConfigboxLinePrices): the same refusal on
		// every way in - the page, the API, an assistant.
		if (ConfigboxLinePrices::partnerMayChangePrices($partner) == false) {
			throw new ConfigboxLinePricesDeniedException(ConfigboxLinePrices::getPartnerRefusal());
		}

		if (!Commerce2QuoteService::pricesAreReleased($quote)) {
			throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_PRICES_NOT_RELEASED', 'This quote has no prices yet. You can set your prices once we have released ours.'));
		}

		if (!in_array($quote->status, array('draft', 'sent'), true)) {
			throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_PRICES_CLOSED', 'This quote is closed - its prices can no longer be changed.'));
		}

		$db->setQuery("SELECT * FROM `#__cbx_quote_line` WHERE `quote_id` = ".$quoteId);
		$lines = $db->loadObjectList('id');
		$lines = $lines ? $lines : array();

		$changes = array();
		$issues = array();

		// Every line is checked before anything is written, and every problem is reported - each under
		// the name of the line's field on the quote page (customer_unit_price[<line id>]), so the page
		// marks the field and an assistant reads one sentence per line.
		foreach ($unitNetByLineId as $lineId => $value) {

			$lineId = (int) $lineId;
			$field = self::customerPriceFieldName($lineId);
			$label = KText::_('COMMERCE2_PARTNER_YOUR_UNIT_PRICE', 'Your unit price');

			if (!isset($lines[$lineId])) {
				$issues[] = array('field' => $field, 'label' => $label, 'message' => 'Line '.$lineId.' is not a line of quote '.$quote->quote_number.'.');
				continue;
			}

			$problem = self::getCustomerPriceProblem($lines[$lineId], $value, (string) $quote->currency);

			if ($problem !== '') {
				$issues[] = array('field' => $field, 'label' => $label, 'message' => $problem);
				continue;
			}

			$changes[$lineId] = ($value === null || trim((string) $value) === '') ? null : round((float) self::normaliseCustomerPrice($value), 4);
		}

		if ($issues) {
			throw new KenedoValidationException('', $issues);
		}

		$db->startTransaction();

		try {

			$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

			foreach ($changes as $lineId => $price) {

				$current = $lines[$lineId]->partner_unit_price_net;
				if (($current === null && $price === null) || ($current !== null && $price !== null && round((float) $current, 4) == $price)) {
					continue;
				}

				// Who set it and when; taking it off takes the partner's layer off with it.
				if ($price === null) {
					$db->setPreparedQuery("UPDATE `#__cbx_quote_line` SET `partner_unit_price_net` = NULL, `partner_line_net` = NULL, `partner_tax_amount` = NULL, `partner_line_gross` = NULL,
						`partner_price_by_party_id` = NULL, `partner_price_at` = NULL WHERE `id` = :id", array('id' => (int) $lineId));
				}
				else {
					$db->setPreparedQuery("UPDATE `#__cbx_quote_line` SET `partner_unit_price_net` = :price, `partner_price_by_party_id` = :party, `partner_price_at` = :now WHERE `id` = :id",
						array('price' => $price, 'party' => (int) $partyId, 'now' => $now, 'id' => (int) $lineId));
				}
				$db->query();

				// The customer's price of this line changed: the line and its quote are newer.
				ConfigboxCommerceTouch::quoteLine($lineId);
			}

			self::applyToDocument('quote', $quoteId);

			// The customer's prices changed: an approval given for the old amount no longer counts
			Commerce2QuoteService::withdrawApproval($quoteId);

			$db->commitTransaction();

		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		return self::getEarnings('quote', $quoteId);
	}

	/** The largest unit price a partner can give its customer (the column holds 16 digits before the point). */
	const CUSTOMER_PRICE_MAX = 999999999999;

	/**
	 * @param int $lineId
	 * @return string The name of a line's "Your unit price" field on the quote page - and the field an
	 *                assistant's refusal names (KenedoValidationException issues).
	 */
	public static function customerPriceFieldName($lineId) {
		return 'customer_unit_price['.(int) $lineId.']';
	}

	/**
	 * A price as the partner's field shows it: the language's decimal mark and digit grouping, as the
	 * amounts beside it ("3,260.00" next to "€ 3,260.00", "3.260,00" next to "3.260,00 €").
	 *
	 * @param float|string|null $value
	 * @return string '' for none
	 */
	public static function formatCustomerPriceInput($value) {
		if ($value === null || $value === '') {
			return '';
		}
		return number_format((float) $value, 2, KText::_('DECIMAL_MARK', '.'), KText::_('DIGIT_GROUPING_SYMBOL', ','));
	}

	/**
	 * What a partner typed, as a plain number string: the field shows grouped amounts
	 * (formatCustomerPriceInput()), so a value grouped in threes with the language's digit grouping
	 * symbol - and the language's decimal mark after it - is read as such. Anything else keeps the old
	 * reading: a comma counts as the decimal point ("12,5" is 12.5). Assistants send plain numbers.
	 * assets/javascript/formissues.js reads a field the same way.
	 *
	 * @param mixed $value
	 * @return string The normalised text (possibly still not a number - the caller checks)
	 */
	public static function normaliseCustomerPrice($value) {

		$value = str_replace(array("\xC2\xA0", "\xE2\x80\xAF"), ' ', trim((string) $value));
		$grouping = (string) KText::_('DIGIT_GROUPING_SYMBOL', ',');
		$decimal = (string) KText::_('DECIMAL_MARK', '.');

		if ($grouping !== '' && $grouping !== $decimal) {
			$pattern = '/^-?\d{1,3}(?:'.preg_quote($grouping, '/').'\d{3})+(?:'.preg_quote($decimal, '/').'\d+)?$/';
			if (preg_match($pattern, $value) === 1) {
				return str_replace(array($grouping, $decimal), array('', '.'), $value);
			}
		}

		return str_replace(',', '.', $value);
	}

	/**
	 * What is wrong with a price a partner gives its customer for one line - the rules of
	 * setCustomerPrices(), which the quote page also prints on the field for its own check
	 * before sending (assets/javascript/commerce2quotepage.js reads data-min).
	 *
	 *  - empty: fine, it takes the partner's price off the line;
	 *  - otherwise a plain number (a comma counts as the decimal point), not below zero,
	 *  - and not below the list price, nor below the store's unit price to the partner where that is
	 *    higher (getCustomerPriceFloor()).
	 *
	 * @param object $line     A cbx_quote_line row
	 * @param mixed  $value    What was entered
	 * @param string $currency For the sentence
	 * @return string The problem in a sentence for the partner, '' when there is none
	 */
	public static function getCustomerPriceProblem($line, $value, $currency) {

		if ($value === null || trim((string) $value) === '') {
			return '';
		}

		$normalised = self::normaliseCustomerPrice($value);

		if (preg_match('/^-?(\d+\.?\d*|\.\d+)$/', $normalised) !== 1) {
			return sprintf(KText::_('COMMERCE2_PARTNER_PRICE_INVALID', '%s is not a price.'), trim((string) $value));
		}

		if ((float) $normalised < 0) {
			return KText::_('COMMERCE2_PARTNER_PRICE_NEGATIVE', 'A price cannot be below zero.');
		}

		if ((float) $normalised > self::CUSTOMER_PRICE_MAX) {
			return KText::_('COMMERCE2_PARTNER_PRICE_TOO_HIGH', 'That price is too high. Please check it.');
		}

		$floor = self::getCustomerPriceFloor($line, $currency);

		if (round((float) $normalised, 4) < round($floor['unit'], 4)) {
			return $floor['message'];
		}

		return '';
	}

	/**
	 * The lowest price a sales partner may give its customer for a line, and what it is told below it.
	 * Martin: own prices below the list price are "allowed to approvers, but not sales partners" - so the
	 * floor is the LIST price, or the partner's buy price where the store's price is above the list price
	 * (below it the overage would turn negative).
	 *
	 * @param object $line     A cbx_quote_line row
	 * @param string $currency
	 * @return array unit (float), message (string)
	 */
	public static function getCustomerPriceFloor($line, $currency) {

		$buy = round(Commerce2QuoteService::effectiveUnitNet($line), 4);
		$list = round((float) $line->unit_price_net, 4);

		if ($list > $buy) {
			return array(
				'unit'    => $list,
				'message' => sprintf(
					KText::_('COMMERCE2_PARTNER_PRICE_BELOW_LIST', 'Your price to the customer cannot be below the list price (%s).'),
					ConfigboxCurrencyHelper::getFormattedIn($list, $currency)
				),
			);
		}

		return array(
			'unit'    => $buy,
			'message' => sprintf(
				KText::_('COMMERCE2_PARTNER_PRICE_BELOW', 'Your price to the customer cannot be below our price to you (%s).'),
				ConfigboxCurrencyHelper::getFormattedIn($buy, $currency)
			),
		);
	}

	/**
	 * What the partner earns on a document, for showing it to the partner or the store.
	 *
	 * @param string $type  quote | order
	 * @param int    $docId
	 * @return array|null null for a document no partner raised. Otherwise decimal strings:
	 *   commissionPercent (effective), commission, overage, total, customerTotalNet (null when the
	 *   partner set no price), currency, `deductions` (after refunds, of an order: DeductionList) and `lines`: line id => commissionPercent, commission,
	 *   overagePercent, overage, customerUnitPriceNet.
	 */
	public static function getEarnings($type, $docId) {

		$docTable = ($type === 'order') ? '#__cbx_order' : '#__cbx_quote';
		$lineTable = ($type === 'order') ? '#__cbx_order_line' : '#__cbx_quote_line';
		$fk = ($type === 'order') ? 'order_id' : 'quote_id';

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `".$docTable."` WHERE `id` = ".(int) $docId);
		$doc = $db->loadObject();

		if (!$doc || empty($doc->sales_partner_id)) {
			return null;
		}

		$db->setQuery("SELECT * FROM `".$lineTable."` WHERE `".$fk."` = ".(int) $docId." ORDER BY `ordering`, `id`");
		$lines = $db->loadObjectList();

		$out = array(
			'commission'        => Commerce2QuoteService::decimal($doc->commission_total),
			'overage'           => Commerce2QuoteService::decimal($doc->overage_total),
			'total'             => Commerce2QuoteService::decimal((float) $doc->commission_total + (float) $doc->overage_total),
			'customerTotalNet'  => ($doc->partner_total_net !== null) ? Commerce2QuoteService::decimal($doc->partner_total_net) : null,
			'currency'          => (string) $doc->currency,
			// What refunds of the order took back (Sales\Commission\RefundDeductions): total is what was earned, less them it
			// is what the partner keeps
			'deductions'        => ($type === 'order') ? \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Commission\DeductionList::class)->getOfOrder((int) $docId) : array(),
			'lines'             => array(),
		);

		foreach ($lines ? $lines : array() as $line) {
			$out['lines'][(int) $line->id] = array(
				'commissionPercent'    => Commerce2QuoteService::decimal($line->commission_pct),
				'commission'           => Commerce2QuoteService::decimal($line->commission_amount),
				'overagePercent'       => Commerce2QuoteService::decimal($line->overage_pct),
				'overage'              => Commerce2QuoteService::decimal($line->overage_amount),
				'customerUnitPriceNet' => ($line->partner_unit_price_net !== null) ? Commerce2QuoteService::decimal($line->partner_unit_price_net) : null,
			);
		}

		return $out;
	}

	/**
	 * What a partner has earned so far, for its overview - in the store's base currency, whatever currencies its orders are
	 * in. Cancelled orders count nothing.
	 *
	 * @param int $partnerId
	 * @param int $ownOfPartyId Only the orders this employee raised or bought (an employee who sees only
	 *                          their own documents, ConfigboxCommerce2PartnerTeam); 0 = the company's.
	 * @return array orders (count), orderNet, commission, overage, deducted (taken back after refunds,
	 *               Sales\Commission\RefundDeductions), total (commission and overage less that) - decimal strings;
	 *               open quotes are not earnings and are not in here.
	 */
	public static function getPartnerTotals($partnerId, $ownOfPartyId = 0) {

		$own = $ownOfPartyId ? ConfigboxCommerce2PartnerTeam::ownDocumentsCondition((int) $ownOfPartyId, '`o`.') : '';

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) AS `orders`, COALESCE(SUM(".ConfigboxDocumentCurrency::sqlToBase('`o`.`total_net`', '`o`.')."), 0) AS `net`,
				COALESCE(SUM(".ConfigboxDocumentCurrency::sqlToBase('`o`.`commission_total`', '`o`.')."), 0) AS `commission`,
				COALESCE(SUM(".ConfigboxDocumentCurrency::sqlToBase('`o`.`overage_total`', '`o`.')."), 0) AS `overage`
			FROM `#__cbx_order` AS `o` WHERE `o`.`sales_partner_id` = ".(int) $partnerId." AND `o`.`status` != 'cancelled' AND ".ConfigboxCommerce2Provisional::sqlVisible('`o`.').($own ? ' AND '.$own : ''));
		$row = $db->loadObject();

		$deducted = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Commission\DeductionList::class)->getTotalOfPartner((int) $partnerId, $own);

		return array(
			'orders'     => $row ? (int) $row->orders : 0,
			'orderNet'   => Commerce2QuoteService::decimal($row ? $row->net : 0),
			'commission' => Commerce2QuoteService::decimal($row ? $row->commission : 0),
			'overage'    => Commerce2QuoteService::decimal($row ? $row->overage : 0),
			'deducted'   => Commerce2QuoteService::decimal($deducted),
			'total'      => Commerce2QuoteService::decimal($row ? ((float) $row->commission + (float) $row->overage - $deducted) : 0),
		);
	}

	/**
	 * @param mixed $value
	 * @return float A percentage between 0 and 100.
	 */
	public static function percent($value) {
		return max(0.0, min(100.0, round((float) str_replace(',', '.', (string) $value), 2)));
	}

}

/**
 * A sales partner tried to change prices it may not change (ConfigboxLinePrices::partnerMayChangePrices) -
 * a 403 over the APIs, the refusal sentence on the page.
 */
class ConfigboxLinePricesDeniedException extends KenedoValidationException {
}
