<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderPaypal - AI agents' delegated payments through PayPal Orders v2 (agent-only).
 *
 *   Network token   payment_source.card.network_token {number, expiry YYYY-MM, cryptogram, eci_flag,
 *                   token_requestor_id} - PayPal's third-party network token processing (Expanded
 *                   Checkout; cryptogram required for customer-initiated payments).
 *   Google Pay      payment_source.google_pay.token (base64 of the token) - documented for PayPal's
 *                   "Agent Ready" accounts only (the public Orders schema has no `token`): an option.
 *                   Handler gateway "paypalppcp", PAN_ONLY.
 *
 * One call creates and captures (intent CAPTURE). 3-D Secure: status PAYER_ACTION_REQUIRED with the
 * payer-action link -> the buyer's URL; after it the order is captured (retrieveDelegated()).
 * Refund: /v2/payments/captures/{id}/refund. ACP tokens: PayPal's ACP path is Braintree's vault.
 *
 * @see developer.paypal.com/docs/checkout/advanced/3rd-party-token-processing/,
 *      developer.paypal.com/agent-ready/universal-commerce-protocol-with-paypal
 */
class Commerce2ProviderPaypal extends Commerce2DelegatedProviderBase {

	public function getKey() {
		return 'paypal';
	}

	public function getTitle() {
		return KText::_('AGENTPAY_PAYPAL_TITLE', 'PayPal (AI agents)');
	}

	protected function getFields() {
		$switch = array('0' => KText::_('AGENTPAY_NO', 'Not enabled'), '1' => KText::_('AGENTPAY_ENABLED_AT_PSP', 'Enabled for this account by the provider'));
		return array(
			'client_id'      => array('label' => array('AGENTPAY_FIELD_CLIENT_ID', 'Client ID'), 'required' => true),
			'client_secret'  => array('secret' => true, 'label' => array('AGENTPAY_FIELD_CLIENT_SECRET', 'Client secret'), 'required' => true),
			'merchant_id'    => array('label' => array('AGENTPAY_FIELD_MERCHANT_ID', 'Merchant ID'), 'help' => array('AGENTPAY_FIELD_PAYPAL_MERCHANT_HELP', 'Your PayPal merchant ID - needed for Google Pay.')),
			'network_tokens' => array('label' => array('AGENTPAY_FIELD_NETWORK_TOKENS', 'Card network agent tokens'), 'type' => 'select', 'default' => '0', 'choices' => $switch,
				'help' => array('AGENTPAY_FIELD_NETWORK_TOKENS_HELP', 'Charging network tokens with their cryptogram must be enabled by the provider for your account.')),
			'google_pay'     => array('label' => array('AGENTPAY_FIELD_GOOGLE_PAY', 'Google Pay for AI agents'), 'type' => 'select', 'default' => '0', 'choices' => $switch,
				'help' => array('AGENTPAY_FIELD_PAYPAL_GPAY_HELP', 'PayPal takes Google Pay tokens from agents on Agent Ready accounts.')),
		);
	}

	public function getDelegatedCredentialTypes($settings) {
		if (!$this->isConfigured($settings)) {
			return array();
		}
		$types = array();
		if ((string) $settings->get('google_pay', '0') === '1' && trim((string) $settings->get('merchant_id', '')) !== '') {
			$types[] = Commerce2DelegatedCredential::TYPE_GOOGLE_PAY;
		}
		if ((string) $settings->get('network_tokens', '0') === '1') {
			$types[] = Commerce2DelegatedCredential::TYPE_NETWORK_TOKEN;
		}
		return $types;
	}

	public function getDelegatedHandlerConfig($type, $settings) {
		if ($type === Commerce2DelegatedCredential::TYPE_GOOGLE_PAY) {
			return array('gateway' => 'paypalppcp', 'gateway_merchant_id' => trim((string) $settings->get('merchant_id', '')));
		}
		return array('psp' => 'paypal', 'environment' => self::isTest($settings) ? 'test' : 'production');
	}

	public function chargeDelegatedCredential(Commerce2PaymentContext $ctx, Commerce2DelegatedCredential $credential) {

		if ($credential->type === Commerce2DelegatedCredential::TYPE_NETWORK_TOKEN) {
			$source = array('card' => array('network_token' => array_filter(array(
				'number'             => $credential->number,
				'expiry'             => $credential->expYear.'-'.$credential->expMonth,
				'cryptogram'         => $credential->cryptogram,
				'eci_flag'           => self::eciFlag($credential->eci, $credential->network),
				'token_requestor_id' => $credential->tokenRequestorId,
			), 'strlen')));
		}
		elseif ($credential->type === Commerce2DelegatedCredential::TYPE_GOOGLE_PAY) {
			$source = array('google_pay' => array('token' => base64_encode($credential->token)));
		}
		else {
			return Commerce2PaymentOutcome::declined('PayPal cannot charge this kind of credential.', 'unsupported_credential');
		}

		$token = self::accessToken($ctx->settings);
		if ($token === '') {
			return Commerce2PaymentOutcome::declined('PayPal did not accept the store\'s client credentials.', 'processing_error');
		}

		$source[key($source)]['experience_context'] = array('return_url' => $ctx->returnUrl, 'cancel_url' => $ctx->cancelUrl);

		$response = self::json('POST', self::base($ctx->settings).'/v2/checkout/orders', array(
			'Authorization: Bearer '.$token,
			'PayPal-Request-Id: '.Commerce2PaymentService::getRequestKey($ctx->paymentId),
			'Prefer: return=representation',
		), array(
			'intent'         => 'CAPTURE',
			'purchase_units' => array(array(
				'reference_id' => (string) $ctx->orderNumber,
				'invoice_id'   => (string) $ctx->orderNumber,
				'custom_id'    => (string) $ctx->paymentId,
				'amount'       => array('currency_code' => strtoupper($ctx->currency), 'value' => self::major($ctx->amount, $ctx->currency)),
			)),
			'payment_source' => $source,
		));

		return self::outcome($response, $ctx->cancelUrl);
	}

	/** After the payer action: capture the order. */
	protected function retrieveDelegated($payment, $settings, array $params) {
		$token = self::accessToken($settings);
		$response = self::json('POST', self::base($settings).'/v2/checkout/orders/'.rawurlencode((string) $payment->transaction_id).'/capture', array(
			'Authorization: Bearer '.$token, 'PayPal-Request-Id: '.Commerce2PaymentService::getRequestKey($payment->id, 'capture'), 'Prefer: return=representation',
		), new stdClass());
		$outcome = self::outcome($response, '');
		return ($outcome->status === 'requires_action') ? Commerce2PaymentOutcome::pending((string) $payment->transaction_id, 'PayPal: payer action still open') : $outcome;
	}

	protected static function outcome(array $response, $pendingUrl) {

		if ($response['status'] === 0) {
			return self::unreachable($response, 'PayPal');
		}

		$body = is_array($response['body']) ? $response['body'] : array();
		$status = (string) ($body['status'] ?? '');
		$orderId = (string) ($body['id'] ?? '');
		$capture = $body['purchase_units'][0]['payments']['captures'][0] ?? null;
		$raw = array('id' => $orderId, 'status' => $status, 'capture' => is_array($capture) ? array_intersect_key($capture, array_flip(array('id', 'status', 'amount'))) : null);

		if (is_array($capture) && ($capture['status'] ?? '') === 'COMPLETED') {
			return Commerce2PaymentOutcome::paid((string) $capture['id'], (float) ($capture['amount']['value'] ?? 0), (string) ($capture['amount']['currency_code'] ?? ''), $raw);
		}

		$issue = (string) ($body['details'][0]['issue'] ?? ($body['name'] ?? ''));

		if ($status === 'PAYER_ACTION_REQUIRED' || $issue === 'PAYER_ACTION_REQUIRED') {
			foreach ((array) ($body['links'] ?? array()) as $link) {
				if (($link['rel'] ?? '') === 'payer-action' && !empty($link['href'])) {
					return Commerce2PaymentOutcome::requiresAction($orderId, (string) $link['href'], $raw);
				}
			}
		}

		if (is_array($capture) && ($capture['status'] ?? '') === 'PENDING' && $pendingUrl !== '') {
			return Commerce2PaymentOutcome::requiresAction((string) $capture['id'], $pendingUrl, $raw);
		}

		$codes = array('INSTRUMENT_DECLINED' => 'card_declined', 'TRANSACTION_REFUSED' => 'card_declined', 'MISSING_CRYPTOGRAM' => 'invalid_cryptogram',
			'INVALID_GOOGLE_PAY_TOKEN' => 'invalid_token', 'CARD_EXPIRED' => 'expired_card', 'PAYER_ACTION_REQUIRED' => 'authentication_required');
		$message = (string) ($body['details'][0]['description'] ?? ($body['message'] ?? ('PayPal answered '.($status ?: 'HTTP '.$response['status']))));
		return Commerce2PaymentOutcome::declined($message, isset($codes[$issue]) ? $codes[$issue] : ($issue !== '' ? strtolower($issue) : 'card_declined'), $orderId ?: null, $raw);
	}

	public function refundDelegatedPayment($payment, $settings) {
		$response = self::json('POST', self::base($settings).'/v2/payments/captures/'.rawurlencode((string) $payment->transaction_id).'/refund', array(
			'Authorization: Bearer '.self::accessToken($settings), 'PayPal-Request-Id: '.Commerce2PaymentService::getRequestKey($payment->id, 'refund'), 'Prefer: return=representation',
		), new stdClass());
		if (self::ok($response) && in_array($response['body']['status'] ?? '', array('COMPLETED', 'PENDING'), true)) {
			return Commerce2PaymentOutcome::refunded((string) $payment->transaction_id, array('refund' => (string) ($response['body']['id'] ?? '')));
		}
		return Commerce2PaymentOutcome::failed('PayPal refused the refund: '.(string) ($response['body']['message'] ?? ('HTTP '.$response['status'])));
	}

	protected static function base($settings) {
		return self::isTest($settings) ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com';
	}

	/** @return string An OAuth access token for the store's REST app ('' when refused) */
	protected static function accessToken($settings) {
		$response = Commerce2DelegatedHttp::request('POST', self::base($settings).'/v1/oauth2/token', array(
			'Authorization: Basic '.base64_encode(trim((string) $settings->get('client_id', '')).':'.trim((string) $settings->get('client_secret', ''))),
			'Content-Type: application/x-www-form-urlencoded',
		), 'grant_type=client_credentials');
		return (string) ($response['body']['access_token'] ?? '');
	}

	/** The ECI value as PayPal's eci_flag names it. */
	protected static function eciFlag($eci, $network) {
		$mastercard = (strtolower((string) $network) === 'mastercard');
		$map = $mastercard
			? array('02' => 'MASTERCARD_FULLY_AUTHENTICATED_TRANSACTION', '01' => 'MASTERCARD_ATTEMPTED_AUTHENTICATION_TRANSACTION', '00' => 'MASTERCARD_NON_3D_SECURE_TRANSACTION')
			: array('05' => 'FULLY_AUTHENTICATED_TRANSACTION', '06' => 'ATTEMPTED_AUTHENTICATION_TRANSACTION', '07' => 'NON_3D_SECURE_TRANSACTION');
		$eci = str_pad((string) $eci, 2, '0', STR_PAD_LEFT);
		return isset($map[$eci]) ? $map[$eci] : '';
	}

}
