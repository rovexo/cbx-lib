<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderSquare - card payments through Square, on the shop's own payment page (Square's Web Payments SDK).
 * Everything server-side goes over Square's REST API (Square-Version API_VERSION) - no SDK.
 *
 * CHECKOUT
 *   1. startPayment() reads the location (the setting, else the merchant's first active location) and refuses, before
 *      anything is charged, an order whose currency the location does not take - a Square location has exactly one. It
 *      hands the page the application id, the location and what the bank may know of the buyer.
 *   2. The page (views/commerce2payment/tmpl/square.php, configbox/payments/squarecard) attaches Square's card form, its
 *      fields in Square's frame. Pay tokenizes the card with the verification details (amount, currency, intent CHARGE,
 *      the billing contact): Square runs the bank's check (3-D Secure / SCA) over the page where the bank or the seller's
 *      risk rules want it, before it hands out the token.
 *   3. confirmPayment() charges the token for the frozen amount (CreatePayment, autocomplete: the money is taken at
 *      once). A payment in another currency or for less is refunded on the spot and declined.
 *
 * The payment's reference_id is the ledger row's request key (Commerce2PaymentService::getRequestKey()): a key only this
 * store can make, so that a webhook, the payment page's /status and the daily tidying find the payment even when the answer
 * to the charge was lost (getPaymentStatus() looks through the location's payments since the attempt began) - and a second
 * store on the same Square account is left alone. The ledger's transaction_id is Square's payment id.
 *
 * WEBHOOKS (a subscription in the Developer Console, Webhooks, with payment.created and payment.updated; the address is
 * shown under the settings). Square signs the notification URL followed by the raw body: x-square-hmacsha256-signature =
 * base64 of HMAC-SHA256 with the subscription's signature key. The URL is the one this store hands out (getWebhookUrl(),
 * the public address for payment messages included) - or, where a proxy changed nothing, the address the request came to.
 * A failed signature is answered with 400. A notification only says that something happened: the payment is read with
 * GetPayment, and only a payment with this store's key counts. Every verified notification fires
 * onCbxSquareNotification($type, $event, $orderId) for a store's own handling.
 *
 * Test mode: the provider row's, which picks the sandbox (connect.squareupsandbox.com, sandbox.web.squarecdn.com). The
 * sandbox's keys do not work in production and the other way round.
 *
 * Events: onCbxSquarePaymentRequest(&$request, $ctx) before a checkout charge; onCbxSquareNotification($type, $event,
 * $orderId) after a verified webhook. The page's script fires cbx:square-options and cbx:square-verification.
 *
 * The classic checkout's Square (payments/providers/square, Square's hosted payment link) is a provider of its own.
 *
 * @see docs/admin-guide/commerce/set-up-square.md
 * @see https://developer.squareup.com/docs/web-payments/take-card-payment
 */
class Commerce2ProviderSquare extends Commerce2DelegatedProviderBase {

	const PROVIDER_KEY = 'square';

	const API_VERSION = '2025-01-23';

	const HOST_TEST = 'https://connect.squareupsandbox.com';
	const HOST_LIVE = 'https://connect.squareup.com';

	/** Square's Web Payments SDK; it sets window.Square */
	const SDK_TEST = 'https://sandbox.web.squarecdn.com/v1/square.js';
	const SDK_LIVE = 'https://web.squarecdn.com/v1/square.js';

	/** Square's error codes, as the decline codes of Commerce2PaymentOutcome */
	const DECLINE_CODES = array(
		'GENERIC_DECLINE' => 'card_declined', 'CARD_DECLINED' => 'card_declined', 'CARD_DECLINED_CALL_ISSUER' => 'card_declined',
		'CARD_DECLINED_VERIFICATION_REQUIRED' => 'card_declined', 'VERIFY_CVV_FAILURE' => 'incorrect_cvc', 'CVV_FAILURE' => 'incorrect_cvc',
		'VERIFY_AVS_FAILURE' => 'card_declined', 'ADDRESS_VERIFICATION_FAILURE' => 'card_declined', 'INVALID_EXPIRATION' => 'expired_card',
		'CARD_EXPIRED' => 'expired_card', 'EXPIRATION_FAILURE' => 'expired_card', 'INSUFFICIENT_FUNDS' => 'insufficient_funds',
		'INVALID_CARD' => 'invalid_card', 'INVALID_CARD_DATA' => 'invalid_card', 'CARD_NOT_SUPPORTED' => 'card_declined',
		'CARD_TOKEN_EXPIRED' => 'invalid_token', 'CARD_TOKEN_USED' => 'invalid_token', 'TRANSACTION_LIMIT' => 'card_declined',
		'PAYMENT_LIMIT_EXCEEDED' => 'card_declined', 'BAD_EXPIRATION' => 'expired_card', 'INVALID_ACCOUNT' => 'card_declined',
		'INVALID_PIN' => 'card_declined', 'ALLOWABLE_PIN_TRIES_EXCEEDED' => 'card_declined', 'CHIP_INSERTION_REQUIRED' => 'card_declined',
		'INVALID_POSTAL_CODE' => 'card_declined', 'CURRENCY_MISMATCH' => 'currency_not_supported', 'UNSUPPORTED_CURRENCY' => 'currency_not_supported',
	);

	/** @var array[] token => the locations, read once per request */
	protected static $locations = array();

	public function getKey() {
		return self::PROVIDER_KEY;
	}

	public function getTitle() {
		return KText::_('COMMERCE2_PAYMENT_SQUARE_TITLE', 'Square');
	}

	protected function getFields() {
		$keysHelp = array('COMMERCE2_PAYMENT_SQUARE_KEYS_HELP', 'In the Square Developer Console under your application, Credentials. The sandbox has an application ID and an access token of its own.');
		return array(
			'application_id'        => array('label' => array('COMMERCE2_PAYMENT_SQUARE_APPLICATION_ID', 'Application ID'), 'required' => true, 'help' => $keysHelp),
			'access_token'          => array('secret' => true, 'label' => array('COMMERCE2_PAYMENT_SQUARE_ACCESS_TOKEN', 'Access token'), 'required' => true),
			'location_id'           => array('label' => array('COMMERCE2_PAYMENT_SQUARE_LOCATION_ID', 'Location ID'),
				'help' => array('COMMERCE2_PAYMENT_SQUARE_LOCATION_ID_HELP', 'The location payments are booked to (Developer Console, Locations). Empty: your first active location. A location takes one currency: orders in another currency cannot be paid with Square.')),
			'webhook_signature_key' => array('secret' => true, 'label' => array('COMMERCE2_PAYMENT_SQUARE_SIGNATURE_KEY', 'Webhook signature key'),
				'help' => array('COMMERCE2_PAYMENT_SQUARE_SIGNATURE_KEY_HELP', 'Shown in the Developer Console with the webhook subscription for the address below.')),
		);
	}

	protected function getSettingsHint() {
		return KText::_('COMMERCE2_PAYMENT_SQUARE_HINT', 'Customers pay by card in Square\'s card form on your payment page, with the bank\'s check (3-D Secure) where the bank asks for it. Test mode uses the Square sandbox and needs the sandbox\'s keys.');
	}

	protected function renderSettingsFooter($settings) {
		$id = 'ps_'.$this->getKey().'_webhook_url';
		return '<div class="cb-field property-type-string property-name-webhook_url">'
			.'<div class="property-label"><label for="'.$id.'">'.hsc(KText::_('COMMERCE2_PAYMENT_SQUARE_WEBHOOK_URL', 'Webhook URL')).'</label></div>'
			.'<div class="property-body"><input class="form-control" type="text" id="'.$id.'" readonly value="'.hsc(self::getWebhookUrl()).'" />'
			.'<div class="form-text">'.hsc(KText::_('COMMERCE2_PAYMENT_SQUARE_WEBHOOK_URL_HELP', 'In the Square Developer Console under Webhooks, Subscriptions, add a subscription with exactly this address and the events payment.created and payment.updated, then copy its signature key above. A payment then reaches the shop even when the customer closes the browser.')).'</div>'
			.'</div></div>';
	}

	/** @return string The address Square calls - and signs: the subscription must name exactly this one */
	public static function getWebhookUrl() {
		return ConfigboxPaymentUrls::canonicalWebhookUrl(self::PROVIDER_KEY, 'commerce2payment');
	}

	// ================================================================================================
	// Checkout
	// ================================================================================================

	/** Offered to people in the checkout */
	public function isAgentOnly($settings = null) {
		return false;
	}

	public function getInputMode() {
		return 'embedded';
	}

	public function supportsWebhook() {
		return true;
	}

	public function isTestMode($settings) {
		return (string) $settings->get('__test_mode', '') === '1';
	}

	/** The daily tidying asks Square about payments whose answer was lost: no job of the store's server is needed */
	public function needsScheduledCheck($settings) {
		return false;
	}

	public function getClientAssets($settings) {
		return array('config' => array(
			'part'   => 'square',
			'module' => 'configbox/payments/squarecard',
			'locale' => str_replace('_', '-', (string) KText::getLanguageTag()),
		));
	}

	public function getPaymentNote($settings) {
		return KText::_('COMMERCE2_PAYMENT_SQUARE_NOTE', 'You pay by card on this page; your card details go straight to Square.');
	}

	/**
	 * Our page with Square's card form. Nothing is charged before the customer presses Pay; an order in a currency the
	 * location does not take is refused here.
	 */
	public function startPayment(Commerce2PaymentContext $ctx) {

		self::useTestMode($ctx->settings, $ctx->testMode);

		if ($this->isConfigured($ctx->settings) == false) {
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_PROVIDER_UNAVAILABLE'));
		}

		$location = $this->getLocation($ctx->settings);
		if ($location === false) {
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}
		if (strcasecmp($location['currency'], (string) $ctx->currency) !== 0) {
			KLog::log('Square: the location "'.$location['id'].'" takes '.$location['currency'].', order '.$ctx->orderId.' is in '.$ctx->currency.'. No payment.', 'error');
			return Commerce2PaymentResult::failed(self::currencyRefusal($ctx->currency));
		}

		return Commerce2PaymentResult::embedded(array(
			'flow'          => 'form',
			'applicationId' => trim((string) $ctx->settings->get('application_id', '')),
			'locationId'    => $location['id'],
			'amount'        => self::major($ctx->amount, $ctx->currency),
			'currency'      => strtoupper((string) $ctx->currency),
			'testMode'      => (bool) $ctx->testMode,
			// The sandbox's script for the sandbox's application id: each refuses the other's
			'sdk'           => $ctx->testMode ? self::SDK_TEST : self::SDK_LIVE,
			'billingContact' => self::getBillingContact($ctx),
		));
	}

	/**
	 * Pay was pressed: the card form's token (the bank's check done where it was wanted) is charged for the frozen amount.
	 */
	public function confirmPayment(Commerce2PaymentContext $ctx, $client) {

		self::useTestMode($ctx->settings, $ctx->testMode);

		$token = (string) ($client['token'] ?? '');
		if (!preg_match('/^[A-Za-z0-9_:\-]{1,192}$/', $token)) {
			return Commerce2PaymentOutcome::declined(KText::_('COMMERCE2_PAYMENT_DECLINED_TITLE', 'The card was declined.'), 'invalid_token');
		}

		$location = $this->getLocation($ctx->settings);
		if ($location === false) {
			return Commerce2PaymentOutcome::declined('Square could not be reached.', 'processing_error');
		}
		if (strcasecmp($location['currency'], (string) $ctx->currency) !== 0) {
			return Commerce2PaymentOutcome::declined(self::currencyRefusal($ctx->currency), 'currency_not_supported');
		}

		$requestKey = Commerce2PaymentService::getRequestKey($ctx->paymentId);
		$request = array(
			// One charge per token: the same token sent again gets the same payment back
			'idempotency_key' => substr('cbx-'.(int) $ctx->paymentId.'-'.hash('sha256', $requestKey.'|'.$token), 0, 45),
			'source_id'       => $token,
			'amount_money'    => array('amount' => self::minor($ctx->amount, $ctx->currency), 'currency' => strtoupper((string) $ctx->currency)),
			'location_id'     => $location['id'],
			'autocomplete'    => true,
			'reference_id'    => $requestKey,
			'note'            => mb_substr(KText::sprintf('COMMERCE2_PAYMENT_STRIPE_LINE_NAME', (string) $ctx->orderNumber), 0, 500),
		);
		$email = trim((string) ($ctx->payerEmail ?: ($ctx->billing['email'] ?? '')));
		if ($email !== '') {
			$request['buyer_email_address'] = $email;
		}
		KenedoObserver::triggerEvent('onCbxSquarePaymentRequest', array(&$request, $ctx));

		$response = self::api($ctx->settings, 'POST', '/v2/payments', $request);
		$payment = $response['body']['payment'] ?? null;

		// No answer: the charge may have gone through. The page waits, and /status looks for it
		if (!is_array($payment) && ($response['status'] === 0 || $response['status'] >= 500)) {
			KLog::log('Square: no answer to the charge of order '.$ctx->orderId.' ('.($response['error'] ?: 'HTTP '.$response['status']).'). The payment is asked for again.', 'error');
			return Commerce2PaymentOutcome::pending(null, 'Square did not answer');
		}

		if (!is_array($payment)) {
			$error = (array) ($response['body']['errors'][0] ?? array());
			$code = (string) ($error['code'] ?? '');
			KLog::log('Square refused the charge of order '.$ctx->orderId.': '.self::errorOf($response), 'payment');
			// The store's keys or location are at fault, not the card
			if (in_array($response['status'], array(401, 403), true) || ($error['category'] ?? '') === 'AUTHENTICATION_ERROR') {
				return Commerce2PaymentOutcome::declined(self::errorOf($response), 'processing_error');
			}
			return Commerce2PaymentOutcome::declined(KText::_('COMMERCE2_PAYMENT_DECLINED_TITLE', 'The card was declined.'), self::DECLINE_CODES[$code] ?? 'card_declined', null,
				array('square' => array('error' => $code, 'detail' => (string) ($error['detail'] ?? ''))));
		}

		$outcome = self::paymentOutcome($payment, $response);

		// Money in another currency or too little: given back at once, never kept for an order that is refused
		if ($outcome->status === 'paid' && (strcasecmp((string) $outcome->currency, (string) $ctx->currency) !== 0 || round((float) $outcome->amount, 2) < round((float) $ctx->amount, 2))) {
			KLog::log('Square charged '.$outcome->amount.' '.$outcome->currency.' for order '.$ctx->orderId.' ('.$ctx->amount.' '.$ctx->currency.'). Refunded.', 'error');
			$this->refund($ctx->settings, $payment, (int) $ctx->paymentId);
			return Commerce2PaymentOutcome::declined(self::currencyRefusal($ctx->currency), 'currency_not_supported', $outcome->transactionId, $outcome->raw);
		}

		return $outcome;
	}

	/**
	 * How the order's latest attempt stands at Square: its payments, found by the attempt's key. Asked by the payment
	 * page while it waits, and by the daily tidying.
	 */
	public function getPaymentStatus(Commerce2PaymentContext $ctx) {

		self::useTestMode($ctx->settings, $ctx->testMode);

		$attempt = self::getAttempt((int) $ctx->paymentId);
		if (!$attempt || in_array($attempt->status, array('paid', 'cancelled', 'failed'), true)) {
			return parent::getPaymentStatus($ctx);
		}

		$payments = $this->findPayments($ctx->settings, $attempt);
		if ($payments === false) {
			return Commerce2PaymentOutcome::pending($attempt->transaction_id ?: null, 'Square could not be asked');
		}

		foreach ($payments as $payment) {
			if ((string) ($payment['status'] ?? '') === 'COMPLETED') {
				return self::paymentOutcome($payment);
			}
		}

		// The answer to Pay was lost and Square declined: the page says so. Before Pay there is nothing to say.
		if ($attempt->status === 'pending' && $payments) {
			return self::paymentOutcome($payments[0]);
		}

		return parent::getPaymentStatus($ctx);
	}

	/**
	 * Takes the attempt back: cancels what Square holds and has not completed. False where money came in or Square cannot
	 * be asked. Before Pay there is nothing at Square.
	 */
	public function withdrawPayment(Commerce2PaymentContext $ctx) {

		self::useTestMode($ctx->settings, $ctx->testMode);

		$attempt = self::getAttempt((int) $ctx->paymentId);
		if (!$attempt) {
			return false;
		}

		$payments = $this->findPayments($ctx->settings, $attempt);
		if ($payments === false) {
			return false;
		}

		foreach ($payments as $payment) {
			$status = (string) ($payment['status'] ?? '');
			if ($status === 'COMPLETED') {
				return false;
			}
			if ($status === 'APPROVED' || $status === 'PENDING') {
				$response = self::api($ctx->settings, 'POST', '/v2/payments/'.rawurlencode((string) $payment['id']).'/cancel', new stdClass());
				if (!self::ok($response)) {
					self::logRefusal('to cancel payment '.$payment['id'], $response);
					return false;
				}
			}
		}

		return true;
	}

	// ================================================================================================
	// Webhooks
	// ================================================================================================

	public function handleCallback(Commerce2PaymentCallback $req) {

		if ($req->source !== Commerce2PaymentCallback::SOURCE_WEBHOOK) {
			// Nobody comes back from Square: the page never leaves the shop
			return Commerce2PaymentOutcome::pending(null, 'no return from Square');
		}

		// Never an order named in the address
		$req->orderId = 0;
		$req->paymentId = 0;

		self::useTestMode($req->settings, $req->testMode);

		$ignored = Commerce2PaymentOutcome::pending(null, 'ignored');
		$ignored->ackBody = 'ignored';

		if (!$this->isSignedWebhook($req)) {
			$refused = Commerce2PaymentOutcome::pending(null, 'invalid signature');
			$refused->ackStatus = 400;
			$refused->ackBody = 'invalid signature';
			return $refused;
		}

		$event = json_decode((string) $req->rawBody, true);
		$type = is_array($event) ? (string) ($event['type'] ?? '') : '';
		$squareId = (string) ($event['data']['object']['payment']['id'] ?? ($event['data']['id'] ?? ''));

		if (strpos($type, 'payment.') !== 0 || !preg_match('/^[A-Za-z0-9_\-]{1,192}$/', $squareId)) {
			KenedoObserver::triggerEvent('onCbxSquareNotification', array($type, $event, 0));
			return $ignored;
		}

		// What happened is read from Square, never taken from the message
		$response = self::api($req->settings, 'GET', '/v2/payments/'.rawurlencode($squareId));
		if (in_array($response['status'], array(400, 404), true)) {
			KenedoObserver::triggerEvent('onCbxSquareNotification', array($type, $event, 0));
			return $ignored;
		}
		$payment = $response['body']['payment'] ?? null;
		if (!is_array($payment)) {
			throw new Exception('Square could not be asked about payment '.$squareId.' ('.self::errorOf($response).').');
		}

		$attempt = self::findAttempt((string) ($payment['reference_id'] ?? ''), (string) $payment['id']);
		$orderId = $attempt ? (int) $attempt->order_id : 0;

		KenedoObserver::triggerEvent('onCbxSquareNotification', array($type, $event, $orderId));

		if (!$attempt) {
			return $ignored;
		}

		$outcome = self::paymentOutcome($payment);

		// Only money and a final no count; a payment still under way says nothing yet
		if ($outcome->status === 'pending') {
			return $ignored;
		}
		if ($outcome->status !== 'paid' && $attempt->status === 'paid') {
			KLog::log('Square: payment '.$payment['id'].' of order '.$orderId.' is '.($payment['status'] ?? '').', the order is marked paid. Check it in the Square Dashboard.', 'error');
			return $ignored;
		}

		$req->orderId = $orderId;
		$req->paymentId = (int) $attempt->id;
		$outcome->ackBody = 'OK';
		return $outcome;
	}

	/**
	 * Square signs the notification URL followed by the body. The URL is the one this store hands out; where the message
	 * came to the store's address unchanged, that address is the same.
	 *
	 * @param Commerce2PaymentCallback $req
	 * @return bool
	 */
	protected function isSignedWebhook(Commerce2PaymentCallback $req) {

		$key = (string) $req->settings->get('webhook_signature_key', '');
		$signature = trim((string) $req->header('x-square-hmacsha256-signature', ''));
		if ($key === '') {
			KLog::log('Square: a webhook came in, but the webhook signature key is not set in the payment method.', 'error');
			return false;
		}
		if ($signature === '') {
			KLog::log('Square webhook refused: no signature.', 'payment');
			return false;
		}

		$urls = array_unique(array_filter(array(self::getWebhookUrl(), self::requestUrl())));
		foreach ($urls as $url) {
			if (hash_equals(base64_encode(hash_hmac('sha256', $url.(string) $req->rawBody, $key, true)), $signature)) {
				return true;
			}
		}

		KLog::log('Square webhook refused: the signature does not match (the subscription must use the address '.self::getWebhookUrl().').', 'payment');
		return false;
	}

	/** @return string The address this request came to, as the browser or Square wrote it; '' outside a web request */
	protected static function requestUrl() {
		if (empty($_SERVER['HTTP_HOST']) || empty($_SERVER['REQUEST_URI'])) {
			return '';
		}
		$https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
		return ($https ? 'https' : 'http').'://'.$_SERVER['HTTP_HOST'].$_SERVER['REQUEST_URI'];
	}

	/** A message with Square's signature header and event shape, to the webhook address without provider_key */
	public function recognizesWebhook(Commerce2PaymentCallback $req) {
		return (string) $req->header('x-square-hmacsha256-signature', '') !== '' && strpos((string) $req->rawBody, '"merchant_id"') !== false;
	}

	// ================================================================================================
	// Square's API
	// ================================================================================================

	/**
	 * The location payments go to: the setting, else the merchant's first active location.
	 *
	 * @param KStorage $settings
	 * @return array|false {id, currency}; false when Square cannot be reached or refuses the keys
	 */
	protected function getLocation($settings) {

		$cacheKey = hash('sha256', trim((string) $settings->get('access_token', '')).'|'.(self::isTest($settings) ? 'test' : 'live'));
		if (!isset(self::$locations[$cacheKey])) {
			$response = self::api($settings, 'GET', '/v2/locations');
			if (!self::ok($response) || !isset($response['body']['locations'])) {
				self::logRefusal('the locations', $response);
				return false;
			}
			self::$locations[$cacheKey] = (array) $response['body']['locations'];
		}

		$configured = trim((string) $settings->get('location_id', ''));
		foreach (self::$locations[$cacheKey] as $location) {
			$active = strtoupper((string) ($location['status'] ?? 'ACTIVE')) === 'ACTIVE';
			if (($configured !== '' && (string) ($location['id'] ?? '') === $configured) || ($configured === '' && $active)) {
				return array('id' => (string) $location['id'], 'currency' => strtoupper((string) ($location['currency'] ?? '')));
			}
		}

		KLog::log('Square: '.(($configured !== '') ? 'the location "'.$configured.'" is not one of the account\'s.' : 'the account has no active location.'), 'error');
		return false;
	}

	/**
	 * The payments of an attempt, newest first: the location's payments since the attempt began, with its key.
	 *
	 * @param KStorage $settings
	 * @param object   $attempt The cbx_payment row
	 * @return array[]|false
	 */
	protected function findPayments($settings, $attempt) {

		$location = $this->getLocation($settings);
		if ($location === false) {
			return false;
		}

		$key = Commerce2PaymentService::getRequestKey((int) $attempt->id);
		$began = strtotime((string) $attempt->created_at.' UTC') ?: (time() - 86400);
		$query = array('location_id' => $location['id'], 'begin_time' => gmdate('Y-m-d\TH:i:s\Z', $began - 6 * 3600), 'sort_order' => 'DESC', 'limit' => 100);

		$found = array();
		for ($page = 0; $page < 5; $page++) {
			$response = self::api($settings, 'GET', '/v2/payments?'.http_build_query($query));
			if (!self::ok($response)) {
				self::logRefusal('the payments of attempt '.(int) $attempt->id, $response);
				return false;
			}
			foreach ((array) ($response['body']['payments'] ?? array()) as $payment) {
				if (hash_equals($key, (string) ($payment['reference_id'] ?? ''))) {
					$found[] = $payment;
				}
			}
			if (empty($response['body']['cursor'])) {
				break;
			}
			$query['cursor'] = (string) $response['body']['cursor'];
		}

		return $found;
	}

	/**
	 * Gives a completed payment back, all of it.
	 *
	 * @return string|false The refund's id
	 */
	protected function refund($settings, array $payment, $paymentId) {
		$money = (array) ($payment['total_money'] ?? ($payment['amount_money'] ?? array()));
		$response = self::api($settings, 'POST', '/v2/refunds', array(
			'idempotency_key' => substr(Commerce2PaymentService::getRequestKey($paymentId, 'refund').'-'.(string) $payment['id'], 0, 45),
			'payment_id'      => (string) $payment['id'],
			'amount_money'    => array('amount' => (int) ($money['amount'] ?? 0), 'currency' => (string) ($money['currency'] ?? '')),
		));
		$refund = $response['body']['refund'] ?? null;
		if (!self::ok($response) || !is_array($refund) || empty($refund['id'])) {
			self::logRefusal('to refund payment '.$payment['id'], $response);
			return false;
		}
		return (string) $refund['id'];
	}

	/**
	 * A Square payment as an outcome.
	 *
	 * @param array $payment  Square's payment
	 * @param array $response The answer it came with, for the errors of a declined one
	 * @return Commerce2PaymentOutcome
	 */
	protected static function paymentOutcome(array $payment, array $response = array()) {

		$id = (string) ($payment['id'] ?? '');
		$status = (string) ($payment['status'] ?? '');
		$money = (array) ($payment['amount_money'] ?? array());
		$currency = (string) ($money['currency'] ?? '');
		$raw = array('square' => array('id' => $id, 'status' => $status, 'location' => (string) ($payment['location_id'] ?? ''), 'card' => (string) ($payment['card_details']['status'] ?? '')));

		if ($status === 'COMPLETED') {
			$amount = isset($money['amount']) ? (int) $money['amount'] / Commerce2PaymentService::toMinor(1, $currency) : null;
			return Commerce2PaymentOutcome::paid($id, $amount, $currency, $raw);
		}
		if ($status === 'APPROVED' || $status === 'PENDING') {
			return Commerce2PaymentOutcome::pending($id, 'Square: '.$status, $raw);
		}
		if ($status === 'CANCELED') {
			$outcome = Commerce2PaymentOutcome::cancelled('cancelled at Square');
			$outcome->transactionId = $id;
			$outcome->raw = $raw;
			return $outcome;
		}

		// FAILED: the card's or the bank's no
		$code = (string) ($response['body']['errors'][0]['code'] ?? '');
		if ($code !== '') {
			$raw['square']['error'] = $code;
		}
		return Commerce2PaymentOutcome::declined(KText::_('COMMERCE2_PAYMENT_DECLINED_TITLE', 'The card was declined.'), self::DECLINE_CODES[$code] ?? 'card_declined', $id, $raw);
	}

	/**
	 * The attempt a payment belongs to: by the key it carries as its reference_id, else by its id in the ledger.
	 *
	 * @return object|null The cbx_payment row
	 */
	protected static function findAttempt($reference, $squareId) {
		if (preg_match('/^cbx-pay-(\d+)(-[A-Za-z0-9]+)?$/', $reference, $match)) {
			$attempt = self::getAttempt((int) $match[1]);
			if ($attempt && hash_equals(Commerce2PaymentService::getRequestKey((int) $attempt->id), $reference)) {
				return $attempt;
			}
			return null;
		}
		if ($squareId === '') {
			return null;
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_payment` WHERE `provider_key` = :provider AND `transaction_id` = :id ORDER BY `id` DESC LIMIT 1",
			array('provider' => self::PROVIDER_KEY, 'id' => $squareId));
		return $db->loadObject() ?: null;
	}

	/** @return object|null Our ledger row */
	protected static function getAttempt($paymentId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_payment` WHERE `id` = :id AND `provider_key` = :provider", array('id' => (int) $paymentId, 'provider' => self::PROVIDER_KEY));
		return $db->loadObject() ?: null;
	}

	/** What the bank's check gets to know of the buyer, so that fewer buyers are asked to prove it is them */
	protected static function getBillingContact(Commerce2PaymentContext $ctx) {
		$billing = is_array($ctx->billing) ? $ctx->billing : array();
		$get = function ($key) use ($billing) { return trim((string) ($billing[$key] ?? '')); };
		$names = preg_split('/\s+/u', $get('recipient_name'), -1, PREG_SPLIT_NO_EMPTY) ?: array();
		$family = (count($names) > 1) ? array_pop($names) : '';
		return array_filter(array(
			'givenName'    => implode(' ', $names),
			'familyName'   => $family,
			'email'        => $ctx->payerEmail ?: $get('email'),
			'addressLines' => array_values(array_filter(array($get('line1'), $get('line2')), 'strlen')),
			'city'         => $get('city'),
			'postalCode'   => $get('postal_code'),
			'countryCode'  => strtoupper($get('country_code')),
		));
	}

	/** @return string The buyer's reason why Square cannot take this order */
	protected static function currencyRefusal($currency) {
		return KText::sprintf('COMMERCE2_PAYMENT_SQUARE_CURRENCY', strtoupper((string) $currency));
	}

	/** @return string What Square said was wrong */
	protected static function errorOf(array $response) {
		$error = (array) ($response['body']['errors'][0] ?? array());
		$text = trim((string) ($error['code'] ?? '').' '.(string) ($error['detail'] ?? ''));
		return ($text !== '') ? $text : ($response['error'] ?: 'HTTP '.$response['status']);
	}

	protected static function logRefusal($what, array $response) {
		KLog::log('Square refused '.$what.': '.self::errorOf($response), 'error');
	}

	/** The provider row's test mode, for api() */
	protected static function useTestMode($settings, $testMode) {
		$settings->set('__test_mode', $testMode ? '1' : '0');
	}

	/**
	 * One call to Square's API, with the access token.
	 *
	 * @param KStorage          $settings
	 * @param string            $method
	 * @param string            $path    From /v2 on, with its query
	 * @param array|object|null $payload
	 * @return array Commerce2DelegatedHttp::request(), body always an array
	 */
	protected static function api($settings, $method, $path, $payload = null) {
		$host = self::isTest($settings) ? self::HOST_TEST : self::HOST_LIVE;
		$response = self::json($method, $host.$path, array(
			'Authorization: Bearer '.trim((string) $settings->get('access_token', '')),
			'Square-Version: '.self::API_VERSION,
		), $payload);
		$response['body'] = is_array($response['body']) ? $response['body'] : array();
		return $response;
	}

	// ================================================================================================
	// Refunds - and AI agents, who cannot pay with Square here
	// ================================================================================================

	public function getDelegatedCredentialTypes($settings) {
		return array();
	}

	public function getDelegatedHandlerConfig($type, $settings) {
		return array();
	}

	public function chargeDelegatedCredential(Commerce2PaymentContext $ctx, Commerce2DelegatedCredential $credential) {
		return Commerce2PaymentOutcome::declined('Square takes card payments from people on the payment page only; it takes no credentials.', 'unsupported_credential');
	}

	public function refundDelegatedPayment($payment, $settings) {
		$response = self::api($settings, 'GET', '/v2/payments/'.rawurlencode((string) $payment->transaction_id));
		$squarePayment = $response['body']['payment'] ?? null;
		if (!is_array($squarePayment)) {
			return Commerce2PaymentOutcome::failed('Square could not be asked about payment '.(string) $payment->transaction_id.': '.self::errorOf($response));
		}
		$refund = $this->refund($settings, $squarePayment, (int) $payment->id);
		if ($refund !== false) {
			return Commerce2PaymentOutcome::refunded((string) $payment->transaction_id, array('refund' => $refund));
		}
		return Commerce2PaymentOutcome::failed('Square refused the refund.');
	}

	public function cancelDelegatedPayment($payment, $settings) {
		return Commerce2PaymentOutcome::failed('Square payments do not wait for the buyer; refund it instead.');
	}

}
