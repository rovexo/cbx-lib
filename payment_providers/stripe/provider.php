<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderStripe — Stripe payments via the modern REST API (no bundled SDK; raw signed HTTPS).
 *
 * Default flow: a hosted Stripe Checkout Session (ACTION_REDIRECT) — Stripe renders the card fields, runs 3DS
 * on their PCI-scoped page, and redirects back to our return URL. A webhook (checkout.session.completed /
 * payment_intent.succeeded) is the authoritative "paid" signal; handleCallback verifies the Stripe-Signature
 * header (HMAC-SHA256 over the raw body) before trusting anything.
 *
 * On-page Payment Element (ACTION_EMBEDDED, card fields + 3DS mounted on our own page) is a reserved second
 * mode — getInputMode() returns 'embedded' when the operator sets input_mode=embedded; the client payload
 * carries a PaymentIntent client_secret for the bridge's Stripe.js handler. Phase 1 ships the hosted flow as
 * the proven default; the embedded path shares the same webhook settlement.
 *
 * Settings: secret_key, publishable_key, webhook_secret (per the active test/live mode), input_mode.
 */
class Commerce2ProviderStripe extends Commerce2PaymentProviderBase implements Commerce2DelegatedPaymentProvider {

	const API_BASE = 'https://api.stripe.com/v1';

	/** Shared Payment Tokens are a preview API: the version that knows payment_method_data[shared_payment_granted_token]. */
	const SPT_VERSION = '2026-09-30.preview';

	/** What the store reads of Stripe's webhooks; the settings form tells the admin to subscribe to these */
	const WEBHOOK_EVENTS = array('checkout.session.completed', 'checkout.session.async_payment_succeeded', 'checkout.session.async_payment_failed', 'payment_intent.succeeded');

	public function getKey() {
		return 'stripe';
	}

	public function getTitle() {
		return KText::_('COMMERCE2_PAYMENT_STRIPE_TITLE');
	}

	public function getSettingKeys() {
		return array_merge(array('secret_key', 'publishable_key', 'webhook_secret', 'input_mode', 'agent_profile'), $this->getMethodSettingKeys());
	}

	/**
	 * Stripe's ids, and the wallets, which are no methods of their own at Stripe: Apple Pay and Google Pay pay by card. Which
	 * of them customers see also depends on the Stripe dashboard, the country, currency and amount.
	 */
	public function getMethodChoices() {
		$titles = array(
			'card' => KText::_('COMMERCE2_PAYMENT_METHOD_CARDS', 'Credit and debit cards'), 'applepay' => 'Apple Pay', 'googlepay' => 'Google Pay', 'link' => 'Link',
			'paypal' => 'PayPal', 'klarna' => 'Klarna', 'ideal' => 'iDEAL', 'wero' => 'Wero', 'bancontact' => 'Bancontact', 'eps' => 'EPS', 'twint' => 'TWINT', 'p24' => 'Przelewy24',
			'blik' => 'BLIK', 'sepa_debit' => KText::_('COMMERCE2_PAYMENT_METHOD_SEPA', 'SEPA Direct Debit'), 'pay_by_bank' => 'Pay by Bank', 'revolut_pay' => 'Revolut Pay',
			'amazon_pay' => 'Amazon Pay', 'satispay' => 'Satispay', 'bizum' => 'Bizum', 'mb_way' => 'MB WAY', 'multibanco' => 'Multibanco', 'swish' => 'Swish', 'mobilepay' => 'MobilePay',
			'alma' => 'Alma', 'billie' => 'Billie', 'affirm' => 'Affirm', 'afterpay_clearpay' => 'Afterpay / Clearpay', 'cashapp' => 'Cash App Pay', 'us_bank_account' => 'ACH Direct Debit',
			'alipay' => 'Alipay', 'wechat_pay' => 'WeChat Pay',
		);
		$choices = array();
		foreach ($titles as $id => $title) {
			$choices[$id] = array('title' => $title);
		}
		$onPage = KText::_('COMMERCE2_PAYMENT_STRIPE_WALLET_HELP', 'Needs cards to be ticked, too. On Stripe\'s own payment page it cannot be left out.');
		$choices['applepay']['help'] = $onPage;
		$choices['googlepay']['help'] = $onPage;
		return $choices;
	}

	/**
	 * The methods left out, for a PaymentIntent or a Checkout Session.
	 *
	 * @param object $settings
	 * @return array Request parameters; none where everything is offered, so such a store's requests stay as they were
	 */
	protected function getExcludedMethodParams($settings) {
		$params = array();
		foreach (array_keys($this->getMethodChoices()) as $id) {
			if (!in_array($id, array('applepay', 'googlepay', 'link'), true) && !$this->isMethodOffered($id, $settings)) {
				$params['excluded_payment_method_types['.count($params).']'] = $id;
			}
		}
		return $params;
	}

	public function getSecretSettingKeys() {
		return array('secret_key', 'webhook_secret');
	}

	public function isConfigured($settings) {
		return trim((string) $settings->get('secret_key', '')) !== '';
	}

	public function supportsWebhook() {
		return true;
	}

	public function isTestMode($settings) {
		return strpos(trim((string) $settings->get('publishable_key', '')), 'pk_test_') === 0;
	}

	public function getClientAssets($settings) {
		// The embedded Payment Element needs Stripe.js + the publishable key; the hosted redirect needs neither.
		return array(
			'scripts' => array('https://js.stripe.com/v3/'),
			// Apple Pay's code for the iPhone, Google Pay and others open a window that answers the page
			'opensWindow' => true,
			'config'  => array(
				'publishableKey' => (string) $settings->get('publishable_key', ''),
				// The Payment Element's option `wallets`, only what is left out
				'wallets'        => (object) array_filter(array(
					'applePay'  => $this->isMethodOffered('applepay', $settings) ? '' : 'never',
					'googlePay' => $this->isMethodOffered('googlepay', $settings) ? '' : 'never',
					'link'      => $this->isMethodOffered('link', $settings) ? '' : 'never',
				)),
			),
		);
	}

	/**
	 * The operator chooses the flow via the `input_mode` setting: 'embedded' → on-page Payment Element (card
	 * fields + inline 3DS on our page); anything else → hosted Checkout redirect (the default).
	 */
	protected function inputMode($settings) {
		return ($settings->get('input_mode', 'redirect') === 'embedded') ? 'embedded' : 'redirect';
	}

	public function getInputMode() {
		// Static contract answer for the checkout shell — the actual per-shop choice is read in startPayment
		// from settings; 'embedded' here tells the checkout to expect an on-page step for a configured Element.
		return 'embedded';
	}

	/**
	 * Start a payment. Embedded → create a PaymentIntent and hand its client_secret to the bridge's Stripe.js
	 * handler (which mounts the Payment Element, confirms, and pops 3DS inline). Redirect → a hosted Checkout
	 * Session. Either way the webhook (payment_intent.succeeded / checkout.session.completed) is authoritative.
	 */
	public function startPayment(Commerce2PaymentContext $ctx) {

		$secret = trim((string) $ctx->settings->get('secret_key', ''));
		if ($secret === '') {
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_PROVIDER_UNAVAILABLE'));
		}

		if ($this->inputMode($ctx->settings) === 'embedded') {
			return $this->startEmbedded($ctx, $secret);
		}

		$minor = self::toMinorUnits($ctx->amount, $ctx->currency);

		// success_url gets the session id so the sync return can confirm; the webhook remains authoritative.
		$successUrl = $ctx->returnUrl.(strpos($ctx->returnUrl, '?') !== false ? '&' : '?').'session_id={CHECKOUT_SESSION_ID}';

		$params = array(
			'mode' => 'payment',
			'success_url' => $successUrl,
			'cancel_url' => $ctx->cancelUrl,
			'client_reference_id' => (string) $ctx->orderId,
			'metadata[order_id]' => (string) $ctx->orderId,
			'metadata[payment_id]' => (string) $ctx->paymentId,
			'metadata[payment_key]' => Commerce2PaymentService::getRequestKey($ctx->paymentId),
			'line_items[0][quantity]' => '1',
			'line_items[0][price_data][currency]' => strtolower($ctx->currency),
			'line_items[0][price_data][unit_amount]' => (string) $minor,
			'line_items[0][price_data][product_data][name]' => KText::sprintf('COMMERCE2_PAYMENT_STRIPE_LINE_NAME', $ctx->orderNumber),
		);
		// Stripe's page asks for an e-mail address otherwise, right after the checkout did
		$email = !empty($ctx->billing['email']) ? $ctx->billing['email'] : $ctx->payerEmail;
		if ($email !== '') {
			$params['customer_email'] = $email;
		}

		$params += $this->getExcludedMethodParams($ctx->settings);
		if (!$this->isMethodOffered('link', $ctx->settings)) {
			$params['wallet_options[link][display]'] = 'never';
		}

		$response = self::apiPost('/checkout/sessions', $params, $secret);
		if ($response === false || empty($response['url'])) {
			KLog::log('Stripe: could not create a Checkout Session for order '.$ctx->orderId.'.', 'error');
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}

		// The session's id stays with the attempt, so its state can be asked for later (getPaymentStatus())
		$result = Commerce2PaymentResult::redirect($response['url'], 'pending');
		$result->clientPayload = array('sessionId' => isset($response['id']) ? (string) $response['id'] : '');
		return $result;
	}

	/**
	 * Embedded (Payment Element) start: create a PaymentIntent for the frozen amount and hand its client_secret
	 * to the bridge. The Stripe.js handler mounts the Payment Element, confirms the intent client-side (3DS
	 * pops inline), then either the client posts the intent id to our confirm endpoint OR the webhook settles.
	 */
	protected function startEmbedded(Commerce2PaymentContext $ctx, $secret) {

		$minor = self::toMinorUnits($ctx->amount, $ctx->currency);

		$params = array(
			'amount' => (string) $minor,
			'currency' => strtolower($ctx->currency),
			'automatic_payment_methods[enabled]' => 'true',
			'metadata[order_id]' => (string) $ctx->orderId,
			'metadata[payment_id]' => (string) $ctx->paymentId,
			'metadata[payment_key]' => Commerce2PaymentService::getRequestKey($ctx->paymentId),
		);
		if (!empty($ctx->billing['email'])) {
			$params['receipt_email'] = $ctx->billing['email'];
		}

		$params += $this->getExcludedMethodParams($ctx->settings);

		$intent = self::apiPost('/payment_intents', $params, $secret);
		if ($intent === false || empty($intent['client_secret'])) {
			KLog::log('Stripe: could not create a PaymentIntent for order '.$ctx->orderId.'.', 'error');
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}

		// The bridge's stripe handler reads these; the publishable key comes from getClientAssets config.
		return Commerce2PaymentResult::embedded(array(
			'clientSecret' => $intent['client_secret'],
			'intentId' => isset($intent['id']) ? $intent['id'] : null,
			'returnMode' => 'confirm', // the handler posts the intent id to our confirm endpoint on success
		), 'pending');
	}

	/**
	 * On-page confirm: the client finished the Payment Element (and any 3DS) and posted the PaymentIntent id.
	 * We RETRIEVE the intent server-side (never trust the client's word for "succeeded") and settle only if
	 * Stripe itself reports status=succeeded for the right amount. The webhook remains the backstop.
	 */
	public function confirmPayment(Commerce2PaymentContext $ctx, $client) {

		$secret = trim((string) $ctx->settings->get('secret_key', ''));
		$intentId = isset($client['intent_id']) ? preg_replace('/[^a-zA-Z0-9_]/', '', (string) $client['intent_id']) : '';
		if ($secret === '' || $intentId === '') {
			return Commerce2PaymentOutcome::failed('missing intent');
		}

		$intent = self::apiGet('/payment_intents/'.rawurlencode($intentId), $secret);
		if ($intent === false) {
			return Commerce2PaymentOutcome::pending($intentId, 'could not retrieve intent');
		}
		if (self::isPaymentOf($intent, (int) $ctx->orderId) == false) {
			KLog::log('Stripe: PaymentIntent '.$intentId.' was sent for order '.(int) $ctx->orderId.' but belongs to another payment.', 'error');
			return Commerce2PaymentOutcome::failed('the intent belongs to another payment');
		}

		$status = isset($intent['status']) ? $intent['status'] : '';
		if ($status === 'succeeded') {
			$amount = self::fromMinorUnits(isset($intent['amount_received']) ? $intent['amount_received'] : 0, isset($intent['currency']) ? $intent['currency'] : '');
			return Commerce2PaymentOutcome::paid($intentId, $amount, strtoupper((string) ($intent['currency'] ?? '')), $intent);
		}
		if ($status === 'requires_payment_method' || $status === 'canceled') {
			return Commerce2PaymentOutcome::failed('payment '.$status, $intent);
		}
		// requires_action / processing → still pending; the webhook will settle.
		return Commerce2PaymentOutcome::pending($intentId, 'intent '.$status, $intent);
	}

	/**
	 * How the order's latest attempt stands at Stripe: the Checkout Session or the PaymentIntent it started,
	 * retrieved. For the status poll, and for the housekeeping that finds a payment whose webhook never came
	 * (ConfigboxCommerce2Provisional::reconcile()). An expired session or a cancelled intent is cancelled; an
	 * attempt the ledger has settled or closed already answers from the ledger.
	 */
	public function getPaymentStatus(Commerce2PaymentContext $ctx) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `status`, `raw_response` FROM `#__cbx_payment` WHERE `order_id` = :order ORDER BY `id` DESC LIMIT 1", array('order' => (int) $ctx->orderId));
		$row = $db->loadObject();
		$secret = trim((string) $ctx->settings->get('secret_key', ''));

		if (!$row || !in_array($row->status, array('initiated', 'pending'), true) || $secret === '') {
			return parent::getPaymentStatus($ctx);
		}

		list($sessionId, $intentId) = self::getStartedIds($row);

		if ($sessionId !== '') {
			$session = self::apiGet('/checkout/sessions/'.rawurlencode(preg_replace('/[^a-zA-Z0-9_]/', '', $sessionId)), $secret);
			if ($session === false) {
				return Commerce2PaymentOutcome::pending($sessionId, 'could not retrieve session');
			}
			if (($session['payment_status'] ?? '') === 'paid') {
				$txn = !empty($session['payment_intent']) ? $session['payment_intent'] : $sessionId;
				return Commerce2PaymentOutcome::paid($txn, self::fromMinorUnits($session['amount_total'] ?? 0, $session['currency'] ?? ''), strtoupper((string) ($session['currency'] ?? '')), $session);
			}
			if (($session['status'] ?? '') === 'expired') {
				return Commerce2PaymentOutcome::cancelled('session expired');
			}
			return Commerce2PaymentOutcome::pending($sessionId, 'session '.($session['status'] ?? ''));
		}

		if ($intentId !== '') {
			$intent = self::apiGet('/payment_intents/'.rawurlencode(preg_replace('/[^a-zA-Z0-9_]/', '', $intentId)), $secret);
			if ($intent === false) {
				return Commerce2PaymentOutcome::pending($intentId, 'could not retrieve intent');
			}
			if (($intent['status'] ?? '') === 'succeeded') {
				return Commerce2PaymentOutcome::paid($intentId, self::fromMinorUnits($intent['amount_received'] ?? 0, $intent['currency'] ?? ''), strtoupper((string) ($intent['currency'] ?? '')), $intent);
			}
			if (($intent['status'] ?? '') === 'canceled') {
				return Commerce2PaymentOutcome::cancelled('intent canceled');
			}
			return Commerce2PaymentOutcome::pending($intentId, 'intent '.($intent['status'] ?? ''));
		}

		return parent::getPaymentStatus($ctx);
	}

	/**
	 * @param object $row A ledger row (raw_response)
	 * @return string[] The Checkout Session and the PaymentIntent the attempt started, '' where it has none
	 */
	protected static function getStartedIds($row) {

		$raw = json_decode((string) $row->raw_response, true);
		$raw = is_array($raw) ? $raw : array();
		$payload = isset($raw['clientPayload']) && is_array($raw['clientPayload']) ? $raw['clientPayload'] : array();
		// The session or intent itself, or a webhook event that carries it
		$rawId = (string) ($raw['data']['object']['id'] ?? ($raw['id'] ?? ''));

		return array(
			(string) ($payload['sessionId'] ?? (strpos($rawId, 'cs_') === 0 ? $rawId : '')),
			(string) ($payload['intentId'] ?? (strpos($rawId, 'pi_') === 0 ? $rawId : '')),
		);
	}

	/**
	 * Expires the Checkout Session or cancels the PaymentIntent. Stripe refuses both once the money is in: then the
	 * attempt stays open here and its payment is recorded as any other.
	 */
	public function withdrawPayment(Commerce2PaymentContext $ctx) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `raw_response` FROM `#__cbx_payment` WHERE `id` = :id", array('id' => (int) $ctx->paymentId));
		$row = $db->loadObject();
		$secret = trim((string) $ctx->settings->get('secret_key', ''));
		if (!$row || $secret === '') {
			return false;
		}

		list($sessionId, $intentId) = self::getStartedIds($row);

		if ($sessionId !== '') {
			$session = self::apiPost('/checkout/sessions/'.rawurlencode(preg_replace('/[^a-zA-Z0-9_]/', '', $sessionId)).'/expire', array(), $secret);
			return $session !== false && ($session['status'] ?? '') === 'expired';
		}
		if ($intentId !== '') {
			$intent = self::apiPost('/payment_intents/'.rawurlencode(preg_replace('/[^a-zA-Z0-9_]/', '', $intentId)).'/cancel', array(), $secret);
			return $intent !== false && ($intent['status'] ?? '') === 'canceled';
		}

		return false;
	}

	/**
	 * Normalize a Stripe return/webhook into an outcome.
	 *  - webhook: verify the Stripe-Signature over the raw body (HMAC-SHA256), then read the event. Only
	 *    checkout.session.completed / .async_payment_succeeded / payment_intent.succeeded with paid status settle
	 *    the order.
	 *  - return: the buyer came back with ?session_id=…; we retrieve the session and settle if it's paid (a
	 *    convenience — the webhook is authoritative and idempotent, so a double-settle is a no-op).
	 */
	public function handleCallback(Commerce2PaymentCallback $req) {

		$secret = trim((string) $req->settings->get('secret_key', ''));

		if ($req->source === Commerce2PaymentCallback::SOURCE_WEBHOOK) {
			return self::handleWebhook($req, $secret, $this->getKey());
		}
		return self::handleReturn($req, $secret);
	}

	// ================================================================================================
	// Webhook + return
	// ================================================================================================

	/**
	 * @param Commerce2PaymentCallback $req
	 * @param string $secret
	 * @param string $providerKey Whose webhook address was called: this provider's, or one built on it (applepay)
	 * @return Commerce2PaymentOutcome
	 */
	protected static function handleWebhook(Commerce2PaymentCallback $req, $secret, $providerKey = 'stripe') {

		$signingSecret = trim((string) $req->settings->get('webhook_secret', ''));
		$signature = $req->header('Stripe-Signature', '');

		// Authenticity FIRST — a webhook we can't verify never touches an order.
		// Refused with a 400 and the reason, so the store's admin sees in Stripe what is wrong and Stripe sends it again.
		if ($signingSecret === '') {
			KLog::log('Stripe webhook refused: no webhook signing secret is stored for a published Stripe provider.', 'error');
			return self::refuseWebhook('No webhook signing secret in the store');
		}
		if (self::verifySignature($req->rawBody, $signature, $signingSecret) == false) {
			KLog::log('Stripe webhook refused: the signature does not match the stored webhook signing secret.', 'error');
			return self::refuseWebhook('Signature verification failed');
		}

		$event = json_decode($req->rawBody, true);
		if (!is_array($event) || empty($event['type'])) {
			return Commerce2PaymentOutcome::failed('unparseable event');
		}

		$object = isset($event['data']['object']) ? $event['data']['object'] : array();
		// Stripe sends every event of the account to each of its endpoints: another shop's payments come here too
		if (self::isPaymentOf($object) == false) {
			$foreign = Commerce2PaymentOutcome::pending(null, 'not a payment of this store');
			$foreign->ackBody = 'ignored: not a payment of this store';
			return $foreign;
		}

		// A payment of another method on the same Stripe account (Apple Pay): its own webhook address settles it
		if ((string) ($object['metadata']['provider'] ?? 'stripe') !== $providerKey) {
			$foreign = Commerce2PaymentOutcome::pending(null, 'a payment of another payment method');
			$foreign->ackBody = 'ignored: a payment of another payment method';
			return $foreign;
		}

		$orderId = self::orderIdFromObject($object);
		if ($orderId) {
			$req->orderId = $orderId; // hand the resolved order id back to the controller
		}

		$type = $event['type'];
		// async_payment_*: a method that takes days (SEPA debit, bank transfer). The session was completed unpaid before.
		if ($type === 'checkout.session.async_payment_failed') {
			$outcome = Commerce2PaymentOutcome::failed('the delayed payment failed', $event);
			$outcome->transactionId = !empty($object['payment_intent']) ? $object['payment_intent'] : ($object['id'] ?? null);
			return $outcome;
		}
		if ($type === 'checkout.session.completed' || $type === 'checkout.session.async_payment_succeeded') {
			$paid = (isset($object['payment_status']) && $object['payment_status'] === 'paid');
			if ($paid) {
				$txn = !empty($object['payment_intent']) ? $object['payment_intent'] : (isset($object['id']) ? $object['id'] : null);
				$amount = self::fromMinorUnits(isset($object['amount_total']) ? $object['amount_total'] : 0, isset($object['currency']) ? $object['currency'] : '');
				return Commerce2PaymentOutcome::paid($txn, $amount, strtoupper((string)($object['currency'] ?? '')), $event);
			}
			return Commerce2PaymentOutcome::pending(isset($object['id']) ? $object['id'] : null, 'session completed, not paid', $event);
		}
		if ($type === 'payment_intent.succeeded') {
			$amount = self::fromMinorUnits(isset($object['amount_received']) ? $object['amount_received'] : 0, isset($object['currency']) ? $object['currency'] : '');
			return Commerce2PaymentOutcome::paid(isset($object['id']) ? $object['id'] : null, $amount, strtoupper((string)($object['currency'] ?? '')), $event);
		}

		// Any other event → acknowledged but not acted on (200 so Stripe stops retrying).
		$o = Commerce2PaymentOutcome::pending(null, 'ignored event '.$type, $event);
		$o->ackBody = 'ignored';
		return $o;
	}

	/**
	 * @param string $reason Shown in Stripe's dashboard as the answer of the store
	 * @return Commerce2PaymentOutcome
	 */
	protected static function refuseWebhook($reason) {
		$outcome = Commerce2PaymentOutcome::failed($reason);
		$outcome->ackBody = $reason;
		$outcome->ackStatus = 400;
		return $outcome;
	}

	/**
	 * A PaymentIntent the visitor came back with that will not be paid as it stands: requires_payment_method
	 * after an attempt (its last_payment_error says why, or Stripe sent redirect_status=failed) is failed,
	 * canceled is cancelled. null otherwise - an intent nobody tried to pay yet stays open.
	 *
	 * @param string $intentId
	 * @param array  $intent         The retrieved PaymentIntent
	 * @param string $redirectStatus What Stripe put on the return URL (succeeded, processing, failed), '' for none
	 * @return Commerce2PaymentOutcome|null
	 */
	protected static function getReturnFailure($intentId, $intent, $redirectStatus = '') {
		$status = (string) ($intent['status'] ?? '');
		if ($status === 'requires_payment_method' && (!empty($intent['last_payment_error']) || $redirectStatus === 'failed')) {
			$reason = (string) ($intent['last_payment_error']['message'] ?? '');
			$outcome = Commerce2PaymentOutcome::failed('payment '.$status.($reason !== '' ? ': '.$reason : ''), $intent);
			$outcome->transactionId = $intentId;
			return $outcome;
		}
		if ($status === 'canceled') {
			$outcome = Commerce2PaymentOutcome::cancelled('intent canceled');
			$outcome->transactionId = $intentId;
			$outcome->raw = $intent;
			return $outcome;
		}
		return null;
	}

	protected static function handleReturn(Commerce2PaymentCallback $req, $secret) {

		// Back from 3-D Secure of an agent's delegated payment: the PaymentIntent, retrieved (never the
		// browser's word); the webhook settles it as well.
		$intentId = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $req->param('payment_intent', ''));
		if ($intentId !== '' && $secret !== '' && $req->param('session_id', '') === '') {
			$intent = self::apiGet('/payment_intents/'.rawurlencode($intentId), $secret);
			if ($intent === false) {
				return Commerce2PaymentOutcome::pending($intentId, 'could not retrieve intent');
			}
			if (self::isPaymentOf($intent, (int) $req->orderId) == false) {
				return Commerce2PaymentOutcome::pending(null, 'the intent belongs to another payment');
			}
			$orderId = self::orderIdFromObject($intent);
			if ($orderId) {
				$req->orderId = $orderId;
			}
			if (($intent['status'] ?? '') === 'succeeded') {
				return Commerce2PaymentOutcome::paid($intentId, self::fromMinorUnits($intent['amount_received'] ?? 0, $intent['currency'] ?? ''), strtoupper((string) ($intent['currency'] ?? '')), $intent);
			}
			// Failed or cancelled on Stripe's page (a redirect method such as EPS comes back with
			// redirect_status=failed): the intent wants a new payment method, or is cancelled. Settled as
			// mapIntent() does, so the visitor is led back to the checkout and can pay again. Named by the
			// intent's id, so a later webhook for the same intent finds this attempt (and a late success
			// still pays the order - applyOutcome() only stops at a paid attempt).
			$failure = self::getReturnFailure($intentId, $intent, (string) $req->param('redirect_status', ''));
			if ($failure) {
				return $failure;
			}
			return Commerce2PaymentOutcome::pending($intentId, 'intent '.($intent['status'] ?? ''), $intent);
		}

		$sessionId = $req->param('session_id', '');
		if ($sessionId === '' || $secret === '') {
			return Commerce2PaymentOutcome::pending(null, 'no session on return');
		}

		$session = self::apiGet('/checkout/sessions/'.rawurlencode($sessionId), $secret);
		if ($session === false) {
			return Commerce2PaymentOutcome::pending(null, 'could not retrieve session');
		}

		if (self::isPaymentOf($session, (int) $req->orderId) == false) {
			return Commerce2PaymentOutcome::pending(null, 'the session belongs to another payment');
		}

		$orderId = self::orderIdFromObject($session);
		if ($orderId) {
			$req->orderId = $orderId;
		}

		if (isset($session['payment_status']) && $session['payment_status'] === 'paid') {
			$txn = !empty($session['payment_intent']) ? $session['payment_intent'] : $sessionId;
			$amount = self::fromMinorUnits(isset($session['amount_total']) ? $session['amount_total'] : 0, isset($session['currency']) ? $session['currency'] : '');
			return Commerce2PaymentOutcome::paid($txn, $amount, strtoupper((string)($session['currency'] ?? '')), $session);
		}
		return Commerce2PaymentOutcome::pending($sessionId, 'session not yet paid', $session);
	}

	// ================================================================================================
	// Delegated payment (AI agents: ACP / UCP)
	// ================================================================================================

	/**
	 * Shared Payment Tokens (ACP delegated payment, UCP com.stripe.payments): with the secret key and the
	 * Stripe profile agents grant the tokens to (agent_profile, profile_...). Google Pay: with the
	 * publishable key (Google Pay tokenizes for gateway "stripe"). Card network agent tokens: Stripe has
	 * no public API to charge a network token with its cryptogram - it takes them only inside its own
	 * Shared Payment Tokens.
	 */
	public function getDelegatedCredentialTypes($settings) {
		$types = array();
		if (trim((string) $settings->get('secret_key', '')) === '') {
			return $types;
		}
		if (trim((string) $settings->get('agent_profile', '')) !== '') {
			$types[] = Commerce2DelegatedCredential::TYPE_SHARED_PAYMENT_TOKEN;
		}
		if (trim((string) $settings->get('publishable_key', '')) !== '') {
			$types[] = Commerce2DelegatedCredential::TYPE_GOOGLE_PAY;
		}
		return $types;
	}

	public function getDelegatedHandlerConfig($type, $settings) {
		$key = (string) $settings->get('secret_key', '');
		$live = (strpos($key, 'sk_live_') === 0) || (strpos($key, 'rk_live_') === 0);
		if ($type === Commerce2DelegatedCredential::TYPE_GOOGLE_PAY) {
			return array('gateway' => 'stripe', 'parameters' => array(
				'gateway'               => 'stripe',
				'stripe:publishableKey' => (string) $settings->get('publishable_key', ''),
				'stripe:version'        => '2018-10-31',
			));
		}
		return array(
			'psp'                    => 'stripe',
			'merchant_id'            => trim((string) $settings->get('agent_profile', '')),
			'business_profile'       => trim((string) $settings->get('agent_profile', '')),
			'accepted_brands'        => array('visa', 'mastercard', 'amex', 'discover'),
			'accepted_funding_types' => array('credit', 'debit'),
			'environment'            => $live ? 'production' : 'test',
		);
	}

	/**
	 * One PaymentIntent, confirmed at once: the Shared Payment Token as payment_method_data, or the Stripe
	 * token inside a Google Pay token as a card. 3-D Secure comes back as next_action.redirect_to_url
	 * (return_url is the store's return), a decline as HTTP 402 with the decline code.
	 */
	public function chargeDelegatedCredential(Commerce2PaymentContext $ctx, Commerce2DelegatedCredential $credential) {

		$secret = trim((string) $ctx->settings->get('secret_key', ''));

		$params = array(
			'amount'               => (string) self::toMinorUnits($ctx->amount, $ctx->currency),
			'currency'             => strtolower($ctx->currency),
			'confirm'              => 'true',
			'return_url'           => $ctx->returnUrl,
			'description'          => KText::sprintf('COMMERCE2_PAYMENT_STRIPE_LINE_NAME', $ctx->orderNumber),
			'metadata[order_id]'   => (string) $ctx->orderId,
			'metadata[payment_id]' => (string) $ctx->paymentId,
			'metadata[payment_key]' => Commerce2PaymentService::getRequestKey($ctx->paymentId),
			'metadata[channel]'    => 'agent_'.$credential->protocol,
		);
		$version = '2023-10-16';

		if ($credential->type === Commerce2DelegatedCredential::TYPE_SHARED_PAYMENT_TOKEN) {
			$params['payment_method_data[shared_payment_granted_token]'] = $credential->token;
			$version = self::SPT_VERSION;
		}
		elseif ($credential->type === Commerce2DelegatedCredential::TYPE_GOOGLE_PAY) {
			// For gateway "stripe" Google Pay's token is a Stripe token object (JSON) - its id is a tok_.
			$decoded = json_decode($credential->token, true);
			$tokenId = is_array($decoded) && isset($decoded['id']) ? (string) $decoded['id'] : $credential->token;
			if (strpos($tokenId, 'tok_') !== 0) {
				return Commerce2PaymentOutcome::declined('The Google Pay token was not made for Stripe (tokenization gateway "stripe").', 'invalid_token');
			}
			$params['payment_method_data[type]'] = 'card';
			$params['payment_method_data[card][token]'] = $tokenId;
		}
		else {
			return Commerce2PaymentOutcome::declined('Stripe cannot charge this kind of credential.', 'unsupported_credential');
		}

		$response = self::delegatedCall('POST', '/payment_intents', $params, $secret, $version, Commerce2PaymentService::getRequestKey($ctx->paymentId));

		return self::intentOutcome($response, $ctx);
	}

	/** A PaymentIntent answer (or Stripe's error) as an outcome. */
	protected static function intentOutcome(array $response, Commerce2PaymentContext $ctx) {

		$body = is_array($response['body']) ? $response['body'] : array();

		if ($response['status'] === 0) {
			return Commerce2PaymentOutcome::declined('Stripe could not be reached: '.$response['error'], 'processing_error');
		}

		if ($response['status'] >= 400) {
			$error = isset($body['error']) && is_array($body['error']) ? $body['error'] : array();
			$intent = isset($error['payment_intent']) && is_array($error['payment_intent']) ? $error['payment_intent'] : array();
			$code = (string) ($error['decline_code'] ?? ($error['code'] ?? 'processing_error'));
			return Commerce2PaymentOutcome::declined((string) ($error['message'] ?? ('Stripe answered HTTP '.$response['status'])), $code ?: 'processing_error',
				isset($intent['id']) ? (string) $intent['id'] : null, array('error' => array_intersect_key($error, array_flip(array('type', 'code', 'decline_code', 'message')))));
		}

		$id = (string) ($body['id'] ?? '');
		$status = (string) ($body['status'] ?? '');
		$raw = array_intersect_key($body, array_flip(array('id', 'status', 'amount', 'amount_received', 'currency', 'latest_charge')));

		if ($status === 'succeeded') {
			return Commerce2PaymentOutcome::paid($id, self::fromMinorUnits($body['amount_received'] ?? ($body['amount'] ?? 0), $body['currency'] ?? ''), strtoupper((string) ($body['currency'] ?? '')), $raw);
		}

		if ($status === 'requires_action' && isset($body['next_action']['redirect_to_url']['url'])) {
			return Commerce2PaymentOutcome::requiresAction($id, (string) $body['next_action']['redirect_to_url']['url'], $raw + array('next_action' => 'redirect_to_url'));
		}

		if ($status === 'processing') {
			// Settles by webhook (payment_intent.succeeded); the buyer can follow it on the order page.
			return Commerce2PaymentOutcome::requiresAction($id, $ctx->cancelUrl, $raw);
		}

		$last = isset($body['last_payment_error']) && is_array($body['last_payment_error']) ? $body['last_payment_error'] : array();
		$code = (string) ($last['decline_code'] ?? ($last['code'] ?? ($status === 'requires_action' ? 'authentication_required' : 'card_declined')));
		return Commerce2PaymentOutcome::declined((string) ($last['message'] ?? ('The payment is '.$status.'.')), $code, $id ?: null, $raw);
	}

	public function refundDelegatedPayment($payment, $settings) {
		$response = self::delegatedCall('POST', '/refunds', array('payment_intent' => (string) $payment->transaction_id, 'metadata[payment_id]' => (string) $payment->id),
			trim((string) $settings->get('secret_key', '')), '2023-10-16', Commerce2PaymentService::getRequestKey($payment->id, 'refund'));
		$body = is_array($response['body']) ? $response['body'] : array();
		if ($response['status'] >= 200 && $response['status'] < 300 && in_array($body['status'] ?? '', array('succeeded', 'pending'), true)) {
			return Commerce2PaymentOutcome::refunded((string) $payment->transaction_id, array('refund' => $body['id'] ?? '', 'status' => $body['status']));
		}
		return Commerce2PaymentOutcome::failed('Stripe refused the refund: '.(string) ($body['error']['message'] ?? ('HTTP '.$response['status'])));
	}

	public function cancelDelegatedPayment($payment, $settings) {
		$response = self::delegatedCall('POST', '/payment_intents/'.rawurlencode((string) $payment->transaction_id).'/cancel', array(),
			trim((string) $settings->get('secret_key', '')), '2023-10-16', Commerce2PaymentService::getRequestKey($payment->id, 'cancel'));
		$body = is_array($response['body']) ? $response['body'] : array();
		if (($body['status'] ?? '') === 'canceled') {
			return Commerce2PaymentOutcome::cancelled('canceled at Stripe');
		}
		return Commerce2PaymentOutcome::failed('Stripe did not cancel: '.(string) ($body['error']['message'] ?? ('HTTP '.$response['status'])));
	}

	/**
	 * @return array Commerce2DelegatedHttp::request()
	 */
	protected static function delegatedCall($method, $path, array $params, $secret, $version, $idempotencyKey) {
		return Commerce2DelegatedHttp::request($method, self::API_BASE.$path, array(
			'Authorization: Bearer '.$secret,
			'Content-Type: application/x-www-form-urlencoded',
			'Stripe-Version: '.$version,
			'Idempotency-Key: '.$idempotencyKey,
		), http_build_query($params));
	}

	// ================================================================================================
	// Helpers
	// ================================================================================================

	/**
	 * Whether a session or intent is a payment of this store, and of the order if one is named. Two shops on one Stripe
	 * account (live and staging) reach the same order numbers; the payment's random key (payment_key) tells them apart.
	 *
	 * @param array $object  Checkout Session or PaymentIntent
	 * @param int   $orderId 0 where the object itself names the order (webhook)
	 * @return bool True too for a payment without the key: one started before the store sent it
	 */
	protected static function isPaymentOf($object, $orderId = 0) {
		$named = self::orderIdFromObject($object);
		if ($orderId && $named && $named !== $orderId) {
			return false;
		}
		$key = (string) ($object['metadata']['payment_key'] ?? '');
		return $key === '' || hash_equals(Commerce2PaymentService::getRequestKey((int) ($object['metadata']['payment_id'] ?? 0)), $key);
	}

	/** Extract our order id from a Stripe object's metadata / client_reference_id. */
	protected static function orderIdFromObject($object) {
		if (!empty($object['metadata']['order_id'])) {
			return (int) $object['metadata']['order_id'];
		}
		if (!empty($object['client_reference_id'])) {
			return (int) $object['client_reference_id'];
		}
		return 0;
	}

	/**
	 * Verify a Stripe-Signature header: t=<timestamp>,v1=<hmac>. HMAC-SHA256 of "<t>.<rawBody>" with the
	 * signing secret must equal a provided v1 (constant-time compare). Rejects a stale timestamp (> 5 min).
	 */
	protected static function verifySignature($payload, $header, $secret) {

		if ($header === '' || $secret === '') {
			return false;
		}

		$timestamp = null;
		$signatures = array();
		foreach (explode(',', $header) as $part) {
			$kv = explode('=', trim($part), 2);
			if (count($kv) !== 2) { continue; }
			if ($kv[0] === 't') { $timestamp = $kv[1]; }
			elseif ($kv[0] === 'v1') { $signatures[] = $kv[1]; }
		}

		if ($timestamp === null || empty($signatures)) {
			return false;
		}
		// Replay window: 5 minutes (uses the request time, not wall-clock helpers, to match Stripe's t=).
		if (abs(((int) $_SERVER['REQUEST_TIME'] ?: time()) - (int) $timestamp) > 300) {
			return false;
		}

		$expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
		foreach ($signatures as $sig) {
			if (hash_equals($expected, $sig)) {
				return true;
			}
		}
		return false;
	}

	/** POST to the Stripe API (form-encoded), Bearer auth. Returns the decoded body or false. */
	protected static function apiPost($path, $params, $secret) {
		return self::apiRequest('POST', $path, $params, $secret);
	}

	/** GET from the Stripe API. */
	protected static function apiGet($path, $secret) {
		return self::apiRequest('GET', $path, null, $secret);
	}

	/**
	 * A call to the Stripe API. Through Commerce2DelegatedHttp, as the delegated charges are: the same HTTPS,
	 * and the suite's stand-in for Stripe when a spec armed it for api.stripe.com (testautomation
	 * agentPaymentMock) - so the return, the status poll and the webhook's retrieval can be tested without
	 * Stripe. An install that never armed the mock sends every request to Stripe.
	 *
	 * @return array|false The decoded answer, false on a transport error or an HTTP error
	 */
	protected static function apiRequest($method, $path, $params, $secret) {

		$response = Commerce2DelegatedHttp::request($method, self::API_BASE.$path, array(
			'Authorization: Bearer '.$secret,
			'Content-Type: application/x-www-form-urlencoded',
			'Stripe-Version: 2023-10-16',
		), ($method === 'POST') ? http_build_query((array) $params) : null);

		if ($response['status'] === 0) {
			KLog::log('Stripe API '.$method.' '.$path.' failed: '.$response['error'], 'error');
			return false;
		}

		$decoded = $response['body'];
		if ($response['status'] >= 400) {
			$msg = isset($decoded['error']['message']) ? $decoded['error']['message'] : ('HTTP '.$response['status']);
			KLog::log('Stripe API '.$method.' '.$path.' error: '.$msg, 'error');
			return false;
		}

		return is_array($decoded) ? $decoded : false;
	}

	/**
	 * Amount → the smallest currency unit (cents), honouring zero-decimal currencies. ISK and UGX have no decimals
	 * either, but Stripe wants them in hundredths (docs.stripe.com/currencies, special cases): 5000 ISK is 500000.
	 */
	protected static function toMinorUnits($amount, $currency) {
		$zeroDecimal = array('BIF','CLP','DJF','GNF','JPY','KMF','KRW','MGA','PYG','RWF','VND','VUV','XAF','XOF','XPF');
		if (in_array(strtoupper((string) $currency), $zeroDecimal, true)) {
			return (int) round((float) $amount);
		}
		return (int) round((float) $amount * 100);
	}

	/** The smallest currency unit → a decimal amount. */
	protected static function fromMinorUnits($minor, $currency) {
		$zeroDecimal = array('BIF','CLP','DJF','GNF','JPY','KMF','KRW','MGA','PYG','RWF','VND','VUV','XAF','XOF','XPF');
		if (in_array(strtoupper((string) $currency), $zeroDecimal, true)) {
			return (float) $minor;
		}
		return ((float) $minor) / 100;
	}

}
