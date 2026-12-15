<?php
defined('CB_VALID_ENTRY') or die();

/**
 * PayPal — the ubiquity provider (form factor F1 via their hosted approval page), on the Orders v2
 * API with client-credentials OAuth. The journey: create an order (intent CAPTURE) → send the
 * browser to the approve link → the customer authorises on paypal.com → back on our nonce-gated
 * return, CAPTURE the order server-side — the capture call is the verification AND the money
 * movement in one step, so the return channel is authoritative here (nothing was charged before
 * it). Polling re-reads the order for the lost-return case (a captured-elsewhere or approved-but-
 * never-returned order resolves from the admin ledger or the CLI sweep).
 *
 * Webhooks are deliberately v1-off: PayPal webhook authenticity needs their signature-verification
 * API round-trip (or certificate download) per delivery, and the capture-on-return model does not
 * depend on it. When post-purchase facts (disputes, refunds) arrive in v2, the webhook lands here
 * with that verification — not before.
 *
 * Sandbox/live is a base-URL switch driven by test_mode; the config-problem check catches the
 * classic silent misconfiguration of sandbox credentials on a live method.
 *
 * @see docs/technical/com_configbox_payments.md §3 (F1), §13
 */
class ConfigboxPaymentProviderPaypal extends ConfigboxPaymentProvider {

	public function getKey() {
		return 'paypal';
	}

	public function getTitle() {
		return 'PayPal';
	}

	public function getFlow($settings) {
		return ConfigboxPaymentFlow::REDIRECT;
	}

	public function getConfigFields() {
		return array(
			$this->productInfoField('PAYMENTS_PAYPAL_PRODUCT'),
			array('name' => 'client_id', 'type' => 'text', 'label' => KText::_('PAYMENTS_PAYPAL_CLIENT_ID'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_PAYPAL_CLIENT_ID_HELP')),
			array('name' => 'client_secret', 'type' => 'secret', 'label' => KText::_('PAYMENTS_PAYPAL_CLIENT_SECRET'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_PAYPAL_CREDENTIALS_HELP')),
			array('name' => 'test_mode', 'type' => 'select', 'label' => KText::_('PAYMENTS_TEST_MODE'), 'default' => '1',
				'choices' => array('1' => KText::_('PAYMENTS_PAYPAL_SANDBOX'), '0' => KText::_('Live')),
				'helpText' => KText::_('PAYMENTS_TEST_MODE_HELP')),
		);
	}

	public function isConfigured($settings) {
		return trim((string) $settings->get('client_id', '')) !== ''
			&& trim((string) $settings->get('client_secret', '')) !== '';
	}

	public function supportsPolling() {
		return true;
	}

	public function begin(ConfigboxPaymentContext $ctx) {

		$token = self::accessToken($ctx->settings);
		if ($token === '') {
			return ConfigboxPaymentStep::fail(KText::_('PAYMENTS_START_FAILED'), array('api' => 'oauth2/token'));
		}

		$params = array(
			'intent' => 'CAPTURE',
			'purchase_units' => array(array(
				'reference_id' => (string) $ctx->paymentId,
				'description' => KText::sprintf('PAYMENTS_ORDER_LINE_NAME', $ctx->orderNumber),
				'custom_id' => 'cbx_'.$ctx->paymentId,
				'amount' => array(
					'currency_code' => $ctx->currency,
					'value' => ConfigboxPaymentUrls::toMajorString($ctx->amountMinor, $ctx->currency),
				),
			)),
			'payment_source' => array('paypal' => array('experience_context' => array(
				'user_action' => 'PAY_NOW',
				'return_url' => $ctx->returnUrl,
				'cancel_url' => $ctx->cancelUrl,
			))),
		);

		$response = self::api('POST', '/v2/checkout/orders', $params, $ctx->settings, $token);

		if ($response === false || empty($response['id'])) {
			return ConfigboxPaymentStep::fail(KText::_('PAYMENTS_START_FAILED'), array('api' => 'checkout/orders', 'response' => $response));
		}

		$approveUrl = '';
		foreach ((array) (isset($response['links']) ? $response['links'] : array()) as $link) {
			if (isset($link['rel']) && in_array($link['rel'], array('payer-action', 'approve'), true)) {
				$approveUrl = (string) $link['href'];
				break;
			}
		}

		if ($approveUrl === '') {
			return ConfigboxPaymentStep::fail(KText::_('PAYMENTS_START_FAILED'), array('api' => 'checkout/orders', 'note' => 'no approve link', 'response' => $response));
		}

		return ConfigboxPaymentStep::redirect($approveUrl, $response['id'],
			array('order' => $response['id'], 'status' => isset($response['status']) ? $response['status'] : ''));

	}

	public function verifyReturn(ConfigboxPaymentContext $ctx, $request) {

		$payment = ConfigboxPaymentService::getPayment($ctx->paymentId);
		if ((string) $payment->provider_ref === '') {
			return ConfigboxPaymentOutcome::none('No PayPal order on the payment yet');
		}

		$token = self::accessToken($ctx->settings);
		if ($token === '') {
			return ConfigboxPaymentOutcome::none('PayPal token unavailable');
		}

		$order = self::api('GET', '/v2/checkout/orders/'.rawurlencode($payment->provider_ref), array(), $ctx->settings, $token);
		if ($order === false || empty($order['status'])) {
			return ConfigboxPaymentOutcome::none('PayPal order fetch failed');
		}

		// The customer approved — capture NOW. This is the money movement; everything before was
		// authorisation theatre. An already-captured order (double return, poll raced us) reads
		// as COMPLETED and settles idempotently below.
		if ($order['status'] === 'APPROVED') {
			$captured = self::api('POST', '/v2/checkout/orders/'.rawurlencode($payment->provider_ref).'/capture',
				new stdClass(), $ctx->settings, $token);
			if ($captured !== false && !empty($captured['status'])) {
				$order = $captured;
			}
		}

		return self::outcomeFromOrder($order, $payment->provider_ref);

	}

	public function poll($payment, $settings) {

		if ((string) $payment->provider_ref === '') {
			return ConfigboxPaymentOutcome::none('No PayPal order on the payment');
		}
		$token = self::accessToken($settings);
		if ($token === '') {
			return ConfigboxPaymentOutcome::none('PayPal token unavailable');
		}
		$order = self::api('GET', '/v2/checkout/orders/'.rawurlencode($payment->provider_ref), array(), $settings, $token);
		if ($order === false || empty($order['status'])) {
			return ConfigboxPaymentOutcome::none('PayPal order fetch failed');
		}
		// Poll only READS: capturing is the return channel's decision, made while the customer is
		// present. A stuck APPROVED order is the admin's call (capture from the PSP dashboard or
		// let it expire), not a background job's.
		return self::outcomeFromOrder($order, $payment->provider_ref);

	}

	/**
	 * Orders-v2 status vocabulary into ours, with the captured amount as the verified figure.
	 *
	 * @param array  $order
	 * @param string $orderRef
	 * @return ConfigboxPaymentOutcome
	 */
	protected static function outcomeFromOrder($order, $orderRef) {

		$status = (string) $order['status'];

		if ($status === 'COMPLETED') {
			$amountMinor = null;
			$currency = '';
			if (isset($order['purchase_units'][0]['payments']['captures'][0]['amount'])) {
				$amount = $order['purchase_units'][0]['payments']['captures'][0]['amount'];
				$amountMinor = ConfigboxPaymentUrls::toMinorUnits($amount['value'], (string) $amount['currency_code']);
				$currency = (string) $amount['currency_code'];
			}
			return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::SETTLED, $orderRef,
				$amountMinor, $currency, 'PayPal order captured', $order);
		}

		if ($status === 'VOIDED') {
			return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::CANCELED, $orderRef,
				null, '', 'PayPal order voided', $order);
		}

		// CREATED / SAVED / APPROVED / PAYER_ACTION_REQUIRED — nothing settled yet.
		return ConfigboxPaymentOutcome::none('PayPal order status: '.$status);

	}

	protected static function apiBase($settings) {
		return ((int) $settings->get('test_mode', 1) === 1)
			? 'https://api-m.sandbox.paypal.com'
			: 'https://api-m.paypal.com';
	}

	/** Client-credentials token. Short-lived; fetched per request cycle, never stored. */
	protected static function accessToken($settings) {

		$ch = curl_init(self::apiBase($settings).'/v1/oauth2/token');
		curl_setopt_array($ch, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 20,
			CURLOPT_USERPWD => trim((string) $settings->get('client_id', '')).':'.trim((string) $settings->get('client_secret', '')),
			CURLOPT_POSTFIELDS => 'grant_type=client_credentials',
		));
		$body = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		curl_close($ch);

		if ($body === false || $code >= 400) {
			KLog::log('PayPal token request answered '.$code.': '.substr((string) $body, 0, 300), 'error', '', 'payments');
			return '';
		}
		$data = json_decode($body, true);
		return isset($data['access_token']) ? (string) $data['access_token'] : '';

	}

	protected static function api($method, $path, $params, $settings, $token) {

		$ch = curl_init(self::apiBase($settings).$path);
		$options = array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 20,
			CURLOPT_CUSTOMREQUEST => $method,
			CURLOPT_HTTPHEADER => array('Authorization: Bearer '.$token, 'Content-Type: application/json'),
		);
		if ($method === 'POST') {
			$options[CURLOPT_POSTFIELDS] = json_encode($params);
		}
		curl_setopt_array($ch, $options);
		$body = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		curl_close($ch);

		if ($body === false || $code >= 400) {
			KLog::log('PayPal API '.$method.' '.$path.' answered '.$code.': '.substr((string) $body, 0, 500), 'error', '', 'payments');
			return false;
		}
		return json_decode($body, true);

	}

}
