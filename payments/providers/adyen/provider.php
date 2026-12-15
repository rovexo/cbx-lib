<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Adyen — Europe's volume leader, through HOSTED CHECKOUT: one Sessions call, redirect to the URL
 * Adyen answers with, no Drop-in and no Components library in the shop (F1, SAQ A). Which methods
 * the hosted page offers is Adyen-side configuration per merchant account.
 *
 * The return carries `sessionId` + `sessionResult`, and the SESSION RESULT endpoint turns that
 * into a status server-to-server — that is verifyReturn's truth, not the query string itself.
 * The WEBHOOK (standard webhooks, HMAC-SHA256 in each NotificationRequestItem, key from the
 * Customer Area) is the authoritative settler; polling re-reads the session result.
 *
 * Credentials: API key + merchant account (Customer Area → Developers → API credentials), the
 * HMAC key from the webhook configuration, and the API URL PREFIX for live (live endpoints are
 * per-company, `{prefix}-checkout-live.adyenpayments.com`; test is a fixed host).
 *
 * @see docs/technical/com_configbox_payments.md §3 (F1), §13
 */
class ConfigboxPaymentProviderAdyen extends ConfigboxPaymentProvider {

	const API_VERSION = 'v71';

	public function getKey() {
		return 'adyen';
	}

	public function getTitle() {
		return 'Adyen';
	}

	public function getFlow($settings) {
		return ConfigboxPaymentFlow::REDIRECT;
	}

	public function getConfigFields() {
		return array(
			$this->productInfoField('PAYMENTS_ADYEN_PRODUCT'),
			array('name' => 'api_key', 'type' => 'secret', 'label' => KText::_('PAYMENTS_ADYEN_API_KEY'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_ADYEN_API_KEY_HELP')),
			array('name' => 'merchant_account', 'type' => 'text', 'label' => KText::_('PAYMENTS_ADYEN_MERCHANT'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_ADYEN_MERCHANT_HELP')),
			array('name' => 'hmac_key', 'type' => 'secret', 'label' => KText::_('PAYMENTS_ADYEN_HMAC'),
				'helpText' => KText::_('PAYMENTS_ADYEN_HMAC_HELP')),
			array('name' => 'live_prefix', 'type' => 'text', 'label' => KText::_('PAYMENTS_ADYEN_LIVE_PREFIX'),
				'helpText' => KText::_('PAYMENTS_ADYEN_LIVE_PREFIX_HELP')),
			array('name' => 'test_mode', 'type' => 'select', 'label' => KText::_('PAYMENTS_TEST_MODE'), 'default' => '1',
				'choices' => array('1' => KText::_('Test'), '0' => KText::_('Live')),
				'helpText' => KText::_('PAYMENTS_TEST_MODE_HELP')),
			$this->webhookUrlInfoField(),
		);
	}

	public function isConfigured($settings) {
		if (trim((string) $settings->get('api_key', '')) === '' || trim((string) $settings->get('merchant_account', '')) === '') {
			return false;
		}
		// Live needs the per-company URL prefix - a live method without one cannot reach the API.
		if ((int) $settings->get('test_mode', 1) !== 1 && trim((string) $settings->get('live_prefix', '')) === '') {
			return false;
		}
		return true;
	}

	public function getConfigurationProblem($settings) {
		if (trim((string) $settings->get('api_key', '')) === '' || trim((string) $settings->get('merchant_account', '')) === '') {
			return KText::_('PAYMENTS_ADYEN_PROBLEM_CREDENTIALS');
		}
		if ((int) $settings->get('test_mode', 1) !== 1 && trim((string) $settings->get('live_prefix', '')) === '') {
			return KText::_('PAYMENTS_ADYEN_PROBLEM_PREFIX');
		}
		if (trim((string) $settings->get('hmac_key', '')) === '') {
			return KText::_('PAYMENTS_ADYEN_PROBLEM_HMAC');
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
		if ((int) $settings->get('test_mode', 1) === 1) {
			return 'https://checkout-test.adyen.com/'.self::API_VERSION;
		}
		return 'https://'.trim((string) $settings->get('live_prefix', '')).'-checkout-live.adyenpayments.com/checkout/'.self::API_VERSION;
	}

	public function begin(ConfigboxPaymentContext $ctx) {

		$session = self::api($ctx->settings, 'POST', '/sessions', array(
			'merchantAccount' => trim((string) $ctx->settings->get('merchant_account', '')),
			'amount' => array('currency' => $ctx->currency, 'value' => (int) $ctx->amountMinor),
			'reference' => $ctx->orderNumber,
			'returnUrl' => $ctx->returnUrl,
			'countryCode' => ($ctx->billingCountryCode !== '') ? $ctx->billingCountryCode : null,
			'shopperEmail' => $ctx->customerEmail !== '' ? $ctx->customerEmail : null,
			'shopperLocale' => str_replace('-', '_', $ctx->languageTag),
			'mode' => 'hosted',
		));

		if ($session === false || empty($session['id']) || empty($session['url'])) {
			return ConfigboxPaymentStep::fail(KText::_('PAYMENTS_START_FAILED'), array('api' => 'sessions', 'response' => $session));
		}

		return ConfigboxPaymentStep::redirect($session['url'], (string) $session['id'],
			array('session' => $session['id']));

	}

	public function verifyReturn(ConfigboxPaymentContext $ctx, $request) {

		$payment = ConfigboxPaymentService::getPayment($ctx->paymentId);
		$sessionId = (string) $payment->provider_ref;
		$sessionResult = isset($request['sessionResult']) ? trim((string) $request['sessionResult']) : '';

		if ($sessionId === '' || $sessionResult === '') {
			return ConfigboxPaymentOutcome::none('Adyen return without session result');
		}
		return self::outcomeFromSessionResult($ctx->settings, $sessionId, $sessionResult);

	}

	public function handleWebhook($rawBody, $headers, $settings) {

		$hmacKey = trim((string) $settings->get('hmac_key', ''));
		if ($hmacKey === '') {
			return ConfigboxPaymentWebhookResult::refused('no HMAC key configured');
		}

		$payload = json_decode((string) $rawBody, true);
		if (!is_array($payload) || empty($payload['notificationItems'][0]['NotificationRequestItem'])) {
			return ConfigboxPaymentWebhookResult::refused('payload is not an Adyen notification');
		}

		// One item per delivery in practice; the first decides. The HMAC covers the item's
		// canonical fields joined by colons, keyed with the HEX-decoded key from the Customer Area.
		$item = $payload['notificationItems'][0]['NotificationRequestItem'];

		$signBase = implode(':', array(
			isset($item['pspReference']) ? $item['pspReference'] : '',
			isset($item['originalReference']) ? $item['originalReference'] : '',
			isset($item['merchantAccountCode']) ? $item['merchantAccountCode'] : '',
			isset($item['merchantReference']) ? $item['merchantReference'] : '',
			isset($item['amount']['value']) ? $item['amount']['value'] : '',
			isset($item['amount']['currency']) ? $item['amount']['currency'] : '',
			isset($item['eventCode']) ? $item['eventCode'] : '',
			isset($item['success']) ? $item['success'] : '',
		));
		$expected = base64_encode(hash_hmac('sha256', $signBase, pack('H*', $hmacKey), true));
		$given = isset($item['additionalData']['hmacSignature']) ? (string) $item['additionalData']['hmacSignature'] : '';

		if ($given === '' || !hash_equals($expected, $given)) {
			return ConfigboxPaymentWebhookResult::refused('hmacSignature missing or wrong');
		}

		if (!isset($item['eventCode']) || $item['eventCode'] !== 'AUTHORISATION') {
			// Refunds/chargebacks/etc are v2 territory; ack so Adyen stops redelivering.
			return ConfigboxPaymentWebhookResult::ignored('event '.(isset($item['eventCode']) ? $item['eventCode'] : '?').' not handled');
		}

		$merchantReference = (string) $item['merchantReference'];   // our order id
		$pspReference = (string) $item['pspReference'];
		$success = (isset($item['success']) && $item['success'] === 'true');

		$outcome = $success
			? ConfigboxPaymentOutcome::report(ConfigboxPaymentState::SETTLED, $pspReference,
				(int) $item['amount']['value'], (string) $item['amount']['currency'], 'Adyen AUTHORISATION success', $item)
			: ConfigboxPaymentOutcome::report(ConfigboxPaymentState::FAILED, $pspReference,
				null, '', 'Adyen AUTHORISATION failed: '.(isset($item['reason']) ? $item['reason'] : ''), $item);

		// The webhook names Adyen's psp reference, our row carries the SESSION id - resolve through
		// the merchant reference (= order id), the same invoice-keyed pattern as Authorize.net.
		$result = ConfigboxPaymentWebhookResult::resolved($pspReference, 'adyen:'.$pspReference.':'.$item['eventCode'], $outcome,
			'[accepted]');
		if (ctype_digit($merchantReference)) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery(
				"SELECT `id` FROM `#__configbox_payments` WHERE `order_id` = :oid AND `provider` = 'adyen' ORDER BY `id` DESC LIMIT 1",
				array('oid' => (int) $merchantReference));
			$result->paymentId = (int) $db->loadResult();
		}
		return $result;

	}

	public function poll($payment, $settings) {

		// Session results need the sessionResult token from the return; a poll without it can only
		// learn something once the webhook stored a psp reference. Nothing decisive to fetch here.
		return ConfigboxPaymentOutcome::none('Adyen settles via return or webhook');

	}

	protected static function outcomeFromSessionResult($settings, $sessionId, $sessionResult) {

		$result = self::api($settings, 'GET',
			'/sessions/'.rawurlencode($sessionId).'?sessionResult='.rawurlencode($sessionResult), null);

		if ($result === false || empty($result['status'])) {
			return ConfigboxPaymentOutcome::none('Adyen session result fetch failed');
		}

		switch ((string) $result['status']) {
			case 'completed':
				return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::SETTLED, $sessionId,
					null, '', 'Adyen session completed', $result);
			case 'refused':
				return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::FAILED, $sessionId,
					null, '', 'Adyen session refused', $result);
			case 'canceled':
				return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::CANCELED, $sessionId,
					null, '', 'Customer canceled at Adyen', $result);
			case 'expired':
				return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::EXPIRED, $sessionId,
					null, '', 'Adyen session expired', $result);
			default:
				return ConfigboxPaymentOutcome::none('Adyen session status: '.$result['status']);
		}

	}

	protected static function api($settings, $method, $path, $params) {

		$ch = curl_init(self::apiBase($settings).$path);
		$options = array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 20,
			CURLOPT_CUSTOMREQUEST => $method,
			CURLOPT_HTTPHEADER => array(
				'Content-Type: application/json',
				'X-API-Key: '.trim((string) $settings->get('api_key', '')),
			),
		);
		if ($method === 'POST') {
			// Adyen refuses nulls in some fields - strip them rather than special-casing callers.
			$options[CURLOPT_POSTFIELDS] = json_encode(array_filter($params, function ($v) { return $v !== null; }));
		}
		curl_setopt_array($ch, $options);
		$body = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		curl_close($ch);

		if ($body === false || $code >= 400) {
			KLog::log('Adyen API '.$method.' '.$path.' answered '.$code.': '.substr((string) $body, 0, 500), 'error', '', 'payments');
			return false;
		}
		return json_decode($body, true);

	}

}
