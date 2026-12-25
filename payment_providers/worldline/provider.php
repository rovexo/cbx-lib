<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderWorldline - TWINT through Worldline Direct, paid on the shop's own payment page.
 *
 * TWINT works in Swiss francs only. The customer presses Pay on our page: confirmPayment() creates the payment at
 * Worldline (POST /v2/{merchantId}/payments, product 5407), and Worldline answers with a QR code and a pairing code
 * (merchantAction.showFormData.paymentProduct5407). Our page shows both (views/commerce2payment/tmpl/worldlinetwint.php,
 * configbox/payments/worldlinetwint) - the customer scans the code with the TWINT app, or types the pairing code into
 * it, and approves there. The page asks /status until the payment is decided. The customer never leaves the shop. Should
 * Worldline answer with a page to go to instead (merchantAction REDIRECT), the customer goes there and comes back over
 * the return address.
 *
 * The payment is a direct sale (requiresApproval false): the money is collected with the approval. A payment that waits
 * for its capture anyway (PENDING_CAPTURE) is captured, once.
 *
 * What happened is always read from Worldline (GET /payments/{id}/details), never taken from the browser or the webhook.
 * The webhook's signature is checked (HMAC-SHA256 over the body with the webhook secret); its body only names the payment.
 * The payment's merchant reference names the ledger row, with a key only this store can make, so that a second store on
 * the same Worldline account is left alone, and money for an earlier try on the same page still finds its order.
 *
 * Requests are signed (v1HMAC): Authorization "GCS v1HMAC:{API key}:{signature}", the signature an HMAC-SHA256 with the
 * API secret over method, content type, date, the X-GCS headers and the path.
 *
 * Refund: POST /payments/{id}/refund; cancel: POST /payments/{id}/cancel. Test or live is the provider row's test mode:
 * it picks Worldline's host (the keys of one environment do not work in the other).
 *
 * Events: onCbxWorldlinePaymentRequest(&$request, $ctx) before a payment is created.
 *
 * @see docs/admin-guide/commerce/set-up-worldline-twint.md
 * @see https://docs.direct.worldline-solutions.com/en/payment-methods-and-features/payment-methods/twint
 */
class Commerce2ProviderWorldline extends Commerce2DelegatedProviderBase {

	const HOST_TEST = 'https://payment.direct.ecom.preprod.worldline-solutions.com';
	const HOST_LIVE = 'https://payment.direct.ecom.worldline-solutions.com';

	/** Worldline's product id of TWINT */
	const PRODUCT_TWINT = 5407;

	/** The method our page offers */
	const METHOD_TWINT = 'twint';

	/** How long our page waits for the approval in the app before it offers a new code, in seconds */
	const WAIT_SECONDS = 300;

	public function getKey() {
		return 'worldline';
	}

	public function getTitle() {
		return KText::_('COMMERCE2_PAYMENT_WORLDLINE_TITLE', 'TWINT (Worldline)');
	}

	protected function getFields() {
		return array(
			'merchant_id'    => array('label' => array('COMMERCE2_PAYMENT_WORLDLINE_MERCHANT_ID', 'Merchant ID (PSPID)'), 'required' => true,
				'help' => array('COMMERCE2_PAYMENT_WORLDLINE_MERCHANT_ID_HELP', 'The PSPID you sign in with at Worldline. Test and live accounts have different ones.')),
			'api_key_id'     => array('label' => array('COMMERCE2_PAYMENT_WORLDLINE_API_KEY', 'API key'), 'required' => true,
				'help' => array('COMMERCE2_PAYMENT_WORLDLINE_API_KEY_HELP', 'In the Merchant Portal under Developer, Payment API.')),
			'api_secret'     => array('secret' => true, 'label' => array('COMMERCE2_PAYMENT_WORLDLINE_API_SECRET', 'API secret'), 'required' => true,
				'help' => array('COMMERCE2_PAYMENT_WORLDLINE_API_SECRET_HELP', 'Shown once, when the API key is made. Worldline API keys expire after a year.')),
			'webhook_key_id' => array('label' => array('COMMERCE2_PAYMENT_WORLDLINE_WEBHOOK_KEY', 'Webhook key'),
				'help' => array('COMMERCE2_PAYMENT_WORLDLINE_WEBHOOK_KEY_HELP', 'In the Merchant Portal under Developer, Webhooks. Without it the shop asks Worldline itself while the customer waits.')),
			'webhook_secret' => array('secret' => true, 'label' => array('COMMERCE2_PAYMENT_WORLDLINE_WEBHOOK_SECRET', 'Webhook secret')),
		);
	}

	protected function getSettingsHint() {
		return KText::_('COMMERCE2_PAYMENT_WORLDLINE_HINT', 'Customers pay with the TWINT app on your payment page: they scan a QR code or type in a code. TWINT takes Swiss francs only, so it is offered for orders in CHF. In test mode no real money moves.');
	}

	protected function renderSettingsFooter($settings) {
		$id = 'ps_'.$this->getKey().'_webhook_url';
		return '<div class="cb-field property-type-string property-name-webhook_url">'
			.'<div class="property-label"><label for="'.$id.'">'.hsc(KText::_('COMMERCE2_PAYMENT_WORLDLINE_WEBHOOK_URL', 'Webhook URL')).'</label></div>'
			.'<div class="property-body"><input class="form-control" type="text" id="'.$id.'" readonly value="'.hsc(self::getWebhookUrl()).'" />'
			.'<div class="form-text">'.hsc(KText::_('COMMERCE2_PAYMENT_WORLDLINE_WEBHOOK_URL_HELP', 'Add this address as a webhook endpoint in the Merchant Portal (Developer, Webhooks). Payments then arrive even when the customer closes the browser.')).'</div>'
			.'</div></div>';
	}

	// ================================================================================================
	// Checkout
	// ================================================================================================

	/** Offered to people in the checkout */
	public function isAgentOnly($settings = null) {
		return false;
	}

	/**
	 * @param object $settings
	 * @return string[] The currencies an order may be in: TWINT takes Swiss francs only
	 */
	public function getCurrencies($settings) {
		return array('CHF');
	}

	public function getInputMode() {
		return 'embedded';
	}

	public function supportsWebhook() {
		return true;
	}

	public function getClientAssets($settings) {
		return array('config' => array(
			'part'        => 'worldlinetwint',
			'module'      => 'configbox/payments/worldlinetwint',
			'formTitle'   => KText::_('COMMERCE2_PAYMENT_TWINT_FORM_TITLE', 'Pay with TWINT'),
			'waitSeconds' => self::WAIT_SECONDS,
		));
	}

	public function getPaymentNote($settings) {
		return KText::_('COMMERCE2_PAYMENT_TWINT_NOTE', 'You pay with the TWINT app.');
	}

	/**
	 * Our page with TWINT's Pay. Nothing is created at Worldline before the customer presses it.
	 */
	public function startPayment(Commerce2PaymentContext $ctx) {

		if (!in_array(strtoupper((string) $ctx->currency), $this->getCurrencies($ctx->settings), true)) {
			KLog::log('Worldline: TWINT takes Swiss francs only, order '.$ctx->orderId.' is in '.$ctx->currency.'.', 'error');
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_TWINT_CHF_ONLY', 'TWINT takes payments in Swiss francs only. Please choose another payment method.'));
		}

		return Commerce2PaymentResult::embedded(array(
			'flow'     => 'form',
			'methods'  => array(array('id' => self::METHOD_TWINT, 'title' => 'TWINT', 'image' => '')),
			'testMode' => (bool) $ctx->testMode,
		));
	}

	/**
	 * Pay was pressed: a TWINT payment at Worldline, and its codes for our page. A payment of an earlier press that is
	 * still open is ended first, so that only one code can be paid.
	 */
	public function confirmPayment(Commerce2PaymentContext $ctx, $client) {

		$attempt = self::getAttempt('p.`id` = :id', $ctx->paymentId);
		if (!$attempt || (string) ($client['method'] ?? '') !== self::METHOD_TWINT) {
			return Commerce2PaymentOutcome::declined('not a method of this payment', 'processing_error');
		}

		// A code shown before: paid meanwhile, or ended at Worldline before a new one is made
		if ($attempt->worldlineId !== '') {
			$running = $this->readPayment($attempt->worldlineId, $ctx->settings, $ctx->testMode);
			$outcome = self::ok($running) ? $this->checkoutOutcome($running['body'], $attempt, $ctx->settings, $ctx->testMode) : null;
			if ($outcome && $outcome->status === 'paid') {
				return $outcome;
			}
			if ($outcome && $outcome->status === 'pending') {
				$this->cancelAtWorldline($attempt->worldlineId, $ctx->settings, $ctx->testMode);
			}
		}

		$try = (int) ($attempt->raw['tries'] ?? 0) + 1;
		$request = $this->buildPaymentRequest($ctx, $try);
		KenedoObserver::triggerEvent('onCbxWorldlinePaymentRequest', array(&$request, $ctx));

		$key = Commerce2PaymentService::getRequestKey($ctx->paymentId).'-'.$try;
		$response = $this->call($ctx->settings, $ctx->testMode, 'POST', '/payments', $request, $key);
		if ($response['status'] === 0 || $response['status'] >= 500) {
			$response = $this->call($ctx->settings, $ctx->testMode, 'POST', '/payments', $request, $key);
		}

		// No answer: the payment may exist. The page says that we do not know yet and keeps asking.
		if ($response['status'] === 0 || $response['status'] >= 500) {
			throw new Exception('Worldline gave no answer to the payment of order '.$ctx->orderId.' (HTTP '.$response['status'].').');
		}

		$attempt->raw['tries'] = $try;

		if (!self::ok($response)) {
			self::logRefusal('the payment of order '.$ctx->orderId, $response);
			return Commerce2PaymentOutcome::declined('Worldline refused the payment: '.self::errorOf($response), 'processing_error', null, $attempt->raw);
		}

		$body = (array) $response['body'];
		$payment = (array) ($body['payment'] ?? array());
		$attempt->worldlineId = (string) ($payment['id'] ?? '');
		$outcome = $this->checkoutOutcome($payment, $attempt, $ctx->settings, $ctx->testMode);
		if ($outcome->status !== 'pending') {
			return $outcome;
		}

		$action = (array) ($body['merchantAction'] ?? array());
		$twint = (array) ($action['showFormData']['paymentProduct5407'] ?? array());
		$qrCode = self::qrImage((string) ($twint['qrCode'] ?? ($twint['qrCodeUrl'] ?? '')));
		$pairingToken = (string) ($twint['pairingToken'] ?? '');

		// Worldline wants the customer on a page of its own
		$redirectUrl = (string) ($action['redirectData']['redirectURL'] ?? '');
		if ($qrCode === '' && $pairingToken === '' && strpos($redirectUrl, 'https://') === 0) {
			return Commerce2PaymentOutcome::requiresAction($outcome->transactionId, $redirectUrl, $outcome->raw);
		}

		if ($qrCode === '' && $pairingToken === '') {
			KLog::log('Worldline: no TWINT code for payment '.$outcome->transactionId.' of order '.$ctx->orderId.' (action '.(string) ($action['actionType'] ?? 'none').').', 'error');
			$this->cancelAtWorldline($outcome->transactionId, $ctx->settings, $ctx->testMode);
			return Commerce2PaymentOutcome::declined('Worldline gave no TWINT code', 'processing_error', $outcome->transactionId, $attempt->raw);
		}

		// The codes go to the page now, and stay with the attempt: a reload shows them again
		$outcome->raw['clientPayload']['flow'] = 'form';
		$outcome->raw['clientPayload']['twint'] = array(
			'qrCode'       => $qrCode,
			'pairingToken' => $pairingToken,
			'shownAt'      => time(),
		);
		$outcome->clientPayload = $outcome->raw['clientPayload'];
		return $outcome;
	}

	/**
	 * @param Commerce2PaymentContext $ctx
	 * @param int $try Which press of Pay on this ledger row
	 * @return array The body of POST /payments
	 */
	protected function buildPaymentRequest(Commerce2PaymentContext $ctx, $try) {

		$request = array(
			'order' => array(
				'amountOfMoney' => array('amount' => self::minor($ctx->amount, $ctx->currency), 'currencyCode' => strtoupper((string) $ctx->currency)),
				'references'    => array(
					'merchantReference' => self::getReference($ctx->paymentId, $try),
					'descriptor'        => mb_substr(KText::sprintf('COMMERCE2_PAYMENT_STRIPE_LINE_NAME', $ctx->orderNumber), 0, 256),
				),
				'customer' => array(
					'device' => array_filter(array(
						'locale'    => str_replace('-', '_', (string) KText::getLanguageTag()),
						'userAgent' => mb_substr((string) KRequest::getServer('HTTP_USER_AGENT'), 0, 200),
						'ipAddress' => (string) KRequest::getServer('REMOTE_ADDR'),
					), 'strlen'),
				),
			),
			'redirectPaymentMethodSpecificInput' => array(
				'paymentProductId' => self::PRODUCT_TWINT,
				'requiresApproval' => false,
				'redirectionData'  => array('returnUrl' => $ctx->returnUrl),
			),
		);

		if ($ctx->payerEmail !== '') {
			$request['order']['customer']['contactDetails'] = array('emailAddress' => $ctx->payerEmail);
		}

		// Worldline calls only an https address
		$webhookUrl = self::getWebhookUrl();
		if (strpos($webhookUrl, 'https://') === 0) {
			$request['feedbacks'] = array('webhooksUrls' => array($webhookUrl));
		}

		return $request;
	}

	/**
	 * The QR code as an image our page can show: Worldline sends it base64-encoded.
	 *
	 * @param string $value
	 * @return string A data: URI of a PNG, JPEG, GIF or SVG image, '' for anything else
	 */
	protected static function qrImage($value) {

		$value = trim($value);
		if ($value === '') {
			return '';
		}
		if (preg_match('#^data:image/(png|jpeg|gif|svg\+xml);base64,[A-Za-z0-9+/=\s]+$#', $value)) {
			return preg_replace('/\s+/', '', $value);
		}

		$bytes = base64_decode(preg_replace('/\s+/', '', $value), true);
		if ($bytes === false || $bytes === '') {
			return '';
		}

		$types = array("\x89PNG" => 'png', "\xFF\xD8\xFF" => 'jpeg', 'GIF8' => 'gif');
		foreach ($types as $magic => $type) {
			if (strncmp($bytes, $magic, strlen($magic)) === 0) {
				return 'data:image/'.$type.';base64,'.base64_encode($bytes);
			}
		}
		if (preg_match('/^\s*(<\?xml[^>]*>\s*)?<svg[\s>]/i', $bytes)) {
			return 'data:image/svg+xml;base64,'.base64_encode($bytes);
		}

		return '';
	}

	/** @return string The address Worldline calls */
	public static function getWebhookUrl() {
		return ConfigboxPaymentUrls::canonicalWebhookUrl('worldline', 'commerce2payment');
	}

	/**
	 * What the payment at Worldline says about its ledger row: the row, the press of Pay, and a key only this store
	 * knows. At most 40 characters.
	 *
	 * @param int $paymentId
	 * @param int $try
	 * @return string cbx{row}t{try}k{key}
	 */
	protected static function getReference($paymentId, $try) {
		$prefix = 'cbx'.(int) $paymentId.'t'.(int) $try.'k';
		return $prefix.substr(hash('sha256', 'worldline|'.Commerce2PaymentService::getRequestKey($paymentId).'|'.(int) $try), 0, 40 - strlen($prefix));
	}

	/**
	 * @param string $reference A merchant reference
	 * @return int The ledger row it names, 0 when it is not one of this store's
	 */
	protected static function paymentIdOfReference($reference) {
		if (!preg_match('/^cbx(\d+)t(\d+)k[0-9a-f]+$/', (string) $reference, $match)) {
			return 0;
		}
		return hash_equals(self::getReference((int) $match[1], (int) $match[2]), (string) $reference) ? (int) $match[1] : 0;
	}

	/**
	 * The customer is back from a page of Worldline's, or Worldline's webhook.
	 */
	public function handleCallback(Commerce2PaymentCallback $req) {

		if ($req->source === Commerce2PaymentCallback::SOURCE_WEBHOOK) {
			return $this->handleWebhook($req);
		}

		$attempt = self::getAttempt('p.`order_id` = :id', (int) $req->orderId);
		if (!$attempt || $attempt->worldlineId === '') {
			return Commerce2PaymentOutcome::pending(null, 'no payment at Worldline yet');
		}

		$response = $this->readPayment($attempt->worldlineId, $req->settings, $req->testMode);
		if (!self::ok($response)) {
			// What we know stays as it is; the payment page keeps asking
			throw new Exception('Worldline could not be asked about payment '.$attempt->worldlineId.' (HTTP '.$response['status'].').');
		}

		return $this->checkoutOutcome($response['body'], $attempt, $req->settings, $req->testMode);
	}

	/**
	 * Worldline says that something happened to a payment. The signature must be right; what happened is then read from
	 * Worldline. Throws when Worldline cannot be asked, so that it calls again.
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

		if (!$this->isSignedWebhook($req)) {
			$refused = Commerce2PaymentOutcome::pending(null, 'signature');
			$refused->ackBody = 'signature';
			$refused->ackStatus = 400;
			return $refused;
		}

		$event = json_decode((string) $req->rawBody, true);
		$worldlineId = (string) ($event['payment']['id'] ?? '');
		if (!is_array($event) || !preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $worldlineId)) {
			// payment.test and events about other things
			return $ignored;
		}

		$response = $this->readPayment($worldlineId, $req->settings, $req->testMode);
		if ($response['status'] === 404) {
			return $ignored;
		}
		if (!self::ok($response)) {
			throw new Exception('Worldline could not be asked about payment '.$worldlineId.' (HTTP '.$response['status'].').');
		}

		$payment = (array) $response['body'];
		$reference = (string) ($payment['paymentOutput']['references']['merchantReference'] ?? '');
		$attempt = self::getAttempt('p.`id` = :id', self::paymentIdOfReference($reference));
		if (!$attempt) {
			return $ignored;
		}

		$outcome = $this->checkoutOutcome($payment, $attempt, $req->settings, $req->testMode);

		// An earlier press of Pay: only money counts, its end says nothing about the code that followed
		if ($attempt->worldlineId !== '' && $attempt->worldlineId !== $worldlineId) {
			if ($outcome->status !== 'paid') {
				return $ignored;
			}
			if ($attempt->status === 'paid') {
				KLog::log('Worldline: order '.(int) $attempt->order_id.' was paid twice, with '.$attempt->worldlineId.' and '.$worldlineId.'. Refund one of them in the Merchant Portal.', 'error');
				return $ignored;
			}
		}

		$req->orderId = (int) $attempt->order_id;
		$req->paymentId = (int) $attempt->id;
		return $outcome;
	}

	/**
	 * @param Commerce2PaymentCallback $req
	 * @return bool The webhook carries the signature of the store's webhook secret, under the store's webhook key
	 */
	protected function isSignedWebhook(Commerce2PaymentCallback $req) {

		$keyId = trim((string) $req->settings->get('webhook_key_id', ''));
		$secret = (string) $req->settings->get('webhook_secret', '');
		if ($keyId === '' || $secret === '') {
			KLog::log('Worldline: a webhook came in, but the webhook key or secret is not set in the payment method.', 'error');
			return false;
		}

		$signature = (string) $req->header('X-GCS-Signature', '');
		$expected = base64_encode(hash_hmac('sha256', (string) $req->rawBody, $secret, true));

		return hash_equals($keyId, trim((string) $req->header('X-GCS-KeyId', ''))) && $signature !== '' && hash_equals($expected, $signature);
	}

	/** How the order's latest attempt stands at Worldline. */
	public function getPaymentStatus(Commerce2PaymentContext $ctx) {

		$attempt = self::getAttempt('p.`order_id` = :id', (int) $ctx->orderId);
		if (!$attempt || $attempt->worldlineId === '') {
			return parent::getPaymentStatus($ctx);
		}

		$response = $this->readPayment($attempt->worldlineId, $ctx->settings, $ctx->testMode);
		if (!self::ok($response)) {
			return Commerce2PaymentOutcome::pending($attempt->worldlineId, 'Worldline could not be asked');
		}

		return $this->checkoutOutcome($response['body'], $attempt, $ctx->settings, $ctx->testMode);
	}

	/**
	 * Ends the payment at Worldline. Before the customer pressed Pay there is none.
	 */
	public function withdrawPayment(Commerce2PaymentContext $ctx) {

		$attempt = self::getAttempt('p.`id` = :id', (int) $ctx->paymentId);
		if (!$attempt) {
			return false;
		}
		if ($attempt->worldlineId === '') {
			return true;
		}

		$this->cancelAtWorldline($attempt->worldlineId, $ctx->settings, $ctx->testMode);

		$response = $this->readPayment($attempt->worldlineId, $ctx->settings, $ctx->testMode);
		return self::ok($response) && self::categoryOf($response['body']) === 'UNSUCCESSFUL';
	}

	/**
	 * Cancels a payment at Worldline where Worldline says that it can be.
	 *
	 * @return bool It was cancelled now
	 */
	protected function cancelAtWorldline($worldlineId, $settings, $testMode) {

		$response = $this->readPayment($worldlineId, $settings, $testMode);
		if (!self::ok($response) || empty($response['body']['statusOutput']['isCancellable'])) {
			return false;
		}

		$response = $this->call($settings, $testMode, 'POST', '/payments/'.rawurlencode($worldlineId).'/cancel', new stdClass(), 'cancel-'.$worldlineId);
		if (!self::ok($response)) {
			self::logRefusal('to cancel payment '.$worldlineId, $response);
			return false;
		}
		return true;
	}

	/**
	 * A ledger row of ours, with what the page and the next press of Pay need.
	 *
	 * @param string $condition
	 * @param int    $id
	 * @return object|null The cbx_payment row, plus raw (decoded raw_response) and worldlineId ('' before there is a payment)
	 */
	protected static function getAttempt($condition, $id) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT p.* FROM `#__cbx_payment` AS p WHERE ".$condition." AND p.`provider_key` = 'worldline' ORDER BY p.`id` DESC LIMIT 1", array('id' => (int) $id));
		$attempt = $db->loadObject();
		if (!$attempt) {
			return null;
		}

		$raw = json_decode((string) $attempt->raw_response, true);
		$attempt->raw = is_array($raw) ? $raw : array();
		$attempt->worldlineId = (string) $attempt->transaction_id;
		return $attempt;
	}

	/** @return array GET /payments/{id}/details */
	protected function readPayment($worldlineId, $settings, $testMode) {
		return $this->call($settings, $testMode, 'GET', '/payments/'.rawurlencode($worldlineId).'/details');
	}

	/**
	 * What Worldline says about a payment, as an outcome. Its raw keeps the attempt's own data.
	 *
	 * @param array  $payment  A payment as Worldline describes it (CreatePayment's payment, or GetPaymentDetails)
	 * @param object $attempt  getAttempt()
	 * @param object $settings
	 * @param bool   $testMode
	 * @return Commerce2PaymentOutcome
	 */
	protected function checkoutOutcome(array $payment, $attempt, $settings, $testMode) {

		$id = (string) ($payment['id'] ?? '');
		$status = (string) ($payment['status'] ?? '');
		$category = self::categoryOf($payment);
		$money = (array) ($payment['paymentOutput']['amountOfMoney'] ?? array());
		$currency = (string) ($money['currencyCode'] ?? '');

		$raw = $attempt->raw;
		$raw['worldline'] = array('id' => $id, 'status' => $status, 'statusCategory' => $category, 'statusCode' => $payment['statusOutput']['statusCode'] ?? null);

		if ($category === 'COMPLETED' || in_array($status, array('CAPTURED', 'REFUND_REQUESTED', 'REFUNDED'), true)) {
			$amount = isset($money['amount']) ? (int) $money['amount'] / Commerce2PaymentService::toMinor(1, $currency) : null;
			return Commerce2PaymentOutcome::paid($id, $amount, $currency, $raw);
		}

		// A direct sale waits for its capture anyway: the money is collected now, once
		if ($status === 'PENDING_CAPTURE' && empty($attempt->raw['captureRequested']) && $id !== '') {
			$response = $this->call($settings, $testMode, 'POST', '/payments/'.rawurlencode($id).'/capture', array('isFinal' => true), 'capture-'.$id);
			if (self::ok($response)) {
				$raw['captureRequested'] = true;
			}
			else {
				self::logRefusal('the capture of payment '.$id, $response);
			}
		}

		if ($category === 'UNSUCCESSFUL') {
			$errors = (array) ($payment['statusOutput']['errors'] ?? array());
			// Cancel in the TWINT app: REJECTED, with the error CANCELLED_BY_CUSTOMER (code 30171001)
			if ($status === 'CANCELLED' || (string) ($errors[0]['id'] ?? '') === 'CANCELLED_BY_CUSTOMER') {
				$outcome = Commerce2PaymentOutcome::cancelled('cancelled at Worldline');
				$outcome->transactionId = $id;
				$outcome->raw = $raw;
				return $outcome;
			}
			$reason = (string) ($errors[0]['id'] ?? ($errors[0]['message'] ?? $status));
			$raw['worldline']['reason'] = $reason;
			return Commerce2PaymentOutcome::declined('Worldline: '.$reason, 'card_declined', $id, $raw);
		}

		// CREATED, REDIRECTED, AUTHORIZATION_REQUESTED, PENDING_CAPTURE, CAPTURE_REQUESTED: the customer or Worldline is at it
		return Commerce2PaymentOutcome::pending($id, 'Worldline: '.$status, $raw);
	}

	/** @return string Worldline's status category of a payment, '' when it gave none (not final) */
	protected static function categoryOf($payment) {
		return is_array($payment) ? (string) ($payment['statusOutput']['statusCategory'] ?? '') : '';
	}

	// ================================================================================================
	// Requests
	// ================================================================================================

	/**
	 * A signed request to Worldline Direct.
	 *
	 * @param object      $settings
	 * @param bool        $testMode
	 * @param string      $method   GET | POST
	 * @param string      $path     After /v2/{merchantId}
	 * @param array|object|null $payload
	 * @param string      $idempotenceKey '' for none
	 * @return array Commerce2DelegatedHttp::request()
	 */
	protected function call($settings, $testMode, $method, $path, $payload = null, $idempotenceKey = '') {

		$fullPath = '/v2/'.rawurlencode(trim((string) $settings->get('merchant_id', ''))).$path;
		$contentType = ($payload === null) ? '' : 'application/json';
		$date = gmdate('D, d M Y H:i:s').' GMT';

		$headers = array('Date: '.$date, 'Accept: application/json');
		$signed = $method."\n".$contentType."\n".$date."\n";
		if ($idempotenceKey !== '') {
			$headers[] = 'X-GCS-Idempotence-Key: '.$idempotenceKey;
			$signed .= 'x-gcs-idempotence-key:'.$idempotenceKey."\n";
		}
		$signed .= $fullPath."\n";
		if ($contentType !== '') {
			$headers[] = 'Content-Type: '.$contentType;
		}

		$signature = base64_encode(hash_hmac('sha256', $signed, (string) $settings->get('api_secret', ''), true));
		$headers[] = 'Authorization: GCS v1HMAC:'.trim((string) $settings->get('api_key_id', '')).':'.$signature;

		$host = $testMode ? self::HOST_TEST : self::HOST_LIVE;
		$body = ($payload === null) ? null : json_encode($payload, JSON_UNESCAPED_SLASHES);

		return Commerce2DelegatedHttp::request($method, $host.$fullPath, $headers, $body);
	}

	/** @return string What Worldline said was wrong */
	protected static function errorOf(array $response) {
		$errors = (array) ($response['body']['errors'] ?? array());
		$first = (array) ($errors[0] ?? array());
		$text = trim((string) ($first['id'] ?? '').' '.(string) ($first['message'] ?? ''));
		return ($text !== '') ? $text : ($response['error'] ?: 'HTTP '.$response['status']);
	}

	protected static function logRefusal($what, array $response) {
		KLog::log('Worldline refused '.$what.': '.self::errorOf($response).(!empty($response['body']['errorId']) ? ' (error id '.$response['body']['errorId'].')' : ''), 'error');
	}

	// ================================================================================================
	// Refunds, cancels - and AI agents, who cannot pay with TWINT
	// ================================================================================================

	public function getDelegatedCredentialTypes($settings) {
		return array();
	}

	public function getDelegatedHandlerConfig($type, $settings) {
		return array();
	}

	public function chargeDelegatedCredential(Commerce2PaymentContext $ctx, Commerce2DelegatedCredential $credential) {
		return Commerce2PaymentOutcome::declined('TWINT is paid in the TWINT app by a person; it takes no credentials.', 'unsupported_credential');
	}

	public function refundDelegatedPayment($payment, $settings) {

		$response = $this->call($settings, self::isTest($settings), 'POST', '/payments/'.rawurlencode((string) $payment->transaction_id).'/refund', array(
			'amountOfMoney' => array('amount' => self::minor($payment->amount, $payment->currency), 'currencyCode' => strtoupper((string) $payment->currency)),
		), Commerce2PaymentService::getRequestKey($payment->id, 'refund'));

		$status = (string) ($response['body']['status'] ?? '');
		if (self::ok($response) && in_array($status, array('REFUND_REQUESTED', 'REFUNDED'), true)) {
			return Commerce2PaymentOutcome::refunded((string) $payment->transaction_id, array('refund' => (string) ($response['body']['id'] ?? ''), 'status' => $status));
		}
		return Commerce2PaymentOutcome::failed('Worldline refused the refund: '.self::errorOf($response));
	}

	public function cancelDelegatedPayment($payment, $settings) {
		if ($this->cancelAtWorldline((string) $payment->transaction_id, $settings, self::isTest($settings))) {
			return Commerce2PaymentOutcome::cancelled('cancelled at Worldline');
		}
		return Commerce2PaymentOutcome::failed('Worldline did not cancel payment '.(string) $payment->transaction_id.'.');
	}

}
