<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderAuthorizenet - Authorize.net: customers pay by card on the shop's own payment page (Accept.js) or on
 * Authorize.net's payment form (Accept Hosted), and AI agents pay with delegated credentials.
 *
 * CHECKOUT (the setting `checkout`, off for rows from before it existed - they were agent-only). The setting `input_mode`
 * picks how: `embedded` (the default) or `hosted`. A row from before the setting without a Public Client Key stays hosted
 * (inputMode()).
 *
 * ON THE PAYMENT PAGE (embedded, Accept.js)
 *   1. startPayment() refuses an order in another currency than the account's, as below, and hands the page the API Login
 *      ID, the Public Client Key and Accept.js's address. Nothing exists at Authorize.net yet.
 *   2. The page (views/commerce2payment/tmpl/authorizenetcard.php, configbox/payments/authorizenetaccept) shows the card
 *      fields; Pay hands them to Accept.js, which sends them straight to Authorize.net and gives back a payment nonce
 *      (opaqueData, good for 15 minutes). The card never reaches the shop's server. The nonce goes to /confirm with the
 *      billing postcode typed next to the card.
 *   3. confirmPayment() first looks for a transaction of the attempt (an earlier Pay whose answer was lost), then charges
 *      the nonce: createTransactionRequest, authCaptureTransaction for the frozen amount, with the same invoice number as
 *      the hosted form's (invoiceOf()), so that /status, the webhooks and the daily tidying find it the same way.
 *      Approved is paid, declined says why on the page, held for review waits. Accept.js has no 3-D Secure.
 *
 * ON AUTHORIZE.NET'S FORM (hosted, Accept Hosted)
 *   1. startPayment() refuses, before anything is charged, an order in another currency than the account's (an
 *      Authorize.net account has exactly one; the setting "Currency", else getMerchantDetails). It asks for a form token
 *      (getHostedPaymentPageRequest): the amount, the invoice number of the attempt (invoiceOf(): the ledger row and a
 *      key only this store can make), the billing address to start with, Continue and Cancel. The payment page
 *      (views/commerce2payment/tmpl/authorizenet.php, configbox/payments/authorizenethosted) posts the token to
 *      Authorize.net's form - a token is good for 15 minutes, and Pay on the page asks for a new one (confirmPayment()).
 *   2. Authorize.net's Continue and Cancel are plain GETs without anything about the payment. Continue leads to the
 *      return address; what happened is never read from the browser: the transaction is found by its invoice number
 *      (the unsettled list, for the daily tidying also the settled batches) and read with getTransactionDetails. Cancel
 *      is the checkout's cancel link (withdrawPayment()).
 *   3. Webhooks (net.authorize.payment.*) are signed: X-ANET-Signature = "sha512=" + HMAC-SHA512 of the raw body, keyed
 *      with the Signature Key, compared in constant time; a failed one is answered with 400. A webhook only says that
 *      something happened: the transaction is read with getTransactionDetails.
 *   A transaction for an attempt that was taken back (another window ordered, the customer cancelled), or over another
 *   amount, is voided. Held for review (Fraud Detection Suite) stays pending until the store decides.
 *
 * AI AGENTS (Commerce2DelegatedPaymentProvider)
 *   Google Pay      createTransactionRequest, payment.opaqueData {dataDescriptor COMMON.GOOGLE.INAPP.PAYMENT,
 *                   dataValue: base64 of the token}; handler gateway "authorizenet", gatewayMerchantId = the
 *                   payment gateway ID.
 *   Network token   payment.creditCard {cardNumber: the token, expirationDate, isPaymentToken: true, cryptogram,
 *                   tokenRequestorId, tokenRequestorEci where the credential has them} - where the provider enabled it.
 *   No 3-D Secure in the API (an issuer that wants it declines). Held for review is pending, settled by retrieveDelegated()
 *   and the webhooks. Refund: refundTransaction (settled transactions, with the card's last four digits as Authorize.net
 *   holds them), else voidTransaction. Element order matters - the JSON API validates against the XML schema's sequences.
 *
 * Answers start with a byte order mark.
 *
 * Events: onCbxAuthorizenetTransactionRequest(&$request, $ctx) before the charge of a payment nonce (on the payment page);
 * onCbxAuthorizenetHostedPageRequest(&$request, $ctx) before getHostedPaymentPageRequest;
 * onCbxAuthorizenetNotification($eventType, $event, $orderId) after a verified webhook. The page's script fires
 * cbx:authorizenet-card (on the payment page) and cbx:authorizenet-form (hosted).
 *
 * @see docs/admin-guide/commerce/set-up-authorizenet.md
 * @see https://developer.authorize.net/api/reference/features/acceptjs.html
 * @see https://developer.authorize.net/api/reference/features/accept-hosted.html
 */
class Commerce2ProviderAuthorizenet extends Commerce2DelegatedProviderBase {

	const PROVIDER_KEY = 'authorizenet';

	/** Accept.js, which turns the card into a payment nonce in the browser */
	const ACCEPT_JS_TEST = 'https://jstest.authorize.net/v1/Accept.js';
	const ACCEPT_JS_LIVE = 'https://js.authorize.net/v1/Accept.js';

	/** How often the customer's waiting page may make the shop ask Authorize.net, in seconds */
	const ASK_EVERY = 5;

	/** Transaction statuses where the money is taken */
	const PAID = array('capturedPendingSettlement', 'settledSuccessfully');

	/** Transaction statuses where nothing was taken and nothing will be */
	const FAILED = array('declined', 'expired', 'generalError', 'failedReview', 'communicationError', 'settlementError', 'couldNotVoid', 'returnedItem');

	/** Unsettled transactions read per page, and pages read at most */
	const LIST_PAGE = 100;
	const LIST_PAGES = 3;

	/** Authorize.net's error codes, as the decline codes of Commerce2PaymentOutcome */
	const DECLINE_CODES = array('2' => 'card_declined', '3' => 'card_declined', '4' => 'card_declined', '5' => 'invalid_amount', '6' => 'invalid_card',
		'7' => 'expired_card', '8' => 'expired_card', '11' => 'duplicate_transaction', '27' => 'card_declined', '39' => 'currency_not_supported',
		'44' => 'incorrect_cvc', '45' => 'card_declined', '65' => 'incorrect_cvc', '153' => 'invalid_token', '250' => 'fraudulent', '251' => 'fraudulent', '254' => 'fraudulent');

	/** @var array[] login id => getMerchantDetails' currencies, read once per request */
	protected static $accountCurrencies = array();

	public function getKey() {
		return self::PROVIDER_KEY;
	}

	public function getTitle() {
		return KText::_('COMMERCE2_PAYMENT_AUTHORIZENET_TITLE', 'Authorize.net');
	}

	protected function getFields() {
		return array(
			'checkout'        => array('label' => array('COMMERCE2_PAYMENT_AUTHORIZENET_CHECKOUT', 'Offer Authorize.net in the checkout'), 'type' => 'select', 'default' => '0',
				'choices' => array('1' => KText::_('Yes'), '0' => KText::_('COMMERCE2_PAYMENT_MOLLIE_CHECKOUT_NO', 'No, AI agents only')),
				'help' => array('COMMERCE2_PAYMENT_AUTHORIZENET_CHECKOUT_OFFER_HELP', 'Customers pay by card in the checkout. Check the title above: it is the name customers read in the checkout.')),
			'input_mode'      => array('label' => array('COMMERCE2_PAYMENT_AUTHORIZENET_INPUT_MODE', 'Where customers enter their card'), 'type' => 'select', 'default' => 'embedded',
				'choices' => array(
					'embedded' => KText::_('COMMERCE2_PAYMENT_AUTHORIZENET_MODE_EMBEDDED', 'On your payment page (Accept.js)'),
					'hosted'   => KText::_('COMMERCE2_PAYMENT_AUTHORIZENET_MODE_HOSTED', 'On Authorize.net\'s payment form'),
				),
				'help' => array('COMMERCE2_PAYMENT_AUTHORIZENET_INPUT_MODE_HELP', 'On your payment page the customer stays in your shop: the card goes from the browser straight to Authorize.net, never to your server. It needs the public client key below. On Authorize.net\'s form the customer leaves the shop to pay and comes back.')),
			'client_key'      => array('label' => array('COMMERCE2_PAYMENT_AUTHORIZENET_CLIENT_KEY', 'Public client key'),
				'help' => array('COMMERCE2_PAYMENT_AUTHORIZENET_CLIENT_KEY_HELP', 'Needed for payments on your payment page. In the Merchant Interface under Account, Settings, Security Settings, Manage Public Client Key. It is meant for the browser and not secret.')),
			'api_login_id'    => array('label' => array('AGENTPAY_FIELD_API_LOGIN_ID', 'API login ID'), 'required' => true),
			'transaction_key' => array('secret' => true, 'label' => array('AGENTPAY_FIELD_TRANSACTION_KEY', 'Transaction key'), 'required' => true),
			'signature_key'   => array('secret' => true, 'label' => array('COMMERCE2_PAYMENT_AUTHORIZENET_SIGNATURE_KEY', 'Signature key'),
				'help' => array('COMMERCE2_PAYMENT_AUTHORIZENET_SIGNATURE_KEY_HELP', 'Needed for webhooks. In the Merchant Interface under Account, Settings, API Credentials & Keys: New Signature Key.')),
			'currency'        => array('label' => array('COMMERCE2_PAYMENT_AUTHORIZENET_CURRENCY_FIELD', 'Currency'),
				'help' => array('COMMERCE2_PAYMENT_AUTHORIZENET_CURRENCY_HELP', 'The one currency of your Authorize.net account, e.g. USD. Orders in other currencies are not offered Authorize.net. Empty: Authorize.net is asked.')),
			'gateway_id'      => array('label' => array('AGENTPAY_FIELD_GATEWAY_ID', 'Payment gateway ID'), 'help' => array('AGENTPAY_FIELD_ANET_GATEWAY_HELP', 'Needed for Google Pay (Account > Digital Payment Solutions).')),
			'network_tokens'  => array('label' => array('AGENTPAY_FIELD_NETWORK_TOKENS', 'Card network agent tokens'), 'type' => 'select', 'default' => '0',
				'choices' => array('0' => KText::_('AGENTPAY_NO', 'Not enabled'), '1' => KText::_('AGENTPAY_ENABLED_AT_PSP', 'Enabled for this account by the provider')),
				'help' => array('AGENTPAY_FIELD_NETWORK_TOKENS_HELP', 'Charging network tokens with their cryptogram must be enabled by the provider for your account.')),
		);
	}

	protected function getSettingsHint() {
		return KText::_('COMMERCE2_PAYMENT_AUTHORIZENET_HINT_EMBEDDED', 'Customers pay by card on your payment page (Accept.js), or on Authorize.net\'s payment form if you choose so below. AI agents pay with Google Pay. Test mode uses the Authorize.net sandbox and needs the sandbox account\'s keys.');
	}

	protected function renderSettingsFooter($settings) {
		$id = 'ps_'.$this->getKey().'_webhook_url';
		return '<div class="cb-field property-type-string property-name-webhook_url">'
			.'<div class="property-label"><label for="'.$id.'">'.hsc(KText::_('COMMERCE2_PAYMENT_AUTHORIZENET_WEBHOOK_URL', 'Webhook URL')).'</label></div>'
			.'<div class="property-body"><input class="form-control" type="text" id="'.$id.'" readonly value="'.hsc(self::getWebhookUrl()).'" />'
			.'<div class="form-text">'.hsc(KText::_('COMMERCE2_PAYMENT_AUTHORIZENET_WEBHOOK_URL_HELP', 'In the Merchant Interface under Account, Webhooks, add this address with the payment events: authorization and capture, void, refund, and fraud held, approved and declined. A payment then reaches the shop even when the customer closes the browser.')).'</div>'
			.'</div></div>';
	}

	/**
	 * A new method is for the checkout, on the payment page; one from before the settings existed says No, and keeps
	 * Authorize.net's form unless it has a Public Client Key, until somebody changes them.
	 */
	public function renderSettings($settings) {
		$secretState = (array) $settings->get('__secret_state', array());
		$isNew = (($secretState['transaction_key'] ?? null) === null);
		if ($isNew && (string) $settings->get('checkout', '') === '') {
			$settings->set('checkout', '1');
		}
		if ((string) $settings->get('input_mode', '') === '') {
			$settings->set('input_mode', $isNew ? 'embedded' : $this->inputMode($settings));
		}
		return parent::renderSettings($settings);
	}

	/**
	 * Where the customer enters the card: `embedded` on the shop's payment page (Accept.js), `hosted` on Authorize.net's
	 * form. A row from before the setting (none stored) is embedded only where it has a Public Client Key.
	 *
	 * @param object $settings
	 * @return string embedded|hosted
	 */
	public function inputMode($settings) {
		$mode = (string) $settings->get('input_mode', '');
		if ($mode === 'hosted' || ($mode === '' && trim((string) $settings->get('client_key', '')) === '')) {
			return 'hosted';
		}
		return 'embedded';
	}

	/**
	 * The address Authorize.net's webhooks go to. Authorize.net refuses any address with a query string, so it is the shared
	 * webhook's path form without provider_key; the shop recognises the message by its signature header (recognizesWebhook()).
	 * Joomla's SEF form carries the site's .html suffix.
	 *
	 * @return string
	 */
	public static function getWebhookUrl() {
		return ConfigboxPaymentUrls::publicWebhookUrl(self::taskPath('webhook'));
	}

	/**
	 * The commerce2payment controller's task as a path, without a query string. By name: Joomla's SEF form carries the
	 * site's .html suffix, and the merchant accounts have the address with it.
	 *
	 * @param string $task
	 * @return string
	 */
	protected static function taskPath($task) {
		return ConfigboxPaymentUrls::siteBase().'/cbx-api/commerce2payment/'.$task.((KenedoPlatform::getName() == 'joomla') ? '.html' : '');
	}

	/**
	 * An address of the shop the way Authorize.net can keep it: its payment form cuts the return and cancel addresses
	 * at the first "&" (and then fails to load). So the address's query travels base64url-encoded in the one parameter
	 * of the controller's relay task, which sends the customer on.
	 *
	 * @param string $url An address of the commerce2payment controller, with its query
	 * @param array $add Parameters to add
	 * @return string
	 */
	protected function relayUrl($url, array $add = array()) {
		$params = array();
		parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $params);
		$params = array_merge(array('option' => 'com_configbox'), $params, $add);
		return self::taskPath('relay').'?to='.rtrim(strtr(base64_encode(http_build_query($params)), '+/', '-_'), '=');
	}

	/** A message with Authorize.net's signature header and event shape, to the webhook address without provider_key */
	public function recognizesWebhook(Commerce2PaymentCallback $req) {
		return (string) $req->header('X-ANET-Signature', '') !== '' && strpos((string) $req->rawBody, '"net.authorize.') !== false;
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

	/** Static contract answer; the store's choice is inputMode($settings) */
	public function getInputMode() {
		return 'embedded';
	}

	public function supportsWebhook() {
		return true;
	}

	public function isTestMode($settings) {
		return (string) $settings->get('__test_mode', '') === '1';
	}

	/** The daily tidying asks Authorize.net about payments nobody heard of: no job of the store's server is needed */
	public function needsScheduledCheck($settings) {
		return false;
	}

	public function getClientAssets($settings) {
		if ($this->inputMode($settings) === 'embedded') {
			return array('config' => array(
				'part'   => 'authorizenetcard',
				'module' => 'configbox/payments/authorizenetaccept',
			));
		}
		return array('config' => array(
			'part'   => 'authorizenet',
			'module' => 'configbox/payments/authorizenethosted',
		));
	}

	/**
	 * @param object $settings
	 * @return string[] The setting "Currency", upper case; none for all (the account is asked when a payment starts)
	 */
	public function getCurrencies($settings) {
		$code = strtoupper(trim((string) $settings->get('currency', '')));
		return preg_match('/^[A-Z]{3}$/', $code) ? array($code) : array();
	}

	/**
	 * @param object $settings
	 * @param string $currency
	 * @return bool|null The account takes the currency; null where Authorize.net could not be asked
	 */
	protected function takesCurrency($settings, $currency) {
		$currencies = $this->getCurrencies($settings);
		if (!$currencies) {
			$currencies = $this->getAccountCurrencies($settings);
			if ($currencies === null) {
				return null;
			}
		}
		return !$currencies || in_array(strtoupper((string) $currency), $currencies, true);
	}

	/**
	 * @param object $settings
	 * @return string[]|null The account's currencies (getMerchantDetails), null without an answer
	 */
	protected function getAccountCurrencies($settings) {
		$cacheKey = (self::isTest($settings) ? 'test:' : 'live:').trim((string) $settings->get('api_login_id', ''));
		if (!isset(self::$accountCurrencies[$cacheKey])) {
			$response = self::api($settings, 'getMerchantDetailsRequest', array());
			if (!self::resultOk($response)) {
				self::logRefusal('the account details', $response);
				return null;
			}
			self::$accountCurrencies[$cacheKey] = array_map('strtoupper', (array) ($response['body']['currencies'] ?? array()));
		}
		return self::$accountCurrencies[$cacheKey];
	}

	/** @return string What the customer or the agent reads for an order in a currency the account does not take */
	protected static function currencyRefusal($currency) {
		return KText::sprintf('COMMERCE2_PAYMENT_AUTHORIZENET_CURRENCY', strtoupper((string) $currency));
	}

	public function getPaymentNote($settings) {
		if ($this->isAgentOnly($settings)) {
			return '';
		}
		return ($this->inputMode($settings) === 'embedded')
			? KText::_('COMMERCE2_PAYMENT_AUTHORIZENET_NOTE_EMBEDDED', 'You pay by card on this page; your card details go straight to Authorize.net.')
			: KText::_('COMMERCE2_PAYMENT_AUTHORIZENET_NOTE', 'You pay on Authorize.net\'s secure payment form.');
	}

	/**
	 * On the payment page: what Accept.js needs. On Authorize.net's form: the form token; the payment page posts it there.
	 * Nothing is charged before the customer presses Pay.
	 */
	public function startPayment(Commerce2PaymentContext $ctx) {

		if ($this->isAgentOnly($ctx->settings)) {
			return parent::startPayment($ctx);
		}

		self::useTestMode($ctx->settings, $ctx->testMode);

		if (!$this->isConfigured($ctx->settings)) {
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_PROVIDER_UNAVAILABLE'));
		}
		$takes = $this->takesCurrency($ctx->settings, $ctx->currency);
		if ($takes === null) {
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}
		if ($takes === false) {
			KLog::log('Authorize.net: order '.$ctx->orderId.' is in '.$ctx->currency.', the account is not. No payment.', 'error');
			return Commerce2PaymentResult::failed(self::currencyRefusal($ctx->currency));
		}

		if ($this->inputMode($ctx->settings) === 'embedded') {
			$clientKey = trim((string) $ctx->settings->get('client_key', ''));
			if ($clientKey === '') {
				KLog::log('Authorize.net: payments on the payment page need the Public Client Key (payment method settings). No payment for order '.$ctx->orderId.'.', 'error');
				return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_PROVIDER_UNAVAILABLE'));
			}
			return Commerce2PaymentResult::embedded(array(
				'flow'       => 'form',
				'step'       => 'accept',
				'testMode'   => (bool) $ctx->testMode,
				'sdk'        => self::isTest($ctx->settings) ? self::ACCEPT_JS_TEST : self::ACCEPT_JS_LIVE,
				'apiLoginId' => trim((string) $ctx->settings->get('api_login_id', '')),
				'clientKey'  => $clientKey,
				// The card's postcode starts with the order's billing postcode
				'postalCode' => mb_substr(trim((string) ($ctx->billing['postal_code'] ?? '')), 0, 20),
			));
		}

		$page = $this->requestPage($ctx);
		if ($page === null) {
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}

		return Commerce2PaymentResult::embedded(array('flow' => 'form', 'testMode' => (bool) $ctx->testMode) + $page);
	}

	/**
	 * Pay on the payment page. With Accept.js: the payment nonce is charged (chargeNonce()). With Authorize.net's form,
	 * again (back from the form with the browser's button, or the token is old): a new form token. Paid meanwhile: the
	 * payment.
	 */
	public function confirmPayment(Commerce2PaymentContext $ctx, $client) {

		self::useTestMode($ctx->settings, $ctx->testMode);

		$attempt = self::getAttempt('p.`id` = :id', (int) $ctx->paymentId);
		if (!$attempt) {
			return Commerce2PaymentOutcome::declined('no payment to confirm', 'processing_error');
		}
		if ($attempt->status === 'paid') {
			return Commerce2PaymentOutcome::paid($attempt->transaction_id, (float) $attempt->amount, (string) $attempt->currency, $attempt->raw);
		}

		if ((string) ($attempt->raw['clientPayload']['step'] ?? '') === 'accept') {
			return $this->chargeNonce($ctx, $attempt, (array) $client);
		}

		$found = $this->findTransaction($ctx->settings, $attempt, false);
		if (is_array($found)) {
			$outcome = $this->transactionOutcome($attempt, $found, $ctx->settings);
			if ($outcome->status !== 'failed') {
				return $outcome;
			}
		}

		$page = $this->requestPage($ctx);
		if ($page === null) {
			return Commerce2PaymentOutcome::declined(KText::_('COMMERCE2_PAYMENT_START_FAILED'), 'processing_error');
		}

		$raw = $attempt->raw;
		$raw['clientPayload'] = array_merge((array) ($raw['clientPayload'] ?? array()), $page);
		$outcome = Commerce2PaymentOutcome::pending(null, 'Authorize.net: a new form token', $raw);
		$outcome->clientPayload = $raw['clientPayload'];
		return $outcome;
	}

	/**
	 * Charges the payment nonce Accept.js made of the card, once: an earlier Pay of the attempt whose answer was lost is
	 * found by its invoice number first, and counts instead.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @param object $attempt getAttempt()
	 * @param array  $client  token: the nonce (opaqueData.dataValue); data: JSON {zip}
	 * @return Commerce2PaymentOutcome
	 */
	protected function chargeNonce(Commerce2PaymentContext $ctx, $attempt, array $client) {

		$nonce = (string) ($client['token'] ?? '');
		if ($nonce === '' || strlen($nonce) > 8192 || !preg_match('#^[A-Za-z0-9+/=_\-]+$#', $nonce)) {
			return Commerce2PaymentOutcome::declined(KText::_('COMMERCE2_PAYMENT_DECLINED_TITLE', 'The card was declined.'), 'invalid_token');
		}
		$data = json_decode((string) ($client['data'] ?? ''), true);
		$zip = is_array($data) ? mb_substr(trim((string) ($data['zip'] ?? '')), 0, 20) : '';

		$found = $this->findTransaction($ctx->settings, $attempt, false);
		if (is_array($found)) {
			$outcome = $this->transactionOutcome($attempt, $found, $ctx->settings);
			if ($outcome->status === 'paid' || $outcome->status === 'pending') {
				return $outcome;
			}
		}

		$takes = $this->takesCurrency($ctx->settings, $ctx->currency);
		if ($takes === null) {
			return Commerce2PaymentOutcome::declined('Authorize.net could not be reached.', 'processing_error');
		}
		if ($takes === false) {
			return Commerce2PaymentOutcome::declined(self::currencyRefusal($ctx->currency), 'currency_not_supported');
		}

		$request = $this->buildTransactionRequest($ctx, $nonce, $zip);
		KenedoObserver::triggerEvent('onCbxAuthorizenetTransactionRequest', array(&$request, $ctx));

		$response = self::call($ctx->settings, $request);
		$txn = (array) ($response['body']['transactionResponse'] ?? array());
		$responseCode = (string) ($txn['responseCode'] ?? '');

		// No answer: the charge may have gone through. The page waits; /status finds it by its invoice number.
		if ($responseCode === '' && ($response['status'] === 0 || $response['status'] >= 500)) {
			KLog::log('Authorize.net: no answer to the charge of order '.$ctx->orderId.' ('.($response['error'] ?: 'HTTP '.$response['status']).'). The payment is asked for again.', 'error');
			return Commerce2PaymentOutcome::pending(null, 'Authorize.net did not answer');
		}

		$transId = (string) ($txn['transId'] ?? '');
		$transId = ($transId === '0') ? '' : $transId;
		$raw = $attempt->raw;
		$raw['authorizenet'] = array_merge((array) ($raw['authorizenet'] ?? array()), array(
			'transId'       => $transId,
			'responseCode'  => $responseCode,
			'accountNumber' => (string) ($txn['accountNumber'] ?? ''),
			'accountType'   => (string) ($txn['accountType'] ?? ''),
		));

		if ($responseCode === '1') {
			return Commerce2PaymentOutcome::paid($transId, (float) $ctx->amount, strtoupper((string) $ctx->currency), $raw);
		}
		if ($responseCode === '4') {
			// Held for review (Fraud Detection Suite): the store decides, the webhooks and /status follow it
			return Commerce2PaymentOutcome::pending($transId ?: null, 'Authorize.net: held for review', $raw);
		}

		$error = $txn['errors'][0] ?? ($response['body']['messages']['message'][0] ?? array());
		$code = (string) ($error['errorCode'] ?? ($error['code'] ?? ''));
		$text = (string) ($error['errorText'] ?? ($error['text'] ?? 'declined'));
		$raw['authorizenet']['error'] = $code;

		// The same charge within the duplicate window: the first one's state counts
		if ($code === '11' && $transId !== '') {
			$details = self::transactionDetails($ctx->settings, $transId);
			if (is_array($details)) {
				return $this->transactionOutcome($attempt, $details, $ctx->settings);
			}
		}

		// The store's keys or the nonce are at fault, not the card: E00007 (authentication), E00114 (an invalid nonce)
		if ($responseCode === '' || in_array($code, array('E00007', 'E00114', 'E00003'), true)) {
			KLog::log('Authorize.net refused the charge of order '.$ctx->orderId.': '.self::errorOf($response), 'error');
			return Commerce2PaymentOutcome::declined(self::errorOf($response), ($code === 'E00114') ? 'invalid_token' : 'processing_error', $transId ?: null, $raw);
		}

		KLog::log('Authorize.net declined the charge of order '.$ctx->orderId.': '.$code.' '.$text, 'payment');
		$declineCode = self::DECLINE_CODES[$code] ?? 'card_declined';
		return Commerce2PaymentOutcome::declined('Authorize.net: '.$text, ($declineCode === 'duplicate_transaction') ? 'card_declined' : $declineCode, $transId ?: null, $raw);
	}

	/**
	 * The charge of a payment nonce, in the order of the XML schema's sequence. A store changes it with
	 * onCbxAuthorizenetTransactionRequest(&$request, $ctx); keep amount, payment and order.invoiceNumber.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @param string $nonce opaqueData.dataValue
	 * @param string $zip   The postcode typed next to the card
	 * @return array {refId, transactionRequest}
	 */
	protected function buildTransactionRequest(Commerce2PaymentContext $ctx, $nonce, $zip) {

		$transaction = array(
			'transactionType' => 'authCaptureTransaction',
			'amount'          => self::major($ctx->amount, $ctx->currency),
			'payment'         => array('opaqueData' => array('dataDescriptor' => 'COMMON.ACCEPT.INAPP.PAYMENT', 'dataValue' => $nonce)),
			'order'           => array('invoiceNumber' => self::invoiceOf($ctx->paymentId), 'description' => mb_substr($this->getDescription($ctx), 0, 255)),
		);
		$email = trim((string) ($ctx->payerEmail ?: ($ctx->billing['email'] ?? '')));
		if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$transaction['customer'] = array('email' => mb_substr($email, 0, 255));
		}
		$billing = is_array($ctx->billing) ? $ctx->billing : array();
		if ($zip !== '') {
			// The card's own postcode, for the address check
			$billing['postal_code'] = $zip;
		}
		$billTo = self::billTo($billing);
		if ($billTo) {
			$transaction['billTo'] = $billTo;
		}
		$ip = (string) KRequest::getServer('REMOTE_ADDR', '');
		if (filter_var($ip, FILTER_VALIDATE_IP)) {
			$transaction['customerIP'] = $ip;
		}
		// A second Pay with the same card within a minute answers with the first one (error 11)
		$transaction['transactionSettings'] = array('setting' => array(array('settingName' => 'duplicateWindow', 'settingValue' => '60')));

		return array('refId' => (string) (int) $ctx->paymentId, 'transactionRequest' => $transaction);
	}

	/**
	 * Asks Authorize.net for a form token.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @return array|null {step: redirect, action, fields: {token}, issuedAt}; null where Authorize.net refused
	 */
	protected function requestPage(Commerce2PaymentContext $ctx) {

		$request = $this->buildHostedPageRequest($ctx);
		KenedoObserver::triggerEvent('onCbxAuthorizenetHostedPageRequest', array(&$request, $ctx));

		$response = self::api($ctx->settings, 'getHostedPaymentPageRequest', $request);
		$token = (string) ($response['body']['token'] ?? '');
		if (!self::resultOk($response) || $token === '') {
			self::logRefusal('the payment form of order '.$ctx->orderId, $response);
			return null;
		}

		return array(
			'step'     => 'redirect',
			'action'   => self::isTest($ctx->settings) ? 'https://test.authorize.net/payment/payment' : 'https://accept.authorize.net/payment/payment',
			'fields'   => array('token' => $token),
			'issuedAt' => time(),
		);
	}

	/**
	 * The body of getHostedPaymentPageRequest. A store changes it with onCbxAuthorizenetHostedPageRequest(&$request, $ctx).
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @return array
	 */
	protected function buildHostedPageRequest(Commerce2PaymentContext $ctx) {

		$invoice = self::invoiceOf($ctx->paymentId);
		$returnUrl = $this->relayUrl($ctx->returnUrl, array('payment_id' => (int) $ctx->paymentId, 'anet_invoice' => $invoice));

		$transaction = array(
			'transactionType' => 'authCaptureTransaction',
			'amount'          => self::major($ctx->amount, $ctx->currency),
			'order'           => array('invoiceNumber' => $invoice, 'description' => mb_substr($this->getDescription($ctx), 0, 255)),
		);
		$email = trim((string) ($ctx->payerEmail ?: ($ctx->billing['email'] ?? '')));
		if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$transaction['customer'] = array('email' => mb_substr($email, 0, 255));
		}
		$billTo = self::billTo($ctx->billing);
		if ($billTo) {
			$transaction['billTo'] = $billTo;
		}

		$setting = function ($name, array $value) {
			return array('settingName' => $name, 'settingValue' => json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
		};

		return array(
			'transactionRequest'    => $transaction,
			'hostedPaymentSettings' => array('setting' => array(
				// The form shows its receipt in any case; Continue leads back. Neither link carries anything about the payment.
				$setting('hostedPaymentReturnOptions', array(
					'showReceipt'   => true,
					'url'           => $returnUrl,
					'urlText'       => KText::_('COMMERCE2_PAYMENT_AUTHORIZENET_CONTINUE', 'Back to the shop'),
					'cancelUrl'     => $this->relayUrl($ctx->cancelUrl),
					'cancelUrlText' => KText::_('COMMERCE2_PAYMENT_AUTHORIZENET_CANCEL', 'Cancel'),
				)),
				$setting('hostedPaymentButtonOptions', array('text' => KText::_('COMMERCE2_PAYMENT_AUTHORIZENET_PAY', 'Pay'))),
				$setting('hostedPaymentOrderOptions', array('show' => true)),
				$setting('hostedPaymentPaymentOptions', array('cardCodeRequired' => true, 'showCreditCard' => true, 'showBankAccount' => false)),
				$setting('hostedPaymentBillingAddressOptions', array('show' => true, 'required' => false)),
				$setting('hostedPaymentShippingAddressOptions', array('show' => false, 'required' => false)),
			)),
		);
	}

	/**
	 * The billing address the form starts with, as Authorize.net names it.
	 *
	 * @param array|null $billing The order's billing snapshot
	 * @return array
	 */
	protected static function billTo($billing) {
		$billing = is_array($billing) ? $billing : array();
		$get = function ($key, $length) use ($billing) { return mb_substr(trim((string) ($billing[$key] ?? '')), 0, $length); };
		$names = preg_split('/\s+/u', $get('recipient_name', 101) ?: $get('recipient', 101), -1, PREG_SPLIT_NO_EMPTY) ?: array();
		$lastName = (count($names) > 1) ? array_pop($names) : '';
		return array_filter(array(
			'firstName' => mb_substr(implode(' ', $names), 0, 50),
			'lastName'  => mb_substr($lastName, 0, 50),
			'company'   => $get('company', 50),
			'address'   => mb_substr(trim($get('line1', 60).' '.$get('line2', 60)), 0, 60),
			'city'      => $get('city', 40),
			'state'     => $get('state', 40),
			'zip'       => $get('postal_code', 20),
			'country'   => strtoupper($get('country_code', 2)),
		), 'strlen');
	}

	/**
	 * What the customer reads on Authorize.net's form: "Your order" while the order waits for this payment (it has no
	 * number yet), else "Order O-000123".
	 */
	protected function getDescription(Commerce2PaymentContext $ctx) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order` WHERE `id` = :id", array('id' => (int) $ctx->orderId));
		$order = $db->loadObject();
		return ($order && ConfigboxCommerce2Provisional::isProvisional($order))
			? KText::_('COMMERCE2_PAYMENT_YOUR_ORDER', 'Your order')
			: KText::sprintf('COMMERCE2_PAYMENT_AUTHORIZENET_ORDER', (string) $ctx->orderNumber);
	}

	/**
	 * The invoice number of a ledger row's transactions: the row and a key only this store can make, so that a second
	 * store on the same account (or a slot copy of this one) is left alone. Authorize.net takes 20 characters.
	 *
	 * @param int $paymentId
	 * @return string e.g. P520-3fa94c1d02b7e8
	 */
	public static function invoiceOf($paymentId) {
		$prefix = 'P'.(int) $paymentId.'-';
		$hash = hash_hmac('sha256', 'authorizenet-invoice|'.(int) $paymentId, Commerce2PaymentService::getRequestKey($paymentId));
		return $prefix.substr($hash, 0, max(6, 20 - strlen($prefix)));
	}

	/**
	 * @param string $invoice An invoice number of invoiceOf()
	 * @return object|null The ledger row it names, where the key is this store's
	 */
	protected static function attemptOfInvoice($invoice) {
		if (!preg_match('/^P(\d{1,12})-[0-9a-f]{6,}$/', (string) $invoice, $match)) {
			return null;
		}
		$attempt = self::getAttempt('p.`id` = :id', (int) $match[1]);
		return ($attempt && hash_equals(self::invoiceOf((int) $match[1]), (string) $invoice)) ? $attempt : null;
	}

	/**
	 * The customer is back from Authorize.net's form (Continue), or a webhook.
	 *
	 * @throws Exception A webhook whose transaction Authorize.net could not be asked about: answered with 400, and sent again
	 */
	public function handleCallback(Commerce2PaymentCallback $req) {

		self::useTestMode($req->settings, $req->testMode);

		if ($req->source === Commerce2PaymentCallback::SOURCE_WEBHOOK) {
			return $this->handleWebhook($req);
		}

		// The row the return address names, where its key is right and it is the order's; else the order's latest attempt
		$attempt = self::attemptOfInvoice((string) $req->param('anet_invoice', ''));
		if ($attempt && ((int) $attempt->order_id !== (int) $req->orderId || (int) $attempt->id !== (int) $req->param('payment_id', 0))) {
			$attempt = null;
		}
		if (!$attempt) {
			$attempt = self::getAttempt('p.`order_id` = :id', (int) $req->orderId);
		}
		if (!$attempt) {
			return Commerce2PaymentOutcome::pending(null, 'no Authorize.net payment for the order');
		}
		if ($attempt->status === 'paid') {
			return Commerce2PaymentOutcome::paid($attempt->transaction_id, (float) $attempt->amount, (string) $attempt->currency, $attempt->raw);
		}

		$found = $this->findTransaction($req->settings, $attempt, false);
		if ($found === false) {
			KLog::log('Authorize.net: the return of order '.(int) $req->orderId.' could not be checked.', 'error');
			return Commerce2PaymentOutcome::pending(null, 'Authorize.net could not be asked');
		}
		if ($found === null) {
			return Commerce2PaymentOutcome::pending(null, 'Authorize.net: no transaction yet', $attempt->raw);
		}
		return $this->transactionOutcome($attempt, $found, $req->settings);
	}

	/**
	 * A webhook: the signature first, then the transaction as Authorize.net has it.
	 *
	 * @param Commerce2PaymentCallback $req
	 * @return Commerce2PaymentOutcome
	 * @throws Exception
	 */
	protected function handleWebhook(Commerce2PaymentCallback $req) {

		$req->orderId = 0;
		$req->paymentId = 0;

		if (!self::signatureMatches((string) $req->rawBody, (string) $req->header('X-ANET-Signature', ''), trim((string) $req->settings->get('signature_key', '')))) {
			KLog::log('Authorize.net webhook refused: the signature does not match'.((trim((string) $req->settings->get('signature_key', '')) === '') ? ' (no signature key in the settings)' : '').'.', 'payment');
			$refused = Commerce2PaymentOutcome::pending(null, 'invalid signature');
			$refused->ackStatus = 400;
			$refused->ackBody = 'invalid signature';
			return $refused;
		}

		$ignored = Commerce2PaymentOutcome::pending(null, 'ignored');
		$ignored->ackBody = 'ignored';

		$event = json_decode((string) $req->rawBody, true);
		$eventType = is_array($event) ? (string) ($event['eventType'] ?? '') : '';
		$transId = is_array($event) ? (string) ($event['payload']['id'] ?? '') : '';
		if (strpos($eventType, 'net.authorize.payment.') !== 0 || !preg_match('/^\d{1,20}$/', $transId)) {
			KenedoObserver::triggerEvent('onCbxAuthorizenetNotification', array($eventType, is_array($event) ? $event : array(), 0));
			return $ignored;
		}

		$details = self::transactionDetails($req->settings, $transId);
		if ($details === false) {
			throw new Exception('Authorize.net could not be asked about transaction '.$transId.'.');
		}
		if ($details === null) {
			return $ignored;
		}

		$attempt = self::attemptOfInvoice((string) ($details['order']['invoiceNumber'] ?? ''));
		// An agent's payment: found by its transaction
		if (!$attempt) {
			$attempt = self::getAttempt('p.`transaction_id` = :id', $transId);
		}
		$orderId = $attempt ? (int) $attempt->order_id : 0;
		KenedoObserver::triggerEvent('onCbxAuthorizenetNotification', array($eventType, $event, $orderId));

		if (!$attempt) {
			return $ignored;
		}
		if ($attempt->status === 'paid') {
			// A void or refund of a paid order is the store's own doing; the shop's refunds record theirs
			if (!in_array((string) ($details['transactionStatus'] ?? ''), self::PAID, true)) {
				KLog::log('Authorize.net: '.$eventType.' for transaction '.$transId.' of the paid order '.$orderId.'. See the Merchant Interface.', 'payment');
			}
			return $ignored;
		}

		$outcome = $this->transactionOutcome($attempt, $details, $req->settings);
		$req->orderId = $orderId;
		$req->paymentId = (int) $attempt->id;
		$outcome->ackBody = 'OK';
		return $outcome;
	}

	/**
	 * @param string $rawBody
	 * @param string $header       X-ANET-Signature: "sha512=" and the HMAC in hex
	 * @param string $signatureKey The Signature Key, hex
	 * @return bool
	 */
	protected static function signatureMatches($rawBody, $header, $signatureKey) {
		if ($signatureKey === '' || $rawBody === '' || !preg_match('/^sha512=([0-9a-f]{128})$/i', trim($header), $match)) {
			return false;
		}
		// The key is used as text, as Authorize.net's own samples do
		return hash_equals(strtoupper(hash_hmac('sha512', $rawBody, $signatureKey)), strtoupper($match[1]));
	}

	/**
	 * How the order's latest attempt stands, for the customer's waiting page: Authorize.net is asked at most every
	 * ASK_EVERY seconds, in between the ledger answers.
	 */
	public function getPaymentStatus(Commerce2PaymentContext $ctx) {

		self::useTestMode($ctx->settings, $ctx->testMode);

		$attempt = self::getAttempt('p.`order_id` = :id', (int) $ctx->orderId);
		if (!$attempt || !in_array($attempt->status, array('initiated', 'pending'), true)) {
			return parent::getPaymentStatus($ctx);
		}
		if (time() - (int) ($attempt->raw['authorizenet']['askedAt'] ?? 0) < self::ASK_EVERY) {
			return Commerce2PaymentOutcome::pending($attempt->transaction_id ?: null, 'asked Authorize.net a moment ago');
		}

		$found = $this->findTransaction($ctx->settings, $attempt, false);
		$outcome = is_array($found) ? $this->transactionOutcome($attempt, $found, $ctx->settings) : null;

		// Nothing final: the next ask waits
		if (!$outcome || $outcome->status === 'pending') {
			$raw = $attempt->raw;
			$raw['authorizenet']['askedAt'] = time();
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__cbx_payment` SET `raw_response` = :raw WHERE `id` = :id", array('raw' => json_encode($raw, JSON_UNESCAPED_SLASHES), 'id' => (int) $attempt->id));
			$db->query();
		}
		return $outcome ?: Commerce2PaymentOutcome::pending($attempt->transaction_id ?: null, ($found === false) ? 'Authorize.net could not be asked' : 'no transaction yet');
	}

	/** The daily tidying: Authorize.net is asked, the settled batches since the attempt included. */
	public function settleOpenPayment(Commerce2PaymentContext $ctx) {

		self::useTestMode($ctx->settings, $ctx->testMode);

		$attempt = self::getAttempt('p.`order_id` = :id', (int) $ctx->orderId);
		if (!$attempt || $this->isAgentOnly($ctx->settings) && (string) $attempt->transaction_id === '') {
			return parent::getPaymentStatus($ctx);
		}
		$found = $this->findTransaction($ctx->settings, $attempt, true);
		if (!is_array($found)) {
			return Commerce2PaymentOutcome::pending($attempt->transaction_id ?: null, ($found === false) ? 'Authorize.net could not be asked' : 'no transaction');
		}
		return $this->transactionOutcome($attempt, $found, $ctx->settings);
	}

	/**
	 * Takes the attempt back. The form itself cannot be closed at Authorize.net, but a transaction that comes for a
	 * taken-back attempt later is voided (transactionOutcome()). False only where the money is taken already or
	 * Authorize.net cannot be asked.
	 */
	public function withdrawPayment(Commerce2PaymentContext $ctx) {

		self::useTestMode($ctx->settings, $ctx->testMode);

		$attempt = self::getAttempt('p.`id` = :id', (int) $ctx->paymentId);
		if (!$attempt) {
			return false;
		}
		$found = $this->findTransaction($ctx->settings, $attempt, false);
		if ($found === false) {
			return false;
		}
		if ($found === null) {
			return true;
		}
		$status = (string) ($found['transactionStatus'] ?? '');
		return !in_array($status, self::PAID, true) && strpos($status, 'FDS') !== 0 && $status !== 'underReview' && $status !== 'authorizedPendingCapture';
	}

	/**
	 * What a transaction means for the attempt, as an outcome. A transaction for a taken-back attempt, or over another
	 * amount, is voided. Its raw keeps the attempt's own data (the payment page's payload).
	 *
	 * @param object $attempt  getAttempt()
	 * @param array  $details  getTransactionDetails' transaction
	 * @param object $settings
	 * @return Commerce2PaymentOutcome
	 */
	protected function transactionOutcome($attempt, array $details, $settings) {

		$transId = (string) ($details['transId'] ?? '');
		$status = (string) ($details['transactionStatus'] ?? '');
		$raw = $attempt->raw;
		$raw['authorizenet'] = array_merge((array) ($raw['authorizenet'] ?? array()), array(
			'transId'       => $transId,
			'status'        => $status,
			'accountNumber' => (string) ($details['payment']['creditCard']['cardNumber'] ?? ''),
			'accountType'   => (string) ($details['payment']['creditCard']['cardType'] ?? ''),
		));

		if (in_array($status, self::PAID, true)) {

			$amount = (float) ($details['authAmount'] ?? 0);
			$withdrawn = ($attempt->status === 'cancelled');
			if ($withdrawn || self::minor($amount, $attempt->currency) !== self::minor($attempt->amount, $attempt->currency)) {
				$voided = ($status === 'capturedPendingSettlement') && $this->void($settings, $transId);
				if ($withdrawn) {
					KLog::log('Authorize.net: transaction '.$transId.' came for payment '.(int) $attempt->id.', which was taken back. '.($voided ? 'Voided.' : 'Could not be voided - refund it in the Merchant Interface.'), $voided ? 'payment' : 'error');
					$outcome = Commerce2PaymentOutcome::cancelled('Authorize.net: paid after the payment was taken back, '.($voided ? 'voided' : 'not voided'));
					$outcome->transactionId = $transId;
					$outcome->raw = $raw;
					return $outcome;
				}
				KLog::log('Authorize.net: transaction '.$transId.' of payment '.(int) $attempt->id.' is over '.$amount.', expected '.$attempt->amount.'. '.($voided ? 'Voided.' : 'Could not be voided.'), 'error');
				return Commerce2PaymentOutcome::declined('Authorize.net: the amount does not match the order', 'invalid_amount', $transId, $raw);
			}
			// An account has one currency, the order's: startPayment() refused any other
			return Commerce2PaymentOutcome::paid($transId, $amount, strtoupper((string) $attempt->currency), $raw);
		}

		if ($status === 'voided') {
			$outcome = Commerce2PaymentOutcome::cancelled('Authorize.net: the transaction was voided');
			$outcome->transactionId = $transId;
			$outcome->raw = $raw;
			return $outcome;
		}

		if (in_array($status, self::FAILED, true)) {
			$code = (string) ($details['responseReasonCode'] ?? '');
			return Commerce2PaymentOutcome::declined('Authorize.net: '.((string) ($details['responseReasonDescription'] ?? $status)), self::DECLINE_CODES[$code] ?? 'card_declined', $transId, $raw);
		}

		// Held for review, under review, authorized only: nothing final yet
		return Commerce2PaymentOutcome::pending($transId, 'Authorize.net: '.$status, $raw);
	}

	/**
	 * The attempt's transaction at Authorize.net: the one the ledger knows, else the newest with the attempt's invoice
	 * number in the unsettled transactions (and, $deep, in the batches settled since the attempt began). A paid one wins.
	 *
	 * @param object $settings
	 * @param object $attempt getAttempt()
	 * @param bool   $deep    The settled batches too (the daily tidying)
	 * @return array|null|false getTransactionDetails' transaction; null for none; false where Authorize.net gave no answer
	 */
	protected function findTransaction($settings, $attempt, $deep) {

		$known = (string) ($attempt->raw['authorizenet']['transId'] ?? $attempt->transaction_id);
		if (preg_match('/^\d{1,20}$/', $known) && $known !== '0') {
			$details = self::transactionDetails($settings, $known);
			if ($details !== null) {
				return $details;
			}
		}

		$invoice = self::invoiceOf((int) $attempt->id);
		$matches = array();

		for ($page = 1; $page <= self::LIST_PAGES; $page++) {
			$response = self::api($settings, 'getUnsettledTransactionListRequest', array(
				'sorting' => array('orderBy' => 'submitTimeUTC', 'orderDescending' => true),
				'paging'  => array('limit' => self::LIST_PAGE, 'offset' => $page),
			));
			if (!self::resultOk($response)) {
				// "No records" answers with an error code of its own
				if (($response['body']['messages']['message'][0]['code'] ?? '') === 'I00004') {
					break;
				}
				self::logRefusal('the list of unsettled transactions', $response);
				return false;
			}
			$list = (array) ($response['body']['transactions'] ?? array());
			foreach ($list as $item) {
				if ((string) ($item['invoiceNumber'] ?? '') === $invoice) {
					$matches[] = $item;
				}
			}
			$oldest = end($list);
			if (count($list) < self::LIST_PAGE || ($oldest && strtotime((string) ($oldest['submitTimeUTC'] ?? '')) < strtotime((string) $attempt->created_at.' UTC') - 3600)) {
				break;
			}
		}

		if (!$matches && $deep) {
			$matches = $this->findInSettledBatches($settings, $attempt, $invoice);
			if ($matches === false) {
				return false;
			}
		}

		if (!$matches) {
			return null;
		}
		usort($matches, function ($a, $b) {
			$paid = (int) in_array((string) ($b['transactionStatus'] ?? ''), self::PAID, true) - (int) in_array((string) ($a['transactionStatus'] ?? ''), self::PAID, true);
			return $paid ?: strcmp((string) ($b['submitTimeUTC'] ?? ''), (string) ($a['submitTimeUTC'] ?? ''));
		});
		$details = self::transactionDetails($settings, (string) $matches[0]['transId']);
		return ($details === null) ? false : $details;
	}

	/**
	 * @return array[]|false The transactions with the invoice number in the batches settled since the attempt began
	 */
	protected function findInSettledBatches($settings, $attempt, $invoice) {

		$from = max(strtotime((string) $attempt->created_at.' UTC') - 86400, time() - 30 * 86400);
		$batches = self::api($settings, 'getSettledBatchListRequest', array(
			'firstSettlementDate' => gmdate('Y-m-d\TH:i:s\Z', $from),
			'lastSettlementDate'  => gmdate('Y-m-d\TH:i:s\Z'),
		));
		if (!self::resultOk($batches)) {
			if (($batches['body']['messages']['message'][0]['code'] ?? '') === 'I00004') {
				return array();
			}
			self::logRefusal('the list of settled batches', $batches);
			return false;
		}

		$matches = array();
		foreach ((array) ($batches['body']['batchList'] ?? array()) as $batch) {
			$list = self::api($settings, 'getTransactionListRequest', array(
				'batchId' => (string) ($batch['batchId'] ?? ''),
				'sorting' => array('orderBy' => 'submitTimeUTC', 'orderDescending' => true),
				'paging'  => array('limit' => 1000, 'offset' => 1),
			));
			foreach ((array) ($list['body']['transactions'] ?? array()) as $item) {
				if ((string) ($item['invoiceNumber'] ?? '') === $invoice) {
					$matches[] = $item;
				}
			}
		}
		return $matches;
	}

	/**
	 * @param object $settings
	 * @param string $transId
	 * @return array|null|false The transaction; null where Authorize.net does not know it; false without an answer
	 */
	protected static function transactionDetails($settings, $transId) {
		$response = self::api($settings, 'getTransactionDetailsRequest', array('transId' => (string) $transId));
		if (self::resultOk($response) && is_array($response['body']['transaction'] ?? null)) {
			return $response['body']['transaction'];
		}
		// E00040: the record cannot be found
		if (($response['body']['messages']['message'][0]['code'] ?? '') === 'E00040') {
			return null;
		}
		self::logRefusal('the details of transaction '.$transId, $response);
		return false;
	}

	/**
	 * @param object $settings
	 * @param string $transId
	 * @return bool Voided (now or before)
	 */
	protected function void($settings, $transId) {
		$response = self::call($settings, array('transactionRequest' => array('transactionType' => 'voidTransaction', 'refTransId' => (string) $transId)));
		$txn = (array) ($response['body']['transactionResponse'] ?? array());
		// 310: voided already
		if (($txn['responseCode'] ?? '') === '1' || ($txn['errors'][0]['errorCode'] ?? '') === '310') {
			return true;
		}
		self::logRefusal('to void '.$transId, $response);
		return false;
	}

	/**
	 * The latest ledger row of Authorize.net's that matches.
	 *
	 * @param string     $condition
	 * @param int|string $id
	 * @return object|null The cbx_payment row, plus raw (decoded raw_response)
	 */
	protected static function getAttempt($condition, $id) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT p.* FROM `#__cbx_payment` AS p WHERE ".$condition." AND p.`provider_key` = :key ORDER BY p.`id` DESC LIMIT 1",
			array('id' => $id, 'key' => self::PROVIDER_KEY));
		$attempt = $db->loadObject();
		if (!$attempt) {
			return null;
		}
		$raw = json_decode((string) $attempt->raw_response, true);
		$attempt->raw = is_array($raw) ? $raw : array();
		return $attempt;
	}

	/** The provider row's test mode, for isTest() */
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
		$types = array();
		if (trim((string) $settings->get('gateway_id', '')) !== '') {
			$types[] = Commerce2DelegatedCredential::TYPE_GOOGLE_PAY;
		}
		if ((string) $settings->get('network_tokens', '0') === '1') {
			$types[] = Commerce2DelegatedCredential::TYPE_NETWORK_TOKEN;
		}
		return $types;
	}

	public function getDelegatedHandlerConfig($type, $settings) {
		if ($type === Commerce2DelegatedCredential::TYPE_GOOGLE_PAY) {
			return array('gateway' => 'authorizenet', 'gateway_merchant_id' => trim((string) $settings->get('gateway_id', '')));
		}
		return array('psp' => 'authorizenet');
	}

	public function chargeDelegatedCredential(Commerce2PaymentContext $ctx, Commerce2DelegatedCredential $credential) {

		// One currency per account: any other answers error 39
		$takes = $this->takesCurrency($ctx->settings, $ctx->currency);
		if ($takes === null) {
			return Commerce2PaymentOutcome::declined('Authorize.net could not be reached.', 'processing_error');
		}
		if ($takes === false) {
			return Commerce2PaymentOutcome::declined(self::currencyRefusal($ctx->currency), 'currency_not_supported');
		}

		if ($credential->type === Commerce2DelegatedCredential::TYPE_GOOGLE_PAY) {
			$payment = array('opaqueData' => array('dataDescriptor' => 'COMMON.GOOGLE.INAPP.PAYMENT', 'dataValue' => base64_encode($credential->token)));
		}
		elseif ($credential->type === Commerce2DelegatedCredential::TYPE_NETWORK_TOKEN) {
			// The schema's order: cardNumber, expirationDate, cardCode, isPaymentToken, cryptogram, tokenRequestorName, tokenRequestorId, tokenRequestorEci
			$card = array('cardNumber' => $credential->number, 'expirationDate' => $credential->expYear.'-'.$credential->expMonth, 'isPaymentToken' => true, 'cryptogram' => $credential->cryptogram);
			if ((string) $credential->tokenRequestorId !== '') {
				$card['tokenRequestorId'] = (string) $credential->tokenRequestorId;
			}
			if ((string) $credential->eci !== '') {
				$card['tokenRequestorEci'] = (string) $credential->eci;
			}
			$payment = array('creditCard' => $card);
		}
		else {
			return Commerce2PaymentOutcome::declined('Authorize.net cannot charge this kind of credential.', 'unsupported_credential');
		}

		$response = self::call($ctx->settings, array(
			'refId'              => (string) $ctx->paymentId,
			'transactionRequest' => array(
				'transactionType'     => 'authCaptureTransaction',
				'amount'              => self::major($ctx->amount, $ctx->currency),
				'currencyCode'        => strtoupper($ctx->currency),
				'payment'             => $payment,
				'order'               => array('invoiceNumber' => mb_substr((string) $ctx->orderNumber, 0, 20), 'description' => mb_substr(KText::sprintf('COMMERCE2_PAYMENT_AUTHORIZENET_ORDER', $ctx->orderNumber), 0, 255)),
				// Set, so that a duplicate answers with the first transaction's details (error 11)
				'transactionSettings' => array('setting' => array(array('settingName' => 'duplicateWindow', 'settingValue' => '120'))),
			),
		));

		if ($response['status'] === 0) {
			return self::unreachable($response, 'Authorize.net');
		}

		$body = $response['body'];
		$txn = isset($body['transactionResponse']) && is_array($body['transactionResponse']) ? $body['transactionResponse'] : array();
		$transId = (string) ($txn['transId'] ?? '');
		$raw = array('responseCode' => $txn['responseCode'] ?? null, 'transId' => $transId, 'accountType' => $txn['accountType'] ?? null, 'accountNumber' => $txn['accountNumber'] ?? null);

		if (($txn['responseCode'] ?? '') === '1') {
			return Commerce2PaymentOutcome::paid($transId, $ctx->amount, $ctx->currency, $raw);
		}
		if (($txn['responseCode'] ?? '') === '4') {
			// Held for review: settled (or not) at the store's own review; retrieveDelegated() and the webhooks follow it
			return Commerce2PaymentOutcome::pending($transId, 'Authorize.net: held for review', $raw);
		}

		$error = $txn['errors'][0] ?? ($body['messages']['message'][0] ?? array());
		$code = (string) ($error['errorCode'] ?? ($error['code'] ?? ''));

		// The same charge was sent before (a retry after a lost answer): the first transaction's state counts
		if ($code === '11' && $transId !== '' && $transId !== '0') {
			$details = self::transactionDetails($ctx->settings, $transId);
			if (is_array($details) && in_array((string) ($details['transactionStatus'] ?? ''), self::PAID, true)) {
				return Commerce2PaymentOutcome::paid($transId, (float) ($details['authAmount'] ?? $ctx->amount), $ctx->currency, $raw);
			}
			if (is_array($details) && in_array((string) ($details['transactionStatus'] ?? ''), array('FDSPendingReview', 'FDSAuthorizedPendingReview', 'underReview'), true)) {
				return Commerce2PaymentOutcome::pending($transId, 'Authorize.net: held for review', $raw);
			}
		}

		$text = (string) ($error['errorText'] ?? ($error['text'] ?? 'declined'));
		$declineCode = self::DECLINE_CODES[$code] ?? ((($txn['responseCode'] ?? '') === '2') ? 'card_declined' : 'processing_error');
		if ($declineCode === 'duplicate_transaction') {
			$declineCode = 'processing_error';
		}
		return Commerce2PaymentOutcome::declined('The payment was declined: '.$text, $declineCode, $transId ?: null, $raw);
	}

	/** A delegated payment that waited (held for review): as Authorize.net has it now */
	protected function retrieveDelegated($payment, $settings, array $params) {
		$details = self::transactionDetails($settings, (string) $payment->transaction_id);
		if (!is_array($details)) {
			return Commerce2PaymentOutcome::pending((string) $payment->transaction_id, 'Authorize.net could not be asked');
		}
		$raw = json_decode((string) $payment->raw_response, true);
		$attempt = (object) array('id' => (int) $payment->id, 'status' => (string) $payment->status, 'amount' => $payment->amount, 'currency' => (string) $payment->currency, 'raw' => is_array($raw) ? $raw : array());
		return $this->transactionOutcome($attempt, $details, $settings);
	}

	public function refundDelegatedPayment($payment, $settings) {

		// The card number as Authorize.net holds it (a Google Pay payment: the device's number, not the card's)
		$details = self::transactionDetails($settings, (string) $payment->transaction_id);
		$held = is_array($details) ? (string) ($details['payment']['creditCard']['cardNumber'] ?? '') : '';
		$raw = json_decode((string) $payment->raw_response, true);
		$last4 = preg_match('/(\d{4})$/', $held, $m) ? $m[1] : (string) ($raw['delegated']['last4'] ?? '');
		$amount = self::major($payment->amount, $payment->currency);

		$response = self::call($settings, array('transactionRequest' => array(
			'transactionType' => 'refundTransaction',
			'amount'          => $amount,
			'payment'         => array('creditCard' => array('cardNumber' => ($last4 !== '') ? $last4 : 'XXXX', 'expirationDate' => 'XXXX')),
			'refTransId'      => (string) $payment->transaction_id,
		)));
		if (($response['body']['transactionResponse']['responseCode'] ?? '') === '1') {
			return Commerce2PaymentOutcome::refunded((string) $payment->transaction_id, array('refund' => (string) ($response['body']['transactionResponse']['transId'] ?? '')));
		}

		// Not settled yet (error 54): voiding gives the whole amount back
		if ($this->void($settings, (string) $payment->transaction_id)) {
			return Commerce2PaymentOutcome::refunded((string) $payment->transaction_id, array('void' => (string) $payment->transaction_id));
		}
		return Commerce2PaymentOutcome::failed('Authorize.net refused the refund: '.self::errorOf($response));
	}

	/** Ends a payment held for review (or not settled yet): voidTransaction */
	public function cancelDelegatedPayment($payment, $settings) {
		if ($this->void($settings, (string) $payment->transaction_id)) {
			return Commerce2PaymentOutcome::cancelled('voided at Authorize.net');
		}
		return Commerce2PaymentOutcome::failed('Authorize.net did not void transaction '.$payment->transaction_id.'.');
	}

	// ================================================================================================
	// Requests
	// ================================================================================================

	/** @return string What Authorize.net said was wrong */
	protected static function errorOf(array $response) {
		$txnError = $response['body']['transactionResponse']['errors'][0] ?? null;
		if (is_array($txnError)) {
			return trim(($txnError['errorCode'] ?? '').' '.($txnError['errorText'] ?? ''));
		}
		$message = $response['body']['messages']['message'][0] ?? null;
		if (is_array($message)) {
			return trim(($message['code'] ?? '').' '.($message['text'] ?? ''));
		}
		return ($response['error'] ?? '') ?: 'HTTP '.$response['status'];
	}

	protected static function logRefusal($what, array $response) {
		KLog::log('Authorize.net refused '.$what.': '.self::errorOf($response), 'error');
	}

	/** @return bool The answer's resultCode is Ok */
	protected static function resultOk(array $response) {
		return ($response['body']['messages']['resultCode'] ?? '') === 'Ok';
	}

	/**
	 * One createTransactionRequest.
	 *
	 * @return array Commerce2DelegatedHttp::request(), body always an array
	 */
	protected static function call($settings, array $request) {
		return self::api($settings, 'createTransactionRequest', $request);
	}

	/**
	 * A request to Authorize.net's JSON API: the credentials first, then the request's elements in the schema's order.
	 * The answer comes with a byte order mark.
	 *
	 * @param object $settings
	 * @param string $root    e.g. getTransactionDetailsRequest
	 * @param array  $request
	 * @return array Commerce2DelegatedHttp::request(), body always an array
	 */
	protected static function api($settings, $root, array $request) {
		$url = self::isTest($settings) ? 'https://apitest.authorize.net/xml/v1/request.api' : 'https://api.authorize.net/xml/v1/request.api';
		$response = self::json('POST', $url, array(), array($root => array_merge(array(
			'merchantAuthentication' => array('name' => trim((string) $settings->get('api_login_id', '')), 'transactionKey' => trim((string) $settings->get('transaction_key', ''))),
		), $request)));
		if ($response['body'] === null && $response['raw'] !== '') {
			$decoded = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $response['raw']), true);
			$response['body'] = is_array($decoded) ? $decoded : null;
		}
		$response['body'] = is_array($response['body']) ? $response['body'] : array();
		return $response;
	}

}
