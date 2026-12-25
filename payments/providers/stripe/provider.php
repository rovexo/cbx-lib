<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Stripe on the new contract — US, Canada and Europe in one provider, both card experiences.
 *
 * redirect: hosted Checkout Session (Stripe's page, their PCI scope). onsite: Payment Element —
 * Stripe's JS renders the card fields INTO our page (SAQ A, no certification), our JS confirms the
 * PaymentIntent, and the return-verify retrieves it server-side. Settlement truth in production is
 * the signed webhook; return-verify covers the sync path so a shop works before configuring one.
 *
 * The absolute-URL discipline in ConfigboxPaymentUrls exists because of this provider's history:
 * Stripe refuses relative/entity-encoded URLs with `url_invalid` (2026-08-08 diary).
 */
class ConfigboxPaymentProviderStripe extends ConfigboxPaymentProvider {

	const API = 'https://api.stripe.com/v1';

	public function getKey() {
		return 'stripe';
	}

	public function getTitle() {
		return 'Stripe';
	}

	public function getFlow($settings) {
		return $settings->get('input_mode', 'redirect') === 'onsite'
			? ConfigboxPaymentFlow::ONSITE : ConfigboxPaymentFlow::REDIRECT;
	}

	public function getConfigFields() {
		return array(
			$this->productInfoField('PAYMENTS_STRIPE_PRODUCT'),
			array('name' => 'secret_key', 'type' => 'secret', 'label' => KText::_('PAYMENTS_STRIPE_SECRET_KEY'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_STRIPE_SECRET_KEY_HELP')),
			array('name' => 'publishable_key', 'type' => 'text', 'label' => KText::_('PAYMENTS_STRIPE_PUBLISHABLE_KEY'),
				'helpText' => KText::_('PAYMENTS_STRIPE_PUBLISHABLE_KEY_HELP')),
			array('name' => 'webhook_secret', 'type' => 'secret', 'label' => KText::_('PAYMENTS_STRIPE_WEBHOOK_SECRET'),
				'helpText' => KText::_('PAYMENTS_STRIPE_WEBHOOK_SECRET_HELP')),
			array('name' => 'input_mode', 'type' => 'select', 'label' => KText::_('PAYMENTS_STRIPE_INPUT_MODE'), 'default' => 'redirect',
				'helpText' => KText::_('PAYMENTS_STRIPE_INPUT_MODE_HELP'),
				'choices' => array(
					'redirect' => KText::_('PAYMENTS_STRIPE_MODE_HOSTED'),
					'onsite' => KText::_('PAYMENTS_STRIPE_MODE_ELEMENT'),
				)),
			$this->webhookUrlInfoField(),
		);
	}

	public function isConfigured($settings) {
		return trim((string) $settings->get('secret_key', '')) !== '';
	}

	public function supportsWebhook() {
		return true;
	}

	public function supportsPolling() {
		return true;
	}

	public function getClientModuleId() {
		return 'configbox/payments/stripe';
	}

	public function getClientAssets($settings) {
		if ($this->getFlow($settings) === ConfigboxPaymentFlow::ONSITE) {
			return array(
				'scripts' => array('https://js.stripe.com/v3/'),
				'config' => array('publishableKey' => (string) $settings->get('publishable_key', '')),
			);
		}
		return parent::getClientAssets($settings);
	}

	public function begin(ConfigboxPaymentContext $ctx) {

		$secret = trim((string) $ctx->settings->get('secret_key', ''));

		if ($this->getFlow($ctx->settings) === ConfigboxPaymentFlow::ONSITE) {

			$response = self::apiPost('/payment_intents', array(
				'amount' => (string) self::toStripeAmount($ctx->amountMinor, $ctx->currency),
				'currency' => strtolower($ctx->currency),
				'automatic_payment_methods[enabled]' => 'true',
				'metadata[cbx_payment_id]' => (string) $ctx->paymentId,
				'metadata[cbx_order_number]' => $ctx->orderNumber,
			), $secret);

			if ($response === false || empty($response['client_secret'])) {
				return ConfigboxPaymentStep::fail(KText::_('PAYMENTS_START_FAILED'), array('api' => 'payment_intents', 'response' => $response));
			}

			return ConfigboxPaymentStep::onsite(array(
				'provider' => 'stripe',
				// The PI client_secret is publishable by design (it is the browser's handle on the
				// intent); the secret key never appears here — §11's whitelist rule.
				'clientSecret' => $response['client_secret'],
				'publishableKey' => (string) $ctx->settings->get('publishable_key', ''),
				'returnUrl' => $ctx->returnUrl,
			), $response['id'], array('intent' => $response['id']));

		}

		$response = self::apiPost('/checkout/sessions', array(
			'mode' => 'payment',
			'success_url' => ConfigboxPaymentUrls::withParams($ctx->returnUrl, array()).'&session_id={CHECKOUT_SESSION_ID}',
			'cancel_url' => $ctx->cancelUrl,
			'client_reference_id' => (string) $ctx->paymentId,
			'customer_email' => $ctx->customerEmail !== '' ? $ctx->customerEmail : null,
			'metadata[cbx_payment_id]' => (string) $ctx->paymentId,
			'line_items[0][quantity]' => '1',
			'line_items[0][price_data][currency]' => strtolower($ctx->currency),
			'line_items[0][price_data][unit_amount]' => (string) self::toStripeAmount($ctx->amountMinor, $ctx->currency),
			'line_items[0][price_data][product_data][name]' => KText::sprintf('PAYMENTS_ORDER_LINE_NAME', $ctx->orderNumber),
		), $secret);

		if ($response === false || empty($response['url'])) {
			return ConfigboxPaymentStep::fail(KText::_('PAYMENTS_START_FAILED'), array('api' => 'checkout/sessions', 'response' => $response));
		}

		return ConfigboxPaymentStep::redirect($response['url'], $response['id'], array('session' => $response['id']));

	}

	public function verifyReturn(ConfigboxPaymentContext $ctx, $request) {

		$secret = trim((string) $ctx->settings->get('secret_key', ''));
		$payment = ConfigboxPaymentService::getPayment($ctx->paymentId);

		if (strpos($payment->provider_ref, 'cs_') === 0) {
			$session = self::apiGet('/checkout/sessions/'.rawurlencode($payment->provider_ref), $secret);
			if ($session === false) {
				return ConfigboxPaymentOutcome::none('Stripe session retrieve failed');
			}
			if (($session['payment_status'] ?? '') === 'paid') {
				return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::SETTLED, $payment->provider_ref,
					self::fromStripeAmount($session['amount_total'] ?? 0, $session['currency'] ?? ''), strtoupper((string) ($session['currency'] ?? '')),
					'Stripe session paid', $session);
			}
			return ConfigboxPaymentOutcome::none('Stripe session status: '.($session['payment_status'] ?? '?'));
		}

		if (strpos($payment->provider_ref, 'pi_') === 0) {
			$intent = self::apiGet('/payment_intents/'.rawurlencode($payment->provider_ref), $secret);
			if ($intent === false) {
				return ConfigboxPaymentOutcome::none('Stripe intent retrieve failed');
			}
			if (($intent['status'] ?? '') === 'succeeded') {
				return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::SETTLED, $payment->provider_ref,
					self::fromStripeAmount($intent['amount'] ?? 0, $intent['currency'] ?? ''), strtoupper((string) ($intent['currency'] ?? '')),
					'Stripe intent succeeded', $intent);
			}
			return ConfigboxPaymentOutcome::none('Stripe intent status: '.($intent['status'] ?? '?'));
		}

		return ConfigboxPaymentOutcome::none('No Stripe reference on the payment yet');

	}

	/** Stripe-Signature: t=…,v1=… — HMAC over "<t>.<body>" with the endpoint's signing secret. */
	public function handleWebhook($rawBody, $headers, $settings) {

		$signingSecret = trim((string) $settings->get('webhook_secret', ''));
		if ($signingSecret === '') {
			return ConfigboxPaymentWebhookResult::refused('no webhook signing secret configured');
		}

		$parts = array();
		foreach (explode(',', (string) ($headers['stripe-signature'] ?? '')) as $pair) {
			$kv = explode('=', trim($pair), 2);
			if (count($kv) === 2) { $parts[$kv[0]][] = $kv[1]; }
		}
		$timestamp = $parts['t'][0] ?? '';
		$expected = hash_hmac('sha256', $timestamp.'.'.$rawBody, $signingSecret);

		$valid = false;
		foreach ((array) ($parts['v1'] ?? array()) as $candidate) {
			if (hash_equals($expected, $candidate)) { $valid = true; break; }
		}
		if ($valid == false || $timestamp === '' || abs(time() - (int) $timestamp) > 300) {
			return ConfigboxPaymentWebhookResult::refused('Stripe signature verification failed');
		}

		$event = json_decode($rawBody, true);
		$type = (string) ($event['type'] ?? '');
		$object = $event['data']['object'] ?? array();

		if (in_array($type, array('checkout.session.completed', 'checkout.session.async_payment_succeeded'), true) && ($object['payment_status'] ?? '') === 'paid') {
			$outcome = ConfigboxPaymentOutcome::report(ConfigboxPaymentState::SETTLED, (string) $object['id'],
				self::fromStripeAmount($object['amount_total'] ?? 0, $object['currency'] ?? ''), strtoupper((string) ($object['currency'] ?? '')), $type, $object);
			return ConfigboxPaymentWebhookResult::resolved((string) $object['id'], 'stripe:'.$event['id'], $outcome, 'OK', $object);
		}

		if ($type === 'payment_intent.succeeded') {
			$outcome = ConfigboxPaymentOutcome::report(ConfigboxPaymentState::SETTLED, (string) $object['id'],
				self::fromStripeAmount($object['amount'] ?? 0, $object['currency'] ?? ''), strtoupper((string) ($object['currency'] ?? '')), $type, $object);
			return ConfigboxPaymentWebhookResult::resolved((string) $object['id'], 'stripe:'.$event['id'], $outcome, 'OK', $object);
		}

		if ($type === 'payment_intent.payment_failed') {
			$outcome = ConfigboxPaymentOutcome::report(ConfigboxPaymentState::FAILED, (string) $object['id'],
				null, '', $type, $object);
			return ConfigboxPaymentWebhookResult::resolved((string) $object['id'], 'stripe:'.$event['id'], $outcome, 'OK', $object);
		}

		return ConfigboxPaymentWebhookResult::ignored('event type '.$type.' not handled');

	}

	public function poll($payment, $settings) {
		$ctx = new ConfigboxPaymentContext();
		$ctx->paymentId = (int) $payment->id;
		$ctx->settings = $settings;
		return $this->verifyReturn($ctx, array());
	}

	/**
	 * The store counts ISK without decimals, Stripe wants it in hundredths (docs.stripe.com/currencies, special cases):
	 * 5000 ISK is 500000. Sent as 5000, the customer would pay 50 ISK.
	 */
	protected static function toStripeAmount($amountMinor, $currency) {
		return (strtoupper((string) $currency) === 'ISK') ? (int) $amountMinor * 100 : (int) $amountMinor;
	}

	protected static function fromStripeAmount($amount, $currency) {
		return (strtoupper((string) $currency) === 'ISK') ? (int) floor((int) $amount / 100) : (int) $amount;
	}

	protected static function apiPost($path, $params, $secret) {
		return self::api('POST', $path, array_filter($params, function ($v) { return $v !== null; }), $secret);
	}

	protected static function apiGet($path, $secret) {
		return self::api('GET', $path, array(), $secret);
	}

	protected static function api($method, $path, $params, $secret) {

		$ch = curl_init(self::API.$path);
		curl_setopt_array($ch, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 20,
			CURLOPT_USERPWD => $secret.':',
			CURLOPT_CUSTOMREQUEST => $method,
		));
		if ($method === 'POST') {
			curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
		}
		$body = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

		if ($body === false || $code >= 400) {
			KLog::log('Stripe API '.$method.' '.$path.' answered '.$code.': '.substr((string) $body, 0, 500), 'error', '', 'payments');
			return false;
		}
		return json_decode($body, true);

	}

}
