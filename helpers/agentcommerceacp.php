<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxAgentCommerceAcp — the Agentic Commerce Protocol's wire format (ACP, OpenAI and Stripe;
 * spec release 2026-04-17, https://github.com/agentic-commerce-protocol/agentic-commerce-protocol).
 *
 * Reads ACP requests into the neutral input of ConfigboxAgentCommerce and writes the store's state as
 * ACP CheckoutSession, Order and DiscoveryResponse objects. Amounts are integers in minor units.
 *
 * @see docs/technical/com_configbox_agent_commerce_protocols.md
 */
class ConfigboxAgentCommerceAcp {

	/** The version this store speaks; the newest it knows. */
	const VERSION = '2026-04-17';

	/** Versions accepted in the API-Version header. 2026-01-30 differs only in fields this store tolerates. */
	const SUPPORTED_VERSIONS = array('2026-01-30', '2026-04-17');

	/** The payment handler id for "on invoice with a purchase order number". */
	const INVOICE_HANDLER = 'invoice';

	// ---------------------------------------------------------------------------------------------
	// Discovery
	// ---------------------------------------------------------------------------------------------

	/**
	 * /.well-known/acp.json
	 *
	 * @return array
	 */
	public static function discovery() {

		$currency = strtolower(ConfigboxCurrencyHelper::getBaseCurrency()->code);

		return array(
			'protocol' => array(
				'name'               => 'acp',
				'version'            => self::VERSION,
				'supported_versions' => self::SUPPORTED_VERSIONS,
				'documentation_url'  => 'https://agenticcommerce.dev',
			),
			'api_base_url' => self::baseUrl(),
			'transports'   => array('rest'),
			'capabilities' => array(
				'services'             => array('checkout', 'orders'),
				'supported_currencies' => array($currency),
				'supported_locales'    => self::locales(),
				// What the store takes - the same handlers every session names (invoice only for the
				// accounts the store lets buy on invoice).
				'payment'              => array('handlers' => self::handlers(ConfigboxAgentCommerce::getInvoiceAudience() !== ConfigboxAgentCommerce::INVOICE_NOBODY)),
			),
		);
	}

	/**
	 * The payment handlers: invoice (when allowed) and one card handler per payment provider that takes
	 * the delegated payment tokens its PSP issues (ConfigboxAgentPaymentHandlers).
	 *
	 * @param bool $invoice
	 * @return array[]
	 */
	public static function handlers($invoice) {
		$out = $invoice ? array(self::invoiceHandler()) : array();
		foreach (ConfigboxAgentPaymentHandlers::getOffered(ConfigboxAgentCommerce::PROTOCOL_ACP) as $entry) {
			$out[] = self::cardHandler($entry);
		}
		return $out;
	}

	/**
	 * A delegated card handler (ACP PaymentHandler, dev.acp.tokenized.card): the agent tokenizes the
	 * buyer's card with `psp`'s delegate_payment for `config.merchant_id`, and completes with
	 * {handler_id, instrument: {type: card, credential: {type: spt, token}}}.
	 *
	 * @param array $entry ConfigboxAgentPaymentHandlers entry
	 * @return array
	 */
	public static function cardHandler(array $entry) {
		$base = rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/cbx-api/acp/handlers/card';
		$config = $entry['config'];
		unset($config['business_profile']);
		return array(
			'id'                        => $entry['id'],
			'name'                      => $entry['name'],
			'display_name'              => $entry['title'],
			'version'                   => $entry['version'],
			'spec'                      => 'https://github.com/agentic-commerce-protocol/agentic-commerce-protocol/blob/main/rfcs/rfc.payment_handlers.md',
			'requires_delegate_payment' => true,
			'requires_pci_compliance'   => false,
			'psp'                       => $entry['psp'],
			'config_schema'             => $base.'.json',
			'instrument_schemas'        => array($base.'.json#instrument'),
			'config'                    => $config,
		);
	}

	public static function baseUrl() {
		return rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/cbx-api/acp';
	}

	protected static function locales() {
		$out = array();
		foreach (KenedoLanguageHelper::getActiveLanguageTags() as $tag) {
			$out[] = (string) $tag;
		}
		return $out;
	}

	// ---------------------------------------------------------------------------------------------
	// Requests -> neutral input
	// ---------------------------------------------------------------------------------------------

	/**
	 * @param array $body Create or update request
	 * @return array Neutral input
	 */
	public static function readInput(array $body) {

		$input = array();

		// 2026-04-17 names them line_items; the RFC text and earlier releases items. Both are read,
		// with a quantity per item (the 2026-04-17 request Item has none - one means one).
		$items = isset($body['line_items']) ? $body['line_items'] : (isset($body['items']) ? $body['items'] : null);

		if (is_array($items)) {
			$input['items'] = array();
			foreach ($items as $item) {
				$input['items'][] = array(
					'id'       => is_array($item) && isset($item['id']) ? (string) $item['id'] : (is_array($item) && isset($item['item']['id']) ? (string) $item['item']['id'] : ''),
					'quantity' => is_array($item) && isset($item['quantity']) ? (int) $item['quantity'] : 1,
				);
			}
		}

		if (isset($body['buyer']) && is_array($body['buyer'])) {
			$input['buyer'] = self::readBuyer($body['buyer']);
		}

		$address = null;
		if (isset($body['fulfillment_details']['address']) && is_array($body['fulfillment_details']['address'])) {
			$address = $body['fulfillment_details']['address'];
		}
		elseif (isset($body['fulfillment_address']) && is_array($body['fulfillment_address'])) {
			$address = $body['fulfillment_address'];
		}

		if ($address !== null) {
			$input['address'] = array(
				'name'       => isset($address['name']) ? (string) $address['name'] : (isset($body['fulfillment_details']['name']) ? (string) $body['fulfillment_details']['name'] : ''),
				'line1'      => isset($address['line_one']) ? (string) $address['line_one'] : '',
				'line2'      => isset($address['line_two']) ? (string) $address['line_two'] : '',
				'city'       => isset($address['city']) ? (string) $address['city'] : '',
				'state'      => isset($address['state']) ? (string) $address['state'] : '',
				'country'    => isset($address['country']) ? (string) $address['country'] : '',
				'postalCode' => isset($address['postal_code']) ? (string) $address['postal_code'] : '',
				'company'    => isset($address['company']) ? (string) $address['company'] : '',
			);
		}

		if (isset($body['order_notes'])) {
			$input['note'] = mb_substr((string) $body['order_notes'], 0, 5000);
		}

		if (isset($body['quote_id']) && (string) $body['quote_id'] !== '') {
			$input['quoteRef'] = (string) $body['quote_id'];
		}

		return $input;
	}

	protected static function readBuyer(array $buyer) {

		$out = array(
			'firstName' => isset($buyer['first_name']) ? (string) $buyer['first_name'] : '',
			'lastName'  => isset($buyer['last_name']) ? (string) $buyer['last_name'] : '',
			'email'     => isset($buyer['email']) ? (string) $buyer['email'] : '',
			'phone'     => isset($buyer['phone_number']) ? (string) $buyer['phone_number'] : '',
			'accountType' => isset($buyer['account_type']) ? (string) $buyer['account_type'] : '',
		);

		if (isset($buyer['company']) && is_array($buyer['company'])) {
			$out['company'] = array(
				'name'       => isset($buyer['company']['name']) ? (string) $buyer['company']['name'] : '',
				'taxId'      => isset($buyer['company']['tax_id']) ? (string) $buyer['company']['tax_id'] : '',
				'department' => isset($buyer['company']['department']) ? (string) $buyer['company']['department'] : '',
				'costCenter' => isset($buyer['company']['cost_center']) ? (string) $buyer['company']['cost_center'] : '',
			);
		}

		return $out;
	}

	/**
	 * @param array $body Complete request
	 * @return array {po, terms, handler, instrument, note, buyer?}
	 */
	public static function readPayment(array $body) {

		$data = (isset($body['payment_data']) && is_array($body['payment_data'])) ? $body['payment_data'] : array();
		$handler = isset($data['handler_id']) ? (string) $data['handler_id'] : '';

		$instrument = (!empty($data['instrument']) && is_array($data['instrument']) && $handler !== self::INVOICE_HANDLER) ? $data['instrument'] : null;

		// The spec's own example is the older flat form {type: vault_token, token: vt_...}: read it too.
		if ($instrument === null && $handler !== self::INVOICE_HANDLER && !empty($data['token']) && is_string($data['token'])) {
			$instrument = array('type' => 'card', 'credential' => array('type' => (string) ($data['type'] ?? 'vault_token'), 'token' => $data['token']));
		}

		$out = array(
			'po'         => isset($data['purchase_order_number']) ? trim((string) $data['purchase_order_number']) : '',
			'terms'      => isset($data['payment_terms']) ? (string) $data['payment_terms'] : '',
			'handler'    => ($handler !== self::INVOICE_HANDLER) ? $handler : '',
			'instrument' => $instrument,
			'billing'    => (isset($data['billing_address']) && is_array($data['billing_address'])) ? $data['billing_address'] : null,
			'allowance'  => (isset($data['allowance']) && is_array($data['allowance'])) ? $data['allowance'] : null,
			'note'       => isset($body['order_notes']) ? mb_substr((string) $body['order_notes'], 0, 5000) : '',
		);

		// The invoice handler takes the purchase order number as its instrument's token, too.
		if ($handler === self::INVOICE_HANDLER && $out['po'] === '' && isset($data['instrument']['credential']['token'])) {
			$out['po'] = trim((string) $data['instrument']['credential']['token']);
		}

		return $out;
	}

	// ---------------------------------------------------------------------------------------------
	// Neutral state -> CheckoutSession
	// ---------------------------------------------------------------------------------------------

	/**
	 * @param object $session
	 * @return array An ACP CheckoutSession
	 */
	public static function session($session) {

		$view = ConfigboxAgentCommerce::view($session);
		$currency = strtolower($view['currency']);

		$lineItems = array();
		$lineIds = array();

		foreach ($view['lines'] as $line) {

			$lineIds[] = $line['lineId'];

			$entry = array(
				'id'       => $line['lineId'],
				'item'     => array('id' => $line['itemId']),
				'quantity' => (int) $line['quantity'],
				'name'     => $line['name'],
				'totals'   => array(),
			);

			if ($line['productId']) {
				$entry['product_id'] = 'product-'.(int) $line['productId'];
			}

			if ($line['net'] !== null) {
				$entry['unit_amount'] = self::minor($line['unitNet']);
				$entry['item']['unit_amount'] = self::minor($line['unitNet']);
				$entry['totals'] = array(
					self::total('items_base_amount', 'Base amount', $line['net']),
					self::total('subtotal', 'Subtotal', $line['net']),
					self::total('tax', 'Tax', (float) $line['tax']),
					self::total('total', 'Total', $line['net'] + (float) $line['tax']),
				);
			}

			$attributes = array();
			foreach ($line['attributes'] as $attribute) {
				if ($attribute['name'] !== '' && $attribute['value'] !== '') {
					$attributes[] = array('display_name' => $attribute['name'], 'value' => $attribute['value']);
				}
			}
			if ($attributes) {
				$entry['custom_attributes'] = $attributes;
			}

			$lineItems[] = $entry;
		}

		$totals = array();
		$delivery = array(self::total('fulfillment', 'Delivery', ($view['totals'] !== null) ? (float) $view['totals']['shipping'] : 0));
		if ($view['totals'] !== null) {
			$totals = self::documentTotals($view['totals'], $delivery);
		}

		$out = array(
			'id'           => $view['id'],
			'protocol'     => array('version' => self::VERSION),
			'status'       => self::status($view['status']),
			'currency'     => $currency,
			'line_items'   => $lineItems,
			'totals'       => $totals,
			'fulfillment_options' => array(array(
				'type'        => 'shipping',
				'id'          => 'store_arranged',
				'title'       => !empty($view['delivery']) ? (string) $view['delivery'] : KText::_('AGENTCOM_DELIVERY_TITLE', 'Delivery arranged by the store'),
				'description' => !empty($view['delivery'])
					? KText::_('AGENTCOM_DELIVERY_TEXT_PRICED', 'Made to order. The delivery charge is in the total; the store confirms the delivery date with the order confirmation.')
					: KText::_('AGENTCOM_DELIVERY_TEXT', 'Made to order. The store confirms the delivery date and any delivery charge with the order confirmation.'),
				'totals'      => $delivery,
			)),
			'selected_fulfillment_options' => $lineIds ? array(array('type' => 'shipping', 'option_id' => 'store_arranged', 'item_ids' => $lineIds)) : array(),
			'messages'     => self::messages($view['messages']),
			'links'        => self::links(),
			'capabilities' => array('payment' => array('handlers' => self::handlers((bool) $view['invoice']))),
			'created_at'   => self::time($view['createdAt']),
			'updated_at'   => self::time($view['updatedAt']),
			'expires_at'   => self::time($view['expiresAt']),
		);

		if (!empty($view['buyer']['email'])) {
			$out['buyer'] = array_filter(array(
				'email'        => $view['buyer']['email'],
				'first_name'   => $view['buyer']['firstName'] ?? '',
				'last_name'    => $view['buyer']['lastName'] ?? '',
				'phone_number' => $view['buyer']['phone'] ?? '',
			), 'strlen');
		}

		if (!empty($view['address'])) {
			$a = $view['address'];
			$out['fulfillment_details'] = array('address' => array_filter(array(
				'name'        => $a['name'] ?? '',
				'line_one'    => $a['line1'] ?? '',
				'line_two'    => $a['line2'] ?? '',
				'city'        => $a['city'] ?? '',
				'state'       => $a['state'] ?? '',
				'country'     => $a['country'] ?? '',
				'postal_code' => $a['postalCode'] ?? '',
				'company'     => $a['company'] ?? '',
			), 'strlen'));
		}

		if ($view['continueUrl']) {
			$out['continue_url'] = $view['continueUrl'];
		}

		if ($view['quote']) {
			$out['quote_id'] = (string) $view['quote']['number'];
			if (!empty($view['quote']['validUntil'])) {
				$out['quote_expires_at'] = self::time($view['quote']['validUntil']);
			}
		}

		if ($view['order']) {
			$out['order'] = self::order($session, (int) $view['order']['id']);
		}

		$out['metadata'] = array('store_checkout_id' => (string) $session->public_id);

		return $out;
	}

	/**
	 * An ACP Order (the complete response and the webhooks).
	 *
	 * @param object $session
	 * @param int    $orderId
	 * @return array
	 */
	public static function order($session, $orderId) {

		$order = ConfigboxStorefrontCommerceHelper::projectOrder((int) $orderId);
		$orderTotals = ConfigboxAgentCommerce::orderTotals($order);

		// Refunds the store made (a refunded payment on the ledger) - ACP reports them as adjustments.
		$adjustments = array();
		$refunded = 0.0;
		foreach (ConfigboxAgentCommerce::getRefunds((int) $orderId) as $refund) {
			$refunded += $refund['amount'];
			$adjustments[] = array('id' => 'refund_'.$refund['paymentId'], 'type' => 'refund', 'occurred_at' => self::time($refund['at']), 'status' => 'completed',
				'amount' => self::minor($refund['amount']), 'currency' => strtolower($refund['currency']));
		}

		$lines = array();
		foreach ($order['lines'] as $index => $line) {
			$quantity = (int) ($line['quantity'] ?? 1);
			$net = isset($line['lineTotalNet']) ? (float) $line['lineTotalNet'] : null;
			$entry = array(
				'id'       => 'li_'.(int) ($line['lineId'] ?? $line['id'] ?? $index),
				'title'    => (string) ($line['productTitle'] ?? $line['title'] ?? ''),
				'quantity' => array('ordered' => $quantity, 'current' => $quantity),
			);
			if ($net !== null) {
				$entry['subtotal'] = self::minor($net);
				$entry['unit_price'] = self::minor($quantity ? $net / $quantity : $net);
			}
			$lines[] = $entry;
		}

		return array(
			'type'                => 'order',
			'id'                  => (string) $order['orderNumber'],
			'checkout_session_id' => (string) $session->public_id,
			'order_number'        => ConfigboxAgentCommerce::shopOrderNumber($order),
			'permalink_url'       => ConfigboxAgentCommerce::documentUrl('order', (int) $orderId, (int) $session->party_id),
			'status'              => (string) $order['status'],
			'confirmation'        => array('confirmation_number' => ConfigboxAgentCommerce::shopOrderNumber($order)),
			'line_items'          => $lines,
			'totals'              => array_merge(
				self::documentTotals($orderTotals, $orderTotals['shipping'] ? array(self::total('fulfillment', 'Delivery', $orderTotals['shipping'])) : array()),
				$refunded ? array(self::total('amount_refunded', 'Refunded', $refunded)) : array()
			),
			'payment'             => self::orderPayment($order),
			'adjustments'         => $adjustments,
		);
	}

	/**
	 * @param array $order projectOrder()
	 * @return array {status: paid|unpaid, method?}
	 */
	protected static function orderPayment(array $order) {
		$out = array('status' => !empty($order['paid']) ? 'paid' : 'unpaid');

		// The provider of the newest ledger row (an invoice order has none).
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `provider_key` FROM `#__cbx_payment` WHERE `order_id` = :order ORDER BY `id` DESC LIMIT 1", array('order' => (int) $order['orderId']));
		$providerKey = (string) $db->loadResult();
		if ($providerKey !== '') {
			$out['provider'] = $providerKey;
		}
		return $out;
	}

	/**
	 * The store's own payment handler: on invoice, with the buyer's purchase order number. ACP defines
	 * no invoice handler; this one follows the PaymentHandler shape, needs no delegated payment and
	 * no PCI scope, and is settled by the store itself.
	 *
	 * @return array
	 */
	public static function invoiceHandler() {

		$terms = ConfigboxAgentCommerce::getPaymentTerms();

		return array(
			'id'                        => self::INVOICE_HANDLER,
			'name'                      => self::reverseDomain().'.invoice',
			'display_name'              => sprintf(KText::_('AGENTCOM_INVOICE_HANDLER', 'On invoice (%s)'), str_replace('_', ' ', $terms)),
			'version'                   => self::VERSION,
			'spec'                      => rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/cbx-api/acp/handlers/invoice',
			'requires_delegate_payment' => false,
			'requires_pci_compliance'   => false,
			'psp'                       => 'seller_managed',
			'config_schema'             => array('type' => 'object'),
			'instrument_schemas'        => array(),
			'config'                    => array(
				'payment_terms'                  => $terms,
				'requires_purchase_order_number' => true,
			),
		);
	}

	public static function reverseDomain() {
		$host = strtolower((string) parse_url(KenedoPlatform::p()->getUrlBase(), PHP_URL_HOST));
		return implode('.', array_reverse(explode('.', $host)));
	}

	protected static function links() {

		$out = array();

		// The store's own pages of the texts (Store information, ConfigboxLegalAcceptance); a store's observer of
		// onConfigboxLegalTexts decides which there are
		$pages = ConfigboxLegalAcceptance::getPageUrls(true);

		foreach (array('terms_of_use' => 'terms', 'privacy_policy' => 'privacy', 'seller_shop_policies' => 'withdrawal') as $type => $key) {
			$url = isset($pages[$key]) ? (string) $pages[$key] : '';
			if ($url !== '' && preg_match('#^https?://#', $url)) {
				$out[] = array('type' => $type, 'url' => $url);
			}
		}

		return $out;
	}

	/**
	 * @param array $messages Neutral messages
	 * @return array ACP messages
	 */
	public static function messages(array $messages) {

		$out = array();

		foreach ($messages as $m) {

			$entry = array('type' => $m['type'], 'content_type' => 'plain', 'content' => $m['content']);

			if ($m['type'] !== 'info' && $m['code'] !== '') {
				$entry['code'] = $m['code'];
			}
			if ($m['param'] !== '') {
				$entry['param'] = $m['param'];
			}
			if ($m['resolution'] !== '' && $m['type'] === 'error') {
				$entry['resolution'] = $m['resolution'];
			}

			$out[] = $entry;
		}

		return $out;
	}

	/**
	 * @param string $status Neutral status
	 * @return string ACP status
	 */
	public static function status($status) {
		switch ($status) {
			case ConfigboxAgentCommerce::STATUS_READY:            return 'ready_for_payment';
			case ConfigboxAgentCommerce::STATUS_PAYMENT_DUE:      return 'ready_for_payment';
			case ConfigboxAgentCommerce::STATUS_AWAITING_PRICES:  return 'pending_approval';
			case ConfigboxAgentCommerce::STATUS_PENDING_APPROVAL: return 'pending_approval';
			case ConfigboxAgentCommerce::STATUS_COMPLETED:        return 'completed';
			case ConfigboxAgentCommerce::STATUS_CANCELED:         return 'canceled';
			case ConfigboxAgentCommerce::STATUS_EXPIRED:          return 'expired';
			case ConfigboxAgentCommerce::STATUS_ESCALATED:        return 'requires_escalation';
			default:                                              return 'not_ready_for_payment';
		}
	}

	/**
	 * A checkout's or an order's totals: the lines at their regular price (items_base_amount), the
	 * customer's discount where there is one, the subtotal after it, then tax and total - so the lines add
	 * up to items_base_amount and the total is what the order charges.
	 *
	 * @param array   $totals {net (after the discount), tax, gross, discount (positive)}
	 * @param array[] $extra  totals between the subtotal and the tax (delivery)
	 * @return array[]
	 */
	public static function documentTotals(array $totals, array $extra = array()) {
		$discount = isset($totals['discount']) ? (float) $totals['discount'] : 0.0;
		$out = array(self::total('items_base_amount', 'Items', (float) $totals['net'] + $discount));
		if ($discount != 0.0) {
			$out[] = self::total('discount', 'Discount', $discount);
		}
		$out[] = self::total('subtotal', 'Subtotal', (float) $totals['net']);
		foreach ($extra as $total) {
			$out[] = $total;
		}
		$out[] = self::total('tax', 'Tax', (float) $totals['tax']);
		$out[] = self::total('total', 'Total', (float) $totals['gross']);
		return $out;
	}

	public static function total($type, $text, $amount) {
		return array('type' => $type, 'display_text' => $text, 'amount' => self::minor($amount));
	}

	/** Amount in minor units (cents). */
	public static function minor($amount) {
		return (int) round(((float) $amount) * 100);
	}

	public static function time($mysqlUtc) {
		return $mysqlUtc ? gmdate('Y-m-d\TH:i:s\Z', strtotime($mysqlUtc.' UTC')) : null;
	}

}
