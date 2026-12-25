<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderSaferpay - Worldline Saferpay's JSON API: customers pay by card on the shop's own payment page (Saferpay
 * Fields) or on Saferpay's Payment Page, and AI agents pay with delegated credentials.
 *
 * CHECKOUT (the setting `checkout`, off for rows from before it existed - they were agent-only). The setting `input_mode`
 * picks how: `embedded` (the default) or `hosted`. A row from before the setting without a Fields access token stays
 * hosted (inputMode()).
 *
 * ON THE PAYMENT PAGE (embedded, Saferpay Fields and the Transaction Interface)
 *   1. startPayment() refuses an order in a currency the store did not list, as below, and hands the page the Fields
 *      library, its address (with the customer id) and the access token. Nothing exists at Saferpay yet.
 *   2. The page (views/commerce2payment/tmpl/saferpayfields.php, configbox/payments/saferpayfields) shows Saferpay's
 *      inputs - number, expiry, code - each in a frame of Saferpay's, so the card never reaches the shop. Pay submits them
 *      and gets a Fields token (good for 20 minutes), which goes to /confirm with what 3-D Secure asks of the browser.
 *   3. confirmPayment() calls Transaction/Initialize with the Fields token: the amount, the ledger row's request key as
 *      OrderId, a ReturnUrl and RedirectNotifyUrls - the shared webhook address with the row and its key (getNotifyKey()).
 *      The Initialize token is kept with the attempt at once (raw_response.saferpay). Where Saferpay wants a redirect
 *      (3-D Secure), the page loads Saferpay's RedirectUrl in a frame (.commerce2-bank-check); its end comes back to the
 *      ReturnUrl in that frame (sfp_frame=1), whose answer only tells the page. Then, or at once where no redirect is wanted,
 *      Transaction/Authorize and the capture (authorizeAttempt()). Saferpay's notification after the bank's check and
 *      the page's last /confirm may both authorize; Saferpay authorizes a token once (another answers
 *      TRANSACTION_IN_WRONG_STATE, and the transaction is inquired). An attempt taken back is never authorized. A card
 *      that is declined can be followed by another try on the same row: each try has its own mark in the addresses
 *      (sfp_try), so a late notification about the one before does not touch it.
 *
 * ON SAFERPAY'S PAGE (hosted, the Payment Page Interface)
 *   1. startPayment() refuses, before anything is charged, an order in a currency the store did not list under
 *      "Currencies" (a terminal takes the currencies of its contracts only - Saferpay answers NO_CONTRACT otherwise).
 *      PaymentPage/Initialize: the amount in minor units, a description, the ledger row's request key as OrderId, one
 *      return address and the two notification addresses. Both carry the ledger row and a key only this store can make
 *      (getNotifyKey()). The customer goes to Saferpay's page.
 *   2. Saferpay has ONE return address for paid, declined and aborted. What happened is never read from the browser:
 *      PaymentPage/Assert on the token kept with the attempt. AUTHORIZED is captured (Transaction/Capture) after the
 *      amount and currency were checked; a capture that fails, or an amount that does not match, cancels the
 *      authorization (Transaction/Cancel), so no money stays reserved. 402 answers: TRANSACTION_DECLINED and the like
 *      are a decline, TRANSACTION_ABORTED a cancel, TRANSACTION_NOT_STARTED and "still in progress" are pending.
 *   3. Saferpay's notifications are GET requests without a signature. The address's key proves that the store handed it
 *      out; the handler then asserts the token itself. Notification and return may race: a second capture answers
 *      TRANSACTION_ALREADY_CAPTURED, the token is asserted again, and Commerce2PaymentService::applyOutcome() makes the
 *      order paid once.
 *   The customer's waiting page asks Saferpay at most every ASK_EVERY seconds (Saferpay wants notifications, not
 *   polling); the daily tidying asks about payments nobody heard of (settleOpenPayment()).
 *   An attempt taken back (another window ordered, the customer cancelled) is never captured: a later authorization
 *   for it is cancelled.
 *
 * AI AGENTS (Commerce2DelegatedPaymentProvider)
 *   Google Pay      PaymentMeans.GooglePay.PaymentToken (the token unchanged); handler gateway
 *                   "worldlinesaferpay", gatewayMerchantId = the terminal id.
 *   Network token   PaymentMeans.SchemeToken {Number, ExpMonth, ExpYear, AuthValue, Eci, TokenType VTS/MDES/OTHER} -
 *                   only where the provider enabled it.
 *   Transaction/AuthorizeDirect then Transaction/Capture - server to server, without 3-D Secure (an issuer that insists
 *   declines). Refund: Transaction/Refund on the capture, then its capture where the refund is only authorized.
 *
 * Every request carries a RequestId; a request that got no answer is sent once more with the same RequestId and
 * RetryIndicator 1, so that Saferpay does not authorize twice.
 *
 * Events: onCbxSaferpayTransactionRequest(&$request, $ctx) before Transaction/Initialize (on the payment page);
 * onCbxSaferpayPaymentPageRequest(&$request, $ctx) before PaymentPage/Initialize. The page's script fires
 * cbx:saferpay-options before the fields are made.
 *
 * @see docs/admin-guide/commerce/set-up-saferpay.md
 * @see https://saferpay.github.io/jsonapi/
 * @see https://docs.saferpay.com/home/integration-guide/licences-and-interfaces/saferpay-fields
 */
class Commerce2ProviderSaferpay extends Commerce2DelegatedProviderBase {

	const PROVIDER_KEY = 'saferpay';

	const SPEC_VERSION = '1.55';

	/** The Saferpay Fields library; it sets window.SaferpayFields */
	const FIELDS_JS_TEST = 'https://test.saferpay.com/Fields/lib/1/saferpay-fields.js';
	const FIELDS_JS_LIVE = 'https://www.saferpay.com/Fields/lib/1/saferpay-fields.js';

	/** How often the customer's waiting page may make the shop ask Saferpay, in seconds */
	const ASK_EVERY = 15;

	/**
	 * On the payment page: seconds after Transaction/Initialize during which the customer may still be at the bank's check.
	 * Until then only the page, Saferpay's notification and the job "Check on open payments" authorize; afterwards the
	 * status check (the daily tidying) does too.
	 */
	const BANK_CHECK_WINDOW = 900;

	/** Assert's answers that leave the payment open: nothing final yet */
	const STILL_OPEN = array('TRANSACTION_NOT_STARTED', 'TRANSACTION_IN_WRONG_STATE');

	/** Saferpay's error names, as the decline codes of Commerce2PaymentOutcome */
	const DECLINE_CODES = array(
		'TRANSACTION_DECLINED'          => 'card_declined',
		'GENERAL_DECLINED'              => 'card_declined',
		'DO_NOT_RETRY'                  => 'card_declined',
		'RETRY_LATER'                   => 'card_declined',
		'OTHER_MEANS'                   => 'card_declined',
		'UPDATE_CARD_INFORMATION'       => 'card_declined',
		'BLOCKED_BY_RISK_MANAGEMENT'    => 'fraudulent',
		'3DS_AUTHENTICATION_FAILED'     => 'authentication_required',
		'PAYER_AUTHENTICATION_REQUIRED' => 'authentication_required',
		'CARD_CVC_INVALID'              => 'incorrect_cvc',
		'CARD_CVC_REQUIRED'             => 'incorrect_cvc',
		'CARD_CHECK_FAILED'             => 'invalid_card',
		'PAYMENTMEANS_INVALID'          => 'invalid_token',
		'PAYMENTMEANS_NOT_SUPPORTED'    => 'card_not_supported',
		'ALIAS_INVALID'                 => 'invalid_token',
		'NO_CONTRACT'                   => 'currency_not_supported',
		'CURRENCY_INVALID'              => 'currency_not_supported',
		'AMOUNT_INVALID'                => 'invalid_amount',
		'VALIDATION_FAILED'             => 'invalid_token',
	);

	public function getKey() {
		return self::PROVIDER_KEY;
	}

	public function getTitle() {
		return KText::_('COMMERCE2_PAYMENT_SAFERPAY_TITLE', 'Saferpay (Worldline)');
	}

	protected function getFields() {
		return array(
			'checkout'       => array('label' => array('COMMERCE2_PAYMENT_SAFERPAY_CHECKOUT', 'Offer Saferpay in the checkout'), 'type' => 'select', 'default' => '0',
				'choices' => array('1' => KText::_('Yes'), '0' => KText::_('COMMERCE2_PAYMENT_MOLLIE_CHECKOUT_NO', 'No, AI agents only')),
				'help' => array('COMMERCE2_PAYMENT_SAFERPAY_CHECKOUT_OFFER_HELP', 'Customers pay by card in the checkout. Check the title above: it is the name customers read in the checkout.')),
			'input_mode'     => array('label' => array('COMMERCE2_PAYMENT_SAFERPAY_INPUT_MODE', 'Where customers enter their card'), 'type' => 'select', 'default' => 'embedded',
				'choices' => array(
					'embedded' => KText::_('COMMERCE2_PAYMENT_SAFERPAY_MODE_EMBEDDED', 'On your payment page (Saferpay Fields)'),
					'hosted'   => KText::_('COMMERCE2_PAYMENT_SAFERPAY_MODE_HOSTED', 'On Saferpay\'s payment page'),
				),
				'help' => array('COMMERCE2_PAYMENT_SAFERPAY_INPUT_MODE_HELP', 'On your payment page the customer stays in your shop: the card fields are Saferpay\'s, in frames of their own, and the bank\'s check opens in the page. It needs the Fields access token below. On Saferpay\'s payment page the customer leaves the shop to pay and comes back.')),
			'fields_access_token' => array('label' => array('COMMERCE2_PAYMENT_SAFERPAY_FIELDS_TOKEN', 'Saferpay Fields access token'),
				'help' => array('COMMERCE2_PAYMENT_SAFERPAY_FIELDS_TOKEN_HELP', 'Needed for payments on your payment page. In the Saferpay Backoffice under Settings, Saferpay Fields Access Tokens, for the terminal above, with your shop\'s address as the source URL. It is meant for the browser and not secret.')),
			'customer_id'    => array('label' => array('AGENTPAY_FIELD_CUSTOMER_ID', 'Customer ID'), 'required' => true),
			'terminal_id'    => array('label' => array('AGENTPAY_FIELD_TERMINAL_ID', 'Terminal ID'), 'required' => true),
			'api_user'       => array('label' => array('AGENTPAY_FIELD_API_USER', 'JSON API user'), 'required' => true),
			'api_password'   => array('secret' => true, 'label' => array('AGENTPAY_FIELD_API_PASSWORD', 'JSON API password'), 'required' => true),
			'currencies'     => array('label' => array('COMMERCE2_PAYMENT_SAFERPAY_CURRENCIES', 'Currencies'),
				'help' => array('COMMERCE2_PAYMENT_SAFERPAY_CURRENCIES_HELP', 'The currencies your Saferpay contracts cover, as codes with commas between them, e.g. CHF, EUR. Orders in other currencies are not offered Saferpay. Empty: all currencies.')),
			'network_tokens' => array('label' => array('AGENTPAY_FIELD_NETWORK_TOKENS', 'Card network agent tokens'), 'type' => 'select', 'default' => '0',
				'choices' => array('0' => KText::_('AGENTPAY_NO', 'Not enabled'), '1' => KText::_('AGENTPAY_ENABLED_AT_PSP', 'Enabled for this account by the provider')),
				'help' => array('AGENTPAY_FIELD_NETWORK_TOKENS_HELP', 'Charging network tokens with their cryptogram must be enabled by the provider for your account.')),
		);
	}

	protected function getSettingsHint() {
		return KText::_('COMMERCE2_PAYMENT_SAFERPAY_HINT_EMBEDDED', 'Customers pay by card on your payment page (Saferpay Fields), or on Saferpay\'s payment page if you choose so below, with 3-D Secure where the bank asks for it. AI agents pay with Google Pay. Test mode uses test.saferpay.com and needs the test account\'s keys.');
	}

	/**
	 * A new method is for the checkout, on the payment page; one from before the settings existed says No, and keeps
	 * Saferpay's page unless it has a Fields access token, until somebody changes them.
	 */
	public function renderSettings($settings) {
		$secretState = (array) $settings->get('__secret_state', array());
		$isNew = (($secretState['api_password'] ?? null) === null);
		if ($isNew && (string) $settings->get('checkout', '') === '') {
			$settings->set('checkout', '1');
		}
		if ((string) $settings->get('input_mode', '') === '') {
			$settings->set('input_mode', $isNew ? 'embedded' : $this->inputMode($settings));
		}
		return parent::renderSettings($settings);
	}

	/**
	 * Where the customer enters the card: `embedded` on the shop's payment page (Saferpay Fields), `hosted` on Saferpay's
	 * Payment Page. A row from before the setting (none stored) is embedded only where it has a Fields access token.
	 *
	 * @param object $settings
	 * @return string embedded|hosted
	 */
	public function inputMode($settings) {
		$mode = (string) $settings->get('input_mode', '');
		if ($mode === 'hosted' || ($mode === '' && trim((string) $settings->get('fields_access_token', '')) === '')) {
			return 'hosted';
		}
		return 'embedded';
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

	public function getClientAssets($settings) {
		if ($this->inputMode($settings) !== 'embedded') {
			return array();
		}
		return array('config' => array(
			'part'   => 'saferpayfields',
			'module' => 'configbox/payments/saferpayfields',
		));
	}

	public function supportsWebhook() {
		return true;
	}

	public function isTestMode($settings) {
		return (string) $settings->get('__test_mode', '') === '1';
	}

	/** The daily tidying asks Saferpay about payments nobody heard of: no job of the store's server is needed */
	public function needsScheduledCheck($settings) {
		return false;
	}

	/**
	 * @param object $settings
	 * @return string[] The currencies of the setting "Currencies", upper case; none for all
	 */
	public function getCurrencies($settings) {
		$codes = preg_split('/[\s,;]+/', strtoupper((string) $settings->get('currencies', '')), -1, PREG_SPLIT_NO_EMPTY);
		return array_values(array_unique(array_filter($codes, function ($code) { return (bool) preg_match('/^[A-Z]{3}$/', $code); })));
	}

	/**
	 * @param object $settings
	 * @param string $currency
	 * @return bool The store's Saferpay contracts cover the currency
	 */
	protected function takesCurrency($settings, $currency) {
		$currencies = $this->getCurrencies($settings);
		return !$currencies || in_array(strtoupper((string) $currency), $currencies, true);
	}

	/** @return string What the customer or the agent reads for an order in a currency the store's contracts do not cover */
	protected static function currencyRefusal($currency) {
		return KText::sprintf('COMMERCE2_PAYMENT_SAFERPAY_CURRENCY', strtoupper((string) $currency));
	}

	public function getPaymentNote($settings) {
		if ($this->isAgentOnly($settings)) {
			return '';
		}
		return ($this->inputMode($settings) === 'embedded')
			? KText::_('COMMERCE2_PAYMENT_SAFERPAY_NOTE_EMBEDDED', 'You pay by card on this page; your card details go straight to Saferpay.')
			: KText::_('COMMERCE2_PAYMENT_SAFERPAY_NOTE', 'You pay on Saferpay\'s secure payment page.');
	}

	/**
	 * On the payment page: what Saferpay Fields need. Else Saferpay's payment page for the order. Nothing is reserved
	 * before the customer pays.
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
			KLog::log('Saferpay: order '.$ctx->orderId.' is in '.$ctx->currency.', the payment method takes '.implode(', ', $this->getCurrencies($ctx->settings)).'. No payment.', 'error');
			return Commerce2PaymentResult::failed(self::currencyRefusal($ctx->currency));
		}

		if ($this->inputMode($ctx->settings) === 'embedded') {
			$accessToken = trim((string) $ctx->settings->get('fields_access_token', ''));
			if ($accessToken === '') {
				KLog::log('Saferpay: payments on the payment page need the Saferpay Fields access token (payment method settings). No payment for order '.$ctx->orderId.'.', 'error');
				return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_PROVIDER_UNAVAILABLE'));
			}
			$host = self::isTest($ctx->settings) ? 'https://test.saferpay.com' : 'https://www.saferpay.com';
			return Commerce2PaymentResult::embedded(array(
				'flow'        => 'form',
				'step'        => 'fields',
				'testMode'    => (bool) $ctx->testMode,
				'sdk'         => self::isTest($ctx->settings) ? self::FIELDS_JS_TEST : self::FIELDS_JS_LIVE,
				'fieldsUrl'   => $host.'/Fields/'.rawurlencode(trim((string) $ctx->settings->get('customer_id', ''))),
				'accessToken' => $accessToken,
				'language'    => strtoupper(self::getLanguageCode()),
			));
		}

		$request = $this->buildPaymentPageRequest($ctx);
		KenedoObserver::triggerEvent('onCbxSaferpayPaymentPageRequest', array(&$request, $ctx));

		$response = self::call($ctx->settings, 'PaymentPage/Initialize', $request);
		$token = (string) ($response['body']['Token'] ?? '');
		$url = (string) ($response['body']['RedirectUrl'] ?? '');

		if (!self::ok($response) || $token === '' || strpos($url, 'https://') !== 0) {
			self::logRefusal('the payment page of order '.$ctx->orderId, $response);
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}

		// The token stays with the attempt (raw_response.clientPayload): everything is asserted through it
		$result = Commerce2PaymentResult::redirect($url, 'pending');
		$result->clientPayload = array('token' => $token, 'expiration' => (string) ($response['body']['Expiration'] ?? ''));
		return $result;
	}

	/**
	 * Pay on the payment page (Saferpay Fields). data.step `pay` (the default) with the Fields token: Transaction/Initialize,
	 * then the bank's check in the page's frame where Saferpay wants it (answer pending, payload.step `threeds`), else the
	 * authorization at once. data.step `finish` after the bank's check: the authorization (the notification may have
	 * done it already).
	 */
	public function confirmPayment(Commerce2PaymentContext $ctx, $client) {

		self::useTestMode($ctx->settings, $ctx->testMode);

		$attempt = self::getAttempt('p.`id` = :id', (int) $ctx->paymentId);
		if (!$attempt || (string) ($attempt->raw['clientPayload']['step'] ?? '') !== 'fields') {
			return Commerce2PaymentOutcome::declined('no Saferpay Fields payment to confirm', 'processing_error');
		}
		if ($attempt->status === 'paid') {
			return Commerce2PaymentOutcome::paid($attempt->transaction_id, (float) $attempt->amount, (string) $attempt->currency, $attempt->raw);
		}

		$client = (array) $client;
		$data = json_decode((string) ($client['data'] ?? ''), true);
		$data = is_array($data) ? $data : array();

		if ((string) ($data['step'] ?? '') === 'finish') {
			try {
				return $this->authorizeAttempt($attempt, $ctx->settings);
			}
			catch (Exception $e) {
				KLog::log('Saferpay: the authorization of order '.(int) $ctx->orderId.' got no answer: '.$e->getMessage(), 'error');
				return Commerce2PaymentOutcome::pending(null, 'Saferpay could not be asked');
			}
		}

		$fieldsToken = (string) ($client['token'] ?? '');
		if (!preg_match('/^[A-Za-z0-9_\-]{1,200}$/', $fieldsToken)) {
			return Commerce2PaymentOutcome::declined(KText::_('COMMERCE2_PAYMENT_DECLINED_TITLE', 'The card was declined.'), 'invalid_token');
		}
		if (!$this->takesCurrency($ctx->settings, $ctx->currency)) {
			return Commerce2PaymentOutcome::declined(self::currencyRefusal($ctx->currency), 'currency_not_supported');
		}

		// Each press of Pay is a try of its own, named in its addresses and kept before Saferpay hears of it: a late message
		// about the try before says nothing about this one (handleNotification())
		$attempt->raw['saferpay'] = array_merge((array) ($attempt->raw['saferpay'] ?? array()), array('try' => bin2hex(random_bytes(8))));
		self::keepRaw($attempt);

		$request = $this->buildTransactionRequest($ctx, $fieldsToken, (array) ($data['browser'] ?? array()), $attempt->raw['saferpay']['try']);
		KenedoObserver::triggerEvent('onCbxSaferpayTransactionRequest', array(&$request, $ctx));

		$init = self::call($ctx->settings, 'Transaction/Initialize', $request);
		$token = (string) ($init['body']['Token'] ?? '');
		if (!self::ok($init) || !preg_match('/^[A-Za-z0-9]{1,100}$/', $token)) {
			self::logRefusal('the transaction of order '.$ctx->orderId, $init);
			if ($init['status'] === 0 || $init['status'] >= 500 || in_array($init['status'], array(401, 403), true)) {
				return Commerce2PaymentOutcome::declined(self::errorOf($init), 'processing_error');
			}
			return self::declinedOutcome($init['body'], $init['status'], null, $attempt->raw);
		}

		// The token is kept at once: the notification and the daily tidying authorize through it
		$raw = $attempt->raw;
		$raw['saferpay'] = array(
			'flow'           => 'transaction',
			'try'            => $attempt->raw['saferpay']['try'],
			'token'          => $token,
			'expiration'     => (string) ($init['body']['Expiration'] ?? ''),
			'liabilityShift' => isset($init['body']['LiabilityShift']) ? (bool) $init['body']['LiabilityShift'] : null,
			'startedAt'      => time(),
		);
		$attempt->raw = $raw;
		self::keepRaw($attempt);

		$redirectUrl = (string) ($init['body']['Redirect']['RedirectUrl'] ?? '');
		if (!empty($init['body']['RedirectRequired'])) {
			if (strpos($redirectUrl, 'https://') !== 0) {
				self::logRefusal('the transaction of order '.$ctx->orderId.' (a redirect without an address)', $init);
				return Commerce2PaymentOutcome::declined(KText::_('COMMERCE2_PAYMENT_START_FAILED'), 'processing_error');
			}
			$outcome = Commerce2PaymentOutcome::pending(null, 'Saferpay: the bank\'s check', $raw);
			$outcome->clientPayload = array_merge((array) ($raw['clientPayload'] ?? array()), array('step' => 'threeds', 'url' => $redirectUrl));
			return $outcome;
		}

		try {
			return $this->authorizeAttempt($attempt, $ctx->settings);
		}
		catch (Exception $e) {
			KLog::log('Saferpay: the authorization of order '.(int) $ctx->orderId.' got no answer: '.$e->getMessage(), 'error');
			return Commerce2PaymentOutcome::pending(null, 'Saferpay could not be asked');
		}
	}

	/**
	 * The body of Transaction/Initialize for a Fields token. A store changes it with
	 * onCbxSaferpayTransactionRequest(&$request, $ctx); keep TerminalId, Payment.Amount, Payment.OrderId, PaymentMeans,
	 * ReturnUrl and RedirectNotifyUrls.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @param string $fieldsToken
	 * @param array  $browser What 3-D Secure asks of the browser (the page's script)
	 * @param string $try     The customer's try the addresses belong to
	 * @return array
	 */
	protected function buildTransactionRequest(Commerce2PaymentContext $ctx, $fieldsToken, array $browser, $try = '') {

		$ours = 'payment_id='.(int) $ctx->paymentId.'&sfp_key='.self::getNotifyKey($ctx->paymentId).(($try !== '') ? '&sfp_try='.$try : '');
		$add = function ($url, $more = '') use ($ours) { return $url.((strpos($url, '?') === false) ? '?' : '&').$ours.$more; };
		$webhook = self::getWebhookUrl();

		$payer = array('LanguageCode' => self::getLanguageCode());
		$ip = (string) KRequest::getServer('REMOTE_ADDR', '');
		if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
			$payer['IpAddress'] = $ip;
		}
		elseif (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
			$payer['Ipv6Address'] = $ip;
		}
		$payer['AcceptHeader'] = mb_substr((string) KRequest::getServer('HTTP_ACCEPT', 'text/html'), 0, 2048) ?: 'text/html';
		$payer['UserAgent'] = mb_substr((string) KRequest::getServer('HTTP_USER_AGENT', ''), 0, 2048);
		$payer['JavaScriptEnabled'] = true;
		foreach (array('ScreenWidth' => 'screenWidth', 'ScreenHeight' => 'screenHeight', 'TimeZoneOffsetMinutes' => 'timezone') as $name => $key) {
			if (isset($browser[$key]) && is_numeric($browser[$key])) {
				$payer[$name] = (int) $browser[$key];
			}
		}
		$depth = (int) ($browser['colorDepth'] ?? 0);
		$depths = array(1 => '1bit', 4 => '4bits', 8 => '8bits', 15 => '15bits', 16 => '16bits', 24 => '24bits', 32 => '32bits', 48 => '48bits');
		if (isset($depths[$depth])) {
			$payer['ColorDepth'] = $depths[$depth];
		}
		$payer = array_filter($payer, function ($value) { return $value !== ''; });

		return array(
			'TerminalId'         => trim((string) $ctx->settings->get('terminal_id', '')),
			'Payment'            => array(
				'Amount'      => array('Value' => (string) self::minor($ctx->amount, $ctx->currency), 'CurrencyCode' => strtoupper((string) $ctx->currency)),
				'OrderId'     => mb_substr(Commerce2PaymentService::getRequestKey($ctx->paymentId), 0, 80),
				'Description' => mb_substr($this->getDescription($ctx), 0, 1000),
			),
			'PaymentMeans'       => array('SaferpayFields' => array('Token' => $fieldsToken)),
			'Payer'              => $payer,
			// The bank's check ends in the page's frame: the webhook address answers it with a page that tells the payment page.
			// The public address where one is set: the frame is Saferpay's page, and browsers refuse a public page's frame the
			// way to a private address (a site on the own computer, behind a public address for payment messages).
			'ReturnUrl'          => array('Url' => $add($webhook, '&sfp_frame=1')),
			'RedirectNotifyUrls' => array('Success' => $add($webhook), 'Fail' => $add($webhook)),
		);
	}

	/**
	 * The authorization of an attempt on the payment page (Transaction/Authorize on its Initialize token), and its
	 * capture. A transaction known already is inquired instead; an attempt taken back is never authorized. Where the
	 * customer has tried again since $attempt was read, nothing is done: the new try is not authorized before its bank's check.
	 *
	 * One at a time for an attempt: the page and Saferpay's notification come in the same moment after the bank's check, and
	 * Saferpay authorizes a token once. The second call was refused while the first was still under way, its inquiry too, and
	 * the page said "declined" for a paid order.
	 * Now it waits, and finds the first one's transaction.
	 *
	 * @param object $attempt  getAttempt()
	 * @param object $settings
	 * @return Commerce2PaymentOutcome
	 * @throws Exception When Saferpay gave no answer
	 */
	protected function authorizeAttempt($attempt, $settings) {

		// Named locks are the server's, not the database's: the site's own name is in it
		$lock = 'cbx-saferpay-'.(int) $attempt->id.'-'.substr(md5(KenedoPlatform::p()->getUrlBase()), 0, 12);
		self::callLock("SELECT GET_LOCK(?, 30)", $lock);
		try {
			$fresh = self::getAttempt('p.`id` = :id', (int) $attempt->id);
			if ($fresh && $fresh->status !== 'paid' && self::tokenOf($fresh) !== self::tokenOf($attempt)) {
				return Commerce2PaymentOutcome::pending(null, 'Saferpay: another try');
			}
			return $this->authorizeLockedAttempt($fresh ?: $attempt, $settings);
		}
		finally {
			self::callLock("SELECT RELEASE_LOCK(?)", $lock);
		}
	}

	/**
	 * A database without named locks goes on without.
	 *
	 * @param string $sql
	 * @param string $name
	 */
	protected static function callLock($sql, $name) {
		try {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery($sql, array($name));
			$db->loadResult();
		}
		catch (Throwable $e) {
			KLog::log('Saferpay: no lock for "'.$name.'": '.$e->getMessage(), 'warning');
		}
	}

	/**
	 * authorizeAttempt(), with the attempt as it stands now and nobody else at it.
	 *
	 * @param object $attempt  getAttempt()
	 * @param object $settings
	 * @return Commerce2PaymentOutcome
	 * @throws Exception When Saferpay gave no answer
	 */
	protected function authorizeLockedAttempt($attempt, $settings) {

		$token = self::tokenOf($attempt);
		$raw = $attempt->raw;
		if ($attempt->status === 'paid') {
			return Commerce2PaymentOutcome::paid($attempt->transaction_id, (float) $attempt->amount, (string) $attempt->currency, $raw);
		}
		if ($attempt->status === 'cancelled') {
			$outcome = Commerce2PaymentOutcome::cancelled('Saferpay: the payment was taken back');
			$outcome->raw = $raw;
			return $outcome;
		}
		if ($token === '') {
			return Commerce2PaymentOutcome::pending(null, 'no Saferpay token', $raw);
		}

		$known = (string) ($raw['saferpay']['transactionId'] ?? '');
		if ($known !== '') {
			return $this->inquireAttempt($attempt, $settings, $known);
		}

		$auth = self::call($settings, 'Transaction/Authorize', array('Token' => $token));
		if ($auth['status'] === 0 || $auth['status'] >= 500) {
			throw new Exception('Saferpay gave no answer to the authorization of payment '.(int) $attempt->id.' ('.($auth['error'] ?: 'HTTP '.$auth['status']).').');
		}

		if (!self::ok($auth)) {
			$name = (string) ($auth['body']['ErrorName'] ?? '');
			$id = (string) ($auth['body']['TransactionId'] ?? '');
			// Authorized by the other call (the notification and the page at once): that transaction counts
			if ($name === 'TRANSACTION_IN_WRONG_STATE' && $id !== '') {
				return $this->inquireAttempt($attempt, $settings, $id);
			}
			KLog::log('Saferpay did not authorize payment '.(int) $attempt->id.': '.self::errorOf($auth), 'payment');
			return $this->refusalOutcome($auth, $raw);
		}

		$again = function () use ($settings, $attempt) {
			$id = (string) ($attempt->raw['saferpay']['transactionId'] ?? '');
			$inquire = ($id !== '') ? self::call($settings, 'Transaction/Inquire', array('TransactionReference' => array('TransactionId' => $id))) : null;
			return ($inquire && self::ok($inquire)) ? (array) $inquire['body'] : null;
		};
		$attempt->raw['saferpay']['transactionId'] = (string) ($auth['body']['Transaction']['Id'] ?? '');

		// Kept at once, before the lock ends: who waited for it inquires this transaction
		self::keepRaw($attempt);

		return $this->settleTransaction($attempt, $settings, (array) $auth['body'], $raw, $again);
	}

	/**
	 * A transaction of the attempt as Saferpay has it now (Transaction/Inquire), captured where it is authorized.
	 *
	 * @throws Exception When Saferpay gave no answer
	 */
	protected function inquireAttempt($attempt, $settings, $transactionId) {
		$ask = function () use ($settings, $transactionId) {
			return self::call($settings, 'Transaction/Inquire', array('TransactionReference' => array('TransactionId' => (string) $transactionId)));
		};
		$inquire = $ask();
		if ($inquire['status'] === 0 || $inquire['status'] >= 500) {
			throw new Exception('Saferpay gave no answer to the inquiry of '.$transactionId.'.');
		}
		if (!self::ok($inquire)) {
			// An inquiry that is refused says nothing about the card: the transaction may be in the making at this moment (the
			// page and the notification at once). It stays open, and is asked about again.
			self::logRefusal('the inquiry of '.$transactionId, $inquire);
			return Commerce2PaymentOutcome::pending(null, 'Saferpay: '.self::errorOf($inquire), $attempt->raw);
		}
		$again = function () use ($ask) {
			$answer = $ask();
			return self::ok($answer) ? (array) $answer['body'] : null;
		};
		return $this->settleTransaction($attempt, $settings, (array) $inquire['body'], $attempt->raw, $again);
	}

	/**
	 * The body of PaymentPage/Initialize. A store changes it with onCbxSaferpayPaymentPageRequest(&$request, $ctx).
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @return array
	 */
	protected function buildPaymentPageRequest(Commerce2PaymentContext $ctx) {

		$ours = 'payment_id='.(int) $ctx->paymentId.'&sfp_key='.self::getNotifyKey($ctx->paymentId);
		$add = function ($url) use ($ours) { return $url.((strpos($url, '?') === false) ? '?' : '&').$ours; };

		$request = array(
			'TerminalId' => trim((string) $ctx->settings->get('terminal_id', '')),
			'Payment'    => array(
				'Amount'      => array('Value' => (string) self::minor($ctx->amount, $ctx->currency), 'CurrencyCode' => strtoupper((string) $ctx->currency)),
				'OrderId'     => mb_substr(Commerce2PaymentService::getRequestKey($ctx->paymentId), 0, 80),
				'Description' => mb_substr($this->getDescription($ctx), 0, 1000),
			),
			'Payer'      => array('LanguageCode' => self::getLanguageCode()),
			'ReturnUrl'  => array('Url' => $add($ctx->returnUrl)),
		);

		// Saferpay calls http and https addresses, with GET
		$notifyUrl = self::getWebhookUrl();
		if (preg_match('#^https?://#', $notifyUrl)) {
			$request['Notification'] = array('SuccessNotifyUrl' => $add($notifyUrl), 'FailNotifyUrl' => $add($notifyUrl));
		}

		return $request;
	}

	/**
	 * What the customer reads on Saferpay's page. An order that waits for this payment has no number of the store's yet,
	 * only a placeholder: it is "Your order" then, as on the shop's own payment page.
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
			: KText::sprintf('COMMERCE2_PAYMENT_SAFERPAY_ORDER', (string) $ctx->orderNumber);
	}

	/** @return string The page's language as Saferpay names it */
	protected static function getLanguageCode() {
		$tag = (string) KText::getLanguageTag();
		if ($tag === 'nb-NO') {
			return 'nn';
		}
		return strtolower(substr($tag, 0, 2));
	}

	/** @return string The address Saferpay's notifications go to (the ledger row and its key are added per payment) */
	public static function getWebhookUrl() {
		return ConfigboxPaymentUrls::canonicalWebhookUrl(self::PROVIDER_KEY, 'commerce2payment');
	}

	/**
	 * The key in the return and notification addresses of a ledger row: only this store can make it, from the row's
	 * secret request key.
	 *
	 * @param int $paymentId
	 * @return string 32 hex characters
	 */
	protected static function getNotifyKey($paymentId) {
		return substr(hash_hmac('sha256', 'saferpay-notify|'.(int) $paymentId, Commerce2PaymentService::getRequestKey($paymentId)), 0, 32);
	}

	/**
	 * The customer is back from Saferpay's page, or Saferpay notifies.
	 *
	 * @throws Exception A notification whose token Saferpay could not be asked about: answered with 400
	 */
	public function handleCallback(Commerce2PaymentCallback $req) {

		self::useTestMode($req->settings, $req->testMode);

		if ($req->source === Commerce2PaymentCallback::SOURCE_WEBHOOK) {
			return $this->handleNotification($req);
		}

		// The row the return address names, where its key is right and it is the order's; else the order's latest attempt
		$attempt = null;
		$paymentId = (int) $req->param('payment_id', 0);
		if ($paymentId && hash_equals(self::getNotifyKey($paymentId), (string) $req->param('sfp_key', ''))) {
			$attempt = self::getAttempt('p.`id` = :id', $paymentId);
			if ($attempt && (int) $attempt->order_id !== (int) $req->orderId) {
				$attempt = null;
			}
		}
		if (!$attempt) {
			$attempt = self::getAttempt('p.`order_id` = :id', (int) $req->orderId);
		}
		if (!$attempt) {
			return Commerce2PaymentOutcome::pending(null, 'no Saferpay payment for the order');
		}

		try {
			return self::isOnPage($attempt) ? $this->authorizeAttempt($attempt, $req->settings) : $this->assertAttempt($attempt, $req->settings);
		}
		catch (Exception $e) {
			KLog::log('Saferpay: the return of order '.(int) $req->orderId.' could not be checked: '.$e->getMessage(), 'error');
			return Commerce2PaymentOutcome::pending(null, 'Saferpay could not be asked');
		}
	}

	/**
	 * A notification: a GET of our own address, without a signature. The key in it must be the row's; what happened is
	 * then asserted at Saferpay.
	 *
	 * @param Commerce2PaymentCallback $req
	 * @return Commerce2PaymentOutcome
	 * @throws Exception
	 */
	protected function handleNotification(Commerce2PaymentCallback $req) {

		$paymentId = (int) $req->param('payment_id', 0);
		$req->orderId = 0;
		$req->paymentId = 0;

		$attempt = $paymentId ? self::getAttempt('p.`id` = :id', $paymentId) : null;
		$isFrame = ((string) $req->param('sfp_frame', '') === '1');
		if (!$attempt || !hash_equals(self::getNotifyKey($paymentId), (string) $req->param('sfp_key', ''))) {
			KLog::log('Saferpay notification refused: it names no payment of this store with its key.', 'payment');
			$refused = Commerce2PaymentOutcome::pending(null, 'refused');
			$refused->ackBody = $isFrame ? $this->getFramePage('unknown') : 'refused';
			$refused->ackStatus = $isFrame ? 200 : 400;
			$refused->ackContentType = $isFrame ? 'text/html; charset=utf-8' : '';
			return $refused;
		}

		// The end of the bank's check, in the payment page's frame: the page is told and authorizes (confirm, step finish).
		// Nothing is decided here - where the page is gone, Saferpay's notification (RedirectNotifyUrls) or the daily
		// tidying authorizes.
		if ($isFrame) {
			$told = Commerce2PaymentOutcome::pending(null, 'frame');
			$told->ackBody = $this->getFramePage('done');
			$told->ackStatus = 200;
			$told->ackContentType = 'text/html; charset=utf-8';
			return $told;
		}

		$isOnPage = self::isOnPage($attempt);

		// A late message about a try the customer has followed by another one: it says nothing about the payment now
		$try = (string) $req->param('sfp_try', '');
		if ($isOnPage && $try !== '' && $try !== (string) ($attempt->raw['saferpay']['try'] ?? '')) {
			$late = Commerce2PaymentOutcome::pending(null, 'an earlier try');
			$late->ackBody = 'OK';
			return $late;
		}

		$outcome = $isOnPage ? $this->authorizeAttempt($attempt, $req->settings) : $this->assertAttempt($attempt, $req->settings);
		if ($isOnPage && $outcome->status !== 'paid') {
			// What the row keeps is the page's: the customer may be trying again at this moment, and that try's token is in it
			$outcome->raw = null;
		}
		$req->orderId = (int) $attempt->order_id;
		$req->paymentId = (int) $attempt->id;
		$outcome->ackBody = 'OK';
		return $outcome;
	}

	/**
	 * The page in the payment page's frame of the bank's check, at its end: it tells the payment page (the frame's
	 * parent) and shows nothing. To any origin: behind a public address for payment messages the frame's host is not the
	 * page's, and the message says only that the check is over - the page checks that it comes from its own frame and
	 * asks the server what happened.
	 *
	 * @param string $state done | unknown
	 * @return string
	 */
	protected function getFramePage($state) {
		$message = json_encode(array('cbxSaferpay' => 'threeds', 'state' => $state));
		return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>'.hsc(KText::_('COMMERCE2_PAYMENT_CARD_PROCESSING')).'</title></head><body>'
			.'<script>try { window.parent.postMessage('.$message.', \'*\'); } catch (e) {}</script></body></html>';
	}

	/**
	 * @param object $attempt getAttempt()
	 * @return bool The attempt is paid on the payment page (Saferpay Fields, the Transaction Interface)
	 */
	protected static function isOnPage($attempt) {
		return (string) ($attempt->raw['saferpay']['flow'] ?? '') === 'transaction' || (string) ($attempt->raw['clientPayload']['step'] ?? '') === 'fields';
	}

	/**
	 * How the order's latest attempt stands, for the customer's waiting page: Saferpay is asked at most every ASK_EVERY
	 * seconds, in between the ledger answers.
	 */
	public function getPaymentStatus(Commerce2PaymentContext $ctx) {

		self::useTestMode($ctx->settings, $ctx->testMode);

		$attempt = self::getAttempt('p.`order_id` = :id', (int) $ctx->orderId);
		if (!$attempt || !in_array($attempt->status, array('initiated', 'pending'), true) || self::tokenOf($attempt) === '') {
			return parent::getPaymentStatus($ctx);
		}
		// On the payment page the authorization is the shop's own step: while the bank's check may still be open the
		// waiting page only reads a transaction there is (Saferpay authorizes a token once). Later - the daily tidying, a
		// customer who never came back - the status check authorizes.
		if (self::isOnPage($attempt) && (string) ($attempt->raw['saferpay']['transactionId'] ?? '') === ''
			&& time() - (int) ($attempt->raw['saferpay']['startedAt'] ?? 0) < static::BANK_CHECK_WINDOW) {
			return parent::getPaymentStatus($ctx);
		}
		if (time() - (int) ($attempt->raw['saferpay']['askedAt'] ?? 0) < self::ASK_EVERY) {
			return Commerce2PaymentOutcome::pending($attempt->transaction_id ?: null, 'asked Saferpay a moment ago');
		}

		try {
			$outcome = self::isOnPage($attempt) ? $this->authorizeAttempt($attempt, $ctx->settings) : $this->assertAttempt($attempt, $ctx->settings);
		}
		catch (Exception $e) {
			return Commerce2PaymentOutcome::pending($attempt->transaction_id ?: null, 'Saferpay could not be asked');
		}

		// Nothing final: the next ask waits
		if ($outcome->status === 'pending') {
			$raw = $attempt->raw;
			$raw['saferpay']['askedAt'] = time();
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__cbx_payment` SET `raw_response` = :raw WHERE `id` = :id", array('raw' => json_encode($raw, JSON_UNESCAPED_SLASHES), 'id' => (int) $attempt->id));
			$db->query();
		}
		return $outcome;
	}

	/** The daily tidying: Saferpay is asked, whenever the attempt was asked about last. */
	public function settleOpenPayment(Commerce2PaymentContext $ctx) {

		self::useTestMode($ctx->settings, $ctx->testMode);

		$attempt = self::getAttempt('p.`order_id` = :id', (int) $ctx->orderId);
		if (!$attempt || self::tokenOf($attempt) === '') {
			return parent::getPaymentStatus($ctx);
		}
		// On the payment page: a bank's check that was finished, and nobody came back to say so, is authorized now
		return self::isOnPage($attempt) ? $this->authorizeAttempt($attempt, $ctx->settings) : $this->assertAttempt($attempt, $ctx->settings);
	}

	/**
	 * Takes the attempt back. An authorization is cancelled at Saferpay; a page that is still open cannot be closed, but
	 * an authorization that comes for a taken-back attempt later is cancelled instead of captured (assertAttempt()). False
	 * only where the money is taken already or Saferpay cannot be asked.
	 */
	public function withdrawPayment(Commerce2PaymentContext $ctx) {

		self::useTestMode($ctx->settings, $ctx->testMode);

		$attempt = self::getAttempt('p.`id` = :id', (int) $ctx->paymentId);
		if (!$attempt) {
			return false;
		}
		$token = self::tokenOf($attempt);
		if ($token === '') {
			return true;
		}

		// On the payment page nothing is authorized for an attempt taken back (authorizeAttempt()); one authorized already is
		// cancelled
		if (self::isOnPage($attempt)) {
			$known = (string) ($attempt->raw['saferpay']['transactionId'] ?? '');
			if ($known === '') {
				return true;
			}
			$inquire = self::call($ctx->settings, 'Transaction/Inquire', array('TransactionReference' => array('TransactionId' => $known)));
			if (!self::ok($inquire)) {
				return $inquire['status'] !== 0 && $inquire['status'] < 500;
			}
			$status = (string) ($inquire['body']['Transaction']['Status'] ?? '');
			if ($status === 'AUTHORIZED') {
				return $this->cancelAtSaferpay($ctx->settings, $known);
			}
			return $status !== 'CAPTURED';
		}

		$assert = self::call($ctx->settings, 'PaymentPage/Assert', array('Token' => $token));
		if ($assert['status'] === 0 || $assert['status'] >= 500) {
			return false;
		}
		// 402: declined, aborted, expired - or not paid yet, and an authorization that comes later is cancelled
		if (!self::ok($assert)) {
			return $assert['status'] === 402;
		}

		$transaction = (array) ($assert['body']['Transaction'] ?? array());
		$status = (string) ($transaction['Status'] ?? '');
		if ($status === 'AUTHORIZED') {
			return $this->cancelAtSaferpay($ctx->settings, (string) ($transaction['Id'] ?? ''));
		}
		return $status !== 'CAPTURED';
	}

	/**
	 * What Saferpay says about an attempt's token, as an outcome - capturing an authorization on the way. Its raw keeps
	 * the attempt's own data (the token).
	 *
	 * @param object $attempt  getAttempt()
	 * @param object $settings
	 * @return Commerce2PaymentOutcome
	 * @throws Exception When Saferpay gave no answer
	 */
	protected function assertAttempt($attempt, $settings) {

		$token = self::tokenOf($attempt);
		$raw = $attempt->raw;
		$raw['saferpay']['token'] = $token;
		if ($token === '') {
			return Commerce2PaymentOutcome::pending(null, 'no Saferpay token', $raw);
		}

		$assert = self::call($settings, 'PaymentPage/Assert', array('Token' => $token));
		if ($assert['status'] === 0 || $assert['status'] >= 500) {
			throw new Exception('Saferpay gave no answer to the assert of payment '.(int) $attempt->id.' ('.($assert['error'] ?: 'HTTP '.$assert['status']).').');
		}

		if (!self::ok($assert)) {
			return $this->refusalOutcome($assert, $raw);
		}

		$again = function () use ($settings, $token) {
			$assert = self::call($settings, 'PaymentPage/Assert', array('Token' => $token));
			return self::ok($assert) ? (array) $assert['body'] : null;
		};
		return $this->settleTransaction($attempt, $settings, (array) $assert['body'], $raw, $again);
	}

	/**
	 * What Saferpay's answer about a transaction (Assert, Authorize or Inquire: Transaction and PaymentMeans) means for the
	 * attempt, capturing an authorization on the way. An authorization for an attempt taken back, or over another amount,
	 * is cancelled.
	 *
	 * @param object   $attempt  getAttempt()
	 * @param object   $settings
	 * @param array    $body     Saferpay's answer
	 * @param array    $raw      The attempt's raw, kept in the outcome
	 * @param callable $again    Asks Saferpay anew about the transaction: its answer, or null
	 * @return Commerce2PaymentOutcome
	 * @throws Exception When Saferpay gave no answer to the capture
	 */
	protected function settleTransaction($attempt, $settings, array $body, array $raw, $again) {

		$transaction = (array) ($body['Transaction'] ?? array());
		$id = (string) ($transaction['Id'] ?? '');
		$status = (string) ($transaction['Status'] ?? '');
		$minor = (int) ($transaction['Amount']['Value'] ?? 0);
		$currency = strtoupper((string) ($transaction['Amount']['CurrencyCode'] ?? ''));
		$raw['saferpay']['transactionId'] = $id;
		$raw['saferpay']['status'] = $status;
		$raw['saferpay']['brand'] = (string) ($body['PaymentMeans']['Brand']['Name'] ?? '');

		if ($status === 'CAPTURED') {
			return self::paidOutcome($transaction, $raw);
		}

		if ($status === 'AUTHORIZED') {

			// Not for this attempt any more (taken back), or not the order's money: the reservation ends
			$withdrawn = ($attempt->status === 'cancelled');
			$expected = self::minor($attempt->amount, $attempt->currency);
			if ($withdrawn || $minor !== $expected || $currency !== strtoupper((string) $attempt->currency)) {
				$this->cancelAtSaferpay($settings, $id);
				if ($withdrawn) {
					$outcome = Commerce2PaymentOutcome::cancelled('Saferpay: authorized after the payment was taken back, cancelled');
					$outcome->transactionId = $id;
					$outcome->raw = $raw;
					return $outcome;
				}
				KLog::log('Saferpay: transaction '.$id.' of payment '.(int) $attempt->id.' is for '.$minor.' '.$currency.', expected '.$expected.' '.$attempt->currency.'. Cancelled.', 'error');
				return Commerce2PaymentOutcome::declined('Saferpay: the amount does not match the order', 'invalid_amount', $id, $raw);
			}

			$capture = self::call($settings, 'Transaction/Capture', array('TransactionReference' => array('TransactionId' => $id)));
			if (self::ok($capture) && ($capture['body']['Status'] ?? '') === 'CAPTURED') {
				$transaction['CaptureId'] = (string) ($capture['body']['CaptureId'] ?? '');
				return self::paidOutcome($transaction, $raw);
			}

			$name = (string) ($capture['body']['ErrorName'] ?? '');
			// No answer: the capture may have happened. The next assert says.
			if ($capture['status'] === 0 || $capture['status'] >= 500) {
				throw new Exception('Saferpay gave no answer to the capture of '.$id.'.');
			}
			// The notification and the return at once: the other one captured
			if ($name === 'TRANSACTION_ALREADY_CAPTURED' || ($capture['body']['Status'] ?? '') === 'PENDING') {
				$fresh = $again();
				if (is_array($fresh) && ($fresh['Transaction']['Status'] ?? '') === 'CAPTURED') {
					return self::paidOutcome((array) $fresh['Transaction'], $raw);
				}
				return Commerce2PaymentOutcome::pending($id, 'Saferpay: capture under way', $raw);
			}

			self::logRefusal('the capture of '.$id, $capture);
			$this->cancelAtSaferpay($settings, $id);
			return self::declinedOutcome($capture['body'], $capture['status'], $id, $raw);
		}

		if ($status === 'CANCELED') {
			$outcome = Commerce2PaymentOutcome::cancelled('Saferpay: the transaction was cancelled');
			$outcome->transactionId = $id;
			$outcome->raw = $raw;
			return $outcome;
		}

		// PENDING: a payment method that confirms later
		return Commerce2PaymentOutcome::pending($id, 'Saferpay: '.$status, $raw);
	}

	/**
	 * Assert's refusal (402 and the like) as an outcome.
	 *
	 * @param array $assert Commerce2DelegatedHttp::request()
	 * @param array $raw
	 * @return Commerce2PaymentOutcome
	 */
	protected function refusalOutcome(array $assert, array $raw) {

		$name = (string) ($assert['body']['ErrorName'] ?? '');
		$raw['saferpay']['error'] = $name;
		$id = (string) ($assert['body']['TransactionId'] ?? '');

		if (in_array($name, self::STILL_OPEN, true)) {
			return Commerce2PaymentOutcome::pending(null, 'Saferpay: '.$name, $raw);
		}
		if ($name === 'TRANSACTION_ABORTED') {
			$outcome = Commerce2PaymentOutcome::cancelled('Customer aborted at Saferpay');
			$outcome->raw = $raw;
			return $outcome;
		}
		if ($name === 'TOKEN_EXPIRED') {
			return Commerce2PaymentOutcome::failed('Saferpay: the payment page expired', $raw);
		}
		return self::declinedOutcome((array) $assert['body'], $assert['status'], ($id !== '') ? $id : null, $raw);
	}

	/**
	 * @param array $transaction Saferpay's Transaction, captured
	 * @param array $raw
	 * @return Commerce2PaymentOutcome With the capture's id (what a refund names), else the transaction's
	 */
	protected static function paidOutcome(array $transaction, array $raw) {
		$currency = strtoupper((string) ($transaction['Amount']['CurrencyCode'] ?? ''));
		$amount = isset($transaction['Amount']['Value']) ? ((int) $transaction['Amount']['Value']) / Commerce2PaymentService::toMinor(1, $currency) : null;
		$captureId = (string) ($transaction['CaptureId'] ?? '');
		$raw['saferpay']['status'] = 'CAPTURED';
		$raw['saferpay']['captureId'] = $captureId;
		return Commerce2PaymentOutcome::paid(($captureId !== '') ? $captureId : (string) ($transaction['Id'] ?? ''), $amount, $currency, $raw);
	}

	/**
	 * Ends an authorization at Saferpay.
	 *
	 * @param object $settings
	 * @param string $transactionId
	 * @return bool It is cancelled (now or before)
	 */
	protected function cancelAtSaferpay($settings, $transactionId) {
		if ($transactionId === '') {
			return false;
		}
		$response = self::call($settings, 'Transaction/Cancel', array('TransactionReference' => array('TransactionId' => $transactionId)));
		if (!self::ok($response)) {
			self::logRefusal('to cancel '.$transactionId, $response);
			return false;
		}
		return true;
	}

	/**
	 * The latest ledger row of Saferpay's that matches.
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

	/**
	 * Keeps what the attempt knows of Saferpay (raw) in its row.
	 *
	 * @param object $attempt getAttempt()
	 */
	protected static function keepRaw($attempt) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_payment` SET `raw_response` = :raw WHERE `id` = :id", array('raw' => json_encode($attempt->raw, JSON_UNESCAPED_SLASHES), 'id' => (int) $attempt->id));
		$db->query();
	}

	/** @return string The attempt's payment page token, '' for none */
	protected static function tokenOf($attempt) {
		$token = (string) ($attempt->raw['saferpay']['token'] ?? ($attempt->raw['clientPayload']['token'] ?? ''));
		return preg_match('/^[A-Za-z0-9]{1,100}$/', $token) ? $token : '';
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
		$types = array(Commerce2DelegatedCredential::TYPE_GOOGLE_PAY);
		if ((string) $settings->get('network_tokens', '0') === '1') {
			$types[] = Commerce2DelegatedCredential::TYPE_NETWORK_TOKEN;
		}
		return $types;
	}

	public function getDelegatedHandlerConfig($type, $settings) {
		if ($type === Commerce2DelegatedCredential::TYPE_GOOGLE_PAY) {
			return array('gateway' => 'worldlinesaferpay', 'gateway_merchant_id' => trim((string) $settings->get('terminal_id', '')));
		}
		return array('psp' => 'saferpay');
	}

	public function chargeDelegatedCredential(Commerce2PaymentContext $ctx, Commerce2DelegatedCredential $credential) {

		if (!$this->takesCurrency($ctx->settings, $ctx->currency)) {
			return Commerce2PaymentOutcome::declined(self::currencyRefusal($ctx->currency), 'currency_not_supported');
		}

		if ($credential->type === Commerce2DelegatedCredential::TYPE_GOOGLE_PAY) {
			$means = array('GooglePay' => array('PaymentToken' => $credential->token));
		}
		elseif ($credential->type === Commerce2DelegatedCredential::TYPE_NETWORK_TOKEN) {
			// Visa's token service and Mastercard's; the others as OTHER
			$tokenTypes = array('visa' => 'VTS', 'mastercard' => 'MDES');
			$network = strtolower((string) $credential->network);
			$means = array('SchemeToken' => array_filter(array(
				'Number' => $credential->number, 'ExpMonth' => (int) $credential->expMonth, 'ExpYear' => (int) $credential->expYear,
				'AuthValue' => $credential->cryptogram, 'Eci' => $credential->eci, 'TokenType' => $tokenTypes[$network] ?? 'OTHER',
			), function ($v) { return $v !== '' && $v !== 0; }));
		}
		else {
			return Commerce2PaymentOutcome::declined('Saferpay cannot charge this kind of credential.', 'unsupported_credential');
		}

		$authorize = self::call($ctx->settings, 'Transaction/AuthorizeDirect', array(
			'TerminalId'   => trim((string) $ctx->settings->get('terminal_id', '')),
			'Payment'      => array(
				'Amount'      => array('Value' => (string) self::minor($ctx->amount, $ctx->currency), 'CurrencyCode' => strtoupper($ctx->currency)),
				'OrderId'     => mb_substr((string) $ctx->orderNumber, 0, 80),
				'Description' => KText::sprintf('COMMERCE2_PAYMENT_SAFERPAY_ORDER', $ctx->orderNumber),
			),
			'PaymentMeans' => $means,
		));

		if ($authorize['status'] === 0) {
			return self::unreachable($authorize, 'Saferpay');
		}

		$transaction = $authorize['body']['Transaction'] ?? array();
		if (($transaction['Status'] ?? '') !== 'AUTHORIZED') {
			return self::declinedOutcome($authorize['body'], $authorize['status']);
		}

		$capture = self::call($ctx->settings, 'Transaction/Capture', array('TransactionReference' => array('TransactionId' => (string) $transaction['Id'])));
		$captureId = (string) ($capture['body']['CaptureId'] ?? '');

		if (($capture['body']['Status'] ?? '') !== 'CAPTURED' || $captureId === '') {
			// Without an answer the capture may have happened: the authorization is left for the next look. A refusal
			// ends it, so no money stays reserved.
			if ($capture['status'] !== 0 && $capture['status'] < 500) {
				$this->cancelAtSaferpay($ctx->settings, (string) $transaction['Id']);
			}
			return self::declinedOutcome($capture['body'], $capture['status'], (string) $transaction['Id']);
		}

		$amount = isset($transaction['Amount']['Value']) ? ((float) $transaction['Amount']['Value']) / Commerce2PaymentService::toMinor(1, $ctx->currency) : $ctx->amount;
		return Commerce2PaymentOutcome::paid($captureId, $amount, (string) ($transaction['Amount']['CurrencyCode'] ?? $ctx->currency), array('transactionId' => $transaction['Id'], 'captureId' => $captureId));
	}

	public function refundDelegatedPayment($payment, $settings) {

		$refund = self::call($settings, 'Transaction/Refund', array(
			'Refund'           => array('Amount' => array('Value' => (string) self::minor($payment->amount, $payment->currency), 'CurrencyCode' => strtoupper((string) $payment->currency))),
			'CaptureReference' => array('CaptureId' => (string) $payment->transaction_id),
		));
		$refundId = (string) ($refund['body']['Transaction']['Id'] ?? '');
		$status = (string) ($refund['body']['Transaction']['Status'] ?? '');

		if ($refundId !== '' && in_array($status, array('CAPTURED', 'PENDING'), true)) {
			return Commerce2PaymentOutcome::refunded((string) $payment->transaction_id, array('refund' => $refundId, 'status' => $status));
		}
		// An authorized refund still has to be captured
		if ($refundId !== '' && $status === 'AUTHORIZED') {
			$capture = self::call($settings, 'Transaction/Capture', array('TransactionReference' => array('TransactionId' => $refundId)));
			if (in_array((string) ($capture['body']['Status'] ?? ''), array('CAPTURED', 'PENDING'), true) || ($capture['body']['ErrorName'] ?? '') === 'TRANSACTION_ALREADY_CAPTURED') {
				return Commerce2PaymentOutcome::refunded((string) $payment->transaction_id, array('refund' => $refundId, 'status' => 'CAPTURED'));
			}
			$refund = $capture;
		}
		return Commerce2PaymentOutcome::failed('Saferpay refused the refund: '.self::errorOf($refund));
	}

	/**
	 * Ends an authorization that was not captured (Transaction/Cancel). A captured payment is refunded instead.
	 */
	public function cancelDelegatedPayment($payment, $settings) {
		$raw = json_decode((string) $payment->raw_response, true);
		$id = (string) ($raw['transactionId'] ?? ($raw['saferpay']['transactionId'] ?? $payment->transaction_id));
		if ($this->cancelAtSaferpay($settings, $id)) {
			return Commerce2PaymentOutcome::cancelled('cancelled at Saferpay');
		}
		return Commerce2PaymentOutcome::failed('Saferpay did not cancel transaction '.$id.'.');
	}

	/**
	 * @param array      $body   Saferpay's error answer
	 * @param int        $status HTTP status
	 * @param string|null $transactionId
	 * @param array|null $raw
	 * @return Commerce2PaymentOutcome
	 */
	protected static function declinedOutcome($body, $status, $transactionId = null, $raw = null) {
		$body = is_array($body) ? $body : array();
		$name = (string) ($body['ErrorName'] ?? '');
		$raw = is_array($raw) ? $raw : array();
		$raw['saferpay']['error'] = $name;
		$text = (string) ($body['ErrorMessage'] ?? ($name ?: 'HTTP '.$status));
		return Commerce2PaymentOutcome::declined('Saferpay: '.$text, self::DECLINE_CODES[$name] ?? 'card_declined', $transactionId, $raw);
	}

	/** @return string What Saferpay said was wrong */
	protected static function errorOf(array $response) {
		$name = (string) ($response['body']['ErrorName'] ?? '');
		$message = (string) ($response['body']['ErrorMessage'] ?? '');
		$text = trim($name.' '.$message);
		return ($text !== '') ? $text : ($response['error'] ?: 'HTTP '.$response['status']);
	}

	protected static function logRefusal($what, array $response) {
		KLog::log('Saferpay refused '.$what.': '.self::errorOf($response), 'error');
	}

	/**
	 * A request to Saferpay's JSON API. Without an answer it is sent once more, with the same RequestId and
	 * RetryIndicator 1, so that Saferpay recognises the retry.
	 *
	 * @param object $settings
	 * @param string $path    After /Payment/v1/
	 * @param array  $payload
	 * @return array Commerce2DelegatedHttp::request(), body always an array
	 */
	protected static function call($settings, $path, array $payload) {

		$base = self::isTest($settings) ? 'https://test.saferpay.com/api' : 'https://www.saferpay.com/api';
		$requestId = bin2hex(random_bytes(16));
		$headers = array('Authorization: Basic '.base64_encode(trim((string) $settings->get('api_user', '')).':'.trim((string) $settings->get('api_password', ''))));

		for ($retry = 0; $retry < 2; $retry++) {
			$body = array('RequestHeader' => array(
				'SpecVersion'    => self::SPEC_VERSION,
				'CustomerId'     => trim((string) $settings->get('customer_id', '')),
				'RequestId'      => $requestId,
				'RetryIndicator' => $retry,
			)) + $payload;
			$response = self::json('POST', $base.'/Payment/v1/'.$path, $headers, $body);
			if ($response['status'] !== 0) {
				break;
			}
		}

		$response['body'] = is_array($response['body']) ? $response['body'] : array();
		return $response;
	}

}
