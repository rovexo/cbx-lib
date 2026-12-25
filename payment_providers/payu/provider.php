<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderPayu - PayU (Europe, REST API v2.1): customers pay by card in PayU's Secure Form on the shop's own payment
 * page, and AI agents pay with Google Pay.
 *
 * CHECKOUT (the setting `checkout`, off for rows from before it existed - they were agent-only)
 *   1. startPayment() refuses, before anything is charged, an order in another currency than the POS's (a PayU POS takes one;
 *      the setting "Currency") and checks the store's OAuth keys. Nothing exists at PayU yet.
 *   2. The page (views/commerce2payment/tmpl/payu.php, configbox/payments/payusecureform) mounts PayU's Secure Form: card
 *      number, expiry and code, each an input of PayU in a frame of its own, so the card never reaches the shop. Pay turns
 *      the card into a single-use token (TOK_...) and sends it to /confirm with what 3-D Secure asks of the browser.
 *   3. confirmPayment() creates the order at PayU (POST /api/v2_1/orders, payMethod CARD_TOKEN) for the frozen amount, with
 *      extOrderId = the ledger row, a nonce and a key only this store can make (extOrderIdOf()), and notifyUrl = the shared
 *      webhook. PayU answers WARNING_CONTINUE_3DS with its page of 3-D Secure for nearly every card. Where PayU allows a
 *      frame (iframeAllowed) the page loads it hidden and shows it only when the bank asks the customer; PayU's page tells
 *      the payment page when it is over, and the page asks /status. Else the customer goes to PayU's page and comes back
 *      over the return address (continueUrl, with the ledger row and a key only this store can make). What happened is
 *      never read from the browser: the order is read at PayU (GET /api/v2_1/orders/{orderId}). COMPLETED is paid;
 *      WAITING_FOR_CONFIRMATION (a POS without automatic collection) is collected by the shop after the amount was checked;
 *      CANCELED is a decline, with the card's answer code from /transactions.
 *   4. PayU's notifications (POST to notifyUrl) are signed: OpenPayu-Signature "signature=...;algorithm=MD5|SHA-256", the
 *      hash of the raw body and the POS's second key, compared in constant time; a failed one is answered with 400. A
 *      notification only says that something happened: the order is read at PayU.
 *   The customer's waiting page asks PayU at most every ASK_EVERY seconds; the daily tidying asks about payments nobody heard
 *   of (settleOpenPayment()). An attempt taken back (another window ordered, the customer cancelled) is cancelled at PayU
 *   where it is not paid yet (DELETE /api/v2_1/orders/{orderId}); a later collection for it is refused.
 *
 * AI AGENTS (Commerce2DelegatedPaymentProvider)
 *   Google Pay     POST /api/v2_1/orders with payMethods.payMethod {type: PBL, value: ap, authorizationCode: base64 of the
 *                  token}; handler gateway "payu", gatewayMerchantId = the POS id (the order's POS must be the same, or PayU
 *                  answers 8322). PayU documents no network token or card number field for orders - only Google Pay.
 *   3-D Secure: WARNING_CONTINUE_3DS with redirectUri -> the buyer's URL. Refund: POST /api/v2_1/orders/{orderId}/refunds
 *   (no amount = all).
 *
 * Events: onCbxPayuOrderRequest(&$request, $ctx) before an order of the checkout is created at PayU; onCbxPayuNotification
 * ($order, $orderId) after a verified notification ($order: PayU's order as it sent it, $orderId: the shop's, 0 for none).
 *
 * @see docs/admin-guide/commerce/set-up-payu.md
 * @see https://developers.payu.com/europe/docs/
 */
class Commerce2ProviderPayu extends Commerce2DelegatedProviderBase {

	const PROVIDER_KEY = 'payu';

	/** How often the customer's waiting page may make the shop ask PayU, in seconds */
	const ASK_EVERY = 5;

	/** PayU's order statuses where nothing is decided yet */
	const STILL_OPEN = array('NEW', 'PENDING');

	/** PayU's status codes of a refused order, as the decline codes of Commerce2PaymentOutcome */
	const DECLINE_CODES = array(
		'ERROR_INCONSISTENT_CURRENCIES' => 'currency_not_supported',
		'ERROR_VALUE_INVALID'           => 'invalid_token',
		'ERROR_VALUE_MISSING'           => 'invalid_token',
		'GOOGLE_PAY_CLIENT_ERROR'       => 'invalid_token',
		'CARD_TOKEN_NOT_FOUND'          => 'invalid_token',
		'BUSINESS_ERROR'                => 'card_declined',
		'ERROR_ORDER_NOT_UNIQUE'        => 'duplicate_transaction',
		'UNAUTHORIZED'                  => 'processing_error',
		'ERROR_SYNTAX'                  => 'processing_error',
	);

	/** The card's answer codes (cardResponseCode, without PayU's letter in front), as decline codes */
	const CARD_CODES = array('51' => 'insufficient_funds', '54' => 'expired_card', '33' => 'expired_card', '14' => 'invalid_card', '43' => 'fraudulent',
		'41' => 'fraudulent', '59' => 'fraudulent', '82' => 'incorrect_cvc', 'N7' => 'incorrect_cvc');

	/** @var string[] OAuth tokens by client id, for one request */
	protected static $tokens = array();

	public function getKey() {
		return self::PROVIDER_KEY;
	}

	public function getTitle() {
		return KText::_('COMMERCE2_PAYMENT_PAYU_TITLE', 'PayU');
	}

	protected function getFields() {
		return array(
			'checkout'      => array('label' => array('COMMERCE2_PAYMENT_PAYU_CHECKOUT', 'Offer PayU in the checkout'), 'type' => 'select', 'default' => '0',
				'choices' => array('1' => KText::_('Yes'), '0' => KText::_('COMMERCE2_PAYMENT_MOLLIE_CHECKOUT_NO', 'No, AI agents only')),
				'help' => array('COMMERCE2_PAYMENT_PAYU_CHECKOUT_HELP', 'Customers pay by card in PayU\'s fields on your payment page. Check the title above: it is the name customers read in the checkout.')),
			'pos_id'        => array('label' => array('AGENTPAY_FIELD_POS_ID', 'POS ID'), 'required' => true,
				'help' => array('COMMERCE2_PAYMENT_PAYU_KEYS_HELP', 'In PayU\'s merchant panel under Online payments, My shops, your shop, POS: the configuration keys. The sandbox has keys of its own.')),
			'client_id'     => array('label' => array('AGENTPAY_FIELD_CLIENT_ID', 'Client ID'), 'required' => true),
			'client_secret' => array('secret' => true, 'label' => array('AGENTPAY_FIELD_CLIENT_SECRET', 'Client secret'), 'required' => true),
			'second_key'    => array('secret' => true, 'label' => array('COMMERCE2_PAYMENT_PAYU_SECOND_KEY', 'Second key (MD5)'),
				'help' => array('COMMERCE2_PAYMENT_PAYU_SECOND_KEY_HELP', 'Needed for PayU\'s notifications: a payment then reaches the shop even when the customer closes the browser.')),
			'currency'      => array('label' => array('COMMERCE2_PAYMENT_PAYU_CURRENCY_FIELD', 'Currency'),
				'help' => array('COMMERCE2_PAYMENT_PAYU_CURRENCY_HELP', 'The one currency of your PayU POS, e.g. PLN or EUR. Orders in other currencies are not offered PayU. Empty: PayU is asked.')),
		);
	}

	protected function getSettingsHint() {
		return KText::_('COMMERCE2_PAYMENT_PAYU_HINT', 'Customers pay by card in PayU\'s fields on your payment page, with 3-D Secure where the bank asks for it. AI agents pay with Google Pay. Test mode uses PayU\'s sandbox and needs the sandbox POS\'s keys.');
	}

	/** A new method is for the checkout; one from before the setting existed says No until somebody changes it. */
	public function renderSettings($settings) {
		$secretState = (array) $settings->get('__secret_state', array());
		if (($secretState['client_secret'] ?? null) === null && (string) $settings->get('checkout', '') === '') {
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

	public function isTestMode($settings) {
		return (string) $settings->get('__test_mode', '') === '1';
	}

	/** The daily tidying asks PayU about payments nobody heard of: no job of the store's server is needed */
	public function needsScheduledCheck($settings) {
		return false;
	}

	public function getClientAssets($settings) {
		return array('config' => array(
			'part'   => 'payu',
			'module' => 'configbox/payments/payusecureform',
			'lang'   => self::getLanguageCode(),
		));
	}

	/**
	 * @param object $settings
	 * @return string[] The setting "Currency", upper case; none for all
	 */
	public function getCurrencies($settings) {
		$code = strtoupper(trim((string) $settings->get('currency', '')));
		return preg_match('/^[A-Z]{3}$/', $code) ? array($code) : array();
	}

	/**
	 * @param object $settings
	 * @param string $currency
	 * @return bool The POS takes the currency, as far as the store said
	 */
	protected function takesCurrency($settings, $currency) {
		$currencies = $this->getCurrencies($settings);
		return !$currencies || in_array(strtoupper((string) $currency), $currencies, true);
	}

	/** @return string What the customer or the agent reads for an order in a currency the POS does not take */
	protected static function currencyRefusal($currency) {
		return KText::sprintf('COMMERCE2_PAYMENT_PAYU_CURRENCY', strtoupper((string) $currency));
	}

	/**
	 * The payment page with PayU's Secure Form. Nothing is created at PayU before the customer presses Pay; an order in a
	 * currency the POS does not take, and keys PayU does not know, are refused here.
	 */
	public function startPayment(Commerce2PaymentContext $ctx) {

		if ($this->isAgentOnly($ctx->settings)) {
			return parent::startPayment($ctx);
		}

		self::useTestMode($ctx->settings, $ctx->testMode);

		if (!$this->isConfigured($ctx->settings)) {
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_PROVIDER_UNAVAILABLE'));
		}
		if (!$this->takesCurrency($ctx->settings, $ctx->currency)) {
			KLog::log('PayU: order '.$ctx->orderId.' is in '.$ctx->currency.', the POS takes '.implode(', ', $this->getCurrencies($ctx->settings)).'. No payment.', 'error');
			return Commerce2PaymentResult::failed(self::currencyRefusal($ctx->currency));
		}
		if (self::accessToken($ctx->settings) === '') {
			KLog::log('PayU: the store\'s client ID and secret were refused (OAuth). No payment for order '.$ctx->orderId.'.', 'error');
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}

		return Commerce2PaymentResult::embedded(array(
			'flow'     => 'form',
			'posId'    => trim((string) $ctx->settings->get('pos_id', '')),
			'sdk'      => self::base($ctx->settings).'/javascript/sdk',
			'testMode' => (bool) $ctx->testMode,
		));
	}

	/**
	 * Pay was pressed: the Secure Form's token becomes an order at PayU for the frozen amount.
	 */
	public function confirmPayment(Commerce2PaymentContext $ctx, $client) {

		self::useTestMode($ctx->settings, $ctx->testMode);

		$data = json_decode((string) ($client['data'] ?? ''), true);
		$data = is_array($data) ? $data : array();
		$attempt = self::getAttempt('p.`id` = :id', (int) $ctx->paymentId);
		if (!$attempt) {
			return Commerce2PaymentOutcome::declined('PayU: no payment to confirm', 'processing_error');
		}

		$token = (string) ($client['token'] ?? '');
		if (!preg_match('/^TOK[A-Z]?_[A-Za-z0-9]{1,100}$/', $token)) {
			return Commerce2PaymentOutcome::declined(KText::_('COMMERCE2_PAYMENT_DECLINED_TITLE', 'The card was declined.'), 'invalid_token', null, $attempt->raw);
		}
		if (!$this->takesCurrency($ctx->settings, $ctx->currency)) {
			return Commerce2PaymentOutcome::declined(self::currencyRefusal($ctx->currency), 'currency_not_supported', null, $attempt->raw);
		}

		$accessToken = self::accessToken($ctx->settings);
		if ($accessToken === '') {
			return Commerce2PaymentOutcome::declined('PayU did not accept the store\'s client credentials.', 'processing_error', null, $attempt->raw);
		}

		$nonce = bin2hex(random_bytes(4));
		$request = $this->buildOrderRequest($ctx, $nonce, $token, (array) ($data['browser'] ?? array()));
		KenedoObserver::triggerEvent('onCbxPayuOrderRequest', array(&$request, $ctx));

		$response = self::json('POST', self::base($ctx->settings).'/api/v2_1/orders', array('Authorization: Bearer '.$accessToken), $request);
		$body = is_array($response['body']) ? $response['body'] : array();
		$statusCode = (string) ($body['status']['statusCode'] ?? '');
		$orderId = (string) ($body['orderId'] ?? '');

		$raw = $attempt->raw;
		$raw['payu'] = array('orderId' => $orderId, 'extOrderId' => (string) $request['extOrderId'], 'statusCode' => $statusCode);

		// No answer: the order may exist. It cannot be found without its id, but no card was charged before 3-D Secure.
		if ($response['status'] === 0 || $response['status'] >= 500) {
			KLog::log('PayU gave no answer to the order of payment '.(int) $ctx->paymentId.' ('.($response['error'] ?: 'HTTP '.$response['status']).').', 'error');
			return Commerce2PaymentOutcome::declined('PayU could not be reached.', 'processing_error', null, $raw);
		}

		if ($statusCode === 'WARNING_CONTINUE_3DS' && strpos((string) ($body['redirectUri'] ?? ''), 'https://') === 0 && $orderId !== '') {
			$url = (string) $body['redirectUri'];
			// PayU's page of 3-D Secure in a frame of ours, where PayU allows that; else the customer goes there
			if (!empty($body['iframeAllowed'])) {
				$outcome = Commerce2PaymentOutcome::pending($orderId, 'PayU: 3-D Secure', $raw);
				// For this answer only: a page loaded anew shows the form, not the bank's frame
				$outcome->clientPayload = $this->payloadOf($attempt, array('step' => 'threeds', 'url' => $url));
				return $outcome;
			}
			return Commerce2PaymentOutcome::requiresAction($orderId, $url, $raw);
		}

		if ($statusCode === 'SUCCESS' && $orderId !== '') {
			$attempt->raw = $raw;
			$attempt->transaction_id = $orderId;
			try {
				return $this->orderOutcome($attempt, $ctx->settings);
			}
			catch (Exception $e) {
				return Commerce2PaymentOutcome::pending($orderId, 'PayU could not be asked', $raw);
			}
		}

		self::logRefusal('the order of payment '.(int) $ctx->paymentId, $response);
		if (in_array($response['status'], array(401, 403), true)) {
			return Commerce2PaymentOutcome::declined('PayU refused the store\'s keys.', 'processing_error', $orderId ?: null, $raw);
		}
		$code = self::DECLINE_CODES[$statusCode] ?? 'card_declined';
		$message = ($code === 'currency_not_supported') ? self::currencyRefusal($ctx->currency) : KText::_('COMMERCE2_PAYMENT_DECLINED_TITLE', 'The card was declined.');
		return Commerce2PaymentOutcome::declined($message, $code, $orderId ?: null, $raw);
	}

	/**
	 * The body of POST /api/v2_1/orders for the checkout. A store changes it with onCbxPayuOrderRequest(&$request, $ctx);
	 * keep totalAmount, currencyCode, extOrderId and payMethods.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @param string $nonce
	 * @param string $token   The Secure Form's card token
	 * @param array  $browser What the page read of the browser (screen, colour depth, time zone, language)
	 * @return array
	 */
	protected function buildOrderRequest(Commerce2PaymentContext $ctx, $nonce, $token, array $browser) {

		$minor = (string) self::minor($ctx->amount, $ctx->currency);
		$description = mb_substr($this->getDescription($ctx), 0, 4000);
		$ip = self::customerIp();

		$request = array(
			'notifyUrl'     => self::getWebhookUrl(),
			// Back to the shop after PayU's page of 3-D Secure, where it was not in a frame
			'continueUrl'   => $ctx->returnUrl.((strpos($ctx->returnUrl, '?') === false) ? '?' : '&').'payment_id='.(int) $ctx->paymentId.'&payu_key='.self::getReturnKey($ctx->paymentId),
			'customerIp'    => $ip,
			'merchantPosId' => trim((string) $ctx->settings->get('pos_id', '')),
			'description'   => $description,
			'currencyCode'  => strtoupper((string) $ctx->currency),
			'totalAmount'   => $minor,
			'extOrderId'    => self::extOrderIdOf($ctx->paymentId, $nonce),
			'buyer'         => self::buyerOf($ctx),
			'products'      => array(array('name' => mb_substr($description, 0, 255), 'unitPrice' => $minor, 'quantity' => '1')),
			'payMethods'    => array('payMethod' => array('type' => 'CARD_TOKEN', 'value' => $token)),
			'threeDsAuthentication' => array('browser' => array_filter(array(
				'acceptHeaders'  => mb_substr((string) ($_SERVER['HTTP_ACCEPT'] ?? 'text/html'), 0, 2048),
				'requestIP'      => $ip,
				'userAgent'      => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 2048),
				'language'       => mb_substr(preg_replace('/[^A-Za-z\-]/', '', (string) ($browser['language'] ?? '')), 0, 8),
				'screenWidth'    => (int) ($browser['screenWidth'] ?? 0),
				'screenHeight'   => (int) ($browser['screenHeight'] ?? 0),
				'colorDepth'     => (int) ($browser['colorDepth'] ?? 0),
				'timezoneOffset' => isset($browser['timezone']) ? (int) $browser['timezone'] : null,
				'javaEnabled'    => false,
			), function ($value) { return $value !== '' && $value !== 0 && $value !== null; }) + array('javaEnabled' => false)),
		);

		return $request;
	}

	/** @return array The buyer as PayU takes it: e-mail, name and language, where known */
	protected static function buyerOf(Commerce2PaymentContext $ctx) {
		$name = trim((string) ($ctx->billing['recipient'] ?? ($ctx->billing['recipient_name'] ?? '')));
		$parts = preg_split('/\s+/', $name, 2);
		return array_filter(array(
			'email'     => (string) $ctx->payerEmail,
			'firstName' => mb_substr((string) ($parts[0] ?? ''), 0, 100),
			'lastName'  => mb_substr((string) ($parts[1] ?? ''), 0, 100),
			'language'  => self::getLanguageCode(),
		), 'strlen');
	}

	/** @return string The customer's address; PayU wants one */
	protected static function customerIp() {
		$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
		return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '127.0.0.1';
	}

	/**
	 * What the customer reads at PayU. An order that waits for this payment has no number of the store's yet, only a
	 * placeholder: it is "Your order" then, as on the shop's own payment page.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @return string
	 */
	protected function getDescription(Commerce2PaymentContext $ctx) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order` WHERE `id` = :id", array('id' => (int) $ctx->orderId));
		$order = $db->loadObject();
		return ($order && ConfigboxCommerce2Provisional::isProvisional($order))
			? KText::_('COMMERCE2_PAYMENT_YOUR_ORDER', 'Your order')
			: KText::sprintf('COMMERCE2_PAYMENT_PAYU_ORDER', (string) $ctx->orderNumber);
	}

	/** @return string The page's language as PayU names it (two letters) */
	protected static function getLanguageCode() {
		$tag = (string) KText::getLanguageTag();
		return ($tag === 'nb-NO') ? 'nb' : strtolower(substr($tag, 0, 2));
	}

	/** @return string The address PayU's notifications go to (sent with each order) */
	public static function getWebhookUrl() {
		return ConfigboxPaymentUrls::canonicalWebhookUrl(self::PROVIDER_KEY, 'commerce2payment');
	}

	/**
	 * PayU's extOrderId of an attempt: the ledger row, a nonce (one row may make several orders at PayU: every Pay after a
	 * decline is a new one, and PayU takes every extOrderId once) and a key only this store can make.
	 *
	 * @param int $paymentId
	 * @param string $nonce
	 * @return string
	 */
	public static function extOrderIdOf($paymentId, $nonce) {
		$nonce = preg_replace('/[^a-z0-9]/', '', strtolower((string) $nonce));
		return 'cbx'.(int) $paymentId.'-'.$nonce.'-'.substr(hash_hmac('sha256', 'payu|'.(int) $paymentId.'|'.$nonce, Commerce2PaymentService::getRequestKey($paymentId)), 0, 20);
	}

	/**
	 * @param string $extOrderId
	 * @return int The ledger row an extOrderId of this store names, 0 for none (another store's, or made up)
	 */
	public static function paymentIdOfExtOrderId($extOrderId) {
		if (!preg_match('/^cbx(\d+)-([a-z0-9]+)-[a-f0-9]{20}$/', (string) $extOrderId, $match)) {
			return 0;
		}
		return hash_equals(self::extOrderIdOf((int) $match[1], $match[2]), (string) $extOrderId) ? (int) $match[1] : 0;
	}

	/** @return string The key in the return address of a ledger row: only this store can make it */
	protected static function getReturnKey($paymentId) {
		return substr(hash_hmac('sha256', 'payu-return|'.(int) $paymentId, Commerce2PaymentService::getRequestKey($paymentId)), 0, 32);
	}

	/**
	 * @param object $attempt getAttempt()
	 * @param array $add
	 * @return array The attempt's payload for the page, with $add
	 */
	protected function payloadOf($attempt, array $add) {
		return $add + (array) ($attempt->raw['clientPayload'] ?? array());
	}

	/**
	 * The customer is back from the bank's page (in the frame or in the window), or PayU notifies.
	 *
	 * @throws Exception A notification whose order PayU could not be asked about: answered with 400, PayU sends it again
	 */
	public function handleCallback(Commerce2PaymentCallback $req) {

		self::useTestMode($req->settings, $req->testMode);

		if ($req->source === Commerce2PaymentCallback::SOURCE_WEBHOOK) {
			return $this->handleNotification($req);
		}

		// The row the return address names, where its key is right and it is the order's; else the order's latest attempt
		$attempt = null;
		$paymentId = (int) $req->param('payment_id', 0);
		if ($paymentId && hash_equals(self::getReturnKey($paymentId), (string) $req->param('payu_key', ''))) {
			$attempt = self::getAttempt('p.`id` = :id', $paymentId);
			if ($attempt && (int) $attempt->order_id !== (int) $req->orderId) {
				$attempt = null;
			}
		}
		if (!$attempt) {
			$attempt = self::getAttempt('p.`order_id` = :id', (int) $req->orderId);
		}
		if (!$attempt || self::orderIdOf($attempt) === '') {
			return Commerce2PaymentOutcome::pending(null, 'no PayU order for the order');
		}
		$req->paymentId = (int) $attempt->id;

		try {
			return $this->orderOutcome($attempt, $req->settings);
		}
		catch (Exception $e) {
			KLog::log('PayU: the return of order '.(int) $req->orderId.' could not be checked: '.$e->getMessage(), 'error');
			return Commerce2PaymentOutcome::pending(self::orderIdOf($attempt), 'PayU could not be asked');
		}
	}

	/**
	 * A notification: its signature must be the POS's (the second key); what happened is then read at PayU.
	 *
	 * @param Commerce2PaymentCallback $req
	 * @return Commerce2PaymentOutcome
	 * @throws Exception
	 */
	protected function handleNotification(Commerce2PaymentCallback $req) {

		$req->orderId = 0;
		$req->paymentId = 0;

		$secondKey = trim((string) $req->settings->get('second_key', ''));
		if ($secondKey === '' || !self::signatureMatches((string) $req->rawBody, (string) $req->header('OpenPayu-Signature', ''), $secondKey)) {
			KLog::log('PayU notification refused: '.(($secondKey === '') ? 'the store has no second key' : 'the signature is not the POS\'s').'.', 'payment');
			$refused = Commerce2PaymentOutcome::pending(null, 'refused');
			$refused->ackBody = 'refused';
			$refused->ackStatus = 400;
			return $refused;
		}

		$event = json_decode((string) $req->rawBody, true);
		$order = (array) ($event['order'] ?? array());
		$paymentId = self::paymentIdOfExtOrderId((string) ($order['extOrderId'] ?? ''));
		$attempt = $paymentId ? self::getAttempt('p.`id` = :id', $paymentId) : null;

		// A refund's notification, or another store's order on the same POS: nothing of ours
		if (!$attempt || empty($order['orderId'])) {
			KenedoObserver::triggerEvent('onCbxPayuNotification', array($order, 0));
			$ignored = Commerce2PaymentOutcome::pending(null, 'PayU: not an order of this store');
			$ignored->ackBody = 'OK';
			return $ignored;
		}

		// The order the notification is about, which may be an earlier one of the attempt (declined before)
		$attempt->raw['payu']['orderId'] = (string) $order['orderId'];
		$attempt->transaction_id = (string) $order['orderId'];
		$outcome = $this->orderOutcome($attempt, $req->settings);

		// An earlier order of the attempt that was declined says nothing about the attempt now
		$current = (string) ($attempt->raw['payu']['current'] ?? '');
		if ($outcome->status !== 'paid' && $current !== '' && $current !== (string) $order['orderId']) {
			$outcome = Commerce2PaymentOutcome::pending(null, 'PayU: an earlier order of the attempt');
		}
		else {
			$req->orderId = (int) $attempt->order_id;
			$req->paymentId = (int) $attempt->id;
		}

		KenedoObserver::triggerEvent('onCbxPayuNotification', array($order, (int) $req->orderId));
		$outcome->ackBody = 'OK';
		return $outcome;
	}

	/**
	 * @param string $rawBody
	 * @param string $header OpenPayu-Signature: "sender=...;signature=...;algorithm=MD5;content=DOCUMENT"
	 * @param string $secondKey
	 * @return bool The hash of the body and the second key is the header's signature
	 */
	protected static function signatureMatches($rawBody, $header, $secondKey) {
		$parts = array();
		foreach (explode(';', $header) as $pair) {
			$kv = explode('=', trim($pair), 2);
			if (count($kv) === 2) {
				$parts[strtolower(trim($kv[0]))] = trim($kv[1]);
			}
		}
		$algorithms = array('MD5' => 'md5', 'SHA' => 'sha1', 'SHA1' => 'sha1', 'SHA256' => 'sha256', 'SHA-256' => 'sha256');
		$algorithm = $algorithms[strtoupper((string) ($parts['algorithm'] ?? 'MD5'))] ?? '';
		$given = strtolower((string) ($parts['signature'] ?? ''));
		if ($algorithm === '' || $given === '') {
			return false;
		}
		return hash_equals(hash($algorithm, $rawBody.$secondKey), $given);
	}

	/**
	 * How the order's latest attempt stands, for the customer's waiting page: PayU is asked at most every ASK_EVERY seconds,
	 * in between the ledger answers.
	 */
	public function getPaymentStatus(Commerce2PaymentContext $ctx) {

		self::useTestMode($ctx->settings, $ctx->testMode);

		$attempt = self::getAttempt('p.`order_id` = :id', (int) $ctx->orderId);
		if (!$attempt || !in_array($attempt->status, array('initiated', 'pending'), true) || self::orderIdOf($attempt) === '') {
			return parent::getPaymentStatus($ctx);
		}
		if (time() - (int) ($attempt->raw['payu']['askedAt'] ?? 0) < self::ASK_EVERY) {
			return Commerce2PaymentOutcome::pending(self::orderIdOf($attempt), 'asked PayU a moment ago');
		}

		try {
			$outcome = $this->orderOutcome($attempt, $ctx->settings);
		}
		catch (Exception $e) {
			return Commerce2PaymentOutcome::pending(self::orderIdOf($attempt), 'PayU could not be asked');
		}

		if ($outcome->status === 'pending') {
			$raw = $attempt->raw;
			$raw['payu']['askedAt'] = time();
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__cbx_payment` SET `raw_response` = :raw WHERE `id` = :id", array('raw' => json_encode($raw, JSON_UNESCAPED_SLASHES), 'id' => (int) $attempt->id));
			$db->query();
		}
		return $outcome;
	}

	/** The daily tidying: PayU is asked, whenever the attempt was asked about last. */
	public function settleOpenPayment(Commerce2PaymentContext $ctx) {

		self::useTestMode($ctx->settings, $ctx->testMode);

		$attempt = self::getAttempt('p.`order_id` = :id', (int) $ctx->orderId);
		if (!$attempt || self::orderIdOf($attempt) === '') {
			return parent::getPaymentStatus($ctx);
		}
		return $this->orderOutcome($attempt, $ctx->settings);
	}

	/**
	 * Takes the attempt back: an order at PayU that is not paid is cancelled there. True where nothing was created at PayU
	 * yet; false only where the money is taken already or PayU cannot be asked.
	 */
	public function withdrawPayment(Commerce2PaymentContext $ctx) {

		self::useTestMode($ctx->settings, $ctx->testMode);

		$attempt = self::getAttempt('p.`id` = :id', (int) $ctx->paymentId);
		if (!$attempt) {
			return false;
		}
		$orderId = self::orderIdOf($attempt);
		if ($orderId === '') {
			return true;
		}

		$order = self::readOrder($ctx->settings, $orderId);
		if ($order === null) {
			return false;
		}
		$status = (string) ($order['status'] ?? '');
		if ($status === 'COMPLETED') {
			return false;
		}
		if ($status === 'CANCELED') {
			return true;
		}
		return $this->cancelAtPayu($ctx->settings, $orderId);
	}

	/**
	 * What PayU says about an attempt's order, as an outcome - collecting an order that waits for the shop on the way. Its raw
	 * keeps the attempt's own data.
	 *
	 * @param object $attempt  getAttempt()
	 * @param object $settings
	 * @return Commerce2PaymentOutcome
	 * @throws Exception When PayU gave no answer
	 */
	protected function orderOutcome($attempt, $settings) {

		$orderId = self::orderIdOf($attempt);
		$raw = $attempt->raw;
		$raw['payu']['orderId'] = $orderId;
		$raw['payu']['current'] = (string) ($attempt->raw['payu']['current'] ?? '') ?: $orderId;

		$order = self::readOrder($settings, $orderId);
		if ($order === null) {
			throw new Exception('PayU gave no answer about order '.$orderId.' of payment '.(int) $attempt->id.'.');
		}

		$status = (string) ($order['status'] ?? '');
		$minor = (int) ($order['totalAmount'] ?? 0);
		$currency = strtoupper((string) ($order['currencyCode'] ?? ''));
		$raw['payu']['status'] = $status;
		unset($raw['payu']['askedAt']);

		if ($status === 'COMPLETED') {
			return self::paidOutcome($orderId, $minor, $currency, $raw);
		}

		if ($status === 'WAITING_FOR_CONFIRMATION') {
			// Not for this attempt any more (taken back), or not the order's money: the reservation ends
			$withdrawn = ($attempt->status === 'cancelled');
			$expected = self::minor($attempt->amount, $attempt->currency);
			if ($withdrawn || $minor !== $expected || $currency !== strtoupper((string) $attempt->currency)) {
				$this->cancelAtPayu($settings, $orderId);
				if ($withdrawn) {
					$outcome = Commerce2PaymentOutcome::cancelled('PayU: authorized after the payment was taken back, cancelled');
					$outcome->transactionId = $orderId;
					$outcome->raw = $raw;
					return $outcome;
				}
				KLog::log('PayU: order '.$orderId.' of payment '.(int) $attempt->id.' is for '.$minor.' '.$currency.', expected '.$expected.' '.$attempt->currency.'. Cancelled.', 'error');
				return Commerce2PaymentOutcome::declined('PayU: the amount does not match the order', 'invalid_amount', $orderId, $raw);
			}
			$response = self::json('PUT', self::base($settings).'/api/v2_1/orders/'.rawurlencode($orderId).'/status', array('Authorization: Bearer '.self::accessToken($settings)),
				array('orderId' => $orderId, 'orderStatus' => 'COMPLETED'));
			if (($response['body']['status']['statusCode'] ?? '') === 'SUCCESS') {
				return self::paidOutcome($orderId, $minor, $currency, $raw);
			}
			if ($response['status'] === 0 || $response['status'] >= 500) {
				throw new Exception('PayU gave no answer to the collection of order '.$orderId.'.');
			}
			self::logRefusal('the collection of order '.$orderId, $response);
			return Commerce2PaymentOutcome::pending($orderId, 'PayU: waiting for confirmation', $raw);
		}

		if ($status === 'CANCELED') {
			$code = $this->cardCodeOf($settings, $orderId);
			$raw['payu']['cardCode'] = $code;
			$plain = ltrim($code, 'S');
			return Commerce2PaymentOutcome::declined(KText::_('COMMERCE2_PAYMENT_DECLINED_TITLE', 'The card was declined.'),
				self::CARD_CODES[$plain] ?? 'card_declined', $orderId, $raw);
		}

		// NEW, PENDING: the bank's page is open, or the payment is under way
		return Commerce2PaymentOutcome::pending($orderId, 'PayU: '.($status ?: 'unknown'), $raw);
	}

	/**
	 * @return Commerce2PaymentOutcome Paid, with PayU's order id (what a refund names)
	 */
	protected static function paidOutcome($orderId, $minor, $currency, array $raw) {
		$raw['payu']['status'] = 'COMPLETED';
		return Commerce2PaymentOutcome::paid($orderId, $minor / Commerce2PaymentService::toMinor(1, $currency), $currency, $raw);
	}

	/**
	 * @return string The card's answer of the order's transaction (cardResponseCode, e.g. S05), '' for none
	 */
	protected function cardCodeOf($settings, $orderId) {
		$response = self::json('GET', self::base($settings).'/api/v2_1/orders/'.rawurlencode($orderId).'/transactions', array('Authorization: Bearer '.self::accessToken($settings)));
		$code = (string) ($response['body']['transactions'][0]['card']['cardData']['cardResponseCode'] ?? '');
		return preg_match('/^[A-Z0-9]{1,8}$/', $code) ? $code : '';
	}

	/**
	 * @param object $settings
	 * @param string $orderId
	 * @return array|null PayU's order, null without an answer
	 */
	protected static function readOrder($settings, $orderId) {
		$response = self::json('GET', self::base($settings).'/api/v2_1/orders/'.rawurlencode($orderId), array('Authorization: Bearer '.self::accessToken($settings)));
		if ($response['status'] === 0 || $response['status'] >= 500 || !is_array($response['body'])) {
			return null;
		}
		return (array) ($response['body']['orders'][0] ?? array());
	}

	/**
	 * Cancels an order at PayU that is not paid.
	 *
	 * @param object $settings
	 * @param string $orderId
	 * @return bool It is cancelled
	 */
	protected function cancelAtPayu($settings, $orderId) {
		$response = self::json('DELETE', self::base($settings).'/api/v2_1/orders/'.rawurlencode($orderId), array('Authorization: Bearer '.self::accessToken($settings)));
		if (($response['body']['status']['statusCode'] ?? '') === 'SUCCESS') {
			return true;
		}
		self::logRefusal('to cancel order '.$orderId, $response);
		return false;
	}

	/**
	 * The latest ledger row of PayU's that matches.
	 *
	 * @param string $condition
	 * @param int    $id
	 * @return object|null The cbx_payment row, plus raw (decoded raw_response)
	 */
	protected static function getAttempt($condition, $id) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT p.* FROM `#__cbx_payment` AS p WHERE ".$condition." AND p.`provider_key` = :key ORDER BY p.`id` DESC LIMIT 1",
			array('id' => (int) $id, 'key' => self::PROVIDER_KEY));
		$attempt = $db->loadObject();
		if (!$attempt) {
			return null;
		}
		$raw = json_decode((string) $attempt->raw_response, true);
		$attempt->raw = is_array($raw) ? $raw : array();
		return $attempt;
	}

	/** @return string The PayU order of an attempt, '' for none */
	protected static function orderIdOf($attempt) {
		$orderId = (string) ($attempt->raw['payu']['orderId'] ?? '') ?: (string) $attempt->transaction_id;
		return preg_match('/^[A-Za-z0-9]{1,100}$/', $orderId) ? $orderId : '';
	}

	/** The provider row's test mode, for isTest() */
	protected static function useTestMode($settings, $testMode) {
		$settings->set('__test_mode', $testMode ? '1' : '0');
	}

	// ================================================================================================
	// AI agents' delegated payments
	// ================================================================================================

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
		if (!$this->takesCurrency($ctx->settings, $ctx->currency)) {
			return Commerce2PaymentOutcome::declined(self::currencyRefusal($ctx->currency), 'currency_not_supported');
		}

		$token = self::accessToken($ctx->settings);
		if ($token === '') {
			return Commerce2PaymentOutcome::declined('PayU did not accept the store\'s client credentials.', 'processing_error');
		}

		$minor = (string) self::minor($ctx->amount, $ctx->currency);
		$description = KText::sprintf('COMMERCE2_PAYMENT_PAYU_ORDER', $ctx->orderNumber);
		$extOrderId = self::extOrderIdOf($ctx->paymentId, bin2hex(random_bytes(4)));

		$response = self::json('POST', self::base($ctx->settings).'/api/v2_1/orders', array('Authorization: Bearer '.$token), array(
			'notifyUrl'     => self::getWebhookUrl(),
			'continueUrl'   => $ctx->returnUrl,
			'customerIp'    => self::customerIp(),
			'merchantPosId' => trim((string) $ctx->settings->get('pos_id', '')),
			'description'   => $description,
			'currencyCode'  => strtoupper($ctx->currency),
			'totalAmount'   => $minor,
			'extOrderId'    => $extOrderId,
			'products'      => array(array('name' => $description, 'unitPrice' => $minor, 'quantity' => '1')),
			'payMethods'    => array('payMethod' => array('type' => 'PBL', 'value' => 'ap', 'authorizationCode' => base64_encode($credential->token))),
		));

		if ($response['status'] === 0) {
			return self::unreachable($response, 'PayU');
		}

		$body = is_array($response['body']) ? $response['body'] : array();
		$statusCode = (string) ($body['status']['statusCode'] ?? '');
		$orderId = (string) ($body['orderId'] ?? '');
		$raw = array('orderId' => $orderId, 'statusCode' => $statusCode, 'payu' => array('orderId' => $orderId, 'extOrderId' => $extOrderId));

		if ($statusCode === 'WARNING_CONTINUE_3DS' && !empty($body['redirectUri'])) {
			return Commerce2PaymentOutcome::requiresAction($orderId, (string) $body['redirectUri'], $raw);
		}

		if ($statusCode === 'SUCCESS' && $orderId !== '') {
			$outcome = self::orderStatus($ctx->settings, $orderId);
			return ($outcome->status === 'pending') ? Commerce2PaymentOutcome::requiresAction($orderId, $ctx->cancelUrl, $raw) : $outcome;
		}

		return Commerce2PaymentOutcome::declined('PayU refused the payment: '.(string) ($body['status']['statusDesc'] ?? ($statusCode ?: 'HTTP '.$response['status'])),
			self::DECLINE_CODES[$statusCode] ?? 'card_declined', $orderId ?: null, $raw);
	}

	protected function retrieveDelegated($payment, $settings, array $params) {
		return self::orderStatus($settings, (string) $payment->transaction_id);
	}

	/** COMPLETED = paid; CANCELED = declined; else still pending. */
	protected static function orderStatus($settings, $orderId) {
		$order = self::readOrder($settings, $orderId) ?? array();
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
		return Commerce2PaymentOutcome::failed('PayU refused the refund: '.self::errorOf($response));
	}

	/** Cancels an order at PayU that is not paid; a paid one is refunded instead. */
	public function cancelDelegatedPayment($payment, $settings) {
		if ($this->cancelAtPayu($settings, (string) $payment->transaction_id)) {
			return Commerce2PaymentOutcome::cancelled('cancelled at PayU');
		}
		return Commerce2PaymentOutcome::failed('PayU did not cancel order '.(string) $payment->transaction_id.'.');
	}

	// ================================================================================================
	// PayU's API
	// ================================================================================================

	protected static function base($settings) {
		return self::isTest($settings) ? 'https://secure.snd.payu.com' : 'https://secure.payu.com';
	}

	/**
	 * An OAuth token (client_credentials) of the store's client id and secret, once per request.
	 *
	 * @param object $settings
	 * @return string '' where PayU refused the keys
	 */
	protected static function accessToken($settings) {
		$clientId = trim((string) $settings->get('client_id', ''));
		$cacheKey = self::base($settings).'|'.$clientId.'|'.hash('sha256', (string) $settings->get('client_secret', ''));
		if (!isset(self::$tokens[$cacheKey])) {
			$response = Commerce2DelegatedHttp::request('POST', self::base($settings).'/pl/standard/user/oauth/authorize', array('Content-Type: application/x-www-form-urlencoded'),
				http_build_query(array('grant_type' => 'client_credentials', 'client_id' => $clientId, 'client_secret' => trim((string) $settings->get('client_secret', '')))));
			$token = (string) ($response['body']['access_token'] ?? '');
			if ($token === '') {
				return '';
			}
			self::$tokens[$cacheKey] = $token;
		}
		return self::$tokens[$cacheKey];
	}

	/** @return string What PayU said was wrong */
	protected static function errorOf(array $response) {
		$code = (string) ($response['body']['status']['statusCode'] ?? '');
		$desc = (string) ($response['body']['status']['statusDesc'] ?? '');
		$text = trim($code.' '.$desc);
		return ($text !== '') ? $text : ($response['error'] ?: 'HTTP '.$response['status']);
	}

	protected static function logRefusal($what, array $response) {
		KLog::log('PayU refused '.$what.': '.self::errorOf($response), 'error');
	}

}
