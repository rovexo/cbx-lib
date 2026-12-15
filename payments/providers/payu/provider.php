<?php
defined('CB_VALID_ENTRY') or die();

/**
 * PayU (EMEA) — Poland's dominant PSP and the CEE workhorse (BLIK, Polish bank transfers, cards),
 * through the hosted order flow (F1): OAuth client_credentials with the POS credentials, create an
 * order, redirect the customer to the answered redirectUri.
 *
 * Settlement: PayU NOTIFIES (POST, OpenPayU-Signature header — MD5/SHA256 over body+second key) and
 * the poll re-reads the order; the browser return carries no facts and reports none. Amounts are
 * MINOR units throughout their API, which is a gift — no major-string conversion at this boundary.
 *
 * Credentials: POS id (= OAuth client_id and merchantPosId), OAuth client_secret, and the "second
 * key" (MD5 key) that signs notifications. The SANDBOX at secure.snd.payu.com is self-serve.
 *
 * @see docs/technical/com_configbox_payments.md §3 (F1), §13
 */
class ConfigboxPaymentProviderPayu extends ConfigboxPaymentProvider {

	public function getKey() {
		return 'payu';
	}

	public function getTitle() {
		return 'PayU';
	}

	public function getFlow($settings) {
		return ConfigboxPaymentFlow::REDIRECT;
	}

	public function getConfigFields() {
		return array(
			$this->productInfoField('PAYMENTS_PAYU_PRODUCT'),
			array('name' => 'pos_id', 'type' => 'text', 'label' => KText::_('PAYMENTS_PAYU_POS_ID'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_PAYU_POS_ID_HELP')),
			array('name' => 'client_secret', 'type' => 'secret', 'label' => KText::_('PAYMENTS_PAYU_CLIENT_SECRET'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_PAYU_CLIENT_SECRET_HELP')),
			array('name' => 'second_key', 'type' => 'secret', 'label' => KText::_('PAYMENTS_PAYU_SECOND_KEY'),
				'helpText' => KText::_('PAYMENTS_PAYU_SECOND_KEY_HELP')),
			array('name' => 'test_mode', 'type' => 'select', 'label' => KText::_('PAYMENTS_TEST_MODE'), 'default' => '1',
				'choices' => array('1' => KText::_('PAYMENTS_PAYU_MODE_SANDBOX'), '0' => KText::_('Live')),
				'helpText' => KText::_('PAYMENTS_TEST_MODE_HELP')),
		);
	}

	public function isConfigured($settings) {
		return trim((string) $settings->get('pos_id', '')) !== ''
			&& trim((string) $settings->get('client_secret', '')) !== '';
	}

	public function getConfigurationProblem($settings) {
		if ($this->isConfigured($settings) == false) {
			return KText::_('PAYMENTS_PAYU_PROBLEM_CREDENTIALS');
		}
		if (trim((string) $settings->get('second_key', '')) === '') {
			return KText::_('PAYMENTS_PAYU_PROBLEM_SECOND_KEY');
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
			? 'https://secure.snd.payu.com'
			: 'https://secure.payu.com';
	}

	/** OAuth client_credentials token — fetched per call; PayU tokens are cheap and short-lived. */
	protected static function token($settings) {

		$ch = curl_init(self::apiBase($settings).'/pl/standard/user/oauth/authorize');
		curl_setopt_array($ch, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 20,
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => http_build_query(array(
				'grant_type' => 'client_credentials',
				'client_id' => trim((string) $settings->get('pos_id', '')),
				'client_secret' => trim((string) $settings->get('client_secret', '')),
			)),
		));
		$body = curl_exec($ch);
		curl_close($ch);

		$decoded = json_decode((string) $body, true);
		return (is_array($decoded) && !empty($decoded['access_token'])) ? (string) $decoded['access_token'] : '';

	}

	public function begin(ConfigboxPaymentContext $ctx) {

		$token = self::token($ctx->settings);
		if ($token === '') {
			return ConfigboxPaymentStep::fail(KText::_('PAYMENTS_START_FAILED'), array('api' => 'oauth'));
		}

		$order = array(
			'merchantPosId' => trim((string) $ctx->settings->get('pos_id', '')),
			'customerIp' => isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1',
			'description' => KText::sprintf('PAYMENTS_ORDER_LINE_NAME', $ctx->orderNumber),
			'currencyCode' => $ctx->currency,
			'totalAmount' => (string) $ctx->amountMinor,
			'extOrderId' => $ctx->orderNumber.'-'.$ctx->paymentId,
			'continueUrl' => $ctx->returnUrl,
			'notifyUrl' => $ctx->webhookUrl,
			'buyer' => array('email' => $ctx->customerEmail),
			'products' => array(array(
				'name' => KText::sprintf('PAYMENTS_ORDER_LINE_NAME', $ctx->orderNumber),
				'unitPrice' => (string) $ctx->amountMinor,
				'quantity' => '1',
			)),
		);

		// PayU answers 302 with a Location AND a JSON body carrying redirectUri + orderId — the
		// body is canonical; following the redirect would lose it.
		$response = self::api($ctx->settings, 'POST', '/api/v2_1/orders', $order, $token);

		if ($response === false || empty($response['redirectUri']) || empty($response['orderId'])) {
			return ConfigboxPaymentStep::fail(KText::_('PAYMENTS_START_FAILED'), array('api' => 'orders', 'response' => $response));
		}

		return ConfigboxPaymentStep::redirect($response['redirectUri'], (string) $response['orderId'],
			array('order' => $response['orderId']));

	}

	public function verifyReturn(ConfigboxPaymentContext $ctx, $request) {

		$payment = ConfigboxPaymentService::getPayment($ctx->paymentId);
		if ((string) $payment->provider_ref === '') {
			return ConfigboxPaymentOutcome::none('No PayU order on the payment yet');
		}
		return self::outcomeFromFetch($ctx->settings, (string) $payment->provider_ref);

	}

	public function handleWebhook($rawBody, $headers, $settings) {

		$secondKey = trim((string) $settings->get('second_key', ''));
		if ($secondKey === '') {
			return ConfigboxPaymentWebhookResult::refused('no second key configured');
		}

		// Header shape: OpenPayU-Signature: sender=...;signature=HEX;algorithm=SHA-256;...
		$header = '';
		foreach ($headers as $name => $value) {
			if (strtolower($name) === 'openpayu-signature' || strtolower($name) === 'x-openpayu-signature') {
				$header = is_array($value) ? (string) reset($value) : (string) $value;
			}
		}
		$parts = array();
		foreach (explode(';', $header) as $pair) {
			$kv = explode('=', trim($pair), 2);
			if (count($kv) === 2) {
				$parts[strtolower($kv[0])] = $kv[1];
			}
		}
		$algorithm = isset($parts['algorithm']) ? strtolower(str_replace('-', '', $parts['algorithm'])) : 'md5';
		$given = isset($parts['signature']) ? (string) $parts['signature'] : '';
		$expected = hash(in_array($algorithm, array('sha256', 'md5'), true) ? $algorithm : 'md5', (string) $rawBody.$secondKey);

		if ($given === '' || !hash_equals($expected, strtolower($given))) {
			return ConfigboxPaymentWebhookResult::refused('OpenPayU-Signature missing or wrong');
		}

		$event = json_decode((string) $rawBody, true);
		$order = isset($event['order']) ? $event['order'] : array();
		$orderRef = isset($order['orderId']) ? (string) $order['orderId'] : '';
		$status = isset($order['status']) ? (string) $order['status'] : '';

		if ($orderRef === '' || $status === '') {
			return ConfigboxPaymentWebhookResult::refused('payload lacks order facts');
		}

		$amountMinor = isset($order['totalAmount']) ? (int) $order['totalAmount'] : null;
		$currency = isset($order['currencyCode']) ? (string) $order['currencyCode'] : '';

		switch ($status) {
			case 'COMPLETED':
				$outcome = ConfigboxPaymentOutcome::report(ConfigboxPaymentState::SETTLED, $orderRef,
					$amountMinor, $currency, 'PayU order completed', $order);
				break;
			case 'CANCELED':
				$outcome = ConfigboxPaymentOutcome::report(ConfigboxPaymentState::CANCELED, $orderRef,
					null, '', 'PayU order canceled', $order);
				break;
			default:
				// PENDING / WAITING_FOR_CONFIRMATION — ack, nothing decided.
				return ConfigboxPaymentWebhookResult::ignored('PayU status '.$status.' not decisive');
		}

		// Their retransmissions repeat the same status — (order, status) dedups them while a
		// genuinely new status lands.
		return ConfigboxPaymentWebhookResult::resolved($orderRef, 'payu:'.$orderRef.':'.$status, $outcome);

	}

	public function poll($payment, $settings) {

		if ((string) $payment->provider_ref === '') {
			return ConfigboxPaymentOutcome::none('No PayU order on the payment');
		}
		return self::outcomeFromFetch($settings, (string) $payment->provider_ref);

	}

	/** Fetch the order and translate its status — the shared fact-finder. */
	protected static function outcomeFromFetch($settings, $orderRef) {

		$token = self::token($settings);
		if ($token === '') {
			return ConfigboxPaymentOutcome::none('PayU OAuth failed');
		}

		$response = self::api($settings, 'GET', '/api/v2_1/orders/'.rawurlencode($orderRef), null, $token);

		if ($response === false || empty($response['orders'][0]['status'])) {
			return ConfigboxPaymentOutcome::none('PayU order fetch failed');
		}

		$order = $response['orders'][0];
		$status = (string) $order['status'];
		$amountMinor = isset($order['totalAmount']) ? (int) $order['totalAmount'] : null;
		$currency = isset($order['currencyCode']) ? (string) $order['currencyCode'] : '';

		if ($status === 'COMPLETED') {
			return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::SETTLED, $orderRef,
				$amountMinor, $currency, 'PayU order completed', array('status' => $status));
		}
		if ($status === 'CANCELED') {
			return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::CANCELED, $orderRef,
				null, '', 'PayU order canceled', array('status' => $status));
		}

		return ConfigboxPaymentOutcome::none('PayU status: '.$status);

	}

	protected static function api($settings, $method, $path, $params, $token) {

		$ch = curl_init(self::apiBase($settings).$path);
		$options = array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 20,
			CURLOPT_CUSTOMREQUEST => $method,
			// Their create-order answers 302 Found with the JSON body we need — do not follow it.
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_HTTPHEADER => array(
				'Content-Type: application/json',
				'Authorization: Bearer '.$token,
			),
		);
		if ($method === 'POST') {
			$options[CURLOPT_POSTFIELDS] = json_encode($params);
		}
		curl_setopt_array($ch, $options);
		$body = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		curl_close($ch);

		// 302 IS the success shape for order creation (see above) — only 4xx/5xx are failures.
		if ($body === false || $code >= 400) {
			KLog::log('PayU API '.$method.' '.$path.' answered '.$code.': '.substr((string) $body, 0, 500), 'error', '', 'payments');
			return false;
		}
		return json_decode($body, true);

	}

}
