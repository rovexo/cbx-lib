<?php
defined('CB_VALID_ENTRY') or die();

/**
 * PostFinance Checkout — Switzerland's house solution (PostFinance Card, TWINT, e-finance, cards),
 * on the wallee-built platform behind checkout.postfinance.ch. The customer pays on their hosted
 * payment page (F1); which methods appear is space configuration, not shop code.
 *
 * AUTH IS THE INTERESTING PART: every call carries an HMAC-SHA512 MAC over
 * `version|userId|timestamp|METHOD|path-with-query`, keyed with the application user's base64 key —
 * no session, no OAuth, replay-bounded by the timestamp. Credentials are a SPACE id, an application
 * USER id and that user's authentication key, all from the Checkout back office (a TEST space is
 * part of every account, which is also the "test mode": there is no sandbox flag, you point at the
 * test space's id).
 *
 * Settlement: return + poll both read the transaction (states AUTHORIZED → COMPLETED → FULFILL);
 * the webhook (configure the URL in the space, entity "Transaction") is authenticated by FETCH-BACK
 * like Mollie's — the payload only names the transaction id, the facts come from the API with our
 * credentials, so there is nothing a forger can inject.
 *
 * @see docs/technical/com_configbox_payments.md §3 (F1), §13
 */
class ConfigboxPaymentProviderPostfinance extends ConfigboxPaymentProvider {

	const API = 'https://checkout.postfinance.ch:443/api';

	public function getKey() {
		return 'postfinance';
	}

	public function getTitle() {
		return 'PostFinance Checkout';
	}

	public function getFlow($settings) {
		return ConfigboxPaymentFlow::REDIRECT;
	}

	public function getConfigFields() {
		return array(
			$this->productInfoField('PAYMENTS_PF_PRODUCT'),
			array('name' => 'space_id', 'type' => 'text', 'label' => KText::_('PAYMENTS_PF_SPACE_ID'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_PF_SPACE_ID_HELP')),
			array('name' => 'user_id', 'type' => 'text', 'label' => KText::_('PAYMENTS_PF_USER_ID'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_PF_USER_ID_HELP')),
			array('name' => 'api_secret', 'type' => 'secret', 'label' => KText::_('PAYMENTS_PF_API_SECRET'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_PF_API_SECRET_HELP')),
			array('name' => 'test_mode', 'type' => 'select', 'label' => KText::_('PAYMENTS_TEST_MODE'), 'default' => '1',
				'choices' => array('1' => KText::_('PAYMENTS_PF_MODE_TEST_SPACE'), '0' => KText::_('Live')),
				'helpText' => KText::_('PAYMENTS_PF_MODE_HELP')),
			$this->webhookUrlInfoField(),
		);
	}

	public function isConfigured($settings) {
		return trim((string) $settings->get('space_id', '')) !== ''
			&& trim((string) $settings->get('user_id', '')) !== ''
			&& trim((string) $settings->get('api_secret', '')) !== '';
	}

	public function getConfigurationProblem($settings) {
		if ($this->isConfigured($settings) == false) {
			return KText::_('PAYMENTS_PF_PROBLEM_CREDENTIALS');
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

		$spaceId = trim((string) $ctx->settings->get('space_id', ''));

		$transaction = self::api($ctx->settings, 'POST', '/transaction/create?spaceId='.rawurlencode($spaceId), array(
			'lineItems' => array(array(
				'name' => KText::sprintf('PAYMENTS_ORDER_LINE_NAME', $ctx->orderNumber),
				'uniqueId' => 'order-'.$ctx->orderNumber,
				'quantity' => 1,
				'amountIncludingTax' => ConfigboxPaymentUrls::toMajorString($ctx->amountMinor, $ctx->currency),
				'type' => 'PRODUCT',
			)),
			'currency' => $ctx->currency,
			'merchantReference' => $ctx->orderNumber,
			'customerEmailAddress' => $ctx->customerEmail,
			'language' => str_replace('_', '-', $ctx->languageTag),
			'successUrl' => $ctx->returnUrl,
			'failedUrl' => $ctx->cancelUrl,
			'autoConfirmationEnabled' => true,
		));

		if ($transaction === false || empty($transaction['id'])) {
			return ConfigboxPaymentStep::fail(KText::_('PAYMENTS_START_FAILED'),
				array('api' => 'transaction/create', 'response' => $transaction));
		}

		$pageUrl = self::api($ctx->settings, 'GET',
			'/transaction-payment-page/payment-page-url?spaceId='.rawurlencode($spaceId).'&id='.(int) $transaction['id'], null);

		// This endpoint answers the URL as a bare JSON string.
		if (!is_string($pageUrl) || strpos($pageUrl, 'http') !== 0) {
			return ConfigboxPaymentStep::fail(KText::_('PAYMENTS_START_FAILED'),
				array('api' => 'payment-page-url', 'response' => $pageUrl));
		}

		return ConfigboxPaymentStep::redirect($pageUrl, (string) $transaction['id'],
			array('transaction' => $transaction['id'], 'state' => isset($transaction['state']) ? $transaction['state'] : ''));

	}

	public function verifyReturn(ConfigboxPaymentContext $ctx, $request) {

		$payment = ConfigboxPaymentService::getPayment($ctx->paymentId);
		if ((string) $payment->provider_ref === '') {
			return ConfigboxPaymentOutcome::none('No PostFinance transaction on the payment yet');
		}
		return self::outcomeFromFetch($ctx->settings, (string) $payment->provider_ref);

	}

	public function handleWebhook($rawBody, $headers, $settings) {

		// The webhook payload names the entity; the FACTS come from the fetch-back with our
		// credentials (the Mollie model - possession of the API secret at verification time is
		// the authentication; a forged id fetches nothing we would act on).
		$event = json_decode((string) $rawBody, true);
		if (!is_array($event) || empty($event['entityId'])) {
			return ConfigboxPaymentWebhookResult::refused('payload lacks an entityId');
		}
		if (isset($event['listenerEntityTechnicalName']) && $event['listenerEntityTechnicalName'] !== 'Transaction') {
			return ConfigboxPaymentWebhookResult::ignored('not a Transaction event');
		}

		$transactionId = (string) (int) $event['entityId'];
		$outcome = self::outcomeFromFetch($settings, $transactionId);

		if ($outcome->state === '' && $outcome->providerRef === '') {
			return ConfigboxPaymentWebhookResult::ignored('transaction did not resolve at PostFinance');
		}

		$eventId = isset($event['eventId']) ? (string) $event['eventId'] : $transactionId.':'.$outcome->state;

		return ConfigboxPaymentWebhookResult::resolved($transactionId, 'postfinance:'.$eventId, $outcome);

	}

	public function poll($payment, $settings) {

		if ((string) $payment->provider_ref === '') {
			return ConfigboxPaymentOutcome::none('No PostFinance transaction on the payment');
		}
		return self::outcomeFromFetch($settings, (string) $payment->provider_ref);

	}

	/** Fetch the transaction and translate its state vocabulary - the single fact-finder. */
	protected static function outcomeFromFetch($settings, $transactionId) {

		$spaceId = trim((string) $settings->get('space_id', ''));
		$transaction = self::api($settings, 'GET',
			'/transaction/read?spaceId='.rawurlencode($spaceId).'&id='.(int) $transactionId, null);

		if ($transaction === false || empty($transaction['state'])) {
			return ConfigboxPaymentOutcome::none('PostFinance transaction fetch failed');
		}

		$state = (string) $transaction['state'];
		$currency = isset($transaction['currency']) ? (string) $transaction['currency'] : '';
		$amountMinor = isset($transaction['authorizationAmount']) && $currency !== ''
			? ConfigboxPaymentUrls::toMinorUnits((string) $transaction['authorizationAmount'], $currency)
			: null;

		// COMPLETED = captured, FULFILL = paid-and-deliverable; both mean the money is committed.
		if (in_array($state, array('COMPLETED', 'FULFILL'), true)) {
			return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::SETTLED, $transactionId,
				$amountMinor, $currency, 'PostFinance state: '.$state, array('state' => $state));
		}
		if (in_array($state, array('FAILED', 'DECLINE', 'VOIDED'), true)) {
			return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::FAILED, $transactionId,
				null, '', 'PostFinance state: '.$state, array('state' => $state));
		}

		// PENDING/CONFIRMED/PROCESSING/AUTHORIZED - in flight.
		return ConfigboxPaymentOutcome::none('PostFinance state: '.$state);

	}

	/**
	 * One HTTP call with the platform's MAC scheme: HMAC-SHA512 over
	 * `1|userId|timestamp|METHOD|path` keyed with the base64-decoded application user key.
	 */
	protected static function api($settings, $method, $pathWithQuery, $params) {

		$userId = trim((string) $settings->get('user_id', ''));
		$secret = trim((string) $settings->get('api_secret', ''));
		$timestamp = (string) time();
		$path = '/api'.$pathWithQuery;

		$macBase = '1|'.$userId.'|'.$timestamp.'|'.$method.'|'.$path;
		$mac = base64_encode(hash_hmac('sha512', $macBase, base64_decode($secret), true));

		$ch = curl_init(self::API.$pathWithQuery);
		$options = array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 20,
			CURLOPT_CUSTOMREQUEST => $method,
			CURLOPT_HTTPHEADER => array(
				'Content-Type: application/json;charset=utf-8',
				'x-mac-version: 1',
				'x-mac-userid: '.$userId,
				'x-mac-timestamp: '.$timestamp,
				'x-mac-value: '.$mac,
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
			KLog::log('PostFinance API '.$method.' '.$pathWithQuery.' answered '.$code.': '.substr((string) $body, 0, 500), 'error', '', 'payments');
			return false;
		}
		return json_decode($body, true);

	}

}
