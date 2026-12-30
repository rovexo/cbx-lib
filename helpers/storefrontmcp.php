<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The MCP surface's STOREFRONT half: shopping as a customer.
 *
 * The back-office tools (helpers/mcp.php, helpers/mcpadmin.php) let an assistant author the catalog
 * and run the store, acting as nobody in particular. These tools let an assistant SHOP - browse
 * products, configure them, see prices, work a cart - acting AS a named customer. That is the whole
 * difference, and it is what makes the identity, not the scope, the interesting part.
 *
 * WHY IMPERSONATION IS THE WHOLE DESIGN. Price display depends on the customer's group
 * (`enable_see_pricing`, per-group), and the runtime projections already omit prices for a group
 * that may not see them - there is no separate "hide prices" path to get right. So the ONE thing
 * these tools do that the back-office tools do not is run every call AS the token's customer
 * (ConfigboxCliHelper::runTask's $cbUserId), after which correct group pricing simply falls out.
 * A public token acts as the shared public user (the default group); a customer-bound token acts as
 * that customer.
 *
 * WHY IT GOES THROUGH runTask AND NOT THE HELPERS DIRECTLY. The commit logic - what setSelection
 * actually stores, how finishConfiguration builds a cart line - lives in the configuratorpage/cart
 * CONTROLLERS, not in ConfigboxConfiguratorApiHelper (which only reads and projects). runTask is the
 * exact path the storefront and the chat advisor already take, so these tools inherit the same
 * ownership checks (a cart position is reachable by id alone, so foreign positions answer 404) and
 * the same envelope. The state that persists between stateless HTTP calls is the cart POSITION row,
 * loaded by id and re-checked against the impersonated user every call - so threading a
 * cart_position_id plus impersonating the same customer is a complete session across calls, with no
 * cookie.
 *
 * WHY THE PUBLIC TIER IS READ-ONLY. All anonymous callers share ONE public user (so the users table
 * is not an unbounded row generator). One user means one cart, so letting the public tier WRITE a
 * cart would let anonymous callers see each other's positions. So shop:view is browse-and-
 * project (no position, no cart) and shop:manage - configuring and the cart - requires a real
 * customer-bound token. Enforced in run(), not merely by scope.
 *
 * @see ConfigboxApiTokenHelper  the storefront area, the cb_user_id binding and the isolation rule
 * @see ConfigboxCliHelper::runTask  the impersonating dispatch
 * @see docs/internal/specs/com_configbox_storefront_mcp_spec.md  the design, incl. the OAuth staging
 */
class ConfigboxStorefrontMcpHelper {

	/** The customer every tool call in this connection acts as. Set from the token by the transport. */
	protected static $userId = 0;

	/** Whether that customer is a REAL bound customer (true) or the shared public user (false). */
	protected static $bound = false;

	/**
	 * Set while the shop itself drives the tools for a customer (a PunchOut edit reopens the buyer's
	 * lines): the store's switches for customers' own AI assistants do not apply to it.
	 */
	protected static $shopInternal = false;

	/**
	 * Runs $work with the tools acting as one real customer, as the shop itself rather than an AI
	 * assistant: the assistant switches (agent_enabled, agent_may_use_cart) do not apply, and nobody
	 * owes configuration feedback. The previous context is put back afterwards.
	 *
	 * @param int      $userId
	 * @param callable $work
	 * @return mixed What $work returns.
	 */
	public static function runForShop($userId, $work) {

		$saved = array(self::$userId, self::$bound, self::$tokenId, self::$connectionKey, self::$shopInternal);

		self::setContext((int) $userId, true, 0, 'shop:'.(int) $userId);
		self::$shopInternal = true;

		try {
			return ConfigboxAgentJournalHelper::withoutFeedbackGate($work);
		}
		finally {
			list(self::$userId, self::$bound, self::$tokenId, self::$connectionKey, self::$shopInternal) = $saved;
		}
	}

	/** The token acting, so the agent activity log can name which connection did what. */
	protected static $tokenId = 0;

	/** The connection that token belongs to. @see ConfigboxApiTokenHelper::getConnectionKey() */
	protected static $connectionKey = '';

	/**
	 * The transport's handover: who this connection shops as. A bound token names its customer; an
	 * unbound (public) storefront token falls back to the shared public user.
	 *
	 * @param int    $userId        The customer id to act as.
	 * @param bool   $bound         Whether it is a real customer (write-capable) or the shared public user.
	 * @param int    $tokenId       The token acting.
	 * @param string $connectionKey The connection it belongs to; '' for the token-less public tier.
	 * @return void
	 */
	public static function setContext($userId, $bound, $tokenId = 0, $connectionKey = '') {
		self::$userId  = (int) $userId;
		self::$bound   = (bool) $bound;
		self::$tokenId = (int) $tokenId;
		self::$connectionKey = (string) $connectionKey;
	}

	/**
	 * The connection this request came in on - what an idempotency key belongs to. Stable across the
	 * hourly renewal of an access token, different for two assistants of one customer.
	 *
	 * @return string '' when the transport named none.
	 */
	public static function getConnectionKey() {
		return self::$connectionKey;
	}

	/** @return int */
	public static function getUserId() {
		return self::$userId;
	}

	/** @return int The token acting; 0 on stdio and for the anonymous catalogue. */
	public static function getTokenId() {
		return self::$tokenId;
	}

	/** @return bool Whether the connection acts as a real customer (not the shared public user). */
	public static function isBound() {
		return self::$bound;
	}

	/**
	 * Who and where, for a tool a SITE plugged in - the same description of the request that the chat
	 * advisor builds for its own surfaces, so one callback serves both. See ConfigboxCustomToolsHelper.
	 *
	 * There is no product and no cart position in it: over MCP every call carries its own ids in its
	 * arguments, and a connection is not "on" a page the way a visitor is.
	 *
	 * @return array
	 */
	protected static function toolContext() {
		return array(
			'surface'        => 'mcp',
			'userId'         => self::$userId,
			'bound'          => self::$bound,
			'tokenId'        => self::$tokenId,
			'productId'      => 0,
			'cartPositionId' => 0,
		);
	}

	/**
	 * The tools, keyed by name. Each declares its scope (read/write), MCP annotations, the input
	 * schema, and - for the runtime-backed ones - the controller/task it dispatches to and how its
	 * arguments map onto that task's request vars.
	 *
	 * @return array<string, array>
	 */
	/**
	 * Is this store open to customers' own assistants at all?
	 *
	 * The store settings' "Customers' AI Assistants" group, read through CbSettings like any other
	 * setting - it can see `storeExternally` columns since the settings load was rebuilt on the
	 * model. Defaults to ON for an install whose migration has not run yet, because the feature
	 * shipped before the switch did and a missing row must not silently close a door that was open.
	 *
	 * @return bool
	 */
	public static function isEnabled() {
		// Licensed AND switched on (spec §4.2): customers' agents are the `ai` add-on.
		return ConfigboxLicense::has(ConfigboxLicense::ADDON_AI) && ((string) CbSettings::getInstance()->get('agent_enabled', '1') === '1');
	}

	/**
	 * May an assistant work this customer's cart, or only browse and configure?
	 *
	 * @return bool
	 */
	public static function mayUseCart() {
		return ((string) CbSettings::getInstance()->get('agent_may_use_cart', '1') === '1');
	}

	/**
	 * May a token that is bound to no customer browse at all?
	 *
	 * @return bool
	 */
	public static function allowsAnonymous() {
		return ((string) CbSettings::getInstance()->get('agent_allow_anonymous', '1') === '1');
	}

	/**
	 * The cart tools, which "Assistants may use the customer's cart" withholds as a set. Kept as one
	 * list so the listing and the call-time refusal cannot disagree about what "the cart" means.
	 *
	 * @return string[]
	 */
	public static function getCartToolNames() {
		return array(
			'cbx_shop_add_to_cart', 'cbx_shop_get_cart', 'cbx_shop_set_cart_quantity',
			'cbx_shop_remove_cart_line', 'cbx_shop_copy_cart_line', 'cbx_shop_edit_cart_line',
			'cbx_shop_save_cart', 'cbx_shop_list_saved_carts',
		);
	}

	public static function getTools() {

		// DELIBERATELY NOT GATED ON isEnabled(). This registry is what the scope layer, the
		// annotations and isStorefrontTool() all read; emptying it starves getScopeForTool(), whose
		// "declares no scope" path then tells the caller the store has a ConfigBox BUG when in fact
		// the operator simply turned the feature off. What a disabled store owes a caller is a
		// sentence it can act on, so the switch is applied where it belongs: withheld from
		// getToolDefinitions() (nothing to offer) and refused in run() (nothing to call).
		$read  = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_SHOP, ConfigboxApiTokenHelper::LEVEL_VIEW);
		$write = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_SHOP, ConfigboxApiTokenHelper::LEVEL_MANAGE);

		$positionArg = array('type' => 'integer', 'minimum' => 1, 'description' => 'The cart position id from cbx_shop_start_configuration. Identifies the configuration being worked on; it is checked against the acting customer, so another customer\'s position answers "not found".');

		$tools = array(

			'cbx_shop_list_products' => array(
				'summary'     => 'The catalogue, and the place to START: the products a shopper can configure, each with its base price as THIS customer would see it (a customer whose group may not see prices gets the products without prices; a product whose price comes entirely from its configuration says so with priceDependsOnConfiguration and carries fromPrice, what its starting configuration costs, instead of a base price of 0 - such a product is not free; `priceStatus` says which case it is - shown, not_available_yet (no price yet: NOT free, a quote gives one) or on_request (this customer gets prices in a quote: no figure anywhere, also not in configurations and carts - use cbx_shop_request_quote)), a short description, the product lists (the store\'s categories) it is in, its page (`url`) and picture (`imageUrl`, an absolute public address, with `imageAlt` - show it when the person wants to see what a product looks like), the lead time in days, and whatever a purchasing system identifies it by (SKU, GTIN, manufacturer part number, brand, ECLASS, UNSPSC). Pass query to narrow by words - every word has to occur in the title, an identifier or the description. Results come a page at a time: when nextOffset is not null there are more, ask again with offset set to it. Read-only; works for the public tier.',
				'scope'       => $read,
				'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false),
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'query'  => array('type' => 'string', 'description' => 'Words to look for, e.g. "workbench" or an article number. Leave out to list everything.'),
						'limit'  => array('type' => 'integer', 'minimum' => 1, 'maximum' => ConfigboxStorefrontCatalogHelper::MAX_LIMIT, 'description' => 'How many products per page. Default '.ConfigboxStorefrontCatalogHelper::DEFAULT_LIMIT.'.'),
						'offset' => array('type' => 'integer', 'minimum' => 0, 'description' => 'Where the page starts. Use the nextOffset of the previous answer.'),
					),
				),
				'outputSchema' => array(
					'type'       => 'object',
					'required'   => array('products', 'total', 'limit', 'offset', 'nextOffset'),
					'properties' => array(
						'products'   => array(
							'type'  => 'array',
							'description' => 'This page of the catalogue, in the store\'s order. Empty when nothing matches the query.',
							'items' => array(
								'type'       => 'object',
								'required'   => array('id', 'title', 'sku', 'isConfigurable', 'url'),
								'properties' => array(
									'id'             => array('type' => 'integer', 'description' => 'The product id - what product_id takes in the other tools.'),
									'title'          => array('type' => 'string', 'description' => 'The product name, in the language of the request.'),
									'sku'            => array('type' => 'string', 'description' => 'The store\'s article number. Empty when the store gave none.'),
									'isConfigurable' => array('type' => 'boolean', 'description' => 'True when the product has questions to answer; start it with cbx_shop_start_configuration. False for a product bought as it is.'),
									'firstPageId'    => array('type' => 'integer', 'description' => 'The first configurator page. 0 when the product has none.'),
									'priceDependsOnConfiguration' => array('type' => 'boolean', 'description' => 'True when the product has no price of its own and every figure comes from the answers chosen - basePrice then carries no figure (net and gross null), and the product is NOT free. Absent when this customer may not see prices.'),
									'basePrice'      => array('type' => 'object', 'description' => 'The product\'s own price, before any answer, as {net, gross, tax, currency, formatted}: amounts as decimal strings in the store\'s currency (ISO code in currency), formatted is the amount this customer is shown, ready to display - net for a customer group in B2B mode, gross for B2C and for B2B when the store shows gross prices to B2B customers too (the other amount when that one is missing). No figure (net and gross null) when priceStatus is not_available_yet; absent when it is on_request. With priceDependsOnConfiguration, quote fromPrice instead.'),
									'fromPrice'      => array('type' => 'object', 'description' => 'Only with priceDependsOnConfiguration: what the configuration a customer starts with (the product\'s preset answers) costs. Other choices can cost more or less; start a configuration for the real price. Absent when that configuration has no price, or this customer may not see prices.'),
									'aiAdvice'       => array('type' => 'string', 'description' => 'What the store wants an AI assistant to know about this product - for you, not to quote to the customer. Absent when the store wrote nothing.'),
									'description'    => array('type' => 'string', 'description' => 'The short description as plain text. Absent when the store wrote none.'),
									'lists'          => array('type' => 'array', 'items' => array('type' => 'string'), 'description' => 'The product lists (the store\'s categories) this product is in.'),
									'url'            => array('type' => 'string', 'description' => 'The product\'s page in the shop, an absolute address to give the customer.'),
									'imageUrl'       => array('type' => 'string', 'description' => 'The product\'s picture: an absolute public address. Show it, or give the link, when the person wants to see the product.'),
									'priceStatus'    => array('type' => 'string', 'description' => 'shown: basePrice or fromPrice is the price. not_available_yet: the product is not priced yet - not free; a quote gives the price. on_request: this customer gets prices in a quote, no figure is given here.'),
									'priceNote'      => array('type' => 'string', 'description' => 'With not_available_yet and on_request: what to tell the customer.'),
									'priceText'      => array('type' => 'string', 'description' => 'The store\'s own wording for the price, where it wrote one.'),
									'imageAlt'       => array('type' => 'string', 'description' => 'What the picture shows, as the shop writes it under the picture.'),
									'identifiers'    => array(
										'type'       => 'object',
										'description' => 'What a purchasing system knows the product by. Only the identifiers the store filled in are present; absent when there is none.',
										'properties' => array(
											'gtin'   => array('type' => 'string', 'description' => 'GTIN / EAN barcode number.'),
											'mpn'    => array('type' => 'string', 'description' => 'Manufacturer part number.'),
											'brand'  => array('type' => 'string', 'description' => 'Brand or manufacturer name.'),
											'eclass' => array('type' => 'string', 'description' => 'ECLASS classification code.'),
											'unspsc' => array('type' => 'string', 'description' => 'UNSPSC classification code.'),
										),
									),
									'orderUnit'      => array('type' => 'string', 'description' => 'UN/ECE Recommendation 20 unit code, e.g. C62 (piece).'),
									'leadTimeDays'   => array('type' => 'integer', 'description' => 'Days until dispatch, per product - not per configuration.'),
									'baseWeight'     => array('type' => 'object', 'description' => 'The product\'s own weight before any answer, as {value, unit} with the store\'s weight unit (e.g. kg). Absent when the store gave none.'),
								),
							),
						),
						'total'      => array('type' => 'integer', 'description' => 'Matches before paging.'),
						'limit'      => array('type' => 'integer', 'description' => 'The page size used.'),
						'offset'     => array('type' => 'integer', 'description' => 'Where this page starts.'),
						'nextOffset' => array('type' => array('integer', 'null'), 'description' => 'The offset of the next page, or null on the last one.'),
					),
				),
			),

			// The catalog through the STORE'S search (ConfigboxCatalogSearchHelper): Smart Search on
			// Joomla, whatever the other platforms register, the built-in scorer otherwise - so an
			// assistant finds a product by an option it offers or a word the store indexed, not only
			// by the name cbx_shop_list_products shows it.
			'cbx_shop_search_products' => array(
				'summary'     => 'Search the store\'s catalog for products matching what the customer is after - a name, an SKU, a category, a material, an option the product offers, or words describing the use. Several words are alternatives: products matching more of them, or matching in the name rather than in an option, come first. Words in any of the store\'s languages are understood (the store\'s default language is searched first). Returns the same entries as cbx_shop_list_products (prices as THIS customer sees them), best match first - except products that sit in no product list, which the search does not hold. An empty result means the search found nothing for those words - try other words before telling the customer the store lacks it. Read-only; works for the public tier.',
				'scope'       => $read,
				'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false),
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'query' => array('type' => 'string', 'minLength' => 1, 'description' => 'What to look for - a few telling words work best.'),
						'limit' => array('type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'description' => 'How many products to return at most. Defaults to 20.'),
					),
					'required'   => array('query'),
				),
			),

			'cbx_shop_get_product' => array(
				'summary'     => 'The full structure of one product: what it is (description and `longDescription`, the `detailPanes` of its page - specifications, materials, delivery notes - as text, its page `url` to give the customer, its picture `imageUrl` with `imageAlt` and its further pictures and videos (`media`, absolute URLs) - show the picture or the link when the person wants to see the product -, identifiers, lead time), how it is priced (`priceStatus`: shown | not_available_yet | on_request - with the last two there is NO figure and `priceNote` says to request a quote; never tell the customer 0 or "free"), its pages, questions and answers (an answer the store gave a picture carries `imageUrl`), with prices as this customer sees them, the selection format each question takes (`selectionFormat`: what to send to cbx_shop_set_selection), and its current bounds (`constraints`). Pass cart_position_id to fold in the live state of a configuration in progress (what is selected, what applies, what is still open). Read-only.',
				'scope'       => $read,
				'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false),
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'product_id'       => array('type' => 'integer', 'minimum' => 1, 'description' => 'The product to describe.'),
						'cart_position_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Optional: an in-progress configuration to fold live state into.'),
					),
					'required'   => array('product_id'),
				),
				'controller'  => 'configuratorpage',
				'task'        => 'getStructure',
				'map'         => array('product_id' => 'prod_id', 'cart_position_id' => 'cartPositionId'),
			),

			// THE STORE'S OWN EXTRA KNOWLEDGE. A configurator describes what can be CHOSEN; it says
			// nothing about photometrics, installation, certifications or whatever else this
			// particular shop knows about its products. Sites contribute that through
			// onConfigboxGetProductInformationSources, and an agent that cannot reach it ends up
			// answering those questions from whatever it happens to believe. Two tools rather than
			// one so the catalogue is cheap to discover and the content is fetched only when wanted.
			'cbx_shop_list_product_information' => array(
				'summary'     => 'What EXTRA information this store holds about a product, beyond the configurator structure - photometric data, manuals, certifications, whatever this shop publishes. Returns each source\'s id, title and a description of what is in it; read one with cbx_shop_get_product_information. Call this before answering a question about the product that the structure does not cover, rather than answering from general knowledge. Read-only; works for the public tier.',
				'scope'       => $read,
				'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false),
				'schema'      => array(
					'type'       => 'object',
					'properties' => array('product_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'The product whose information sources to list.')),
					'required'   => array('product_id'),
				),
			),

			'cbx_shop_get_product_information' => array(
				'summary'     => 'Read one of the information sources listed by cbx_shop_list_product_information. Pass the source id, and a query when the source says it accepts one - a source will often answer with a table of contents first, so a second call with a query is the normal way to get to the part you need rather than a sign something went wrong. Read-only; works for the public tier.',
				'scope'       => $read,
				'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false),
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'product_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'The product the source belongs to.'),
						'source'     => array('type' => 'string', 'description' => 'The source id from cbx_shop_list_product_information.'),
						'query'      => array('type' => 'string', 'description' => 'Optional. What to look for inside the source, when it accepts one.'),
					),
					'required'   => array('product_id', 'source'),
				),
			),

			'cbx_shop_start_configuration' => array(
				'summary'     => 'Begin configuring a product for this customer. Returns a cart_position_id that every later configuration call takes, plus the product structure (the same as cbx_shop_get_product, with the live state folded in - no need to read the product first) and the questions still open. To let the person look at it or finish it in their browser, cbx_shop_get_handoff_link gives a link. Requires a customer-bound token.',
				'scope'       => $write,
				'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false),
				'schema'      => array(
					'type'       => 'object',
					'properties' => array('product_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'The product to start configuring.')),
					'required'   => array('product_id'),
				),
				'controller'  => 'configuratorpage',
				'task'        => 'startConfiguration',
				'map'         => array('product_id' => 'prod_id'),
			),

			'cbx_shop_get_configuration' => array(
				'summary'     => 'The current state of a configuration: the selections made, the questions still open, whether it is complete, and the running price. Pass include_image:true for the picture of the configuration as the shop renders it (when the person wants to SEE it). Pass include_availability:true to also get, for every question that still applies, which of its answers this configuration currently allows and which it no longer does - that is the cheap way to stay correct after a selection has ruled things out, and much smaller than fetching the product structure again. Requires a customer-bound token.',
				'scope'       => $write,
				'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false),
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'cart_position_id'     => $positionArg,
						'include_availability' => array('type' => 'boolean', 'description' => 'Also return `availability`: for each question that still applies, its answers split into `selectable` and `unselectable`, each an answer-id-to-title map. Use this after every selection instead of re-reading the whole product.'),
						'include_image'        => array('type' => 'boolean', 'description' => 'Also return `image`: the picture of THIS configuration as the shop shows it - the product with the chosen answers rendered - as {url, alt}, an address anybody can open. Ask for it when the person wants to see what they configured, typically once before adding to the cart; not after every selection. Products without a visualization answer with `imageNote` instead (use the product\'s `imageUrl`).'),
					),
					'required'   => array('cart_position_id'),
				),
				'controller'  => 'configuratorpage',
				'task'        => 'getConfiguration',
				'map'         => array('cart_position_id' => 'cartPositionId', 'include_availability' => 'includeAvailability'),
			),

			'cbx_shop_set_selection' => array(
				'summary'     => 'Choose (or clear) an answer for one question in a configuration, and get back the new price and what the choice changed. The question ids and what each takes are in the product structure (cbx_shop_get_product, cbx_shop_start_configuration): every question carries `selectionFormat`. In short: a choice question takes ONE answer id; a `choices` question takes one of its `choices` exactly as written; a text question takes the text (digits only where it asks for a number); a date question takes YYYY-MM-DD; a colour takes #RRGGBB, a RAL colour its code; a file upload takes the address of the file, {"url": "https://..."}, which the store downloads. A refusal says what was wrong and what the question accepts. A line of a cart that already became a quote or an order is closed: the call is refused and says what the cart became - change the quote with cbx_shop_revise_quote, or copy the line into the current cart with cbx_shop_copy_cart_line. Requires a customer-bound token. If the change would clear other answers the server may ask for confirmation - repeat with confirmed:true.',
				'scope'       => $write,
				'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false),
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'cart_position_id' => $positionArg,
						'question_id'      => array('type' => 'integer', 'minimum' => 1, 'description' => 'The question to answer.'),
						'selection'        => array('type' => 'string', 'description' => 'The value to store, as the question\'s `selectionFormat` says - an answer id for a choice question, the literal value for a text/number/slider question, {"url": "https://…"} for a file upload question (the store downloads the file). Empty to clear.'),
						'confirmed'        => array('type' => 'boolean', 'description' => 'Set true to proceed when a prior call reported the change needs confirmation.'),
					),
					'required'   => array('cart_position_id', 'question_id', 'selection'),
				),
				'controller'  => 'configuratorpage',
				'task'        => 'setSelection',
				'map'         => array('cart_position_id' => 'cartPositionId', 'question_id' => 'questionId', 'selection' => 'selection', 'confirmed' => 'confirmed'),
			),

			'cbx_shop_preview_selection' => array(
				'summary'     => 'What WOULD change if a selection were made - the price before and after, and which questions would open or close - WITHOUT committing it. Requires a customer-bound token.',
				'scope'       => $write,
				'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false),
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'cart_position_id' => $positionArg,
						'question_id'      => array('type' => 'integer', 'minimum' => 1, 'description' => 'The question a selection is imagined for.'),
						'selection'        => array('type' => 'string', 'description' => 'The value to imagine storing.'),
					),
					'required'   => array('cart_position_id', 'question_id', 'selection'),
				),
				'controller'  => 'configuratorpage',
				'task'        => 'previewSelection',
				'map'         => array('cart_position_id' => 'cartPositionId', 'question_id' => 'questionId', 'selection' => 'selection'),
			),

			'cbx_shop_explain_question' => array(
				'summary'     => 'Why a question or one of its answers is unavailable, and what would change that: the governing rule taken apart into its conditions, which of them currently fail, and the selections that would satisfy them. Call this when cbx_shop_set_selection refuses an answer as "disabled by a rule", or when a question you expected is not in the open list. Read-only.',
				'scope'       => $write,
				'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false),
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'cart_position_id' => $positionArg,
						'question_id'      => array('type' => 'integer', 'minimum' => 1, 'description' => 'The question to explain.'),
					),
					'required'   => array('cart_position_id', 'question_id'),
				),
				'controller'  => 'configuratorpage',
				'task'        => 'explainQuestion',
				'map'         => array('cart_position_id' => 'cartPositionId', 'question_id' => 'questionId'),
			),

			'cbx_shop_add_to_cart' => array(
				'summary'     => 'Finish a complete configuration and add it to the customer\'s cart. Also the last step after cbx_shop_edit_cart_line and cbx_shop_copy_cart_line: a reopened or copied line is not in the cart until this is called for it. Refused while required questions are open - the refusal names them. Refused for a line of a cart that already became a quote or an order (the cart is closed; cbx_shop_copy_cart_line puts a copy into the current cart).'.ConfigboxAgentJournalHelper::getFeedbackSentence().' Requires a customer-bound token.',
				'scope'       => $write,
				'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false),
				'schema'      => array(
					'type'       => 'object',
					'properties' => array('cart_position_id' => $positionArg, 'feedback' => ConfigboxAgentJournalHelper::getFeedbackSchema()),
					'required'   => ConfigboxAgentJournalHelper::isFeedbackRequired() ? array('cart_position_id', 'feedback') : array('cart_position_id'),
				),
				'controller'  => 'configuratorpage',
				'task'        => 'finishConfiguration',
				'map'         => array('cart_position_id' => 'cartPositionId'),
			),

			'cbx_shop_get_cart' => array(
				'summary'     => 'The customer\'s cart: every line with its configuration summary and price, the total, and a `url` the customer can open to see it in the shop. `inProgress` lists configurations that belong to this cart but are NOT in it: started, copied or reopened for editing and not added yet (cbx_shop_add_to_cart puts one in). Pass cart_id to read a specific cart (a saved one, say) instead of the current one. Requires a customer-bound token.',
				'scope'       => $write,
				'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false),
				'schema'      => array(
					'type'       => 'object',
					'properties' => array('cart_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Optional: a specific cart to read (from cbx_shop_list_saved_carts). Defaults to the customer\'s current cart.')),
				),
				'controller'  => 'cart',
				'task'        => 'getCart',
				// cart_id was NOT mapped before, so the tool could never read a named cart - only
				// whichever one the session pointer happened to name. A saved cart is addressed by id.
				'map'         => array('cart_id' => 'cart_id'),
			),

			// ---------------------------------------------------------------------------------------
			// Working the cart. Each wraps a runtime task that already answers the API envelope and
			// already carries its own guards - ownership (404 for a foreign position, 403 for a foreign
			// cart) and editability (409 once a cart is checked out). None of that is re-implemented
			// here; these tools only make the same operations reachable by name.
			// ---------------------------------------------------------------------------------------

			'cbx_shop_set_cart_quantity' => array(
				'summary'     => 'Change how many of one cart line the customer wants (where the shop keeps its own cart: of a configuration from cbx_shop_start_configuration, which cbx_shop_request_quote then quotes in that quantity). Refused when the cart is no longer editable - it became a quote or an order; the refusal names it - or when this product takes its quantity from a question in the configuration - in that case reopen the line with cbx_shop_edit_cart_line and answer that question instead. Requires a customer-bound token.',
				'scope'       => $write,
				'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false),
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'cart_position_id' => $positionArg,
						'quantity'         => array('type' => 'integer', 'minimum' => 1, 'description' => 'The new quantity, at least 1. To remove the line use cbx_shop_remove_cart_line.'),
					),
					'required'   => array('cart_position_id', 'quantity'),
				),
				'controller'  => 'cart',
				'task'        => 'setCartPositionQuantity',
				'map'         => array('cart_position_id' => 'cartPositionId', 'quantity' => 'quantity'),
			),

			'cbx_shop_remove_cart_line' => array(
				'summary'     => 'Remove one line from the customer\'s cart. This cannot be undone - the configuration goes with it. Refused when the cart is no longer editable: a cart that became a quote or an order is closed, and the refusal names what it became. Requires a customer-bound token.',
				'scope'       => $write,
				'annotations' => array('readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => false),
				'schema'      => array(
					'type'       => 'object',
					'properties' => array('cart_position_id' => $positionArg),
					'required'   => array('cart_position_id'),
				),
				'controller'  => 'cart',
				'task'        => 'removePosition',
				'map'         => array('cart_position_id' => 'cartPositionId'),
			),

			'cbx_shop_copy_cart_line' => array(
				'summary'     => 'Duplicate a cart line as a NEW configuration to adjust - the useful move for "the same again but in blue". The copy starts unfinished, so it is not in the cart yet and does not show in cbx_shop_get_cart: change it with cbx_shop_set_selection and then add it with cbx_shop_add_to_cart. THE COPY ALWAYS GOES INTO THE CUSTOMER\'S CURRENT CART - also when the line copied is one of a cart that already became a quote or an order, which is how to order "that quoted item again, changed" without touching the quote. Requires a customer-bound token.',
				'scope'       => $write,
				'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false),
				'schema'      => array(
					'type'       => 'object',
					'properties' => array('cart_position_id' => $positionArg),
					'required'   => array('cart_position_id'),
				),
				'controller'  => 'cart',
				'task'        => 'copyPosition',
				'map'         => array('cart_position_id' => 'cartPositionId'),
			),

			'cbx_shop_edit_cart_line' => array(
				'summary'     => 'Reopen a cart line for editing and get its current configuration back, so its answers can be changed with cbx_shop_set_selection. WHILE IT IS REOPENED THE LINE IS OUT OF THE CART: always finish with cbx_shop_add_to_cart for the same cart_position_id, also when you changed nothing - otherwise the customer has lost the line (cbx_shop_get_cart lists such lines under `inProgress`). The quantity is kept. Refused when the cart is no longer editable: once a cart became a quote or an order its lines are closed, and the refusal names the quote - use cbx_shop_revise_quote to change what was quoted, or cbx_shop_copy_cart_line to work on a copy in the current cart. When the person would rather change the line themselves, cbx_shop_get_handoff_link gives a link that opens it in their browser instead. Requires a customer-bound token.',
				'scope'       => $write,
				'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false),
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'cart_position_id' => $positionArg,
						'page_id'          => array('type' => 'integer', 'minimum' => 1, 'description' => 'Optional: the configurator page to reopen at.'),
					),
					'required'   => array('cart_position_id'),
				),
				'controller'  => 'cart',
				'task'        => 'editPosition',
				'map'         => array('cart_position_id' => 'cartPositionId', 'page_id' => 'page_id'),
			),

			'cbx_shop_save_cart' => array(
				'summary'     => 'Save the cart so the customer can come back to it later, and get the `url` where they will find it. A copy is kept as it is now: later changes to the current cart do not reach it, and the customer can open it as often as they like, at the prices of that day. Refused when the customer\'s account may not save carts. Requires a customer-bound token.',
				'scope'       => $write,
				'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false),
				'schema'      => array(
					'type'       => 'object',
					'properties' => array('cart_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Optional: a specific cart to save. Defaults to the customer\'s current cart.')),
				),
				'controller'  => 'cart',
				'task'        => 'saveCart',
				'map'         => array('cart_id' => 'cart_id'),
			),

			'cbx_shop_list_saved_carts' => array(
				'summary'     => 'The customer\'s saved carts, newest first, each with its products, how many items it holds and the `url` where the customer opens it. Use the cart_id with cbx_shop_get_cart to read one; a saved cart itself is not changed. Requires a customer-bound token.',
				'scope'       => $write,
				'annotations' => array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false),
				'schema'      => array('type' => 'object', 'properties' => new stdClass()),
				'controller'  => 'cart',
				'task'        => 'listSavedCarts',
				'map'         => array(),
			),

			'cbx_shop_get_handoff_link' => array(
				'summary'     => 'A link that opens a configuration in the PERSON\'s browser, so they can look at it, change it and finish it themselves - offer it whenever they would rather see or decide something on the page than in the chat. Pass the cart_position_id of a line in the cart (the link reopens it for editing: what they save there updates that line) or of a configuration not in the cart yet, from cbx_shop_start_configuration or cbx_shop_copy_cart_line (the link opens the configurator with it; they can add it to their cart there). A line of a cart that became a quote or an order is closed: hand off the line cbx_shop_revise_quote or cbx_shop_copy_cart_line gives you instead. The link works only for this customer\'s account (the browser asks them to sign in when needed), shows that you prepared it, and expires after '.ConfigboxAgentHandoff::VALIDITY_DAYS.' days (`expiresAt`). Give them `url` as it is. Requires a customer-bound token.',
				'scope'       => $write,
				'handoff'     => true,
				'annotations' => array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false),
				'schema'      => array(
					'type'       => 'object',
					'properties' => array(
						'cart_position_id' => $positionArg,
					),
					'required'   => array('cart_position_id'),
				),
				'outputSchema' => array(
					'type'       => 'object',
					'required'   => array('url', 'expiresAt', 'mode', 'cartPositionId'),
					'properties' => array(
						'url'            => array('type' => 'string', 'description' => 'The link for the person. Opens the configuration in their browser, for their account only.'),
						'expiresAt'      => array('type' => 'string', 'description' => 'Until when the link works (ISO 8601, UTC).'),
						'mode'           => array('type' => 'string', 'enum' => array('edit', 'configure'), 'description' => 'edit: a line of the cart, which saving there updates. configure: a configuration not in the cart, which they can add to it.'),
						'cartPositionId' => array('type' => 'integer'),
						'product'        => array('type' => 'string', 'description' => 'The product the configuration is of.'),
						'note'           => array('type' => 'string'),
					),
				),
			),

		);

		// THE SITE'S OWN TOOLS. Everything above is shopping, which is the same in every store; what
		// a particular store lets a customer DO beyond that - work a quote, reserve dates, order
		// against a project number - is custom code and cannot be enumerated here. Merged in rather
		// than listed separately so the scope table, the annotations, the listing and the dispatch all
		// pick them up through the one registry they already read (ConfigboxMcpHelper reads this
		// method's output three times over), and so a site's tool is subject to the same checks.
		//
		// UNFILTERED, like the rest of this method - see the note at the top about why emptying the
		// registry is the wrong way to withhold anything. getToolDefinitions() and run() apply the
		// per-request half (availability, the signed-in-customer rule).
		// THE BUYING HALF: quotes, orders, a sales partner's customers - on Commerce 2. Merged for the
		// same reason as the site's tools below, and likewise unfiltered: a store without Commerce 2
		// has them withheld in getToolDefinitions() and refused, with a sentence, in run().
		$tools = array_merge($tools, ConfigboxStorefrontSpecHelper::getTools($positionArg));

		$tools = array_merge($tools, ConfigboxStorefrontCommerceHelper::getTools());

		// What an assistant tells the store: cbx_shop_report_problem.
		$tools = array_merge($tools, ConfigboxAgentJournalHelper::getTools());

		// The dealer locator: finding a sales partner near the person and reaching it (ConfigboxDealerTools).
		// Unfiltered like the rest; withheld and refused while the locator is off.
		$tools = array_merge($tools, ConfigboxDealerTools::getMcpTools());

		foreach (ConfigboxCustomToolsHelper::getStorefrontTools() as $customName => $customTool) {

			if (isset($tools[$customName])) {
				KLog::log('Custom assistant tool "'.$customName.'" is not offered over MCP: ConfigBox has a storefront '
					.'tool of that name. Rename yours.', 'warning');
				continue;
			}

			$tools[$customName] = $customTool;

		}

		return $tools;
	}

	/**
	 * @return array<string, string> Tool name => required scope, for ConfigboxMcpHelper::getToolScopes().
	 */
	public static function getToolScopes() {
		$scopes = array();
		foreach (self::getTools() as $name => $tool) {
			$scopes[$name] = $tool['scope'];
		}
		return $scopes;
	}

	/**
	 * @return array<string, array> Tool name => annotations, for ConfigboxMcpHelper::getToolAnnotations().
	 */
	public static function getToolAnnotations() {
		$annotations = array();
		foreach (self::getTools() as $name => $tool) {
			$annotations[$name] = $tool['annotations'];
		}
		return $annotations;
	}

	/**
	 * The tool definitions for tools/list.
	 *
	 * @return array[]
	 */
	public static function getToolDefinitions() {

		// Nothing to offer at all when the store is closed to customers' assistants.
		if (!self::isEnabled()) {
			return array();
		}

		$withheld = self::mayUseCart() ? array() : array_flip(self::getCartToolNames());

		// Where the host platform owns the cart or the checkout, the tools that would work a ConfigBox
		// cart or place a ConfigBox order are not there (ConfigboxStorefrontCommerceHelper).
		$withheld += ConfigboxStorefrontCommerceHelper::getHostWithheldTools();

		// A site's tool can be withheld per customer (its `available` check) and can decline the MCP
		// surface altogether, neither of which the registry above knows - it holds every tool that
		// exists, on purpose. This is where what EXISTS becomes what is OFFERED.
		$offeredCustom = ConfigboxCustomToolsHelper::getToolsForSurface(self::toolContext());

		$commerceOffered = ConfigboxStorefrontCommerceHelper::isAvailable();

		$definitions = array();

		foreach (self::getTools() as $name => $tool) {

			if (isset($withheld[$name])) {
				continue;
			}

			if (!empty($tool['custom']) && !isset($offeredCustom[$name])) {
				continue;
			}

			// Above what the customer lets this agent do (ConfigboxAgentPermission): not offered.
			if (!ConfigboxAgentPermission::isToolAllowed($name)) {
				continue;
			}

			// Reporting to the store's journal is for a customer's connection, where a journal is kept.
			if (!empty($tool['journal']) && (!self::$bound || !ConfigboxAgentJournalHelper::isEnabled())) {
				continue;
			}

			// Quotes and orders exist on Commerce 2 only, and only where the assistant may use the cart.
			if (!empty($tool['commerce']) && (!$commerceOffered || !self::mayUseCart())) {
				continue;
			}

			// The dealer tools while the store runs its dealer locator; sending a message for a customer only.
			if (!empty($tool['dealer']) && (!ConfigboxDealerTools::isAvailable() || ($name === 'cbx_shop_contact_dealer' && !self::$bound))) {
				continue;
			}

			$definition = array(
				'name'        => $name,
				'description' => $tool['summary'],
				'inputSchema' => $tool['schema'],
			);

			// Where a tool says what its answer looks like, the answer is held to it.
			if (!empty($tool['outputSchema'])) {
				$definition['outputSchema'] = $tool['outputSchema'];
			}

			$definitions[] = $definition;
		}

		return $definitions;
	}

	/**
	 * @param string $name
	 * @return bool Whether this is a storefront tool.
	 */
	public static function isStorefrontTool($name) {
		return isset(self::getTools()[$name]);
	}

	/**
	 * Runs one storefront tool.
	 *
	 * @param string $name
	 * @param array  $args
	 * @return array
	 * @throws Exception On an unknown tool, a public caller reaching a write tool, a missing argument,
	 *                   or a runtime error the impersonated call reported.
	 */
	/**
	 * The arguments of a call that the tool's schema does not name - they are dropped, and the
	 * assistant is told so.
	 *
	 * @param string $name
	 * @param array  $args
	 * @return array|null array('ignored' => string[], 'known' => string[]), null when all are known
	 */
	public static function getUnknownArguments($name, array $args) {

		try {
			$tools = self::getTools();
		}
		catch (Throwable $e) {
			return null;
		}

		if (!isset($tools[$name]['schema']['properties']) || !is_array($tools[$name]['schema']['properties'])) {
			return null;
		}

		$known = array_keys($tools[$name]['schema']['properties']);
		$ignored = array_values(array_diff(array_map('strval', array_keys($args)), $known));

		return $ignored ? array('ignored' => $ignored, 'known' => $known) : null;
	}

	public static function run($name, array $args) {

		// REFUSED HERE AS WELL AS WITHHELD FROM THE LISTING. A client may call a tool it never
		// listed - from a stale listing it cached before the setting changed, or simply by name -
		// and the store's answer must not depend on whether it looked first. The suite pins exactly
		// this for the public tier ("is refused a write tool by name").
		if (!self::$shopInternal && !self::isEnabled()) {
			throw new Exception('This store is not open to customers\' own AI assistants. The shop\'s operator can turn that on in the store settings.');
		}

		if (!self::$shopInternal && !self::mayUseCart() && in_array($name, self::getCartToolNames(), true)) {
			throw new Exception('"'.$name.'" is not available: this store lets an assistant browse and configure, but the customer completes the purchase themselves. Show them the configuration and let them add it to the cart in the shop.');
		}

		// The host platform owns the cart or the checkout: said here for every tool it takes away,
		// whichever helper would have run it.
		$hostWithheld = ConfigboxStorefrontCommerceHelper::getHostWithheldTools();

		if (isset($hostWithheld[$name])) {
			throw new Exception('"'.$name.'" is not available: '.$hostWithheld[$name]);
		}

		if (!self::$bound && !self::allowsAnonymous()) {
			throw new Exception('This store requires a signed-in customer. This connection is not bound to one, so it can see nothing. The customer can connect their assistant from their account, which binds it to them.');
		}

		$tools = self::getTools();

		if (!isset($tools[$name])) {
			throw new Exception('Unknown storefront tool "'.$name.'".');
		}

		$tool = $tools[$name];

		// The bound-customer gate. The scope layer already checked the token holds shop:manage;
		// this checks the token is bound to a REAL customer, because a write acts on a cart and the
		// public tier shares one user. A public token reaching a write tool is refused here rather
		// than silently writing the shared public cart.
		if (!empty($tool['commerce'])) {

			if (!self::$shopInternal && !self::mayUseCart()) {
				throw new Exception('"'.$name.'" is not available: this store lets an assistant browse and configure, but the customer completes the purchase themselves.');
			}

			if (!self::$bound) {
				throw new Exception('"'.$name.'" works with a customer\'s quotes and orders, which needs a connection bound to a specific customer. This connection is the anonymous public tier, which only browses.');
			}

			// A quote request commits the cart's lines. Each line added through cbx_shop_add_to_cart
			// came with feedback already; this asks only for the ones that did not.
			$feedback = null;
			$owing = array();

			if ($name === 'cbx_shop_request_quote') {

				$owing = ConfigboxAgentJournalHelper::getPositionsOwingFeedback(self::$userId, $args);

				if (count($owing)) {

					// What no feedback can cure is said first, so the agent does not answer the questions for nothing
					ConfigboxStorefrontCommerceHelper::checkQuoteRequest(self::$userId, $args);

					$feedback = ConfigboxAgentJournalHelper::requireFeedback($name, $args,
						'a cart with '.count($owing).' line'.(count($owing) === 1 ? '' : 's').' no assistant gave feedback for (if the customer put them in the cart themselves, say that in `problems`)');
				}
			}

			$result = ConfigboxStorefrontCommerceHelper::run($name, $args, self::$userId);

			if ($feedback !== null) {
				ConfigboxAgentJournalHelper::storeFeedback($feedback, $owing, $name);
				$result['feedbackRecorded'] = true;
			}

			return $result;
		}

		// A link for the person to open the configuration in their browser (ConfigboxAgentHandoff).
		if (!empty($tool['handoff'])) {

			if (!self::$bound) {
				throw new Exception('"'.$name.'" needs a connection bound to a specific customer - the link opens their own configuration. This connection is the anonymous public tier.');
			}

			$agent = ConfigboxAgentAccess::getActingAgent();

			return ConfigboxAgentHandoff::createLink(
				self::$userId,
				isset($args['cart_position_id']) ? (int) $args['cart_position_id'] : 0,
				self::$connectionKey,
				self::$tokenId,
				$agent ? (string) $agent['label'] : ''
			);
		}

		// The dealer locator (ConfigboxDealerTools): reading is open to the public tier, a message needs a customer.
		if (!empty($tool['dealer'])) {
			return ConfigboxDealerTools::runMcp($name, $args, self::$bound ? (int) self::$userId : 0);
		}

		// What the assistant tells the store.
		if (!empty($tool['journal'])) {

			if (!self::$bound) {
				throw new Exception('"'.$name.'" needs a connection bound to a specific customer. This connection is the anonymous public tier.');
			}

			return ConfigboxAgentJournalHelper::reportProblem($args);
		}

		if ($tool['scope'] === ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_SHOP, ConfigboxApiTokenHelper::LEVEL_MANAGE) && !self::$bound) {
			throw new Exception('"'.$name.'" configures or works a cart, which needs a connection bound to a specific customer. This connection is the anonymous public tier, which is read-only - it can browse products and read their structure, but not configure them. A store makes a key for a customer with "'.ConfigboxCliHelper::getCliInvocation('cbx:key:create').' <name> --for-customer=<id> --permission=shop:manage".');
		}

		// A specification in, a configuration out: tools composed from the single-step ones below, so
		// each answer they apply passes the same rules. The agent activity log records the batch as
		// one entry (ConfigboxMcpHelper::callTool()).
		if (!empty($tool['composed'])) {

			if (!self::mayUseCart() && $name === 'cbx_shop_reorder') {
				throw new Exception('"'.$name.'" is not available: this store lets an assistant browse and configure, but the customer completes the purchase themselves.');
			}

			// A cart that became a quote or an order is closed - said once, for the whole call, before
			// any of its selections is tried.
			self::guardClosedCart($name, $args);

			// Its inner cbx_shop_add_to_cart calls owe no feedback: nobody configured anything.
			$userId = self::$userId;

			$result = ConfigboxAgentJournalHelper::withoutFeedbackGate(function() use ($name, $args, $userId) {
				return ConfigboxStorefrontSpecHelper::run($name, $args, $userId);
			});

			return $result;
		}

		// The one tool with no runtime task behind it.
		if ($name === 'cbx_shop_list_products') {
			$result = self::listProducts($args);
			return $result;
		}

		if ($name === 'cbx_shop_search_products') {

			$query = isset($args['query']) ? trim((string) $args['query']) : '';

			if ($query === '') {
				throw new Exception('"'.$name.'" needs a query - the words to search for.');
			}

			$limit = isset($args['limit']) ? max(1, min(50, (int) $args['limit'])) : 20;

			$result = self::searchProducts($query, $limit);
			return $result;
		}

		// The product information tools have no runtime task behind them either: they read a
		// registry the SITE fills, not the configurator.
		if ($name === 'cbx_shop_list_product_information' || $name === 'cbx_shop_get_product_information') {

			$productId = isset($args['product_id']) ? (int) $args['product_id'] : 0;

			if ($productId < 1) {
				throw new Exception('"'.$name.'" needs a product_id.');
			}

			if ($name === 'cbx_shop_list_product_information') {
				$result = self::listProductInformation($productId);
			}
			else {

				$sourceId = isset($args['source']) ? (string) $args['source'] : '';

				if ($sourceId === '') {
					throw new Exception('"'.$name.'" needs a source id. List them with cbx_shop_list_product_information.');
				}

				$result = ConfigboxChatAdvisorHelper::readProductInformation(
					$sourceId,
					isset($args['query']) ? (string) $args['query'] : '',
					$productId,
					array('surface' => 'mcp')
				);

			}


			return $result;

		}

		// A SITE'S OWN TOOL. No controller task behind it and nothing to unwrap: it is the store's own
		// code, and it runs as this connection's customer the same way the tasks below do (the helper
		// establishes the acting user for the length of the call). The scope gate above has already
		// applied - a tool declared `writes` carries shop:manage, so an unbound connection was
		// refused before reaching here.
		if (!empty($tool['custom'])) {

			$result = ConfigboxCustomToolsHelper::run($name, $args, self::toolContext());

			// The ADVISOR-ONLY keys, dropped rather than passed on: they ask for a browser to be
			// navigated or a configurator page to be re-rendered, and there is neither here. The
			// address itself still travels, as `url` (normalizeResult() sets both), so the agent can
			// offer it to whoever it is talking to.
			unset($result['openUrl'], $result['refreshConfiguration'], $result['configurationGone']);


			return $result;

		}

		// The runtime-backed tools: map the arguments onto the task's request vars, run the task AS
		// this connection's customer, and unwrap the envelope it echoes.
		$params = array();

		foreach ($tool['map'] as $argName => $requestVar) {
			if (array_key_exists($argName, $args) && $args[$argName] !== null && $args[$argName] !== '') {
				$params[$requestVar] = is_bool($args[$argName]) ? ($args[$argName] ? 1 : 0) : $args[$argName];
			}
		}

		// A write with an empty "selection" is a deliberate clear, so it must survive the filter above.
		if ($name === 'cbx_shop_set_selection' && array_key_exists('selection', $args) && !isset($params['selection'])) {
			$params['selection'] = '';
		}

		foreach (isset($tool['schema']['required']) ? $tool['schema']['required'] : array() as $required) {

			// The feedback gate below has its own refusal, which says what to send.
			if ($required === 'feedback') {
				continue;
			}

			if (!array_key_exists($required, $args) || ($args[$required] === null)) {
				throw new Exception('"'.$name.'" needs the "'.$required.'" argument.');
			}
		}

		// {"url": "https://…"} for a file upload question may arrive as an object instead of its JSON text.
		if (isset($params['selection']) && is_array($params['selection'])) {
			$params['selection'] = json_encode($params['selection'], JSON_UNESCAPED_SLASHES);
		}

		// What an assistant can get wrong that a browser's inputs never send. For a file upload question
		// answered with an address, this is also where the store downloads the file - see takeUpload().
		$takenUpload = null;

		if ($name === 'cbx_shop_set_selection' || $name === 'cbx_shop_preview_selection') {

			$questionId = isset($args['question_id']) ? (int) $args['question_id'] : 0;

			self::checkSelection($name, $questionId, isset($params['selection']) ? (string) $params['selection'] : '');

			if ($name === 'cbx_shop_set_selection' && isset($params['selection']) && self::isUploadQuestion($questionId) && $params['selection'] !== '') {
				$takenUpload = self::takeUpload($questionId, isset($params['cartPositionId']) ? (int) $params['cartPositionId'] : 0, (string) $params['selection']);
				$params['selection'] = $takenUpload['selection'];
			}

		}

		// The feedback an agent owes before a configuration goes into the cart. Checked BEFORE the task
		// runs, so a refusal leaves the configuration exactly as it was.
		$feedback = null;

		if ($name === 'cbx_shop_add_to_cart') {
			$feedback = ConfigboxAgentJournalHelper::requireFeedback($name, $args);
		}

		// A cart that became a quote or an order is closed. Checked before the task runs, so a refusal
		// leaves everything as it was.
		$copiedFromClosedCart = self::guardClosedCart($name, $args);

		// Put this customer's cart back in front of the task. See restoreCartContext().
		self::restoreCartContext();

		try {

			$raw = ConfigboxCliHelper::runTask($tool['controller'], $tool['task'], $params, self::$userId);

			$result = self::unwrap($raw, $name, $args);

		}
		catch (Exception $e) {

			// The store refused the selection, so the file that was downloaded for it goes again.
			if ($takenUpload !== null) {
				self::dropUpload($takenUpload);
			}

			throw $e;

		}

		if ($takenUpload !== null) {
			$result = self::reportUpload($takenUpload, $result);
		}
		elseif ($name === 'cbx_shop_preview_selection' && isset($params['selection']) && ConfigboxRemoteFileHelper::getDownloadUrl($params['selection']) !== null && self::isUploadQuestion(isset($args['question_id']) ? (int) $args['question_id'] : 0)) {
			$result['uploadNote'] = 'Nothing was downloaded: a what-if only checks the form of the address. The file is fetched, and checked against the question\'s file types and size limit, when cbx_shop_set_selection stores it.';
		}

		if ($name === 'cbx_shop_add_to_cart' && $feedback !== null) {
			ConfigboxAgentJournalHelper::storeFeedback($feedback, array(isset($args['cart_position_id']) ? (int) $args['cart_position_id'] : 0), $name);
			$result['feedbackRecorded'] = true;
		}
		elseif ($name === 'cbx_shop_add_to_cart' && ConfigboxAgentJournalHelper::isGateSuspended()) {
			// Rebuilt from an order or a quote: a quote request must not ask for feedback on it.
			ConfigboxAgentJournalHelper::noteRebuilt(isset($args['cart_position_id']) ? (int) $args['cart_position_id'] : 0);
		}

		$result = self::polish($name, $result);

		// The picture of the configuration, when asked for.
		if ($name === 'cbx_shop_get_configuration' && !empty($args['include_image']) && !empty($args['cart_position_id'])) {

			$image = ConfigboxStorefrontCatalogHelper::getConfigurationImage((int) $args['cart_position_id']);

			if ($image) {
				$result['image'] = $image;
			}
			else {
				$result['imageNote'] = 'This product has no picture that follows the configuration. Its own picture is `imageUrl` in cbx_shop_get_product.';
			}
		}

		// The copy of a line of a closed cart belongs in the cart the customer works in now.
		if ($copiedFromClosedCart !== null && !empty($result['cartPositionId'])) {
			$result = self::moveCopyToCurrentCart($result, $copiedFromClosedCart);
		}

		// MAKE THE CONFIGURATION DURABLE. See persistConfiguration() for why this is not optional.
		if ($name === 'cbx_shop_set_selection') {
			self::persistConfiguration(isset($params['cartPositionId']) ? $params['cartPositionId'] : 0);
		}
		elseif ($name === 'cbx_shop_start_configuration' || $name === 'cbx_shop_copy_cart_line') {
			// Both CREATE a position, so its id comes back in the result rather than the arguments:
			// starting can apply default selections, and copying carries the source line's answers
			// over. Either way those selections would otherwise live only in the session this call
			// is about to throw away.
			self::persistConfiguration(isset($result['cartPositionId']) ? $result['cartPositionId'] : 0);
		}

		// What the agent did is recorded where every tool call passes - ConfigboxMcpHelper::callTool(),
		// through ConfigboxAgentLogHelper - and not here, so a refusal is on record as well.
		return $result;
	}

	/** The tools that change a cart line and are refused once its cart became a quote or an order. */
	const CLOSED_CART_TOOLS = array('cbx_shop_set_selection', 'cbx_shop_apply_selections', 'cbx_shop_add_to_cart', 'cbx_shop_edit_cart_line', 'cbx_shop_remove_cart_line', 'cbx_shop_set_cart_quantity');

	/**
	 * Refuses a change to a line of a cart that already became a quote or an order.
	 *
	 * Such a cart is closed (Commerce2FreezeService marks it): its lines are the document, and the
	 * customer works in a fresh cart. Before this guard the tools went on writing into the closed cart
	 * and answered "done" - the change showed in no cart the assistant was shown and was part of no
	 * quote. Reading a closed line stays possible, and so does copying it: the copy goes into the
	 * current cart (moveCopyToCurrentCart()).
	 *
	 * @param string $name
	 * @param array  $args
	 * @return array|null For cbx_shop_copy_cart_line of a closed cart's line: what the cart became
	 *                    (type, id, number, cartId). Null otherwise.
	 * @throws Exception The refusal.
	 */
	protected static function guardClosedCart($name, array $args) {

		if (!self::$bound || empty($args['cart_position_id'])) {
			return null;
		}

		$isCopy = ($name === 'cbx_shop_copy_cart_line');

		if (!$isCopy && !in_array($name, self::CLOSED_CART_TOOLS, true)) {
			return null;
		}

		$positionId = (int) $args['cart_position_id'];

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT p.`cart_id`, p.`finished`
			FROM `#__cbx_cart_positions` AS p
			INNER JOIN `#__cbx_carts` AS c ON c.`id` = p.`cart_id`
			WHERE p.`id` = ? AND c.`user_id` = ?", array($positionId, (int) self::$userId));
		$row = $db->loadObject();
		$cartId = $row ? (int) $row->cart_id : 0;

		// Not this customer's line, or no line at all: the task says so in its own words.
		if (!$cartId) {
			return null;
		}

		// Where the shop keeps its own cart, a quantity is set on a configuration still being prepared for a quote. A finished
		// one is in the shop's cart (or a quote): its quantity there is the shop's, which a change here would not reach.
		if ($name === 'cbx_shop_set_cart_quantity' && (int) $row->finished === 1 && ConfigboxStorefrontCommerceHelper::getHostFacts()['ownsCart']) {
			throw new KenedoValidationException('Configuration '.$positionId.' is finished: this shop keeps its cart in the shop system itself, where the customer changes its quantity. Set the quantity of a configuration you are preparing, before cbx_shop_request_quote (or use its quantity argument).');
		}

		$closure = Commerce2FreezeService::getCartClosure($cartId);

		if (!$closure) {
			return null;
		}

		$closure['cartId'] = $cartId;

		if ($isCopy) {
			return $closure;
		}

		throw new Exception(self::describeClosedCart($closure, 'Cart line '.$positionId.' cannot be changed: it is a line of cart '.$cartId.', which'));
	}

	/**
	 * The refusal for a closed cart: what it became and what to do instead.
	 *
	 * @param array  $closure type (quote | order), id, number, cartId
	 * @param string $subject How the sentence begins, up to "which".
	 * @return string
	 */
	public static function describeClosedCart(array $closure, $subject) {

		if ($closure['type'] === 'order') {
			return $subject.' became order '.$closure['number'].' (order_id '.(int) $closure['id'].') and is closed. An order is not changed here. '
				.'To buy the same item again, changed or not, copy the line into the current cart with cbx_shop_copy_cart_line (the copy goes into the current cart) or use cbx_shop_reorder; then cbx_shop_add_to_cart.';
		}

		if ($closure['type'] === ConfigboxSavedCarts::DOC_TYPE) {
			return $subject.' is a saved cart and stays as it was saved. To go on with it, the customer opens it in their customer area, under Saved carts. '
				.'To work on one item, copy the line into the current cart with cbx_shop_copy_cart_line, change the copy and call cbx_shop_add_to_cart for it.';
		}

		return $subject.' became quote '.$closure['number'].' (quote_id '.(int) $closure['id'].') and is closed - the quote is a frozen copy and stays as it is. '
			.'To change what was quoted, call cbx_shop_revise_quote with quote_id '.(int) $closure['id'].': it puts the quote\'s lines into the current cart, where you change them and request a new quote. '
			.'To work on just this item, copy it into the current cart with cbx_shop_copy_cart_line (cart_position_id of this line), change the copy and call cbx_shop_add_to_cart for it.';
	}

	/**
	 * Puts the copy of a closed cart's line into the customer's current cart and says so.
	 *
	 * @param array $result  What cbx_shop_copy_cart_line answered.
	 * @param array $closure What the source line's cart became.
	 * @return array
	 */
	protected static function moveCopyToCurrentCart(array $result, array $closure) {

		$currentCartId = ConfigboxStorefrontCommerceHelper::getOpenCartId((int) self::$userId);

		if (!$currentCartId) {
			return $result;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_cart_positions` SET `cart_id` = ? WHERE `id` = ? AND `cart_id` = ?",
			array($currentCartId, (int) $result['cartPositionId'], (int) $closure['cartId']));
		$db->query();

		if (isset($result['configuration']) && is_array($result['configuration'])) {
			$result['configuration']['cartId'] = $currentCartId;
		}

		$result['cartId'] = $currentCartId;
		$result['copiedFrom'] = array('cartId' => (int) $closure['cartId'], $closure['type'].'Number' => $closure['number'], $closure['type'].'Id' => (int) $closure['id']);
		$result['note'] = 'The line you copied belongs to '.$closure['type'].' '.$closure['number'].', which stays as it is. The copy is a new configuration in the customer\'s current cart ('.$currentCartId.') and is NOT in the cart yet: '
			.'change it with cbx_shop_set_selection, then cbx_shop_add_to_cart. cbx_shop_get_product lists every question of the product with its answers.';

		return $result;
	}

	/**
	 * Points the session at this customer's most recent cart, so consecutive tool calls share one.
	 *
	 * THE SAME STATELESSNESS PROBLEM AS persistConfiguration(), one level up. Which cart is "the"
	 * cart is a SESSION pointer (`ConfigboxModelCart::getSessionCartId()`); a cart row itself carries
	 * no "this is the open one" flag. `ensureProperCartEnvironment()` reads that pointer and, finding
	 * nothing, creates a new cart. In a browser the cookie carries the pointer; over MCP every call
	 * started with an empty session, so EVERY CALL CREATED A NEW CART - one customer ended up with a
	 * row per request, `add_to_cart` finished a position into cart N, and the `get_cart` that followed
	 * built cart N+1 and reported it empty.
	 *
	 * Restoring the pointer from durable state fixes it without touching the product's rules: the
	 * customer's newest cart is offered, and `ensureProperCartEnvironment()` still applies its own
	 * guards to it - the cart must exist, belong to this user, and still accept additions
	 * (`isPermittedAction('addToOrder')`, which is what keeps a checked-out cart from being added to).
	 * If any guard rejects it, a fresh cart is created exactly as before - and because that new cart is
	 * then the newest, the following call finds it. So this widens nothing: it only recovers the
	 * pointer a browser would have kept.
	 *
	 * Only for a customer-bound connection. The anonymous public tier is read-only and shares one
	 * user, so it has no cart of its own to restore.
	 *
	 * @return void
	 */
	protected static function restoreCartContext() {

		if (!self::$bound || !self::$userId) {
			return;
		}

		try {

			$db = KenedoPlatform::getDb();

			$db->setPreparedQuery("SELECT `id` FROM `#__cbx_carts` WHERE `user_id` = ? AND COALESCE(`cbx_closed_doc_type`, '') <> 'saved' ORDER BY `id` DESC LIMIT 1", array((int) self::$userId));
			$cartId = (int) $db->loadResult();

			if (!$cartId) {
				return;
			}

			$cartModel = KenedoModel::getModel('ConfigboxModelCart');

			// ONLY a cart that still accepts additions. Once a cart is checked out its order status
			// takes it out of `addToOrder`, and pointing at it would show the customer their COMPLETED
			// ORDER as their current basket - `get_cart` reads the pointer directly, it does not go
			// through ensureProperCartEnvironment()'s guards. Leaving the pointer unset instead makes
			// the next write create a fresh cart, which is what starting a new basket after a checkout
			// should do; and a read simply finds nothing, which is true.
			$cart = $cartModel->getCartData($cartId);

			if (!$cart || ConfigboxPermissionHelper::isPermittedAction('addToOrder', $cart) == false) {
				return;
			}

			$cartModel->setSessionCartId($cartId);
		}
		catch (Throwable $e) {
			// Not fatal: without the pointer the task simply creates a cart, which is the old behaviour.
			KLog::log('Storefront MCP could not restore the cart context for user '.self::$userId.': '.$e->getMessage(), 'error');
		}
	}

	/**
	 * Writes the position's selections to the database, so the next call can find them.
	 *
	 * WHY THIS IS HERE AT ALL. ConfigBox keeps an in-progress configuration in the SESSION
	 * (`ConfigboxConfiguration::setSelection()` ends in `storeSelectionsInSession()`), and only
	 * flushes it to `#__cbx_cart_position_configurations` when the position is FINISHED - the
	 * `onConfigBoxAddToCart` observer. That works in a browser, where a cookie carries the session
	 * from one call to the next.
	 *
	 * MCP has no cookie. Every tool call is its own request with its own empty session, so a
	 * selection written in one call was gone by the next: `set_selection` answered `accepted: true`,
	 * and the following `get_configuration` showed the question unanswered again. The configuration
	 * could never be completed, so `add_to_cart` always refused with "you have to make a choice for
	 * these required questions". A write that reports success and persists nothing is the worst shape
	 * a bug can take, and it made the whole multi-call configurator surface unusable.
	 *
	 * Flushing here closes it: the read path already prefers the session and falls back to the DB
	 * (`ConfigboxConfiguration::__construct`), so the next call - with its empty session - loads
	 * exactly what this one stored. `storeSelectionsInDb()` clears the session copy itself, which is
	 * right for a surface that has no session to keep.
	 *
	 * Deliberately NOT done for `preview_selection` (a what-if must leave no trace; its simulated
	 * values are excluded from `getSelections(false)` anyway) or for `add_to_cart` (finishing already
	 * stores through the observer).
	 *
	 * Scope: this fixes the MCP surface. A cookie-less client of the runtime HTTP API has the same
	 * property and the same remedy; it is not addressed here because a browser passes the position id
	 * too, so "an explicit position id" cannot distinguish the two - and a DB write per selection on
	 * the browser's hot path would be a real cost.
	 *
	 * @param int $positionId
	 * @return void
	 */
	protected static function persistConfiguration($positionId) {

		$positionId = (int) $positionId;

		if (!$positionId) {
			return;
		}

		try {
			ConfigboxConfiguration::getInstance($positionId)->storeSelectionsInDb();
		}
		catch (Throwable $e) {
			// The tool itself succeeded; losing durability is worth logging, not worth turning a
			// successful selection into an error the caller cannot act on.
			KLog::log('Storefront MCP could not persist the configuration of cart position '.$positionId.': '.$e->getMessage(), 'error');
		}
	}

	/**
	 * Turns the JSON envelope a runtime task echoes into the tool's return - the `data` on success,
	 * an Exception carrying the API's own message on failure.
	 *
	 * @param string $raw  The captured task output.
	 * @param string $name The tool, for the error.
	 * @return array
	 * @throws Exception
	 */
	protected static function unwrap($raw, $name, array $args = array()) {

		$decoded = json_decode((string) $raw, true);

		if (!is_array($decoded)) {
			throw new Exception('"'.$name.'" got an unreadable response from the store: '.substr((string) $raw, 0, 200));
		}

		// The cbx-api envelope: a 2xx carries `data`; a failure carries `errors` (and no `data`).
		if (isset($decoded['errors']) && $decoded['errors']) {
			$first = $decoded['errors'][0];
			$message = isset($first['message']) ? $first['message'] : (isset($first['code']) ? $first['code'] : 'The store refused the request.');
			throw new Exception(self::actionable($name, $decoded['errors'], (string) $message, $args));
		}

		$data = array_key_exists('data', $decoded) ? $decoded['data'] : $decoded;

		// A 2xx envelope whose `data` is empty is not a result an agent can act on, and handing it
		// back is the worst of the available options: it reaches the client as a successful tool call
		// that returned nothing, which reads as "the operation worked" and gets built upon. Seen once
		// in probing - a task echoed `{"data":""}` and the connection was told its write had gone
		// through. Every storefront tool returns a populated object on success, so an empty payload
		// here always means the task did not do what was asked.
		if (!is_array($data) || !$data) {
			throw new Exception('"'.$name.'" got an empty response from the store, so it is not known whether anything happened. Please read the current state back before retrying.');
		}

		return $data;
	}

	/**
	 * The product list. No runtime task offers one, so this queries the published products directly
	 * and projects each through the SAME group-aware projection the runtime uses - so prices appear
	 * or are withheld exactly as they would in the configurator for this customer.
	 *
	 * @return array
	 */
	/**
	 * The catalogue of extra information sources for one product.
	 *
	 * Describes rather than returns: an agent gets each source's id, title and description and decides
	 * what is worth reading, instead of being handed every manual the shop publishes. The `mode` the
	 * site declared is deliberately NOT exposed - inline versus fetch is about the cost of a chat
	 * prompt's cached prefix, which is none of an MCP caller's business, and both are readable here.
	 *
	 * @param int $productId
	 * @return array
	 */
	protected static function listProductInformation($productId) {

		$sources = array();

		foreach (ConfigboxChatAdvisorHelper::getProductInformationSources($productId) as $source) {

			$entry = array(
				'id'          => $source['id'],
				'title'       => $source['title'],
				'description' => $source['description'],
			);

			if ($source['mode'] === 'fetch' && $source['query'] !== '') {
				$entry['query'] = $source['query'];
			}

			$sources[] = $entry;

		}

		return array(
			'productId' => (int) $productId,
			'sources'   => $sources,
			'note'      => count($sources)
				? 'Read one with cbx_shop_get_product_information. These are NOT part of the product structure - '
					.'they are what this store knows on top of it.'
				: 'This store publishes no extra product information. Answer from the product structure, and say '
					.'what you do not know rather than filling it in.',
		);

	}

	/**
	 * The catalog search's hits, as cbx_shop_list_products' entries.
	 *
	 * The search answers from an index built for everybody, so its hits are only CANDIDATES: each is
	 * kept only if this tool would list it anyway (published), and projected under the same
	 * impersonation as listProducts(), so the customer group's price gate holds. Over-fetches, because
	 * candidates dropped here must not shrink the result below $limit.
	 *
	 * @param string $query
	 * @param int $limit
	 * @return array {query, products, total, searchedBy, matchedLanguage}
	 * @throws Exception
	 */
	protected static function searchProducts($query, $limit) {

		// An MCP client calls one endpoint, whatever language its customer writes in, and the request
		// carries the store's default language. So a query that finds nothing in that language is tried
		// in the store's other languages - "werkbank" on a store whose default is English. The entries
		// still come in the request's language: they are the same products.
		$language = KText::getLanguageTag();
		$search = ConfigboxCatalogSearchHelper::search($query, $language, max(100, $limit * 4));

		if (!count($search['hits'])) {
			foreach (KenedoLanguageHelper::getActiveLanguageTags() as $other) {
				if ($other === $language) {
					continue;
				}
				$search = ConfigboxCatalogSearchHelper::search($query, $other, max(100, $limit * 4));
				if (count($search['hits'])) {
					$language = $other;
					break;
				}
			}
		}

		$ids = array();

		foreach ($search['hits'] as $hit) {
			$ids[] = (int) $hit['productId'];
		}

		$published = array();

		if (count($ids)) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `id` FROM `#__cbx_products` WHERE `published` = 1 AND `id` IN (:ids)", array('ids' => $ids));
			$published = array_flip(array_map('intval', (array) $db->loadResultList()));
		}

		$snapshot = ConfigboxUserHelper::getUserIdSnapshot();

		try {

			if (self::$userId > 0) {
				ConfigboxUserHelper::setUserId(self::$userId);
			}

			$products = array();

			foreach ($ids as $id) {

				if (!isset($published[$id])) {
					continue;
				}

				$product = ConfigboxCacheHelper::getProduct($id);

				if ($product) {
					// The catalogue's entry, as the tool says: with the description, the page and the picture.
					$products[] = ConfigboxStorefrontCatalogHelper::projectProduct($product);
				}

				if (count($products) >= $limit) {
					break;
				}

			}

			return array('query' => $query, 'products' => $products, 'total' => count($products), 'searchedBy' => $search['searchedBy'], 'matchedLanguage' => $language);

		}
		finally {
			ConfigboxUserHelper::restoreUserIdSnapshot($snapshot);
		}

	}

	// ================================================================================================
	// What makes the tools usable by an assistant that has only their descriptions
	// ================================================================================================

	/**
	 * What a question takes, said per question: `selectionFormat`.
	 *
	 * A custom question type states its own format (ConfigboxQuestion::getSelectionFormatHint()); the
	 * built-in ones never did, because a browser's inputs cannot send anything else. An assistant can:
	 * it sent two answer ids for a checkbox, a word for a number and a file name for an upload, and
	 * was told `accepted: true` for the last two. So the built-in types say it here, on the MCP
	 * surface, where the reader has nothing but this text.
	 *
	 * @param array $question One projected question (ConfigboxConfiguratorApiHelper::projectQuestion()).
	 * @return string '' when the question already says it, or the type is not a built-in one.
	 */
	public static function getSelectionFormat(array $question) {

		if (!empty($question['selectionFormat']) || !empty($question['selectionSchema'])) {
			return '';
		}

		$type = isset($question['type']) ? (string) $question['type'] : '';
		$constraints = (isset($question['constraints']) && is_array($question['constraints'])) ? $question['constraints'] : array();
		$restriction = isset($constraints['inputRestriction']) ? (string) $constraints['inputRestriction'] : '';

		$bounds = '';

		if (isset($constraints['min']) && isset($constraints['max'])) {
			$bounds = ' from '.$constraints['min'].' to '.$constraints['max'];
		}
		elseif (isset($constraints['min'])) {
			$bounds = ' of at least '.$constraints['min'];
		}
		elseif (isset($constraints['max'])) {
			$bounds = ' of at most '.$constraints['max'];
		}

		switch ($type) {

			case 'radiobuttons':
			case 'dropdown':
			case 'images':
				return 'One answer id from `answers`.';

			case 'checkbox':
				return 'One answer id from `answers` - one at a time, not a list. Empty to untick.';

			case 'choices':

				if (!empty($question['choices'])) {
					return 'One of `choices`, exactly as written there.';
				}

				return !empty($question['answers']) ? 'One answer id from `answers`.' : 'Free text.';

			case 'textbox':
			case 'textarea':

				if ($restriction === 'integer') {
					return 'A whole number'.$bounds.', digits only, e.g. 300.';
				}

				if ($restriction === 'decimal') {
					return 'A number'.$bounds.' with a point as the decimal separator, e.g. 12.5.';
				}

				return 'Free text.';

			case 'slider':
				return 'A number'.$bounds.(isset($constraints['steps']) ? ', in steps of '.$constraints['steps'] : '').'.';

			case 'calendar':
				return 'A date as YYYY-MM-DD'.$bounds.'.';

			case 'colorpicker':
				return 'A colour as #RRGGBB, e.g. #CC0000.';

			case 'ralcolorpicker':
				return 'A RAL colour code, e.g. 3020.';

			case 'upload':

				$limits = array();

				if (!empty($constraints['extensions'])) {
					$limits[] = 'file types: '.$constraints['extensions'];
				}

				if (!empty($constraints['maxSizeMb'])) {
					$limits[] = 'up to '.$constraints['maxSizeMb'].' MB';
				}

				return 'A file, given as the address the store downloads it from: {"url": "https://example.com/logo.png"}'
					.(count($limits) ? ' ('.implode(', ', $limits).')' : '').'. '
					.'The address must be http or https and reachable from the public internet without signing in; the store checks what the file really is. '
					.'A bare file name is refused - you cannot hand over a file itself. If the customer has the file only on their own device, leave the question open and tell them to add it on the product\'s page in the shop.';
		}

		return '';
	}

	/**
	 * Refuses what an assistant can send and a browser cannot, with a sentence that says what the
	 * question takes. Before the task runs, for the commit and the what-if alike.
	 *
	 * @param string $name
	 * @param int    $questionId
	 * @param string $selection
	 * @return void
	 * @throws Exception
	 */
	protected static function checkSelection($name, $questionId, $selection) {

		if ($questionId < 1 || $selection === '') {
			return;
		}

		try {

			if (ConfigboxQuestion::questionExists($questionId) == false) {
				return;
			}

			$question = ConfigboxQuestion::getQuestion($questionId);
			$type = (string) $question->getType();
			$restriction = (string) $question->input_restriction;

		}
		catch (Throwable $e) {
			// The task has its own checks and its own words for a question it cannot load.
			return;
		}

		$title = '"'.(string) $question->title.'" (question '.$questionId.')';

		if ($type === 'upload') {

			$url = ConfigboxRemoteFileHelper::getDownloadUrl($selection);

			if ($url === null) {
				// A stored record is never echoed: it names where the file lies on the server.
				$sent = is_array(json_decode($selection, true)) ? 'what was sent' : '"'.substr($selection, 0, 80).'"';

				throw new Exception($title.' takes a file, and '.$sent.' is not one: a file name or a text cannot be stored. '
					.'Give the address the store can download the file from instead, as {"url": "https://example.com/logo.png"} (http or https, publicly reachable). '
					.'If the customer has the file only on their own device, leave the question open and tell them to add it on the product\'s page in the shop.');
			}

			try {
				// The form of the address, before anything is asked of the network.
				ConfigboxRemoteFileHelper::parseUrl($url);
			}
			catch (ConfigboxRemoteFileException $e) {
				throw new Exception($title.': '.$e->getMessage().' NOTHING WAS STORED.');
			}

			return;

		}

		if (($type === 'textbox' || $type === 'textarea') && $restriction === 'integer' && !preg_match('/^-?\d+$/', $selection)) {
			throw new Exception($title.' takes a whole number, digits only (e.g. 300). "'.$selection.'" is not one.');
		}

		if (($type === 'textbox' || $type === 'textarea') && $restriction === 'decimal' && !preg_match('/^-?\d+(\.\d+)?$/', $selection)) {
			throw new Exception($title.' takes a number with a point as the decimal separator (e.g. 12.5). "'.$selection.'" is not one.');
		}

		if ($type === 'slider' && !is_numeric($selection)) {
			throw new Exception($title.' takes a number. "'.$selection.'" is not one.');
		}

		if ($type === 'calendar' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $selection)) {
			throw new Exception($title.' takes a date as YYYY-MM-DD (e.g. '.date('Y-m-d', time() + 14 * 86400).'). "'.$selection.'" is not in that form.');
		}

		if ($type === 'colorpicker' && !preg_match('/^#[0-9a-fA-F]{6}$/', $selection)) {
			throw new Exception($title.' takes a colour as #RRGGBB (e.g. #CC0000). "'.$selection.'" is not in that form.');
		}
	}

	/**
	 * The same check for the assistant in the visitor's browser (Rovexo\CbxCore\Agents\WebMcp).
	 *
	 * @param int    $questionId
	 * @param string $selection
	 * @return string What is wrong with the form of the selection; '' when nothing is
	 */
	public static function getSelectionProblem($questionId, $selection) {
		try {
			static::checkSelection('', (int) $questionId, (string) $selection);
		}
		catch (Exception $e) {
			return $e->getMessage();
		}
		return '';
	}

	/**
	 * A refusal of the runtime, with what an assistant needs to act on it.
	 *
	 * The runtime's sentences are written for a client that reads error CODES and has the product on
	 * screen. An assistant has the sentence alone, so: the open questions are named where the store
	 * only announces them, an unknown answer comes with the answers there are, and a refusal by a rule
	 * points at the tool that explains the rule.
	 *
	 * @param string $name    The tool.
	 * @param array  $errors  The envelope's errors.
	 * @param string $message The first one's message.
	 * @param array  $args    What the assistant sent.
	 * @return string
	 */
	protected static function actionable($name, array $errors, $message, array $args) {

		$code = isset($errors[0]['code']) ? (string) $errors[0]['code'] : '';
		$questionId = isset($args['question_id']) ? (int) $args['question_id'] : 0;

		// "…for these required questions:" - and the questions are the errors that follow.
		if ($code === 'CONFIGURATION_INCOMPLETE') {

			$open = array();

			foreach (array_slice($errors, 1) as $error) {
				$id = isset($error['meta']['questionId']) ? (int) $error['meta']['questionId'] : 0;
				$open[] = '"'.(isset($error['message']) ? (string) $error['message'] : '?').'"'.($id ? ' (question '.$id.')' : '');
			}

			return 'This configuration is not complete, so it cannot go into the cart. Still to answer: '
				.(count($open) ? implode(', ', $open) : 'see openQuestions in cbx_shop_get_configuration')
				.'. Answer '.(count($open) === 1 ? 'it' : 'them').' with cbx_shop_set_selection and call '.$name.' again.';
		}

		if ($code === 'UNKNOWN_ANSWER' && $questionId) {
			return rtrim($message, '.').'. '.self::describeAccepted($questionId);
		}

		if ($code === 'ANSWER_NOT_SELECTABLE') {
			return str_replace('Use explainQuestion to see', 'cbx_shop_explain_question (same cart_position_id and question_id) says', $message);
		}

		if ($code === 'SELECTION_REJECTED') {
			return rtrim($message, '.').'. If a rule hides this question or disables the answer, cbx_shop_explain_question (same cart_position_id and question_id) names the selections that would change that; cbx_shop_get_configuration with include_availability:true lists what can be selected right now.';
		}

		if ($code === 'ALREADY_FINISHED') {
			return 'This configuration is already in the cart. To change it, reopen it with cbx_shop_edit_cart_line, change it, and add it again.';
		}

		return $message;
	}

	/**
	 * @param int $questionId
	 * @return bool Whether the question is the stock file upload type
	 */
	protected static function isUploadQuestion($questionId) {

		try {
			return ($questionId > 0 && ConfigboxQuestion::questionExists($questionId) && ConfigboxQuestion::getQuestion($questionId) instanceof ConfigboxQuestionUpload);
		}
		catch (Throwable $e) {
			return false;
		}

	}

	/**
	 * Downloads the file an assistant named for a file upload question and stores it like an uploaded
	 * one. What goes on to the task is the stored record, so the runtime sees what a browser upload
	 * leaves behind.
	 *
	 * Only here, for a tool call: the runtime API itself does not download anything for a visitor's
	 * browser.
	 *
	 * @param int    $questionId
	 * @param int    $positionId
	 * @param string $selection  {"url": "https://…"} - checkSelection() made sure of that
	 * @return array{selection: string, questionId: int, positionId: int, name: string, source: string, sizeBytes: int}
	 * @throws Exception saying what went wrong: address not allowed, not reachable, too big, wrong type
	 * @see ConfigboxQuestionUpload::takeFromUrl
	 */
	protected static function takeUpload($questionId, $positionId, $selection) {

		/** @var ConfigboxQuestionUpload $question */
		$question = ConfigboxQuestion::getQuestion($questionId);
		$title = '"'.(string) $question->title.'" (question '.$questionId.')';
		$url = (string) ConfigboxRemoteFileHelper::getDownloadUrl($selection);

		if ($positionId < 1) {
			throw new Exception('"cbx_shop_set_selection" needs the "cart_position_id" argument.');
		}

		try {
			$record = $question->takeFromUrl($url, $positionId);
		}
		catch (ConfigboxRemoteFileException $e) {

			KLog::log('Storefront MCP: the file for question '.$questionId.' was not taken from '.ConfigboxRemoteFileHelper::describeSource($url).' ('.$e->getReason().'): '.$e->getMessage(), 'debug');

			// On record with where it should have come from: an address that is not allowed is worth seeing.
			self::logUpload($questionId, $positionId, (string) $question->title, ConfigboxRemoteFileHelper::describeSource($url), ConfigboxAgentLogHelper::OUTCOME_REFUSED, $e->getMessage());

			throw new Exception($title.': '.$e->getMessage().' NOTHING WAS STORED - the question is as it was.');

		}

		$data = json_decode($record, true);

		return array(
			'selection'  => $record,
			'questionId' => $questionId,
			'positionId' => $positionId,
			'name'       => (string) $data['name'],
			'source'     => (string) $data['source'],
			'sizeBytes'  => isset($data['size']) ? (int) $data['size'] : 0,
		);

	}

	/**
	 * Removes a downloaded file whose selection the store refused.
	 *
	 * @param array $taken From takeUpload()
	 */
	protected static function dropUpload(array $taken) {

		try {
			ConfigboxQuestion::getQuestion($taken['questionId'])->discardTakenFile($taken['selection'], $taken['positionId']);
		}
		catch (Throwable $e) {
			KLog::log('Storefront MCP could not remove the downloaded file of question '.$taken['questionId'].': '.$e->getMessage(), 'warning');
		}

	}

	/**
	 * Says in the answer what was stored - or, when the store did not take the selection after all
	 * (it asked for a confirmation first), removes the file and says that.
	 *
	 * @param array $taken  From takeUpload()
	 * @param array $result The tool's answer
	 * @return array
	 */
	protected static function reportUpload(array $taken, array $result) {

		$stored = '';

		try {
			$stored = (string) ConfigboxConfiguration::getInstance($taken['positionId'])->getSelection($taken['questionId']);
		}
		catch (Throwable $e) {
			// Reported as stored below only when it can be seen to be.
		}

		$data = json_decode($taken['selection'], true);

		$storedName = ConfigboxQuestionUpload::getStoredFileName($data);

		if ($stored === '' || $storedName === null || strpos($stored, $storedName) === false) {

			self::dropUpload($taken);

			$result['uploadNote'] = 'The file was downloaded and fits the question, but the selection was not stored yet (see above). Send the same call again once that is settled - the store downloads the file again.';

			return $result;

		}

		$result['uploadedFile'] = array(
			'name'      => $taken['name'],
			'sizeBytes' => $taken['sizeBytes'],
			'type'      => isset($data['type']) ? (string) $data['type'] : '',
			'source'    => $taken['source'],
		);

		$title = '';

		try {
			$title = (string) ConfigboxQuestion::getQuestion($taken['questionId'])->title;
		}
		catch (Throwable $e) {
			// The entry says where the file came from either way.
		}

		self::logUpload($taken['questionId'], $taken['positionId'], $title, $taken['source'], ConfigboxAgentLogHelper::OUTCOME_OK, null);

		return $result;

	}

	/**
	 * The activity log's entry for a file given as an address: which question, and where from - host
	 * and path, never the query string. Kept at the level of changes, where a single selection is not.
	 *
	 * @param int         $questionId
	 * @param int         $positionId
	 * @param string      $questionTitle
	 * @param string      $source   Host and path
	 * @param string      $outcome  ConfigboxAgentLogHelper::OUTCOME_OK or OUTCOME_REFUSED
	 * @param string|null $reason
	 */
	protected static function logUpload($questionId, $positionId, $questionTitle, $source, $outcome, $reason) {

		if (!self::getTokenId() || !self::isBound()) {
			return;
		}

		$params = array('source' => $source);

		if ($questionTitle !== '') {
			$params['question'] = $questionTitle;
		}

		ConfigboxAgentLogHelper::recordEvent(
			'upload_from_url',
			self::getTokenId(),
			self::getUserId(),
			$params,
			ConfigboxAgentLogHelper::SURFACE_STOREFRONT,
			$positionId ? array('type' => 'configuration', 'id' => $positionId, 'label' => $questionTitle) : array(),
			$outcome,
			$reason
		);

	}

	/**
	 * What a question accepts, as one sentence: its answers with their ids, or its choices.
	 *
	 * @param int $questionId
	 * @return string
	 */
	protected static function describeAccepted($questionId) {

		try {

			$question = ConfigboxQuestion::getQuestion($questionId);

			$choices = $question->getChoiceList();

			if (is_array($choices) && count($choices)) {
				return 'It takes one of these, exactly as written: "'.implode('", "', array_slice(array_map('strval', $choices), 0, 30)).'".';
			}

			$answers = array();

			foreach ((array) $question->answers as $answer) {
				if ($answer->published) {
					$answers[] = $answer->id.' = '.$answer->title;
				}
			}

			if (count($answers)) {
				return 'It takes ONE answer id. Its answers: '.implode('; ', array_slice($answers, 0, 30)).(count($answers) > 30 ? '; … (see cbx_shop_get_product)' : '').'.';
			}

		}
		catch (Throwable $e) {
			// Fall through to the general pointer.
		}

		return 'cbx_shop_get_product lists the answers of each question.';
	}

	/**
	 * The last touches on a runtime tool's answer, for a reader that has nothing else.
	 *
	 * @param string $name
	 * @param array  $result
	 * @return array
	 */
	protected static function polish($name, array $result) {

		// What each question takes.
		if (isset($result['pages']) && is_array($result['pages'])) {

			foreach ($result['pages'] as $p => $page) {

				foreach ((isset($page['questions']) && is_array($page['questions'])) ? $page['questions'] : array() as $q => $question) {

					$format = self::getSelectionFormat($question);

					if ($format !== '') {
						$result['pages'][$p]['questions'][$q]['selectionFormat'] = $format;
					}

					// Said by the format already, and wrong on every question that is not a text field.
					if (isset($question['constraints']['inputRestriction']) && $question['constraints']['inputRestriction'] === 'plaintext') {

						unset($result['pages'][$p]['questions'][$q]['constraints']['inputRestriction']);

						if (!count($result['pages'][$p]['questions'][$q]['constraints'])) {
							unset($result['pages'][$p]['questions'][$q]['constraints']);
						}
					}
				}
			}
		}

		// What the product looks like to a person - its description, page and picture - and the
		// pictures of its answers. See addPresentation().
		if (in_array($name, array('cbx_shop_get_product', 'cbx_shop_start_configuration'), true)) {
			$result = self::addPresentation($result);
		}

		// One address form: the customer is handed these.
		foreach (array('cartUrl', 'configuratorUrl') as $key) {
			if (isset($result[$key]) && is_string($result[$key]) && $result[$key] !== '') {
				$result[$key] = ConfigboxStorefrontCatalogHelper::absoluteUrl($result[$key]);
			}
		}

		if ($name === 'cbx_shop_edit_cart_line') {
			$result['note'] = 'This line is now OUT of the cart until you call cbx_shop_add_to_cart for cart position '
				.(isset($result['cartPositionId']) ? (int) $result['cartPositionId'] : '?').' again - do that also if you change nothing.'
				.' `configuration` shows only what is answered: cbx_shop_get_product lists every question of the product with its answers and what it takes.';
		}

		if ($name === 'cbx_shop_copy_cart_line') {
			$result['note'] = 'The copy is a new configuration that is NOT in the cart yet: change it with cbx_shop_set_selection, then cbx_shop_add_to_cart. cbx_shop_get_product lists every question of the product with its answers.';
		}

		if ($name === 'cbx_shop_get_cart' && isset($result['cartId'])) {

			$inProgress = self::getConfigurationsInProgress((int) $result['cartId']);

			if (count($inProgress)) {
				$result['inProgress'] = $inProgress;
			}
		}

		return $result;
	}

	/**
	 * Adds to a product structure what an assistant needs to DESCRIBE AND SHOW the product: its
	 * description, its page, its picture (`imageUrl`, `imageAlt`) - the same fields the catalogue
	 * tools give - and `imageUrl` on every answer the store gave a picture.
	 *
	 * The pictures are addresses, not image content: an assistant shows or opens an address when its
	 * person asks to see the product, and an answer of twenty colours stays a few hundred bytes
	 * instead of twenty embedded images in every reply.
	 *
	 * @param array $result The answer of cbx_shop_get_product or cbx_shop_start_configuration.
	 * @return array
	 */
	protected static function addPresentation(array $result) {

		// As THIS customer: the builder's price gate reads the current user.
		$snapshot = ConfigboxUserHelper::getUserIdSnapshot();

		try {

			if (self::$userId > 0) {
				ConfigboxUserHelper::setUserId(self::$userId);
			}

			if (isset($result['product']['id'])) {

				$product = ConfigboxCacheHelper::getProduct((int) $result['product']['id']);

				if ($product) {
					// The long form of the shared builder; what the runtime said (prices as this
					// configuration's customer sees them) is the same projection underneath.
					$result['product'] = ConfigboxStorefrontCatalogHelper::getProductDetails($product) + $result['product'];
				}
			}

			if (isset($result['pages']) && is_array($result['pages'])) {

				$answerIds = array();

				foreach ($result['pages'] as $page) {
					foreach ((isset($page['questions']) && is_array($page['questions'])) ? $page['questions'] : array() as $question) {
						foreach ((isset($question['answers']) && is_array($question['answers'])) ? $question['answers'] : array() as $answer) {
							if (isset($answer['id'])) {
								$answerIds[] = (int) $answer['id'];
							}
						}
					}
				}

				$images = ConfigboxStorefrontCatalogHelper::getAnswerImageUrls($answerIds);

				if (count($images)) {
					foreach ($result['pages'] as $p => $page) {
						foreach ((isset($page['questions']) && is_array($page['questions'])) ? $page['questions'] : array() as $q => $question) {
							foreach ((isset($question['answers']) && is_array($question['answers'])) ? $question['answers'] : array() as $a => $answer) {
								if (isset($answer['id'], $images[(int) $answer['id']])) {
									$result['pages'][$p]['questions'][$q]['answers'][$a]['imageUrl'] = $images[(int) $answer['id']];
								}
							}
						}
					}
				}
			}

		}
		catch (Throwable $e) {
			KLog::log('The storefront tools could not add a product\'s presentation: '.$e->getMessage(), 'warning');
		}
		finally {
			ConfigboxUserHelper::restoreUserIdSnapshot($snapshot);
		}

		return $result;
	}

	/**
	 * The configurations of a cart that are not in it: started, copied or reopened and not added.
	 *
	 * A line reopened for editing leaves the cart until it is added again, and nothing listed it - an
	 * assistant that lost track had taken a line away from its customer without a trace.
	 *
	 * @param int $cartId
	 * @return array[] cartPositionId, productId, title, note
	 */
	protected static function getConfigurationsInProgress($cartId) {

		$out = array();

		try {

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `id`, `prod_id` FROM `#__cbx_cart_positions` WHERE `cart_id` = ? AND `finished` <> '1' ORDER BY `id` DESC LIMIT 20", array((int) $cartId));
			$rows = (array) $db->loadObjectList();

			foreach ($rows as $row) {

				$product = ConfigboxCacheHelper::getProduct((int) $row->prod_id);

				$out[] = array(
					'cartPositionId' => (int) $row->id,
					'productId'      => (int) $row->prod_id,
					'title'          => $product ? (string) $product->title : '',
					'note'           => 'Not in the cart. cbx_shop_get_configuration shows it; cbx_shop_add_to_cart adds it.',
				);
			}

		}
		catch (Throwable $e) {
			KLog::log('Storefront MCP could not list the configurations in progress of cart '.(int) $cartId.': '.$e->getMessage(), 'warning');
		}

		return $out;
	}

	protected static function listProducts(array $args = array()) {

		// Impersonate for the length of the read, so projectProduct's price gate resolves against
		// THIS customer's group. Snapshot/restore keeps it from leaking into anything after.
		$snapshot = ConfigboxUserHelper::getUserIdSnapshot();

		try {

			if (self::$userId > 0) {
				ConfigboxUserHelper::setUserId(self::$userId);
			}

			return ConfigboxStorefrontCatalogHelper::search(
				isset($args['query']) ? (string) $args['query'] : '',
				isset($args['limit']) ? (int) $args['limit'] : 0,
				isset($args['offset']) ? (int) $args['offset'] : 0
			);

		}
		finally {
			ConfigboxUserHelper::restoreUserIdSnapshot($snapshot);
		}
	}

}
