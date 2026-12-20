<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxOrderTaxRounding - how the tax of a classic order's positions is rounded.
 *
 * THE RULE: the tax is calculated on a position's whole quantity and rounded once, as the cart and the
 * Commerce documents do (ConfigboxDiscountSplit::lineTax()). 10 x 49.90 at 19 % is 94.81, not ten times 9.48.
 *
 * A classic order stores net prices only; its tax is worked out each time it is loaded
 * (ConfigboxModelOrderrecord::getOrderRecord()). Orders made before 3.8.358 rounded the tax of one piece - of
 * each selection of it - and multiplied. They must keep the amounts they were placed and paid with, so each
 * order says which rule it follows (#__cbcheckout_order_records.tax_rounding):
 *
 *   'line'   the rule above. Every order record made from 3.8.358 on.
 *   NULL     made before 3.8.358: the old rule. Nothing changes such a record, except that a checkout still open
 *            at the update takes the new rule as the customer goes on (adoptForOpenCheckout()).
 *   'piece'  the checkout of a quotation sent before 3.8.358: the old rule, so the customer pays what the
 *            quotation says.
 */
class ConfigboxOrderTaxRounding {

	const PER_LINE = 'line';
	const PER_PIECE = 'piece';

	/** Session: the carts whose sent quotation keeps the old rule, cart id => signature of its positions */
	const SESSION_KEY = 'order_tax_rounding_quotations';

	/**
	 * @param object $record an order record row (tax_rounding; missing while the migration has not run)
	 * @return bool
	 */
	public static function isPerLine($record) {
		return (isset($record->tax_rounding) && $record->tax_rounding === self::PER_LINE);
	}

	/**
	 * The rule for an order record about to be made from a cart: the new one - unless the cart's classic quotation
	 * was sent under the old rule and the cart still holds what was quoted. Opening the checkout replaces the
	 * quotation's record by the checkout's, so the session remembers it for a second try.
	 *
	 * @param ConfigboxCartData|object $cartDetails
	 * @param int $status the status the record is made with
	 * @return string one of the constants
	 */
	public static function forNewRecord($cartDetails, $status) {

		$checkedOutStatus = KenedoObserver::triggerEvent('onConfigBoxGetStatusCodeForType', array('checked out'), true);

		// A saved cart or a quotation asked for anew is made today
		if ($checkedOutStatus === null || (int) $status !== (int) $checkedOutStatus) {
			return self::PER_LINE;
		}

		$cartId = (int) $cartDetails->id;
		$signature = self::getCartSignature($cartDetails);
		$remembered = (array) KSession::get(self::SESSION_KEY, array());

		if (isset($remembered[$cartId]) && $remembered[$cartId] === $signature) {
			return self::PER_PIECE;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT o.`id` FROM `#__cbcheckout_order_records` AS o
			INNER JOIN `#__cbcheckout_order_quotations` AS q ON q.`order_id` = o.`id`
			WHERE o.`cart_id` = :cartId AND (o.`tax_rounding` IS NULL OR o.`tax_rounding` = :piece) AND o.`status` != :checkedOut
			ORDER BY o.`id` DESC LIMIT 1", array('cartId' => $cartId, 'piece' => self::PER_PIECE, 'checkedOut' => (int) $checkedOutStatus));
		$quotationOrderId = (int) $db->loadResult();

		if (!$quotationOrderId || self::getOrderSignature($quotationOrderId) !== $signature) {
			return self::PER_LINE;
		}

		$remembered[$cartId] = $signature;
		KSession::set(self::SESSION_KEY, $remembered);

		return self::PER_PIECE;
	}

	/**
	 * A checkout that was open when the store was updated: its record takes the new rule when the customer goes on
	 * (opens it again, stores the address, delivery or payment) - before the amounts are shown again. Only a record
	 * in checkout; one that is ordered, saved or quoted keeps its rule.
	 *
	 * @param int $orderId
	 * @return void
	 */
	public static function adoptForOpenCheckout($orderId) {

		$checkedOutStatus = KenedoObserver::triggerEvent('onConfigBoxGetStatusCodeForType', array('checked out'), true);

		if (!$orderId || $checkedOutStatus === null || !ConfigboxUpdateHelper::tableFieldExists('#__cbcheckout_order_records', 'tax_rounding')) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbcheckout_order_records` SET `tax_rounding` = :line WHERE `id` = :id AND `status` = :status AND `tax_rounding` IS NULL",
			array('line' => self::PER_LINE, 'id' => (int) $orderId, 'status' => (int) $checkedOutStatus));
		$db->query();

		KenedoModel::getModel('ConfigboxModelOrderrecord')->unsetOrderRecord($orderId);
	}

	/**
	 * @param ConfigboxCartData|object $cartDetails
	 * @return string what the cart's positions are: product, quantity and net of each
	 */
	protected static function getCartSignature($cartDetails) {
		$parts = array();
		foreach ($cartDetails->positions as $position) {
			$parts[] = self::signaturePart($position->productData->id, $position->quantity, $position->baseTotalUnreducedNet, $position->baseTotalUnreducedRecurringNet);
		}
		sort($parts);
		return implode('|', $parts);
	}

	/**
	 * @param int $orderId
	 * @return string the same for an order record's positions
	 */
	protected static function getOrderSignature($orderId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `product_id`, `quantity`, `price_net`, `price_recurring_net` FROM `#__cbcheckout_order_positions` WHERE `order_id` = :id", array('id' => (int) $orderId));
		$parts = array();
		foreach ((array) $db->loadObjectList() as $position) {
			$parts[] = self::signaturePart($position->product_id, $position->quantity, $position->price_net, $position->price_recurring_net);
		}
		sort($parts);
		return implode('|', $parts);
	}

	protected static function signaturePart($productId, $quantity, $net, $recurringNet) {
		return (int) $productId.':'.(int) $quantity.':'.number_format((float) $net, 4, '.', '').':'.number_format((float) $recurringNet, 4, '.', '');
	}

}
