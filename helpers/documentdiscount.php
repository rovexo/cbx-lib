<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxDocumentDiscount — a discount on a whole Commerce 2 quote or order.
 *
 * WHERE IT COMES FROM. A Commerce 2 document is frozen from a cart; the cart's customer-group
 * discount (ConfigboxModelCart::applyDiscountToPositions) becomes the document's discount. Lines stay
 * at their regular price: the discount is on the document, not on a line.
 *
 * HOW IT IS STORED, so every reader adds up the same way:
 *   - cbx_{quote,order}.total_discount  the discount, a positive amount
 *   - cbx_{quote,order}.total_net       the lines' net MINUS the discount (what tax is charged on)
 *   - cbx_{quote,order}.total_tax       the tax after the discount
 *   - one row per tax rate in cbx_{quote,order}_tax_rate with line_id NULL: taxable_amount = −the
 *     rate's share of the discount, tax_amount = what that share takes off the rate's tax. Everything
 *     that sums the tax rows per rate (Commerce2QuoteService::getTaxesByRate(), the PDFs, the API, the
 *     quote-to-order conversion, which copies the rows) therefore shows the tax after the discount
 *     without knowing about it.
 *   - tax_breakdown JSON likewise (Commerce2FreezeService::buildTaxBreakdown() adds those rows).
 *
 * WHAT IT IS MADE OF (3.8.205): the cart's customer-group discount, frozen as a fixed amount
 * (cart_discount), plus the document's own percentage (discount_pct - a quote's discount set by staff,
 * copied onto its order) of the lines' net. reapply() works it out again whenever the lines change, so a
 * percentage follows new prices. Starting with the cart, discounts apply everywhere; the configurator
 * shows none yet.
 *
 * The split over the rates is ConfigboxDiscountSplit's: by net share, the remainder on the largest
 * share; tax per rate = (net − share) × rate. A document without a discount is never touched.
 */
class ConfigboxDocumentDiscount {

	/**
	 * Sets a document's discount and brings its totals, tax rows and tax breakdown in line with it.
	 * Works from the lines every time, so calling it again (after lines were added or repriced) is safe.
	 *
	 * @param string $docType  quote | order
	 * @param int    $docId
	 * @param float  $discount positive amount; more than the lines are worth is capped at their worth
	 * @return void
	 */
	public static function apply($docType, $docId, $discount) {

		$t = self::tables($docType);
		$docId = (int) $docId;

		$db = KenedoPlatform::getDb();

		// Every column: the kind of a line is one (line_kind, since 3.8.810 - an update script before it may call this)
		$db->setPreparedQuery("SELECT * FROM `".$t['line']."` WHERE `".$t['fk']."` = :docId", array('docId' => $docId));
		$lines = $db->loadObjectList();

		$netByRate = array();
		$taxByRate = array();
		$sumNet = 0.0;
		$sumTax = 0.0;

		foreach ((array) $lines as $line) {
			$sumNet += (float) $line->line_total_net;
			$sumTax += (float) $line->tax_amount;
			// A discount is on the goods: the delivery (Rovexo\CbxCore\Sales\Delivery) is in the totals, not in the shares
			if (self::isDeliveryLine($line)) {
				continue;
			}
			$key = ConfigboxDiscountSplit::rateKey(((float) $line->tax_amount != 0.0) ? $line->tax_rate : 0);
			$netByRate[$key] = (isset($netByRate[$key]) ? $netByRate[$key] : 0.0) + (float) $line->line_total_net;
			$taxByRate[$key] = (isset($taxByRate[$key]) ? $taxByRate[$key] : 0.0) + (float) $line->tax_amount;
		}

		$shares = self::shares($discount, $netByRate, $taxByRate);
		$discount = $shares->discount;
		$discountTax = $shares->discountTax;

		// The rows of an earlier discount go - the new ones are worked out from the lines again.
		$db->setPreparedQuery("DELETE FROM `".$t['tax']."` WHERE `".$t['fk']."` = :docId AND `line_id` IS NULL", array('docId' => $docId));
		$db->query();

		if ($shares->rows) {

			$db->setPreparedQuery("SELECT `jurisdiction` FROM `".$t['tax']."` WHERE `".$t['fk']."` = :docId ORDER BY `id` LIMIT 1", array('docId' => $docId));
			$jurisdiction = (string) $db->loadResult();

			foreach ($shares->rows as $share) {
				$row = new stdClass();
				$row->id = null;
				$row->{$t['fk']} = $docId;
				$row->line_id = null;
				$row->jurisdiction = $jurisdiction;
				$row->tax_name = KText::_('COMMERCE2_TAXNAME_DEFAULT');
				$row->rate = $share['rate'];
				$row->taxable_amount = -$share['discount'];
				$row->tax_amount = $share['taxOff'];
				$db->insertObject($t['tax'], $row, 'id');
			}
		}

		$update = new stdClass();
		$update->id = $docId;
		$update->total_discount = $discount;
		$update->total_net = round($sumNet - $discount, 4);
		$update->total_tax = round($sumTax + $discountTax, 4);
		$update->total_gross = round($sumNet - $discount + $sumTax + $discountTax, 4);
		$update->tax_breakdown = Commerce2FreezeService::buildTaxBreakdown($docType, $docId, self::jurisdictionOf($docType, $docId));
		$db->updateObject($t['doc'], $update, 'id');
	}

	/**
	 * THE arithmetic of a document discount, without a document: how much of it each tax rate takes and
	 * what that takes off the rate's tax. apply() writes these rows; Commerce2FreezeService's figures (the
	 * checkout summary, the cart, the agent checkout - everything that shows what an order WILL charge)
	 * show them, so the preview and the frozen document add up the same way.
	 *
	 * @param float   $discount  positive amount; more than the lines are worth is capped at their worth
	 * @param float[] $netByRate rate key => net of the lines; key ConfigboxDiscountSplit::rateKey() of the
	 *                           line's rate where the line carries tax, of 0 where it carries none
	 * @param float[] $taxByRate rate key => tax of those lines
	 * @return object {discount: the capped amount, discountTax: what it takes off the tax (0 or negative),
	 *                rows: rate key => {rate, discount (the share), taxOff (0 or negative)}}
	 */
	public static function shares($discount, array $netByRate, array $taxByRate) {

		$sumNet = 0.0;
		foreach ($netByRate as $net) {
			$sumNet += (float) $net;
		}

		$out = new stdClass();
		$out->discount = round(max(0.0, min((float) $discount, $sumNet)), ConfigboxDiscountSplit::MINOR_UNIT_DECIMALS);
		$out->discountTax = 0.0;
		$out->rows = array();

		if ($out->discount == 0.0 || !$netByRate) {
			return $out;
		}

		foreach (ConfigboxDiscountSplit::byRate($out->discount, $netByRate) as $key => $split) {
			// What the share takes off the rate's tax: the tax at the reduced net, less what the lines say.
			$taxOff = ($split['rate'] != 0.0) ? round($split['tax'] - (isset($taxByRate[$key]) ? (float) $taxByRate[$key] : 0.0), 4) : 0.0;
			$out->discountTax += $taxOff;
			$out->rows[$key] = array('rate' => $split['rate'], 'discount' => $split['discount'], 'taxOff' => $taxOff);
		}

		return $out;
	}

	/**
	 * After a document's lines changed (added, repriced): its discount, split over the lines as they
	 * are now. Does nothing for a document without a discount.
	 *
	 * @param string $docType quote | order
	 * @param int    $docId
	 * @return void
	 */
	public static function reapply($docType, $docId) {

		$t = self::tables($docType);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `".$t['doc']."` WHERE `id` = :id", array('id' => (int) $docId));
		$doc = $db->loadObject();

		if (!$doc) {
			return;
		}

		$discount = self::amountFor($docType, $doc);

		// A document that had a discount and has none now still needs its discount rows taken away.
		if ($discount != 0.0 || (float) $doc->total_discount != 0.0) {
			self::apply($docType, $docId, $discount);
		}
	}

	/**
	 * What a document's discount amounts to with its lines as they are: the customer-group discount the
	 * cart carried (cart_discount, a fixed amount), plus the document's own percentage (discount_pct) of
	 * the lines' net. Documents from before 3.8.205 without a cart_discount count their total_discount.
	 *
	 * @param string $docType quote | order
	 * @param object $doc     The document row
	 * @return float positive amount, rounded to the cent
	 */
	public static function amountFor($docType, $doc) {

		$cart = (isset($doc->cart_discount) && $doc->cart_discount !== null) ? (float) $doc->cart_discount : (float) $doc->total_discount;
		$pct = (isset($doc->discount_pct) && $doc->discount_pct !== null) ? (float) $doc->discount_pct : 0.0;

		$own = 0.0;

		if ($pct != 0.0) {
			$t = self::tables($docType);
			$db = KenedoPlatform::getDb();
			// Of the goods: a document's delivery line is not discounted
			$db->setPreparedQuery("SELECT * FROM `".$t['line']."` WHERE `".$t['fk']."` = :id", array('id' => (int) $doc->id));
			$goods = 0.0;
			foreach ((array) $db->loadObjectList() as $line) {
				$goods += self::isDeliveryLine($line) ? 0.0 : (float) $line->line_total_net;
			}
			$own = round($goods * $pct / 100, ConfigboxDiscountSplit::MINOR_UNIT_DECIMALS);
		}

		return round($cart + $own, ConfigboxDiscountSplit::MINOR_UNIT_DECIMALS);
	}

	/**
	 * @param object $line A row of #__cbx_quote_line or #__cbx_order_line
	 * @return bool Whether it is the document's delivery (line_kind 'delivery'), which no discount applies to
	 */
	protected static function isDeliveryLine($line) {
		return isset($line->line_kind) && $line->line_kind === 'delivery';
	}

	/**
	 * Records the customer-group discount a document got from its cart - the fixed part reapply() starts from.
	 *
	 * @param string $docType quote | order
	 * @param int    $docId
	 * @param float  $amount positive
	 */
	public static function setCartDiscount($docType, $docId, $amount) {
		$t = self::tables($docType);
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `".$t['doc']."` SET `cart_discount` = :amount WHERE `id` = :id", array('amount' => round((float) $amount, 4), 'id' => (int) $docId));
		$db->query();
	}

	/**
	 * The discount of a document per tax rate, from its rows - for documents that print a discount line
	 * per rate (the invoice).
	 *
	 * @param string $docType quote | order
	 * @param int    $docId
	 * @return array[] rate (percent), net (the share, positive), tax (what it takes off the tax, positive) - by rate ascending
	 */
	public static function getByRate($docType, $docId) {

		$t = self::tables($docType);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `rate`, `taxable_amount`, `tax_amount` FROM `".$t['tax']."` WHERE `".$t['fk']."` = :docId AND `line_id` IS NULL ORDER BY `rate`", array('docId' => (int) $docId));

		$out = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$out[] = array(
				'rate' => round((float) $row->rate, 2),
				'net'  => round(-(float) $row->taxable_amount, 2),
				'tax'  => round(-(float) $row->tax_amount, 2),
			);
		}

		return $out;
	}

	/**
	 * The discount of a document per line, for a partner that knows prices per line only (a purchasing
	 * system). Split like the cart does it: the rates' shares as stored, each over its lines by their net.
	 *
	 * @param string $docType quote | order
	 * @param int    $docId
	 * @return float[] line id => the line's share, net, positive. Lines without one are not in it.
	 */
	public static function getByLine($docType, $docId) {

		$t = self::tables($docType);
		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("SELECT `rate`, `taxable_amount` FROM `".$t['tax']."` WHERE `".$t['fk']."` = :docId AND `line_id` IS NULL", array('docId' => (int) $docId));
		$shareByRate = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$shareByRate[ConfigboxDiscountSplit::rateKey($row->rate)] = -(float) $row->taxable_amount;
		}

		if (!$shareByRate) {
			return array();
		}

		$db->setPreparedQuery("SELECT `id`, `tax_rate`, `line_total_net`, `tax_amount` FROM `".$t['line']."` WHERE `".$t['fk']."` = :docId ORDER BY `id`", array('docId' => (int) $docId));
		$netByRate = array();
		foreach ((array) $db->loadObjectList() as $line) {
			$key = ConfigboxDiscountSplit::rateKey(((float) $line->tax_amount != 0.0) ? $line->tax_rate : 0);
			$netByRate[$key][(int) $line->id] = (float) $line->line_total_net;
		}

		$out = array();
		foreach ($shareByRate as $key => $share) {
			if (isset($netByRate[$key])) {
				$out += ConfigboxDiscountSplit::allocate($share, $netByRate[$key]);
			}
		}

		return $out;
	}

	/**
	 * A cart's discount on the positions a document is made of, as a positive amount (the cart keeps it
	 * negative, per position). The cart works it out on its own prices; for a position whose frozen net is
	 * another (Commerce2FreezeService::positionNet(), a host-priced product), a percentage discount is that
	 * share of the frozen net instead, so the discount and the lines it is split over agree.
	 *
	 * @param object[] $positions ConfigboxModelCart::getCartDetails() positions
	 * @return float
	 */
	public static function ofCartPositions(array $positions) {

		$sum = 0.0;
		foreach ($positions as $position) {
			$discount = isset($position->baseTotalDiscountNet) ? (float) $position->baseTotalDiscountNet : 0.0;
			$cartNet = round((float) $position->baseTotalUnreducedNet, 4);
			$frozenNet = Commerce2FreezeService::positionNet($position);
			if ($discount != 0.0 && $cartNet != 0.0 && abs($frozenNet - $cartNet) > 0.00005) {
				$discount = $discount * $frozenNet / $cartNet;
			}
			$sum += $discount;
		}

		return round(-$sum, ConfigboxDiscountSplit::MINOR_UNIT_DECIMALS);
	}

	/**
	 * @param string $docType
	 * @param int    $docId
	 * @return string What the document's tax rows say about where it is taxed
	 */
	protected static function jurisdictionOf($docType, $docId) {
		$t = self::tables($docType);
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `jurisdiction` FROM `".$t['tax']."` WHERE `".$t['fk']."` = :docId ORDER BY `id` LIMIT 1", array('docId' => (int) $docId));
		return (string) $db->loadResult();
	}

	/**
	 * @param string $docType
	 * @return string[] doc, line, tax, fk
	 */
	protected static function tables($docType) {
		$isQuote = ($docType === 'quote');
		return array(
			'doc'  => $isQuote ? '#__cbx_quote' : '#__cbx_order',
			'line' => $isQuote ? '#__cbx_quote_line' : '#__cbx_order_line',
			'tax'  => $isQuote ? '#__cbx_quote_tax_rate' : '#__cbx_order_tax_rate',
			'fk'   => $isQuote ? 'quote_id' : 'order_id',
		);
	}

}
