<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxAgentCommerce — checkout sessions for AI agents that speak a commerce protocol.
 *
 * Two protocols bring an agent to the store's checkout: the Agentic Commerce Protocol (ACP, OpenAI and
 * Stripe) and the Universal Commerce Protocol (UCP, Google). Both have the same shape - an agent opens
 * a checkout session with items, the store answers with the authoritative state (lines, totals,
 * messages, status), the agent updates it, then completes it and an order exists. This class is that
 * shape ONCE, in the store's own terms; ConfigboxAgentCommerceAcp and ConfigboxAgentCommerceUcp read
 * and write the wire formats around it.
 *
 * HOW A SESSION MAPS ONTO THE STORE
 * ---------------------------------
 *   - The buyer is the customer the bearer token is bound to (a customer's own agent connection,
 *     OAuth or a token the store issued). Never an e-mail address in the request: a store that
 *     invoices cannot let an unproven address order on somebody's account. An unbound token can read
 *     the discovery documents and the product feed, not open a checkout.
 *   - A line item is a configuration. `product-<id>` starts one from the product's starting
 *     configuration; `configuration-<id>` is a configuration the agent built with the configurator
 *     tools (MCP: cbx_shop_start_configuration, cbx_shop_apply_selections ...) in the customer's
 *     cart. Both live in the customer's cart while the session is open - visible in the shop too.
 *   - Every step runs THROUGH THE STOREFRONT TOOLS (ConfigboxMcpHelper::runToolForAgent()): the
 *     same scope gate, the same rules, the same agent activity log, the same limits, approvals and
 *     store hold as an agent on MCP gets. Nothing here writes a quote or an order by itself.
 *   - Completing makes a quote of the session's lines (cbx_shop_request_quote) and accepts it
 *     (cbx_shop_accept_quote): the order is made the one way every Commerce 2 order is made, so its
 *     webhooks, mails, approvals and the store's hold apply. A purchase order number becomes the
 *     order's customer reference, the company's cost centre its cost centre, and the payment is the
 *     store's "Pay on invoice" method - net terms.
 *   - Prices the store names by hand: completing raises the quote request and the session waits
 *     (`awaiting_prices`); once the store released the prices the agent completes again.
 *   - Above a buyer's or the connection's limit, or where the store holds agent orders: the session
 *     waits (`pending_approval`) and becomes `completed` when somebody approves.
 *
 * WHERE THE HOST RUNS CHECKOUT (Magento): completing places the host's order (Commerce2QuoteService::
 * accept(), as for an agent on MCP), so the protocols are on only while agents may place shop orders
 * (ConfigboxCommerce2Settings::agentsMayPlaceHostOrders()). The session's lines still live in the
 * customer's ConfigBox cart (ConfigboxStorefrontCommerceHelper::withCheckoutCart()), never in the host's.
 * The host's shipping is in the totals from the first look on, and what would stop its order is said
 * before the agent completes (hostCharges()).
 *
 * The neutral statuses: open (lines or details missing) · ready · awaiting_prices · pending_approval ·
 * completed · canceled · expired · escalated (the shop completes it: host checkout).
 *
 * @see ConfigboxAgentCommerceAcp, ConfigboxAgentCommerceUcp, ConfigboxControllerAgentcommerce
 * @see docs/technical/com_configbox_agent_commerce_protocols.md
 */
class ConfigboxAgentCommerce {

	const PROTOCOL_ACP = 'acp';
	const PROTOCOL_UCP = 'ucp';

	const STATUS_OPEN = 'open';
	const STATUS_READY = 'ready';
	const STATUS_AWAITING_PRICES = 'awaiting_prices';
	const STATUS_PENDING_APPROVAL = 'pending_approval';
	const STATUS_COMPLETED = 'completed';
	const STATUS_CANCELED = 'canceled';
	const STATUS_EXPIRED = 'expired';
	const STATUS_ESCALATED = 'escalated';
	/** The order is placed, its delegated payment was declined: complete again with another credential. */
	const STATUS_PAYMENT_DUE = 'payment_due';

	/** Hours an untouched open session lives. */
	const SESSION_HOURS = 72;

	/** Who may buy on invoice through a protocol: `companies` (default), `everyone`, `nobody`. */
	const INVOICE_COMPANIES = 'companies';
	const INVOICE_EVERYONE = 'everyone';
	const INVOICE_NOBODY = 'nobody';

	/** @var string The protocol the running request came through ('' for MCP and everything else). */
	protected static $currentProtocol = '';

	// ---------------------------------------------------------------------------------------------
	// Settings (Commerce settings store, key/value - the same on every platform)
	// ---------------------------------------------------------------------------------------------

	/**
	 * @param string $protocol acp | ucp
	 * @return bool The protocol's switch (off by default) - and the store open to customers' agents, and,
	 *              where the host runs checkout, to orders by them: a checkout must be able to end in one.
	 */
	public static function isEnabled($protocol) {
		if (!in_array($protocol, array(self::PROTOCOL_ACP, self::PROTOCOL_UCP), true)) {
			return false;
		}
		return ((string) ConfigboxCommerce2Settings::get($protocol.'_enabled', '0') === '1') && ConfigboxStorefrontMcpHelper::isEnabled()
			&& (!ConfigboxCommerce2Settings::hostOwnsCheckout() || ConfigboxCommerce2Settings::agentsMayPlaceHostOrders());
	}

	/** @return bool Whether AP2 mandates sent with a UCP checkout are checked and kept. */
	public static function acceptsAp2() {
		return ((string) ConfigboxCommerce2Settings::get('ap2_enabled', '0') === '1');
	}

	/** @return string companies | everyone | nobody */
	public static function getInvoiceAudience() {
		$value = (string) ConfigboxCommerce2Settings::get('agent_invoice_for', self::INVOICE_COMPANIES);
		return array_key_exists($value, self::getInvoiceAudiences()) ? $value : self::INVOICE_COMPANIES;
	}

	public static function getInvoiceAudiences() {
		return array(
			self::INVOICE_COMPANIES => KText::_('AGENTCOM_INVOICE_COMPANIES', 'Company and sales partner accounts'),
			self::INVOICE_EVERYONE  => KText::_('AGENTCOM_INVOICE_EVERYONE', 'Every customer account'),
			self::INVOICE_NOBODY    => KText::_('AGENTCOM_INVOICE_NOBODY', 'Nobody - agents only prepare orders'),
		);
	}

	/** @return string immediate | net_15 | net_30 | net_60 | net_90 */
	public static function getPaymentTerms() {
		$value = (string) ConfigboxCommerce2Settings::get('agent_payment_terms', 'net_30');
		return array_key_exists($value, self::getPaymentTermChoices()) ? $value : 'net_30';
	}

	public static function getPaymentTermChoices() {
		return array(
			'immediate' => KText::_('AGENTCOM_TERMS_IMMEDIATE', 'Due on receipt of the invoice'),
			'net_15'    => KText::_('AGENTCOM_TERMS_NET15', '15 days net'),
			'net_30'    => KText::_('AGENTCOM_TERMS_NET30', '30 days net'),
			'net_60'    => KText::_('AGENTCOM_TERMS_NET60', '60 days net'),
			'net_90'    => KText::_('AGENTCOM_TERMS_NET90', '90 days net'),
		);
	}

	/** @return int Days of the terms (0 for immediate). */
	public static function getPaymentTermDays($terms = null) {
		$terms = ($terms === null) ? self::getPaymentTerms() : (string) $terms;
		return (strpos($terms, 'net_') === 0) ? (int) substr($terms, 4) : 0;
	}

	public static function setCurrentProtocol($protocol) {
		self::$currentProtocol = (string) $protocol;
	}

	/** @return string acp | ucp | '' */
	public static function getCurrentProtocol() {
		return self::$currentProtocol;
	}

	// ---------------------------------------------------------------------------------------------
	// Sessions
	// ---------------------------------------------------------------------------------------------

	/**
	 * Opens a session for the connection's customer.
	 *
	 * @param string $protocol
	 * @param string $version
	 * @param array  $input Neutral input - see applyInput()
	 * @return object The session row
	 * @throws ConfigboxAgentCommerceError
	 */
	public static function create($protocol, $version, array $input) {

		$ctx = self::requireBuyer();

		$session = new stdClass();
		$session->id = null;
		$session->public_id = (($protocol === self::PROTOCOL_ACP) ? 'cs_' : 'chk_').bin2hex(random_bytes(12));
		$session->protocol = $protocol;
		$session->protocol_version = mb_substr((string) $version, 0, 20);
		$session->status = self::STATUS_OPEN;
		$session->cb_user_id = $ctx['cbUserId'];
		$session->party_id = $ctx['partyId'];
		$session->token_id = $ctx['tokenId'] ?: null;
		$session->connection_key = ($ctx['connectionKey'] !== '') ? mb_substr($ctx['connectionKey'], 0, 120) : null;
		$session->currency = strtoupper(ConfigboxCurrencyHelper::getBaseCurrency()->code);
		$session->agent_identity = (ConfigboxAgentSignature::describe() !== '') ? mb_substr(ConfigboxAgentSignature::describe(), 0, 255) : null;
		$session->created_at = gmdate('Y-m-d H:i:s');
		$session->updated_at = $session->created_at;
		$session->expires_at = gmdate('Y-m-d H:i:s', time() + self::SESSION_HOURS * 3600);
		$session->state = array('items' => array(), 'buyer' => null, 'address' => null, 'po' => null, 'terms' => null, 'note' => null, 'costCenter' => null, 'quoteId' => null);

		// The session's starting point can be a quote the store gave the customer.
		if (!empty($input['quoteRef'])) {
			$session->state['quoteId'] = self::resolveOwnQuote($ctx, (string) $input['quoteRef']);
			$session->quote_id = $session->state['quoteId'];
		}

		self::applyInput($session, $input);

		self::store($session);

		ConfigboxAgentLogHelper::recordEvent('agent_commerce_checkout', (int) $ctx['tokenId'], (int) $ctx['cbUserId'],
			array('checkout' => $session->public_id, 'protocol' => strtoupper($protocol)), ConfigboxAgentLogHelper::SURFACE_STOREFRONT);

		return $session;
	}

	/**
	 * @param string $publicId
	 * @param string $protocol
	 * @return object
	 * @throws ConfigboxAgentCommerceError not_found when it is not this customer's
	 */
	public static function load($publicId, $protocol) {

		$ctx = self::requireBuyer();

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_agent_checkout` WHERE `public_id` = ? AND `protocol` = ? AND `cb_user_id` = ?", array((string) $publicId, (string) $protocol, (int) $ctx['cbUserId']));
		$row = $db->loadObject();

		if (!$row) {
			throw new ConfigboxAgentCommerceError(404, 'invalid_request', 'not_found', 'There is no checkout session "'.$publicId.'" for this customer.');
		}

		$state = json_decode((string) $row->state, true);
		$row->state = is_array($state) ? $state : array('items' => array());
		$row->mandates = $row->mandates ? json_decode((string) $row->mandates, true) : null;

		self::refresh($row);

		return $row;
	}

	/**
	 * Applies an update (items, buyer, address, purchase order ...).
	 *
	 * @param object $session
	 * @param array  $input
	 * @return object
	 * @throws ConfigboxAgentCommerceError
	 */
	public static function update($session, array $input) {

		self::assertChangeable($session);
		self::applyInput($session, $input);
		self::store($session);

		return $session;
	}

	/**
	 * Cancels: what the session put into the customer's cart goes again; a configuration the agent
	 * built itself stays in the cart.
	 *
	 * @param object $session
	 * @return object
	 * @throws ConfigboxAgentCommerceError 405 when it is completed or canceled already
	 */
	public static function cancel($session) {

		if (in_array($session->status, array(self::STATUS_COMPLETED, self::STATUS_CANCELED), true)) {
			throw new ConfigboxAgentCommerceError(405, 'invalid_request', 'not_cancelable', 'This checkout session is '.$session->status.' and cannot be canceled.');
		}

		self::cancelPendingPayment($session);

		if (empty($session->order_id) && empty($session->quote_id)) {
			foreach ($session->state['items'] as $item) {
				if (!empty($item['createdHere']) && !empty($item['positionId'])) {
					self::tool('cbx_shop_remove_cart_line', array('cart_position_id' => (int) $item['positionId']), true);
				}
			}
		}

		$session->status = self::STATUS_CANCELED;
		self::store($session);

		return $session;
	}

	/**
	 * Completes: the order is placed (or the quote requested, or the order parked for an approval).
	 *
	 * @param object $session
	 * @param array  $payment {po, terms, handler, instrument, costCenter, note}
	 * @param string $idempotencyKey
	 * @return object
	 * @throws ConfigboxAgentCommerceError
	 */
	public static function complete($session, array $payment, $idempotencyKey = '') {

		$delegated = !empty($payment['handler']) || !empty($payment['instrument']);

		// An order of this session that is placed and not paid yet (a declined card, a 3-D Secure the
		// buyer abandoned, an approval that came through): completing again with a credential pays it.
		if (!empty($session->order_id) && in_array($session->status, array(self::STATUS_COMPLETED, self::STATUS_PAYMENT_DUE, self::STATUS_ESCALATED), true)) {
			if ($delegated && !self::isOrderPaid((int) $session->order_id)) {
				$plan = self::resolveDelegated($session, $payment);
				// A payment still waiting for 3-D Secure goes first - it must not be paid twice.
				self::cancelPendingPayment($session);
				return self::pay($session, $plan);
			}
			if ($session->status === self::STATUS_COMPLETED) {
				return $session;
			}
		}

		if ($session->status === self::STATUS_COMPLETED) {
			return $session;
		}

		self::assertChangeable($session, true);

		foreach (array('po', 'terms', 'costCenter', 'note') as $key) {
			if (isset($payment[$key]) && $payment[$key] !== null && $payment[$key] !== '') {
				$session->state[$key] = (string) $payment[$key];
			}
		}

		$view = self::view($session);

		if ($view['status'] === self::STATUS_OPEN) {
			throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'not_ready', 'This checkout session is not ready to be completed: '.self::firstError($view).'.');
		}

		// Delegated: the order is placed without a payment method, then charged (pay()). The credential
		// never travels through a tool call - tool arguments are logged and kept for idempotency.
		$plan = $delegated ? self::resolveDelegated($session, $payment) : null;
		$providerId = $delegated ? 0 : self::resolvePayment($session, $payment);

		$args = array(
			'customer_reference' => self::cut($session->state['po'], 255),
			'cost_center'        => self::cut($session->state['costCenter'], 64),
			'payment_method_id'  => $providerId ?: null,
		);

		// A quote that exists (the session started from it, or prices were requested earlier) is
		// accepted; else the lines become a quote now.
		if (empty($session->quote_id)) {

			// Somebody who may order and not ask for quotes: the quote is only the step to the order then, so
			// what the shop's checkout asks is asked first and nothing is left behind when it says no.
			$isStep = (ConfigboxCommerce2DirectOrder::getQuoteRequestBlocker((int) $session->cb_user_id) !== '');

			if ($isStep) {
				self::assertMayOrderDirectly($session);
			}

			$addressId = self::saveAddress($session);
			$cartId = self::isolateLines($session);

			$quoteArgs = array_filter(array(
				'cart_id'             => $cartId,
				'shipping_address_id' => $addressId ?: null,
				'billing_address_id'  => ($addressId && !self::partyDefault($session, 'default_billing_address_id')) ? $addressId : null,
				'customer_reference'  => $args['customer_reference'],
				'cost_center'         => $args['cost_center'],
				'note'                => self::buyerNote($session),
			), function ($v) { return $v !== null && $v !== ''; });

			$quote = $isStep
				? ConfigboxStorefrontCommerceHelper::withQuoteAsStep(function () use ($quoteArgs) { return self::tool('cbx_shop_request_quote', $quoteArgs); })
				: self::tool('cbx_shop_request_quote', $quoteArgs);

			self::restoreOtherLines($session);

			$session->quote_id = isset($quote['quoteId']) ? (int) $quote['quoteId'] : null;
			$session->cart_id = $cartId;
			$session->state['quoteId'] = $session->quote_id;
			self::giveQuoteBuyerPhone($session);

			if (empty($quote['pricesReleased'])) {
				$session->status = self::STATUS_AWAITING_PRICES;
				if ($plan) {
					$session->state['paymentNote'] = 'not_charged_awaiting_prices';
				}
				self::store($session);
				return $session;
			}

			// Stored before the order exists: the order webhooks find the session through its quote.
			self::store($session);
		}

		try {
			$result = self::tool('cbx_shop_accept_quote', array_filter(array(
				'quote_id'           => (int) $session->quote_id,
				'payment_method_id'  => $args['payment_method_id'],
				'customer_reference' => $args['customer_reference'],
				'cost_center'        => $args['cost_center'],
				'idempotency_key'    => ($idempotencyKey !== '') ? mb_substr($session->public_id.':'.$idempotencyKey, 0, 200) : null,
			), function ($v) { return $v !== null && $v !== ''; }));
		}
		catch (ConfigboxAgentCommerceError $e) {
			self::store($session);
			throw $e;
		}

		if (!empty($result['awaitingApproval']) || !empty($result['awaitingStoreApproval'])) {
			$session->status = self::STATUS_PENDING_APPROVAL;
			$session->state['waitingFor'] = !empty($result['awaitingStoreApproval']) ? 'store' : 'buyer';
			// A delegated credential is short-lived and never kept: it is not charged now. Once approved,
			// the agent completes again with a fresh one (or the store arranges payment).
			if ($plan) {
				$session->state['paymentNote'] = 'not_charged_pending_approval';
			}
		}
		elseif (!empty($result['orderId']) && $plan) {
			$session->order_id = (int) $result['orderId'];
			self::store($session);
			return self::pay($session, $plan);
		}
		elseif (!empty($result['orderId'])) {
			$session->order_id = (int) $result['orderId'];
			$session->status = self::STATUS_COMPLETED;
			$session->state['payment'] = isset($result['payment']) ? $result['payment'] : null;
		}
		elseif (!empty($result['checkoutUrl'])) {
			$session->status = self::STATUS_ESCALATED;
			$session->state['continueUrl'] = (string) $result['checkoutUrl'];
		}

		self::store($session);

		return $session;
	}

	/**
	 * What the shop's checkout asks before an order (ConfigboxCommerce2DirectOrder): the customer may order, and
	 * no line of the session hides its price.
	 *
	 * @param object $session
	 * @throws ConfigboxAgentCommerceError with the shop's reason
	 */
	protected static function assertMayOrderDirectly($session) {

		$userId = (int) $session->cb_user_id;
		$blocker = ConfigboxCommerce2DirectOrder::getBlocker(null, (int) $session->party_id, $userId);

		if ($blocker === '') {
			$positionIds = array_map('intval', array_column($session->state['items'], 'positionId'));
			if (ConfigboxCommerce2DirectOrder::positionsHidePrices(ConfigboxStorefrontCommerceHelper::getOpenCartId($userId), $positionIds)) {
				$blocker = ConfigboxCommerce2DirectOrder::getPricesOnRequestSentence();
			}
		}

		if ($blocker !== '') {
			throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'invalid', $blocker);
		}
	}

	// ---------------------------------------------------------------------------------------------
	// The authoritative state
	// ---------------------------------------------------------------------------------------------

	/**
	 * The session as the store sees it now: lines with prices, totals, what is missing, the order.
	 * Protocol-neutral; the serializers turn it into their wire format.
	 *
	 * @param object $session
	 * @return array
	 */
	public static function view($session) {

		$out = array(
			'id'          => (string) $session->public_id,
			'status'      => (string) $session->status,
			'currency'    => (string) $session->currency,
			'lines'       => array(),
			'totals'      => null,
			'messages'    => array(),
			'buyer'       => isset($session->state['buyer']) ? $session->state['buyer'] : null,
			'address'     => isset($session->state['address']) ? $session->state['address'] : null,
			'po'          => isset($session->state['po']) ? $session->state['po'] : null,
			'terms'       => self::getPaymentTerms(),
			'termsDays'   => self::getPaymentTermDays(),
			'quote'       => null,
			'order'       => null,
			'continueUrl' => isset($session->state['continueUrl']) ? $session->state['continueUrl'] : null,
			'createdAt'   => $session->created_at,
			'updatedAt'   => $session->updated_at,
			'expiresAt'   => $session->expires_at,
			'agent'       => $session->agent_identity,
			'invoice'     => self::mayPayOnInvoice($session),
		);

		// Once there is a document, the document is the truth.
		if (!empty($session->order_id)) {
			$order = ConfigboxStorefrontCommerceHelper::projectOrder((int) $session->order_id);
			$out['order'] = array('id' => (int) $session->order_id, 'number' => $order['orderNumber'], 'shopNumber' => self::shopOrderNumber($order), 'status' => $order['status'], 'paid' => $order['paid'], 'url' => self::documentUrl('order', (int) $session->order_id, (int) $session->party_id));
			$out['lines'] = self::linesFromDocument($order['lines'], $session);
			$out['totals'] = self::orderTotals($order);
			$out['delivery'] = $out['totals']['shippingTitle'];
			$out['payment'] = isset($session->state['payment']) ? $session->state['payment'] : null;
			if ($session->status === self::STATUS_PAYMENT_DUE) {
				$out['messages'][] = self::message('error', 'payment_declined', self::paymentParam($session), sprintf(KText::_('AGENTCOM_MSG_PAYMENT_DUE', 'The payment was declined. Order %s is placed and waits for payment: complete the checkout again with another payment credential.'), $order['orderNumber']).(!empty($session->state['payment']['message']) ? ' ('.$session->state['payment']['message'].')' : ''), 'recoverable');
			}
			elseif ($session->status === self::STATUS_ESCALATED && isset($session->state['payment']['state']) && $session->state['payment']['state'] === 'requires_action') {
				$out['messages'][] = self::message('info', 'requires_3ds', '', KText::_('AGENTCOM_MSG_PAYMENT_CONFIRM', 'The card issuer wants the buyer to confirm this payment (3-D Secure). Send the buyer to continue_url; the order is paid once they confirm.'), 'requires_buyer_review');
			}
			elseif (!$order['paid'] && !empty($session->state['paymentNote'])) {
				$out['messages'][] = self::message('info', 'payment_not_charged', '', KText::_('AGENTCOM_MSG_PAYMENT_NOT_CHARGED', 'The order was approved after the checkout was completed, so the payment credential was not charged. Complete the checkout again with a fresh payment credential to pay it.'), 'requires_buyer_input');
			}
			return $out;
		}

		if (!empty($session->quote_id)) {
			$quote = Commerce2QuoteService::projectQuote((int) $session->quote_id, true);
			if ($quote) {
				$out['quote'] = array('id' => (int) $quote['quoteId'], 'number' => $quote['quoteNumber'], 'status' => $quote['status'], 'validUntil' => $quote['validUntil'], 'pricesReleased' => $quote['pricesReleased'], 'url' => self::documentUrl('quote', (int) $quote['quoteId'], (int) $session->party_id));
				$out['lines'] = self::linesFromDocument($quote['lines'], $session);
				$out['totals'] = isset($quote['totals']) ? self::totalsFromDocument($quote['totals']) : null;
				if (empty($out['continueUrl'])) {
					$out['continueUrl'] = $out['quote']['url'];
				}
				if ($session->status === self::STATUS_AWAITING_PRICES) {
					$out['messages'][] = self::message('info', 'approval_required', '', sprintf(KText::_('AGENTCOM_MSG_AWAITING_PRICES', 'The store names the prices of this order itself. Quote %s was requested; complete the checkout again once the store has released the prices.'), $quote['quoteNumber']), 'requires_buyer_review');
				}
				elseif ($session->status === self::STATUS_PENDING_APPROVAL) {
					$out['messages'][] = self::message('info', 'approval_required', '', (isset($session->state['waitingFor']) && $session->state['waitingFor'] === 'store')
						? KText::_('AGENTCOM_MSG_STORE_APPROVAL', 'The store approves orders placed by AI agents before they become binding. The order is submitted and waits for that approval.')
						: KText::_('AGENTCOM_MSG_BUYER_APPROVAL', 'This order is above what the buyer, or this connection, may order alone. It waits for an approval in the customer\'s account.'), 'requires_buyer_review');
				}
				elseif (!$quote['acceptable'] && !empty($quote['whyNotAcceptable']) && $session->status !== self::STATUS_COMPLETED) {
					$out['messages'][] = self::message('error', 'invalid', '', (string) $quote['whyNotAcceptable'], 'requires_buyer_review');
				}
				$undecided = in_array($session->status, array(self::STATUS_OPEN, self::STATUS_READY), true);
				if ($out['totals'] !== null && ($undecided ? $quote['acceptable'] : $session->status === self::STATUS_PENDING_APPROVAL)) {
					$out = self::withHostCharges($out, self::quoteRow((int) $session->quote_id), null, $session);
				}
				// Opened from a quote: ready as soon as the quote can be accepted. (It stayed "open" with nothing
				// to say why, and an agent completes only what is ready.)
				if ($undecided) {
					$out['status'] = ($out['totals'] !== null && $quote['acceptable'] && !self::hasErrors($out)) ? self::STATUS_READY : self::STATUS_OPEN;
				}
				if (!empty($session->state['paymentNote']) && in_array($session->status, array(self::STATUS_AWAITING_PRICES, self::STATUS_PENDING_APPROVAL), true)) {
					$out['messages'][] = self::message('info', 'payment_not_charged', '', KText::_('AGENTCOM_MSG_PAYMENT_DEFERRED', 'The payment credential was not charged: the order waits first. Complete the checkout again with a fresh payment credential once it is approved or priced.'), 'requires_buyer_input');
				}
			}
			return $out;
		}

		// Lines from the customer's cart, priced the way the cart prices them for this customer.
		$cartId = ConfigboxStorefrontCommerceHelper::getOpenCartId((int) $session->cb_user_id);
		$positions = array();

		if ($cartId) {
			$cart = KenedoModel::getModel('ConfigboxModelCart')->getCartDetails($cartId);
			foreach (($cart && !empty($cart->positions)) ? $cart->positions : array() as $position) {
				$positions[(int) $position->id] = $position;
			}
		}

		$showPrices = self::pricesShown($session);
		$allPriced = $showPrices;
		// The positions of the session's lines, as the order will freeze them
		$linePositions = array();

		foreach ($session->state['items'] as $index => $item) {

			$line = array(
				'itemId'     => (string) $item['key'],
				'lineId'     => 'li_'.(int) $item['positionId'],
				'quantity'   => (int) $item['quantity'],
				'positionId' => (int) $item['positionId'],
				'productId'  => isset($item['productId']) ? (int) $item['productId'] : 0,
				'name'       => isset($item['name']) ? (string) $item['name'] : '',
				'net'        => null,
				'tax'        => null,
				'unitNet'    => null,
				'url'        => null,
				'image'      => null,
				'attributes' => array(),
			);

			if (!empty($item['error'])) {
				$out['messages'][] = self::message('error', $item['errorCode'] ?? 'invalid', '$.line_items['.$index.']', (string) $item['error'], 'recoverable');
				$out['lines'][] = $line;
				$allPriced = false;
				continue;
			}

			$position = isset($positions[(int) $item['positionId']]) ? $positions[(int) $item['positionId']] : null;

			if (!$position) {
				$out['messages'][] = self::message('error', 'not_found', '$.line_items['.$index.']', KText::_('AGENTCOM_MSG_LINE_GONE', 'This configuration is no longer in the customer\'s cart.'), 'recoverable');
				$out['lines'][] = $line;
				$allPriced = false;
				continue;
			}

			$line['quantity'] = max(1, (int) $position->quantity);
			$line['productId'] = (int) $position->prod_id;
			$line['name'] = isset($position->productData->title) ? (string) $position->productData->title : $line['name'];
			$line['attributes'] = self::positionAttributes((int) $position->id);

			if ($showPrices) {
				$linePositions[count($out['lines'])] = $position;
			}

			$out['lines'][] = $line;
		}

		// Priced as the order will be (Commerce2FreezeService::preview()): taxed by the address the order
		// gets - the one the agent sent, else the customer's default - and with the customer's group
		// discount on the whole, split over the tax rates as the order splits it. What the agent is told
		// is what the order charges.
		if ($showPrices && $linePositions) {
			$preview = self::preview($session, $cartId ? $cart : null, $linePositions);
			foreach ($preview->figures->lines as $index => $figure) {
				$out['lines'][$index]['net'] = round($figure->net, 2);
				$out['lines'][$index]['tax'] = round($figure->tax, 2);
				$out['lines'][$index]['unitNet'] = round($figure->net / max(1, $out['lines'][$index]['quantity']), 2);
			}
			$basis = Commerce2FreezeService::previewBasis($preview);
			$out['taxBasis'] = $basis;
			if ($allPriced && count($out['lines'])) {
				$out['totals'] = array(
					'net'      => round($preview->figures->net, 2),
					'tax'      => round($preview->figures->tax, 2),
					'gross'    => round($preview->figures->net, 2) + round($preview->figures->tax, 2),
					'discount' => round($preview->figures->discount, 2),
					'shipping' => 0.0,
				);
			}
			if ($out['totals'] !== null && !self::hasErrors($out) && self::hasDeliveryAddress($session)) {
				list($quoteLike, $lineLikes) = self::previewAsQuote($session, $preview, $out, $linePositions);
				$out = self::withHostCharges($out, $quoteLike, $lineLikes, $session);
			}
			if ($basis['note'] !== '') {
				$out['messages'][] = self::message('info', 'tax_exempt', '', $basis['note']);
			}
		}

		if (!count($session->state['items'])) {
			$out['messages'][] = self::message('error', 'missing', '$.line_items', KText::_('AGENTCOM_MSG_NO_ITEMS', 'The checkout has no items yet.'), 'recoverable');
		}

		if (!$showPrices && count($out['lines'])) {
			$out['messages'][] = self::message('info', 'approval_required', '', KText::_('AGENTCOM_MSG_PRICES_ON_REQUEST', 'The store names the prices for this customer itself. Completing the checkout sends a quote request; the order follows once the prices are released.'), 'requires_buyer_review');
		}

		if (!self::hasDeliveryAddress($session)) {
			$out['messages'][] = self::message('error', 'missing', '$.fulfillment_details.address', KText::_('AGENTCOM_MSG_NO_ADDRESS', 'A delivery address is needed: send fulfillment_details.address, or the customer saves a default address in their account.'), 'requires_buyer_input');
		}

		// What the status is, from what is there - unless the session moved on already.
		if (in_array($session->status, array(self::STATUS_OPEN, self::STATUS_READY), true)) {
			$out['status'] = self::hasErrors($out) ? self::STATUS_OPEN : self::STATUS_READY;
		}

		return $out;
	}

	/** @return bool Whether the view names something that stands in the way */
	protected static function hasErrors(array $view) {
		return in_array('error', array_column($view['messages'], 'type'), true);
	}

	// ---------------------------------------------------------------------------------------------
	// The host's order (Magento): its shipping in the totals, its refusals before the agent completes
	// ---------------------------------------------------------------------------------------------

	/**
	 * Adds what the host would charge on top (shipping, its tax) to a view that has totals - or the
	 * sentence that says why the host would not take the order, which makes the checkout not ready. The
	 * view as it is where the store runs its own checkout.
	 *
	 * @param array         $out   view()
	 * @param object        $quote A quote row, or previewAsQuote()'s
	 * @param object[]|null $lines null for the quote's own
	 * @param object        $session
	 * @return array
	 */
	protected static function withHostCharges(array $out, $quote, $lines, $session) {

		if (!ConfigboxCommerce2Settings::hostOwnsCheckout()) {
			return $out;
		}

		try {
			$charges = KenedoPlatform::p()->previewHostOrder($quote, $lines, (int) $session->party_id);
			$out['totals'] = self::addCharges($out['totals'], $charges);
			$out['delivery'] = $charges['shippingTitle'];
		}
		catch (ConfigboxHostOrderUnavailable $e) {
			// The host cannot say now - nothing is wrong with the checkout
			throw new ConfigboxAgentCommerceError(503, 'service_unavailable', 'service_unavailable', $e->getMessage());
		}
		catch (KenedoValidationException $e) {
			// Submitted and waiting: whoever approves it hears what stands in the way
			if ($session->status === self::STATUS_PENDING_APPROVAL) {
				return $out;
			}
			$hint = ($lines === null) ? ' '.KText::_('AGENTCOM_MSG_NEW_CHECKOUT', 'The lines of this checkout are fixed in its quote: to change them, open a new checkout.') : '';
			$out['messages'][] = self::message('error', 'invalid', '', $e->getMessage().$hint, 'recoverable');
			$out['status'] = self::STATUS_OPEN;
		}

		return $out;
	}

	/**
	 * The open checkout as the quote it would become, for the host to build its order from.
	 *
	 * @param object   $session
	 * @param object   $preview   preview()
	 * @param array    $out       view(), its lines and totals filled in
	 * @param object[] $positions Line index => cart position
	 * @return array {object quote, object[] lines}
	 */
	protected static function previewAsQuote($session, $preview, array $out, array $positions) {

		$quote = new stdClass();
		$quote->id = 0;
		$quote->quote_number = (string) $session->public_id;
		$quote->source = 'native';
		$quote->currency = (string) $session->currency;
		$quote->customer_party_id = (int) $session->party_id;
		$quote->author_party_id = (int) $session->party_id;
		$quote->agent_token_id = (int) $session->token_id;
		$quote->customer_reference = isset($session->state['po']) ? (string) $session->state['po'] : '';
		$quote->total_net = $out['totals']['net'];
		$quote->total_tax = $out['totals']['tax'];
		$quote->total_discount = $out['totals']['discount'];
		$quote->billing_address_snapshot = $preview->document->billing_address_snapshot;
		$quote->shipping_address_snapshot = $preview->document->shipping_address_snapshot;

		$lines = array();
		foreach ($positions as $index => $position) {
			$line = new stdClass();
			$line->id = 0;
			$line->product_id = (int) $position->prod_id;
			$line->product_snapshot = json_encode(array('title' => $out['lines'][$index]['name']));
			$line->quantity = $out['lines'][$index]['quantity'];
			$line->line_total_net = $preview->figures->lines[$index]->net;
			$line->tax_rate = $preview->figures->lines[$index]->rate;
			$lines[] = $line;
		}

		return array($quote, $lines);
	}

	/**
	 * Document totals with what the host adds. The total is the host's own, to the cent.
	 *
	 * @param array $totals  totalsFromDocument()
	 * @param array $charges shippingNet, grandTotal
	 * @return array
	 */
	protected static function addCharges(array $totals, array $charges) {
		$totals['shipping'] = round((float) $charges['shippingNet'], 2);
		$totals['gross'] = round((float) $charges['grandTotal'], 2);
		$totals['tax'] = round($totals['gross'] - round($totals['net'], 2) - $totals['shipping'], 2);
		return $totals;
	}

	/**
	 * What an order charges: its own totals, and with the host's shipping where it is a host order.
	 *
	 * @param array $order ConfigboxStorefrontCommerceHelper::projectOrder()
	 * @return array net, tax, gross, discount, shipping, shippingTitle (the host's shipping method, '' without)
	 */
	public static function orderTotals(array $order) {

		$totals = self::totalsFromDocument($order['totals']);
		$hostRef = ConfigboxStorefrontCommerceHelper::hostOrderRef((int) $order['orderId']);
		$charges = ($hostRef !== '') ? KenedoPlatform::p()->getHostOrderCharges($hostRef) : null;

		return ($charges ? self::addCharges($totals, $charges) : $totals) + array('shippingTitle' => $charges ? $charges['shippingTitle'] : '');
	}

	/**
	 * The number the customer knows the order by: the host's where it is a host order.
	 *
	 * @param array $order ConfigboxStorefrontCommerceHelper::projectOrder()
	 * @return string
	 */
	public static function shopOrderNumber(array $order) {
		$hostRef = ConfigboxStorefrontCommerceHelper::hostOrderRef((int) $order['orderId']);
		return ($hostRef !== '') ? $hostRef : (string) $order['orderNumber'];
	}

	/** @return object|null */
	protected static function quoteRow($quoteId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = ?", array((int) $quoteId));
		return $db->loadObject();
	}

	/**
	 * Brings a waiting session up to date: an approval that was given, prices that were released, a
	 * quote that expired, a session past its time.
	 *
	 * @param object $session
	 */
	protected static function refresh($session) {

		$before = $session->status;

		if (!empty($session->quote_id) && empty($session->order_id)) {

			$quote = self::quoteRow((int) $session->quote_id);

			if ($quote && !empty($quote->converted_order_id)) {
				$session->order_id = (int) $quote->converted_order_id;
				$session->status = self::STATUS_COMPLETED;
			}
			elseif ($quote && $session->status === self::STATUS_AWAITING_PRICES && Commerce2QuoteService::pricesAreReleased($quote)) {
				$session->status = self::STATUS_READY;
			}
			elseif ($quote && $session->status === self::STATUS_PENDING_APPROVAL && in_array((string) $quote->status, array('declined', 'expired'), true)) {
				$session->status = self::STATUS_OPEN;
				$session->state['waitingFor'] = null;
			}
			elseif ($quote && (string) $quote->store_approval_status === ConfigboxAgentAccess::STORE_DECLINED && $session->status === self::STATUS_PENDING_APPROVAL) {
				$session->status = self::STATUS_CANCELED;
			}
		}

		// A payment the buyer confirmed (3-D Secure) or the store took otherwise: the PSP's webhook settled it.
		if (!empty($session->order_id) && in_array($session->status, array(self::STATUS_ESCALATED, self::STATUS_PAYMENT_DUE), true) && self::isOrderPaid((int) $session->order_id)) {
			$session->status = self::STATUS_COMPLETED;
			$session->state['continueUrl'] = null;
			if (isset($session->state['payment']['state'])) {
				$session->state['payment']['state'] = 'paid';
			}
		}

		if (in_array($session->status, array(self::STATUS_OPEN, self::STATUS_READY), true) && empty($session->quote_id) && $session->expires_at && strtotime($session->expires_at.' UTC') < time()) {
			$session->status = self::STATUS_EXPIRED;
		}

		if ($session->status !== $before) {
			self::store($session);
		}
	}

	/**
	 * The session of a quote or an order, for the webhooks. Null when none.
	 *
	 * @param string $type quote | order
	 * @param int    $id
	 * @return object|null
	 */
	public static function findByDocument($type, $id) {

		try {
			$db = KenedoPlatform::getDb();
			$column = ($type === 'order') ? 'order_id' : 'quote_id';
			$db->setPreparedQuery("SELECT * FROM `#__cbx_agent_checkout` WHERE `".$column."` = ? ORDER BY `id` DESC LIMIT 1", array((int) $id));
			$row = $db->loadObject();

			if (!$row && $type === 'order') {
				// An order made later from the session's quote (an approval, the store's own approval).
				$db->setPreparedQuery("SELECT s.* FROM `#__cbx_agent_checkout` s JOIN `#__cbx_order` o ON o.`origin_quote_id` = s.`quote_id` WHERE o.`id` = ? ORDER BY s.`id` DESC LIMIT 1", array((int) $id));
				$row = $db->loadObject();
				if ($row) {
					$db->setPreparedQuery("UPDATE `#__cbx_agent_checkout` SET `order_id` = ?, `status` = ?, `updated_at` = ? WHERE `id` = ?", array((int) $id, self::STATUS_COMPLETED, gmdate('Y-m-d H:i:s'), (int) $row->id));
					$db->query();
					$row->order_id = (int) $id;
					$row->status = self::STATUS_COMPLETED;
				}
			}

			if ($row) {
				$state = json_decode((string) $row->state, true);
				$row->state = is_array($state) ? $state : array('items' => array());
			}

			return $row ?: null;
		}
		catch (Throwable $e) {
			return null;
		}
	}

	// ---------------------------------------------------------------------------------------------
	// Input
	// ---------------------------------------------------------------------------------------------

	/**
	 * Neutral input keys:
	 *   items      [{id, quantity}]  replaces the lines when present
	 *   buyer      {firstName, lastName, email, phone, company: {name, taxId, costCenter, department}}
	 *   address    {name, line1, line2, city, state, country, postalCode, company}
	 *   po, terms, note, costCenter
	 *
	 * @param object $session
	 * @param array  $input
	 * @throws ConfigboxAgentCommerceError
	 */
	protected static function applyInput($session, array $input) {

		if (array_key_exists('buyer', $input)) {
			$session->state['buyer'] = is_array($input['buyer']) ? $input['buyer'] : null;
			if (!empty($input['buyer']['company']['costCenter'])) {
				$session->state['costCenter'] = (string) $input['buyer']['company']['costCenter'];
			}
		}

		if (array_key_exists('address', $input)) {
			$session->state['address'] = is_array($input['address']) ? $input['address'] : null;
			$session->state['addressId'] = null;
		}

		foreach (array('po', 'terms', 'note', 'costCenter') as $key) {
			if (array_key_exists($key, $input)) {
				$session->state[$key] = ($input[$key] === null) ? null : (string) $input[$key];
			}
		}

		if (array_key_exists('items', $input) && is_array($input['items'])) {
			if (!empty($session->quote_id)) {
				throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'invalid', 'This checkout is bound to quote '.(int) $session->quote_id.': its lines are the quote\'s and cannot be changed here.', '$.line_items');
			}
			self::applyItems($session, $input['items']);
		}
	}

	/**
	 * Puts the requested items into the customer's cart, through the storefront tools, and keeps
	 * which position stands for which item.
	 *
	 * @param object $session
	 * @param array  $requested
	 * @throws ConfigboxAgentCommerceError
	 */
	protected static function applyItems($session, array $requested) {

		if (count($requested) > 50) {
			throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'invalid', 'A checkout takes at most 50 items.', '$.line_items');
		}

		$old = array();
		foreach ($session->state['items'] as $item) {
			$old[$item['key']] = $item;
		}

		$new = array();
		$seen = array();

		foreach (array_values($requested) as $index => $entry) {

			$key = is_array($entry) && isset($entry['id']) ? trim((string) $entry['id']) : '';
			$quantity = is_array($entry) && isset($entry['quantity']) ? (int) $entry['quantity'] : 1;

			if ($key === '') {
				throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'invalid', 'Item '.($index + 1).' names no id.', '$.line_items['.$index.'].id');
			}

			if ($quantity < 1 || $quantity > 100000) {
				throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'invalid', 'The quantity of item "'.$key.'" must be between 1 and 100000.', '$.line_items['.$index.'].quantity');
			}

			if (isset($seen[$key])) {
				throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'invalid', 'Item "'.$key.'" is listed twice. Send it once with the full quantity.', '$.line_items['.$index.'].id');
			}
			$seen[$key] = true;

			$item = isset($old[$key]) ? $old[$key] : array('key' => $key, 'positionId' => 0, 'createdHere' => false);
			$item['quantity'] = $quantity;
			unset($item['error'], $item['errorCode']);

			try {
				if (empty($item['positionId'])) {
					$item = array_merge($item, self::placeItem($key));
				}
				self::setQuantity($item, $quantity);
			}
			catch (ConfigboxAgentCommerceError $e) {
				if ($e->status === 400 && $e->code === 'unknown_item') {
					throw $e;
				}
				$item['error'] = $e->getMessage();
				$item['errorCode'] = $e->code;
			}

			$new[] = $item;
			unset($old[$key]);
		}

		// What the session put into the cart itself and is no longer wanted goes again.
		foreach ($old as $item) {
			if (!empty($item['createdHere']) && !empty($item['positionId'])) {
				self::tool('cbx_shop_remove_cart_line', array('cart_position_id' => (int) $item['positionId']), true);
			}
		}

		$session->state['items'] = $new;
	}

	/**
	 * Makes a cart line of one item id.
	 *
	 * @param string $key
	 * @return array positionId, productId, createdHere
	 * @throws ConfigboxAgentCommerceError
	 */
	protected static function placeItem($key) {

		$ctx = self::requireBuyer();

		if (preg_match('/^configuration-(\d+)$/', $key, $m)) {

			$positionId = (int) $m[1];
			$openCart = ConfigboxStorefrontCommerceHelper::getOpenCartId($ctx['cbUserId']);

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT p.`id`, p.`prod_id`, p.`finished`, p.`cart_id` FROM `#__cbx_cart_positions` p JOIN `#__cbx_carts` c ON c.`id` = p.`cart_id` WHERE p.`id` = ? AND c.`user_id` = ?", array($positionId, $ctx['cbUserId']));
			$position = $db->loadObject();

			if (!$position) {
				throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'unknown_item', 'There is no configuration '.$positionId.' for this customer. Build one with the configurator tools (cbx_shop_start_configuration) first.', '$.line_items');
			}

			if ((int) $position->cart_id !== (int) $openCart) {
				throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'invalid', 'Configuration '.$positionId.' is not in the customer\'s current cart (it is part of a quote or an order already). Copy it with cbx_shop_copy_cart_line.');
			}

			if ((int) $position->finished !== 1) {
				self::tool('cbx_shop_add_to_cart', array('cart_position_id' => $positionId));
			}

			return array('positionId' => $positionId, 'productId' => (int) $position->prod_id, 'createdHere' => false);
		}

		if (preg_match('/^(?:product-)?(\d+)$/', $key, $m)) {

			$productId = (int) $m[1];
			$product = ConfigboxCacheHelper::getProduct($productId);

			if (!$product || empty($product->published)) {
				throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'unknown_item', 'There is no product "'.$key.'" in this store. Item ids are the product feed\'s ids (product-<id>), or configuration-<id> for a configuration built with the configurator tools.', '$.line_items');
			}

			$started = self::tool('cbx_shop_start_configuration', array('product_id' => $productId));
			$positionId = isset($started['cartPositionId']) ? (int) $started['cartPositionId'] : 0;

			if (!$positionId) {
				throw new ConfigboxAgentCommerceError(500, 'processing_error', 'processing_error', 'The configuration of product '.$productId.' could not be started.');
			}

			$item = array('positionId' => $positionId, 'productId' => $productId, 'createdHere' => true, 'name' => (string) $product->title);

			try {
				self::tool('cbx_shop_add_to_cart', array('cart_position_id' => $positionId));
			}
			catch (ConfigboxAgentCommerceError $e) {
				// The product needs answers its starting configuration does not have: the agent
				// configures it (configuration-<id>) - the position stays for that.
				throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'missing', 'Product '.$productId.' needs choices before it can be bought: configure configuration-'.$positionId.' with the configurator tools (cbx_shop_get_configuration lists what is open), then use item id "configuration-'.$positionId.'". '.$e->getMessage());
			}

			return $item;
		}

		throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'unknown_item', 'The item id "'.$key.'" is not one of this store\'s. Use product-<id> from the product feed, or configuration-<id> for a configuration built with the configurator tools.', '$.line_items');
	}

	protected static function setQuantity(array $item, $quantity) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `quantity` FROM `#__cbx_cart_positions` WHERE `id` = ?", array((int) $item['positionId']));
		$current = (int) $db->loadResult();

		if ($current !== (int) $quantity) {
			self::tool('cbx_shop_set_cart_quantity', array('cart_position_id' => (int) $item['positionId'], 'quantity' => (int) $quantity));
		}
	}

	// ---------------------------------------------------------------------------------------------
	// Completing
	// ---------------------------------------------------------------------------------------------

	/**
	 * The payment method for this completion, checked before anything is ordered.
	 *
	 * @param object $session
	 * @param array  $payment
	 * @return int The payment provider id; 0 = none (the store arranges payment)
	 * @throws ConfigboxAgentCommerceError
	 */
	protected static function resolvePayment($session, array $payment) {

		if (empty($session->state['po'])) {
			throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'missing', 'Completing needs a purchase order number (payment on invoice, '.self::getPaymentTerms().') - this store takes no other payment from agents.', '$.payment_data.purchase_order_number');
		}

		if (!self::mayPayOnInvoice($session)) {
			throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'payment_declined', (self::getInvoiceAudience() === self::INVOICE_NOBODY)
				? 'This store does not let agents order on invoice. The customer completes the order in the shop.'
				: 'Ordering on invoice through an agent is for company accounts at this store. The customer completes the order in the shop.', '$.payment_data');
		}

		$terms = isset($payment['terms']) ? (string) $payment['terms'] : '';
		if ($terms !== '' && self::getPaymentTermDays($terms) > self::getPaymentTermDays()) {
			throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'invalid', 'This store invoices with '.self::getPaymentTerms().'; longer terms ('.$terms.') are not offered.', '$.payment_data.payment_terms');
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__cbx_payment_provider` WHERE `provider_key` = 'invoice' AND `published` = 1 ORDER BY `ordering`, `id` LIMIT 1");

		try {
			return (int) $db->loadResult();
		}
		catch (Throwable $e) {
			return 0;
		}
	}

	/**
	 * A delegated credential (ACP shared payment token, Google Pay through UCP, a card network's agentic
	 * token, with or without an AP2 payment mandate): the payment handler the agent named, among those
	 * the store offers for this protocol, and the credential read from the instrument. Checks the
	 * agent's level (paying is ordering) before anything is created.
	 *
	 * @param object $session
	 * @param array  $payment {handler, instrument, paymentMandate?}
	 * @return array {handler: array (ConfigboxAgentPaymentHandlers entry), credential: Commerce2DelegatedCredential}
	 * @throws ConfigboxAgentCommerceError
	 */
	protected static function resolveDelegated($session, array $payment) {

		$refusal = ConfigboxAgentPermission::getPaymentRefusal();
		if ($refusal !== '') {
			ConfigboxAgentLogHelper::recordEvent('agent_commerce_payment', (int) $session->token_id, (int) $session->cb_user_id,
				array('checkout' => $session->public_id, 'method' => (string) ($payment['handler'] ?? '')), ConfigboxAgentLogHelper::SURFACE_STOREFRONT,
				array(), ConfigboxAgentLogHelper::OUTCOME_REFUSED, $refusal);
			throw new ConfigboxAgentCommerceError(403, 'invalid_request', 'forbidden', $refusal, self::paymentParam($session));
		}

		$offered = ConfigboxAgentPaymentHandlers::getOffered($session->protocol);

		if (!$offered) {
			throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'payment_declined', 'This store takes no delegated payments from agents. Complete with a purchase order number instead: the order is placed on invoice with the store\'s payment terms.', self::paymentParam($session));
		}

		$handler = ConfigboxAgentPaymentHandlers::find($session->protocol, (string) ($payment['handler'] ?? ''), $payment['instrument'] ?? null);

		if ($handler === null) {
			$ids = array();
			foreach ($offered as $entry) {
				$ids[] = $entry['id'];
			}
			throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'payment_declined', 'This store does not offer the payment handler "'.(string) ($payment['handler'] ?? '').'". It offers: '.implode(', ', $ids).' (and invoice with a purchase order number where the account may).', self::paymentParam($session));
		}

		$credential = ConfigboxAgentPaymentHandlers::readCredential($session->protocol, $handler, $payment);
		$credential->paymentMandate = (string) ($payment['paymentMandate'] ?? '');
		$credential->checkoutId = (string) $session->public_id;

		return array('handler' => $handler, 'credential' => $credential);
	}

	/**
	 * Charges the session's order with the delegated credential and moves the session on: completed
	 * when paid, escalated when the buyer must confirm (3-D Secure - continue_url is where), payment_due
	 * when declined (and the error is thrown, in the protocol's terms, by the caller's serializer).
	 *
	 * @param object $session With order_id
	 * @param array  $plan    resolveDelegated()
	 * @return object
	 * @throws ConfigboxAgentCommerceError payment_declined
	 */
	protected static function pay($session, array $plan) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order` WHERE `id` = ?", array((int) $session->order_id));
		$order = $db->loadObject();

		$handler = $plan['handler'];
		$credential = $plan['credential'];

		$result = Commerce2PaymentService::chargeDelegated($handler['providerRow'], $order, $credential, array(
			'returnUrl'  => ConfigboxStorefrontCommerceHelper::paymentReturnUrl((int) $order->id),
			'webhookUrl' => ConfigboxStorefrontCommerceHelper::paymentWebhookUrl(),
			// The payment's cancel task: the ledger records the cancel, the customer lands on the order
			'cancelUrl'  => ConfigboxStorefrontCommerceHelper::absoluteUrl(ConfigboxCommerce2Provisional::cancelLink($order)),
		));

		$outcome = $result['outcome'];
		$amount = number_format((float) $order->total_gross, 2, '.', '').' '.(string) $order->currency;

		$session->state['paymentNote'] = null;
		$session->state['payment'] = array(
			'state'       => $result['status'],
			'paymentId'   => (int) $result['paymentId'],
			'handler'     => $handler['id'],
			'method'      => $handler['title'],
			'credential'  => $credential->describe(),
			'declineCode' => $outcome->declineCode,
			'message'     => ($result['status'] === 'failed') ? (string) $outcome->message : null,
		);

		$logParams = array('checkout' => $session->public_id, 'order' => (string) $order->order_number, 'method' => $handler['title'], 'amount' => $amount);

		if ($result['status'] === 'paid') {
			$session->status = self::STATUS_COMPLETED;
			$session->state['continueUrl'] = null;
			self::store($session);
			ConfigboxAgentLogHelper::recordEvent('agent_commerce_payment', (int) $session->token_id, (int) $session->cb_user_id, $logParams,
				ConfigboxAgentLogHelper::SURFACE_STOREFRONT, array('type' => 'order', 'id' => (int) $order->id, 'label' => (string) $order->order_number));
			return $session;
		}

		if ($result['status'] === 'requires_action') {
			$session->status = self::STATUS_ESCALATED;
			$session->state['continueUrl'] = (string) $outcome->nextActionUrl;
			$session->state['payment']['continueUrl'] = (string) $outcome->nextActionUrl;
			self::store($session);
			ConfigboxAgentLogHelper::recordEvent('agent_commerce_payment', (int) $session->token_id, (int) $session->cb_user_id, $logParams,
				ConfigboxAgentLogHelper::SURFACE_STOREFRONT, array('type' => 'order', 'id' => (int) $order->id, 'label' => (string) $order->order_number), ConfigboxAgentLogHelper::OUTCOME_PARKED);
			return $session;
		}

		$session->status = self::STATUS_PAYMENT_DUE;
		$session->state['continueUrl'] = null;
		self::store($session);

		unset($logParams['amount']);
		ConfigboxAgentLogHelper::recordEvent('agent_commerce_payment', (int) $session->token_id, (int) $session->cb_user_id, $logParams,
			ConfigboxAgentLogHelper::SURFACE_STOREFRONT, array('type' => 'order', 'id' => (int) $order->id, 'label' => (string) $order->order_number),
			ConfigboxAgentLogHelper::OUTCOME_ERROR, (string) $outcome->message.($outcome->declineCode ? ' ('.$outcome->declineCode.')' : ''));

		$error = new ConfigboxAgentCommerceError(402, 'invalid_request', 'payment_declined',
			'The payment was declined'.($outcome->message ? ': '.rtrim((string) $outcome->message, '.') : '').'. Order '.$order->order_number.' is placed and waits for payment - complete again with another payment credential, or the customer pays it in the shop ('.self::documentUrl('order', (int) $order->id, (int) $session->party_id).').',
			self::paymentParam($session));
		$error->declineCode = (string) $outcome->declineCode;
		throw $error;
	}

	/**
	 * The refunded payments of an order - what the protocols report as refund adjustments.
	 *
	 * @param int $orderId
	 * @return array[] {paymentId, amount, currency, at}
	 */
	public static function getRefunds($orderId) {
		try {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `id`, `amount`, `currency`, `updated_at` FROM `#__cbx_payment` WHERE `order_id` = ? AND `status` = 'refunded' ORDER BY `id`", array((int) $orderId));
			$out = array();
			foreach ($db->loadObjectList() ?: array() as $row) {
				$out[] = array('paymentId' => (int) $row->id, 'amount' => (float) $row->amount, 'currency' => (string) $row->currency, 'at' => (string) $row->updated_at);
			}
			return $out;
		}
		catch (Throwable $e) {
			return array();
		}
	}

	/** @return string The JSON path of the payment in the protocol's complete request */
	protected static function paymentParam($session) {
		return ($session->protocol === self::PROTOCOL_UCP) ? '$.payment.instruments[0]' : '$.payment_data';
	}

	/**
	 * @param int $orderId
	 * @return bool
	 */
	protected static function isOrderPaid($orderId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `paid` FROM `#__cbx_order` WHERE `id` = ?", array((int) $orderId));
		return ((int) $db->loadResult() === 1);
	}

	/**
	 * The delegated payment of a session that waits for the buyer (3-D Secure), for cancel().
	 *
	 * @param object $session
	 */
	protected static function cancelPendingPayment($session) {
		$paymentId = isset($session->state['payment']['paymentId']) ? (int) $session->state['payment']['paymentId'] : 0;
		if ($paymentId && ($session->state['payment']['state'] ?? '') === 'requires_action') {
			$outcome = Commerce2PaymentService::cancelDelegated($paymentId);
			$session->state['payment']['state'] = ($outcome->status === 'cancelled') ? 'cancelled' : $session->state['payment']['state'];
		}
	}

	/**
	 * @param object $session
	 * @return bool
	 */
	public static function mayPayOnInvoice($session) {

		$audience = self::getInvoiceAudience();

		if ($audience === self::INVOICE_NOBODY) {
			return false;
		}

		if ($audience === self::INVOICE_EVERYONE) {
			return true;
		}

		$partyId = (int) $session->party_id;

		return (ConfigboxCommerce2Company::getCompanyForParty($partyId) !== null) || (ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId) !== null);
	}

	/**
	 * Saves the address the agent sent as one of the customer's addresses (through the tool, so it is
	 * checked like any) and answers its id; 0 when the session uses the customer's default.
	 */
	protected static function saveAddress($session) {

		$address = isset($session->state['address']) ? $session->state['address'] : null;

		if (!$address || !empty($session->state['addressId'])) {
			return !empty($session->state['addressId']) ? (int) $session->state['addressId'] : 0;
		}

		$saved = self::tool('cbx_shop_save_address', array_filter(array(
			'recipient_name' => isset($address['name']) ? (string) $address['name'] : null,
			'organization'   => isset($address['company']) ? (string) $address['company'] : null,
			'line1'          => isset($address['line1']) ? (string) $address['line1'] : '',
			'line2'          => isset($address['line2']) ? (string) $address['line2'] : null,
			'postal_code'    => isset($address['postalCode']) ? (string) $address['postalCode'] : null,
			'city'           => isset($address['city']) ? (string) $address['city'] : '',
			'country_code'   => isset($address['country']) ? strtoupper((string) $address['country']) : '',
			'subdivision_code' => self::addressSubdivision($address),
			// A carrier (and a host's address check) wants a number to call
			'phone'          => self::addressPhone($session),
			'label'          => 'Agent checkout '.substr((string) $session->public_id, -6),
		), function ($v) { return $v !== null && $v !== ''; }));

		$id = 0;
		foreach (array('addressId', 'id') as $k) {
			if (!empty($saved[$k])) {
				$id = (int) $saved[$k];
				break;
			}
		}
		if (!$id && isset($saved['address']['id'])) {
			$id = (int) $saved['address']['id'];
		}

		$session->state['addressId'] = $id ?: null;

		return $id;
	}

	/** @return string The phone number the agent sent for the buyer, '' without one */
	protected static function addressPhone($session) {
		return isset($session->state['buyer']['phone']) ? mb_substr(trim((string) $session->state['buyer']['phone']), 0, 64) : '';
	}

	/**
	 * An address snapshot with the buyer's phone number where it has none. The quote takes the customer's
	 * own addresses where the agent sent none (or sent only the shipping one), and those may have no
	 * number: a host shop (Magento) refuses an order address without one, and a carrier wants one.
	 *
	 * @param string|null $snapshot JSON, as Commerce2FreezeService::addressSnapshot() writes it
	 * @param object      $session
	 * @return string|null
	 */
	protected static function withBuyerPhone($snapshot, $session) {

		$phone = self::addressPhone($session);

		if ($phone === '' || $snapshot === null || $snapshot === '') {
			return $snapshot;
		}

		$address = json_decode((string) $snapshot, true);

		if (!is_array($address) || trim((string) (isset($address['phone']) ? $address['phone'] : '')) !== '') {
			return $snapshot;
		}

		$address['phone'] = $phone;

		return json_encode($address);
	}

	/**
	 * Gives the session's new quote the buyer's phone number on an address that has none (withBuyerPhone()):
	 * its order is made from these snapshots.
	 *
	 * @param object $session
	 * @return void
	 */
	protected static function giveQuoteBuyerPhone($session) {

		if (empty($session->quote_id) || self::addressPhone($session) === '') {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `billing_address_snapshot`, `shipping_address_snapshot` FROM `#__cbx_quote` WHERE `id` = ".(int) $session->quote_id);
		$row = $db->loadObject();

		if (!$row) {
			return;
		}

		$billing = self::withBuyerPhone($row->billing_address_snapshot, $session);
		$shipping = self::withBuyerPhone($row->shipping_address_snapshot, $session);

		if ($billing !== $row->billing_address_snapshot || $shipping !== $row->shipping_address_snapshot) {
			$db->setPreparedQuery("UPDATE `#__cbx_quote` SET `billing_address_snapshot` = :billing, `shipping_address_snapshot` = :shipping WHERE `id` = :id",
				array('billing' => $billing, 'shipping' => $shipping, 'id' => (int) $session->quote_id));
			$db->query();
		}
	}

	/** @return string ISO 3166-2 (US-CA) from the state code the agent sent, '' when it sent none or a name */
	protected static function addressSubdivision(array $address) {
		$country = strtoupper(trim((string) ($address['country'] ?? '')));
		$state = preg_replace('/^'.preg_quote($country, '/').'-/', '', strtoupper(trim((string) ($address['state'] ?? ''))));
		return ($country !== '' && preg_match('/^[A-Z0-9]{1,3}$/', $state)) ? $country.'-'.$state : '';
	}

	/**
	 * Moves the session's lines into a cart of their own, so the quote is made of exactly them and
	 * nothing else the customer has in the cart.
	 *
	 * @param object $session
	 * @return int The cart id
	 */
	protected static function isolateLines($session) {

		$userId = (int) $session->cb_user_id;
		$openCart = ConfigboxStorefrontCommerceHelper::getOpenCartId($userId);
		$session->state['previousCartId'] = $openCart;

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("INSERT INTO `#__cbx_carts` SET `user_id` = ?, `created_time` = ?", array($userId, KenedoTimeHelper::getFormattedOnly('NOW', 'datetime')));
		$db->query();
		$cartId = (int) $db->insertid();

		foreach ($session->state['items'] as $item) {
			$db->setPreparedQuery("UPDATE `#__cbx_cart_positions` SET `cart_id` = ? WHERE `id` = ? AND `cart_id` = ?", array($cartId, (int) $item['positionId'], $openCart));
			$db->query();
		}

		KenedoModel::getModel('ConfigboxModelCart')->forgetMemoizedData();

		return $cartId;
	}

	/**
	 * After the quote: what else the customer had in the cart goes into the cart they work in now.
	 *
	 * @param object $session
	 */
	protected static function restoreOtherLines($session) {

		$previous = !empty($session->state['previousCartId']) ? (int) $session->state['previousCartId'] : 0;

		if (!$previous) {
			return;
		}

		$current = ConfigboxStorefrontCommerceHelper::getOpenCartId((int) $session->cb_user_id);

		if ($current && $current !== $previous) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__cbx_cart_positions` SET `cart_id` = ? WHERE `cart_id` = ?", array($current, $previous));
			$db->query();
			KenedoModel::getModel('ConfigboxModelCart')->forgetMemoizedData();
		}
	}

	protected static function buyerNote($session) {

		$parts = array();

		if (!empty($session->state['note'])) {
			$parts[] = (string) $session->state['note'];
		}

		$parts[] = 'Placed through '.strtoupper((string) $session->protocol).' checkout '.$session->public_id.(!empty($session->state['po']) ? ' on invoice, '.self::getPaymentTerms() : '').'.';

		if (!empty($session->agent_identity)) {
			$parts[] = 'Agent: '.$session->agent_identity.'.';
		}

		return implode("\n", $parts);
	}

	// ---------------------------------------------------------------------------------------------
	// Small things
	// ---------------------------------------------------------------------------------------------

	/**
	 * Runs one storefront tool as the connection's customer, logged like an MCP call. A refusal comes
	 * back as ConfigboxAgentCommerceError (the store's sentence, for the agent).
	 *
	 * @param string $name
	 * @param array  $args
	 * @param bool   $quiet Swallow a refusal (clean-up steps)
	 * @return array
	 * @throws ConfigboxAgentCommerceError
	 */
	public static function tool($name, array $args, $quiet = false) {

		try {
			$result = ConfigboxAgentJournalHelper::withoutFeedbackGate(function () use ($name, $args) {
				return ConfigboxStorefrontCommerceHelper::withCheckoutCart(function () use ($name, $args) {
					return ConfigboxMcpHelper::runToolForAgent($name, $args);
				});
			});
			return is_array($result) ? $result : array();
		}
		catch (Throwable $e) {
			if ($quiet) {
				return array();
			}
			// The host cannot say now (another placement runs, a fault of its own): not a refusal, so it is
			// not kept under the Idempotency-Key either - the same call goes through later.
			if ($e instanceof ConfigboxHostOrderUnavailable) {
				throw new ConfigboxAgentCommerceError(503, 'service_unavailable', 'service_unavailable', $e->getMessage());
			}
			if ($e instanceof KenedoSystemException || !($e instanceof Exception)) {
				KLog::log('Agent commerce: '.$name.' failed: '.$e->getMessage(), 'error');
				throw new ConfigboxAgentCommerceError(500, 'processing_error', 'processing_error', 'The store could not do this just now. Try again later.');
			}
			throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'invalid', $e->getMessage());
		}
	}

	/**
	 * The connection's customer, or a refusal that says how to get one.
	 *
	 * @return array cbUserId, partyId, tokenId, connectionKey
	 * @throws ConfigboxAgentCommerceError
	 */
	public static function requireBuyer() {

		if (!ConfigboxStorefrontMcpHelper::isBound()) {
			throw new ConfigboxAgentCommerceError(401, 'invalid_request', 'requires_sign_in', 'A checkout at this store acts for a customer account. Connect the customer\'s account first (OAuth, see /.well-known/oauth-authorization-server) and call again with that access token.');
		}

		$userId = (int) ConfigboxStorefrontMcpHelper::getUserId();
		$partyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser($userId);

		if (!$partyId || !ConfigboxStorefrontCommerceHelper::isAvailable()) {
			throw new ConfigboxAgentCommerceError(403, 'invalid_request', 'unsupported', 'This store does not take orders from agents (its Commerce features are off).');
		}

		return array(
			'cbUserId'      => $userId,
			'partyId'       => $partyId,
			'tokenId'       => (int) ConfigboxStorefrontMcpHelper::getTokenId(),
			'connectionKey' => (string) ConfigboxStorefrontMcpHelper::getConnectionKey(),
		);
	}

	protected static function resolveOwnQuote(array $ctx, $ref) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__cbx_quote` WHERE (`id` = ".(int) $ref." OR `quote_number` = '".$db->getEscaped($ref)."') AND ".Commerce2QuoteService::visibilityCondition((int) $ctx['partyId'], '', 'quote')." LIMIT 1");
		$id = (int) $db->loadResult();

		if (!$id) {
			throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'not_found', 'There is no quote "'.$ref.'" for this customer.', '$.quote_id');
		}

		return $id;
	}

	protected static function assertChangeable($session, $completing = false) {

		$closed = array(self::STATUS_CANCELED, self::STATUS_EXPIRED, self::STATUS_COMPLETED, self::STATUS_ESCALATED);

		// The order is placed: only a payment credential completes it (complete() takes that first).
		if ($session->status === self::STATUS_PAYMENT_DUE) {
			throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'payment_declined', 'The order of this checkout is placed and waits for payment: complete it with a payment credential, or cancel the checkout.');
		}

		if (!$completing) {
			$closed[] = self::STATUS_PENDING_APPROVAL;
			$closed[] = self::STATUS_AWAITING_PRICES;
		}

		if (in_array($session->status, $closed, true)) {
			throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'invalid', 'This checkout session is '.str_replace('_', ' ', $session->status).' and cannot be changed.');
		}

		if ($completing && $session->status === self::STATUS_PENDING_APPROVAL) {
			throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'approval_required', 'This order already waits for an approval.');
		}

		if ($completing && $session->status === self::STATUS_AWAITING_PRICES) {
			throw new ConfigboxAgentCommerceError(400, 'invalid_request', 'approval_required', 'The store has not released the prices of this order yet.');
		}
	}

	protected static function pricesShown($session) {
		return ConfigboxPermissionHelper::canSeePricing((int) $session->cb_user_id)
			&& Commerce2QuoteService::resolvePricingMode((int) $session->party_id, (int) $session->cb_user_id) === 'auto';
	}

	/**
	 * The session's lines priced for the addresses complete() will give the quote - the same choice made
	 * the same way: delivery to the address the agent sent (saved or not yet), else the customer's default
	 * delivery address; billed to the customer's default billing address, else the agent's address. The
	 * decision and the figures are the freeze's (Commerce2FreezeService::documentTreatment(),
	 * figuresForTreatment()).
	 *
	 * @param object      $session
	 * @param object|null $cart      the customer's cart
	 * @param object[]    $positions the positions of the session's lines (host price folded in)
	 * @return object see Commerce2FreezeService::preview()
	 */
	protected static function preview($session, $cart, array $positions) {

		$agentAddress = null;
		$agentAddressId = !empty($session->state['addressId']) ? (int) $session->state['addressId'] : 0;
		if (!$agentAddressId && !empty($session->state['address']['country'])) {
			$a = $session->state['address'];
			$agentAddress = array(
				'country_code' => strtoupper((string) $a['country']),
				'postal_code'  => isset($a['postalCode']) ? (string) $a['postalCode'] : '',
				'city'         => isset($a['city']) ? (string) $a['city'] : '',
				'tax_id'       => '',
				'recipient_name'   => isset($a['name']) ? (string) $a['name'] : '',
				'organization'     => isset($a['company']) ? (string) $a['company'] : '',
				'line1'            => isset($a['line1']) ? (string) $a['line1'] : '',
				'line2'            => isset($a['line2']) ? (string) $a['line2'] : '',
				'phone'            => self::addressPhone($session),
				'subdivision_code' => self::addressSubdivision($a),
			);
		}

		$defaultShipping = self::partyDefault($session, 'default_shipping_address_id');
		$defaultBilling = self::partyDefault($session, 'default_billing_address_id');
		$hasAgentAddress = ($agentAddressId || $agentAddress);

		// Nothing sent: the addresses the quote will get, which may be the company's
		if (!$hasAgentAddress) {
			list($defaultBilling, $defaultShipping) = Commerce2FreezeService::defaultAddressIds((int) $session->party_id);
		}

		$doc = new stdClass();
		$doc->customer_party_id = (int) $session->party_id;
		$doc->shipping_address_snapshot = self::withBuyerPhone($agentAddress ? json_encode($agentAddress)
			: Commerce2FreezeService::addressSnapshot($agentAddressId ?: $defaultShipping), $session);
		$doc->billing_address_snapshot = $defaultBilling ? self::withBuyerPhone(Commerce2FreezeService::addressSnapshot($defaultBilling), $session)
			: ($hasAgentAddress ? $doc->shipping_address_snapshot : null);

		$out = new stdClass();
		$out->shippingAddressId = $agentAddressId ?: ($agentAddress ? 0 : $defaultShipping);
		$out->billingAddressId = $defaultBilling;
		$out->assumed = !$hasAgentAddress;
		$out->unsavedAddress = $agentAddress;
		$out->document = $doc;
		$out->treatment = Commerce2FreezeService::documentTreatment($cart ?: new stdClass(), $doc);
		$out->figures = Commerce2FreezeService::figuresForTreatment($positions, $out->treatment);
		return $out;
	}

	protected static function partyDefault($session, $column) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `".$column."` FROM `#__cbx_party` WHERE `id` = ".(int) $session->party_id);
		return (int) $db->loadResult();
	}

	protected static function hasDeliveryAddress($session) {

		if (!empty($session->state['address']['line1']) && !empty($session->state['address']['city']) && !empty($session->state['address']['country'])) {
			return true;
		}

		list(, $shippingId) = Commerce2FreezeService::defaultAddressIds((int) $session->party_id);

		return ($shippingId > 0);
	}

	/** The answers of a configuration as name/value pairs, for the line's attributes. */
	protected static function positionAttributes($positionId) {

		$out = array();

		try {
			$configuration = ConfigboxConfiguration::getInstance($positionId);
			foreach ($configuration->getSelections(false) as $questionId => $selection) {
				$question = ConfigboxQuestion::getQuestion($questionId);
				if (!$question) {
					continue;
				}
				$text = method_exists($question, 'getOutputValue') ? (string) $question->getOutputValue($selection) : (is_scalar($selection) ? (string) $selection : '');
				if ($text === '' && isset($question->answers[$selection])) {
					$text = (string) $question->answers[$selection]->title;
				}
				$out[] = array('name' => (string) $question->title, 'value' => strip_tags($text !== '' ? $text : (is_scalar($selection) ? (string) $selection : '')));
				if (count($out) >= 40) {
					break;
				}
			}
		}
		catch (Throwable $e) {
			// The attributes are a courtesy; a line is still a line without them.
		}

		return $out;
	}

	protected static function linesFromDocument(array $lines, $session) {

		$out = array();
		$keys = array();

		foreach ($session->state['items'] as $item) {
			$keys[] = (string) $item['key'];
		}

		foreach ($lines as $index => $line) {

			$attributes = array();
			foreach (isset($line['selections']) ? $line['selections'] : array() as $selection) {
				$attributes[] = array('name' => (string) ($selection['question'] ?? $selection['questionTitle'] ?? ''), 'value' => (string) ($selection['answer'] ?? $selection['text'] ?? $selection['value'] ?? ''));
			}

			$quantity = isset($line['quantity']) ? (int) $line['quantity'] : 1;
			$net = isset($line['lineTotalNet']) ? (float) $line['lineTotalNet'] : (isset($line['lineTotal']) ? (float) $line['lineTotal'] : null);

			$out[] = array(
				'itemId'     => isset($keys[$index]) ? $keys[$index] : 'product-'.(int) ($line['productId'] ?? 0),
				'lineId'     => 'li_'.(int) ($line['lineId'] ?? $line['id'] ?? $index),
				'quantity'   => $quantity,
				'productId'  => (int) ($line['productId'] ?? 0),
				'name'       => (string) ($line['productTitle'] ?? $line['title'] ?? ''),
				'net'        => $net,
				'tax'        => isset($line['taxAmount']) ? (float) $line['taxAmount'] : null,
				'unitNet'    => isset($line['unitPriceNet']) ? (float) $line['unitPriceNet'] : (($net !== null && $quantity) ? round($net / $quantity, 2) : null),
				'attributes' => $attributes,
				'code'       => isset($line['configurationCode']) ? (string) $line['configurationCode'] : null,
			);
		}

		return $out;
	}

	protected static function totalsFromDocument(array $totals) {
		return array(
			'net'      => (float) $totals['net'],
			'tax'      => (float) $totals['tax'],
			'gross'    => (float) $totals['gross'],
			'discount' => isset($totals['discount']) ? (float) $totals['discount'] : 0.0,
			'shipping' => 0.0,
		);
	}

	public static function documentUrl($type, $id, $partyId) {
		return ConfigboxStorefrontCommerceHelper::absoluteUrl(ConfigboxCommerce2Partner::getDocumentLinkForParty($type, (int) $id, '', (int) $partyId));
	}

	public static function message($type, $code, $param, $content, $resolution = '') {
		return array('type' => $type, 'code' => $code, 'param' => $param, 'content' => (string) $content, 'resolution' => $resolution);
	}

	protected static function firstError(array $view) {
		foreach ($view['messages'] as $m) {
			if ($m['type'] === 'error') {
				return rtrim($m['content'], '.');
			}
		}
		return 'something is missing';
	}

	protected static function cut($value, $length) {
		return ($value === null || $value === '') ? null : mb_substr(trim((string) $value), 0, $length);
	}

	/**
	 * @param object $session
	 */
	public static function store($session) {

		$row = clone $session;
		$row->state = json_encode($session->state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$row->mandates = isset($session->mandates) && $session->mandates !== null ? json_encode($session->mandates, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;
		$row->updated_at = gmdate('Y-m-d H:i:s');
		$session->updated_at = $row->updated_at;

		$db = KenedoPlatform::getDb();

		if (empty($row->id)) {
			unset($row->id);
			$db->insertObject('#__cbx_agent_checkout', $row, 'id');
			$session->id = (int) $row->id;
		}
		else {
			$db->updateObject('#__cbx_agent_checkout', $row, 'id');
		}
	}

}

/**
 * A refusal in the protocols' terms: HTTP status, type, code, message, param (JSONPath).
 */
class ConfigboxAgentCommerceError extends Exception {

	public $status;
	public $type;
	public $code;
	public $param;
	/** @var string A declined delegated payment: the PSP's decline code (card_declined, insufficient_funds ...) */
	public $declineCode = '';

	public function __construct($status, $type, $code, $message, $param = '') {
		parent::__construct($message);
		$this->status = (int) $status;
		$this->type = (string) $type;
		$this->code = (string) $code;
		$this->param = (string) $param;
	}
}
