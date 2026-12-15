<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Trustly — the Scandinavian (and wider European) bank-transfer rail, on the new contract.
 *
 * Redirect flow: a signed Deposit call answers with the URL of Trustly's bank-selection page; the
 * customer authorises the transfer at their own bank; settlement arrives as RSA-signed
 * notifications (`credit` is the money event) which must be answered with a signed OK.
 *
 * HONESTY LABEL: implemented against Trustly's documented API (RSA-SHA256 request signing, the
 * notification envelope, the serialization rules), but NOT verified against their live or test
 * systems — that needs merchant credentials CBX does not have. The E2E spec for this provider is
 * opt-in behind CB_TRUSTLY_* env keys, exactly like the Stripe one. Treat the first real-account
 * run as part of finishing this provider.
 */
class ConfigboxPaymentProviderTrustly extends ConfigboxPaymentProvider {

	const API_TEST = 'https://test.trustly.com/api/1';
	const API_LIVE = 'https://api.trustly.com/api/1';

	public function getKey() {
		return 'trustly';
	}

	public function getTitle() {
		return 'Trustly';
	}

	public function getFlow($settings) {
		return ConfigboxPaymentFlow::REDIRECT;
	}

	public function getConfigFields() {
		return array(
			$this->productInfoField('PAYMENTS_TRUSTLY_PRODUCT'),
			array('name' => 'username', 'type' => 'text', 'label' => KText::_('PAYMENTS_TRUSTLY_USERNAME'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_TRUSTLY_USERNAME_HELP')),
			array('name' => 'password', 'type' => 'secret', 'label' => KText::_('PAYMENTS_TRUSTLY_PASSWORD'),
				'helpText' => KText::_('PAYMENTS_PAIRED_WITH_USERNAME')),
			array('name' => 'merchant_private_key', 'type' => 'secret', 'label' => KText::_('PAYMENTS_TRUSTLY_PRIVATE_KEY'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_TRUSTLY_PRIVATE_KEY_HELP')),
			array('name' => 'trustly_public_key', 'type' => 'secret', 'label' => KText::_('PAYMENTS_TRUSTLY_PUBLIC_KEY'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_TRUSTLY_PUBLIC_KEY_HELP')),
			array('name' => 'test_mode', 'type' => 'toggle', 'label' => KText::_('Test mode'), 'default' => '1',
				'helpText' => KText::_('PAYMENTS_TEST_MODE_HELP')),
		);
	}

	public function isConfigured($settings) {
		return trim((string) $settings->get('username', '')) !== ''
			&& trim((string) $settings->get('merchant_private_key', '')) !== ''
			&& trim((string) $settings->get('trustly_public_key', '')) !== '';
	}

	public function supportsWebhook() {
		return true;
	}

	public function begin(ConfigboxPaymentContext $ctx) {

		$s = $ctx->settings;
		$endUserId = $ctx->customerEmail !== '' ? $ctx->customerEmail : ('order-'.$ctx->orderId);
		$messageId = 'cbx-'.$ctx->paymentId.'-'.time();

		$data = array(
			'Username' => (string) $s->get('username'),
			'Password' => (string) $s->get('password'),
			'NotificationURL' => $ctx->webhookUrl,
			'EndUserID' => $endUserId,
			'MessageID' => $messageId,
			'Attributes' => array(
				'Amount' => number_format(ConfigboxPaymentUrls::toMajor($ctx->amountMinor, $ctx->currency), 2, '.', ''),
				'Currency' => $ctx->currency,
				'SuccessURL' => $ctx->returnUrl,
				'FailURL' => $ctx->cancelUrl,
				'Locale' => str_replace('-', '_', $ctx->languageTag),
				'ShopperStatement' => $ctx->orderNumber,
			),
		);

		$response = $this->call('Deposit', $data, $s);

		if ($response === false || empty($response['result']['data']['url'])) {
			return ConfigboxPaymentStep::fail(KText::_('PAYMENTS_START_FAILED'),
				array('api' => 'Deposit', 'response' => $response));
		}

		return ConfigboxPaymentStep::redirect(
			$response['result']['data']['url'],
			(string) $response['result']['data']['orderid'],
			array('orderid' => $response['result']['data']['orderid']));

	}

	/**
	 * Trustly notifications: JSON-RPC over the webhook URL, RSA-SHA256 signed with THEIR key.
	 * `credit` is the settlement; `pending`/`cancel` map to pending/canceled; everything is
	 * answered with a merchant-signed OK envelope (the ackBody) or Trustly redelivers.
	 */
	public function handleWebhook($rawBody, $headers, $settings) {

		$envelope = json_decode($rawBody, true);
		$method = (string) ($envelope['method'] ?? '');
		$data = $envelope['params']['data'] ?? array();
		$signature = (string) ($envelope['params']['signature'] ?? '');
		$uuid = (string) ($envelope['params']['uuid'] ?? '');

		if ($method === '' || $uuid === '') {
			return ConfigboxPaymentWebhookResult::refused('not a Trustly notification envelope');
		}

		$plaintext = $method.$uuid.self::serialize($data);
		$publicKey = openssl_pkey_get_public((string) $settings->get('trustly_public_key', ''));

		if ($publicKey === false
			|| openssl_verify($plaintext, base64_decode($signature), $publicKey, OPENSSL_ALGO_SHA256) !== 1) {
			return ConfigboxPaymentWebhookResult::refused('Trustly RSA signature verification failed');
		}

		$ack = $this->buildAck($method, $uuid, $settings);
		$orderRef = (string) ($data['orderid'] ?? '');

		switch ($method) {
			case 'credit':
				$outcome = ConfigboxPaymentOutcome::report(ConfigboxPaymentState::SETTLED, $orderRef,
					ConfigboxPaymentUrls::toMinorUnits((float) ($data['amount'] ?? 0), (string) ($data['currency'] ?? '')),
					(string) ($data['currency'] ?? ''), 'Trustly credit', $data);
				break;
			case 'cancel':
				$outcome = ConfigboxPaymentOutcome::report(ConfigboxPaymentState::CANCELED, $orderRef, null, '', 'Trustly cancel', $data);
				break;
			case 'pending':
			default:
				$outcome = ConfigboxPaymentOutcome::report(ConfigboxPaymentState::PENDING, $orderRef, null, '', 'Trustly '.$method, $data);
				break;
		}

		return ConfigboxPaymentWebhookResult::resolved($orderRef, 'trustly:'.$uuid, $outcome, $ack, $data);

	}

	/** Trustly's canonical serialization: keys sorted, key.value concatenated, arrays recursed. */
	public static function serialize($data) {
		if (is_array($data) == false) {
			return (string) $data;
		}
		ksort($data);
		$out = '';
		foreach ($data as $key => $value) {
			$out .= is_int($key) ? self::serialize($value) : $key.self::serialize($value);
		}
		return $out;
	}

	protected function buildAck($method, $uuid, $settings) {

		$data = array('status' => 'OK');
		$plaintext = $method.$uuid.self::serialize($data);
		$signature = '';

		$privateKey = openssl_pkey_get_private((string) $settings->get('merchant_private_key', ''));
		if ($privateKey !== false) {
			openssl_sign($plaintext, $raw, $privateKey, OPENSSL_ALGO_SHA256);
			$signature = base64_encode($raw);
		}

		return json_encode(array(
			'version' => '1.1',
			'result' => array('method' => $method, 'uuid' => $uuid, 'data' => $data, 'signature' => $signature),
		));

	}

	protected function call($method, $data, $settings) {

		$uuid = sprintf('%08x-%04x-%04x-%04x-%012x', mt_rand(), mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand());
		$plaintext = $method.$uuid.self::serialize($data);

		$privateKey = openssl_pkey_get_private((string) $settings->get('merchant_private_key', ''));
		if ($privateKey === false) {
			KLog::log('Trustly: merchant private key does not parse', 'error', '', 'payments');
			return false;
		}
		openssl_sign($plaintext, $raw, $privateKey, OPENSSL_ALGO_SHA256);

		$body = json_encode(array(
			'method' => $method,
			'params' => array('Data' => $data, 'UUID' => $uuid, 'Signature' => base64_encode($raw)),
			'version' => '1.1',
		));

		$endpoint = ((int) $settings->get('test_mode', 1) === 1) ? self::API_TEST : self::API_LIVE;
		$ch = curl_init($endpoint);
		curl_setopt_array($ch, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 25,
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => $body,
			CURLOPT_HTTPHEADER => array('Content-Type: application/json'),
		));
		$answer = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		curl_close($ch);

		if ($answer === false || $code >= 400) {
			KLog::log('Trustly API '.$method.' answered '.$code.': '.substr((string) $answer, 0, 500), 'error', '', 'payments');
			return false;
		}
		return json_decode($answer, true);

	}

}
