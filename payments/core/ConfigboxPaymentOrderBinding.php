<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The ONLY class that knows the payments core is serving cbcheckout orders.
 *
 * Order side-effects of payment facts live here — the service stays order-system-agnostic, and a
 * future Commerce 2 (or other) binding would be a sibling class, not a rewrite.
 *
 * Status semantics (docs §4): placing an order sets 15 (Awaiting payment). Settlement sets
 * 3 (Paid) and fires onCbxOrderPaid — the tracking hook. 2 (Ordered) is NEVER written here:
 * it belongs to the shop's own acknowledgement step. Amount mismatch sets 9, the status the
 * vocabulary already had for exactly this.
 */
class ConfigboxPaymentOrderBinding {

	const STATUS_AWAITING_PAYMENT = 15;
	const STATUS_PAID = 3;
	const STATUS_INCORRECT_AMOUNT = 9;

	public static function onOrderPlaced($orderId) {
		$model = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$model->setStatus(self::STATUS_AWAITING_PAYMENT, $orderId);
	}

	public static function onSettled($payment) {

		$model = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$model->setStatus(self::STATUS_PAID, $payment->order_id);

		$order = $model->getOrderRecord($payment->order_id);
		KenedoObserver::triggerEvent('onCbxOrderPaid', array($order, $payment));

	}

	public static function onAmountMismatch($payment) {
		$model = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$model->setStatus(self::STATUS_INCORRECT_AMOUNT, $payment->order_id);
	}

	/**
	 * The fire-once purchase blob for ecommerce tracking (docs §6). Returns the array to emit, or
	 * NULL when it must not be emitted (not settled, or already fired). Emitting stamps the order —
	 * the UPDATE's WHERE makes the once-ness atomic, a refresh cannot double-fire.
	 */
	public static function claimPurchaseTrackingData($orderId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery(
			"UPDATE `#__cbx_classic_order_records` SET `tracking_fired_at` = :now
			 WHERE `id` = :id AND `tracking_fired_at` IS NULL AND `status` = :paid",
			array('now' => KenedoTimeHelper::nowUtc(), 'id' => (int) $orderId, 'paid' => self::STATUS_PAID));
		$db->query();

		if ($db->getAffectedRows() != 1) {
			return null;
		}

		$model = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$order = $model->getOrderRecord($orderId);

		$items = array();
		foreach ((array) $order->positions as $position) {
			$items[] = array(
				'item_id'   => (string) $position->prod_id,
				'item_name' => (string) $position->title,
				'quantity'  => (int) $position->quantity,
				'price'     => (float) $position->priceNet,
			);
		}

		// Journey metadata for behaviour tracking (docs §15) — PII-free, GTM maps them as custom
		// parameters next to the GA4-shaped money fields.
		$db->setPreparedQuery(
			"SELECT `provider`, `flow`, (SELECT COUNT(*) FROM `#__cbx_classic_payments` WHERE `order_id` = :id2) AS attempts
			 FROM `#__cbx_classic_payments` WHERE `order_id` = :id ORDER BY `id` DESC LIMIT 1",
			array('id' => (int) $orderId, 'id2' => (int) $orderId));
		$paymentMeta = $db->loadObject();

		return array(
			// The id doubles as the order number in the classic schema (see ConfigboxPaymentContext).
			'transaction_id' => (string) $order->id,
			'order_id'       => (int) $orderId,
			'value'          => (float) $order->payableAmount,
			'tax'            => (float) ($order->totalGross - $order->totalNet),
			'currency'       => strtoupper((string) $order->currency->code),
			'items'          => $items,
			'payment_provider' => $paymentMeta ? (string) $paymentMeta->provider : '',
			'payment_flow'     => $paymentMeta ? (string) $paymentMeta->flow : '',
			'payment_attempts' => $paymentMeta ? (int) $paymentMeta->attempts : 0,
		);

	}

}
