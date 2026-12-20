<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderMollie - AI agents' Google Pay payments through Mollie (agent-only).
 *
 *   Google Pay     POST /v2/payments {method: creditcard, googlePayPaymentToken: the token unmodified};
 *                  handler gateway "mollie", gatewayMerchantId = the profile id (pfl_...).
 *
 * Mollie takes no network tokens, DPANs or card numbers by API (card input is Mollie Components in a
 * browser), and has no public delegate_payment for ACP - so only Google Pay.
 * 3-D Secure: status open with _links.checkout -> the buyer's URL. Refund: /payments/{id}/refunds;
 * cancel: DELETE /payments/{id}. Test or live is the API key's (test_... / live_...).
 *
 * @see docs.mollie.com/docs/direct-integration-of-google-pay
 */
class Commerce2ProviderMollie extends Commerce2DelegatedProviderBase {

	const API_BASE = 'https://api.mollie.com/v2';

	public function getKey() {
		return 'mollie';
	}

	public function getTitle() {
		return KText::_('AGENTPAY_MOLLIE_TITLE', 'Mollie (AI agents)');
	}

	protected function getFields() {
		return array(
			'api_key'    => array('secret' => true, 'label' => array('AGENTPAY_FIELD_API_KEY', 'API key'), 'required' => true, 'help' => array('AGENTPAY_FIELD_MOLLIE_KEY_HELP', 'A test_ key in test mode, a live_ key in live mode.')),
			'profile_id' => array('label' => array('AGENTPAY_FIELD_PROFILE_ID', 'Profile ID'), 'required' => true, 'help' => array('AGENTPAY_FIELD_MOLLIE_PROFILE_HELP', 'pfl_... - Google Pay tokens are made for this profile.')),
		);
	}

	public function getDelegatedCredentialTypes($settings) {
		return $this->isConfigured($settings) ? array(Commerce2DelegatedCredential::TYPE_GOOGLE_PAY) : array();
	}

	public function getDelegatedHandlerConfig($type, $settings) {
		return array('gateway' => 'mollie', 'gateway_merchant_id' => trim((string) $settings->get('profile_id', '')));
	}

	public function chargeDelegatedCredential(Commerce2PaymentContext $ctx, Commerce2DelegatedCredential $credential) {

		if ($credential->type !== Commerce2DelegatedCredential::TYPE_GOOGLE_PAY) {
			return Commerce2PaymentOutcome::declined('Mollie charges Google Pay tokens only.', 'unsupported_credential');
		}

		$response = self::json('POST', self::API_BASE.'/payments', self::headers($ctx->settings, Commerce2PaymentService::getRequestKey($ctx->paymentId)), array(
			'method'                => 'creditcard',
			'googlePayPaymentToken' => $credential->token,
			'amount'                => array('currency' => strtoupper($ctx->currency), 'value' => self::major($ctx->amount, $ctx->currency)),
			'description'           => KText::sprintf('COMMERCE2_PAYMENT_STRIPE_LINE_NAME', $ctx->orderNumber),
			'redirectUrl'           => $ctx->returnUrl,
			'metadata'              => array('order_id' => $ctx->orderId, 'payment_id' => $ctx->paymentId, 'channel' => 'agent_'.$credential->protocol),
		));

		return self::outcome($response, $ctx->cancelUrl);
	}

	protected function retrieveDelegated($payment, $settings, array $params) {
		$response = self::json('GET', self::API_BASE.'/payments/'.rawurlencode((string) $payment->transaction_id), self::headers($settings, ''));
		return self::outcome($response, '');
	}

	protected static function outcome(array $response, $pendingUrl) {

		if ($response['status'] === 0) {
			return self::unreachable($response, 'Mollie');
		}

		$body = is_array($response['body']) ? $response['body'] : array();
		$id = (string) ($body['id'] ?? '');
		$status = (string) ($body['status'] ?? '');
		$raw = array_intersect_key($body, array_flip(array('id', 'status', 'amount', 'method')));

		if (!self::ok($response)) {
			return Commerce2PaymentOutcome::declined('Mollie refused the payment: '.(string) ($body['detail'] ?? ('HTTP '.$response['status'])), 'processing_error', null, $raw);
		}
		if ($status === 'paid') {
			return Commerce2PaymentOutcome::paid($id, (float) ($body['amount']['value'] ?? 0), (string) ($body['amount']['currency'] ?? ''), $raw);
		}
		if ($status === 'open' && !empty($body['_links']['checkout']['href'])) {
			return Commerce2PaymentOutcome::requiresAction($id, (string) $body['_links']['checkout']['href'], $raw);
		}
		if (in_array($status, array('open', 'pending', 'authorized'), true)) {
			return ($pendingUrl !== '') ? Commerce2PaymentOutcome::requiresAction($id, $pendingUrl, $raw) : Commerce2PaymentOutcome::pending($id, 'Mollie: '.$status, $raw);
		}

		$reason = (string) ($body['details']['failureReason'] ?? $status);
		$codes = array('insufficient_funds' => 'insufficient_funds', 'card_expired' => 'expired_card', 'authentication_failed' => 'authentication_required', 'possible_fraud' => 'fraudulent');
		return Commerce2PaymentOutcome::declined('The payment was declined ('.$reason.').', isset($codes[$reason]) ? $codes[$reason] : 'card_declined', $id ?: null, $raw);
	}

	public function refundDelegatedPayment($payment, $settings) {
		$response = self::json('POST', self::API_BASE.'/payments/'.rawurlencode((string) $payment->transaction_id).'/refunds', self::headers($settings, Commerce2PaymentService::getRequestKey($payment->id, 'refund')),
			array('amount' => array('currency' => strtoupper((string) $payment->currency), 'value' => self::major($payment->amount, $payment->currency))));
		if (self::ok($response) && !empty($response['body']['id'])) {
			return Commerce2PaymentOutcome::refunded((string) $payment->transaction_id, array('refund' => (string) $response['body']['id']));
		}
		return Commerce2PaymentOutcome::failed('Mollie refused the refund: '.(string) ($response['body']['detail'] ?? ('HTTP '.$response['status'])));
	}

	public function cancelDelegatedPayment($payment, $settings) {
		$response = self::json('DELETE', self::API_BASE.'/payments/'.rawurlencode((string) $payment->transaction_id), self::headers($settings, ''));
		if (self::ok($response) && ($response['body']['status'] ?? '') === 'canceled') {
			return Commerce2PaymentOutcome::cancelled('canceled at Mollie');
		}
		return Commerce2PaymentOutcome::failed('Mollie did not cancel: '.(string) ($response['body']['detail'] ?? ('HTTP '.$response['status'])));
	}

	protected static function headers($settings, $idempotencyKey) {
		$headers = array('Authorization: Bearer '.trim((string) $settings->get('api_key', '')));
		if ($idempotencyKey !== '') {
			$headers[] = 'Idempotency-Key: '.$idempotencyKey;
		}
		return $headers;
	}

}
