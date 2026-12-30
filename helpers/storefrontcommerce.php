<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxStorefrontCommerceHelper — the buying half of the storefront MCP server.
 *
 * ConfigboxStorefrontMcpHelper takes an assistant as far as a filled cart. This class takes it the rest
 * of the way, on Commerce 2: a quote, an order, and - for a sales partner - the customers those are for.
 *
 * Its tools are merged into the storefront registry (ConfigboxStorefrontMcpHelper::getTools()), so they
 * get the scope table, the annotations, the listing, the dispatch and the customer's activity log with
 * no wiring of their own. What they add:
 *
 * A THIRD LEVEL OF CONSENT. `shop:view` browses, `shop:manage` configures, fills the cart and
 * asks for quotes - all of it revocable and none of it binding. `shop:order` is the one that
 * commits the customer to buying: accepting a quote and placing an order need it, and a customer who
 * connected an assistant without it gets a quote to accept themselves instead.
 *
 * THE SAME RULES AS THE PAGES. Nothing here decides anything about a quote or an order: raising goes
 * through Commerce2QuoteService / Commerce2FreezeService, accepting through Commerce2QuoteService::
 * accept(), and what may be read through the same visibility condition the storefront views use. A
 * quote waiting for its prices reaches an assistant without them, because the projection leaves them out.
 *
 * IDEMPOTENCY. The three tools that create a document take an `idempotency_key`. A caller that did not
 * hear back retries; with the same key it gets the first call's answer (marked `replayed`), not a
 * second quote or a second order.
 *
 * WHO IS ACTING. A token is bound to a ConfigBox user; documents belong to parties. The two meet at
 * the host account (ConfigboxCommerce2Party::getPartyIdForCbUser()). A customer without one cannot
 * hold a quote - there would be nowhere for them to sign in and find it again.
 *
 * @see docs/internal/specs/com_configbox_agentic_procurement_spec.md
 */
class ConfigboxStorefrontCommerceHelper {

	/** How long an idempotency key recorded before keys belonged to a connection is still honoured. */
	const LEGACY_IDEMPOTENCY_SECONDS = 86400;

	/**
	 * @return bool Whether this store runs Commerce 2 at all. Off: the tools are neither offered nor callable.
	 */
	public static function isAvailable() {
		return ConfigboxCommerce2Settings::isEnabled();
	}

	/**
	 * The tools that work the ConfigBox cart - not there where the host platform owns the cart. revise_quote
	 * puts a quote's lines into the ConfigBox cart to order or ask again from there, which such a shop never
	 * reads. (amend_quote stays: a returned quote is amended in ConfigBox's own cart on every platform.)
	 * set_cart_quantity stays too: there it sets how many of a configuration from start_configuration the
	 * quote will be for (request_quote's quantity does the same).
	 */
	const HOST_CART_TOOLS = array(
		'cbx_shop_add_to_cart', 'cbx_shop_get_cart', 'cbx_shop_edit_cart_line', 'cbx_shop_copy_cart_line',
		'cbx_shop_remove_cart_line', 'cbx_shop_save_cart', 'cbx_shop_list_saved_carts',
		'cbx_shop_revise_quote',
	);

	/** The tools that place or read a ConfigBox order - not there where the host platform runs checkout. */
	const HOST_ORDER_TOOLS = array(
		'cbx_shop_place_order', 'cbx_shop_reorder', 'cbx_shop_get_order', 'cbx_shop_list_orders',
		'cbx_shop_list_approvals', 'cbx_shop_decide_approval',
	);

	/** Of HOST_ORDER_TOOLS, the ones that order from a ConfigBox cart - still withheld where agents place host orders. */
	const HOST_CART_ORDER_TOOLS = array('cbx_shop_place_order', 'cbx_shop_reorder');

	/** @var array|null Test seam: ownsCart, ownsCheckout, mayPlaceHostOrders (bools) instead of the platform's answers. */
	public static $hostFacts = null;

	/** @var bool See withCheckoutCart() */
	protected static $checkoutCart = false;

	/**
	 * Runs the store's own steps of an agent platform's checkout (ConfigboxAgentCommerce::tool()) with the
	 * cart tools there, also where the host owns the cart: the session's lines are kept in the customer's
	 * ConfigBox cart, which the host's cart knows nothing about, until they become a quote. An assistant
	 * never gets there - it is this process that names the tools.
	 *
	 * @param callable $work
	 * @return mixed
	 */
	public static function withCheckoutCart($work) {
		$before = self::$checkoutCart;
		self::$checkoutCart = true;
		try {
			return $work();
		}
		finally {
			self::$checkoutCart = $before;
		}
	}

	/** @var bool See withQuoteAsStep() */
	protected static $quoteIsStep = false;

	/**
	 * Runs work in which a quote is only the step an order goes through and is accepted right away: who may
	 * order needs no right to request quotes for it. The caller has asked whether they may order
	 * (ConfigboxCommerce2DirectOrder::getBlocker()).
	 *
	 * @param callable $work
	 * @return mixed
	 */
	public static function withQuoteAsStep($work) {
		$before = self::$quoteIsStep;
		self::$quoteIsStep = true;
		try {
			return $work();
		}
		finally {
			self::$quoteIsStep = $before;
		}
	}

	/**
	 * What the host platform owns, as the tool listing reads it.
	 *
	 * `agentsMayPlaceHostOrders` is the host's own switch (ConfigboxCommerce2Settings, added by the
	 * platform that has a host checkout). Where it does not exist the answer is no.
	 *
	 * @return array ownsCart, ownsCheckout, mayPlaceHostOrders
	 */
	public static function getHostFacts() {

		if (is_array(self::$hostFacts)) {
			$facts = self::$hostFacts + array('ownsCart' => false, 'ownsCheckout' => false, 'mayPlaceHostOrders' => false);
			$facts['ownsCart'] = $facts['ownsCart'] && !self::$checkoutCart;
			return $facts;
		}

		return array(
			'ownsCart'           => !self::$checkoutCart && (bool) KenedoPlatform::p()->hostOwnsCart(),
			'ownsCheckout'       => (bool) ConfigboxCommerce2Settings::hostOwnsCheckout(),
			'mayPlaceHostOrders' => method_exists('ConfigboxCommerce2Settings', 'agentsMayPlaceHostOrders') ? (bool) ConfigboxCommerce2Settings::agentsMayPlaceHostOrders() : false,
		);
	}

	/**
	 * The tools a host that owns the cart or the checkout takes away, each with the sentence a caller
	 * gets when it names one anyway. The quote tools stay: a quote binds nobody and is ConfigBox's own.
	 *
	 * One list for the listing (ConfigboxStorefrontMcpHelper::getToolDefinitions()) and the refusal
	 * (run()), so the two cannot disagree.
	 *
	 * @return string[] tool name => why it is not there
	 */
	public static function getHostWithheldTools() {

		$facts = self::getHostFacts();
		$out = array();

		if ($facts['ownsCart']) {
			foreach (self::HOST_CART_TOOLS as $name) {
				$out[$name] = 'this shop keeps its cart in the shop system itself, which an assistant cannot work. Configure the product and hand the customer the link, or ask for a quote with cbx_shop_request_quote.';
			}
		}

		if ($facts['ownsCheckout'] && !$facts['mayPlaceHostOrders']) {
			foreach (self::HOST_ORDER_TOOLS as $name) {
				$out[$name] = 'this shop takes its orders in the shop system\'s own checkout, and has not opened that to assistants. Prepare a quote (cbx_shop_request_quote) - the customer completes the purchase in the shop.';
			}
		}
		elseif ($facts['ownsCheckout']) {
			// Agents may order here, through a quote: accept_quote makes the shop order. Ordering straight
			// from a ConfigBox cart is not how this shop works.
			foreach (self::HOST_CART_ORDER_TOOLS as $name) {
				$out[$name] = 'in this shop an order is made from a quote: prepare one with cbx_shop_request_quote and accept it with cbx_shop_accept_quote - that places the shop order.';
			}
		}

		return $out;
	}

	/**
	 * The tools, in the registry shape ConfigboxStorefrontMcpHelper::getTools() uses, each flagged
	 * `commerce` so the dispatcher hands it here.
	 *
	 * @return array<string, array>
	 */
	public static function getTools() {

		$write = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_SHOP, ConfigboxApiTokenHelper::LEVEL_MANAGE);
		$order = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_SHOP, ConfigboxApiTokenHelper::LEVEL_ORDER);

		$readOnly = array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false);
		$creates  = array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false);
		$replaces = array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false);

		$idempotencyArg = array('type' => 'string', 'maxLength' => 100, 'description' => 'A key you choose for THIS attempt (any unique string). If the call times out or you do not hear back, retry with the SAME key: you get the first call\'s result instead of a second document.');
		$customerArg = array('type' => 'integer', 'minimum' => 1, 'description' => 'Sales partners only: the customer this is for, from cbx_shop_list_customers. Leave out to act for yourself - or, as a sales partner, for a customer you do not disclose, where the store allows that (cbx_shop_get_account: salesPartner.customerDisclosure).');
		$referenceArg = array('type' => 'string', 'maxLength' => 255, 'description' => 'The buyer\'s own reference for the document - typically a purchase order number. Printed on the document.');
		$costCenterArg = array('type' => 'string', 'maxLength' => 64, 'description' => 'The buyer\'s cost centre for the document, when their company books purchases to one. Printed on the document.');
		$noteArg = array('type' => 'string', 'description' => 'A note to the store: a delivery wish, a question, context for whoever prices a request.');

		$addressProperties = array(
			'recipient_name' => array('type' => 'string', 'description' => 'The person the delivery or invoice is addressed to.'),
			'organization'   => array('type' => 'string', 'description' => 'Company name, when there is one.'),
			'line1'          => array('type' => 'string', 'description' => 'Street and number.'),
			'line2'          => array('type' => 'string', 'description' => 'Additional address line.'),
			'postal_code'    => array('type' => 'string', 'description' => 'Postal or ZIP code.'),
			'city'           => array('type' => 'string', 'description' => 'City or town.'),
			'country_code'   => array('type' => 'string', 'minLength' => 2, 'maxLength' => 2, 'description' => 'ISO 3166-1 alpha-2, e.g. AT, DE, US.'),
			'subdivision_code' => array('type' => 'string', 'description' => 'State or province, ISO 3166-2, e.g. US-CA. Send it where the country has states: the tax rate can depend on it.'),
			'county'         => array('type' => 'string', 'description' => 'County, by name, where the tax rate depends on it (United States). It needs the subdivision_code. Leave out if unknown.'),
			'phone'          => array('type' => 'string', 'description' => 'Phone number for this address, with its country code, e.g. "+43 1 5550116". Carriers want one, and some shops take no order without it.'),
			'email'          => array('type' => 'string', 'description' => 'Contact e-mail for this address, when it differs from the customer\'s.'),
			'tax_id'         => array('type' => 'string', 'description' => 'VAT or tax id for this address, when it differs from the company\'s.'),
			'label'          => array('type' => 'string', 'description' => 'A short name to tell this address from others, e.g. "HQ". Derived from the address when left out.'),
		);

		// Said in the tools' own descriptions, so an agent knows before it orders: with the store's
		// hold on, ordering means "submitted, subject to the store's approval".
		$storeHold = ConfigboxAgentAccess::holdsAgentOrders()
			? ' IN THIS STORE AN ORDER YOU PLACE IS SUBJECT TO THE STORE\'S APPROVAL: the call submits it (`submitted: true, awaitingStoreApproval: true`), the store\'s staff look at it, and it becomes the binding order when they approve - with nothing more needed from you or the customer where the customer orders on account; a customer who pays first gets the approved quote\'s checkout link (`checkoutUrl` on cbx_shop_get_quote) and pays there, or you accept it again with a `payment_method_id`. That is a normal outcome, not an error: tell the customer it was submitted and waits for the store. So "buy this once the store approves" is exactly what this call does.'
			: ' Where a store approves agent orders itself (cbx_shop_get_account: orders.storeApproval is "hold"), the call submits the order for that approval instead (`awaitingStoreApproval: true`) and it becomes the order when the store approves - or, for a customer who pays first, goes to its checkout (`checkoutUrl`).';

		$tools = array(

			'cbx_shop_get_account' => array(
				'summary'     => 'Who you are acting as and what you may do here: the customer, whether they belong to a sales partner (and where that company stands with the store), whether quotes have automatic pricing or manual pricing (prices only once the store sets them), whether this connection may place binding orders, whether the store approves the orders an assistant places before they count (orders.storeApproval), and how orders can be paid. Call this before quoting or ordering. Requires a customer-bound token.',
				'scope'       => $write,
				'annotations' => $readOnly,
				'schema'      => array('type' => 'object', 'properties' => new stdClass()),
			),

			'cbx_shop_apply_as_sales_partner' => array(
				'summary'     => 'Ask for a SALES PARTNER ACCOUNT for this customer: the account of somebody who works for a company that raises quotes and orders for customers of its own. The properties below are what the store asks about that company - they tell the store who is asking; the store keeps its sales partner companies itself and decides which one the person belongs to. Required ones are refused when missing. The answer is a status of "pending" until somebody there approves or declines the person (check with cbx_shop_get_account). Only ask when the person wants it, and ask them for details you do not have rather than inventing them.',
				'scope'       => $write,
				'annotations' => $replaces,
				'schema'      => self::applicationSchema(),
			),

			'cbx_shop_request_company_account' => array(
				'summary'     => 'Ask for a COMPANY ACCOUNT for this customer: one account for a company that buys for itself, shared by its colleagues, with order limits and approvals. Depending on the store (cbx_shop_get_account) the account is set up at once with this person as its administrator, or the request waits ("pending") until the store approves it. Only for somebody who buys for their own company - a reseller asks with cbx_shop_apply_as_sales_partner. Ask the person for details you do not have rather than inventing them.',
				'scope'       => $write,
				'annotations' => $replaces,
				'schema'      => self::companyRequestSchema(),
			),

			'cbx_shop_set_customer_prices' => array(
				'summary'     => 'Sales partners only: say what the partner charges ITS customer for the lines of one of its quotes. The store\'s prices to the partner do not change; a price above the store\'s creates an overage, of which the partner keeps a share (see `earnings` in the answer and on cbx_shop_get_quote). A price below the store\'s is refused. Pass null for a line to take its price off again. Works once the quote has prices and until it is accepted.',
				'scope'       => $write,
				'annotations' => $replaces,
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'quote_id' => array('type' => 'integer', 'description' => 'The partner\'s quote, from cbx_shop_list_quotes.'),
						'prices'   => array(
							'type'        => 'array',
							'description' => 'One entry per line to change.',
							'items'       => array(
								'type'       => 'object',
								'properties' => array(
									'line_id'        => array('type' => 'integer', 'description' => 'lineId from cbx_shop_get_quote.'),
									'unit_price_net' => array('type' => array('string', 'number', 'null'), 'description' => 'Net unit price to the customer, e.g. "129.00". null removes it.'),
								),
								'required'   => array('line_id'),
							),
						),
					),
					'required'   => array('quote_id', 'prices'),
				),
			),

			'cbx_shop_list_customers' => array(
				'summary'     => 'Sales partners only: the customers this company keeps - the people and companies its quotes and orders are for. Each with its id (pass it as customer_id) and addresses. Read-only.',
				'scope'       => $write,
				'annotations' => $readOnly,
				'schema'      => array('type' => 'object', 'properties' => new stdClass()),
			),

			'cbx_shop_save_customer' => array(
				'summary'     => 'Sales partners only: add a customer, or change one (pass customer_id). A customer is a name and contact details the company keeps - it gets no login and is told nothing. Pass `address` to give a new customer an address in the same call.',
				'scope'       => $write,
				'annotations' => $creates,
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'customer_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'The customer to change. Leave out to add one.'),
						'kind'        => array('type' => 'string', 'enum' => array('person', 'organization'), 'description' => 'A person or a company. Default: person.'),
						'name'        => array('type' => 'string', 'description' => 'The name to show: the company\'s name, or the person\'s full name.'),
						'email'       => array('type' => 'string', 'description' => 'The customer\'s e-mail address, for the partner\'s own records - the store sends nothing to it.'),
						'phone'       => array('type' => 'string', 'description' => 'The customer\'s phone number.'),
						'tax_id'      => array('type' => 'string', 'description' => 'VAT or tax id.'),
						'address'     => array('type' => 'object', 'properties' => $addressProperties, 'description' => 'An address to add for this customer.'),
					),
				),
			),

			'cbx_shop_get_company_details' => array(
				'summary'     => 'Sales partners only: the company details the store keeps for this sales partner (name, contact, address, tax and registration numbers), the fields a change may be asked for, and the newest change request with its status (pending, applied, declined, withdrawn). Read-only.',
				'scope'       => $write,
				'annotations' => $readOnly,
				'schema'      => array('type' => 'object', 'properties' => new stdClass()),
			),

			'cbx_shop_request_company_change' => array(
				'summary'     => 'Sales partners only: ask the store to change the company details - pass `fields` with the new values (names from cbx_shop_get_company_details), or only a `message` saying what should change, or both. Nothing changes until the store decides; it applies the request (possibly adjusted) or declines it, and the person is told by e-mail. One request waits at a time: a new one replaces it. Pass withdraw: true to take back the one that waits.',
				'scope'       => $write,
				'annotations' => $creates,
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'fields'   => array('type' => 'object', 'additionalProperties' => array('type' => 'string'), 'description' => 'Field name => the new value. Fields left out stay as they are; a value equal to the current one is ignored.'),
						'message'  => array('type' => 'string', 'description' => 'What the store should know - required when no field changes.'),
						'withdraw' => array('type' => 'boolean', 'description' => 'Take back the request that waits instead of sending one.'),
					),
				),
			),

			'cbx_shop_list_addresses' => array(
				'summary'     => 'The addresses a quote or order can use: the customer\'s own (and their company\'s), or - with customer_id - those of a customer a sales partner keeps. Read-only.',
				'scope'       => $write,
				'annotations' => $readOnly,
				'schema'      => array(
					'type'       => 'object',
					'properties' => array('customer_id' => $customerArg),
				),
			),

			'cbx_shop_save_address' => array(
				'summary'     => 'Add an address, or change one (pass address_id). For yourself, or - with customer_id - for a customer a sales partner keeps. An address already used on a quote or order stays as it was on that document.',
				'scope'       => $write,
				'annotations' => $creates,
				'schema'      => array(
					'type'       => 'object',
					'properties' => array_merge(array(
						'address_id'  => array('type' => 'integer', 'minimum' => 1, 'description' => 'The address to change. Leave out to add one.'),
						'customer_id' => $customerArg,
					), $addressProperties),
					'required'   => array('line1', 'city', 'country_code'),
				),
			),

			'cbx_shop_delete_address' => array(
				'summary'     => 'Remove an address from the address book: your own, or - with customer_id - one of a customer a sales partner keeps. Quotes and orders made with it keep it as it was on the document.',
				'scope'       => $write,
				'annotations' => array('readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => false),
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'address_id'  => array('type' => 'integer', 'minimum' => 1, 'description' => 'The address to remove, from cbx_shop_list_addresses.'),
						'customer_id' => $customerArg,
					),
					'required'   => array('address_id'),
				),
			),

			'cbx_shop_set_default_address' => array(
				'summary'     => 'Make an address the one offered first for billing, shipping or both: your own, or - with customer_id - one of a customer a sales partner keeps.',
				'scope'       => $write,
				'annotations' => $replaces,
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'address_id'  => array('type' => 'integer', 'minimum' => 1, 'description' => 'The address, from cbx_shop_list_addresses.'),
						'use'         => array('type' => 'string', 'enum' => array('billing', 'shipping', 'both'), 'description' => 'Which default it becomes. Defaults to both.'),
						'customer_id' => $customerArg,
					),
					'required'   => array('address_id'),
				),
			),

			'cbx_shop_request_quote' => array(
				'summary'     => 'Turn the cart into a QUOTE: a frozen offer, not a purchase. Where the shop keeps its own cart (cbx_shop_add_to_cart is not offered), the quote is made of ONE configuration instead - cart_position_id, by default the newest, in the quantity it has or `quantity` names - and the shop adds its shipping when the quote is ordered. Depending on the store (see cbx_shop_get_account) the quote comes back priced and acceptable at once, or as a request with status "requested" and NO prices - somebody at the store releases those later, so check back with cbx_shop_get_quote rather than estimating them. THE CART IS USED UP BY THE QUOTE: its lines become the quote, that cart is closed for good (the answer names it as quotedCartId) and the customer continues in a fresh, empty cart (currentCartId) - a configuration that was still being worked on moves there. A quote is frozen from the moment it is made: nothing done in a cart afterwards changes it. To change a quote use cbx_shop_revise_quote; a cart that already became a quote cannot be quoted again. Not binding on anybody.',
				'scope'       => $write,
				'annotations' => $creates,
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'cart_id'             => array('type' => 'integer', 'minimum' => 1, 'description' => 'Optional: a specific cart. Defaults to the current cart. Not used where the shop keeps its own cart (see cart_position_id).'),
						'cart_position_id'    => array('type' => 'integer', 'minimum' => 1, 'description' => 'Only where the shop keeps its own cart and cbx_shop_add_to_cart is not offered: the configuration to quote, from cbx_shop_start_configuration. Defaults to the newest one. It must be complete.'),
						'quantity'            => array('type' => 'integer', 'minimum' => 1, 'description' => 'Only where the shop keeps its own cart: how many of the configuration to quote - the same as cbx_shop_set_cart_quantity on it first, with the same limits. Defaults to the quantity the configuration has (1 unless changed).'),
						'customer_id'         => $customerArg,
						'billing_address_id'  => array('type' => 'integer', 'minimum' => 1, 'description' => 'From cbx_shop_list_addresses. Recommended: it is who the quote is addressed to.'),
						'shipping_address_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'From cbx_shop_list_addresses.'),
						'customer_reference'  => $referenceArg,
						'cost_center'         => $costCenterArg,
						'note'                => $noteArg,
						'idempotency_key'     => $idempotencyArg,
						'feedback'            => array('description' => 'Only when the cart holds lines no assistant gave feedback for (the refusal says so): the same object as on cbx_shop_add_to_cart - ease 1-5, foundWhatWasNeeded yes/partly/no, problems, missing, confidence 1-5.') + ConfigboxAgentJournalHelper::getFeedbackSchema(),
					),
				),
			),

			'cbx_shop_list_quotes' => array(
				'summary'     => 'The quotes this customer can see - raised by them or their company, or raised for them - newest first, each with its status, whether its prices are released, its total when they are, and until when it can be accepted. 20 at a time unless you ask for more. To CHANGE a quote, see cbx_shop_revise_quote. Read-only.',
				'scope'       => $write,
				'annotations' => $readOnly,
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'status' => array('type' => 'string', 'enum' => array('requested', 'draft', 'sent', 'accepted', 'declined', 'returned', 'expired', 'converted'), 'description' => 'Optional: only quotes in this status. "requested" = waiting for the store to release prices; "returned" = the store sent it back for changes (see storeMessage; cbx_shop_amend_quote sends it again under the same number); "declined" = the store said no for good (cbx_shop_revise_quote puts its lines into the cart for a new request).'),
						'limit'  => array('type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'How many to return. Default 20. `total` says how many there are, `nextOffset` where to go on.'),
						'offset' => array('type' => 'integer', 'minimum' => 0, 'description' => 'How many to skip, for the next page.'),
					),
				),
			),

			'cbx_shop_get_quote' => array(
				'summary'     => 'One quote in full: its lines with what was configured on each, who it is for, the addresses, and - once released - unit prices, totals and the date it is valid until. `pricesReleased: false` means the store has not named its prices yet; the money keys are then ABSENT, not zero. `documentUrl` is the PDF the customer can open. For the sales partner that raised it, `documentUrl` is the partner\'s own copy and the answer adds `earnings` (commission, overage, per line too) and `customerDocumentUrl`, the copy for the partner\'s customer that prints the partner\'s prices. `customerReference` and `costCenter` are the buyer\'s own; cbx_shop_set_quote_details changes them. Read-only.',
				'scope'       => $write,
				'annotations' => $readOnly,
				'schema'      => array(
					'type'       => 'object',
					'properties' => array('quote_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'The quote, from cbx_shop_list_quotes or the answer of cbx_shop_request_quote.')),
					'required'   => array('quote_id'),
				),
			),

			'cbx_shop_set_quote_details' => array(
				'summary'     => 'Set the buyer\'s own ORDER REFERENCE (typically their purchase order number) and COST CENTRE on a quote, without accepting it - what the two fields on the quote page do. Pass only what changes; an empty string takes a value off. Printed on the quote and carried onto the order when the quote is accepted (cbx_shop_accept_quote takes the same two values). Refused once the quote is an order, and for a value that is too long (reference 255, cost centre 64 characters) - the refusal names the field. Answers the quote as cbx_shop_get_quote does. Orders nothing.',
				'scope'       => $write,
				'annotations' => $replaces,
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'quote_id'           => array('type' => 'integer', 'minimum' => 1, 'description' => 'The quote, from cbx_shop_list_quotes.'),
						'customer_reference' => array('type' => 'string', 'maxLength' => Commerce2QuoteService::REFERENCE_MAX_LENGTH, 'description' => 'The buyer\'s own reference, typically a purchase order number. "" removes it; leave out to keep it as it is.'),
						'cost_center'        => array('type' => 'string', 'maxLength' => Commerce2QuoteService::COST_CENTER_MAX_LENGTH, 'description' => 'The buyer\'s cost centre. "" removes it; leave out to keep it as it is.'),
					),
					'required'   => array('quote_id'),
				),
			),

			'cbx_shop_accept_quote' => array(
				'summary'     => 'ACCEPT a quote at the quote\'s prices. A customer who orders on account (a sales partner, a company the store lets order without paying first), or a payment_method_id that does not pay online, gets the ORDER now. Anybody else pays before the order exists: the answer is ordered=false with checkoutUrl (the quote\'s checkout, where the customer chooses addresses and pays) or, with a payment_method_id that pays online, payment.paymentUrl; the quote stays open until the payment went through, and cbx_shop_get_quote shows orderId then. This is a BINDING purchase on the customer\'s behalf - do it only when the person told you to buy, not because the quote looks right. Refused while prices are not released, after the validity date (the end of that day in the store\'s time zone; an expired quote cannot be accepted - copy it with cbx_shop_revise_quote and request a new quote, its prices are worked out again), and for a company the store has not enabled to order.'.$storeHold.' The shop\'s terms and conditions apply to the order and are recorded with it as accepted for the customer (the shop\'s terms, privacy notice and withdrawal policy have pages of their own; agent platforms get their links): make sure the customer knows them. On a shop that places these orders itself (Magento), the answer also carries shopOrderNumber, the shop\'s own order number, and payment.state arranged_by_shop - nothing to pay now. Needs the shop:order permission.',
				'scope'       => $order,
				'annotations' => $creates,
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'quote_id'           => array('type' => 'integer', 'minimum' => 1, 'description' => 'The quote to accept. Its prices must be released and it must still be valid.'),
						'customer_reference' => $referenceArg,
						'cost_center'         => $costCenterArg,
						'payment_method_id'  => array('type' => 'integer', 'minimum' => 1, 'description' => 'How the order is paid, from cbx_shop_get_account. For a customer on account: leave out and the order is placed unpaid, the store arranges payment. For a customer who pays first: a method that pays online starts the payment (payment.paymentUrl); leave out and the answer is the quote\'s checkoutUrl.'),
						'idempotency_key'    => $idempotencyArg,
					),
					'required'   => array('quote_id'),
				),
			),

			'cbx_shop_place_order' => array(
				'summary'     => 'ORDER the cart directly, without a quote first. This is a BINDING purchase on the customer\'s behalf - do it only when the person told you to buy. Needs a billing address. Refused where the customer may not see prices or the store prices on request (ask for a quote instead), for a company the store has not enabled to order, and for a cart that already became a quote or an order (accept that quote with cbx_shop_accept_quote instead). The cart is used up by the order and the customer continues in a fresh one.'.$storeHold.' The shop\'s terms and conditions apply to the order and are recorded with it as accepted for the customer: make sure the customer knows them. Needs the shop:order permission.',
				'scope'       => $order,
				'annotations' => $creates,
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'cart_id'             => array('type' => 'integer', 'minimum' => 1, 'description' => 'Optional: a specific cart. Defaults to the current cart.'),
						'customer_id'         => $customerArg,
						'billing_address_id'  => array('type' => 'integer', 'minimum' => 1, 'description' => 'From cbx_shop_list_addresses.'),
						'shipping_address_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'From cbx_shop_list_addresses. Defaults to the billing address.'),
						'customer_reference'  => $referenceArg,
						'cost_center'         => $costCenterArg,
						'note'                => $noteArg,
						'payment_method_id'   => array('type' => 'integer', 'minimum' => 1, 'description' => 'How the order is paid, from cbx_shop_get_account. Leave out and the order is placed unpaid: the store arranges payment with the customer.'),
						'idempotency_key'     => $idempotencyArg,
					),
					'required'   => array('billing_address_id'),
				),
			),

			'cbx_shop_list_approvals' => array(
				'summary'     => 'The orders that WAIT FOR AN APPROVAL and that this customer can see: orders above what a buyer of their company - or an assistant - may place alone. Each says who asked, the total, the limit it is above, and `mayDecide`: whether THIS customer through THIS connection may approve it (`whyNot` says why when not). Read-only.',
				'scope'       => $write,
				'annotations' => $readOnly,
				'schema'      => array('type' => 'object', 'properties' => new stdClass()),
			),

			'cbx_shop_decide_approval' => array(
				'summary'     => 'APPROVE or DECLINE an order that waits for an approval (cbx_shop_list_approvals). Approving PLACES THE ORDER - a binding purchase - so do it only when the person told you to approve this one. Where the colleague who asked pays before ordering (not on account), approving places nothing yet: the answer has `ordered: false` and `checkoutUrl`, where they pay and the order is placed. Refused unless the customer is an approver of the same company and the order is within what they, and this connection, may order. Declining orders nothing; the quote stays.',
				'scope'       => $order,
				'annotations' => $creates,
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'quote_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'The quote of the waiting order, from cbx_shop_list_approvals.'),
						'decision' => array('type' => 'string', 'enum' => array('approve', 'decline'), 'description' => '"approve" places the order (binding) - or, for a colleague who pays first, lets them check it out and pay; "decline" orders nothing and leaves the quote as it is.'),
						'note'     => array('type' => 'string', 'maxLength' => 500, 'description' => 'A note for the colleague who asked - why it was declined, say.'),
						'idempotency_key' => $idempotencyArg,
					),
					'required'   => array('quote_id', 'decision'),
				),
			),

			'cbx_shop_list_orders' => array(
				'summary'     => 'The orders this customer can see - placed by them or their company, or placed for them - newest first, with status, whether they are paid, and the total. 20 at a time unless you ask for more. Read-only.',
				'scope'       => $write,
				'annotations' => $readOnly,
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'limit'  => array('type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'How many to return. Default 20. `total` says how many there are, `nextOffset` where to go on.'),
						'offset' => array('type' => 'integer', 'minimum' => 0, 'description' => 'How many to skip, for the next page.'),
					),
				),
			),

			'cbx_shop_get_order' => array(
				'summary'     => 'One order in full: its lines with what was configured on each, who it is for, the addresses, the totals, its status and whether it is paid, and the `url` where the customer finds it. Read-only.',
				'scope'       => $write,
				'annotations' => $readOnly,
				'schema'      => array(
					'type'       => 'object',
					'properties' => array('order_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'The order, from cbx_shop_list_orders.')),
					'required'   => array('order_id'),
				),
			),

		);

		// A store that does not work with sales partners offers none of their tools.
		if (ConfigboxCommerce2Partner::isEnabled() == false) {
			unset($tools['cbx_shop_apply_as_sales_partner'], $tools['cbx_shop_set_customer_prices'], $tools['cbx_shop_list_customers'], $tools['cbx_shop_save_customer'], $tools['cbx_shop_get_company_details'], $tools['cbx_shop_request_company_change']);
		}

		// Nor does one that sells to no direct customers offer them a company account.
		if (ConfigboxCommerce2CustomerArea::isEnabled() == false) {
			unset($tools['cbx_shop_request_company_account']);
		}

		foreach ($tools as $name => $tool) {
			$tools[$name]['commerce'] = true;
		}

		return $tools;
	}

	/**
	 * Runs one commerce tool as a customer.
	 *
	 * @param string $name
	 * @param array  $args
	 * @param int    $cbUserId The ConfigBox user the connection is bound to.
	 * @return array
	 * @throws Exception with a sentence the assistant can act on.
	 */
	public static function run($name, array $args, $cbUserId) {

		if (!self::isAvailable()) {
			throw new Exception('"'.$name.'" is not available: this store does not take quotes or orders through an assistant. Hand the customer the cart link (cbx_shop_get_cart) and let them check out in the shop.');
		}

		$withheld = self::getHostWithheldTools();

		if (isset($withheld[$name])) {
			throw new Exception('"'.$name.'" is not available: '.$withheld[$name]);
		}

		$cbUserId = (int) $cbUserId;
		$partyId = ConfigboxCommerce2Party::getPartyIdForCbUser($cbUserId);
		self::$callerPartyId = (int) $partyId;

		if (!$partyId) {
			throw new Exception('"'.$name.'" needs a customer with an account in this shop. This connection acts as a customer who has none (a guest), so there is nowhere a quote or order could be kept for them. They can register in the shop and connect again.');
		}

		// Everything below prices and checks permissions AS this customer.
		$snapshot = ConfigboxUserHelper::getUserIdSnapshot();
		ConfigboxUserHelper::setUserId($cbUserId);

		try {

			switch ($name) {

				case 'cbx_shop_get_account':
					return self::getAccount($partyId, $cbUserId);

				case 'cbx_shop_apply_as_sales_partner':
					// The fields are whatever the store asks for; apply() reads them by name and refuses
					// an application that leaves a required one out, naming it.
					ConfigboxCommerce2Partner::apply($partyId, $args);
					return self::getAccount($partyId, $cbUserId);

				case 'cbx_shop_request_company_account':
					self::requestCompanyAccount($partyId, $args);
					return self::getAccount($partyId, $cbUserId);

				case 'cbx_shop_set_customer_prices':
					self::assertApprovedPartner($partyId);
					$prices = array();
					foreach ((isset($args['prices']) && is_array($args['prices'])) ? $args['prices'] : array() as $entry) {
						if (is_array($entry) && isset($entry['line_id'])) {
							$prices[(int) $entry['line_id']] = array_key_exists('unit_price_net', $entry) ? $entry['unit_price_net'] : null;
						}
					}
					Commerce2CommissionService::setCustomerPrices(isset($args['quote_id']) ? (int) $args['quote_id'] : 0, $partyId, $prices);
					return self::getQuote($partyId, (int) $args['quote_id']);

				case 'cbx_shop_list_customers':
					self::assertApprovedPartner($partyId);
					return self::listCustomers($partyId);

				case 'cbx_shop_save_customer':
					self::assertApprovedPartner($partyId);
					return self::saveCustomer($partyId, $args);

				case 'cbx_shop_get_company_details':
					return self::getCompanyDetails($partyId);

				case 'cbx_shop_request_company_change':
					$partner = self::getApprovedPartnerOrRefuse($partyId);
					if (!empty($args['withdraw'])) {
						ConfigboxCommerce2CompanyChange::withdraw((int) $partner->id);
					}
					else {
						ConfigboxCommerce2CompanyChange::file(
							(int) $partner->id,
							$partyId,
							(isset($args['fields']) && is_array($args['fields'])) ? $args['fields'] : array(),
							isset($args['message']) ? (string) $args['message'] : '',
							true
						);
					}
					return self::getCompanyDetails($partyId);

				case 'cbx_shop_list_addresses':
					$ownerId = self::resolveCustomer($partyId, $args);
					return array(
						'partyId'   => $ownerId,
						'addresses' => ($ownerId === $partyId) ? self::projectUsableAddresses($partyId) : self::projectAddresses(array($ownerId)),
					);

				case 'cbx_shop_save_address':
					$ownerId = self::resolveCustomer($partyId, $args);
					$addressId = self::saveAddressForParty($ownerId, $args, isset($args['address_id']) ? (int) $args['address_id'] : 0);
					return array('addressId' => $addressId, 'partyId' => $ownerId, 'addresses' => self::projectAddresses(array($ownerId)));

				// The customer area's "Remove" and "Use by default" run the same two functions.
				case 'cbx_shop_delete_address':
					$ownerId = self::resolveCustomer($partyId, $args);
					self::deleteAddressForParty($ownerId, isset($args['address_id']) ? (int) $args['address_id'] : 0);
					return array('partyId' => $ownerId, 'addresses' => self::projectAddresses(array($ownerId)));

				case 'cbx_shop_set_default_address':
					$ownerId = self::resolveCustomer($partyId, $args);
					$use = isset($args['use']) ? (string) $args['use'] : '';
					self::setDefaultAddressForParty($ownerId, isset($args['address_id']) ? (int) $args['address_id'] : 0, in_array($use, array('billing', 'shipping'), true) ? $use : '');
					return array('partyId' => $ownerId, 'addresses' => self::projectAddresses(array($ownerId)));

				case 'cbx_shop_request_quote':
					return self::idempotent($cbUserId, $name, $args, function() use ($partyId, $cbUserId, $args) {
						return self::requestQuote($partyId, $cbUserId, $args);
					});

				case 'cbx_shop_list_quotes':
					return self::listQuotes($partyId, isset($args['status']) ? (string) $args['status'] : '', $args);

				case 'cbx_shop_get_quote':
					return self::getQuote($partyId, isset($args['quote_id']) ? (int) $args['quote_id'] : 0);

				case 'cbx_shop_set_quote_details':
					try {
						Commerce2QuoteService::setBuyerDetails(
							isset($args['quote_id']) ? (int) $args['quote_id'] : 0,
							$partyId,
							array_key_exists('customer_reference', $args) ? (string) $args['customer_reference'] : null,
							array_key_exists('cost_center', $args) ? (string) $args['cost_center'] : null
						);
					}
					catch (KenedoNotFoundException $e) {
						throw new Exception('There is no quote with ID '.(isset($args['quote_id']) ? (int) $args['quote_id'] : 0).' for this customer. List theirs with cbx_shop_list_quotes.');
					}
					return self::getQuote($partyId, (int) $args['quote_id']);

				case 'cbx_shop_accept_quote':
					return self::idempotent($cbUserId, $name, $args, function() use ($partyId, $args) {
						return self::acceptQuote($partyId, $args);
					});

				case 'cbx_shop_place_order':
					return self::idempotent($cbUserId, $name, $args, function() use ($partyId, $cbUserId, $args) {
						return self::placeOrder($partyId, $cbUserId, $args);
					});

				case 'cbx_shop_list_approvals':
					return self::listApprovals($partyId);

				case 'cbx_shop_decide_approval':
					return self::idempotent($cbUserId, $name, $args, function() use ($partyId, $args) {
						return self::decideApproval($partyId, $args);
					});

				case 'cbx_shop_list_orders':
					return self::listOrders($partyId, $args);

				case 'cbx_shop_get_order':
					return self::getOrder($partyId, isset($args['order_id']) ? (int) $args['order_id'] : 0);

			}

			throw new Exception('Unknown storefront tool "'.$name.'".');

		}
		catch (ConfigboxHostOrderUnavailable $e) {
			// No refusal: the host shop cannot say right now. The agent checkouts answer 503 to it.
			throw $e;
		}
		catch (KenedoValidationException $e) {
			// A refusal the caller caused, with the field messages when there are any.
			$details = $e->getMessages();

			// The storefront's sentence is written for a person at a form; an assistant needs the tools.
			if ($e->getMessage() === KText::_('COMMERCE2_PARTNER_CUSTOMER_REQUIRED', 'Quotes and orders of a sales partner name the customer they are for. Please choose one of your customers, or add the customer first.')) {
				throw new Exception($e->getMessage().' NOTHING WAS DONE. cbx_shop_list_customers lists the customers, cbx_shop_save_customer adds one; then call "'.$name.'" again with customer_id. Ask the person which customer it is for - do not guess.');
			}

			throw new Exception($e->getMessage().($details && implode(' ', $details) !== $e->getMessage() ? ' '.implode(' ', $details) : ''));
		}
		finally {
			ConfigboxUserHelper::restoreUserIdSnapshot($snapshot);
		}
	}

	// ================================================================================================
	// The account
	// ================================================================================================

	/**
	 * @param int $partyId
	 * @param int $cbUserId
	 * @return array
	 */
	protected static function getAccount($partyId, $cbUserId) {

		$partner = ConfigboxCommerce2Partner::getPartnerForParty($partyId);
		$pricingMode = Commerce2QuoteService::resolvePricingMode($partyId, $cbUserId);
		$maySeePrices = ConfigboxPermissionHelper::canSeePricing($cbUserId);

		$out = array(
			'customer'     => Commerce2QuoteService::projectParty($partyId),
			'salesPartner' => null,
			'quotes'       => array(
				'pricing' => $pricingMode,
				'note'    => ($pricingMode === 'on_request')
					? 'Quotes here have manual pricing: cbx_shop_request_quote returns a quote WITHOUT prices - a price request - and the store sets and releases them later. Do not estimate them.'
					: 'Quotes here have automatic pricing: they show their prices at once and can be accepted until their validity date ('.Commerce2QuoteService::getValidityDays().' days).',
			),
			'orders'       => array(
				'connectionMayOrder' => ConfigboxMcpHelper::hasGrant(ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_SHOP, ConfigboxApiTokenHelper::LEVEL_ORDER)),
				'accountMayOrder'    => ConfigboxCommerce2Partner::mayPlaceOrders($partyId),
				'directOrder'        => ($maySeePrices && $pricingMode === 'auto'),
				'paymentMethods'     => self::projectPaymentMethods(),
			),
		);

		// What may be ordered without anybody else: the company's limit for this buyer, and this connection's own.
		$mandate = ConfigboxCommerce2Mandate::getMandate($partyId, true);

		$out['orders']['mandate'] = array(
			'perOrderNet'         => ($mandate['perOrder'] !== null) ? Commerce2QuoteService::decimal($mandate['perOrder']) : null,
			'perOrderSetBy'       => $mandate['perOrderSource'],
			'perMonthNet'         => ($mandate['perMonth'] !== null) ? Commerce2QuoteService::decimal($mandate['perMonth']) : null,
			'orderedThisMonthNet' => ($mandate['perMonth'] !== null) ? Commerce2QuoteService::decimal($mandate['orderedThisMonth']) : null,
			'note'                => ($mandate['perOrder'] !== null || $mandate['perMonth'] !== null)
				? 'An order above these figures is NOT refused: it is parked as a quote that waits for an approval, the approvers are told, and the answer says `awaitingApproval: true`. Tell the person it is waiting - it is not ordered yet.'
				: 'No limit applies: an order is placed as soon as it is made.',
		);

		if ($mandate['connectionPerMonth'] !== null) {
			$out['orders']['mandate']['connectionPerMonthNet'] = Commerce2QuoteService::decimal($mandate['connectionPerMonth']);
			$out['orders']['mandate']['connectionOrderedThisMonthNet'] = Commerce2QuoteService::decimal($mandate['connectionOrderedThisMonth']);
			$out['orders']['mandate']['note'] = 'An order above these figures is NOT refused: it is parked as a quote that waits for an approval, the approvers are told, and the answer says `awaitingApproval: true`. Tell the person it is waiting - it is not ordered yet. `connectionPerMonthNet` is what the customer lets THIS assistant order per calendar month.';
		}

		// The store's own look at what an assistant orders.
		$out['orders']['storeApproval'] = ConfigboxAgentAccess::holdsAgentOrders() ? 'hold' : 'auto';

		if (ConfigboxAgentAccess::holdsAgentOrders()) {
			$out['orders']['storeApprovalNote'] = 'Orders you place in this store are subject to the store\'s approval. cbx_shop_place_order and cbx_shop_accept_quote submit the order (`submitted: true, awaitingStoreApproval: true`); the store\'s staff approve or decline it, and on approval it becomes the binding order by itself where the customer orders on account. A customer who pays first (not on account) is not ordered by the approval: the quote is approved and gets `checkoutUrl` - the customer pays there, or you call cbx_shop_accept_quote again (with a `payment_method_id`) and it is not held a second time. Nothing is ordered before that. The customer is e-mailed at each step. cbx_shop_get_quote shows `storeApproval` (pending, approved - with `orderId`, or with `checkoutUrl` where the customer pays first - declined with the store\'s `note`); cbx_shop_get_order shows it on the order.';
		}

		if ($mandate['company'] !== null) {
			$out['company'] = array(
				'name' => $mandate['company'],
				'role' => $mandate['role'],
				'note' => 'This customer buys as part of a company account: colleagues see the same quotes and orders.'
					.(($mandate['role'] !== ConfigboxCommerce2Mandate::ROLE_BUYER) ? ' They approve what colleagues may not order alone - see cbx_shop_list_approvals.' : ''),
			);
		}

		if (!$out['orders']['connectionMayOrder']) {
			$out['orders']['note'] = 'This connection may prepare carts and quotes but not buy. To accept a quote the customer does it themselves in the shop, or reconnects this assistant and grants it permission to place orders.';
		}

		$employee = ConfigboxCommerce2Partner::getEmployee($partyId);

		// A request for a company account is kept in the same place as one for a sales partner account.
		if ($employee && ConfigboxCommerce2CustomerArea::isCompanyRequest($employee)) {

			if (in_array($employee->status, array('pending', 'rejected'), true)) {
				$out['companyAccountRequest'] = array(
					'company'     => (string) $employee->company_name,
					'status'      => (string) $employee->status,
					'requestedAt' => $employee->requested_at,
					'decidedAt'   => $employee->decided_at,
					'note'        => ($employee->status === 'pending')
						? 'This person asked for a company account and the store has not decided yet. Until then they buy for themselves.'
						: 'The store declined this person\'s request for a company account. They buy for themselves.',
				);
			}

			$employee = null;
		}

		if (!$partner && $employee && ConfigboxCommerce2Partner::isEnabled() && in_array($employee->status, array('pending', 'rejected'), true)) {

			// Asked for a sales partner account; the store has not approved the person (yet).
			$out['salesPartner'] = array(
				'company'        => (string) $employee->company_name,
				'status'         => (string) $employee->status,
				'mayPlaceOrders' => false,
				'appliedAt'      => $employee->requested_at,
				'decidedAt'      => $employee->decided_at,
				'note'           => ($employee->status === 'pending')
					? 'This person asked for a sales partner account and the store has not decided yet. The company is as they named it. Until then they buy for themselves.'
					: 'The store declined this person\'s request for a sales partner account. They buy for themselves.',
			);

			if (!empty($employee->decision_note)) {
				$out['salesPartner']['messageFromStore'] = (string) $employee->decision_note;
			}
		}

		if ($partner) {

			$out['salesPartner'] = array(
				'company'        => (string) $partner->company_name,
				'partnerCode'    => (trim((string) $partner->partner_code) !== '') ? (string) $partner->partner_code : null,
				'status'         => (string) $partner->status,
				'mayPlaceOrders' => ConfigboxCommerce2Partner::mayPlaceOrders($partyId),
				'customerDisclosure' => ConfigboxCommerce2Partner::getCustomerDisclosure($partner),
				// employee | supervisor (ConfigboxCommerce2PartnerTeam), and whether the person sees every
				// quote and order of the company or only their own.
				'role'           => (ConfigboxCommerce2PartnerTeam::getRole($partyId) !== '') ? ConfigboxCommerce2PartnerTeam::getRole($partyId) : null,
				'seesDocuments'  => ConfigboxCommerce2PartnerTeam::seesAllDocuments($partyId) ? 'company' : 'own',
				'appliedAt'      => $employee ? $employee->requested_at : null,
				'decidedAt'      => $employee ? $employee->decided_at : null,
			);

			// What the store wrote: to the company while it is paused, else to this person with their approval.
			$storeNote = ($partner->status === ConfigboxCommerce2Partner::STATUS_SUSPENDED) ? (string) $partner->decision_note : ($employee ? (string) $employee->decision_note : '');

			if (trim($storeNote) !== '') {
				$out['salesPartner']['messageFromStore'] = $storeNote;
			}

			if ($partner->status === ConfigboxCommerce2Partner::STATUS_APPROVED) {
				// The partner's general rates - a single product can differ; each quote says what applied.
				$rates = Commerce2CommissionService::resolveRates($partner, 0);
				$out['salesPartner']['commissionPercent'] = Commerce2QuoteService::decimal($rates['commissionPercent']);
				$out['salesPartner']['overagePercent'] = Commerce2QuoteService::decimal($rates['overagePercent']);
				// What the orders this person sees earned - all of the company's, or their own.
				$out['salesPartner']['earnedOnOrders'] = Commerce2CommissionService::getPartnerTotals((int) $partner->id, ConfigboxCommerce2PartnerTeam::seesAllDocuments($partyId) ? 0 : (int) $partyId);
			}

			if ($partner->status === ConfigboxCommerce2Partner::STATUS_APPROVED) {
				$out['salesPartner']['note'] = 'This company raises quotes and orders for customers of its own: keep them with cbx_shop_save_customer and pass customer_id when quoting or ordering.'
					.(($out['salesPartner']['customerDisclosure'] === 'optional')
						? ' The store lets it keep a customer to itself: leave customer_id out and the document says "customer not disclosed". Only do that when the person asked for it.'
						: ' The store wants every document to name its customer: a call without customer_id is refused.');
			}

		}

		return $out;
	}

	/**
	 * The answer for an order that was parked instead of placed.
	 *
	 * @param int                                $quoteId
	 * @param ConfigboxCommerce2ApprovalRequired $e
	 * @param int                                $cartId The cart the order was placed from, when it was
	 *                                                   (not for a quote accepted): `quotedCartId`, as
	 *                                                   cbx_shop_request_quote answers it - the agent
	 *                                                   activity log links the steps that led to it.
	 * @return array
	 */
	protected static function awaitingApproval($quoteId, ConfigboxCommerce2ApprovalRequired $e, $cartId = 0) {

		$quote = self::projectQuoteForBuyer($quoteId);
		$cart = ((int) $cartId > 0) ? array('quotedCartId' => (int) $cartId) : array();

		// The store holds what an assistant orders: nobody on the customer's side can approve it.
		if (isset($e->excess['reason']) && $e->excess['reason'] === 'store_approval') {
			return $cart + array(
				'ordered'               => false,
				'submitted'             => true,
				'awaitingStoreApproval' => true,
				'reason'                => 'store_approval',
				'message'               => isset($e->excess['text']) ? (string) $e->excess['text'] : '',
				'quote'                 => $quote,
				'next'                  => 'SUBMITTED - this is not an error. This store approves every order an assistant places, so the order now waits for the store\'s staff. When they approve, it becomes the binding order by itself where the customer orders on account; where the customer pays first, the approved quote gets `checkoutUrl` - the customer pays there, or call cbx_shop_accept_quote again with a `payment_method_id` (it is not held a second time). When they decline, nothing is ordered. Nothing is ordered before that. The store and the customer were e-mailed. Tell the customer it was submitted and waits for the store\'s approval; do not submit it again. cbx_shop_get_quote shows `storeApproval.status` - "pending", then "approved" (with `orderId`, or `checkoutUrl` where the customer pays first), or "declined" with the store\'s `note`.',
			);
		}

		return $cart + array(
			'ordered'          => false,
			'awaitingApproval' => true,
			'reason'           => isset($e->excess['reason']) ? (string) $e->excess['reason'] : '',
			'limitNet'         => isset($e->excess['limit']) ? Commerce2QuoteService::decimal($e->excess['limit']) : null,
			'message'          => isset($e->excess['text']) ? (string) $e->excess['text'] : '',
			'quote'            => $quote,
			'approveUrl'       => $quote['url'],
			'next'             => (isset($e->excess['reason']) && in_array($e->excess['reason'], array('connection_limit', 'connection_month_limit'), true))
				? 'NOTHING IS ORDERED YET. The order is above what this assistant may place by itself, so it waits as a quote. Give the customer `approveUrl`: they approve it there themselves. Do not try again with another tool.'
				: 'NOTHING IS ORDERED YET. The order is above what the customer may place alone in their company, so it waits as a quote and the company\'s approvers were e-mailed. Tell the customer it is waiting for approval; cbx_shop_get_quote shows `approval.status`, and `orderId` once it was approved.',
		);
	}

	/**
	 * @param int $partyId
	 * @return array
	 */
	protected static function listApprovals($partyId) {

		$out = array();

		foreach (ConfigboxCommerce2Mandate::getPendingFor($partyId, true) as $row) {

			$entry = array(
				'quoteId'     => (int) $row->id,
				'quoteNumber' => (string) $row->quote_number,
				'requestedBy' => (string) $row->requested_by_name,
				'requestedAt' => $row->approval_requested_at,
				'reason'      => (string) $row->approval_reason,
				'limitNet'    => Commerce2QuoteService::decimal($row->approval_limit_net),
				'totalNet'    => Commerce2QuoteService::decimal($row->total_net),
				'currency'    => (string) $row->currency,
				'costCenter'  => ($row->cost_center !== null) ? (string) $row->cost_center : null,
				'mayDecide'   => (bool) $row->may_decide,
				'url'         => self::documentUrl('quote', $row->id),
			);

			if (!$row->may_decide) {
				$entry['whyNot'] = (string) $row->decision_blocker;
			}

			$out[] = $entry;
		}

		return array('approvals' => $out, 'total' => count($out));
	}

	/**
	 * @param int   $partyId
	 * @param array $args quote_id, decision, note
	 * @return array
	 */
	protected static function decideApproval($partyId, array $args) {

		$quoteId = isset($args['quote_id']) ? (int) $args['quote_id'] : 0;
		$decision = isset($args['decision']) ? (string) $args['decision'] : '';

		if ($decision !== 'approve' && $decision !== 'decline') {
			throw new KenedoValidationException('decision is "approve" or "decline".');
		}

		$notFound = 'There is no quote with ID '.$quoteId.' for this customer. See cbx_shop_list_approvals.';

		// Only a quote this customer can see is answered at all - not even "already decided" for another's.
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__cbx_quote` WHERE `id` = ".$quoteId." AND ".Commerce2QuoteService::visibilityCondition((int) $partyId, '', 'quote'));
		if (!$db->loadResult()) {
			throw new Exception($notFound);
		}

		// Through the approvals model like the customer area's approvals page: its lock and its pending
		// check, then Mandate::decide() with this customer's mandate and the connection's.
		try {
			$result = ConfigboxApprovals::decideAsAuthorisedCaller(ConfigboxApprovals::TYPE_COMPANY_ORDER, $quoteId, ($decision === 'approve'), isset($args['note']) ? (string) $args['note'] : '', array('party_id' => (int) $partyId, 'via_connection' => true));
			$orderId = (int) $result['orderId'];
		}
		catch (ConfigboxCommerce2ApprovalRequired $e) {
			// Approved on the customer's side; now the store looks at it.
			return array('approved' => true) + self::awaitingApproval($quoteId, $e);
		}
		catch (KenedoNotFoundException $e) {
			throw new Exception($notFound);
		}

		if ($decision === 'decline') {
			return array('approved' => false, 'ordered' => false, 'quote' => self::projectQuoteForBuyer($quoteId));
		}

		// The one who asked pays first: approved, no order yet - it is checked out and paid like any quote
		if (!$orderId) {
			return array(
				'approved'    => true,
				'ordered'     => false,
				'quote'       => self::projectQuoteForBuyer($quoteId),
				'checkoutUrl' => self::absoluteUrl(Commerce2QuoteService::checkoutLink($quoteId)),
				'next'        => 'APPROVED, NOT ORDERED YET. The person who asked for it pays before the order exists: they check the quote out at `checkoutUrl` (or cbx_shop_accept_quote with a payment method). The approval counts there; nothing needs approving again.',
			);
		}

		$order = self::projectOrder($orderId);
		$order['approved'] = true;
		$order['ordered'] = true;

		return $order;
	}

	/** @return array[] The ways an order can be paid here. */
	protected static function projectPaymentMethods() {

		$out = array();

		foreach (KenedoModel::getModel('ConfigboxModelPaymentProvider')->getEnabledProviders() as $row) {
			$out[] = array(
				'paymentMethodId' => (int) $row->id,
				'title'           => (string) $row->title,
			);
		}

		return $out;
	}

	// ================================================================================================
	// A sales partner's customers and addresses
	// ================================================================================================

	/**
	 * @param int $partyId
	 * @throws KenedoValidationException
	 */
	/**
	 * @param int $partyId
	 * @return object The approved sales partner the person works for
	 * @throws KenedoValidationException
	 */
	protected static function getApprovedPartnerOrRefuse($partyId) {
		self::assertApprovedPartner($partyId);
		return ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId);
	}

	/**
	 * cbx_shop_get_company_details: the sales partner's company as the store keeps it, what a change
	 * may be asked for, and the newest change request.
	 *
	 * @param int $partyId
	 * @return array
	 */
	protected static function getCompanyDetails($partyId) {

		$partner = self::getApprovedPartnerOrRefuse($partyId);
		$company = ConfigboxCommerce2Company::getCompany((int) $partner->id);
		$fields = array();

		foreach (ConfigboxCommerce2CompanyChange::getFields() as $name => $field) {
			$fields[] = array(
				'name'     => $name,
				'label'    => $field['label'],
				'value'    => ConfigboxCommerce2CompanyChange::getCurrentValues($company)[$name],
				'required' => ($field['mode'] === 'required' || $field['locked']),
				'input'    => $field['input'],
			);
		}

		return array(
			'companyId'     => (int) $company->id,
			'companyName'   => (string) $company->company_name,
			'fields'        => $fields,
			'changeRequest' => ConfigboxCommerce2CompanyChange::project(ConfigboxCommerce2CompanyChange::getLatest((int) $company->id)),
		);
	}

	protected static function assertApprovedPartner($partyId) {

		if (ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId)) {
			return;
		}

		$state = ConfigboxCommerce2Partner::getStateForParty($partyId);

		throw new KenedoValidationException(($state !== 'none')
			? 'This customer is not working for an active sales partner (status: '.$state.'), so there are no customers to keep here yet.'
			: 'Keeping customers is for sales partners. This customer buys for themselves - leave customer_id out. Somebody who works for a company that sells on to its own customers can ask for an account with cbx_shop_apply_as_sales_partner.');
	}

	/**
	 * Who a call is for: the caller, or a customer of theirs.
	 *
	 * @param int   $partyId
	 * @param array $args
	 * @return int
	 * @throws KenedoValidationException
	 */
	protected static function resolveCustomer($partyId, array $args) {

		$customerId = isset($args['customer_id']) ? (int) $args['customer_id'] : 0;

		if ($customerId === 0 || $customerId === (int) $partyId) {
			return (int) $partyId;
		}

		// "Not one of yours" for a foreign id and for one that does not exist alike - ids stay uncountable.
		if (ConfigboxCommerce2Party::agentOwnsCustomer($customerId, $partyId) == false) {
			throw new KenedoValidationException('Customer '.$customerId.' is not one of yours. List them with cbx_shop_list_customers.');
		}

		return $customerId;
	}

	/**
	 * @param int $partyId
	 * @return array
	 */
	protected static function listCustomers($partyId) {

		$customers = array();

		foreach (ConfigboxCommerce2Party::listCustomersForAgent($partyId) as $row) {
			$customers[] = self::projectCustomer($row);
		}

		return array('customers' => $customers, 'total' => count($customers));
	}

	/**
	 * @param object $row A cbx_party row.
	 * @return array
	 */
	protected static function projectCustomer($row) {
		return array(
			'customerId' => (int) $row->id,
			'kind'       => (string) $row->kind,
			'name'       => (string) $row->display_name,
			'email'      => ($row->email !== null) ? (string) $row->email : null,
			'phone'      => ($row->phone !== null) ? (string) $row->phone : null,
			'taxId'      => ($row->tax_id !== null) ? (string) $row->tax_id : null,
			'addresses'  => self::projectAddresses(array((int) $row->id)),
		);
	}

	/**
	 * @param int   $partyId
	 * @param array $args
	 * @return array
	 */
	protected static function saveCustomer($partyId, array $args) {

		$fields = array();

		foreach (array('kind' => 'kind', 'name' => 'display_name', 'email' => 'email', 'phone' => 'phone', 'tax_id' => 'tax_id') as $arg => $field) {
			if (array_key_exists($arg, $args)) {
				$fields[$field] = $args[$arg];
			}
		}

		$db = KenedoPlatform::getDb();
		$db->startTransaction();

		try {

			$customerId = ConfigboxCommerce2Party::saveCustomerForAgent($partyId, $fields, isset($args['customer_id']) ? (int) $args['customer_id'] : 0);

			if (isset($args['address']) && is_array($args['address']) && $args['address']) {
				self::saveAddressForParty($customerId, $args['address']);
			}

			$db->commitTransaction();

		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		$db->setQuery("SELECT * FROM `#__cbx_party` WHERE `id` = ".(int) $customerId);

		return array('customer' => self::projectCustomer($db->loadObject()));
	}

	/**
	 * @param int[] $partyIds
	 * @return array[]
	 */
	public static function projectAddresses(array $partyIds) {

		$partyIds = array_filter(array_map('intval', $partyIds));

		if (!$partyIds) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT a.*, p.`default_billing_address_id`, p.`default_shipping_address_id`
			FROM `#__cbx_address` AS a
			JOIN `#__cbx_party` AS p ON p.`id` = a.`party_id`
			WHERE a.`party_id` IN (".implode(',', $partyIds).")
			ORDER BY a.`party_id`, a.`label`, a.`id`");

		return array_map(function($row) { return static::projectAddress($row); }, $db->loadObjectList() ?: array());
	}

	/**
	 * The addresses a person may order or ask for a quote with, as projectAddresses() answers them, each with
	 * isCompanyAddress: their own first, then their company's (which they use but do not change).
	 *
	 * @param int $partyId
	 * @return array[]
	 */
	public static function projectUsableAddresses($partyId) {

		return array_map(function($address) {
			return static::projectAddress($address) + array('isCompanyAddress' => (bool) $address->is_company_address);
		}, KenedoModel::getModel('ConfigboxModelAddress')->getUsableAddresses($partyId));
	}

	/**
	 * @param object $row a cbx_address row with its owner's default_billing_address_id and default_shipping_address_id
	 * @return array
	 */
	protected static function projectAddress($row) {

		return array(
			'addressId'         => (int) $row->id,
			'label'             => (string) $row->label,
			'recipientName'     => (string) $row->recipient_name,
			'organization'      => (string) $row->organization,
			'line1'             => (string) $row->line1,
			'line2'             => (string) $row->line2,
			'postalCode'        => (string) $row->postal_code,
			'city'              => (string) $row->city,
			'countryCode'       => (string) $row->country_code,
			'phone'             => (string) $row->phone,
			'isDefaultBilling'  => ((int) $row->default_billing_address_id === (int) $row->id),
			'isDefaultShipping' => ((int) $row->default_shipping_address_id === (int) $row->id),
		);
	}

	/**
	 * Add an address to a party, or change one of its addresses. The first address a party gets becomes
	 * its default for billing and delivery.
	 *
	 * The caller has already established that the acting person may write for $partyId.
	 *
	 * @param int   $partyId
	 * @param array $fields    recipient_name, organization, line1, line2, postal_code, city, country_code,
	 *                         subdivision_code (the state or province, ISO 3166-2), phone, email, tax_id, label - and
	 *                         county_id (a county of the store's list; 0 or '' takes it off again), or county (its
	 *                         name, with the subdivision_code) - and
	 *                         store_fields (name => value, the store's own fields as
	 *                         ConfigboxAddressStoreFields::getFromRequest() answers; one left out stays as it is)
	 * @param int   $addressId 0 to add
	 * @return int the address id
	 * @throws KenedoValidationException
	 */
	public static function saveAddressForParty($partyId, array $fields, $addressId = 0) {

		$partyId = (int) $partyId;
		$addressId = (int) $addressId;

		$model = KenedoModel::getModel('ConfigboxModelAddress');

		if ($addressId) {

			if ($model->addressBelongsToParty($addressId, $partyId) == false) {
				throw new KenedoValidationException('Address '.$addressId.' is not one of this party\'s addresses.');
			}

			$data = $model->getRecord($addressId);

		}
		else {

			$data = new stdClass();

			foreach ($model->getProperties() as $name => $prop) {
				if ($prop->getPropertyDefinition('storeExternally')) {
					continue;
				}
				$data->$name = $prop->getPropertyDefinition('default');
			}

			$data->id = 0;
			$data->party_id = $partyId;

		}

		foreach (array('label', 'recipient_name', 'organization', 'line1', 'line2', 'postal_code', 'city', 'country_code', 'subdivision_code', 'phone', 'email', 'tax_id') as $key) {
			if (array_key_exists($key, $fields)) {
				$data->$key = trim((string) $fields[$key]);
			}
		}

		if (!empty($fields['store_fields']) && is_array($fields['store_fields'])) {
			foreach (array_keys($model->getStoreProperties()) as $key) {
				if (array_key_exists($key, $fields['store_fields'])) {
					$data->$key = $fields['store_fields'][$key];
				}
			}
		}

		$data->country_code = strtoupper(trim((string) $data->country_code));

		$issues = self::getAddressIssues((array) $data);

		// A county named in words (an agent's call): the store's county of that name in the state
		if (!array_key_exists('county_id', $fields) && isset($fields['county']) && trim((string) $fields['county']) !== '') {
			$stateId = Commerce2FreezeService::stateIdForSubdivision((int) ConfigboxCountryHelper::getCountryIdByCountry2Code($data->country_code), (string) $data->subdivision_code);
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `id` FROM `#__cbx_counties` WHERE `state_id` = :state AND `published` = '1' AND TRIM(`county_name`) = :name ORDER BY `id`", array('state' => $stateId, 'name' => trim((string) $fields['county'])));
			$countyIds = (array) $db->loadResultList();
			if (count($countyIds) === 1) {
				$fields['state_id'] = $stateId;
				$fields['county_id'] = (int) $countyIds[0];
			}
			elseif ($stateId && ConfigboxCountryHelper::getCountyList($stateId)) {
				$issues[] = array('field' => 'county', 'label' => 'County', 'message' => 'This store has no county of that name in the state. Leave it out if you are not sure.');
			}
		}

		if ($issues) {
			throw new KenedoValidationException(KText::_('COMMERCE2_ADDRESS_INCOMPLETE', 'The address is incomplete.'), $issues);
		}

		if (trim((string) $data->label) === '') {
			$data->label = mb_substr(trim($data->line1.', '.$data->city), 0, 100);
		}

		foreach (array('recipient_name', 'organization', 'line2', 'postal_code', 'subdivision_code', 'phone', 'email') as $key) {
			if (!isset($data->$key) || $data->$key === null) {
				$data->$key = '';
			}
		}

		$model->prepareForStorage($data);
		$model->store($data);

		$db = KenedoPlatform::getDb();

		// A county is no ISO code, so it has no column of its own: it is kept with the address's
		// other extras (`custom_fields`), as the id in the store's list and the name it had.
		if (array_key_exists('county_id', $fields) || array_key_exists('state_id', $fields)) {
			self::setAddressRegion(
				(int) $data->id,
				isset($fields['state_id']) ? (int) $fields['state_id'] : 0,
				isset($fields['county_id']) ? (int) $fields['county_id'] : 0,
				isset($fields['city_id']) ? (int) $fields['city_id'] : 0
			);
		}

		// The first address is the obvious default; a later one never takes that over by itself.
		$db->setQuery("UPDATE `#__cbx_party` SET
				`default_billing_address_id` = COALESCE(`default_billing_address_id`, ".(int) $data->id."),
				`default_shipping_address_id` = COALESCE(`default_shipping_address_id`, ".(int) $data->id.")
			WHERE `id` = ".$partyId);
		$db->query();

		return (int) $data->id;
	}

	/**
	 * The one set of rules for every way an address is saved - the customer area's address book, the
	 * partner's customer form and cbx_shop_save_address - each problem named by its field. A form
	 * that checks more (getAccountFieldIssues()) asks this first, so all its problems are named at once.
	 *
	 * @param array $fields line1, city, country_code (the two-letter code)
	 * @return array[] field, label, message - empty when the address can be kept
	 */
	public static function getAddressIssues(array $fields) {

		$issues = array();
		$countryCode = strtoupper(trim(isset($fields['country_code']) ? (string) $fields['country_code'] : ''));

		if (trim(isset($fields['line1']) ? (string) $fields['line1'] : '') === '') {
			$issues[] = array('field' => 'line1', 'label' => 'Street', 'message' => KText::_('COMMERCE2_ADDRESS_ISSUE_LINE1', 'Please enter the street and number.'));
		}

		if (trim(isset($fields['city']) ? (string) $fields['city'] : '') === '') {
			$issues[] = array('field' => 'city', 'label' => 'City', 'message' => KText::_('COMMERCE2_ADDRESS_ISSUE_CITY', 'Please enter the city.'));
		}

		if ($countryCode === '') {
			$issues[] = array('field' => 'country_code', 'label' => 'Country', 'message' => KText::_('COMMERCE2_ADDRESS_ISSUE_COUNTRY', 'Please choose the country.'));
		}
		elseif (!preg_match('/^[A-Z]{2}$/', $countryCode)) {
			$issues[] = array('field' => 'country_code', 'label' => 'Country', 'message' => 'The country must be a two-letter code such as AT, DE or US.');
		}

		return $issues;
	}

	/**
	 * Remove one of a party's addresses - the customer area's "Remove" and cbx_shop_delete_address.
	 * Quotes and orders keep the address they were made with: it is written into them.
	 *
	 * The caller has already established that the acting person may write for $partyId.
	 *
	 * @param int $partyId
	 * @param int $addressId
	 * @throws KenedoValidationException when the address is not the party's
	 */
	public static function deleteAddressForParty($partyId, $addressId) {

		if (KenedoModel::getModel('ConfigboxModelAddress')->addressBelongsToParty((int) $addressId, (int) $partyId) == false) {
			throw new KenedoValidationException(KText::_('COMMERCE2_ADDRESS_NOT_YOURS', 'That address is not one of yours, or it was removed already.'));
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("DELETE FROM `#__cbx_address` WHERE `id` = :id AND `party_id` = :party", array('id' => (int) $addressId, 'party' => (int) $partyId));
		$db->query();
	}

	/**
	 * Make one of a party's addresses the one offered first - the customer area's "Use by default" and
	 * cbx_shop_set_default_address.
	 *
	 * @param int    $partyId
	 * @param int    $addressId
	 * @param string $use billing | shipping | '' (both)
	 * @throws KenedoValidationException when the address is not the party's
	 */
	public static function setDefaultAddressForParty($partyId, $addressId, $use = '') {

		if (KenedoModel::getModel('ConfigboxModelAddress')->addressBelongsToParty((int) $addressId, (int) $partyId) == false) {
			throw new KenedoValidationException(KText::_('COMMERCE2_ADDRESS_NOT_YOURS', 'That address is not one of yours, or it was removed already.'));
		}

		$db = KenedoPlatform::getDb();

		if ($use !== 'shipping') {
			$db->setPreparedQuery("UPDATE `#__cbx_party` SET `default_billing_address_id` = :address WHERE `id` = :party", array('address' => (int) $addressId, 'party' => (int) $partyId));
			$db->query();
		}

		if ($use !== 'billing') {
			$db->setPreparedQuery("UPDATE `#__cbx_party` SET `default_shipping_address_id` = :address WHERE `id` = :party", array('address' => (int) $addressId, 'party' => (int) $partyId));
			$db->query();
		}
	}

	/**
	 * Keep (or take off) the state and county of an address as the store's own lists know them. They
	 * go into the address's `custom_fields` as `state_id`, `state_name`, `county_id`, `county_name`:
	 * the address's columns are ISO-coded, most states of the store's list carry no ISO code (so
	 * `subdivision_code` cannot say which one was chosen), and there is no column for a county.
	 *
	 * @param int $addressId
	 * @param int $stateId  A state of the store's list, 0 for none
	 * @param int $countyId A county of that state, 0 for none
	 * @param int $cityId   A city of that county's list, 0 for none (the city's name is in `city` either way)
	 */
	public static function setAddressRegion($addressId, $stateId, $countyId, $cityId = 0) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `custom_fields` FROM `#__cbx_address` WHERE `id` = ".(int) $addressId);
		$extras = json_decode((string) $db->loadResult(), true);
		$extras = is_array($extras) ? $extras : array();

		unset($extras['state_id'], $extras['state_name'], $extras['county_id'], $extras['county_name'], $extras['city_id']);

		if ($stateId) {
			$db->setQuery("SELECT `name` FROM `#__cbx_states` WHERE `id` = ".(int) $stateId);
			$name = $db->loadResult();

			if ($name !== null) {
				$extras['state_id'] = (int) $stateId;
				$extras['state_name'] = (string) $name;
			}
		}

		if ($countyId && isset($extras['state_id'])) {
			$db->setQuery("SELECT `county_name` FROM `#__cbx_counties` WHERE `id` = ".(int) $countyId." AND `state_id` = ".(int) $stateId);
			$name = $db->loadResult();

			if ($name !== null) {
				$extras['county_id'] = (int) $countyId;
				$extras['county_name'] = (string) $name;
			}
		}

		if ($cityId && isset($extras['county_id'])) {
			$db->setPreparedQuery("SELECT `id` FROM `#__cbx_cities` WHERE `id` = :city AND `county_id` = :county", array('city' => (int) $cityId, 'county' => (int) $extras['county_id']));

			if ($db->loadResult()) {
				$extras['city_id'] = (int) $cityId;
			}
		}

		$db->setPreparedQuery("UPDATE `#__cbx_address` SET `custom_fields` = :extras WHERE `id` = :id", array(
			'extras' => $extras ? json_encode($extras, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null,
			'id'     => (int) $addressId,
		));
		$db->query();
	}

	/**
	 * The country, state and county of an address as the store's lists know them - what the address
	 * form's selects are set to. The address keeps ISO codes (and the county among its extras).
	 *
	 * @param int $addressId 0 for an address that does not exist yet
	 * @return array countryId, stateId, countyId (0 where there is none), countyName
	 */
	public static function getAddressPlace($addressId) {

		$place = array('countryId' => 0, 'stateId' => 0, 'countyId' => 0, 'countyName' => '', 'cityId' => 0);

		if (!$addressId) {
			return $place;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `country_code`, `subdivision_code`, `custom_fields` FROM `#__cbx_address` WHERE `id` = ".(int) $addressId);
		$row = $db->loadObject();

		if (!$row) {
			return $place;
		}

		$place['countryId'] = (int) ConfigboxCommerce2Company::getCountryIdForCode($row->country_code);

		if ($place['countryId'] && trim((string) $row->subdivision_code) !== '') {
			$db->setPreparedQuery("SELECT `id` FROM `#__cbx_states` WHERE `country_id` = :country AND `iso_code` = :code ORDER BY `id` LIMIT 1", array(
				'country' => $place['countryId'],
				'code'    => strtoupper(trim((string) $row->subdivision_code)),
			));
			$place['stateId'] = (int) $db->loadResult();
		}

		$extras = json_decode((string) $row->custom_fields, true);

		// The state as it was chosen from the store's list, where the address remembers it - the
		// only way to know it for the many states that have no ISO code.
		if ($place['countryId'] && is_array($extras) && !empty($extras['state_id'])) {
			$db->setQuery("SELECT `id` FROM `#__cbx_states` WHERE `id` = ".(int) $extras['state_id']." AND `country_id` = ".$place['countryId']);
			$chosen = (int) $db->loadResult();
			$place['stateId'] = $chosen ? $chosen : $place['stateId'];
		}

		if ($place['stateId'] && is_array($extras) && !empty($extras['county_id'])) {
			$db->setQuery("SELECT `id`, `county_name` FROM `#__cbx_counties` WHERE `id` = ".(int) $extras['county_id']." AND `state_id` = ".$place['stateId']);
			$county = $db->loadObject();

			if ($county) {
				$place['countyId'] = (int) $county->id;
				$place['countyName'] = (string) $county->county_name;
			}
		}

		if ($place['countyId'] && is_array($extras) && !empty($extras['city_id'])) {
			$db->setPreparedQuery("SELECT `id` FROM `#__cbx_cities` WHERE `id` = :city AND `county_id` = :county", array('city' => (int) $extras['city_id'], 'county' => $place['countyId']));
			$place['cityId'] = (int) $db->loadResult();
		}

		return $place;
	}

	/**
	 * What the storefront's address forms (the customer area's address book, the partner area's
	 * customer form) offer below the country - the same country, state, county and city selects as
	 * the shop's customer form, from the store's geography lists.
	 *
	 * The county select is there unless Customer Fields switches the county off for the customer's own
	 * account (County, "Show in profile"); the city list comes with it, where the store keeps cities,
	 * unless the city is switched off the same way. Whether a level shows for a given place - a
	 * country without states, a state without counties - the form decides as the customer chooses.
	 *
	 * The fields post address_postal_code, address_city, address_country_id, address_state_id,
	 * address_county_id and address_city_id; resolveAddressPlace() turns the ids into what the
	 * address keeps. Markup: the part address_place.php of the view commerce2partner - a store's own copy in
	 * data/customization/templates/commerce2partner/ is used instead (KenedoView::findPartPath()).
	 *
	 * Postal code, state and county show and are marked as needed as Customer fields' "Account"
	 * column says (getAccountFieldModes()); city and country are always there.
	 *
	 * @param array    $place      As getAddressFormPlace() answers
	 * @param string   $postalCode
	 * @param string   $city       The city as typed (or as the list named it)
	 * @param string[] $modes      postal_code, city, country_code, state, county => hidden | optional | required
	 * @return string HTML - grid cells of a .c2p-grid
	 */
	public static function renderAddressPlaceFields(array $place, $postalCode, $city, array $modes) {
		$modes += array('postal_code' => 'optional', 'city' => 'optional', 'country_code' => 'optional', 'state' => 'optional', 'county' => 'optional');
		ob_start();
		include KenedoView::findPartPath('com_configbox', 'commerce2partner', 'address_place');
		return ob_get_clean();
	}

	/**
	 * The tab row of the partner area and the customer area: a link per tab, the current one marked,
	 * a number waiting next to a tab's name. Fits any width - the tabs that do not fit go into a "More"
	 * menu, and on a phone one button names the current tab and opens the list of all
	 * (configbox/storefrontarea::initTabsEach); without script the row scrolls sideways.
	 * Markup: the part tabs.php of the view commerce2partner - a store's own copy in
	 * data/customization/templates/commerce2partner/ is used instead (KenedoView::findPartPath()).
	 *
	 * @param string[] $tabs   key => label, in order
	 * @param string[] $urls   key => URL (already routed)
	 * @param string   $active the current tab's key
	 * @param int[]    $counts key => number waiting on that tab (0 or left out: none)
	 * @param string   $label  the navigation's name for a screen reader (the area's title)
	 * @return string HTML
	 */
	public static function renderAreaTabs(array $tabs, array $urls, $active, array $counts, $label) {
		static $instance = 0;
		$instance++;
		$id = 'c2p-tabs-'.$instance;
		ob_start();
		include KenedoView::findPartPath('com_configbox', 'commerce2partner', 'tabs');
		return ob_get_clean();
	}

	/**
	 * What a quote's status is called on the storefront (its page, the lists of both areas) - in the
	 * words of who buys. The back office keeps its own names (ConfigboxCommerceEnums::quoteStatus()).
	 * Only the store declines a quote (Commerce2QuoteService::decline()); a colleague who declines an
	 * order's approval leaves the quote open.
	 *
	 * @return string[] status => name; `draft` and `sent` as if they could be accepted (see getQuoteState())
	 */
	public static function getQuoteStatusNames() {

		$names = ConfigboxCommerceEnums::quoteStatus();

		$names['draft'] = KText::_('COMMERCE2_QUOTE_STATE_READY', 'Ready to accept');
		$names['sent'] = $names['draft'];
		$names['converted'] = KText::_('COMMERCE2_QUOTE_STATE_ORDERED', 'Ordered');
		$names['declined'] = KText::_('COMMERCE2_QUOTE_STATE_DECLINED', 'Declined by us');

		return $names;
	}

	/**
	 * Where a quote stands for the person looking at it: the name of its status and how its badge looks.
	 * A quote that is neither ordered nor over is "Ready to accept" only where this person can accept it
	 * now; otherwise it is "Open" - it waits for an approval, it is above what this person may order
	 * alone, the company gets quotes only, or it is a sales partner's own draft, which still takes items.
	 *
	 * @param object $quote   A quote's row
	 * @param int    $partyId The person looking at it
	 * @return array{label: string, badge: string} badge: the cb-badge's extra class (storefront.css) -
	 *               filled for one that can be accepted, quiet for one that is over, '' outlined
	 */
	public static function getQuoteState($quote, $partyId) {

		$status = (string) $quote->status;
		$names = self::getQuoteStatusNames();
		$label = isset($names[$status]) ? $names[$status] : $status;

		if (!in_array($status, array('draft', 'sent'), true)) {
			return array('label' => $label, 'badge' => in_array($status, array('declined', 'expired', 'converted'), true) ? 'cb-badge-quiet' : '');
		}

		$partner = ($status === 'draft' && !empty($quote->sales_partner_id)) ? ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId) : null;
		$isOwnDraft = ($partner && (int) $partner->id === (int) $quote->sales_partner_id);

		$isReady = !$isOwnDraft
			&& !self::waitsForApproval($quote)
			&& Commerce2QuoteService::getAcceptBlocker($quote) === ''
			&& ConfigboxCommerce2Partner::mayPlaceOrders($partyId)
			&& ConfigboxCommerce2Mandate::getExcess($partyId, (float) $quote->total_net) === null;

		return $isReady
			? array('label' => $label, 'badge' => 'cb-badge-strong')
			: array('label' => KText::_('COMMERCE2_QUOTE_STATE_OPEN', 'Open'), 'badge' => '');
	}

	/**
	 * The statuses a list of quotes can be narrowed to. One entry stands for every quote that is neither
	 * ordered nor over: whether one of them reads "Ready to accept" or "Open" depends on who looks at it
	 * (getQuoteState()), and "Open" is true for all of them.
	 *
	 * @return string[] status => name, `draft` for `draft` and `sent` (see getQuoteStatusSql())
	 */
	public static function getQuoteStatusFilter() {

		$names = self::getQuoteStatusNames();
		$names['draft'] = KText::_('COMMERCE2_QUOTE_STATE_OPEN', 'Open');
		unset($names['sent']);

		return $names;
	}

	/**
	 * @param string $status The status a list is narrowed to (a key of getQuoteStatusFilter(), or `sent`)
	 * @param string $alias  The quote table's alias, with its dot
	 * @return string '' or ' AND …'
	 */
	public static function getQuoteStatusSql($status, $alias) {

		if (in_array($status, array('draft', 'sent'), true)) {
			return " AND ".$alias."`status` IN ('draft', 'sent')";
		}

		return isset(self::getQuoteStatusFilter()[$status]) ? " AND ".$alias."`status` = '".KenedoPlatform::getDb()->getEscaped($status)."'" : '';
	}

	/**
	 * The badge of an order's status: filled while the store works on it, quiet once it is over.
	 *
	 * @param string $status
	 * @return string The badge's extra class (storefront.css), '' for the outlined one
	 */
	public static function getOrderBadgeClass($status) {

		if (in_array($status, array('confirmed', 'partly_shipped', 'shipped'), true)) {
			return 'cb-badge-strong';
		}

		return in_array($status, array('completed', 'cancelled'), true) ? 'cb-badge-quiet' : '';
	}

	/**
	 * The checkout a quote in a list offers: "Accept and check out", or "Continue to checkout" once its checkout was
	 * started, with the days left to order it - only for a quote this person may accept now (not ordered, prices
	 * released, not expired, no approval pending, the person may order; where the host runs checkout, none).
	 *
	 * @param object $quote   A quote's row
	 * @param int    $partyId The reader
	 * @return array|null {url, label, daysLeft} or null
	 */
	public static function getQuoteCheckout($quote, $partyId) {

		if (ConfigboxCommerce2Settings::hostOwnsCheckout() || !empty($quote->converted_order_id)) {
			return null;
		}
		if (isset($quote->approval_status) && (string) $quote->approval_status === ConfigboxCommerce2Mandate::APPROVAL_PENDING) {
			return null;
		}
		if (Commerce2QuoteService::getAcceptBlocker($quote) !== '' || !ConfigboxCommerce2Partner::mayPlaceOrders((int) $partyId)) {
			return null;
		}

		return array(
			'url'      => KLink::getRoute(Commerce2QuoteService::checkoutLink((int) $quote->id), false),
			'label'    => Commerce2QuoteService::checkoutStarted((int) $quote->id)
				? KText::_('COMMERCE2_QUOTE_CONTINUE_CHECKOUT', 'Continue to checkout')
				: KText::_('COMMERCE2_QUOTE_ACCEPT_CHECK_OUT', 'Accept and check out'),
			'daysLeft' => Commerce2QuoteService::daysLeftText($quote),
		);
	}

	/**
	 * Until when a quote in a list can be accepted - said only where that counts: a quote that is
	 * ordered, declined, sent back or not priced yet has no date to keep in mind.
	 *
	 * @param object $quote A quote's row
	 * @return string The date, '—' without one
	 */
	public static function getValidUntilText($quote) {

		$date = in_array($quote->status, array('draft', 'sent', 'expired'), true) ? Commerce2QuoteService::validUntilDate($quote) : '';

		return ($date !== '') ? KenedoTimeHelper::getFormattedOnly($date, 'date') : '—';
	}

	/**
	 * Whether somebody accepted the quote and its order waits for an approval - of the buyer's company,
	 * or of the store (an AI agent's order). Its status is still the open quote's, so whoever shows the
	 * status says this beside it.
	 *
	 * @param object $quote A quote's row
	 * @return bool
	 */
	public static function waitsForApproval($quote) {

		return $quote->status !== 'converted'
			&& ($quote->approval_status === ConfigboxCommerce2Mandate::APPROVAL_PENDING
				|| $quote->store_approval_status === ConfigboxAgentAccess::STORE_PENDING);
	}

	/**
	 * The customer field (Settings → Customer fields) each field of the storefront's own customer and
	 * address forms follows - the partner area's customer form and the customer area's address book.
	 * They follow its "Account" column: the customer's own record, the same column that already said
	 * whether those forms offer a county and a city list (getAddressFormPlace()).
	 */
	const ACCOUNT_FIELD_SETTINGS = array(
		'email'        => 'billing_email',
		'phone'        => 'billing_phone',
		'tax_id'       => 'vat_number',
		'organization' => 'billing_company_name',
		'line1'        => 'billing_address_line_1',
		'line2'        => 'billing_address_line_2',
		'postal_code'  => 'billing_postal_code',
		'city'         => 'billing_city',
		'country_code' => 'billing_country_id',
		'state'        => 'billing_state_id',
		'county'       => 'billing_county_id',
	);

	/**
	 * Which fields of the storefront's customer and address forms show, and which must be filled in -
	 * as the store set them in Customer fields, "Account" column. One answer for the form (marks,
	 * `required`, which fields are there) and for the server's check (getAccountFieldIssues()).
	 *
	 * @return string[] field => hidden | optional | required (the keys of ACCOUNT_FIELD_SETTINGS)
	 */
	public static function getAccountFieldModes() {

		$definitions = ConfigboxUserHelper::getUserFields();
		$modes = array();

		foreach (self::ACCOUNT_FIELD_SETTINGS as $field => $setting) {
			if (!isset($definitions[$setting])) {
				$modes[$field] = 'optional';
			}
			elseif (empty($definitions[$setting]->show_profile)) {
				$modes[$field] = 'hidden';
			}
			else {
				$modes[$field] = !empty($definitions[$setting]->require_profile) ? 'required' : 'optional';
			}
		}

		return $modes;
	}

	/**
	 * What is missing from a customer or address form by the store's customer fields - each problem
	 * named by its field, like the services name theirs (saveCustomerForAgent, saveAddressForParty).
	 * A state is only asked for where the country has states, a county where the state has counties.
	 *
	 * @param array    $values field => value, the fields of ACCOUNT_FIELD_SETTINGS the form sent (state
	 *                         and county as the ids of the store's lists, country_code as the country's id
	 *                         or code)
	 * @param string[] $modes  As getAccountFieldModes() answers, possibly narrowed by the caller
	 * @param int      $countryId
	 * @param int      $stateId
	 * @return array[] field, label, message - empty when nothing is missing
	 */
	public static function getAccountFieldIssues(array $values, array $modes, $countryId = 0, $stateId = 0) {

		$issues = array();
		$labels = array(
			'email' => 'Email', 'phone' => 'Phone', 'tax_id' => 'VAT ID', 'organization' => 'Company',
			'line1' => 'Street', 'line2' => 'Address line 2', 'postal_code' => 'Postal code', 'city' => 'City',
			'country_code' => 'Country', 'state' => 'State', 'county' => 'County',
		);

		foreach ($modes as $field => $mode) {

			if ($mode !== 'required' || !array_key_exists($field, $values)) {
				continue;
			}

			if (trim((string) $values[$field]) !== '' && (string) $values[$field] !== '0') {
				continue;
			}

			// A level the store keeps no list for cannot be chosen, so it cannot be missing.
			if ($field === 'state' && (!$countryId || !ConfigboxCountryHelper::getStateList((int) $countryId))) {
				continue;
			}
			if ($field === 'county' && (!$stateId || !ConfigboxCountryHelper::getCountyList((int) $stateId))) {
				continue;
			}

			$issues[] = array(
				'field'   => $field,
				'label'   => isset($labels[$field]) ? $labels[$field] : $field,
				'message' => KText::_('COMMERCE2_FIELD_ISSUE_REQUIRED', 'Fill in this field.'),
			);
		}

		return $issues;
	}

	/**
	 * Which of the address form's place fields show, and what they hold, for one place.
	 *
	 * @see renderAddressPlaceFields()
	 * @param array $place As getAddressPlace() answers (countryId, stateId, countyId, cityId)
	 * @return array the place, plus showCounty, useCityLists, hasStates, hasCounties, hasCities
	 */
	public static function getAddressFormPlace(array $place) {

		$place += array('countryId' => 0, 'stateId' => 0, 'countyId' => 0, 'cityId' => 0);

		$fields = ConfigboxUserHelper::getUserFields();
		$shown = function ($fieldName) use ($fields) {
			return isset($fields[$fieldName]) ? !empty($fields[$fieldName]->show_profile) : true;
		};

		// A county is chosen from the state's list: no state field, no county field.
		$place['showCounty'] = (ConfigboxAddressPlace::getCountyMode() !== 'hidden') && $shown('billing_state_id');
		// The city list takes the place of the typed city - only where the store shows the county by its own choice. Where
		// it is there for the tax rates alone, the list may hold just the cities with a rate of their own.
		$place['useCityLists'] = $place['showCounty'] && $shown('billing_county_id') && $shown('billing_city') && ConfigboxCountryHelper::systemUsesCities();

		$place['hasStates'] = ($place['countryId'] && ConfigboxCountryHelper::getStateList($place['countryId'])) ? true : false;
		$place['hasCounties'] = ($place['showCounty'] && $place['stateId'] && ConfigboxCountryHelper::getCountyList($place['stateId'])) ? true : false;
		$place['hasCities'] = ($place['useCityLists'] && $place['countyId'] && ConfigboxCountryHelper::getCityList($place['countyId'])) ? true : false;

		if (!$place['showCounty']) {
			$place['countyId'] = 0;
		}
		if (!$place['hasCities']) {
			$place['cityId'] = 0;
		}

		return $place;
	}

	/**
	 * What an address form's country, state and county selects chose, as the address keeps it.
	 * A state that is not of the country, or a county that is not of the state, is dropped.
	 *
	 * @param int $countryId
	 * @param int $stateId
	 * @param int $countyId
	 * A city chosen from the county's list (the form's city select) gives the address its city name,
	 * and the address remembers which one it was.
	 *
	 * @param int $cityId A city of the county's list, 0 where the city was typed
	 * @return array country_code, subdivision_code ('' for a state without an ISO code), state_id,
	 *               county_id, city_id - and city, the chosen city's name, only where one was chosen
	 */
	public static function resolveAddressPlace($countryId, $stateId, $countyId, $cityId = 0) {

		$out = array('country_code' => (string) ConfigboxCommerce2Company::getCountryCodeForId((int) $countryId), 'subdivision_code' => '', 'state_id' => 0, 'county_id' => 0, 'city_id' => 0);

		if ($out['country_code'] === '' || !$stateId) {
			return $out;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `iso_code` FROM `#__cbx_states` WHERE `id` = ".(int) $stateId." AND `country_id` = ".(int) $countryId);
		$state = $db->loadObject();

		if (!$state) {
			return $out;
		}

		$out['state_id'] = (int) $state->id;
		$out['subdivision_code'] = strtoupper(trim((string) $state->iso_code));

		if ($countyId) {
			$db->setQuery("SELECT `id` FROM `#__cbx_counties` WHERE `id` = ".(int) $countyId." AND `state_id` = ".(int) $stateId);
			$out['county_id'] = (int) $db->loadResult();
		}

		if ($cityId && $out['county_id']) {
			$db->setPreparedQuery("SELECT `id`, `city_name` FROM `#__cbx_cities` WHERE `id` = :city AND `county_id` = :county", array('city' => (int) $cityId, 'county' => $out['county_id']));
			$city = $db->loadObject();

			if ($city) {
				$out['city_id'] = (int) $city->id;
				$out['city'] = (string) $city->city_name;
			}
		}

		return $out;
	}

	// ================================================================================================
	// Quotes
	// ================================================================================================

	/**
	 * What requestQuote() would refuse whatever else the call says: a customer who may not ask for quotes, a
	 * customer or an address that is not theirs. Only reads, so it can run before the agent is asked for
	 * feedback (ConfigboxStorefrontMcpHelper). requestQuote() checks all of it again.
	 *
	 * @param int   $cbUserId
	 * @param array $args The quote request's arguments
	 * @throws KenedoValidationException with the same words as the request itself
	 */
	public static function checkQuoteRequest($cbUserId, array $args) {

		$partyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser((int) $cbUserId);

		// No account: run() says so
		if ($partyId === 0) {
			return;
		}

		$quoteBlocker = self::$quoteIsStep ? '' : ConfigboxCommerce2DirectOrder::getQuoteRequestBlocker((int) $cbUserId);

		if ($quoteBlocker !== '') {
			throw new KenedoValidationException($quoteBlocker);
		}

		$customerId = self::resolveCustomer($partyId, $args);

		foreach (array('billing_address_id', 'shipping_address_id') as $argName) {
			if (!empty($args[$argName])) {
				Commerce2QuoteService::usableAddressId((int) $args[$argName], $partyId, $customerId);
			}
		}
	}

	/**
	 * @param int   $partyId
	 * @param int   $cbUserId
	 * @param array $args
	 * @return array
	 */
	protected static function requestQuote($partyId, $cbUserId, array $args) {

		// The customer group's "Enable Quotation Request" holds for an assistant as in the shop.
		$quoteBlocker = self::$quoteIsStep ? '' : ConfigboxCommerce2DirectOrder::getQuoteRequestBlocker((int) $cbUserId);
		if ($quoteBlocker !== '') {
			throw new KenedoValidationException($quoteBlocker);
		}

		$customerId = self::resolveCustomer($partyId, $args);

		// Where the shop keeps its own cart (Magento), an assistant has no ConfigBox cart to fill
		// (add_to_cart is withheld): it quotes the configuration it worked on, directly.
		$positionIds = null;

		if (self::getHostFacts()['ownsCart']) {
			$position = self::resolveQuotablePosition($cbUserId, $args);
			$cartId = (int) $position->cart_id;
			$positionIds = array((int) $position->id);
		}
		else {
			$cartId = self::resolveCartId($cbUserId, $args);
		}

		$quoteId = Commerce2QuoteService::createFromCart(array(
			'positionIds'       => $positionIds,
			'cartId'            => $cartId,
			'authorPartyId'     => $partyId,
			'customerPartyId'   => $customerId,
			'billingAddressId'  => self::addressOrDefault($args, 'billing_address_id', $customerId, $partyId),
			'shippingAddressId' => self::addressOrDefault($args, 'shipping_address_id', $customerId, $partyId),
			'customerReference' => isset($args['customer_reference']) ? $args['customer_reference'] : null,
			'buyerNote'         => isset($args['note']) ? $args['note'] : null,
			'costCenter'        => isset($args['cost_center']) ? $args['cost_center'] : null,
			'cbUserId'          => $cbUserId,
		));

		ConfigboxAgentAccess::stamp('#__cbx_quote', $quoteId);

		$freshCartId = self::startFreshCart($cbUserId, $cartId);

		$quote = self::projectQuoteForBuyer($quoteId);

		// Which cart is which from here on - an assistant that goes on working needs to know.
		$quote['quotedCartId'] = $cartId;
		$quote['currentCartId'] = $freshCartId;
		$quote['cartNote'] = 'Cart '.$cartId.' was used up by this quote and is closed: its lines cannot be changed, and it cannot be quoted again. '
			.'The customer\'s current cart is now '.$freshCartId.' (empty; a configuration that was still in progress moved there). To change this quote: cbx_shop_revise_quote.';

		$quote['next'] = $quote['pricesReleased']
			? 'The quote is priced. The customer can accept it in the shop (`url`), or - when they tell you to buy and this connection may order - cbx_shop_accept_quote.'
			: 'The store has the request and will release the prices. Until then there are none: check back with cbx_shop_get_quote, and do not estimate them.';

		return $quote;
	}

	/**
	 * The configuration a quote is made of where the host owns the cart: the one named (cart_position_id),
	 * else the newest of the customer's current cart. It must be the customer's, complete, and not part of a
	 * document already; it gets the quantity named (args quantity), and is marked finished, as add_to_cart marks what it adds.
	 *
	 * @param int   $cbUserId
	 * @param array $args
	 * @return object The cart position row
	 * @throws KenedoValidationException
	 */
	protected static function resolveQuotablePosition($cbUserId, array $args) {

		$db = KenedoPlatform::getDb();

		if (!empty($args['cart_position_id'])) {
			$db->setPreparedQuery("SELECT p.* FROM `#__cbx_cart_positions` p JOIN `#__cbx_carts` c ON c.`id` = p.`cart_id`
				WHERE p.`id` = ? AND c.`user_id` = ?", array((int) $args['cart_position_id'], (int) $cbUserId));
		}
		else {
			$db->setPreparedQuery("SELECT p.* FROM `#__cbx_cart_positions` p WHERE p.`cart_id` = ? ORDER BY p.`id` DESC LIMIT 1", array(self::getOpenCartId($cbUserId)));
		}

		$position = $db->loadObject();

		if (!$position) {
			throw new KenedoValidationException(!empty($args['cart_position_id'])
				? 'There is no configuration '.(int) $args['cart_position_id'].' for this customer.'
				: 'There is no configuration to quote. Start one with cbx_shop_start_configuration and answer its questions first.');
		}

		$closure = Commerce2FreezeService::getCartClosure((int) $position->cart_id);

		if ($closure) {
			$closure['cartId'] = (int) $position->cart_id;
			throw new KenedoValidationException(ConfigboxStorefrontMcpHelper::describeClosedCart($closure, 'Configuration '.(int) $position->id.' cannot be quoted again: its cart'));
		}

		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
		$positionModel->setId((int) $position->id, false);
		$missing = $positionModel->getMissingSelections();

		if (!empty($missing)) {
			$titles = array();
			foreach ($missing as $element) {
				$titles[] = KText::_($element['title']);
			}
			throw new KenedoValidationException('Configuration '.(int) $position->id.' is not complete. Answer these first (cbx_shop_set_selection): '.implode(', ', $titles).'.');
		}

		// How many (quantity): through the cart's own quantity change - its limits, and a quantity question's engine path - while
		// the configuration is still being prepared (a finished one's quantity is the shop's cart's)
		if (!empty($args['quantity']) && (int) $args['quantity'] !== (int) $position->quantity) {
			ConfigboxStorefrontMcpHelper::run('cbx_shop_set_cart_quantity', array('cart_position_id' => (int) $position->id, 'quantity' => (int) $args['quantity']));
			// The change read the cart while this configuration was unfinished: the quote must not take that memo
			KenedoModel::getModel('ConfigboxModelCart')->forgetMemoizedData();
		}

		$db->setPreparedQuery("UPDATE `#__cbx_cart_positions` SET `finished` = 1 WHERE `id` = ?", array((int) $position->id));
		$db->query();

		return $position;
	}

	/**
	 * An address id the caller named, or the party's default when it named none.
	 *
	 * @param array  $args
	 * @param string $argName       billing_address_id | shipping_address_id
	 * @param int    $ownerPartyId  the customer
	 * @param int    $authorPartyId who makes the document
	 * @return int|null
	 */
	protected static function addressOrDefault(array $args, $argName, $ownerPartyId, $authorPartyId) {

		if (!empty($args[$argName])) {
			return (int) $args[$argName];
		}

		// The same choice the tax shown before checkout is worked out for - with the first saved address
		// where no default is set (the default one was removed), so the quote has the address its tax is for.
		list($billingId, $shippingId) = Commerce2FreezeService::defaultAddressIds((int) $ownerPartyId, (int) $authorPartyId);
		$id = ($argName === 'billing_address_id') ? $billingId : $shippingId;

		return $id ? $id : null;
	}

	/**
	 * @param int    $partyId
	 * @param string $status
	 * @return array
	 */
	protected static function listQuotes($partyId, $status, array $args = array()) {

		// Quotes past their validity say `expired` (the status filter included).
		Commerce2QuoteService::markExpiredQuotes();

		$db = KenedoPlatform::getDb();

		$where = Commerce2QuoteService::visibilityCondition($partyId, 'q.', 'quote');

		if ($status !== '' && ConfigboxCommerceEnums::isValid('quoteStatus', $status)) {
			$where .= " AND q.`status` = '".$db->getEscaped($status)."'";
		}

		$db->setQuery("SELECT q.*, c.`display_name` AS `customer_name`
			FROM `#__cbx_quote` AS q
			LEFT JOIN `#__cbx_party` AS c ON c.`id` = q.`customer_party_id`
			WHERE ".$where."
			ORDER BY q.`created_at` DESC, q.`id` DESC
			LIMIT ".self::pageOffset($args).", ".self::pageLimit($args));
		$rows = $db->loadObjectList();

		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_quote` AS q WHERE ".$where);
		$total = (int) $db->loadResult();

		$quotes = array();

		foreach ($rows ? $rows : array() as $row) {

			$released = Commerce2QuoteService::pricesAreReleased($row);

			$quote = array(
				'quoteId'           => (int) $row->id,
				'quoteNumber'       => (string) $row->quote_number,
				'status'            => (string) $row->status,
				'pricesReleased'    => $released,
				'acceptable'        => (Commerce2QuoteService::getAcceptBlocker($row) === ''),
				'expired'           => Commerce2QuoteService::isExpired($row),
				'validUntil'        => (!empty($row->valid_until) && substr((string) $row->valid_until, 0, 4) !== '0000') ? substr((string) $row->valid_until, 0, 10) : null,
				'createdAt'         => $row->created_at,
				'updatedAt'         => $row->updated_at,
				'approvalRequestedAt' => ((string) $row->approval_status === ConfigboxCommerce2Mandate::APPROVAL_PENDING) ? $row->approval_requested_at : null,
				'customer'          => array('partyId' => (int) $row->customer_party_id, 'name' => (string) $row->customer_name),
				'customerReference' => ($row->customer_reference !== null) ? (string) $row->customer_reference : null,
				'orderId'           => !empty($row->converted_order_id) ? (int) $row->converted_order_id : null,
			);

			// The price gate, again: nothing for a request that is still waiting.
			if ($released) {
				$quote['totalNet'] = Commerce2QuoteService::decimal($row->total_net);
				$quote['totalGross'] = Commerce2QuoteService::decimal($row->total_gross);
				$quote['currency'] = (string) $row->currency;

				if (self::isOwnPartnerDocument($partyId, $row)) {
					$quote['earnings'] = Commerce2QuoteService::decimal((float) $row->commission_total + (float) $row->overage_total);
				}
			}

			$quotes[] = $quote;
		}

		return self::page('quotes', $quotes, $total, $args);
	}

	/**
	 * @param int $partyId
	 * @param int $quoteId
	 * @return array
	 * @throws Exception
	 */
	protected static function getQuote($partyId, $quoteId) {

		$row = KenedoModel::getModel('ConfigboxModelQuote')->getQuoteForParty($quoteId, $partyId);

		if (!$row) {
			throw new Exception('There is no quote with ID '.(int) $quoteId.' for this customer. List theirs with cbx_shop_list_quotes.');
		}

		$quote = self::projectQuoteForBuyer($quoteId);

		// The customer of a sales partner reads the partner's prices, not the store's price to the partner.
		if (ConfigboxLinePrices::viewerOf($row, (int) $partyId) === ConfigboxLinePrices::VIEWER_PARTNER_CUSTOMER) {
			$quote = ConfigboxLinePrices::atCustomerPrices($quote, 'quote');
		}

		// What the sales partner earns - for the partner that raised it, and only once there are prices.
		if (isset($quote['totals']) && self::isOwnPartnerDocument($partyId, $row)) {

			$earnings = Commerce2CommissionService::getEarnings('quote', $quoteId);

			foreach ($quote['lines'] as $index => $line) {
				if (isset($earnings['lines'][$line['lineId']])) {
					$quote['lines'][$index]['earnings'] = $earnings['lines'][$line['lineId']];
				}
			}

			unset($earnings['lines']);
			$quote['earnings'] = $earnings;
			$quote['customerDocumentUrl'] = self::documentUrl('quote', $quoteId, 'customer-pdf');
		}

		return $quote;
	}

	/**
	 * Whether a quote or order row is one the caller's own sales company raised - the only case in
	 * which what the partner earns is anybody's business.
	 *
	 * @param int    $partyId
	 * @param object $row A cbx_quote or cbx_order row.
	 * @return bool
	 */
	protected static function isOwnPartnerDocument($partyId, $row) {

		if (empty($row->sales_partner_id)) {
			return false;
		}

		$partner = ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId);

		return ($partner && (int) $partner->id === (int) $row->sales_partner_id);
	}

	/**
	 * The input schema of cbx_shop_apply_as_sales_partner: what the store asks about the person's company.
	 *
	 * @return array
	 */
	protected static function applicationSchema() {

		$properties = array();
		$required = array();

		try {

			foreach (ConfigboxCommerce2Partner::getApplicationFields(true) as $name => $field) {

				$properties[$name] = array('type' => 'string', 'description' => $field['label'].(($field['input'] === 'country') ? ' - two-letter ISO code, e.g. AT.' : '.'));

				if ($field['mode'] === 'required') {
					$required[] = $name;
				}
			}

		}
		catch (Exception $e) {
			// Commerce 2 is not installed here; the tool is not offered then anyway.
			$properties = array();
		}

		if (!$properties) {
			$properties = array('company_name' => array('type' => 'string', 'description' => 'The company\'s name.'));
			$required = array('company_name');
		}

		return array('type' => 'object', 'properties' => $properties, 'required' => $required);
	}

	/**
	 * The input schema of cbx_shop_request_company_account: the customer area's request form, the
	 * country as its ISO code instead of the store's list entry.
	 *
	 * @return array
	 */
	protected static function companyRequestSchema() {

		$properties = array();
		$required = array();

		try {

			foreach (ConfigboxCommerce2CustomerArea::getRequestFields() as $name => $field) {

				if ($field['input'] === 'state') {
					continue;
				}

				if ($field['input'] === 'country') {
					$name = 'country_code';
				}

				$properties[$name] = array('type' => 'string', 'description' => $field['label'].(($name === 'country_code') ? ' - two-letter ISO code, e.g. AT.' : '.'));

				if ($field['required']) {
					$required[] = $name;
				}
			}

		}
		catch (Exception $e) {
			$properties = array();
		}

		if (!$properties) {
			$properties = array('company_name' => array('type' => 'string', 'description' => 'The company\'s name.'));
			$required = array('company_name');
		}

		return array('type' => 'object', 'properties' => $properties, 'required' => $required);
	}

	/**
	 * cbx_shop_request_company_account - the same rules as the customer area's Company tab: on request,
	 * ConfigboxCommerce2CustomerArea::apply() (the request form's); open to everyone,
	 * ConfigboxCommerce2Mandate::createCompany() (the set-up form's).
	 *
	 * @param int   $partyId
	 * @param array $args
	 * @throws KenedoValidationException naming the fields that are missing or wrong
	 */
	protected static function requestCompanyAccount($partyId, array $args) {

		if (ConfigboxCommerce2CustomerArea::isEnabled() == false) {
			throw new KenedoValidationException('This store does not set up company accounts.');
		}

		if (ConfigboxCommerce2CustomerArea::isOnRequest() == false) {
			ConfigboxCommerce2Mandate::createCompany($partyId, isset($args['company_name']) ? (string) $args['company_name'] : '', isset($args['tax_id']) ? (string) $args['tax_id'] : '');
			return;
		}

		$fields = array();

		foreach (array_keys(ConfigboxCommerce2CustomerArea::getRequestFields()) as $name) {
			$fields[$name] = (isset($args[$name]) && is_scalar($args[$name])) ? (string) $args[$name] : '';
		}

		$code = isset($args['country_code']) ? strtoupper(trim((string) $args['country_code'])) : '';
		$fields['country_id'] = preg_match('/^[A-Z]{2}$/', $code) ? (string) (int) ConfigboxCountryHelper::getCountryIdByCountry2Code($code) : '';
		$fields['state_id'] = '';

		ConfigboxCommerce2CustomerArea::apply($partyId, $fields);
	}

	/**
	 * The buyer's projection of a quote plus where a person can open it.
	 *
	 * @param int $quoteId
	 * @return array
	 */
	protected static function projectQuoteForBuyer($quoteId) {

		$quote = Commerce2QuoteService::projectQuote($quoteId, true);

		$quote['url'] = self::documentUrl('quote', $quoteId);
		$quote['documentUrl'] = self::documentUrl('quote', $quoteId, 'pdf');

		// Where the shop runs checkout, its shipping is not in the quote: say so before anybody accepts.
		if (self::getHostFacts()['ownsCheckout']) {
			$quote['shippingNote'] = 'Shipping is not included: the shop adds its shipping charge to these totals when the quote is ordered.';
		}
		// Approved (by the company or the store) for a customer who pays first, or paid for once and not finished:
		// where it is ordered - the customer pays there, or cbx_shop_accept_quote with a payment method
		elseif (empty($quote['orderId']) && Commerce2QuoteService::checkoutStarted((int) $quoteId)) {
			$quote['checkoutUrl'] = self::absoluteUrl(Commerce2QuoteService::checkoutLink((int) $quoteId));
		}

		return $quote;
	}

	/**
	 * @param int   $partyId
	 * @param array $args
	 * @return array
	 */
	protected static function acceptQuote($partyId, array $args) {

		$quoteId = isset($args['quote_id']) ? (int) $args['quote_id'] : 0;

		$providerRow = self::resolvePaymentMethod($args);

		try {
			// The reference and cost centre by the rules of the quote page (and cbx_shop_set_quote_details):
			// a value that is too long is refused before anything is ordered. Empty keeps what is there,
			// as accepting always did.
			$quote = KenedoModel::getModel('ConfigboxModelQuote')->getQuoteForParty($quoteId, $partyId);
			if ($quote && empty($quote->converted_order_id)) {
				$reference = (isset($args['customer_reference']) && trim((string) $args['customer_reference']) !== '') ? (string) $args['customer_reference'] : null;
				$costCenter = (isset($args['cost_center']) && trim((string) $args['cost_center']) !== '') ? (string) $args['cost_center'] : null;
				Commerce2QuoteService::setBuyerDetails($quoteId, $partyId, $reference, $costCenter);
			}

			// The same rules as the shop's checkout of a quote: somebody who orders on account, or names a method that
			// does not pay online, gets the order now. Anybody else pays first - the order exists once the payment went
			// through: with a method that pays online the payment starts now (paymentUrl), without one the customer
			// completes the quote's checkout themselves (checkoutUrl). The quote stays open until then.
			// An agent platform's checkout (ACP, UCP - withCheckoutCart()) stays order-first: it pays the order it
			// gets with the platform's credential, or hands the customer over itself.
			$payFirst = !self::$checkoutCart && !ConfigboxCommerce2Settings::hostOwnsCheckout() && $quote && empty($quote->converted_order_id)
				&& !ConfigboxBuyingOptions::ordersOnAccount($partyId, null)
				&& (!$providerRow || ConfigboxCommerce2Provisional::paysOnline($providerRow));

			if ($payFirst) {
				return self::acceptPayingFirst($quoteId, $partyId, $providerRow);
			}

			$orderId = Commerce2QuoteService::accept($quoteId, $partyId);
		}
		catch (ConfigboxCommerce2ApprovalRequired $e) {
			return self::awaitingApproval($quoteId, $e);
		}
		catch (KenedoNotFoundException $e) {
			throw new Exception('There is no quote with ID '.$quoteId.' for this customer. List theirs with cbx_shop_list_quotes.');
		}
		catch (KenedoValidationException $e) {
			// An expired quote: say what to do instead - a copy, priced again.
			$row = KenedoModel::getModel('ConfigboxModelQuote')->getQuoteForParty($quoteId, $partyId);
			if ($row && Commerce2QuoteService::hasExpired($row) && !Commerce2QuoteService::acceptedBeforeExpiry($row)) {
				throw new KenedoValidationException($e->getMessage().' Next: cbx_shop_revise_quote with quote_id '.$quoteId.' puts its lines into the cart, then cbx_shop_request_quote asks for a new quote.');
			}
			throw $e;
		}

		// WHERE THE HOST RUNS CHECKOUT the quote does not become a ConfigBox order: it goes into the
		// host's cart, and the service answers with where the customer completes the purchase.
		if (is_array($orderId)) {

			$out = array(
				'ordered' => false,
				'quote'   => self::projectQuoteForBuyer($quoteId),
				'next'    => 'NOTHING IS ORDERED YET. The quote is in the shop\'s cart at its prices. Give the customer `checkoutUrl`: they complete the purchase there themselves.',
			);

			if (!empty($orderId['hostCheckoutUrl'])) {
				$out['checkoutUrl'] = self::absoluteUrl((string) $orderId['hostCheckoutUrl']);
			}

			if (isset($orderId['hostCartRef']) && (string) $orderId['hostCartRef'] !== '') {
				$out['cartRef'] = (string) $orderId['hostCartRef'];
			}

			return $out;
		}

		$order = self::projectOrder($orderId);
		$order['fromQuoteId'] = $quoteId;

		// A host order (Magento): the shop placed it with its own number and its offline payment method;
		// there is nothing for ConfigBox to collect.
		$hostRef = self::hostOrderRef($orderId);

		if ($hostRef !== '') {
			$order['shopOrderNumber'] = $hostRef;
			if (method_exists(KenedoPlatform::p(), 'getHostOrderAccount') && KenedoPlatform::p()->getHostOrderAccount()) {
				$order['shopAccount'] = KenedoPlatform::p()->getHostOrderAccount();
			}
			$order['payment'] = array(
				'state' => 'arranged_by_shop',
				'next'  => 'The shop placed order '.$hostRef.' with its own payment terms (no payment from you or the customer now). The shop adds its shipping charge to the quoted total; its order confirmation goes to the customer.',
			);
			return $order;
		}

		$order['payment'] = self::startPayment($orderId, $providerRow);

		return $order;
	}

	/**
	 * cbx_shop_accept_quote for a customer who pays before the order exists (acceptQuote()). The quote's checks run
	 * as for any acceptance - above the customer's order limit, or where the store looks at what an assistant orders,
	 * it waits for that approval as before. Then:
	 *  - a method that pays online was named: a copy of the quote waits for its payment
	 *    (Commerce2QuoteService::acceptForPayment()) and `payment.paymentUrl` is where the customer pays;
	 *  - none was named: `checkoutUrl`, the quote's checkout, where the customer chooses addresses and pays.
	 * Nothing is ordered yet either way (`ordered: false`); cbx_shop_get_quote shows `orderId` once it is.
	 *
	 * @param int         $quoteId
	 * @param int         $partyId
	 * @param object|null $providerRow A method that pays online, or null
	 * @return array
	 * @throws ConfigboxCommerce2ApprovalRequired|KenedoValidationException|KenedoNotFoundException
	 */
	protected static function acceptPayingFirst($quoteId, $partyId, $providerRow) {

		$checkoutUrl = self::absoluteUrl(Commerce2QuoteService::checkoutLink($quoteId));

		if (!$providerRow) {
			$decided = Commerce2QuoteService::prepareCheckout($quoteId, $partyId);
			if ($decided) {
				$order = self::projectOrder((int) $decided);
				$order['fromQuoteId'] = (int) $quoteId;
				$order['payment'] = self::startPayment((int) $decided, null);
				return $order;
			}
			return array(
				'ordered'         => false,
				'awaitingPayment' => true,
				'quote'           => self::projectQuoteForBuyer($quoteId),
				'checkoutUrl'     => $checkoutUrl,
				'next'            => 'NOTHING IS ORDERED YET. This customer pays before the order exists. Give the customer `checkoutUrl`: they choose the addresses and pay there themselves, and the order is placed once the payment went through. The quote stays open (at its prices, until its validity date) until then; cbx_shop_get_quote shows `orderId` once it is ordered.',
			);
		}

		$orderId = (int) Commerce2QuoteService::acceptForPayment($quoteId, $partyId);

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `awaiting_payment` FROM `#__cbx_order` WHERE `id` = ".$orderId);

		// An approver's own acceptance decided it: that made the order
		if ((int) $db->loadResult() !== 1) {
			$order = self::projectOrder($orderId);
			$order['fromQuoteId'] = (int) $quoteId;
			$order['payment'] = self::startPayment($orderId, $providerRow);
			return $order;
		}

		$payment = self::startPayment($orderId, $providerRow);
		if (isset($payment['state']) && $payment['state'] === 'failed') {
			$payment['next'] = 'The payment could not be started; nothing is ordered. Give the customer `checkoutUrl` to try again there.';
		}
		elseif (empty($payment['paymentUrl'])) {
			// A payment settled out of sight (the provider confirms it to the store): the payment page waits for it
			$payment['state'] = 'awaiting_customer';
			$payment['paymentUrl'] = self::absoluteUrl('index.php?option=com_configbox&controller=commerce2payment&task=bridge&order_id='.$orderId);
			$payment['next'] = 'Give the customer paymentUrl: the payment page shows how the payment stands and leads to the order once it went through.';
		}

		return array(
			'ordered'         => false,
			'awaitingPayment' => true,
			'quote'           => self::projectQuoteForBuyer($quoteId),
			'checkoutUrl'     => $checkoutUrl,
			'payment'         => $payment,
			'next'            => 'NOTHING IS ORDERED YET. This customer pays before the order exists: give them `payment.paymentUrl`. The order is placed once the payment went through; if they cancel, nothing is ordered and the quote stays open (`checkoutUrl` continues it). cbx_shop_get_quote shows `orderId` once it is ordered.',
		);
	}

	/**
	 * The host shop's order number of a ConfigBox order that mirrors a host order (Magento), else ''.
	 *
	 * While the mirror is being made (its order.created webhook goes out then) the number is not on it
	 * yet, only in the claim on its quote: pending:<time>:<number>.
	 *
	 * @param int $orderId
	 * @return string
	 */
	public static function hostOrderRef($orderId) {

		if (!ConfigboxCommerce2Settings::hostOwnsCheckout() || !ConfigboxUpdateHelper::tableFieldExists('#__cbx_order', 'host_order_ref')) {
			return '';
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COALESCE(NULLIF(o.`host_order_ref`, ''), q.`host_order_ref`, '') FROM `#__cbx_order` AS o LEFT JOIN `#__cbx_quote` AS q ON q.`id` = o.`origin_quote_id` WHERE o.`id` = ".(int) $orderId);

		return preg_replace('/^pending:\d+:/', '', (string) $db->loadResult());
	}

	/**
	 * What the host shop charges for orders it placed (Magento): its shipping comes on top of the ConfigBox
	 * order's totals. Only where the shop's total differs. Never for the customer of a sales partner - they
	 * read the partner's prices, the shop's total is not theirs.
	 *
	 * @param object[] $orders  #__cbx_order rows (id, total_gross, sales_partner_id)
	 * @param string[] $refs    Order id => the shop's order number
	 * @param int|null $partyId Who reads it; null: the store
	 * @return array[] Order id => shippingNet, shippingTitle, taxOnTop, grandTotal
	 */
	public static function hostOrderCharges(array $orders, array $refs, $partyId) {

		$refs = array_filter($refs, 'strlen');
		if (!$refs || !ConfigboxCommerce2Settings::hostOwnsCheckout()) {
			return array();
		}

		$byRef = KenedoPlatform::p()->getHostOrderChargesByRef(array_values($refs));
		$result = array();

		foreach ($orders as $order) {

			$ref = isset($refs[$order->id]) ? $refs[$order->id] : '';
			if ($ref === '' || !isset($byRef[$ref]) || ConfigboxLinePrices::viewerOf($order, $partyId) === ConfigboxLinePrices::VIEWER_PARTNER_CUSTOMER) {
				continue;
			}

			$charges = $byRef[$ref];
			$onTop = round($charges['grandTotal'] - (float) $order->total_gross, 2);
			if ($onTop != 0.0) {
				$charges['taxOnTop'] = round($onTop - $charges['shippingNet'], 2);
				$result[$order->id] = $charges;
			}
		}

		return $result;
	}

	/**
	 * The host shop's numbers of order rows that were read with all columns.
	 *
	 * @param object[] $orders
	 * @return string[] Order id => number; orders that are ConfigBox's own are left out
	 */
	public static function hostOrderRefsOf(array $orders) {

		$refs = array();
		if (ConfigboxCommerce2Settings::hostOwnsCheckout()) {
			foreach ($orders as $order) {
				if (!empty($order->host_order_ref)) {
					$refs[$order->id] = (string) $order->host_order_ref;
				}
			}
		}

		return $refs;
	}

	// ================================================================================================
	// Orders
	// ================================================================================================

	/**
	 * @param int   $partyId
	 * @param int   $cbUserId
	 * @param array $args
	 * @return array
	 */
	protected static function placeOrder($partyId, $cbUserId, array $args) {

		$customerId = self::resolveCustomer($partyId, $args);

		// An order is binding and priced by the calculation - so it is only there for somebody who may
		// see that price and whose quotes are not priced by hand. Everybody else asks for a quote.
		if (ConfigboxPermissionHelper::canSeePricing($cbUserId) == false || Commerce2QuoteService::resolvePricingMode($partyId, $cbUserId) !== 'auto') {
			throw new KenedoValidationException('This store names its prices on request for this customer, so there is no price to order at yet. Use cbx_shop_request_quote; once the store has released the prices the quote can be accepted.');
		}

		// The rest of what the shop's checkout asks (ConfigboxCommerce2DirectOrder::getBlocker()): the customer
		// group may check out. Whether a product in the cart hides its prices is asked once the cart is known.
		$orderBlocker = ConfigboxCommerce2DirectOrder::getBlocker(null, (int) $partyId, (int) $cbUserId);
		if ($orderBlocker !== '') {
			throw new KenedoValidationException($orderBlocker.' Use cbx_shop_request_quote.');
		}

		Commerce2QuoteService::assertMayActFor($partyId, $customerId);

		$customerBlocker = ConfigboxCommerce2DirectOrder::getCustomerBlocker((int) $partyId, (int) $customerId);
		if ($customerBlocker !== '') {
			throw new KenedoValidationException($customerBlocker.' Use cbx_shop_request_quote.');
		}

		$orderBlocker = ConfigboxCommerce2Partner::getOrderBlocker($partyId);

		if ($orderBlocker !== '') {
			throw new KenedoValidationException($orderBlocker.' Use cbx_shop_request_quote.');
		}

		// A cart named by its id is checked first: one that already became a quote or an order is
		// the thing to say, before an address is asked for.
		if (!empty($args['cart_id'])) {
			self::resolveCartId($cbUserId, $args);
		}

		$billingId = Commerce2QuoteService::usableAddressId(self::addressOrDefault($args, 'billing_address_id', $customerId, $partyId), $partyId, $customerId);

		if (!$billingId) {
			throw new KenedoValidationException('An order needs a billing address. Pass billing_address_id (cbx_shop_list_addresses), or add one with cbx_shop_save_address.');
		}

		$shippingId = Commerce2QuoteService::usableAddressId(self::addressOrDefault($args, 'shipping_address_id', $customerId, $partyId), $partyId, $customerId);

		$providerRow = self::resolvePaymentMethod($args);
		$cartId = self::resolveCartId($cbUserId, $args);

		if (ConfigboxCommerce2DirectOrder::positionsHidePrices($cartId)) {
			throw new KenedoValidationException(ConfigboxCommerce2DirectOrder::getPricesOnRequestSentence().' Use cbx_shop_request_quote.');
		}

		$issues = ConfigboxCheckoutIssues::getForCart($cartId);
		if ($issues) {
			$where = array_map(function($issue) { return 'question '.$issue['questionId'].' of cart line '.$issue['positionId']; }, $issues);
			throw new KenedoValidationException(ConfigboxCheckoutIssues::getSentence($issues).' (Outdated: '.implode(', ', $where).'.)');
		}

		// Somebody with a ceiling - their company's, or this connection's - orders through a quote: the
		// cart is frozen first, and accepting it either places the order or parks it for an approver.
		// One path decides both, so a direct order cannot slip past a limit a quote would have met.
		// The same path where the store holds what an assistant orders: the order waits as that quote.
		$mandate = ConfigboxCommerce2Mandate::getMandate($partyId, true);

		if ($mandate['perOrder'] !== null || $mandate['perMonth'] !== null || $mandate['connectionPerMonth'] !== null || ConfigboxAgentAccess::holdsAgentOrders()) {

			$quoteId = Commerce2QuoteService::createFromCart(array(
				'cartId'            => $cartId,
				'authorPartyId'     => $partyId,
				'customerPartyId'   => $customerId,
				'billingAddressId'  => $billingId,
				'shippingAddressId' => $shippingId ? $shippingId : $billingId,
				'customerReference' => isset($args['customer_reference']) ? $args['customer_reference'] : null,
				'buyerNote'         => isset($args['note']) ? $args['note'] : null,
				'costCenter'        => isset($args['cost_center']) ? $args['cost_center'] : null,
				'cbUserId'          => $cbUserId,
			));

			self::startFreshCart($cbUserId, $cartId);

			try {
				$orderId = Commerce2QuoteService::accept($quoteId, $partyId);
			}
			catch (ConfigboxCommerce2ApprovalRequired $e) {
				return self::awaitingApproval($quoteId, $e, $cartId);
			}

			$order = self::projectOrder($orderId);
			$order['payment'] = self::startPayment($orderId, $providerRow);

			return $order;
		}

		$spec = new stdClass();
		$spec->cartId = $cartId;
		$spec->targetType = 'order';
		$spec->authorPartyId = (int) $partyId;
		$spec->customerPartyId = (int) $customerId;
		$spec->createdByPartyId = (int) $partyId;
		$spec->billingAddressId = $billingId;
		$spec->shippingAddressId = $shippingId ? $shippingId : $billingId;
		$spec->source = 'native';
		$spec->customerReference = isset($args['customer_reference']) ? $args['customer_reference'] : null;
		$spec->buyerNote = isset($args['note']) ? $args['note'] : null;
		$spec->costCenter = isset($args['cost_center']) ? $args['cost_center'] : null;

		// Which assistant placed it - the back office shows it, and a monthly limit counts it: freeze() stamps the
		// order (ConfigboxAgentAccess::stamp()) before its order.created webhook reads it.
		$orderId = (int) Commerce2FreezeService::freeze($spec);

		$freshCartId = self::startFreshCart($cbUserId, $cartId);

		$order = self::projectOrder($orderId);
		$order['payment'] = self::startPayment($orderId, $providerRow);
		$order['orderedCartId'] = $cartId;
		$order['currentCartId'] = $freshCartId;

		return $order;
	}

	/**
	 * The payment method a caller named, checked BEFORE anything is created - a typo must not leave an
	 * order behind.
	 *
	 * @param array $args
	 * @return object|null The provider row; null when none was named.
	 * @throws KenedoValidationException
	 */
	protected static function resolvePaymentMethod(array $args) {

		if (empty($args['payment_method_id'])) {
			return null;
		}

		$row = KenedoModel::getModel('ConfigboxModelPaymentProvider')->getEnabledProvider((int) $args['payment_method_id']);

		if (!$row) {
			throw new KenedoValidationException('Payment method '.(int) $args['payment_method_id'].' is not available. The ones that are come with cbx_shop_get_account.');
		}

		return $row;
	}

	/**
	 * Starts the payment of a fresh order and says what happens next, in terms an assistant can pass on.
	 * An assistant never pays: where a payment needs a person, it gets the address to send them to.
	 *
	 * @param int         $orderId
	 * @param object|null $providerRow
	 * @return array
	 */
	protected static function startPayment($orderId, $providerRow) {

		if (!$providerRow) {
			return array(
				'state' => 'unpaid',
				'next'  => 'The order is placed and unpaid. No payment method was named, so the store arranges payment with the customer.',
			);
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_order` WHERE `id` = ".(int) $orderId);
		$order = $db->loadObject();

		$result = Commerce2PaymentService::startPayment($providerRow, $order, array(
			'returnUrl'  => self::paymentReturnUrl($orderId),
			'webhookUrl' => self::paymentWebhookUrl(),
			// The payment's cancel task: the ledger records the cancel, the customer lands on the order
			'cancelUrl'  => self::absoluteUrl(ConfigboxCommerce2Provisional::cancelLink($order)),
		));

		$out = array('method' => (string) $providerRow->title);

		switch ($result->action) {

			case Commerce2PaymentResult::ACTION_REDIRECT:
				$out['state'] = 'awaiting_customer';
				$out['paymentUrl'] = $result->redirectUrl;
				$out['next'] = 'Give the customer paymentUrl: they complete the payment there themselves.';
				break;

			case Commerce2PaymentResult::ACTION_EMBEDDED:
			case Commerce2PaymentResult::ACTION_ACTION_REQUIRED:
				$out['state'] = 'awaiting_customer';
				$out['paymentUrl'] = self::absoluteUrl('index.php?option=com_configbox&controller=commerce2payment&task=bridge&order_id='.(int) $orderId);
				$out['next'] = 'Give the customer paymentUrl: they sign in and complete the payment there themselves.';
				break;

			case Commerce2PaymentResult::ACTION_FAILED:
				$out['state'] = 'failed';
				$out['next'] = 'The order is placed, but the payment could not be started'.($result->message ? ' ('.$result->message.')' : '').'. The customer can find the order at its url; the store arranges payment.';
				break;

			case Commerce2PaymentResult::ACTION_COMPLETE:
				$out['state'] = 'complete';
				$out['next'] = 'Nothing more to do for the payment.';
				break;

			default:
				$out['state'] = 'instructions';
				$out['next'] = 'The payment instructions (for example bank details) are on the order page - give the customer its url.';
				break;
		}

		return $out;
	}

	/**
	 * @param int $partyId
	 * @return array
	 */
	protected static function listOrders($partyId, array $args = array()) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT o.*, c.`display_name` AS `customer_name`
			FROM `#__cbx_order` AS o
			LEFT JOIN `#__cbx_party` AS c ON c.`id` = o.`customer_party_id`
			WHERE ".Commerce2QuoteService::visibilityCondition($partyId, 'o.', 'order')."
			ORDER BY o.`created_at` DESC, o.`id` DESC
			LIMIT ".self::pageOffset($args).", ".self::pageLimit($args));
		$rows = $db->loadObjectList();

		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_order` AS o WHERE ".Commerce2QuoteService::visibilityCondition($partyId, 'o.', 'order'));
		$total = (int) $db->loadResult();

		$orders = array();

		foreach ($rows ? $rows : array() as $row) {
			$orders[] = array(
				'orderId'           => (int) $row->id,
				'orderNumber'       => (string) $row->order_number,
				'status'            => (string) $row->status,
				'paid'              => ((int) $row->paid === 1),
				'createdAt'         => $row->created_at,
				'updatedAt'         => $row->updated_at,
				'customer'          => array('partyId' => (int) $row->customer_party_id, 'name' => (string) $row->customer_name),
				'customerReference' => ($row->customer_reference !== null) ? (string) $row->customer_reference : null,
				'totalNet'          => Commerce2QuoteService::decimal($row->total_net),
				'totalGross'        => Commerce2QuoteService::decimal($row->total_gross),
				'currency'          => (string) $row->currency,
			);
		}

		return self::page('orders', $orders, $total, $args);
	}

	/**
	 * @param array $args
	 * @return int How many of a list to return: 20 unless asked, 100 at most.
	 */
	protected static function pageLimit(array $args) {
		return isset($args['limit']) ? max(1, min(100, (int) $args['limit'])) : 20;
	}

	/**
	 * @param array $args
	 * @return int
	 */
	protected static function pageOffset(array $args) {
		return isset($args['offset']) ? max(0, (int) $args['offset']) : 0;
	}

	/**
	 * One page of a list, with what tells a reader there is more.
	 *
	 * @param string $key   quotes, orders
	 * @param array  $items
	 * @param int    $total How many there are in all.
	 * @param array  $args
	 * @return array
	 */
	protected static function page($key, array $items, $total, array $args) {

		$out = array($key => $items, 'total' => (int) $total, 'returned' => count($items));

		$next = self::pageOffset($args) + count($items);

		if ($next < (int) $total) {
			$out['nextOffset'] = $next;
			$out['note'] = 'There are more: call again with offset '.$next.'. Newest first.';
		}

		return $out;
	}

	/**
	 * @param int $partyId
	 * @param int $orderId
	 * @return array
	 * @throws Exception
	 */
	protected static function getOrder($partyId, $orderId) {

		$row = KenedoModel::getModel('ConfigboxModelSalesOrder')->getOrderForParty($orderId, $partyId);

		if (!$row) {
			throw new Exception('There is no order with ID '.(int) $orderId.' for this customer. List theirs with cbx_shop_list_orders.');
		}

		// The customer of a sales partner reads the partner's prices (ConfigboxLinePrices).
		if (ConfigboxLinePrices::viewerOf($row, (int) $partyId) === ConfigboxLinePrices::VIEWER_PARTNER_CUSTOMER) {
			return ConfigboxLinePrices::atCustomerPrices(self::projectOrder($orderId), 'order');
		}

		return self::projectOrder($orderId);
	}

	/**
	 * An order as a program reads it. Money is decimal strings.
	 *
	 * @param int $orderId
	 * @return array
	 */
	public static function projectOrder($orderId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_order` WHERE `id` = ".(int) $orderId);
		$order = $db->loadObject();

		$agentLabel = ConfigboxAgentAccess::getAgentLabel($order);
		$storeApproval = ConfigboxAgentAccess::projectStoreApproval($order);

		return array(
			'orderId'           => (int) $order->id,
			'placedByAgent'     => ($agentLabel !== '') ? $agentLabel : null,
			'storeApproval'     => $storeApproval,
			'orderNumber'       => (string) $order->order_number,
			'status'            => (string) $order->status,
			'paid'              => ((int) $order->paid === 1),
			'paidOn'            => $order->paid_on,
			'createdAt'         => $order->created_at,
			'updatedAt'         => $order->updated_at,
			'currency'          => (string) $order->currency,
			'customerReference' => ($order->customer_reference !== null) ? (string) $order->customer_reference : null,
			'costCenter'        => (isset($order->cost_center) && $order->cost_center !== null) ? (string) $order->cost_center : null,
			'note'              => ($order->buyer_note !== null) ? (string) $order->buyer_note : null,
			'approvedBy'        => !empty($order->approved_by_party_id) ? Commerce2QuoteService::projectParty((int) $order->approved_by_party_id) : null,
			'placedBy'          => Commerce2QuoteService::projectParty((int) $order->author_party_id),
			'customer'          => Commerce2QuoteService::projectParty((int) $order->customer_party_id),
			'isForACustomer'    => ((int) $order->author_party_id !== (int) $order->customer_party_id || !empty($order->customer_undisclosed)),
			'customerUndisclosed' => !empty($order->customer_undisclosed),
			'billingAddress'    => ConfigboxAddressStoreFields::getPublicSnapshot($order->billing_address_snapshot),
			'shippingAddress'   => ConfigboxAddressStoreFields::getPublicSnapshot($order->shipping_address_snapshot),
			'fromQuoteId'       => !empty($order->origin_quote_id) ? (int) $order->origin_quote_id : null,
			'lines'             => Commerce2QuoteService::projectLines('#__cbx_order_line', 'order_id', '#__cbx_order_line_config', (int) $order->id, true),
			'totals'            => array(
				'net'      => Commerce2QuoteService::decimal($order->total_net),
				'tax'      => Commerce2QuoteService::decimal($order->total_tax),
				// The tax per rate, from the order's frozen rates - the rate goes wherever a tax amount is shown.
				'taxes'    => Commerce2QuoteService::getTaxesByRate('order', (int) $order->id),
				'gross'    => Commerce2QuoteService::decimal($order->total_gross),
				'discount' => Commerce2QuoteService::decimal($order->total_discount),
				// A discount on the whole order, per tax rate (ConfigboxDocumentDiscount) - empty without one.
				'discountByRate' => ConfigboxDocumentDiscount::getByRate('order', (int) $order->id),
			),
			'url'               => self::documentUrl('order', $order->id),
			'documentUrl'       => self::documentUrl('order', $order->id, 'pdf'),
		);
	}

	// ================================================================================================
	// The cart, idempotency, URLs
	// ================================================================================================

	/**
	 * The cart a document is made from: the one the caller named, or the customer's newest. It must be
	 * theirs and it must hold something finished.
	 *
	 * @param int   $cbUserId
	 * @param array $args
	 * @return int
	 * @throws KenedoValidationException
	 */
	protected static function resolveCartId($cbUserId, array $args) {

		$db = KenedoPlatform::getDb();

		if (!empty($args['cart_id'])) {
			$db->setPreparedQuery("SELECT `id` FROM `#__cbx_carts` WHERE `id` = ? AND `user_id` = ?", array((int) $args['cart_id'], (int) $cbUserId));
		}
		else {
			$db->setPreparedQuery("SELECT `id` FROM `#__cbx_carts` WHERE `user_id` = ? AND COALESCE(`cbx_closed_doc_type`, '') <> 'saved' ORDER BY `id` DESC LIMIT 1", array((int) $cbUserId));
		}

		$cartId = (int) $db->loadResult();

		if (!$cartId) {
			throw new KenedoValidationException(!empty($args['cart_id'])
				? 'There is no cart '.(int) $args['cart_id'].' for this customer.'
				: 'The cart is empty. Configure a product and add it with cbx_shop_add_to_cart first.');
		}

		// A cart is quoted or ordered ONCE. What it became is the thing to work with.
		$closure = Commerce2FreezeService::getCartClosure($cartId);

		if ($closure) {

			if (empty($args['cart_id'])) {
				// The newest cart is a closed one: the fresh cart could not be started back then.
				self::startFreshCart($cbUserId, $cartId);
				throw new KenedoValidationException('The cart is empty. Configure a product and add it with cbx_shop_add_to_cart first.');
			}

			$closure['cartId'] = $cartId;

			throw new KenedoValidationException(ConfigboxStorefrontMcpHelper::describeClosedCart($closure, 'Cart '.$cartId.' cannot be used again: it')
				.(($closure['type'] === 'quote') ? ' To buy what was quoted, accept the quote with cbx_shop_accept_quote. For a quote of something else, leave out cart_id: the customer\'s current cart is used.' : ''));
		}

		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_cart_positions` WHERE `cart_id` = ? AND `finished` = 1", array($cartId));

		if ((int) $db->loadResult() === 0) {
			throw new KenedoValidationException('The cart is empty. Configure a product and add it with cbx_shop_add_to_cart first.');
		}

		return $cartId;
	}

	/**
	 * Gives the customer a fresh cart, so the one that just became a document is not added to again.
	 *
	 * "The" cart of a token-bound caller is the customer's newest (see ConfigboxStorefrontMcpHelper::
	 * restoreCartContext()). Without this the next add_to_cart would land in the cart that is already a
	 * quote, and the quote after that would carry both.
	 *
	 * WHAT WAS STILL BEING CONFIGURED FOLLOWS THE CUSTOMER. A configuration that was not in the cart
	 * when the document was made is not part of it; left behind in the closed cart it could never be
	 * finished (the tools refuse a closed cart's lines). It moves to the fresh cart.
	 *
	 * @param int $cbUserId
	 * @param int $closedCartId The cart that just became a document; 0 when there is none.
	 * @return int The fresh cart's id; 0 when it could not be started.
	 */
	protected static function startFreshCart($cbUserId, $closedCartId = 0) {

		try {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("INSERT INTO `#__cbx_carts` SET `user_id` = ?, `created_time` = ?", array((int) $cbUserId, KenedoTimeHelper::getFormattedOnly('NOW', 'datetime')));
			$db->query();

			$freshCartId = (int) $db->insertid();

			if (!$freshCartId) {
				$freshCartId = self::getOpenCartId($cbUserId);
			}

			if ($freshCartId && $closedCartId && $freshCartId !== (int) $closedCartId) {
				$db->setPreparedQuery("UPDATE `#__cbx_cart_positions` SET `cart_id` = ? WHERE `cart_id` = ? AND `finished` = 0", array($freshCartId, (int) $closedCartId));
				$db->query();
			}

			return $freshCartId;
		}
		catch (Throwable $e) {
			KLog::log('Storefront commerce could not start a fresh cart for user '.(int) $cbUserId.': '.$e->getMessage(), 'error');
			return 0;
		}
	}

	/**
	 * The customer's current cart for a tool: their newest one, or a fresh one when the newest already
	 * became a quote or an order.
	 *
	 * @param int $cbUserId
	 * @return int 0 when the customer has no cart and none could be started
	 */
	public static function getOpenCartId($cbUserId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__cbx_carts` WHERE `user_id` = ? AND COALESCE(`cbx_closed_doc_type`, '') <> 'saved' ORDER BY `id` DESC LIMIT 1", array((int) $cbUserId));
		$cartId = (int) $db->loadResult();

		if ($cartId && !Commerce2FreezeService::getCartClosure($cartId)) {
			return $cartId;
		}

		return self::startFreshCart($cbUserId, $cartId);
	}

	/**
	 * Runs a document-creating operation once per idempotency key.
	 *
	 * The key is scoped to the customer, the CONNECTION and the tool, so two customers, two assistants
	 * of one customer, or two tools may pick the same string. The connection is the client, not the
	 * access token (ConfigboxApiTokenHelper::getConnectionKey()): an assistant that retries after its
	 * hourly token renewal is still the same caller and gets its first answer again.
	 *
	 * Keys recorded before the connection became part of the scope (customer + tool only) are still
	 * honoured for a day, so a retry that straddles the upgrade does not order twice. After that they
	 * are dead, and with them the old collision between two assistants of one customer.
	 *
	 * Without a key the operation simply runs.
	 *
	 * @param int      $cbUserId
	 * @param string   $tool
	 * @param array    $args
	 * @param callable $operation
	 * @return array
	 */
	protected static function idempotent($cbUserId, $tool, array $args, $operation) {

		$key = isset($args['idempotency_key']) ? trim((string) $args['idempotency_key']) : '';

		if ($key === '') {
			return $operation();
		}

		$connection = ConfigboxStorefrontMcpHelper::getConnectionKey();
		$legacyKey = hash('sha256', (int) $cbUserId.'|'.$tool.'|'.$key);
		$scopeKey = ($connection === '') ? $legacyKey : hash('sha256', (int) $cbUserId.'|'.$connection.'|'.$tool.'|'.$key);
		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("SELECT `result` FROM `#__cbx_idempotency_keys` WHERE `scope_key` = ?", array($scopeKey));
		$stored = $db->loadResult();

		if (!$stored && $scopeKey !== $legacyKey) {
			$db->setPreparedQuery(
				"SELECT `result` FROM `#__cbx_idempotency_keys` WHERE `scope_key` = ? AND `created_at` > ?",
				array($legacyKey, KenedoTimeHelper::getFormattedOnly(time() - self::LEGACY_IDEMPOTENCY_SECONDS, 'datetime'))
			);
			$stored = $db->loadResult();
		}

		if ($stored) {
			$result = json_decode($stored, true);
			if (is_array($result)) {
				$result['replayed'] = true;
				return $result;
			}
		}

		$result = $operation();

		try {
			$db->setPreparedQuery(
				"INSERT IGNORE INTO `#__cbx_idempotency_keys` (`scope_key`, `operation`, `result`, `created_at`) VALUES (?, ?, ?, ?)",
				array($scopeKey, substr($tool, 0, 60), json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), KenedoTimeHelper::getFormattedOnly('now', 'datetime'))
			);
			$db->query();
		}
		catch (Throwable $e) {
			KLog::log('Storefront commerce could not record idempotency key for '.$tool.': '.$e->getMessage(), 'error');
		}

		return $result;
	}

	/** @var int The party the running tool call acts as - whose links the answers carry. */
	protected static $callerPartyId = 0;

	/**
	 * Where the customer finds a quote or an order: a readable address inside their area of the shop
	 * (.../customer-area/quotes/12, .../partner-area/quotes/12/pdf), absolute, on the address the
	 * store is configured for. The person signs in there and sees the document; the address works
	 * for nobody else.
	 *
	 * @param string $type quote | order
	 * @param int    $id
	 * @param string $act  '' to show it, pdf for the document, customer-pdf for a partner's customer copy
	 * @return string
	 */
	protected static function documentUrl($type, $id, $act = '') {
		return self::absoluteUrl(ConfigboxCommerce2Partner::getDocumentLinkForParty($type, (int) $id, $act, self::$callerPartyId));
	}

	/**
	 * An internal URL, routed and absolute - it leaves this process and is opened by a person later.
	 *
	 * @param string $url
	 * @return string
	 */
	/**
	 * @param int $orderId
	 * @return string Where a PSP sends the buyer back to after paying the order (or confirming 3-D Secure)
	 */
	public static function paymentReturnUrl($orderId) {
		return self::absoluteUrl('index.php?option=com_configbox&controller=commerce2payment&task=handleReturn&order_id='.(int) $orderId);
	}

	/** @return string The shared webhook endpoint of the Commerce 2 payment providers, at the store's public address for payment messages where one is set */
	public static function paymentWebhookUrl() {
		return ConfigboxPaymentUrls::sharedWebhookUrl('commerce2payment', self::absoluteUrl('index.php?option=com_configbox&controller=commerce2payment&task=webhook&output_mode=view_only'));
	}

	/**
	 * How many rows a list shows: $pageSize, or what "Show more" asked for (show=50 ...). An address of the
	 * Newer/Older paging that came before (page=3) shows as many as that page reached.
	 *
	 * @param int $pageSize
	 * @return int
	 */
	public static function getShowCount($pageSize = 25) {
		$show = KRequest::getInt('show', 0);
		$page = KRequest::getInt('page', 0);
		if ($show <= 0 && $page > 1) {
			$show = $page * $pageSize;
		}
		return min(1000, max($pageSize, $show));
	}

	/**
	 * What tmpl/list_paging.php reads (in both areas): how many there are, how many are shown, where "Show more"
	 * leads. The keys of the Newer/Older paging before it stay filled for a template of a store's own.
	 *
	 * @param int    $total
	 * @param int    $shown
	 * @param string $urlMore '' where all are shown
	 * @return array
	 */
	public static function makePaging($total, $shown, $urlMore) {
		return array(
			'total'       => (int) $total,
			'shown'       => (int) $shown,
			'urlMore'     => (string) $urlMore,
			'page'        => 1,
			'pages'       => 1,
			'from'        => $shown ? 1 : 0,
			'to'          => (int) $shown,
			'urlPrevious' => '',
			'urlNext'     => (string) $urlMore,
		);
	}

	public static function absoluteUrl($url) {

		$route = KLink::getShareableRoute($url);

		if (strpos($route, 'http://') === 0 || strpos($route, 'https://') === 0) {
			return $route;
		}

		return rtrim(KenedoPlatform::p()->getUrlBase(), '/').'/'.ltrim($route, '/');
	}

}
