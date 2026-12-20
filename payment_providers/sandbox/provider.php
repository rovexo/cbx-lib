<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderSandbox — a self-contained mock card processor that exercises EVERY on-page flow shape,
 * with NO external SDK or keys, so the whole framework is end-to-end testable on a dev site. It also stands in
 * for "what a real integration looks like" for each flow, minus the actual network calls.
 *
 * The `input_mode` setting selects the flow the bridge drives (getClientAssets tells the client which handler
 * to use):
 *   - 'element'  — CLIENT-CONFIRM: card fields on our page; the client "confirms" (a mocked 3DS step) then
 *                  POSTs the intent id to the confirm endpoint; confirmPayment() verifies + settles.
 *   - 'tokenize' — TOKENIZE → SERVER CHARGE: the client tokenizes the card and POSTs an opaque token; the
 *                  SERVER "charges" the token in confirmPayment() and settles (Braintree/Authorize.Net shape).
 *   - 'poll'     — ASYNC: the client shows "processing…" and polls the status endpoint; the payment settles
 *                  out-of-band (here: a simulated webhook / a time-based flip in getPaymentStatus).
 *
 * A test card number decides the outcome (the mock's "issuer"): a PAN ending 0002 declines; anything else
 * succeeds. 3DS is simulated by the client handler, not a real challenge.
 */
class Commerce2ProviderSandbox extends Commerce2PaymentProviderBase implements Commerce2DelegatedPaymentProvider {

	public function getKey() {
		return 'sandbox';
	}

	public function getTitle() {
		return KText::_('COMMERCE2_PAYMENT_SANDBOX_TITLE');
	}

	public function getSettingKeys() {
		return array('input_mode');
	}

	public function isConfigured($settings) {
		return true; // the mock needs no keys
	}

	public function isTestMode($settings) {
		return true;
	}

	public function getInputMode() {
		return 'embedded'; // always an on-page step (the exact shape is per-order from settings)
	}

	protected function mode($settings) {
		$m = $settings->get('input_mode', 'element');
		return in_array($m, array('element', 'tokenize', 'poll'), true) ? $m : 'element';
	}

	public function getClientAssets($settings) {
		// No SDK; the bridge's built-in handlers drive the mock. `flow` tells the client which shape to run.
		return array(
			'scripts' => array(),
			'config'  => array('flow' => $this->mode($settings)),
		);
	}

	/**
	 * Start the on-page flow. For every mode we hand the bridge a client payload with the flow shape + a mock
	 * "intent" reference; the actual settle happens in confirmPayment (element/tokenize) or getPaymentStatus
	 * (poll).
	 */
	public function startPayment(Commerce2PaymentContext $ctx) {

		$mode = $this->mode($ctx->settings);
		$ref = 'sbx_'.$ctx->orderId.'_'.substr(md5($ctx->orderNumber.$ctx->paymentId), 0, 10);

		if ($mode === 'poll') {
			// Async: nothing to confirm on the client; it just polls. Stamp a "started at" so getPaymentStatus
			// can flip to paid after a short delay (simulating an out-of-band settle).
			$this->rememberStart($ctx->orderId);
			return Commerce2PaymentResult::embedded(array('flow' => 'poll', 'reference' => $ref), 'pending');
		}

		// element / tokenize: the client collects card details, then posts to /confirm.
		return Commerce2PaymentResult::embedded(array('flow' => $mode, 'reference' => $ref), 'pending');
	}

	/**
	 * ON-PAGE confirm for element / tokenize. The client posts either an intent id (element) or a token
	 * (tokenize) plus the test PAN's last digits (so the mock "issuer" can decline 0002). The SERVER decides
	 * paid/declined — the client's word is never trusted.
	 */
	public function confirmPayment(Commerce2PaymentContext $ctx, $client) {

		// The client encodes the card outcome into the token/intent (a mock stand-in for the processor result).
		$credential = '';
		if (!empty($client['token']))      { $credential = (string) $client['token']; }
		elseif (!empty($client['intent_id'])) { $credential = (string) $client['intent_id']; }

		if ($credential === '') {
			return Commerce2PaymentOutcome::failed('no payment credential');
		}

		// Decline when the mock credential marks a declined test card (…_decline), else settle for the frozen
		// amount. A real provider would call its API here; the sandbox decides locally.
		if (strpos($credential, '_decline') !== false) {
			return Commerce2PaymentOutcome::failed(KText::_('COMMERCE2_PAYMENT_CARD_ERROR'));
		}

		$txn = 'sbxtxn_'.$ctx->orderId.'_'.substr(md5($credential), 0, 12);
		return Commerce2PaymentOutcome::paid($txn, $ctx->amount, $ctx->currency, array('sandbox' => true, 'credential' => $credential));
	}

	/** Only /confirm or the poll settles it, and neither is asked once the cart is ordered. */
	public function withdrawPayment(Commerce2PaymentContext $ctx) { return true; }

	/**
	 * ASYNC poll: settle a short moment after start (simulating an out-of-band webhook), so the "processing…"
	 * UI resolves on a later poll. Uses a per-order sysvar stamp instead of wall-clock helpers.
	 */
	public function getPaymentStatus(Commerce2PaymentContext $ctx) {

		// Already paid (a real webhook/confirm beat us here)?
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `paid` FROM `#__cbx_order` WHERE `id` = ".(int) $ctx->orderId);
		if ((int) $db->loadResult() === 1) {
			return Commerce2PaymentOutcome::paid('sbxtxn_'.$ctx->orderId, $ctx->amount, $ctx->currency);
		}

		// The mock settles on the 2nd+ poll (start stamped a counter; each poll bumps it).
		$polls = $this->bumpPolls($ctx->orderId);
		if ($polls >= 2) {
			return Commerce2PaymentOutcome::paid('sbxtxn_'.$ctx->orderId, $ctx->amount, $ctx->currency, array('sandbox' => true, 'settled_via' => 'poll'));
		}
		return Commerce2PaymentOutcome::pending(null, 'processing');
	}

	// --- Delegated payment (AI agents) ----------------------------------------------------------------
	//
	// Every credential type, decided locally like the card flows: a token (or network token number)
	// containing "decline" declines (card_declined), "insufficient" declines (insufficient_funds), "3ds"
	// needs the buyer (the store's own payment page for the order stands in for the issuer's challenge);
	// anything else is paid for the frozen amount.

	public function getDelegatedCredentialTypes($settings) {
		return array(Commerce2DelegatedCredential::TYPE_SHARED_PAYMENT_TOKEN, Commerce2DelegatedCredential::TYPE_GOOGLE_PAY, Commerce2DelegatedCredential::TYPE_NETWORK_TOKEN);
	}

	public function getDelegatedHandlerConfig($type, $settings) {
		if ($type === Commerce2DelegatedCredential::TYPE_GOOGLE_PAY) {
			return array('gateway' => 'cbxsandbox', 'gateway_merchant_id' => 'sandbox', 'environment' => 'TEST');
		}
		return array('psp' => 'cbxsandbox', 'environment' => 'TEST');
	}

	public function chargeDelegatedCredential(Commerce2PaymentContext $ctx, Commerce2DelegatedCredential $credential) {

		$marker = strtolower($credential->token.' '.$credential->number);
		$txn = 'sbxdlg_'.$ctx->orderId.'_'.$ctx->paymentId;

		if ($credential->type === Commerce2DelegatedCredential::TYPE_NETWORK_TOKEN && $credential->cryptogram === '') {
			return Commerce2PaymentOutcome::declined('A network token needs its cryptogram.', 'invalid_cryptogram');
		}
		if (strpos($marker, 'insufficient') !== false) {
			return Commerce2PaymentOutcome::declined('The card has insufficient funds.', 'insufficient_funds', $txn, array('sandbox' => true));
		}
		if (strpos($marker, 'decline') !== false || substr($credential->number, -4) === '0002') {
			return Commerce2PaymentOutcome::declined('The card was declined.', 'card_declined', $txn, array('sandbox' => true));
		}
		if (strpos($marker, '3ds') !== false) {
			$url = KenedoPlatform::p()->getUrlBase().'/index.php?option=com_configbox&controller=commerce2payment&task=bridge&order_id='.(int) $ctx->orderId;
			return Commerce2PaymentOutcome::requiresAction($txn, $url, array('sandbox' => true, 'next_action' => 'redirect_to_url'));
		}

		return Commerce2PaymentOutcome::paid($txn, $ctx->amount, $ctx->currency, array('sandbox' => true, 'credentialType' => $credential->type));
	}

	public function refundDelegatedPayment($payment, $settings) {
		return Commerce2PaymentOutcome::refunded($payment->transaction_id, array('sandbox' => true, 'refund' => 'sbxre_'.(int) $payment->id));
	}

	public function cancelDelegatedPayment($payment, $settings) {
		return Commerce2PaymentOutcome::cancelled('canceled in the sandbox');
	}

	// --- mock async state (a small sysvar counter per order) ----------------------------------------

	protected function rememberStart($orderId) {
		$this->setPolls($orderId, 0);
	}

	protected function bumpPolls($orderId) {
		$n = $this->getPolls($orderId) + 1;
		$this->setPolls($orderId, $n);
		return $n;
	}

	protected function getPolls($orderId) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `v` FROM `#__cbx_commerce2_sysvar` WHERE `k` = '".$db->getEscaped('sandbox_polls_'.(int) $orderId)."'");
		return (int) $db->loadResult();
	}

	protected function setPolls($orderId, $n) {
		$db = KenedoPlatform::getDb();
		$k = $db->getEscaped('sandbox_polls_'.(int) $orderId);
		$db->setQuery("INSERT INTO `#__cbx_commerce2_sysvar` (`k`, `v`) VALUES ('".$k."', '".(int) $n."')
			ON DUPLICATE KEY UPDATE `v` = '".(int) $n."'");
		$db->query();
	}

}
