<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Nexi Checkout (Nets Easy) — Italy's incumbent group plus the Nordics through one API: the hosted
 * checkout page (integrationType HostedPaymentPage, F1). One create-payment call answers paymentId
 * + hostedPaymentPageUrl; `charge: true` makes the reservation capture automatically, so a paid
 * payment shows a charged amount when fetched.
 *
 * Settlement: return + poll both FETCH the payment (the summary's reserved/charged amounts are the
 * facts); the optional webhooks (payment.checkout.completed, keyed by an Authorization header the
 * shop chooses at create time) resolve faster but the fetch pair already settles honestly — the
 * webhook is registered when a webhook secret is configured, and verified by comparing that header.
 *
 * Credentials: the SECRET key (test/live pairs from the Nexi/Nets portal), and a Terms URL the
 * checkout legally requires. Endpoints: test.api.dibspayment.eu / api.dibspayment.eu.
 *
 * @see docs/technical/com_configbox_payments.md §3 (F1), §13
 */
class ConfigboxPaymentProviderNexi extends ConfigboxPaymentProvider {

	public function getKey() {
		return 'nexi';
	}

	public function getTitle() {
		return 'Nexi Checkout';
	}

	public function getFlow($settings) {
		return ConfigboxPaymentFlow::REDIRECT;
	}

	public function getConfigFields() {
		return array(
			$this->productInfoField('PAYMENTS_NEXI_PRODUCT'),
			array('name' => 'secret_key', 'type' => 'secret', 'label' => KText::_('PAYMENTS_NEXI_SECRET_KEY'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_NEXI_SECRET_KEY_HELP')),
			array('name' => 'terms_url', 'type' => 'text', 'label' => KText::_('PAYMENTS_NEXI_TERMS_URL'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_NEXI_TERMS_URL_HELP')),
			array('name' => 'webhook_secret', 'type' => 'secret', 'label' => KText::_('PAYMENTS_NEXI_WEBHOOK_SECRET'),
				'helpText' => KText::_('PAYMENTS_NEXI_WEBHOOK_SECRET_HELP')),
			array('name' => 'test_mode', 'type' => 'select', 'label' => KText::_('PAYMENTS_TEST_MODE'), 'default' => '1',
				'choices' => array('1' => KText::_('Test'), '0' => KText::_('Live')),
				'helpText' => KText::_('PAYMENTS_TEST_MODE_HELP')),
		);
	}

	public function isConfigured($settings) {
		return trim((string) $settings->get('secret_key', '')) !== ''
			&& trim((string) $settings->get('terms_url', '')) !== '';
	}

	public function getConfigurationProblem($settings) {
		if (trim((string) $settings->get('secret_key', '')) === '') {
			return KText::_('PAYMENTS_NEXI_PROBLEM_KEY');
		}
		if (trim((string) $settings->get('terms_url', '')) === '') {
			return KText::_('PAYMENTS_NEXI_PROBLEM_TERMS');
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
			? 'https://test.api.dibspayment.eu'
			: 'https://api.dibspayment.eu';
	}

	public function begin(ConfigboxPaymentContext $ctx) {

		$params = array(
			'order' => array(
				'items' => array(array(
					'reference' => 'order-'.$ctx->orderNumber,
					'name' => KText::sprintf('PAYMENTS_ORDER_LINE_NAME', $ctx->orderNumber),
					'quantity' => 1,
					'unit' => 'pcs',
					'unitPrice' => (int) $ctx->amountMinor,
					'grossTotalAmount' => (int) $ctx->amountMinor,
					'netTotalAmount' => (int) $ctx->amountMinor,
				)),
				'amount' => (int) $ctx->amountMinor,
				'currency' => $ctx->currency,
				'reference' => $ctx->orderNumber,
			),
			'checkout' => array(
				'integrationType' => 'HostedPaymentPage',
				'returnUrl' => $ctx->returnUrl,
				'cancelUrl' => $ctx->cancelUrl,
				'termsUrl' => trim((string) $ctx->settings->get('terms_url', '')),
				'charge' => true,
			),
		);

		// Register the completed-webhook only when a secret exists to verify it with.
		$webhookSecret = trim((string) $ctx->settings->get('webhook_secret', ''));
		if ($webhookSecret !== '') {
			$params['notifications'] = array('webHooks' => array(array(
				'eventName' => 'payment.checkout.completed',
				'url' => $ctx->webhookUrl,
				'authorization' => $webhookSecret,
			)));
		}

		$response = self::api($ctx->settings, 'POST', '/v1/payments', $params);

		if ($response === false || empty($response['paymentId']) || empty($response['hostedPaymentPageUrl'])) {
			return ConfigboxPaymentStep::fail(KText::_('PAYMENTS_START_FAILED'), array('api' => 'payments', 'response' => $response));
		}

		// The hosted page wants the language as a query parameter.
		$url = $response['hostedPaymentPageUrl'].(strpos($response['hostedPaymentPageUrl'], '?') === false ? '?' : '&')
			.'language='.rawurlencode(str_replace('_', '-', $ctx->languageTag ?: 'en-GB'));

		return ConfigboxPaymentStep::redirect($url, (string) $response['paymentId'], array('payment' => $response['paymentId']));

	}

	public function verifyReturn(ConfigboxPaymentContext $ctx, $request) {

		$payment = ConfigboxPaymentService::getPayment($ctx->paymentId);
		if ((string) $payment->provider_ref === '') {
			return ConfigboxPaymentOutcome::none('No Nexi payment id on the payment yet');
		}
		return self::outcomeFromFetch($ctx->settings, (string) $payment->provider_ref);

	}

	public function handleWebhook($rawBody, $headers, $settings) {

		// The webhook is keyed by the Authorization header we registered at create time.
		$secret = trim((string) $settings->get('webhook_secret', ''));
		if ($secret === '') {
			return ConfigboxPaymentWebhookResult::refused('no webhook secret configured');
		}

		$given = '';
		foreach ($headers as $name => $value) {
			if (strtolower($name) === 'authorization') {
				$given = is_array($value) ? (string) reset($value) : (string) $value;
			}
		}
		if ($given === '' || !hash_equals($secret, $given)) {
			return ConfigboxPaymentWebhookResult::refused('authorization header missing or wrong');
		}

		$event = json_decode((string) $rawBody, true);
		$paymentRef = isset($event['data']['paymentId']) ? (string) $event['data']['paymentId'] : '';
		if ($paymentRef === '') {
			return ConfigboxPaymentWebhookResult::refused('payload lacks a paymentId');
		}

		// Facts from the fetch, not from the event body - one fact-finder for all channels.
		$outcome = self::outcomeFromFetch($settings, $paymentRef);
		$eventId = isset($event['id']) ? (string) $event['id'] : $paymentRef.':'.$outcome->state;

		if ($outcome->state === '') {
			return ConfigboxPaymentWebhookResult::ignored('payment not decisive: '.$outcome->message);
		}

		return ConfigboxPaymentWebhookResult::resolved($paymentRef, 'nexi:'.$eventId, $outcome);

	}

	public function poll($payment, $settings) {

		if ((string) $payment->provider_ref === '') {
			return ConfigboxPaymentOutcome::none('No Nexi payment id on the payment');
		}
		return self::outcomeFromFetch($settings, (string) $payment->provider_ref);

	}

	/** Fetch the payment; the summary's charged/reserved amounts are the state vocabulary. */
	protected static function outcomeFromFetch($settings, $paymentRef) {

		$response = self::api($settings, 'GET', '/v1/payments/'.rawurlencode($paymentRef), null);

		if ($response === false || empty($response['payment'])) {
			return ConfigboxPaymentOutcome::none('Nexi payment fetch failed');
		}

		$payment = $response['payment'];
		$summary = isset($payment['summary']) ? $payment['summary'] : array();
		$currency = isset($payment['orderDetails']['currency']) ? (string) $payment['orderDetails']['currency'] : '';
		$charged = isset($summary['chargedAmount']) ? (int) $summary['chargedAmount'] : 0;
		$reserved = isset($summary['reservedAmount']) ? (int) $summary['reservedAmount'] : 0;

		if ($charged > 0) {
			return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::SETTLED, $paymentRef,
				$charged, $currency, 'Nexi payment charged', array('summary' => $summary));
		}
		if (!empty($payment['terminated'])) {
			return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::CANCELED, $paymentRef,
				null, '', 'Nexi payment terminated', array('summary' => $summary));
		}
		if ($reserved > 0) {
			// Reserved but not charged despite charge:true - the auto-charge is in flight.
			return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::PENDING, $paymentRef,
				null, '', 'Nexi payment reserved, charge pending', array('summary' => $summary));
		}

		return ConfigboxPaymentOutcome::none('Nexi payment not paid yet');

	}

	protected static function api($settings, $method, $path, $params) {

		$ch = curl_init(self::apiBase($settings).$path);
		$options = array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 20,
			CURLOPT_CUSTOMREQUEST => $method,
			CURLOPT_HTTPHEADER => array(
				'Content-Type: application/json',
				'Authorization: '.trim((string) $settings->get('secret_key', '')),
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
			KLog::log('Nexi API '.$method.' '.$path.' answered '.$code.': '.substr((string) $body, 0, 500), 'error', '', 'payments');
			return false;
		}
		return json_decode($body, true);

	}

}
