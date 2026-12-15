<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Klarna — pay now / pay later through Klarna's own HOSTED PAYMENT PAGE, so no Klarna widget ever
 * renders in the shop (SAQ A by construction, and no JS integration to maintain). Which Klarna
 * products the customer sees (pay now, pay later, financing) is decided by Klarna per market and
 * merchant agreement, not by shop code.
 *
 * The dance is two API calls at begin: create a PAYMENTS session (the money facts), then wrap it
 * in an HPP session (the hosted page + merchant URLs) and redirect. On success Klarna appends
 * `authorization_token` to the return URL; verifyReturn() TURNS THE TOKEN INTO AN ORDER — the
 * placed Klarna order is the money movement, so this is capture-on-return like PayPal: the return
 * IS verification because it performs the charge, server-to-server with our credentials.
 * Settlement backstop: polling reads the order from Order Management. Webhooks are deliberately
 * v2 (Klarna pushes toward HPP `notification_url` per-session; wiring that adds little while the
 * return+poll pair already settles honestly).
 *
 * Credentials: an API username (UUID-ish) + password from the Klarna merchant portal; playground
 * pairs work against api.playground.klarna.com. Endpoints are REGIONAL (EU/NA/OC) — a setting,
 * because nothing in the credentials says which region they belong to.
 *
 * @see docs/technical/com_configbox_payments.md §3 (F1), §13
 */
class ConfigboxPaymentProviderKlarna extends ConfigboxPaymentProvider {

	public function getKey() {
		return 'klarna';
	}

	public function getTitle() {
		return 'Klarna';
	}

	public function getFlow($settings) {
		return ConfigboxPaymentFlow::REDIRECT;
	}

	public function getConfigFields() {
		return array(
			$this->productInfoField('PAYMENTS_KLARNA_PRODUCT'),
			array('name' => 'api_username', 'type' => 'text', 'label' => KText::_('PAYMENTS_KLARNA_USERNAME'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_KLARNA_USERNAME_HELP')),
			array('name' => 'api_password', 'type' => 'secret', 'label' => KText::_('PAYMENTS_KLARNA_PASSWORD'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_PAIRED_WITH_USERNAME')),
			array('name' => 'region', 'type' => 'select', 'label' => KText::_('PAYMENTS_KLARNA_REGION'), 'default' => 'eu',
				'helpText' => KText::_('PAYMENTS_KLARNA_REGION_HELP'),
				'choices' => array('eu' => 'Europe', 'na' => 'North America', 'oc' => 'Oceania')),
			array('name' => 'test_mode', 'type' => 'select', 'label' => KText::_('PAYMENTS_TEST_MODE'), 'default' => '1',
				'choices' => array('1' => KText::_('PAYMENTS_KLARNA_MODE_PLAYGROUND'), '0' => KText::_('Live')),
				'helpText' => KText::_('PAYMENTS_TEST_MODE_HELP')),
		);
	}

	public function isConfigured($settings) {
		return trim((string) $settings->get('api_username', '')) !== ''
			&& trim((string) $settings->get('api_password', '')) !== '';
	}

	public function getConfigurationProblem($settings) {
		if ($this->isConfigured($settings) == false) {
			return KText::_('PAYMENTS_KLARNA_PROBLEM_CREDENTIALS');
		}
		return '';
	}

	public function supportsPolling() {
		return true;
	}

	protected static function apiBase($settings) {
		$region = (string) $settings->get('region', 'eu');
		$host = ((int) $settings->get('test_mode', 1) === 1) ? 'api.playground.klarna.com' : 'api.klarna.com';
		if ($region === 'na') {
			$host = ((int) $settings->get('test_mode', 1) === 1) ? 'api-na.playground.klarna.com' : 'api-na.klarna.com';
		}
		if ($region === 'oc') {
			$host = ((int) $settings->get('test_mode', 1) === 1) ? 'api-oc.playground.klarna.com' : 'api-oc.klarna.com';
		}
		return 'https://'.$host;
	}

	public function begin(ConfigboxPaymentContext $ctx) {

		// Klarna insists the line items sum EXACTLY to order_amount - one line carrying the whole
		// payable amount satisfies that without re-deriving the cart (same decision as Stripe's
		// hosted line). Amounts are minor units throughout, tax reported as 0 on the line because
		// the shop's payable amount is already tax-inclusive and Klarna only checks the sum.
		$session = array(
			'purchase_country' => ($ctx->billingCountryCode !== '') ? $ctx->billingCountryCode : 'AT',
			'purchase_currency' => $ctx->currency,
			'locale' => str_replace('_', '-', $ctx->languageTag ?: 'en-AT'),
			'order_amount' => (int) $ctx->amountMinor,
			'order_tax_amount' => 0,
			'order_lines' => array(array(
				'name' => KText::sprintf('PAYMENTS_ORDER_LINE_NAME', $ctx->orderNumber),
				'quantity' => 1,
				'unit_price' => (int) $ctx->amountMinor,
				'total_amount' => (int) $ctx->amountMinor,
				'total_tax_amount' => 0,
				'tax_rate' => 0,
			)),
			'merchant_reference1' => $ctx->orderNumber,
		);

		$created = self::api($ctx->settings, 'POST', '/payments/v1/sessions', $session);
		if ($created === false || empty($created['session_id'])) {
			return ConfigboxPaymentStep::fail(KText::_('PAYMENTS_START_FAILED'), array('api' => 'payments/sessions', 'response' => $created));
		}

		// Wrap the payment session in a hosted page. PLACE_ORDER would have Klarna create the
		// order itself, but its completion signal is the callback/notification - the RETURN with
		// the authorization token keeps the money step in OUR hands (capture-on-return, verified).
		$hpp = self::api($ctx->settings, 'POST', '/hpp/v1/sessions', array(
			'payment_session_url' => self::apiBase($ctx->settings).'/payments/v1/sessions/'.$created['session_id'],
			'merchant_urls' => array(
				'success' => $ctx->returnUrl.'&authorization_token={{authorization_token}}',
				'cancel' => $ctx->cancelUrl,
				'back' => $ctx->cancelUrl,
				'failure' => $ctx->returnUrl.'&hpp_failed=1',
				'error' => $ctx->returnUrl.'&hpp_failed=1',
			),
		));

		if ($hpp === false || empty($hpp['redirect_url'])) {
			return ConfigboxPaymentStep::fail(KText::_('PAYMENTS_START_FAILED'), array('api' => 'hpp/sessions', 'response' => $hpp));
		}

		return ConfigboxPaymentStep::redirect($hpp['redirect_url'], (string) $created['session_id'],
			array('kp_session' => $created['session_id'], 'hpp_session' => isset($hpp['session_id']) ? $hpp['session_id'] : ''));

	}

	public function verifyReturn(ConfigboxPaymentContext $ctx, $request) {

		if (!empty($request['hpp_failed'])) {
			return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::FAILED, '',
				null, '', 'Klarna hosted page reported failure');
		}

		$token = isset($request['authorization_token']) ? trim((string) $request['authorization_token']) : '';
		if ($token === '') {
			return ConfigboxPaymentOutcome::none('Klarna return without authorization token');
		}

		// The charge: turn the authorization into a Klarna order, asserting OUR amount - a
		// manipulated session cannot settle for less because this call names the price again.
		$order = self::api($ctx->settings, 'POST', '/payments/v1/authorizations/'.rawurlencode($token).'/order', array(
			'purchase_country' => ($ctx->billingCountryCode !== '') ? $ctx->billingCountryCode : 'AT',
			'purchase_currency' => $ctx->currency,
			'order_amount' => (int) $ctx->amountMinor,
			'order_tax_amount' => 0,
			'order_lines' => array(array(
				'name' => KText::sprintf('PAYMENTS_ORDER_LINE_NAME', $ctx->orderNumber),
				'quantity' => 1,
				'unit_price' => (int) $ctx->amountMinor,
				'total_amount' => (int) $ctx->amountMinor,
				'total_tax_amount' => 0,
				'tax_rate' => 0,
			)),
			'merchant_reference1' => $ctx->orderNumber,
			'auto_capture' => true,
		));

		if ($order === false || empty($order['order_id'])) {
			return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::FAILED, '',
				null, '', 'Klarna order creation from authorization failed', array('response' => $order));
		}

		$accepted = (isset($order['fraud_status']) && $order['fraud_status'] === 'ACCEPTED');

		if ($accepted) {
			return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::SETTLED, (string) $order['order_id'],
				(int) $ctx->amountMinor, $ctx->currency, 'Klarna order placed (auto-capture)', $order);
		}

		// PENDING fraud review - the order exists, money not committed; polling resolves it.
		return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::PENDING, (string) $order['order_id'],
			null, '', 'Klarna order pending review', $order);

	}

	public function poll($payment, $settings) {

		$ref = (string) $payment->provider_ref;
		// Only an order id polls; the pre-order session reference (from begin) has no money state.
		if ($ref === '' || strpos($ref, '-') === false) {
			return ConfigboxPaymentOutcome::none('No Klarna order to poll yet');
		}

		$order = self::api($settings, 'GET', '/ordermanagement/v1/orders/'.rawurlencode($ref), array());
		if ($order === false || empty($order['status'])) {
			return ConfigboxPaymentOutcome::none('Klarna order fetch failed');
		}

		$status = (string) $order['status'];
		$amountMinor = isset($order['order_amount']) ? (int) $order['order_amount'] : null;
		$currency = isset($order['purchase_currency']) ? (string) $order['purchase_currency'] : '';

		if (in_array($status, array('AUTHORIZED', 'CAPTURED', 'PART_CAPTURED'), true)) {
			return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::SETTLED, $ref,
				$amountMinor, $currency, 'Klarna order status: '.$status, array('status' => $status));
		}
		if (in_array($status, array('CANCELLED', 'EXPIRED', 'REJECTED'), true)) {
			return ConfigboxPaymentOutcome::report(ConfigboxPaymentState::FAILED, $ref,
				null, '', 'Klarna order status: '.$status, array('status' => $status));
		}

		return ConfigboxPaymentOutcome::none('Klarna order status: '.$status);

	}

	protected static function api($settings, $method, $path, $params) {

		$auth = trim((string) $settings->get('api_username', '')).':'.trim((string) $settings->get('api_password', ''));

		$ch = curl_init(self::apiBase($settings).$path);
		$options = array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 20,
			CURLOPT_CUSTOMREQUEST => $method,
			CURLOPT_USERPWD => $auth,
			CURLOPT_HTTPHEADER => array('Content-Type: application/json'),
		);
		if ($method === 'POST') {
			$options[CURLOPT_POSTFIELDS] = json_encode($params);
		}
		curl_setopt_array($ch, $options);
		$body = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		curl_close($ch);

		if ($body === false || $code >= 400) {
			KLog::log('Klarna API '.$method.' '.$path.' answered '.$code.': '.substr((string) $body, 0, 500), 'error', '', 'payments');
			return false;
		}
		return json_decode($body, true);

	}

}
