<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderAuthorizenet - AI agents' delegated payments through Authorize.net (agent-only).
 *
 *   Google Pay      createTransactionRequest, payment.opaqueData {dataDescriptor COMMON.GOOGLE.INAPP.PAYMENT,
 *                   dataValue: base64 of the token}; handler gateway "authorizenet", gatewayMerchantId =
 *                   the payment gateway ID.
 *   Network token   payment.creditCard {cardNumber: the token, expirationDate, isPaymentToken: true,
 *                   cryptogram} - the schema has no general ECI field, so whether a given network's agent
 *                   token is accepted depends on the processor: an option.
 *
 * No 3-D Secure in the API (an issuer that wants it declines). Refund: refundTransaction (settled
 * transactions; it needs the last four digits), else voidTransaction. Element order matters - the
 * JSON API validates against the XML schema's sequences.
 *
 * @see developer.authorize.net/api/reference/features/in-app.html
 */
class Commerce2ProviderAuthorizenet extends Commerce2DelegatedProviderBase {

	public function getKey() {
		return 'authorizenet';
	}

	public function getTitle() {
		return KText::_('AGENTPAY_AUTHORIZENET_TITLE', 'Authorize.net (AI agents)');
	}

	protected function getFields() {
		return array(
			'api_login_id'    => array('label' => array('AGENTPAY_FIELD_API_LOGIN_ID', 'API login ID'), 'required' => true),
			'transaction_key' => array('secret' => true, 'label' => array('AGENTPAY_FIELD_TRANSACTION_KEY', 'Transaction key'), 'required' => true),
			'gateway_id'      => array('label' => array('AGENTPAY_FIELD_GATEWAY_ID', 'Payment gateway ID'), 'help' => array('AGENTPAY_FIELD_ANET_GATEWAY_HELP', 'Needed for Google Pay (Account > Digital Payment Solutions).')),
			'network_tokens'  => array('label' => array('AGENTPAY_FIELD_NETWORK_TOKENS', 'Card network agent tokens'), 'type' => 'select', 'default' => '0',
				'choices' => array('0' => KText::_('AGENTPAY_NO', 'Not enabled'), '1' => KText::_('AGENTPAY_ENABLED_AT_PSP', 'Enabled for this account by the provider')),
				'help' => array('AGENTPAY_FIELD_NETWORK_TOKENS_HELP', 'Charging network tokens with their cryptogram must be enabled by the provider for your account.')),
		);
	}

	public function getDelegatedCredentialTypes($settings) {
		if (!$this->isConfigured($settings)) {
			return array();
		}
		$types = array();
		if (trim((string) $settings->get('gateway_id', '')) !== '') {
			$types[] = Commerce2DelegatedCredential::TYPE_GOOGLE_PAY;
		}
		if ((string) $settings->get('network_tokens', '0') === '1') {
			$types[] = Commerce2DelegatedCredential::TYPE_NETWORK_TOKEN;
		}
		return $types;
	}

	public function getDelegatedHandlerConfig($type, $settings) {
		if ($type === Commerce2DelegatedCredential::TYPE_GOOGLE_PAY) {
			return array('gateway' => 'authorizenet', 'gateway_merchant_id' => trim((string) $settings->get('gateway_id', '')));
		}
		return array('psp' => 'authorizenet');
	}

	public function chargeDelegatedCredential(Commerce2PaymentContext $ctx, Commerce2DelegatedCredential $credential) {

		if ($credential->type === Commerce2DelegatedCredential::TYPE_GOOGLE_PAY) {
			$payment = array('opaqueData' => array('dataDescriptor' => 'COMMON.GOOGLE.INAPP.PAYMENT', 'dataValue' => base64_encode($credential->token)));
		}
		elseif ($credential->type === Commerce2DelegatedCredential::TYPE_NETWORK_TOKEN) {
			$payment = array('creditCard' => array('cardNumber' => $credential->number, 'expirationDate' => $credential->expYear.'-'.$credential->expMonth, 'isPaymentToken' => true, 'cryptogram' => $credential->cryptogram));
		}
		else {
			return Commerce2PaymentOutcome::declined('Authorize.net cannot charge this kind of credential.', 'unsupported_credential');
		}

		$response = self::call($ctx->settings, array(
			'refId'              => (string) $ctx->paymentId,
			'transactionRequest' => array(
				'transactionType' => 'authCaptureTransaction',
				'amount'          => self::major($ctx->amount, $ctx->currency),
				'currencyCode'    => strtoupper($ctx->currency),
				'payment'         => $payment,
				'order'           => array('invoiceNumber' => mb_substr((string) $ctx->orderNumber, 0, 20), 'description' => mb_substr(KText::sprintf('COMMERCE2_PAYMENT_STRIPE_LINE_NAME', $ctx->orderNumber), 0, 255)),
			),
		));

		if ($response['status'] === 0) {
			return self::unreachable($response, 'Authorize.net');
		}

		$body = $response['body'];
		$txn = isset($body['transactionResponse']) && is_array($body['transactionResponse']) ? $body['transactionResponse'] : array();
		$transId = (string) ($txn['transId'] ?? '');
		$raw = array('responseCode' => $txn['responseCode'] ?? null, 'transId' => $transId, 'accountType' => $txn['accountType'] ?? null, 'accountNumber' => $txn['accountNumber'] ?? null);

		if (($txn['responseCode'] ?? '') === '1') {
			return Commerce2PaymentOutcome::paid($transId, $ctx->amount, $ctx->currency, $raw);
		}
		if (($txn['responseCode'] ?? '') === '4') {
			// Held for review: settles (or not) at the store's own review in the merchant interface.
			return Commerce2PaymentOutcome::requiresAction($transId, $ctx->cancelUrl, $raw);
		}

		$error = $txn['errors'][0] ?? ($body['messages']['message'][0] ?? array());
		$text = (string) ($error['errorText'] ?? ($error['text'] ?? 'declined'));
		$code = (string) ($error['errorCode'] ?? ($error['code'] ?? ''));
		$codes = array('2' => 'card_declined', '3' => 'card_declined', '4' => 'card_declined', '8' => 'expired_card', '27' => 'card_declined', '65' => 'card_declined', '153' => 'invalid_token');
		return Commerce2PaymentOutcome::declined('The payment was declined: '.$text, isset($codes[$code]) ? $codes[$code] : (($txn['responseCode'] ?? '') === '2' ? 'card_declined' : 'processing_error'), $transId ?: null, $raw);
	}

	public function refundDelegatedPayment($payment, $settings) {

		$raw = json_decode((string) $payment->raw_response, true);
		$last4 = (string) ($raw['delegated']['last4'] ?? '');
		$amount = self::major($payment->amount, $payment->currency);

		$response = self::call($settings, array('transactionRequest' => array(
			'transactionType' => 'refundTransaction',
			'amount'          => $amount,
			'payment'         => array('creditCard' => array('cardNumber' => ($last4 !== '') ? $last4 : 'XXXX', 'expirationDate' => 'XXXX')),
			'refTransId'      => (string) $payment->transaction_id,
		)));
		if (($response['body']['transactionResponse']['responseCode'] ?? '') === '1') {
			return Commerce2PaymentOutcome::refunded((string) $payment->transaction_id, array('refund' => (string) ($response['body']['transactionResponse']['transId'] ?? '')));
		}

		// Not settled yet (error 54): voiding gives the whole amount back.
		$void = self::call($settings, array('transactionRequest' => array('transactionType' => 'voidTransaction', 'refTransId' => (string) $payment->transaction_id)));
		if (($void['body']['transactionResponse']['responseCode'] ?? '') === '1') {
			return Commerce2PaymentOutcome::refunded((string) $payment->transaction_id, array('void' => (string) $payment->transaction_id));
		}
		return Commerce2PaymentOutcome::failed('Authorize.net refused the refund: '.(string) ($response['body']['transactionResponse']['errors'][0]['errorText'] ?? ($response['body']['messages']['message'][0]['text'] ?? ('HTTP '.$response['status']))));
	}

	/**
	 * One createTransactionRequest (credentials in the body; the answer comes with a byte order mark).
	 *
	 * @return array Commerce2DelegatedHttp::request()
	 */
	protected static function call($settings, array $request) {
		$url = self::isTest($settings) ? 'https://apitest.authorize.net/xml/v1/request.api' : 'https://api.authorize.net/xml/v1/request.api';
		$response = self::json('POST', $url, array(), array('createTransactionRequest' => array_merge(array(
			'merchantAuthentication' => array('name' => trim((string) $settings->get('api_login_id', '')), 'transactionKey' => trim((string) $settings->get('transaction_key', ''))),
		), $request)));
		if ($response['body'] === null && $response['raw'] !== '') {
			$decoded = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $response['raw']), true);
			$response['body'] = is_array($decoded) ? $decoded : null;
		}
		$response['body'] = is_array($response['body']) ? $response['body'] : array();
		return $response;
	}

}
