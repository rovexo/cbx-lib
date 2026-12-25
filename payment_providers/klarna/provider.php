<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderKlarna - Klarna (pay now, pay later, financing) on the shop's own payment page (ACTION_EMBEDDED).
 *
 *   1. startPayment() creates a Klarna Payments session with the amounts; the payment page loads Klarna's widget with
 *      its client token (configbox/payments/klarna).
 *   2. "Pay" opens Klarna's window over the page. The customer signs in and approves there. Closed without paying, the
 *      customer is on the payment page still and can press Pay again. Card and bank details are entered at Klarna only.
 *   3. Once approved, the session holds an authorization. placeOrder() makes Klarna's order of it and has the money
 *      collected at once. Until then nothing is charged, so a payment that was taken back (withdrawPayment()) can't cost
 *      the customer anything.
 *
 * placeOrder() runs on the browser's word, on Klarna's own message (the authorization callback, for a browser that closed
 * too early), and when the housekeeping asks. One lock per payment and Klarna's answer to a repeated request - the same
 * order - keep that at one order. Nothing the browser or the message says is trusted: both only lead to the session our
 * own ledger row names, and that one is read from the API with the store's credentials.
 *
 * Klarna decides per order whether it offers anything (country, the country's own currency, the agreement, companies).
 * Without an offer the customer stays in the checkout, told to choose another method. A billing address with a company is
 * sent as one: Klarna serves companies only where the agreement has it.
 *
 * Settings: api_username, api_password (secret), region (eu | na | oc). Test mode is the provider row's.
 * Event: onConfigboxCommerceKlarnaSession(&$session, $ctx) before the session is created.
 *
 * @see docs/admin-guide/commerce/set-up-klarna.md
 * @see https://docs.klarna.com/acquirer/klarna/web-payments/integrate-with-klarna-payments/
 */
class Commerce2ProviderKlarna extends Commerce2PaymentProviderBase {

	/** The ledger states of a payment that is still under way */
	const OPEN = array('initiated', 'pending');

	/** The languages Klarna has for a purchase country; English works in all of them, the first is the fallback */
	const LANGUAGES = array(
		'AT' => array('de'), 'BE' => array('nl', 'fr'), 'CA' => array('en', 'fr'), 'CH' => array('de', 'fr', 'it'),
		'CZ' => array('cs'), 'DE' => array('de'), 'DK' => array('da'), 'ES' => array('es'), 'FI' => array('fi', 'sv'),
		'FR' => array('fr'), 'GR' => array('el'), 'HU' => array('hu'), 'IT' => array('it'), 'MX' => array('es'),
		'NL' => array('nl'), 'NO' => array('nb'), 'PL' => array('pl'), 'PT' => array('pt'), 'RO' => array('ro'),
		'SE' => array('sv'), 'SK' => array('sk'), 'US' => array('en', 'es'),
	);

	public function getKey() {
		return 'klarna';
	}

	public function getTitle() {
		return 'Klarna';
	}

	public function getSettingKeys() {
		return array('api_username', 'api_password', 'region');
	}

	public function getSecretSettingKeys() {
		return array('api_password');
	}

	public function isConfigured($settings) {
		return trim((string) $settings->get('api_username', '')) !== '' && trim((string) $settings->get('api_password', '')) !== '';
	}

	public function getInputMode() {
		return 'embedded';
	}

	public function getClientAssets($settings) {
		return array(
			'scripts' => array('https://x.klarnacdn.net/kp/lib/v1/api.js'),
			'config'  => array('flow' => 'klarna'),
			'opensWindow' => true,
		);
	}

	public function supportsWebhook() {
		return true;
	}

	/**
	 * Creates the session the payment page's widget works on.
	 */
	public function startPayment(Commerce2PaymentContext $ctx) {

		if (!$this->isConfigured($ctx->settings)) {
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_PROVIDER_UNAVAILABLE'));
		}

		$session = $this->buildSession($ctx);
		KenedoObserver::triggerEvent('onConfigboxCommerceKlarnaSession', array(&$session, $ctx));

		$created = $this->call($ctx->settings, $ctx->testMode, 'POST', '/payments/v1/sessions', $session);

		// Klarna refuses the whole session for an address it does not take; the customer enters it there then
		if ($created['status'] === 400 && isset($session['billing_address'])) {
			unset($session['billing_address'], $session['shipping_address']);
			$created = $this->call($ctx->settings, $ctx->testMode, 'POST', '/payments/v1/sessions', $session);
		}

		$sessionId = (string) ($created['body']['session_id'] ?? '');
		$clientToken = (string) ($created['body']['client_token'] ?? '');
		if (!$this->isOk($created) || $sessionId === '' || $clientToken === '') {
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}

		$categories = array_values(array_filter(array_column((array) ($created['body']['payment_method_categories'] ?? array()), 'identifier')));
		if (!$categories) {
			KLog::log('Klarna offers nothing for order '.$ctx->orderId.' ('.$session['purchase_country'].', '.$session['purchase_currency'].', '.($session['customer']['type'] ?? 'person').'). Check the countries, currencies and customer types of your Klarna agreement.', 'payment');
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_KLARNA_REFUSED', 'Klarna is not available for this order. Please choose another payment method.'));
		}

		// The payment page reads it from the ledger, and so does getSessionId()
		return Commerce2PaymentResult::embedded(array(
			'flow'        => 'klarna',
			'sessionId'   => $sessionId,
			'clientToken' => $clientToken,
			'categories'  => $categories,
		));
	}

	/**
	 * The payment session. One line with the order's total: the sum of rounded lines could miss it by a cent.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @return array
	 */
	protected function buildSession(Commerce2PaymentContext $ctx) {

		$country = strtoupper(trim((string) ($ctx->billing['country_code'] ?? '')));
		$total = Commerce2PaymentService::toMinor($ctx->amount, $ctx->currency);
		// US orders carry tax as a line of its own at Klarna, not inside the prices: none is stated there
		$tax = ($country === 'US') ? 0 : min($total, max(0, Commerce2PaymentService::toMinor($this->getOrderTax($ctx->orderId), $ctx->currency)));

		$session = array(
			'purchase_country'    => $country,
			'purchase_currency'   => strtoupper((string) $ctx->currency),
			'locale'              => $this->getLocale($country),
			'order_amount'        => $total,
			'order_tax_amount'    => $tax,
			'order_lines'         => array(array(
				'name'             => mb_substr(KText::sprintf('COMMERCE2_PAYMENT_STRIPE_LINE_NAME', $ctx->orderNumber), 0, 255),
				'quantity'         => 1,
				'unit_price'       => $total,
				'total_amount'     => $total,
				'total_tax_amount' => $tax,
				// Two decimals, 2000 is 20 %. Several rates in one order: the average
				'tax_rate'         => ($tax > 0 && $tax < $total) ? (int) round($tax / ($total - $tax) * 10000) : 0,
			)),
			'merchant_reference1' => mb_substr((string) $ctx->orderNumber, 0, 255),
			'merchant_reference2' => (string) (int) $ctx->orderId,
		);

		if (trim((string) ($ctx->billing['organization'] ?? '')) !== '') {
			$session['customer'] = array('type' => 'organization');
		}

		$billing = $this->getAddress($ctx->billing);
		if ($billing) {
			$session['billing_address'] = $billing;
			$shipping = $this->getAddress($ctx->shipping);
			if ($shipping) {
				$session['shipping_address'] = $shipping;
			}
		}

		// Where Klarna reports the approval itself. It calls HTTPS addresses only
		if (strpos((string) $ctx->webhookUrl, 'https://') === 0) {
			$session['merchant_urls'] = array('authorization' => $this->addToUrl($ctx->webhookUrl, 'provider_key='.$this->getKey().'&payment_id='.(int) $ctx->paymentId));
		}

		return $session;
	}

	/**
	 * @param string $url
	 * @param string $query
	 * @return string
	 */
	protected function addToUrl($url, $query) {
		return $url.((strpos($url, '?') === false) ? '?' : '&').$query;
	}

	/**
	 * The customer's language where Klarna has it for the country, else English.
	 *
	 * @param string $country
	 * @return string
	 */
	protected function getLocale($country) {
		$language = strtolower(substr((string) KText::getLanguageTag(), 0, 2));
		$language = ($language === 'no') ? 'nb' : $language;
		return (in_array($language, self::LANGUAGES[$country] ?? array(), true) ? $language : 'en').'-'.$country;
	}

	/**
	 * @param int $orderId
	 * @return float
	 */
	protected function getOrderTax($orderId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `total_tax` FROM `#__cbx_order` WHERE `id` = :id", array('id' => (int) $orderId));
		return (float) $db->loadResult();
	}

	/**
	 * An address as Klarna takes it, so that the customer need not type it again.
	 *
	 * @param array|null $snapshot
	 * @return array Empty where it is not complete enough
	 */
	protected function getAddress($snapshot) {

		$get = function ($key) use ($snapshot) { return trim((string) ($snapshot[$key] ?? '')); };

		if (!is_array($snapshot) || $get('line1') === '' || $get('city') === '' || strlen($get('country_code')) !== 2) {
			return array();
		}

		$names = preg_split('/\s+/', $get('recipient_name'), 2);
		$subdivision = $get('subdivision_code');

		return array_filter(array(
			'given_name'        => $names[0],
			'family_name'       => $names[1] ?? '',
			'organization_name' => $get('organization'),
			'email'             => filter_var($get('email'), FILTER_VALIDATE_EMAIL) ? $get('email') : '',
			'phone'             => $get('phone'),
			'street_address'    => $get('line1'),
			'street_address2'   => $get('line2'),
			'postal_code'       => $get('postal_code'),
			'city'              => $get('city'),
			'region'            => in_array(strtoupper($get('country_code')), array('US', 'CA', 'AU', 'MX'), true) ? (string) preg_replace('/^[A-Z]{2}-/', '', $subdivision) : '',
			'country'           => strtoupper($get('country_code')),
		), 'strlen');
	}

	/**
	 * Klarna approved the purchase in the browser: the order is placed. What the browser sends is not needed. A payment
	 * that failed may be tried again on the same page.
	 */
	public function confirmPayment(Commerce2PaymentContext $ctx, $client) {
		return $this->placeOrder($ctx->settings, $ctx->testMode, $this->getPayment((int) $ctx->paymentId), array('initiated', 'pending', 'failed'));
	}

	/**
	 * The customer's return and Klarna's message that a session was approved.
	 *
	 * @throws Exception when the session cannot be read now: the controller answers 400 and Klarna sends the message again
	 */
	public function handleCallback(Commerce2PaymentCallback $req) {

		if (!$this->isConfigured($req->settings)) {
			return Commerce2PaymentOutcome::pending(null, 'not configured');
		}

		if ($req->source === Commerce2PaymentCallback::SOURCE_RETURN) {
			return $this->placeOrder($req->settings, $req->testMode, $this->getLatestPayment((int) $req->orderId));
		}

		$payment = $this->getPayment((int) $req->paymentId);

		// What the request's address says about an order counts for nothing
		$req->orderId = 0;
		$req->paymentId = 0;

		$message = json_decode((string) $req->rawBody, true);
		$named = is_array($message) ? (string) ($message['session_id'] ?? '') : '';
		$sessionId = $payment ? $this->getSessionId($payment) : '';

		if ($named === '' || $sessionId === '' || !hash_equals($sessionId, $named) || !in_array((string) $payment->status, self::OPEN, true)) {
			return Commerce2PaymentOutcome::pending(null, 'not about an open payment of this store');
		}

		// The order changed since: nothing is taken, and the attempt stays open for the customer, who may still be on the page
		if (!$this->isForOrderTotal($payment)) {
			return Commerce2PaymentOutcome::pending(null, 'the order has another total by now');
		}

		// Klarna hangs up after two seconds; the order is placed to the end all the same
		ignore_user_abort(true);

		$outcome = $this->placeOrder($req->settings, $req->testMode, $payment, self::OPEN, $unreadable);
		if ($unreadable) {
			throw new Exception('Klarna session '.$sessionId.' could not be read.');
		}

		$req->orderId = (int) $payment->order_id;
		$req->paymentId = (int) $payment->id;

		return $outcome;
	}

	/**
	 * How the order's latest attempt stands at Klarna: for the waiting page and for the housekeeping. A purchase the
	 * customer approved and nobody reported is placed here.
	 */
	public function getPaymentStatus(Commerce2PaymentContext $ctx) {

		$payment = $this->getLatestPayment((int) $ctx->orderId);

		if (!$payment || !in_array((string) $payment->status, self::OPEN, true) || $this->getSessionId($payment) === '') {
			return parent::getPaymentStatus($ctx);
		}

		return $this->placeOrder($ctx->settings, $ctx->testMode, $payment);
	}

	/**
	 * Takes the payment back. Only placeOrder() makes a charge, and it makes none for a cancelled payment; the lock is
	 * kept until the request ends, when the ledger says so. An approval Klarna gave already is released.
	 */
	public function withdrawPayment(Commerce2PaymentContext $ctx) {

		$payment = $this->getPayment((int) $ctx->paymentId);
		if (!$payment || $this->getSessionId($payment) === '' || !$this->lock($payment)) {
			return false;
		}

		$payment = $this->getPayment((int) $payment->id);
		if ((string) $payment->transaction_id !== '') {
			$this->unlock($payment);
			return false;
		}

		$read = $this->call($ctx->settings, $ctx->testMode, 'GET', '/payments/v1/sessions/'.$this->getSessionId($payment));
		$token = $this->getAuthorizationToken($read);

		if (($read['body']['status'] ?? '') === 'complete') {
			$this->unlock($payment);
			return false;
		}
		if ($token !== '') {
			$this->call($ctx->settings, $ctx->testMode, 'DELETE', '/payments/v1/authorizations/'.$token);
		}

		return true;
	}

	/**
	 * Makes Klarna's order of an approved session, the money collected at once, and says what became of it. Not approved
	 * yet: pending. Called again it finds the same order.
	 *
	 * @param object      $settings
	 * @param bool        $testMode
	 * @param object|null $payment The ledger row
	 * @param string[]    $from The ledger states it may be placed from
	 * @param bool        $unreadable Set to true when Klarna gave no usable answer
	 * @return Commerce2PaymentOutcome
	 */
	protected function placeOrder($settings, $testMode, $payment, array $from = self::OPEN, &$unreadable = false) {

		$unreadable = false;

		if (!$payment || $this->getSessionId($payment) === '') {
			return Commerce2PaymentOutcome::pending(null, 'no Klarna session');
		}
		if (!$this->lock($payment)) {
			$unreadable = true;
			return Commerce2PaymentOutcome::pending(null, 'the payment is being worked on');
		}

		try {
			// As it stands now: cancelled or placed by another request meanwhile
			$payment = $this->getPayment((int) $payment->id);

			if ((string) $payment->transaction_id !== '') {
				return $this->getOrderOutcome($settings, $testMode, $payment, (string) $payment->transaction_id, $unreadable);
			}
			if (!in_array((string) $payment->status, $from, true)) {
				return Commerce2PaymentOutcome::pending(null, 'the payment is not open any more');
			}

			$read = $this->call($settings, $testMode, 'GET', '/payments/v1/sessions/'.$this->getSessionId($payment));
			if ($read['status'] === 404) {
				return Commerce2PaymentOutcome::failed('the Klarna session expired', $this->getRaw($payment));
			}
			if (!$this->isOk($read)) {
				$unreadable = true;
				return Commerce2PaymentOutcome::pending(null, 'could not read the Klarna session');
			}

			$token = $this->getAuthorizationToken($read);
			if ($token === '') {
				return Commerce2PaymentOutcome::pending(null, 'not approved at Klarna yet');
			}

			$session = $read['body'];
			if ((int) ($session['order_amount'] ?? 0) !== Commerce2PaymentService::toMinor((float) $payment->amount, (string) $payment->currency) || !$this->isForOrderTotal($payment)) {
				KLog::log('Klarna session '.$this->getSessionId($payment).' is over another amount than payment '.(int) $payment->id.'. No order was placed.', 'error');
				return Commerce2PaymentOutcome::failed('Klarna: another amount', $this->getRaw($payment));
			}

			$placed = $this->call($settings, $testMode, 'POST', '/payments/v1/authorizations/'.$token.'/order', $this->buildOrder($session));
			$klarnaOrderId = (string) ($placed['body']['order_id'] ?? '');

			// The approval is gone (60 minutes) or refused: the customer can approve once more. Any other answer may hide an order
			if (in_array($placed['status'], array(400, 404), true)) {
				return Commerce2PaymentOutcome::failed('Klarna placed no order', $this->getRaw($payment));
			}
			// No answer is not a "no": the next request repeats it and gets the same order
			if (!$this->isOk($placed) || !preg_match('/^[A-Za-z0-9-]+$/', $klarnaOrderId)) {
				$unreadable = true;
				return Commerce2PaymentOutcome::pending(null, 'Klarna did not answer');
			}

			$this->rememberOrder($payment, $klarnaOrderId);

			return $this->getOrderOutcome($settings, $testMode, $payment, $klarnaOrderId, $unreadable);
		}
		finally {
			$this->unlock($payment);
		}
	}

	/**
	 * @param object $payment
	 * @return bool The payment is over the total the order has now. Asked before Klarna's order is made, which takes the money.
	 */
	protected function isForOrderTotal($payment) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `total_gross` FROM `#__cbx_order` WHERE `id` = :order", array('order' => (int) $payment->order_id));
		$total = (float) $db->loadResult();
		$currency = (string) $payment->currency;

		return Commerce2PaymentService::toMinor($total, $currency) === Commerce2PaymentService::toMinor((float) $payment->amount, $currency);
	}

	/**
	 * The order as Klarna takes it: what its session says, so that a repeated request is the same to the letter.
	 *
	 * @param array $session Klarna's answer to reading the session
	 * @return array
	 */
	protected function buildOrder(array $session) {

		$order = array_intersect_key($session, array_flip(array('purchase_country', 'purchase_currency', 'order_amount',
			'order_tax_amount', 'order_lines', 'merchant_reference1', 'merchant_reference2', 'billing_address', 'shipping_address')));

		$order['purchase_country'] = strtoupper((string) $order['purchase_country']);
		$order['purchase_currency'] = strtoupper((string) $order['purchase_currency']);
		$order['auto_capture'] = true;

		return $order;
	}

	/**
	 * What became of Klarna's order, read from Order Management. Paid is what was captured.
	 *
	 * @param object $settings
	 * @param bool   $testMode
	 * @param object $payment
	 * @param string $klarnaOrderId
	 * @param bool   $unreadable Set to true when Klarna gave no usable answer
	 * @return Commerce2PaymentOutcome
	 */
	protected function getOrderOutcome($settings, $testMode, $payment, $klarnaOrderId, &$unreadable = false) {

		$order = $this->readOrder($settings, $testMode, $klarnaOrderId);

		// Accepted, the money not collected: collected now. The key makes repeated requests one capture
		if ($order && $order['status'] === 'AUTHORIZED' && ($order['fraud_status'] ?? '') === 'ACCEPTED' && (int) ($order['captured_amount'] ?? 0) === 0) {
			$amount = (int) $order['order_amount'];
			$captured = $this->call($settings, $testMode, 'POST', '/ordermanagement/v1/orders/'.$klarnaOrderId.'/captures',
				array('captured_amount' => $amount), array('Klarna-Idempotency-Key: '.$this->getCaptureKey($klarnaOrderId)));
			// 201 is Klarna's word that the money is collected: what was sent is paid, also while a read still shows the order as before.
			// Any other answer is in the error log (call()) and pays nothing
			if ($captured['status'] === 201 && $amount > 0) {
				$currency = strtoupper((string) ($order['purchase_currency'] ?? ''));
				$raw = $this->getRaw($payment, array('captured_amount' => $amount) + $order);
				return Commerce2PaymentOutcome::paid($klarnaOrderId, $amount / Commerce2PaymentService::toMinor(1, $currency), $currency, $raw);
			}
			$order = $this->readOrder($settings, $testMode, $klarnaOrderId);

			// Klarna collects by itself (the order's auto_capture) and refuses a second capture meanwhile: its own shows in the order shortly
			if ($this->isCapturingItself($captured)) {
				for ($read = 1; $order && (int) ($order['captured_amount'] ?? 0) === 0 && $read < $this->getCaptureReads(); $read++) {
					$this->waitForCapture();
					$order = $this->readOrder($settings, $testMode, $klarnaOrderId);
				}
				// Still collecting: a callback answers 400 so that Klarna sends it again. The waiting page and the housekeeping ask again anyway
				if ($order && (int) ($order['captured_amount'] ?? 0) === 0 && $order['status'] === 'AUTHORIZED') {
					$unreadable = true;
				}
			}
		}

		if (!$order) {
			$unreadable = true;
			return Commerce2PaymentOutcome::pending($klarnaOrderId, 'could not read the Klarna order', $this->getRaw($payment));
		}

		$raw = $this->getRaw($payment, $order);

		if ((int) ($order['captured_amount'] ?? 0) > 0) {
			$currency = strtoupper((string) ($order['purchase_currency'] ?? ''));
			return Commerce2PaymentOutcome::paid($klarnaOrderId, (int) $order['captured_amount'] / Commerce2PaymentService::toMinor(1, $currency), $currency, $raw);
		}
		if (in_array($order['status'], array('CANCELLED', 'EXPIRED', 'CLOSED'), true) || ($order['fraud_status'] ?? '') === 'REJECTED') {
			$outcome = Commerce2PaymentOutcome::failed('Klarna: '.$order['status'], $raw);
			$outcome->transactionId = $klarnaOrderId;
			return $outcome;
		}

		// Klarna still checks the order (fraud_status PENDING: Klarna takes no capture yet), or the capture was refused
		KLog::log('Klarna order '.$klarnaOrderId.' of payment '.(int) $payment->id.' is not collected: status '.$order['status'].', fraud_status '.($order['fraud_status'] ?? '').'. The payment waits.', 'warning');
		return Commerce2PaymentOutcome::pending($klarnaOrderId, 'Klarna: '.$order['status'], $raw);
	}

	/**
	 * @param array $captured The answer to a capture, Commerce2DelegatedHttp::request()
	 * @return bool Klarna refused it because it collects the money itself, or has done so already
	 */
	protected function isCapturingItself(array $captured) {
		return $captured['status'] === 403 && in_array((string) ($captured['body']['error_code'] ?? ''), array('AUTO_CAPTURE_IN_PROGRESS', 'CAPTURE_NOT_ALLOWED'), true);
	}

	/**
	 * @return int How often the order is read while Klarna collects the money itself, the first read included
	 */
	protected function getCaptureReads() {
		return 8;
	}

	/**
	 * The pause between two of those reads
	 */
	protected function waitForCapture() {
		sleep(1);
	}

	/**
	 * @param object $settings
	 * @param bool   $testMode
	 * @param string $klarnaOrderId
	 * @return array|null
	 */
	protected function readOrder($settings, $testMode, $klarnaOrderId) {
		$read = $this->call($settings, $testMode, 'GET', '/ordermanagement/v1/orders/'.$klarnaOrderId);
		return ($this->isOk($read) && !empty($read['body']['status'])) ? $read['body'] : null;
	}

	/**
	 * Klarna's order belongs to the payment from the moment it exists, whatever happens to this request.
	 *
	 * @param object $payment
	 * @param string $klarnaOrderId
	 */
	protected function rememberOrder($payment, $klarnaOrderId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_payment` SET `transaction_id` = :transaction WHERE `id` = :id", array('transaction' => $klarnaOrderId, 'id' => (int) $payment->id));
		$db->query();
	}

	/**
	 * @param array $read Klarna's answer to reading a session
	 * @return string '' while the customer has not approved the purchase
	 */
	protected function getAuthorizationToken(array $read) {
		$token = (string) ($read['body']['authorization_token'] ?? '');
		return preg_match('/^[A-Za-z0-9-]+$/', $token) ? $token : '';
	}

	/**
	 * One request at a time works on a payment. A database without named locks goes on without.
	 *
	 * @param object $payment
	 * @return bool false when another request still has it
	 */
	protected function lock($payment) {
		return $this->callLock("SELECT GET_LOCK(?, 15)", $payment) !== '0';
	}

	/** @param object $payment */
	protected function unlock($payment) {
		$this->callLock("SELECT RELEASE_LOCK(?)", $payment);
	}

	/**
	 * @param string $sql
	 * @param object $payment
	 * @return string
	 */
	protected function callLock($sql, $payment) {
		try {
			$db = KenedoPlatform::getDb();
			// Named locks are the server's, not the database's: the site's own name is in it
			$db->setPreparedQuery($sql, array('cbx-klarna-'.(int) $payment->id.'-'.substr(md5(KenedoPlatform::p()->getUrlBase()), 0, 12)));
			return (string) $db->loadResult();
		}
		catch (Throwable $e) {
			KLog::log('Klarna: no lock for payment '.(int) $payment->id.': '.$e->getMessage(), 'warning');
			return '';
		}
	}

	/**
	 * @param string $klarnaOrderId
	 * @return string A UUID that is always the same for the order
	 */
	protected function getCaptureKey($klarnaOrderId) {
		$hash = md5('cbx-klarna-capture-'.$klarnaOrderId);
		return substr($hash, 0, 8).'-'.substr($hash, 8, 4).'-4'.substr($hash, 13, 3).'-a'.substr($hash, 17, 3).'-'.substr($hash, 20, 12);
	}

	/**
	 * What the ledger keeps. The session stays in it: an outcome replaces what the start stored, and a payment that failed
	 * is tried again with it.
	 *
	 * @param object $payment
	 * @param array  $order
	 * @return array
	 */
	protected function getRaw($payment, array $order = array()) {
		$raw = json_decode((string) $payment->raw_response, true);
		return array('clientPayload' => $raw['clientPayload'] ?? null)
			+ array_intersect_key($order, array_flip(array('order_id', 'status', 'fraud_status', 'order_amount', 'captured_amount', 'purchase_currency', 'klarna_reference', 'expires_at')));
	}

	/**
	 * @param object $payment A ledger row
	 * @return string The Klarna session it started, '' for none
	 */
	protected function getSessionId($payment) {
		$raw = json_decode((string) $payment->raw_response, true);
		$id = (string) ($raw['clientPayload']['sessionId'] ?? '');
		return preg_match('/^[A-Za-z0-9-]+$/', $id) ? $id : '';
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
	 * @param object $settings
	 * @param bool   $testMode
	 * @return string Klarna has one host per region and mode
	 */
	protected function getHost($settings, $testMode) {
		$region = (string) $settings->get('region', 'eu');
		return 'https://api'.(in_array($region, array('na', 'oc'), true) ? '-'.$region : '').($testMode ? '.playground' : '').'.klarna.com';
	}

	/** @return bool */
	protected function isOk(array $response) {
		return $response['status'] >= 200 && $response['status'] < 300;
	}

	/**
	 * A request to the API. A refusal goes to the error log with Klarna's answer, never with the password.
	 *
	 * @param object     $settings
	 * @param bool       $testMode
	 * @param string     $method
	 * @param string     $path
	 * @param array|null $payload
	 * @param string[]   $headers Further 'Name: value' lines
	 * @return array Commerce2DelegatedHttp::request()
	 */
	protected function call($settings, $testMode, $method, $path, $payload = null, array $headers = array()) {

		$response = Commerce2DelegatedHttp::request($method, $this->getHost($settings, $testMode).$path, array_merge(array(
			'Authorization: Basic '.base64_encode(trim((string) $settings->get('api_username', '')).':'.trim((string) $settings->get('api_password', ''))),
			'Content-Type: application/json',
			'User-Agent: ConfigBox',
		), $headers), ($payload === null) ? null : json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

		if (!$this->isOk($response)) {
			KLog::log('Klarna API '.$method.' '.$path.' answered '.($response['status'] ?: $response['error']).': '.mb_substr((string) $response['raw'], 0, 500), 'error');
		}

		return $response;
	}

}
