<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderPaypal - PayPal (Orders v2) for people in the checkout and for AI agents.
 *
 * CHECKOUT (the setting `checkout`, off for rows from before it existed - they were agent-only):
 *   In the shop (`input_mode` embedded, the default): the payment page shows PayPal's button, which opens PayPal's
 *   window for the login, and PayPal's card fields - each field a frame of PayPal's, so no card data touches the page
 *   or the server. startPayment() creates one PayPal order per way to pay (wallet, card); the page's script is
 *   configbox/payments/paypalfields and posts the approved order's id to confirm -> confirmPayment().
 *   On PayPal's page (`input_mode` redirect): one PayPal order and the customer is sent there.
 *
 *   Either way the customer only APPROVES; the money moves when we capture, always through captureApproved(): from
 *   the payment page, when the customer comes back, or when PayPal's webhook says the customer approved (the browser
 *   was closed). The cart's lock and PayPal's request id make them one capture.
 *
 *   - Nothing else captures, with one exception. getPaymentStatus() only reads: the cancel link, the waiting page
 *     and the housekeeping ask it, and none of them may take money. The exception is the job "Check on open
 *     payments" (settleOpenPayment()): a card payment PayPal approved whose page never confirmed it is captured
 *     there, through captureApproved() like all others.
 *   - Only an attempt that is still open is captured. A payment the customer cancelled, or whose cart was ordered
 *     in another window, stays approved at PayPal and expires there - no money moves (withdrawPayment()).
 *   - The PayPal orders' ids stay in the ledger row's raw_response (clientPayload.paypalOrderId, .cardOrderId). An id
 *     from the browser only says which of these two. transaction_id is the CAPTURE's id, which refunds need.
 *   - A card whose bank did not confirm the customer (3-D Secure) is not captured (isLiabilityShifted()).
 *   - A webhook is only a hint. Its signature is not checked, because nothing in it is believed: it names an
 *     attempt of ours, and what happened is then read from PayPal's API. So a store has no webhook id to set.
 *   - PayPal sends CHECKOUT.ORDER.APPROVED only for an approval in its own window (a PayPal account), none for the
 *     card fields (seen in the sandbox, 21 Dec 2026), also not with processing_instruction
 *     ORDER_COMPLETE_ON_PAYMENT_APPROVAL. A card payment whose page dies before confirm is captured by the job
 *     "Check on open payments" (settleOpenPayment(), needsScheduledCheck()), or, without the job, expires at PayPal.
 *     Every event that changes nothing is logged (configbox_payment.log) with why.
 *
 * AI AGENTS (delegated payments):
 *   Network token   payment_source.card.network_token {number, expiry YYYY-MM, cryptogram, eci_flag,
 *                   token_requestor_id} - PayPal's third-party network token processing (Expanded
 *                   Checkout; cryptogram required for customer-initiated payments).
 *   Google Pay      payment_source.google_pay.token (base64 of the token) - documented for PayPal's
 *                   "Agent Ready" accounts only (the public Orders schema has no `token`): an option.
 *                   Handler gateway "paypalppcp", PAN_ONLY.
 *   One call creates and captures. 3-D Secure: status PAYER_ACTION_REQUIRED with the payer-action link -> the
 *   buyer's URL; after it the order is captured (retrieveDelegated()). ACP tokens: PayPal's ACP path is
 *   Braintree's vault.
 *
 * Refund, both: /v2/payments/captures/{id}/refund.
 *
 * Events: onCbxPaypalOrderRequest(&$request, $ctx, $kind) before a checkout payment's PayPal order is created.
 *
 * @see developer.paypal.com/docs/api/orders/v2/,
 *      developer.paypal.com/docs/checkout/advanced/3rd-party-token-processing/,
 *      developer.paypal.com/agent-ready/universal-commerce-protocol-with-paypal
 */
class Commerce2ProviderPaypal extends Commerce2DelegatedProviderBase {

	public function getKey() {
		return 'paypal';
	}

	public function getTitle() {
		return KText::_('COMMERCE2_PAYMENT_PAYPAL_TITLE', 'PayPal');
	}

	protected function getFields() {
		$switch = array('0' => KText::_('AGENTPAY_NO', 'Not enabled'), '1' => KText::_('AGENTPAY_ENABLED_AT_PSP', 'Enabled for this account by the provider'));
		return array(
			'checkout'       => array('label' => array('COMMERCE2_PAYMENT_PAYPAL_CHECKOUT', 'Offer PayPal in the checkout'), 'type' => 'select', 'default' => '0',
				'choices' => array('1' => KText::_('Yes'), '0' => KText::_('COMMERCE2_PAYMENT_PAYPAL_CHECKOUT_NO', 'No, AI agents only')),
				'help' => array('COMMERCE2_PAYMENT_PAYPAL_CHECKOUT_HELP', 'Check the title above: it is the name customers read in the checkout.')),
			'input_mode'     => array('label' => array('COMMERCE2_PAYMENT_PAYPAL_MODE', 'Where customers pay'), 'type' => 'select', 'default' => 'embedded',
				'choices' => array('embedded' => KText::_('COMMERCE2_PAYMENT_PAYPAL_MODE_EMBEDDED', 'In your shop'), 'redirect' => KText::_('COMMERCE2_PAYMENT_PAYPAL_MODE_REDIRECT', 'On PayPal\'s page')),
				'help' => array('COMMERCE2_PAYMENT_PAYPAL_MODE_HELP', 'In your shop, customers use PayPal\'s button and card fields on your payment page. Only the PayPal login opens in a window of PayPal.')),
			'cards'          => array('label' => array('COMMERCE2_PAYMENT_PAYPAL_CARDS', 'Take cards in your shop, too'), 'type' => 'select', 'default' => '1',
				'choices' => array('1' => KText::_('Yes'), '0' => KText::_('No')),
				'help' => array('COMMERCE2_PAYMENT_PAYPAL_CARDS_HELP', 'The card fields appear if PayPal has enabled card payments for your account. Choose No if another provider takes your cards.')),
			'client_id'      => array('label' => array('AGENTPAY_FIELD_CLIENT_ID', 'Client ID'), 'required' => true,
				'help' => array('COMMERCE2_PAYMENT_PAYPAL_CREDENTIALS_HELP', 'From your REST API app at developer.paypal.com, Apps & Credentials. Test mode needs the Sandbox app, live payments the Live app.')),
			'client_secret'  => array('secret' => true, 'label' => array('AGENTPAY_FIELD_CLIENT_SECRET', 'Client secret'), 'required' => true),
			'merchant_id'    => array('label' => array('AGENTPAY_FIELD_MERCHANT_ID', 'Merchant ID'), 'help' => array('AGENTPAY_FIELD_PAYPAL_MERCHANT_HELP', 'Your PayPal merchant ID - needed for Google Pay.')),
			'network_tokens' => array('label' => array('AGENTPAY_FIELD_NETWORK_TOKENS', 'Card network agent tokens'), 'type' => 'select', 'default' => '0', 'choices' => $switch,
				'help' => array('AGENTPAY_FIELD_NETWORK_TOKENS_HELP', 'Charging network tokens with their cryptogram must be enabled by the provider for your account.')),
			'google_pay'     => array('label' => array('AGENTPAY_FIELD_GOOGLE_PAY', 'Google Pay for AI agents'), 'type' => 'select', 'default' => '0', 'choices' => $switch,
				'help' => array('AGENTPAY_FIELD_PAYPAL_GPAY_HELP', 'PayPal takes Google Pay tokens from agents on Agent Ready accounts.')),
		);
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

	/** What the checkout has to expect; the store's choice is read in startPayment(). */
	public function getInputMode() {
		return 'embedded';
	}

	/** @return bool The customer pays on the shop's payment page */
	protected static function isOnPage($settings) {
		return (string) $settings->get('input_mode', 'embedded') !== 'redirect';
	}

	/** The payment page's script loads PayPal's SDK itself: its address depends on the order's currency and the language. */
	public function getClientAssets($settings) {
		if (!self::isOnPage($settings)) {
			return array();
		}
		// PayPal's window answers the page
		return array('opensWindow' => true, 'config' => array('clientId' => trim((string) $settings->get('client_id', ''))));
	}

	public function supportsWebhook() {
		return true;
	}

	/** Card fields in the shop: PayPal reports their approval to nobody, the job "Check on open payments" finds it */
	public function needsScheduledCheck($settings) {
		return $this->isConfigured($settings) && self::isOnPage($settings) && (string) $settings->get('cards', '1') !== '0';
	}

	/**
	 * The job "Check on open payments": a card payment PayPal approved, whose payment page never confirmed it (the browser
	 * closed in between), is captured - PayPal sends no webhook for it. Through captureApproved(), with all its checks:
	 * the attempt still open, the total unchanged, the bank's 3-D Secure. Anything else is only read.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @return Commerce2PaymentOutcome|null
	 */
	public function settleOpenPayment(Commerce2PaymentContext $ctx) {

		self::useMode($ctx);

		$attempt = self::getAttempt('p.`order_id` = :id', (int) $ctx->orderId);
		$cardOrderId = $attempt ? (string) ($attempt->payload['cardOrderId'] ?? '') : '';
		if (!$attempt || !$attempt->isOpen || $cardOrderId === '') {
			return $this->getPaymentStatus($ctx);
		}

		$response = self::readOrder($cardOrderId, $ctx->settings, self::accessToken($ctx->settings));
		if (!self::ok($response) || ($response['body']['status'] ?? '') !== 'APPROVED') {
			return $this->getPaymentStatus($ctx);
		}

		$outcome = $this->captureApproved($attempt, $ctx->settings, $cardOrderId);
		KLog::log('PayPal: the card payment '.$attempt->id.' of order '.$attempt->order_id.' was approved and never confirmed by its page. The check on open payments asked for the capture: '.$outcome->status.($outcome->message ? ' ('.$outcome->message.')' : '').'.', 'payment');

		// Closed, changed or PayPal not answering: nothing to record, the next run asks again
		if (in_array($outcome->message, array(self::CLOSED, self::CHANGED, self::UNREACHABLE), true)) {
			return null;
		}
		return $outcome;
	}

	protected function getSettingsHint() {
		return KText::_('COMMERCE2_PAYMENT_PAYPAL_HINT', 'Customers pay with their PayPal account or by card. Test mode uses PayPal\'s sandbox, where no real money moves.');
	}

	/** A new method is for the checkout; one from before the setting existed says No until somebody changes it. */
	public function renderSettings($settings) {
		if (trim((string) $settings->get('client_id', '')) === '' && (string) $settings->get('checkout', '') === '') {
			$settings->set('checkout', '1');
		}
		return parent::renderSettings($settings);
	}

	protected function renderSettingsFooter($settings) {
		$html = '<div class="cb-field property-type-string commerce2-provider-webhook">';
		$html .= '<div class="property-label">'.hsc(KText::_('COMMERCE2_PAYMENT_PAYPAL_WEBHOOK', 'Webhook URL')).'</div>';
		$html .= '<div class="property-body"><code class="commerce2-provider-webhook-url">'.hsc(self::getWebhookUrl()).'</code>';
		$html .= '<div class="form-text">'.hsc(KText::_('COMMERCE2_PAYMENT_PAYPAL_WEBHOOK_HELP', 'Add this address to your app at PayPal (Webhooks). Payments then arrive also when the customer closes the browser before coming back to your shop.')).'</div>';
		return $html.'</div></div>';
	}

	/** @return string The address for PayPal's webhook: the site's, also when the back office asks */
	public static function getWebhookUrl() {
		return str_replace('controller=paymentgateway&', 'controller=commerce2payment&', ConfigboxPaymentUrls::canonicalWebhookUrl('paypal'));
	}

	public function startPayment(Commerce2PaymentContext $ctx) {

		self::useMode($ctx);

		if ($this->isAgentOnly($ctx->settings)) {
			return parent::startPayment($ctx);
		}

		$token = self::accessToken($ctx->settings);
		if ($token === '') {
			KLog::log('PayPal: no access token for order '.$ctx->orderId.'. Client ID and secret have to be those of the '.($ctx->testMode ? 'Sandbox' : 'Live').' app.', 'error');
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}

		if (self::isOnPage($ctx->settings)) {
			$paypalOrderId = $this->openOrder($ctx, $token, self::KIND_WALLET)['id'];
			if ($paypalOrderId === '') {
				return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
			}
			$withCards = (string) $ctx->settings->get('cards', '1') !== '0';
			return Commerce2PaymentResult::embedded(array(
				'flow'          => 'paypal',
				'currency'      => strtoupper($ctx->currency),
				'paypalOrderId' => $paypalOrderId,
				// '' where PayPal takes none: the page shows no card fields then
				'cardOrderId'   => $withCards ? $this->openOrder($ctx, $token, self::KIND_CARD)['id'] : '',
			), 'pending');
		}

		$opened = $this->openOrder($ctx, $token, self::KIND_REDIRECT);
		$paypalOrderId = $opened['id'];
		$approveUrl = $opened['url'];

		if ($paypalOrderId === '' || $approveUrl === '') {
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}

		$result = Commerce2PaymentResult::redirect($approveUrl, 'pending');
		$result->clientPayload = array('paypalOrderId' => $paypalOrderId);
		return $result;
	}

	/** The ways to pay a PayPal order is made for: on PayPal's page, with PayPal's button in the shop, by card in the shop */
	const KIND_REDIRECT = 'redirect';
	const KIND_WALLET = 'wallet';
	const KIND_CARD = 'card';

	/**
	 * Creates a PayPal order for an attempt.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @param string $token
	 * @param string $kind KIND_*
	 * @param string $try  Another order for the same attempt (after a decline): what tells it from the first one
	 * @return string[] id and url (of PayPal's page), '' where PayPal refused
	 */
	protected function openOrder(Commerce2PaymentContext $ctx, $token, $kind, $try = '') {

		$request = $this->buildOrderRequest($ctx, $kind);
		KenedoObserver::triggerEvent('onCbxPaypalOrderRequest', array(&$request, $ctx, $kind));

		$name = ($kind === self::KIND_CARD ? 'card' : 'pay').($try !== '' ? substr(md5($try), 0, 6) : '');
		$response = self::createOrder($ctx, $token, $request, $name);

		// PayPal checks a delivery address strictly (a postal code it does not know). The payment matters more.
		if ($response['status'] === 422 && isset($request['purchase_units'][0]['shipping'])) {
			self::logRefusal('order with the delivery address for order '.$ctx->orderId, $response);
			unset($request['purchase_units'][0]['shipping']);
			if ($kind === self::KIND_REDIRECT) {
				$request['payment_source']['paypal']['experience_context']['shipping_preference'] = 'NO_SHIPPING';
			}
			elseif ($kind === self::KIND_WALLET) {
				$request['application_context']['shipping_preference'] = 'NO_SHIPPING';
			}
			$response = self::createOrder($ctx, $token, $request, $name.'-n');
		}

		$id = self::ok($response) ? (string) ($response['body']['id'] ?? '') : '';
		if ($id === '') {
			self::logRefusal($kind.' order for order '.$ctx->orderId, $response);
		}
		return array('id' => $id, 'url' => self::link($response, array('payer-action', 'approve')));
	}

	/**
	 * @param Commerce2PaymentContext $ctx
	 * @param string $kind KIND_*
	 * @return array The body of POST /v2/checkout/orders
	 */
	protected function buildOrderRequest(Commerce2PaymentContext $ctx, $kind) {

		$unit = array(
			'reference_id' => (string) $ctx->orderId,
			// The ledger row; the webhook finds the attempt by it. No invoice_id: an order has its number only once
			// it is paid, and PayPal refuses a number another store on the same account has used.
			'custom_id'    => (string) $ctx->paymentId,
			'description'  => mb_substr(KText::sprintf('COMMERCE2_PAYMENT_STRIPE_LINE_NAME', $ctx->orderNumber), 0, 127),
			'amount'       => array('currency_code' => strtoupper($ctx->currency), 'value' => self::value($ctx->amount, $ctx->currency)),
		);

		$shipping = self::shippingOf($ctx->shipping);
		if ($shipping) {
			$unit['shipping'] = $shipping;
		}

		// The bank is asked for the customer's confirmation where the law wants it (3-D Secure)
		if ($kind === self::KIND_CARD) {
			return array(
				'intent'         => 'CAPTURE',
				'purchase_units' => array($unit),
				'payment_source' => array('card' => array(
					'attributes'         => array('verification' => array('method' => 'SCA_WHEN_REQUIRED')),
					'experience_context' => array('return_url' => $ctx->returnUrl, 'cancel_url' => $ctx->cancelUrl),
				)),
			);
		}

		// Without a payment source: PayPal's button names it, and it may be Pay Later or a card
		if ($kind === self::KIND_WALLET) {
			return array(
				'intent'              => 'CAPTURE',
				'purchase_units'      => array($unit),
				'application_context' => array(
					'user_action'         => 'PAY_NOW',
					'shipping_preference' => $shipping ? 'SET_PROVIDED_ADDRESS' : 'NO_SHIPPING',
					'payment_method'      => array('payee_preferred' => 'IMMEDIATE_PAYMENT_REQUIRED'),
				),
			);
		}

		return array(
			'intent'         => 'CAPTURE',
			'purchase_units' => array($unit),
			'payment_source' => array('paypal' => array('experience_context' => array(
				'user_action'               => 'PAY_NOW',
				// No eChecks, which take days and may bounce
				'payment_method_preference' => 'IMMEDIATE_PAYMENT_REQUIRED',
				'shipping_preference'       => $shipping ? 'SET_PROVIDED_ADDRESS' : 'NO_SHIPPING',
				'locale'                    => KText::getLanguageTag(),
				'return_url'                => $ctx->returnUrl,
				'cancel_url'                => $ctx->cancelUrl,
			))),
		);
	}

	/**
	 * The delivery address as PayPal takes it: shown to the customer there and needed for PayPal's seller protection.
	 *
	 * @param array|null $snapshot
	 * @return array Empty where the address is not complete enough
	 */
	protected static function shippingOf($snapshot) {

		$get = function ($key) use ($snapshot) { return trim((string) ($snapshot[$key] ?? '')); };

		if (!is_array($snapshot) || $get('line1') === '' || $get('city') === '' || strlen($get('country_code')) !== 2) {
			return array();
		}

		$subdivision = $get('subdivision_code');
		$shipping = array('address' => array_filter(array(
			'address_line_1' => mb_substr($get('line1'), 0, 300),
			'address_line_2' => mb_substr($get('line2'), 0, 300),
			'admin_area_2'   => mb_substr($get('city'), 0, 120),
			'admin_area_1'   => (strpos($subdivision, '-') !== false) ? substr($subdivision, strpos($subdivision, '-') + 1) : $subdivision,
			'postal_code'    => mb_substr($get('postal_code'), 0, 60),
			'country_code'   => strtoupper($get('country_code')),
		), 'strlen'));

		$name = $get('recipient_name') !== '' ? $get('recipient_name') : $get('organization');
		if ($name !== '') {
			$shipping['name'] = array('full_name' => mb_substr($name, 0, 300));
		}

		return $shipping;
	}

	/**
	 * The customer is back, or PayPal's webhook. An AI agent's payment goes the base class's way.
	 */
	public function handleCallback(Commerce2PaymentCallback $req) {

		$req->settings->set('__test_mode', $req->testMode ? '1' : '0');

		if ($req->source === Commerce2PaymentCallback::SOURCE_WEBHOOK) {
			return $this->handleWebhook($req);
		}

		$attempt = self::getAttempt('p.`order_id` = :id', (int) $req->orderId);
		if (!$attempt) {
			return parent::handleCallback($req);
		}

		return $this->captureApproved($attempt, $req->settings);
	}

	/**
	 * The customer approved on the shop's payment page. The page says which of the attempt's PayPal orders; whether it
	 * is approved, PayPal says. After a decline the page gets a new PayPal order, so that the customer can try again
	 * right there (the old one may be used up).
	 */
	public function confirmPayment(Commerce2PaymentContext $ctx, $client) {

		self::useMode($ctx);

		$attempt = self::getAttempt('p.`id` = :id', (int) $ctx->paymentId);
		$paypalOrderId = (string) ($client['token'] ?? '');
		if (!$attempt || $paypalOrderId === '' || !in_array($paypalOrderId, $attempt->paypalOrderIds, true)) {
			return null; // not a PayPal order of this payment: the ledger keeps what it says
		}

		$outcome = $this->captureApproved($attempt, $ctx->settings, $paypalOrderId);

		// Cancelled in another window: nothing is taken, and the ledger says so already
		if ($outcome->message === self::CLOSED) {
			return Commerce2PaymentOutcome::cancelled($outcome->message);
		}

		// Not after a changed total: the page still shows the old one. The checkout shows the new
		if ($outcome->status === 'failed' && $outcome->message !== self::CHANGED) {
			$isCard = ($paypalOrderId === ($attempt->payload['cardOrderId'] ?? ''));
			$next = $this->openOrder($ctx, self::accessToken($ctx->settings), $isCard ? self::KIND_CARD : self::KIND_WALLET, $paypalOrderId)['id'];
			if ($next !== '') {
				$outcome->clientPayload = array_merge($attempt->payload, array($isCard ? 'cardOrderId' : 'paypalOrderId' => $next));
				$outcome->raw['clientPayload'] = $outcome->clientPayload;
			}
		}

		return $outcome;
	}

	/**
	 * PayPal says something happened to a payment. Which one is checked against the ledger, what happened is asked at
	 * PayPal. Throws when PayPal cannot be asked, so that it sends the webhook again.
	 *
	 * @param Commerce2PaymentCallback $req
	 * @return Commerce2PaymentOutcome
	 */
	protected function handleWebhook(Commerce2PaymentCallback $req) {

		// Never an order named in the address
		$req->orderId = 0;
		$req->paymentId = 0;

		$event = json_decode($req->rawBody, true);
		$type = (string) ($event['event_type'] ?? '');
		$resource = is_array($event['resource'] ?? null) ? $event['resource'] : array();

		if ($type === 'CHECKOUT.ORDER.APPROVED') {
			$paymentId = (int) ($resource['purchase_units'][0]['custom_id'] ?? 0);
			$paypalOrderId = (string) ($resource['id'] ?? '');
		}
		elseif (strpos($type, 'PAYMENT.CAPTURE.') === 0) {
			$paymentId = (int) ($resource['custom_id'] ?? 0);
			$paypalOrderId = (string) ($resource['supplementary_data']['related_ids']['order_id'] ?? '');
		}
		else {
			$paymentId = 0;
			$paypalOrderId = '';
		}

		$attempt = $paymentId ? self::getAttempt('p.`id` = :id', $paymentId) : null;

		// Another store on the same PayPal account gets our events and we get its: the PayPal order tells them apart
		if ($paymentId === 0) {
			return self::ignoredEvent($event, 'not an event ConfigBox acts on, or it names no payment');
		}
		if (!$attempt) {
			return self::ignoredEvent($event, 'payment '.$paymentId.' is not one of this store');
		}
		if ($paypalOrderId === '' || !in_array($paypalOrderId, $attempt->paypalOrderIds, true)) {
			return self::ignoredEvent($event, 'PayPal order '.($paypalOrderId === '' ? '(none)' : $paypalOrderId).' is not one of payment '.$paymentId.' (another store on the same PayPal account)');
		}

		$outcome = $this->captureApproved($attempt, $req->settings, $paypalOrderId);
		if ($outcome->message === self::UNREACHABLE) {
			throw new Exception('PayPal could not be asked about payment '.$paymentId.'.');
		}
		// Changed: the attempt stays open, the customer may still come back and is told then
		if (in_array($outcome->message, array(self::CLOSED, self::CHANGED), true)) {
			return self::ignoredEvent($event, 'payment '.$paymentId.': '.$outcome->message);
		}

		$req->orderId = (int) $attempt->order_id;
		$req->paymentId = (int) $attempt->id;
		return $outcome;
	}

	/** What an outcome says when PayPal gave no usable answer, and when the attempt ended before */
	const UNREACHABLE = 'PayPal could not be asked';
	const CLOSED = 'the payment is not open any more';
	/** The order costs something else now than the customer approved */
	const CHANGED = 'the total has changed since the customer approved it';

	/**
	 * @param array $paypalOrder As PayPal returns it
	 * @param object $attempt getAttempt()
	 * @param object $order With its total_gross and currency of now
	 * @return bool Whether the customer approved what the order costs now
	 */
	protected static function isApprovedAmount($paypalOrder, $attempt, $order) {
		$approved = $paypalOrder['purchase_units'][0]['amount'] ?? array();
		$currency = (string) ($approved['currency_code'] ?? $attempt->currency);
		return strcasecmp($currency, (string) $order->currency) === 0
			&& (float) ($approved['value'] ?? self::value($attempt->amount, $currency)) === (float) self::value($order->total_gross, $currency);
	}

	/**
	 * Logs why an event changes nothing (configbox_payment.log), so that a missing payment can be traced.
	 *
	 * @param array|null $event PayPal's event as it came
	 * @param string $why
	 * @return Commerce2PaymentOutcome Acknowledged, so that PayPal does not send it again
	 */
	protected static function ignoredEvent($event, $why) {
		$type = is_array($event) ? (string) ($event['event_type'] ?? '') : '';
		$id = is_array($event) ? (string) ($event['id'] ?? '') : '';
		KLog::log('PayPal webhook '.($type === '' ? '(no event type)' : $type).($id === '' ? '' : ' '.$id).' ignored: '.$why.'.', 'payment');
		$ignored = Commerce2PaymentOutcome::pending(null, 'ignored event');
		$ignored->ackBody = 'ignored';
		return $ignored;
	}

	/**
	 * Takes the money of an attempt the customer approved, and says how the attempt stands. The one place that captures
	 * a checkout payment.
	 *
	 * @param object $attempt getAttempt()
	 * @param object $settings
	 * @param string $paypalOrderId Which of the attempt's PayPal orders; '' for the one that got furthest
	 * @return Commerce2PaymentOutcome
	 */
	protected function captureApproved($attempt, $settings, $paypalOrderId = '') {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order` WHERE `id` = :id", array('id' => (int) $attempt->order_id));
		$order = $db->loadObject();

		// One payment at a time for a cart, and none while a cancel is under way (withdrawPayment())
		ConfigboxCommerce2Provisional::lock($order);

		$attempt = self::getAttempt('p.`id` = :id', (int) $attempt->id);
		$db->setPreparedQuery("SELECT `paid`, `total_gross`, `currency` FROM `#__cbx_order` WHERE `id` = :id", array('id' => (int) $order->id));
		$current = $db->loadObject();

		if (!$attempt || !$current || (int) $current->paid === 1) {
			ConfigboxCommerce2Provisional::unlock($order);
			return Commerce2PaymentOutcome::pending(null, self::CLOSED);
		}

		// Never a capture for an attempt that was cancelled or failed, nor for a cart ordered in another window (the
		// payment page leads to that order). Money PayPal held since before, and releases now, still counts.
		// On the payment page a declined attempt is tried again: it counts as open while its PayPal order is the ledger's.
		$mayCapture = ($attempt->isOpen || ($attempt->status === 'failed' && ($attempt->payload['flow'] ?? '') === 'paypal'))
			&& !(ConfigboxCommerce2Provisional::isProvisional($order) && ConfigboxCommerce2Provisional::getReplacement($order));

		$token = self::accessToken($settings);
		list($paypalOrderId, $response) = self::readFurthest($paypalOrderId !== '' ? array($paypalOrderId) : $attempt->paypalOrderIds, $settings, $token);
		$isBankRefused = false;

		if ($mayCapture && self::ok($response) && ($response['body']['status'] ?? '') === 'APPROVED') {

			// Before the capture: applyOutcome() compares the amount too, but then the money is taken already
			if (!self::isApprovedAmount($response['body'], $attempt, $current)) {
				ConfigboxCommerce2Provisional::unlock($order);
				KLog::log('PayPal payment '.$attempt->id.' was not captured: the total of order '.$order->id.' has changed since the customer approved it.', 'error');
				return Commerce2PaymentOutcome::failed(self::CHANGED, array('clientPayload' => $attempt->payload));
			}

			$isBankRefused = !self::isLiabilityShifted($response['body']);
			if (!$isBankRefused) {
				$response = self::capture($attempt, $paypalOrderId, $settings, $token);
				// No answer: the same request once more. Its id makes sure that it is one capture.
				if ($response['status'] === 0 || $response['status'] >= 500) {
					$response = self::capture($attempt, $paypalOrderId, $settings, $token);
				}
				// Captured in the same moment by the webhook or the return
				if (self::issueOf($response) === 'ORDER_ALREADY_CAPTURED') {
					$response = self::readOrder($paypalOrderId, $settings, $token);
				}
			}
		}

		$outcome = $isBankRefused
			? Commerce2PaymentOutcome::failed('PayPal: the bank did not confirm the customer (3-D Secure)', array('clientPayload' => $attempt->payload))
			: self::checkoutOutcome($response, $attempt);

		// With the money in, the lock is kept to the end of the request: applyOutcome() closes the cart after this
		if ($outcome->status !== 'paid') {
			ConfigboxCommerce2Provisional::unlock($order);
			// What ended stays as it is in the ledger
			if (!$mayCapture && !$attempt->isOpen && $outcome->message !== self::UNREACHABLE) {
				return Commerce2PaymentOutcome::pending(null, self::CLOSED);
			}
		}

		return $outcome;
	}

	/**
	 * How the order's latest attempt stands at PayPal. Reads only, see the class comment.
	 */
	public function getPaymentStatus(Commerce2PaymentContext $ctx) {

		self::useMode($ctx);

		$attempt = self::getAttempt('p.`order_id` = :id', (int) $ctx->orderId);
		if (!$attempt || !$attempt->isOpen) {
			return parent::getPaymentStatus($ctx);
		}

		$response = self::readFurthest($attempt->paypalOrderIds, $ctx->settings, self::accessToken($ctx->settings))[1];

		// PayPal forgets an order nobody paid after some hours. One with a capture on our side is never given up.
		if ($response['status'] === 404 && (string) $attempt->transaction_id === '') {
			return Commerce2PaymentOutcome::cancelled('the PayPal order expired');
		}

		return self::checkoutOutcome($response, $attempt);
	}

	/**
	 * PayPal has no call to end an order nobody paid, and needs none: only we can capture it, and we never capture an
	 * attempt that is closed. So it is taken back unless money already moved.
	 */
	public function withdrawPayment(Commerce2PaymentContext $ctx) {

		self::useMode($ctx);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order` WHERE `id` = :id", array('id' => (int) $ctx->orderId));
		$order = $db->loadObject();
		if (!$order) {
			return false;
		}

		// Waits for a capture under way. Kept to the end of the request: the caller closes the attempt after this.
		ConfigboxCommerce2Provisional::lock($order);

		$attempt = self::getAttempt('p.`id` = :id', (int) $ctx->paymentId);
		if (!$attempt || !$attempt->isOpen) {
			return false;
		}

		$token = self::accessToken($ctx->settings);
		foreach ($attempt->paypalOrderIds as $paypalOrderId) {
			$response = self::readOrder($paypalOrderId, $ctx->settings, $token);
			$isForgotten = ($response['status'] === 404 && (string) $attempt->transaction_id === '');
			if (!$isForgotten && (!self::ok($response) || !empty($response['body']['purchase_units'][0]['payments']['captures']))) {
				return false;
			}
		}
		return true;
	}

	/**
	 * An attempt in the shop has a PayPal order per way to pay. The one with money, else the approved one, else one
	 * PayPal did not answer about (nothing is certain then), else the first.
	 *
	 * @param string[] $paypalOrderIds
	 * @param object   $settings
	 * @param string   $token
	 * @return array The PayPal order's id and the answer about it
	 */
	protected static function readFurthest(array $paypalOrderIds, $settings, $token) {

		$best = null;
		$bestRank = -1;
		foreach ($paypalOrderIds as $paypalOrderId) {
			$response = self::readOrder($paypalOrderId, $settings, $token);
			if (!self::ok($response)) {
				$rank = ($response['status'] === 404) ? 0 : 2;
			}
			elseif (!empty($response['body']['purchase_units'][0]['payments']['captures'])) {
				$rank = 4;
			}
			else {
				$rank = (($response['body']['status'] ?? '') === 'APPROVED') ? 3 : 1;
			}
			if ($rank > $bestRank) {
				$best = array($paypalOrderId, $response);
				$bestRank = $rank;
			}
		}
		return $best;
	}

	/**
	 * PayPal's table for 3-D Secure: a card payment goes on where the bank vouches for the customer, and where it
	 * does not take part. Anything else is asked for again.
	 *
	 * @param array $body A PayPal order
	 * @return bool True as well where no bank was asked
	 * @see developer.paypal.com/docs/checkout/advanced/customize/3d-secure/response-parameters/
	 */
	protected static function isLiabilityShifted(array $body) {

		$result = $body['payment_source']['card']['authentication_result'] ?? null;
		if (!is_array($result) || empty($result['liability_shift'])) {
			return true;
		}
		if ($result['liability_shift'] === 'POSSIBLE' || $result['liability_shift'] === 'YES') {
			return true;
		}
		return $result['liability_shift'] === 'NO' && in_array($result['three_d_secure']['enrollment_status'] ?? '', array('N', 'U', 'B'), true);
	}

	/**
	 * What PayPal says about a checkout payment, as an outcome.
	 *
	 * @param array  $response The order, read or captured
	 * @param object $attempt  getAttempt()
	 * @return Commerce2PaymentOutcome
	 */
	protected static function checkoutOutcome(array $response, $attempt) {

		$body = is_array($response['body']) ? $response['body'] : array();
		$capture = $body['purchase_units'][0]['payments']['captures'][0] ?? null;
		$capture = is_array($capture) ? $capture : array();
		$raw = array(
			// Kept in every answer: the next look at this attempt needs it
			'clientPayload' => $attempt->payload,
			'status'        => (string) ($body['status'] ?? ''),
			'capture'       => array_intersect_key($capture, array_flip(array('id', 'status', 'status_details', 'amount'))),
		);

		if (!self::ok($response)) {
			$issue = self::issueOf($response);
			self::logRefusal('payment '.$attempt->id, $response);
			// The wallet refused: failed, and the customer can pay another way. Everything else is no answer yet.
			if ($response['status'] === 422 && in_array($issue, self::$declines, true)) {
				$outcome = Commerce2PaymentOutcome::failed('PayPal: '.$issue, $raw + array('issue' => $issue));
				$outcome->declineCode = strtolower($issue);
				return $outcome;
			}
			return Commerce2PaymentOutcome::pending(null, self::UNREACHABLE);
		}

		$captureId = isset($capture['id']) ? (string) $capture['id'] : null;

		switch ((string) ($capture['status'] ?? '')) {

			case 'COMPLETED':
			case 'PARTIALLY_REFUNDED':
				$amount = (string) ($capture['amount']['value'] ?? '0');
				$currency = (string) ($capture['amount']['currency_code'] ?? '');
				// PayPal takes no decimals in some currencies: what we asked for is the order's amount
				$asked = (strcasecmp($currency, (string) $attempt->currency) === 0 && (float) $amount === (float) self::value($attempt->amount, $currency));
				return Commerce2PaymentOutcome::paid($captureId, $asked ? (float) $attempt->amount : (float) $amount, $currency, $raw);

			case 'DECLINED':
			case 'FAILED':
				$outcome = Commerce2PaymentOutcome::failed('PayPal: capture '.strtolower($capture['status']), $raw);
				$outcome->transactionId = $captureId;
				return $outcome;

			case 'REFUNDED':
				$outcome = Commerce2PaymentOutcome::cancelled('refunded at PayPal');
				$outcome->transactionId = $captureId;
				$outcome->raw = $raw;
				return $outcome;

			case 'PENDING':
				// The payment page has nothing to ask for any more, it waits
				$raw['clientPayload']['flow'] = 'poll';
				// PayPal holds it (a review, a currency the account does not accept yet). The webhook or the housekeeping settles it.
				return Commerce2PaymentOutcome::pending($captureId, 'PayPal holds the payment: '.(string) ($capture['status_details']['reason'] ?? ''), $raw);
		}

		if (($body['status'] ?? '') === 'VOIDED') {
			$outcome = Commerce2PaymentOutcome::cancelled('voided at PayPal');
			$outcome->raw = $raw;
			return $outcome;
		}

		return Commerce2PaymentOutcome::pending(null, 'PayPal order '.(string) ($body['status'] ?? ''));
	}

	/** @var string[] PayPal's reasons that end an attempt */
	protected static $declines = array('INSTRUMENT_DECLINED', 'TRANSACTION_REFUSED', 'PAYER_CANNOT_PAY', 'PAYER_ACCOUNT_RESTRICTED', 'PAYER_ACCOUNT_LOCKED_OR_CLOSED',
		'PAYEE_ACCOUNT_RESTRICTED', 'PAYEE_ACCOUNT_LOCKED_OR_CLOSED', 'COMPLIANCE_VIOLATION', 'MAX_NUMBER_OF_PAYMENT_ATTEMPTS_EXCEEDED', 'PAYEE_BLOCKED_TRANSACTION');

	/**
	 * The latest checkout attempt that matches, with payload, paypalOrderIds and isOpen. An AI agent's payment has no PayPal order
	 * of this kind and is none.
	 *
	 * @param string $where Condition on the ledger row `p` with :id
	 * @param int    $id
	 * @return object|null
	 */
	protected static function getAttempt($where, $id) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT p.* FROM `#__cbx_payment` AS p WHERE ".$where." AND p.`provider_key` = 'paypal' ORDER BY p.`id` DESC LIMIT 1", array('id' => (int) $id));
		$row = $db->loadObject();
		$raw = $row ? json_decode((string) $row->raw_response, true) : null;

		if (empty($raw['clientPayload']['paypalOrderId'])) {
			return null;
		}

		$row->payload = $raw['clientPayload'];
		$row->paypalOrderIds = array_values(array_filter(array((string) $row->payload['paypalOrderId'], (string) ($row->payload['cardOrderId'] ?? '')), 'strlen'));
		$row->isOpen = in_array($row->status, array('initiated', 'pending'), true);
		return $row;
	}

	// ================================================================================================
	// Delegated payment (AI agents)
	// ================================================================================================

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

		$response = self::createOrder($ctx, $token, array(
			'intent'         => 'CAPTURE',
			'purchase_units' => array(array(
				'reference_id' => (string) $ctx->orderNumber,
				'invoice_id'   => (string) $ctx->orderNumber,
				'custom_id'    => (string) $ctx->paymentId,
				'amount'       => array('currency_code' => strtoupper($ctx->currency), 'value' => self::value($ctx->amount, $ctx->currency)),
			)),
			'payment_source' => $source,
		), 'pay');

		return self::outcome($response, $ctx->cancelUrl);
	}

	/** After the payer action: capture the order. */
	protected function retrieveDelegated($payment, $settings, array $params) {
		$response = self::json('POST', self::base($settings).'/v2/checkout/orders/'.rawurlencode((string) $payment->transaction_id).'/capture',
			self::headers(self::accessToken($settings), Commerce2PaymentService::getRequestKey($payment->id, 'capture')), new stdClass());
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

		$issue = self::issueOf($response);

		if ($status === 'PAYER_ACTION_REQUIRED' || $issue === 'PAYER_ACTION_REQUIRED') {
			$url = self::link($response, array('payer-action'));
			if ($url !== '') {
				return Commerce2PaymentOutcome::requiresAction($orderId, $url, $raw);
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
		$response = self::json('POST', self::base($settings).'/v2/payments/captures/'.rawurlencode((string) $payment->transaction_id).'/refund',
			self::headers(self::accessToken($settings), Commerce2PaymentService::getRequestKey($payment->id, 'refund')), new stdClass());
		if (self::ok($response) && in_array($response['body']['status'] ?? '', array('COMPLETED', 'PENDING'), true)) {
			return Commerce2PaymentOutcome::refunded((string) $payment->transaction_id, array('refund' => (string) ($response['body']['id'] ?? '')));
		}
		return Commerce2PaymentOutcome::failed('PayPal refused the refund: '.(string) ($response['body']['message'] ?? ('HTTP '.$response['status'])));
	}

	// ================================================================================================
	// PayPal's API
	// ================================================================================================

	/** The row's test mode decides between sandbox and live; only the context knows it. */
	protected static function useMode(Commerce2PaymentContext $ctx) {
		$ctx->settings->set('__test_mode', $ctx->testMode ? '1' : '0');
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

	/** @return string[] */
	protected static function headers($token, $requestKey = '') {
		$headers = array('Authorization: Bearer '.$token, 'Prefer: return=representation');
		if ($requestKey !== '') {
			$headers[] = 'PayPal-Request-Id: '.$requestKey;
		}
		return $headers;
	}

	protected static function createOrder(Commerce2PaymentContext $ctx, $token, array $request, $requestName) {
		return self::json('POST', self::base($ctx->settings).'/v2/checkout/orders', self::headers($token, Commerce2PaymentService::getRequestKey($ctx->paymentId, $requestName)), $request);
	}

	protected static function readOrder($paypalOrderId, $settings, $token) {
		return self::json('GET', self::base($settings).'/v2/checkout/orders/'.rawurlencode($paypalOrderId), self::headers($token));
	}

	protected static function capture($attempt, $paypalOrderId, $settings, $token) {
		return self::json('POST', self::base($settings).'/v2/checkout/orders/'.rawurlencode($paypalOrderId).'/capture',
			// Its own id per PayPal order: an attempt in the shop has more than one
			self::headers($token, Commerce2PaymentService::getRequestKey($attempt->id, 'cap'.substr(md5($paypalOrderId), 0, 6))), new stdClass());
	}

	/** @return string The first link of one of these kinds in an answer, '' for none */
	protected static function link(array $response, array $kinds) {
		foreach ((array) ($response['body']['links'] ?? array()) as $link) {
			if (in_array($link['rel'] ?? '', $kinds, true) && !empty($link['href'])) {
				return (string) $link['href'];
			}
		}
		return '';
	}

	/** @return string What PayPal calls the reason of a refusal, '' for none */
	protected static function issueOf(array $response) {
		return (string) ($response['body']['details'][0]['issue'] ?? ($response['body']['name'] ?? ''));
	}

	/** The reason goes to the log with PayPal's debug id, which their support asks for. */
	protected static function logRefusal($what, array $response) {
		$body = is_array($response['body']) ? $response['body'] : array();
		KLog::log('PayPal, '.$what.': HTTP '.$response['status'].' '.self::issueOf($response).' '.(string) ($body['details'][0]['description'] ?? ($body['message'] ?? $response['error']))
			.(isset($body['debug_id']) ? ' (debug id '.$body['debug_id'].')' : ''), 'error');
	}

	/** @return string An amount as PayPal takes it: it has no decimals for HUF, JPY and TWD */
	protected static function value($amount, $currency) {
		return in_array(strtoupper((string) $currency), array('HUF', 'JPY', 'TWD'), true) ? (string) (int) round((float) $amount) : self::major($amount, $currency);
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
