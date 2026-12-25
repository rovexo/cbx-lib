<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderRedsys - Redsys TPV Virtual (Spain): the card terminal of most Spanish banks (CaixaBank, Santander,
 * BBVA, Sabadell ...), cards and Bizum.
 *
 * WHERE THE CUSTOMER PAYS (setting `input_mode`):
 *
 *   embedded (default)  Cards are entered on the shop's payment page, in Redsys's own fields (inSite: every field a
 *                       frame of Redsys, PCI DSS SAQ A - the card never reaches the shop). Redsys's pay button gives an
 *                       operation id (idOper) for the card, which confirmPayment() charges over the REST interface:
 *                         1. iniciaPeticion     the card's 3-D Secure version and its 3DS Method address
 *                         2. 3DS Method         the issuer looks at the browser, in a hidden frame of our page
 *                         3. trataPeticion      the sale (type 0, charged at once), with the browser's data
 *                         4. challenge          where the bank wants it: the bank's page in a frame of our page; its
 *                                               answer (cres) comes to our webhook address, which finishes the sale
 *                       Bizum (setting `bizum`) is chosen on our page and approved on Redsys's page with the phone.
 *   redirect            Redsys's payment page for everything (the terminal's methods, Redsys's design).
 *
 *   Redsys's page is reached with a signed form (POST), so "Pay" stays on our page and its script sends the form. Back
 *   from it, URLOK and URLKO lead to our return address; KO is a payment that did not happen, and the customer pays
 *   again in the checkout.
 *
 * NOTHING UNSIGNED COUNTS. Every answer of Redsys (the REST answer, the online notification, the return's parameters
 * where the terminal sends them) carries Ds_Signature, HMAC-SHA512 over Ds_MerchantParameters with a key derived from
 * the operation's order number and the terminal's secret key (signVersion V1, base64 / V2, base64url). Unsigned:
 * only REST errors ({errorCode}), which never pay anything. The operation's order number (Ds_Order) must be one this
 * payment sent, Ds_MerchantData names the payment, and amount and currency are checked by the payment service.
 *
 * Ds_Response 0000-0099 is paid; 9915 is the customer's cancel on Redsys's page; anything else is declined.
 *
 * Redsys cannot be asked about an operation over REST (it has no status query there). A payment on Redsys's page
 * (redirect, Bizum) learns its end from the online notification, which needs a public address (setting "Public address
 * for payment messages" for a site that is not reachable). A card on our page is answered in the request; its sale names
 * the address too, so that a payment whose answer was lost on the way still becomes an order (Redsys notifies REST
 * sales as well, seen at its test terminal, 25 Dec 2026). Of a card on our page only a paid notification counts.
 *
 * The order number Redsys gets (DS_MERCHANT_ORDER, 12 digits) is new for every try: Redsys refuses one it has seen, also
 * from another store on the same terminal. The ledger row's transaction_id is the last one sent.
 *
 * Test mode is the provider row's: Redsys's test environment (sis-t.redsys.es), where Redsys's public test terminal
 * (999008881, terminal 1) works without an account.
 *
 * Events: onCbxRedsysRequest(&$params, $ctx, $step) - the merchant parameters of every request (step: start, auth,
 * challenge, redirect), e.g. more DS_MERCHANT_EMV3DS data for a frictionless check; onCbxRedsysCurrencies(&$codes) -
 * ISO 4217 letters => numbers for currencies the list below lacks. Browser event `cbx:redsys-options` (see
 * assets/javascript/payments/redsysinsite.js).
 *
 * Settings: merchant_code (FUC), terminal, secret_key (secret), input_mode (embedded|redirect), bizum (0|1).
 *
 * @see docs/admin-guide/commerce/set-up-redsys.md
 * @see https://pagosonline.redsys.es/desarrolladores-inicio/documentacion-tipos-de-integracion/desarrolladores-insite/
 */
class Commerce2ProviderRedsys extends Commerce2PaymentProviderBase {

	const HOST_TEST = 'https://sis-t.redsys.es:25443';
	const HOST_LIVE = 'https://sis.redsys.es';

	const METHOD_CARD = 'card';
	const METHOD_BIZUM = 'bizum';
	const METHOD_PAGE = 'redsys';

	/** Ds_Response of a payment the customer cancelled on Redsys's page */
	const RESPONSE_CANCELLED = 9915;

	/** How long the issuer's 3DS Method may take before the sale goes on without it (Redsys: 10 s) */
	const METHOD_TIMEOUT_MS = 10000;

	public function getKey() {
		return 'redsys';
	}

	public function getTitle() {
		return KText::_('COMMERCE2_PAYMENT_REDSYS_TITLE', 'Redsys');
	}

	public function getSettingKeys() {
		return array('merchant_code', 'terminal', 'secret_key', 'input_mode', 'bizum');
	}

	public function getSecretSettingKeys() {
		return array('secret_key');
	}

	public function isConfigured($settings) {
		return preg_match('/^\d{1,9}$/', trim((string) $settings->get('merchant_code', '')))
			&& preg_match('/^\d{1,3}$/', trim((string) $settings->get('terminal', '')))
			&& trim((string) $settings->get('secret_key', '')) !== '';
	}

	public function getInputMode() {
		return 'embedded';
	}

	public function supportsWebhook() {
		return true;
	}

	/**
	 * The payment page's part (views/commerce2payment/tmpl/redsys.php) and script. Redsys's own script is loaded by ours,
	 * from the environment the attempt was started in.
	 */
	public function getClientAssets($settings) {
		return array('config' => array(
			'part'   => 'redsys',
			'module' => 'configbox/payments/redsysinsite',
		));
	}

	// ================================================================================================
	// Start
	// ================================================================================================

	/**
	 * Nothing is sent to Redsys yet: the page shows the ways to pay, and inSite's fields need only the terminal and an
	 * order number. The sale happens in confirmPayment().
	 */
	public function startPayment(Commerce2PaymentContext $ctx) {

		if (!$this->isConfigured($ctx->settings)) {
			KLog::log('Redsys: the payment method is not set up (merchant code, terminal, secret key). No payment for order '.$ctx->orderId.'.', 'error');
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_PROVIDER_UNAVAILABLE'));
		}
		if ($this->getCurrencyNumber($ctx->currency) === '') {
			KLog::log('Redsys: the currency '.$ctx->currency.' of order '.$ctx->orderId.' has no ISO number here. Add it with the event onCbxRedsysCurrencies.', 'error');
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_START_FAILED'));
		}

		$payload = $this->buildClientPayload($ctx, $this->newOrderNumber(), array());
		$result = Commerce2PaymentResult::embedded($payload);
		return $result;
	}

	/**
	 * What the payment page needs: the ways to pay, and for inSite the terminal and this try's order number.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @param string $orderNumber
	 * @param array  $previous The attempt's former payload: methods stay as they were
	 * @return array
	 */
	protected function buildClientPayload(Commerce2PaymentContext $ctx, $orderNumber, array $previous) {

		$methods = (array) ($previous['methods'] ?? array());
		if (!$methods) {
			if ($ctx->settings->get('input_mode', 'embedded') === 'redirect') {
				$methods[] = array('id' => self::METHOD_PAGE, 'title' => KText::_('COMMERCE2_PAYMENT_REDSYS_METHOD_PAGE', 'Card'));
			}
			else {
				$methods[] = array('id' => self::METHOD_CARD, 'title' => KText::_('COMMERCE2_PAYMENT_REDSYS_METHOD_CARD', 'Card'));
				if ((string) $ctx->settings->get('bizum', '0') === '1' && strtoupper((string) $ctx->currency) === 'EUR') {
					$methods[] = array('id' => self::METHOD_BIZUM, 'title' => KText::_('COMMERCE2_PAYMENT_REDSYS_METHOD_BIZUM', 'Bizum'));
				}
			}
		}

		return array(
			'flow'         => 'form',
			'methods'      => $methods,
			'testMode'     => (bool) $ctx->testMode,
			'scriptUrl'    => $this->getHost($ctx->testMode).($ctx->testMode ? '/sis/NC/sandbox/redsysV3.js' : '/sis/NC/redsysV3.js'),
			'scriptOrigin' => $this->getHost($ctx->testMode),
			'merchantCode' => trim((string) $ctx->settings->get('merchant_code', '')),
			'terminal'     => trim((string) $ctx->settings->get('terminal', '')),
			'order'        => $orderNumber,
			'language'     => $this->getLanguageCode(),
			'methodTimeout' => self::METHOD_TIMEOUT_MS,
		);
	}

	// ================================================================================================
	// Pay on our page
	// ================================================================================================

	/**
	 * The page's steps, told by `step` in the posted `data` (JSON):
	 *
	 *   start      method card: token = idOper. Asks the card's 3-D Secure version; with an issuer's 3DS Method the page
	 *              runs it (payload step "method"), else the sale follows at once.
	 *   auth       after the 3DS Method: data.methodDone (Y|N). The sale; a challenge goes to the page (step "challenge").
	 *   finish     the challenge's frame said that it is over: the webhook finished the sale, its result is read.
	 *   renew      a new order number for inSite (its fields refused the old one, or the page came back to it).
	 *   redirect   Bizum, or the redirect mode: the signed form for Redsys's page (step "redirect").
	 *
	 * data.browser carries what EMV 3DS asks of the browser (screen, time zone, language ...).
	 */
	public function confirmPayment(Commerce2PaymentContext $ctx, $client) {

		$attempt = $this->getAttempt('p.`id` = :id', (int) $ctx->paymentId);
		if (!$attempt) {
			return Commerce2PaymentOutcome::declined('no payment to confirm', 'processing_error');
		}

		$data = json_decode((string) ($client['data'] ?? ''), true);
		$data = is_array($data) ? $data : array();
		$step = (string) ($data['step'] ?? 'start');
		$method = (string) ($client['method'] ?? '');

		$offered = array_column((array) ($attempt->raw['clientPayload']['methods'] ?? array()), 'id');
		if ($step !== 'renew' && $step !== 'finish' && !in_array($method, $offered, true)) {
			return Commerce2PaymentOutcome::declined('not a method of this payment', 'processing_error');
		}

		// Paid already (the challenge's answer reached the webhook, a notification came): never a second sale
		if ($attempt->status === 'paid') {
			return Commerce2PaymentOutcome::paid($attempt->transaction_id, (float) $attempt->amount, (string) $attempt->currency, $attempt->raw);
		}

		switch ($step) {

			case 'renew':
				return $this->renewOutcome($ctx, $attempt, 'Redsys: new order number for the card fields');

			case 'finish':
				return $this->finishOutcome($ctx, $attempt);

			case 'auth':
				return $this->authorize($ctx, $attempt, $data);

			default:
				if ($method === self::METHOD_CARD) {
					return $this->startCard($ctx, $attempt, (string) ($client['token'] ?? ''), $data);
				}
				return $this->redirectOutcome($ctx, $attempt, $method);

		}
	}

	/**
	 * Step 1 for a card: iniciaPeticion with the idOper.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @param object $attempt
	 * @param string $idOper
	 * @param array  $data
	 * @return Commerce2PaymentOutcome
	 */
	protected function startCard(Commerce2PaymentContext $ctx, $attempt, $idOper, array $data) {

		$orderNumber = (string) ($attempt->raw['clientPayload']['order'] ?? '');
		if (!preg_match('/^[0-9a-f]{20,64}$/i', $idOper) || $orderNumber === '') {
			return $this->renewOutcome($ctx, $attempt, 'Redsys: no operation id from the card fields', true);
		}

		$raw = $attempt->raw;
		// The page, reloaded from now on, asks for a new number first (Redsys refuses one it has seen)
		$raw['clientPayload']['used'] = true;
		$raw['redsys'] = array(
			'order'    => $orderNumber,
			'orders'   => array_values(array_unique(array_merge((array) ($raw['redsys']['orders'] ?? array()), array($orderNumber)))),
			'idOper'   => $idOper,
			'browser'  => $this->getBrowserData($data),
		);
		$attempt->raw = $raw;

		$params = $this->baseParams($ctx, $orderNumber) + array(
			'DS_MERCHANT_IDOPER' => $idOper,
			'DS_MERCHANT_EMV3DS' => array('threeDSInfo' => 'CardData'),
		);
		$answer = $this->rest($ctx, 'iniciaPeticionREST', $params, 'start');

		if ($answer['error'] !== '') {
			return $this->refusedOutcome($ctx, $attempt, $answer);
		}

		$emv = (array) ($answer['params']['Ds_EMV3DS'] ?? array());
		$attempt->raw['redsys']['protocolVersion'] = (string) ($emv['protocolVersion'] ?? '');
		$attempt->raw['redsys']['transId'] = (string) ($emv['threeDSServerTransID'] ?? '');
		$attempt->raw['redsys']['psd2'] = (string) ($answer['params']['Ds_Card_PSD2'] ?? '');

		$methodUrl = (string) ($emv['threeDSMethodURL'] ?? '');
		if ($methodUrl !== '' && strpos($methodUrl, 'https://') === 0 && $attempt->raw['redsys']['transId'] !== '') {
			$methodData = self::base64Url(json_encode(array(
				'threeDSServerTransID'         => $attempt->raw['redsys']['transId'],
				'threeDSMethodNotificationURL' => $this->getFrameUrl($attempt, 'method'),
			), JSON_UNESCAPED_SLASHES));
			$outcome = Commerce2PaymentOutcome::pending($orderNumber, 'Redsys: 3DS Method', $attempt->raw);
			$outcome->clientPayload = $attempt->raw['clientPayload'] + array('step' => 'method', 'methodUrl' => $methodUrl, 'methodData' => $methodData);
			return $outcome;
		}

		return $this->authorize($ctx, $attempt, array('methodDone' => 'N') + $data);
	}

	/**
	 * Step 3: the sale, with what EMV 3DS asks. Without a 3-D Secure version from step 1 (a card that has none) the sale
	 * goes without it.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @param object $attempt
	 * @param array  $data
	 * @return Commerce2PaymentOutcome
	 */
	protected function authorize(Commerce2PaymentContext $ctx, $attempt, array $data) {

		$redsys = (array) ($attempt->raw['redsys'] ?? array());
		$orderNumber = (string) ($redsys['order'] ?? '');
		if ($orderNumber === '' || empty($redsys['idOper'])) {
			return $this->renewOutcome($ctx, $attempt, 'Redsys: no card operation to authorize', true);
		}

		$params = $this->baseParams($ctx, $orderNumber) + array(
			'DS_MERCHANT_IDOPER'      => (string) $redsys['idOper'],
			'DS_MERCHANT_MERCHANTURL' => $this->getNotificationUrl(),
		);

		$version = (string) ($redsys['protocolVersion'] ?? '');
		if (strpos($version, '2.') === 0) {
			$browser = (array) ($redsys['browser'] ?? array());
			if (!empty($data['browser'])) {
				$browser = $this->getBrowserData($data);
			}
			$emv = array(
				'threeDSInfo'          => 'AuthenticationData',
				'protocolVersion'      => $version,
				'threeDSServerTransID' => (string) ($redsys['transId'] ?? ''),
				'notificationURL'      => $this->getFrameUrl($attempt, 'challenge'),
				'threeDSCompInd'       => (($data['methodDone'] ?? 'N') === 'Y') ? 'Y' : 'N',
			) + $browser;
			// The payer's address where the billing address has none (an empty one is no answer)
			$email = trim((string) ($ctx->billing['email'] ?? ''));
			if ($email === '') {
				$email = trim((string) $ctx->payerEmail);
			}
			if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= 254) {
				$emv['email'] = $email;
			}
			$params['DS_MERCHANT_EMV3DS'] = $emv;
		}
		elseif ($version !== '') {
			// 3-D Secure 1 (Amex SafeKey 1.0.2 and the like): the bank's page answers to TermUrl
			$params['DS_MERCHANT_EMV3DS'] = array('threeDSInfo' => 'AuthenticationData', 'protocolVersion' => $version) + (array) ($redsys['browser'] ?? array());
		}

		$answer = $this->rest($ctx, 'trataPeticionREST', $params, 'auth');
		$attempt->raw['redsys']['authorized'] = 1;

		if ($answer['error'] !== '') {
			return $this->refusedOutcome($ctx, $attempt, $answer);
		}

		$emv = (array) ($answer['params']['Ds_EMV3DS'] ?? array());
		if (($emv['threeDSInfo'] ?? '') === 'ChallengeRequest' && strpos((string) ($emv['acsURL'] ?? ''), 'https://') === 0) {
			$challenge = array('step' => 'challenge', 'acsUrl' => (string) $emv['acsURL']);
			if (isset($emv['creq'])) {
				$challenge['fields'] = array('creq' => (string) $emv['creq']);
			}
			else {
				$challenge['fields'] = array('PaReq' => (string) ($emv['PAReq'] ?? ''), 'MD' => (string) ($emv['MD'] ?? ''), 'TermUrl' => $this->getFrameUrl($attempt, 'challenge'));
				$attempt->raw['redsys']['md'] = (string) ($emv['MD'] ?? '');
			}
			$attempt->raw['redsys']['protocolVersion'] = (string) ($emv['protocolVersion'] ?? $version);
			$attempt->raw['redsys']['challenge'] = 1;
			$outcome = Commerce2PaymentOutcome::pending($orderNumber, 'Redsys: challenge', $attempt->raw);
			$outcome->clientPayload = $attempt->raw['clientPayload'] + $challenge;
			return $outcome;
		}

		return $this->resultOutcome($ctx, $attempt, $answer['params']);
	}

	/**
	 * The challenge's frame is closed: the webhook has the bank's answer and finished the sale. What it wrote counts.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @param object $attempt
	 * @return Commerce2PaymentOutcome
	 */
	protected function finishOutcome(Commerce2PaymentContext $ctx, $attempt) {

		if ($attempt->status === 'paid') {
			return Commerce2PaymentOutcome::paid($attempt->transaction_id, (float) $attempt->amount, (string) $attempt->currency, $attempt->raw);
		}
		if (in_array($attempt->status, array('failed', 'cancelled'), true)) {
			return $this->renewOutcome($ctx, $attempt, 'Redsys: declined after the challenge', false, 'card_declined');
		}

		// Not yet: the page asks the status
		return Commerce2PaymentOutcome::pending($attempt->transaction_id ?: null, 'Redsys: waiting for the challenge\'s answer', $attempt->raw);
	}

	/**
	 * Bizum, or Redsys's page for everything: the signed form, sent by the page's script.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @param object $attempt
	 * @param string $method
	 * @return Commerce2PaymentOutcome
	 */
	protected function redirectOutcome(Commerce2PaymentContext $ctx, $attempt, $method) {

		// Every try a new number: Redsys's page refuses one it has seen
		$orderNumber = $this->newOrderNumber();

		$params = $this->baseParams($ctx, $orderNumber) + array(
			'DS_MERCHANT_MERCHANTURL'      => $this->getNotificationUrl(),
			'DS_MERCHANT_URLOK'            => $ctx->returnUrl,
			'DS_MERCHANT_URLKO'            => $ctx->returnUrl.((strpos($ctx->returnUrl, '?') === false) ? '?' : '&').'redsys=ko',
			'DS_MERCHANT_CONSUMERLANGUAGE' => $this->getLanguageCode(),
			'DS_MERCHANT_PRODUCTDESCRIPTION' => mb_substr($this->getDescription($ctx), 0, 125),
		);
		if ($method === self::METHOD_BIZUM) {
			$params['DS_MERCHANT_PAYMETHODS'] = 'z';
		}
		KenedoObserver::triggerEvent('onCbxRedsysRequest', array(&$params, $ctx, 'redirect'));

		$encoded = self::base64Url(json_encode($params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

		$raw = $attempt->raw;
		$raw['redsys'] = array(
			'order'  => $orderNumber,
			'orders' => array_values(array_unique(array_merge((array) ($raw['redsys']['orders'] ?? array()), array($orderNumber)))),
			'page'   => $method,
		);

		$outcome = Commerce2PaymentOutcome::pending($orderNumber, 'Redsys: '.$method.' on Redsys\'s page', $raw);
		$outcome->clientPayload = $raw['clientPayload'] + array(
			'step'   => 'redirect',
			'action' => $this->getHost($ctx->testMode).'/sis/realizarPago',
			'fields' => array(
				'Ds_SignatureVersion'   => 'HMAC_SHA512_V2',
				'Ds_MerchantParameters' => $encoded,
				'Ds_Signature'          => self::sign($encoded, $orderNumber, (string) $ctx->settings->get('secret_key', ''), 'HMAC_SHA512_V2'),
			),
		);
		return $outcome;
	}

	// ================================================================================================
	// Callbacks
	// ================================================================================================

	/**
	 * The customer's return from Redsys's page, Redsys's online notification, and the frames of 3-D Secure.
	 *
	 * @throws Exception when the challenge's sale got no answer from Redsys: the frame's page says so, the payment stays open
	 */
	public function handleCallback(Commerce2PaymentCallback $req) {

		if ($req->source === Commerce2PaymentCallback::SOURCE_WEBHOOK) {
			$frame = (string) $req->param('redsys_frame', '');
			if ($frame !== '') {
				return $this->handleFrame($req, $frame);
			}
			return $this->handleNotification($req);
		}

		$attempt = $this->getAttempt('p.`order_id` = :id', (int) $req->orderId);
		if (!$attempt) {
			return Commerce2PaymentOutcome::pending(null, 'no Redsys payment');
		}

		// The terminal may send the result along ("Enviar parámetros en las URLs"): signed, it counts like the notification
		if ($req->param('Ds_MerchantParameters') !== null) {
			$message = $this->readSignedMessage($req->params, $attempt, $req->settings);
			if ($message !== null) {
				return $this->resultOutcome(null, $attempt, $message, $req->settings);
			}
		}

		if ($attempt->status === 'paid') {
			return Commerce2PaymentOutcome::paid($attempt->transaction_id, (float) $attempt->amount, (string) $attempt->currency, $attempt->raw);
		}

		// URLKO: Redsys's page ended without a payment. The notification may still bring money; a cancel never undoes it
		if ((string) $req->param('redsys', '') === 'ko') {
			$outcome = Commerce2PaymentOutcome::cancelled('Redsys: back without paying (URLKO)');
			$outcome->transactionId = $attempt->transaction_id ?: null;
			$outcome->raw = $attempt->raw;
			return $outcome;
		}

		return Commerce2PaymentOutcome::pending($attempt->transaction_id ?: null, 'Redsys: waiting for the notification', $attempt->raw);
	}

	/**
	 * Redsys's online notification (POST Ds_SignatureVersion, Ds_MerchantParameters, Ds_Signature). Answers 400 to a
	 * message that is not signed with the terminal's key, so that Redsys's log shows it.
	 *
	 * @param Commerce2PaymentCallback $req
	 * @return Commerce2PaymentOutcome
	 */
	protected function handleNotification(Commerce2PaymentCallback $req) {

		// Never an order named in the address
		$req->orderId = 0;
		$req->paymentId = 0;

		$params = $req->params;
		if (empty($params['Ds_MerchantParameters'])) {
			// Sent as JSON (REST notifications may be)
			$json = json_decode((string) $req->rawBody, true);
			$params = is_array($json) ? $json : array();
		}

		$decoded = self::decodeParams((string) ($params['Ds_MerchantParameters'] ?? ''));
		$attempt = $decoded ? $this->getAttempt('p.`id` = :id', $this->getPaymentIdFromMerchantData($decoded)) : null;

		if (!$attempt) {
			$ignored = Commerce2PaymentOutcome::pending(null, 'Redsys notification for no payment of this store');
			$ignored->ackBody = 'ignored';
			return $ignored;
		}

		$settings = $this->getSettingsOfAttempt($attempt, $req->settings);
		$message = $this->readSignedMessage($params, $attempt, $settings);
		if ($message === null) {
			$refused = Commerce2PaymentOutcome::pending(null, 'Redsys notification with a wrong signature');
			$refused->ackStatus = 400;
			$refused->ackBody = 'signature';
			return $refused;
		}

		$req->orderId = (int) $attempt->order_id;
		$req->paymentId = (int) $attempt->id;

		$outcome = $this->resultOutcome(null, $attempt, $message, $settings);

		// Only money counts for an earlier try of this payment, whose end says nothing about the try that followed, and for
		// a card on our page: the page has Redsys's answer, and may have a new order number for the next try already
		$isOnOurPage = empty($attempt->raw['redsys']['page']);
		$isEarlierTry = ((string) $message['Ds_Order'] !== (string) ($attempt->raw['redsys']['order'] ?? ''));
		if (($isOnOurPage || $isEarlierTry) && $outcome->status !== 'paid') {
			$ignored = Commerce2PaymentOutcome::pending(null, 'Redsys notification without money, about a card on our page or an earlier try');
			$ignored->ackBody = 'OK';
			$req->orderId = 0;
			return $ignored;
		}

		$outcome->ackBody = 'OK';
		return $outcome;
	}

	/**
	 * A frame of 3-D Secure posts to our webhook address: the issuer's 3DS Method is done, or the bank's challenge
	 * answers (cres, or PaRes for 3-D Secure 1). The answer is a page that tells the payment page, in the frame.
	 *
	 * @param Commerce2PaymentCallback $req
	 * @param string $frame method | challenge
	 * @return Commerce2PaymentOutcome
	 */
	protected function handleFrame(Commerce2PaymentCallback $req, $frame) {

		$req->orderId = 0;
		$req->paymentId = 0;

		$attempt = $this->getAttempt('p.`id` = :id', (int) $req->param('payment_id', 0));
		$valid = $attempt && hash_equals($this->getFrameKey($attempt), (string) $req->param('k', ''));

		if (!$valid || $frame !== 'challenge') {
			$outcome = Commerce2PaymentOutcome::pending(null, 'Redsys: 3DS Method done');
			$outcome->ackBody = $this->getFramePage(($frame === 'challenge') ? 'challenge' : 'method', $valid ? 'done' : 'unknown');
			$outcome->ackContentType = 'text/html; charset=utf-8';
			return $outcome;
		}

		$settings = $this->getSettingsOfAttempt($attempt, $req->settings);
		$redsys = (array) ($attempt->raw['redsys'] ?? array());

		$outcome = null;
		if ($attempt->status !== 'paid' && !empty($redsys['challenge']) && empty($redsys['challengeAnswered'])) {

			$version = (string) ($redsys['protocolVersion'] ?? '');
			$emv = (strpos($version, '2.') === 0)
				? array('threeDSInfo' => 'ChallengeResponse', 'protocolVersion' => $version, 'cres' => (string) $req->param('cres', ''))
				: array('threeDSInfo' => 'ChallengeResponse', 'protocolVersion' => $version, 'PARes' => (string) $req->param('PaRes', ''), 'MD' => (string) $req->param('MD', ($redsys['md'] ?? '')));

			$ctx = $this->contextOfAttempt($attempt, $settings);
			$params = $this->baseParams($ctx, (string) $redsys['order']) + array(
				'DS_MERCHANT_IDOPER'      => (string) $redsys['idOper'],
				'DS_MERCHANT_MERCHANTURL' => $this->getNotificationUrl(),
				'DS_MERCHANT_EMV3DS'      => $emv,
			);
			$answer = $this->rest($ctx, 'trataPeticionREST', $params, 'challenge');

			// One answer per challenge: a second post of the frame (the browser's back button) sends nothing
			$attempt->raw['redsys']['challengeAnswered'] = 1;

			if ($answer['error'] === '' && $answer['params']) {
				$outcome = $this->resultOutcome($ctx, $attempt, $answer['params'], $settings);
			}
			elseif ($answer['status'] === 0 || $answer['status'] >= 500) {
				KLog::log('Redsys gave no answer to the sale after the challenge of order '.(int) $attempt->order_id.' ('.$redsys['order'].'). Check the operation in Redsys\'s portal.', 'error');
				$outcome = Commerce2PaymentOutcome::pending((string) $redsys['order'], 'Redsys: no answer after the challenge', $attempt->raw);
			}
			else {
				$outcome = Commerce2PaymentOutcome::declined('Redsys refused the sale after the challenge: '.$answer['error'], 'card_declined', (string) $redsys['order'], $attempt->raw);
			}

			$req->orderId = (int) $attempt->order_id;
			$req->paymentId = (int) $attempt->id;
		}

		if (!$outcome) {
			$outcome = Commerce2PaymentOutcome::pending(null, 'Redsys: challenge answered before');
		}
		$outcome->ackBody = $this->getFramePage('challenge', 'done');
		$outcome->ackContentType = 'text/html; charset=utf-8';
		return $outcome;
	}

	/**
	 * The page in a 3-D Secure frame: it tells the payment page (the frame's parent) and shows nothing. To any origin:
	 * behind a public address for payment messages the frame's host is not the page's, and the message says only that
	 * a step is over - the page checks that it comes from its own frame and asks the server what happened.
	 *
	 * @param string $frame method | challenge
	 * @param string $state done | unknown
	 * @return string
	 */
	protected function getFramePage($frame, $state) {
		$message = json_encode(array('cbxRedsys' => $frame, 'state' => $state));
		return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>'.hsc(KText::_('COMMERCE2_PAYMENT_CARD_PROCESSING')).'</title></head><body>'
			.'<script>try { window.parent.postMessage('.$message.', \'*\'); } catch (e) {}</script></body></html>';
	}

	/**
	 * How the order's latest attempt stands: the ledger. Redsys cannot be asked over REST; a payment on its page learns
	 * its end from the notification.
	 */
	public function getPaymentStatus(Commerce2PaymentContext $ctx) {
		return parent::getPaymentStatus($ctx);
	}

	/**
	 * Nothing to end at Redsys: an operation on our page that has not been sent costs nothing, and one that has (a
	 * challenge open, Redsys's page) cannot be cancelled - it ends by itself.
	 */
	public function withdrawPayment(Commerce2PaymentContext $ctx) {
		$attempt = $this->getAttempt('p.`id` = :id', (int) $ctx->paymentId);
		if (!$attempt) {
			return false;
		}
		$redsys = (array) ($attempt->raw['redsys'] ?? array());
		return in_array($attempt->status, array('initiated', 'failed', 'cancelled'), true) || ($attempt->status === 'pending' && empty($redsys['challenge']) && empty($redsys['page']) && empty($redsys['authorized']));
	}

	// ================================================================================================
	// Outcomes
	// ================================================================================================

	/**
	 * A signed result of Redsys (REST answer, notification, return) as an outcome.
	 *
	 * @param Commerce2PaymentContext|null $ctx   For a new order number after a decline on our page; null elsewhere
	 * @param object $attempt
	 * @param array  $params  The decoded Ds_MerchantParameters
	 * @param object|null $settings
	 * @return Commerce2PaymentOutcome
	 */
	protected function resultOutcome($ctx, $attempt, array $params, $settings = null) {

		$order = (string) ($params['Ds_Order'] ?? '');
		$response = (string) ($params['Ds_Response'] ?? '');
		$code = (int) ltrim($response, '0');

		$raw = $attempt->raw;
		$raw['redsys']['result'] = array_intersect_key($params, array_flip(array('Ds_Order', 'Ds_Response', 'Ds_Amount', 'Ds_Currency', 'Ds_AuthorisationCode', 'Ds_SecurePayment', 'Ds_Card_Country', 'Ds_Card_Brand', 'Ds_ProcessedPayMethod', 'Ds_TransactionType', 'Ds_Date', 'Ds_Hour')));
		$attempt->raw = $raw;

		if ($response !== '' && ctype_digit($response) && $code >= 0 && $code <= 99 && in_array((string) ($params['Ds_TransactionType'] ?? '0'), array('0', ''), true)) {
			$currency = $this->getCurrencyLetters((string) ($params['Ds_Currency'] ?? ''));
			$amount = (int) ($params['Ds_Amount'] ?? 0);
			$major = (Commerce2PaymentService::toMinor(1, $currency) === 1) ? (float) $amount : $amount / 100;
			return Commerce2PaymentOutcome::paid($order, $major, $currency, $raw);
		}

		if ($code === self::RESPONSE_CANCELLED) {
			$outcome = Commerce2PaymentOutcome::cancelled('Redsys: cancelled by the customer');
			$outcome->transactionId = $order;
			$outcome->raw = $raw;
			return $outcome;
		}

		$message = 'Redsys declined the payment (Ds_Response '.$response.')';
		if ($ctx) {
			return $this->renewOutcome($ctx, $attempt, $message, false, 'card_declined', $order);
		}
		return Commerce2PaymentOutcome::declined($message, 'card_declined', $order ?: null, $raw);
	}

	/**
	 * Redsys did not take the request ({errorCode: SIS...}): nothing was charged. The card fields get a new order number.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @param object $attempt
	 * @param array  $answer rest()
	 * @return Commerce2PaymentOutcome
	 * @throws Exception when Redsys gave no answer: the sale may have happened, the page does not offer a second
	 */
	protected function refusedOutcome(Commerce2PaymentContext $ctx, $attempt, array $answer) {
		if ($answer['status'] === 0 || $answer['status'] >= 500) {
			throw new Exception('Redsys gave no answer for order '.$ctx->orderId.' (HTTP '.$answer['status'].').');
		}
		return $this->renewOutcome($ctx, $attempt, 'Redsys refused the request: '.$answer['error'], false, 'processing_error');
	}

	/**
	 * A try on our page is over without money, or the card fields need a fresh order number: the payload for the next try.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @param object $attempt
	 * @param string $message
	 * @param bool   $quiet    Not a decline: the page just mounts the fields again (status pending)
	 * @param string $declineCode
	 * @param string|null $transactionId
	 * @return Commerce2PaymentOutcome
	 */
	protected function renewOutcome(Commerce2PaymentContext $ctx, $attempt, $message, $quiet = true, $declineCode = 'card_declined', $transactionId = null) {

		$raw = $attempt->raw;
		$previous = (array) ($raw['clientPayload'] ?? array());
		unset($previous['used']);
		$raw['clientPayload'] = $this->buildClientPayload($ctx, $this->newOrderNumber(), $previous);
		unset($raw['redsys']['idOper'], $raw['redsys']['challenge'], $raw['redsys']['challengeAnswered'], $raw['redsys']['md'], $raw['redsys']['authorized']);

		if ($quiet) {
			$outcome = Commerce2PaymentOutcome::pending($attempt->transaction_id ?: null, $message, $raw);
			$outcome->clientPayload = $raw['clientPayload'] + array('step' => 'renew');
			return $outcome;
		}

		$outcome = Commerce2PaymentOutcome::declined($message, $declineCode, $transactionId ?: ($attempt->transaction_id ?: null), $raw);
		$outcome->clientPayload = $raw['clientPayload'];
		return $outcome;
	}

	// ================================================================================================
	// Requests and signatures
	// ================================================================================================

	/**
	 * What every request of a payment has.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @param string $orderNumber
	 * @return array
	 */
	protected function baseParams(Commerce2PaymentContext $ctx, $orderNumber) {
		return array(
			'DS_MERCHANT_ORDER'           => (string) $orderNumber,
			'DS_MERCHANT_MERCHANTCODE'    => trim((string) $ctx->settings->get('merchant_code', '')),
			'DS_MERCHANT_TERMINAL'        => trim((string) $ctx->settings->get('terminal', '')),
			'DS_MERCHANT_TRANSACTIONTYPE' => '0',
			'DS_MERCHANT_AMOUNT'          => (string) Commerce2PaymentService::toMinor($ctx->amount, $ctx->currency),
			'DS_MERCHANT_CURRENCY'        => $this->getCurrencyNumber($ctx->currency),
			'DS_MERCHANT_MERCHANTDATA'    => $this->getMerchantData($ctx->paymentId),
		);
	}

	/**
	 * A request to Redsys's REST interface, signed (HMAC_SHA512_V1), and its answer with the signature checked.
	 *
	 * @param Commerce2PaymentContext $ctx
	 * @param string $endpoint iniciaPeticionREST | trataPeticionREST
	 * @param array  $params
	 * @param string $step     For the event: start, auth, challenge
	 * @return array {status: int, params: array (decoded, signature checked), error: string ('' when signed params came)}
	 */
	protected function rest(Commerce2PaymentContext $ctx, $endpoint, array $params, $step) {

		KenedoObserver::triggerEvent('onCbxRedsysRequest', array(&$params, $ctx, $step));

		$key = (string) $ctx->settings->get('secret_key', '');
		$encoded = base64_encode(json_encode($params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
		$body = json_encode(array(
			'Ds_SignatureVersion'   => 'HMAC_SHA512_V1',
			'Ds_MerchantParameters' => $encoded,
			'Ds_Signature'          => self::sign($encoded, (string) $params['DS_MERCHANT_ORDER'], $key, 'HMAC_SHA512_V1'),
		));

		$response = Commerce2DelegatedHttp::request('POST', $this->getHost($ctx->testMode).'/sis/rest/'.$endpoint, array('Content-Type: application/json', 'Accept: application/json', 'User-Agent: ConfigBox'), $body);
		$answer = array('status' => (int) $response['status'], 'params' => array(), 'error' => '');

		$json = is_array($response['body']) ? $response['body'] : array();
		if (!self::isOk($response) || !empty($json['errorCode']) || empty($json['Ds_MerchantParameters'])) {
			$answer['error'] = (string) ($json['errorCode'] ?? ($response['error'] ?: 'HTTP '.$response['status']));
			KLog::log('Redsys '.$endpoint.' ('.$step.') for order '.$ctx->orderId.' answered '.$answer['error'].(isset($json['errorCodeDescription']) ? ': '.mb_substr((string) $json['errorCodeDescription'], 0, 200) : '').'.', 'error');
			return $answer;
		}

		$decoded = self::decodeParams((string) $json['Ds_MerchantParameters']);
		$order = (string) ($decoded['Ds_Order'] ?? $params['DS_MERCHANT_ORDER']);
		if (!$decoded || $order !== (string) $params['DS_MERCHANT_ORDER'] || !self::verify((string) $json['Ds_MerchantParameters'], (string) ($json['Ds_Signature'] ?? ''), $order, $key, (string) ($json['Ds_SignatureVersion'] ?? ''))) {
			$answer['error'] = 'signature';
			KLog::log('Redsys '.$endpoint.' for order '.$ctx->orderId.': the answer\'s signature does not match the secret key. Nothing was taken as paid.', 'error');
			return $answer;
		}

		$answer['params'] = $decoded;
		return $answer;
	}

	/**
	 * A signed message of Redsys (notification, return), checked: the payment's own order number, the right signature.
	 *
	 * @param array  $params  Ds_SignatureVersion, Ds_MerchantParameters, Ds_Signature
	 * @param object $attempt
	 * @param object $settings
	 * @return array|null The decoded parameters, null for a message that does not count
	 */
	protected function readSignedMessage(array $params, $attempt, $settings) {

		$encoded = (string) ($params['Ds_MerchantParameters'] ?? '');
		$decoded = self::decodeParams($encoded);
		$order = (string) ($decoded['Ds_Order'] ?? '');

		// The number the card fields hold counts as sent: the ledger lists it only once Redsys has answered, and the
		// notification may be faster, or the answer lost
		$sent = array_map('strval', (array) ($attempt->raw['redsys']['orders'] ?? array()));
		$sent[] = (string) ($attempt->raw['clientPayload']['order'] ?? '');

		if (!$decoded || $order === '' || !in_array($order, $sent, true)) {
			KLog::log('Redsys message for payment '.(int) $attempt->id.' names an order number it did not send ('.$order.').', 'payment');
			return null;
		}
		if (!self::verify($encoded, (string) ($params['Ds_Signature'] ?? ''), $order, (string) $settings->get('secret_key', ''), (string) ($params['Ds_SignatureVersion'] ?? ''))) {
			KLog::log('Redsys message for payment '.(int) $attempt->id.' ('.$order.'): wrong signature.', 'error');
			return null;
		}
		return $decoded;
	}

	/**
	 * Ds_Signature of Redsys's HMAC versions. The per-operation key is the order number, encrypted (AES-128-CBC, IV of
	 * zeros, PKCS#7) with the first 16 characters of the terminal's secret key; its base64 is the HMAC's key.
	 * V1 signs the base64 of the parameters and answers in base64url with padding; V2 signs base64url without padding.
	 * The legacy HMAC_SHA256_V1 (3DES) is checked for notifications of terminals still set to it.
	 *
	 * @param string $encoded     Ds_MerchantParameters as sent
	 * @param string $orderNumber
	 * @param string $secretKey
	 * @param string $version
	 * @return string
	 */
	public static function sign($encoded, $orderNumber, $secretKey, $version = 'HMAC_SHA512_V1') {

		if ($version === 'HMAC_SHA256_V1') {
			$key = base64_decode($secretKey);
			$block = str_pad((string) $orderNumber, (int) ceil(strlen((string) $orderNumber) / 8) * 8, "\0");
			$derived = openssl_encrypt($block, 'des-ede3-cbc', $key, OPENSSL_RAW_DATA | OPENSSL_NO_PADDING, str_repeat("\0", 8));
			return base64_encode(hash_hmac('sha256', $encoded, (string) $derived, true));
		}

		$derived = base64_encode((string) openssl_encrypt((string) $orderNumber, 'aes-128-cbc', str_pad(substr((string) $secretKey, 0, 16), 16, '0'), OPENSSL_RAW_DATA, str_repeat("\0", 16)));
		$signature = strtr(base64_encode(hash_hmac('sha512', $encoded, $derived, true)), '+/', '-_');
		// V2 (Redsys's page) is base64url without padding, as Redsys's example of the form has it; V1 (REST) keeps it
		return ($version === 'HMAC_SHA512_V2') ? rtrim($signature, '=') : $signature;
	}

	/**
	 * @param string $encoded
	 * @param string $signature
	 * @param string $orderNumber
	 * @param string $secretKey
	 * @param string $version As the message names it; V1 where it names none
	 * @return bool
	 */
	public static function verify($encoded, $signature, $orderNumber, $secretKey, $version) {
		if ($encoded === '' || $signature === '' || $secretKey === '') {
			return false;
		}
		$version = in_array($version, array('HMAC_SHA512_V1', 'HMAC_SHA512_V2', 'HMAC_SHA256_V1'), true) ? $version : 'HMAC_SHA512_V1';
		$normalize = function ($value) { return rtrim(strtr((string) $value, '+/', '-_'), '='); };
		return hash_equals($normalize(self::sign($encoded, $orderNumber, $secretKey, $version)), $normalize($signature));
	}

	/**
	 * @param string $encoded base64 or base64url
	 * @return array|null
	 */
	protected static function decodeParams($encoded) {
		$json = base64_decode(strtr((string) $encoded, '-_', '+/'), true);
		$decoded = ($json === false) ? null : json_decode($json, true);
		return is_array($decoded) ? $decoded : null;
	}

	/** @return string base64url without padding */
	protected static function base64Url($data) {
		return rtrim(strtr(base64_encode((string) $data), '+/', '-_'), '=');
	}

	/** @return bool */
	protected static function isOk(array $response) {
		return $response['status'] >= 200 && $response['status'] < 300;
	}

	// ================================================================================================
	// Helpers
	// ================================================================================================

	/** @return string Twelve digits, new for every try (Redsys refuses an order number it has seen on the terminal) */
	protected function newOrderNumber() {
		$number = (string) random_int(1, 9);
		for ($i = 0; $i < 11; $i++) {
			$number .= (string) random_int(0, 9);
		}
		return $number;
	}

	/** @return string */
	protected function getHost($testMode) {
		return $testMode ? self::HOST_TEST : self::HOST_LIVE;
	}

	/** @return string Where Redsys sends its online notification */
	protected function getNotificationUrl() {
		return ConfigboxPaymentUrls::canonicalWebhookUrl($this->getKey(), 'commerce2payment');
	}

	/**
	 * Where a 3-D Secure frame posts to: our webhook address (no session needed: the bank's post is cross-site), with
	 * the payment and a key only this store can make.
	 *
	 * @param object $attempt
	 * @param string $frame method | challenge
	 * @return string
	 */
	protected function getFrameUrl($attempt, $frame) {
		return $this->getNotificationUrl().'&redsys_frame='.rawurlencode($frame).'&payment_id='.(int) $attempt->id.'&k='.$this->getFrameKey($attempt);
	}

	/** @return string */
	protected function getFrameKey($attempt) {
		return substr(hash('sha256', 'redsys-frame|'.Commerce2PaymentService::getRequestKey((int) $attempt->id)), 0, 32);
	}

	/**
	 * DS_MERCHANT_MERCHANTDATA: the payment, and a key of this store, so that a message finds its payment and one of
	 * another store on the same terminal does not.
	 *
	 * @param int $paymentId
	 * @return string
	 */
	protected function getMerchantData($paymentId) {
		return 'cbx:'.(int) $paymentId.':'.substr(hash('sha256', 'redsys|'.Commerce2PaymentService::getRequestKey((int) $paymentId)), 0, 16);
	}

	/**
	 * @param array $params A decoded message
	 * @return int The payment its merchant data names, 0 for none of this store
	 */
	protected function getPaymentIdFromMerchantData(array $params) {
		$data = (string) ($params['Ds_MerchantData'] ?? '');
		// Redsys may give it back HTML-encoded
		$data = html_entity_decode(rawurldecode($data), ENT_QUOTES, 'UTF-8');
		if (!preg_match('/^cbx:(\d+):([0-9a-f]{16})$/', $data, $match)) {
			return 0;
		}
		return hash_equals($this->getMerchantData((int) $match[1]), $data) ? (int) $match[1] : 0;
	}

	/**
	 * What EMV 3DS asks of the browser, from the page's script (data.browser) and this request.
	 *
	 * @param array $data
	 * @return array
	 */
	protected function getBrowserData(array $data) {
		$browser = (array) ($data['browser'] ?? array());
		$int = function ($key, $max) use ($browser) { $value = (int) ($browser[$key] ?? 0); return (string) max(0, min($max, $value)); };
		return array(
			'browserAcceptHeader'      => mb_substr(KRequest::getServer('HTTP_ACCEPT', 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8'), 0, 2048) ?: 'text/html',
			'browserUserAgent'         => mb_substr(KRequest::getServer('HTTP_USER_AGENT', ''), 0, 2048),
			'browserJavaEnabled'       => 'false',
			'browserJavascriptEnabled' => 'true',
			'browserLanguage'          => mb_substr(preg_replace('/[^A-Za-z0-9-]/', '', (string) ($browser['language'] ?? '')), 0, 8) ?: 'en',
			'browserColorDepth'        => $int('colorDepth', 48),
			'browserScreenHeight'      => $int('screenHeight', 99999),
			'browserScreenWidth'       => $int('screenWidth', 99999),
			'browserTZ'                => (string) max(-840, min(840, (int) ($browser['timezone'] ?? 0))),
		);
	}

	/**
	 * The settings of the entry the payment began with - two Redsys entries (two terminals) each check their own
	 * signatures. The webhook's entry where the payment has none.
	 *
	 * @param object $attempt
	 * @param object $fallback
	 * @return object
	 */
	protected function getSettingsOfAttempt($attempt, $fallback) {
		if (empty($attempt->provider_id)) {
			return $fallback;
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_payment_provider` WHERE `id` = :id", array('id' => (int) $attempt->provider_id));
		$row = $db->loadObject();
		return $row ? Commerce2PaymentService::settingsOf($row) : $fallback;
	}

	/**
	 * The context of a payment for a request outside the page (the challenge's answer at the webhook).
	 *
	 * @param object $attempt
	 * @param object $settings
	 * @return Commerce2PaymentContext
	 */
	protected function contextOfAttempt($attempt, $settings) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order` WHERE `id` = :id", array('id' => (int) $attempt->order_id));
		$order = $db->loadObject();
		$ctx = $order ? Commerce2PaymentService::contextForOrder($order) : null;

		if (!$ctx) {
			$ctx = new Commerce2PaymentContext();
			$ctx->orderId = (int) $attempt->order_id;
		}
		// The attempt's own amount, entry and environment
		$ctx->paymentId = (int) $attempt->id;
		$ctx->amount = (float) $attempt->amount;
		$ctx->currency = (string) $attempt->currency;
		$ctx->settings = $settings;
		$db->setPreparedQuery("SELECT `test_mode` FROM `#__cbx_payment_provider` WHERE `id` = :id", array('id' => (int) $attempt->provider_id));
		$testMode = $db->loadResult();
		$ctx->testMode = ($testMode === null) ? (bool) $ctx->testMode : (bool) $testMode;
		return $ctx;
	}

	/**
	 * A ledger row of ours, with its decoded raw_response.
	 *
	 * @param string $condition
	 * @param int    $id
	 * @return object|null The cbx_payment row plus raw (array)
	 */
	protected function getAttempt($condition, $id) {
		if ((int) $id <= 0) {
			return null;
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT p.* FROM `#__cbx_payment` AS p WHERE ".$condition." AND p.`provider_key` = :key ORDER BY p.`id` DESC LIMIT 1", array('id' => (int) $id, 'key' => $this->getKey()));
		$attempt = $db->loadObject();
		if (!$attempt) {
			return null;
		}
		$raw = json_decode((string) $attempt->raw_response, true);
		$attempt->raw = is_array($raw) ? $raw : array();
		return $attempt;
	}

	/** @return string What Redsys's page shows as the purchase */
	protected function getDescription(Commerce2PaymentContext $ctx) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order` WHERE `id` = :id", array('id' => (int) $ctx->orderId));
		$order = $db->loadObject();
		return ($order && ConfigboxCommerce2Provisional::isProvisional($order))
			? KText::_('COMMERCE2_PAYMENT_YOUR_ORDER', 'Your order')
			: KText::sprintf('COMMERCE2_PAYMENT_STRIPE_LINE_NAME', $ctx->orderNumber);
	}

	/** @return string Redsys's number of the page's language (DS_MERCHANT_CONSUMERLANGUAGE, inSite); English where it has none */
	protected function getLanguageCode() {
		$codes = array('es' => '1', 'en' => '2', 'ca' => '3', 'fr' => '4', 'de' => '5', 'nl' => '6', 'it' => '7', 'sv' => '8', 'pt' => '9', 'pl' => '11', 'gl' => '12', 'eu' => '13',
			'bg' => '100', 'zh' => '156', 'hr' => '191', 'cs' => '203', 'da' => '208', 'et' => '233', 'fi' => '246', 'el' => '300', 'hu' => '348', 'ja' => '392', 'ko' => '410',
			'lv' => '428', 'lt' => '440', 'mt' => '470', 'ro' => '642', 'ru' => '643', 'sk' => '703', 'sl' => '705', 'tr' => '792');
		$language = strtolower(substr((string) KText::getLanguageTag(), 0, 2));
		return $codes[$language] ?? '2';
	}

	/** @return array ISO 4217 letters => numbers; a store adds its own with onCbxRedsysCurrencies(&$codes) */
	protected function getCurrencyNumbers() {
		static $codes = null;
		if ($codes === null) {
			$codes = array('EUR' => '978', 'USD' => '840', 'GBP' => '826', 'CHF' => '756', 'JPY' => '392', 'SEK' => '752', 'NOK' => '578', 'DKK' => '208', 'PLN' => '985',
				'CZK' => '203', 'HUF' => '348', 'RON' => '946', 'BGN' => '975', 'ISK' => '352', 'CAD' => '124', 'AUD' => '036', 'NZD' => '554', 'MXN' => '484', 'BRL' => '986',
				'ARS' => '032', 'CLP' => '152', 'COP' => '170', 'PEN' => '604', 'UYU' => '858', 'CNY' => '156', 'HKD' => '344', 'SGD' => '702', 'INR' => '356', 'KRW' => '410',
				'TRY' => '949', 'ZAR' => '710', 'AED' => '784', 'SAR' => '682', 'ILS' => '376', 'MAD' => '504', 'RUB' => '643');
			KenedoObserver::triggerEvent('onCbxRedsysCurrencies', array(&$codes));
		}
		return $codes;
	}

	/** @return string '' for a currency without a number */
	protected function getCurrencyNumber($letters) {
		return (string) ($this->getCurrencyNumbers()[strtoupper((string) $letters)] ?? '');
	}

	/** @return string '' for an unknown number */
	protected function getCurrencyLetters($number) {
		$found = array_search(str_pad(ltrim((string) $number, '0'), 3, '0', STR_PAD_LEFT), $this->getCurrencyNumbers(), true);
		return ($found === false) ? '' : (string) $found;
	}

}
