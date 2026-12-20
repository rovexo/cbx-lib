<?php
defined('CB_VALID_ENTRY') or die();

/**
 * WHAT ONE CONNECTED AI AGENT MAY DO - the customer's choice per agent, on the consent card and on the
 * AI agents page.
 *
 * Four levels, each holding the ones before it, so a combination that makes no sense ("may request
 * quotes, may not configure") cannot be chosen:
 *
 *   read       See products and prices     the catalogue with the customer's prices, nothing of theirs
 *   configure  + configure and fill the cart  the configurator, the cart, saved carts, the hand-off
 *                                          link - and READING the account, addresses, quotes, orders
 *   quotes     + request quotes            turn a cart into a quote, change and revise quotes, keep the
 *                                          addresses and (sales partners) the customers, send the store
 *                                          requests (company account, sales partner)
 *   orders     + order                     accept quotes, place orders, decide approvals - within the
 *                                          limits of the connection and the company - and pay them
 *                                          with a payment credential the agent's platform holds
 *                                          (getPaymentRefusal(), the commerce protocols)
 *
 * The names are those of the store-made system accesses (ConfigboxMachineAccess "What it may do":
 * read | quotes | orders); a system access has no level of its own for configure.
 *
 * WHY THE OWN DOCUMENTS START AT CONFIGURE. Every tool that reads the customer's own data needs a
 * connection bound to them (storefront:write); storefront:read is what the anonymous tier holds, and
 * giving it the account would give it to every public connection - and to the system accesses that
 * may only "See products and prices". So Look only is what any visitor with the customer's prices could
 * see, and nothing more.
 *
 * WHERE IT IS ENFORCED, both on the server:
 *   - every tool call of a customer's connection (ConfigboxMcpHelper::executeTool() asks
 *     assertToolAllowed() before the scope check), refused with a sentence the agent can pass on, and
 *     recorded as refused in the agent activity;
 *   - the scopes in force for the call (ConfigboxControllerApiv1 narrows the token's grant with
 *     narrowScopes()), which also keeps tools/list to what the agent may call.
 * The token keeps the scopes the customer consented to, so raising the level works at once, without
 * connecting again; lowering it works at the agent's next call.
 *
 * THE CEILING. A level can never be above what the store and the account allow (getMaximum()):
 * without Commerce quotes no quotes or orders, where the agent may not use the cart nothing beyond
 * configure, and an account whose company does not place orders (ConfigboxOauthHelper::
 * getPermittedScopes() mints no storefront:order) nothing beyond quotes. Who may use an agent at all is
 * ConfigboxAgentAccess's cascade, which comes first.
 */
class ConfigboxAgentPermission {

	const READ      = 'read';
	const CONFIGURE = 'configure';
	const QUOTES    = 'quotes';
	const ORDERS    = 'orders';

	/** @return int[] level => rank */
	public static function getRanks() {
		return array(self::READ => 1, self::CONFIGURE => 2, self::QUOTES => 3, self::ORDERS => 4);
	}

	/**
	 * @param string $level
	 * @return int 0 for something that is not a level
	 */
	public static function getRank($level) {
		$ranks = self::getRanks();
		return isset($ranks[(string) $level]) ? $ranks[(string) $level] : 0;
	}

	/**
	 * @param string $level
	 * @return string|null The level, or null for something that is not one.
	 */
	public static function normalise($level) {
		$level = (string) $level;
		return self::getRank($level) ? $level : null;
	}

	/** @return string[] level => what the customer picks it by (same words as the system accesses) */
	public static function getLabels() {
		return array(
			self::READ      => KText::_('AGENT_LEVEL_READ', 'See products and prices'),
			self::CONFIGURE => KText::_('AGENT_LEVEL_CONFIGURE', 'Configure products and fill the cart'),
			self::QUOTES    => KText::_('AGENT_LEVEL_QUOTES', 'Configure products and request quotes'),
			self::ORDERS    => KText::_('AGENT_LEVEL_ORDERS', 'Order - within the limits'),
		);
	}

	/** @return string[] level => what it adds, in one sentence */
	public static function getDescriptions() {
		return array(
			self::READ      => KText::_('AGENT_LEVEL_READ_TEXT', 'Browse products and see your prices. It changes nothing and sees nothing of your account.'),
			self::CONFIGURE => KText::_('AGENT_LEVEL_CONFIGURE_TEXT', 'Configure products and manage your cart on your behalf, and read your account, quotes and orders.'),
			self::QUOTES    => KText::_('AGENT_LEVEL_QUOTES_TEXT', 'Also request quotes for you and change them, and keep your addresses. A quote binds nobody.'),
			self::ORDERS    => KText::_('AGENT_LEVEL_ORDERS_TEXT', 'Also accept quotes, place orders in your name and pay for them with the payment method you gave the agent - binding purchases, within the limits you set.'),
		);
	}

	/**
	 * @param string $level
	 * @return string
	 */
	public static function getLabel($level) {
		$labels = self::getLabels();
		return isset($labels[$level]) ? $labels[$level] : (string) $level;
	}

	// ================================================================================================
	// Which tool belongs to which level
	// ================================================================================================

	/**
	 * Every storefront tool and the level it needs. A tool missing here is refused to every customer
	 * connection (fail closed); a site's own tool (ConfigboxCustomToolsHelper) takes the level its scope
	 * stands for. The suite checks that every tool the server offers has one (API-AGENTLEVEL-01).
	 *
	 * @return string[] tool => level
	 */
	public static function getToolLevels() {

		$levels = array();

		foreach (array(
			'cbx_shop_list_products', 'cbx_shop_search_products', 'cbx_shop_get_product',
			'cbx_shop_list_product_information', 'cbx_shop_get_product_information',
			// Telling the store about a problem is never kept from an agent.
			'cbx_shop_report_problem',
			// The dealer locator: public details of the store's sales partners.
			'cbx_shop_find_dealers', 'cbx_shop_get_dealer',
		) as $tool) {
			$levels[$tool] = self::READ;
		}

		foreach (array(
			'cbx_shop_start_configuration', 'cbx_shop_get_configuration', 'cbx_shop_set_selection',
			'cbx_shop_preview_selection', 'cbx_shop_explain_question', 'cbx_shop_apply_selections',
			'cbx_shop_configure_from_code', 'cbx_shop_compare_configurations', 'cbx_shop_get_handoff_link',
			'cbx_shop_add_to_cart', 'cbx_shop_get_cart', 'cbx_shop_set_cart_quantity', 'cbx_shop_remove_cart_line',
			'cbx_shop_copy_cart_line', 'cbx_shop_edit_cart_line', 'cbx_shop_save_cart', 'cbx_shop_list_saved_carts',
			// An earlier order's lines back into the cart: nothing is quoted or ordered by it.
			'cbx_shop_reorder',
			// Reading the account and its documents.
			'cbx_shop_get_account', 'cbx_shop_get_company_details', 'cbx_shop_list_addresses',
			'cbx_shop_list_quotes', 'cbx_shop_get_quote', 'cbx_shop_list_orders', 'cbx_shop_get_order',
			'cbx_shop_list_approvals', 'cbx_shop_list_customers',
		) as $tool) {
			$levels[$tool] = self::CONFIGURE;
		}

		foreach (array(
			'cbx_shop_request_quote', 'cbx_shop_set_quote_details', 'cbx_shop_revise_quote', 'cbx_shop_amend_quote',
			// What a quote is made out to: addresses, and a sales partner's customers and their prices.
			'cbx_shop_save_address', 'cbx_shop_delete_address', 'cbx_shop_set_default_address',
			'cbx_shop_save_customer', 'cbx_shop_set_customer_prices',
			// Requests to the store, which decides them - nothing binding.
			'cbx_shop_apply_as_sales_partner', 'cbx_shop_request_company_account', 'cbx_shop_request_company_change',
			// A message to a sales partner in the person's name (the dealer locator's contact form).
			'cbx_shop_contact_dealer',
		) as $tool) {
			$levels[$tool] = self::QUOTES;
		}

		foreach (array('cbx_shop_accept_quote', 'cbx_shop_place_order', 'cbx_shop_decide_approval') as $tool) {
			$levels[$tool] = self::ORDERS;
		}

		return $levels;
	}

	/**
	 * @param string $name A storefront tool
	 * @return string|null The level it needs; null for a tool nobody gave one (refused).
	 */
	public static function getToolLevel($name) {

		$levels = self::getToolLevels();

		if (isset($levels[$name])) {
			return $levels[$name];
		}

		// A site's own tool: as its scope says.
		$tools = ConfigboxStorefrontMcpHelper::getTools();

		if (!empty($tools[$name]['custom'])) {
			$byScope = array(
				ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_STOREFRONT, ConfigboxApiTokenHelper::LEVEL_READ)  => self::READ,
				ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_STOREFRONT, ConfigboxApiTokenHelper::LEVEL_WRITE) => self::CONFIGURE,
				ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_STOREFRONT, ConfigboxApiTokenHelper::LEVEL_ORDER) => self::ORDERS,
			);
			$scope = (string) $tools[$name]['scope'];
			return isset($byScope[$scope]) ? $byScope[$scope] : null;
		}

		return null;
	}

	/**
	 * The storefront scopes a level stands for - the grant a call of such a connection runs with.
	 *
	 * @param string $level
	 * @return string[]
	 */
	public static function getScopesFor($level) {

		$scopes = array(ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_STOREFRONT, ConfigboxApiTokenHelper::LEVEL_READ));

		if (self::getRank($level) >= self::getRank(self::CONFIGURE)) {
			$scopes[] = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_STOREFRONT, ConfigboxApiTokenHelper::LEVEL_WRITE);
		}

		if (self::getRank($level) >= self::getRank(self::ORDERS)) {
			$scopes[] = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_STOREFRONT, ConfigboxApiTokenHelper::LEVEL_ORDER);
		}

		return $scopes;
	}

	/**
	 * A token's scopes, cut to what the level allows.
	 *
	 * @param string[] $tokenScopes
	 * @param string   $level
	 * @return string[]
	 */
	public static function narrowScopes(array $tokenScopes, $level) {

		// A token keeps the highest of its storefront scopes only (storefront:order includes write and
		// read), so each scope of the level is asked of the grant, not looked up in it.
		$out = array();

		foreach (self::getScopesFor($level) as $scope) {
			if (ConfigboxApiTokenHelper::grantIncludes($tokenScopes, $scope)) {
				$out[] = $scope;
			}
		}

		return $out;
	}

	// ================================================================================================
	// The ceiling
	// ================================================================================================

	/**
	 * The most an agent of this customer may be allowed, and why each level above it is not there.
	 *
	 * @param int $cbUserId
	 * @return array level (string), why (string[] level => the sentence for the levels it greys out)
	 */
	public static function getMaximum($cbUserId) {

		$why = array();
		$max = self::ORDERS;

		if (ConfigboxStorefrontCommerceHelper::isAvailable() == false) {
			$text = KText::_('AGENT_LEVEL_WHY_NO_QUOTES', 'This shop does not take quotes or orders from AI agents.');
			$why[self::QUOTES] = $text;
			$why[self::ORDERS] = $text;
			$max = self::CONFIGURE;
		}

		if (ConfigboxStorefrontMcpHelper::mayUseCart() == false) {
			$text = KText::_('AGENT_LEVEL_WHY_NO_CART', 'In this shop an AI agent configures, and you put things in the cart and order yourself.');
			$why[self::QUOTES] = $text;
			$why[self::ORDERS] = $text;
			$max = self::CONFIGURE;
		}

		if ($max === self::ORDERS) {
			$orderScope = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_STOREFRONT, ConfigboxApiTokenHelper::LEVEL_ORDER);
			if (!in_array($orderScope, ConfigboxOauthHelper::getPermittedScopes((int) $cbUserId), true)) {
				$why[self::ORDERS] = KText::_('AGENT_LEVEL_WHY_NO_ORDERS', 'Your company prepares quotes in this shop and does not place orders, so an agent cannot order either.');
				$max = self::QUOTES;
			}
		}

		return array('level' => $max, 'why' => $why);
	}

	/**
	 * @param string $a
	 * @param string $b
	 * @return string The lower of two levels.
	 */
	public static function lower($a, $b) {
		return (self::getRank($a) <= self::getRank($b)) ? $a : $b;
	}

	// ================================================================================================
	// A connection's level
	// ================================================================================================

	/**
	 * @param string $connectionKey
	 * @return string|null What the customer chose for the connection; null = as much as allowed.
	 */
	public static function getChosen($connectionKey) {

		if ((string) $connectionKey === '' || ConfigboxUpdateHelper::tableFieldExists('#__cbx_agent_connection', 'permission') == false) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `permission` FROM `#__cbx_agent_connection` WHERE `connection_key` = ?", array((string) $connectionKey));

		return self::normalise($db->loadResult());
	}

	/**
	 * What a connection may do right now: what the customer chose, never above the ceiling.
	 *
	 * @param string $connectionKey
	 * @param int    $cbUserId
	 * @return array level (in force), chosen (string|null), max (string), why (string[])
	 */
	public static function getForConnection($connectionKey, $cbUserId) {

		$maximum = self::getMaximum($cbUserId);
		$chosen = self::getChosen($connectionKey);

		return array(
			'level'  => ($chosen === null) ? $maximum['level'] : self::lower($chosen, $maximum['level']),
			'chosen' => $chosen,
			'max'    => $maximum['level'],
			'why'    => $maximum['why'],
		);
	}

	/**
	 * The customer sets what one of THEIR agents may do.
	 *
	 * @param int    $tokenId  The connection's handle on the page (its newest token)
	 * @param int    $cbUserId The customer doing it
	 * @param string $level
	 * @return bool Whether a connection of theirs was changed.
	 * @throws KenedoValidationException A level that is not one, or one above what is allowed.
	 */
	public static function save($tokenId, $cbUserId, $level) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `name`, `client_id`, `cb_user_id` FROM `#__configbox_api_tokens` WHERE `id` = ? AND `cb_user_id` = ?", array((int) $tokenId, (int) $cbUserId));
		$token = $db->loadObject();

		if (!$token || (int) $cbUserId <= 0) {
			return false;
		}

		$level = self::normalise($level);
		$maximum = self::getMaximum($cbUserId);

		if ($level === null) {
			$message = KText::_('AGENT_LEVEL_MISSING', 'Please choose what this agent may do.');
			throw new KenedoValidationException($message, array(array('field' => 'agent_permission', 'label' => 'agent_permission', 'message' => $message)));
		}

		if (self::getRank($level) > self::getRank($maximum['level'])) {
			$message = isset($maximum['why'][$level]) ? $maximum['why'][$level] : KText::_('AGENT_LEVEL_TOO_HIGH', 'That is more than this shop allows for your account.');
			throw new KenedoValidationException($message, array(array('field' => 'agent_permission', 'label' => 'agent_permission', 'message' => $message)));
		}

		$row = ConfigboxAgentAccess::ensureConnection($token);

		if (!$row) {
			return false;
		}

		$db->setPreparedQuery("UPDATE `#__cbx_agent_connection` SET `permission` = ?, `updated_at` = ? WHERE `id` = ?", array($level, KenedoTimeHelper::getFormattedOnly('now', 'datetime'), (int) $row->id));
		$db->query();

		ConfigboxAgentAccess::logEvent('connection_permission_changed', (int) $token->id, (int) $cbUserId, array('level' => self::getLabel($level)));

		return true;
	}

	/**
	 * What the customer chose on the consent card: the agent's name and what it may do. Stored on the
	 * connection's row before its first token exists, so the very first call already runs with it.
	 *
	 * @param string      $clientId
	 * @param int         $cbUserId
	 * @param string|null $level Null = not on the card (a client that posts the decision alone): as much as allowed
	 * @param string      $name  '' = keep the default name
	 */
	public static function rememberConsent($clientId, $cbUserId, $level, $name) {

		if ((int) $cbUserId <= 0 || (string) $clientId === '' || ConfigboxUpdateHelper::tableFieldExists('#__cbx_agent_connection', 'permission') == false) {
			return;
		}

		$token = (object) array('id' => 0, 'name' => '', 'client_id' => (string) $clientId, 'cb_user_id' => (int) $cbUserId);
		$row = ConfigboxAgentAccess::ensureConnection($token);

		if (!$row) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$maximum = self::getMaximum($cbUserId);
		$level = self::normalise($level);

		$sets = array();
		$params = array();

		if ($level !== null) {
			$sets[] = '`permission` = ?';
			$params[] = self::lower($level, $maximum['level']);
		}

		$name = ConfigboxAgentAccess::cleanName($name);

		if ($name !== '' && $name !== (string) $row->name && mb_strlen($name) <= ConfigboxAgentAccess::NAME_MAX_LENGTH) {

			// Another agent of theirs has it already: a number keeps them apart.
			$base = $name;
			$number = 1;
			$db->setPreparedQuery("SELECT LOWER(`name`) FROM `#__cbx_agent_connection` WHERE `cb_user_id` = ? AND `id` != ? AND `name` IS NOT NULL", array((int) $cbUserId, (int) $row->id));
			$taken = array_map('strval', (array) $db->loadResultList());

			while (in_array(mb_strtolower($name), $taken, true)) {
				$number++;
				$name = mb_substr($base, 0, ConfigboxAgentAccess::NAME_MAX_LENGTH - 4).' '.$number;
			}

			$sets[] = '`name` = ?';
			$params[] = $name;
		}

		if ($name !== '') {
			$sets[] = '`named_at` = ?';
			$params[] = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		}

		if (!$sets) {
			return;
		}

		$sets[] = '`updated_at` = ?';
		$params[] = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$params[] = (int) $row->id;

		$db->setPreparedQuery("UPDATE `#__cbx_agent_connection` SET ".implode(', ', $sets)." WHERE `id` = ?", $params);
		$db->query();

		ConfigboxAgentAccess::forgetConnection((string) $row->connection_key);
	}

	// ================================================================================================
	// At the call
	// ================================================================================================

	/**
	 * @return array|null The acting connection's level (getForConnection()), null where no customer's
	 *                    agent acts (stdio, the back office, the anonymous tier).
	 */
	public static function getActing() {

		$agent = ConfigboxAgentAccess::getActingAgent();

		if (!$agent || (int) $agent['cbUserId'] <= 0) {
			return null;
		}

		static $memo = array();

		if (!isset($memo[$agent['connectionKey']])) {
			$memo[$agent['connectionKey']] = self::getForConnection($agent['connectionKey'], (int) $agent['cbUserId']);
		}

		return $memo[$agent['connectionKey']];
	}

	/**
	 * @param string $name A tool
	 * @return bool Whether the acting agent may call it - true for a tool that is not a storefront one,
	 *              and wherever no customer's agent acts.
	 */
	public static function isToolAllowed($name) {
		return (self::getRefusal($name) === '');
	}

	/**
	 * @param string $name
	 * @return string Why the acting agent may not call the tool, in a sentence it can pass on; '' = it may.
	 */
	public static function getRefusal($name) {

		$acting = self::getActing();

		if ($acting === null || ConfigboxStorefrontMcpHelper::isStorefrontTool($name) == false) {
			return '';
		}

		$needed = self::getToolLevel($name);

		if ($needed === null) {
			return '"'.$name.'" has no permission level in this shop, so no customer\'s agent may call it. This is a ConfigBox bug - every storefront tool needs one in ConfigboxAgentPermission::getToolLevels().';
		}

		if (self::getRank($needed) <= self::getRank($acting['level'])) {
			return '';
		}

		// Above what the store or the account allows: their reason.
		if (self::getRank($needed) > self::getRank($acting['max']) && isset($acting['why'][$needed])) {
			return '"'.$name.'" is not available to you: '.$acting['why'][$needed].' This agent may: '.self::getLabel($acting['level']).'.';
		}

		return 'Your person lets this agent only: '.self::getLabel($acting['level']).'. "'.$name.'" needs: '.self::getLabel($needed).'. They can allow more on the AI agents page of their account in this shop ('.ConfigboxAgentAccess::getPageUrl().') - tell them, and offer what you can do instead.';
	}

	/**
	 * Paying is ordering: an agent pays an order with a credential its platform holds (ACP shared
	 * payment token, Google Pay through UCP, a card network's agentic token) only at the Order level.
	 * The charge is no tool call, so the commerce protocols ask here before they charge - also when
	 * they pay an order that exists already (after a declined card, or once an approval came through).
	 *
	 * @return string Why the acting agent may not pay, in a sentence it can pass on; '' = it may.
	 */
	public static function getPaymentRefusal() {

		$acting = self::getActing();

		if ($acting === null || self::getRank($acting['level']) >= self::getRank(self::ORDERS)) {
			return '';
		}

		if (self::getRank(self::ORDERS) > self::getRank($acting['max']) && isset($acting['why'][self::ORDERS])) {
			return 'Paying is not available to you: '.$acting['why'][self::ORDERS].' This agent may: '.self::getLabel($acting['level']).'.';
		}

		return 'Your person lets this agent only: '.self::getLabel($acting['level']).'. Paying for an order needs: '.self::getLabel(self::ORDERS).'. They can allow more on the AI agents page of their account in this shop ('.ConfigboxAgentAccess::getPageUrl().').';
	}

	/**
	 * The gate - ConfigboxMcpHelper::executeTool() asks it before the scope check, so the refusal the
	 * agent gets (and the agent activity records) says why in words.
	 *
	 * @param string $name
	 * @throws Exception When the acting agent may not call the tool.
	 */
	public static function assertToolAllowed($name) {

		$refusal = self::getRefusal($name);

		if ($refusal !== '') {
			throw new Exception($refusal);
		}
	}

}
