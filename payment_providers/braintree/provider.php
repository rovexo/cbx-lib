<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderBraintree — the TOKENIZE → SERVER-CHARGE flow (distinct from Stripe's client-confirm).
 *
 * Flow shape (Braintree, and the same as Authorize.Net Accept.js / Adyen sessions):
 *   1. startPayment() asks Braintree for a CLIENT TOKEN and hands it to the bridge (getClientAssets loads
 *      Braintree.js / the Drop-in). The client collects card data and Braintree returns a payment NONCE.
 *   2. The bridge's 'tokenize' handler POSTs the nonce to our /confirm endpoint.
 *   3. confirmPayment() creates a SALE transaction server-side with the nonce (the SERVER charges — not a
 *      client SDK), for the FROZEN amount, then settles. 3DS is handled by Braintree's client SDK before the
 *      nonce is produced (or via a verification card during sale).
 *
 * This differs from Stripe in WHO charges: Stripe confirms client-side and we verify; Braintree hands us a
 * nonce and WE charge. The framework handles both through the same confirm endpoint + applyOutcome.
 *
 * Requires the Braintree PHP SDK (or the raw GraphQL/API); this class implements the flow + the API-call
 * SEAMS (createClientToken / sale), which a deployment wires to the SDK. Verified structurally; a live charge
 * needs real merchant credentials (like Stripe's live path).
 *
 * Settings: merchant_id, public_key, private_key, tokenization_key (Google Pay for AI agents), input_mode
 * (fixed 'tokenize').
 *
 * AI agents' delegated payments (Commerce2DelegatedPaymentProvider) go through Braintree's GraphQL API over
 * plain HTTPS - no SDK needed:
 *   ACP vault token   Braintree hosts ACP's delegate_payment (PayPal "Agent Ready"); the token is a
 *                     single-use payment method nonce (tokencc_...) charged with chargePaymentMethod.
 *   Google Pay        gateway "braintree" with the tokenization key; the token Google returns holds a
 *                     Braintree nonce (androidPayCards[0].nonce), charged the same way.
 * No network tokens here (Braintree's "bring your own token" needs account enablement), no server-side 3-D
 * Secure (an issuer that insists declines - the agent hands the buyer to the store's checkout).
 *
 * @see developer.paypal.com/agent-ready/agentic-commerce-protocol, developer.paypal.com/agent-ready/universal-commerce-protocol-with-braintree
 */
class Commerce2ProviderBraintree extends Commerce2PaymentProviderBase implements Commerce2DelegatedPaymentProvider {

	public function getKey() {
		return 'braintree';
	}

	public function getTitle() {
		return KText::_('COMMERCE2_PAYMENT_BRAINTREE_TITLE');
	}

	public function getSettingKeys() {
		return array('merchant_id', 'public_key', 'private_key', 'tokenization_key');
	}

	public function getSecretSettingKeys() {
		return array('private_key');
	}

	public function isConfigured($settings) {
		return trim((string) $settings->get('private_key', '')) !== ''
			&& trim((string) $settings->get('merchant_id', '')) !== '';
	}

	public function getInputMode() {
		return 'embedded';
	}

	public function getClientAssets($settings) {
		// Braintree.js / Drop-in; the bridge's 'tokenize' handler drives it. The client token is per-attempt,
		// so it travels in the start result's client payload, not here.
		return array(
			'scripts' => array(
				'https://js.braintreegateway.com/web/dropin/1.42.0/js/dropin.min.js',
			),
			'config'  => array('flow' => 'tokenize'),
		);
	}

	/**
	 * Start: fetch a client token and hand it (+ the tokenize flow marker) to the bridge. No charge yet — the
	 * charge happens in confirmPayment once the client returns a nonce.
	 */
	public function startPayment(Commerce2PaymentContext $ctx) {

		if ($this->isConfigured($ctx->settings) == false) {
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_PROVIDER_UNAVAILABLE'));
		}

		$clientToken = $this->createClientToken($ctx);
		if ($clientToken === false) {
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}

		return Commerce2PaymentResult::embedded(array(
			'flow' => 'tokenize',
			'clientToken' => $clientToken,
		), 'pending');
	}

	/**
	 * Confirm: the client returned a payment nonce; create a SALE for the frozen amount server-side and settle
	 * on success. The amount is ours (never the client's); the nonce is single-use.
	 */
	public function confirmPayment(Commerce2PaymentContext $ctx, $client) {

		$nonce = isset($client['nonce']) ? (string) $client['nonce'] : '';
		if ($nonce === '' && !empty($client['token'])) {
			$nonce = (string) $client['token']; // some Drop-in configs post as `token`
		}
		if ($nonce === '') {
			return Commerce2PaymentOutcome::failed('no payment nonce');
		}

		$sale = $this->sale($ctx, $nonce);
		if ($sale === false) {
			return Commerce2PaymentOutcome::pending(null, 'could not reach the gateway');
		}
		if (empty($sale['success'])) {
			return Commerce2PaymentOutcome::failed(isset($sale['message']) ? $sale['message'] : KText::_('COMMERCE2_PAYMENT_CARD_ERROR'), $sale);
		}

		return Commerce2PaymentOutcome::paid(
			isset($sale['transaction_id']) ? $sale['transaction_id'] : null,
			isset($sale['amount']) ? (float) $sale['amount'] : $ctx->amount,
			isset($sale['currency']) ? $sale['currency'] : $ctx->currency,
			$sale
		);
	}

	/** The card is charged by confirmPayment() alone, which is not called once the cart is ordered. */
	public function withdrawPayment(Commerce2PaymentContext $ctx) { return true; }

	// ================================================================================================
	// Gateway seams — wire these to the Braintree SDK in a deployment. Structurally verified; a live charge
	// needs real credentials, so without them these return false (start/confirm degrade to a friendly error).
	// ================================================================================================

	/**
	 * Ask Braintree for a client token (Braintree_ClientToken::generate). Returns the token string or false.
	 *
	 * @return string|false
	 */
	protected function createClientToken(Commerce2PaymentContext $ctx) {
		$gateway = $this->gateway($ctx->settings);
		if (!$gateway) {
			return false;
		}
		try {
			// return $gateway->clientToken()->generate();
			return $gateway->clientToken()->generate();
		}
		catch (Exception $e) {
			KLog::log('Braintree: client token failed: '.$e->getMessage(), 'error');
			return false;
		}
	}

	/**
	 * Create a sale transaction with the nonce for the frozen amount. Returns a normalized array
	 * {success, transaction_id, amount, currency, message} or false on a transport error.
	 *
	 * @return array|false
	 */
	protected function sale(Commerce2PaymentContext $ctx, $nonce) {
		$gateway = $this->gateway($ctx->settings);
		if (!$gateway) {
			return false;
		}
		try {
			$result = $gateway->transaction()->sale(array(
				'amount' => number_format($ctx->amount, 2, '.', ''),
				'paymentMethodNonce' => $nonce,
				'orderId' => (string) $ctx->orderNumber,
				'options' => array('submitForSettlement' => true),
			));

			if (!empty($result->success)) {
				$txn = $result->transaction;
				return array(
					'success' => true,
					'transaction_id' => isset($txn->id) ? $txn->id : null,
					'amount' => isset($txn->amount) ? $txn->amount : $ctx->amount,
					'currency' => isset($txn->currencyIsoCode) ? $txn->currencyIsoCode : $ctx->currency,
				);
			}
			return array('success' => false, 'message' => isset($result->message) ? $result->message : 'declined');
		}
		catch (Exception $e) {
			KLog::log('Braintree: sale failed: '.$e->getMessage(), 'error');
			return false;
		}
	}

	/**
	 * Build the Braintree gateway from settings. Returns null unless the SDK is installed AND credentials are
	 * present — so a shop without the SDK gets a clean "unavailable", never a fatal.
	 *
	 * @return object|null
	 */
	protected function gateway($settings) {
		if (class_exists('Braintree\\Gateway') == false) {
			return null;
		}
		$merchantId = trim((string) $settings->get('merchant_id', ''));
		$publicKey  = trim((string) $settings->get('public_key', ''));
		$privateKey = trim((string) $settings->get('private_key', ''));
		if ($merchantId === '' || $privateKey === '') {
			return null;
		}
		$class = 'Braintree\\Gateway';
		return new $class(array(
			'environment' => $settings->get('input_mode') === 'production' ? 'production' : 'sandbox',
			'merchantId'  => $merchantId,
			'publicKey'   => $publicKey,
			'privateKey'  => $privateKey,
		));
	}

	// ---- AI agents' delegated payments (GraphQL over HTTPS) -----------------------------------------

	const GRAPHQL_VERSION = '2019-01-01';

	public function getDelegatedCredentialTypes($settings) {
		if (!$this->isConfigured($settings) || trim((string) $settings->get('public_key', '')) === '') {
			return array();
		}
		$types = array(Commerce2DelegatedCredential::TYPE_SHARED_PAYMENT_TOKEN);
		if (trim((string) $settings->get('tokenization_key', '')) !== '') {
			$types[] = Commerce2DelegatedCredential::TYPE_GOOGLE_PAY;
		}
		return $types;
	}

	public function getDelegatedHandlerConfig($type, $settings) {
		$merchantId = trim((string) $settings->get('merchant_id', ''));
		if ($type === Commerce2DelegatedCredential::TYPE_GOOGLE_PAY) {
			return array('parameters' => array(
				'gateway'              => 'braintree',
				'braintree:apiVersion' => 'v1',
				'braintree:sdkVersion' => '3.97.0',
				'braintree:merchantId' => $merchantId,
				'braintree:clientKey'  => trim((string) $settings->get('tokenization_key', '')),
			));
		}
		$test = ((string) $settings->get('__test_mode', '1') !== '0');
		return array('psp' => 'braintree', 'merchant_id' => $merchantId, 'environment' => $test ? 'test' : 'production');
	}

	public function chargeDelegatedCredential(Commerce2PaymentContext $ctx, Commerce2DelegatedCredential $credential) {

		$nonce = $credential->token;
		if ($credential->type === Commerce2DelegatedCredential::TYPE_GOOGLE_PAY) {
			$decoded = json_decode($credential->token, true);
			$nonce = (string) ($decoded['androidPayCards'][0]['nonce'] ?? ($decoded['nonce'] ?? ''));
			if ($nonce === '') {
				return Commerce2PaymentOutcome::declined('The Google Pay token holds no Braintree nonce (tokenization gateway "braintree").', 'invalid_token');
			}
		}
		elseif ($credential->type !== Commerce2DelegatedCredential::TYPE_SHARED_PAYMENT_TOKEN) {
			return Commerce2PaymentOutcome::declined('Braintree cannot charge this kind of credential here.', 'unsupported_credential');
		}

		$response = self::graphql($ctx->settings, 'mutation Charge($input: ChargePaymentMethodInput!) { chargePaymentMethod(input: $input) { transaction { id status amount { value currencyCode } } } }', array('input' => array(
			'paymentMethodId' => $nonce,
			'transaction'     => array('amount' => number_format($ctx->amount, 2, '.', ''), 'orderId' => (string) $ctx->orderNumber),
		)), Commerce2PaymentService::getRequestKey($ctx->paymentId));

		if ($response['status'] === 0) {
			return Commerce2PaymentOutcome::declined('Braintree could not be reached: '.$response['error'], 'processing_error');
		}

		$txn = $response['body']['data']['chargePaymentMethod']['transaction'] ?? null;
		$status = is_array($txn) ? (string) ($txn['status'] ?? '') : '';
		$raw = is_array($txn) ? array('id' => $txn['id'] ?? null, 'status' => $status) : array();

		if (in_array($status, array('SUBMITTED_FOR_SETTLEMENT', 'SETTLING', 'SETTLED', 'SETTLEMENT_PENDING'), true)) {
			return Commerce2PaymentOutcome::paid((string) $txn['id'], (float) ($txn['amount']['value'] ?? $ctx->amount), (string) ($txn['amount']['currencyCode'] ?? $ctx->currency), $raw);
		}

		$message = (string) ($response['body']['errors'][0]['message'] ?? ($status !== '' ? 'Braintree: '.$status : 'Braintree answered HTTP '.$response['status']));
		$code = ($status === 'GATEWAY_REJECTED') ? 'fraudulent' : (($status === 'PROCESSOR_DECLINED') ? 'card_declined' : 'invalid_token');
		return Commerce2PaymentOutcome::declined($message, $code, is_array($txn) ? (string) ($txn['id'] ?? '') : null, $raw);
	}

	public function refundDelegatedPayment($payment, $settings) {
		// reverseTransaction voids what is not settled yet and refunds what is.
		$response = self::graphql($settings, 'mutation Reverse($input: ReverseTransactionInput!) { reverseTransaction(input: $input) { reversal { ... on Transaction { id status } ... on Refund { id status } } } }',
			array('input' => array('transactionId' => (string) $payment->transaction_id)), Commerce2PaymentService::getRequestKey($payment->id, 'refund'));
		$reversal = $response['body']['data']['reverseTransaction']['reversal'] ?? null;
		if (is_array($reversal) && !empty($reversal['id'])) {
			return Commerce2PaymentOutcome::refunded((string) $payment->transaction_id, array('reversal' => (string) $reversal['id']));
		}
		return Commerce2PaymentOutcome::failed('Braintree refused the refund: '.(string) ($response['body']['errors'][0]['message'] ?? ('HTTP '.$response['status'])));
	}

	public function cancelDelegatedPayment($payment, $settings) {
		return Commerce2PaymentOutcome::failed('Braintree payments do not wait for the buyer; refund it instead.');
	}

	/**
	 * One GraphQL call (Basic auth with the public and private key). Braintree's GraphQL API takes no
	 * idempotency key; $idempotencyKey only names the call in the log.
	 *
	 * @return array Commerce2DelegatedHttp::request(), body always an array
	 */
	protected static function graphql($settings, $query, array $variables, $idempotencyKey) {
		$test = ((string) $settings->get('__test_mode', '1') !== '0');
		$url = $test ? 'https://payments.sandbox.braintree-api.com/graphql' : 'https://payments.braintree-api.com/graphql';
		$response = Commerce2DelegatedHttp::request('POST', $url, array(
			'Authorization: Basic '.base64_encode(trim((string) $settings->get('public_key', '')).':'.trim((string) $settings->get('private_key', ''))),
			'Braintree-Version: '.self::GRAPHQL_VERSION,
			'Content-Type: application/json',
		), json_encode(array('query' => $query, 'variables' => $variables), JSON_UNESCAPED_SLASHES));
		$response['body'] = is_array($response['body']) ? $response['body'] : array();
		return $response;
	}

}
