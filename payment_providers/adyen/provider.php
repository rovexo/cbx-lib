<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderAdyen - AI agents' delegated payments through Adyen's Checkout API (agent-only).
 *
 *   ACP vault token   Adyen hosts ACP's delegate_payment; the token it returns is a stored payment method
 *                     (paymentMethod.storedPaymentMethodId, shopperReference = the checkout session).
 *   Google Pay        paymentMethod {type: googlepay, googlePayToken: the token verbatim};
 *                     handler gateway "adyen", gatewayMerchantId = the merchant account.
 *   Network token     paymentMethod {type: networkToken, number, expiryMonth, expiryYear} with mpiData
 *                     (TAVV, ECI) - Adyen support enables it per merchant account.
 *
 * 3-D Secure: resultCode RedirectShopper/ChallengeShopper with a redirect action -> the buyer's URL.
 * Refund and cancel: /payments/{pspReference}/refunds | /cancels (Adyen confirms them by webhook).
 *
 * @see docs.adyen.com/online-payments/agentic-commerce, docs.adyen.com/online-payments/network-tokenization
 */
class Commerce2ProviderAdyen extends Commerce2DelegatedProviderBase {

	const API_VERSION = 'v71';

	public function getKey() {
		return 'adyen';
	}

	public function getTitle() {
		return KText::_('AGENTPAY_ADYEN_TITLE', 'Adyen (AI agents)');
	}

	protected function getFields() {
		return array(
			'api_key'          => array('secret' => true, 'label' => array('AGENTPAY_FIELD_API_KEY', 'API key'), 'required' => true),
			'merchant_account' => array('label' => array('AGENTPAY_FIELD_MERCHANT_ACCOUNT', 'Merchant account'), 'required' => true),
			'live_prefix'      => array('label' => array('AGENTPAY_FIELD_LIVE_PREFIX', 'Live URL prefix'), 'help' => array('AGENTPAY_FIELD_LIVE_PREFIX_HELP', 'Only for live mode: the prefix of your live Checkout API URL (Customer Area > Developers > API URLs).')),
			'network_tokens'   => array('label' => array('AGENTPAY_FIELD_NETWORK_TOKENS', 'Card network agent tokens'), 'type' => 'select', 'default' => '0',
				'choices' => array('0' => KText::_('AGENTPAY_NO', 'Not enabled'), '1' => KText::_('AGENTPAY_ENABLED_AT_PSP', 'Enabled for this account by the provider')),
				'help' => array('AGENTPAY_FIELD_NETWORK_TOKENS_HELP', 'Charging network tokens with their cryptogram must be enabled by the provider for your account.')),
		);
	}

	public function getDelegatedCredentialTypes($settings) {
		if (!$this->isConfigured($settings)) {
			return array();
		}
		$types = array(Commerce2DelegatedCredential::TYPE_SHARED_PAYMENT_TOKEN, Commerce2DelegatedCredential::TYPE_GOOGLE_PAY);
		if ((string) $settings->get('network_tokens', '0') === '1') {
			$types[] = Commerce2DelegatedCredential::TYPE_NETWORK_TOKEN;
		}
		return $types;
	}

	public function getDelegatedHandlerConfig($type, $settings) {
		$account = trim((string) $settings->get('merchant_account', ''));
		if ($type === Commerce2DelegatedCredential::TYPE_GOOGLE_PAY) {
			return array('gateway' => 'adyen', 'gateway_merchant_id' => $account);
		}
		return array('psp' => 'adyen', 'merchant_id' => $account, 'accepted_brands' => array('visa', 'mastercard', 'amex'), 'environment' => self::isTest($settings) ? 'test' : 'production');
	}

	public function chargeDelegatedCredential(Commerce2PaymentContext $ctx, Commerce2DelegatedCredential $credential) {

		$payload = array(
			'merchantAccount' => trim((string) $ctx->settings->get('merchant_account', '')),
			'amount'          => array('value' => self::minor($ctx->amount, $ctx->currency), 'currency' => strtoupper($ctx->currency)),
			'reference'       => $ctx->orderNumber,
			'returnUrl'       => $ctx->returnUrl,
			'metadata'        => array('agentProtocol' => strtoupper($credential->protocol), 'agentSessionId' => $credential->checkoutId, 'orderId' => (string) $ctx->orderId, 'paymentId' => (string) $ctx->paymentId),
		);

		if ($credential->type === Commerce2DelegatedCredential::TYPE_SHARED_PAYMENT_TOKEN) {
			$payload['paymentMethod'] = array('storedPaymentMethodId' => $credential->token);
			$payload['shopperReference'] = $credential->checkoutId;
			$payload['shopperInteraction'] = 'ContAuth';
			$payload['recurringProcessingModel'] = 'UnscheduledCardOnFile';
		}
		elseif ($credential->type === Commerce2DelegatedCredential::TYPE_GOOGLE_PAY) {
			$payload['paymentMethod'] = array('type' => 'googlepay', 'googlePayToken' => $credential->token);
			$payload['shopperInteraction'] = 'Ecommerce';
		}
		else {
			$payload['paymentMethod'] = array('type' => 'networkToken', 'number' => $credential->number, 'expiryMonth' => $credential->expMonth, 'expiryYear' => $credential->expYear);
			$payload['mpiData'] = array_filter(array('directoryResponse' => 'Y', 'authenticationResponse' => 'Y', 'tokenAuthenticationVerificationValue' => $credential->cryptogram, 'eci' => $credential->eci), 'strlen');
			$payload['shopperInteraction'] = 'Ecommerce';
		}

		$response = self::json('POST', self::base($ctx->settings).'/payments', self::headers($ctx->settings, Commerce2PaymentService::getRequestKey($ctx->paymentId)), $payload);

		if ($response['status'] === 0) {
			return self::unreachable($response, 'Adyen');
		}

		$body = is_array($response['body']) ? $response['body'] : array();
		$psp = (string) ($body['pspReference'] ?? '');
		$result = (string) ($body['resultCode'] ?? '');
		$raw = array_intersect_key($body, array_flip(array('pspReference', 'resultCode', 'refusalReason', 'refusalReasonCode', 'amount')));

		if ($result === 'Authorised') {
			$amount = $ctx->amount;
			if (isset($body['amount']['value'])) {
				$amount = (float) $body['amount']['value'] / Commerce2PaymentService::toMinor(1, $ctx->currency);
			}
			return Commerce2PaymentOutcome::paid($psp, $amount, (string) ($body['amount']['currency'] ?? $ctx->currency), $raw);
		}

		if (in_array($result, array('RedirectShopper', 'ChallengeShopper', 'IdentifyShopper'), true) && !empty($body['action']['url']) && strtoupper((string) ($body['action']['method'] ?? 'GET')) === 'GET') {
			return Commerce2PaymentOutcome::requiresAction($psp, (string) $body['action']['url'], $raw);
		}

		if (in_array($result, array('Pending', 'Received'), true)) {
			return Commerce2PaymentOutcome::requiresAction($psp, $ctx->cancelUrl, $raw);
		}

		if ($response['status'] >= 400) {
			return Commerce2PaymentOutcome::declined('Adyen refused the request: '.(string) ($body['message'] ?? ('HTTP '.$response['status'])), (string) ($body['errorCode'] ?? 'processing_error'), null, $raw);
		}

		$code = in_array($result, array('RedirectShopper', 'ChallengeShopper', 'IdentifyShopper'), true) ? 'authentication_required' : self::declineCode((string) ($body['refusalReason'] ?? ''));
		return Commerce2PaymentOutcome::declined('The payment was refused'.(!empty($body['refusalReason']) ? ': '.$body['refusalReason'] : '').'.', $code, $psp ?: null, $raw);
	}

	public function refundDelegatedPayment($payment, $settings) {
		$response = self::json('POST', self::base($settings).'/payments/'.rawurlencode((string) $payment->transaction_id).'/refunds', self::headers($settings, Commerce2PaymentService::getRequestKey($payment->id, 'refund')), array(
			'merchantAccount' => trim((string) $settings->get('merchant_account', '')),
			'amount'          => array('value' => self::minor($payment->amount, $payment->currency), 'currency' => strtoupper((string) $payment->currency)),
			'reference'       => 'refund-'.(int) $payment->id,
		));
		if (self::ok($response) && ($response['body']['status'] ?? '') === 'received') {
			return Commerce2PaymentOutcome::refunded((string) $payment->transaction_id, array('refund' => (string) ($response['body']['pspReference'] ?? '')));
		}
		return Commerce2PaymentOutcome::failed('Adyen refused the refund: '.(string) ($response['body']['message'] ?? ('HTTP '.$response['status'])));
	}

	public function cancelDelegatedPayment($payment, $settings) {
		$response = self::json('POST', self::base($settings).'/payments/'.rawurlencode((string) $payment->transaction_id).'/cancels', self::headers($settings, Commerce2PaymentService::getRequestKey($payment->id, 'cancel')), array(
			'merchantAccount' => trim((string) $settings->get('merchant_account', '')),
			'reference'       => 'cancel-'.(int) $payment->id,
		));
		if (self::ok($response) && ($response['body']['status'] ?? '') === 'received') {
			return Commerce2PaymentOutcome::cancelled('canceled at Adyen');
		}
		return Commerce2PaymentOutcome::failed('Adyen did not cancel: '.(string) ($response['body']['message'] ?? ('HTTP '.$response['status'])));
	}

	/** Back from 3-D Secure: Adyen's redirectResult, redeemed at /payments/details. */
	protected function retrieveDelegated($payment, $settings, array $params) {
		$redirectResult = isset($params['redirectResult']) ? (string) $params['redirectResult'] : '';
		if ($redirectResult === '') {
			return Commerce2PaymentOutcome::pending((string) $payment->transaction_id, 'no redirectResult');
		}
		$response = self::json('POST', self::base($settings).'/payments/details', self::headers($settings, Commerce2PaymentService::getRequestKey($payment->id, 'details')), array('details' => array('redirectResult' => $redirectResult)));
		$body = is_array($response['body']) ? $response['body'] : array();
		if (($body['resultCode'] ?? '') === 'Authorised') {
			return Commerce2PaymentOutcome::paid((string) ($body['pspReference'] ?? $payment->transaction_id), (float) $payment->amount, (string) $payment->currency, array('resultCode' => 'Authorised'));
		}
		if (in_array($body['resultCode'] ?? '', array('Refused', 'Cancelled', 'Error'), true)) {
			return Commerce2PaymentOutcome::failed('Adyen: '.$body['resultCode'], array('resultCode' => $body['resultCode']));
		}
		return Commerce2PaymentOutcome::pending((string) $payment->transaction_id, 'Adyen: '.(string) ($body['resultCode'] ?? ('HTTP '.$response['status'])));
	}

	protected static function base($settings) {
		if (self::isTest($settings)) {
			return 'https://checkout-test.adyen.com/'.self::API_VERSION;
		}
		return 'https://'.trim((string) $settings->get('live_prefix', '')).'-checkout-live.adyenpayments.com/checkout/'.self::API_VERSION;
	}

	protected static function headers($settings, $idempotencyKey) {
		return array('x-api-key: '.trim((string) $settings->get('api_key', '')), 'Idempotency-Key: '.$idempotencyKey);
	}

	/** Adyen's refusal reasons in the protocols' decline words. */
	protected static function declineCode($reason) {
		$map = array('Not enough balance' => 'insufficient_funds', 'Expired Card' => 'expired_card', 'CVC Declined' => 'incorrect_cvc', 'Blocked Card' => 'card_declined', 'FRAUD' => 'fraudulent', 'Withdrawal amount exceeded' => 'card_velocity_exceeded');
		return isset($map[$reason]) ? $map[$reason] : 'card_declined';
	}

}
