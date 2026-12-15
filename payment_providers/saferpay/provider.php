<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderSaferpay - AI agents' delegated payments through Worldline Saferpay's JSON API
 * (agent-only).
 *
 *   Google Pay      PaymentMeans.GooglePay.PaymentToken (the token unchanged); handler gateway
 *                   "worldlinesaferpay", gatewayMerchantId = the terminal id.
 *   Network token   PaymentMeans.SchemeToken {Number, ExpMonth, ExpYear, AuthValue (TAVV, 28 characters),
 *                   Eci, TokenType} - MDES/VTS only with Worldline acquiring: an option.
 *
 * Transaction/AuthorizeDirect then Transaction/Capture - server to server, without 3-D Secure (an
 * issuer that insists declines; Google Pay CRYPTOGRAM_3DS carries its own liability shift). Refund:
 * Transaction/Refund on the capture, then its capture.
 *
 * @see docs.saferpay.com/home/integration-guide/payment-methods/google-pay, saferpay.github.io/jsonapi
 */
class Commerce2ProviderSaferpay extends Commerce2DelegatedProviderBase {

	const SPEC_VERSION = '1.40';

	public function getKey() {
		return 'saferpay';
	}

	public function getTitle() {
		return KText::_('AGENTPAY_SAFERPAY_TITLE', 'Saferpay (AI agents)');
	}

	protected function getFields() {
		return array(
			'customer_id'    => array('label' => array('AGENTPAY_FIELD_CUSTOMER_ID', 'Customer ID'), 'required' => true),
			'terminal_id'    => array('label' => array('AGENTPAY_FIELD_TERMINAL_ID', 'Terminal ID'), 'required' => true),
			'api_user'       => array('label' => array('AGENTPAY_FIELD_API_USER', 'JSON API user'), 'required' => true),
			'api_password'   => array('secret' => true, 'label' => array('AGENTPAY_FIELD_API_PASSWORD', 'JSON API password'), 'required' => true),
			'network_tokens' => array('label' => array('AGENTPAY_FIELD_NETWORK_TOKENS', 'Card network agent tokens'), 'type' => 'select', 'default' => '0',
				'choices' => array('0' => KText::_('AGENTPAY_NO', 'Not enabled'), '1' => KText::_('AGENTPAY_ENABLED_AT_PSP', 'Enabled for this account by the provider')),
				'help' => array('AGENTPAY_FIELD_NETWORK_TOKENS_HELP', 'Charging network tokens with their cryptogram must be enabled by the provider for your account.')),
		);
	}

	public function getDelegatedCredentialTypes($settings) {
		if (!$this->isConfigured($settings)) {
			return array();
		}
		$types = array(Commerce2DelegatedCredential::TYPE_GOOGLE_PAY);
		if ((string) $settings->get('network_tokens', '0') === '1') {
			$types[] = Commerce2DelegatedCredential::TYPE_NETWORK_TOKEN;
		}
		return $types;
	}

	public function getDelegatedHandlerConfig($type, $settings) {
		if ($type === Commerce2DelegatedCredential::TYPE_GOOGLE_PAY) {
			return array('gateway' => 'worldlinesaferpay', 'gateway_merchant_id' => trim((string) $settings->get('terminal_id', '')));
		}
		return array('psp' => 'saferpay');
	}

	public function chargeDelegatedCredential(Commerce2PaymentContext $ctx, Commerce2DelegatedCredential $credential) {

		if ($credential->type === Commerce2DelegatedCredential::TYPE_GOOGLE_PAY) {
			$means = array('GooglePay' => array('PaymentToken' => $credential->token));
		}
		elseif ($credential->type === Commerce2DelegatedCredential::TYPE_NETWORK_TOKEN) {
			$means = array('SchemeToken' => array_filter(array(
				'Number' => $credential->number, 'ExpMonth' => (int) $credential->expMonth, 'ExpYear' => (int) $credential->expYear,
				'AuthValue' => $credential->cryptogram, 'Eci' => $credential->eci, 'TokenType' => 'OTHER',
			), function ($v) { return $v !== '' && $v !== 0; }));
		}
		else {
			return Commerce2PaymentOutcome::declined('Saferpay cannot charge this kind of credential.', 'unsupported_credential');
		}

		$authorize = self::call($ctx->settings, 'Transaction/AuthorizeDirect', array(
			'TerminalId'   => trim((string) $ctx->settings->get('terminal_id', '')),
			'Payment'      => array(
				'Amount'      => array('Value' => (string) self::minor($ctx->amount, $ctx->currency), 'CurrencyCode' => strtoupper($ctx->currency)),
				'OrderId'     => mb_substr((string) $ctx->orderNumber, 0, 80),
				'Description' => KText::sprintf('COMMERCE2_PAYMENT_STRIPE_LINE_NAME', $ctx->orderNumber),
			),
			'PaymentMeans' => $means,
		));

		if ($authorize['status'] === 0) {
			return self::unreachable($authorize, 'Saferpay');
		}

		$transaction = $authorize['body']['Transaction'] ?? array();
		if (($transaction['Status'] ?? '') !== 'AUTHORIZED') {
			return self::declined($authorize['body'], $authorize['status']);
		}

		$capture = self::call($ctx->settings, 'Transaction/Capture', array('TransactionReference' => array('TransactionId' => (string) $transaction['Id'])));
		$captureId = (string) ($capture['body']['CaptureId'] ?? '');

		if (($capture['body']['Status'] ?? '') !== 'CAPTURED' || $captureId === '') {
			return self::declined($capture['body'], $capture['status']);
		}

		$amount = isset($transaction['Amount']['Value']) ? ((float) $transaction['Amount']['Value']) / Commerce2PaymentService::toMinor(1, $ctx->currency) : $ctx->amount;
		return Commerce2PaymentOutcome::paid($captureId, $amount, (string) ($transaction['Amount']['CurrencyCode'] ?? $ctx->currency), array('transactionId' => $transaction['Id'], 'captureId' => $captureId));
	}

	public function refundDelegatedPayment($payment, $settings) {
		$refund = self::call($settings, 'Transaction/Refund', array(
			'Refund'           => array('Amount' => array('Value' => (string) self::minor($payment->amount, $payment->currency), 'CurrencyCode' => strtoupper((string) $payment->currency))),
			'CaptureReference' => array('CaptureId' => (string) $payment->transaction_id),
		));
		$refundId = (string) ($refund['body']['Transaction']['Id'] ?? '');
		if ($refundId !== '') {
			$capture = self::call($settings, 'Transaction/Capture', array('TransactionReference' => array('TransactionId' => $refundId)));
			if (($capture['body']['Status'] ?? '') === 'CAPTURED') {
				return Commerce2PaymentOutcome::refunded((string) $payment->transaction_id, array('refund' => $refundId));
			}
		}
		return Commerce2PaymentOutcome::failed('Saferpay refused the refund: '.(string) ($refund['body']['ErrorMessage'] ?? ('HTTP '.$refund['status'])));
	}

	protected static function declined(array $body, $status) {
		$name = (string) ($body['ErrorName'] ?? '');
		$codes = array('TRANSACTION_DECLINED' => 'card_declined', 'CARD_EXPIRED' => 'expired_card', '3DS_AUTHENTICATION_FAILED' => 'authentication_required', 'VALIDATION_FAILED' => 'invalid_token');
		return Commerce2PaymentOutcome::declined('Saferpay: '.(string) ($body['ErrorMessage'] ?? ($name ?: 'HTTP '.$status)), isset($codes[$name]) ? $codes[$name] : 'card_declined', null, array('ErrorName' => $name));
	}

	/**
	 * @return array Commerce2DelegatedHttp::request(), body always an array
	 */
	protected static function call($settings, $path, array $payload) {
		$base = self::isTest($settings) ? 'https://test.saferpay.com/api' : 'https://www.saferpay.com/api';
		$payload = array('RequestHeader' => array(
			'SpecVersion'    => self::SPEC_VERSION,
			'CustomerId'     => trim((string) $settings->get('customer_id', '')),
			'RequestId'      => bin2hex(random_bytes(16)),
			'RetryIndicator' => 0,
		)) + $payload;
		$response = self::json('POST', $base.'/Payment/v1/'.$path, array(
			'Authorization: Basic '.base64_encode(trim((string) $settings->get('api_user', '')).':'.trim((string) $settings->get('api_password', ''))),
		), $payload);
		$response['body'] = is_array($response['body']) ? $response['body'] : array();
		return $response;
	}

}
