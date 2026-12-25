<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Mollie — the EU-breadth provider, and the spec's designated proof of form factors F4 and F5:
 * one integration covers cards and the European bank-redirect methods (iDEAL, Bancontact, EPS,
 * Przelewy24, …) plus delayed methods, all through the same /v2/payments resource. The customer
 * always redirects to Mollie's hosted page (flow: redirect); which methods appear there is Mollie
 * dashboard configuration, not shop code.
 *
 * THE SETTLEMENT MODEL IS F4'S: the browser's return says NOTHING about the money — a bank-redirect
 * return can arrive while the payment is still `open`, or never. verifyReturn() fetches the payment
 * and reports the truth (often: pend), and the WEBHOOK is the authoritative settler. Mollie's
 * webhook deliberately carries no signature and no facts — just `id=tr_…`; authenticity IS the
 * fetch-back with our API key (a forged id fetches nothing, a real one fetches the truth from
 * api.mollie.com, so there is nothing a forger can inject). That satisfies invariant 5 in spirit:
 * the webhook's authentication scheme here is possession of the API key at verification time.
 *
 * Amounts: Mollie wants string majors with the currency's exact decimals ("119.00", JPY "119") —
 * ConfigboxPaymentUrls::toMajorString()/toMinorUnits() convert at this boundary only.
 *
 * @see docs/technical/com_configbox_payments.md §3 (F4/F5), §13
 */
class ConfigboxPaymentProviderMollie extends ConfigboxPaymentProvider {

	const API = 'https://api.mollie.com/v2';

	public function getKey() {
		return 'mollie';
	}

	public function getTitle() {
		return 'Mollie';
	}

	public function getFlow($settings) {
		return ConfigboxPaymentFlow::REDIRECT;
	}

	public function getConfigFields() {
		return array(
			$this->productInfoField('PAYMENTS_MOLLIE_PRODUCT'),
			array('name' => 'api_key', 'type' => 'secret', 'label' => KText::_('PAYMENTS_MOLLIE_API_KEY'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_MOLLIE_API_KEY_HELP')),
			array('name' => 'test_mode', 'type' => 'select', 'label' => KText::_('PAYMENTS_TEST_MODE'), 'default' => '1',
				'choices' => array('1' => KText::_('Test'), '0' => KText::_('Live')),
				'helpText' => KText::_('PAYMENTS_TEST_MODE_HELP')),
		);
	}

	public function isConfigured($settings) {
		return trim((string) $settings->get('api_key', '')) !== '';
	}

	public function getConfigurationProblem($settings) {
		$key = trim((string) $settings->get('api_key', ''));
		if ($key === '') {
			return KText::_('PAYMENTS_MOLLIE_PROBLEM_KEY');
		}
		// A live key on a test-mode method (or vice versa) is the classic silent misconfiguration.
		$isTestKey = (strpos($key, 'test_') === 0);
		if ($isTestKey !== ((int) $settings->get('test_mode', 1) === 1)) {
			return KText::_('PAYMENTS_MOLLIE_PROBLEM_MODE');
		}
		return '';
	}

	public function supportsWebhook() {
		return true;
	}

	public function supportsPolling() {
		return true;
	}

	public function begin(ConfigboxPaymentContext $ctx) {

		$apiKey = trim((string) $ctx->settings->get('api_key', ''));

		$params = array(
			'amount' => array(
				'currency' => $ctx->currency,
				'value' => ConfigboxPaymentUrls::toMajorString($ctx->amountMinor, $ctx->currency),
			),
			'description' => KText::sprintf('PAYMENTS_ORDER_LINE_NAME', $ctx->orderNumber),
			'redirectUrl' => $ctx->returnUrl,
			// "Previous page" at Mollie leaves the payment open: only this address says that the customer left
			'cancelUrl' => $ctx->cancelUrl,
			'webhookUrl' => $ctx->webhookUrl,
			'metadata' => array('cbx_payment_id' => (int) $ctx->paymentId, 'cbx_order_number' => $ctx->orderNumber),
		);

		$response = self::api('POST', '/payments', $params, $apiKey);

		// Mollie refuses webhook URLs it cannot resolve publicly (a dev host, typically). The
		// payment still works without one — return-verify and polling carry settlement — so retry
		// once bare rather than failing the checkout over an unreachable webhook endpoint.
		if ($response === false || empty($response['id'])) {
			unset($params['webhookUrl']);
			$response = self::api('POST', '/payments', $params, $apiKey);
		}

		if ($response === false || empty($response['id']) || empty($response['_links']['checkout']['href'])) {
			return ConfigboxPaymentStep::fail(KText::_('PAYMENTS_START_FAILED'), array('api' => 'payments', 'response' => $response));
		}

		return ConfigboxPaymentStep::redirect($response['_links']['checkout']['href'], $response['id'],
			array('payment' => $response['id'], 'status' => isset($response['status']) ? $response['status'] : ''));

	}

	public function verifyReturn(ConfigboxPaymentContext $ctx, $request) {

		$payment = ConfigboxPaymentService::getPayment($ctx->paymentId);
		if (strpos($payment->provider_ref, 'tr_') !== 0) {
			return ConfigboxPaymentOutcome::none('No Mollie reference on the payment yet');
		}
		return self::outcomeFromFetch($payment->provider_ref, $ctx->settings);

	}

	public function handleWebhook($rawBody, $headers, $settings) {

		// Mollie posts form-encoded `id=tr_…` and nothing else — by design. No signature exists;
		// the fetch below is the authentication AND the fact-finding in one step.
		parse_str((string) $rawBody, $fields);
		$paymentRef = isset($fields['id']) ? trim((string) $fields['id']) : '';

		if ($paymentRef === '' || strpos($paymentRef, 'tr_') !== 0) {
			return ConfigboxPaymentWebhookResult::refused('payload lacks a Mollie payment id');
		}

		$outcome = self::outcomeFromFetch($paymentRef, $settings);

		if ($outcome->state === '' && $outcome->providerRef === '') {
			// The fetch failed outright — an id our key cannot resolve. Nothing to do, nothing to
			// retry: answer 200 so a prober (or a stale test-mode delivery) does not put Mollie
			// into redelivery.
			return ConfigboxPaymentWebhookResult::ignored('id did not resolve at Mollie');
		}

		// Mollie fires the webhook on every status change of the same payment — dedup per
		// (payment, status) so a genuinely new status always lands while redeliveries do not.
		$dedupKey = 'mollie:'.$paymentRef.':'.($outcome->state !== '' ? $outcome->state : 'none');

		return ConfigboxPaymentWebhookResult::resolved($paymentRef, $dedupKey, $outcome);

	}

	public function poll($payment, $settings) {

		if (strpos((string) $payment->provider_ref, 'tr_') !== 0) {
			return ConfigboxPaymentOutcome::none('No Mollie reference on the payment');
		}
		return self::outcomeFromFetch($payment->provider_ref, $settings);

	}

	/**
	 * Fetch a payment and translate Mollie's status vocabulary into ours. The single fact-finder
	 * all three channels share, so they cannot drift apart.
	 *
	 * @param string   $paymentRef tr_…
	 * @param KStorage $settings
	 * @return ConfigboxPaymentOutcome
	 */
	protected static function outcomeFromFetch($paymentRef, $settings) {

		$apiKey = trim((string) $settings->get('api_key', ''));
		$response = self::api('GET', '/payments/'.rawurlencode($paymentRef), array(), $apiKey);

		if ($response === false || empty($response['status'])) {
			return ConfigboxPaymentOutcome::none('Mollie payment fetch failed');
		}

		$status = (string) $response['status'];
		$amountMinor = isset($response['amount']['value'])
			? ConfigboxPaymentUrls::toMinorUnits($response['amount']['value'], (string) $response['amount']['currency'])
			: null;
		$currency = isset($response['amount']['currency']) ? (string) $response['amount']['currency'] : '';

		switch ($status) {
			case 'paid':
				return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::SETTLED, $paymentRef,
					$amountMinor, $currency, 'Mollie payment paid', $response);
			case 'canceled':
				return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::CANCELED, $paymentRef,
					null, '', 'Customer canceled at Mollie', $response);
			case 'expired':
				return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::EXPIRED, $paymentRef,
					null, '', 'Mollie payment expired', $response);
			case 'failed':
				return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::FAILED, $paymentRef,
					null, '', 'Mollie payment failed', $response);
			default:
				// open / pending / authorized — F4's normal middle: nothing settled yet.
				return ConfigboxPaymentOutcome::none('Mollie payment status: '.$status);
		}

	}

	protected static function api($method, $path, $params, $apiKey) {

		$ch = curl_init(self::API.$path);
		$options = array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 20,
			CURLOPT_CUSTOMREQUEST => $method,
			CURLOPT_HTTPHEADER => array('Authorization: Bearer '.$apiKey, 'Content-Type: application/json'),
		);
		if ($method === 'POST') {
			$options[CURLOPT_POSTFIELDS] = json_encode($params);
		}
		curl_setopt_array($ch, $options);
		$body = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

		if ($body === false || $code >= 400) {
			KLog::log('Mollie API '.$method.' '.$path.' answered '.$code.': '.substr((string) $body, 0, 500), 'error', '', 'payments');
			return false;
		}
		return json_decode($body, true);

	}

}
