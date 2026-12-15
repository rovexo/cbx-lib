<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Authorize.net — the US/Canada workhorse, via Accept Hosted: their PCI SAQ A path where the
 * customer pays on a page Authorize.net serves. Their hosted page takes a one-time page TOKEN by
 * form POST, which is why the framework's `post` step (the gateway bridge) exists — begin() fetches
 * the token over the JSON API and hands back the form the bridge submits.
 *
 * Settlement: the WEBHOOK is authoritative (net.authorize.payment.authcapture.created, HMAC-SHA512
 * over the raw body in X-ANET-Signature — invariant 5's raw-body rule matters doubly here because
 * their JSON re-encodes ambiguously). The browser return carries no facts and verifyReturn reports
 * none; polling goes through getTransactionDetails. The order reference rides in invoiceNumber.
 *
 * Sandbox: self-serve at developer.authorize.net — api login id + transaction key + signature key,
 * endpoints apitest.authorize.net / test.authorize.net (page).
 *
 * @see docs/technical/com_configbox_payments.md §3 (F1), §13
 */
class ConfigboxPaymentProviderAuthorizenet extends ConfigboxPaymentProvider {

	public function getKey() {
		return 'authorizenet';
	}

	public function getTitle() {
		return 'Authorize.net';
	}

	public function getFlow($settings) {
		return ConfigboxPaymentFlow::REDIRECT;
	}

	public function getConfigFields() {
		return array(
			$this->productInfoField('PAYMENTS_ANET_PRODUCT'),
			array('name' => 'api_login_id', 'type' => 'text', 'label' => KText::_('PAYMENTS_ANET_LOGIN_ID'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_ANET_LOGIN_ID_HELP')),
			array('name' => 'transaction_key', 'type' => 'secret', 'label' => KText::_('PAYMENTS_ANET_TRANSACTION_KEY'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_ANET_TRANSACTION_KEY_HELP')),
			array('name' => 'signature_key', 'type' => 'secret', 'label' => KText::_('PAYMENTS_ANET_SIGNATURE_KEY'),
				'helpText' => KText::_('PAYMENTS_ANET_SIGNATURE_KEY_HELP')),
			array('name' => 'test_mode', 'type' => 'select', 'label' => KText::_('PAYMENTS_TEST_MODE'), 'default' => '1',
				'choices' => array('1' => KText::_('PAYMENTS_ANET_MODE_SANDBOX'), '0' => KText::_('PAYMENTS_ANET_MODE_LIVE')),
				'helpText' => KText::_('PAYMENTS_TEST_MODE_HELP')),
			$this->webhookUrlInfoField(),
		);
	}

	public function isConfigured($settings) {
		return trim((string) $settings->get('api_login_id', '')) !== ''
			&& trim((string) $settings->get('transaction_key', '')) !== '';
	}

	public function getConfigurationProblem($settings) {
		if (trim((string) $settings->get('api_login_id', '')) === '' || trim((string) $settings->get('transaction_key', '')) === '') {
			return KText::_('PAYMENTS_ANET_PROBLEM_CREDENTIALS');
		}
		if (trim((string) $settings->get('signature_key', '')) === '') {
			// Works without one - but settlement then rests on polling alone, worth saying.
			return KText::_('PAYMENTS_ANET_PROBLEM_SIGNATURE');
		}
		return '';
	}

	public function supportsWebhook() {
		return true;
	}

	public function supportsPolling() {
		return true;
	}

	protected static function apiUrl($settings) {
		return ((int) $settings->get('test_mode', 1) === 1)
			? 'https://apitest.authorize.net/xml/v1/request.api'
			: 'https://api.authorize.net/xml/v1/request.api';
	}

	protected static function pageUrl($settings) {
		return ((int) $settings->get('test_mode', 1) === 1)
			? 'https://test.authorize.net/payment/payment'
			: 'https://accept.authorize.net/payment/payment';
	}

	public function begin(ConfigboxPaymentContext $ctx) {

		$request = array('getHostedPaymentPageRequest' => array(
			'merchantAuthentication' => array(
				'name' => trim((string) $ctx->settings->get('api_login_id', '')),
				'transactionKey' => trim((string) $ctx->settings->get('transaction_key', '')),
			),
			'transactionRequest' => array(
				'transactionType' => 'authCaptureTransaction',
				'amount' => ConfigboxPaymentUrls::toMajorString($ctx->amountMinor, $ctx->currency),
				'order' => array(
					'invoiceNumber' => substr($ctx->orderNumber, 0, 20),
					'description' => substr(KText::sprintf('PAYMENTS_ORDER_LINE_NAME', $ctx->orderNumber), 0, 255),
				),
			),
			'hostedPaymentSettings' => array('setting' => array(
				array('settingName' => 'hostedPaymentReturnOptions', 'settingValue' => json_encode(array(
					'showReceipt' => false,
					'url' => $ctx->returnUrl,
					'urlText' => 'Continue',
					'cancelUrl' => $ctx->cancelUrl,
					'cancelUrlText' => 'Cancel',
				))),
				array('settingName' => 'hostedPaymentButtonOptions', 'settingValue' => json_encode(array('text' => 'Pay'))),
				array('settingName' => 'hostedPaymentOrderOptions', 'settingValue' => json_encode(array('show' => true))),
			)),
		));

		$response = self::api($ctx->settings, $request);

		if ($response === false || empty($response['token'])) {
			return ConfigboxPaymentStep::fail(KText::_('PAYMENTS_START_FAILED'),
				array('api' => 'getHostedPaymentPage', 'response' => $response));
		}

		// No provider ref yet - Authorize.net mints the transaction id only when the customer pays;
		// the webhook carries it and invoiceNumber ties it back to the order.
		return ConfigboxPaymentStep::post(self::pageUrl($ctx->settings), array('token' => $response['token']), '',
			array('api' => 'getHostedPaymentPage'));

	}

	public function verifyReturn(ConfigboxPaymentContext $ctx, $request) {
		// The return redirect carries no verifiable facts; the webhook (or poll) settles. The
		// customer lands on /payment-pending/ which polls its way to the truth.
		return ConfigboxPaymentOutcome::none('Authorize.net return carries no facts; webhook/poll settle');
	}

	public function handleWebhook($rawBody, $headers, $settings) {

		$signatureKey = trim((string) $settings->get('signature_key', ''));
		if ($signatureKey === '') {
			return ConfigboxPaymentWebhookResult::refused('no signature key configured');
		}

		// Their header value reads "sha512=HEX"; the MAC is HMAC-SHA512 over the RAW body.
		$header = '';
		foreach ($headers as $name => $value) {
			if (strtolower($name) === 'x-anet-signature') {
				$header = is_array($value) ? (string) reset($value) : (string) $value;
			}
		}
		$expected = 'sha512=' . strtoupper(hash_hmac('sha512', (string) $rawBody, $signatureKey));
		if ($header === '' || !hash_equals(strtoupper($expected), strtoupper($header))) {
			return ConfigboxPaymentWebhookResult::refused('X-ANET-Signature missing or wrong');
		}

		$event = json_decode((string) $rawBody, true);
		if (!is_array($event) || empty($event['eventType']) || empty($event['payload'])) {
			return ConfigboxPaymentWebhookResult::refused('payload is not an Authorize.net event');
		}

		$payload = $event['payload'];
		$transId = isset($payload['id']) ? (string) $payload['id'] : '';
		$eventId = isset($event['notificationId']) ? (string) $event['notificationId'] : md5((string) $rawBody);

		if (strpos((string) $event['eventType'], 'net.authorize.payment.') !== 0 || $transId === '') {
			return ConfigboxPaymentWebhookResult::ignored('not a payment event');
		}

		// Accept Hosted mints the transaction id only when the customer pays, so our payment row
		// carries no provider_ref the dispatcher could resolve by. The transaction's invoiceNumber
		// is the CBX order id (set at begin) - resolve the payment through it and hand the id over.
		$details = self::transactionDetails($settings, $transId);
		$invoice = isset($details['transaction']['order']['invoiceNumber']) ? (string) $details['transaction']['order']['invoiceNumber'] : '';
		$outcome = self::outcomeFromDetails($details, $transId);

		if ($outcome->state === '') {
			return ConfigboxPaymentWebhookResult::ignored('transaction not decisive: '.$outcome->message);
		}

		$result = ConfigboxPaymentWebhookResult::resolved($transId, 'authorizenet:'.$eventId, $outcome);
		if (ctype_digit($invoice)) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery(
				"SELECT `id` FROM `#__configbox_payments` WHERE `order_id` = :oid AND `provider` = 'authorizenet' ORDER BY `id` DESC LIMIT 1",
				array('oid' => (int) $invoice));
			$result->paymentId = (int) $db->loadResult();
		}
		$result->logPayload = array('eventType' => $event['eventType'], 'invoiceNumber' => $invoice);
		return $result;

	}

	public function poll($payment, $settings) {

		$transId = (string) $payment->provider_ref;

		// Before the customer pays there is no transaction id anywhere on our side. The unsettled
		// list carries invoiceNumber (= our order id), so a poll can still find the transaction the
		// hosted page created - the cron backstop works even if the webhook never arrives.
		if ($transId === '') {
			$list = self::api($settings, array('getUnsettledTransactionListRequest' => array(
				'merchantAuthentication' => array(
					'name' => trim((string) $settings->get('api_login_id', '')),
					'transactionKey' => trim((string) $settings->get('transaction_key', '')),
				),
				'sorting' => array('orderBy' => 'submitTimeUTC', 'orderDescending' => true),
				'paging' => array('limit' => 100, 'offset' => 1),
			)));
			if (is_array($list) && !empty($list['transactions'])) {
				foreach ($list['transactions'] as $t) {
					if (isset($t['invoiceNumber']) && (string) $t['invoiceNumber'] === (string) $payment->order_id) {
						$transId = (string) $t['transId'];
						break;
					}
				}
			}
			if ($transId === '') {
				return ConfigboxPaymentOutcome::none('No Authorize.net transaction for order '.$payment->order_id.' yet');
			}
		}

		return self::outcomeFromDetails(self::transactionDetails($settings, $transId), $transId);

	}

	/** getTransactionDetails - the one fact-finder webhook and poll share. */
	protected static function transactionDetails($settings, $transId) {

		return self::api($settings, array('getTransactionDetailsRequest' => array(
			'merchantAuthentication' => array(
				'name' => trim((string) $settings->get('api_login_id', '')),
				'transactionKey' => trim((string) $settings->get('transaction_key', '')),
			),
			'transId' => $transId,
		)));

	}

	protected static function outcomeFromDetails($details, $transId) {

		if ($details === false || empty($details['transaction']['transactionStatus'])) {
			return ConfigboxPaymentOutcome::none('Authorize.net transaction fetch failed');
		}

		$t = $details['transaction'];
		$status = (string) $t['transactionStatus'];
		// getTransactionDetails reports no currency (an Authorize.net account processes one, and
		// every currency they support is 2-decimal) - convert at 2 decimals and assert the amount
		// only; an empty reportedCurrency skips the currency half of the honesty check.
		$amountMinor = isset($t['authAmount'])
			? ConfigboxPaymentUrls::toMinorUnits((string) $t['authAmount'], 'USD')
			: null;

		// capturedPendingSettlement means the card is charged - money is committed even though the
		// batch has not settled with the bank yet. That IS "paid" in shop terms.
		if (in_array($status, array('capturedPendingSettlement', 'settledSuccessfully'), true)) {
			return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::SETTLED, $transId,
				$amountMinor, '', 'Authorize.net status: '.$status, $t);
		}
		if (in_array($status, array('declined', 'voided', 'generalError', 'failedReview'), true)) {
			return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::FAILED, $transId,
				null, '', 'Authorize.net status: '.$status, $t);
		}

		return ConfigboxPaymentOutcome::none('Authorize.net status: '.$status);

	}

	protected static function api($settings, $request) {

		$ch = curl_init(self::apiUrl($settings));
		curl_setopt_array($ch, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 20,
			CURLOPT_POST => true,
			CURLOPT_HTTPHEADER => array('Content-Type: application/json'),
			CURLOPT_POSTFIELDS => json_encode($request),
		));
		$body = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		curl_close($ch);

		if ($body === false || $code >= 400) {
			KLog::log('Authorize.net API answered '.$code.': '.substr((string) $body, 0, 500), 'error', '', 'payments');
			return false;
		}

		// Their JSON arrives with a UTF-8 BOM - strip it or json_decode returns null.
		$decoded = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', (string) $body), true);

		if (!is_array($decoded) || (isset($decoded['messages']['resultCode']) && $decoded['messages']['resultCode'] !== 'Ok')) {
			KLog::log('Authorize.net API refused: '.substr((string) $body, 0, 500), 'error', '', 'payments');
			return false;
		}
		return $decoded;

	}

}
