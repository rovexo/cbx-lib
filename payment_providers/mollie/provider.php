<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderMollie - Mollie (Payments API v2) for people in the checkout and for AI agents.
 *
 * CHECKOUT (the setting `checkout`, off for rows from before it existed - they were agent-only). The customer stays in
 * the shop: our payment page shows the methods Mollie offers for this amount, country and currency.
 *
 *   - Cards: Mollie Components, card fields of Mollie inside our page (PCI DSS SAQ A: the card's data never reaches the
 *     store). Their token goes to confirmPayment(), which creates the payment. The customer leaves only when the bank
 *     wants to check that it is them (3-D Secure).
 *   - EPS, iDEAL, Bancontact ...: chosen on our page, approved at the customer's bank - that step cannot be ours. The
 *     payment names its one method, so Mollie's own choice of methods is skipped, and a failed payment comes back to
 *     the shop instead of staying on Mollie's page.
 *   - A cancel comes back through the order's cancel link, a failure through the return address: both lead to the
 *     checkout, where Pay starts a new payment.
 *
 *   What happened is always read from Mollie, never taken from the browser or the webhook (it carries an id only, no
 *   signature). The payment's id is the ledger row's transaction_id; a second try on the same page replaces it. The
 *   payment's metadata names the row, with a key only this store knows, so money for an earlier try still finds its order.
 *
 *   - Apple Pay: Apple's button on our page (configbox/payments/applepaysession). Mollie vouches for the shop at Apple -
 *     POST /v2/wallets/applepay/sessions, which takes a live key only - and charges the token Apple's sheet gives. The
 *     shop needs Mollie's domain file under /.well-known/. Off until the store ticks it.
 *
 * AI AGENTS (delegated payments):
 *   Google Pay     POST /v2/payments {method: creditcard, googlePayPaymentToken: the token unmodified};
 *                  handler gateway "mollie", gatewayMerchantId = the profile id (pfl_...).
 *   Mollie takes no network tokens, DPANs or card numbers by API, and has no public delegate_payment for ACP.
 *
 * Refund: /payments/{id}/refunds; cancel: DELETE /payments/{id}. Test or live is the API key's (test_... / live_...).
 *
 * Events: onCbxMollieMethods(&$methods, $ctx), onCbxMolliePaymentRequest(&$request, $ctx).
 *
 * @see docs.mollie.com/docs/mollie-components, docs.mollie.com/reference/create-payment,
 *      docs.mollie.com/docs/direct-integration-of-google-pay
 */
class Commerce2ProviderMollie extends Commerce2DelegatedProviderBase {

	const API_BASE = 'https://api.mollie.com/v2';
	const SDK_URL = 'https://js.mollie.com/v1/mollie.js';
	const METHOD_CARD = 'creditcard';
	const METHOD_APPLEPAY = 'applepay';
	/** The ledger's provider_key and the webhook's address; a provider built on this one (Apple Pay) has its own */
	const PROVIDER_KEY = 'mollie';

	public function getKey() {
		return static::PROVIDER_KEY;
	}

	public function getTitle() {
		return KText::_('COMMERCE2_PAYMENT_MOLLIE_TITLE', 'Mollie');
	}

	protected function getFields() {
		return array(
			'checkout'   => array('label' => array('COMMERCE2_PAYMENT_MOLLIE_CHECKOUT', 'Offer Mollie in the checkout'), 'type' => 'select', 'default' => '0',
				'choices' => array('1' => KText::_('Yes'), '0' => KText::_('COMMERCE2_PAYMENT_MOLLIE_CHECKOUT_NO', 'No, AI agents only')),
				'help' => array('COMMERCE2_PAYMENT_MOLLIE_CHECKOUT_HELP', 'Customers enter their card in your shop. For EPS, iDEAL and similar methods they confirm at their bank. Check the title above: it is the name customers read in the checkout.')),
			'api_key'    => array('secret' => true, 'label' => array('AGENTPAY_FIELD_API_KEY', 'API key'), 'required' => true, 'help' => array('AGENTPAY_FIELD_MOLLIE_KEY_HELP', 'A test_ key in test mode, a live_ key in live mode.')),
			'profile_id' => array('label' => array('AGENTPAY_FIELD_PROFILE_ID', 'Profile ID'), 'help' => array('COMMERCE2_PAYMENT_MOLLIE_PROFILE_HELP', 'pfl_... - only needed for AI agents that pay with Google Pay.')),
			'applepay_session_key' => self::getSessionKeyField(),
		);
	}

	/** @return array The field for the key that opens Apple Pay, see requestApplepaySession() */
	protected static function getSessionKeyField() {
		return array('secret' => true, 'label' => array('COMMERCE2_PAYMENT_APPLEPAY_SESSION_KEY', 'Live API key for testing Apple Pay'),
			'help' => array('COMMERCE2_PAYMENT_APPLEPAY_SESSION_KEY_HELP', 'Only for tests of Apple Pay with a test_ key above: Mollie opens Apple Pay with a live key only. The payment itself then uses the test key, so no money moves.'));
	}

	public function getSettingKeys() {
		return array_merge(parent::getSettingKeys(), $this->getMethodSettingKeys());
	}

	/** Mollie's ids. Which of them customers see also depends on the Mollie dashboard, the country, currency and amount. */
	public function getMethodChoices() {
		$titles = array(
			'creditcard' => KText::_('COMMERCE2_PAYMENT_METHOD_CARDS', 'Credit and debit cards'), 'applepay' => 'Apple Pay', 'paypal' => 'PayPal', 'ideal' => 'iDEAL', 'wero' => 'Wero',
			'bancontact' => 'Bancontact', 'belfius' => 'Belfius', 'kbc' => 'KBC/CBC', 'eps' => 'EPS', 'twint' => 'TWINT', 'przelewy24' => 'Przelewy24', 'blik' => 'BLIK',
			'trustly' => 'Trustly', 'paybybank' => 'Pay by Bank', 'satispay' => 'Satispay', 'mybank' => 'MyBank', 'bancomatpay' => 'BANCOMAT Pay', 'bizum' => 'Bizum',
			'mbway' => 'MB WAY', 'multibanco' => 'Multibanco', 'swish' => 'Swish', 'vipps' => 'Vipps', 'mobilepay' => 'MobilePay', 'alma' => 'Alma',
			'paysafecard' => 'paysafecard', 'bacs' => 'Bacs Direct Debit',
		);
		$choices = array();
		foreach ($titles as $id => $title) {
			$choices[$id] = array('title' => $title);
		}
		$choices['applepay'] += array('default' => false, 'help' => KText::_('COMMERCE2_PAYMENT_MOLLIE_APPLEPAY_HELP', 'Needs Mollie\'s domain file on your website.'));
		return $choices;
	}

	protected function renderSettingsFooter($settings) {
		return $this->renderMethodChoices($settings);
	}

	protected function getSettingsHint() {
		return KText::_('COMMERCE2_PAYMENT_MOLLIE_TESTKEY_HINT', 'With a test key no real money moves.');
	}

	/** A new method is for the checkout; one from before the setting existed says No until somebody changes it. */
	public function renderSettings($settings) {
		$secretState = (array) $settings->get('__secret_state', array());
		if (($secretState['api_key'] ?? null) === null && (string) $settings->get('checkout', '') === '') {
			$settings->set('checkout', '1');
		}
		return parent::renderSettings($settings);
	}

	// ================================================================================================
	// Checkout
	// ================================================================================================

	/**
	 * @param object|null $settings
	 * @return bool
	 */
	public function isAgentOnly($settings = null) {
		return !$settings || (string) $settings->get('checkout', '0') !== '1';
	}

	public function getInputMode() {
		return 'embedded';
	}

	public function supportsWebhook() {
		return true;
	}

	/**
	 * The payment page's part and script for Mollie. Mollie's own script is loaded by ours: it registers itself with the
	 * page's module loader, so a script tag would not give a window.Mollie.
	 */
	public function getClientAssets($settings) {
		// Apple's code for the iPhone comes in a window that answers the page
		return array('opensWindow' => $this->isMethodOffered('applepay', $settings), 'config' => array(
			'part'   => 'mollie',
			'module' => 'configbox/payments/molliecomponents',
			'sdk'    => self::SDK_URL,
			'locale' => self::getLocale(),
		));
	}

	public function startPayment(Commerce2PaymentContext $ctx) {

		if ($this->isAgentOnly($ctx->settings)) {
			return parent::startPayment($ctx);
		}

		$key = trim((string) $ctx->settings->get('api_key', ''));
		if (strpos($key, $ctx->testMode ? 'live_' : 'test_') === 0) {
			KLog::log('Mollie: the API key is a '.($ctx->testMode ? 'live' : 'test').' key, the payment method is in '.($ctx->testMode ? 'test' : 'live').' mode. No payment for order '.$ctx->orderId.'.', 'error');
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}

		$methods = $this->getMethods($ctx);
		if (!$methods) {
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}

		// One method, and it is the bank's: nothing to do on our page
		if (count($methods) === 1 && !in_array($methods[0]['id'], array(self::METHOD_CARD, self::METHOD_APPLEPAY), true)) {
			$response = $this->createPayment($ctx, $methods[0]['id'], '', 1);
			$url = (string) ($response['body']['_links']['checkout']['href'] ?? '');
			if (!self::ok($response) || $url === '') {
				return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
			}
			$result = Commerce2PaymentResult::redirect($url, 'pending');
			$result->clientPayload = array('methods' => $methods, 'molliePaymentId' => (string) $response['body']['id']);
			return $result;
		}

		$payload = array('flow' => 'form', 'methods' => $methods, 'testMode' => (bool) $ctx->testMode);

		if (in_array(self::METHOD_CARD, array_column($methods, 'id'), true)) {
			$payload['profileId'] = $this->getProfileId($ctx->settings);
			if ($payload['profileId'] === '') {
				return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
			}
		}

		if (in_array(self::METHOD_APPLEPAY, array_column($methods, 'id'), true)) {
			$payload['applepay'] = $this->getApplepayRequest($ctx);
			$payload['isWallet'] = (count($methods) === 1);
		}

		return Commerce2PaymentResult::embedded($payload);
	}

	/**
	 * What Apple's sheet shows and takes (ApplePayPaymentRequest). The amount is the order's; what is charged is decided
	 * by createPayment(), not by this.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @return array
	 */
	protected function getApplepayRequest(Commerce2PaymentContext $ctx) {

		$store = ConfigboxStoreHelper::getStoreRecord();
		$country = $store ? ConfigboxCountryHelper::getCountry((int) $store->country_id) : null;
		$networks = array('amex', 'maestro', 'masterCard', 'visa', 'vPay');
		if (strtoupper((string) ($ctx->billing['country_code'] ?? '')) === 'FR') {
			$networks[] = 'cartesBancaires';
		}

		return array(
			'countryCode'          => $country ? strtoupper((string) $country->country_2_code) : strtoupper((string) ($ctx->billing['country_code'] ?? '')),
			'currencyCode'         => strtoupper($ctx->currency),
			'merchantCapabilities' => array('supports3DS'),
			'supportedNetworks'    => $networks,
			'total'                => array(
				'label'  => mb_substr($store ? (string) $store->shopname : '', 0, 64) ?: KText::sprintf('COMMERCE2_PAYMENT_STRIPE_LINE_NAME', $ctx->orderNumber),
				'type'   => 'final',
				'amount' => self::major($ctx->amount, $ctx->currency),
			),
		);
	}

	/**
	 * Mollie asks Apple for a payment session, which opens the sheet. Mollie takes a live key only here; a store that tests
	 * has it in a setting of its own.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @param string $validationUrl From Apple's script in the browser: only Apple's addresses are passed on
	 * @return Commerce2PaymentOutcome Pending: nothing is paid yet. Its clientPayload has the session, null where there is none
	 */
	protected function requestApplepaySession(Commerce2PaymentContext $ctx, $validationUrl) {

		$outcome = Commerce2PaymentOutcome::pending(null, 'Apple Pay session');
		$outcome->clientPayload = array('session' => null);

		$parts = parse_url($validationUrl);
		if (($parts['scheme'] ?? '') !== 'https' || !preg_match('/^([a-z0-9-]+\.)+apple\.com$/', (string) ($parts['host'] ?? '')) || isset($parts['port']) || isset($parts['user'])) {
			KLog::log('Apple Pay: the validation address for order '.$ctx->orderId.' is not one of Apple.', 'error');
			return $outcome;
		}

		$key = trim((string) $ctx->settings->get('applepay_session_key', '')) ?: trim((string) $ctx->settings->get('api_key', ''));
		$response = self::json('POST', self::API_BASE.'/wallets/applepay/sessions', array('Authorization: Bearer '.$key),
			array('validationUrl' => $validationUrl, 'domain' => (string) parse_url((string) $ctx->returnUrl, PHP_URL_HOST)));

		if (!self::ok($response) || !is_array($response['body'])) {
			self::logRefusal('the Apple Pay session of order '.$ctx->orderId, $response);
			return $outcome;
		}

		$outcome->clientPayload['session'] = $response['body'];
		return $outcome;
	}

	/**
	 * What the customer can choose on our page: the methods switched on at Mollie that take this amount and currency in
	 * the customer's country, in Mollie's order (the dashboard's).
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @return array[] {id, title, image}
	 */
	protected function getMethods(Commerce2PaymentContext $ctx) {

		$query = array(
			'amount' => array('value' => self::major($ctx->amount, $ctx->currency), 'currency' => strtoupper($ctx->currency)),
			'locale' => self::getLocale(),
		);
		$country = strtoupper((string) ($ctx->billing['country_code'] ?? ''));
		if (strlen($country) === 2) {
			$query['billingCountry'] = $country;
		}

		if ($this->isMethodOffered(self::METHOD_APPLEPAY, $ctx->settings)) {
			$query['includeWallets'] = 'applepay';
		}

		$response = self::json('GET', self::API_BASE.'/methods?'.http_build_query($query), self::headers($ctx->settings, ''));
		if (!self::ok($response)) {
			self::logRefusal('the list of methods for order '.$ctx->orderId, $response);
			return array();
		}

		$methods = array();
		foreach ((array) ($response['body']['_embedded']['methods'] ?? array()) as $method) {
			$id = (string) ($method['id'] ?? '');
			if ($id === '' || in_array($id, $this->getUnsupportedMethods(), true) || !$this->isMethodOffered($id, $ctx->settings)) {
				continue;
			}
			$methods[] = array('id' => $id, 'title' => (string) ($method['description'] ?? $id), 'image' => (string) ($method['image']['svg'] ?? ''));
		}

		KenedoObserver::triggerEvent('onCbxMollieMethods', array(&$methods, $ctx));
		$methods = array_values($methods);

		if (!$methods) {
			KLog::log('Mollie: no payment method for order '.$ctx->orderId.' ('.$query['amount']['value'].' '.$query['amount']['currency'].', '.$country.'). Switch methods on in the Mollie dashboard and tick them in the settings of the payment method.', 'error');
		}

		return $methods;
	}

	/**
	 * The methods that need more than a payment has: the order's lines and a later capture (pay later), a voucher's
	 * category, or days until the money is there. A bank transfer is a payment method of its own in ConfigBox.
	 *
	 * @return string[]
	 */
	protected function getUnsupportedMethods() {
		return array('klarna', 'klarnapaylater', 'klarnapaynow', 'klarnasliceit', 'billie', 'in3', 'riverty', 'voucher', 'giftcard', 'banktransfer', 'directdebit', 'pointofsale');
	}

	/** @return string The profile the card fields belong to: the setting, else the API key's own; '' when Mollie gave none */
	protected function getProfileId($settings) {
		$profileId = trim((string) $settings->get('profile_id', ''));
		if ($profileId !== '') {
			return $profileId;
		}
		$response = self::json('GET', self::API_BASE.'/profiles/me', self::headers($settings, ''));
		if (!self::ok($response)) {
			self::logRefusal('the profile', $response);
		}
		return (string) ($response['body']['id'] ?? '');
	}

	/**
	 * Pay on our page: a card's token, or a method that the customer's bank confirms.
	 */
	public function confirmPayment(Commerce2PaymentContext $ctx, $client) {

		$attempt = self::getAttempt('p.`id` = :id', $ctx->paymentId);
		$method = (string) ($client['method'] ?? '');
		$token = (string) ($client['token'] ?? '');

		$offered = $attempt ? array_column((array) ($attempt->raw['clientPayload']['methods'] ?? array()), 'id') : array();
		$data = json_decode((string) ($client['data'] ?? ''), true);
		if ($method === self::METHOD_APPLEPAY && in_array($method, $offered, true) && ($data['step'] ?? '') === 'session') {
			return $this->requestApplepaySession($ctx, (string) ($data['validationUrl'] ?? ''));
		}
		if (!in_array($method, $offered, true) || in_array($method, array(self::METHOD_CARD, self::METHOD_APPLEPAY), true) !== ($token !== '')) {
			return Commerce2PaymentOutcome::declined('not a method of this payment', 'processing_error');
		}

		// Back from the bank's page with the browser's button: what was started there must not be paid besides this one
		if ($attempt->mollieId !== '') {
			$running = self::readPayment($attempt->mollieId, $ctx->settings);
			$outcome = self::ok($running) ? self::checkoutOutcome($running, $attempt) : null;
			if ($outcome && $outcome->status === 'paid') {
				return $outcome;
			}
			if ($outcome && $outcome->status === 'pending') {
				$url = (string) ($running['body']['_links']['checkout']['href'] ?? '');
				if ($url !== '' && $method !== self::METHOD_CARD && ($running['body']['method'] ?? '') === $method) {
					return Commerce2PaymentOutcome::requiresAction($attempt->mollieId, $url, $attempt->raw);
				}
				if (!empty($running['body']['isCancelable'])) {
					self::json('DELETE', self::API_BASE.'/payments/'.rawurlencode($attempt->mollieId), self::headers($ctx->settings, ''));
				}
			}
		}

		$try = (int) ($attempt->raw['tries'] ?? 0) + 1;
		$response = $this->createPayment($ctx, $method, $token, $try);

		// No answer: the payment may exist, and a card may be charged already. The page says that we do not know yet.
		if ($response['status'] === 0 || $response['status'] >= 500) {
			throw new Exception('Mollie gave no answer to the payment of order '.$ctx->orderId.' (HTTP '.$response['status'].').');
		}

		$attempt->raw['tries'] = $try;

		// The card behind Apple Pay was declined: Mollie says it with a 422 that names no field, not with a failed payment
		if ($method === self::METHOD_APPLEPAY && $response['status'] === 422 && empty($response['body']['field'])) {
			return Commerce2PaymentOutcome::declined('Mollie: '.(string) ($response['body']['detail'] ?? 'declined'), 'card_declined', null, $attempt->raw);
		}

		if (!self::ok($response)) {
			return Commerce2PaymentOutcome::declined('Mollie refused the payment: '.(string) ($response['body']['detail'] ?? ('HTTP '.$response['status'])), 'processing_error', null, $attempt->raw);
		}

		$url = (string) ($response['body']['_links']['checkout']['href'] ?? '');
		$outcome = self::checkoutOutcome($response, $attempt);

		if ($outcome->status === 'pending' && $url !== '') {
			// The page keeps its form: the customer may come back with the browser's button
			$outcome->raw['clientPayload']['flow'] = 'form';
			return Commerce2PaymentOutcome::requiresAction($outcome->transactionId, $url, $outcome->raw);
		}

		return $outcome;
	}

	/**
	 * POST /v2/payments for a checkout payment. The same try sends the same key, so it is one payment.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @param string $method
	 * @param string $token A card's token or Apple Pay's (JSON), '' for other methods
	 * @param int    $try   Which try of this ledger row
	 * @return array Commerce2DelegatedHttp::request()
	 */
	protected function createPayment(Commerce2PaymentContext $ctx, $method, $token, $try) {

		$request = $this->buildPaymentRequest($ctx, $method, $token);
		KenedoObserver::triggerEvent('onCbxMolliePaymentRequest', array(&$request, $ctx));

		$key = Commerce2PaymentService::getRequestKey($ctx->paymentId).'-'.$try;
		$response = self::json('POST', self::API_BASE.'/payments', self::headers($ctx->settings, $key), $request);

		if ($response['status'] === 0 || $response['status'] >= 500) {
			$response = self::json('POST', self::API_BASE.'/payments', self::headers($ctx->settings, $key), $request);
		}

		// Two things Mollie checks strictly and the payment can do without: an address of the store it cannot reach (a
		// store on localhost), and a billing address it does not like
		for ($i = 0; $i < 2 && $response['status'] === 422; $i++) {
			$field = (string) ($response['body']['field'] ?? '');
			$dispensable = (strpos($field, 'billingAddress') === 0) ? 'billingAddress' : $field;
			if (!in_array($dispensable, array('webhookUrl', 'billingAddress'), true) || !isset($request[$dispensable])) {
				break;
			}
			self::logRefusal($dispensable.' of order '.$ctx->orderId, $response);
			unset($request[$dispensable]);
			$response = self::json('POST', self::API_BASE.'/payments', self::headers($ctx->settings, $key.'-'.$dispensable), $request);
		}

		if (!self::ok($response)) {
			self::logRefusal('the payment of order '.$ctx->orderId, $response);
		}

		return $response;
	}

	/**
	 * @param Commerce2PaymentContext $ctx
	 * @param string $method
	 * @param string $token
	 * @return array The body of POST /v2/payments
	 */
	protected function buildPaymentRequest(Commerce2PaymentContext $ctx, $method, $token) {

		$request = array(
			'method'      => $method,
			'amount'      => array('currency' => strtoupper($ctx->currency), 'value' => self::major($ctx->amount, $ctx->currency)),
			'description' => mb_substr(KText::sprintf('COMMERCE2_PAYMENT_STRIPE_LINE_NAME', $ctx->orderNumber), 0, 255),
			'redirectUrl' => $ctx->returnUrl,
			'cancelUrl'   => $ctx->cancelUrl,
			'webhookUrl'  => self::getWebhookUrl(),
			'locale'      => self::getLocale(),
			'metadata'    => array('order_id' => (int) $ctx->orderId, 'payment_id' => (int) $ctx->paymentId, 'key' => self::getRowKey($ctx->paymentId)),
		);

		if ($method === self::METHOD_APPLEPAY) {
			// To Mollie it is a card payment
			$request['method'] = self::METHOD_CARD;
			$request['applePayPaymentToken'] = $token;
		}
		elseif ($token !== '') {
			$request['cardToken'] = $token;
		}

		$address = self::addressOf($ctx->billing);
		if ($address) {
			$request['billingAddress'] = $address;
		}

		return $request;
	}

	/**
	 * @param array|null $snapshot
	 * @return array The billing address as Mollie takes it, empty where the main parts are missing
	 */
	protected static function addressOf($snapshot) {

		$get = function ($key) use ($snapshot) { return trim((string) ($snapshot[$key] ?? '')); };

		if (!is_array($snapshot) || $get('line1') === '' || $get('city') === '' || strlen($get('country_code')) !== 2) {
			return array();
		}

		$names = preg_split('/\s+/u', $get('recipient_name'), -1, PREG_SPLIT_NO_EMPTY) ?: array();
		$familyName = (count($names) > 1) ? array_pop($names) : '';

		return array_filter(array(
			'givenName'        => implode(' ', $names),
			'familyName'       => $familyName,
			'organizationName' => $get('organization'),
			'streetAndNumber'  => $get('line1'),
			'streetAdditional' => $get('line2'),
			'postalCode'       => $get('postal_code'),
			'city'             => $get('city'),
			'country'          => strtoupper($get('country_code')),
			'email'            => $get('email'),
		), 'strlen');
	}

	/** @return string The address Mollie calls: the site's, also for a payment started elsewhere than on a page */
	public static function getWebhookUrl() {
		return str_replace('controller=paymentgateway&', 'controller=commerce2payment&', ConfigboxPaymentUrls::canonicalWebhookUrl(static::PROVIDER_KEY));
	}

	/** @return string What a payment at Mollie says about its ledger row, so that no other store's payment passes for ours */
	protected static function getRowKey($paymentId) {
		return substr(hash('sha256', 'mollie|'.Commerce2PaymentService::getRequestKey($paymentId)), 0, 24);
	}

	/**
	 * The customer is back, or Mollie's webhook.
	 */
	public function handleCallback(Commerce2PaymentCallback $req) {

		if ($req->source === Commerce2PaymentCallback::SOURCE_WEBHOOK) {
			return $this->handleWebhook($req);
		}

		$attempt = self::getAttempt('p.`order_id` = :id', (int) $req->orderId);
		if (!$attempt || $attempt->mollieId === '') {
			return Commerce2PaymentOutcome::pending(null, 'no payment at Mollie yet');
		}

		$response = self::readPayment($attempt->mollieId, $req->settings);
		if (!self::ok($response)) {
			// What we know stays as it is; the payment page keeps asking
			throw new Exception('Mollie could not be asked about payment '.$attempt->mollieId.' (HTTP '.$response['status'].').');
		}

		return self::checkoutOutcome($response, $attempt);
	}

	/**
	 * Mollie says that something happened to a payment - its id, nothing else. Throws when Mollie cannot be asked, so
	 * that it calls again.
	 *
	 * @param Commerce2PaymentCallback $req
	 * @return Commerce2PaymentOutcome
	 */
	protected function handleWebhook(Commerce2PaymentCallback $req) {

		// Never an order named in the address
		$req->orderId = 0;
		$req->paymentId = 0;

		$ignored = Commerce2PaymentOutcome::pending(null, 'ignored');
		$ignored->ackBody = 'ignored';

		$mollieId = (string) $req->param('id', '');
		if (!preg_match('/^tr_[A-Za-z0-9]{1,64}$/', $mollieId)) {
			return $ignored;
		}

		$response = self::readPayment($mollieId, $req->settings);
		if ($response['status'] === 404) {
			return $ignored;
		}
		if (!self::ok($response)) {
			throw new Exception('Mollie could not be asked about payment '.$mollieId.' (HTTP '.$response['status'].').');
		}

		$metadata = (array) ($response['body']['metadata'] ?? array());
		$attempt = self::getAttempt('p.`id` = :id', (int) ($metadata['payment_id'] ?? 0));
		if (!$attempt || !hash_equals(self::getRowKey($attempt->id), (string) ($metadata['key'] ?? ''))) {
			return $ignored;
		}

		$outcome = self::checkoutOutcome($response, $attempt);

		// An earlier try on the same page: only money counts, its end says nothing about the try that followed
		if ($attempt->mollieId !== '' && $attempt->mollieId !== $mollieId) {
			if ($outcome->status !== 'paid') {
				return $ignored;
			}
			if ($attempt->status === 'paid') {
				KLog::log('Mollie: order '.(int) $attempt->order_id.' was paid twice, with '.$attempt->mollieId.' and '.$mollieId.'. Refund one of them in the Mollie dashboard.', 'error');
				return $ignored;
			}
		}

		$req->orderId = (int) $attempt->order_id;
		$req->paymentId = (int) $attempt->id;
		return $outcome;
	}

	/** How the order's latest attempt stands at Mollie. */
	public function getPaymentStatus(Commerce2PaymentContext $ctx) {

		$attempt = self::getAttempt('p.`order_id` = :id', (int) $ctx->orderId);
		if (!$attempt || $attempt->mollieId === '') {
			return parent::getPaymentStatus($ctx);
		}

		$response = self::readPayment($attempt->mollieId, $ctx->settings);
		if (!self::ok($response)) {
			return Commerce2PaymentOutcome::pending($attempt->mollieId, 'Mollie could not be asked');
		}

		return self::checkoutOutcome($response, $attempt);
	}

	/**
	 * Ends the payment at Mollie where that is possible (not for every method: an EPS payment ends by itself after some
	 * minutes). Before the customer pressed Pay on our page there is none.
	 */
	public function withdrawPayment(Commerce2PaymentContext $ctx) {

		$attempt = self::getAttempt('p.`id` = :id', (int) $ctx->paymentId);
		if (!$attempt) {
			return false;
		}
		if ($attempt->mollieId === '') {
			return true;
		}

		$response = self::readPayment($attempt->mollieId, $ctx->settings);
		if (self::ok($response) && !empty($response['body']['isCancelable'])) {
			$response = self::json('DELETE', self::API_BASE.'/payments/'.rawurlencode($attempt->mollieId), self::headers($ctx->settings, ''));
		}

		return self::ok($response) && in_array((string) ($response['body']['status'] ?? ''), array('canceled', 'expired', 'failed'), true);
	}

	/**
	 * A ledger row of ours, with what the page and the next try need.
	 *
	 * @param string $condition
	 * @param int    $id
	 * @return object|null The cbx_payment row, plus raw (decoded raw_response) and mollieId ('' before there is a payment)
	 */
	protected static function getAttempt($condition, $id) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT p.* FROM `#__cbx_payment` AS p WHERE ".$condition." AND p.`provider_key` = :provider ORDER BY p.`id` DESC LIMIT 1", array('id' => (int) $id, 'provider' => static::PROVIDER_KEY));
		$attempt = $db->loadObject();
		if (!$attempt) {
			return null;
		}

		$raw = json_decode((string) $attempt->raw_response, true);
		$attempt->raw = is_array($raw) ? $raw : array();
		$attempt->mollieId = (string) ($attempt->transaction_id ?: ($attempt->raw['clientPayload']['molliePaymentId'] ?? ''));
		return $attempt;
	}

	/** @return array GET /v2/payments/{id} */
	protected static function readPayment($mollieId, $settings) {
		return self::json('GET', self::API_BASE.'/payments/'.rawurlencode($mollieId), self::headers($settings, ''));
	}

	/**
	 * What Mollie says about a checkout payment, as an outcome. Its raw keeps the attempt's own data.
	 *
	 * @param array  $response A payment, read or created
	 * @param object $attempt  getAttempt()
	 * @return Commerce2PaymentOutcome
	 */
	protected static function checkoutOutcome(array $response, $attempt) {

		$body = $response['body'];
		$id = (string) ($body['id'] ?? '');
		$status = (string) ($body['status'] ?? '');

		$raw = $attempt->raw;
		$raw['mollie'] = array_intersect_key($body, array_flip(array('id', 'status', 'amount', 'method', 'mode')));

		if ($status === 'paid') {
			return Commerce2PaymentOutcome::paid($id, (float) ($body['amount']['value'] ?? 0), (string) ($body['amount']['currency'] ?? ''), $raw);
		}
		if (in_array($status, array('open', 'pending', 'authorized'), true)) {
			// Nothing more to do for the customer: the payment page waits
			$raw['clientPayload']['flow'] = 'poll';
			return Commerce2PaymentOutcome::pending($id, 'Mollie: '.$status, $raw);
		}

		if ($status === 'canceled') {
			$outcome = Commerce2PaymentOutcome::cancelled('canceled at Mollie');
			$outcome->transactionId = $id;
			$outcome->raw = $raw;
			return $outcome;
		}

		$reason = (string) ($body['details']['failureReason'] ?? $status);
		$raw['mollie']['failureReason'] = $reason;
		return Commerce2PaymentOutcome::declined('Mollie: '.$reason, 'card_declined', $id, $raw);
	}

	/** @return string The page's language as Mollie names it; its own English where Mollie does not have the language */
	protected static function getLocale() {
		$known = array('en_GB', 'en_US', 'de_DE', 'de_AT', 'de_CH', 'de_LU', 'fr_FR', 'fr_BE', 'fr_LU', 'nl_NL', 'nl_BE', 'es_ES', 'ca_ES', 'pt_PT', 'it_IT', 'nb_NO', 'sv_SE', 'fi_FI', 'da_DK',
			'is_IS', 'hu_HU', 'pl_PL', 'lv_LV', 'lt_LT', 'cs_CZ', 'sk_SK', 'sl_SI', 'el_GR', 'tr_TR', 'en_BE', 'en_NL');
		$locale = str_replace('-', '_', (string) KText::getLanguageTag());
		if (in_array($locale, $known, true)) {
			return $locale;
		}
		foreach ($known as $candidate) {
			if (substr($candidate, 0, 2) === substr($locale, 0, 2)) {
				return $candidate;
			}
		}
		return 'en_US';
	}

	protected static function logRefusal($what, array $response) {
		KLog::log('Mollie refused '.$what.': '.(string) ($response['body']['detail'] ?? ($response['error'] ?: 'HTTP '.$response['status']))
			.(!empty($response['body']['field']) ? ' ('.$response['body']['field'].')' : ''), 'error');
	}

	// ================================================================================================
	// AI agents
	// ================================================================================================

	public function getDelegatedCredentialTypes($settings) {
		return ($this->isConfigured($settings) && trim((string) $settings->get('profile_id', '')) !== '') ? array(Commerce2DelegatedCredential::TYPE_GOOGLE_PAY) : array();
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
