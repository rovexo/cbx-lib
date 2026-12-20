<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderPayu - AI agents' Google Pay payments through PayU Europe REST v2.1 (agent-only).
 *
 *   Google Pay     POST /api/v2_1/orders with payMethods.payMethod {type: PBL, value: ap,
 *                  authorizationCode: base64 of the token}; handler gateway "payu", gatewayMerchantId =
 *                  the POS id (the order's POS must be the same, or PayU answers 8322).
 *
 * PayU documents no network token or card number field for orders - only Google Pay.
 * 3-D Secure: statusCode WARNING_CONTINUE_3DS with redirectUri -> the buyer's URL. A created order is
 * asked once for its status (COMPLETED = paid); one still pending settles when the buyer comes back.
 * Refund: /api/v2_1/orders/{orderId}/refunds (no amount = all).
 *
 * @see developers.payu.com/europe/docs/payment-solutions/cards/digital-wallets/google-pay/
 */
class Commerce2ProviderPayu extends Commerce2DelegatedProviderBase {

	public function getKey() {
		return 'payu';
	}

	public function getTitle() {
		return KText::_('AGENTPAY_PAYU_TITLE', 'PayU (AI agents)');
	}

	protected function getFields() {
		return array(
			'pos_id'        => array('label' => array('AGENTPAY_FIELD_POS_ID', 'POS ID'), 'required' => true),
			'client_id'     => array('label' => array('AGENTPAY_FIELD_CLIENT_ID', 'Client ID'), 'required' => true),
			'client_secret' => array('secret' => true, 'label' => array('AGENTPAY_FIELD_CLIENT_SECRET', 'Client secret'), 'required' => true),
		);
	}

	public function getDelegatedCredentialTypes($settings) {
		return $this->isConfigured($settings) ? array(Commerce2DelegatedCredential::TYPE_GOOGLE_PAY) : array();
	}

	public function getDelegatedHandlerConfig($type, $settings) {
		return array('gateway' => 'payu', 'gateway_merchant_id' => trim((string) $settings->get('pos_id', '')));
	}

	public function chargeDelegatedCredential(Commerce2PaymentContext $ctx, Commerce2DelegatedCredential $credential) {

		if ($credential->type !== Commerce2DelegatedCredential::TYPE_GOOGLE_PAY) {
			return Commerce2PaymentOutcome::declined('PayU charges Google Pay tokens only.', 'unsupported_credential');
		}

		$token = self::accessToken($ctx->settings);
		if ($token === '') {
			return Commerce2PaymentOutcome::declined('PayU did not accept the store\'s client credentials.', 'processing_error');
		}

		$minor = (string) self::minor($ctx->amount, $ctx->currency);
		$description = KText::sprintf('COMMERCE2_PAYMENT_STRIPE_LINE_NAME', $ctx->orderNumber);

		$response = self::json('POST', self::base($ctx->settings).'/api/v2_1/orders', array('Authorization: Bearer '.$token), array(
			'continueUrl'   => $ctx->returnUrl,
			'customerIp'    => (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'),
			'merchantPosId' => trim((string) $ctx->settings->get('pos_id', '')),
			'description'   => $description,
			'currencyCode'  => strtoupper($ctx->currency),
			'totalAmount'   => $minor,
			'extOrderId'    => $ctx->orderNumber.'-'.$ctx->paymentId,
			'products'      => array(array('name' => $description, 'unitPrice' => $minor, 'quantity' => '1')),
			'payMethods'    => array('payMethod' => array('type' => 'PBL', 'value' => 'ap', 'authorizationCode' => base64_encode($credential->token))),
		));

		if ($response['status'] === 0) {
			return self::unreachable($response, 'PayU');
		}

		$body = is_array($response['body']) ? $response['body'] : array();
		$statusCode = (string) ($body['status']['statusCode'] ?? '');
		$orderId = (string) ($body['orderId'] ?? '');
		$raw = array('orderId' => $orderId, 'statusCode' => $statusCode);

		if ($statusCode === 'WARNING_CONTINUE_3DS' && !empty($body['redirectUri'])) {
			return Commerce2PaymentOutcome::requiresAction($orderId, (string) $body['redirectUri'], $raw);
		}

		if ($statusCode === 'SUCCESS' && $orderId !== '') {
			$outcome = self::orderStatus($ctx->settings, $orderId, $token);
			return ($outcome->status === 'pending') ? Commerce2PaymentOutcome::requiresAction($orderId, $ctx->cancelUrl, $raw) : $outcome;
		}

		$codes = array('ERROR_VALUE_INVALID' => 'invalid_token', 'GOOGLE_PAY_CLIENT_ERROR' => 'invalid_token', 'BUSINESS_ERROR' => 'card_declined');
		return Commerce2PaymentOutcome::declined('PayU refused the payment: '.(string) ($body['status']['statusDesc'] ?? ($statusCode ?: 'HTTP '.$response['status'])),
			isset($codes[$statusCode]) ? $codes[$statusCode] : 'card_declined', $orderId ?: null, $raw);
	}

	protected function retrieveDelegated($payment, $settings, array $params) {
		return self::orderStatus($settings, (string) $payment->transaction_id, self::accessToken($settings));
	}

	/** COMPLETED = paid; CANCELED = declined; else still pending. */
	protected static function orderStatus($settings, $orderId, $token) {
		$response = self::json('GET', self::base($settings).'/api/v2_1/orders/'.rawurlencode($orderId), array('Authorization: Bearer '.$token));
		$order = $response['body']['orders'][0] ?? array();
		$status = (string) ($order['status'] ?? '');
		if ($status === 'COMPLETED') {
			return Commerce2PaymentOutcome::paid($orderId, ((float) ($order['totalAmount'] ?? 0)) / Commerce2PaymentService::toMinor(1, (string) ($order['currencyCode'] ?? '')), (string) ($order['currencyCode'] ?? ''), array('orderId' => $orderId, 'status' => $status));
		}
		if ($status === 'CANCELED') {
			return Commerce2PaymentOutcome::declined('PayU canceled the payment.', 'card_declined', $orderId, array('orderId' => $orderId, 'status' => $status));
		}
		return Commerce2PaymentOutcome::pending($orderId, 'PayU: '.($status ?: 'unknown'));
	}

	public function refundDelegatedPayment($payment, $settings) {
		$response = self::json('POST', self::base($settings).'/api/v2_1/orders/'.rawurlencode((string) $payment->transaction_id).'/refunds',
			array('Authorization: Bearer '.self::accessToken($settings)), array('refund' => array('description' => 'Refund '.(int) $payment->id, 'extRefundId' => Commerce2PaymentService::getRequestKey($payment->id, 'refund'))));
		if (($response['body']['status']['statusCode'] ?? '') === 'SUCCESS') {
			return Commerce2PaymentOutcome::refunded((string) $payment->transaction_id, array('refund' => (string) ($response['body']['refund']['refundId'] ?? '')));
		}
		return Commerce2PaymentOutcome::failed('PayU refused the refund: '.(string) ($response['body']['status']['statusDesc'] ?? ('HTTP '.$response['status'])));
	}

	protected static function base($settings) {
		return self::isTest($settings) ? 'https://secure.snd.payu.com' : 'https://secure.payu.com';
	}

	protected static function accessToken($settings) {
		$response = Commerce2DelegatedHttp::request('POST', self::base($settings).'/pl/standard/user/oauth/authorize', array('Content-Type: application/x-www-form-urlencoded'),
			http_build_query(array('grant_type' => 'client_credentials', 'client_id' => trim((string) $settings->get('client_id', '')), 'client_secret' => trim((string) $settings->get('client_secret', '')))));
		return (string) ($response['body']['access_token'] ?? '');
	}

}
