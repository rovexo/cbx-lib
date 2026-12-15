<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Saferpay (Worldline) — the incumbent gateway across France, Germany, Switzerland and Benelux,
 * through its Payment Page (F1): PaymentPage/Initialize answers a RedirectUrl plus a TOKEN, the
 * customer pays on Worldline's page, and the return is verified server-to-server with
 * PaymentPage/Assert(Token) — the token, not the query string, is the truth. An authorized
 * transaction is then CAPTURED at return (Transaction/Capture), so this is authorize+capture-on-
 * return; a customer who never returns is caught by the poll running the same Assert.
 *
 * Credentials: CustomerId + TerminalId (Saferpay Backoffice), and a JSON API user (basic auth
 * username/password). The SANDBOX at test.saferpay.com is self-serve.
 *
 * @see docs/technical/com_configbox_payments.md §3 (F1), §13
 */
class ConfigboxPaymentProviderSaferpay extends ConfigboxPaymentProvider {

	const SPEC_VERSION = '1.35';

	public function getKey() {
		return 'saferpay';
	}

	public function getTitle() {
		return 'Saferpay (Worldline)';
	}

	public function getFlow($settings) {
		return ConfigboxPaymentFlow::REDIRECT;
	}

	public function getConfigFields() {
		return array(
			$this->productInfoField('PAYMENTS_SFP_PRODUCT'),
			array('name' => 'customer_id', 'type' => 'text', 'label' => KText::_('PAYMENTS_SFP_CUSTOMER_ID'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_SFP_CUSTOMER_ID_HELP')),
			array('name' => 'terminal_id', 'type' => 'text', 'label' => KText::_('PAYMENTS_SFP_TERMINAL_ID'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_SFP_TERMINAL_ID_HELP')),
			array('name' => 'api_username', 'type' => 'text', 'label' => KText::_('PAYMENTS_SFP_API_USERNAME'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_SFP_API_USERNAME_HELP')),
			array('name' => 'api_password', 'type' => 'secret', 'label' => KText::_('PAYMENTS_SFP_API_PASSWORD'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_PAIRED_WITH_USERNAME')),
			array('name' => 'test_mode', 'type' => 'select', 'label' => KText::_('PAYMENTS_TEST_MODE'), 'default' => '1',
				'choices' => array('1' => KText::_('PAYMENTS_SFP_MODE_SANDBOX'), '0' => KText::_('Live')),
				'helpText' => KText::_('PAYMENTS_TEST_MODE_HELP')),
		);
	}

	public function isConfigured($settings) {
		return trim((string) $settings->get('customer_id', '')) !== ''
			&& trim((string) $settings->get('terminal_id', '')) !== ''
			&& trim((string) $settings->get('api_username', '')) !== ''
			&& trim((string) $settings->get('api_password', '')) !== '';
	}

	public function getConfigurationProblem($settings) {
		if ($this->isConfigured($settings) == false) {
			return KText::_('PAYMENTS_SFP_PROBLEM_CREDENTIALS');
		}
		return '';
	}

	public function supportsPolling() {
		return true;
	}

	protected static function apiBase($settings) {
		return ((int) $settings->get('test_mode', 1) === 1)
			? 'https://test.saferpay.com/api'
			: 'https://www.saferpay.com/api';
	}

	protected function requestHeader($settings) {
		return array(
			'SpecVersion' => self::SPEC_VERSION,
			'CustomerId' => trim((string) $settings->get('customer_id', '')),
			'RequestId' => bin2hex(random_bytes(8)),
			'RetryIndicator' => 0,
		);
	}

	public function begin(ConfigboxPaymentContext $ctx) {

		$response = self::api($ctx->settings, '/Payment/v1/PaymentPage/Initialize', array(
			'RequestHeader' => $this->requestHeader($ctx->settings),
			'TerminalId' => trim((string) $ctx->settings->get('terminal_id', '')),
			'Payment' => array(
				'Amount' => array('Value' => (string) $ctx->amountMinor, 'CurrencyCode' => $ctx->currency),
				'OrderId' => $ctx->orderNumber,
				'Description' => KText::sprintf('PAYMENTS_ORDER_LINE_NAME', $ctx->orderNumber),
			),
			'ReturnUrl' => array('Url' => $ctx->returnUrl),
		));

		if ($response === false || empty($response['Token']) || empty($response['RedirectUrl'])) {
			return ConfigboxPaymentStep::fail(KText::_('PAYMENTS_START_FAILED'),
				array('api' => 'PaymentPage/Initialize', 'response' => $response));
		}

		// The TOKEN is the reference everything verifies through - Saferpay's transaction id only
		// exists after Assert succeeds.
		return ConfigboxPaymentStep::redirect($response['RedirectUrl'], (string) $response['Token'],
			array('expiration' => isset($response['Expiration']) ? $response['Expiration'] : ''));

	}

	public function verifyReturn(ConfigboxPaymentContext $ctx, $request) {

		$payment = ConfigboxPaymentService::getPayment($ctx->paymentId);
		return self::assertAndCapture($ctx->settings, (string) $payment->provider_ref, $this);

	}

	public function poll($payment, $settings) {

		if ((string) $payment->provider_ref === '') {
			return ConfigboxPaymentOutcome::none('No Saferpay token on the payment');
		}
		return self::assertAndCapture($settings, (string) $payment->provider_ref, $this);

	}

	/**
	 * Assert the payment page token, capture when authorized - the shared fact-finder. Assert on a
	 * token the customer abandoned answers an error, which reads as "nothing learned" until the
	 * token expires.
	 */
	protected static function assertAndCapture($settings, $token, $self) {

		if ($token === '') {
			return ConfigboxPaymentOutcome::none('No Saferpay token');
		}

		$assert = self::api($settings, '/Payment/v1/PaymentPage/Assert', array(
			'RequestHeader' => $self->requestHeader($settings),
			'Token' => $token,
		));

		if ($assert === false || empty($assert['Transaction']['Status'])) {
			return ConfigboxPaymentOutcome::none('Saferpay assert not decisive (customer may not have paid yet)');
		}

		$transaction = $assert['Transaction'];
		$status = (string) $transaction['Status'];
		$transactionId = isset($transaction['Id']) ? (string) $transaction['Id'] : $token;
		$amountMinor = isset($transaction['Amount']['Value']) ? (int) $transaction['Amount']['Value'] : null;
		$currency = isset($transaction['Amount']['CurrencyCode']) ? (string) $transaction['Amount']['CurrencyCode'] : '';

		if ($status === 'CAPTURED') {
			return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::SETTLED, $transactionId,
				$amountMinor, $currency, 'Saferpay transaction captured', array('status' => $status));
		}

		if ($status === 'AUTHORIZED') {
			// Complete the money movement now - authorize-only would sit until it expires.
			$capture = self::api($settings, '/Payment/v1/Transaction/Capture', array(
				'RequestHeader' => $self->requestHeader($settings),
				'TransactionReference' => array('TransactionId' => $transactionId),
			));
			if (is_array($capture) && isset($capture['Status']) && $capture['Status'] === 'CAPTURED') {
				return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::SETTLED, $transactionId,
					$amountMinor, $currency, 'Saferpay authorized and captured', array('capture' => $capture['Status']));
			}
			return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::PENDING, $transactionId,
				null, '', 'Saferpay authorized; capture not confirmed yet', array('capture' => $capture));
		}

		return ConfigboxPaymentOutcome::none('Saferpay status: '.$status);

	}

	protected static function api($settings, $path, $params) {

		$auth = trim((string) $settings->get('api_username', '')).':'.trim((string) $settings->get('api_password', ''));

		$ch = curl_init(self::apiBase($settings).$path);
		curl_setopt_array($ch, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 20,
			CURLOPT_POST => true,
			CURLOPT_USERPWD => $auth,
			CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Accept: application/json'),
			CURLOPT_POSTFIELDS => json_encode($params),
		));
		$body = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		curl_close($ch);

		if ($body === false || $code >= 400) {
			KLog::log('Saferpay API '.$path.' answered '.$code.': '.substr((string) $body, 0, 500), 'error', '', 'payments');
			return false;
		}
		return json_decode($body, true);

	}

}
