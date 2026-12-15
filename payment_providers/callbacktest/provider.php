<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderCallbacktest — a PSP that pays by CALLBACK, with no PSP.
 *
 * WHY THIS EXISTS. The asynchronous webhook is the hardest payment path to get right and the only one
 * with no coverage: `simulatePaymentWebhook` (the test-automation task the Commerce 2 specs use) calls
 * Commerce2PaymentService::applyOutcome directly, so it never touches
 * `controller=commerce2payment&task=webhook`, never runs a provider's handleCallback(), and never
 * proves that a provider can authenticate a payload, resolve which order it is for, or return the ack
 * body that stops a real PSP retrying. Everything with a real webhook (Stripe) needs external keys and
 * a signed payload, so it cannot run on a dev site. This provider closes that gap: the whole flow is
 * real except the counterparty.
 *
 * THE FLOW. Placing the order settles nothing — startPayment() returns pending, exactly as an offline
 * provider does, so the buyer lands on the order confirmation with an unpaid order. Payment arrives
 * later as a server-to-server POST to the webhook endpoint, which is what a real callback PSP
 * (Mollie, MultiSafepay, PayPal IPN, …) does. That request is authenticated by a shared secret.
 *
 * NOT FOR PRODUCTION, and it refuses to pretend otherwise: with no `shared_secret` configured it
 * reports itself unconfigured, so the checkout will not offer it, and any callback is rejected. The
 * secret is the ONLY thing standing between this provider and "anyone who can reach the site can mark
 * any order paid", so it is checked first, with hash_equals, before the payload is even parsed.
 *
 * @see ConfigboxControllerCommerce2Payment::webhook()
 * @see Commerce2PaymentService::applyOutcome()  — which still re-checks amount + currency against the
 *      frozen order, so a lying callback cannot overpay or underpay an order into `paid`.
 */
class Commerce2ProviderCallbacktest extends Commerce2PaymentProviderBase {

	public function getKey() {
		return 'callbacktest';
	}

	public function getTitle() {
		return KText::_('COMMERCE2_PAYMENT_CALLBACKTEST_TITLE');
	}

	public function getSettingKeys() {
		return array('shared_secret');
	}

	public function getSecretSettingKeys() {
		return array('shared_secret');
	}

	/**
	 * No secret, no provider. Returning false here keeps it out of the buyer's payment options, which is
	 * what stops a fresh install from shipping an "anyone can mark this paid" endpoint.
	 */
	public function isConfigured($settings) {
		return (trim((string) $settings->get('shared_secret', '')) !== '');
	}

	/** It settles out of band, so it is not "offline" in the pay-later sense — the callback is the payment. */
	public function isOffline() {
		return false;
	}

	public function getInputMode() {
		return 'none';
	}

	public function supportsWebhook() {
		return true;
	}

	/**
	 * Place the order and wait. The buyer goes straight to the confirmation page with an unpaid, pending
	 * order; the callback is what flips it to paid.
	 */
	public function startPayment(Commerce2PaymentContext $ctx) {
		return Commerce2PaymentResult::complete('pending', KText::_('COMMERCE2_PAYMENT_CALLBACKTEST_PLACED'));
	}

	/**
	 * The callback. Accepts either a JSON body or plain form/query fields, because both shapes are common
	 * among real callback PSPs and a test provider that only understood one would exercise only half of
	 * buildCallback().
	 *
	 * Recognised fields: `secret`, `order_id`, `status` (paid|pending|failed|cancelled), `amount`,
	 * `currency`, `transaction_id`.
	 */
	public function handleCallback(Commerce2PaymentCallback $req) {

		$secret = trim((string) $req->settings->get('shared_secret', ''));

		$payload = self::readPayload($req);

		$presented = isset($payload['secret']) ? (string) $payload['secret'] : '';

		// Authenticity FIRST, and fail closed on an unconfigured secret — an empty stored secret must
		// never be satisfiable by an empty presented one. hash_equals so a wrong guess costs the same
		// time as a right one.
		if ($secret === '' || hash_equals($secret, $presented) == false) {
			KLog::log('Callback-test webhook rejected: shared secret missing or mismatched.', 'payment');
			return Commerce2PaymentOutcome::failed('shared secret mismatch');
		}

		$orderId = isset($payload['order_id']) ? (int) $payload['order_id'] : 0;

		if (!$orderId) {
			return Commerce2PaymentOutcome::failed('no order id in callback');
		}

		// Hand the resolved order back to the controller — for a webhook there is no order id in the URL,
		// so this assignment is what tells applyOutcome which order was paid.
		$req->orderId = $orderId;

		$status = isset($payload['status']) ? strtolower(trim((string) $payload['status'])) : 'paid';
		$transactionId = isset($payload['transaction_id']) ? (string) $payload['transaction_id'] : 'CBTEST-'.$orderId;
		$currency = isset($payload['currency']) ? strtoupper((string) $payload['currency']) : '';
		$amount = isset($payload['amount']) ? (float) $payload['amount'] : null;

		KLog::log('Callback-test webhook accepted for order "'.$orderId.'" with status "'.$status.'".', 'payment');

		switch ($status) {

			case 'paid':
				$outcome = Commerce2PaymentOutcome::paid($transactionId, $amount, $currency, $payload);
				break;

			case 'failed':
				$outcome = Commerce2PaymentOutcome::failed('callback reported failure', $payload);
				break;

			case 'cancelled':
				$outcome = Commerce2PaymentOutcome::cancelled('callback reported cancellation');
				break;

			default:
				$outcome = Commerce2PaymentOutcome::pending($transactionId, 'callback reported pending', $payload);
				break;

		}

		// What a real PSP looks for to stop retrying. Echoed verbatim by the controller.
		$outcome->ackBody = 'OK';

		return $outcome;

	}

	/**
	 * JSON body when there is one, otherwise the request params. Never a mixture: a payload that claims to
	 * be JSON but does not parse is an error, not an invitation to fall back to query strings, because
	 * falling back would let a caller smuggle fields past a signed body.
	 *
	 * @return array
	 */
	protected static function readPayload(Commerce2PaymentCallback $req) {

		$body = trim((string) $req->rawBody);

		if ($body !== '' && ($body[0] === '{' || $body[0] === '[')) {
			$decoded = json_decode($body, true);
			return is_array($decoded) ? $decoded : array();
		}

		return is_array($req->params) ? $req->params : array();

	}

}
