<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Square — the USA's small-merchant giant, through Payment Links (the Checkout API): one call
 * creates a hosted checkout page for the amount, the customer pays on squareup.com (F1, SAQ A),
 * and the link's underlying ORDER is what settlement reads.
 *
 * Settlement: return + poll both fetch the order (state + net_amount_due: an order is paid when
 * nothing is due and a tender exists); the payment.updated WEBHOOK (HMAC-SHA256 over
 * notification-URL+body in x-square-hmacsha256-signature) resolves faster when configured.
 *
 * Credentials: an ACCESS TOKEN + location id from the Developer Dashboard; sandbox tokens work
 * against connect.squareupsandbox.com. The webhook SIGNATURE KEY comes from the webhook
 * subscription and must be paired with the exact notification URL Square knows.
 *
 * @see docs/technical/com_configbox_payments.md §3 (F1), §13
 */
class ConfigboxPaymentProviderSquare extends ConfigboxPaymentProvider {

	const API_VERSION = '2025-01-23';

	public function getKey() {
		return 'square';
	}

	public function getTitle() {
		return 'Square';
	}

	public function getFlow($settings) {
		return ConfigboxPaymentFlow::REDIRECT;
	}

	public function getConfigFields() {
		return array(
			$this->productInfoField('PAYMENTS_SQUARE_PRODUCT'),
			array('name' => 'access_token', 'type' => 'secret', 'label' => KText::_('PAYMENTS_SQUARE_ACCESS_TOKEN'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_SQUARE_ACCESS_TOKEN_HELP')),
			array('name' => 'location_id', 'type' => 'text', 'label' => KText::_('PAYMENTS_SQUARE_LOCATION_ID'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_SQUARE_LOCATION_ID_HELP')),
			array('name' => 'webhook_signature_key', 'type' => 'secret', 'label' => KText::_('PAYMENTS_SQUARE_WEBHOOK_KEY'),
				'helpText' => KText::_('PAYMENTS_SQUARE_WEBHOOK_KEY_HELP')),
			array('name' => 'test_mode', 'type' => 'select', 'label' => KText::_('PAYMENTS_TEST_MODE'), 'default' => '1',
				'choices' => array('1' => KText::_('PAYMENTS_SQUARE_MODE_SANDBOX'), '0' => KText::_('Live')),
				'helpText' => KText::_('PAYMENTS_TEST_MODE_HELP')),
			$this->webhookUrlInfoField(),
		);
	}

	public function isConfigured($settings) {
		return trim((string) $settings->get('access_token', '')) !== ''
			&& trim((string) $settings->get('location_id', '')) !== '';
	}

	public function getConfigurationProblem($settings) {
		if ($this->isConfigured($settings) == false) {
			return KText::_('PAYMENTS_SQUARE_PROBLEM_CREDENTIALS');
		}
		return '';
	}

	public function supportsWebhook() {
		return true;
	}

	public function supportsPolling() {
		return true;
	}

	protected static function apiBase($settings) {
		return ((int) $settings->get('test_mode', 1) === 1)
			? 'https://connect.squareupsandbox.com'
			: 'https://connect.squareup.com';
	}

	public function begin(ConfigboxPaymentContext $ctx) {

		$response = self::api($ctx->settings, 'POST', '/v2/online-checkout/payment-links', array(
			'idempotency_key' => 'cbx-'.$ctx->paymentId.'-'.bin2hex(random_bytes(6)),
			'quick_pay' => array(
				'name' => KText::sprintf('PAYMENTS_ORDER_LINE_NAME', $ctx->orderNumber),
				'price_money' => array('amount' => (int) $ctx->amountMinor, 'currency' => $ctx->currency),
				'location_id' => trim((string) $ctx->settings->get('location_id', '')),
			),
			'checkout_options' => array(
				'redirect_url' => $ctx->returnUrl,
				'ask_for_shipping_address' => false,
			),
			'payment_note' => 'CBX order '.$ctx->orderNumber,
		));

		if ($response === false || empty($response['payment_link']['url']) || empty($response['payment_link']['order_id'])) {
			return ConfigboxPaymentStep::fail(KText::_('PAYMENTS_START_FAILED'),
				array('api' => 'payment-links', 'response' => $response));
		}

		// The ORDER id is the durable reference; the link itself is presentation.
		return ConfigboxPaymentStep::redirect($response['payment_link']['url'], (string) $response['payment_link']['order_id'],
			array('payment_link' => $response['payment_link']['id'], 'order' => $response['payment_link']['order_id']));

	}

	public function verifyReturn(ConfigboxPaymentContext $ctx, $request) {

		$payment = ConfigboxPaymentService::getPayment($ctx->paymentId);
		if ((string) $payment->provider_ref === '') {
			return ConfigboxPaymentOutcome::none('No Square order on the payment yet');
		}
		return self::outcomeFromFetch($ctx->settings, (string) $payment->provider_ref);

	}

	public function handleWebhook($rawBody, $headers, $settings) {

		$signatureKey = trim((string) $settings->get('webhook_signature_key', ''));
		if ($signatureKey === '') {
			return ConfigboxPaymentWebhookResult::refused('no webhook signature key configured');
		}

		$given = '';
		foreach ($headers as $name => $value) {
			if (strtolower($name) === 'x-square-hmacsha256-signature') {
				$given = is_array($value) ? (string) reset($value) : (string) $value;
			}
		}

		// Square signs URL+body — the URL EXACTLY as subscribed. Reconstruct ours the same way the
		// begin() call registers it (the shared webhook endpoint with this provider's key).
		$notificationUrl = ConfigboxPaymentUrls::canonicalWebhookUrl('square');
		$expected = base64_encode(hash_hmac('sha256', $notificationUrl.(string) $rawBody, $signatureKey, true));

		if ($given === '' || !hash_equals($expected, $given)) {
			return ConfigboxPaymentWebhookResult::refused('x-square-hmacsha256-signature missing or wrong');
		}

		$event = json_decode((string) $rawBody, true);
		if (!is_array($event) || empty($event['type'])) {
			return ConfigboxPaymentWebhookResult::refused('payload is not a Square event');
		}
		if (strpos((string) $event['type'], 'payment.') !== 0) {
			return ConfigboxPaymentWebhookResult::ignored('event '.$event['type'].' not handled');
		}

		$squarePayment = isset($event['data']['object']['payment']) ? $event['data']['object']['payment'] : array();
		$orderRef = isset($squarePayment['order_id']) ? (string) $squarePayment['order_id'] : '';
		if ($orderRef === '') {
			return ConfigboxPaymentWebhookResult::ignored('payment event without an order id');
		}

		// Facts from the order fetch — the single fact-finder, not the event body.
		$outcome = self::outcomeFromFetch($settings, $orderRef);
		$eventId = isset($event['event_id']) ? (string) $event['event_id'] : $orderRef.':'.$outcome->state;

		if ($outcome->state === '') {
			return ConfigboxPaymentWebhookResult::ignored('order not decisive: '.$outcome->message);
		}

		return ConfigboxPaymentWebhookResult::resolved($orderRef, 'square:'.$eventId, $outcome);

	}

	public function poll($payment, $settings) {

		if ((string) $payment->provider_ref === '') {
			return ConfigboxPaymentOutcome::none('No Square order on the payment');
		}
		return self::outcomeFromFetch($settings, (string) $payment->provider_ref);

	}

	/** Fetch the order: paid when a completed tender covers it and nothing is due. */
	protected static function outcomeFromFetch($settings, $orderRef) {

		$response = self::api($settings, 'GET', '/v2/orders/'.rawurlencode($orderRef), null);

		if ($response === false || empty($response['order'])) {
			return ConfigboxPaymentOutcome::none('Square order fetch failed');
		}

		$order = $response['order'];
		$state = isset($order['state']) ? (string) $order['state'] : '';
		$total = isset($order['total_money']['amount']) ? (int) $order['total_money']['amount'] : null;
		$currency = isset($order['total_money']['currency']) ? (string) $order['total_money']['currency'] : '';
		$due = isset($order['net_amount_due_money']['amount']) ? (int) $order['net_amount_due_money']['amount'] : null;
		$hasTender = !empty($order['tenders']);

		if ($hasTender && ($due === 0 || $state === 'COMPLETED')) {
			return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::SETTLED, $orderRef,
				$total, $currency, 'Square order paid (state '.$state.')', array('state' => $state));
		}
		if ($state === 'CANCELED') {
			return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::CANCELED, $orderRef,
				null, '', 'Square order canceled', array('state' => $state));
		}

		return ConfigboxPaymentOutcome::none('Square order state: '.$state.($hasTender ? '' : ' (no tender yet)'));

	}

	protected static function api($settings, $method, $path, $params) {

		$ch = curl_init(self::apiBase($settings).$path);
		$options = array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 20,
			CURLOPT_CUSTOMREQUEST => $method,
			CURLOPT_HTTPHEADER => array(
				'Content-Type: application/json',
				'Square-Version: '.self::API_VERSION,
				'Authorization: Bearer '.trim((string) $settings->get('access_token', '')),
			),
		);
		if ($method === 'POST') {
			$options[CURLOPT_POSTFIELDS] = json_encode($params);
		}
		curl_setopt_array($ch, $options);
		$body = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		curl_close($ch);

		if ($body === false || $code >= 400) {
			KLog::log('Square API '.$method.' '.$path.' answered '.$code.': '.substr((string) $body, 0, 500), 'error', '', 'payments');
			return false;
		}
		return json_decode($body, true);

	}

}
