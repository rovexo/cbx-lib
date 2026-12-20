<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxInheritedValues — what a field that can leave the decision to a level above it says about
 * that level: the value that applies while the field is empty (or on "use the store setting"), and
 * where that value comes from.
 *
 * The property definitions name the methods here as `inheritedValue` (@see
 * KenedoProperty::getInheritedValue()); the form then shows the answer as the input's placeholder, a
 * line under the field, an addition to its tooltip, or the label of the "use the store setting" choice.
 *
 * Every value is worked out with the code the feature itself reads it with - the commission and
 * overage through Commerce2CommissionService::resolveRates(), the quote pricing through
 * Commerce2QuoteService::pickPricingMode(), a product's display settings through the store setting
 * ConfigboxCacheHelper falls back to - so the form never says something else than what happens.
 *
 * The full list of settings that cascade, level by level: docs/admin-guide/commerce/which-setting-applies.md
 */
class ConfigboxInheritedValues {

	// ================================================================================================
	// Commission and overage (Commerce2CommissionService::resolveRates)
	// ================================================================================================

	/**
	 * A commission or overage percentage on one of the four records that can carry one. The definition
	 * says which with two more keys:
	 *   inheritLevel  partner | product | product_group | partner_product (Commerce2CommissionService::LEVELS)
	 *   inheritRate   commission | overage
	 *
	 * @param object         $record   The record on the form
	 * @param KenedoProperty $property
	 * @return array placeholder, hint, tooltip
	 */
	public static function partnerRate($record, $property) {

		$level = (string) $property->getPropertyDefinition('inheritLevel', '');
		$what = ($property->getPropertyDefinition('inheritRate') === 'overage') ? 'overage' : 'commission';

		$partner = null;
		$productId = 0;

		switch ($level) {

			case 'partner':
				// The company record itself - also a new one: below it there is only the store.
				$partner = $record;
				break;

			case 'product':
				$productId = !empty($record->id) ? (int) $record->id : 0;
				break;

			case 'product_group':
				$productId = !empty($record->product_id) ? (int) $record->product_id : 0;
				break;

			case 'partner_product':
				$partner = !empty($record->sales_partner_id) ? ConfigboxCommerce2Partner::getPartner((int) $record->sales_partner_id) : null;
				$productId = !empty($record->product_id) ? (int) $record->product_id : 0;
				break;

			default:
				return array();
		}

		$out = array(
			'tooltip' => KText::_('COMMERCE2_RATE_ORDER', 'What applies, most specific first: this sales partner on this product, the product for the sales partner\'s customer group, the product, the sales partner, the store setting. The first one that is filled in counts. Each line of a quote or an order keeps the percentage it was raised with - a change applies to later documents.'),
		);

		// A row whose product (or partner) is not known yet - a new one, before it was saved: the
		// levels below it depend on what is chosen, so no figure rather than a wrong one.
		if (($level === 'product_group' && !$productId) || ($level === 'partner_product' && (!$partner || !$productId))) {
			return $out;
		}

		$rates = Commerce2CommissionService::resolveRates($partner, $productId, $level);
		$value = $rates[$what.'Percent'];
		$source = $rates[$what.'Source'];

		// Without a partner in particular (the product, a customer group's row), the level below is a
		// different one for every partner: some have a rate of their own.
		if (!$partner && $source === 'store') {
			$out['hint'] = sprintf(KText::_('COMMERCE2_RATE_WHILE_EMPTY_ANY_PARTNER', 'While empty, each sales partner\'s own rate applies where it has one, otherwise the store setting: %s'), self::percentText($value));
			return $out;
		}

		$out['placeholder'] = self::percentText($value, false);

		// The company's own percentage is asked for once its switch is on - and must be filled in then.
		// The switch carries the sentence; the field only shows the store's figure as its placeholder.
		if ($level === 'partner' && $property->getType() !== 'boolean') {
			return $out;
		}

		$sentence = ($property->getType() === 'boolean')
			? KText::_('COMMERCE2_RATE_WHILE_OFF', 'While No, %s applies: %s')
			: KText::_('COMMERCE2_RATE_WHILE_EMPTY', 'While empty, %s applies: %s');

		$out['hint'] = sprintf($sentence, self::sourceText($source, $partner), self::percentText($value));

		return $out;
	}

	/**
	 * @param string      $source  A level of Commerce2CommissionService::LEVELS
	 * @param object|null $partner The partner the levels were read for
	 * @return string Where a percentage comes from, for a sentence
	 */
	protected static function sourceText($source, $partner) {

		switch ($source) {

			case 'partner':
				return KText::_('COMMERCE2_RATE_SOURCE_PARTNER', 'this sales partner\'s own rate');

			case 'product':
				return KText::_('COMMERCE2_RATE_SOURCE_PRODUCT', 'the product\'s own rate');

			case 'product_group':
				return sprintf(KText::_('COMMERCE2_RATE_SOURCE_GROUP', 'the product\'s rate for the customer group %s'), self::groupTitle($partner ? (int) $partner->customer_group_id : 0));

			default:
				return KText::_('COMMERCE2_RATE_SOURCE_STORE', 'the store setting');
		}
	}

	/**
	 * @param float $percent
	 * @param bool  $withUnit
	 * @return string 10 % / 12,5 % - in the decimal mark of the admin's language
	 */
	public static function percentText($percent, $withUnit = true) {

		$number = rtrim(rtrim(number_format((float) $percent, 2, '.', ''), '0'), '.');
		$number = str_replace('.', KText::_('DECIMAL_MARK', '.'), $number);

		return $withUnit ? $number.' %' : $number;
	}

	/**
	 * @param int $groupId
	 * @return string The customer group's title, '' for none
	 */
	protected static function groupTitle($groupId) {

		if (!$groupId) {
			return '';
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `title` FROM `#__configbox_groups` WHERE `id` = :id", array('id' => (int) $groupId));

		return (string) $db->loadResult();
	}

	// ================================================================================================
	// The sales partner's quote pricing (Commerce2QuoteService::pickPricingMode)
	// ================================================================================================

	/**
	 * The company's "Pricing" (automatic or manual). The "Global setting" choice already names the store's
	 * value (ConfigboxCommerceEnums::salesPartnerPricingMode); what the field cannot say on its own is
	 * that a customer group without prices overrules every choice.
	 *
	 * @param object         $record A cbx_company row
	 * @param KenedoProperty $property
	 * @return array hint
	 */
	public static function partnerPricingMode($record, $property) {

		$groupId = !empty($record->customer_group_id) ? (int) $record->customer_group_id : 0;

		$group = $groupId ? ConfigboxUserHelper::getGroupData($groupId) : null;

		if (!$group || !empty($group->enable_see_pricing)) {
			$mode = Commerce2QuoteService::pickPricingMode(true, $record, $group);
			$choices = ConfigboxCommerceEnums::quotePricingMode();
			return array('hint' => sprintf(KText::_('COMMERCE2_PRICING_IN_EFFECT', 'In effect: %s'), $choices[$mode]));
		}

		return array(
			'hint' => sprintf(KText::_('COMMERCE2_PRICING_GROUP_GATE', 'In effect: Manual pricing - the customer group %s may not see prices, so this company\'s quotes are always price requests, whatever is chosen here.'), self::groupTitle($groupId)),
		);
	}

	/**
	 * A customer group's "Prices in quotes". "Use the store's setting" names the store's value already; what
	 * the field cannot say on its own is that a group without price display gets its quotes priced by the
	 * store, whatever is chosen - and that a sales partner's own setting comes first.
	 *
	 * @param object         $record A customer group
	 * @param KenedoProperty $property
	 * @return array hint
	 */
	public static function groupQuotePricing($record, $property) {

		if (isset($record->enable_see_pricing) && empty($record->enable_see_pricing)) {
			return array('hint' => KText::_('GROUP_QUOTE_PRICING_GATE', 'In effect: on request - this group may not see prices, so its quotes get them from you, whatever is chosen here.'));
		}

		$choices = ConfigboxCommerceEnums::groupQuotePricingMode();
		$mode = Commerce2QuoteService::pickPricingMode(true, null, $record);

		return array('hint' => sprintf(KText::_('COMMERCE2_PRICING_IN_EFFECT', 'In effect: %s'), $choices[$mode]));
	}

	/**
	 * The company's "May place orders": a warning when it is on while the company's quotes are priced
	 * on request (ConfigboxCommerce2Partner::hasOrderPricingConflict()) - such a company cannot order
	 * after all, the storefront, the checkout and the APIs refuse it.
	 *
	 * @param object         $record A cbx_company row
	 * @param KenedoProperty $property
	 * @return array warning
	 */
	public static function partnerMayOrder($record, $property) {

		if (empty($record->id) || ConfigboxCommerce2Partner::hasOrderPricingConflict($record) == false) {
			return array();
		}

		return array('warning' => KText::_('COMMERCE2_PARTNER_ORDER_PRICING_CONFLICT', 'This sales partner may place orders, but its quotes get their prices on request - so it cannot order straight from the cart: it requests quotes, and orders by accepting one once you released its prices. To let it order from the cart, let its quotes be calculated right away (How quotes get their prices, and a customer group that may see prices).'));
	}

	/**
	 * The store's "New quotes get their prices": a warning naming the sales partners that may place
	 * orders while their prices come on request (whatever the reason - this setting, their own choice
	 * or their customer group).
	 *
	 * @param object         $record
	 * @param KenedoProperty $property
	 * @return array warning
	 */
	public static function storeQuotePricing($record, $property) {

		if (ConfigboxCommerce2Partner::isEnabled() == false) {
			return array();
		}

		$names = array();

		foreach (ConfigboxCommerce2Partner::getPartnersWithOrderPricingConflict() as $partner) {
			$names[] = (string) $partner->company_name;
		}

		if (!$names) {
			return array();
		}

		return array('warning' => sprintf(KText::_('COMMERCE2_PARTNERS_ORDER_PRICING_CONFLICT', 'These sales partners may place orders, but their quotes get their prices on request, so they cannot order straight from the cart - only accept a quote once you released its prices: %s.'), implode(', ', $names)));
	}

	/**
	 * A customer group's "Enable price display": a warning naming its sales partners that may place
	 * orders while their prices come on request - which a group without prices makes them.
	 *
	 * @param object         $record A configbox_groups row
	 * @param KenedoProperty $property
	 * @return array warning
	 */
	public static function groupSeePricing($record, $property) {

		if (empty($record->id) || ConfigboxCommerce2Partner::isEnabled() == false) {
			return array();
		}

		$names = array();

		foreach (ConfigboxCommerce2Partner::getPartnersWithOrderPricingConflict() as $partner) {
			if ((int) $partner->customer_group_id === (int) $record->id) {
				$names[] = (string) $partner->company_name;
			}
		}

		if (!$names) {
			return array();
		}

		return array('warning' => sprintf(KText::_('COMMERCE2_PARTNERS_ORDER_PRICING_CONFLICT', 'These sales partners may place orders, but their quotes get their prices on request, so they cannot order straight from the cart - only accept a quote once you released its prices: %s.'), implode(', ', $names)));
	}

	// ================================================================================================
	// A product's display settings: "Use default from settings"
	// ================================================================================================

	/**
	 * A product's dropdown whose choice `inheritChoice` (default 2) means "the store setting of the same
	 * name" - the price overview's switches, the page navigation, reviews. The choice then says what the
	 * store setting is. `inheritSetting` names the store setting where its name differs.
	 *
	 * Falls back to ConfigboxCacheHelper's reading: CbSettings, under the same name.
	 *
	 * @param object         $record
	 * @param KenedoProperty $property
	 * @return array choice, choiceLabel
	 */
	public static function storeSettingChoice($record, $property) {

		$settingName = (string) $property->getPropertyDefinition('inheritSetting', $property->propertyName);
		$choice = $property->getPropertyDefinition('inheritChoice', 2);

		$definitions = self::getSettingsDefinitions();

		if (!isset($definitions[$settingName])) {
			return array();
		}

		$definition = $definitions[$settingName];
		$current = CbSettings::getInstance()->get($settingName);

		if ($definition['type'] === 'boolean') {
			$labels = array('1' => KText::_('CBYES'), '0' => KText::_('CBNO'));
		}
		else {
			$labels = isset($definition['choices']) ? $definition['choices'] : array();
		}

		if (!array_key_exists((string) $current, $labels)) {
			return array();
		}

		return array(
			'choice'      => $choice,
			'choiceLabel' => sprintf(KText::_('INHERIT_USE_STORE_SETTING', 'Use the store setting (%s)'), $labels[(string) $current]),
		);
	}

	/** @var array[]|null Property definitions of the store settings, by name */
	protected static $settingsDefinitions = null;

	/** @return array[] */
	protected static function getSettingsDefinitions() {

		if (self::$settingsDefinitions === null) {
			self::$settingsDefinitions = KenedoModel::getModel('ConfigboxModelConfig')->getEffectivePropertyDefinitions();
		}

		return self::$settingsDefinitions;
	}

	// ================================================================================================
	// AI agent use: one cascade, four fields (ConfigboxAgentAccess::resolveChain)
	// ================================================================================================

	/**
	 * The customer's own "AI agent use": the whole chain of levels with the customer's own last, which
	 * one decides, and what comes of it. "As the level above" names what the levels above say.
	 *
	 * @param object         $record The customer (#__configbox_users)
	 * @param KenedoProperty $property
	 * @return array choice, choiceLabel, cascade, cascadeTitle, cascadeDecides, hint
	 */
	public static function agentUse($record, $property) {

		$cbUserId = ($record && !empty($record->id)) ? (int) $record->id : 0;
		$own = ($record && isset($record->agent_use)) ? $record->agent_use : ConfigboxAgentAccess::getAccountUse($cbUserId);

		$above = ConfigboxAgentAccess::resolveChainForUser($cbUserId, ConfigboxAgentAccess::INHERIT);
		$resolved = ConfigboxAgentAccess::resolveChainForUser($cbUserId, $own);

		return self::agentAnswer($resolved, $above, ConfigboxAgentAccess::LEVEL_PERSON);
	}

	/**
	 * A store setting "AI agents for ...": the first level of the cascade - the chain it starts, and
	 * how many customer groups, companies or sales partners and customers say otherwise below it.
	 *
	 * @param object         $record The settings record
	 * @param KenedoProperty $property Declares `agentKind` (personal, company, partner)
	 * @return array cascade, cascadeTitle, cascadeDecides, hint
	 */
	public static function agentStore($record, $property) {

		$kind = (string) $property->getPropertyDefinition('agentKind');
		$kinds = ConfigboxAgentAccess::getKinds();
		$choices = ConfigboxAgentAccess::getOverrideChoices();
		$value = ConfigboxAgentAccess::getModeFor($kind);

		$below = ConfigboxAgentAccess::countOverrides($kind);

		$cascade = array(
			array('level' => ConfigboxAgentAccess::LEVEL_STORE, 'label' => KText::_('AGENT_LEVEL_THIS_SETTING', 'This setting'), 'valueText' => $choices[$value], 'decides' => true, 'self' => true),
			array('level' => ConfigboxAgentAccess::LEVEL_GROUP, 'label' => KText::_('AGENT_LEVEL_GROUPS_ANY', 'Customer groups (any kind of customer)'), 'valueText' => sprintf(KText::_('AGENT_CASCADE_SAY_OTHERWISE', 'saying otherwise: %d'), $below['group']), 'decides' => false),
			array('level' => ($kind === ConfigboxAgentAccess::KIND_PARTNER) ? ConfigboxAgentAccess::LEVEL_PARTNER : ConfigboxAgentAccess::LEVEL_COMPANY, 'label' => ($kind === ConfigboxAgentAccess::KIND_PARTNER) ? KText::_('AGENT_LEVEL_PARTNERS', 'Sales partners') : KText::_('AGENT_LEVEL_COMPANIES', 'Companies'), 'valueText' => sprintf(KText::_('AGENT_CASCADE_SAY_OTHERWISE', 'saying otherwise: %d'), $below['company']), 'decides' => false),
			array('level' => ConfigboxAgentAccess::LEVEL_PERSON, 'label' => KText::_('AGENT_LEVEL_PEOPLE_ANY', 'Customers\' own records (any kind of customer)'), 'valueText' => sprintf(KText::_('AGENT_CASCADE_SAY_OTHERWISE', 'saying otherwise: %d'), $below['person']), 'decides' => false),
		);

		if ($kind === ConfigboxAgentAccess::KIND_PERSONAL) {
			unset($cascade[2]);
			$cascade = array_values($cascade);
		}

		$hint = sprintf(KText::_('AGENT_CASCADE_RESULT_STORE', 'For %s: %s - except where a level below says otherwise.'), mb_strtolower($kinds[$kind]), ConfigboxAgentAccess::getOutcomeText(array('mode' => $value, 'memberDenied' => false)));

		if (ConfigboxAgentAccess::isSwitchedOn() == false) {
			$hint = KText::_('AGENT_USE_STORE_OFF', 'The store has customers\' AI agents switched off: no agent can act for anybody, whatever is chosen here.');
		}

		return array(
			'cascade'        => $cascade,
			'cascadeTitle'   => KText::_('AGENT_CASCADE_TITLE', 'How it is decided - the most specific level that says something counts:'),
			'cascadeDecides' => KText::_('AGENT_CASCADE_DECIDES_UNLESS', 'decides unless a level below says otherwise'),
			'hint'           => $hint,
		);
	}

	/**
	 * A company's or sales partner's "AI agent use": the store setting for its kind, its customer group,
	 * itself - and what that means for its people, whose own record can still say otherwise.
	 *
	 * @param object         $record A #__cbx_company row
	 * @param KenedoProperty $property
	 * @return array
	 */
	public static function agentCompany($record, $property) {

		$isPartner = ($record && isset($record->company_type) && $record->company_type === ConfigboxCommerce2Company::TYPE_SALES_PARTNER);
		$kind = $isPartner ? ConfigboxAgentAccess::KIND_PARTNER : ConfigboxAgentAccess::KIND_COMPANY;
		$groupId = ($record && !empty($record->customer_group_id)) ? (int) $record->customer_group_id : 0;

		$company = (object) array(
			'company_type' => $isPartner ? ConfigboxCommerce2Company::TYPE_SALES_PARTNER : ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER,
			'company_name' => ($record && isset($record->company_name) && trim((string) $record->company_name) !== '') ? (string) $record->company_name : KText::_('AGENT_LEVEL_THIS_COMPANY', 'this company'),
			'agent_access' => ($record && isset($record->agent_access)) ? $record->agent_access : ConfigboxAgentAccess::INHERIT,
		);

		$resolved = ConfigboxAgentAccess::resolveChain($kind, $groupId, $company);
		$company->agent_access = ConfigboxAgentAccess::INHERIT;
		$above = ConfigboxAgentAccess::resolveChain($kind, $groupId, $company);

		$answer = self::agentAnswer($resolved, $above, $isPartner ? ConfigboxAgentAccess::LEVEL_PARTNER : ConfigboxAgentAccess::LEVEL_COMPANY);

		// A company without a customer group of its own: each person's own group is the level between.
		if ($groupId === 0) {
			array_splice($answer['cascade'], 1, 0, array(array(
				'level'     => ConfigboxAgentAccess::LEVEL_GROUP,
				'label'     => KText::_('AGENT_LEVEL_GROUP_OWN', 'Customer group - each person\'s own, the company names none'),
				'valueText' => KText::_('AGENT_CASCADE_VARIES', 'can differ per person'),
				'decides'   => false,
			)));
		}

		if (ConfigboxAgentAccess::isSwitchedOn()) {
			$answer['hint'] = sprintf(KText::_('AGENT_CASCADE_RESULT_COMPANY', 'For the people of this company: %s - unless a person\'s own record says otherwise.'), ConfigboxAgentAccess::getOutcomeText($resolved));
			if ($groupId === 0 && $resolved['level'] === ConfigboxAgentAccess::LEVEL_STORE) {
				$answer['hint'] .= ' '.KText::_('AGENT_CASCADE_OWN_GROUPS', 'While this field says As the level above, a person\'s own customer group can say otherwise too.');
			}
		}

		if ($record && isset($record->status) && $record->status !== 'approved' && !empty($record->id)) {
			$answer['hint'] .= ' '.KText::_('AGENT_CASCADE_NOT_APPROVED', 'While the company is not approved, its people count as personal accounts and this field is not read.');
		}

		return $answer;
	}

	/**
	 * A customer group's "AI agent use": the store's three settings, the group - and what that means
	 * for each kind of customer in the group.
	 *
	 * @param object         $record A #__configbox_groups row
	 * @param KenedoProperty $property
	 * @return array
	 */
	public static function agentGroup($record, $property) {

		$own = ConfigboxAgentAccess::normaliseOverride(($record && isset($record->agent_access)) ? $record->agent_access : null);
		$choices = ConfigboxAgentAccess::getOverrideChoices();
		$kinds = ConfigboxAgentAccess::getKinds();

		$cascade = array();
		$outcomes = array();

		foreach ($kinds as $kind => $kindName) {
			$store = ConfigboxAgentAccess::getModeFor($kind);
			$cascade[] = array(
				'level'     => ConfigboxAgentAccess::LEVEL_STORE,
				'label'     => sprintf(KText::_('AGENT_LEVEL_STORE', 'Store setting for %s'), mb_strtolower($kindName)),
				'valueText' => $choices[$store],
				'decides'   => ($own === ConfigboxAgentAccess::INHERIT),
			);
			$outcomes[] = $kindName.': '.ConfigboxAgentAccess::getOutcomeText(array('mode' => ($own === ConfigboxAgentAccess::INHERIT) ? $store : $own, 'memberDenied' => false));
		}

		$cascade[] = array(
			'level'     => ConfigboxAgentAccess::LEVEL_GROUP,
			'label'     => KText::_('AGENT_LEVEL_THIS_GROUP', 'This customer group'),
			'valueText' => $choices[$own],
			'decides'   => ($own !== ConfigboxAgentAccess::INHERIT),
			'self'      => true,
		);

		$above = array();
		foreach ($kinds as $kind => $kindName) {
			$above[] = mb_strtolower($kindName).' '.mb_strtolower($choices[ConfigboxAgentAccess::getModeFor($kind)]);
		}

		$answer = array(
			'choice'         => ConfigboxAgentAccess::INHERIT,
			'choiceLabel'    => sprintf(KText::_('AGENT_OVERRIDE_INHERIT_WITH', 'As the level above (%s)'), implode(', ', $above)),
			'cascade'        => $cascade,
			'cascadeTitle'   => KText::_('AGENT_CASCADE_TITLE', 'How it is decided - the most specific level that says something counts:'),
			'cascadeDecides' => KText::_('AGENT_CASCADE_DECIDES', 'decides'),
			'hint'           => sprintf(KText::_('AGENT_CASCADE_RESULT_GROUP', 'For the customers of this group: %s - unless their company, their sales partner or their own record says otherwise.'), implode('; ', $outcomes)),
		);

		if (ConfigboxAgentAccess::isSwitchedOn() == false) {
			$answer['hint'] = KText::_('AGENT_USE_STORE_OFF', 'The store has customers\' AI agents switched off: no agent can act for anybody, whatever is chosen here.');
		}

		return $answer;
	}

	/**
	 * @param array  $resolved ConfigboxAgentAccess::resolveChain() with the field's own value
	 * @param array  $above    The same with the field on "As the level above"
	 * @param string $ownLevel The field's own level
	 * @return array choice, choiceLabel, cascade, cascadeTitle, cascadeDecides, hint
	 */
	protected static function agentAnswer(array $resolved, array $above, $ownLevel) {

		$cascade = array();

		foreach ($resolved['steps'] as $step) {
			$step['self'] = ($step['level'] === $ownLevel);
			$cascade[] = $step;
		}

		$modes = ConfigboxAgentAccess::getModes();

		if (ConfigboxAgentAccess::isSwitchedOn() == false) {
			$hint = KText::_('AGENT_USE_STORE_OFF', 'The store has customers\' AI agents switched off: no agent can act for anybody, whatever is chosen here.');
		}
		else {
			$deciding = '';
			foreach ($cascade as $step) {
				if (!empty($step['decides'])) {
					$deciding = $step['label'];
				}
			}
			$hint = sprintf(KText::_('AGENT_CASCADE_RESULT', 'Result: %s (decided by: %s).'), ConfigboxAgentAccess::getOutcomeText($resolved), $deciding);
		}

		return array(
			'choice'         => ConfigboxAgentAccess::INHERIT,
			'choiceLabel'    => sprintf(KText::_('AGENT_OVERRIDE_INHERIT_WITH', 'As the level above (%s)'), mb_strtolower($modes[$above['mode']])),
			'cascade'        => $cascade,
			'cascadeTitle'   => KText::_('AGENT_CASCADE_TITLE', 'How it is decided - the most specific level that says something counts:'),
			'cascadeDecides' => KText::_('AGENT_CASCADE_DECIDES', 'decides'),
			'hint'           => $hint,
		);
	}

	// ================================================================================================
	// A customer group's tax display (ConfigboxPrices::groupShowsNet)
	// ================================================================================================

	/**
	 * B2B means net prices - unless the store setting "Show gross prices to B2B customers too" is on.
	 *
	 * @param object         $record
	 * @param KenedoProperty $property
	 * @return array hint
	 */
	public static function groupTaxDisplay($record, $property) {

		$b2bNet = ConfigboxPrices::groupShowsNet(1);

		return array(
			'hint' => $b2bNet
				? KText::_('CUSTOMERGROUP_B2B_STORE_GROSS_OFF', 'B2B: net prices with the tax added on top, because the store setting Show gross prices to B2B customers too is No. B2C: gross prices, tax included.')
				: KText::_('CUSTOMERGROUP_B2B_STORE_GROSS_ON', 'B2B: gross prices as well, because the store setting Show gross prices to B2B customers too is Yes. B2C: gross prices, tax included.'),
		);
	}

}
