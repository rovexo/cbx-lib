<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Where the classic checkout's and the catalog's events become webhook events. Every method is a
 * Kenedo event the component already fires; this observer only names the event and the resource and
 * hands them to ConfigboxWebhookEvents::emit(), which never throws - a webhook is never a reason for
 * a checkout or a save to fail. The Commerce events fire in the Commerce services themselves.
 *
 * @see ConfigboxWebhookEvents
 */
class ObserverWebhooks {

	/** @var int[] Per request: the last status dispatched per order, so a repeated set is one event */
	protected $lastStatus = array();

	/**
	 * A status change - at checkout (the first status an order gets) and on every change after.
	 * The Notifications observer applies the same "only once per status per request" rule.
	 *
	 * @param int $orderId
	 * @param int $status
	 * @return true Always: a false here would abort the status change
	 */
	function onConfigBoxSetStatus($orderId, $status) {

		$orderId = (int) $orderId;
		$status = (int) $status;

		if (!$orderId || (isset($this->lastStatus[$orderId]) && $this->lastStatus[$orderId] === $status)) {
			return true;
		}

		$this->lastStatus[$orderId] = $status;

		// Observers run in directory order, which is no fixed order: Orders.php may write the status
		// before or after this. The resource is given the new status either way - what its GET says
		// once the event has run - and the context names it (and its title) explicitly.
		ConfigboxWebhookEvents::emit(
			ConfigboxWebhookEvents::CHECKOUT_ORDER_STATUS_CHANGED,
			$orderId,
			array(),
			array('status' => $status, 'statusTitle' => self::statusTitle($status)),
			$status.':'.time(),
			null,
			array('status' => $status)
		);

		return true;

	}

	/**
	 * @param object $order The order record
	 * @param object $payment The settled payment
	 */
	function onCbxOrderPaid($order, $payment) {

		$orderId = (int) (is_object($order) ? $order->id : $order);

		ConfigboxWebhookEvents::emit(
			ConfigboxWebhookEvents::CHECKOUT_ORDER_PAID,
			$orderId,
			array(),
			array('payment' => ConfigboxWebhookEvents::checkoutPaymentData($payment)),
			(string) (int) $payment->id
		);

	}

	/**
	 * @param object $payment
	 * @param string $fromState
	 * @param string $toState
	 */
	function onCbxPaymentStateChanged($payment, $fromState, $toState) {

		ConfigboxWebhookEvents::emit(
			ConfigboxWebhookEvents::CHECKOUT_PAYMENT_STATE_CHANGED,
			(int) $payment->order_id,
			array(),
			array('payment' => ConfigboxWebhookEvents::checkoutPaymentData($payment), 'fromState' => (string) $fromState, 'toState' => (string) $toState),
			(int) $payment->id.':'.$toState.':'.time()
		);

	}

	/**
	 * @param object $customer
	 */
	function onCustomerRegistration($customer) {

		if (empty($customer->id)) {
			return;
		}

		ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::CHECKOUT_CUSTOMER_REGISTERED, (int) $customer->id, array(), array(), 'registered');

	}

	/**
	 * Every model store fires this. Products are an event; so is a company the back office adds or
	 * changes (its status has an event of its own, fired by ConfigboxCommerce2Partner::setStatus()).
	 *
	 * @param string $modelName
	 * @param object $data
	 */
	function onAfterStoreRecord($modelName, $data) {

		if ($modelName === 'products' && !empty($data->id)) {
			ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::PRODUCT_SAVED, (int) $data->id, array(), array(), (string) time());
		}

	}

	/**
	 * @param string $modelName
	 * @param int $id
	 */
	function onAfterDeleteRecord($modelName, $id) {

		if ($modelName === 'products') {
			ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::PRODUCT_DELETED, (int) $id, array(), array(), 'deleted', array('id' => (int) $id));
		}

	}

	/**
	 * @param int $status
	 * @return string
	 */
	protected static function statusTitle($status) {
		foreach (KenedoModel::getModel('ConfigboxModelOrderrecord')->getOrderStatuses() as $candidate) {
			if ((int) $candidate->id === (int) $status) {
				return (string) $candidate->title;
			}
		}
		return '';
	}

}
