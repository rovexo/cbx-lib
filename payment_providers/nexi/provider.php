<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderNexi - Nexi Checkout (formerly Nets Easy), in the Nordics, Germany, Austria and Italy. Cards only
 * (paymentMethodsConfiguration): Nexi's wallets, Swish, Klarna and invoice are not tested with CBX, and a store that
 * wants them opens them up in onConfigboxCommerceNexiPayment. The setting `input_mode` says where the customer pays:
 *
 *   embedded (default)  on the shop's payment page (ACTION_EMBEDDED): Nexi's Embedded Checkout, a frame of Nexi's with
 *                       the methods, their fields and Nexi's own Pay button. No card data passes the shop (SAQ A).
 *                       A method that needs the bank or an app leaves for it and comes back to the frame.
 *   redirect            on Nexi's payment page (ACTION_REDIRECT); also where no checkout key is set.
 *
 * The money is taken at once: the payment is created with `charge: true`, so Nexi charges the reservation itself. Paid
 * is only a charge read back from the API (summary.chargedAmount covers the order's amount); reserved and not charged
 * yet is still waiting.
 *
 * Nothing the browser or a webhook says is trusted: both only lead to the payment, which is read from the API with the
 * store's secret key. Each payment registers its webhooks with an Authorization value of its own (an HMAC of the ledger
 * row over the secret key), and the payment read back has to carry our reference and be the one the ledger row
 * started - an account that serves two stores (live and staging) never pays the other one's order.
 *
 * Test mode is the provider row's: it uses Nexi's test environment (test.api.dibspayment.eu) and wants the test keys;
 * live mode the production one and the live keys.
 *
 * Settings: secret_key (secret), checkout_key, terms_url, input_mode.
 *
 * @see docs/admin-guide/commerce/set-up-nexi-checkout.md
 * @see https://developer.nexigroup.com/nexi-checkout/en-EU/api/payment-v1/
 */
class Commerce2ProviderNexi extends Commerce2PaymentProviderBase {

	const API_TEST = 'https://test.api.dibspayment.eu';
	const API_LIVE = 'https://api.dibspayment.eu';
	const SCRIPT_TEST = 'https://test.checkout.dibspayment.eu/v1/checkout.js?v=1';
	const SCRIPT_LIVE = 'https://checkout.dibspayment.eu/v1/checkout.js?v=1';

	/** The languages Nexi's checkout speaks; others get English */
	const LANGUAGES = array('en-GB', 'da-DK', 'nl-NL', 'fi-FI', 'fr-FR', 'de-DE', 'it-IT', 'lv-LV', 'lt-LT', 'nb-NO', 'pl-PL', 'es-ES', 'sk-SK', 'sv-SE');

	/** The webhooks each payment registers. Any of them only makes us read the payment */
	const WEBHOOK_EVENTS = array('payment.charge.created.v2', 'payment.charge.failed', 'payment.cancel.created', 'payment.checkout.completed');

	public function getKey() {
		return 'nexi';
	}

	public function getTitle() {
		return KText::_('COMMERCE2_PAYMENT_NEXI_TITLE', 'Nexi Checkout');
	}

	public function getSettingKeys() {
		return array('secret_key', 'checkout_key', 'terms_url', 'input_mode');
	}

	public function getSecretSettingKeys() {
		return array('secret_key');
	}

	public function isConfigured($settings) {
		return trim((string) $settings->get('secret_key', '')) !== '';
	}

	public function isTestMode($settings) {
		return (string) $settings->get('__test_mode', '') === '1';
	}

	/** What the shop can expect; the store's choice is read in startPayment() */
	public function getInputMode() {
		return 'embedded';
	}

	public function supportsWebhook() {
		return true;
	}

	/**
	 * The frame's part and script (configbox/payments/nexicheckout). Nexi's own script comes with the attempt
	 * (startOnPage()), because its address depends on test mode.
	 */
	public function getClientAssets($settings) {
		return array('config' => array(
			'flow'   => 'form',
			'part'   => 'nexi',
			'module' => 'configbox/payments/nexicheckout',
			// The frame offers the methods (cards, MobilePay, Apple Pay ...): the form's heading is "Payment"
			'listsMethods' => true,
		));
	}

	/**
	 * Creates the payment at Nexi and lets the customer pay it, in the frame on the shop's payment page or on Nexi's
	 * page. A store changes the request with the event onConfigboxCommerceNexiPayment(&$request, $ctx).
	 */
	public function startPayment(Commerce2PaymentContext $ctx) {

		if (!$this->isConfigured($ctx->settings)) {
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_PROVIDER_UNAVAILABLE'));
		}

		$onPage = ($ctx->settings->get('input_mode', 'embedded') !== 'redirect' && trim((string) $ctx->settings->get('checkout_key', '')) !== '');

		$request = $this->buildPayment($ctx, $onPage);
		KenedoObserver::triggerEvent('onConfigboxCommerceNexiPayment', array(&$request, $ctx));

		$created = $this->call($ctx->settings, $ctx->testMode, 'POST', '/v1/payments', $request);
		$id = is_array($created['body']) ? (string) ($created['body']['paymentId'] ?? '') : '';
		if (!$this->isOk($created) || !$this->isPaymentId($id)) {
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}

		if ($onPage) {
			// The payment's id stays with the attempt: getNexiPaymentId()
			return Commerce2PaymentResult::embedded(array(
				'flow'        => 'form',
				'paymentId'   => $id,
				'checkoutKey' => trim((string) $ctx->settings->get('checkout_key', '')),
				'scriptUrl'   => $ctx->testMode ? self::SCRIPT_TEST : self::SCRIPT_LIVE,
				'language'    => $this->getLanguage(),
				'testMode'    => (bool) $ctx->testMode,
			), 'pending');
		}

		$url = (string) ($created['body']['hostedPaymentPageUrl'] ?? '');
		if (strpos($url, 'https://') !== 0) {
			KLog::log('Nexi: no payment page for payment '.$id.' (order '.$ctx->orderId.').', 'error');
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}
		$url = ConfigboxPaymentUrls::withParams($url, array('language' => $this->getLanguage()));

		$result = Commerce2PaymentResult::redirect($url, 'pending');
		$result->clientPayload = array('paymentId' => $id);
		return $result;
	}

	/**
	 * The payment as Nexi gets it. One line with the order's total: the sum of rounded lines could miss it by a cent.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @param bool $onPage
	 * @return array
	 */
	protected function buildPayment(Commerce2PaymentContext $ctx, $onPage) {

		$amount = (int) ConfigboxPaymentUrls::toMinorUnits($ctx->amount, $ctx->currency);
		$reference = substr(preg_replace('/[^\x20-\x7e]/', '', (string) $ctx->orderNumber), 0, 128);

		$checkout = array(
			'termsUrl' => $this->getTermsUrl($ctx->settings),
			// The money is taken as soon as the reservation stands
			'charge'   => true,
			// The shop knows the customer: the frame asks only for the payment
			'merchantHandlesConsumerData' => true,
		);

		if ($onPage) {
			$checkout['integrationType'] = 'EmbeddedCheckout';
			// Nexi loads its frame only on this page
			$checkout['url'] = ConfigboxStorefrontCommerceHelper::absoluteUrl(ConfigboxStepAddresses::getPaymentLink((int) $ctx->orderId));
		}
		else {
			$checkout['integrationType'] = 'HostedPaymentPage';
			$checkout['returnUrl'] = $ctx->returnUrl;
			// Cancel leads back to the checkout, where the customer can pay again
			$checkout['cancelUrl'] = $ctx->cancelUrl ?: $ctx->returnUrl;
		}

		$consumer = $this->getConsumer($ctx);
		if ($consumer) {
			$checkout['consumer'] = $consumer;
		}

		$request = array(
			'order' => array(
				'items' => array(array(
					'reference'        => 'order-'.(int) $ctx->orderId,
					'name'             => mb_substr($this->getLineName($ctx), 0, 128),
					'quantity'         => 1,
					'unit'             => 'pcs',
					'unitPrice'        => $amount,
					'grossTotalAmount' => $amount,
					'netTotalAmount'   => $amount,
				)),
				'amount'    => $amount,
				'currency'  => strtoupper((string) $ctx->currency),
				'reference' => $reference,
			),
			'checkout' => $checkout,
			// Cards only: a type named here switches every other method and type off (wallets such as MobilePay, Vipps,
			// Apple Pay and Google Pay; Swish, Klarna, invoice). Those are not tested with CBX yet. A store opens them up
			// in onConfigboxCommerceNexiPayment.
			'paymentMethodsConfiguration' => array(array('name' => 'Card', 'enabled' => true)),
			// Read back on every outcome: a payment that does not name ours is not ours
			'myReference' => $this->getRowKey((int) $ctx->paymentId),
		);

		// Nexi takes webhooks only at https addresses
		$webhookUrl = $this->getWebhookUrl($ctx);
		if (strpos($webhookUrl, 'https://') === 0 && strlen($webhookUrl) <= 256) {
			$hooks = array();
			foreach (self::WEBHOOK_EVENTS as $event) {
				$hooks[] = array('eventName' => $event, 'url' => $webhookUrl, 'authorization' => $this->getWebhookAuthorization($ctx->settings, (int) $ctx->paymentId));
			}
			$request['notifications'] = array('webHooks' => $hooks);
		}

		return $request;
	}

	/**
	 * The customer as the frame gets them: the e-mail address and the name, so Nexi asks only for the payment. Nexi
	 * refuses the whole payment for a value it does not take, so only what passes its rules goes.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @return array
	 */
	protected function getConsumer(Commerce2PaymentContext $ctx) {

		$consumer = array();

		$email = trim((string) ($ctx->payerEmail ?: ($ctx->billing['email'] ?? '')));
		if ($email !== '' && strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$consumer['email'] = $email;
		}

		$company = trim((string) ($ctx->billing['company_name'] ?? ''));
		$first = trim((string) ($ctx->billing['first_name'] ?? ''));
		$last = trim((string) ($ctx->billing['last_name'] ?? ''));
		if ($first === '' && $last === '') {
			$parts = preg_split('/\s+/', trim((string) ($ctx->billing['recipient_name'] ?? '')), 2);
			$first = (string) ($parts[0] ?? '');
			$last = (string) ($parts[1] ?? '');
		}

		if ($company !== '') {
			$consumer['company'] = array('name' => mb_substr($company, 0, 128));
			if ($first !== '' && $last !== '') {
				$consumer['company']['contact'] = array('firstName' => mb_substr($first, 0, 128), 'lastName' => mb_substr($last, 0, 128));
			}
		}
		elseif ($first !== '' && $last !== '') {
			$consumer['privatePerson'] = array('firstName' => mb_substr($first, 0, 128), 'lastName' => mb_substr($last, 0, 128));
		}

		return $consumer;
	}

	/**
	 * Nexi wants a terms page for every payment. The setting's, else the store's own terms (Store information), else the
	 * site's home page.
	 *
	 * @param object $settings
	 * @return string
	 */
	protected function getTermsUrl($settings) {

		$url = trim((string) $settings->get('terms_url', ''));
		if ($url === '') {
			$url = (string) (ConfigboxLegalAcceptance::getPageUrls(true)['terms'] ?? '');
		}
		if ($url === '') {
			$url = ConfigboxPaymentUrls::siteBase();
		}
		return $url;
	}

	/**
	 * What the customer reads at Nexi. An order that waits for this payment has no number of the store's yet, only a
	 * placeholder: it is "Your order" then, as on the shop's own payment page.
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

	/** @return string The page's language, where Nexi speaks it; else English */
	protected function getLanguage() {
		$tag = KText::getLanguageTag();
		return in_array($tag, self::LANGUAGES, true) ? $tag : 'en-GB';
	}

	/**
	 * The customer's return (hosted page), the frame's word (confirmPayment()) and Nexi's webhook.
	 *
	 * @throws Exception when a webhook's payment cannot be read now: the controller answers 400 and Nexi delivers it again
	 */
	public function handleCallback(Commerce2PaymentCallback $req) {

		if (!$this->isConfigured($req->settings)) {
			return Commerce2PaymentOutcome::pending(null, 'not configured');
		}
		if ($req->source === Commerce2PaymentCallback::SOURCE_WEBHOOK) {
			return $this->handleWebhook($req);
		}

		$payment = $this->getLatestPayment((int) $req->orderId);
		return $payment ? $this->readOutcome($req->settings, (bool) $req->testMode, $payment) : Commerce2PaymentOutcome::pending(null, 'no payment on return');
	}

	/**
	 * The frame said the payment is completed. The browser's word counts for nothing: the payment is read back.
	 */
	public function confirmPayment(Commerce2PaymentContext $ctx, $client) {

		$payment = $this->getLatestPayment((int) $ctx->orderId);
		if (!$payment) {
			return Commerce2PaymentOutcome::pending(null, 'no payment to confirm');
		}
		return $this->readOutcome($ctx->settings, (bool) $ctx->testMode, $payment);
	}

	/**
	 * @param Commerce2PaymentCallback $req
	 * @return Commerce2PaymentOutcome
	 * @throws Exception
	 */
	protected function handleWebhook(Commerce2PaymentCallback $req) {

		// The address names the ledger row; it counts only with the Authorization value made for that row
		$paymentRowId = (int) $req->param('payment_id', 0);
		$req->orderId = 0;
		$req->paymentId = 0;

		$given = trim((string) $req->header('Authorization', ''));
		if ($paymentRowId <= 0 || $given === '' || !hash_equals($this->getWebhookAuthorization($req->settings, $paymentRowId), $given)) {
			KLog::log('Nexi webhook: the Authorization value does not match payment '.$paymentRowId.'.', 'payment');
			$outcome = Commerce2PaymentOutcome::pending(null, 'not verified');
			$outcome->ackStatus = 400;
			return $outcome;
		}

		$payment = $this->getPayment($paymentRowId);
		if (!$payment) {
			return Commerce2PaymentOutcome::pending(null, 'not a payment of this store');
		}

		$event = json_decode((string) $req->rawBody, true);
		$named = is_array($event) ? (string) ($event['data']['paymentId'] ?? '') : '';
		$id = $this->getNexiPaymentId($payment);
		if ($named !== '' && $named !== $id) {
			KLog::log('Nexi webhook: payment '.$named.' is not the one of ledger row '.$paymentRowId.'.', 'payment');
			return Commerce2PaymentOutcome::pending(null, 'another payment');
		}

		$outcome = $this->readOutcome($req->settings, $this->isRowTestMode($payment, $req), $payment, $notRead);
		if ($notRead) {
			throw new Exception('Nexi payment '.$id.' could not be read.');
		}

		$req->orderId = (int) $payment->order_id;
		$req->paymentId = (int) $payment->id;

		return $outcome;
	}

	/**
	 * How the order's latest attempt stands at Nexi: for the waiting page and for the housekeeping, which finds a payment
	 * whose webhook never came.
	 */
	public function getPaymentStatus(Commerce2PaymentContext $ctx) {

		$payment = $this->getLatestPayment((int) $ctx->orderId);
		if (!$payment || $this->getNexiPaymentId($payment) === '' || !in_array($payment->status, array('initiated', 'pending'), true)) {
			return parent::getPaymentStatus($ctx);
		}
		return $this->readOutcome($ctx->settings, (bool) $ctx->testMode, $payment);
	}

	/**
	 * Ends a payment the customer has not completed (Nexi's terminate). A payment that was completed already cannot be
	 * ended this way; it counts as withdrawn only when nothing was reserved or charged.
	 */
	public function withdrawPayment(Commerce2PaymentContext $ctx) {

		$payment = $this->getPayment((int) $ctx->paymentId);
		$id = $payment ? $this->getNexiPaymentId($payment) : '';
		if ($id === '') {
			return false;
		}

		$this->call($ctx->settings, (bool) $ctx->testMode, 'PUT', '/v1/payments/'.$id.'/terminate');

		$read = $this->readPayment($ctx->settings, (bool) $ctx->testMode, $id);
		if ($read === null) {
			return false;
		}
		$summary = (array) ($read['summary'] ?? array());
		return !empty($read['terminated']) && (int) ($summary['reservedAmount'] ?? 0) === 0 && (int) ($summary['chargedAmount'] ?? 0) === 0;
	}

	/**
	 * Reads the payment of a ledger row and says what it means.
	 *
	 * @param object $settings
	 * @param bool   $testMode
	 * @param object $payment  The ledger row
	 * @param bool   $notRead  Set to true when Nexi could not be asked (not: when it knows no such payment)
	 * @return Commerce2PaymentOutcome Always with Nexi's payment id where there is one, so the ledger finds its row
	 */
	protected function readOutcome($settings, $testMode, $payment, &$notRead = false) {

		$id = $this->getNexiPaymentId($payment);
		if ($id === '') {
			return Commerce2PaymentOutcome::pending(null, 'no Nexi payment on the attempt');
		}

		$read = $this->readPayment($settings, $testMode, $id, $notFound);
		$notRead = ($read === null && !$notFound);
		if ($read === null) {
			return Commerce2PaymentOutcome::pending($id, 'could not read the payment');
		}

		// Ours only where it carries the reference made for this ledger row
		if ((string) ($read['myReference'] ?? '') !== '' && (string) $read['myReference'] !== $this->getRowKey((int) $payment->id)) {
			KLog::log('Nexi: payment '.$id.' carries another store\'s reference.', 'payment');
			return Commerce2PaymentOutcome::pending($id, 'not a payment of this store');
		}

		return $this->getOutcome($read);
	}

	/**
	 * @param array $read The payment as read from the API
	 * @return Commerce2PaymentOutcome
	 */
	protected function getOutcome(array $read) {

		$id = (string) ($read['paymentId'] ?? '');
		$summary = (array) ($read['summary'] ?? array());
		$amount = (int) ($read['orderDetails']['amount'] ?? 0);
		$currency = (string) ($read['orderDetails']['currency'] ?? '');
		$charged = (int) ($summary['chargedAmount'] ?? 0);
		$reserved = (int) ($summary['reservedAmount'] ?? 0);

		$raw = array(
			'paymentId' => $id,
			'summary'   => array_intersect_key($summary, array_flip(array('reservedAmount', 'chargedAmount', 'refundedAmount', 'cancelledAmount'))),
			'amount'    => $amount,
			'currency'  => $currency,
			'method'    => (string) ($read['paymentDetails']['paymentMethod'] ?? ''),
			'terminated' => (string) ($read['terminated'] ?? ''),
		);

		if ($charged > 0 && $charged >= $amount) {
			return Commerce2PaymentOutcome::paid($id, (float) ConfigboxPaymentUrls::toMajor($charged, $currency), $currency, $raw);
		}

		if (!empty($read['terminated']) || (int) ($summary['cancelledAmount'] ?? 0) > 0) {
			$outcome = Commerce2PaymentOutcome::cancelled('Nexi payment ended');
			$outcome->transactionId = $id;
			$outcome->raw = $raw;
			return $outcome;
		}

		// Reserved, the charge under way (charge: true); or not paid yet
		return Commerce2PaymentOutcome::pending($id, $reserved > 0 ? 'Nexi: reserved, charge pending' : 'Nexi: not paid yet', $raw);
	}

	/**
	 * The test mode of the provider entry the webhook was resolved to.
	 *
	 * @param object $payment
	 * @param Commerce2PaymentCallback $req
	 * @return bool
	 */
	protected function isRowTestMode($payment, Commerce2PaymentCallback $req) {
		return (bool) $req->testMode;
	}

	/**
	 * @param object $settings
	 * @param int $paymentRowId
	 * @return string The Authorization value Nexi sends with this payment's webhooks (8 to 64 letters and digits)
	 */
	protected function getWebhookAuthorization($settings, $paymentRowId) {
		return substr(hash_hmac('sha256', 'nexi-webhook|'.(int) $paymentRowId, trim((string) $settings->get('secret_key', ''))), 0, 48);
	}

	/**
	 * @param Commerce2PaymentContext $ctx
	 * @return string The webhook address with this provider and this ledger row
	 */
	protected function getWebhookUrl(Commerce2PaymentContext $ctx) {
		$base = $ctx->webhookUrl ?: ConfigboxStorefrontCommerceHelper::paymentWebhookUrl();
		return ConfigboxPaymentUrls::withParams($base, array('provider_key' => $this->getKey(), 'payment_id' => (int) $ctx->paymentId));
	}

	/** @return string What a payment at Nexi says about its ledger row (myReference), so that no other store's payment passes for ours */
	protected function getRowKey($paymentRowId) {
		return substr(hash('sha256', 'nexi|'.Commerce2PaymentService::getRequestKey($paymentRowId)), 0, 32);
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
	 * @return string Nexi's payment id of the attempt, '' for none. Kept in the start's payload, and in transaction_id
	 *                from the first outcome on (which replaces the payload)
	 */
	protected function getNexiPaymentId($payment) {
		$raw = json_decode((string) $payment->raw_response, true);
		$id = ((string) $payment->transaction_id !== '') ? (string) $payment->transaction_id : (string) ($raw['clientPayload']['paymentId'] ?? '');
		return $this->isPaymentId($id) ? $id : '';
	}

	/** @return bool Whether it looks like Nexi's payment id (32 hex digits) */
	protected function isPaymentId($id) {
		return (bool) preg_match('/^[0-9a-f]{32}$/i', (string) $id);
	}

	/**
	 * @param object $settings
	 * @param bool   $testMode
	 * @param string $id
	 * @param bool   $notFound Set to true when Nexi knows no such payment
	 * @return array|null The payment, null when it could not be read
	 */
	protected function readPayment($settings, $testMode, $id, &$notFound = false) {
		$response = $this->call($settings, $testMode, 'GET', '/v1/payments/'.$id);
		$notFound = in_array($response['status'], array(400, 404), true);
		return ($this->isOk($response) && is_array($response['body']['payment'] ?? null)) ? $response['body']['payment'] : null;
	}

	/** @return bool */
	protected function isOk(array $response) {
		return $response['status'] >= 200 && $response['status'] < 300;
	}

	/**
	 * A request to the API. A refusal goes to the error log with Nexi's answer, never with the key.
	 *
	 * @param object     $settings
	 * @param bool       $testMode
	 * @param string     $method
	 * @param string     $path
	 * @param array|null $payload
	 * @return array Commerce2DelegatedHttp::request()
	 */
	protected function call($settings, $testMode, $method, $path, $payload = null) {

		$response = Commerce2DelegatedHttp::request($method, ($testMode ? self::API_TEST : self::API_LIVE).$path, array(
			// The bare key, no scheme
			'Authorization: '.trim((string) $settings->get('secret_key', '')),
			'Content-Type: application/json',
			'Accept: application/json',
			'CommercePlatformTag: ConfigBox',
		), ($payload === null) ? (($method === 'PUT') ? '' : null) : json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

		if (!$this->isOk($response)) {
			KLog::log('Nexi API '.$method.' '.$path.' answered '.($response['status'] ?: $response['error']).': '.mb_substr((string) $response['raw'], 0, 500), 'error');
		}

		return $response;
	}

}
