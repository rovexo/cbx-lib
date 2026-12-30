<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The agent activity log: what AI agents did in this store, in words a person reads.
 *
 * WHAT IS LOGGED. Every tool call that arrives through the MCP server - a customer's own assistant
 * shopping as them (`cbx_shop_*`), and an assistant working the back office (`cbx_*`) - becomes one
 * row: who it acted for, through which connection, what it did as a sentence ("Added Workbench to the
 * cart"), what it was about (a product, a configuration, a quote, an order), how it ended (done,
 * refused, failed, waiting for approval), the money involved, and a trimmed copy of the arguments.
 *
 * ONE MAP DECIDES EVERYTHING ABOUT A TOOL. getToolMap() gives each tool its level, its kind, its
 * category and its sentences. A tool that is missing there is still recorded (as a change, under its
 * own name) and getUnmappedTools() names it - the suite fails on a non-empty answer, so a new tool
 * cannot ship without somebody deciding how it reads.
 *
 * THE LEVELS decide what is WRITTEN (the store setting `agent_log_level`). 1 = what binds somebody
 * (an order, a quote, an approval, an account request, something deleted for good), 2 = also what
 * changes something (the cart, a configuration started, an address, a record written), 3 = also
 * every single selection and every look-up (previews, reads, lists, searches).
 *
 * THE CATEGORIES decide what a list SHOWS (getCategoryLabels(): "Orders, quotes and approvals",
 * "Configurator selections", "Product details", ...): the reader ticks them in the "Show" menu. A
 * row's category is not stored - it follows from its `tool` through the map, so rows written before
 * the categories existed filter the same way. Rows of a tool the map does not know are "Other".
 *
 * WHERE IT IS CALLED. ConfigboxMcpHelper::callTool() - the one place every tools/call passes, on
 * stdio and HTTP alike - calls recordCall() after the tool ran or refused. Recording never throws:
 * a log line that cannot be written is a warning in the log, never a failed tool call.
 *
 * WHO SEES WHAT. The back office sees everything (find() without a scope). A customer sees the rows
 * of their own shop user and nothing else: findForUser() puts the user id into the query itself, so
 * no caller can forget it.
 *
 * It replaces #__configbox_api_token_activity and the recording half of ConfigboxApiActivityHelper.
 *
 * @see helpers/updates/3.8.55.php  the table
 * @see docs/technical/com_configbox_agent_activity_log.md
 */
class ConfigboxAgentLogHelper {

	const LEVEL_COMMITMENTS = 1;
	const LEVEL_CHANGES = 2;
	const LEVEL_EVERYTHING = 3;

	const OUTCOME_OK = 'ok';
	const OUTCOME_REFUSED = 'refused';
	const OUTCOME_ERROR = 'error';
	const OUTCOME_PARKED = 'parked';

	const SURFACE_STOREFRONT = 'storefront';
	const SURFACE_ADMIN = 'admin';
	const SURFACE_ACCOUNT = 'account';
	/** The back-office assistant panel: an administrator's own requests, run with their permissions. */
	const SURFACE_ASSISTANT = 'assistant';

	/** Rows a screen shows at a time. */
	const PAGE_SIZE = 50;

	/** The detail JSON is a help for reading, not an archive: past this it is cut to the essentials. */
	const MAX_DETAIL_BYTES = 6000;

	/** What stands in for a value that is nobody's business in a log. */
	const WITHHELD = '[withheld]';

	/** @var string One id per request, so the rows of one HTTP call can be told from the next. */
	protected static $requestId = '';

	/** @var array Lookups made while recording, kept for the request. */
	protected static $memo = array();

	// ================================================================================================
	// Settings
	// ================================================================================================

	/** @return int What is recorded: 1 what binds, 2 also changes, 3 also selections and look-ups. */
	public static function getRecordedLevel() {

		$level = (int) CbSettings::getInstance()->get('agent_log_level', self::LEVEL_CHANGES);

		return ($level < self::LEVEL_COMMITMENTS || $level > self::LEVEL_EVERYTHING) ? self::LEVEL_CHANGES : $level;
	}

	/** @return int Days an entry is kept; 0 = for good. */
	public static function getRetentionDays() {
		return max(0, (int) CbSettings::getInstance()->get('agent_activity_retention_days', 90));
	}

	/** @return int Days an entry of the finest level is kept; 0 = as long as the rest. */
	public static function getDetailRetentionDays() {
		return max(0, (int) CbSettings::getInstance()->get('agent_log_detail_retention_days', 14));
	}

	/** @return string[] level => what the store records at that setting, as the lists say it ("Recorded: ...") */
	public static function getRecordingLabels() {
		return array(
			self::LEVEL_COMMITMENTS => KText::_('AGENTLOG_RECORDS_1', 'orders, quotes, approvals, account requests and deletions'),
			self::LEVEL_CHANGES     => KText::_('AGENTLOG_RECORDS_2', 'orders, quotes, approvals, cart changes, configurations and other changes - not single selections and look-ups'),
			self::LEVEL_EVERYTHING  => KText::_('AGENTLOG_RECORDS_3', 'everything, including each configurator selection and every look-up'),
		);
	}

	// ================================================================================================
	// The categories - what a reader ticks in the "Show" menu
	// ================================================================================================

	/** The category of a tool the map does not know (a site's own tool). */
	const CATEGORY_OTHER = 'other';

	/** The category that is unticked until the reader ticks it: one row per answer chosen. */
	const CATEGORY_SELECTIONS = 'selections';

	/** @return string[] category => what it is called, in the order the menu offers them */
	public static function getCategoryLabels() {
		return array(
			'orders'             => KText::_('AGENTLOG_CAT_ORDERS', 'Orders, quotes and approvals'),
			'documents'          => KText::_('AGENTLOG_CAT_DOCUMENTS', 'Looking at orders and quotes'),
			'cart'               => KText::_('AGENTLOG_CAT_CART', 'Cart changes'),
			'viewing'            => KText::_('AGENTLOG_CAT_VIEWING', 'Viewing the cart and comparing configurations'),
			'configurations'     => KText::_('AGENTLOG_CAT_CONFIGURATIONS', 'Starting and changing configurations'),
			'selections'         => KText::_('AGENTLOG_CAT_SELECTIONS', 'Configurator selections'),
			'lookup_products'    => KText::_('AGENTLOG_CAT_LOOKUP_PRODUCTS', 'Product list and search'),
			'lookup_details'     => KText::_('AGENTLOG_CAT_LOOKUP_DETAILS', 'Product details'),
			'lookup_information' => KText::_('AGENTLOG_CAT_LOOKUP_INFORMATION', 'Product information and documents'),
			'customers'          => KText::_('AGENTLOG_CAT_CUSTOMERS', 'Customers and addresses'),
			'account'            => KText::_('AGENTLOG_CAT_ACCOUNT', 'Account and use of AI agents'),
			'connection'         => KText::_('AGENTLOG_CAT_CONNECTION', 'Connection turned off or limited'),
			'feedback'           => KText::_('AGENTLOG_CAT_FEEDBACK', 'Feedback and problem reports'),
			'records'            => KText::_('AGENTLOG_CAT_RECORDS', 'Back office records'),
			'maintenance'        => KText::_('AGENTLOG_CAT_MAINTENANCE', 'Back office maintenance'),
			self::CATEGORY_OTHER => KText::_('AGENTLOG_CAT_OTHER', 'The store\'s own tools'),
		);
	}

	/**
	 * How the "Show" menu groups the categories. A group with a `parent` label is one item with sub-items
	 * (looking up product info); the others are headings over their items.
	 *
	 * @param string $audience 'admin' | 'customer' - a customer's own list has no back office rows
	 * @return array[] group => label, categories, [nested]
	 */
	public static function getCategoryGroups($audience = 'admin') {

		$groups = array(
			'buying' => array(
				'label' => KText::_('AGENTLOG_GROUP_BUYING', 'Buying'),
				'categories' => array('orders', 'documents', 'cart', 'viewing'),
			),
			'configuring' => array(
				'label' => KText::_('AGENTLOG_GROUP_CONFIGURING', 'Configuring'),
				'categories' => array('configurations', 'selections'),
			),
			'lookup' => array(
				'label' => KText::_('AGENTLOG_GROUP_LOOKUP', 'Looking up product info'),
				'categories' => array('lookup_products', 'lookup_details', 'lookup_information'),
				'nested' => true,
			),
			'account' => array(
				'label' => KText::_('AGENTLOG_GROUP_ACCOUNT', 'Account'),
				'categories' => array('customers', 'account', 'connection', 'feedback'),
			),
			'backoffice' => array(
				'label' => KText::_('AGENTLOG_GROUP_BACKOFFICE', 'Back office'),
				'categories' => array('records', 'maintenance', self::CATEGORY_OTHER),
			),
		);

		if ($audience === 'customer') {
			// The store's own storefront tools can act for a customer; the back office never does.
			$groups['account']['categories'][] = self::CATEGORY_OTHER;
			unset($groups['backoffice']);
		}

		return $groups;
	}

	/**
	 * @param string $audience
	 * @return string[] The categories a list offers.
	 */
	public static function getOfferedCategories($audience = 'admin') {

		$out = array();

		foreach (self::getCategoryGroups($audience) as $group) {
			$out = array_merge($out, $group['categories']);
		}

		return $out;
	}

	/**
	 * What a list shows before its reader chose: everything but the configurator selections, which come
	 * one per answer and drown the rest.
	 *
	 * @param string $audience
	 * @return string[]
	 */
	public static function getDefaultCategories($audience = 'admin') {
		return array_values(array_diff(self::getOfferedCategories($audience), array(self::CATEGORY_SELECTIONS)));
	}

	/**
	 * The menu's "Only what changed something": what binds somebody or changes something.
	 *
	 * @param string $audience
	 * @return string[]
	 */
	public static function getImportantCategories($audience = 'admin') {
		return array_values(array_intersect(self::getOfferedCategories($audience), array('orders', 'cart', 'configurations', 'customers', 'account', 'connection', 'records', 'maintenance')));
	}

	/**
	 * The categories the store's recording setting leaves empty from now on: none of their tools is
	 * recorded at that level. Earlier rows may still be there - the menu says "not recorded", it does
	 * not take the choice away.
	 *
	 * @return string[]
	 */
	public static function getUnrecordedCategories() {

		$recorded = self::getRecordedLevel();
		$lowest = array();

		foreach (self::getToolMap() as $entry) {
			$category = $entry['category'];
			$lowest[$category] = isset($lowest[$category]) ? min($lowest[$category], (int) $entry['level']) : (int) $entry['level'];
		}

		// A site's own tool is a change when it writes and a look-up when it reads.
		$lowest[self::CATEGORY_OTHER] = self::LEVEL_CHANGES;

		$out = array();

		foreach ($lowest as $category => $level) {
			if ($level > $recorded) {
				$out[] = $category;
			}
		}

		return $out;
	}

	/**
	 * @param string $tool
	 * @return string The category of a tool; "other" for one the map does not know.
	 */
	public static function getCategoryOfTool($tool) {

		if (!isset(self::$memo['categoryOfTool'])) {
			self::$memo['categoryOfTool'] = array();
			foreach (self::getToolMap() as $name => $entry) {
				self::$memo['categoryOfTool'][$name] = $entry['category'];
			}
		}

		return isset(self::$memo['categoryOfTool'][$tool]) ? self::$memo['categoryOfTool'][$tool] : self::CATEGORY_OTHER;
	}

	/**
	 * The tools of some categories, for the query.
	 *
	 * @param string[] $categories
	 * @return string[]
	 */
	public static function getToolsOfCategories(array $categories) {

		$out = array();

		foreach (self::getToolMap() as $tool => $entry) {
			if (in_array($entry['category'], $categories, true)) {
				$out[] = $tool;
			}
		}

		return $out;
	}

	/**
	 * A "show" value from a request or the session, cleaned: the known categories in the menu's order.
	 * `none` is the reader's "nothing ticked" and stays so; anything unreadable is null (= the default).
	 *
	 * @param mixed  $value Comma-separated categories, `none`, or an array.
	 * @param string $audience
	 * @return string[]|null
	 */
	public static function cleanCategories($value, $audience = 'admin') {

		if (is_string($value)) {

			if (trim($value) === 'none') {
				return array();
			}

			$value = explode(',', $value);
		}

		if (!is_array($value)) {
			return null;
		}

		$asked = array_map('trim', array_filter($value, 'is_string'));
		$out = array_values(array_intersect(self::getOfferedCategories($audience), $asked));

		return $out ? $out : null;
	}

	/**
	 * A category choice as the request carries it.
	 *
	 * @param string[] $categories
	 * @return string
	 */
	public static function encodeCategories(array $categories) {
		return $categories ? implode(',', $categories) : 'none';
	}

	/**
	 * What the "Show" button says: everything, everything but one or two, the one or two ticked, or how
	 * many of how many.
	 *
	 * @param string[] $categories
	 * @param string   $audience
	 * @return string
	 */
	public static function describeCategories(array $categories, $audience = 'admin') {

		$offered = self::getOfferedCategories($audience);
		$labels = self::getCategoryLabels();
		$missing = array_values(array_diff($offered, $categories));

		if (!$missing) {
			return KText::_('AGENTLOG_SHOW_ALL', 'Everything');
		}

		if (!$categories) {
			return KText::_('AGENTLOG_SHOW_NOTHING', 'Nothing');
		}

		if (count($missing) === 1) {
			return sprintf(KText::_('AGENTLOG_SHOW_ALL_BUT', 'Everything except %s'), $labels[$missing[0]]);
		}

		if (count($categories) === 1) {
			return $labels[$categories[0]];
		}

		return sprintf(KText::_('AGENTLOG_SHOW_SOME', '%1$s of %2$s kinds'), count($categories), count($offered));
	}

	/** @return string[] outcome => what it is called */
	public static function getOutcomeLabels() {
		return array(
			self::OUTCOME_OK      => KText::_('AGENTLOG_OUTCOME_OK', 'Done'),
			self::OUTCOME_PARKED  => KText::_('AGENTLOG_OUTCOME_PARKED', 'Waiting for approval'),
			self::OUTCOME_REFUSED => KText::_('AGENTLOG_OUTCOME_REFUSED', 'Refused'),
			self::OUTCOME_ERROR   => KText::_('AGENTLOG_OUTCOME_ERROR', 'Failed'),
		);
	}

	/** @return string[] kind => what it is called */
	public static function getKindLabels() {
		return array(
			'order'         => KText::_('AGENTLOG_KIND_ORDER', 'Orders'),
			'quote'         => KText::_('AGENTLOG_KIND_QUOTE', 'Quotes'),
			'approval'      => KText::_('AGENTLOG_KIND_APPROVAL', 'Approvals'),
			'cart'          => KText::_('AGENTLOG_KIND_CART', 'Cart'),
			'configuration' => KText::_('AGENTLOG_KIND_CONFIGURATION', 'Configuring'),
			'catalog'       => KText::_('AGENTLOG_KIND_CATALOG', 'Browsing'),
			'customer'      => KText::_('AGENTLOG_KIND_CUSTOMER', 'Customers and addresses'),
			'account'       => KText::_('AGENTLOG_KIND_ACCOUNT', 'Account'),
			'connection'    => KText::_('AGENTLOG_KIND_CONNECTION', 'Connection'),
			'feedback'      => KText::_('AGENTLOG_KIND_FEEDBACK', 'Feedback and reports'),
			'record'        => KText::_('AGENTLOG_KIND_RECORD', 'Back office records'),
			'system'        => KText::_('AGENTLOG_KIND_SYSTEM', 'Back office maintenance'),
			'other'         => KText::_('AGENTLOG_KIND_OTHER', 'Other'),
		);
	}

	// ================================================================================================
	// The map
	// ================================================================================================

	/**
	 * Every tool: its level (what the store records), its kind (the icon), its category (the "Show"
	 * menu - a key of getCategoryLabels()), what it is about, and how it reads. `sentences` are tried in order; the first whose {placeholders} can all be filled is used,
	 * so the last one of each tool needs none. `parked` is said instead when the answer was "this
	 * waits for an approval".
	 *
	 * The placeholders: product, question, answer, quantity, count, query, code, quote, order,
	 * customer, company, decision, entity, id, label, name, status, source, document.
	 *
	 * The texts are language keys (frontend.ini: both the back office and the customer read them);
	 * the English here is what an install without a translation shows.
	 *
	 * @return array[] tool name => level, kind, category, subject, sentences, [parked]
	 */
	public static function getToolMap() {

		$c = self::LEVEL_COMMITMENTS;
		$m = self::LEVEL_CHANGES;
		$e = self::LEVEL_EVERYTHING;

		return array(

			// --- The storefront: browsing ---------------------------------------------------------
			'cbx_shop_list_products' => array('level' => $e, 'kind' => 'catalog', 'category' => 'lookup_products', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_SEARCH_PRODUCTS', 'Searched the products for “{query}”'),
				array('AGENTLOG_S_LIST_PRODUCTS', 'Looked through the products'),
			)),
			'cbx_shop_search_products' => array('level' => $e, 'kind' => 'catalog', 'category' => 'lookup_products', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_SEARCH_PRODUCTS', 'Searched the products for “{query}”'),
				array('AGENTLOG_S_LIST_PRODUCTS', 'Looked through the products'),
			)),
			'cbx_shop_get_product' => array('level' => $e, 'kind' => 'catalog', 'category' => 'lookup_details', 'subject' => 'product', 'sentences' => array(
				array('AGENTLOG_S_GET_PRODUCT', 'Looked up the details of {product}'),
				array('AGENTLOG_S_GET_PRODUCT_BARE', 'Looked up the details of a product'),
			)),
			'cbx_shop_list_product_information' => array('level' => $e, 'kind' => 'catalog', 'category' => 'lookup_information', 'subject' => 'product', 'sentences' => array(
				array('AGENTLOG_S_LIST_PRODUCT_INFORMATION', 'Looked up what there is to read about {product}'),
				array('AGENTLOG_S_LIST_PRODUCT_INFORMATION_BARE', 'Looked up what there is to read about a product'),
			)),
			'cbx_shop_get_product_information' => array('level' => $e, 'kind' => 'catalog', 'category' => 'lookup_information', 'subject' => 'product', 'sentences' => array(
				array('AGENTLOG_S_GET_PRODUCT_INFORMATION_QUERY', 'Looked up “{query}” in “{document}” of {product}'),
				array('AGENTLOG_S_GET_PRODUCT_INFORMATION_DOCUMENT', 'Looked up “{document}” of {product}'),
				// Rows written before the title was kept name the source by its id.
				array('AGENTLOG_S_GET_PRODUCT_INFORMATION', 'Read “{source}” about {product}'),
				array('AGENTLOG_S_GET_PRODUCT_INFORMATION_BARE', 'Read more about a product'),
			)),

			// --- The storefront: configuring ------------------------------------------------------
			'cbx_shop_start_configuration' => array('level' => $m, 'kind' => 'configuration', 'category' => 'configurations', 'subject' => 'configuration', 'sentences' => array(
				array('AGENTLOG_S_START_CONFIGURATION', 'Started configuring {product}'),
				array('AGENTLOG_S_START_CONFIGURATION_BARE', 'Started configuring a product'),
			)),
			'cbx_shop_get_configuration' => array('level' => $e, 'kind' => 'configuration', 'category' => 'selections', 'subject' => 'configuration', 'sentences' => array(
				array('AGENTLOG_S_GET_CONFIGURATION', 'Checked the configuration of {product}'),
				array('AGENTLOG_S_GET_CONFIGURATION_BARE', 'Checked a configuration'),
			)),
			'cbx_shop_set_selection' => array('level' => $e, 'kind' => 'configuration', 'category' => 'selections', 'subject' => 'configuration', 'sentences' => array(
				array('AGENTLOG_S_SET_SELECTION', 'Chose {question}: {answer}'),
				array('AGENTLOG_S_CLEAR_SELECTION', 'Cleared {question}'),
				array('AGENTLOG_S_SET_SELECTION_BARE', 'Made a selection'),
			)),
			'cbx_shop_preview_selection' => array('level' => $e, 'kind' => 'configuration', 'category' => 'selections', 'subject' => 'configuration', 'sentences' => array(
				array('AGENTLOG_S_PREVIEW_SELECTION', 'Tried {question}: {answer} without choosing it'),
				array('AGENTLOG_S_PREVIEW_SELECTION_BARE', 'Tried a selection without choosing it'),
			)),
			'cbx_shop_explain_question' => array('level' => $e, 'kind' => 'configuration', 'category' => 'selections', 'subject' => 'configuration', 'sentences' => array(
				array('AGENTLOG_S_EXPLAIN_QUESTION', 'Checked what is possible for {question}'),
				array('AGENTLOG_S_EXPLAIN_QUESTION_BARE', 'Checked what is possible for a question'),
			)),
			'cbx_shop_apply_selections' => array('level' => $e, 'kind' => 'configuration', 'category' => 'selections', 'subject' => 'configuration', 'sentences' => array(
				array('AGENTLOG_S_APPLY_SELECTIONS', 'Made {count} selections for {product}'),
				array('AGENTLOG_S_APPLY_SELECTIONS_BARE', 'Made several selections at once'),
			)),
			'cbx_shop_configure_from_code' => array('level' => $m, 'kind' => 'configuration', 'category' => 'configurations', 'subject' => 'configuration', 'sentences' => array(
				array('AGENTLOG_S_CONFIGURE_FROM_CODE', 'Built {product} from the code {code}'),
				array('AGENTLOG_S_CONFIGURE_FROM_CODE_BARE', 'Built a configuration from its code'),
			)),
			'cbx_shop_compare_configurations' => array('level' => $e, 'kind' => 'configuration', 'category' => 'viewing', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_COMPARE_CONFIGURATIONS', 'Compared {count} configurations'),
				array('AGENTLOG_S_COMPARE_CONFIGURATIONS_BARE', 'Compared configurations'),
			)),

			// --- The storefront: the cart ---------------------------------------------------------
			'cbx_shop_add_to_cart' => array('level' => $m, 'kind' => 'cart', 'category' => 'cart', 'subject' => 'configuration', 'sentences' => array(
				array('AGENTLOG_S_ADD_TO_CART', 'Added {product} to the cart'),
				array('AGENTLOG_S_ADD_TO_CART_BARE', 'Added a product to the cart'),
			)),
			'cbx_shop_get_cart' => array('level' => $e, 'kind' => 'cart', 'category' => 'viewing', 'subject' => 'cart', 'sentences' => array(
				array('AGENTLOG_S_GET_CART', 'Looked at the cart'),
			)),
			'cbx_shop_set_cart_quantity' => array('level' => $m, 'kind' => 'cart', 'category' => 'cart', 'subject' => 'configuration', 'sentences' => array(
				array('AGENTLOG_S_SET_CART_QUANTITY', 'Changed the quantity of {product} to {quantity}'),
				array('AGENTLOG_S_SET_CART_QUANTITY_BARE', 'Changed a quantity in the cart'),
			)),
			'cbx_shop_remove_cart_line' => array('level' => $m, 'kind' => 'cart', 'category' => 'cart', 'subject' => 'configuration', 'sentences' => array(
				array('AGENTLOG_S_REMOVE_CART_LINE', 'Removed {product} from the cart'),
				array('AGENTLOG_S_REMOVE_CART_LINE_BARE', 'Removed a product from the cart'),
			)),
			'cbx_shop_copy_cart_line' => array('level' => $m, 'kind' => 'cart', 'category' => 'cart', 'subject' => 'configuration', 'sentences' => array(
				array('AGENTLOG_S_COPY_CART_LINE', 'Copied {product} in the cart to change the copy'),
				array('AGENTLOG_S_COPY_CART_LINE_BARE', 'Copied a product in the cart'),
			)),
			'cbx_shop_edit_cart_line' => array('level' => $m, 'kind' => 'cart', 'category' => 'configurations', 'subject' => 'configuration', 'sentences' => array(
				array('AGENTLOG_S_EDIT_CART_LINE', 'Reopened {product} in the cart to change it'),
				array('AGENTLOG_S_EDIT_CART_LINE_BARE', 'Reopened a product in the cart'),
			)),
			'cbx_shop_save_cart' => array('level' => $m, 'kind' => 'cart', 'category' => 'cart', 'subject' => 'cart', 'sentences' => array(
				array('AGENTLOG_S_SAVE_CART', 'Saved the cart'),
			)),
			'cbx_shop_list_saved_carts' => array('level' => $e, 'kind' => 'cart', 'category' => 'viewing', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_LIST_SAVED_CARTS', 'Looked at the saved carts'),
			)),
			'cbx_shop_get_handoff_link' => array('level' => $m, 'kind' => 'cart', 'category' => 'configurations', 'subject' => 'configuration', 'sentences' => array(
				array('AGENTLOG_S_HANDOFF_LINK', 'Made a link for the customer to open {product} in the shop'),
				array('AGENTLOG_S_HANDOFF_LINK_BARE', 'Made a link for the customer to open a configuration in the shop'),
			)),
			'agent_handoff_opened' => array('level' => $c, 'kind' => 'cart', 'category' => 'configurations', 'subject' => 'configuration', 'sentences' => array(
				array('AGENTLOG_S_HANDOFF_OPENED', 'The customer opened the link to {product} the agent prepared'),
				array('AGENTLOG_S_HANDOFF_OPENED_BARE', 'The customer opened a link the agent prepared'),
			)),
			'cbx_shop_reorder' => array('level' => $m, 'kind' => 'cart', 'category' => 'cart', 'subject' => 'order', 'sentences' => array(
				array('AGENTLOG_S_REORDER', 'Put order {order} into the cart again'),
				array('AGENTLOG_S_REORDER_BARE', 'Put an earlier order into the cart again'),
			)),

			// --- The storefront: the account, customers, addresses -------------------------------
			'cbx_shop_get_account' => array('level' => $e, 'kind' => 'account', 'category' => 'account', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_GET_ACCOUNT', 'Checked the account'),
			)),
			'cbx_shop_request_company_account' => array('level' => $c, 'kind' => 'account', 'category' => 'account', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_REQUEST_COMPANY_ACCOUNT', 'Asked for a company account'),
			)),
			'cbx_shop_apply_as_sales_partner' => array('level' => $c, 'kind' => 'account', 'category' => 'account', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_APPLY_AS_SALES_PARTNER', 'Applied for a sales partner account for {company}'),
				array('AGENTLOG_S_APPLY_AS_SALES_PARTNER_BARE', 'Applied for a sales partner account'),
			)),
			'cbx_shop_list_customers' => array('level' => $e, 'kind' => 'customer', 'category' => 'customers', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_LIST_CUSTOMERS', 'Looked at the customers'),
			)),
			'cbx_shop_save_customer' => array('level' => $c, 'kind' => 'customer', 'category' => 'customers', 'subject' => 'customer', 'sentences' => array(
				array('AGENTLOG_S_SAVE_CUSTOMER', 'Saved the customer {customer}'),
				array('AGENTLOG_S_SAVE_CUSTOMER_BARE', 'Saved a customer'),
			)),
			'cbx_shop_get_company_details' => array('level' => $e, 'kind' => 'account', 'category' => 'account', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_GET_COMPANY_DETAILS', 'Looked at the company details'),
			)),
			'cbx_shop_request_company_change' => array('level' => $c, 'kind' => 'account', 'category' => 'account', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_REQUEST_COMPANY_CHANGE', 'Asked the store to change the company details'),
			)),
			'cbx_shop_list_addresses' => array('level' => $e, 'kind' => 'customer', 'category' => 'customers', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_LIST_ADDRESSES', 'Looked at the addresses'),
			)),
			'cbx_shop_save_address' => array('level' => $m, 'kind' => 'customer', 'category' => 'customers', 'subject' => 'address', 'sentences' => array(
				array('AGENTLOG_S_SAVE_ADDRESS', 'Saved an address'),
			)),
			'cbx_shop_delete_address' => array('level' => $m, 'kind' => 'customer', 'category' => 'customers', 'subject' => 'address', 'sentences' => array(
				array('AGENTLOG_S_DELETE_ADDRESS', 'Removed an address'),
			)),
			'cbx_shop_set_default_address' => array('level' => $m, 'kind' => 'customer', 'category' => 'customers', 'subject' => 'address', 'sentences' => array(
				array('AGENTLOG_S_SET_DEFAULT_ADDRESS', 'Made an address the default'),
			)),

			// --- The storefront: quotes, orders, approvals ---------------------------------------
			'cbx_shop_request_quote' => array('level' => $c, 'kind' => 'quote', 'category' => 'orders', 'subject' => 'quote', 'sentences' => array(
				array('AGENTLOG_S_REQUEST_QUOTE', 'Requested quote {quote}'),
				array('AGENTLOG_S_REQUEST_QUOTE_BARE', 'Requested a quote'),
			)),
			'cbx_shop_amend_quote' => array('level' => $m, 'kind' => 'quote', 'category' => 'orders', 'subject' => 'quote', 'sentences' => array(
				array('AGENTLOG_S_AMEND_QUOTE', 'Put the lines of quote {quote} into the cart to amend it'),
				array('AGENTLOG_S_AMEND_QUOTE_BARE', 'Put the lines of a returned quote into the cart to amend it'),
			)),
			'cbx_shop_revise_quote' => array('level' => $m, 'kind' => 'quote', 'category' => 'orders', 'subject' => 'quote', 'sentences' => array(
				array('AGENTLOG_S_REVISE_QUOTE', 'Put the lines of quote {quote} back into the cart to change them'),
				array('AGENTLOG_S_REVISE_QUOTE_BARE', 'Put the lines of a quote back into the cart to change them'),
			)),
			'cbx_shop_set_customer_prices' => array('level' => $c, 'kind' => 'quote', 'category' => 'orders', 'subject' => 'quote', 'sentences' => array(
				array('AGENTLOG_S_SET_CUSTOMER_PRICES', 'Set the prices for the customer on quote {quote}'),
				array('AGENTLOG_S_SET_CUSTOMER_PRICES_BARE', 'Set the prices for the customer on a quote'),
			)),
			'cbx_shop_set_quote_details' => array('level' => $m, 'kind' => 'quote', 'category' => 'orders', 'subject' => 'quote', 'sentences' => array(
				array('AGENTLOG_S_SET_QUOTE_DETAILS', 'Set the order reference and cost centre on quote {quote}'),
				array('AGENTLOG_S_SET_QUOTE_DETAILS_BARE', 'Set the order reference and cost centre on a quote'),
			)),
			'cbx_shop_list_quotes' => array('level' => $e, 'kind' => 'quote', 'category' => 'documents', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_LIST_QUOTES', 'Looked at the quotes'),
			)),
			'cbx_shop_get_quote' => array('level' => $e, 'kind' => 'quote', 'category' => 'documents', 'subject' => 'quote', 'sentences' => array(
				array('AGENTLOG_S_GET_QUOTE', 'Looked at quote {quote}'),
				array('AGENTLOG_S_GET_QUOTE_BARE', 'Looked at a quote'),
			)),
			'cbx_shop_accept_quote' => array('level' => $c, 'kind' => 'order', 'category' => 'orders', 'subject' => 'quote',
				'sentences' => array(
					array('AGENTLOG_S_ACCEPT_QUOTE_ORDER', 'Accepted quote {quote} - order {order} placed'),
					array('AGENTLOG_S_ACCEPT_QUOTE', 'Accepted quote {quote}'),
					array('AGENTLOG_S_ACCEPT_QUOTE_BARE', 'Accepted a quote'),
				),
				'parked' => array(
					array('AGENTLOG_S_ACCEPT_QUOTE_PARKED', 'Wanted to accept quote {quote} - it waits for an approval'),
					array('AGENTLOG_S_ACCEPT_QUOTE_PARKED_BARE', 'Wanted to accept a quote - it waits for an approval'),
				),
			),
			'cbx_shop_place_order' => array('level' => $c, 'kind' => 'order', 'category' => 'orders', 'subject' => 'order',
				'sentences' => array(
					array('AGENTLOG_S_PLACE_ORDER', 'Placed order {order}'),
					array('AGENTLOG_S_PLACE_ORDER_BARE', 'Placed an order'),
				),
				'parked' => array(
					array('AGENTLOG_S_PLACE_ORDER_PARKED', 'Wanted to place an order - it waits for an approval as quote {quote}'),
					array('AGENTLOG_S_PLACE_ORDER_PARKED_BARE', 'Wanted to place an order - it waits for an approval'),
				),
			),
			'cbx_shop_list_approvals' => array('level' => $e, 'kind' => 'approval', 'category' => 'documents', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_LIST_APPROVALS', 'Looked at the orders that wait for an approval'),
			)),
			'cbx_shop_decide_approval' => array('level' => $c, 'kind' => 'approval', 'category' => 'orders', 'subject' => 'quote', 'sentences' => array(
				array('AGENTLOG_S_DECIDE_APPROVAL_APPROVED', 'Approved quote {quote} - order {order} placed'),
				array('AGENTLOG_S_DECIDE_APPROVAL_DECLINED', 'Declined the order waiting as quote {quote}'),
				array('AGENTLOG_S_DECIDE_APPROVAL_BARE', 'Decided on an order that waited for an approval'),
			),
			// Approved for somebody who pays first: no order yet, it is checked out and paid (collectFacts() picks these)
			'checkout' => array(
				array('AGENTLOG_S_DECIDE_APPROVAL_CHECKOUT', 'Approved quote {quote} - it is checked out and paid next'),
				array('AGENTLOG_S_DECIDE_APPROVAL_BARE', 'Decided on an order that waited for an approval'),
			)),
			'cbx_shop_list_orders' => array('level' => $e, 'kind' => 'order', 'category' => 'documents', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_LIST_ORDERS', 'Looked at the orders'),
			)),
			'cbx_shop_get_order' => array('level' => $e, 'kind' => 'order', 'category' => 'documents', 'subject' => 'order', 'sentences' => array(
				array('AGENTLOG_S_GET_ORDER', 'Looked at order {order}'),
				array('AGENTLOG_S_GET_ORDER_BARE', 'Looked at an order'),
			)),

			// --- A file the store downloaded for an upload question (ConfigboxStorefrontMcpHelper) --
			'upload_from_url' => array('level' => $m, 'kind' => 'configuration', 'category' => 'selections', 'subject' => 'configuration', 'sentences' => array(
				array('AGENTLOG_S_UPLOAD_FROM_URL', 'Gave a file for {question}, to be downloaded from {source}'),
				array('AGENTLOG_S_UPLOAD_FROM_URL_BARE', 'Gave a file to be downloaded from {source}'),
			)),

			// --- The dealer locator (ConfigboxDealerTools) -----------------------------------------
			'cbx_shop_find_dealers' => array('level' => $e, 'kind' => 'catalog', 'category' => 'lookup_products', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_FIND_DEALERS', 'Looked for sales partners near {place}'),
				array('AGENTLOG_S_FIND_DEALERS_BARE', 'Looked for sales partners'),
			)),
			'cbx_shop_get_dealer' => array('level' => $e, 'kind' => 'catalog', 'category' => 'lookup_details', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_GET_DEALER', 'Looked up the contact details of {dealer}'),
				array('AGENTLOG_S_GET_DEALER_BARE', 'Looked up a sales partner\'s contact details'),
			)),
			'cbx_shop_contact_dealer' => array('level' => $m, 'kind' => 'account', 'category' => 'account', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_CONTACT_DEALER', 'Sent {dealer} a message for the customer'),
				array('AGENTLOG_S_CONTACT_DEALER_BARE', 'Sent a sales partner a message for the customer'),
			)),

			// --- What the agent told the store (ConfigboxAgentJournalHelper) ------------------------
			'cbx_shop_report_problem' => array('level' => $m, 'kind' => 'feedback', 'category' => 'feedback', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_REPORT_PROBLEM', 'Told the store: {name}'),
				array('AGENTLOG_S_REPORT_PROBLEM_BARE', 'Told the store about a problem'),
			)),
			'agent_feedback' => array('level' => $m, 'kind' => 'feedback', 'category' => 'feedback', 'subject' => 'configuration', 'sentences' => array(
				array('AGENTLOG_S_FEEDBACK_PRODUCT', 'Gave feedback on configuring {product}: {status}'),
				array('AGENTLOG_S_FEEDBACK', 'Gave feedback on the configuration: {status}'),
				array('AGENTLOG_S_FEEDBACK_BARE', 'Gave feedback on the configuration'),
			)),

			// --- The customer, about a connection ------------------------------------------------
			'connection_revoked' => array('level' => $c, 'kind' => 'connection', 'category' => 'connection', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_CONNECTION_REVOKED', 'The customer turned this connection off'),
			)),
			'connection_limits_changed' => array('level' => $c, 'kind' => 'connection', 'category' => 'connection', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_LIMITS_BOTH', 'The customer limited this connection to {order} per order and {month} per calendar month'),
				array('AGENTLOG_S_LIMITS_ORDER', 'The customer limited this connection to {order} per order'),
				array('AGENTLOG_S_LIMITS_MONTH', 'The customer limited this connection to {month} per calendar month'),
				array('AGENTLOG_S_LIMITS_NONE', 'The customer removed the limits of this connection'),
			)),
			'connection_permission_changed' => array('level' => $c, 'kind' => 'connection', 'category' => 'connection', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_PERMISSION_CHANGED', 'The customer set what this agent may do: {level}'),
			)),

			// --- Agent commerce protocols (ConfigboxAgentCommerce) --------------------------------
			'agent_commerce_checkout' => array('level' => $m, 'kind' => 'order', 'category' => 'orders', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_COMMERCE_CHECKOUT', 'Opened checkout {checkout} through {protocol}'),
			)),
			'agent_commerce_mandate' => array('level' => $c, 'kind' => 'order', 'category' => 'orders', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_COMMERCE_MANDATE', 'Presented an AP2 checkout mandate for checkout {checkout}'),
			)),
			// A delegated payment: ok = paid, parked = the customer confirms it (3-D Secure), refused / error = not paid.
			'agent_commerce_payment' => array('level' => $c, 'kind' => 'order', 'category' => 'orders', 'subject' => 'order', 'sentences' => array(
				array('AGENTLOG_S_COMMERCE_PAID', 'Paid {amount} for order {order} with {method}'),
				array('AGENTLOG_S_COMMERCE_PAY_TRIED', 'Tried to pay for checkout {checkout} with {method}'),
			), 'parked' => array(
				array('AGENTLOG_S_COMMERCE_PAY_CONFIRM', 'Paying {amount} for order {order} with {method} - the customer confirms the payment'),
			)),

			// --- Who may use AI agents (ConfigboxAgentAccess) -------------------------------------
			'agent_use_requested' => array('level' => $c, 'kind' => 'account', 'category' => 'account', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_USE_REQUESTED', 'The customer asked to use AI agents'),
			)),
			'agent_use_approved' => array('level' => $c, 'kind' => 'account', 'category' => 'account', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_USE_APPROVED', 'The store enabled this account for AI agents'),
			)),
			'agent_use_rejected' => array('level' => $c, 'kind' => 'account', 'category' => 'account', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_USE_REJECTED', 'The store declined the request to use AI agents'),
			)),
			'agent_use_withdrawn' => array('level' => $c, 'kind' => 'account', 'category' => 'account', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_USE_WITHDRAWN', 'The store switched the use of AI agents off for this account'),
			)),

			// --- The store's approval of an agent's order -----------------------------------------
			'agent_order_held' => array('level' => $c, 'kind' => 'approval', 'category' => 'orders', 'subject' => 'quote', 'sentences' => array(
				array('AGENTLOG_S_ORDER_HELD', 'The order from quote {quote} waits for the store to approve it'),
				array('AGENTLOG_S_ORDER_HELD_BARE', 'An order waits for the store to approve it'),
			)),
			'agent_order_approved' => array('level' => $c, 'kind' => 'approval', 'category' => 'orders', 'subject' => 'quote', 'sentences' => array(
				array('AGENTLOG_S_ORDER_APPROVED', 'The store approved the order from quote {quote}'),
				array('AGENTLOG_S_ORDER_APPROVED_BARE', 'The store approved an order'),
			)),
			'agent_order_declined' => array('level' => $c, 'kind' => 'approval', 'category' => 'orders', 'subject' => 'quote', 'sentences' => array(
				array('AGENTLOG_S_ORDER_DECLINED', 'The store declined the order from quote {quote}'),
				array('AGENTLOG_S_ORDER_DECLINED_BARE', 'The store declined an order'),
			)),

			// --- The back office: records --------------------------------------------------------
			'cbx_describe_entity' => array('level' => $e, 'kind' => 'record', 'category' => 'records', 'subject' => 'entity', 'sentences' => array(
				array('AGENTLOG_S_DESCRIBE_ENTITY', 'Read how {entity} records are built'),
				array('AGENTLOG_S_DESCRIBE_ENTITY_BARE', 'Read how a kind of record is built'),
			)),
			'cbx_list_entities' => array('level' => $e, 'kind' => 'record', 'category' => 'records', 'subject' => 'entity', 'sentences' => array(
				array('AGENTLOG_S_LIST_ENTITIES', 'Listed {entity} records'),
				array('AGENTLOG_S_LIST_ENTITIES_BARE', 'Listed records'),
			)),
			'cbx_get_entity' => array('level' => $e, 'kind' => 'record', 'category' => 'records', 'subject' => 'entity', 'sentences' => array(
				array('AGENTLOG_S_GET_ENTITY', 'Read {entity} {id}'),
				array('AGENTLOG_S_GET_ENTITY_BARE', 'Read a record'),
			)),
			'cbx_create_entity' => array('level' => $m, 'kind' => 'record', 'category' => 'records', 'subject' => 'entity', 'sentences' => array(
				// The title is part of {id} now (getReaderParams()); _LABEL is kept for the rows written before.
				array('AGENTLOG_S_CREATE_ENTITY', 'Created {entity} {id}'),
				array('AGENTLOG_S_CREATE_ENTITY_LABEL', 'Created {entity} {id} - {label}'),
				array('AGENTLOG_S_CREATE_ENTITY_NO_ID', 'Created a {entity} record'),
				array('AGENTLOG_S_CREATE_ENTITY_BARE', 'Created a record'),
			)),
			'cbx_update_entity' => array('level' => $m, 'kind' => 'record', 'category' => 'records', 'subject' => 'entity', 'sentences' => array(
				array('AGENTLOG_S_UPDATE_ENTITY', 'Changed {entity} {id}'),
				array('AGENTLOG_S_UPDATE_ENTITY_BARE', 'Changed a record'),
			)),
			'cbx_delete_entity' => array('level' => $c, 'kind' => 'record', 'category' => 'records', 'subject' => 'entity', 'sentences' => array(
				array('AGENTLOG_S_DELETE_ENTITY', 'Deleted {entity} {id}'),
				array('AGENTLOG_S_DELETE_ENTITY_BARE', 'Deleted a record'),
			)),
			'cbx_attach_image' => array('level' => $m, 'kind' => 'record', 'category' => 'records', 'subject' => 'entity', 'sentences' => array(
				array('AGENTLOG_S_ATTACH_IMAGE', 'Put an image on {entity} {id}'),
				array('AGENTLOG_S_ATTACH_IMAGE_BARE', 'Put an image on a record'),
			)),
			'cbx_get_calculation' => array('level' => $e, 'kind' => 'record', 'category' => 'records', 'subject' => 'calculation', 'sentences' => array(
				array('AGENTLOG_S_GET_CALCULATION', 'Read calculation {id}'),
				array('AGENTLOG_S_GET_CALCULATION_BARE', 'Read a calculation'),
			)),
			'cbx_set_calculation' => array('level' => $m, 'kind' => 'record', 'category' => 'records', 'subject' => 'calculation', 'sentences' => array(
				array('AGENTLOG_S_SET_CALCULATION', 'Changed calculation {id}'),
				array('AGENTLOG_S_SET_CALCULATION_BARE', 'Changed a calculation'),
			)),
			'cbx_search_products' => array('level' => $e, 'kind' => 'record', 'category' => 'records', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_ADMIN_SEARCH_PRODUCTS', 'Searched the catalog for “{query}”'),
				array('AGENTLOG_S_ADMIN_SEARCH_PRODUCTS_BARE', 'Searched the catalog'),
			)),
			'cbx_verify_product' => array('level' => $e, 'kind' => 'record', 'category' => 'records', 'subject' => 'product', 'sentences' => array(
				array('AGENTLOG_S_VERIFY_PRODUCT', 'Checked that {product} can be configured'),
				array('AGENTLOG_S_VERIFY_PRODUCT_BARE', 'Checked that a product can be configured'),
			)),
			'cbx_resolve_materials' => array('level' => $e, 'kind' => 'record', 'category' => 'records', 'subject' => 'product', 'sentences' => array(
				array('AGENTLOG_S_RESOLVE_MATERIALS', 'Worked out the materials of a configuration'),
			)),
			'cbx_check_materials' => array('level' => $e, 'kind' => 'record', 'category' => 'records', 'subject' => 'product', 'sentences' => array(
				array('AGENTLOG_S_CHECK_MATERIALS', 'Checked the materials list'),
			)),
			'cbx_export_product' => array('level' => $m, 'kind' => 'record', 'category' => 'records', 'subject' => 'product', 'sentences' => array(
				array('AGENTLOG_S_EXPORT_PRODUCT', 'Exported {product} as a package'),
				array('AGENTLOG_S_EXPORT_PRODUCT_BARE', 'Exported products as a package'),
			)),
			'cbx_check_product_package' => array('level' => $e, 'kind' => 'record', 'category' => 'records', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_CHECK_PRODUCT_PACKAGE', 'Checked a product package before importing it'),
			)),
			'cbx_import_product_package' => array('level' => $c, 'kind' => 'record', 'category' => 'records', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_IMPORT_PRODUCT_PACKAGE', 'Imported a product package'),
			)),
			'cbx_list_product_snapshots' => array('level' => $e, 'kind' => 'record', 'category' => 'records', 'subject' => 'product', 'sentences' => array(
				array('AGENTLOG_S_LIST_PRODUCT_SNAPSHOTS', 'Looked at the earlier versions of {product}'),
				array('AGENTLOG_S_LIST_PRODUCT_SNAPSHOTS_BARE', 'Looked at the earlier versions of a product'),
			)),
			'cbx_restore_product_snapshot' => array('level' => $c, 'kind' => 'record', 'category' => 'records', 'subject' => 'product', 'sentences' => array(
				array('AGENTLOG_S_RESTORE_PRODUCT_SNAPSHOT', 'Put {product} back to an earlier version'),
				array('AGENTLOG_S_RESTORE_PRODUCT_SNAPSHOT_BARE', 'Put a product back to an earlier version'),
			)),
			'cbx_delete_product_deep' => array('level' => $c, 'kind' => 'record', 'category' => 'records', 'subject' => 'product', 'sentences' => array(
				array('AGENTLOG_S_DELETE_PRODUCT_DEEP', 'Deleted {product} with everything in it'),
				array('AGENTLOG_S_DELETE_PRODUCT_DEEP_BARE', 'Deleted a product with everything in it'),
			)),
			'cbx_set_order_status' => array('level' => $c, 'kind' => 'order', 'category' => 'orders', 'subject' => 'adminorder', 'sentences' => array(
				array('AGENTLOG_S_SET_ORDER_STATUS', 'Set order {id} to the status {status}'),
				array('AGENTLOG_S_SET_ORDER_STATUS_BARE', 'Changed the status of an order'),
			)),

			// --- The back office: reading how things work ----------------------------------------
			'cbx_describe_rules' => array('level' => $e, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_DESCRIBE_RULES', 'Read how rules are written'),
			)),
			'cbx_describe_calculations' => array('level' => $e, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_DESCRIBE_CALCULATIONS', 'Read how calculations are written'),
			)),
			'cbx_describe_customization' => array('level' => $e, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_DESCRIBE_CUSTOMIZATION', 'Read what this store added of its own'),
			)),
			'cbx_describe_authoring' => array('level' => $e, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_DESCRIBE_AUTHORING', 'Read how a product is built'),
			)),
			'cbx_describe_install' => array('level' => $e, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_DESCRIBE_INSTALL', 'Read the state of the installation'),
			)),

			// --- The back office: finding the way, the documentation ------------------------------
			'cbx_describe_backoffice' => array('level' => $e, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_DESCRIBE_BACKOFFICE', 'Looked up the screens of the back office'),
			)),
			'cbx_backoffice_link' => array('level' => $e, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_BACKOFFICE_LINK', 'Made a link into the back office'),
			)),
			'cbx_search_docs' => array('level' => $e, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_SEARCH_DOCS', 'Searched the documentation for “{query}”'),
				array('AGENTLOG_S_SEARCH_DOCS_BARE', 'Searched the documentation'),
			)),
			'cbx_read_doc' => array('level' => $e, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_READ_DOC', 'Read a page of the documentation'),
			)),
			'cbx_list_docs' => array('level' => $e, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_LIST_DOCS', 'Looked through the documentation'),
			)),

			// --- The back office: Commerce ---------------------------------------------------------
			'cbx_describe_commerce' => array('level' => $e, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_DESCRIBE_COMMERCE', 'Read how quotes, orders and companies are changed'),
			)),
			'cbx_list_commerce_records' => array('level' => $e, 'kind' => 'record', 'category' => 'records', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_LIST_COMMERCE', 'Looked through quotes, orders or companies'),
			)),
			'cbx_get_commerce_record' => array('level' => $e, 'kind' => 'record', 'category' => 'records', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_GET_COMMERCE', 'Read a quote, order or company'),
			)),
			'cbx_change_commerce_record' => array('level' => $c, 'kind' => 'record', 'category' => 'records', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_CHANGE_COMMERCE', 'Changed a quote, order or company'),
			)),
			'cbx_get_insights' => array('level' => $e, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_GET_INSIGHTS', 'Read what the conversations showed'),
			)),
			'cbx_list_conversations' => array('level' => $e, 'kind' => 'record', 'category' => 'records', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_LIST_CONVERSATIONS', 'Looked through the conversations'),
			)),
			'cbx_get_conversation' => array('level' => $e, 'kind' => 'record', 'category' => 'records', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_GET_CONVERSATION', 'Read a conversation'),
			)),
			'cbx_fold_in_conversations' => array('level' => $c, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_FOLD_IN', 'Folded new conversations into the recommendations'),
			)),
			'cbx_describe_recommendations' => array('level' => $e, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_DESCRIBE_RECOMMENDATIONS', 'Read how the recommendations are handed out'),
			)),
			'cbx_find_people' => array('level' => $e, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_FIND_PEOPLE', 'Looked up people of the back office'),
			)),
			'cbx_list_recommendations' => array('level' => $e, 'kind' => 'record', 'category' => 'records', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_LIST_RECOMMENDATIONS', 'Looked through the recommendations'),
			)),
			'cbx_get_recommendation' => array('level' => $e, 'kind' => 'record', 'category' => 'records', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_GET_RECOMMENDATION', 'Read a recommendation'),
			)),
			'cbx_change_recommendation' => array('level' => $c, 'kind' => 'record', 'category' => 'records', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_CHANGE_RECOMMENDATION', 'Worked on a recommendation'),
			)),
			'cbx_outreach_email' => array('level' => $c, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_OUTREACH_EMAIL', 'Wrote or sent an e-mail about the findings'),
			)),
			'cbx_get_store_health' => array('level' => $e, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_STORE_HEALTH', 'Checked what the store still needs'),
			)),
			'cbx_get_customer_fields' => array('level' => $e, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_GET_CUSTOMER_FIELDS', 'Read which customer fields the forms ask for'),
			)),
			'cbx_set_customer_fields' => array('level' => $c, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_SET_CUSTOMER_FIELDS', 'Changed which customer fields the forms ask for'),
			)),
			'cbx_list_customer_webhooks' => array('level' => $e, 'kind' => 'record', 'category' => 'records', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_LIST_CUSTOMER_WEBHOOKS', 'Looked through the customers\' webhooks'),
			)),
			'cbx_change_customer_webhook' => array('level' => $c, 'kind' => 'record', 'category' => 'records', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_CHANGE_CUSTOMER_WEBHOOK', 'Paused, resumed or deleted a customer\'s webhook'),
			)),
			'cbx_run_part_source' => array('level' => $c, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_RUN_PART_SOURCE', 'Tested or imported a part source'),
			)),
			'cbx_fix_store_issue' => array('level' => $c, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_FIX_STORE_ISSUE', 'Acted on a dashboard warning'),
			)),
			'cbx_change_setup_step' => array('level' => $c, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_CHANGE_SETUP_STEP', 'Worked on the setup assistant'),
			)),
			'cbx_translation_status' => array('level' => $e, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('CBX_TRANSLATE_LOG_STATUS', 'Looked at the translations'),
			)),
			'cbx_translation_setup' => array('level' => $c, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('CBX_TRANSLATE_LOG_SETUP', 'Prepared a language for translation'),
			)),
			'cbx_translation_next' => array('level' => $e, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('CBX_TRANSLATE_LOG_NEXT', 'Fetched texts to translate'),
			)),
			'cbx_translation_submit' => array('level' => $c, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('CBX_TRANSLATE_LOG_SUBMIT', 'Handed in translations'),
			)),
			'cbx_translation_review' => array('level' => $c, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('CBX_TRANSLATE_LOG_REVIEW', 'Went through the translations to check'),
			)),
			'cbx_translation_switch' => array('level' => $c, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('CBX_TRANSLATE_LOG_SWITCH', 'Switched a language on or off'),
			)),
			'cbx_list_agent_activity' => array('level' => $e, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_LIST_AGENT_ACTIVITY', 'Read the agent activity log'),
			)),
			'cbx_list_payments' => array('level' => $e, 'kind' => 'record', 'category' => 'records', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_LIST_PAYMENTS', 'Looked through the payments'),
			)),
			'cbx_change_payment' => array('level' => $c, 'kind' => 'record', 'category' => 'records', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_CHANGE_PAYMENT', 'Settled, failed or noted a payment by hand'),
			)),

			// --- The back office: maintenance ----------------------------------------------------
			'cbx_clear_cache' => array('level' => $m, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_CLEAR_CACHE', 'Emptied the caches'),
			)),
			'cbx_apply_migrations' => array('level' => $c, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_APPLY_MIGRATIONS', 'Ran the pending database updates'),
			)),
			'cbx_unblock_migrations' => array('level' => $c, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_UNBLOCK_MIGRATIONS', 'Released the database updates after a failed one'),
			)),
			'cbx_convert_charset' => array('level' => $c, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_CONVERT_CHARSET', 'Converted the database tables to the right character set'),
			)),
			'cbx_purge_orphaned_strings' => array('level' => $m, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_PURGE_ORPHANED_STRINGS', 'Removed translations whose record is gone'),
			)),
			'cbx_set_system_var' => array('level' => $c, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_SET_SYSTEM_VAR', 'Set the internal value {name}'),
				array('AGENTLOG_S_SET_SYSTEM_VAR_BARE', 'Set an internal value'),
			)),
			'cbx_poll_payments' => array('level' => $m, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_POLL_PAYMENTS', 'Asked the payment providers about open payments'),
			)),
			'cbx_analyze_conversations' => array('level' => $m, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_ANALYZE_CONVERSATIONS', 'Had the finished chat conversations reviewed'),
			)),

			// --- The back office: who and what may connect ------------------------------------------
			// Credentials are commitments: a new or ended key changes who can act on the store. The
			// secret in an answer is never recorded (isWithheldKey: secret, token).
			'cbx_list_punchout_accounts' => array('level' => $e, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_LIST_PUNCHOUT_ACCOUNTS', 'Looked through the PunchOut accounts'),
			)),
			'cbx_create_punchout_account' => array('level' => $c, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_CREATE_PUNCHOUT_ACCOUNT', 'Set up a PunchOut account for a purchasing system'),
			)),
			'cbx_revoke_punchout_account' => array('level' => $c, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_REVOKE_PUNCHOUT_ACCOUNT', 'Turned a PunchOut account off'),
			)),
			'cbx_new_punchout_secret' => array('level' => $c, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_NEW_PUNCHOUT_SECRET', 'Gave a PunchOut account a new secret'),
			)),
			'cbx_list_api_keys' => array('level' => $e, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_LIST_API_KEYS', 'Looked through the API keys'),
			)),
			'cbx_create_api_key' => array('level' => $c, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_CREATE_API_KEY', 'Made an API key'),
			)),
			'cbx_revoke_api_key' => array('level' => $c, 'kind' => 'system', 'category' => 'maintenance', 'subject' => '', 'sentences' => array(
				array('AGENTLOG_S_REVOKE_API_KEY', 'Revoked an API key'),
			)),

		);
	}

	/**
	 * What a tool is in the map - or, for one that is not there, the safe reading: a site's own tool
	 * says for itself whether it writes; anything else unknown is treated as a change.
	 *
	 * @param string $tool
	 * @return array level, kind, subject, sentences, [parked], [title]
	 */
	public static function getToolEntry($tool) {

		$map = self::getToolMap();

		if (isset($map[$tool])) {
			return $map[$tool];
		}

		$entry = array('level' => self::LEVEL_CHANGES, 'kind' => 'other', 'category' => self::CATEGORY_OTHER, 'subject' => '', 'sentences' => array());

		try {

			if (ConfigboxCustomToolsHelper::isCustomTool($tool)) {

				$custom = ConfigboxCustomToolsHelper::getAllTools();
				$declared = isset($custom[$tool]) ? $custom[$tool] : array();

				$entry['level'] = !empty($declared['writes']) ? self::LEVEL_CHANGES : self::LEVEL_EVERYTHING;
				$entry['title'] = !empty($declared['title']) ? (string) $declared['title'] : '';
			}

		}
		catch (Throwable $e) {
			// The entry above stands.
		}

		return $entry;
	}

	/**
	 * The tools the MCP server offers that the map has no entry for. Empty is the only right answer;
	 * the suite pins it. A site's own tools are left out - they describe themselves.
	 *
	 * @return string[]
	 */
	public static function getUnmappedTools() {

		$map = self::getToolMap();
		$missing = array();

		foreach (array_keys(ConfigboxMcpHelper::getToolScopes()) as $tool) {

			if (isset($map[$tool]) || ConfigboxCustomToolsHelper::isCustomTool($tool)) {
				continue;
			}

			$missing[] = $tool;
		}

		return $missing;
	}

	/**
	 * The map as a plain table, for the documentation and for whoever wants to read it.
	 *
	 * @return array[] tool, level, kind, category, sentence (the first English one)
	 */
	public static function describeTools() {

		$out = array();

		foreach (self::getToolMap() as $tool => $entry) {
			$out[] = array('tool' => $tool, 'level' => $entry['level'], 'kind' => $entry['kind'], 'category' => $entry['category'], 'sentence' => $entry['sentences'][0][1]);
		}

		return $out;
	}

	// ================================================================================================
	// Recording
	// ================================================================================================

	/**
	 * Records one tool call. Called by ConfigboxMcpHelper::callTool() for every call, after it ran.
	 *
	 * Never throws.
	 *
	 * @param string         $tool
	 * @param array          $args       What the agent sent.
	 * @param mixed          $result     What the tool answered; null when it threw.
	 * @param Throwable|null $error      What it threw, if it did.
	 * @param int            $durationMs
	 * @param mixed          $rpcId      The JSON-RPC id of the call, for the detail.
	 * @return int The row's id; 0 when nothing was written.
	 */
	public static function recordCall($tool, $args, $result, $error = null, $durationMs = 0, $rpcId = null) {

		try {

			$tool = is_scalar($tool) ? (string) $tool : '';
			$args = is_array($args) ? $args : array();

			if ($tool === '') {
				return 0;
			}

			$entry = self::getToolEntry($tool);

			// The cheap way out first: most calls are reads, and most stores do not record reads.
			if ((int) $entry['level'] > self::getRecordedLevel()) {
				return 0;
			}

			$context = self::getCallContext($tool);

			if ($context === null) {
				return 0;
			}

			$outcome = self::OUTCOME_OK;
			$reason = null;

			if ($error !== null) {
				$outcome = self::isFailure($error) ? self::OUTCOME_ERROR : self::OUTCOME_REFUSED;
				$reason = (string) $error->getMessage();
			}
			elseif (is_array($result) && (!empty($result['awaitingApproval']) || !empty($result['awaitingStoreApproval']))) {
				$outcome = self::OUTCOME_PARKED;
				$reason = !empty($result['message']) ? (string) $result['message'] : null;
			}
			elseif (is_array($result) && !empty($result['error']) && is_scalar($result['error'])) {
				// A site's own tool refuses by answering with `error` rather than by throwing.
				$outcome = self::OUTCOME_REFUSED;
				$reason = (string) $result['error'];
			}
			elseif ($result === null || $result === '' || $result === array()) {
				// The server reports an empty answer as a failure to the agent; so does the log.
				$outcome = self::OUTCOME_ERROR;
				$reason = 'The store returned an empty result.';
			}

			$facts = self::collectFacts($tool, $entry, $args, is_array($result) ? $result : array(), $outcome);
			$sentence = self::chooseSentence($entry, self::getReaderParams($facts['params']), $outcome, $tool);

			$detail = array(
				's'    => array('k' => $sentence['key'], 'p' => $facts['params']),
				'args' => self::trimForDetail($args),
			);

			if (is_array($result) && $error === null) {
				$detail['result'] = self::summariseResult($result);
			}

			if ($rpcId !== null && is_scalar($rpcId)) {
				$detail['rpcId'] = $rpcId;
			}

			$logId = self::insert($context + array(
				'tool'          => $tool,
				'kind'          => (string) $entry['kind'],
				'level'         => (int) $entry['level'],
				'outcome'       => $outcome,
				'summary'       => self::withAmount($sentence['text'], $facts['amount'], $facts['currency']),
				'reason'        => $reason,
				'subject_type'  => $facts['subjectType'],
				'subject_id'    => $facts['subjectId'],
				'subject_label' => $facts['subjectLabel'],
				'amount'        => $facts['amount'],
				'currency'      => $facts['currency'],
				'duration_ms'   => max(0, (int) $durationMs),
				'detail'        => $detail,
			));

			if ($logId && isset(self::$leadTools[$tool]) && ($outcome === self::OUTCOME_OK || $outcome === self::OUTCOME_PARKED)) {
				self::linkLeadUps($logId);
			}

			return $logId;

		}
		catch (Throwable $e) {
			self::warn('Could not record the agent activity for "'.(is_scalar($tool) ? $tool : '?').'": '.$e->getMessage());
			return 0;
		}
	}

	/** The table that says which entries led to which quote or order. */
	const LINK_TABLE = '#__cbx_agent_log_link';

	/** @var bool Whether LINK_TABLE is there - remembered once it is (it is never dropped). */
	protected static $hasLinkTable = false;

	/** @return bool whether the links exist yet (before 3.8.96 they do not) */
	protected static function hasLinkTable() {
		if (!self::$hasLinkTable) {
			self::$hasLinkTable = ConfigboxUpdateHelper::tableExists(self::LINK_TABLE);
		}
		return self::$hasLinkTable;
	}

	/** How far before the first step on the quoted cart a product look-up still counts as leading to it. */
	const LEAD_LOOKUP_SECONDS = 7200;

	/** @var bool[] The tools whose entry makes a quote or an order: what came before is linked to it. */
	protected static $leadTools = array('cbx_shop_request_quote' => true, 'cbx_shop_place_order' => true, 'cbx_shop_accept_quote' => true);

	/** @var bool[] Look-ups without a subject that count when they happened in the run-up. */
	protected static $leadLookupTools = array('cbx_shop_list_products' => true, 'cbx_shop_search_products' => true, 'cbx_shop_get_cart' => true, 'cbx_shop_compare_configurations' => true);

	/**
	 * Links the entries that led to a quote or an order to it - "what the agent did for this".
	 *
	 * The entry of `cbx_shop_request_quote` (a quote) or `cbx_shop_place_order` (an order) names the
	 * cart that was used up (`quotedCartId` / `orderedCartId` in the answer). Linked to it are the
	 * earlier entries of the SAME connection:
	 *  - everything about that cart's lines (start, each selection, preview, explanation, file, add,
	 *    quantity, copy, edit - their subject is the cart position) and about the cart itself;
	 *  - product look-ups of those lines' products, and catalogue searches / cart views without a
	 *    subject, from two hours before the first step on those lines and after the connection's
	 *    previous quote or order (so one run-up is not claimed twice).
	 * An order placed from a quote (`fromQuoteId`; also `cbx_shop_accept_quote`, whose answer is the
	 * order) gets everything that led to the quote, and the
	 * entries about the quote itself (accepting, approving, revising). The entry that made it is
	 * linked too, so the filter's list ends with it.
	 *
	 * Idempotent (INSERT IGNORE); the backfill runs it over the whole history. Never throws.
	 *
	 * @param int $logId The entry that made the quote or the order.
	 * @return int How many links were written.
	 */
	public static function linkLeadUps($logId) {

		try {

			if (!self::hasLinkTable()) {
				return 0;
			}

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT * FROM `#__cbx_agent_log` WHERE `id` = ?", array((int) $logId));
			$row = $db->loadObject();

			if (!$row || !isset(self::$leadTools[(string) $row->tool]) || (string) $row->connection_key === '') {
				return 0;
			}

			$detail = json_decode((string) $row->detail, true);
			$result = (is_array($detail) && isset($detail['result']) && is_array($detail['result'])) ? $detail['result'] : array();

			// A quote requested - or an order that waits for an approval: it is a quote until approved, and
			// the order filter follows the quote's converted_order_id once it is.
			$isParkedOrder = ($row->tool === 'cbx_shop_place_order' && $row->subject_type === 'quote' && !empty($result['quotedCartId']));

			if (($row->tool === 'cbx_shop_request_quote' || $isParkedOrder) && $row->subject_type === 'quote' && (int) $row->subject_id) {
				$cartId = isset($result['quotedCartId']) ? (int) $result['quotedCartId'] : 0;
				return self::linkRunUp($row, 'quote', (int) $row->subject_id, (string) $row->subject_label, $cartId);
			}

			// Accepting a quote makes the order too: its answer is the order (orderId, fromQuoteId).
			$isAccept = ($row->tool === 'cbx_shop_accept_quote' && !empty($result['orderId']));

			if ($isAccept || ($row->tool === 'cbx_shop_place_order' && $row->subject_type === 'order' && (int) $row->subject_id)) {

				$orderId = $isAccept ? (int) $result['orderId'] : (int) $row->subject_id;
				$label = $isAccept ? (isset($result['orderNumber']) ? (string) $result['orderNumber'] : '') : (string) $row->subject_label;
				$quoteId = !empty($result['fromQuoteId']) ? (int) $result['fromQuoteId'] : 0;

				if ($quoteId) {
					$count = self::link(array((int) $row->id), 'order', $orderId, $label);
					// What led to the quote led to the order; so did what was done to the quote.
					$db->setPreparedQuery("
						INSERT IGNORE INTO `".self::LINK_TABLE."` (`log_id`, `target_type`, `target_id`, `target_label`)
						SELECT `log_id`, 'order', ?, ? FROM `".self::LINK_TABLE."` WHERE `target_type` = 'quote' AND `target_id` = ?",
						array($orderId, $label, $quoteId));
					$db->query();
					$count += (int) $db->getAffectedRows();
					$db->setPreparedQuery("SELECT `id` FROM `#__cbx_agent_log` WHERE `subject_type` = 'quote' AND `subject_id` = ? AND `id` < ?", array($quoteId, (int) $row->id));
					return $count + self::link((array) $db->loadResultList(), 'order', $orderId, $label);
				}

				$cartId = isset($result['orderedCartId']) ? (int) $result['orderedCartId'] : 0;
				return self::linkRunUp($row, 'order', $orderId, $label, $cartId);
			}

			return 0;
		}
		catch (Throwable $e) {
			self::warn('Could not link what led to agent activity entry '.(int) $logId.': '.$e->getMessage());
			return 0;
		}
	}

	/**
	 * Links the run-up on one cart (see linkLeadUps()).
	 *
	 * @param object $row    The entry that made the quote or order.
	 * @param string $type   quote | order
	 * @param int    $id
	 * @param string $label  Its number.
	 * @param int    $cartId The cart it was made of; 0 = unknown (then only the entry itself is linked).
	 * @return int
	 */
	protected static function linkRunUp($row, $type, $id, $label, $cartId) {

		$db = KenedoPlatform::getDb();
		$count = self::link(array((int) $row->id), $type, $id, $label);

		if (!$cartId) {
			return $count;
		}

		$db->setPreparedQuery("SELECT `id`, `prod_id` FROM `#__cbx_cart_positions` WHERE `cart_id` = ?", array((int) $cartId));
		$positions = array();
		$products = array();

		foreach ((array) $db->loadObjectList() as $position) {
			$positions[] = (int) $position->id;
			if ((int) $position->prod_id) {
				$products[(int) $position->prod_id] = (int) $position->prod_id;
			}
		}

		// The lines and the cart.
		$sql = "SELECT `id`, `occurred` FROM `#__cbx_agent_log`
			WHERE `connection_key` = ? AND `id` < ? AND ((`subject_type` = 'cart' AND `subject_id` = ?)";
		$params = array((string) $row->connection_key, (int) $row->id, (int) $cartId);

		if ($positions) {
			$sql .= " OR (`subject_type` = 'configuration' AND `subject_id` IN (?))";
			$params[] = $positions;
		}

		$db->setPreparedQuery($sql.")", $params);
		$steps = (array) $db->loadObjectList();

		$ids = array();
		$first = (string) $row->occurred;

		foreach ($steps as $step) {
			$ids[] = (int) $step->id;
			if ((string) $step->occurred < $first) {
				$first = (string) $step->occurred;
			}
		}

		$count += self::link($ids, $type, $id, $label);

		// The look-ups before: after the connection's previous quote or order, at most two hours
		// before the first step on these lines.
		$db->setPreparedQuery("SELECT MAX(`id`) FROM `#__cbx_agent_log`
			WHERE `connection_key` = ? AND `id` < ? AND `tool` IN (?) AND `outcome` IN ('ok', 'parked')
			AND NOT (`subject_type` = 'quote' AND `subject_id` = ?)",
			array((string) $row->connection_key, (int) $row->id, array_keys(self::$leadTools), ($type === 'quote') ? (int) $id : 0));
		$after = (int) $db->loadResult();

		$since = gmdate('Y-m-d H:i:s', strtotime($first.' UTC') - self::LEAD_LOOKUP_SECONDS);

		$sql = "SELECT `id` FROM `#__cbx_agent_log`
			WHERE `connection_key` = ? AND `id` < ? AND `id` > ? AND `occurred` >= ?
			AND ((`subject_type` IS NULL AND `tool` IN (?)) OR (`subject_type` = 'cart' AND `subject_id` = ?)";
		$params = array((string) $row->connection_key, (int) $row->id, $after, $since, array_keys(self::$leadLookupTools), (int) $cartId);

		if ($products) {
			$sql .= " OR (`subject_type` = 'product' AND `subject_id` IN (?))";
			$params[] = array_values($products);
		}

		$db->setPreparedQuery($sql.")", $params);

		return $count + self::link((array) $db->loadResultList(), $type, $id, $label);
	}

	/**
	 * @param int[]  $logIds
	 * @param string $type
	 * @param int    $id
	 * @param string $label
	 * @return int links written
	 */
	protected static function link(array $logIds, $type, $id, $label) {

		$logIds = array_values(array_unique(array_filter(array_map('intval', $logIds))));

		if (!$logIds) {
			return 0;
		}

		$db = KenedoPlatform::getDb();
		$values = array();
		$params = array();

		foreach ($logIds as $logId) {
			$values[] = '(?, ?, ?, ?)';
			array_push($params, $logId, (string) $type, (int) $id, self::cut((string) $label, 190));
		}

		$db->setPreparedQuery("INSERT IGNORE INTO `".self::LINK_TABLE."` (`log_id`, `target_type`, `target_id`, `target_label`) VALUES ".implode(', ', $values), $params);
		$db->query();

		return (int) $db->getAffectedRows();
	}

	/**
	 * Links the run-up of every quote and order agents made so far - once, by the migration that
	 * brought the links (3.8.83), and on demand by `configbox:agentlog:link`. Idempotent.
	 *
	 * @return array entries (int, quotes and orders looked at), links (int, written)
	 */
	public static function linkAllLeadUps() {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__cbx_agent_log` WHERE `tool` IN (?) AND `outcome` IN ('ok', 'parked') ORDER BY `id`", array(array_keys(self::$leadTools)));
		$ids = (array) $db->loadResultList();

		$links = 0;

		foreach ($ids as $logId) {
			$links += self::linkLeadUps((int) $logId);
		}

		return array('entries' => count($ids), 'links' => $links);
	}

	/**
	 * What each of these entries led to, for the list: entry id => [type, id, label][].
	 *
	 * @param object[] $rows
	 * @return void Sets $row->ledTo on each.
	 */
	public static function attachLeadTargets(array $rows) {

		$ids = array();

		foreach ($rows as $row) {
			$row->ledTo = array();
			$ids[] = (int) $row->id;
		}

		if (!$ids || !self::hasLinkTable()) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `log_id`, `target_type`, `target_id`, `target_label` FROM `".self::LINK_TABLE."` WHERE `log_id` IN (?) ORDER BY `target_type` DESC, `target_id`", array($ids));
		$byRow = array();

		foreach ((array) $db->loadObjectList() as $link) {
			$byRow[(int) $link->log_id][] = array('type' => (string) $link->target_type, 'id' => (int) $link->target_id, 'label' => (string) $link->target_label);
		}

		foreach ($rows as $row) {
			if (isset($byRow[(int) $row->id])) {
				$row->ledTo = $byRow[(int) $row->id];
			}
		}
	}

	/**
	 * How many entries led to a quote or an order (and were about it) - for its "What the agent did"
	 * button.
	 *
	 * @param string $type quote | order
	 * @param int    $id
	 * @param int    $cbUserId 0 = everybody's
	 * @return int
	 */
	public static function countLedTo($type, $id, $cbUserId = 0) {

		try {
			$filters = self::cleanFilters(array('ledto' => $type.':'.(int) $id));

			if ($filters['ledto'] === '') {
				return 0;
			}

			$found = self::query($filters + array(), (int) $cbUserId, 1, 0);
			return (int) $found['total'];
		}
		catch (Throwable $e) {
			return 0;
		}
	}

	/**
	 * Where a quote or order opens - the back office's record, or the customer's own page.
	 *
	 * @param string $type
	 * @param int    $id
	 * @param string $audience admin | customer
	 * @return string URL
	 */
	public static function getLedToUrl($type, $id, $audience) {

		if ($audience === 'admin') {
			return self::getSubjectAdminUrl((object) array('subject_type' => $type, 'subject_id' => (int) $id));
		}

		return ($type === 'order')
			? KLink::getRoute('index.php?option=com_configbox&controller=commerce2order&task=showOrder&order_id='.(int) $id, false)
			: KLink::getRoute('index.php?option=com_configbox&controller=commerce2quotes&task=showQuote&quote_id='.(int) $id, false);
	}

	/**
	 * The chip of a `ledto` filter: "What led to quote Q-000012".
	 *
	 * @param string $ledTo    quote:<id> | order:<id>
	 * @param int    $cbUserId The customer reading their own list: the number shows only when one of
	 *                         THEIR entries led to it (else any id would reveal another's number); 0 = back office.
	 * @return string
	 */
	public static function getLedToChipText($ledTo, $cbUserId = 0) {

		list($type, $id) = explode(':', $ledTo);
		$label = '';

		if (self::hasLinkTable()) {
			$db = KenedoPlatform::getDb();
			$scope = $cbUserId ? " AND `log_id` IN (SELECT `id` FROM `#__cbx_agent_log` WHERE `cb_user_id` = ".(int) $cbUserId.")" : '';
			$db->setPreparedQuery("SELECT `target_label` FROM `".self::LINK_TABLE."` WHERE `target_type` = ? AND `target_id` = ? AND `target_label` <> ''".$scope." LIMIT 1", array($type, (int) $id));
			$label = (string) $db->loadResult();
		}

		if ($label === '') {
			$label = '#'.(int) $id;
		}

		return ($type === 'order')
			? sprintf(KText::_('AGENTLOG_CHIP_LED_TO_ORDER', 'What led to order %s'), $label)
			: sprintf(KText::_('AGENTLOG_CHIP_LED_TO_QUOTE', 'What led to quote %s'), $label);
	}

	/**
	 * The customer's own list, narrowed to what led to one quote or order.
	 *
	 * @param string $type quote | order
	 * @param int    $id
	 * @return string URL
	 */
	public static function getAccountLedToLink($type, $id) {
		return KLink::getRoute('index.php?option=com_configbox&view=accountagentactivity&ledto='.rawurlencode($type.':'.(int) $id), false);
	}

	/**
	 * Records something that is not a tool call but belongs in the same list - today: the customer
	 * turning a connection off.
	 *
	 * Never throws.
	 *
	 * @param string $event    A key of getToolMap().
	 * @param int    $tokenId  The connection it is about.
	 * @param int    $cbUserId The shop user.
	 * @param array  $params   Placeholders for the sentence.
	 * @param string $surface  Where it happened: the customer's account (default) or the storefront tools.
	 * @param array  $subject  What it is about: type, id, label.
	 * @param string $outcome  How it went; an OUTCOME_ constant.
	 * @param string|null $reason Why it was refused or failed.
	 * @return int
	 */
	public static function recordEvent($event, $tokenId, $cbUserId, array $params = array(), $surface = self::SURFACE_ACCOUNT, array $subject = array(), $outcome = self::OUTCOME_OK, $reason = null) {

		try {

			$entry = self::getToolEntry($event);

			if ((int) $entry['level'] > self::getRecordedLevel()) {
				return 0;
			}

			$context = self::describeConnection((int) $tokenId, (int) $cbUserId);
			$context['surface'] = (string) $surface;

			$sentence = self::chooseSentence($entry, $params, (string) $outcome, $event);

			return self::insert($context + array(
				'tool'    => (string) $event,
				'kind'    => (string) $entry['kind'],
				'level'   => (int) $entry['level'],
				'outcome' => (string) $outcome,
				'reason'  => ($reason !== null) ? (string) $reason : null,
				'summary' => $sentence['text'],
				'subject_type'  => isset($subject['type']) ? $subject['type'] : null,
				'subject_id'    => isset($subject['id']) ? $subject['id'] : null,
				'subject_label' => isset($subject['label']) ? $subject['label'] : null,
				'detail'  => array('s' => array('k' => $sentence['key'], 'p' => $params)),
			));

		}
		catch (Throwable $e) {
			self::warn('Could not record the agent activity "'.$event.'": '.$e->getMessage());
			return 0;
		}
	}

	/**
	 * Who is calling, as the columns of a row. Null when the call is nobody's: the anonymous public
	 * tier shares one user and only reads, and a row per visit would be a stream no person owns.
	 *
	 * @param string $tool
	 * @return array|null
	 */
	protected static function getCallContext($tool) {

		$tokenId = (int) ConfigboxStorefrontMcpHelper::getTokenId();
		$isStorefrontTool = (strpos($tool, 'cbx_shop_') === 0) || ConfigboxStorefrontMcpHelper::isStorefrontTool($tool);

		if ($tokenId === 0) {

			// The back-office assistant panel: its own connection per administrator.
			if (ConfigboxMcpHelper::getCaller() === 'admin-assistant') {
				return self::describeAssistant();
			}

			// No token: the command line (stdio), or the anonymous catalogue.
			if (ConfigboxMcpHelper::getCaller() === 'anonymous' || $isStorefrontTool) {
				return null;
			}

			$context = self::describeConnection(0, 0);
			$context['connection_name'] = KText::_('AGENTLOG_CONNECTION_COMMAND_LINE', 'Command line on the server');
			$context['surface'] = self::SURFACE_ADMIN;

			return $context;
		}

		$userId = ConfigboxStorefrontMcpHelper::isBound() ? (int) ConfigboxStorefrontMcpHelper::getUserId() : 0;

		$context = self::describeConnection($tokenId, $userId);
		$context['surface'] = $isStorefrontTool ? self::SURFACE_STOREFRONT : self::SURFACE_ADMIN;

		return $context;
	}

	/**
	 * The back-office assistant panel as a connection: one per administrator (`assistant:user:<id>`),
	 * named after the panel ("AI Backend Assistant") with the administrator's name beside it, on a surface of its own.
	 *
	 * @return array
	 */
	protected static function describeAssistant() {

		$userId = (int) ConfigboxMcpBackOfficeHelper::getActingUserId();

		$context = self::describeConnection(0, 0);
		$context['connection_key'] = 'assistant:user:'.$userId;
		$context['connection_name'] = KText::_('AI_BACKEND_ASSISTANT_TITLE', 'AI Backend Assistant');
		$app = ConfigboxAssistantApp::getCurrent();

		// The administrator's own app: a connection of its own, under the app's name
		if ($app) {
			$context['connection_key'] = 'assistant-app:'.(int) $app->id;
			$context['connection_name'] = KText::sprintf(KText::_('ASSISTANT_APP_CONNECTION', '%s (own app)'), (string) $app->client_name);
		}

		$name = $userId ? trim((string) ConfigboxBackOfficeAccounts::getFullName($userId)) : '';
		$context['user_name'] = ($name !== '') ? $name : null;
		$context['surface'] = self::SURFACE_ASSISTANT;

		return $context;
	}

	/**
	 * The connection and the person behind it, as they are right now - kept on the row, so the log
	 * still reads right after the connection was renamed or the customer is gone.
	 *
	 * @param int $tokenId
	 * @param int $cbUserId
	 * @return array
	 */
	public static function getConnectionFacts($tokenId, $cbUserId) {
		return self::describeConnection((int) $tokenId, (int) $cbUserId);
	}

	/**
	 * @param int $tokenId
	 * @param int $cbUserId
	 * @return array
	 */
	protected static function describeConnection($tokenId, $cbUserId) {

		$key = 'connection:'.$tokenId.':'.$cbUserId;

		if (isset(self::$memo[$key])) {
			return self::$memo[$key];
		}

		$out = array(
			'cb_user_id'      => $cbUserId ? $cbUserId : null,
			'party_id'        => null,
			'user_name'       => null,
			'company_id'      => null,
			'company_name'    => null,
			'token_id'        => $tokenId ? $tokenId : null,
			'client_id'       => null,
			'connection_key'  => null,
			'connection_name' => '',
			'agent_id'        => null,
		);

		$db = KenedoPlatform::getDb();

		if ($tokenId) {

			$db->setPreparedQuery("SELECT `id`, `name`, `client_id`, `cb_user_id` FROM `#__cbx_api_tokens` WHERE `id` = ?", array($tokenId));
			$token = $db->loadObject();

			if ($token) {

				// The connection, not the token: an assistant renews its token every hour and stays the
				// same connection (client x customer).
				$out['connection_key'] = ConfigboxApiTokenHelper::getConnectionKey($token);

				$out['connection_name'] = (string) $token->name;
				$out['client_id'] = (trim((string) $token->client_id) !== '') ? (string) $token->client_id : null;

				if ($out['client_id'] !== null) {

					$db->setPreparedQuery("SELECT `client_name` FROM `#__cbx_oauth_clients` WHERE `client_id` = ?", array($out['client_id']));
					$clientName = trim((string) $db->loadResult());

					// The application's own name says more than the token's, which repeats it at best.
					if ($clientName !== '') {
						$out['connection_name'] = $clientName;
					}
				}

				// What the customer calls the agent ("Claude 2", "Purchasing bot") says most.
				$agentName = ConfigboxAgentAccess::getConnectionName($token);
				if ($agentName !== '') {
					$out['connection_name'] = $agentName;
				}
			}
		}

		if ($cbUserId) {

			$db->setPreparedQuery("SELECT `billing_first_name`, `billing_last_name`, `billing_email`, `billing_company_name` FROM `#__cbx_users` WHERE `id` = ?", array($cbUserId));
			$user = $db->loadObject();

			if ($user) {

				$name = trim(trim((string) $user->billing_first_name).' '.trim((string) $user->billing_last_name));
				$out['user_name'] = ($name !== '') ? $name : (trim((string) $user->billing_email) !== '' ? (string) $user->billing_email : null);

				if (trim((string) $user->billing_company_name) !== '') {
					$out['company_name'] = trim((string) $user->billing_company_name);
				}
			}

			// The company the person buys or sells for, where the store works with companies.
			try {

				if (ConfigboxCommerce2Settings::isEnabled()) {

					$partyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser($cbUserId, false);

					if ($partyId) {

						$out['party_id'] = $partyId;

						$membership = ConfigboxCommerce2Mandate::getMembership($partyId);

						if ($membership) {

							$db->setPreparedQuery("SELECT `id`, `company_name` FROM `#__cbx_company` WHERE `party_id` = ?", array((int) $membership->to_party_id));
							$company = $db->loadObject();

							$out['company_id'] = $company ? (int) $company->id : null;
							$out['company_name'] = ($company && trim((string) $company->company_name) !== '') ? (string) $company->company_name : (string) $membership->company_name;
						}
						else {

							$partner = ConfigboxCommerce2Partner::getPartnerForParty($partyId);

							if ($partner) {
								$out['company_id'] = (int) $partner->id;
								$out['company_name'] = (string) $partner->company_name;
							}
						}
					}
				}

			}
			catch (Throwable $e) {
				// A store without companies, or one whose tables are not there yet: the person alone.
			}
		}

		self::$memo[$key] = $out;

		return $out;
	}

	/**
	 * Whether what a tool threw is a failure of the store (a bug, the database) rather than the store
	 * saying no. Tools refuse by throwing an Exception with a sentence for the agent; anything else is
	 * something breaking.
	 *
	 * @param Throwable $error
	 * @return bool
	 */
	public static function isFailure($error) {

		if (!($error instanceof Exception)) {
			return true;
		}

		if ($error instanceof KenedoSystemException || $error instanceof ErrorException) {
			return true;
		}

		foreach (array('mysqli_sql_exception', 'PDOException', 'Rovexo\\CbxCore\\Framework\\Database\\DatabaseException') as $class) {
			if (class_exists($class, false) && $error instanceof $class) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array $row
	 * @return int
	 */
	protected static function insert(array $row) {

		$row += array(
			'cb_user_id' => null, 'party_id' => null, 'user_name' => null, 'company_id' => null, 'company_name' => null,
			'token_id' => null, 'client_id' => null, 'connection_key' => null, 'connection_name' => '', 'agent_id' => null,
			'surface' => self::SURFACE_STOREFRONT, 'reason' => null, 'subject_type' => null, 'subject_id' => null,
			'subject_label' => null, 'amount' => null, 'currency' => null, 'duration_ms' => null, 'detail' => null,
		);

		$detail = null;

		if (is_array($row['detail'])) {

			$detail = json_encode($row['detail'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

			if ($detail === false || strlen($detail) > self::MAX_DETAIL_BYTES) {
				// Too much to keep: the sentence's own values and a note that the rest was cut - and the ids
				// linkLeadUps() reads back, or a big answer would lose what led to its quote or order.
				$cut = array('s' => isset($row['detail']['s']) ? $row['detail']['s'] : null, 'cut' => true);
				$result = (isset($row['detail']['result']) && is_array($row['detail']['result'])) ? $row['detail']['result'] : array();
				$linkFacts = array_intersect_key($result, array_flip(self::$linkResultKeys));
				if ($linkFacts) {
					$cut['result'] = $linkFacts;
				}
				$detail = json_encode($cut, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
			}
		}

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("
			INSERT INTO `#__cbx_agent_log`
				(`occurred`, `cb_user_id`, `party_id`, `user_name`, `company_id`, `company_name`, `token_id`, `client_id`,
				 `connection_key`, `connection_name`, `agent_id`, `surface`, `tool`, `kind`, `level`, `outcome`, `summary`, `reason`,
				 `subject_type`, `subject_id`, `subject_label`, `amount`, `currency`, `duration_ms`, `request_id`, `detail`)
			VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
			array(
				gmdate('Y-m-d H:i:s'),
				$row['cb_user_id'], $row['party_id'], self::cut($row['user_name'], 190),
				$row['company_id'], self::cut($row['company_name'], 190),
				$row['token_id'], $row['client_id'],
				self::cut($row['connection_key'], 120), (string) self::cut($row['connection_name'], 190), $row['agent_id'],
				$row['surface'], (string) self::cut($row['tool'], 96), (string) self::cut($row['kind'], 24),
				(int) $row['level'], $row['outcome'], (string) self::cut($row['summary'], 500),
				($row['reason'] !== null) ? self::cut($row['reason'], 2000) : null,
				$row['subject_type'], $row['subject_id'], self::cut($row['subject_label'], 190),
				$row['amount'], $row['currency'], $row['duration_ms'], self::getRequestId(), $detail,
			)
		);

		$db->query();

		$id = (int) $db->insertid();

		// Which protocol and which signed agent (agent commerce protocols, RFC 9421 agent signatures).
		ConfigboxAgentSignature::annotateLogRow($id);

		return $id;
	}

	/** @return string The id of this request: the caller's X-Request-Id where it sent one, else ours. */
	public static function getRequestId() {

		if (self::$requestId === '') {

			$given = isset($_SERVER['HTTP_X_REQUEST_ID']) ? preg_replace('/[^A-Za-z0-9._-]/', '', (string) $_SERVER['HTTP_X_REQUEST_ID']) : '';

			self::$requestId = ($given !== '') ? substr($given, 0, 64) : bin2hex(random_bytes(8));
		}

		return self::$requestId;
	}

	/**
	 * @param string $message
	 * @return void
	 */
	protected static function warn($message) {
		try {
			KLog::log($message, 'warning');
		}
		catch (Throwable $e) {
			// Nothing left to tell anybody with.
		}
	}

	/**
	 * @param string|null $text
	 * @param int         $length
	 * @return string|null
	 */
	public static function cut($text, $length) {

		if ($text === null) {
			return null;
		}

		$text = trim(preg_replace('/\s+/u', ' ', (string) $text));

		if (function_exists('mb_strlen') && mb_strlen($text, 'UTF-8') > $length) {
			return mb_substr($text, 0, $length - 1, 'UTF-8').'…';
		}

		return $text;
	}

	// ================================================================================================
	// From a call to a sentence
	// ================================================================================================

	/**
	 * What a call was about, read from its arguments and its answer: the values the sentence needs,
	 * the subject (type, id, label) and the money.
	 *
	 * @param string $tool
	 * @param array  $entry
	 * @param array  $args
	 * @param array  $result
	 * @param string $outcome
	 * @return array params, subjectType, subjectId, subjectLabel, amount, currency
	 */
	protected static function collectFacts($tool, array $entry, array $args, array $result, $outcome) {

		$params = array();
		$subject = array('type' => null, 'id' => null, 'label' => null);
		$amount = null;
		$currency = null;

		$done = ($outcome === self::OUTCOME_OK || $outcome === self::OUTCOME_PARKED);

		// --- Plain values ---------------------------------------------------------------------
		foreach (array('query' => 'query', 'code' => 'code', 'quantity' => 'quantity', 'status' => 'status', 'name' => 'name', 'source' => 'source') as $arg => $param) {
			if (isset($args[$arg]) && is_scalar($args[$arg]) && trim((string) $args[$arg]) !== '') {
				$params[$param] = self::cut((string) $args[$arg], 80);
			}
		}

		// --- The product and the configuration ------------------------------------------------
		$positionId = isset($args['cart_position_id']) ? (int) $args['cart_position_id'] : (isset($result['cartPositionId']) ? (int) $result['cartPositionId'] : 0);
		$productId = isset($args['product_id']) ? (int) $args['product_id'] : (isset($result['product']['id']) ? (int) $result['product']['id'] : 0);

		// A removed line is gone by the time this runs, so its product was looked up before - see rememberPosition().
		if (!$productId && $positionId) {
			$productId = self::getProductIdOfPosition($positionId);
		}

		$productTitle = (isset($result['product']['title']) && is_scalar($result['product']['title'])) ? (string) $result['product']['title'] : self::getProductTitle($productId);

		if ($productTitle !== '') {
			$params['product'] = $productTitle;
			// Kept so the list can name the product in ITS reader's language - getReaderParams().
			if ($productId) {
				$params['pid'] = $productId;
			}
		}

		// --- The question and what was chosen -------------------------------------------------
		if (isset($args['question_id'])) {

			$questionTitle = self::getQuestionTitle((int) $args['question_id']);

			if ($questionTitle !== '') {
				$params['question'] = $questionTitle;
			}

			if (array_key_exists('selection', $args)) {

				$answer = '';

				// A file given as an address: where it came from, host and path. Never the query string.
				$downloadUrl = ConfigboxRemoteFileHelper::getDownloadUrl(is_array($args['selection']) ? $args['selection'] : (string) $args['selection']);

				if ($downloadUrl !== null && ConfigboxRemoteFileHelper::describeSource($downloadUrl) !== '') {
					$answer = sprintf(KText::_('AGENTLOG_FILE_FROM', 'a file from %s'), self::cut(ConfigboxRemoteFileHelper::describeSource($downloadUrl), 120));
				}

				// The store's own wording of what was chosen, where the answer carries it.
				foreach (array(isset($result['question']['outputValue']) ? $result['question']['outputValue'] : null, isset($result['outputValue']) ? $result['outputValue'] : null) as $said) {
					if ($answer === '' && is_scalar($said) && trim((string) $said) !== '') {
						$answer = (string) self::cut(strip_tags((string) $said), 80);
						break;
					}
				}

				if ($answer === '') {
					$answer = self::describeSelection((int) $args['question_id'], $args['selection']);
				}

				if ($answer !== '') {
					$params['answer'] = $answer;
				}
			}
		}

		if (isset($args['selections']) && is_array($args['selections'])) {
			$params['count'] = count($args['selections']);
		}
		elseif (isset($args['cart_position_ids']) && is_array($args['cart_position_ids'])) {
			$params['count'] = count($args['cart_position_ids']);
		}

		// --- Quotes and orders ---------------------------------------------------------------
		$quote = null;
		$order = null;

		if (isset($result['quote']) && is_array($result['quote'])) {
			$quote = $result['quote'];
		}
		elseif (isset($result['quoteId'])) {
			$quote = $result;
		}

		if (isset($result['orderId']) && isset($result['orderNumber'])) {
			$order = $result;
		}

		$quoteId = $quote ? (int) $quote['quoteId'] : (isset($args['quote_id']) ? (int) $args['quote_id'] : (isset($result['fromQuoteId']) ? (int) $result['fromQuoteId'] : 0));
		$orderId = $order ? (int) $order['orderId'] : (isset($args['order_id']) ? (int) $args['order_id'] : 0);

		// Only the caller's own documents are named: an id the store answered "not yours" to stays an id.
		// And the money is what the store ANSWERED, never what the table holds: a quote whose prices
		// are not released has a total in the database that its buyer may not see - the answer is
		// where that rule is applied, so the log repeats the answer.
		$quoteRow = ($quoteId && ($done || $quote)) ? self::getDocument('#__cbx_quote', 'quote_number', $quoteId, $quote) : null;
		$orderRow = ($orderId && ($done || $order)) ? self::getDocument('#__cbx_order', 'order_number', $orderId, $order) : null;

		if ($quoteRow) {
			$params['quote'] = $quoteRow['number'];
		}

		if ($orderRow) {
			$params['order'] = $orderRow['number'];
		}

		if ($tool === 'cbx_shop_decide_approval' && $done) {
			// Approved reads with the order, declined without: the sentences are tried in that order.
			if (isset($args['decision']) && $args['decision'] === 'decline') {
				unset($params['order']);
			}
			// Approved, and its requester checks it out and pays: no order to name
			elseif (isset($result['ordered']) && $result['ordered'] === false && !empty($result['approved'])) {
				$params['sentenceSet'] = 'checkout';
			}
		}

		// --- Customers ------------------------------------------------------------------------
		if (isset($result['customer']['name']) && is_scalar($result['customer']['name']) && $tool === 'cbx_shop_save_customer') {
			$params['customer'] = self::cut((string) $result['customer']['name'], 80);
		}

		// Which information was looked up: the source's title as the store answered it, not its id.
		if ($tool === 'cbx_shop_get_product_information' && isset($result['title']) && is_scalar($result['title']) && trim((string) $result['title']) !== '') {
			$params['document'] = self::cut((string) $result['title'], 80);
		}

		// The dealer locator: which partner, and near where.
		if (isset($result['dealer']['name']) && is_scalar($result['dealer']['name']) && in_array($tool, array('cbx_shop_get_dealer', 'cbx_shop_contact_dealer'), true)) {
			$params['dealer'] = self::cut((string) $result['dealer']['name'], 80);
		}

		if ($tool === 'cbx_shop_find_dealers') {
			$place = array();
			foreach (array('postal_code', 'city', 'country') as $field) {
				if (isset($args[$field]) && is_scalar($args[$field]) && trim((string) $args[$field]) !== '') {
					$place[] = trim((string) $args[$field]);
				}
			}
			if ($place) {
				$params['place'] = self::cut(implode(' ', $place), 80);
			}
		}

		if ($tool === 'cbx_shop_apply_as_sales_partner' && isset($args['company_name']) && is_scalar($args['company_name'])) {
			$params['company'] = self::cut((string) $args['company_name'], 80);
		}

		// --- Back office records --------------------------------------------------------------
		if (isset($args['entity']) && is_scalar($args['entity'])) {
			$params['entity'] = self::cut((string) $args['entity'], 40);
		}

		$recordId = isset($args['id']) ? (int) $args['id'] : (isset($result['id']) ? (int) $result['id'] : (isset($args['order_id']) && $entry['subject'] === 'adminorder' ? (int) $args['order_id'] : 0));

		if ($recordId && in_array($entry['subject'], array('entity', 'calculation', 'adminorder'), true)) {
			$params['id'] = $recordId;
		}
		elseif ($entry['subject'] === 'calculation' && isset($args['calculation_id'])) {
			$recordId = (int) $args['calculation_id'];
			$params['id'] = $recordId;
		}

		if ($entry['subject'] === 'entity' && $done) {
			foreach (array('title', 'name', 'label') as $field) {
				if (isset($result[$field]) && is_scalar($result[$field]) && trim((string) $result[$field]) !== '') {
					$params['label'] = self::cut((string) $result[$field], 80);
					break;
				}
			}
		}

		// A record the answer did not name (a change, a read, a deletion) is looked up: "Changed question
		// 728229" tells nobody what changed. A deleted one was looked up before - see beforeCall().
		if (!isset($params['label']) && $recordId && in_array($entry['subject'], array('entity', 'calculation'), true)) {
			$label = self::getRecordTitle(($entry['subject'] === 'calculation') ? 'calculation' : (isset($params['entity']) ? (string) $params['entity'] : ''), $recordId);
			if ($label !== '') {
				$params['label'] = $label;
			}
		}

		// --- The subject and the money --------------------------------------------------------
		switch ($entry['subject']) {

			case 'product':
				if ($productId) {
					$subject = array('type' => 'product', 'id' => $productId, 'label' => ($productTitle !== '') ? $productTitle : null);
				}
				break;

			case 'configuration':
				if ($positionId) {
					$subject = array('type' => 'configuration', 'id' => $positionId, 'label' => ($productTitle !== '') ? $productTitle : null);
				}
				elseif ($productId) {
					$subject = array('type' => 'product', 'id' => $productId, 'label' => ($productTitle !== '') ? $productTitle : null);
				}
				break;

			case 'cart':
				$cartId = isset($result['cartId']) ? (int) $result['cartId'] : (isset($result['id']) ? (int) $result['id'] : (isset($args['cart_id']) ? (int) $args['cart_id'] : 0));
				if ($cartId) {
					$subject = array('type' => 'cart', 'id' => $cartId, 'label' => null);
				}
				break;

			case 'customer':
				if (isset($result['customer']['partyId'])) {
					$subject = array('type' => 'customer', 'id' => (int) $result['customer']['partyId'], 'label' => isset($params['customer']) ? $params['customer'] : null);
				}
				break;

			case 'address':
				if (isset($result['addressId'])) {
					$subject = array('type' => 'address', 'id' => (int) $result['addressId'], 'label' => null);
				}
				break;

			case 'entity':
			case 'calculation':
				if ($recordId) {
					$subject = array('type' => ($entry['subject'] === 'calculation') ? 'calculation' : (isset($params['entity']) ? (string) $params['entity'] : 'record'), 'id' => $recordId, 'label' => isset($params['label']) ? $params['label'] : null);
				}
				break;

			case 'adminorder':
				if ($recordId) {
					$subject = array('type' => 'shoporder', 'id' => $recordId, 'label' => null);
				}
				break;
		}

		// A document outranks whatever else the call touched: an accepted quote is about the order.
		if ($orderRow && in_array($entry['subject'], array('order', 'quote'), true)) {
			$subject = array('type' => 'order', 'id' => $orderId, 'label' => $orderRow['number']);
			$amount = $orderRow['amount'];
			$currency = $orderRow['currency'];
		}

		if ($quoteRow && (!$orderRow || $entry['subject'] === 'quote') && in_array($entry['subject'], array('order', 'quote'), true)) {

			// The quote stays the subject of what was done TO the quote, so "everything about this
			// quote" finds its request, its acceptance and its approval in one list.
			$subject = array('type' => 'quote', 'id' => $quoteId, 'label' => $quoteRow['number']);

			if ($amount === null) {
				$amount = $quoteRow['amount'];
				$currency = $quoteRow['currency'];
			}
		}

		// Money is said for what binds, not for every look at a document.
		if ((int) $entry['level'] !== self::LEVEL_COMMITMENTS || !$done) {
			$amount = null;
			$currency = null;
		}

		return array(
			'params'       => $params,
			'subjectType'  => $subject['type'],
			'subjectId'    => $subject['id'],
			'subjectLabel' => self::cut($subject['label'], 190),
			'amount'       => $amount,
			'currency'     => $currency,
		);
	}

	/**
	 * Called by the MCP server BEFORE a tool runs: what the call names is looked up while it is still
	 * there. A removed cart line has no product any more once the tool is done.
	 *
	 * @param string $tool
	 * @param array  $args
	 * @return void
	 */
	public static function beforeCall($tool, $args) {

		try {

			if (!is_array($args) || (int) self::getToolEntry($tool)['level'] > self::getRecordedLevel()) {
				return;
			}

			// A deleted record has no title any more once the tool is done.
			if ($tool === 'cbx_delete_entity' && !empty($args['entity']) && is_scalar($args['entity']) && !empty($args['id'])) {
				self::getRecordTitle((string) $args['entity'], (int) $args['id']);
				return;
			}

			if ($tool !== 'cbx_shop_remove_cart_line' || empty($args['cart_position_id'])) {
				return;
			}

			self::getProductIdOfPosition((int) $args['cart_position_id']);

		}
		catch (Throwable $e) {
			// The sentence does without the product's name then.
		}
	}

	/**
	 * @param int $positionId
	 * @return int
	 */
	protected static function getProductIdOfPosition($positionId) {

		$key = 'position:'.(int) $positionId;

		if (!isset(self::$memo[$key]) || self::$memo[$key] === 0) {

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `prod_id` FROM `#__cbx_cart_positions` WHERE `id` = ?", array((int) $positionId));
			$found = (int) $db->loadResult();

			if ($found || !isset(self::$memo[$key])) {
				self::$memo[$key] = $found;
			}
		}

		return self::$memo[$key];
	}

	/**
	 * The language the sentence's names are read in: the request's.
	 *
	 * @return string
	 */
	protected static function getLabelLanguage() {
		return (string) KText::getLanguageTag();
	}

	/**
	 * A record's title from the strings table. The type is part of the key: 1 = product, 4 = question,
	 * 5 = answer - a key alone would return another record's text.
	 *
	 * @param int $type
	 * @param int $id
	 * @return string
	 */
	protected static function getTitle($type, $id) {

		$id = (int) $id;

		if ($id < 1) {
			return '';
		}

		$key = 'title:'.$type.':'.$id;

		if (!isset(self::$memo[$key])) {

			$title = '';

			try {
				$title = trim((string) ConfigboxCacheHelper::getTranslation('#__cbx_strings', (int) $type, $id, self::getLabelLanguage()));

				if ($title === '') {
					$title = trim((string) ConfigboxCacheHelper::getTranslation('#__cbx_strings', (int) $type, $id));
				}
			}
			catch (Throwable $e) {
				$title = '';
			}

			self::$memo[$key] = (string) self::cut(strip_tags($title), 120);
		}

		return self::$memo[$key];
	}

	/** @param int $productId @return string */
	protected static function getProductTitle($productId) {
		return self::getTitle(1, $productId);
	}

	/** @param int $questionId @return string */
	protected static function getQuestionTitle($questionId) {
		return self::getTitle(4, $questionId);
	}

	/**
	 * A back office record's title in the reader's language: products, pages, questions and answers
	 * from the strings table, anything else from its model (its title, name or label). Empty for a
	 * record that is gone or has none.
	 *
	 * @param string $entity The entity name, as the entity tools take it
	 * @param int    $id
	 * @return string
	 */
	protected static function getRecordTitle($entity, $id) {

		$id = (int) $id;
		$entity = (string) $entity;

		if ($id < 1 || $entity === '') {
			return '';
		}

		$types = array('product' => 1, 'page' => 3, 'question' => 4, 'answer' => 5);

		if (isset($types[$entity])) {
			return self::getTitle($types[$entity], $id);
		}

		$key = 'record:'.$entity.':'.$id.':'.self::getLabelLanguage();

		if (!isset(self::$memo[$key])) {

			$title = '';

			try {
				$record = ConfigboxEntityApiHelper::getModelForEntity($entity)->getRecord($id, self::getLabelLanguage());

				foreach (array('title', 'name', 'label') as $field) {
					if ($record && isset($record->{$field}) && is_scalar($record->{$field}) && trim((string) $record->{$field}) !== '') {
						$title = trim(strip_tags((string) $record->{$field}));
						break;
					}
				}
			}
			catch (Throwable $e) {
				$title = '';
			}

			self::$memo[$key] = (string) self::cut($title, 120);
		}

		return self::$memo[$key];
	}

	/**
	 * What a kind of record is called in a sentence ("question", "Frage"). Kinds without a word of
	 * their own read as their entity name with spaces ("product list").
	 *
	 * @param string $entity
	 * @return string
	 */
	public static function getEntityNoun($entity) {

		$nouns = array(
			'product'            => array('AGENTLOG_ENTITY_PRODUCT', 'product'),
			'page'               => array('AGENTLOG_ENTITY_PAGE', 'page'),
			'question'           => array('AGENTLOG_ENTITY_QUESTION', 'question'),
			'answer'             => array('AGENTLOG_ENTITY_ANSWER', 'answer'),
			'calculation'        => array('AGENTLOG_ENTITY_CALCULATION', 'calculation'),
			'calculation-matrix' => array('AGENTLOG_ENTITY_CALCULATION_MATRIX', 'price table'),
			'calculation-code'   => array('AGENTLOG_ENTITY_CALCULATION_CODE', 'calculation code'),
			'product-list'       => array('AGENTLOG_ENTITY_PRODUCT_LIST', 'product list'),
		);

		$entity = (string) $entity;

		if (isset($nouns[$entity])) {
			return KText::_($nouns[$entity][0], $nouns[$entity][1]);
		}

		return str_replace('-', ' ', $entity);
	}

	/**
	 * The values a sentence is filled with, made readable for whoever reads it: the product and the
	 * record named in the READER's language (looked up again where the row kept their ids, the stored
	 * name otherwise), the record's title next to its id, and the kind of record in words.
	 *
	 * @param array       $params The values as stored
	 * @param object|null $row    The stored row, for its subject (rows from before the ids were kept)
	 * @return array
	 */
	protected static function getReaderParams(array $params, $row = null) {

		// The product, in the reader's language.
		if (isset($params['product'])) {

			$productId = isset($params['pid']) ? (int) $params['pid'] : 0;

			if (!$productId && $row && (string) $row->subject_type === 'product') {
				$productId = (int) $row->subject_id;
			}

			// Rows written before the id was kept: a configuration's line knows its product while it is there.
			if (!$productId && $row && (string) $row->subject_type === 'configuration') {
				$productId = self::getProductIdOfPosition((int) $row->subject_id);
			}

			$title = $productId ? self::getProductTitle($productId) : '';

			if ($title !== '') {
				$params['product'] = $title;
			}
		}

		// A back office record: its title in the reader's language, next to its id.
		if (isset($params['id']) && (isset($params['entity']) || ($row && (string) $row->subject_type === 'calculation'))) {

			$entity = isset($params['entity']) ? (string) $params['entity'] : 'calculation';
			$title = self::getRecordTitle($entity, (int) $params['id']);

			if ($title === '' && isset($params['label'])) {
				$title = (string) $params['label'];
			}

			if ($title !== '') {
				$params['id'] = sprintf(KText::_('AGENTLOG_RECORD_NAMED', '“%1$s” (%2$s)'), $title, $params['id']);
			}
		}

		// The kind in words where the sentence is about one record ("Changed question …"); the sentences
		// about a kind as such ("Listed … records") keep the entity name the tool was called with.
		if (isset($params['entity']) && isset($params['id'])) {
			$params['entity'] = self::getEntityNoun($params['entity']);
		}

		return $params;
	}

	/**
	 * The row's subject as the reader reads it - the product in their language where the row is about
	 * one; the stored label otherwise (a document number reads the same in every language).
	 *
	 * @param object $row
	 * @return string
	 */
	public static function getSubjectLabel($row) {

		$label = trim((string) $row->subject_label);
		$detail = self::getDetail($row);
		$stored = (isset($detail['s']['p']) && is_array($detail['s']['p'])) ? $detail['s']['p'] : array();

		// A back office record: its title in the reader's language, as the sentence names it.
		if ((isset($stored['entity']) && (string) $stored['entity'] === (string) $row->subject_type) || (string) $row->subject_type === 'calculation') {
			$title = self::getRecordTitle((string) $row->subject_type, (int) $row->subject_id);
			return ($title !== '') ? $title : $label;
		}

		if ($label !== '' && (string) $row->subject_type === 'product') {
			$title = self::getProductTitle((int) $row->subject_id);
			return ($title !== '') ? $title : $label;
		}

		if ($label !== '' && (string) $row->subject_type === 'configuration') {
			$productId = isset($stored['pid']) ? (int) $stored['pid'] : self::getProductIdOfPosition((int) $row->subject_id);
			$title = $productId ? self::getProductTitle($productId) : '';
			return ($title !== '') ? $title : $label;
		}

		return $label;
	}

	/**
	 * What was chosen for a question, readable: the answer's title when the selection names one of
	 * the question's answers, the value itself for a number or a short text, and nothing for a clear.
	 * A long free text is cut: what somebody typed into a text question is theirs, and the log is not
	 * where it is kept.
	 *
	 * @param int   $questionId
	 * @param mixed $selection
	 * @return string
	 */
	protected static function describeSelection($questionId, $selection) {

		if ($selection === null || $selection === '' || $selection === array()) {
			return '';
		}

		$values = is_array($selection) ? $selection : array($selection);
		$out = array();

		foreach ($values as $value) {

			if (!is_scalar($value)) {
				continue;
			}

			$title = '';

			if (ctype_digit((string) $value)) {

				$key = 'answerOf:'.(int) $questionId.':'.(int) $value;

				if (!isset(self::$memo[$key])) {

					$db = KenedoPlatform::getDb();
					$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_answers` WHERE `id` = ? AND `question_id` = ?", array((int) $value, (int) $questionId));

					self::$memo[$key] = ((int) $db->loadResult() > 0);
				}

				if (self::$memo[$key]) {
					$title = self::getTitle(5, (int) $value);
				}
			}

			$out[] = ($title !== '') ? $title : self::cut((string) $value, 40);
		}

		return implode(', ', array_slice($out, 0, 6));
	}

	/**
	 * A quote's or an order's number, and its net total as the store's answer gave it.
	 *
	 * @param string     $table
	 * @param string     $numberColumn
	 * @param int        $id
	 * @param array|null $projection The document as the tool answered it; null when the answer had none.
	 * @return array|null number, amount, currency
	 */
	protected static function getDocument($table, $numberColumn, $id, $projection = null) {

		try {

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `".$numberColumn."` FROM `".$table."` WHERE `id` = ?", array((int) $id));
			$number = trim((string) $db->loadResult());

			if ($number === '') {
				return null;
			}

			$amount = null;
			$currency = null;

			if (is_array($projection) && isset($projection['totals']['net']) && is_numeric($projection['totals']['net']) && (float) $projection['totals']['net'] > 0) {
				$amount = (float) $projection['totals']['net'];
				$currency = (isset($projection['currency']) && trim((string) $projection['currency']) !== '') ? strtoupper(substr((string) $projection['currency'], 0, 3)) : null;
			}

			return array('number' => $number, 'amount' => $amount, 'currency' => $currency);

		}
		catch (Throwable $e) {
			return null;
		}
	}

	/**
	 * The sentence for a call: the first of the tool's sentences whose placeholders can all be
	 * filled. A tool with none (a site's own, or one the map does not know yet) reads by its title,
	 * or failing that by its name.
	 *
	 * @param array  $entry
	 * @param array  $params
	 * @param string $outcome
	 * @param string $tool
	 * @return array key, text
	 */
	protected static function chooseSentence(array $entry, array $params, $outcome, $tool) {

		$candidates = ($outcome === self::OUTCOME_PARKED && !empty($entry['parked'])) ? $entry['parked'] : $entry['sentences'];

		// A set of its own for one outcome of a tool (collectFacts() names it; never a placeholder - those are lower case)
		if (!empty($params['sentenceSet']) && $params['sentenceSet'] !== 'sentences' && !empty($entry[$params['sentenceSet']]) && is_array($entry[$params['sentenceSet']])) {
			$candidates = $entry[$params['sentenceSet']];
		}

		foreach ($candidates as $candidate) {

			$text = self::fill(KText::_($candidate[0], $candidate[1]), $params);

			if ($text !== null) {
				return array('key' => $candidate[0], 'text' => self::capitalise($text));
			}
		}

		if (!empty($entry['title'])) {
			return array('key' => '', 'text' => (string) $entry['title']);
		}

		return array('key' => '', 'text' => $tool);
	}

	/**
	 * A sentence starts with a capital, also where a language puts a value first ("{entity} {id}
	 * gewijzigd" with "vraag" in it).
	 *
	 * @param string $text
	 * @return string
	 */
	protected static function capitalise($text) {
		$text = (string) $text;
		return ($text === '') ? '' : mb_strtoupper(mb_substr($text, 0, 1, 'UTF-8'), 'UTF-8').mb_substr($text, 1, null, 'UTF-8');
	}

	/**
	 * @param string $template
	 * @param array  $params
	 * @return string|null Null when a placeholder has no value.
	 */
	protected static function fill($template, array $params) {

		$missing = false;

		$text = preg_replace_callback('/\{([a-z]+)\}/', function($match) use ($params, &$missing) {

			if (!isset($params[$match[1]]) || (string) $params[$match[1]] === '') {
				$missing = true;
				return '';
			}

			return (string) $params[$match[1]];

		}, (string) $template);

		return $missing ? null : $text;
	}

	/**
	 * The sentence of a stored row in the READER's language: the row keeps which sentence it was and
	 * its values, so a German customer reads German whatever language the agent's request ran in.
	 * Rows without that (carried over from the old list, or a site's own tool) read as they were stored.
	 *
	 * @param object $row
	 * @return string Without the amount.
	 */
	public static function getSentence($row) {

		$detail = self::getDetail($row);

		if (!empty($detail['s']['k'])) {

			$english = self::getEnglishSentences();
			$key = (string) $detail['s']['k'];

			// The record's title is part of {id} now - the older sentence would say it twice.
			if ($key === 'AGENTLOG_S_CREATE_ENTITY_LABEL') {
				$key = 'AGENTLOG_S_CREATE_ENTITY';
			}

			if (isset($english[$key])) {

				$params = (isset($detail['s']['p']) && is_array($detail['s']['p'])) ? $detail['s']['p'] : array();
				$text = self::fill(KText::_($key, $english[$key]), self::getReaderParams($params, $row));

				if ($text !== null) {
					return self::capitalise($text);
				}
			}
		}

		// As stored - less the amount, which the row shows by itself.
		$summary = (string) $row->summary;
		$cut = strpos($summary, ' – ');

		return ($row->amount !== null && $cut !== false) ? substr($summary, 0, $cut) : $summary;
	}

	/** @return string[] sentence key => English */
	protected static function getEnglishSentences() {

		if (!isset(self::$memo['english'])) {

			$english = array();

			foreach (self::getToolMap() as $entry) {
				foreach (array_merge($entry['sentences'], isset($entry['parked']) ? $entry['parked'] : array(), isset($entry['checkout']) ? $entry['checkout'] : array()) as $candidate) {
					$english[$candidate[0]] = $candidate[1];
				}
			}

			self::$memo['english'] = $english;
		}

		return self::$memo['english'];
	}

	/**
	 * @param object $row
	 * @return array
	 */
	public static function getDetail($row) {

		if (empty($row->detail)) {
			return array();
		}

		$detail = json_decode((string) $row->detail, true);

		return is_array($detail) ? $detail : array();
	}

	/**
	 * @param string      $sentence
	 * @param float|null  $amount
	 * @param string|null $currency
	 * @return string "Accepted quote Q-2026-0142 – € 4,310.00 net"
	 */
	protected static function withAmount($sentence, $amount, $currency) {

		if ($amount === null) {
			return $sentence;
		}

		return $sentence.' – '.self::formatAmount($amount, $currency).' '.KText::_('AGENTLOG_NET', 'net');
	}

	/**
	 * @param float       $amount
	 * @param string|null $currency ISO code
	 * @return string
	 */
	public static function formatAmount($amount, $currency) {

		$symbols = array('EUR' => '€', 'USD' => '$', 'GBP' => '£', 'JPY' => '¥');
		$code = strtoupper((string) $currency);

		$decimals = KText::_('DECIMAL_MARK', '.');
		$thousands = KText::_('DIGIT_GROUPING_SYMBOL', ',');

		$number = number_format((float) $amount, 2, $decimals, $thousands);

		if (isset($symbols[$code])) {
			return ConfigboxCurrencyHelper::applyCurrencyPattern($symbols[$code], $number);
		}

		return ($code !== '') ? $number.' '.$code : $number;
	}

	// ================================================================================================
	// What is kept of the arguments and the answer
	// ================================================================================================

	/**
	 * The arguments as the log keeps them: secrets and personal data replaced by a marker, long texts
	 * cut, big structures thinned. The point is to see WHAT was asked, not to keep a copy of it.
	 *
	 * @param mixed  $value
	 * @param string $name  The key the value sits under.
	 * @param int    $depth
	 * @return mixed
	 */
	public static function trimForDetail($value, $name = '', $depth = 0) {

		if ($name !== '' && self::isWithheldKey($name) && $value !== null && $value !== '' && !is_bool($value)) {
			return self::WITHHELD;
		}

		if (is_array($value)) {

			if ($depth >= 4) {
				return '['.count($value).' …]';
			}

			$out = array();
			$kept = 0;

			foreach ($value as $key => $item) {

				if ($kept >= 30) {
					$out['…'] = (count($value) - $kept).' more';
					break;
				}

				$out[$key] = self::trimForDetail($item, is_string($key) ? $key : $name, $depth + 1);
				$kept++;
			}

			return $out;
		}

		if (is_string($value)) {

			// An address keeps its host and path; what follows the question mark may be a signature.
			if ($name === 'url' && preg_match('#^https?://#i', $value)) {
				return self::cut((string) preg_replace('/[?#].*$/s', '', $value), 160);
			}

			// The same address inside the JSON text of a file upload selection.
			if ($name === 'selection' && strpos($value, '"url"') !== false && is_array(json_decode($value, true))) {
				return self::trimForDetail(json_decode($value, true), $name, $depth);
			}

			return self::cut($value, 160);
		}

		if (is_scalar($value) || $value === null) {
			return $value;
		}

		return gettype($value);
	}

	/**
	 * Whether a key names something that does not belong in a log: a secret, or what identifies or
	 * locates a person. Ids are kept - they are how the row is traced.
	 *
	 * @param string $name
	 * @return bool
	 */
	protected static function isWithheldKey($name) {

		$name = strtolower((string) $name);

		if (preg_match('/(^id$|_ids?$|^ids$)/', $name)) {
			return false;
		}

		if (preg_match('/(password|passwd|secret|token|authorization|api_?key|credential|iban|bic|card|cvc|cvv)/', $name)) {
			return true;
		}

		return (bool) preg_match('/(e?mail|phone|mobile|fax|first_?name|last_?name|^name$|recipient|contact|street|line[0-9]|^address$|postal|postcode|zip|city|tax_id|vat|registration|birth|^note$|comment|message|website)/', $name);
	}

	/**
	 * The keys of an answer that linkLeadUps() reads back from the entry's detail - kept whatever the
	 * cap in summariseResult() leaves out. The quote answer puts `quotedCartId` last, after the quote's
	 * own fields; when those grew past the cap (December 2026: validity, expiry, amending) the cart id
	 * fell off, and a quote was linked to nothing but the request itself.
	 */
	protected static $linkResultKeys = array('quotedCartId', 'orderedCartId', 'currentCartId', 'orderId', 'orderNumber', 'fromQuoteId');

	/**
	 * The facts of an answer worth keeping: its top-level ids, numbers, flags and short texts, and how
	 * many entries its lists have. Never the lists themselves - a product structure or a cart is what
	 * the store already holds. At most 24 keys, plus the ones the lead-up links need ($linkResultKeys).
	 *
	 * @param array $result
	 * @return array
	 */
	protected static function summariseResult(array $result) {

		$out = array();

		foreach ($result as $key => $value) {

			if (count($out) >= 24) {
				break;
			}

			if (!is_string($key)) {
				continue;
			}

			if (is_array($value)) {

				if ($key === 'totals' || $key === 'price' || $key === 'payment') {
					$out[$key] = self::trimForDetail($value, $key, 2);
				}
				elseif ($value && array_keys($value) === range(0, count($value) - 1)) {
					$out[$key] = count($value).' entries';
				}

				continue;
			}

			if (in_array($key, array('next', 'note', 'url', 'documentUrl', 'approveUrl', 'customerDocumentUrl'), true)) {
				continue;
			}

			$out[$key] = self::trimForDetail($value, $key, 1);
		}

		foreach (self::$linkResultKeys as $key) {
			if (!array_key_exists($key, $out) && isset($result[$key]) && is_scalar($result[$key])) {
				$out[$key] = $result[$key];
			}
		}

		return $out;
	}

	// ================================================================================================
	// Reading
	// ================================================================================================

	/**
	 * The filters a list can be narrowed by, cleaned: unknown keys dropped, values typed.
	 *
	 *   period      a shortcut (1d, 7d, 30d, 90d) or a range of days `2026-01-01..2026-03-31`
	 *   show        the categories to show (getCategoryLabels()): comma-separated, an array, or `none`;
	 *               null = no narrowing. Ignored when `tool` names one tool. Notable entries
	 *               (isNotable()) show whatever is ticked.
	 *   level       1, 2 or 3 - entries up to that level (no screen offers it any more; old links do)
	 *   outcome     ok | parked | refused | error | problems (refused and failed)
	 *   kind        a key of getKindLabels() (likewise only from old links)
	 *   tool        a tool name
	 *   actor       `u:<shop user id>` or `c:<company id>`
	 *   connection  a connection key as ConfigboxApiTokenHelper::getConnectionKey() makes it
	 *   agents      several connections ("Agents" menu): connection keys, or ids of #__cbx_agent_connection
	 *               (the agent list's "See what it did" link sends `agents[]=<id>`); null = no narrowing
	 *   notable     1 = only the notable entries (isNotable())
	 *   subject     `<type>:<id>`, e.g. `quote:12`
	 *   q           words to find in the sentence, the names and the reason
	 *
	 * @param array $input
	 * @return array
	 */
	public static function cleanFilters(array $input) {

		$out = array('period' => '', 'show' => null, 'notable' => 0, 'agents' => null, 'level' => 0, 'outcome' => '', 'kind' => '', 'tool' => '', 'actor' => '', 'connection' => '', 'subject' => '', 'ledto' => '', 'q' => '');

		$out['show'] = isset($input['show']) ? self::cleanCategories($input['show']) : null;

		// "Nothing ticked" arrives as `none` and stays an empty list; an empty string is no choice at all.
		if (isset($input['show']) && $input['show'] === '') {
			$out['show'] = null;
		}

		$period = isset($input['period']) ? trim((string) $input['period']) : '';

		if (isset(self::getPeriodSeconds()[$period]) || ConfigboxPeriodPickerHelper::parseRange($period) !== null) {
			$out['period'] = $period;
		}

		$out['notable'] = !empty($input['notable']) ? 1 : 0;
		$out['agents'] = isset($input['agents']) ? self::cleanAgents($input['agents']) : null;

		$level = isset($input['level']) ? (int) $input['level'] : 0;
		$out['level'] = ($level >= self::LEVEL_COMMITMENTS && $level <= self::LEVEL_EVERYTHING) ? $level : 0;

		$outcome = isset($input['outcome']) ? (string) $input['outcome'] : '';
		$out['outcome'] = (isset(self::getOutcomeLabels()[$outcome]) || $outcome === 'problems') ? $outcome : '';

		$kind = isset($input['kind']) ? (string) $input['kind'] : '';
		$out['kind'] = isset(self::getKindLabels()[$kind]) ? $kind : '';

		$tool = isset($input['tool']) ? (string) $input['tool'] : '';
		$out['tool'] = preg_match('/^[a-z0-9_]{1,96}$/', $tool) ? $tool : '';

		$actor = isset($input['actor']) ? (string) $input['actor'] : '';
		$out['actor'] = preg_match('/^(u|c):[0-9]+$/', $actor) ? $actor : '';

		$connection = isset($input['connection']) ? (string) $input['connection'] : '';
		$out['connection'] = preg_match('/^(token:[0-9]+|client:[A-Za-z0-9._~-]{1,64}\|user:[0-9]+|assistant:user:[0-9]+)$/', $connection) ? $connection : '';

		$subject = isset($input['subject']) ? (string) $input['subject'] : '';
		$out['subject'] = preg_match('/^[a-z_-]{1,24}:[0-9]+$/', $subject) ? $subject : '';

		// What led to one quote or order (linkLeadUps()).
		$ledTo = isset($input['ledto']) ? (string) $input['ledto'] : '';
		$out['ledto'] = preg_match('/^(quote|order):[1-9][0-9]*$/', $ledTo) ? $ledTo : '';

		$out['q'] = isset($input['q']) ? (string) self::cut((string) $input['q'], 100) : '';

		return $out;
	}

	/**
	 * Whether an entry stands out in the list whatever is shown: what binds somebody (an order placed, a
	 * quote requested or accepted, an approval, an account request, a deletion - the level the store
	 * always records) and whatever did not simply go through (waiting for approval, refused, failed).
	 *
	 * @param object $row
	 * @return bool
	 */
	public static function isNotable($row) {
		return ((int) $row->level === self::LEVEL_COMMITMENTS) || in_array((string) $row->outcome, array(self::OUTCOME_PARKED, self::OUTCOME_REFUSED, self::OUTCOME_ERROR), true);
	}

	/** @return string isNotable() as SQL */
	protected static function getNotableCondition() {
		return "(`level` = ".(int) self::LEVEL_COMMITMENTS." OR `outcome` IN ('parked', 'refused', 'error'))";
	}

	/**
	 * The "Agents" choice, cleaned: connection keys. A number is the id of an agent connection
	 * (#__cbx_agent_connection) and is turned into its key; `none` is "nothing ticked".
	 *
	 * @param mixed $value An array, comma-separated, or `none`.
	 * @return string[]|null
	 */
	public static function cleanAgents($value) {

		if (is_string($value)) {

			if (trim($value) === '') {
				return null;
			}

			if (trim($value) === 'none') {
				return array();
			}

			$value = explode(',', $value);
		}

		if (!is_array($value)) {
			return null;
		}

		$out = array();
		$ids = array();

		foreach ($value as $item) {

			if (!is_scalar($item)) {
				continue;
			}

			$item = trim((string) $item);

			if (ctype_digit($item)) {
				$ids[] = (int) $item;
			}
			elseif (preg_match('/^(token:[0-9]+|client:[A-Za-z0-9._~-]{1,64}\|user:[0-9]+|assistant:user:[0-9]+)$/', $item)) {
				$out[] = $item;
			}
		}

		if ($ids && ConfigboxUpdateHelper::tableExists('#__cbx_agent_connection')) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `connection_key` FROM `#__cbx_agent_connection` WHERE `id` IN (?)", array($ids));
			$out = array_merge($out, array_map('strval', (array) $db->loadResultList()));
		}

		$out = array_values(array_unique($out));

		return ($out || $ids) ? $out : null;
	}

	/**
	 * An "Agents" choice as the request carries it.
	 *
	 * @param string[] $keys
	 * @return string
	 */
	public static function encodeAgents(array $keys) {
		return $keys ? implode(',', $keys) : 'none';
	}

	/**
	 * What a list shows - the "Show" categories, "Notable only" and the "Agents" - from the request,
	 * else from what this reader chose before (remembered for the session, like the other lists'
	 * filters), else the defaults.
	 *
	 * A link that comes to the list about one thing (a quote, a tool, a connection, an agent from the
	 * agent list) shows everything about it: it neither uses nor changes the remembered choice - a
	 * remembered "no selections" would make a link from an agent's session look empty. The list then
	 * sends `transient=1` with every reload until the reader clears the filters, and a reload about a
	 * subject or a tool is never remembered either.
	 *
	 * @param string $stateKey  Which list remembers it ('agentactivity', 'accountagentactivity').
	 * @param string $audience  'admin' | 'customer'
	 * @return array show (string[]), notable (int), agents (string[]|null), isLink (bool)
	 */
	public static function resolveChoices($stateKey, $audience) {

		$path = $stateKey.'.agentlog';
		$remembered = KenedoViewHelper::getState($path, array());
		$remembered = is_array($remembered) ? $remembered : array();

		$askedShow = KRequest::getString('show', null);
		$askedNotable = KRequest::getString('notable', null);
		$askedAgents = KRequest::getVar('agents', null, 'METHOD', 'raw');

		$choices = array(
			'show'    => self::getDefaultCategories($audience),
			'notable' => 0,
			'agents'  => null,
			'isLink'  => false,
		);

		// A link about one thing: everything about it, nothing remembered.
		$isLink = ($askedShow === null && $askedNotable === null)
			&& (KRequest::getString('subject', '') !== '' || KRequest::getString('ledto', '') !== '' || KRequest::getString('tool', '') !== '' || KRequest::getString('connection', '') !== '' || $askedAgents !== null);

		if ($isLink) {
			$choices['isLink'] = true;
			$choices['show'] = self::getOfferedCategories($audience);
			$choices['agents'] = ($askedAgents !== null) ? self::cleanAgents($askedAgents) : null;
			return $choices;
		}

		if (isset($remembered['show']) && is_array($remembered['show'])) {
			$choices['show'] = array_values(array_intersect(self::getOfferedCategories($audience), $remembered['show']));
		}

		if (isset($remembered['notable'])) {
			$choices['notable'] = (int) $remembered['notable'] ? 1 : 0;
		}

		if (array_key_exists('agents', $remembered)) {
			$choices['agents'] = is_array($remembered['agents']) ? $remembered['agents'] : null;
		}

		if ($askedShow !== null) {
			$cleaned = self::cleanCategories($askedShow, $audience);
			$choices['show'] = ($cleaned === null) ? self::getDefaultCategories($audience) : $cleaned;
		}

		if ($askedNotable !== null) {
			$choices['notable'] = ($askedNotable === '1') ? 1 : 0;
		}

		if ($askedAgents !== null) {
			$choices['agents'] = self::cleanAgents($askedAgents);
		}

		$transient = (KRequest::getString('transient', '') === '1')
			|| KRequest::getString('subject', '') !== '' || KRequest::getString('ledto', '') !== '' || KRequest::getString('tool', '') !== '';

		if (!$transient) {
			KenedoViewHelper::setState($path, array('show' => $choices['show'], 'notable' => $choices['notable'], 'agents' => $choices['agents']));
		}

		return $choices;
	}

	/**
	 * Whether a list shows something else than it does untouched - what "Clear filters" undoes.
	 *
	 * @param array  $filters Cleaned.
	 * @param string $audience
	 * @return bool
	 */
	public static function isFiltered(array $filters, $audience = 'admin') {

		foreach (array('period', 'outcome', 'kind', 'tool', 'actor', 'connection', 'subject', 'ledto', 'q') as $name) {
			if (isset($filters[$name]) && (string) $filters[$name] !== '') {
				return true;
			}
		}

		if ($filters['level'] || $filters['notable'] || is_array($filters['agents'])) {
			return true;
		}

		$default = self::getDefaultCategories($audience);
		$show = is_array($filters['show']) ? $filters['show'] : $default;

		return (array_diff($default, $show) || array_diff($show, $default));
	}

	/** @return int[] period key => seconds */
	public static function getPeriodSeconds() {
		return array('1d' => 86400, '7d' => 7 * 86400, '30d' => 30 * 86400, '90d' => 90 * 86400);
	}

	/**
	 * Everything, for the back office.
	 *
	 * @param array $filters See cleanFilters().
	 * @param int   $limit
	 * @param int   $offset
	 * @return array rows (object[]), total (int)
	 */
	public static function find(array $filters, $limit = self::PAGE_SIZE, $offset = 0) {
		return self::query(self::cleanFilters($filters), 0, $limit, $offset);
	}

	/**
	 * One shop user's own entries - what the storefront shows. The user is part of the query and not
	 * a filter a caller could leave out; the `actor` filter is ignored here.
	 *
	 * @param int   $cbUserId
	 * @param array $filters
	 * @param int   $limit
	 * @param int   $offset
	 * @return array rows (object[]), total (int)
	 */
	public static function findForUser($cbUserId, array $filters, $limit = self::PAGE_SIZE, $offset = 0) {

		$cbUserId = (int) $cbUserId;

		if ($cbUserId < 1) {
			return array('rows' => array(), 'total' => 0);
		}

		$filters = self::cleanFilters($filters);
		$filters['actor'] = '';

		return self::query($filters, $cbUserId, $limit, $offset);
	}

	/**
	 * @param array $filters  Cleaned.
	 * @param int   $cbUserId 0 = everybody.
	 * @param int   $limit
	 * @param int   $offset
	 * @return array
	 */
	protected static function query(array $filters, $cbUserId, $limit, $offset) {

		$where = array('1 = 1');
		$params = array();

		if ($cbUserId) {
			$where[] = '`cb_user_id` = ?';
			$params[] = (int) $cbUserId;
		}

		if ($filters['period'] !== '') {

			$seconds = self::getPeriodSeconds();

			if (isset($seconds[$filters['period']])) {
				$where[] = '`occurred` >= ?';
				$params[] = gmdate('Y-m-d H:i:s', time() - $seconds[$filters['period']]);
			}
			else {
				// The days are the reader's days: turned into UTC, like the rows.
				$range = ConfigboxPeriodPickerHelper::parseRange($filters['period']);
				$where[] = '`occurred` >= ? AND `occurred` < ?';
				$params[] = KenedoTimeHelper::getNormalizedTime($range[0].' 00:00:00', 'Y-m-d H:i:s');
				$params[] = KenedoTimeHelper::getNormalizedTime(date('Y-m-d', strtotime($range[1].' 12:00:00 +1 day')).' 00:00:00', 'Y-m-d H:i:s');
			}
		}

		// The categories ticked - unless one tool is asked for, which says more.
		if (is_array($filters['show']) && $filters['tool'] === '') {

			$all = array_keys(self::getToolMap());
			$tools = self::getToolsOfCategories($filters['show']);
			$withOther = in_array(self::CATEGORY_OTHER, $filters['show'], true);
			$everything = !array_diff(self::getOfferedCategories('admin'), $filters['show']);

			if (!$everything) {

				$parts = array();

				if ($tools) {
					$parts[] = '`tool` IN ('.implode(', ', array_fill(0, count($tools), '?')).')';
					$params = array_merge($params, $tools);
				}

				if ($withOther) {
					$parts[] = '`tool` NOT IN ('.implode(', ', array_fill(0, count($all), '?')).')';
					$params = array_merge($params, $all);
				}

				// The notable ones show whatever is ticked: unticking the selections must not hide the
				// one that was refused.
				$parts[] = self::getNotableCondition();

				$where[] = '('.implode(' OR ', $parts).')';
			}
		}

		if ($filters['notable']) {
			$where[] = self::getNotableCondition();
		}

		if (is_array($filters['agents'])) {
			if ($filters['agents']) {
				$where[] = '`connection_key` IN ('.implode(', ', array_fill(0, count($filters['agents']), '?')).')';
				$params = array_merge($params, $filters['agents']);
			}
			else {
				$where[] = '1 = 0';
			}
		}

		if ($filters['level']) {
			$where[] = '`level` <= ?';
			$params[] = (int) $filters['level'];
		}

		if ($filters['outcome'] === 'problems') {
			$where[] = "`outcome` IN ('refused', 'error')";
		}
		elseif ($filters['outcome'] !== '') {
			$where[] = '`outcome` = ?';
			$params[] = $filters['outcome'];
		}

		if ($filters['kind'] !== '') {
			$where[] = '`kind` = ?';
			$params[] = $filters['kind'];
		}

		if ($filters['tool'] !== '') {
			$where[] = '`tool` = ?';
			$params[] = $filters['tool'];
		}

		if ($filters['actor'] !== '') {
			$where[] = (substr($filters['actor'], 0, 1) === 'u') ? '`cb_user_id` = ?' : '`company_id` = ?';
			$params[] = (int) substr($filters['actor'], 2);
		}

		if ($filters['connection'] !== '') {

			$where[] = '`connection_key` = ?';
			$params[] = $filters['connection'];
		}

		if ($filters['subject'] !== '') {
			list($type, $id) = explode(':', $filters['subject']);
			$where[] = '`subject_type` = ? AND `subject_id` = ?';
			$params[] = $type;
			$params[] = (int) $id;
		}

		if ($filters['ledto'] !== '' && self::hasLinkTable()) {

			list($type, $id) = explode(':', $filters['ledto']);

			// Linked to it, or about it. An order also gets what led to the quote it was made of, also
			// when the store turned the quote into the order later (an approval).
			$parts = array(
				'`id` IN (SELECT `log_id` FROM `'.self::LINK_TABLE.'` WHERE `target_type` = ? AND `target_id` = ?)',
				'(`subject_type` = ? AND `subject_id` = ?)',
			);
			array_push($params, $type, (int) $id, $type, (int) $id);

			if ($type === 'order') {
				$parts[] = "`id` IN (SELECT `log_id` FROM `".self::LINK_TABLE."` WHERE `target_type` = 'quote' AND `target_id` IN (SELECT `id` FROM `#__cbx_quote` WHERE `converted_order_id` = ?))";
				$parts[] = "(`subject_type` = 'quote' AND `subject_id` IN (SELECT `id` FROM `#__cbx_quote` WHERE `converted_order_id` = ?))";
				array_push($params, (int) $id, (int) $id);
			}

			$where[] = '('.implode(' OR ', $parts).')';
		}

		if ($filters['q'] !== '') {

			foreach (array_slice(preg_split('/\s+/u', $filters['q'], -1, PREG_SPLIT_NO_EMPTY), 0, 5) as $word) {

				$like = '%'.addcslashes($word, '%_\\').'%';
				$columns = $cbUserId
					? array('summary', 'subject_label', 'connection_name', 'reason')
					: array('summary', 'subject_label', 'connection_name', 'reason', 'user_name', 'company_name', 'tool');

				$parts = array();

				foreach ($columns as $column) {
					$parts[] = '`'.$column.'` LIKE ?';
					$params[] = $like;
				}

				$where[] = '('.implode(' OR ', $parts).')';
			}
		}

		$limit = max(1, min(200, (int) $limit));
		$offset = max(0, (int) $offset);

		$db = KenedoPlatform::getDb();

		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_agent_log` WHERE ".implode(' AND ', $where), $params);
		$total = (int) $db->loadResult();

		$db->setPreparedQuery("SELECT * FROM `#__cbx_agent_log` WHERE ".implode(' AND ', $where)." ORDER BY `occurred` DESC, `id` DESC LIMIT ".$limit." OFFSET ".$offset, $params);
		$rows = (array) $db->loadObjectList();

		self::attachLeadTargets($rows);

		// Each row under the agent's name as it is now - the customer may have renamed it since.
		$names = ConfigboxAgentAccess::getConnectionNames(array_map(function($row) { return (string) $row->connection_key; }, $rows));
		foreach ($rows as $row) {
			if (isset($names[(string) $row->connection_key])) {
				$row->connection_name = $names[(string) $row->connection_key];
			}
		}

		return array('rows' => $rows, 'total' => $total);
	}

	/**
	 * A second line for the Company filter's choices, so that companies of the same name can be told apart:
	 * the partner code and the town, or that the company is no longer among the store's companies (the log
	 * keeps the name of a deleted one).
	 *
	 * @param string[] $values The choices' values (c:<id> and u:<id>; only the companies get a line)
	 * @return string[] value => detail
	 */
	public static function getActorDetails(array $values) {

		$ids = array();
		foreach ($values as $value) {
			if (preg_match('/^c:([0-9]+)$/', (string) $value, $m)) {
				$ids[] = (int) $m[1];
			}
		}
		if (!$ids) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `partner_code`, `city` FROM `#__cbx_company` WHERE `id` IN (:ids)", array('ids' => $ids));
		$found = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$found[(int) $row->id] = implode(' · ', array_filter(array(trim((string) $row->partner_code), trim((string) $row->city)), 'strlen'));
		}

		$gone = KText::_('AGENTLOG_COMPANY_GONE', 'No longer among your companies');
		$details = array();
		foreach ($ids as $id) {
			$detail = isset($found[$id]) ? $found[$id] : $gone;
			if ($detail !== '') {
				$details['c:'.$id] = $detail;
			}
		}
		return $details;
	}

	/**
	 * The people and companies that appear in the log, for the back office's "who" filter.
	 *
	 * Offers the 200 companies and 300 people most recently active, sorted by name; the one already
	 * chosen ($include) is always there - on a busy store it would otherwise fall off the list and the
	 * filter would silently show "Anybody".
	 *
	 * @param string $include `u:<id>` / `c:<id>` that must be offered if the log knows it
	 * @param bool $companiesOnly Only the companies (the back office's Company filter); a person named by
	 *                            $include is offered all the same
	 * @return string[] `u:<id>` / `c:<id>` => name
	 */
	public static function getActors($include = '', $companiesOnly = false) {

		$db = KenedoPlatform::getDb();
		$companies = array();
		$people = array();

		$includeCompany = preg_match('/^c:([0-9]+)$/', (string) $include, $m) ? (int) $m[1] : 0;
		$includeUser = preg_match('/^u:([0-9]+)$/', (string) $include, $m) ? (int) $m[1] : 0;

		$sql = "SELECT `company_id`, MAX(`company_name`) AS `name` FROM `#__cbx_agent_log` WHERE `company_id` IS NOT NULL GROUP BY `company_id` ORDER BY MAX(`occurred`) DESC LIMIT 200";
		if ($includeCompany) {
			$sql = "(".$sql.") UNION (SELECT `company_id`, MAX(`company_name`) AS `name` FROM `#__cbx_agent_log` WHERE `company_id` = ".$includeCompany." GROUP BY `company_id`)";
		}
		$db->setQuery($sql);

		foreach ((array) $db->loadObjectList() as $row) {
			$companies['c:'.(int) $row->company_id] = (string) $row->name;
		}

		$sql = "SELECT `cb_user_id`, MAX(`user_name`) AS `name`, MAX(`company_name`) AS `company` FROM `#__cbx_agent_log` WHERE `cb_user_id` IS NOT NULL GROUP BY `cb_user_id` ORDER BY MAX(`occurred`) DESC LIMIT 300";
		if ($companiesOnly) {
			// The people who acted without a company (a store selling to consumers too), and the included one.
			$sql = "SELECT `cb_user_id`, MAX(`user_name`) AS `name`, MAX(`company_name`) AS `company` FROM `#__cbx_agent_log` WHERE `cb_user_id` IS NOT NULL GROUP BY `cb_user_id` HAVING MAX(`company_id`) IS NULL ORDER BY MAX(`occurred`) DESC LIMIT 300";
			if ($includeUser) {
				$sql = "(".$sql.") UNION (SELECT `cb_user_id`, MAX(`user_name`) AS `name`, MAX(`company_name`) AS `company` FROM `#__cbx_agent_log` WHERE `cb_user_id` = ".$includeUser." GROUP BY `cb_user_id`)";
			}
		}
		elseif ($includeUser) {
			$sql = "(".$sql.") UNION (SELECT `cb_user_id`, MAX(`user_name`) AS `name`, MAX(`company_name`) AS `company` FROM `#__cbx_agent_log` WHERE `cb_user_id` = ".$includeUser." GROUP BY `cb_user_id`)";
		}
		$db->setQuery($sql);

		foreach ((array) $db->loadObjectList() as $row) {
			$name = (trim((string) $row->name) !== '') ? (string) $row->name : '#'.(int) $row->cb_user_id;
			$people['u:'.(int) $row->cb_user_id] = $name.((trim((string) $row->company) !== '') ? ' · '.$row->company : '');
		}

		natcasesort($companies);
		natcasesort($people);

		return $companies + $people;
	}

	/**
	 * The connections that appear in the log. A connection is what ConfigboxApiTokenHelper::getConnectionKey()
	 * says it is: an application acting for one customer (whose token changes every hour), or a token
	 * the store issued, by itself.
	 *
	 * The menu offers the 300 most recently active connections; the ones in $include (a link's or the
	 * reader's choice) are always there, however long ago they were active - on a store with many
	 * connections a chosen agent would otherwise lose its name.
	 *
	 * @param int      $cbUserId 0 = everybody's.
	 * @param string[] $include  connection keys that must be in the answer if the log knows them
	 * @return string[] connection key => name (the customer's own name for it where there is one; in the
	 *                  back office followed by the person's name), sorted by name
	 */
	public static function getConnections($cbUserId = 0, array $include = array()) {

		$db = KenedoPlatform::getDb();

		$scope = $cbUserId ? ' AND `cb_user_id` = '.(int) $cbUserId : '';
		$select = "SELECT `connection_key`, MAX(`connection_name`) AS `name`, MAX(`user_name`) AS `user_name`, MAX(`token_id`) AS `token_id`
			FROM `#__cbx_agent_log`";

		$db->setQuery($select."
			WHERE `connection_key` IS NOT NULL".$scope."
			GROUP BY `connection_key`
			ORDER BY MAX(`occurred`) DESC
			LIMIT 300");
		$rows = (array) $db->loadObjectList();

		$known = array();
		foreach ($rows as $row) {
			$known[(string) $row->connection_key] = true;
		}

		$missing = array_values(array_filter(array_map('strval', $include), function ($key) use ($known) {
			return $key !== '' && !isset($known[$key]);
		}));

		if ($missing) {
			$db->setPreparedQuery($select."
				WHERE `connection_key` IN (?)".$scope."
				GROUP BY `connection_key`", array($missing));
			$rows = array_merge($rows, (array) $db->loadObjectList());
		}

		// The name the customer gave the connection, where the store keeps one (#__cbx_agent_connection.name).
		$given = array();

		if ($rows && ConfigboxUpdateHelper::tableFieldExists('#__cbx_agent_connection', 'name')) {
			$keys = array();
			foreach ($rows as $row) {
				$keys[] = (string) $row->connection_key;
			}
			$db->setPreparedQuery("SELECT `connection_key`, `name` FROM `#__cbx_agent_connection` WHERE `connection_key` IN (?) AND `name` IS NOT NULL AND `name` <> ''", array($keys));
			$given = (array) $db->loadResultList('connection_key', 'name');
		}

		$out = array();

		foreach ($rows as $row) {

			$key = (string) $row->connection_key;

			if (isset($given[$key]) && trim((string) $given[$key]) !== '') {
				$name = trim((string) $given[$key]);
			}
			elseif (trim((string) $row->name) !== '') {
				$name = (string) $row->name;
			}
			else {
				$name = '#'.(int) $row->token_id;
			}

			// In the back office every connection says whose it is.
			if (!$cbUserId && trim((string) $row->user_name) !== '') {
				$name .= ' - '.$row->user_name;
			}

			$out[$key] = $name;
		}

		natcasesort($out);

		return $out;
	}

	/**
	 * Whom each connection acted for, in the "For whom" filter's values (u:<shop user>, c:<company>),
	 * so the back office's Agents menu can narrow to the customer chosen there without a page load.
	 *
	 * @param string[] $keys connection keys
	 * @return array connection key => string[] actor values
	 */
	public static function getConnectionActors(array $keys) {

		$out = array();

		if (!$keys) {
			return $out;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT DISTINCT `connection_key`, `cb_user_id`, `company_id`
			FROM `#__cbx_agent_log`
			WHERE `connection_key` IN (?)", array(array_values(array_map('strval', $keys))));

		foreach ((array) $db->loadObjectList() as $row) {
			$key = (string) $row->connection_key;
			if ((int) $row->cb_user_id) {
				$out[$key][] = 'u:'.(int) $row->cb_user_id;
			}
			if ((int) $row->company_id) {
				$out[$key][] = 'c:'.(int) $row->company_id;
			}
		}

		foreach ($out as $key => $actors) {
			$out[$key] = array_values(array_unique($actors));
		}

		return $out;
	}

	/**
	 * The connection filter's key for a token row (of #__cbx_api_tokens).
	 *
	 * @param object $token id, client_id, cb_user_id
	 * @return string
	 */
	public static function getConnectionKey($token) {
		return ConfigboxApiTokenHelper::getConnectionKey($token);
	}

	/**
	 * The back office's activity screen, narrowed. For the links from an order, a quote, a connection.
	 *
	 * @param array $filters
	 * @return string URL, before routing
	 */
	public static function getAdminLink(array $filters = array()) {

		$url = 'index.php?option=com_configbox&controller=agentactivity';

		foreach ($filters as $key => $value) {
			if ((string) $value !== '') {
				$url .= '&'.rawurlencode($key).'='.rawurlencode((string) $value);
			}
		}

		return $url;
	}

	/**
	 * How many entries there are about one thing - so a record can say "3 entries" on its link, and
	 * show none where there are none.
	 *
	 * @param string $subjectType
	 * @param int    $subjectId
	 * @return int
	 */
	public static function countForSubject($subjectType, $subjectId) {

		try {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_agent_log` WHERE `subject_type` = ? AND `subject_id` = ?", array((string) $subjectType, (int) $subjectId));
			return (int) $db->loadResult();
		}
		catch (Throwable $e) {
			return 0;
		}
	}

	// ================================================================================================
	// Pruning
	// ================================================================================================

	/**
	 * Removes what is older than the store keeps it: everything past "Keep agent activity for", and
	 * the finest level past its own, shorter time. 0 days means for good.
	 *
	 * @param bool     $dryRun        Count only.
	 * @param int|null $days          Instead of the setting.
	 * @param int|null $detailDays    Instead of the setting.
	 * @return array days, detailDays, expired, expiredDetail, removed, remaining
	 */
	public static function prune($dryRun = false, $days = null, $detailDays = null) {

		$days = ($days === null) ? self::getRetentionDays() : max(0, (int) $days);
		$detailDays = ($detailDays === null) ? self::getDetailRetentionDays() : max(0, (int) $detailDays);

		// The finest level is never kept longer than the rest.
		if ($days > 0 && ($detailDays === 0 || $detailDays > $days)) {
			$detailDays = $days;
		}

		$db = KenedoPlatform::getDb();

		$report = array('days' => $days, 'detailDays' => $detailDays, 'expired' => 0, 'expiredDetail' => 0, 'removed' => 0, 'remaining' => 0);

		$all = ($days > 0) ? gmdate('Y-m-d H:i:s', time() - $days * 86400) : null;
		$detail = ($detailDays > 0) ? gmdate('Y-m-d H:i:s', time() - $detailDays * 86400) : null;

		if ($all !== null) {
			$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_agent_log` WHERE `occurred` < ?", array($all));
			$report['expired'] = (int) $db->loadResult();
		}

		if ($detail !== null) {
			$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_agent_log` WHERE `level` >= ? AND `occurred` < ?".(($all !== null) ? " AND `occurred` >= ?" : ''),
				($all !== null) ? array(self::LEVEL_EVERYTHING, $detail, $all) : array(self::LEVEL_EVERYTHING, $detail));
			$report['expiredDetail'] = (int) $db->loadResult();
		}

		if (!$dryRun) {

			if ($all !== null && $report['expired']) {
				$db->setPreparedQuery("DELETE FROM `#__cbx_agent_log` WHERE `occurred` < ?", array($all));
				$db->query();
				$report['removed'] += (int) $db->getAffectedRows();
			}

			if ($detail !== null && $report['expiredDetail']) {
				$db->setPreparedQuery("DELETE FROM `#__cbx_agent_log` WHERE `level` >= ? AND `occurred` < ?", array(self::LEVEL_EVERYTHING, $detail));
				$db->query();
				$report['removed'] += (int) $db->getAffectedRows();
			}
		}

		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_agent_log`");
		$report['remaining'] = (int) $db->loadResult();

		return $report;
	}

	// ================================================================================================
	// Showing
	// ================================================================================================

	/**
	 * The entries as the list both screens show: grouped by day, the newest day first, and within a
	 * day in the order they happened (oldest on top).
	 *
	 * @param object[] $rows
	 * @param array    $options
	 *   audience     'admin' | 'customer'  - the back office also names the person and links to records
	 *   total        int                   - how many there are in all (for "show more")
	 *   offset       int                   - how many came before these
	 *   emptyText    string
	 * @return string HTML
	 */
	public static function renderEntries(array $rows, array $options = array()) {

		$options += array('audience' => 'customer', 'total' => count($rows), 'offset' => 0, 'emptyText' => '', 'lastDay' => '');

		$days = array();

		foreach ($rows as $row) {
			$day = KenedoTimeHelper::getFormatted($row->occurred, 'Y-m-d');
			$days[$day][] = $row;
		}

		// The rows come newest first - that is how the list pages: the latest day on top, "Show
		// earlier entries" fetches older ones. Within a day they read like a story, top to bottom in
		// the order they happened. A day that goes on from the page before (an earlier part of it)
		// is put on top of that day's entries by agentActivity.js.
		foreach ($days as $day => $dayRows) {
			$days[$day] = array_reverse($dayRows);
		}

		$labels = array(
			'categories' => self::getCategoryLabels(),
			'outcomes' => self::getOutcomeLabels(),
			'kinds'    => self::getKindLabels(),
		);

		ob_start();
		// A store's override of the part is looked at first; the part reads the locals above
		include KenedoView::findPartPath('com_configbox', 'agentactivity', 'entries');
		return ob_get_clean();
	}

	/**
	 * The "Show" menu: the categories, grouped, with "Select all" and "Only the important ones".
	 *
	 * @param string[] $chosen   The categories ticked.
	 * @param string   $audience 'admin' | 'customer'
	 * @return string HTML
	 */
	public static function renderShowMenu(array $chosen, $audience = 'admin') {

		$labels = self::getCategoryLabels();
		$unrecorded = array_flip(self::getUnrecordedCategories());
		$groups = array();

		foreach (self::getCategoryGroups($audience) as $key => $group) {

			$items = array();

			foreach ($group['categories'] as $category) {
				$items[$category] = array($labels[$category], isset($unrecorded[$category]) ? KText::_('AGENTLOG_NOT_RECORDED', 'not recorded') : '');
			}

			$groups[$key] = array('label' => $group['label'], 'nested' => !empty($group['nested']), 'items' => $items);
		}

		return self::renderCheckMenu(array(
			'name'       => 'show',
			'id'         => 'cb-agentlog-show-'.$audience,
			'label'      => KText::_('AGENTLOG_FILTER_SHOW', 'Show'),
			'buttonText' => self::describeCategories($chosen, $audience),
			'groups'     => $groups,
			'chosen'     => $chosen,
			'defaults'   => self::getDefaultCategories($audience),
			'note'       => KText::_('AGENTLOG_SHOW_NOTE', 'Notable entries - orders, quotes, approvals, deletions and anything refused, failed or waiting - always show.'),
			'shortcuts'  => array(
				'all'       => array(KText::_('AGENTLOG_PICK_ALL', 'Select all'), self::getOfferedCategories($audience)),
				'important' => array(KText::_('AGENTLOG_PICK_IMPORTANT', 'Only what changed something'), self::getImportantCategories($audience)),
			),
			'texts'      => array(
				'all'     => KText::_('AGENTLOG_SHOW_ALL', 'Everything'),
				'nothing' => KText::_('AGENTLOG_SHOW_NOTHING', 'Nothing'),
				'all-but' => KText::_('AGENTLOG_SHOW_ALL_BUT', 'Everything except %s'),
				'some'    => KText::_('AGENTLOG_SHOW_SOME', '%1$s of %2$s kinds'),
			),
		));
	}

	/**
	 * The "Agents" menu: one checkbox per connection.
	 *
	 * @param string[]      $choices connection key => name
	 * @param string[]|null $chosen  null = all
	 * @param string        $audience
	 * @param array         $actors  connection key => "For whom" values it acted for (back office)
	 * @return string HTML
	 */
	public static function renderAgentsMenu(array $choices, $chosen, $audience = 'admin', array $actors = array()) {

		$keys = array_map('strval', array_keys($choices));
		$chosen = is_array($chosen) ? array_values(array_intersect($keys, $chosen)) : $keys;
		$items = array();

		foreach ($choices as $key => $name) {
			$items[(string) $key] = array((string) $name, '', $actors ? implode(' ', isset($actors[$key]) ? $actors[$key] : array()) : null);
		}

		$texts = array(
			'all'     => KText::_('AGENTLOG_AGENTS_ALL', 'All agents'),
			'nothing' => KText::_('AGENTLOG_SHOW_NOTHING', 'Nothing'),
			'all-but' => KText::_('AGENTLOG_AGENTS_ALL_BUT', 'All except %s'),
			'some'    => KText::_('AGENTLOG_AGENTS_SOME', '%1$s of %2$s agents'),
		);

		$missing = array_values(array_diff($keys, $chosen));

		if (!$missing) {
			$buttonText = $texts['all'];
		}
		elseif (!$chosen) {
			$buttonText = $texts['nothing'];
		}
		elseif (count($chosen) === 1) {
			$buttonText = $choices[$chosen[0]];
		}
		elseif (count($missing) === 1) {
			$buttonText = sprintf($texts['all-but'], $choices[$missing[0]]);
		}
		else {
			$buttonText = sprintf($texts['some'], count($chosen), count($keys));
		}

		return self::renderCheckMenu(array(
			'name'       => 'agents',
			'id'         => 'cb-agentlog-agents-'.$audience,
			'label'      => KText::_('AGENTLOG_FILTER_AGENTS', 'Agents'),
			'buttonText' => $buttonText,
			'groups'     => array('agents' => array('label' => '', 'nested' => false, 'items' => $items)),
			'emptyWhenAll' => true,
			'searchPlaceholder' => KText::_('AGENTLOG_FIND_AGENT', 'Find an agent'),
			'chosen'     => $chosen,
			'defaults'   => $keys,
			'shortcuts'  => (count($keys) > 2) ? array('all' => array(KText::_('AGENTLOG_PICK_ALL', 'Select all'), $keys)) : array(),
			'texts'      => $texts,
		));
	}

	/**
	 * "Notable only": a switch beside the "Show" menu.
	 *
	 * @param int    $on
	 * @param string $audience
	 * @return string HTML
	 */
	public static function renderNotableSwitch($on, $audience = 'admin') {

		$id = 'cb-agentlog-notable-'.$audience;

		return '<div class="cb-agentlog-filter cb-agentlog-filter-notable">'
			.'<div class="form-check form-switch">'
			.'<input class="form-check-input" type="checkbox" role="switch" name="notable" value="1" id="'.hsc($id).'"'.($on ? ' checked="checked"' : '').' />'
			.'<label class="form-check-label" for="'.hsc($id).'">'.ConfigboxAgentLogHelper::getIcon('notable').' '.hsc(KText::_('AGENTLOG_FILTER_NOTABLE', 'Notable only')).'</label>'
			.'</div></div>';
	}

	/**
	 * @param array $menu See views/agentactivity/tmpl/checkmenu.php
	 * @return string HTML
	 */
	protected static function renderCheckMenu(array $menu) {
		ob_start();
		include KenedoView::findPartPath('com_configbox', 'agentactivity', 'checkmenu');
		return ob_get_clean();
	}

	/**
	 * How a day reads as a group's heading: Today, Yesterday, else the date.
	 *
	 * @param string $day Y-m-d, in the reader's time zone
	 * @return string
	 */
	public static function getDayLabel($day) {

		$today = KenedoTimeHelper::getFormatted('NOW', 'Y-m-d');
		$yesterday = date('Y-m-d', strtotime($today.' 12:00:00 -1 day'));

		if ($day === $today) {
			return KText::_('AGENTLOG_TODAY', 'Today');
		}

		if ($day === $yesterday) {
			return KText::_('AGENTLOG_YESTERDAY', 'Yesterday');
		}

		return KenedoTimeHelper::getFormattedOnly($day.' 12:00:00', 'date');
	}

	/**
	 * Where the back office opens what an entry is about; empty where there is no such screen.
	 *
	 * @param object $row
	 * @return string URL
	 */
	public static function getSubjectAdminUrl($row) {

		$id = (int) $row->subject_id;

		if (!$id) {
			return '';
		}

		switch ((string) $row->subject_type) {
			case 'quote':
				return KLink::getRoute('index.php?option=com_configbox&controller=quotes&task=edit&id='.$id, false);
			case 'order':
				return KLink::getRoute('index.php?option=com_configbox&controller=salesorders&task=edit&id='.$id, false);
			case 'shoporder':
				return KLink::getRoute('index.php?option=com_configbox&controller=adminorders&task=edit&id='.$id, false);
			case 'product':
				return KLink::getRoute('index.php?option=com_configbox&controller=adminproducts&task=edit&id='.$id, false);
			case 'customer':
				return KLink::getRoute('index.php?option=com_configbox&controller=parties&task=edit&id='.$id, false);
			case 'calculation':
				return KLink::getRoute('index.php?option=com_configbox&controller=admincalculations&task=edit&id='.$id, false);
		}

		return '';
	}

	/**
	 * The icon of a kind, as inline SVG - the storefront has no icon font to rely on, and the back
	 * office's differs per host.
	 *
	 * @param string $kind
	 * @return string
	 */
	public static function getIcon($kind) {

		$paths = array(
			'order'         => '<path d="M6 2h9l4 4v16H6z"/><path d="M15 2v4h4"/><path d="m9 14 2 2 4-4"/>',
			'quote'         => '<path d="M6 2h9l4 4v16H6z"/><path d="M15 2v4h4"/><path d="M9 12h7M9 16h7"/>',
			'approval'      => '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
			'cart'          => '<path d="M3 4h2l2.4 11h10.2L20 7H6.2"/><circle cx="9" cy="19" r="1.5"/><circle cx="17" cy="19" r="1.5"/>',
			'configuration' => '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>',
			'catalog'       => '<circle cx="11" cy="11" r="6"/><path d="m20 20-4.5-4.5"/>',
			'customer'      => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6 8-6s8 2 8 6"/>',
			'account'       => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.5-1.5 1.6-2 3-2s2.500.5 3 2M15 10h3M15 14h3"/>',
			'connection'    => '<path d="M9 7V3M15 7V3M7 7h10v4a5 5 0 0 1-10 0zM12 16v5"/>',
			'feedback'      => '<path d="M4 5h16v11H9l-5 4z"/><path d="M8 9h8M8 12h5"/>',
			'record'        => '<path d="M4 5h16v14H4z"/><path d="M4 10h16M9 10v9"/>',
			'system'        => '<path d="M14.500 5.500a4 4 0 0 0-5 5L4 16l1 3 3 1 5.500-5.500a4 4 0 0 0 5-5L16 12l-3-1-1-3z"/>',
			'other'         => '<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16v.500"/>',
			'notable'       => '<path d="M5 21V4M5 4h11l-2 4 2 4H5"/>',
		);

		$path = isset($paths[$kind]) ? $paths[$kind] : $paths['other'];

		return '<svg class="cb-agentlog-icon-svg" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.700" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.$path.'</svg>';
	}

}
