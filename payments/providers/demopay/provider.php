<?php
defined('CB_VALID_ENTRY') or die();

/**
 * DemoPay — the fake PSP, and the reference implementation of the provider contract.
 *
 * Three jobs: give devs and demos a PSP that always works offline; give the E2E suite deterministic
 * journeys for every flow; and be the file you read to learn the contract. It deliberately walks
 * the SAME paths a real PSP does — its "hosted page" is a real page, its webhook is a real signed
 * POST to the real endpoint — so a test through DemoPay proves the framework, not a shortcut.
 *
 * Card semantics (test-mode classics):
 *   4242 4242 4242 4242  succeeds immediately (settled on return-verify)
 *   4000 0000 0000 0002  declined
 *   4000 0000 0000 0341  accepted but settles ASYNC: return leaves the payment pending, and
 *                        settlement arrives only via the signed webhook (tests drive it)
 */
class ConfigboxPaymentProviderDemopay extends ConfigboxPaymentProvider {

	public function getKey() {
		return 'demopay';
	}

	public function getTitle() {
		return KText::_('PAYMENTS_DEMOPAY_TITLE', 'DemoPay (test provider)');
	}

	public function getFlow($settings) {
		$flow = $settings->get('flow', ConfigboxPaymentFlow::REDIRECT);
		return in_array($flow, array(ConfigboxPaymentFlow::REDIRECT, ConfigboxPaymentFlow::ONSITE, ConfigboxPaymentFlow::INSTRUCTIONS), true)
			? $flow : ConfigboxPaymentFlow::REDIRECT;
	}

	public function getClientModuleId() {
		return 'configbox/payments/demopay';
	}

	public function getConfigFields() {
		return array(
			$this->productInfoField('PAYMENTS_DEMOPAY_PRODUCT'),
			array('name' => 'flow', 'type' => 'select', 'label' => KText::_('PAYMENTS_DEMOPAY_FLOW'), 'default' => 'redirect',
				'helpText' => KText::_('PAYMENTS_DEMOPAY_FLOW_HELP'),
				'choices' => array(
					'redirect' => KText::_('PAYMENTS_FLOW_REDIRECT'),
					'onsite' => KText::_('PAYMENTS_FLOW_ONSITE'),
					'instructions' => KText::_('PAYMENTS_FLOW_INSTRUCTIONS'),
				)),
			array('name' => 'shared_secret', 'type' => 'secret', 'label' => KText::_('PAYMENTS_DEMOPAY_SHARED_SECRET'),
				'helpText' => KText::_('PAYMENTS_DEMOPAY_SHARED_SECRET_HELP')),
			array('name' => 'test_mode', 'type' => 'info', 'label' => '', 'default' => '1',
				'helpText' => KText::_('PAYMENTS_DEMOPAY_ALWAYS_TEST')),
		);
	}

	public function isConfigured($settings) {
		// The webhook signature needs the secret; without one only the card-return paths work,
		// which is not the contract this provider exists to demonstrate.
		return trim((string) $settings->get('shared_secret', '')) !== '';
	}

	public function supportsWebhook() {
		return true;
	}

	public function supportsPolling() {
		return true;
	}

	public function begin(ConfigboxPaymentContext $ctx) {

		$flow = $this->getFlow($ctx->settings);
		$reference = 'DP-'.$ctx->paymentId.'-'.strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));

		if ($flow === ConfigboxPaymentFlow::INSTRUCTIONS) {
			return ConfigboxPaymentStep::instructions(array(
				'kind'      => 'demopay',
				'headline'  => KText::_('PAYMENTS_DEMOPAY_TRANSFER_HEADLINE'),
				'lines'     => array(
					KText::_('Account holder').': DemoPay Test Shop',
					'IBAN: DE00 0000 0000 0000 0000 00',
					KText::_('Reference').': '.$reference,
				),
				'reference' => $reference,
			), $reference);
		}

		if ($flow === ConfigboxPaymentFlow::ONSITE) {
			// A real PSP hands back a client token here; DemoPay's "token" is just the payment id
			// signed with the shared secret, verified again server-side on confirm.
			return ConfigboxPaymentStep::onsite(array(
				'provider'  => 'demopay',
				'paymentId' => $ctx->paymentId,
				// Where the client module form-posts the card: the same session-free charge
				// endpoint the hosted page uses, which records the decision and redirects to the
				// nonce-gated return — confirmation resolves server-side, per the §11 contract.
				'submitUrl' => ConfigboxPaymentUrls::absolute(
					'index.php?option=com_configbox&controller=paymentgateway&task=demopaySubmitCard'),
				'confirmUrl' => ConfigboxPaymentUrls::withParams($ctx->returnUrl, array()),
				'clientToken' => hash_hmac('sha256', 'onsite:'.$ctx->paymentId, (string) $ctx->settings->get('shared_secret')),
				// F3: wallets are an onsite PRESENTMENT (spec §3) — the module renders the button,
				// the charge path is the card path with a wallet token.
				'wallets' => array('demowallet'),
			), 'dp_onsite_'.$ctx->paymentId);
		}

		// REDIRECT: our own hosted-ish page, reached like a real PSP's — by leaving the checkout.
		$url = ConfigboxPaymentUrls::absolute(
			'index.php?option=com_configbox&controller=paymentgateway&task=demopayHostedPage&payment_id='.$ctx->paymentId);
		return ConfigboxPaymentStep::redirect($url, 'dp_'.$ctx->paymentId, array('note' => 'hosted page is local'));

	}

	/**
	 * Return verification. A real provider calls the PSP API here; DemoPay's "API" is the outcome
	 * the hosted page stored in the payment meta — same trust shape: server-side state, never the
	 * browser's query string.
	 */
	public function verifyReturn(ConfigboxPaymentContext $ctx, $request) {

		$payment = ConfigboxPaymentService::getPayment($ctx->paymentId);
		$meta = json_decode((string) $payment->meta, true);
		$decision = isset($meta['demopayDecision']) ? $meta['demopayDecision'] : '';

		switch ($decision) {
			case 'success':
				return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::SETTLED, $payment->provider_ref,
					(int) $payment->amount_minor, $payment->currency, 'DemoPay reports the charge succeeded');
			case 'decline':
				return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::FAILED, $payment->provider_ref,
					null, '', 'DemoPay declined the card');
			case 'async':
				return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::PENDING, $payment->provider_ref,
					null, '', 'DemoPay accepted; settlement will arrive by webhook');
			default:
				return ConfigboxPaymentOutcome::none('DemoPay has no decision recorded yet');
		}

	}

	/**
	 * The signed webhook: HMAC-SHA256 of the raw body with the shared secret, in X-Demopay-Signature.
	 * Payload: {"event_id": "...", "payment_ref": "dp_<id>", "type": "settled|failed",
	 *           "amount_minor": 12345, "currency": "EUR"}
	 */
	public function handleWebhook($rawBody, $headers, $settings) {

		$secret = (string) $settings->get('shared_secret', '');
		$given = isset($headers['x-demopay-signature']) ? $headers['x-demopay-signature'] : '';
		$expected = hash_hmac('sha256', $rawBody, $secret);

		if ($secret === '' || hash_equals($expected, $given) == false) {
			return ConfigboxPaymentWebhookResult::refused('signature verification failed');
		}

		$data = json_decode($rawBody, true);
		if (!is_array($data) || empty($data['payment_ref']) || empty($data['event_id'])) {
			return ConfigboxPaymentWebhookResult::refused('payload lacks payment_ref/event_id');
		}

		$state = ($data['type'] ?? '') === 'settled' ? ConfigboxPaymentState::SETTLED : ConfigboxPaymentState::FAILED;
		$outcome = ConfigboxPaymentOutcome::report($state, $data['payment_ref'],
			isset($data['amount_minor']) ? (int) $data['amount_minor'] : null,
			(string) ($data['currency'] ?? ''),
			'DemoPay webhook: '.($data['type'] ?? '?'), $data);

		return ConfigboxPaymentWebhookResult::resolved($data['payment_ref'], 'demopay:'.$data['event_id'], $outcome, 'OK', $data);

	}

	public function poll($payment, $settings) {
		$meta = json_decode((string) $payment->meta, true);
		if (($meta['demopayDecision'] ?? '') === 'success') {
			return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::SETTLED, $payment->provider_ref,
				(int) $payment->amount_minor, $payment->currency, 'DemoPay poll: settled');
		}
		return ConfigboxPaymentOutcome::none('DemoPay poll: no change');
	}

	/**
	 * The hosted page's card decision, called by the paymentgateway controller task. Stores the
	 * decision server-side (the thing verifyReturn later reads) — the browser only ever carries ids.
	 */
	public static function decide($paymentId, $cardNumber) {

		$digits = preg_replace('/\D/', '', (string) $cardNumber);
		$decision = 'decline';
		if ($digits === '4242424242424242') { $decision = 'success'; }
		if ($digits === '4000000000000341') { $decision = 'async'; }
		// The wallet simulation (form factor F3): the client module's wallet button submits this
		// token instead of card digits — one-touch authorisation, same server path, same decision
		// store. A real wallet would hand the PSP a device token; the shape is identical.
		if (trim((string) $cardNumber) === 'demowallet') { $decision = 'success'; }

		$db = KenedoPlatform::getDb();
		$payment = ConfigboxPaymentService::getPayment($paymentId);
		$meta = json_decode((string) $payment->meta, true) ?: array();
		$meta['demopayDecision'] = $decision;
		$db->setPreparedQuery("UPDATE `#__cbx_classic_payments` SET `meta` = :meta WHERE `id` = :id",
			array('meta' => json_encode($meta), 'id' => (int) $paymentId));
		$db->query();

		ConfigboxPaymentEvents::append($paymentId, $payment->order_id, 'provider', 'api_response', '', '',
			'DemoPay decision: '.$decision.' (card ending '.substr($digits, -4).')');

		return $decision;

	}

}
