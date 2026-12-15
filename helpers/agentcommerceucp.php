<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxAgentCommerceUcp — the Universal Commerce Protocol's wire format (UCP, Google and partners;
 * release 2026-08-25, https://ucp.dev/2026-08-25/specification/overview/).
 *
 * The store's business profile (/.well-known/ucp), the checkout capability's REST binding
 * (/checkout-sessions), the order capability (/orders/{id}) and the order webhook body. Built on the
 * same neutral checkout as ACP (ConfigboxAgentCommerce).
 *
 * WHAT THE STORE OFFERS IN UCP TERMS
 *   - dev.ucp.shopping.checkout and dev.ucp.shopping.order
 *   - dev.ucp.common.payment.terms: the store's net terms, as one deferred schedule over the total
 *   - dev.ucp.common.identity_linking: the store's OAuth server - a checkout acts for the customer
 *     account the platform linked, which is what makes company pricing, limits and invoices work
 *   - dev.ucp.common.payment.ap2_mandate when the store switched AP2 on (ConfigboxAgentCommerceAp2)
 *   - one payment handler of the store's own: <reverse domain>.invoice - pay on invoice, the
 *     credential is the buyer's purchase order number. UCP defines no invoice handler; a platform
 *     that does not know this one hands the buyer over (requires_escalation + continue_url).
 *
 * NOT DONE: fetching the platform's profile named in UCP-Agent to intersect capabilities. The store
 * answers with what it offers; it does not fetch an address a caller names (see agentsignature.php).
 */
class ConfigboxAgentCommerceUcp {

	const VERSION = '2026-08-25';

	const SPEC = 'https://ucp.dev/2026-08-25';

	public static function baseUrl() {
		return rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/cbx-api/ucp';
	}

	public static function profileUrl() {
		return rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/.well-known/ucp';
	}

	public static function invoiceHandlerName() {
		return ConfigboxAgentCommerceAcp::reverseDomain().'.invoice';
	}

	// ---------------------------------------------------------------------------------------------
	// Profile
	// ---------------------------------------------------------------------------------------------

	/**
	 * /.well-known/ucp
	 *
	 * @return array
	 */
	public static function profile() {

		$capabilities = self::capabilities();

		$capabilities['dev.ucp.common.identity_linking'] = array(array(
			'version' => self::VERSION,
			'spec'    => self::SPEC.'/specification/common/identity-linking',
			'schema'  => self::SPEC.'/schemas/common/identity_linking.json',
			'config'  => array(
				'providers' => array(
					ConfigboxAgentCommerceAcp::reverseDomain() => array(array(
						'type'     => 'oauth2',
						'auth_url' => rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/.well-known/oauth-authorization-server',
					)),
				),
				'scopes' => array(
					'dev.ucp.shopping.checkout:manage' => new stdClass(),
					'dev.ucp.shopping.order:read'      => new stdClass(),
				),
			),
		));

		return array(
			'ucp' => array(
				'version'  => self::VERSION,
				'services' => array(
					'dev.ucp.shopping' => array(array(
						'version'   => self::VERSION,
						'spec'      => self::SPEC.'/specification/overview/',
						'transport' => 'rest',
						'endpoint'  => self::baseUrl(),
						'schema'    => self::SPEC.'/services/shopping/rest.openapi.json',
					)),
				),
				'capabilities'     => $capabilities,
				'payment_handlers' => self::paymentHandlers(ConfigboxAgentCommerce::getInvoiceAudience() !== ConfigboxAgentCommerce::INVOICE_NOBODY),
			),
			'keys' => array(ConfigboxAgentCommerceKeys::getPublicJwk()),
		);
	}

	/**
	 * The capabilities a checkout response names (the profile adds identity linking).
	 *
	 * @return array
	 */
	public static function capabilities() {

		$out = array(
			'dev.ucp.shopping.checkout' => array(array('version' => self::VERSION, 'spec' => self::SPEC.'/specification/shopping/checkout', 'schema' => self::SPEC.'/schemas/shopping/checkout.json')),
			'dev.ucp.shopping.order'    => array(array('version' => self::VERSION, 'spec' => self::SPEC.'/specification/shopping/order', 'schema' => self::SPEC.'/schemas/shopping/order.json')),
			'dev.ucp.common.payment.terms' => array(array(
				'version' => self::VERSION,
				'spec'    => self::SPEC.'/specification/payment/extensions/terms',
				'schema'  => self::SPEC.'/schemas/common/payment_terms.json',
				'extends' => array('dev.ucp.shopping.checkout', 'dev.ucp.shopping.order'),
			)),
		);

		if (ConfigboxAgentCommerce::acceptsAp2()) {
			$out['dev.ucp.common.payment.ap2_mandate'] = array(array(
				'version' => self::VERSION,
				'spec'    => self::SPEC.'/specification/payment/extensions/ap2-mandates',
				'schema'  => self::SPEC.'/schemas/common/ap2_mandate.json',
				'extends' => 'dev.ucp.shopping.checkout',
				'config'  => array('vp_formats_supported' => array('dc+sd-jwt' => new stdClass())),
			));
		}

		return $out;
	}

	/**
	 * The payment handlers: invoice (when allowed) and those derived from the payment providers that
	 * charge delegated credentials (ConfigboxAgentPaymentHandlers) - Stripe's own handler, Google Pay,
	 * card network agent tokens.
	 *
	 * @param bool $invoice
	 * @return array|stdClass handler name => [declarations]
	 */
	public static function paymentHandlers($invoice = true) {

		$out = $invoice ? self::invoiceHandlers() : array();

		foreach (ConfigboxAgentPaymentHandlers::getOffered(ConfigboxAgentCommerce::PROTOCOL_UCP) as $entry) {
			$declaration = array('id' => $entry['id'], 'version' => $entry['version']);
			if ($entry['name'] === ConfigboxAgentPaymentHandlers::UCP_GOOGLE_PAY) {
				$declaration['spec'] = 'https://pay.google.com/gp/p/ucp/'.$entry['version'].'/';
				$declaration['schema'] = 'https://pay.google.com/gp/p/ucp/'.$entry['version'].'/schemas/config.json';
				$declaration['available_instruments'] = array(array('type' => 'card'));
			}
			elseif ($entry['name'] === ConfigboxAgentPaymentHandlers::UCP_STRIPE) {
				$declaration['spec'] = 'https://docs.stripe.com/agentic-commerce/protocols/ucp/stripe-payments-handler';
				$declaration['available_instruments'] = array(array('type' => 'card'));
			}
			else {
				$declaration['spec'] = rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/cbx-api/ucp/handlers/network_token';
				$declaration['schema'] = rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/cbx-api/ucp/handlers/network_token.json';
				$declaration['available_instruments'] = array(array('type' => 'card'));
			}
			$declaration['config'] = $entry['config'];
			$out[$entry['name']][] = $declaration;
		}

		return $out ?: new stdClass();
	}

	/** @return array The store's own invoice handler */
	protected static function invoiceHandlers() {
		return array(
			self::invoiceHandlerName() => array(array(
				'id'      => ConfigboxAgentCommerceAcp::INVOICE_HANDLER,
				'version' => self::VERSION,
				'spec'    => rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/cbx-api/ucp/handlers/invoice',
				'schema'  => rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/cbx-api/ucp/handlers/invoice.json',
				'available_instruments' => array(array('type' => 'invoice')),
				'config'  => array('payment_terms' => ConfigboxAgentCommerce::getPaymentTerms(), 'credential' => 'purchase_order_number'),
			)),
		);
	}

	/**
	 * The handler's own description - what its spec URL answers.
	 *
	 * @return array
	 */
	public static function invoiceHandlerSpec() {
		return array(
			'name'        => self::invoiceHandlerName(),
			'title'       => 'Pay on invoice with a purchase order number',
			'description' => 'The order is placed on the store\'s payment terms ('.ConfigboxAgentCommerce::getPaymentTerms().') and invoiced to the linked customer account. No card data, no payment service provider. Send one instrument: {"handler_id": "invoice", "type": "invoice", "credential": {"type": "purchase_order", "token": "<the buyer\'s PO number>"}}. Available to the accounts the store allows to buy on invoice through an agent.',
			'instrument'  => array(
				'type'       => 'object',
				'required'   => array('handler_id', 'type', 'credential'),
				'properties' => array(
					'handler_id' => array('const' => ConfigboxAgentCommerceAcp::INVOICE_HANDLER),
					'type'       => array('const' => 'invoice'),
					'credential' => array(
						'type'       => 'object',
						'required'   => array('type', 'token'),
						'properties' => array('type' => array('const' => 'purchase_order'), 'token' => array('type' => 'string', 'maxLength' => 255)),
					),
				),
			),
		);
	}

	// ---------------------------------------------------------------------------------------------
	// Requests -> neutral input
	// ---------------------------------------------------------------------------------------------

	public static function readInput(array $body) {

		$input = array();

		if (isset($body['line_items']) && is_array($body['line_items'])) {
			$input['items'] = array();
			foreach ($body['line_items'] as $line) {
				$input['items'][] = array(
					'id'       => isset($line['item']['id']) ? (string) $line['item']['id'] : (isset($line['id']) ? (string) $line['id'] : ''),
					'quantity' => isset($line['quantity']) ? (int) $line['quantity'] : 1,
				);
			}
		}

		if (isset($body['buyer']) && is_array($body['buyer'])) {
			$input['buyer'] = array(
				'firstName' => isset($body['buyer']['first_name']) ? (string) $body['buyer']['first_name'] : '',
				'lastName'  => isset($body['buyer']['last_name']) ? (string) $body['buyer']['last_name'] : '',
				'email'     => isset($body['buyer']['email']) ? (string) $body['buyer']['email'] : '',
				'phone'     => isset($body['buyer']['phone_number']) ? (string) $body['buyer']['phone_number'] : '',
			);
		}

		// The fulfillment extension: the selected destination of the first shipping method.
		$destination = null;
		if (isset($body['fulfillment']['methods'][0]['destinations']) && is_array($body['fulfillment']['methods'][0]['destinations'])) {
			$method = $body['fulfillment']['methods'][0];
			foreach ($method['destinations'] as $candidate) {
				if ($destination === null || (isset($method['selected_destination_id'], $candidate['id']) && $candidate['id'] === $method['selected_destination_id'])) {
					$destination = $candidate;
				}
			}
		}

		if (is_array($destination)) {
			$input['address'] = array(
				'name'       => trim(($destination['first_name'] ?? '').' '.($destination['last_name'] ?? '')),
				'line1'      => (string) ($destination['street_address'] ?? ''),
				'line2'      => (string) ($destination['extended_address'] ?? ''),
				'city'       => (string) ($destination['address_locality'] ?? ''),
				'state'      => (string) ($destination['address_region'] ?? ''),
				'country'    => (string) ($destination['address_country'] ?? ''),
				'postalCode' => (string) ($destination['postal_code'] ?? ''),
				'company'    => (string) ($destination['company'] ?? ''),
			);
		}

		if (isset($body['payment']['selected_term_id'])) {
			$input['terms'] = (string) $body['payment']['selected_term_id'];
		}

		return $input;
	}

	/**
	 * @param array $body Complete request
	 * @return array {po, terms, handler, instrument}
	 */
	public static function readPayment(array $body) {

		$instruments = (isset($body['payment']['instruments']) && is_array($body['payment']['instruments'])) ? array_values($body['payment']['instruments']) : array();
		$out = array('po' => '', 'terms' => '', 'handler' => '', 'instrument' => null, 'count' => count($instruments));

		if (!$instruments) {
			return $out;
		}

		$instrument = $instruments[0];
		$handler = isset($instrument['handler_id']) ? (string) $instrument['handler_id'] : '';

		if ($handler === ConfigboxAgentCommerceAcp::INVOICE_HANDLER || $handler === self::invoiceHandlerName()) {
			$out['po'] = isset($instrument['credential']['token']) ? trim((string) $instrument['credential']['token']) : '';
			return $out;
		}

		$out['handler'] = ($handler !== '') ? $handler : 'unknown';
		$out['instrument'] = $instrument;
		$out['billing'] = (isset($instrument['billing_address']) && is_array($instrument['billing_address'])) ? $instrument['billing_address'] : null;

		// AP2: a payment mandate the credential provider bound to the credential - kept as a hash and
		// handed on with the credential; the PSP side verifies it.
		if (isset($instrument['credential']['payment_mandate']) && is_string($instrument['credential']['payment_mandate'])) {
			$out['paymentMandate'] = $instrument['credential']['payment_mandate'];
		}
		elseif (isset($body['ap2']['payment_mandate']) && is_string($body['ap2']['payment_mandate'])) {
			$out['paymentMandate'] = $body['ap2']['payment_mandate'];
		}

		return $out;
	}

	// ---------------------------------------------------------------------------------------------
	// Neutral state -> Checkout
	// ---------------------------------------------------------------------------------------------

	/**
	 * @param object $session
	 * @param array  $extraMessages Messages to add (a refused completion)
	 * @return array A UCP checkout
	 */
	public static function checkout($session, array $extraMessages = array()) {

		$view = ConfigboxAgentCommerce::view($session);
		$view['messages'] = array_merge($view['messages'], $extraMessages);

		$lines = array();

		foreach ($view['lines'] as $line) {

			$entry = array(
				'id'       => $line['lineId'],
				'item'     => array('id' => $line['itemId'], 'title' => $line['name']),
				'quantity' => (int) $line['quantity'],
				'totals'   => array(),
			);

			if ($line['net'] !== null) {
				$entry['item']['price'] = ConfigboxAgentCommerceAcp::minor($line['unitNet']);
				$entry['totals'] = array(
					array('type' => 'subtotal', 'amount' => ConfigboxAgentCommerceAcp::minor($line['net'])),
					array('type' => 'tax', 'amount' => ConfigboxAgentCommerceAcp::minor((float) $line['tax'])),
					array('type' => 'total', 'amount' => ConfigboxAgentCommerceAcp::minor($line['net'] + (float) $line['tax'])),
				);
			}

			$lines[] = $entry;
		}

		$totals = array();
		$grossMinor = null;

		if ($view['totals'] !== null) {
			$grossMinor = ConfigboxAgentCommerceAcp::minor($view['totals']['gross']);
			$totals = self::documentTotals($view['totals'], true);
		}

		$status = self::status($view['status']);

		$out = array(
			'ucp' => array(
				'version'          => self::VERSION,
				'status'           => 'success',
				'capabilities'     => self::capabilities(),
				'payment_handlers' => self::paymentHandlers((bool) $view['invoice']),
			),
			'id'         => $view['id'],
			'status'     => $status,
			'currency'   => strtoupper($view['currency']),
			'line_items' => $lines,
			'totals'     => $totals,
			'messages'   => self::messages($view['messages']),
			'links'      => array(),
			'expires_at' => ConfigboxAgentCommerceAcp::time($view['expiresAt']),
		);

		if (!empty($view['buyer'])) {
			$out['buyer'] = array_filter(array(
				'first_name'   => $view['buyer']['firstName'] ?? '',
				'last_name'    => $view['buyer']['lastName'] ?? '',
				'email'        => $view['buyer']['email'] ?? '',
				'phone_number' => $view['buyer']['phone'] ?? '',
			), 'strlen');
		}

		// The store's terms: one deferred schedule over the whole total.
		if ($view['invoice']) {
			$days = ConfigboxAgentCommerce::getPaymentTermDays();
			$term = array(
				'id'          => ConfigboxAgentCommerce::getPaymentTerms(),
				'title'       => $days ? sprintf(KText::_('AGENTCOM_TERMS_TITLE', 'Invoice, %s days net'), $days) : KText::_('AGENTCOM_TERMS_TITLE_NOW', 'Invoice, due on receipt'),
				'description' => array('plain' => $days
					? sprintf(KText::_('AGENTCOM_TERMS_TEXT', 'The order is invoiced to the customer account. The full amount is due %s days after the invoice date.'), $days)
					: KText::_('AGENTCOM_TERMS_TEXT_NOW', 'The order is invoiced to the customer account. The full amount is due on receipt of the invoice.')),
				'schedules'   => array(array(
					'id'          => 'invoice',
					'type'        => $days ? 'deferred' : 'immediate',
					'description' => array('plain' => $days ? $days.' days after the invoice date' : 'On receipt of the invoice'),
				)),
			);
			if ($grossMinor !== null) {
				$term['schedules'][0]['amount'] = $grossMinor;
			}
			$out['payment'] = array('terms' => array($term), 'selected_term_id' => $term['id']);
		}

		if ($view['continueUrl'] || $status === 'requires_escalation') {
			$out['continue_url'] = $view['continueUrl'] ?: ConfigboxStorefrontCommerceHelper::absoluteUrl(KenedoPlatform::p()->getUrlBase());
		}

		if ($view['order'] && $status === 'completed') {
			$out['order'] = array(
				'id'            => (string) $view['order']['number'],
				'label'         => (string) $view['order']['shopNumber'],
				'permalink_url' => $view['order']['url'],
			);
		}

		if (ConfigboxAgentCommerce::acceptsAp2()) {
			$out['ap2'] = array('merchant_authorization' => ConfigboxAgentCommerceAp2::authorize($session, $out));
		}

		return $out;
	}

	/**
	 * A UCP Order (GET /orders/{id} and the order webhook).
	 *
	 * @param object $session
	 * @param int    $orderId
	 * @return array
	 */
	public static function order($session, $orderId) {

		$order = ConfigboxStorefrontCommerceHelper::projectOrder((int) $orderId);

		$lines = array();
		foreach ($order['lines'] as $index => $line) {
			$quantity = (int) ($line['quantity'] ?? 1);
			$net = isset($line['lineTotalNet']) ? (float) $line['lineTotalNet'] : 0.0;
			$lines[] = array(
				'id'       => 'li_'.(int) ($line['lineId'] ?? $index),
				'item'     => array('id' => 'product-'.(int) ($line['productId'] ?? 0), 'title' => (string) ($line['title'] ?? ''), 'price' => ConfigboxAgentCommerceAcp::minor($quantity ? $net / $quantity : $net)),
				'quantity' => array('original' => $quantity, 'total' => $quantity, 'fulfilled' => 0),
				'totals'   => array(array('type' => 'subtotal', 'amount' => ConfigboxAgentCommerceAcp::minor($net))),
				'status'   => 'processing',
			);
		}

		$out = array(
			'ucp'           => array('version' => self::VERSION, 'status' => 'success', 'capabilities' => self::capabilities()),
			'id'            => (string) $order['orderNumber'],
			'label'         => ConfigboxAgentCommerce::shopOrderNumber($order),
			'checkout_id'   => (string) $session->public_id,
			'permalink_url' => ConfigboxAgentCommerce::documentUrl('order', (int) $orderId, (int) $session->party_id),
			'currency'      => strtoupper((string) $order['currency']),
			'line_items'    => $lines,
			'fulfillment'   => array('expectations' => array(), 'events' => array()),
			'totals'        => self::documentTotals(ConfigboxAgentCommerce::orderTotals($order), false),
		);

		$delegated = isset($session->state['payment']['handler']) && is_array($session->state['payment']);

		if (!empty($order['customerReference']) && !$delegated) {
			$out['payment'] = array('accepted_term' => array('id' => ConfigboxAgentCommerce::getPaymentTerms(), 'purchase_order_number' => (string) $order['customerReference']));
		}
		elseif ($delegated) {
			$payment = $session->state['payment'];
			$out['payment'] = array_filter(array(
				'handler_id' => (string) $payment['handler'],
				'status'     => !empty($order['paid']) ? 'paid' : 'unpaid',
				'display'    => array_filter(array('brand' => (string) ($payment['credential']['brand'] ?? ''), 'last_digits' => (string) ($payment['credential']['last4'] ?? '')), 'strlen'),
			));
		}

		// Money given back: UCP adjustments (refunds the store made on the ledger).
		$adjustments = array();
		foreach (ConfigboxAgentCommerce::getRefunds((int) $orderId) as $refund) {
			$adjustments[] = array('id' => 'refund_'.$refund['paymentId'], 'type' => 'refund', 'status' => 'completed',
				'occurred_at' => ConfigboxAgentCommerceAcp::time($refund['at']), 'amount' => ConfigboxAgentCommerceAcp::minor($refund['amount']));
		}
		if ($adjustments) {
			$out['adjustments'] = $adjustments;
		}

		return $out;
	}

	public static function messages(array $messages) {

		$out = array();

		foreach ($messages as $m) {
			$entry = array('type' => $m['type'], 'content' => $m['content'], 'content_type' => 'plain');
			if ($m['code'] !== '' && $m['type'] !== 'info') {
				$entry['code'] = $m['code'];
			}
			if ($m['param'] !== '') {
				$entry['path'] = $m['param'];
			}
			if ($m['type'] === 'error') {
				$entry['severity'] = ($m['resolution'] !== '') ? $m['resolution'] : 'recoverable';
			}
			$out[] = $entry;
		}

		return $out;
	}

	/**
	 * A checkout's or an order's totals in UCP's well-known types: the subtotal is the lines at their
	 * regular price (what the line subtotals add up to), the customer's discount where there is one, then
	 * tax and the total the order charges.
	 *
	 * @param array $totals          {net (after the discount), tax, gross, discount (positive), shipping}
	 * @param bool  $withFulfillment name delivery even at 0 (a checkout: arranged by the store)
	 * @return array[]
	 */
	public static function documentTotals(array $totals, $withFulfillment) {
		$discount = isset($totals['discount']) ? (float) $totals['discount'] : 0.0;
		$out = array(array('type' => 'subtotal', 'display_text' => 'Subtotal', 'amount' => ConfigboxAgentCommerceAcp::minor((float) $totals['net'] + $discount)));
		if ($discount != 0.0) {
			$out[] = array('type' => 'discount', 'display_text' => 'Discount', 'amount' => ConfigboxAgentCommerceAcp::minor($discount));
		}
		$shipping = isset($totals['shipping']) ? (float) $totals['shipping'] : 0.0;
		if ($withFulfillment || $shipping != 0.0) {
			$out[] = array('type' => 'fulfillment', 'display_text' => 'Delivery', 'amount' => ConfigboxAgentCommerceAcp::minor($shipping));
		}
		$out[] = array('type' => 'tax', 'display_text' => 'Tax', 'amount' => ConfigboxAgentCommerceAcp::minor((float) $totals['tax']));
		$out[] = array('type' => 'total', 'display_text' => 'Total', 'amount' => ConfigboxAgentCommerceAcp::minor((float) $totals['gross']));
		return $out;
	}

	/**
	 * @param string $status Neutral
	 * @return string UCP: incomplete | requires_escalation | ready_for_complete | complete_in_progress | completed | canceled
	 */
	public static function status($status) {
		switch ($status) {
			case ConfigboxAgentCommerce::STATUS_READY:            return 'ready_for_complete';
			case ConfigboxAgentCommerce::STATUS_PAYMENT_DUE:      return 'ready_for_complete';
			case ConfigboxAgentCommerce::STATUS_AWAITING_PRICES:  return 'requires_escalation';
			case ConfigboxAgentCommerce::STATUS_ESCALATED:        return 'requires_escalation';
			case ConfigboxAgentCommerce::STATUS_PENDING_APPROVAL: return 'complete_in_progress';
			case ConfigboxAgentCommerce::STATUS_COMPLETED:        return 'completed';
			case ConfigboxAgentCommerce::STATUS_CANCELED:
			case ConfigboxAgentCommerce::STATUS_EXPIRED:          return 'canceled';
			default:                                              return 'incomplete';
		}
	}

}

/**
 * ConfigboxAgentCommerceAp2 — the Agent Payments Protocol's mandates in a UCP checkout
 * (dev.ucp.common.payment.ap2_mandate; AP2 v0.2.0, 2026-04-28).
 *
 * With the switch on, every checkout the store answers carries `ap2.merchant_authorization`: a detached
 * JWS (ES256, the store's key from the UCP profile) over the canonical JSON (RFC 8785) of the checkout
 * without its `ap2` member - the store's signed offer. Completing then needs `ap2.checkout_mandate`:
 * the SD-JWT in which the buyer's agent (or the buyer) accepted exactly that offer. The store checks
 * that the mandate binds an offer it signed (checkout_hash), that it has not expired, and the key
 * binding signature where the mandate names the agent's key (cnf); the mandate is kept with the
 * session and the order, as the proof that the agent was authorised to accept the purchase order and
 * the terms.
 *
 * WHAT THE STORE DOES NOT DO: verify the Payment Mandate. That one authorises a payment and is checked
 * by the payment side (the credential provider / the store's payment service provider). Where it comes
 * with the credential, the store keeps its hash on the payment ledger and hands the credential on
 * unchanged (no PSP documents a field for the mandate itself yet).
 */
class ConfigboxAgentCommerceAp2 {

	/**
	 * Signs the checkout and remembers the hash of what was signed.
	 *
	 * @param object $session
	 * @param array  $checkout Without `ap2`
	 * @return string header..signature
	 */
	public static function authorize($session, array $checkout) {

		unset($checkout['ap2']);

		$jws = ConfigboxAgentCommerceKeys::jws($checkout, array('typ' => 'JWT'), false);
		$parts = explode('.', $jws);

		// The attached form is the checkout JWT a mandate binds to; keep the hashes of the last few.
		$mandates = is_array($session->mandates ?? null) ? $session->mandates : array();
		$issued = isset($mandates['issued']) ? $mandates['issued'] : array();
		$issued[] = ConfigboxAgentCommerceKeys::b64url(hash('sha256', $jws, true));
		$mandates['issued'] = array_slice(array_values(array_unique($issued)), -20);
		$session->mandates = $mandates;

		try {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__cbx_agent_checkout` SET `mandates` = ? WHERE `id` = ?", array(json_encode($mandates, JSON_UNESCAPED_SLASHES), (int) $session->id));
			$db->query();
		}
		catch (Throwable $e) {
			KLog::log('AP2: could not keep the signed checkout of '.$session->public_id.': '.$e->getMessage(), 'error');
		}

		return $parts[0].'..'.$parts[2];
	}

	/**
	 * Checks a checkout mandate against the offers the store signed for this session.
	 *
	 * @param object $session
	 * @param string $mandate SD-JWT: issuer-jwt~disclosure~...~kb-jwt
	 * @return array {ok, code, message, agentKeyVerified, claims}
	 */
	public static function verifyCheckoutMandate($session, $mandate) {

		$mandate = trim((string) $mandate);

		if ($mandate === '') {
			return array('ok' => false, 'code' => 'mandate_required', 'message' => 'This store accepts AP2: completing needs ap2.checkout_mandate.');
		}

		$parts = explode('~', $mandate);
		$issuerJwt = array_shift($parts);
		$kbJwt = (count($parts) && end($parts) !== '') ? array_pop($parts) : '';

		$claims = self::payload($issuerJwt);

		if ($claims === null) {
			return array('ok' => false, 'code' => 'mandate_invalid_signature', 'message' => 'The checkout mandate cannot be read.');
		}

		// Selectively disclosed claims: [salt, name, value].
		foreach ($parts as $disclosure) {
			$decoded = json_decode(ConfigboxAgentSignature::base64url($disclosure), true);
			if (is_array($decoded) && count($decoded) === 3 && is_string($decoded[1])) {
				$claims[$decoded[1]] = $decoded[2];
			}
		}

		if (isset($claims['exp']) && (int) $claims['exp'] < time()) {
			return array('ok' => false, 'code' => 'mandate_expired', 'message' => 'The checkout mandate has expired.');
		}

		$hash = '';
		if (isset($claims['checkout_hash'])) {
			$hash = (string) $claims['checkout_hash'];
		}
		elseif (isset($claims['checkout_jwt'])) {
			$hash = ConfigboxAgentCommerceKeys::b64url(hash('sha256', (string) $claims['checkout_jwt'], true));
		}

		$issued = isset($session->mandates['issued']) ? $session->mandates['issued'] : array();

		if ($hash === '' || !in_array($hash, $issued, true)) {
			return array('ok' => false, 'code' => 'mandate_scope_mismatch', 'message' => 'The checkout mandate does not accept a checkout this store offered in this session.');
		}

		// The key binding: signed with the key the mandate names (cnf.jwk).
		$agentKeyVerified = false;
		if ($kbJwt !== '' && isset($claims['cnf']['jwk']) && is_array($claims['cnf']['jwk'])) {
			$agentKeyVerified = self::verifyJwt($kbJwt, $claims['cnf']['jwk']);
			if (!$agentKeyVerified) {
				return array('ok' => false, 'code' => 'mandate_invalid_signature', 'message' => 'The key binding of the checkout mandate does not verify.');
			}
		}

		return array('ok' => true, 'code' => '', 'message' => '', 'agentKeyVerified' => $agentKeyVerified, 'claims' => array_intersect_key($claims, array_flip(array('vct', 'iss', 'iat', 'exp', 'checkout_hash'))));
	}

	protected static function payload($jwt) {
		$parts = explode('.', (string) $jwt);
		if (count($parts) < 2) {
			return null;
		}
		$data = json_decode(ConfigboxAgentSignature::base64url($parts[1]), true);
		return is_array($data) ? $data : null;
	}

	/** A compact JWS verified with a JWK (ES256 or EdDSA). */
	public static function verifyJwt($jwt, array $jwk) {

		$parts = explode('.', (string) $jwt);
		if (count($parts) !== 3) {
			return false;
		}

		$signature = ConfigboxAgentSignature::base64url($parts[2]);
		$input = $parts[0].'.'.$parts[1];

		if (($jwk['kty'] ?? '') === 'EC') {
			return ConfigboxAgentSignature::verifyEs256($input, $signature, $jwk);
		}

		if (($jwk['kty'] ?? '') === 'OKP') {
			return ConfigboxAgentSignature::verifyEd25519($input, $signature, ConfigboxAgentSignature::base64url((string) ($jwk['x'] ?? '')));
		}

		return false;
	}

}
