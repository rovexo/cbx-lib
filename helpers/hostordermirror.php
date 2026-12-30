<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Where the host shop runs checkout (Magento), a cbx_order is the mirror of a host order (`host_order_ref`).
 * Status, payment and shipment happen at the host; follow() brings them over, so order lists, webhooks and
 * the documents a purchasing system waits for (ConfigboxPunchoutDocuments) see them like any order's.
 *
 * The platform's module calls it whenever a host order changed (Magento: Rovexo\Cbx\Observer\
 * HostOrderChanged). It is idempotent and takes the state as it is, not what happened.
 */
class ConfigboxHostOrderMirror {

	/** How far an order is. A mirror only moves forward; cancelled is reached from pending and confirmed. */
	const RANKS = array('pending' => 0, 'confirmed' => 1, 'partly_shipped' => 2, 'shipped' => 3, 'completed' => 4);

	/**
	 * @param string $hostOrderRef
	 * @param array  $state status (cbx_order.status), paid (bool), carrier, trackingNumber, shippedAt (UTC datetime or null)
	 * @return bool Whether something changed
	 */
	public static function follow($hostOrderRef, array $state) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order` WHERE `host_order_ref` = ?", array((string) $hostOrderRef));
		$order = $db->loadObject();

		if (!$order) {
			return false;
		}

		$id = (int) $order->id;
		$changed = false;

		// What the ship notice carries has to be there before the status that sends it.
		$update = new stdClass();
		foreach (array('carrier' => 'carrier', 'tracking_number' => 'trackingNumber', 'shipped_at' => 'shippedAt') as $column => $key) {
			if (!empty($state[$key]) && property_exists($order, $column) && (string) $order->$column !== (string) $state[$key]) {
				$update->$column = (string) $state[$key];
			}
		}

		if (get_object_vars($update)) {
			$update->id = $id;
			$db->updateObject('#__cbx_order', $update, 'id');
			ConfigboxCommerceTouch::order($id);
			$changed = true;
		}

		foreach (self::getSteps((string) $order->status, (string) $state['status']) as $status) {
			ConfigboxPunchoutOrderHelper::setStatus($id, $status);
			$changed = true;
		}

		if (!empty($state['paid']) && (string) $order->paid !== '1') {

			// Conditional, so two saves of one host order announce the payment once.
			$db->setPreparedQuery("UPDATE `#__cbx_order` SET `paid` = '1', `paid_on` = ? WHERE `id` = ? AND `paid` <> '1'", array(KenedoTimeHelper::getFormattedOnly('now', 'datetime'), $id));
			$db->query();

			if ((int) $db->getAffectedRows() > 0) {
				ConfigboxCommerceTouch::order($id);
				ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::ORDER_PAID, $id, array('paid' => array(false, true)), array(), 'paid');
				$db->setQuery("SELECT `status` FROM `#__cbx_order` WHERE `id` = ".$id);
				$status = (string) $db->loadResult();
				ConfigboxPunchoutDocuments::onOrderChanged($id, $status, $status, false, true);
				$changed = true;
			}
		}

		return $changed;
	}

	/**
	 * The statuses to go through: an order shipped without a word before is confirmed first, so a purchasing
	 * system gets the confirmation it expects before the ship notice.
	 *
	 * @param string $from
	 * @param string $to
	 * @return string[]
	 */
	protected static function getSteps($from, $to) {

		if ($from === $to || !isset(self::RANKS[$from])) {
			return array();
		}

		if ($to === 'cancelled') {
			return (self::RANKS[$from] < self::RANKS['shipped']) ? array('cancelled') : array();
		}

		if (!isset(self::RANKS[$to]) || self::RANKS[$to] < self::RANKS[$from]) {
			return array();
		}

		return ($from === 'pending' && $to !== 'confirmed') ? array('confirmed', $to) : array($to);
	}

}

/**
 * The host shop could not place an order right now - another request is placing it, or the shop failed -
 * and nothing about the order itself is wrong: asking again later may work.
 */
class ConfigboxHostOrderUnavailable extends KenedoValidationException {

}
