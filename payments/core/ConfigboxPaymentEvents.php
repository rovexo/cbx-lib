<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The append-only event log — the payments subsystem's memory, and its logging story.
 *
 * Everything lands here: state changes, provider API calls, webhooks (verified AND refused),
 * admin actions. The admin timeline renders these rows; the `payments` KLog channel additionally
 * mirrors errors to disk. Payloads pass redact() so a timeline can be exported to a PSP dispute
 * without leaking credentials.
 */
class ConfigboxPaymentEvents {

	public static function append($paymentId, $orderId, $actor, $type, $oldState = '', $newState = '', $message = '', $payload = array()) {
		return self::write($paymentId, $orderId, $actor, $type, $oldState, $newState, $message, $payload, null) !== false;
	}

	/**
	 * Append with a UNIQUE dedup key. FALSE means: seen before — the caller must treat the delivery
	 * as a replay. The INSERT itself is the mutex; two workers racing the same webhook cannot both
	 * win the unique index.
	 */
	public static function appendDeduped($paymentId, $orderId, $actor, $type, $message, $payload, $dedupKey) {
		return self::write($paymentId, $orderId, $actor, $type, '', '', $message, $payload, $dedupKey);
	}

	protected static function write($paymentId, $orderId, $actor, $type, $oldState, $newState, $message, $payload, $dedupKey) {

		$db = KenedoPlatform::getDb();

		$row = new stdClass();
		$row->payment_id = $paymentId ? (int) $paymentId : null;
		$row->order_id = $orderId ? (int) $orderId : null;
		// DATETIME(3): millisecond ordering matters when a return and a webhook race.
		$row->occurred = KenedoTimeHelper::nowUtc().substr(sprintf('%.3F', fmod(microtime(true), 1)), 1);
		$row->actor = $actor;
		$row->type = $type;
		$row->old_state = (string) $oldState;
		$row->new_state = (string) $newState;
		$row->message = mb_substr((string) $message, 0, 500);
		$row->payload = empty($payload) ? null : json_encode(self::redact($payload));
		$row->dedup_key = ($dedupKey === null || $dedupKey === '') ? null : mb_substr($dedupKey, 0, 191);

		try {
			$db->insertObject('#__cbx_classic_payment_events', $row, 'id');
		}
		catch (Exception $e) {
			// A duplicate on uq_dedup is the DESIGNED signal, not an error.
			if (stripos($e->getMessage(), 'Duplicate') !== false && $row->dedup_key !== null) {
				return false;
			}
			// Anything else: the event log must never take the payment down with it.
			KLog::log('Payments: could not append event ('.$e->getMessage().')', 'error', '', 'payments');
			return false;
		}

		if ($type === 'error') {
			KLog::log('Payments: '.$message.' (payment '.$paymentId.', order '.$orderId.')', 'error', '', 'payments');
		}

		return true;

	}

	/**
	 * Strip credentials out of a payload before it is stored. Case-insensitive on key NAMES,
	 * recursive, and deliberately over-broad: losing a header from a stored log is annoying,
	 * storing a secret key forever is not recoverable.
	 */
	public static function redact($payload) {

		$needles = array('authorization', 'secret', '_key', 'password', 'client_secret', 'signature_input', 'card_number', 'pan', 'cvc', 'cvv');

		if (is_object($payload)) {
			$payload = (array) $payload;
		}
		if (!is_array($payload)) {
			return $payload;
		}

		$clean = array();
		foreach ($payload as $key => $value) {
			$lower = strtolower((string) $key);
			$hit = false;
			foreach ($needles as $needle) {
				if (strpos($lower, $needle) !== false) {
					$hit = true;
					break;
				}
			}
			// 'publishable_key' and friends are public by definition — keep them readable.
			if ($hit && strpos($lower, 'publishable') === false && strpos($lower, 'public') === false) {
				$clean[$key] = '«redacted»';
			}
			else {
				$clean[$key] = (is_array($value) || is_object($value)) ? self::redact($value) : $value;
			}
		}
		return $clean;

	}

	/** The timeline for one payment, oldest first. */
	public static function getTimeline($paymentId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery(
			"SELECT * FROM `#__cbx_classic_payment_events` WHERE `payment_id` = :id ORDER BY `occurred` ASC, `id` ASC",
			array('id' => (int) $paymentId));
		return $db->loadObjectList();
	}

}
