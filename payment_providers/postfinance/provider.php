<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderPostfinance - PostFinance Checkout (Switzerland): cards, PostFinance Pay, E-Finance, TWINT and
 * what else the merchant's space offers. The setting `input_mode` says where the customer pays:
 *
 *   embedded (default)  on the shop's payment page (ACTION_EMBEDDED): the methods are listed there, and the fields of
 *                       one that has any (cards) are PostFinance's, in PostFinance's frame. No card data passes the
 *                       shop. A method without fields (PostFinance Pay, E-Finance) goes to its own sign-in and back.
 *   redirect            on PostFinance's payment page (ACTION_REDIRECT); also where the frame is not to be had.
 *
 * The API is version 2.0 (https://checkout.postfinance.ch/api/v2.0); version 1 is deprecated. Every request carries a
 * JWT of its own, signed (HS256) with the application user's authentication key over the request's method and path,
 * and the space in the `Space` header.
 *
 * What PostFinance's states mean here (tried in the test environment, 2026-12-20):
 *
 *   FULFILL                         paid - the only state in which goods may be delivered
 *   AUTHORIZED, COMPLETED           waiting: the delivery decision (a manual check, a late booking) is still open
 *   PENDING, CONFIRMED, PROCESSING  waiting: the customer is paying
 *   FAILED                          over: declined, cancelled by the customer (a failure reason of its own), timed out
 *   VOIDED, DECLINE                 over: not to be delivered
 *
 * Nothing the browser or a webhook says is trusted: both only lead to the transaction, which is read from the API
 * with the store's credentials. The webhook's body names the transaction (entityId); the transaction's meta data
 * names the order and the payment, and that payment's ledger row has to name the transaction in turn - a space that
 * serves two stores (live and staging) never pays the other one's order.
 *
 * Test mode is the provider row's: it forces PostFinance's test environment, live mode the production one, so the
 * mode of the space's processors does not matter.
 *
 * Settings: space_id, user_id (application user), auth_key (its authentication key, secret), input_mode.
 *
 * @see docs/admin-guide/commerce/set-up-postfinance-checkout.md
 * @see https://checkout.postfinance.ch/en-us/doc/api/web-service
 */
class Commerce2ProviderPostfinance extends Commerce2PaymentProviderBase {

	const API_HOST = 'https://checkout.postfinance.ch';
	const API_PATH = '/api/v2.0';

	/** PostFinance's failure reason "Cancellation Initiated by User" */
	const REASON_CANCELLED_BY_USER = 1460695272591;

	public function getKey() {
		return 'postfinance';
	}

	public function getTitle() {
		return KText::_('COMMERCE2_PAYMENT_POSTFINANCE_TITLE', 'PostFinance Checkout');
	}

	public function getSettingKeys() {
		return array_merge(array('space_id', 'user_id', 'auth_key', 'input_mode'), $this->getMethodSettingKeys());
	}

	/** By PostFinance's numbers for its payment methods: the same in every space. */
	public function getMethodChoices() {
		return array(
			'1457546097597' => array('title' => KText::_('COMMERCE2_PAYMENT_METHOD_CARDS', 'Credit and debit cards')),
			'1689233132073' => array('title' => 'PostFinance Pay'),
			'1460954915005' => array('title' => 'PostFinance E-Finance'),
			'1457546097639' => array('title' => 'TWINT'),
			'1457546097613' => array('title' => 'PayPal'),
			'1754840745162' => array('title' => 'Wero'),
			'1566387848468' => array('title' => 'Reka'),
			'1730127080624' => array('title' => 'CembraPay Invoice'),
			'1730127735098' => array('title' => 'CembraPay Installment'),
			'1457546097598' => array('title' => KText::_('Invoice')),
			'1457546097615' => array('title' => 'Alipay'),
			'1575616071679' => array('title' => 'WeChat Pay'),
		);
	}

	/**
	 * What a transaction may be paid with, where the store leaves methods out: PostFinance wants the ids of the space's own
	 * set-ups of its methods.
	 *
	 * @param object $settings
	 * @return int[]|null null when everything is offered: PostFinance is not asked and the transaction names nothing
	 * @throws Exception when PostFinance does not say, so that nobody pays with a method the store left out
	 */
	protected function getAllowedMethodConfigurations($settings) {

		$leftOut = array_filter(array_keys($this->getMethodChoices()), function ($id) use ($settings) { return !$this->isMethodOffered($id, $settings); });
		if (!$leftOut) {
			return null;
		}

		$response = $this->call($settings, 'GET', '/payment/method-configurations?limit=100');
		if (!$this->isOk($response) || !is_array($response['body'])) {
			throw new Exception('PostFinance did not list the payment methods of the space.');
		}

		$allowed = array();
		foreach ((array) ($response['body']['data'] ?? array()) as $configuration) {
			if (!in_array((string) ($configuration['paymentMethod']['id'] ?? ''), array_map('strval', $leftOut), true)) {
				$allowed[] = (int) $configuration['id'];
			}
		}
		return $allowed;
	}

	public function getSecretSettingKeys() {
		return array('auth_key');
	}

	public function isConfigured($settings) {
		foreach (array('space_id', 'user_id', 'auth_key') as $key) {
			if (trim((string) $settings->get($key, '')) === '') {
				return false;
			}
		}
		return true;
	}

	/** What the shop can expect; the store's choice is read in startPayment() */
	public function getInputMode() {
		return 'embedded';
	}

	public function supportsWebhook() {
		return true;
	}

	/**
	 * Creates the transaction and lets the customer pay it, on the shop's payment page or on PostFinance's. Success and
	 * failure both come back to the return URL: what happened is read from the transaction there.
	 */
	public function startPayment(Commerce2PaymentContext $ctx) {

		if (!$this->isConfigured($ctx->settings)) {
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_PROVIDER_UNAVAILABLE'));
		}

		$transaction = $this->buildTransaction($ctx);

		$allowed = $this->getAllowedMethodConfigurations($ctx->settings);
		if ($allowed === array()) {
			// An empty list would mean "all" to PostFinance
			KLog::log('PostFinance: none of the methods ticked in the settings is set up in the space (order '.$ctx->orderId.').', 'error');
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}
		if ($allowed !== null) {
			$transaction['allowedPaymentMethodConfigurations'] = $allowed;
		}

		KenedoObserver::triggerEvent('onConfigboxCommercePostfinanceTransaction', array(&$transaction, $ctx));

		$created = $this->call($ctx->settings, 'POST', '/payment/transactions', $transaction);
		$id = is_array($created['body']) ? (string) ($created['body']['id'] ?? '') : '';
		if (!$this->isOk($created) || $id === '') {
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}

		if ($ctx->settings->get('input_mode', 'embedded') !== 'redirect') {
			$result = $this->startOnPage($ctx, $id);
			if ($result) {
				return $result;
			}
		}

		return $this->startHosted($ctx, $id);
	}

	/**
	 * The payment on the shop's own page: the methods, and the address of the script that draws their fields
	 * (assets/javascript/payments/postfinanceframe.js).
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @param string $id The transaction
	 * @return Commerce2PaymentResult|null null when PostFinance offers nothing for the frame
	 */
	protected function startOnPage(Commerce2PaymentContext $ctx, $id) {

		$methods = $this->getMethods($ctx, $id, 'IFRAME');
		if (!$methods) {
			return null;
		}

		// The address comes as plain text, not as JSON. The page loads the script, so only from PostFinance
		$script = $this->call($ctx->settings, 'GET', '/payment/transactions/'.$id.'/iframe-javascript-url');
		$url = trim((string) $script['raw'], " \t\r\n\"");
		if (!$this->isOk($script) || strpos($url, self::API_HOST.'/') !== 0) {
			KLog::log('PostFinance: no script for the fields of transaction '.$id.' (order '.$ctx->orderId.'), the customer goes to the payment page.', 'error');
			return null;
		}

		// The transaction's id stays with the attempt: getTransactionId()
		return Commerce2PaymentResult::embedded(array(
			'flow'          => 'postfinance',
			'transactionId' => $id,
			'scriptUrl'     => $url,
			'methods'       => $methods,
		), 'pending');
	}

	/**
	 * The payment on PostFinance's page.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @param string $id The transaction
	 * @return Commerce2PaymentResult
	 */
	protected function startHosted(Commerce2PaymentContext $ctx, $id) {

		// A page without any way to pay is a dead end: before the live contracts are active the space offers none
		if ($this->getMethods($ctx, $id, 'PAYMENT_PAGE') === array()) {
			KLog::log('PostFinance: the space offers no payment method for '.$ctx->currency.' in '.($ctx->testMode ? 'test' : 'live').' mode (order '.$ctx->orderId.'). Check the payment methods and contracts in PostFinance Checkout.', 'error');
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}

		// The address comes as plain text, not as JSON
		$page = $this->call($ctx->settings, 'GET', '/payment/transactions/'.$id.'/payment-page-url');
		$url = trim((string) $page['raw'], " \t\r\n\"");
		if (!$this->isOk($page) || strpos($url, 'https://') !== 0) {
			KLog::log('PostFinance: no payment page for transaction '.$id.' (order '.$ctx->orderId.').', 'error');
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}

		// The transaction's id stays with the attempt: getTransactionId()
		$result = Commerce2PaymentResult::redirect($url, 'pending');
		$result->clientPayload = array('transactionId' => $id);
		return $result;
	}

	/**
	 * The payment methods PostFinance offers for the transaction, in the space's order.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @param string $id   The transaction
	 * @param string $mode IFRAME or PAYMENT_PAGE
	 * @return array|null {id, title, description, image} each; null when PostFinance did not say
	 */
	protected function getMethods(Commerce2PaymentContext $ctx, $id, $mode) {

		$response = $this->call($ctx->settings, 'GET', '/payment/transactions/'.$id.'/payment-method-configurations?integrationMode='.$mode);
		if (!$this->isOk($response) || !is_array($response['body'])) {
			return null;
		}

		// Texts come per language: the page's, else the first
		$text = function ($texts) {
			$texts = is_array($texts) ? array_filter($texts) : array();
			return (string) ($texts[KText::getLanguageTag()] ?? (reset($texts) ?: ''));
		};

		$methods = array();
		foreach ((array) ($response['body']['data'] ?? $response['body']) as $method) {
			if (!is_array($method) || empty($method['id'])) {
				continue;
			}
			$image = (string) ($method['resolvedImageUrl'] ?? '');
			$methods[] = array(
				'id'          => (int) $method['id'],
				'title'       => $text($method['resolvedTitle'] ?? null) ?: (string) ($method['name'] ?? ''),
				'description' => trim(strip_tags($text($method['resolvedDescription'] ?? null))),
				'image'       => (strpos($image, self::API_HOST.'/') === 0) ? $image : '',
			);
		}
		return $methods;
	}

	/**
	 * The transaction as PostFinance gets it. One line with the order's total: the sum of rounded lines could miss it
	 * by a cent. A store changes it with the event onConfigboxCommercePostfinanceTransaction(&$transaction, $ctx).
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @return array
	 */
	protected function buildTransaction(Commerce2PaymentContext $ctx) {

		$transaction = array(
			'lineItems' => array(array(
				'name'               => mb_substr($this->getLineName($ctx), 0, 150),
				'uniqueId'           => 'order-'.(int) $ctx->orderId,
				'quantity'           => 1,
				'amountIncludingTax' => round((float) $ctx->amount, 2),
				'type'               => 'PRODUCT',
			)),
			'currency'                     => strtoupper((string) $ctx->currency),
			'merchantReference'            => substr(preg_replace('/[^\x20-\x7e]/', '', (string) $ctx->orderNumber), 0, 100),
			'language'                     => KText::getLanguageTag(),
			'successUrl'                   => $ctx->returnUrl,
			'failedUrl'                    => $ctx->returnUrl,
			'autoConfirmationEnabled'      => true,
			// A declined or cancelled payment comes back to the shop's checkout, where the customer can pay again. With
			// another try at PostFinance they would be left on its page
			'chargeRetryEnabled'           => false,
			// The money is taken at once, also where a method of the space is set to take it later
			'completionBehavior'           => 'COMPLETE_IMMEDIATELY',
			'environmentSelectionStrategy' => $ctx->testMode ? 'FORCE_TEST_ENVIRONMENT' : 'FORCE_PRODUCTION_ENVIRONMENT',
			'metaData'                     => array('orderId' => (string) (int) $ctx->orderId, 'paymentId' => (string) (int) $ctx->paymentId),
		);

		// PostFinance refuses the whole transaction for an address it does not take
		$email = trim((string) ($ctx->billing['email'] ?? ''));
		if ($email !== '' && strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$transaction['customerEmailAddress'] = $email;
		}

		return $transaction;
	}

	/**
	 * What the customer reads on the payment page. An order that waits for this payment has no number of the store's
	 * yet, only a placeholder: it is "Your order" then, as on the shop's own payment page.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @return string
	 */
	protected function getLineName(Commerce2PaymentContext $ctx) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order` WHERE `id` = :id", array('id' => (int) $ctx->orderId));
		$order = $db->loadObject();
		return ($order && ConfigboxCommerce2Provisional::isProvisional($order))
			? KText::_('COMMERCE2_PAYMENT_YOUR_ORDER', 'Your order')
			: KText::sprintf('COMMERCE2_PAYMENT_STRIPE_LINE_NAME', $ctx->orderNumber);
	}

	/**
	 * The customer's return and PostFinance's webhook.
	 *
	 * @throws Exception when a webhook's transaction cannot be read now: the controller answers 400 and PostFinance
	 *                   delivers it again
	 */
	public function handleCallback(Commerce2PaymentCallback $req) {

		if (!$this->isConfigured($req->settings)) {
			return Commerce2PaymentOutcome::pending(null, 'not configured');
		}
		if ($req->source === Commerce2PaymentCallback::SOURCE_WEBHOOK) {
			return $this->handleWebhook($req);
		}

		$payment = $this->getLatestPayment((int) $req->orderId);
		if (!$payment || $this->getTransactionId($payment) === '') {
			return Commerce2PaymentOutcome::pending(null, 'no transaction on return');
		}

		$id = $this->getTransactionId($payment);
		$transaction = $this->readTransaction($req->settings, $id);
		return ($transaction === null) ? Commerce2PaymentOutcome::pending($id, 'could not read the transaction') : $this->getOutcome($transaction);
	}

	/**
	 * @param Commerce2PaymentCallback $req
	 * @return Commerce2PaymentOutcome
	 * @throws Exception
	 */
	protected function handleWebhook(Commerce2PaymentCallback $req) {

		// What the request's address says about an order counts for nothing
		$req->orderId = 0;
		$req->paymentId = 0;

		$event = json_decode((string) $req->rawBody, true);
		$id = is_array($event) ? (int) ($event['entityId'] ?? 0) : 0;
		$entity = is_array($event) ? (string) ($event['listenerEntityTechnicalName'] ?? 'Transaction') : '';

		if ($id <= 0 || $entity !== 'Transaction') {
			return Commerce2PaymentOutcome::pending(null, 'not about a transaction');
		}
		if (isset($event['spaceId']) && (string) $event['spaceId'] !== trim((string) $req->settings->get('space_id', ''))) {
			return Commerce2PaymentOutcome::pending(null, 'another space');
		}

		$transaction = $this->readTransaction($req->settings, (string) $id, $notFound);
		if ($transaction === null) {
			if ($notFound) {
				return Commerce2PaymentOutcome::pending(null, 'no such transaction');
			}
			throw new Exception('PostFinance transaction '.$id.' could not be read.');
		}

		$payment = $this->getPayment((int) ($transaction['metaData']['paymentId'] ?? 0));
		if (!$payment || $this->getTransactionId($payment) !== (string) $id) {
			KLog::log('PostFinance webhook: transaction '.$id.' belongs to no payment of this store.', 'payment');
			return Commerce2PaymentOutcome::pending(null, 'not a payment of this store');
		}

		$req->orderId = (int) $payment->order_id;
		$req->paymentId = (int) $payment->id;

		return $this->getOutcome($transaction);
	}

	/**
	 * How the order's latest attempt stands at PostFinance: for the waiting page and for the housekeeping, which finds
	 * a payment whose webhook never came.
	 */
	public function getPaymentStatus(Commerce2PaymentContext $ctx) {

		$payment = $this->getLatestPayment((int) $ctx->orderId);
		$id = $payment ? $this->getTransactionId($payment) : '';

		if ($id === '' || !in_array($payment->status, array('initiated', 'pending'), true)) {
			return parent::getPaymentStatus($ctx);
		}

		$transaction = $this->readTransaction($ctx->settings, $id);
		return ($transaction === null) ? Commerce2PaymentOutcome::pending($id, 'could not read the transaction') : $this->getOutcome($transaction);
	}

	/**
	 * PostFinance cannot end a transaction the customer has open (voiding one takes the state AUTHORIZED; tried
	 * 2026-12-20); it ends by itself after half an hour.
	 * So this only says whether it is over already.
	 */
	public function withdrawPayment(Commerce2PaymentContext $ctx) {

		$payment = $this->getPayment((int) $ctx->paymentId);
		$id = $payment ? $this->getTransactionId($payment) : '';
		$transaction = ($id !== '') ? $this->readTransaction($ctx->settings, $id) : null;

		return $transaction !== null && in_array((string) ($transaction['state'] ?? ''), array('FAILED', 'VOIDED', 'DECLINE'), true);
	}

	/**
	 * @param array $transaction As read from the API
	 * @return Commerce2PaymentOutcome Always with the transaction's id, so the ledger finds its row
	 */
	protected function getOutcome(array $transaction) {

		$id = (string) ($transaction['id'] ?? '');
		$state = (string) ($transaction['state'] ?? '');
		$raw = array_intersect_key($transaction, array_flip(array('id', 'state', 'currency', 'authorizationAmount', 'completedAmount', 'authorizationEnvironment', 'merchantReference', 'userFailureMessage')));
		$reason = (array) ($transaction['failureReason'] ?? array());
		if ($reason) {
			$raw['failureReason'] = array_intersect_key($reason, array_flip(array('id', 'name', 'category')));
		}

		switch ($state) {

			case 'FULFILL':
				return Commerce2PaymentOutcome::paid($id, (float) ($transaction['completedAmount'] ?? 0), (string) ($transaction['currency'] ?? ''), $raw);

			case 'FAILED':
			case 'VOIDED':
			case 'DECLINE':
				$byCustomer = ((string) ($reason['id'] ?? '') === (string) self::REASON_CANCELLED_BY_USER);
				$outcome = $byCustomer ? Commerce2PaymentOutcome::cancelled('Customer cancelled at PostFinance') : Commerce2PaymentOutcome::failed('PostFinance: '.$state);
				$outcome->transactionId = $id;
				$outcome->raw = $raw;
				return $outcome;

			default:
				return Commerce2PaymentOutcome::pending($id, 'PostFinance: '.$state, $raw);
		}
	}

	/**
	 * @param int $paymentId
	 * @return object|null The ledger row, only one of this provider
	 */
	protected function getPayment($paymentId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_payment` WHERE `id` = :id AND `provider_key` = :key", array('id' => (int) $paymentId, 'key' => $this->getKey()));
		return $db->loadObject() ?: null;
	}

	/**
	 * @param int $orderId
	 * @return object|null The order's latest attempt with this provider
	 */
	protected function getLatestPayment($orderId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_payment` WHERE `order_id` = :order AND `provider_key` = :key ORDER BY `id` DESC LIMIT 1", array('order' => (int) $orderId, 'key' => $this->getKey()));
		return $db->loadObject() ?: null;
	}

	/**
	 * @param object $payment A ledger row
	 * @return string The transaction it started, '' for none. Kept in the start's payload, and in transaction_id from
	 *                the first outcome on (which replaces the payload)
	 */
	protected function getTransactionId($payment) {
		$raw = json_decode((string) $payment->raw_response, true);
		$id = (string) $payment->transaction_id !== '' ? $payment->transaction_id : ($raw['clientPayload']['transactionId'] ?? '');
		return ctype_digit((string) $id) ? (string) $id : '';
	}

	/**
	 * @param object $settings
	 * @param string $id
	 * @param bool   $notFound Set to true when PostFinance knows no such transaction in the space
	 * @return array|null null when it could not be read
	 */
	protected function readTransaction($settings, $id, &$notFound = false) {
		$response = $this->call($settings, 'GET', '/payment/transactions/'.(int) $id);
		$notFound = ($response['status'] === 404);
		return ($this->isOk($response) && is_array($response['body']) && !empty($response['body']['state'])) ? $response['body'] : null;
	}

	/** @return bool */
	protected function isOk(array $response) {
		return $response['status'] >= 200 && $response['status'] < 300;
	}

	/**
	 * A request to the API. A refusal goes to the error log with PostFinance's answer, never with the key or the token.
	 *
	 * @param object     $settings
	 * @param string     $method
	 * @param string     $path     Below /api/v2.0, with its query
	 * @param array|null $payload
	 * @return array Commerce2DelegatedHttp::request()
	 */
	protected function call($settings, $method, $path, $payload = null) {

		$response = Commerce2DelegatedHttp::request($method, self::API_HOST.self::API_PATH.$path, array(
			'Authorization: Bearer '.$this->getToken($settings, $method, self::API_PATH.$path),
			'Space: '.(int) trim((string) $settings->get('space_id', '')),
			'Content-Type: application/json',
			'Accept: application/json, text/plain;q=0.9, */*;q=0.5',
			'User-Agent: ConfigBox',
		), ($payload === null) ? null : json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

		if (!$this->isOk($response)) {
			KLog::log('PostFinance API '.$method.' '.$path.' answered '.($response['status'] ?: $response['error']).': '.mb_substr((string) $response['raw'], 0, 500), 'error');
		}

		return $response;
	}

	/**
	 * The JWT for one request (HS256 with the decoded authentication key).
	 *
	 * @param object $settings
	 * @param string $method
	 * @param string $path With its query, as requested
	 * @return string
	 */
	protected function getToken($settings, $method, $path) {

		$encode = function ($data) {
			return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
		};

		$content = $encode(json_encode(array('alg' => 'HS256', 'typ' => 'JWT', 'ver' => 1))).'.'.$encode(json_encode(array(
			'sub'           => trim((string) $settings->get('user_id', '')),
			'iat'           => time(),
			'requestPath'   => $path,
			'requestMethod' => $method,
		), JSON_UNESCAPED_SLASHES));

		return $content.'.'.$encode(hash_hmac('sha256', $content, (string) base64_decode(trim((string) $settings->get('auth_key', ''))), true));
	}

}
