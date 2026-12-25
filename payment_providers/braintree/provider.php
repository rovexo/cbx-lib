<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderBraintree - card payments through Braintree (a PayPal service), on the shop's own payment page, and AI
 * agents' delegated payments. Everything goes over Braintree's GraphQL API - no SDK.
 *
 * CHECKOUT
 *   1. startPayment() picks the merchant account (the setting, else the account in the order's currency, else the default
 *      one) and refuses, before anything is charged, an order whose currency the account does not take. It asks Braintree
 *      for a client token (createClientToken) and hands it to the page.
 *   2. The page (views/commerce2payment/tmpl/braintree.php, configbox/payments/braintreedropin) mounts Braintree's Drop-in
 *      with that token, card fields in Braintree's frames. Pay asks the Drop-in for a nonce with 3-D Secure: the bank's
 *      check opens over the page where the bank wants it.
 *   3. confirmPayment() charges the nonce for the frozen amount (chargePaymentMethod, submitted for settlement at once).
 *      A charge in another currency or for less is voided on the spot (reverseTransaction) and declined, so the buyer is
 *      never charged for an order that is then refused.
 *
 * The transaction's orderId is the ledger row's request key (Commerce2PaymentService::getRequestKey()): a key only this
 * store can make, so that a webhook, the payment page's /status and the daily tidying find the payment even when the answer
 * to the charge was lost (getPaymentStatus() searches for it) - and a second store on the same Braintree account is left
 * alone. The ledger's transaction_id is Braintree's transaction id as the Control Panel shows it (the legacy id).
 *
 * WEBHOOKS (Control Panel: Settings, Webhooks; the address is shown under the settings). Braintree posts bt_signature and
 * bt_payload; the signature is "public key|HMAC-SHA1 of the payload, keyed with SHA-1 of the private key", checked in
 * constant time, a failed one answered with 400. transaction_settled makes an order paid that the shop never heard of,
 * transaction_settlement_declined declines an open one (and is logged as an error for a paid one: the money did not come),
 * disputes are logged. Every verified notification fires onCbxBraintreeNotification($kind, $subject, $orderId) for a store's
 * own handling.
 *
 * AI AGENTS (Commerce2DelegatedPaymentProvider):
 *   ACP vault token   Braintree hosts ACP's delegate_payment (PayPal "Agent Ready"); the token is a single-use payment
 *                     method nonce (tokencc_...) charged with chargePaymentMethod.
 *   Google Pay        gateway "braintree" with the tokenization key; the token Google returns holds a Braintree nonce
 *                     (androidPayCards[0].nonce), charged the same way.
 *
 * Test mode: the provider row's, which picks the sandbox (payments.sandbox.braintree-api.com).
 *
 * Events: onCbxBraintreeChargeRequest(&$input, $ctx) before a checkout charge; onCbxBraintreeNotification($kind, $subject,
 * $orderId) after a verified webhook.
 *
 * @see docs/admin-guide/commerce/set-up-braintree.md
 * @see https://developer.paypal.com/braintree/graphql/
 */
class Commerce2ProviderBraintree extends Commerce2DelegatedProviderBase {

	const PROVIDER_KEY = 'braintree';

	/** Braintree's Drop-in; UMD, so it is loaded through the page's module loader */
	const SDK_URL = 'https://js.braintreegateway.com/web/dropin/1.48.0/js/dropin.min.js';

	const GRAPHQL_VERSION = '2019-01-01';

	/** Transaction statuses where the money is taken (submitted for settlement or further) */
	const CHARGED = array('SUBMITTED_FOR_SETTLEMENT', 'SETTLING', 'SETTLED', 'SETTLEMENT_PENDING', 'SETTLEMENT_CONFIRMED');

	/** Transaction statuses a void can still end */
	const VOIDABLE = array('AUTHORIZED', 'AUTHORIZING', 'SUBMITTED_FOR_SETTLEMENT', 'SETTLEMENT_PENDING');

	/** The transaction's fields the shop reads */
	const TRANSACTION_FIELDS = 'id legacyId status orderId amount { value currencyCode } merchantAccountId
		statusHistory { ... on ProcessorDeclinedEvent { processorResponse { legacyCode message } } ... on GatewayRejectedEvent { gatewayRejectionReason } }';

	/** @var array[] merchant id => the accounts, read once per request */
	protected static $accounts = array();

	public function getKey() {
		return self::PROVIDER_KEY;
	}

	public function getTitle() {
		return KText::_('COMMERCE2_PAYMENT_BRAINTREE_TITLE');
	}

	protected function getFields() {
		$keysHelp = array('COMMERCE2_PAYMENT_BRAINTREE_KEYS_HELP', 'In the Braintree Control Panel under Settings, API. The sandbox has keys of its own.');
		return array(
			'merchant_id'         => array('label' => array('AGENTPAY_FIELD_MERCHANT_ID', 'Merchant ID'), 'required' => true, 'help' => $keysHelp),
			'public_key'          => array('label' => array('AGENTPAY_FIELD_PUBLIC_KEY', 'Public key'), 'required' => true),
			'private_key'         => array('secret' => true, 'label' => array('AGENTPAY_FIELD_PRIVATE_KEY', 'Private key'), 'required' => true),
			'merchant_account_id' => array('label' => array('COMMERCE2_PAYMENT_BRAINTREE_MERCHANT_ACCOUNT', 'Merchant account ID'),
				'help' => array('COMMERCE2_PAYMENT_BRAINTREE_MERCHANT_ACCOUNT_HELP', 'Leave it empty to use the merchant account in the order\'s currency, else your default one. Each merchant account takes one currency: an order in another currency cannot be paid with Braintree.')),
			'tokenization_key'    => array('label' => array('AGENTPAY_FIELD_TOKENIZATION_KEY', 'Tokenization key'),
				'help' => array('AGENTPAY_FIELD_BRAINTREE_TOKENIZATION_HELP', 'Only for AI agents paying with Google Pay: the tokenization key from the Braintree Control Panel (Settings, API).')),
		);
	}

	protected function getSettingsHint() {
		return KText::_('COMMERCE2_PAYMENT_BRAINTREE_HINT', 'Customers pay by card in Braintree\'s fields on your payment page, with 3-D Secure where the bank asks for it. AI agents pay with a Braintree token or Google Pay. Test mode uses the Braintree sandbox.');
	}

	protected function renderSettingsFooter($settings) {
		$id = 'ps_'.$this->getKey().'_webhook_url';
		return '<div class="cb-field property-type-string property-name-webhook_url">'
			.'<div class="property-label"><label for="'.$id.'">'.hsc(KText::_('COMMERCE2_PAYMENT_BRAINTREE_WEBHOOK_URL', 'Webhook URL')).'</label></div>'
			.'<div class="property-body"><input class="form-control" type="text" id="'.$id.'" readonly value="'.hsc(self::getWebhookUrl()).'" />'
			.'<div class="form-text">'.hsc(KText::_('COMMERCE2_PAYMENT_BRAINTREE_WEBHOOK_URL_HELP', 'In the Braintree Control Panel under Settings, Webhooks, add this address with the notifications Transaction Settled, Transaction Settlement Declined and the disputes. A payment then reaches the shop even when the customer closes the browser.')).'</div>'
			.'</div></div>';
	}

	/** @return string The address Braintree calls */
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

	/** The daily tidying asks Braintree about payments whose answer was lost: no job of the store's server is needed */
	public function needsScheduledCheck($settings) {
		return false;
	}

	public function getClientAssets($settings) {
		return array('config' => array(
			'part'   => 'braintree',
			'module' => 'configbox/payments/braintreedropin',
			'sdk'    => self::SDK_URL,
			'locale' => self::getLocale(),
		));
	}

	/**
	 * Our page with Braintree's Drop-in. Nothing is charged before the customer presses Pay; an order in a currency the
	 * merchant account does not take is refused here.
	 */
	public function startPayment(Commerce2PaymentContext $ctx) {

		self::useTestMode($ctx->settings, $ctx->testMode);

		if ($this->isConfigured($ctx->settings) == false) {
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_PROVIDER_UNAVAILABLE'));
		}

		$account = $this->getMerchantAccount($ctx->settings, $ctx->currency);
		if ($account === false) {
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}
		if ($account['currency'] !== '' && strcasecmp($account['currency'], (string) $ctx->currency) !== 0) {
			KLog::log('Braintree: the merchant account "'.$account['id'].'" takes '.$account['currency'].', order '.$ctx->orderId.' is in '.$ctx->currency.'. No payment.', 'error');
			return Commerce2PaymentResult::failed(self::currencyRefusal($ctx->currency));
		}

		$input = array('clientToken' => ($account['id'] !== '') ? array('merchantAccountId' => $account['id']) : new stdClass());
		$response = self::graphql($ctx->settings, 'mutation Token($input: CreateClientTokenInput!) { createClientToken(input: $input) { clientToken } }', array('input' => $input), '');
		$token = (string) ($response['body']['data']['createClientToken']['clientToken'] ?? '');
		if ($token === '') {
			self::logRefusal('the client token', $response);
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}

		return Commerce2PaymentResult::embedded(array(
			'flow'         => 'form',
			'clientToken'  => $token,
			'amount'       => self::major($ctx->amount, $ctx->currency),
			'currency'     => strtoupper((string) $ctx->currency),
			'testMode'     => (bool) $ctx->testMode,
			'threeDSecure' => self::getThreeDSecureData($ctx),
		));
	}

	/**
	 * Pay was pressed: the Drop-in's nonce (3-D Secure done where the bank wanted it) is charged for the frozen amount.
	 */
	public function confirmPayment(Commerce2PaymentContext $ctx, $client) {

		self::useTestMode($ctx->settings, $ctx->testMode);

		$nonce = (string) ($client['nonce'] ?? '');
		if ($nonce === '' && !empty($client['token'])) {
			$nonce = (string) $client['token'];
		}
		if (!preg_match('/^[A-Za-z0-9_\-]{1,200}$/', $nonce)) {
			return Commerce2PaymentOutcome::declined(KText::_('COMMERCE2_PAYMENT_DECLINED_TITLE', 'The card was declined.'), 'invalid_token');
		}

		$account = $this->getMerchantAccount($ctx->settings, $ctx->currency);
		if ($account === false) {
			return Commerce2PaymentOutcome::declined('Braintree could not be reached.', 'processing_error');
		}
		if ($account['currency'] !== '' && strcasecmp($account['currency'], (string) $ctx->currency) !== 0) {
			return Commerce2PaymentOutcome::declined(self::currencyRefusal($ctx->currency), 'currency_not_supported');
		}

		$input = array(
			'paymentMethodId' => $nonce,
			'transaction'     => array_filter(array(
				'amount'            => self::major($ctx->amount, $ctx->currency),
				'orderId'           => Commerce2PaymentService::getRequestKey($ctx->paymentId),
				'merchantAccountId' => $account['id'],
			), 'strlen'),
		);
		KenedoObserver::triggerEvent('onCbxBraintreeChargeRequest', array(&$input, $ctx));

		$response = self::graphql($ctx->settings, 'mutation Charge($input: ChargePaymentMethodInput!) { chargePaymentMethod(input: $input) { transaction { '.self::TRANSACTION_FIELDS.' } } }',
			array('input' => $input), Commerce2PaymentService::getRequestKey($ctx->paymentId));

		$txn = $response['body']['data']['chargePaymentMethod']['transaction'] ?? null;

		// No answer: the charge may have gone through. The page waits, and /status searches for it
		if (!is_array($txn) && ($response['status'] === 0 || $response['status'] >= 500)) {
			KLog::log('Braintree: no answer to the charge of order '.$ctx->orderId.' ('.($response['error'] ?: 'HTTP '.$response['status']).'). The payment is asked for again.', 'error');
			return Commerce2PaymentOutcome::pending(null, 'Braintree did not answer');
		}

		if (!is_array($txn)) {
			$error = $response['body']['errors'][0] ?? array();
			$message = (string) ($error['message'] ?? ('HTTP '.$response['status']));
			KLog::log('Braintree refused the charge of order '.$ctx->orderId.': '.$message, 'payment');
			// The store's keys or account are at fault, not the card
			if (in_array($response['status'], array(401, 403), true) || ($error['extensions']['errorClass'] ?? '') === 'AUTHORIZATION') {
				return Commerce2PaymentOutcome::declined($message, 'processing_error');
			}
			return Commerce2PaymentOutcome::declined(KText::_('COMMERCE2_PAYMENT_DECLINED_TITLE', 'The card was declined.'), 'card_declined', null, array('braintree' => array('error' => $message)));
		}

		$outcome = self::transactionOutcome($txn);

		// Money in another currency or too little: given back at once, never kept for an order that is refused
		if ($outcome->status === 'paid' && (strcasecmp((string) $outcome->currency, (string) $ctx->currency) !== 0 || round((float) $outcome->amount, 2) < round((float) $ctx->amount, 2))) {
			KLog::log('Braintree charged '.$outcome->amount.' '.$outcome->currency.' for order '.$ctx->orderId.' ('.$ctx->amount.' '.$ctx->currency.'). Voided.', 'error');
			$this->reverse($ctx->settings, (string) $txn['id'], $ctx->paymentId);
			return Commerce2PaymentOutcome::declined(self::currencyRefusal($ctx->currency), 'currency_not_supported', $outcome->transactionId, $outcome->raw);
		}

		return $outcome;
	}

	/**
	 * How the order's latest attempt stands at Braintree: its transactions, found by the attempt's key. Asked by the
	 * payment page while it waits, and by the daily tidying.
	 */
	public function getPaymentStatus(Commerce2PaymentContext $ctx) {

		self::useTestMode($ctx->settings, $ctx->testMode);

		$attempt = self::getAttempt((int) $ctx->paymentId);
		if (!$attempt || in_array($attempt->status, array('paid', 'cancelled', 'failed'), true)) {
			return parent::getPaymentStatus($ctx);
		}

		$transactions = $this->findTransactions($ctx->settings, (int) $attempt->id);
		if ($transactions === false) {
			return Commerce2PaymentOutcome::pending($attempt->transaction_id ?: null, 'Braintree could not be asked');
		}

		foreach ($transactions as $txn) {
			if (in_array((string) $txn['status'], self::CHARGED, true)) {
				return self::transactionOutcome($txn);
			}
		}

		// The answer to Pay was lost and Braintree declined: the page says so. Before Pay there is nothing to say.
		if ($attempt->status === 'pending' && $transactions) {
			return self::transactionOutcome($transactions[0]);
		}

		return parent::getPaymentStatus($ctx);
	}

	/**
	 * Takes the attempt back: voids what Braintree has not settled yet. False where money came in (settling or
	 * settled) or Braintree cannot be asked.
	 */
	public function withdrawPayment(Commerce2PaymentContext $ctx) {

		self::useTestMode($ctx->settings, $ctx->testMode);

		$attempt = self::getAttempt((int) $ctx->paymentId);
		if (!$attempt) {
			return false;
		}

		$transactions = $this->findTransactions($ctx->settings, (int) $attempt->id);
		if ($transactions === false) {
			return false;
		}

		foreach ($transactions as $txn) {
			$status = (string) $txn['status'];
			if (in_array($status, self::VOIDABLE, true)) {
				if ($this->reverse($ctx->settings, (string) $txn['id'], (int) $attempt->id) === false) {
					return false;
				}
			}
			elseif (in_array($status, self::CHARGED, true)) {
				return false;
			}
		}

		return true;
	}

	// ================================================================================================
	// Webhooks
	// ================================================================================================

	public function handleCallback(Commerce2PaymentCallback $req) {

		if ($req->source !== Commerce2PaymentCallback::SOURCE_WEBHOOK) {
			// Nobody comes back from Braintree: the page never leaves the shop
			return Commerce2PaymentOutcome::pending(null, 'no return from Braintree');
		}

		// Never an order named in the address
		$req->orderId = 0;
		$req->paymentId = 0;

		self::useTestMode($req->settings, $req->testMode);
		$publicKey = trim((string) $req->settings->get('public_key', ''));
		$privateKey = trim((string) $req->settings->get('private_key', ''));

		$ignored = Commerce2PaymentOutcome::pending(null, 'ignored');
		$ignored->ackBody = 'ignored';

		// The check of an address that Braintree once made when it was added
		$challenge = (string) $req->param('bt_challenge', '');
		if ($challenge !== '' && preg_match('/^[a-f0-9]{1,64}$/', $challenge) && $publicKey !== '') {
			$ignored->ackBody = $publicKey.'|'.self::sign($privateKey, $challenge);
			return $ignored;
		}

		$signature = (string) $req->param('bt_signature', '');
		$payload = (string) $req->param('bt_payload', '');

		if (!self::signatureMatches($signature, $payload, $publicKey, $privateKey)) {
			KLog::log('Braintree webhook refused: the signature does not match.', 'payment');
			$refused = Commerce2PaymentOutcome::pending(null, 'invalid signature');
			$refused->ackStatus = 400;
			$refused->ackBody = 'invalid signature';
			return $refused;
		}

		$xml = self::parseNotification($payload);
		if ($xml === null) {
			$ignored->ackBody = 'unreadable';
			return $ignored;
		}

		$kind = (string) $xml->kind;
		$subject = $xml->subject;
		$transaction = isset($subject->transaction) ? $subject->transaction : (isset($subject->dispute->transaction) ? $subject->dispute->transaction : null);
		$legacyId = $transaction ? (string) $transaction->id : '';
		$attempt = $transaction ? self::findAttempt((string) $transaction->{'order-id'}, $legacyId) : null;
		$orderId = $attempt ? (int) $attempt->order_id : 0;

		KenedoObserver::triggerEvent('onCbxBraintreeNotification', array($kind, $subject, $orderId));

		if (!$attempt) {
			return $ignored;
		}

		$amount = (float) $transaction->amount;
		$currency = (string) $transaction->{'currency-iso-code'};
		$raw = array('braintree' => array('id' => $legacyId, 'status' => (string) $transaction->status, 'notification' => $kind));

		if ($kind === 'transaction_settled') {
			$req->orderId = $orderId;
			$req->paymentId = (int) $attempt->id;
			$outcome = Commerce2PaymentOutcome::paid($legacyId, $amount, $currency, $raw);
			$outcome->ackBody = 'OK';
			return $outcome;
		}

		if ($kind === 'transaction_settlement_declined') {
			if ($attempt->status === 'paid') {
				KLog::log('Braintree: the settlement of transaction '.$legacyId.' was declined - order '.$orderId.' is marked paid, but the money did not come. Check it in the Braintree Control Panel.', 'error');
				return $ignored;
			}
			$req->orderId = $orderId;
			$req->paymentId = (int) $attempt->id;
			$outcome = Commerce2PaymentOutcome::declined('Braintree: the settlement was declined', 'card_declined', $legacyId, $raw);
			$outcome->ackBody = 'OK';
			return $outcome;
		}

		if (strpos($kind, 'dispute_') === 0) {
			KLog::log('Braintree: '.$kind.' for transaction '.$legacyId.' of order '.$orderId.'. See the Braintree Control Panel.', 'payment');
		}

		return $ignored;
	}

	/**
	 * @param string $signature  bt_signature: "public key|signature" pairs, joined by &
	 * @param string $payload    bt_payload
	 * @param string $publicKey
	 * @param string $privateKey
	 * @return bool Signed with our keys
	 */
	protected static function signatureMatches($signature, $payload, $publicKey, $privateKey) {

		if ($signature === '' || $payload === '' || $publicKey === '' || $privateKey === '' || preg_match('/[^A-Za-z0-9+=\/\n]/', $payload)) {
			return false;
		}

		foreach (explode('&', $signature) as $pair) {
			$parts = explode('|', $pair, 2);
			if (count($parts) !== 2 || !hash_equals($publicKey, $parts[0])) {
				continue;
			}
			// Braintree's own libraries accept the payload with a line break at its end, too
			if (hash_equals(self::sign($privateKey, $payload), $parts[1]) || hash_equals(self::sign($privateKey, $payload."\n"), $parts[1])) {
				return true;
			}
		}

		return false;
	}

	/** @return string HMAC-SHA1 as hex, keyed with the SHA-1 of the private key - Braintree's webhook signature */
	protected static function sign($privateKey, $data) {
		return hash_hmac('sha1', $data, sha1($privateKey, true));
	}

	/** @return SimpleXMLElement|null The notification, from base64 XML */
	protected static function parseNotification($payload) {
		$decoded = base64_decode($payload, true);
		if ($decoded === false || $decoded === '' || stripos($decoded, '<!DOCTYPE') !== false) {
			return null;
		}
		$previous = libxml_use_internal_errors(true);
		$xml = simplexml_load_string($decoded, 'SimpleXMLElement', LIBXML_NONET);
		libxml_use_internal_errors($previous);
		return ($xml === false || !isset($xml->kind)) ? null : $xml;
	}

	// ================================================================================================
	// Braintree's API
	// ================================================================================================

	/**
	 * The merchant account a payment goes to: the setting, else the account in the order's currency (the default one
	 * first), else the default account.
	 *
	 * @param KStorage $settings
	 * @param string   $currency The order's
	 * @return array|false {id, currency} - currency '' where Braintree does not tell (the keys may not read accounts: the
	 *                     charge's own currency is checked then), id '' for Braintree's default; false when Braintree
	 *                     cannot be reached
	 */
	protected function getMerchantAccount($settings, $currency) {

		$configured = trim((string) $settings->get('merchant_account_id', ''));
		$cacheKey = trim((string) $settings->get('merchant_id', '')).'|'.(self::isTest($settings) ? 'test' : 'live');

		if (!isset(self::$accounts[$cacheKey])) {
			$response = self::graphql($settings, 'query { viewer { merchant { merchantAccounts { edges { node { id currencyCode isDefault status } } } } } }', array(), '');
			if ($response['status'] === 0 || $response['status'] >= 500 || in_array($response['status'], array(401, 403), true)) {
				self::logRefusal('the merchant accounts', $response);
				return false;
			}
			$edges = $response['body']['data']['viewer']['merchant']['merchantAccounts']['edges'] ?? null;
			if (!is_array($edges)) {
				self::logRefusal('the merchant accounts', $response);
			}
			self::$accounts[$cacheKey] = is_array($edges) ? array_map(function ($edge) { return (array) ($edge['node'] ?? array()); }, $edges) : array();
		}

		$accounts = self::$accounts[$cacheKey];
		$pick = function ($account) { return array('id' => (string) ($account['id'] ?? ''), 'currency' => strtoupper((string) ($account['currencyCode'] ?? ''))); };

		if ($configured !== '') {
			foreach ($accounts as $account) {
				if ((string) ($account['id'] ?? '') === $configured) {
					return $pick($account);
				}
			}
			return array('id' => $configured, 'currency' => '');
		}

		$active = array_filter($accounts, function ($account) { return strtoupper((string) ($account['status'] ?? 'ACTIVE')) === 'ACTIVE'; });
		usort($active, function ($a, $b) { return (int) !empty($b['isDefault']) - (int) !empty($a['isDefault']); });
		foreach ($active as $account) {
			if (strcasecmp((string) ($account['currencyCode'] ?? ''), (string) $currency) === 0) {
				return $pick($account);
			}
		}
		foreach ($active as $account) {
			if (!empty($account['isDefault'])) {
				return $pick($account);
			}
		}

		return array('id' => '', 'currency' => '');
	}

	/**
	 * The transactions of an attempt, newest first, found by its key.
	 *
	 * @return array[]|false
	 */
	protected function findTransactions($settings, $paymentId) {
		$response = self::graphql($settings, 'query Find($input: TransactionSearchInput!) { search { transactions(input: $input, first: 20) { edges { node { '.self::TRANSACTION_FIELDS.' createdAt } } } } }',
			array('input' => array('orderId' => array('is' => Commerce2PaymentService::getRequestKey($paymentId)))), '');
		$edges = $response['body']['data']['search']['transactions']['edges'] ?? null;
		if (!is_array($edges)) {
			self::logRefusal('the search for the payment '.(int) $paymentId, $response);
			return false;
		}
		$transactions = array_map(function ($edge) { return (array) ($edge['node'] ?? array()); }, $edges);
		usort($transactions, function ($a, $b) { return strcmp((string) ($b['createdAt'] ?? ''), (string) ($a['createdAt'] ?? '')); });
		return $transactions;
	}

	/**
	 * Voids a transaction that is not settled yet, refunds one that is.
	 *
	 * @return string|false The reversal's id
	 */
	protected function reverse($settings, $transactionId, $paymentId) {
		$response = self::graphql($settings, 'mutation Reverse($input: ReverseTransactionInput!) { reverseTransaction(input: $input) { reversal { ... on Transaction { id status } ... on Refund { id status } } } }',
			array('input' => array('transactionId' => self::graphqlId($transactionId))), Commerce2PaymentService::getRequestKey($paymentId, 'refund'));
		$reversal = $response['body']['data']['reverseTransaction']['reversal'] ?? null;
		if (!is_array($reversal) || empty($reversal['id'])) {
			self::logRefusal('to take back transaction '.$transactionId, $response);
			return false;
		}
		return (string) $reversal['id'];
	}

	/**
	 * A transaction as an outcome.
	 *
	 * @param array $txn With TRANSACTION_FIELDS
	 * @return Commerce2PaymentOutcome
	 */
	protected static function transactionOutcome(array $txn) {

		$status = (string) ($txn['status'] ?? '');
		$legacyId = (string) ($txn['legacyId'] ?? '');
		$raw = array('braintree' => array('id' => $legacyId, 'status' => $status, 'merchantAccountId' => (string) ($txn['merchantAccountId'] ?? '')));

		if (in_array($status, self::CHARGED, true)) {
			return Commerce2PaymentOutcome::paid($legacyId, (float) ($txn['amount']['value'] ?? 0), (string) ($txn['amount']['currencyCode'] ?? ''), $raw);
		}
		if (in_array($status, array('AUTHORIZED', 'AUTHORIZING'), true)) {
			return Commerce2PaymentOutcome::pending($legacyId, 'Braintree: '.$status, $raw);
		}
		if ($status === 'VOIDED') {
			$outcome = Commerce2PaymentOutcome::cancelled('voided at Braintree');
			$outcome->transactionId = $legacyId;
			$outcome->raw = $raw;
			return $outcome;
		}

		// Declined: the processor's code, or why Braintree's gateway refused it (3-D Secure, fraud rules, CVV)
		$code = 'card_declined';
		foreach ((array) ($txn['statusHistory'] ?? array()) as $event) {
			if (!empty($event['processorResponse']['legacyCode'])) {
				$raw['braintree']['processorCode'] = (string) $event['processorResponse']['legacyCode'];
				$raw['braintree']['processorText'] = (string) ($event['processorResponse']['message'] ?? '');
			}
			if (!empty($event['gatewayRejectionReason'])) {
				$raw['braintree']['rejection'] = (string) $event['gatewayRejectionReason'];
				$code = in_array($event['gatewayRejectionReason'], array('FRAUD', 'RISK_THRESHOLD'), true) ? 'fraudulent' : 'card_declined';
			}
		}
		if (in_array((string) ($raw['braintree']['processorCode'] ?? ''), array('2001', '2002', '2003'), true)) {
			$code = 'insufficient_funds';
		}
		elseif ((string) ($raw['braintree']['processorCode'] ?? '') === '2004') {
			$code = 'expired_card';
		}

		return Commerce2PaymentOutcome::declined(KText::_('COMMERCE2_PAYMENT_DECLINED_TITLE', 'The card was declined.'), $code, $legacyId, $raw);
	}

	/**
	 * The attempt a transaction belongs to: by the key it carries as its orderId, else by its id in the ledger (a payment of
	 * an AI agent, or one from before the key).
	 *
	 * @return object|null The cbx_payment row
	 */
	protected static function findAttempt($orderIdOfTransaction, $legacyId) {
		if (preg_match('/^cbx-pay-(\d+)(-[a-f0-9]+)?$/', $orderIdOfTransaction, $match)) {
			$attempt = self::getAttempt((int) $match[1]);
			if ($attempt && hash_equals(Commerce2PaymentService::getRequestKey((int) $attempt->id), $orderIdOfTransaction)) {
				return $attempt;
			}
			return null;
		}
		if ($legacyId === '') {
			return null;
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_payment` WHERE `provider_key` = :provider AND `transaction_id` IN (:legacy, :graphql) ORDER BY `id` DESC LIMIT 1",
			array('provider' => self::PROVIDER_KEY, 'legacy' => $legacyId, 'graphql' => self::graphqlId($legacyId)));
		return $db->loadObject() ?: null;
	}

	/** @return object|null Our ledger row */
	protected static function getAttempt($paymentId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_payment` WHERE `id` = :id AND `provider_key` = :provider", array('id' => (int) $paymentId, 'provider' => self::PROVIDER_KEY));
		return $db->loadObject() ?: null;
	}

	/** @return string A transaction's GraphQL id from its legacy id (the Control Panel's); a GraphQL id as it is */
	protected static function graphqlId($id) {
		$decoded = base64_decode(strtr((string) $id, '-_', '+/'), true);
		if ($decoded !== false && strpos($decoded, 'transaction_') === 0) {
			return (string) $id;
		}
		return rtrim(base64_encode('transaction_'.$id), '=');
	}

	/** What 3-D Secure sends to the bank about the buyer, so that fewer buyers are asked to prove it is them */
	protected static function getThreeDSecureData(Commerce2PaymentContext $ctx) {
		$billing = is_array($ctx->billing) ? $ctx->billing : array();
		$get = function ($key) use ($billing) { return trim((string) ($billing[$key] ?? '')); };
		$names = preg_split('/\s+/u', $get('recipient_name'), -1, PREG_SPLIT_NO_EMPTY) ?: array();
		$surname = (count($names) > 1) ? array_pop($names) : '';
		return array_filter(array(
			'email'          => $ctx->payerEmail ?: $get('email'),
			'billingAddress' => array_filter(array(
				'givenName'         => implode(' ', $names),
				'surname'           => $surname,
				'streetAddress'     => $get('line1'),
				'extendedAddress'   => $get('line2'),
				'locality'          => $get('city'),
				'postalCode'        => $get('postal_code'),
				'countryCodeAlpha2' => strtoupper($get('country_code')),
			), 'strlen'),
		));
	}

	/** @return string The buyer's reason why Braintree cannot take this order */
	protected static function currencyRefusal($currency) {
		return KText::sprintf('COMMERCE2_PAYMENT_BRAINTREE_CURRENCY', strtoupper((string) $currency));
	}

	/** @return string The page's language as the Drop-in names it */
	protected static function getLocale() {
		$known = array('ar_EG', 'cs_CZ', 'da_DK', 'de_DE', 'el_GR', 'en_AU', 'en_GB', 'en_IN', 'en_US', 'es_ES', 'es_XC', 'fi_FI', 'fr_CA', 'fr_FR', 'fr_XC', 'he_IL', 'hu_HU',
			'id_ID', 'it_IT', 'ja_JP', 'ko_KR', 'nl_NL', 'no_NO', 'pl_PL', 'pt_BR', 'pt_PT', 'ru_RU', 'sk_SK', 'sv_SE', 'th_TH', 'zh_CN', 'zh_HK', 'zh_TW', 'zh_XC');
		$locale = str_replace('-', '_', (string) KText::getLanguageTag());
		if ($locale === 'nb_NO') {
			$locale = 'no_NO';
		}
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
		KLog::log('Braintree refused '.$what.': '.(string) ($response['body']['errors'][0]['message'] ?? ($response['error'] ?: 'HTTP '.$response['status'])), 'error');
	}

	/** The provider row's test mode, for graphql() */
	protected static function useTestMode($settings, $testMode) {
		$settings->set('__test_mode', $testMode ? '1' : '0');
	}

	// ================================================================================================
	// AI agents' delegated payments
	// ================================================================================================

	public function getDelegatedCredentialTypes($settings) {
		if (!$this->isConfigured($settings)) {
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
		return array('psp' => 'braintree', 'merchant_id' => $merchantId, 'environment' => self::isTest($settings) ? 'test' : 'production');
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

		// The currency first: a charge in the account's own would be refused by the shop after the money moved
		$account = $this->getMerchantAccount($ctx->settings, $ctx->currency);
		if ($account === false) {
			return Commerce2PaymentOutcome::declined('Braintree could not be reached.', 'processing_error');
		}
		if ($account['currency'] !== '' && strcasecmp($account['currency'], (string) $ctx->currency) !== 0) {
			return Commerce2PaymentOutcome::declined('The Braintree merchant account takes '.$account['currency'].', the order is in '.$ctx->currency.'.', 'currency_not_supported');
		}

		$response = self::graphql($ctx->settings, 'mutation Charge($input: ChargePaymentMethodInput!) { chargePaymentMethod(input: $input) { transaction { id status amount { value currencyCode } } } }', array('input' => array(
			'paymentMethodId' => $nonce,
			'transaction'     => array_filter(array('amount' => self::major($ctx->amount, $ctx->currency), 'orderId' => (string) $ctx->orderNumber, 'merchantAccountId' => $account['id']), 'strlen'),
		)), Commerce2PaymentService::getRequestKey($ctx->paymentId));

		if ($response['status'] === 0) {
			return Commerce2PaymentOutcome::declined('Braintree could not be reached: '.$response['error'], 'processing_error');
		}

		$txn = $response['body']['data']['chargePaymentMethod']['transaction'] ?? null;
		$status = is_array($txn) ? (string) ($txn['status'] ?? '') : '';
		$raw = is_array($txn) ? array('id' => $txn['id'] ?? null, 'status' => $status) : array();

		if (in_array($status, self::CHARGED, true)) {
			$currency = (string) ($txn['amount']['currencyCode'] ?? $ctx->currency);
			if (strcasecmp($currency, (string) $ctx->currency) !== 0) {
				$this->reverse($ctx->settings, (string) $txn['id'], $ctx->paymentId);
				return Commerce2PaymentOutcome::declined('Braintree charged in '.$currency.', the order is in '.$ctx->currency.'. Voided.', 'currency_not_supported', (string) $txn['id'], $raw);
			}
			return Commerce2PaymentOutcome::paid((string) $txn['id'], (float) ($txn['amount']['value'] ?? $ctx->amount), $currency, $raw);
		}

		$message = (string) ($response['body']['errors'][0]['message'] ?? ($status !== '' ? 'Braintree: '.$status : 'Braintree answered HTTP '.$response['status']));
		$code = ($status === 'GATEWAY_REJECTED') ? 'fraudulent' : (($status === 'PROCESSOR_DECLINED') ? 'card_declined' : 'invalid_token');
		return Commerce2PaymentOutcome::declined($message, $code, is_array($txn) ? (string) ($txn['id'] ?? '') : null, $raw);
	}

	public function refundDelegatedPayment($payment, $settings) {
		// reverseTransaction voids what is not settled yet and refunds what is.
		$reversal = $this->reverse($settings, (string) $payment->transaction_id, (int) $payment->id);
		if ($reversal !== false) {
			return Commerce2PaymentOutcome::refunded((string) $payment->transaction_id, array('reversal' => $reversal));
		}
		return Commerce2PaymentOutcome::failed('Braintree refused the refund.');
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
		$url = self::isTest($settings) ? 'https://payments.sandbox.braintree-api.com/graphql' : 'https://payments.braintree-api.com/graphql';
		$response = Commerce2DelegatedHttp::request('POST', $url, array(
			'Authorization: Basic '.base64_encode(trim((string) $settings->get('public_key', '')).':'.trim((string) $settings->get('private_key', ''))),
			'Braintree-Version: '.self::GRAPHQL_VERSION,
			'Content-Type: application/json',
		), json_encode(array('query' => $query, 'variables' => $variables ?: new stdClass()), JSON_UNESCAPED_SLASHES));
		$response['body'] = is_array($response['body']) ? $response['body'] : array();
		return $response;
	}

}
