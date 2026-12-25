<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxModelCustomerGroups extends KenedoModel {

	/**
	 * In the entity API since December 2026 (back-office assistant, MCP, REST): the records ARE the
	 * property-driven ones - getRecord()/getRecords() below only narrow the return type. Until then
	 * this opted out, on the 2018 reasoning that the model assembled its records itself, which no
	 * longer held.
	 *
	 * @return string
	 */
	function getEntityName() {
		return 'customer-group';
	}

	/**
	 * @return string Table used for storage
	 */
	function getTableName() {
		return '#__configbox_groups';
	}

	/**
	 * @return string Name of the table's primary key
	 */
	function getTableKey() {
		return 'id';
	}

	function getPropertyDefinitions() {

		$propDefs = array();

		$propDefs['id'] = array (
			'name'=>'id',
			'label'=>KText::_('ID'),
			'type'=>'id',
			'default'=>0,
			'positionList'=>10,
			'positionForm'=>100,
		);

		$propDefs['title'] = array (
			'name'=>'title',
			'label'=>KText::_('Name'),
			'type'=>'string',
			'required'=>1,
			'positionList'=> 20,
			'makeEditLink'=>true,
			'component'=>'com_configbox',
			'controller'=>'admincustomergroups',
			'positionForm'=>200,
		);

		$propDefs['tracking_name'] = array(
			'name'=>'tracking_name', 'dataType'=>'varchar(36)', 'nullable'=>true,
			'label'=>KText::_('TRACKING_NAME_LABEL', 'Name in reports'),
			'tooltip'=>KText::_('TRACKING_NAME_TOOLTIP', 'How this group appears in Google Analytics. Do not use the name of a person or company. Empty: the name above.'),
			'type'=>'string',
			'required'=>0,
			'default'=>'',
			'positionForm'=>210,
			'apiTitle'=>'Name in reports',
			'apiDescription'=>'`customer_group` in GA4, at most 36 characters. Empty: the group\'s title.',
		);

		// On Magento the platform group is the Magento customer group: it decides Magento's tax class and
		// catalog price rules for the customer, so a partner's or a company's ConfigBox group names the
		// Magento group its people get (commerce2-sales-partners-on-magento-proposal.md, "Customer groups").
		//
		// Declared, not branched: applies on Joomla and Magento only. The property still EXISTS on every host -
		// there is no platform filter - so 'platforms' hides it in the form and drops its 'required'
		// elsewhere. Safe off Joomla because it adds no SQL: ConfigboxModelPlatformGroups declares no
		// getTableName(), so KenedoPropertyJoin emits no join, and the #__usergroups query lives in
		// getGroups(), which only runs to fill this dropdown. @see KenedoProperty::appliesToThisPlatform
		$propDefs['joomla_user_group_id'] = array(
			'name'=>'joomla_user_group_id',
			'platforms' => array('joomla', 'magento2'),
			'label'=>KText::_('Platform Group'),
			'tooltip'=>KText::_('The user group of your platform CMS. Choose one to assign new customers to that group.'),
			'type'=>'join',
			'defaultlabel'=>KText::_('None selected'),
			'isPseudoJoin'=>true,
			'propNameKey'=>'id',
			'propNameDisplay'=>'title',
			'modelClass'=>'ConfigboxModelPlatformGroups',
			'modelMethod'=>'getGroups',
			'required'=>1,
			'positionForm'=>300,
		);

		$propDefs['b2b_mode'] = array(
			'name'=>'b2b_mode',
			'label'=>KText::_('Tax display mode'),
			'tooltip'=>KText::_('In B2B mode, prices in the configuration are displayed net and price overviews are displayed in the form net plus tax is gross. In B2C, no net prices are shown and the included tax is displayed along with the gross price.'),
			'type'=>'radio',
			'choices'=> array(0=>KText::_('B2C'), 1=>KText::_('B2B')),
			// What B2B means depends on the store setting "Show gross prices to B2B customers too".
			'inheritedValue'=>array('ConfigboxInheritedValues', 'groupTaxDisplay'),
			'default'=>0,
			'positionForm'=>400,
		);

		$propDefs['permissions_start'] = array(
			'name'=>'permissions_start',
			'type'=>'groupstart',
			'title'=>KText::_('Permissions'),
			'toggle'=>true,
			'defaultState'=>'opened',
			'positionForm'=>500,
		);

		$propDefs['enable_see_pricing'] = array(
			'name'=>'enable_see_pricing',
			'label'=>KText::_('Enable price display in configurator and cart'),
			'type'=>'boolean',
			'default'=>1,
			// Sales partners of this group that may order, while the group hides prices, are named under it.
			'inheritedValue'=>array('ConfigboxInheritedValues', 'groupSeePricing'),
			'positionForm'=>600,
		);

		$propDefs['enable_checkout_order'] = array(
			'name'=>'enable_checkout_order',
			'label'=>KText::_('Enable checkout'),
			'type'=>'boolean',
			'default'=>1,
			'positionForm'=>700,
		);

		$propDefs['enable_save_order'] = array(
			'name'=>'enable_save_order',
			'label'=>KText::_('Enable Save Order'),
			'type'=>'boolean',
			'default'=>1,
			'positionForm'=>800,
		);

		$propDefs['enable_request_quotation'] = array(
			'name'=>'enable_request_quotation',
			'label'=>KText::_('Enable Quotation Request'),
			'type'=>'boolean',
			'default'=>1,
			'positionForm'=>1100,
		);

		// How the quotes of this group get their prices - one level of the cascade sales partner > customer
		// group > store (Commerce2QuoteService::pickPricingMode()).
		$propDefs['quote_pricing_mode'] = array(
			'name'=>'quote_pricing_mode', 'dataType'=>'varchar(16)', 'nullable'=>true,
			'label'=>KText::_('GROUP_QUOTE_PRICING_LABEL', 'Prices in quotes'),
			'tooltip'=>KText::_('GROUP_QUOTE_PRICING_TOOLTIP', 'Automatic: a quote shows its calculated prices at once, and the customer can accept it. On request: the customer sees no prices in the shop and asks for a quote; you set the prices and release them. A sales partner with a setting of its own keeps that one. A group that may not see prices always gets them on request.'),
			'type'=>'dropdown',
			'choices'=>ConfigboxCommerceEnums::groupQuotePricingMode(),
			'inheritedValue'=>array('ConfigboxInheritedValues', 'groupQuotePricing'),
			'default'=>'inherit',
			'required'=>0,
			'positionForm'=>1150,
			'apiTitle'=>'Prices in quotes',
			'apiDescription'=>'How the quotes of this customer group get their prices: `inherit` - the store setting `quote_pricing_mode`; `auto` - calculated and shown at once; `on_request` - the customer sees no prices in the shop and in the quote until staff set and release them, and cannot order straight from the cart. Decided in this order: a group that may not see prices (`enable_see_pricing` off) is always on request; then a sales partner company\'s own `pricing_mode`; then this; then the store setting.',
		);

		$propDefs['quotation_download'] = array(
			'name'=>'quotation_download',
			'label'=>KText::_('Automated quotation download'),
			'type'=>'boolean',
			'default'=>1,
			'positionForm'=>1200,
		);

		$propDefs['quotation_email'] = array(
			'name'=>'quotation_email',
			'label'=>KText::_('Quote PDF attachment in notification'),
			'tooltip'=>KText::_('You need to have a notification for the status Quotation Sent. You can manage notifications at Order Management -> Notifications.'),
			'type'=>'boolean',
			'default'=>1,
			'positionForm'=>1300,
		);

		// The customer group's word on AI agents - one level of the cascade (ConfigboxAgentAccess::
		// resolveChain()); the form shows the levels around it under the field.
		$propDefs['agent_access'] = array(
			'name'=>'agent_access', 'dataType'=>'varchar(16)', 'nullable'=>true,
			'label'=>KText::_('AGENT_GROUP_LABEL', 'AI agent use'),
			'tooltip'=>KText::_('AGENT_GROUP_TOOLTIP', 'Whether AI agents may act for the customers of this group. How it is decided: the store setting for the customer\'s kind (personal account, company account, sales partner) comes first, then this customer group, then the customer\'s company or sales partner, then the customer\'s own record. The most specific level that says something decides; "As the level above" leaves it to the store setting. For the members of a company the company\'s customer group counts.'),
			'type'=>'dropdown',
			'choices'=>ConfigboxAgentAccess::getOverrideChoices(),
			'inheritedValue'=>array('ConfigboxInheritedValues', 'agentGroup'),
			'default'=>'inherit',
			'required'=>0,
			'positionForm'=>1350,
			'apiTitle'=>'AI agent use',
			'apiDescription'=>'The customer group\'s level in the decision whether an AI agent may act for a customer: `inherit` - as the store setting for the customer\'s kind says; `everyone` - allowed; `on_request` - not until a request is approved; `none` - not allowed. The customer\'s company or sales partner (`agent_access`) and the customer (`agent_use`) can say otherwise; the most specific level that is not `inherit` decides. For members of a company the company\'s customer group is the one read.',
		);

		// Whether the sales partners of this group may change prices for their customers - one level of
		// the cascade store > customer group > sales partner (ConfigboxLinePrices::resolvePartnerRule()).
		$propDefs['partner_line_prices'] = array(
			'name'=>'partner_line_prices', 'dataType'=>'varchar(16)', 'nullable'=>true,
			'label'=>KText::_('LINE_PRICES_GROUP_LABEL', 'Sales partners may change prices for their customers'),
			'tooltip'=>KText::_('LINE_PRICES_GROUP_TOOLTIP', 'For the sales partners whose company is in this customer group. The store setting comes first, then this group, then the sales partner\'s own record - the most specific one that says Allowed or Not allowed counts.'),
			'type'=>'dropdown',
			'choices'=>ConfigboxLinePrices::getChoices(),
			'default'=>'inherit',
			'required'=>0,
			'positionForm'=>1360,
			'apiTitle'=>'Sales partners may change prices',
			'apiDescription'=>'The customer group\'s level in whether a sales partner (whose company is in this group) may set what it charges its customers: `inherit` - the store setting `partner_line_prices`; `allow`; `deny`. A partner company\'s own `partner_line_prices` can say otherwise; the most specific level that is not `inherit` decides.',
		);

		// Whether company accounts of this group order without paying first (ConfigboxBuyingOptions::ordersOnAccount()).
		// Sales partners always do; private customers never do.
		$propDefs['order_on_account'] = array(
			'name'=>'order_on_account',
			'label'=>KText::_('GROUP_ORDER_ON_ACCOUNT_LABEL', 'Company accounts may order without paying first'),
			'tooltip'=>KText::_('GROUP_ORDER_ON_ACCOUNT_TOOLTIP', 'On: people who order for a company account of this group place the order at once, on account, and get an invoice. Off: they pay online first where the store offers an online payment method. Sales partners always order on account; private customers never do.'),
			'type'=>'boolean',
			'default'=>0,
			'positionForm'=>1370,
			'apiTitle'=>'Company accounts may order without paying first',
			'apiDescription'=>'1: people ordering for a company account (a direct-customer company) of this customer group place the Commerce order at once, on account - no payment step; the order is unpaid with an invoice to follow. 0: they pay online first where an online payment method is offered (the order exists once the payment went through). Approved sales partners always order on account; private customers of the group never do. An observer of `onConfigboxCommerceOrderOnAccount` can change the answer per order.',
		);

		$propDefs['permissions_end'] = array(
			'name'=>'permissions_end',
			'type'=>'groupend',
			'positionForm'=>1400,
		);

		$propDefs['discounts_start'] = array(
			'name'=>'discounts_start',
			'type'=>'groupstart',
			'toggle'=>true,
			'title'=>KText::_('Discount Levels'),
			'defaultState'=>'closed',
			'positionForm'=>1500,
		);

		$propDefs['discounts_regular_start'] = array(
			'name'=>'discounts_regular_start',
			'type'=>'groupstart',
			'toggle'=>false,
			'title'=>KText::_('Regular Discounts'),
			'positionForm'=>1600,
		);

		$propDefs['level_1_start'] = array(
			'name'=>'level_1_start',
			'type'=>'groupstart',
			'toggle'=>false,
			'title'=>KText::_('Discount Level 1'),
			'positionForm'=>1700,
		);

		$propDefs['discount_start_1'] = array(
			'name'=>'discount_start_1',
			'label'=>KText::_('For net order totals starting at:'),
			'type'=>'number', 'numberType' => 'money',
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>1800,
		);

		$propDefs['discount_type_1'] = array(
			'name'=>'discount_type_1',
			'label'=>KText::_('Discount Type'),
			'type'=>'dropdown',
			'choices'=> array('percentage'=>KText::_('Percentage'), 'amount'=>KText::_('Amount')),
			'default'=>'percentage',
			'positionForm'=>1900,
		);

		$propDefs['discount_amount_1'] = array(
			'name'=>'discount_amount_1',
			'label'=>KText::_('Discount Amount'),
			'type'=>'number', 'numberType' => 'money',
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>2000,
			'appliesWhen'=>array(
				'discount_type_1'=>'amount',
			),
			'signed'=>true, 'min'=>0,
			'apiTitle'=>'Discount amount, one-off level 1',
			'apiDescription'=>'The one-off discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused.',
		);

		$propDefs['discount_factor_1'] = array(
			'name'=>'discount_factor_1',
			'label'=>KText::_('Discount Percentage'),
			'type'=>'number',
			'unit'=>'%',
			'positionForm'=>2100,
			'appliesWhen'=>array(
				'discount_type_1'=>'percentage',
			),
			'min'=>0, 'max'=>100,
			'apiTitle'=>'Discount percentage, one-off level 1',
			'apiDescription'=>'The one-off discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused.',
		);

		$propDefs['title_discount_1'] = array(
			'name'=>'title_discount_1',
			'type'=>'translatable',
			'label'=>KText::_('Title'),
			'langType'=>80,
			'positionForm'=>2200,
		);

		$propDefs['level_1_end'] = array(
			'name'=>'level_1_end',
			'type'=>'groupend',
			'positionForm'=>2300,
		);

		$propDefs['level_2_start'] = array(
			'name'=>'level_2_start',
			'type'=>'groupstart',
			'toggle'=>false,
			'title'=>KText::_('Discount Level 2'),
			'positionForm'=>2400,
		);

		$propDefs['discount_start_2'] = array(
			'name'=>'discount_start_2',
			'label'=>KText::_('For net order totals starting at:'),
			'type'=>'number', 'numberType' => 'money',
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>2500,
		);

		$propDefs['discount_type_2'] = array(
			'name'=>'discount_type_2',
			'label'=>KText::_('Discount Type'),
			'type'=>'dropdown',
			'choices'=> array('percentage'=>KText::_('Percentage'), 'amount'=>KText::_('Amount')),
			'default'=>'percentage',
			'positionForm'=>2600,
		);

		$propDefs['discount_amount_2'] = array(
			'name'=>'discount_amount_2',
			'label'=>KText::_('Discount Amount'),
			'type'=>'number', 'numberType' => 'money',
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>2700,
			'appliesWhen'=>array(
				'discount_type_2'=>'amount',
			),
			'signed'=>true, 'min'=>0,
			'apiTitle'=>'Discount amount, one-off level 2',
			'apiDescription'=>'The one-off discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused.',
		);

		$propDefs['discount_factor_2'] = array(
			'name'=>'discount_factor_2',
			'label'=>KText::_('Discount Percentage'),
			'type'=>'number',
			'unit'=>'%',
			'positionForm'=>2800,
			'appliesWhen'=>array(
				'discount_type_2'=>'percentage',
			),
			'min'=>0, 'max'=>100,
			'apiTitle'=>'Discount percentage, one-off level 2',
			'apiDescription'=>'The one-off discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused.',
		);

		$propDefs['title_discount_2'] = array(
			'name'=>'title_discount_2',
			'type'=>'translatable',
			'label'=>KText::_('Title'),
			'langType'=>81,
			'positionForm'=>2900,
		);

		$propDefs['level_2_end'] = array(
			'name'=>'level_2_end',
			'type'=>'groupend',
			'positionForm'=>3000,
		);

		$propDefs['level_3_start'] = array(
			'name'=>'level_3_start',
			'type'=>'groupstart',
			'toggle'=>false,
			'title'=>KText::_('Discount Level 3'),
			'positionForm'=>3100,
		);

		$propDefs['discount_start_3'] = array(
			'name'=>'discount_start_3',
			'label'=>KText::_('For net order totals starting at:'),
			'type'=>'number', 'numberType' => 'money',
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>3200,
		);

		$propDefs['discount_type_3'] = array(
			'name'=>'discount_type_3',
			'label'=>KText::_('Discount Type'),
			'type'=>'dropdown',
			'choices'=> array('percentage'=>KText::_('Percentage'), 'amount'=>KText::_('Amount')),
			'default'=>'percentage',
			'positionForm'=>3300,
		);

		$propDefs['discount_amount_3'] = array(
			'name'=>'discount_amount_3',
			'label'=>KText::_('Discount Amount'),
			'type'=>'number', 'numberType' => 'money',
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>3400,
			'signed'=>true, 'min'=>0,
			'apiTitle'=>'Discount amount, one-off level 3',
			'apiDescription'=>'The one-off discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused.',
		);

		$propDefs['discount_factor_3'] = array(
			'name'=>'discount_factor_3',
			'label'=>KText::_('Discount Percentage'),
			'type'=>'number',
			'unit'=>'%',
			'positionForm'=>3500,
			'min'=>0, 'max'=>100,
			'apiTitle'=>'Discount percentage, one-off level 3',
			'apiDescription'=>'The one-off discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused.',
		);

		$propDefs['title_discount_3'] = array(
			'name'=>'title_discount_3',
			'type'=>'translatable',
			'label'=>KText::_('Title'),
			'langType'=>82,
			'positionForm'=>3600,
		);

		$propDefs['level_3_end'] = array(
			'name'=>'level_3_end',
			'type'=>'groupend',
			'positionForm'=>3700,
		);

		$propDefs['level_4_start'] = array(
			'name'=>'level_4_start',
			'type'=>'groupstart',
			'toggle'=>false,
			'title'=>KText::_('Discount Level 4'),
			'positionForm'=>3800,
		);

		$propDefs['discount_start_4'] = array(
			'name'=>'discount_start_4',
			'label'=>KText::_('For net order totals starting at:'),
			'type'=>'number', 'numberType' => 'money',
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>3900,
		);

		$propDefs['discount_type_4'] = array(
			'name'=>'discount_type_4',
			'label'=>KText::_('Discount Type'),
			'type'=>'dropdown',
			'choices'=> array('percentage'=>KText::_('Percentage'), 'amount'=>KText::_('Amount')),
			'default'=>'percentage',
			'positionForm'=>4000,
		);

		$propDefs['discount_amount_4'] = array(
			'name'=>'discount_amount_4',
			'label'=>KText::_('Discount Amount'),
			'type'=>'number', 'numberType' => 'money',
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>4100,
			'signed'=>true, 'min'=>0,
			'apiTitle'=>'Discount amount, one-off level 4',
			'apiDescription'=>'The one-off discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused.',
		);

		$propDefs['discount_factor_4'] = array(
			'name'=>'discount_factor_4',
			'label'=>KText::_('Discount Percentage'),
			'type'=>'number',
			'unit'=>'%',
			'positionForm'=>4200,
			'min'=>0, 'max'=>100,
			'apiTitle'=>'Discount percentage, one-off level 4',
			'apiDescription'=>'The one-off discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused.',
		);

		$propDefs['title_discount_4'] = array(
			'name'=>'title_discount_4',
			'type'=>'translatable',
			'label'=>KText::_('Title'),
			'langType'=>83,
			'positionForm'=>4300,
		);

		$propDefs['level_4_end'] = array(
			'name'=>'level_4_end',
			'type'=>'groupend',
			'positionForm'=>4400,
		);

		$propDefs['level_5_start'] = array(
			'name'=>'level_5_start',
			'type'=>'groupstart',
			'toggle'=>false,
			'title'=>KText::_('Discount Level 5'),
			'positionForm'=>4500,
		);

		$propDefs['discount_start_5'] = array(
			'name'=>'discount_start_5',
			'label'=>KText::_('For net order totals starting at:'),
			'type'=>'number', 'numberType' => 'money',
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>4600,
		);

		$propDefs['discount_type_5'] = array(
			'name'=>'discount_type_5',
			'label'=>KText::_('Discount Type'),
			'type'=>'dropdown',
			'choices'=> array('percentage'=>KText::_('Percentage'), 'amount'=>KText::_('Amount')),
			'default'=>'percentage',
			'positionForm'=>4700,
		);

		$propDefs['discount_amount_5'] = array(
			'name'=>'discount_amount_5',
			'label'=>KText::_('Discount Amount'),
			'type'=>'number', 'numberType' => 'money',
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>4800,
			'signed'=>true, 'min'=>0,
			'apiTitle'=>'Discount amount, one-off level 5',
			'apiDescription'=>'The one-off discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused.',
		);

		$propDefs['discount_factor_5'] = array(
			'name'=>'discount_factor_5',
			'label'=>KText::_('Discount Percentage'),
			'type'=>'number',
			'unit'=>'%',
			'positionForm'=>4900,
			'min'=>0, 'max'=>100,
			'apiTitle'=>'Discount percentage, one-off level 5',
			'apiDescription'=>'The one-off discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused.',
		);

		$propDefs['title_discount_5'] = array(
			'name'=>'title_discount_5',
			'type'=>'translatable',
			'label'=>KText::_('Title'),
			'langType'=>84,
			'positionForm'=>5000,
		);

		$propDefs['level_5_end'] = array(
			'name'=>'level_5_end',
			'type'=>'groupend',
			'positionForm'=>5100,
		);

		$propDefs['discounts_regular_end'] = array(
			'name'=>'discounts_regular_end',
			'type'=>'groupend',
			'positionForm'=>5200,
		);


		$propDefs['discounts_recurring_start'] = array(
			'name'=>'discounts_recurring_start',
			'type'=>'groupstart',
			'toggle'=>false,
			'title'=>KText::_('Recurring Discounts'),
			'positionForm'=>5300,
		);

		$propDefs['recurring_level_1_start'] = array(
			'name'=>'recurring_level_1_start',
			'type'=>'groupstart',
			'toggle'=>false,
			'title'=>KText::_('Discount Level 1'),
			'positionForm'=>5400,
		);

		$propDefs['discount_recurring_start_1'] = array(
			'name'=>'discount_recurring_start_1',
			'label'=>KText::_('For net order totals starting at:'),
			'type'=>'number', 'numberType' => 'money',
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>5500,
		);

		$propDefs['discount_recurring_type_1'] = array(
			'name'=>'discount_recurring_type_1',
			'label'=>KText::_('Discount Type'),
			'type'=>'dropdown',
			'choices'=> array('percentage'=>KText::_('Percentage'), 'amount'=>KText::_('Amount')),
			'default'=>'percentage',
			'positionForm'=>5600,
		);

		$propDefs['discount_recurring_amount_1'] = array(
			'name'=>'discount_recurring_amount_1',
			'label'=>KText::_('Discount Amount'),
			'type'=>'number', 'numberType' => 'money',
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>5700,
			'signed'=>true, 'min'=>0,
			'apiTitle'=>'Discount amount, recurring level 1',
			'apiDescription'=>'The recurring discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused.',
		);

		$propDefs['discount_recurring_factor_1'] = array(
			'name'=>'discount_recurring_factor_1',
			'label'=>KText::_('Discount Percentage'),
			'type'=>'number',
			'unit'=>'%',
			'positionForm'=>5800,
			'min'=>0, 'max'=>100,
			'apiTitle'=>'Discount percentage, recurring level 1',
			'apiDescription'=>'The recurring discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused.',
		);

		$propDefs['title_discount_recurring_1'] = array(
			'name'=>'title_discount_recurring_1',
			'type'=>'translatable',
			'label'=>KText::_('Title'),
			'langType'=>85,
			'positionForm'=>5900,
		);

		$propDefs['recurring_level_1_end'] = array(
			'name'=>'recurring_level_1_end',
			'type'=>'groupend',
			'positionForm'=>6000,
		);

		$propDefs['recurring_level_2_start'] = array(
			'name'=>'recurring_level_2_start',
			'type'=>'groupstart',
			'toggle'=>false,
			'title'=>KText::_('Discount Level 2'),
			'positionForm'=>6100,
		);

		$propDefs['discount_recurring_start_2'] = array(
			'name'=>'discount_recurring_start_2',
			'label'=>KText::_('For net order totals starting at:'),
			'type'=>'number', 'numberType' => 'money',
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>6200,
		);

		$propDefs['discount_recurring_type_2'] = array(
			'name'=>'discount_recurring_type_2',
			'label'=>KText::_('Discount Type'),
			'type'=>'dropdown',
			'choices'=> array('percentage'=>KText::_('Percentage'), 'amount'=>KText::_('Amount')),
			'default'=>'percentage',
			'positionForm'=>6300,
		);

		$propDefs['discount_recurring_amount_2'] = array(
			'name'=>'discount_recurring_amount_2',
			'label'=>KText::_('Discount Amount'),
			'type'=>'number', 'numberType' => 'money',
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>6400,
			'signed'=>true, 'min'=>0,
			'apiTitle'=>'Discount amount, recurring level 2',
			'apiDescription'=>'The recurring discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused.',
		);

		$propDefs['discount_recurring_factor_2'] = array(
			'name'=>'discount_recurring_factor_2',
			'label'=>KText::_('Discount Percentage'),
			'type'=>'number',
			'unit'=>'%',
			'positionForm'=>6500,
			'min'=>0, 'max'=>100,
			'apiTitle'=>'Discount percentage, recurring level 2',
			'apiDescription'=>'The recurring discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused.',
		);

		$propDefs['title_discount_recurring_2'] = array(
			'name'=>'title_discount_recurring_2',
			'type'=>'translatable',
			'label'=>KText::_('Title'),
			'langType'=>86,
			'positionForm'=>6600,
		);

		$propDefs['recurring_level_2_end'] = array(
			'name'=>'recurring_level_2_end',
			'type'=>'groupend',
			'positionForm'=>6700,
		);

		$propDefs['recurring_level_3_start'] = array(
			'name'=>'recurring_level_3_start',
			'type'=>'groupstart',
			'toggle'=>false,
			'title'=>KText::_('Discount Level 3'),
			'positionForm'=>6800,
		);

		$propDefs['discount_recurring_start_3'] = array(
			'name'=>'discount_recurring_start_3',
			'label'=>KText::_('For net order totals starting at:'),
			'type'=>'number', 'numberType' => 'money',
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>6900,
		);

		$propDefs['discount_recurring_type_3'] = array(
			'name'=>'discount_recurring_type_3',
			'label'=>KText::_('Discount Type'),
			'type'=>'dropdown',
			'choices'=> array('percentage'=>KText::_('Percentage'), 'amount'=>KText::_('Amount')),
			'default'=>'percentage',
			'positionForm'=>7000,
		);

		$propDefs['discount_recurring_amount_3'] = array(
			'name'=>'discount_recurring_amount_3',
			'label'=>KText::_('Discount Amount'),
			'type'=>'number', 'numberType' => 'money',
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>7100,
			'signed'=>true, 'min'=>0,
			'apiTitle'=>'Discount amount, recurring level 3',
			'apiDescription'=>'The recurring discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused.',
		);

		$propDefs['discount_recurring_factor_3'] = array(
			'name'=>'discount_recurring_factor_3',
			'label'=>KText::_('Discount Percentage'),
			'type'=>'number',
			'unit'=>'%',
			'positionForm'=>7200,
			'min'=>0, 'max'=>100,
			'apiTitle'=>'Discount percentage, recurring level 3',
			'apiDescription'=>'The recurring discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused.',
		);

		$propDefs['title_discount_recurring_3'] = array(
			'name'=>'title_discount_recurring_3',
			'type'=>'translatable',
			'label'=>KText::_('Title'),
			'langType'=>87,
			'positionForm'=>7300,
		);

		$propDefs['recurring_level_3_end'] = array(
			'name'=>'recurring_level_3_end',
			'type'=>'groupend',
			'positionForm'=>7400,
		);

		$propDefs['recurring_level_4_start'] = array(
			'name'=>'recurring_level_4_start',
			'type'=>'groupstart',
			'toggle'=>false,
			'title'=>KText::_('Discount Level 4'),
			'positionForm'=>7500,
		);

		$propDefs['discount_recurring_start_4'] = array(
			'name'=>'discount_recurring_start_4',
			'label'=>KText::_('For net order totals starting at:'),
			'type'=>'number', 'numberType' => 'money',
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>7600,
		);

		$propDefs['discount_recurring_type_4'] = array(
			'name'=>'discount_recurring_type_4',
			'label'=>KText::_('Discount Type'),
			'type'=>'dropdown',
			'choices'=> array('percentage'=>KText::_('Percentage'), 'amount'=>KText::_('Amount')),
			'default'=>'percentage',
			'positionForm'=>7700,
		);

		$propDefs['discount_recurring_amount_4'] = array(
			'name'=>'discount_recurring_amount_4',
			'label'=>KText::_('Discount Amount'),
			'type'=>'number', 'numberType' => 'money',
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>7800,
			'signed'=>true, 'min'=>0,
			'apiTitle'=>'Discount amount, recurring level 4',
			'apiDescription'=>'The recurring discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused.',
		);

		$propDefs['discount_recurring_factor_4'] = array(
			'name'=>'discount_recurring_factor_4',
			'label'=>KText::_('Discount Percentage'),
			'type'=>'number',
			'unit'=>'%',
			'positionForm'=>7900,
			'min'=>0, 'max'=>100,
			'apiTitle'=>'Discount percentage, recurring level 4',
			'apiDescription'=>'The recurring discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused.',
		);

		$propDefs['title_discount_recurring_4'] = array(
			'name'=>'title_discount_recurring_4',
			'type'=>'translatable',
			'label'=>KText::_('Title'),
			'langType'=>88,
			'positionForm'=>8000,
		);

		$propDefs['recurring_level_4_end'] = array(
			'name'=>'recurring_level_4_end',
			'type'=>'groupend',
			'positionForm'=>8100,
		);

		$propDefs['recurring_level_5_start'] = array(
			'name'=>'recurring_level_5_start',
			'type'=>'groupstart',
			'toggle'=>false,
			'title'=>KText::_('Discount Level 5'),
			'positionForm'=>8200,
		);

		$propDefs['discount_recurring_start_5'] = array(
			'name'=>'discount_recurring_start_5',
			'label'=>KText::_('For net order totals starting at:'),
			'type'=>'number', 'numberType' => 'money',
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>8300,
		);

		$propDefs['discount_recurring_type_5'] = array(
			'name'=>'discount_recurring_type_5',
			'label'=>KText::_('Discount Type'),
			'type'=>'dropdown',
			'choices'=> array('percentage'=>KText::_('Percentage'), 'amount'=>KText::_('Amount')),
			'default'=>'percentage',
			'positionForm'=>8400,
		);

		$propDefs['discount_recurring_amount_5'] = array(
			'name'=>'discount_recurring_amount_5',
			'label'=>KText::_('Discount Amount'),
			'type'=>'number', 'numberType' => 'money',
			'unit'=>ConfigboxCurrencyHelper::getBaseCurrency()->symbol,
			'positionForm'=>8500,
			'signed'=>true, 'min'=>0,
			'apiTitle'=>'Discount amount, recurring level 5',
			'apiDescription'=>'The recurring discount of this level as an amount in the base currency, taken off the net total. 0 or more - a negative value is refused.',
		);

		$propDefs['discount_recurring_factor_5'] = array(
			'name'=>'discount_recurring_factor_5',
			'label'=>KText::_('Discount Percentage'),
			'type'=>'number',
			'unit'=>'%',
			'positionForm'=>8600,
			'min'=>0, 'max'=>100,
			'apiTitle'=>'Discount percentage, recurring level 5',
			'apiDescription'=>'The recurring discount of this level in percent: 10 means 10 % off. 0 to 100 - a negative value is refused.',
		);

		$propDefs['title_discount_recurring_5'] = array(
			'name'=>'title_discount_recurring_5',
			'type'=>'translatable',
			'label'=>KText::_('Title'),
			'langType'=>89,
			'positionForm'=>8700,
		);

		$propDefs['recurring_level_5_end'] = array(
			'name'=>'recurring_level_5_end',
			'type'=>'groupend',
			'positionForm'=>8800,
		);

		$propDefs['discounts_recurring_end'] = array(
			'name'=>'discounts_recurring_end',
			'type'=>'groupend',
			'positionForm'=>8900,
		);




		$propDefs['discounts_end'] = array(
			'name'=>'discounts_end',
			'type'=>'groupend',
			'positionForm'=>9000,
		);

		$propDefs['custom_start'] = array(
			'name'=>'custom_start',
			'type'=>'groupstart',
			'title'=>KText::_('Custom Fields'),
			'toggle'=>true,
			'defaultState'=>'closed',
			'positionForm'=>9100,
		);

		$propDefs['custom_1'] = array(
			'name'=>'custom_1',
			'label'=>KText::_('Custom Field 1'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>9200,
		);

		$propDefs['custom_2'] = array(
			'name'=>'custom_2',
			'label'=>KText::_('Custom Field 2'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>9300,
		);

		$propDefs['custom_3'] = array(
			'name'=>'custom_3',
			'label'=>KText::_('Custom Field 3'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>9400,
		);

		$propDefs['custom_4'] = array(
			'name'=>'custom_4',
			'label'=>KText::_('Custom Field 4'),
			'type'=>'string',
			'required'=>0,
			'positionForm'=>9500,
		);

		$propDefs['custom_end'] = array(
			'name'=>'custom_end ',
			'type'=>'groupend',
			'positionForm'=>9600,
		);

		// The group's tax exemption (ConfigboxTaxExemption) - a group of its own at 9700-9800
		if (ConfigboxUpdateHelper::tableExists('#__cbx_tax_exemption')) {

			$propDefs['tax_exemption_start'] = array(
				'name'=>'tax_exemption_start',
				'type'=>'groupstart',
				'title'=>KText::_('TAX_EXEMPTIONS_TITLE', 'Tax exemptions'),
				'notes'=>KText::_('TAX_EXEMPTIONS_GROUP_NOTE', 'Customers of this group pay no tax (or no second tax) while an exemption is valid - unless they have one of their own, which comes first. Quotes, orders and invoices print the certificate number.'),
				'toggle'=>true,
				'defaultState'=>'closed',
				'positionForm'=>9700,
				// Hidden, not left out, while "Tax-exempt customers" is switched off (Settings, Legal and tax)
				'invisible'=>!ConfigboxTaxExemption::isEnabled(),
			);

			$propDefs['tax_exemptions'] = array(
				'name'=>'tax_exemptions',
				'label'=>KText::_('TAX_EXEMPTIONS_TITLE', 'Tax exemptions'),
				'hideAdminLabel'=>true,
				'type'=>'childentries',
				'viewClass'=>'ConfigboxViewAdmintaxexemptions',
				'viewFilters'=>array(
					array('filterName'=>'taxexemptions.group_id', 'filterValueKey'=>'id'),
				),
				'foreignKeyField'=>'group_id',
				'parentKeyField'=>'id',
				'copyWithParent'=>false,
				'exportWithParent'=>false,
				'positionForm'=>9750,
				'apiTitle'=>'Tax exemptions',
				'apiDescription'=>'The group\'s tax exemptions (see tax-exemption).',
			);

			$propDefs['tax_exemption_end'] = array(
				'name'=>'tax_exemption_end',
				'type'=>'groupend',
				'positionForm'=>9800,
			);
		}

		// Fields that sat outside any group get one, so every field of the form lines up with the
		// grouped ones (a loose field and a grouped field are indented differently).
		$propDefs['general_start'] = array(
			'name'=>'general_start',
			'type'=>'groupstart',
			'title'=>KText::_('General'),
			'toggle'=>true,
			'defaultState'=>'opened',
			'positionForm'=>150,
		);

		$propDefs['general_end'] = array(
			'name'=>'general_end',
			'type'=>'groupend',
			'positionForm'=>450,
		);

		return $propDefs;
	}

	/**
	 * @param int $id
	 * @param string $languageTag
	 * @return object|ConfigboxCustomerGroupData
	 * @throws Exception
	 */
	function getRecord($id, $languageTag = '') {
		return parent::getRecord($id, $languageTag);
	}

	/**
	 * @param array $filters
	 * @param array $pagination
	 * @param array $sortSpecs
	 * @param string $languageTag
	 * @param bool $countOnly
	 * @return int|ConfigboxCustomerGroupData[]
	 * @throws Exception
	 */
	function getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false) {
		return parent::getRecords($filters, $pagination, $sortSpecs, $languageTag, $countOnly);
	}

	function getRecordUsageInfo() {

		$usage = array(
			'com_configbox'=>array(
				'ConfigboxModelCustomers'=> array(
					array(
						'titleField'=>'billing_last_name',
						'fkField'=>'group_id',
						'controller'=>'admincustomers',
						'name'=>KText::_('Customer'),
						'filterField'=>'is_temporary',
						'filterValue'=>'0',
					)
				)
			)
		);

		return $usage;

	}

}
