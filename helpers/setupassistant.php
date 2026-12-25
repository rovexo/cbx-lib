<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxSetupAssistant - the step-by-step setup after the first steps (licence, languages, tax,
 * store, currencies - the adminpostinstall wizard). The owner says what the store will use, and gets
 * the steps those features need; finishing them leaves every Important and Recommended item of the
 * setup checklist (ConfigboxSetupChecks) for those features in order.
 *
 * ONE SOURCE OF TRUTH. The assistant keeps no settings of its own and checks nothing itself:
 *
 *  - a step's fields are the Settings screen's own properties (ConfigboxModelConfig, or the store
 *    information's ConfigboxModelShopData), rendered by their property types and stored through the
 *    same pipeline a Settings save runs (KenedoModel::getDataFromRequest() over a request seeded from
 *    the stored record, ConfigboxEntityApiHelper::runStorePipeline());
 *  - a step's state is the state of the checklist items that name it (ConfigboxSetupChecks::CHECKS,
 *    `step`), made one by one; the scheduled jobs step reads ConfigboxScheduledJobsHelper;
 *  - an action step runs the dashboard card's own task (createPlatformGroups, createMenuItems).
 *
 * WHAT IT REMEMBERS (system variable setup_assistant, JSON): the features chosen, the steps saved
 * or confirmed (`done`), the steps skipped, and when the owner last reached the end. Skipping does
 * not ignore the checklist item - it stays on the dashboard's card, marked "Skipped in the setup
 * assistant".
 *
 * @see docs/technical/com_configbox_setup_assistant.md
 */
class ConfigboxSetupAssistant {

	const STATE_VAR = 'setup_assistant';

	const FEATURE_SHOP = 'shop';
	const FEATURE_QUOTES = 'quotes';
	const FEATURE_PARTNERS = 'partners';
	const FEATURE_COMPANIES = 'companies';
	const FEATURE_ASSISTANT = 'assistant';
	const FEATURE_AGENTS = 'agents';
	const FEATURE_PROCUREMENT = 'procurement';
	const FEATURE_BOM = 'bom';

	/** The add-on a feature belongs to (ConfigboxLicense); a feature not listed is base. */
	const FEATURE_ADDONS = array(
		self::FEATURE_PARTNERS    => 'portal',
		self::FEATURE_ASSISTANT   => 'ai',
		self::FEATURE_AGENTS      => 'ai',
		self::FEATURE_PROCUREMENT => 'ai',
		self::FEATURE_BOM         => 'bom',
	);

	/**
	 * @param string $feature
	 * @return string The feature's add-on whose licence is missing, or ''
	 */
	public static function getUnlicensedAddon($feature) {
		$addon = isset(self::FEATURE_ADDONS[$feature]) ? self::FEATURE_ADDONS[$feature] : '';
		return ($addon !== '' && !ConfigboxLicense::has($addon)) ? $addon : '';
	}

	/** A step every store goes through, whatever it chose */
	const EVERY_STORE = '*';

	/** The features that work through Commerce (quotes, company and partner accounts, agents' quotes) */
	const COMMERCE_FEATURES = array(self::FEATURE_QUOTES, self::FEATURE_PARTNERS, self::FEATURE_COMPANIES, self::FEATURE_AGENTS);

	const STEP_DONE = 'done';
	const STEP_TODO = 'todo';
	const STEP_REVIEW = 'review';
	const STEP_SKIPPED = 'skipped';

	/** The roles a step can ask for (getRoles()) */
	const ROLE_APPROVALS = 'approvals';
	const ROLE_PRICERS = 'pricers';
	/** Who acts on the recommendations from the conversations with the AI assistant (ConfigboxRecommendationWorkflow) */
	const ROLE_RECOMMENDATIONS = 'recommendations';

	/** A role's row left as it is for now - nothing stored, the step counts as skipped */
	const CHOICE_LATER = 'later';
	/** A role's row keeps the people it names (several, or somebody who is no choice here) */
	const CHOICE_KEEP = 'keep';
	/** A kind of approval goes to the people of the first row (no row of its own) */
	const CHOICE_SAME = 'same';
	/** Recommendations: no supervisor - each group's people get theirs directly */
	const CHOICE_NONE = 'none';
	/** Recommendations: nobody for this group yet */
	const CHOICE_NOBODY = 'nobody';

	/** The guide article with a section per step (each step's "Read more" opens the help drawer at its section) */
	const HELP_ARTICLE = 'getting-started/setup-assistant-step-by-step.md';

	/** The steps' old keys => the step that asks it now (resolveKey()). */
	const KEY_ALIASES = array(
		'notifications'   => 'business',
		'groups'          => 'accounts',
		'companies'       => 'accounts',
		'approvals'       => 'roles',
		'recommendations' => 'roles',
		'accessibility'   => 'legal',
	);

	/** The version of the step set: steps whose `since` is above the version a store last went through show as New. */
	const STEPS_VERSION = '3.8.520';

	/** @var array[]|null The steps of this request (getSteps()) */
	protected static $steps = null;

	/** @var array[]|null The phases of this request (getPhases()) */
	protected static $phases = null;

	// ================================================================================================
	// Features
	// ================================================================================================

	/**
	 * @return array[] feature key => title, text (what it is, in the owner's words)
	 */
	public static function getFeatures() {
		$features = array(
			self::FEATURE_SHOP => array(
				'title' => KText::_('SETUP_ASSISTANT_FEATURE_SHOP', 'Online shop'),
				'text'  => KText::_('SETUP_ASSISTANT_FEATURE_SHOP_TEXT', 'Customers configure, put products in the cart and pay at checkout.'),
			),
			self::FEATURE_QUOTES => array(
				'title' => KText::_('SETUP_ASSISTANT_FEATURE_QUOTES', 'Quotes for business customers'),
				'text'  => KText::_('SETUP_ASSISTANT_FEATURE_QUOTES_TEXT', 'Customers ask for a quote, you send it, they accept it online.'),
			),
			self::FEATURE_PARTNERS => array(
				'title' => KText::_('SETUP_ASSISTANT_FEATURE_PARTNERS', 'Sales partners'),
				'text'  => KText::_('SETUP_ASSISTANT_FEATURE_PARTNERS_TEXT', 'Dealers and resellers raise quotes and orders for customers of their own.'),
			),
			self::FEATURE_COMPANIES => array(
				'title' => KText::_('SETUP_ASSISTANT_FEATURE_COMPANIES', 'Company accounts'),
				'text'  => KText::_('SETUP_ASSISTANT_FEATURE_COMPANIES_TEXT', 'Customers buy as a company, with colleagues, their own prices and order approvals.'),
			),
			self::FEATURE_ASSISTANT => array(
				'title' => KText::_('SETUP_ASSISTANT_FEATURE_ASSISTANT', 'AI assistant on your website'),
				'text'  => KText::_('SETUP_ASSISTANT_FEATURE_ASSISTANT_TEXT', 'A chat that helps visitors find and configure the right product.'),
			),
			self::FEATURE_AGENTS => array(
				'title' => KText::_('SETUP_ASSISTANT_FEATURE_AGENTS', 'Customers’ AI agents'),
				'text'  => KText::_('SETUP_ASSISTANT_FEATURE_AGENTS_TEXT', 'Your customers’ own AI assistants configure, ask for quotes and order for them.'),
			),
			self::FEATURE_PROCUREMENT => array(
				'title' => KText::_('SETUP_ASSISTANT_FEATURE_PROCUREMENT', 'Purchasing systems'),
				'text'  => KText::_('SETUP_ASSISTANT_FEATURE_PROCUREMENT_TEXT', 'Buyers shop from SAP Ariba, Coupa or a similar system and send purchase orders (PunchOut).'),
			),
			self::FEATURE_BOM => array(
				'title' => KText::_('SETUP_ASSISTANT_FEATURE_BOM', 'Bill of materials for production'),
				'text'  => KText::_('SETUP_ASSISTANT_FEATURE_BOM_TEXT', 'Every order gets its parts list and production sheet, handed on to your ERP.'),
			),
		);

		// Where the host has the cart and the checkout (Magento) there is nothing of ours to set up for it.
		if (ConfigboxCommerce2Settings::hostOwnsCheckout()) {
			unset($features[self::FEATURE_SHOP]);
		}

		return $features;
	}

	/**
	 * What the store uses today, read from its switches - the assistant's suggestion before the owner
	 * has chosen.
	 *
	 * @return string[]
	 */
	public static function getFeaturesInUse() {

		$features = array();

		if (ConfigboxCommerce2Settings::isEnabled()) {
			$features[] = self::FEATURE_QUOTES;
			if (ConfigboxCommerce2Partner::isEnabled()) {
				$features[] = self::FEATURE_PARTNERS;
			}
			if (ConfigboxCommerce2CustomerArea::isEnabled()) {
				$features[] = self::FEATURE_COMPANIES;
			}
		}

		$ai = ConfigboxChatAdvisorHelper::getSettings();
		if (!empty($ai['enabled']) || !empty($ai['catalogEnabled'])) {
			$features[] = self::FEATURE_ASSISTANT;
		}

		// Agents work through Commerce. Their switch is on by default, so on a fresh install (Commerce off)
		// the feature was suggested to every new store - although nothing of it works yet.
		if (ConfigboxAgentAccess::isSwitchedOn() && ConfigboxCommerce2Settings::isEnabled()) {
			$features[] = self::FEATURE_AGENTS;
		}

		return $features;
	}

	/**
	 * @return string[] What the owner chose in the assistant; [] while they have not chosen yet
	 */
	public static function getChosenFeatures() {
		$state = self::getState();
		return $state['features'];
	}

	/**
	 * @return bool Whether the owner has chosen yet
	 */
	public static function hasChosen() {
		$state = self::getState();
		return $state['chosenAt'] !== 0;
	}

	/**
	 * Turns on what the chosen features need and remembers the choice. Nothing is switched off: a
	 * feature left unticked keeps whatever it is set to (the Settings screen switches it off).
	 *
	 * Commerce goes from Off to Evaluation when a feature needs it - never to Live, and never down.
	 * The switches are the Settings screen's own fields, stored through its pipeline.
	 *
	 * @param string[] $features
	 * @return string[] The features remembered (unknown keys dropped)
	 * @throws KenedoValidationException|KenedoSystemException
	 */
	public static function chooseFeatures(array $features) {

		$features = array_values(array_intersect(array_keys(self::getFeatures()), array_map('strval', $features)));

		if (array_intersect($features, self::COMMERCE_FEATURES) && ConfigboxCommerce2Settings::isEnabled() == false) {
			ConfigboxCommerce2Settings::setMode('eval');
			KLog::log('Setup assistant: Commerce switched to evaluation for the features chosen.', 'debug');
		}

		$switches = array();

		if (in_array(self::FEATURE_PARTNERS, $features, true)) {
			$switches['partners_enabled'] = '1';
		}
		if (in_array(self::FEATURE_COMPANIES, $features, true)) {
			$switches['customers_enabled'] = '1';
		}
		if (in_array(self::FEATURE_AGENTS, $features, true)) {
			$switches['agent_enabled'] = '1';
		}
		if (in_array(self::FEATURE_ASSISTANT, $features, true)) {
			$ai = ConfigboxChatAdvisorHelper::getSettings();
			if (empty($ai['enabled']) && empty($ai['catalogEnabled'])) {
				$switches['ai_advisor_enabled'] = '1';
			}
		}

		if ($switches) {
			foreach ($switches as $key => $value) {
				KRequest::setVar($key, $value);
			}
			self::storeFields('ConfigboxModelConfig', 1, array_keys($switches));
		}

		$state = self::getState();
		$state['features'] = $features;
		$state['chosenAt'] = time();
		self::setState($state);

		return $features;
	}

	// ================================================================================================
	// Steps
	// ================================================================================================

	/**
	 * The steps, in order. Each:
	 *
	 *   type      features | fields | action | jobs | links | summary
	 *   features  the features it serves; EVERY_STORE for every store
	 *   title, intro
	 *   model, recordId, fields   (fields) the Settings properties it shows and stores
	 *   roles                     (fields) the roles it asks for (ROLE_ constants, see getRoles())
	 *   task, taskLabel           (action) the dashboard task it runs
	 *   links                     (links, and any step) label => URL of screens it points to
	 *   available                 false where the platform cannot do it (groups, menu items)
	 *   laterLabel                a required step's way on without saving (a link to the next step; the step stays open)
	 *   laterLabelRefused         the same link's label once the step refused a save on the page (the licence: "Try again later")
	 *   continueOnly              the step has nothing to save here: its one button is "Set up later" (skipLabel)
	 *
	 * Which checklist items a step sets up is declared on the check (ConfigboxSetupChecks::CHECKS).
	 *
	 * @return array[] step key => definition
	 */
	public static function getSteps() {

		if (self::$steps !== null) {
			return self::$steps;
		}

		// Seeded, so code the definitions call that asks for the phases does not come back here.
		self::$phases = self::getShippedPhases();

		$steps = array(

			'features' => array(
				'type' => 'features',
				'phase' => 'store', 'position' => 50, 'required' => true,
				'features' => array(self::EVERY_STORE),
				'title' => KText::_('SETUP_ASSISTANT_STEP_FEATURES', 'What will you use?'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_FEATURES_PURPOSE', 'Tick what your store offers. Only the steps these need follow.'),
				'introMore' => KText::_('SETUP_ASSISTANT_STEP_FEATURES_INTRO', 'Tick what your store will offer. The assistant then shows only the steps these need, and switches on what is off. Nothing you leave unticked is switched off – you can change that in the Settings any time.'),
			),

			// Legal and tax (package S): the country step for every store, then one step per group of features that is
			// on (`compliance`: shown while one of those features is on, ConfigboxComplianceRules).
			'country' => array(
				'type' => 'compliance',
				'phase' => 'legal', 'position' => 10,
				'since' => '3.8.460',
				'features' => array(self::EVERY_STORE),
				'title' => KText::_('SETUP_ASSISTANT_STEP_COUNTRY', 'Your country and the law'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_COUNTRY_PURPOSE', 'Who buys from you and where you deliver decide which legal and tax features your store needs.'),
				'introMore' => KText::_('SETUP_ASSISTANT_STEP_COUNTRY_INTRO', 'Selling online has different rules in each country. Tell us where your business is and who buys from you – the assistant then shows which legal and tax features your store needs and which can stay off.'),
				'skipLabel' => KText::_('SETUP_ASSISTANT_SET_UP_LATER', 'Set up later'),
			),

			'legal' => array(
				'type' => 'fields',
				'phase' => 'legal', 'position' => 20,
				'since' => '3.8.460',
				'features' => array(self::EVERY_STORE),
				'compliance' => array('legal_checkout', 'withdrawal'),
				'title' => KText::_('SETUP_ASSISTANT_STEP_LEGAL', 'Legal texts and withdrawal'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_LEGAL_INTRO', 'What consumers must read and accept before they order, and how they withdraw.'),
				'model' => 'ConfigboxModelConfig',
				'recordId' => 1,
				'fields' => array('made_to_spec_default', 'checkout_delivery_costs', 'withdrawal_period_days', 'withdrawal_period_start', 'withdrawal_delivery_days'),
				'columns' => 2,
				'fieldLabels' => array(
					'made_to_spec_default' => KText::_('SETUP_LEGAL_MADE_TO_SPEC', 'Are your products made to the customer’s specification?'),
					'checkout_delivery_costs' => KText::_('SETUP_LEGAL_DELIVERY_COSTS', 'Delivery costs'),
				),
				'fieldHelps' => array(
					// A new store starts with Yes (3.8.425): say what that does to the withdrawal button, and where a product says otherwise
					'made_to_spec_default' => KText::_('SETUP_LEGAL_MADE_TO_SPEC_HELP_DEFAULT', 'A new store starts with Yes: every product counts as made to the customer’s specification, so consumers cannot withdraw from its orders and get no withdrawal button for them. If customers may send some products back, choose No – or open the product and set “Made to customer specification” to No there.'),
					'checkout_delivery_costs' => '',
					// The least period by the country rules of the store's country, '' where they have no figure
					'withdrawal_period_days' => ConfigboxComplianceRules::getWithdrawalPeriodHelp(),
					// When the law starts it for goods (country rules), and what CBX counts from
					'withdrawal_period_start' => ConfigboxComplianceRules::getWithdrawalStartHelp(),
					// The store's own estimate of the way to the customer - no law sets a number (shown for goods only, view's prepareLegalTexts())
					'withdrawal_delivery_days' => ConfigboxComplianceRules::getWithdrawalDeliveryDaysHelp(),
				),
				'fieldChoices' => array(
					'checkout_delivery_costs' => array(
						'included' => array('label' => KText::_('SETUP_LEGAL_COSTS_INCLUDED', 'Included in the prices'), 'hint' => ''),
						'extra' => array('label' => KText::_('SETUP_LEGAL_COSTS_EXTRA', 'Come on top'), 'hint' => KText::_('SETUP_LEGAL_COSTS_EXTRA_HINT', 'explained in the delivery information')),
					),
					'withdrawal_period_start' => array(
						'delivery' => array('label' => KText::_('WITHDRAWAL_PERIOD_START_RECEIPT', 'When the customer receives the goods'), 'hint' => KText::_('WITHDRAWAL_PERIOD_START_RECEIPT_HINT', 'for goods')),
						'order' => array('label' => KText::_('WITHDRAWAL_PERIOD_START_PLACED', 'When the order is placed (services, digital content)'), 'hint' => ''),
					),
				),
				'part' => 'legaltexts',
				'skipLabel' => KText::_('SETUP_ASSISTANT_SET_UP_LATER', 'Set up later'),
			),

			'eutax' => array(
				'type' => 'fields',
				'phase' => 'legal', 'position' => 30,
				'since' => '3.8.406',
				'features' => array(self::EVERY_STORE),
				'compliance' => array('eu_b2b_exemption', 'oss'),
				'title' => KText::_('SETUP_ASSISTANT_STEP_EUTAX', 'Taxes in the EU'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_EUTAX_PURPOSE', 'Whose VAT applies to consumers in other EU countries, and when businesses buy without VAT.'),
				'introMore' => KText::_('SETUP_ASSISTANT_STEP_EUTAX_INTRO', 'For stores in the EU. Only the parts that are switched on are asked.'),
				'model' => 'ConfigboxModelConfig',
				'recordId' => 1,
				'fields' => array('oss_mode', 'oss_registered', 'oss_registered_since', 'oss_keep_gross', 'vat_id_unverified_policy'),
				'fieldLabels' => array(
					'oss_mode' => KText::_('SETUP_EUTAX_OSS_QUESTION', 'Are you registered for the One-Stop Shop (OSS)?'),
					'oss_registered' => KText::_('SETUP_EUTAX_OSS_QUESTION', 'Are you registered for the One-Stop Shop (OSS)?'),
				),
				'fieldHelps' => array('oss_mode' => '', 'oss_registered' => '', 'vat_id_unverified_policy' => ''),
				'fieldSwitches' => array(
					'oss_keep_gross' => array('hint' => KText::_('SETUP_EUTAX_KEEP_GROSS_HINT', 'A consumer in another EU country pays the same price with VAT as one in your country; you earn a little more or less.')),
				),
				'fieldChoices' => array(
					'oss_mode' => array(
						ConfigboxOss::MODE_REGISTERED => array('label' => KText::_('SETUP_EUTAX_OSS_YES', 'Yes'), 'hint' => KText::_('SETUP_EUTAX_OSS_YES_HINT', 'the VAT of the customer’s country applies')),
						ConfigboxOss::MODE_THRESHOLD => array('label' => KText::_('SETUP_EUTAX_OSS_NOT_YET', 'Not yet'), 'hint' => sprintf(KText::_('SETUP_EUTAX_OSS_NOT_YET_HINT', 'your own VAT until sales to consumers in other EU countries pass %s a year'), ConfigboxOss::getThresholdLabel())),
						ConfigboxOss::MODE_OFF => array('label' => KText::_('SETUP_EUTAX_OSS_OFF', 'Not set up'), 'hint' => KText::_('SETUP_EUTAX_OSS_OFF_HINT', 'the rate entered for each delivery country applies')),
					),
					'oss_registered' => array(
						'1' => array('label' => KText::_('SETUP_EUTAX_OSS_YES', 'Yes'), 'hint' => KText::_('SETUP_EUTAX_OSS_YES_HINT', 'the VAT of the customer’s country applies')),
						'0' => array('label' => KText::_('SETUP_EUTAX_OSS_NOT_YET', 'Not yet'), 'hint' => sprintf(KText::_('SETUP_EUTAX_OSS_NOT_YET_HINT', 'your own VAT until sales to consumers in other EU countries pass %s a year'), ConfigboxOss::getThresholdLabel())),
					),
					'vat_id_unverified_policy' => array(
						ConfigboxVatIdValidation::POLICY_CHARGE => array('label' => KText::_('SETUP_EUTAX_VIES_CHARGE', 'Charge VAT and mark the order'), 'hint' => KText::_('SETUP_EUTAX_VIES_CHARGE_HINT', 'Recommended. Refund the VAT once the number is confirmed.')),
						ConfigboxVatIdValidation::POLICY_ACCEPT => array('label' => KText::_('SETUP_EUTAX_VIES_ACCEPT', 'Leave VAT out and mark the order'), 'hint' => KText::_('SETUP_EUTAX_VIES_ACCEPT_HINT', 'You carry the risk if the number turns out invalid.')),
					),
				),
				// Parts drawn next to a field, only where that field is shown: the threshold under the OSS question,
				// the store's own VAT ID above what happens when VIES cannot be reached
				'partsAfter' => array('oss_registered' => 'eutax_threshold', 'oss_mode' => 'eutax_threshold'),
				'partsBefore' => array('vat_id_unverified_policy' => 'eutax_vatid'),
				'skipLabel' => KText::_('SETUP_ASSISTANT_SET_UP_LATER', 'Set up later'),
			),

			'invoices' => array(
				'type' => 'fields',
				'phase' => 'legal', 'position' => 40,
				'since' => '3.8.410',
				'features' => array(self::EVERY_STORE),
				'compliance' => array('invoices', 'einvoices'),
				'title' => KText::_('SETUP_ASSISTANT_STEP_INVOICES', 'Invoices and e-invoices'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_INVOICES_INTRO', 'When an order gets its invoice, and in which electronic format.'),
				'model' => 'ConfigboxModelConfig',
				'recordId' => 1,
				'fields' => array('commerce_invoice_mode', 'einvoice_format', 'peppol_participant_id', 'einvoice_customer_download'),
				'fieldLabels' => array(
					'commerce_invoice_mode' => KText::_('SETUP_INVOICES_WHEN', 'When does an order get its invoice?'),
					'einvoice_format' => KText::_('SETUP_INVOICES_EINVOICE', 'E-invoice'),
					'einvoice_customer_download' => KText::_('SETUP_INVOICES_DOWNLOAD', 'Customers can download the e-invoice'),
				),
				'fieldHelps' => array('commerce_invoice_mode' => ''),
				'fieldSwitches' => array(
					'einvoice_customer_download' => array('hint' => KText::_('SETUP_INVOICES_DOWNLOAD_HINT', 'Next to the invoice PDF on their order page.')),
				),
				'fieldChoices' => array(
					'commerce_invoice_mode' => array(
						'paid' => array('label' => KText::_('SETUP_INVOICES_WHEN_PAID', 'When it is paid'), 'hint' => ''),
						'manual' => array('label' => KText::_('SETUP_INVOICES_WHEN_MANUAL', 'When I make it on the order'), 'hint' => ''),
						'off' => array('label' => KText::_('SETUP_INVOICES_WHEN_NEVER', 'Never – my accounting software makes the invoices'), 'hint' => ''),
					),
				),
				// What the chosen e-invoice format needs: the Leitweg-ID note, and what is missing in Store information
				'partsAfter' => array('einvoice_format' => 'invoices_notes'),
				'skipLabel' => KText::_('SETUP_ASSISTANT_SET_UP_LATER', 'Set up later'),
			),

			'privacy' => array(
				'type' => 'fields',
				'phase' => 'legal', 'position' => 50,
				'since' => '3.8.460',
				'features' => array(self::EVERY_STORE),
				'compliance' => array('privacy_tools'),
				'title' => KText::_('SETUP_ASSISTANT_STEP_PRIVACY', 'Data protection'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_PRIVACY_PURPOSE', 'Your privacy policy, and what your store records about customers.'),
				'introMore' => KText::_('SETUP_ASSISTANT_STEP_PRIVACY_INTRO', 'Your privacy policy, and how long the record of who opened customer data is kept.'),
				'model' => 'ConfigboxModelConfig',
				'recordId' => 1,
				'fields' => array('privacy_policy_source', 'privacy_policy_url', 'consent_required', 'staff_audit_enabled', 'staff_audit_retention_days', 'ai_ask_consent', 'order_retention_years'),
				'fieldLabels' => array(
					'privacy_policy_source' => KText::_('SETUP_PRIVACY_POLICY', 'Your privacy policy'),
					'ai_ask_consent' => KText::_('SETUP_PRIVACY_AI_CONSENT', 'Ask before the AI chat'),
				),
				'fieldHelps' => array(
					'privacy_policy_source' => '',
					'staff_audit_retention_days' => KText::_('SETUP_PRIVACY_AUDIT_DAYS_HELP', '0 keeps it for good.'),
				),
				'fieldChoices' => array(
					'privacy_policy_source' => array(
						'site' => array('label' => KText::_('PRIVACY_POLICY_SOURCE_SITE', 'The site’s own privacy page'), 'hint' => ''),
						'store' => array('label' => KText::_('PRIVACY_POLICY_SOURCE_STORE_WRITTEN', 'The privacy text you write in CBX'), 'hint' => KText::_('SETUP_PRIVACY_SOURCE_STORE_HINT', 'written under Legal texts and withdrawal')),
						'url' => array('label' => KText::_('PRIVACY_POLICY_SOURCE_URL', 'An address of my own'), 'hint' => ''),
					),
				),
				// Yes/No settings as switches, each with its line under it
				'fieldSwitches' => array(
					'consent_required' => array('hint' => KText::_('SETUP_PRIVACY_CONSENT_HINT', 'Your cookie banner tells CBX when the visitor agreed.')),
					'staff_audit_enabled' => array('hint' => KText::_('SETUP_PRIVACY_AUDIT_HINT', 'Shows who in your team looked at a customer’s data.')),
					'ai_ask_consent' => array('hint' => KText::_('SETUP_PRIVACY_AI_CONSENT_HINT', 'An extra “I agree” click before the first message. Visitors always see it is an AI.')),
				),
				// Whether the private folders can be opened from the web, under the fields
				'partsAfter' => array('order_retention_years' => 'privacy_folders'),
				'skipLabel' => KText::_('SETUP_ASSISTANT_SET_UP_LATER', 'Set up later'),
			),

			'quotes' => array(
				'type' => 'fields',
				'phase' => 'selling', 'position' => 20,
				'features' => array(self::FEATURE_QUOTES, self::FEATURE_PARTNERS),
				'title' => KText::_('SETUP_ASSISTANT_STEP_QUOTES_TITLE', 'Quotes'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_QUOTES_PURPOSE', 'How requested quotes get their prices, and how long a quote holds.'),
				'introMore' => KText::_('SETUP_ASSISTANT_STEP_QUOTES_INTRO', 'Decide whether quotes show their prices at once or wait for you to price them, how long a quote is valid, and who prices the quotes that wait.'),
				'model' => 'ConfigboxModelConfig',
				'recordId' => 1,
				'fields' => array('quote_pricing_mode', 'quote_validity_days'),
				'fieldLabels' => array(
					'quote_pricing_mode' => KText::_('SETUP_QUOTES_PRICES', 'Prices of new quotes'),
					'quote_validity_days' => KText::_('SETUP_QUOTES_VALID', 'A quote is valid for'),
				),
				'fieldHelps' => array('quote_pricing_mode' => '', 'quote_validity_days' => ''),
				'fieldChoices' => array(
					'quote_pricing_mode' => array(
						'auto' => array('label' => KText::_('SETUP_QUOTES_AUTO', 'Automatic'), 'hint' => KText::_('SETUP_QUOTES_AUTO_HINT', 'the configurator’s price, ready to send')),
						'on_request' => array('label' => KText::_('SETUP_QUOTES_BY_HAND', 'By hand'), 'hint' => KText::_('SETUP_QUOTES_BY_HAND_HINT', 'somebody at your store prices each quote first')),
					),
				),
				// Who prices them is asked on "Who handles what" (roles); a line here says who it is.
				'part' => 'quotes_pricers',
			),

			// Customers and partners. The old steps groups and companies (keys still accepted) are this one now.
			'accounts' => array(
				'type' => 'fields',
				'phase' => 'people', 'position' => 10,
				'features' => array(self::FEATURE_PARTNERS, self::FEATURE_COMPANIES, self::FEATURE_AGENTS, self::FEATURE_QUOTES),
				'title' => KText::_('SETUP_STEP_ACCOUNTS_TITLE', 'Accounts and website groups'),
				'intro' => KText::_('SETUP_STEP_ACCOUNTS_PURPOSE', 'Who may open a company account, and the website groups that give each kind of account its pages.'),
				'introMore' => KText::_('SETUP_STEP_ACCOUNTS_INTRO', 'How customers get a company account, and which website group each kind of account is in.'),
				'model' => 'ConfigboxModelConfig',
				'recordId' => 1,
				// Asked only while company accounts are among the features (getStepsForStore()).
				'fields' => array('company_accounts_mode'),
				'fieldsFor' => array('company_accounts_mode' => self::FEATURE_COMPANIES),
				'fieldLabels' => array('company_accounts_mode' => KText::_('SETUP_ACCOUNTS_COMPANY_LABEL', 'Company accounts for your customers')),
				'fieldHelps' => array('company_accounts_mode' => ''),
				'fieldChoices' => array(
					'company_accounts_mode' => array(
						ConfigboxCommerce2CustomerArea::MODE_OPEN => array('label' => KText::_('SETUP_ACCOUNTS_COMPANY_OPEN', 'Open to everyone'), 'hint' => KText::_('SETUP_ACCOUNTS_COMPANY_OPEN_HINT', 'a customer sets up the company account themselves')),
						ConfigboxCommerce2CustomerArea::MODE_REQUEST => array('label' => KText::_('SETUP_ACCOUNTS_COMPANY_REQUEST', 'On request'), 'hint' => KText::_('SETUP_ACCOUNTS_COMPANY_REQUEST_HINT', 'a customer applies and you approve')),
					),
				),
				// The website groups and the accounts in none, under the fields.
				'partsEnd' => array('groups'),
			),

			'partners' => array(
				'type' => 'fields',
				'phase' => 'people', 'position' => 20,
				'features' => array(self::FEATURE_PARTNERS),
				'title' => KText::_('SETUP_ASSISTANT_STEP_PARTNERS', 'Sales partners'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_PARTNERS_PURPOSE', 'What your sales partners earn and see. Each partner can differ on its own record.'),
				'introMore' => KText::_('SETUP_ASSISTANT_STEP_PARTNERS_INTRO', 'What your sales partners earn and see. Each partner can be set differently on its own record later.'),
				'model' => 'ConfigboxModelConfig',
				'recordId' => 1,
				'fields' => array('partner_commission_percent', 'partner_customer_disclosure', 'partner_territories_enabled', 'partner_welcome_auto'),
				'columns' => 2,
				'fieldLabels' => array(
					'partner_customer_disclosure' => KText::_('SETUP_PARTNERS_DISCLOSURE_LABEL', 'Partners name their customers'),
					'partner_territories_enabled' => KText::_('SETUP_PARTNERS_TERRITORIES_LABEL', 'Sales territories'),
					'partner_welcome_auto' => KText::_('SETUP_PARTNERS_WELCOME_LABEL', 'Welcome e-mail when a company is approved'),
				),
				'fieldHelps' => array('partner_commission_percent' => '', 'partner_customer_disclosure' => ''),
				'fieldChoices' => array(
					'partner_customer_disclosure' => array(
						'required' => array('label' => KText::_('COMMERCE2_DISCLOSURE_REQUIRED', 'Must name the customer'), 'hint' => ''),
						'optional' => array('label' => KText::_('COMMERCE2_DISCLOSURE_OPTIONAL', 'May keep the customer to itself'), 'hint' => ''),
					),
				),
				'fieldSwitches' => array(
					'partner_territories_enabled' => array('hint' => KText::_('SETUP_PARTNERS_TERRITORIES_HINT', 'Each partner gets its postcodes or regions; requests go to the right one.')),
					'partner_welcome_auto' => array('hint' => KText::_('SETUP_PARTNERS_WELCOME_HINT', 'Sent by the partner’s name to the new customer.')),
				),
				// The sales partners who cannot order from the cart, with the fix, under the fields
				'partsEnd' => array('partners_fix'),
			),

			// Who handles what: the people for account requests, quote prices and what visitors ask for - the old
			// steps approvals and recommendations (keys still accepted) and the quotes step's pricers.
			'roles' => array(
				'type' => 'fields',
				'phase' => 'people', 'position' => 30,
				'since' => '3.8.520',
				'features' => array(self::FEATURE_PARTNERS, self::FEATURE_COMPANIES, self::FEATURE_AGENTS, self::FEATURE_QUOTES, self::FEATURE_ASSISTANT),
				'title' => KText::_('SETUP_STEP_ROLES', 'Who handles what'),
				'intro' => KText::_('SETUP_STEP_ROLES_PURPOSE', 'Who at your store decides requests, prices quotes and acts on what visitors ask for.'),
				'introMore' => KText::_('SETUP_STEP_ROLES_INTRO', 'Some things wait for a person at your store. Choose who is told and decides – you, somebody else, or nobody yet.'),
				'model' => 'ConfigboxModelConfig',
				'recordId' => 1,
				'fields' => array('quote_pricers_mode'),
				'fieldsFor' => array('quote_pricers_mode' => array(self::FEATURE_QUOTES, self::FEATURE_PARTNERS)),
				// Asked once: a switch in the quote pricers' row of the roles (part role_pricers_mode)
				'fieldsInPart' => array('quote_pricers_mode' => 'role_pricers_mode'),
				// Each role only for the features it serves (getStepsForStore()).
				'roles' => array(self::ROLE_APPROVALS, self::ROLE_PRICERS, self::ROLE_RECOMMENDATIONS),
				'rolesFor' => array(
					self::ROLE_APPROVALS => array(self::FEATURE_PARTNERS, self::FEATURE_COMPANIES, self::FEATURE_AGENTS, self::FEATURE_QUOTES),
					self::ROLE_PRICERS => array(self::FEATURE_QUOTES, self::FEATURE_PARTNERS),
					self::ROLE_RECOMMENDATIONS => array(self::FEATURE_ASSISTANT),
				),
			),

			// Bill of materials (the bom add-on): when the materials list goes to the shop manager and the ERP.
			'bom' => array(
				'type' => 'fields',
				'phase' => 'selling', 'position' => 40,
				'since' => '3.8.520',
				'features' => array(self::FEATURE_BOM),
				'title' => KText::_('SETUP_STEP_BOM', 'Bill of materials'),
				'intro' => KText::_('SETUP_STEP_BOM_PURPOSE', 'A parts list per order, for your production.'),
				'introMore' => KText::_('SETUP_STEP_BOM_INTRO', 'When each order’s materials list goes to you and to your ERP.'),
				'model' => 'ConfigboxModelConfig',
				'recordId' => 1,
				'fields' => array('bom_email_status', 'bom_push_status'),
			),

			'agents' => array(
				'type' => 'fields',
				'phase' => 'ai', 'position' => 20,
				'features' => array(self::FEATURE_AGENTS),
				'title' => KText::_('SETUP_ASSISTANT_STEP_AGENTS', 'Customers’ AI agents'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_AGENTS_PURPOSE', 'Whether customers’ own AI tools may configure and order for them.'),
				'introMore' => KText::_('SETUP_ASSISTANT_STEP_AGENTS_MORE', 'Who may connect an AI agent to your store, and whether the orders an agent places wait for your approval. What you set here is the rule for the whole store: a customer group, a customer’s company or sales partner, and the customer’s own record can each say something else – the most specific one decides. On request means: not until a request is approved.'),
				'model' => 'ConfigboxModelConfig',
				'recordId' => 1,
				'fields' => array('agent_access_personal', 'agent_access_company', 'agent_access_partners', 'agent_order_approval'),
				// The three kinds of account as one table (kind × Always allowed / On request / Not allowed)
				'fieldsInPart' => array('agent_access_personal' => 'agents_table', 'agent_access_company' => 'agents_table', 'agent_access_partners' => 'agents_table'),
				'fieldLabels' => array('agent_order_approval' => KText::_('SETUP_AGENTS_ORDERS_LABEL', 'Orders placed by AI agents')),
				'fieldHelps' => array('agent_order_approval' => ''),
				'fieldChoices' => array(
					'agent_order_approval' => array(
						ConfigboxAgentAccess::ORDERS_AUTO => array('label' => KText::_('SETUP_AGENTS_ORDERS_AUTO', 'Are accepted'), 'hint' => KText::_('SETUP_AGENTS_ORDERS_AUTO_HINT', 'like any other order')),
						ConfigboxAgentAccess::ORDERS_HOLD => array('label' => KText::_('SETUP_AGENTS_ORDERS_HOLD', 'Wait until you approve them'), 'hint' => KText::_('SETUP_AGENTS_ORDERS_HOLD_HINT', 'in Approvals; the agent is told')),
					),
				),
			),

			'assistant' => array(
				'type' => 'fields',
				'phase' => 'ai', 'position' => 10,
				'features' => array(self::FEATURE_ASSISTANT),
				'title' => KText::_('SETUP_ASSISTANT_FEATURE_ASSISTANT', 'AI assistant on your website'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_ASSISTANT_PURPOSE', 'A chat that helps visitors find and configure a product.'),
				'introMore' => KText::_('SETUP_ASSISTANT_STEP_ASSISTANT_INTRO', 'The assistant runs on the AI provider and model you choose, with your store’s key. Choose where it shows. Its persona, greeting and house rules are in the Settings under AI assistants.'),
				'model' => 'ConfigboxModelConfig',
				'recordId' => 1,
				// The model decides the provider; of the keys only that provider's shows (getAiKeyChoices()).
				'fields' => array_merge(array('ai_advisor_enabled', 'ai_catalog_advisor_enabled', 'ai_model'), array_keys(self::getAiKeyChoices())),
				'fieldLabels' => array(
					'ai_advisor_enabled' => KText::_('SETUP_AI_HELP_IN_CONFIGURATOR', 'Help in the configurator'),
					'ai_catalog_advisor_enabled' => KText::_('SETUP_AI_PRODUCT_FINDER', 'Product finder on product lists and product pages'),
				),
				'fieldSwitches' => array(
					'ai_advisor_enabled' => array('hint' => KText::_('SETUP_AI_HELP_IN_CONFIGURATOR_HINT', 'Visitors ask while they configure; the assistant can choose answers for them.')),
					'ai_catalog_advisor_enabled' => array('hint' => KText::_('SETUP_AI_PRODUCT_FINDER_HINT', 'Visitors describe what they need and get matching products.')),
				),
			),

			'shop' => array(
				'type' => 'links',
				'phase' => 'selling', 'position' => 10, 'required' => self::FEATURE_SHOP,
				'features' => array(self::FEATURE_SHOP),
				'title' => KText::_('SETUP_ASSISTANT_STEP_SHOP', 'Payment and shipping'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_SHOP_PURPOSE', 'How customers pay at checkout, and what delivery costs.'),
				'introMore' => KText::_('SETUP_ASSISTANT_STEP_SHOP_INTRO', 'At checkout customers choose how to pay and how the order reaches them. Set up at least one payment method; shipping methods are needed when you send goods.'),
				'links' => array(
					KText::_('SETUP_ASSISTANT_LINK_PAYMENT_METHODS', 'Payment methods') => KLink::getRoute('index.php?option=com_configbox&controller='.self::getCheckoutPaymentController(), false),
					KText::_('SETUP_ASSISTANT_LINK_SHIPPING_METHODS', 'Shipping methods') => KLink::getRoute('index.php?option=com_configbox&controller=adminshippingmethods', false),
				),
			),

			'procurement' => array(
				'type' => 'links',
				'phase' => 'selling', 'position' => 30,
				'features' => array(self::FEATURE_PROCUREMENT),
				'title' => KText::_('SETUP_ASSISTANT_STEP_PROCUREMENT', 'Purchasing systems'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_PROCUREMENT_PURPOSE', 'Let business buyers order from their own purchasing system (PunchOut).'),
				'introMore' => KText::_('SETUP_ASSISTANT_STEP_PROCUREMENT_INTRO', 'Each buying organisation gets a PunchOut account of its own, bound to its customer account – make one when a customer asks for it. Their purchase orders and the documents you send back are listed on the same screen.'),
				'links' => array(
					KText::_('SETUP_ASSISTANT_LINK_PUNCHOUT', 'PunchOut and purchase orders') => KLink::getRoute('index.php?option=com_configbox&controller=punchoutadmin', false),
				),
			),

			'menu' => array(
				'type' => 'action',
				'phase' => 'live', 'position' => 10,
				'features' => array(self::FEATURE_SHOP, self::FEATURE_QUOTES, self::FEATURE_PARTNERS, self::FEATURE_COMPANIES),
				'available' => ConfigboxSetupMenu::isAvailable(),
				'title' => KText::_('SETUP_ASSISTANT_STEP_MENU_TITLE', 'Menu items'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_MENU_PURPOSE', 'Put the pages of your store into your website’s menu.'),
				'introMore' => KText::_('SETUP_ASSISTANT_STEP_MENU_INTRO_PRODUCTS', 'Visitors reach your products, the cart, the sign-in page and the areas of your shop through the website’s menu, and your legal pages through a menu in the footer. The assistant adds what is missing, in every language of the site – a product list with your products too, where there is none.'),
				'task' => 'createMenuItems',
				'taskLabel' => KText::_('SETUP_CHECK_MENU_FIX', 'Create the missing menu items'),
			),

			'jobs' => array(
				'type' => 'jobs',
				'phase' => 'live', 'position' => 20,
				'features' => array(self::EVERY_STORE),
				'title' => KText::_('SETUP_ASSISTANT_STEP_JOBS', 'Scheduled jobs'),
				// Per platform: WordPress and Magento run the jobs with a scheduler of their own.
				'intro' => KText::_('SETUP_ASSISTANT_STEP_JOBS_PURPOSE', 'A few things must run on a schedule – your server’s scheduler starts them.'),
				'introMore' => ConfigboxScheduledJobsHelper::getSchedulerTexts()['intro'],
			),

			'summary' => array(
				'type' => 'summary',
				'phase' => 'live', 'position' => 30,
				'features' => array(self::EVERY_STORE),
				'title' => KText::_('SETUP_ASSISTANT_STEP_READY', 'Ready to sell'),
				'intro' => '',
			),

		);

		// The steps that are classes: the shipped ones (licence, business, prices, your AI helper) and a store's own
		// from its customization folder, which replace a shipped step of the same key.
		$classes = array();
		foreach (ConfigboxSetupStepRegistry::getSteps() as $key => $stepObject) {
			$steps[$key] = array_merge(array('type' => 'custom'), $stepObject->getDefinition(), array('class' => get_class($stepObject)));
			$classes[$key] = true;
		}

		$guides = self::getStepGuides();

		$news = self::getNewsLines();

		foreach ($steps as $key => &$step) {
			if (!isset($classes[$key])) {
				$step += (isset($guides[$key]) ? $guides[$key] : array());
			}
			if (!isset($step['news']) && isset($news[$key])) {
				$step['news'] = $news[$key];
			}
		}
		unset($step);

		$phases = self::getShippedPhases();

		/*
		 * A store's own steps and phases, and its changes to the shipped ones. Handlers get both arrays by reference:
		 * add a step (a definition array, like the ones above - give it a phase and a position), change one (move it,
		 * add a property of the store's own to its `fields`), or unset one. A phase is key => title, icon (a Font
		 * Awesome class), position.
		 */
		KenedoObserver::triggerEvent('onConfigboxGetSetupSteps', array(&$steps, &$phases));

		self::$phases = $phases;

		foreach ($steps as $key => &$step) {
			$step['key'] = $key;
			$step += array('type' => 'fields', 'phase' => 'store', 'position' => 1000, 'required' => false, 'since' => '', 'class' => '',
				'features' => array(self::EVERY_STORE), 'title' => $key, 'intro' => '', 'introMore' => '', 'nextLabel' => '',
				'available' => true, 'links' => array(), 'fields' => array(), 'fieldsFor' => array(), 'neededFields' => array(), 'sections' => array(),
				'roles' => array(), 'rolesFor' => array(), 'task' => '', 'taskLabel' => '', 'about' => '', 'skip' => '', 'terms' => array(), 'help' => '', 'news' => '',
				'compliance' => array(), 'part' => '', 'partsAfter' => array(), 'partsBefore' => array(), 'partsUnder' => array(), 'partsEnd' => array(), 'skipLabel' => '', 'laterLabel' => '', 'laterLabelRefused' => '', 'continueOnly' => false,
				'fieldLabels' => array(), 'fieldHelps' => array(), 'fieldWidths' => array(), 'fieldChoices' => array(), 'fieldSwitches' => array(), 'fieldsInPart' => array(), 'columns' => 1,
				'model' => 'ConfigboxModelConfig', 'recordId' => 1);
			if (!isset($phases[$step['phase']])) {
				KLog::log('Setup step "'.$key.'" names the phase "'.$step['phase'].'", which there is not - it shows under the first phase.', 'warning');
				$step['phase'] = (string) key($phases);
			}
			$stepObject = ConfigboxSetupStepRegistry::getStep($key);
			if ($stepObject && $step['class'] === get_class($stepObject) && !$stepObject->isAvailable()) {
				$step['available'] = false;
			}
		}
		unset($step);

		// In the phases' order, and by position within a phase; the order they were defined in breaks a tie.
		$phaseOrder = array_flip(array_keys($phases));
		$definedOrder = array_flip(array_keys($steps));
		uksort($steps, function ($a, $b) use ($steps, $phaseOrder, $definedOrder) {
			$byPhase = $phaseOrder[$steps[$a]['phase']] - $phaseOrder[$steps[$b]['phase']];
			if ($byPhase !== 0) {
				return $byPhase;
			}
			$byPosition = (int) $steps[$a]['position'] - (int) $steps[$b]['position'];
			return ($byPosition !== 0) ? $byPosition : ($definedOrder[$a] - $definedOrder[$b]);
		});

		self::$steps = $steps;

		return $steps;
	}

	/**
	 * Forgets the steps worked out for this request (a test that adds a customization step while it runs).
	 */
	public static function forgetSteps() {
		self::$steps = null;
		self::$phases = null;
		ConfigboxSetupStepRegistry::forget();
	}

	/**
	 * The phases the steps are grouped in, in order: key => title, icon (a Font Awesome class), position. A store
	 * adds one through onConfigboxGetSetupSteps (getSteps()).
	 *
	 * @return array[]
	 */
	public static function getPhases() {

		if (self::$phases !== null) {
			return self::$phases;
		}

		if (self::$steps === null) {
			self::getSteps();
			return self::$phases;
		}

		return self::getShippedPhases();
	}

	/**
	 * @return array[] The shipped phases
	 */
	protected static function getShippedPhases() {

		$phases = array(
			'store'   => array('title' => KText::_('SETUP_PHASE_STORE', 'Your store'), 'icon' => 'fa-store', 'position' => 10,
				'svg' => '<path d="M3 8l1.5-4.5h11L17 8"/><path d="M3 8h14v1.5a2.3 2.3 0 01-4.6 0 2.3 2.3 0 01-4.7 0A2.3 2.3 0 013 9.5z"/><path d="M4.5 11.5V17h11v-5.5"/><path d="M8.5 17v-3.5h3V17"/>'),
			'legal'   => array('title' => KText::_('SETUP_PHASE_LEGAL', 'Legal and tax'), 'icon' => 'fa-balance-scale', 'position' => 20,
				'svg' => '<path d="M10 3v14"/><path d="M6 17h8"/><path d="M4 6h12"/><path d="M4 6l-2.5 5.5a2.5 2.5 0 005 0z"/><path d="M16 6l-2.5 5.5a2.5 2.5 0 005 0z"/>'),
			'selling' => array('title' => KText::_('SETUP_PHASE_SELLING', 'Selling'), 'icon' => 'fa-shopping-cart', 'position' => 30,
				'svg' => '<path d="M2.5 3.5h2.2l1.8 9h9l1.5-6.5H5.6"/><circle cx="8" cy="16" r="1.2"/><circle cx="14.5" cy="16" r="1.2"/>'),
			'people'  => array('title' => KText::_('SETUP_PHASE_PEOPLE', 'Customers and partners'), 'icon' => 'fa-users', 'position' => 40,
				'svg' => '<circle cx="7.5" cy="7" r="2.8"/><path d="M2.5 16.5c.6-2.8 2.6-4.3 5-4.3s4.4 1.5 5 4.3"/><path d="M12.8 4.6a2.6 2.6 0 010 5"/><path d="M14.5 12.4c1.6.5 2.7 1.9 3 4.1"/>'),
			'ai'      => array('title' => KText::_('SETUP_PHASE_AI', 'AI'), 'icon' => 'fa-magic', 'position' => 50,
				'svg' => '<path d="M10 2.5l1.7 4.3 4.3 1.7-4.3 1.7L10 14.5l-1.7-4.3L4 8.5l4.3-1.7z"/><path d="M15.5 13l.7 1.8 1.8.7-1.8.7-.7 1.8-.7-1.8-1.8-.7 1.8-.7z"/>'),
			'live'    => array('title' => KText::_('SETUP_PHASE_LIVE', 'Go live'), 'icon' => 'fa-flag', 'position' => 60,
				'svg' => '<path d="M4.5 17.5V3"/><path d="M4.5 3.5h10l-2 3.5 2 3.5h-10"/>'),
		);

		return $phases;
	}

	/**
	 * A title as it reads inside a sentence: "Your business" becomes "your business", "AI assistant" and "VAT IDs"
	 * stay as they are (a first word in capitals is a name or an abbreviation).
	 *
	 * @param string $title
	 * @return string
	 */
	public static function inSentence($title) {
		$title = (string) $title;
		$first = mb_substr($title, 0, 1);
		$second = mb_substr($title, 1, 1);
		if ($first === '' || $second === '' || mb_strtoupper($second) === $second) {
			return $title;
		}
		return mb_strtolower($first).mb_substr($title, 1);
	}

	/**
	 * The progress ring of the overview and the dashboard's Store setup card: an SVG circle filled by the share done,
	 * green when the store can sell, red while something it needs for selling is open. Styled by the classes cb-ring,
	 * cb-ring--ready / cb-ring--needed, cb-ring-track, cb-ring-bar (admin.css).
	 *
	 * @param int  $done
	 * @param int  $total
	 * @param bool $readyToSell
	 * @param string $label What a screen reader says ('' = "N of M done")
	 * @return string HTML
	 */
	public static function getRingHtml($done, $total, $readyToSell, $label = '') {
		$share = $total ? (int) round(100 * $done / $total) : 0;
		if ($label === '') {
			$label = sprintf(KText::_('SETUP_HEADER_DONE', '%1$d of %2$d done'), $done, $total);
		}
		return '<svg class="cb-ring '.($readyToSell ? 'cb-ring--ready' : 'cb-ring--needed').'" viewBox="0 0 36 36" role="img" aria-label="'.hsc($label).'" data-share="'.$share.'" focusable="false">'
			.'<circle class="cb-ring-track" cx="18" cy="18" r="15.5"/>'
			.'<circle class="cb-ring-bar" cx="18" cy="18" r="15.5" pathLength="100" stroke-dasharray="'.$share.' 100" transform="rotate(-90 18 18)"/>'
			.'</svg>';
	}

	/**
	 * Whether the store's checkout takes its payments through Commerce's payment providers (#__cbx_payment_provider,
	 * ConfigboxModelPaymentProvider::getEnabledProviders()) rather than the classic payment methods
	 * (#__configbox_payment_methods): while Commerce is switched on (evaluation or live), the cart's checkout is
	 * Commerce's. The Payment and shipping step, its check (ConfigboxSetupChecks, payment-methods) and its summary
	 * work on what this says. Never where the host runs the cart and the checkout (Magento: the host's checkout takes
	 * the payments; the same test as ConfigboxComplianceRules::isOwnCheckout()). A store decides otherwise with
	 * onConfigboxSetupPaymentsThroughProviders(&$providers).
	 *
	 * @return bool
	 */
	public static function checkoutPaysThroughProviders() {
		$providers = ConfigboxCommerce2Settings::isEnabled() && !ConfigboxCommerce2Settings::hostOwnsCheckout();
		KenedoObserver::triggerEvent('onConfigboxSetupPaymentsThroughProviders', array(&$providers));
		return (bool) $providers;
	}

	/**
	 * @return string The back-office list of what the checkout offers to pay with: adminpaymentproviders while Commerce
	 *                is on, adminpaymentmethods otherwise (checkoutPaysThroughProviders())
	 */
	public static function getCheckoutPaymentController() {
		return self::checkoutPaysThroughProviders() ? 'adminpaymentproviders' : 'adminpaymentmethods';
	}

	/**
	 * How many ways to pay the checkout offers people now: the Commerce providers that are published, installed, fully
	 * set up and not for AI agents only - or the published classic payment methods.
	 *
	 * @return int
	 */
	public static function countCheckoutPaymentMethods() {
		if (self::checkoutPaysThroughProviders()) {
			return count(KenedoModel::getModel('ConfigboxModelPaymentProvider')->getEnabledProviders());
		}
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `#__configbox_payment_methods` WHERE `published` = '1'");
		return (int) $db->loadResult();
	}

	/**
	 * The ways to pay and to ship the store's checkout offers people now, by name in the admin's language - what a legal
	 * text (the terms, the delivery information) is written from. The same lists the step "Payment and shipping" shows:
	 * the Commerce providers that are offered (checkoutPaysThroughProviders()) or the published classic payment methods,
	 * and the published shipping methods. Where the platform runs the checkout (Magento), CBX does not know them.
	 *
	 * @return array{checkout: string, payment: string[], shipping: string[]} checkout: commerce | classic | platform
	 */
	public static function getCheckoutMethodNames() {

		if (ConfigboxCommerce2Settings::hostOwnsCheckout()) {
			return array('checkout' => 'platform', 'payment' => array(), 'shipping' => array());
		}

		$titles = function ($records) {
			$out = array();
			foreach ((array) $records as $record) {
				if (!empty($record->published) && trim((string) $record->title) !== '') {
					$out[] = trim((string) $record->title);
				}
			}
			return array_values(array_unique($out));
		};

		$ordering = array(array('propertyName' => 'ordering', 'direction' => 'ASC'));
		$commerce = self::checkoutPaysThroughProviders();

		return array(
			'checkout' => $commerce ? 'commerce' : 'classic',
			'payment' => $commerce
				? $titles(KenedoModel::getModel('ConfigboxModelPaymentProvider')->getEnabledProviders())
				: $titles(KenedoModel::getModel('ConfigboxModelPaymentMethods')->getRecords(array(), array(), $ordering)),
			'shipping' => $titles(KenedoModel::getModel('ConfigboxModelShippingMethods')->getRecords(array(), array(), $ordering)),
		);
	}

	/**
	 * What a done step has set, in a few words - the upgrade welcome's line under "Already set from your shop". A step
	 * that is a class says it itself (ConfigboxSetupStep::getSummary()); for the shipped steps of other types it is
	 * worked out here; '' where there is nothing short to say.
	 *
	 * @param string $key
	 * @return string
	 */
	public static function getStepSummary($key) {

		$stepObject = ConfigboxSetupStepRegistry::getStep($key);
		if ($stepObject) {
			return implode(' · ', (array) $stepObject->getSummary());
		}

		$db = KenedoPlatform::getDb();

		switch ($key) {
			case 'features':
				$features = self::getFeatures();
				$titles = array();
				foreach (self::getChosenFeatures() as $feature) {
					if (isset($features[$feature])) {
						$titles[] = $features[$feature]['title'];
					}
				}
				return implode(', ', $titles);

			case 'shop':
				$payment = self::countCheckoutPaymentMethods();
				$db->setQuery("SELECT COUNT(*) FROM `#__configbox_shipping_methods` WHERE `published` = '1'");
				$shipping = (int) $db->loadResult();
				return sprintf(($payment === 1) ? KText::_('SETUP_SUMMARY_PAYMENT_ONE', '1 payment method') : KText::_('SETUP_SUMMARY_PAYMENT', '%d payment methods'), $payment)
					.', '.sprintf(($shipping === 1) ? KText::_('SETUP_SUMMARY_SHIPPING_ONE', '1 shipping method') : KText::_('SETUP_SUMMARY_SHIPPING', '%d shipping methods'), $shipping);

			case 'menu':
				return KText::_('SETUP_SUMMARY_MENU', 'all pages are in the menu');

			case 'quotes':
				// "automatic prices, valid 30 days"
				$pricing = ((string) ConfigboxCommerce2Settings::get('quote_pricing_mode', 'auto') === 'on_request')
					? KText::_('SETUP_SUMMARY_QUOTES_BY_HAND', 'priced by hand') : KText::_('SETUP_SUMMARY_QUOTES_AUTO', 'automatic prices');
				$days = (int) ConfigboxCommerce2Settings::get('quote_validity_days', 30);
				return $pricing.', '.sprintf(($days === 1) ? KText::_('SETUP_SUMMARY_QUOTES_VALID_ONE', 'valid 1 day') : KText::_('SETUP_SUMMARY_QUOTES_VALID', 'valid %d days'), $days);

			case 'partners':
				// "14 partners, 10 % commission"
				$db->setQuery("SELECT COUNT(*) FROM `#__cbx_company` WHERE `company_type` = 'sales_partner' AND `status` = 'approved'");
				$partners = (int) $db->loadResult();
				$commission = (float) ConfigboxCommerce2Settings::get('partner_commission_percent', 0);
				$line = sprintf(($partners === 1) ? KText::_('SETUP_SUMMARY_PARTNERS_ONE', '1 partner') : KText::_('SETUP_SUMMARY_PARTNERS', '%d partners'), $partners);
				if ($commission > 0) {
					$line .= ', '.sprintf(KText::_('SETUP_SUMMARY_PARTNERS_COMMISSION', '%s %% commission'), rtrim(rtrim(number_format($commission, 2, '.', ''), '0'), '.'));
				}
				return $line;

			case 'assistant':
				// "on product pages and lists · Claude Opus 5" - where it shows and the model it runs on
				$advisor = ConfigboxChatAdvisorHelper::getSettings();
				if ($advisor['enabled'] && !empty($advisor['catalogEnabled'])) {
					$where = KText::_('SETUP_SUMMARY_ASSISTANT_BOTH', 'in the configurator and on product lists');
				}
				elseif ($advisor['enabled']) {
					$where = KText::_('SETUP_SUMMARY_ASSISTANT_CONFIGURATOR', 'in the configurator');
				}
				elseif (!empty($advisor['catalogEnabled'])) {
					$where = KText::_('SETUP_SUMMARY_ASSISTANT_LISTS', 'on product lists');
				}
				else {
					return KText::_('SETUP_SUMMARY_ASSISTANT_OFF', 'switched off');
				}
				$models = ConfigboxAiModels::getModels();
				$model = (string) $advisor['model'];
				$label = isset($models[$model]['label']) ? $models[$model]['label'] : $model;
				return $where.(($label !== '') ? ' · '.$label : '');

			case 'jobs':
				return KText::_('SETUP_SUMMARY_JOBS', 'all running');

			case 'eutax':
				$ossLines = array(
					ConfigboxOss::MODE_REGISTERED => KText::_('SETUP_SUMMARY_EUTAX_REGISTERED', 'registered for the One-Stop Shop'),
					ConfigboxOss::MODE_THRESHOLD => KText::_('SETUP_SUMMARY_EUTAX_THRESHOLD', 'not registered for the One-Stop Shop, under the threshold'),
					ConfigboxOss::MODE_OFF => KText::_('SETUP_SUMMARY_EUTAX_OFF', 'One-Stop Shop not used'),
				);
				$mode = (string) ConfigboxOss::getMode();
				return isset($ossLines[$mode]) ? $ossLines[$mode] : '';

			case 'roles':
				// Who holds each main role, by name (two at most, then "+ n")
				$shortLabels = array(
					self::ROLE_APPROVALS => KText::_('SETUP_SUMMARY_ROLES_REQUESTS', 'requests'),
					self::ROLE_PRICERS => KText::_('SETUP_SUMMARY_ROLES_PRICES', 'quote prices'),
					self::ROLE_RECOMMENDATIONS => KText::_('SETUP_SUMMARY_ROLES_WISHES', 'visitor wishes'),
				);
				$parts = array();
				foreach (self::getRoles() as $roleKey => $role) {
					foreach ($role['rows'] as $rowKey => $row) {
						if (empty($row['main'])) {
							continue;
						}
						$value = self::getRoleRowValue($roleKey, $rowKey);
						if (!$value['users']) {
							continue;
						}
						$names = array();
						foreach ($value['users'] as $userId) {
							$account = ConfigboxBackOfficeAccounts::getAccount($userId);
							$names[] = $account ? $account->name : '#'.$userId;
						}
						$shown = implode(', ', array_slice($names, 0, 2)).((count($names) > 2) ? ' +'.(count($names) - 2) : '');
						$parts[] = (isset($shortLabels[$roleKey]) ? $shortLabels[$roleKey] : $role['rowTitle']).': '.$shown;
					}
				}
				return implode(' · ', $parts);
		}

		return '';
	}

	/**
	 * What a step brings that is new, in a few words - the upgrade welcome's line under a new or open step. A step's
	 * own definition can say it (`news`); a store's step without one shows its title alone.
	 *
	 * @return string[] step key => line
	 */
	public static function getNewsLines() {
		return array(
			'aihelper' => KText::_('SETUP_NEWS_AIHELPER', 'an assistant that explains, fills in and drafts – your key from Settings › AI works'),
			'country' => KText::_('SETUP_NEWS_COUNTRY', 'which legal and tax features your store needs'),
			'legal' => KText::_('SETUP_NEWS_LEGAL_TEXTS', 'the withdrawal button and your legal texts'),
			'eutax' => KText::_('SETUP_NEWS_EUTAX', 'One-Stop Shop and VAT ID checks'),
			'invoices' => KText::_('SETUP_NEWS_INVOICES', 'e-invoices for business customers'),
			'privacy' => KText::_('SETUP_NEWS_PRIVACY', 'cookie consent, who opened customer data'),
			'roles' => KText::_('SETUP_NEWS_ROLES', 'who decides account requests and prices quotes'),
			'assistant' => KText::_('SETUP_NEWS_ASSISTANT', 'a chat that helps visitors configure'),
			'agents' => KText::_('SETUP_NEWS_AGENTS', 'what your customers’ AI agents may do'),
			'bom' => KText::_('SETUP_NEWS_BOM', 'a parts list for every order'),
			'procurement' => KText::_('SETUP_NEWS_PROCUREMENT', 'buyers who order from their purchasing system'),
		);
	}

	/**
	 * The key a step has now, for one it had before: links, MCP calls (cbx_change_setup_step) and stored states that
	 * still name an old step land on the step that asks it now.
	 *
	 * @param string $key
	 * @return string
	 */
	public static function resolveKey($key) {
		$key = (string) $key;
		return isset(self::KEY_ALIASES[$key]) ? self::KEY_ALIASES[$key] : $key;
	}

	/**
	 * What each step tells somebody new to ConfigBox before they decide anything (the step's intro says
	 * what they do there):
	 *
	 *   about   what the step is for, and what it changes for the shop and its customers
	 *   skip    what happens when it is skipped ('' where a step cannot be skipped)
	 *   terms   the words it uses that need a line of explanation (keys of getTerms())
	 *   help    the id of the step's section in the guide article HELP_ARTICLE - "Read more" opens the
	 *           help drawer there. The heading's slug: a renamed heading must be renamed here too (the
	 *           spec setup-assistant-guide checks every step's section exists).
	 *
	 * @return array[] step key => about, skip, terms, help
	 */
	public static function getStepGuides() {

		return array(

			'features' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_FEATURES', 'CBX can do a lot, and most stores need only part of it. What you tick here decides which steps follow, so you only see what your store needs. You can tick more later.'),
				'skip' => '',
				'terms' => array('commerce'),
				'help' => 'what-will-you-use',
			),

			'country' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_COUNTRY', 'Consumer law, VAT and invoicing rules depend on where your business is, who buys from you and where you deliver. From your answers the assistant lists each legal and tax feature as required, recommended or your choice, with one line why. You switch them on or off here; the same switches are under Settings › Legal and tax.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_COUNTRY', 'Nothing is switched on or off. The dashboard keeps reminding you until you come back.'),
				'terms' => array(),
				'help' => 'your-country-and-the-law',
			),

			'legal' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_LEGAL', 'Consumers in the EU have to get your terms, the withdrawal policy and the delivery costs before they order.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_LEGAL', 'The checkout still works, but a missing text is not shown, and the dashboard keeps reminding you.'),
				'terms' => array(),
				'help' => 'legal-texts-and-withdrawal',
			),

			'eutax' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_EUTAX', 'Whether EU businesses buy without VAT, and whose VAT applies to consumers in other EU countries.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_EUTAX', 'The shop keeps charging as it does now. The dashboard keeps reminding you.'),
				'terms' => array(),
				'help' => 'taxes-in-the-eu',
			),

			'invoices' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_INVOICES', 'CBX can make the invoice of every checkout order, as a PDF and as an e-invoice.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_INVOICES', 'Invoices are made as they are now. The dashboard keeps reminding you.'),
				'terms' => array(),
				'help' => 'invoices-and-e-invoices',
			),

			'privacy' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_PRIVACY', 'Where customers read how you handle their data, and how long CBX keeps the record of who in your team opened it.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_PRIVACY', 'The shop links to the privacy page it finds. The dashboard keeps reminding you.'),
				'terms' => array(),
				'help' => 'data-protection',
			),

			'accounts' => array(
				'about' => KText::_('SETUP_STEP_ACCOUNTS_ABOUT', 'With a company account, several people of one customer company buy together: shared addresses, the company’s own prices, and approvals inside the company. Your website sorts its user accounts into groups; with one group for each kind of account you can show a page or menu item to one kind only, and the shop knows who may do what.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_GROUPS', 'Everybody sees the same menu, and the people who approve or price get no menu item of their own. The shop works all the same; you can make the groups later from the dashboard.'),
				'terms' => array('company_account', 'website_group', 'access_level', 'customer_group'),
				'help' => 'customer-accounts',
			),

			'roles' => array(
				'about' => KText::_('SETUP_STEP_ROLES_ABOUT', 'A dealer who wants to become a sales partner, a customer who wants a company account, a quote that waits for its prices, what visitors of the AI assistant asked for: each waits for a person at your store. Whoever you choose is told by e-mail and decides in the back office.'),
				'skip' => KText::_('SETUP_STEP_ROLES_SKIP', 'Requests still come in, but nobody is told. They wait until somebody opens the Approvals page.'),
				'terms' => array('account_request', 'approval', 'pricer', 'recommendation', 'supervisor'),
				'help' => 'who-handles-what',
			),

			'bom' => array(
				'about' => KText::_('SETUP_STEP_BOM_ABOUT', 'Every order gets its materials list and production sheet. Choose at which order status the list is mailed to you and handed to your ERP, and whether quotes, orders and invoices print the configuration code.'),
				'skip' => KText::_('SETUP_STEP_BOM_SKIP', 'The lists are made all the same; you open them on the order.'),
				'terms' => array(),
				'help' => 'bill-of-materials',
			),

			'quotes' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_QUOTES', 'A quote is a written offer with prices that the customer can accept online. With automatic pricing the customer sees the price at once. With manual pricing the request comes to you first, you set the prices, and then the customer gets the quote.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_QUOTES', 'Quotes keep the settings shown here. If they wait for prices and nobody is chosen to price them, requests wait without anybody being told.'),
				'terms' => array('quote', 'quote_pricing', 'pricer'),
				'help' => 'quotes-and-their-prices',
			),

			'partners' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_PARTNERS', 'Sales partners – dealers, resellers, agents – sell your products to customers of their own. Here you set what they earn unless their own record says otherwise, and what they have to tell you about their customers.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_PARTNERS', 'Sales partners work with the settings shown here. You can give each partner its own commission and pricing on its record any time.'),
				'terms' => array('sales_partner', 'commission', 'territory'),
				'help' => 'sales-partners',
			),

			'agents' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_AGENTS', 'More and more buyers let an AI program work for them. Here you decide whose AI agents may configure products, ask for quotes and order in your store, and whether their orders wait for your approval.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_AGENTS', 'The settings shown here apply. Agents can only act for customers who connected them to their account.'),
				'terms' => array('ai_agent', 'approval'),
				'help' => 'customers-ai-agents',
			),

			'assistant' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_ASSISTANT', 'The AI assistant is a chat on your website. It knows your products, answers visitors’ questions and helps them find and configure the right product. It needs a key from an account with an AI provider; its use is billed to that account.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_ASSISTANT', 'Without a key the chat does not show on your website.'),
				'terms' => array('ai_assistant', 'api_key'),
				'help' => 'ai-assistant',
			),

			'shop' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_SHOP', 'Customers who order from the cart choose at checkout how to pay and how their order reaches them. They can only choose what is active here.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_SHOP', 'Without an active payment method, customers cannot finish an order at checkout.'),
				'terms' => array('payment_method', 'shipping_method'),
				'help' => 'payment-and-shipping',
			),

			'procurement' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_PROCUREMENT', 'Large companies often buy through a purchasing system. Their buyers come into your shop from that system, fill the cart, and the cart goes back to their system for approval; the purchase order that follows becomes an order here. Nothing needs setting up until the first customer asks for it.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_PROCUREMENT', 'Nothing changes – you set up each customer’s connection when they ask for it.'),
				'terms' => array('punchout'),
				'help' => 'purchasing-systems',
			),

			'menu' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_MENU', 'Pages such as the cart, the sign-in page and the customer area only appear on your website once a menu item leads to them. The assistant adds the ones your store needs, each shown only to the accounts it is for.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_MENU', 'Visitors cannot find these pages from the menu. You can add the menu items yourself in the website’s menus, or later from the dashboard.'),
				'terms' => array('menu_item', 'access_level'),
				'help' => 'menu-items-for-the-shops-pages',
			),

			'jobs' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_JOBS', 'Some work has to happen even when nobody visits the site: reading the AI assistant’s conversations, passing messages on to systems you connected, checking payments that are still open. Your web server starts this work at set times, once somebody has added the lines below to its scheduler.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_JOBS', 'The work waits until somebody starts it by hand. The dashboard shows a warning for each job that has not run.'),
				'terms' => array('scheduled_job'),
				'help' => 'scheduled-jobs',
			),

			// The end: where each step stands, and what comes next.
			'summary' => array(
				'about' => KText::_('SETUP_ASSISTANT_STEP_SUMMARY_INTRO', 'This is where each step stands. What is left also shows on the dashboard, under Store setup.'),
				'skip' => '',
				'terms' => array(),
				'help' => '',
			),

		);
	}

	/**
	 * The words the steps use that somebody new to ConfigBox may not know, one line each.
	 *
	 * @return array[] key => term, text
	 */
	public static function getTerms() {
		return array(
			'commerce' => array(
				'term' => KText::_('SETUP_TERM_COMMERCE', 'Commerce'),
				'text' => KText::_('SETUP_TERM_COMMERCE_TEXT_CART', 'CBX’s system for quotes, company and partner accounts and their orders. Once it is on, also in evaluation, the cart offers its checkout and quote request in place of the present ones; Live in the Settings makes the switch final.'),
			),
			'website_group' => array(
				'term' => KText::_('SETUP_TERM_WEBSITE_GROUP', 'Website group'),
				'text' => KText::_('SETUP_TERM_WEBSITE_GROUP_TEXT', 'A user group of your website. It decides which pages and menu items an account sees, and what it may do.'),
			),
			'access_level' => array(
				'term' => KText::_('SETUP_TERM_ACCESS_LEVEL', 'Access level'),
				'text' => KText::_('SETUP_TERM_ACCESS_LEVEL_TEXT', 'Says who a page or menu item is shown to. Each website group the assistant makes gets an access level of the same name.'),
			),
			'customer_group' => array(
				'term' => KText::_('SETUP_TERM_CUSTOMER_GROUP', 'Customer group'),
				'text' => KText::_('SETUP_TERM_CUSTOMER_GROUP_TEXT', 'CBX’s own grouping for prices: every customer is in one, and a group can get a discount, prices shown with or without tax, or no prices at all.'),
			),
			'account_request' => array(
				'term' => KText::_('SETUP_TERM_ACCOUNT_REQUEST', 'Account request'),
				'text' => KText::_('SETUP_TERM_ACCOUNT_REQUEST_TEXT', 'Somebody asks to become a sales partner, to get a company account or to use an AI agent. It waits until a person at your store says yes or no.'),
			),
			'approval' => array(
				'term' => KText::_('SETUP_TERM_APPROVAL', 'Approval'),
				'text' => KText::_('SETUP_TERM_APPROVAL_TEXT', 'A yes or no from a person before something goes ahead, given on the Approvals page in the back office or on your website.'),
			),
			'quote' => array(
				'term' => KText::_('SETUP_TERM_QUOTE', 'Quote'),
				'text' => KText::_('SETUP_TERM_QUOTE_TEXT', 'A written offer with prices and a date until which it is valid. The customer can accept it online, and it then becomes an order.'),
			),
			'quote_pricing' => array(
				'term' => KText::_('SETUP_TERM_QUOTE_PRICING', 'Automatic or manual pricing'),
				'text' => KText::_('SETUP_TERM_QUOTE_PRICING_TEXT', 'Automatic: the quote is priced at once, the same way as the cart. Manual: the request waits until a person at your store has set the prices.'),
			),
			'pricer' => array(
				'term' => KText::_('SETUP_TERM_PRICER', 'People who price quotes'),
				'text' => KText::_('SETUP_TERM_PRICER_TEXT', 'The people at your store who set the prices of quotes that wait for prices. They get an e-mail for each one.'),
			),
			'sales_partner' => array(
				'term' => KText::_('SETUP_TERM_SALES_PARTNER', 'Sales partner'),
				'text' => KText::_('SETUP_TERM_SALES_PARTNER_TEXT', 'A dealer, reseller or agent who sells your products to customers of their own, with an area of their own on your website.'),
			),
			'commission' => array(
				'term' => KText::_('SETUP_TERM_COMMISSION', 'Commission'),
				'text' => KText::_('SETUP_TERM_COMMISSION_TEXT', 'The share of a sale’s net value that the sales partner earns.'),
			),
			'territory' => array(
				'term' => KText::_('SETUP_TERM_TERRITORY', 'Sales territory'),
				'text' => KText::_('SETUP_TERM_TERRITORY_TEXT', 'The countries or regions a sales partner looks after, drawn on a map.'),
			),
			'company_account' => array(
				'term' => KText::_('SETUP_TERM_COMPANY_ACCOUNT', 'Company account'),
				'text' => KText::_('SETUP_TERM_COMPANY_ACCOUNT_TEXT', 'One account for a customer company, shared by its colleagues, with the company’s addresses, prices and approvals.'),
			),
			'ai_agent' => array(
				'term' => KText::_('SETUP_TERM_AI_AGENT', 'AI agent'),
				'text' => KText::_('SETUP_TERM_AI_AGENT_TEXT', 'An AI program a customer uses – such as ChatGPT or Claude – that can configure products, ask for quotes and order on their behalf.'),
			),
			'ai_assistant' => array(
				'term' => KText::_('SETUP_TERM_AI_ASSISTANT', 'AI assistant'),
				'text' => KText::_('SETUP_TERM_AI_ASSISTANT_TEXT', 'The chat on your website that helps visitors choose and configure. It runs on the AI provider and model you choose.'),
			),
			'api_key' => array(
				'term' => KText::_('SETUP_TERM_API_KEY', 'API key'),
				'text' => KText::_('SETUP_TERM_API_KEY_TEXT', 'A long code from your account with the AI provider, like a password. It lets the assistant work, and its use is billed to that account.'),
			),
			'recommendation' => array(
				'term' => KText::_('SETUP_TERM_RECOMMENDATION', 'Recommendation'),
				'text' => KText::_('SETUP_TERM_RECOMMENDATION_TEXT', 'Something the AI assistant’s conversations brought up that a person at your store should act on, such as product information that was missing.'),
			),
			'supervisor' => array(
				'term' => KText::_('SETUP_TERM_SUPERVISOR', 'Supervisor'),
				'text' => KText::_('SETUP_TERM_SUPERVISOR_TEXT', 'One person who gets every recommendation first and hands each to the right colleague.'),
			),
			'payment_method' => array(
				'term' => KText::_('SETUP_TERM_PAYMENT_METHOD', 'Payment method'),
				'text' => KText::_('SETUP_TERM_PAYMENT_METHOD_TEXT', 'A way to pay at checkout: bank transfer, cash on delivery, or a card and wallet payment service you have an account with.'),
			),
			'shipping_method' => array(
				'term' => KText::_('SETUP_TERM_SHIPPING_METHOD', 'Shipping method'),
				'text' => KText::_('SETUP_TERM_SHIPPING_METHOD_TEXT', 'A way an order reaches the customer – a parcel service, a freight forwarder, collection – with its price.'),
			),
			'punchout' => array(
				'term' => KText::_('SETUP_TERM_PUNCHOUT', 'PunchOut'),
				'text' => KText::_('SETUP_TERM_PUNCHOUT_TEXT', 'A buyer starts in their company’s purchasing system (SAP Ariba, Coupa …), shops in your store, and the cart goes back to that system.'),
			),
			'menu_item' => array(
				'term' => KText::_('SETUP_TERM_MENU_ITEM', 'Menu item'),
				'text' => KText::_('SETUP_TERM_MENU_ITEM_TEXT', 'An entry in your website’s menu that opens a page.'),
			),
			'scheduled_job' => array(
				'term' => KText::_('SETUP_TERM_SCHEDULED_JOB', 'Scheduled job'),
				'text' => KText::_('SETUP_TERM_SCHEDULED_JOB_TEXT', 'Work the web server starts by itself at set times. Its scheduler is often called cron; your hosting control panel usually has a page for it.'),
			),
		);
	}

	/**
	 * @param string $key
	 * @return array|null
	 */
	public static function getStep($key) {
		$steps = self::getSteps();
		$key = self::resolveKey($key);
		return isset($steps[$key]) ? $steps[$key] : null;
	}

	/**
	 * The steps this store goes through: the ones for the features chosen (only the phase "Your store" and the end
	 * while nothing is chosen), and only what the platform can do. Each step's `required` is resolved to a bool here
	 * (a feature key counts while that feature is chosen), and fields and roles meant for a feature that is not
	 * chosen are left out (fieldsFor, rolesFor).
	 *
	 * @return array[] step key => definition
	 */
	public static function getStepsForStore() {

		$chosen = array_values(array_filter(self::getChosenFeatures(), function ($feature) {
			return self::getUnlicensedAddon($feature) === '';
		}));
		$hasChosen = self::hasChosen();
		$out = array();

		$wants = function ($features) use ($chosen) {
			$features = (array) $features;
			return in_array(self::EVERY_STORE, $features, true) || (bool) array_intersect($features, $chosen);
		};

		foreach (self::getSteps() as $key => $step) {

			if (!$step['available']) {
				continue;
			}

			if ($hasChosen == false && $step['phase'] !== 'store' && $step['type'] !== 'summary') {
				continue;
			}

			if (!$wants($step['features'])) {
				continue;
			}

			if ($step['compliance'] && !self::isComplianceStepWanted($key, $step)) {
				continue;
			}

			foreach ($step['fieldsFor'] as $field => $features) {
				if (!$wants($features)) {
					$step['fields'] = array_values(array_diff($step['fields'], array($field)));
				}
			}

			foreach ($step['rolesFor'] as $role => $features) {
				if (!$wants($features)) {
					$step['roles'] = array_values(array_diff($step['roles'], array($role)));
				}
			}

			// A step whose fields and roles all went is not asked (the accounts step keeps its groups part).
			if ($step['type'] === 'fields' && !$step['fields'] && !$step['roles'] && !$step['part'] && !$step['partsEnd']) {
				continue;
			}

			if (is_string($step['required'])) {
				$step['required'] = in_array($step['required'], $chosen, true);
			}
			$step['required'] = (bool) $step['required'];

			$out[$key] = $step;
		}

		return $out;
	}

	/**
	 * @param string $key
	 * @return array|null The step as this store goes through it (getStepsForStore()), or the plain definition
	 */
	public static function getStoreStep($key) {
		$steps = self::getStepsForStore();
		$key = self::resolveKey($key);
		return isset($steps[$key]) ? $steps[$key] : self::getStep($key);
	}

	/**
	 * A step of a group of legal and tax features shows while one of them is on (the country step decides that);
	 * the EU tax step only for a store in the EU. Built-in features (no switch) are always on.
	 *
	 * @param string $key
	 * @param array  $step
	 * @return bool
	 */
	protected static function isComplianceStepWanted($key, array $step) {

		if ($key === 'eutax' && !ConfigboxComplianceRules::isEuCountry(ConfigboxComplianceRules::getStoreCountryIso())) {
			return false;
		}

		foreach ($step['compliance'] as $feature) {
			$definition = ConfigboxComplianceRules::getFeature($feature);
			if (!$definition) {
				continue;
			}
			if ($definition['setting'] !== '' && !ConfigboxComplianceRules::isSwitchable($feature)) {
				continue;
			}
			if (ConfigboxComplianceRules::isFeatureOn($feature)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The country step: stores the country (Store information), "Who buys from you?", "Where do you deliver?" and the
	 * switches. The disclaimer must be ticked once per store (who and when is logged); "Set up later" (skipStep)
	 * needs no tick.
	 *
	 * @param int      $countryId
	 * @param string   $buyers   consumers | businesses | both
	 * @param string[] $areas    home, region, world
	 * @param array    $switches setting => 0|1, only the legal and tax switches are taken
	 * @param bool     $ticked   the disclaimer's tick
	 * @throws KenedoValidationException|KenedoSystemException
	 */
	public static function storeCompliance($countryId, $buyers, array $areas, array $switches, $ticked) {

		$confirmedBefore = (ConfigboxComplianceRules::getDisclaimerConfirmation() !== null);

		if (!$confirmedBefore && !$ticked) {
			throw new KenedoValidationException(KText::_('SETUP_ASSISTANT_COUNTRY_TICK_NEEDED_SAVE', 'Please tick this to save the step – or choose “Set up later”.'), array(array(
				'field' => 'compliance_disclaimer',
				'message' => KText::_('SETUP_ASSISTANT_COUNTRY_TICK_NEEDED_SAVE', 'Please tick this to save the step – or choose “Set up later”.'),
			)));
		}

		if ((int) $countryId === 0) {
			// Said with the field's name (not its form name) and where the country is set: "Your business", or Store
			// information where the platform has no such step (Magento)
			$steps = self::getStepsForStore();
			$place = isset($steps['business']) ? KText::_('SETUP_STEP_BUSINESS', 'Your business') : KText::_('Store Information');
			$message = sprintf(KText::_('SETUP_ASSISTANT_COUNTRY_NEEDED_IN', 'Set the country of your business in “%s” first.'), $place);
			throw new KenedoValidationException($message, array(array(
				'field' => 'country_id',
				'label' => KText::_('SETUP_ASSISTANT_COUNTRY_LABEL', 'Country of your business'),
				'message' => $message,
			)));
		}

		KRequest::setVar('country_id', (int) $countryId);
		self::storeFields('ConfigboxModelShopData', 1, array('country_id'));
		ConfigboxComplianceRules::forget();

		$buyers = in_array($buyers, array(ConfigboxComplianceRules::BUYERS_CONSUMERS, ConfigboxComplianceRules::BUYERS_BUSINESSES), true) ? $buyers : ConfigboxComplianceRules::BUYERS_BOTH;
		$areas = ConfigboxComplianceRules::cleanDeliveryAreas($areas);
		$fields = array('buyer_types', 'delivery_areas');
		KRequest::setVar('buyer_types', $buyers);
		KRequest::setVar('delivery_areas', implode(',', $areas));

		$allowed = array();
		$euOnly = array();
		foreach (ConfigboxComplianceRules::getFeatures() as $feature) {
			if ($feature['setting'] !== '') {
				$allowed[$feature['setting']] = true;
				if (!empty($feature['euOnly'])) {
					$euOnly[$feature['setting']] = true;
				}
			}
		}
		$available = array_flip(ConfigboxComplianceRules::getAvailableSettings());
		$outsideEu = !ConfigboxComplianceRules::isEuCountry(ConfigboxCountryHelper::getCountry2Code((int) $countryId));

		// buyer_types and delivery_areas are 'invisible' on the Settings form - this step draws them
		$drawnHere = array('buyer_types', 'delivery_areas');

		foreach ($switches as $setting => $value) {
			$setting = (string) $setting;
			if (isset($allowed[$setting]) && isset($available[$setting])) {
				$on = ((string) $value === '1');
				KRequest::setVar($setting, $on ? 1 : 0);
				$fields[] = $setting;
				// An EU-only feature of a store outside the EU is not switchable there, so the Settings form makes it
				// invisible (ConfigboxModelConfig) and storeFields() would keep its stored value. The step said saving
				// switches it off (prepareCompliance(), switchOff): switching off is the one change taken for it.
				if (!$on && $outsideEu && isset($euOnly[$setting])) {
					$drawnHere[] = $setting;
				}
			}
		}

		self::storeFields('ConfigboxModelConfig', 1, $fields, $drawnHere);

		if (!$confirmedBefore) {
			ConfigboxComplianceRules::log(ConfigboxComplianceRules::ACTION_DISCLAIMER, '', ConfigboxComplianceRules::getDisclaimer('tick'));
		}

		$iso = ConfigboxCountryHelper::getCountry2Code((int) $countryId);
		ConfigboxComplianceRules::log(ConfigboxComplianceRules::ACTION_PROFILE, '', json_encode(array('country' => $iso, 'buyers' => $buyers, 'areas' => $areas)));
	}

	/**
	 * Where one step stands, live.
	 *
	 * @param string $key
	 * @return array state (done | todo | review | skipped), items (what is still missing: key, level, title, problem,
	 *               problemItems, fixLink, fixLabel, fixTask, field, toThisStep - its fix is this very step), jobs (jobs step: the needed jobs with their state
	 *               and cron line), fromShop (done from the shop's data, not saved in the assistant), isNew (came
	 *               with a version after the one the store last went through), required, badge, badgeType
	 */
	public static function getStepState($key) {

		$key = self::resolveKey($key);
		$step = self::getStoreStep($key);
		$state = self::getState();
		$out = array('state' => self::STEP_DONE, 'items' => array(), 'jobs' => array(), 'fromShop' => false, 'isNew' => false, 'required' => false);

		if ($step === null) {
			return self::withBadge($out);
		}

		$out['required'] = (bool) $step['required'];
		$skipped = in_array($key, $state['skipped'], true);
		$saved = in_array($key, $state['done'], true);

		if ($step['type'] === 'features') {
			$out['state'] = self::hasChosen() ? self::STEP_DONE : self::STEP_REVIEW;
			return self::withBadge(self::withNew($out, $step, $state));
		}

		if ($step['type'] === 'summary') {
			$out['state'] = ($state['finishedAt'] !== 0) ? self::STEP_DONE : self::STEP_REVIEW;
			return self::withBadge($out);
		}

		// A step of its own class says itself whether the shop's data answer it, and what is missing.
		$stepObject = ($step['class'] !== '') ? ConfigboxSetupStepRegistry::getStep($key) : null;
		$fromData = null;

		if ($stepObject) {
			$fromData = $stepObject->isDoneFromData();
			foreach ($stepObject->getMissing() as $index => $missing) {
				$out['items'][] = array(
					'key' => $key.'-'.$index,
					'level' => ConfigboxSetupChecks::LEVEL_IMPORTANT,
					'title' => (string) $missing['title'],
					'problem' => isset($missing['problem']) ? (string) $missing['problem'] : '',
					'problemItems' => array(),
					'fixLink' => '',
					'fixLabel' => '',
					'fixTask' => '',
					'field' => isset($missing['field']) ? (string) $missing['field'] : '',
					'legalText' => isset($missing['legalText']) ? (string) $missing['legalText'] : '',
				);
			}
		}

		$checkKeys = ConfigboxSetupChecks::getKeysOfStep($key);
		// A reminder whose fix is this very step ("Continue in the setup assistant") says nothing on the step itself.
		// Compared with the route, not by a piece of the address: Magento's admin addresses do not carry the query.
		$ownUrl = KLink::getRoute('index.php?option=com_configbox&controller=adminsetupassistant&step='.urlencode($key), false);

		foreach ($checkKeys as $checkKey) {
			$item = ConfigboxSetupChecks::runCheck($checkKey);
			if ($item) {
				$out['items'][] = array(
					'key' => $item->key,
					'level' => $item->level,
					'title' => $item->title,
					'problem' => $item->problem,
					'problemItems' => array_values($item->problemItems),
					'fixLink' => $item->fixLink,
					'fixLabel' => $item->fixLabel,
					'fixTask' => $item->fixTask,
					'field' => isset(ConfigboxSetupChecks::CHECKS[$checkKey]['field']) ? (string) ConfigboxSetupChecks::CHECKS[$checkKey]['field'] : '',
					'legalText' => isset($item->legalText) ? (string) $item->legalText : '',
					'toThisStep' => ($item->fixLink !== '' && $item->fixLink === $ownUrl),
				);
			}
		}

		$open = (count($out['items']) > 0);
		// A check that only warns about the host (decidesStep false) does not make the step done when it passes.
		$isChecked = ($fromData !== null) || (count(array_filter($checkKeys, function ($checkKey) {
			return !isset(ConfigboxSetupChecks::CHECKS[$checkKey]['decidesStep']) || ConfigboxSetupChecks::CHECKS[$checkKey]['decidesStep'] !== false;
		})) > 0);

		// The jobs step is checked by the jobs' own records; nothing to schedule is nothing to do.
		if ($step['type'] === 'jobs') {
			$isChecked = true;
			$out['jobs'] = self::getJobs();
			foreach ($out['jobs'] as $job) {
				if ($job['warning']) {
					$open = true;
				}
			}
		}

		if ($fromData === false && !$open) {
			// The class says not yet, and names nothing: it waits to be saved.
			$out['state'] = $skipped ? self::STEP_SKIPPED : self::STEP_REVIEW;
		}
		elseif ($open) {
			// Something missing: "1 thing missing" - except on a step of its own class nobody has saved yet, which is
			// simply open (or Required) until it is.
			$untouched = ($stepObject && !$saved);
			$out['state'] = $skipped ? self::STEP_SKIPPED : ($untouched ? self::STEP_REVIEW : self::STEP_TODO);
		}
		elseif (!$isChecked) {
			// Nothing checks this step: it is done once the owner saved or confirmed it. The country step also once its
			// answers were confirmed with the disclaimer's tick (logged - also when it was saved on another way in).
			$done = $saved || ($step['type'] === 'compliance' && ConfigboxComplianceRules::getDisclaimerConfirmation() !== null);
			$out['state'] = $done ? self::STEP_DONE : ($skipped ? self::STEP_SKIPPED : self::STEP_REVIEW);
		}

		// Done without having been saved here: the shop had it before (an upgrade, the Settings).
		if ($out['state'] === self::STEP_DONE && !$saved) {
			$out['fromShop'] = true;
		}

		return self::withBadge(self::withNew($out, $step, $state));
	}

	/**
	 * @param array $out   getStepState()'s answer so far
	 * @param array $step
	 * @param array $state getState()
	 * @return array With isNew
	 */
	protected static function withNew(array $out, array $step, array $state) {
		$out['isNew'] = ($out['state'] !== self::STEP_DONE && $step['since'] !== '' && $state['seenVersion'] !== ''
			&& version_compare($step['since'], $state['seenVersion'], '>'));
		return $out;
	}

	/**
	 * Adds what the step's badge says (badge) and how it looks (badgeType: done, todo, skipped, new, required, open).
	 *
	 * @param array $out getStepState()'s answer
	 * @return array
	 */
	protected static function withBadge(array $out) {

		switch ($out['state']) {
			case self::STEP_DONE:
				$out['badgeType'] = 'done';
				$out['badge'] = $out['fromShop'] ? KText::_('SETUP_STATE_DONE_FROM_SHOP', 'Done · from your shop') : KText::_('SETUP_ASSISTANT_STATE_DONE', 'Done');
				break;
			case self::STEP_SKIPPED:
				$out['badgeType'] = 'skipped';
				$out['badge'] = KText::_('SETUP_ASSISTANT_SET_UP_LATER', 'Set up later');
				break;
			case self::STEP_TODO:
				$count = max(1, count($out['items']) + count(array_filter($out['jobs'], function ($job) { return !empty($job['warning']); })));
				$out['badgeType'] = 'todo';
				$out['badge'] = ($count === 1) ? KText::_('SETUP_STATE_ONE_MISSING', '1 thing missing') : sprintf(KText::_('SETUP_STATE_N_MISSING', '%d things missing'), $count);
				// One thing with a short name ("Legal texts"): the badge names it - "Legal texts missing"
				if ($count === 1 && count($out['items']) === 1) {
					$name = trim(strip_tags((string) reset($out['items'])['title']));
					if ($name !== '' && mb_strlen($name) <= 24 && !preg_match('/\d/', $name)) {
						$out['badge'] = sprintf(KText::_('SETUP_STATE_NAMED_MISSING', '%s missing'), $name);
					}
				}
				break;
			default:
				if ($out['isNew']) {
					$out['badgeType'] = 'new';
					$out['badge'] = KText::_('SETUP_STATE_NEW', 'New');
				}
				elseif ($out['required']) {
					$out['badgeType'] = 'required';
					$out['badge'] = KText::_('SETUP_STATE_REQUIRED', 'Required');
				}
				else {
					$out['badgeType'] = 'open';
					$out['badge'] = KText::_('SETUP_STATE_OPEN', 'Open');
				}
		}

		return $out;
	}

	/**
	 * @param string $state One of the STEP_ constants
	 * @return string What the progress list and the step say about it
	 */
	public static function getStateLabel($state) {
		switch ($state) {
			case self::STEP_DONE:    return KText::_('SETUP_ASSISTANT_STATE_DONE', 'Done');
			case self::STEP_TODO:    return KText::_('SETUP_ASSISTANT_STATE_TODO', 'Needs you');
			case self::STEP_SKIPPED: return KText::_('SETUP_ASSISTANT_SET_UP_LATER', 'Set up later');
		}
		return KText::_('SETUP_STATE_OPEN', 'Open');
	}

	/**
	 * Where the whole setup stands, for the assistant's header, the end screen and the dashboard's Store setup card.
	 *
	 * requiredLeft holds what selling needs: the required steps not done, and any other step that misses something the
	 * checkout needs before it may sell (getSellingItems() - the legal texts). Everything that reads "needed for selling"
	 * (readyToSell, the header, the end screen, the dashboard card) reads this one list.
	 *
	 * @return array total, done, requiredLeft (keys), readyToSell, open (optional keys left), phases (key => total,
	 *               done, steps: key => state), states (key => getStepState())
	 */
	public static function getProgress() {

		$steps = self::getStepsForStore();
		$out = array('total' => 0, 'done' => 0, 'requiredLeft' => array(), 'open' => array(), 'readyToSell' => false, 'phases' => array(), 'states' => array());

		foreach (self::getPhases() as $phaseKey => $phase) {
			$out['phases'][$phaseKey] = array('total' => 0, 'done' => 0, 'steps' => array());
		}

		foreach ($steps as $key => $step) {
			if ($step['type'] === 'summary') {
				continue;
			}
			$state = self::getStepState($key);
			$out['states'][$key] = $state;
			$out['total']++;
			$out['phases'][$step['phase']]['total']++;
			$out['phases'][$step['phase']]['steps'][$key] = $state['state'];
			if ($state['state'] === self::STEP_DONE) {
				$out['done']++;
				$out['phases'][$step['phase']]['done']++;
			}
			elseif ($step['required'] || self::getSellingItems($state['items'])) {
				$out['requiredLeft'][] = $key;
			}
			else {
				$out['open'][] = $key;
			}
		}

		$out['readyToSell'] = (self::hasChosen() && !$out['requiredLeft']);

		return $out;
	}

	/**
	 * Of a step's missing things (getStepState() items), those that keep the store from selling although the step itself
	 * is not required: the legal texts the checkout needs. ConfigboxSetupChecks::checkLegalTexts() names them only while
	 * the legal checkout is on (the country rules and switches decide) and the terms, the delivery information or the
	 * withdrawal policy is not written or still has places to fill in (ConfigboxSetupLegalTexts::getGapCount()); and no
	 * privacy policy at all while the legal checkout is on. Where there is no legal step (Magento: the checkout is the
	 * host's), there are no such items. A store adds or removes kinds with onConfigboxSetupSellingItems.
	 *
	 * @param array[] $items
	 * @return array[] The items among them that block selling
	 */
	public static function getSellingItems(array $items) {
		$legalCheckout = null;
		$out = array();
		foreach ($items as $item) {
			$blocks = false;
			if ($item['key'] === 'legal-texts') {
				$blocks = true;
			}
			elseif ($item['key'] === 'privacy-page' && $item['level'] === ConfigboxSetupChecks::LEVEL_IMPORTANT) {
				if ($legalCheckout === null) {
					$legalCheckout = ConfigboxComplianceRules::isFeatureOn('legal_checkout');
				}
				$blocks = $legalCheckout;
			}
			if ($blocks) {
				$out[] = $item;
			}
		}
		KenedoObserver::triggerEvent('onConfigboxSetupSellingItems', array($items, &$out));
		return $out;
	}

	// ================================================================================================
	// Scheduled jobs
	// ================================================================================================

	/**
	 * The jobs this store needs, with what to put into the server's scheduler for each.
	 *
	 * @return array[] key, name, state, warning, text, line ('' where the platform's own scheduler runs it)
	 */
	public static function getJobs() {

		$out = array();

		foreach (array_keys(ConfigboxScheduledJobsHelper::getJobs()) as $jobKey) {

			if (ConfigboxScheduledJobsHelper::isNeeded($jobKey) == false) {
				continue;
			}

			$job = ConfigboxScheduledJobsHelper::getJob($jobKey);

			// Covered by another job's run (the vendor relay runs at the end of the review): no line of its own.
			if (!empty($job['coveredBy'])) {
				continue;
			}

			$status = ConfigboxScheduledJobsHelper::getStatus($jobKey);
			$texts = ConfigboxScheduledJobsHelper::getJobTexts($jobKey);

			$out[] = array(
				'key' => $jobKey,
				'name' => $texts['name'],
				'state' => $status['state'],
				'warning' => (bool) $status['warning'],
				'text' => $status['text'],
				'line' => self::getCronLine($jobKey),
			);
		}

		return $out;
	}

	/**
	 * The line for the server's scheduler (cron) that runs a job on THIS site, in the form the guide
	 * gives (docs/admin-guide/getting-started/schedule-the-recurring-scripts.md).
	 *
	 * @param string $jobKey
	 * @return string
	 */
	public static function getCronLine($jobKey) {

		$job = ConfigboxScheduledJobsHelper::getJob($jobKey);

		if ($job === null) {
			return '';
		}

		// The guide's schedules: a minute past the hour that is not the hour itself, for the hourly jobs.
		$minutes = array(ConfigboxScheduledJobsHelper::JOB_CHAT_ANALYSIS => 7, ConfigboxScheduledJobsHelper::JOB_MATERIALS_SYNC => 23, ConfigboxScheduledJobsHelper::JOB_CONFIGURATION_LINKS_PRUNE => 53);

		if ((int) $job['interval'] <= 60) {
			$schedule = '* * * * *';
		}
		elseif ((int) $job['interval'] < 3600) {
			$schedule = '*/'.max(1, (int) round($job['interval'] / 60)).' * * * *';
		}
		else {
			$schedule = (isset($minutes[$jobKey]) ? $minutes[$jobKey] : 5).' * * * *';
		}

		$root = rtrim((string) KenedoPlatform::p()->getRootDirectory(), '/');
		$command = (string) $job['command'];

		switch (KenedoPlatform::getName()) {

			case 'wordpress':
				$line = 'cd '.$root.' && wp configbox '.str_replace(':', '-', $command);
				break;

			case 'magento2':
				$line = 'php '.$root.'/bin/magento configbox:'.$command;
				break;

			default:
				$line = 'php '.$root.'/cli/joomla.php configbox:'.$command;
				break;
		}

		return str_pad($schedule, 13).$line.' >/dev/null 2>&1';
	}

	/**
	 * A scheduler line as people read it (the jobs step): when it runs, in words, and the command with the site's
	 * folder shortened to "…". The line to copy stays getCronLine()'s, whole.
	 *
	 * @param string $jobKey
	 * @return array{when: string, command: string} Both '' for an unknown job
	 */
	public static function getCronLineForReading($jobKey) {

		$job = ConfigboxScheduledJobsHelper::getJob($jobKey);
		$line = self::getCronLine($jobKey);
		if ($job === null || $line === '') {
			return array('when' => '', 'command' => '');
		}

		$interval = (int) $job['interval'];
		if ($interval <= 60) {
			$when = KText::_('SETUP_JOBS_EVERY_MINUTE', 'every minute');
		}
		elseif ($interval < 3600) {
			$when = sprintf(KText::_('SETUP_JOBS_EVERY_MINUTES', 'every %d minutes'), max(1, (int) round($interval / 60)));
		}
		else {
			$minute = (int) strtok($line, ' ');
			$when = sprintf(KText::_('SETUP_JOBS_EVERY_HOUR_AT', 'every hour, %d minutes past'), $minute);
		}

		// The command alone: no schedule in front, no output redirect behind, the site's folder as "…"
		$command = trim(substr($line, 13));
		$command = preg_replace('/\s*>\/dev\/null 2>&1$/', '', $command);
		$root = rtrim((string) KenedoPlatform::p()->getRootDirectory(), '/');
		if ($root !== '') {
			$command = str_replace($root, '…', $command);
		}

		return array('when' => $when, 'command' => $command);
	}

	// ================================================================================================
	// Roles - who decides requests, who prices quotes
	// ================================================================================================
	//
	// The owner chooses from the site's accounts - themselves first; "Somebody else" searches every
	// account (the remote picker, ConfigboxApprovalRecipients::searchAccounts()). The chosen account is
	// named in the role's list (Settings › Approvals, People who price quotes): being listed lets it
	// decide or price, and puts it into the role's website group (setConfig() / setAccountIds()), which
	// only shows it the menu item. "Decide later" stores nothing and leaves the step skipped, so its
	// checklist item stays on the dashboard.

	/**
	 * @return array[] role => title, groupRole (ConfigboxSetupGroups role whose group carries the
	 *                 permission), rows (row key => label, main: the row every store answers)
	 */
	public static function getRoles() {

		$approvalRows = array(
			ConfigboxApprovalRecipients::DEFAULT_ROW => array('label' => KText::_('SETUP_ROLE_APPROVALS_DEFAULT', 'Every kind of request'), 'main' => true),
		);

		foreach (ConfigboxApprovals::getStoreTypes() as $type) {
			$definition = ConfigboxApprovals::getType($type);
			if ($type === ConfigboxApprovals::TYPE_PRICE_RELEASE || !$definition || empty($definition['inUse'])) {
				continue;
			}
			$approvalRows[$type] = array('label' => (string) $definition['labelPlural'], 'main' => false);
		}

		// The supervisor first, then one row per group of recommendations (not the software vendor's -
		// they go to the vendor relay).
		$recommendationRows = array(
			'supervisor' => array('label' => KText::_('SETUP_ROLE_RECOMMENDATIONS_SUPERVISOR', 'Supervisor'), 'main' => true),
		);
		$audienceLabels = ConfigboxRecommendationWorkflow::getAudienceLabels();
		foreach (ConfigboxRecommendationWorkflow::AUDIENCES as $audience) {
			$recommendationRows[$audience] = array('label' => isset($audienceLabels[$audience]) ? $audienceLabels[$audience] : $audience, 'main' => false);
		}

		return array(
			self::ROLE_APPROVALS => array(
				'title' => KText::_('SETUP_ROLE_APPROVALS', 'Who decides account requests'),
				'rowTitle' => KText::_('SETUP_ROLE_APPROVALS_ROW', 'Account requests'),
				'description' => KText::_('SETUP_ROLE_APPROVALS_DESC', 'Sales partner and company accounts, AI agent use, held agent orders. They are told by e-mail and decide on the Approvals page.'),
				'question' => KText::_('SETUP_ROLE_APPROVALS_QUESTION', 'Who decides account requests?'),
				'groupRole' => 'store_approvers',
				'rows' => $approvalRows,
			),
			self::ROLE_PRICERS => array(
				'title' => KText::_('SETUP_ROLE_PRICERS', 'Who prices quotes that wait for prices'),
				'rowTitle' => KText::_('SETUP_ROLE_PRICERS_ROW', 'Prices for quotes that wait for prices'),
				'description' => KText::_('SETUP_ROLE_PRICERS_DESC', 'Only when quotes are priced by hand, or a partner’s manager is away.'),
				'question' => KText::_('SETUP_ROLE_PRICERS_QUESTION', 'Who prices quotes that wait for prices?'),
				'groupRole' => 'pricers',
				'rows' => array(
					'default' => array('label' => KText::_('SETUP_ROLE_PRICERS_DEFAULT', 'Quotes that wait for prices'), 'main' => true),
				),
			),
			self::ROLE_RECOMMENDATIONS => array(
				'title' => KText::_('SETUP_ASSISTANT_STEP_RECOMMENDATIONS', 'Who acts on what visitors ask for'),
				'rowTitle' => KText::_('SETUP_ROLE_RECOMMENDATIONS_ROW', 'What visitors ask for in the AI chat'),
				'description' => KText::_('SETUP_ROLE_RECOMMENDATIONS_DESC', 'The chat turns visitor wishes into recommendations. A supervisor gets them all first, or each group gets theirs.'),
				'question' => KText::_('SETUP_ROLE_RECOMMENDATIONS_QUESTION', 'Who gets what visitors ask for first?'),
				// No website group: being named is what lets an account see its recommendations.
				'groupRole' => '',
				'rows' => $recommendationRows,
			),
		);
	}

	/**
	 * @param string     $role
	 * @param int|string $platformUserId
	 * @return bool Whether the account holds the role's permission
	 */
	public static function holdsRole($role, $platformUserId) {
		if ($role === self::ROLE_PRICERS) {
			return (bool) ConfigboxQuotePricing::mayPrice($platformUserId);
		}
		if ($role === self::ROLE_RECOMMENDATIONS) {
			return (bool) ConfigboxRecommendationWorkflow::maySeeList($platformUserId);
		}
		return (bool) ConfigboxApprovals::mayDecideStore($platformUserId);
	}

	/**
	 * @param string     $role
	 * @param int|string $userId
	 * @return object|null The account: of the back office for the recommendations, else of the website
	 */
	protected static function getRoleAccount($role, $userId) {
		return ($role === self::ROLE_RECOMMENDATIONS) ? ConfigboxBackOfficeAccounts::getAccount($userId) : ConfigboxApprovalRecipients::getAccount($userId);
	}

	/**
	 * Why the assistant cannot give the role to an account that does not hold it yet - '' when it can.
	 *
	 * @param string $role
	 * @return string
	 */
	public static function whyRoleCannotBeGiven($role) {

		$roles = self::getRoles();
		$groupRole = $roles[$role]['groupRole'];
		$platform = KenedoPlatform::p();

		// A role without a website group puts nobody anywhere - there is nothing that could stop it.
		if ($groupRole === '') {
			return '';
		}

		if (ConfigboxSetupGroups::isAvailable() == false) {
			return KText::_('SETUP_ROLE_NO_GROUPS', 'this website has no groups CBX can set up');
		}

		if (!ConfigboxSetupGroups::getGroupId($groupRole)) {
			return sprintf(KText::_('SETUP_ROLE_GROUP_MISSING', 'the website group “%s” is not there yet – the step about website groups makes it'), ConfigboxSetupGroups::getTitle($groupRole));
		}

		if ($platform->userCanEditPlatformUsers() == false) {
			return KText::_('SETUP_ROLE_NOT_ALLOWED', 'you may not change the groups of the website’s users');
		}

		return '';
	}

	/**
	 * The accounts the step offers before anything is typed: the signed-in person (first, marked),
	 * those named or holding the role's permission already, and every account of the back office and of
	 * the store's own groups. "Somebody else" searches every account of the site on top.
	 *
	 * @param string $role
	 * @return object[] id => id, name, email, isYou, holdsRole
	 */
	public static function getRoleCandidates($role) {

		$platform = KenedoPlatform::p();
		$ids = array();

		if ($role === self::ROLE_RECOMMENDATIONS) {
			// Whoever is named for the recommendations already: the supervisor and each group's people.
			if (ConfigboxRecommendationWorkflow::getSupervisorId()) {
				$ids[] = ConfigboxRecommendationWorkflow::getSupervisorId();
			}
			foreach (ConfigboxRecommendationWorkflow::getRecipientConfig() as $entry) {
				$ids = array_merge($ids, $entry['users']);
			}
		}
		else {
			$holders = ($role === self::ROLE_PRICERS) ? ConfigboxQuotePricing::getPricerAccounts() : ConfigboxApprovalRecipients::getDeciderAccounts();
			foreach ($holders as $holder) {
				$ids[] = ((object) $holder)->id;
			}

			// Whoever the role's list names already (any account - picked by search before).
			$ids = array_merge($ids, ($role === self::ROLE_PRICERS) ? ConfigboxQuotePricing::getAccountIds() : ConfigboxApprovalRecipients::getListedUserIds());
		}

		// The recommendations are worked in the back office: where it has users of its own (Magento), those.
		$isStaffRole = ($role === self::ROLE_RECOMMENDATIONS);
		$ownStaff = ($isStaffRole && ConfigboxBackOfficeAccounts::areSeparate());
		$youId = $isStaffRole ? ConfigboxBackOfficeAccounts::getCurrentUserId() : $platform->getUserId();

		if ($youId) {
			$ids[] = $youId;
		}

		if ($ownStaff) {
			foreach ((array) $platform->getBackOfficeUsers() as $user) {
				$ids[] = $user->id;
			}
		}

		// The back office: its groups' members (Super Users, Administrator, Manager, Store staff ...).
		if (!$ownStaff && method_exists($platform, 'listPlatformGroups')) {
			foreach ((array) $platform->listPlatformGroups() as $group) {
				if (!empty($group->backOffice)) {
					$ids = array_merge($ids, ConfigboxApprovalRecipients::getGroupMemberIds($group->id));
				}
			}
		}

		// The store's own groups of people who work for it without the back office.
		foreach ($ownStaff ? array() : array('staff', 'managers', 'store_approvers', 'pricers') as $groupRole) {
			$groupId = ConfigboxSetupGroups::getGroupId($groupRole);
			if ($groupId) {
				$ids = array_merge($ids, ConfigboxApprovalRecipients::getGroupMemberIds($groupId));
			}
		}

		$out = array();

		foreach ($ids as $id) {
			$key = (string) $id;
			if (isset($out[$key])) {
				continue;
			}
			$account = self::getRoleAccount($role, $id);
			if (!$account || $account->blocked || $account->email === '') {
				continue;
			}
			$out[$key] = (object) array(
				'id' => $account->id,
				'name' => $account->name,
				'email' => $account->email,
				'isYou' => ($youId && (string) $youId === $key),
				'holdsRole' => self::holdsRole($role, $account->id),
				// The recommendations are worked in the back office: said for an account that cannot open it.
				'noBackOffice' => ($isStaffRole && !ConfigboxBackOfficeAccounts::canOpenBackOffice($account->id)),
			);
		}

		uasort($out, function($a, $b) {
			if ($a->isYou != $b->isYou) {
				return $a->isYou ? -1 : 1;
			}
			return strcasecmp($a->name, $b->name);
		});

		return $out;
	}

	/**
	 * What a role's row names today.
	 *
	 * @param string $role
	 * @param string $row
	 * @return array users (ids), others (labels of groups and addresses the row names besides accounts)
	 */
	public static function getRoleRowValue($role, $row) {

		if ($role === self::ROLE_PRICERS) {
			return array('users' => ConfigboxQuotePricing::getAccountIds(), 'others' => array());
		}

		if ($role === self::ROLE_RECOMMENDATIONS) {
			if ($row === 'supervisor') {
				$supervisorId = ConfigboxRecommendationWorkflow::getSupervisorId();
				return array('users' => ($supervisorId && ConfigboxRecommendationWorkflow::isSupervised()) ? array($supervisorId) : array(), 'others' => array());
			}
			return array('users' => ConfigboxRecommendationWorkflow::getRecipientIds($row), 'others' => array());
		}

		$config = ConfigboxApprovalRecipients::getConfig();
		$entry = isset($config[$row]) ? $config[$row] : ConfigboxApprovalRecipients::cleanEntry(array());

		// Accounts only since 3.8.285 - groups and addresses are gone.
		return array('users' => $entry['users'], 'others' => array());
	}

	/**
	 * Whether a role's row takes several people: the approvers of each kind of request, the people who price quotes and
	 * each recommendations' group do; the recommendations' supervisor is one person.
	 *
	 * @param string $role
	 * @param array  $row The row's definition (getRoles(): label, main)
	 * @return bool
	 */
	public static function rowTakesSeveral($role, array $row) {
		return !($role === self::ROLE_RECOMMENDATIONS && !empty($row['main']));
	}

	/**
	 * The accounts a row names, for its chips and the picker - none when one of them is not an account that can be
	 * chosen here (deleted, blocked, no e-mail address): the row then keeps what it names (CHOICE_KEEP).
	 *
	 * @param string $role
	 * @param array  $userIds
	 * @param int|string $youId The signed-in person
	 * @return array[] id, name, email, isYou
	 */
	protected static function getRowAccounts($role, array $userIds, $youId) {
		$out = array();
		foreach ($userIds as $userId) {
			$account = self::getRoleAccount($role, $userId);
			if (!$account || $account->blocked || $account->email === '') {
				return array();
			}
			$out[(string) $account->id] = array('id' => (string) $account->id, 'name' => (string) $account->name, 'email' => (string) $account->email,
				'isYou' => ($youId && (string) $youId === (string) $account->id));
		}
		return array_values($out);
	}

	/**
	 * A role as the step shows it: the choices and what each row has chosen now.
	 *
	 * @param string $role
	 * @return array title, groupTitle, cannotGive ('' or why), candidates (getRoleCandidates()),
	 *               rows (key, label, main, selected: account ids, comma-separated, or a CHOICE_ constant, keepLabel,
	 *               accounts: the people selected names - id, name, email, isYou -, several: whether the row takes more
	 *               than one person)
	 */
	public static function getRoleView($role) {

		$roles = self::getRoles();
		$definition = $roles[$role];
		$candidates = self::getRoleCandidates($role);
		$rows = array();
		$youId = ($role === self::ROLE_RECOMMENDATIONS) ? ConfigboxBackOfficeAccounts::getCurrentUserId() : KenedoPlatform::p()->getUserId();

		foreach ($definition['rows'] as $rowKey => $row) {

			$value = self::getRoleRowValue($role, $rowKey);
			$keepLabel = '';
			$accounts = array();

			if (!$value['users'] && !$value['others']) {
				if ($role === self::ROLE_RECOMMENDATIONS) {
					// The supervisor row: "no supervisor" once the store said so (the switch stored off),
					// else not decided yet. A group: nobody yet.
					$selected = $row['main']
						? ((ConfigboxCommerce2Settings::get(ConfigboxRecommendationWorkflow::SETTING_SUPERVISED, '') === '0') ? self::CHOICE_NONE : self::CHOICE_LATER)
						: self::CHOICE_NOBODY;
				}
				else {
					// "Nobody yet" chosen on purpose stays so; never answered is "Decide later"
					$nobody = (ConfigboxCommerce2Settings::get('setup_role_nobody_'.$role.'_'.$rowKey, '') === '1');
					$selected = $row['main'] ? ($nobody ? self::CHOICE_NOBODY : self::CHOICE_LATER) : self::CHOICE_SAME;
				}
			}
			elseif (!$value['others'] && ($accounts = self::getRowAccounts($role, $value['users'], $youId))
				&& (count($accounts) === 1 || self::rowTakesSeveral($role, $row))) {
				// The people the row names, each an account that can be chosen here: one, or several where the row takes several
				$selected = implode(',', array_map(function ($account) { return (string) $account['id']; }, $accounts));
			}
			else {
				$accounts = array();
				$selected = self::CHOICE_KEEP;
				$names = array();
				foreach ($value['users'] as $userId) {
					$account = self::getRoleAccount($role, $userId);
					$names[] = $account ? $account->name : '#'.$userId;
				}
				$keepLabel = implode(', ', array_merge($names, $value['others']));
			}

			$rows[$rowKey] = array('key' => $rowKey, 'label' => $row['label'], 'main' => $row['main'], 'selected' => $selected, 'keepLabel' => $keepLabel,
				'accounts' => $accounts, 'several' => self::rowTakesSeveral($role, $row));
		}

		return array(
			'role' => $role,
			'title' => $definition['title'],
			'rowTitle' => isset($definition['rowTitle']) ? $definition['rowTitle'] : $definition['title'],
			'description' => isset($definition['description']) ? $definition['description'] : '',
			'question' => isset($definition['question']) ? $definition['question'] : $definition['title'],
			'groupTitle' => ($definition['groupRole'] !== '') ? ConfigboxSetupGroups::getTitle($definition['groupRole']) : '',
			'cannotGive' => self::whyRoleCannotBeGiven($role),
			'candidates' => $candidates,
			'rows' => $rows,
		);
	}

	/**
	 * Stores what the owner chose for a step's roles. Every choice is checked before anything is
	 * stored. The accounts chosen (one, or several comma-separated where the row takes several - rowTakesSeveral())
	 * are put into the role's website group (where the assistant can do that) and named in the role's setting; KEEP
	 * and LATER store nothing; SAME takes the kind's own row away.
	 *
	 * @param string[] $roleKeys The step's roles
	 * @param array    $posted   "<role>__<row>" => choice (roles[] of the request)
	 * @return array later (bool: a main row was left for later), granted (names put into a group)
	 * @throws KenedoValidationException
	 */
	public static function storeRoles(array $roleKeys, array $posted) {

		$roles = self::getRoles();
		$plan = array();
		$issues = array();

		foreach ($roleKeys as $role) {

			if (!isset($roles[$role])) {
				continue;
			}

			foreach ($roles[$role]['rows'] as $rowKey => $row) {

				$field = $role.'__'.$rowKey;

				if (!isset($posted[$field])) {
					continue;
				}

				$choice = trim((string) $posted[$field]);
				if ($role === self::ROLE_RECOMMENDATIONS) {
					$allowed = $row['main'] ? array(self::CHOICE_LATER, self::CHOICE_KEEP, self::CHOICE_NONE) : array(self::CHOICE_NOBODY, self::CHOICE_KEEP);
				}
				else {
					$allowed = $row['main'] ? array(self::CHOICE_LATER, self::CHOICE_KEEP, self::CHOICE_NOBODY) : array(self::CHOICE_SAME, self::CHOICE_KEEP);
				}

				if (in_array($choice, $allowed, true)) {
					$plan[] = array('role' => $role, 'row' => $rowKey, 'choice' => $choice, 'main' => $row['main']);
					continue;
				}

				// Any account of the site that can sign in: "Somebody else" searches them all. A row that takes several
				// people gets their ids comma-separated.
				$ids = array_values(array_unique(array_filter(array_map('trim', explode(',', $choice)), function ($id) { return $id !== ''; })));
				$accounts = array();
				foreach ($ids as $id) {
					$account = self::getRoleAccount($role, $id);
					if (!$account || $account->blocked) {
						$accounts = array();
						break;
					}
					$accounts[] = $account;
				}

				if (!$accounts) {
					$issues[] = array('field' => 'role-'.$field, 'label' => '', 'message' => KText::_('SETUP_ROLE_CHOOSE', 'Choose somebody, or Decide later.'));
					continue;
				}

				if (count($accounts) > 1 && !self::rowTakesSeveral($role, $row)) {
					$issues[] = array('field' => 'role-'.$field, 'label' => '', 'message' => KText::_('SETUP_ROLE_CHOOSE_ONE', 'Choose one person here.'));
					continue;
				}

				$plan[] = array('role' => $role, 'row' => $rowKey, 'choice' => $choice, 'main' => $row['main'], 'account' => $accounts[0], 'accounts' => $accounts);
			}
		}

		if ($issues) {
			throw new KenedoValidationException('', $issues);
		}

		$result = array('later' => false, 'granted' => array());
		$platform = KenedoPlatform::p();

		foreach ($plan as $item) {

			// Remembered, so the step shows "Nobody yet" again instead of "Decide later"; any other answer forgets it
			if ($item['role'] !== self::ROLE_RECOMMENDATIONS && $item['main']) {
				ConfigboxCommerce2Settings::set('setup_role_nobody_'.$item['role'].'_'.$item['row'], ($item['choice'] === self::CHOICE_NOBODY) ? '1' : '');
			}

			if ($item['choice'] === self::CHOICE_LATER) {
				$result['later'] = true;
				continue;
			}

			if ($item['choice'] === self::CHOICE_KEEP) {
				continue;
			}

			// The recommendations: the supervisor switch and account, and each group's one account.
			// No website group to put anybody in.
			if ($item['role'] === self::ROLE_RECOMMENDATIONS) {
				self::storeRecommendationRow($item);
				continue;
			}

			// "Nobody yet" (a main row): the list is emptied on purpose - requests wait on the Approvals page, quotes
			// for prices for whoever has the permission
			if ($item['choice'] === self::CHOICE_NOBODY) {
				if ($item['role'] === self::ROLE_PRICERS) {
					ConfigboxQuotePricing::setAccountIds(array());
				}
				else {
					$config = ConfigboxApprovalRecipients::getConfig();
					$entry = isset($config[$item['row']]) ? $config[$item['row']] : ConfigboxApprovalRecipients::cleanEntry(array());
					$entry['users'] = array();
					ConfigboxApprovalRecipients::setRow($item['row'], $entry);
				}
				continue;
			}

			if ($item['choice'] === self::CHOICE_SAME) {
				$config = ConfigboxApprovalRecipients::getConfig();
				unset($config[$item['row']]);
				ConfigboxApprovalRecipients::setConfig($config);
				continue;
			}

			$groupId = ConfigboxSetupGroups::getGroupId($roles[$item['role']]['groupRole']);
			$wasInGroup = array();
			$ids = array();
			foreach ($item['accounts'] as $account) {
				$wasInGroup[(string) $account->id] = $groupId ? $platform->isUserInPlatformGroup($account->id, $groupId) : true;
				$ids[] = $account->id;
			}

			// Named in the role's list. The list puts the accounts into the role's website group
			// (ConfigboxApprovalRecipients::placeInGroup(): noted as the store's doing, so removing one
			// from the list takes it out again; Super Users are left alone).
			if ($item['role'] === self::ROLE_PRICERS) {
				ConfigboxQuotePricing::setAccountIds(array_map('intval', $ids));
			}
			else {
				$config = ConfigboxApprovalRecipients::getConfig();
				$entry = isset($config[$item['row']]) ? $config[$item['row']] : ConfigboxApprovalRecipients::cleanEntry(array());
				$entry['users'] = $ids;
				ConfigboxApprovalRecipients::setRow($item['row'], $entry);
			}

			foreach ($item['accounts'] as $account) {
				if (!$wasInGroup[(string) $account->id] && $platform->isUserInPlatformGroup($account->id, $groupId)) {
					$result['granted'][] = $account->name;
				}
			}
		}

		ConfigboxApprovals::flushCache();
		ConfigboxQuotePricing::flushCache();
		ConfigboxApprovalRecipients::flushCache();
		ConfigboxRecommendationWorkflow::flushCache();

		return $result;
	}

	/**
	 * One row of the recommendations role: the supervisor (an account switches supervision on, "none"
	 * switches it off) or a group (its accounts become its people, "nobody" empties it).
	 *
	 * @param array $item role, row, choice, main, account and accounts (for an account choice)
	 */
	protected static function storeRecommendationRow(array $item) {

		if ($item['row'] === 'supervisor') {
			if ($item['choice'] === self::CHOICE_NONE) {
				ConfigboxCommerce2Settings::set(ConfigboxRecommendationWorkflow::SETTING_SUPERVISED, '0');
			}
			else {
				ConfigboxCommerce2Settings::set(ConfigboxRecommendationWorkflow::SETTING_SUPERVISOR, (string) (int) $item['account']->id);
				ConfigboxCommerce2Settings::set(ConfigboxRecommendationWorkflow::SETTING_SUPERVISED, '1');
			}
			ConfigboxRecommendationWorkflow::flushCache();
			return;
		}

		$config = ConfigboxRecommendationWorkflow::getRecipientConfig();
		$config[$item['row']] = array('users' => ($item['choice'] === self::CHOICE_NOBODY) ? array() : array_map(function ($account) { return (int) $account->id; }, $item['accounts']));
		ConfigboxRecommendationWorkflow::setRecipientConfig($config);
	}

	// ================================================================================================
	// Sales partners that may order, but get their prices on request (checklist partner-order-pricing)
	// ================================================================================================

	/**
	 * What the one-click fix of the sales partners step would do: each partner the check flags, and
	 * whether the fix can change it. The fix lets the partner's quotes be calculated right away
	 * (its own pricing set to Automatic) - so it orders from the cart as its record says. A partner
	 * whose customer group may not see prices is left alone: its group decides, and changing the
	 * group would change it for everybody in it.
	 *
	 * @return array[] each: id, name, fixable (bool), from (the pricing it has, in words), to ('' when
	 *                 not fixable), reason (why not, '' when fixable)
	 */
	public static function getPartnerPricingFixPlan() {

		$plan = array();
		$modes = ConfigboxCommerceEnums::salesPartnerPricingMode();

		if (ConfigboxCommerce2Settings::isEnabled() == false || ConfigboxCommerce2Partner::isEnabled() == false) {
			return $plan;
		}

		foreach (ConfigboxCommerce2Partner::getPartnersWithOrderPricingConflict() as $partner) {

			$groupId = !empty($partner->customer_group_id) ? (int) $partner->customer_group_id : 0;
			$group = $groupId ? ConfigboxUserHelper::getGroupData($groupId) : null;
			$own = !empty($partner->pricing_mode) ? (string) $partner->pricing_mode : 'inherit';

			$entry = array(
				'id' => (int) $partner->id,
				'name' => (string) $partner->company_name,
				'fixable' => true,
				'from' => isset($modes[$own]) ? (string) $modes[$own] : $own,
				'to' => isset($modes['auto']) ? (string) $modes['auto'] : 'auto',
				'reason' => '',
			);

			if ($group && empty($group->enable_see_pricing)) {
				$entry['fixable'] = false;
				$entry['to'] = '';
				$entry['reason'] = sprintf(KText::_('SETUP_PARTNER_FIX_GROUP', 'its customer group %s may not see prices, so its prices stay on request. Change that on the customer group if it should.'), (string) $group->title);
			}

			$plan[] = $entry;
		}

		return $plan;
	}

	/**
	 * Lets the quotes of the given flagged partners be calculated right away. Only partners the check
	 * flags NOW and the plan can fix are changed - whatever else is asked for is left alone. Through the
	 * company model (its validation, the regional sales manager's limits, its webhook).
	 *
	 * @param int[] $ids The partners the confirm listed
	 * @return array changed (names), skipped (each: name, reason)
	 */
	public static function fixPartnerPricing(array $ids) {

		$wanted = array_flip(array_map('intval', $ids));
		$model = KenedoModel::getModel('ConfigboxModelCompany');
		$result = array('changed' => array(), 'skipped' => array());

		foreach (self::getPartnerPricingFixPlan() as $entry) {

			if (!isset($wanted[$entry['id']])) {
				continue;
			}

			if (!$entry['fixable']) {
				$result['skipped'][] = array('name' => $entry['name'], 'reason' => $entry['reason']);
				continue;
			}

			try {
				ConfigboxEntityApiHelper::updateForModel($model, 'company', $entry['id'], array('pricing_mode' => 'auto'));
			}
			catch (Exception $e) {
				$result['skipped'][] = array('name' => $entry['name'], 'reason' => $e->getMessage());
				continue;
			}

			$result['changed'][] = $entry['name'];
			KLog::log('Setup assistant: sales partner '.$entry['id'].' ("'.$entry['name'].'") pricing set to automatic (it may place orders).', 'debug');
		}

		ConfigboxCommerce2Company::flushCache();

		return $result;
	}

	/**
	 * The groups step's shortcut: puts accounts the step lists as in no group (groups-backfill) into a
	 * website group, and optionally a customer group. Only accounts the step lists change - nobody
	 * else's groups move through this shortcut, whatever ids are asked for. Shared by the step's screen
	 * and the back-office assistant's tool, so the guard cannot be left out of either.
	 *
	 * @param string[] $ids             Platform user ids
	 * @param string   $websiteGroupId  The website group to put them in
	 * @param int      $customerGroupId 0 to leave customer groups as they are
	 * @return array|null success, message, skipped, notes, placed, remaining - or null when none of
	 *                    the ids is listed (they are in a group already)
	 */
	public static function assignUnplacedAccounts(array $ids, $websiteGroupId, $customerGroupId = 0) {

		$listed = array();
		foreach (ConfigboxGroupBackfill::getUnplacedAccounts() as $account) {
			$listed[(string) $account['id']] = true;
		}
		$ids = array_values(array_filter($ids, function ($id) use ($listed) {
			return isset($listed[(string) $id]);
		}));

		if (!$ids) {
			return null;
		}

		$result = ConfigboxGroupAssignment::changeWebsiteGroup(ConfigboxGroupAssignment::KIND_PLATFORM_USERS, $ids, $websiteGroupId, true);

		if (!$result['success']) {
			return array('success' => false, 'message' => $result['message']);
		}

		$messages = array($result['message']);
		$skipped = $result['skipped'];
		$notes = $result['notes'];

		if ($customerGroupId) {
			$customer = ConfigboxGroupAssignment::setCustomerGroup(ConfigboxGroupAssignment::KIND_PLATFORM_USERS, $ids, (int) $customerGroupId);
			$messages[] = $customer['message'];
			// "Already in that group" is no news for a customer group nobody chose before.
			foreach ($customer['skipped'] as $skip) {
				$skipped[] = $skip;
			}
			$notes = array_merge($notes, $customer['notes']);
		}

		// Who is in the chosen group now is placed: off the stored list, whether added just now or before.
		$placed = array();
		foreach ($ids as $id) {
			if (KenedoPlatform::p()->isUserInPlatformGroup($id, $websiteGroupId)) {
				$placed[] = $id;
			}
		}
		ConfigboxGroupBackfill::forgetUncertain($placed);

		return array(
			'success'   => true,
			'message'   => implode(' ', array_filter($messages)),
			'skipped'   => $skipped,
			'notes'     => $notes,
			'placed'    => $placed,
			'remaining' => count(ConfigboxGroupBackfill::getUnplacedAccounts()),
		);
	}

	// ================================================================================================
	// Storing a step's fields - the Settings screen's pipeline
	// ================================================================================================

	/**
	 * Stores the named fields of one record from the request, the way the Settings screen stores them:
	 * every other field of the record is put into the request from the stored record first (so it is
	 * stored unchanged, whatever the request carries for it), then the model reads the request and the
	 * shared store pipeline prepares, validates and stores.
	 *
	 * @param string   $modelName
	 * @param int      $recordId
	 * @param string[] $fields
	 * @param string[] $drawnHere fields among $fields that the step draws itself and the Settings form leaves out
	 *                            ('invisible' - like the country step's buyer_types): stored although invisible
	 * @return void
	 * @throws KenedoValidationException|KenedoSystemException
	 */
	public static function storeFields($modelName, $recordId, array $fields, array $drawnHere = array()) {

		$model = KenedoModel::getModel($modelName);
		$existing = $model->getRecord($recordId);

		if (!$existing) {
			throw new KenedoSystemException('Setup assistant: record '.$recordId.' of '.$modelName.' not found.');
		}

		// A field the step does not show (invisible on this store, like oss_mode once the Yes/No oss_registered took
		// over) keeps its stored value, as on the Settings screen.
		$properties = $model->getProperties();
		$fields = array_filter($fields, function ($field) use ($properties, $drawnHere) {
			return !isset($properties[$field]) || $properties[$field]->isVisible() || in_array($field, $drawnHere, true);
		});
		$own = array_flip($fields);

		foreach (get_object_vars($existing) as $key => $value) {

			// A field of the step, or one of its per-language keys (title-de-DE): what was posted counts.
			$base = preg_replace('/[-_][a-z]{2}[-_][A-Z]{2}$/', '', $key);
			if (isset($own[$key]) || isset($own[$base])) {
				continue;
			}

			if (is_scalar($value) || is_array($value) || $value === null) {
				// In the notation the request is read in (a stored 5.000 is 5,000 for a German admin)
				KRequest::setVar($key, isset($properties[$key]) ? $properties[$key]->getStoredValueAsRequestValue($value) : $value);
			}
		}

		KRequest::setVar($model->getTableKey(), (int) $recordId);

		$data = $model->getDataFromRequest();

		ConfigboxEntityApiHelper::runStorePipeline($model, $data);

		// The answer tells the step's state right away, and checks read settings through CbSettings - which
		// this request loaded before the save, so a step just completed still read "This is still missing".
		CbSettings::reload();
		ConfigboxChatAdvisorHelper::resetSettings();
	}

	// ================================================================================================
	// The AI assistant's provider
	// ================================================================================================

	/**
	 * The key fields of the AI assistant step, each with the model choices that need it: the step shows
	 * the key of the chosen model's provider only. Providers without a model for the chat are left out.
	 *
	 * @param string $storedChoice The stored ai_model - a Claude model the list no longer names still
	 *                             needs the Anthropic key (ConfigboxAiModels::resolve())
	 * @return array[] key setting => model choices
	 */
	public static function getAiKeyChoices($storedChoice = '') {

		$choices = array_map('strval', array_keys(ConfigboxAiModels::getChoices(ConfigboxAiModels::USE_CHAT)));

		if ($storedChoice !== '' && !in_array($storedChoice, $choices, true)) {
			$choices[] = $storedChoice;
		}

		$keys = array();

		foreach (ConfigboxAiModels::getProvidersFor(ConfigboxAiModels::USE_CHAT) as $provider) {
			$keys[$provider['keySetting']] = array();
		}

		foreach ($choices as $choice) {
			$route = ConfigboxAiModels::resolve($choice);
			if ($route !== null && isset($keys[$route['provider']['keySetting']])) {
				$keys[$route['provider']['keySetting']][] = $choice;
			}
		}

		return $keys;
	}

	/**
	 * Which model evaluates the conversations (ai_analysis_model), as the AI assistant step treats it.
	 *
	 * IT IS A SETTING OF ITS OWN, and left alone it goes wrong without a word: with the key of another
	 * provider only, the chat would answer while the evaluations - and the recommendations the next step
	 * hands out - never came; and after a change of provider, whole conversations would still go to the
	 * one the owner just left. So it moves with the chat's model while it has no key, or while the two
	 * are the same. One chosen apart from the chat's, with its key, stays - and the step names it.
	 *
	 * @return string '' when it moves with the chat's model, otherwise its model choice
	 */
	public static function getSeparateAnalysisModel() {

		// The stored choices, not getSettings(): a chatadvisor.json override must not end up in the database.
		$row = ConfigboxChatAdvisorHelper::getConfigRow();
		$chat = !empty($row->ai_model) ? (string) $row->ai_model : ConfigboxAiModels::DEFAULT_CHOICE;
		$analysis = !empty($row->ai_analysis_model) ? (string) $row->ai_analysis_model : ConfigboxAiModels::DEFAULT_CHOICE;

		return ($analysis === $chat || !ConfigboxAiGateway::isUsable($analysis)) ? '' : $analysis;
	}

	/**
	 * Gives the evaluation of the conversations to the chat's stored model (getSeparateAnalysisModel()).
	 * Not while that one has no key: the step then still asks for it.
	 *
	 * @throws KenedoValidationException|KenedoSystemException
	 */
	public static function moveAnalysisToChatModel() {

		$row = ConfigboxChatAdvisorHelper::getConfigRow();
		$choice = isset($row->ai_model) ? (string) $row->ai_model : '';
		$offered = ConfigboxAiModels::getChoices(ConfigboxAiModels::USE_ANALYSIS);

		if (!isset($offered[$choice]) || !ConfigboxAiGateway::isUsable($choice)) {
			return;
		}

		KRequest::setVar('ai_analysis_model', $choice);
		self::storeFields('ConfigboxModelConfig', 1, array('ai_analysis_model'));
	}

	// ================================================================================================
	// What the assistant remembers
	// ================================================================================================

	/**
	 * @return array features, done, skipped (step keys), chosenAt, finishedAt, welcomedAt, remindAfter, readyAt (unix
	 *               times, 0 = never), seenVersion (the step set the store last went through, STEPS_VERSION; '' = it
	 *               never did, so nothing is "new" to it)
	 */
	public static function getState() {

		$stored = json_decode((string) ConfigboxSystemVars::getVar(self::STATE_VAR), true);
		$stored = is_array($stored) ? $stored : array();

		$state = array(
			'features' => array(),
			'done' => array(),
			'skipped' => array(),
			'chosenAt' => 0,
			'finishedAt' => 0,
			'welcomedAt' => 0,
			'remindAfter' => 0,
			'readyAt' => 0,
			'seenVersion' => '',
		);

		foreach (array('features', 'done', 'skipped') as $list) {
			if (isset($stored[$list]) && is_array($stored[$list])) {
				$keys = array_map('strval', $stored[$list]);
				// Old step keys are stored as the step that asks it now.
				if ($list !== 'features') {
					$keys = array_map(array('ConfigboxSetupAssistant', 'resolveKey'), $keys);
				}
				$state[$list] = array_values(array_unique($keys));
			}
		}

		foreach (array('chosenAt', 'finishedAt', 'welcomedAt', 'remindAfter', 'readyAt') as $time) {
			$state[$time] = isset($stored[$time]) ? (int) $stored[$time] : 0;
		}

		$state['seenVersion'] = isset($stored['seenVersion']) ? (string) $stored['seenVersion'] : '';

		return $state;
	}

	/**
	 * @param array $state
	 */
	protected static function setState(array $state) {
		ConfigboxSystemVars::setVar(self::STATE_VAR, json_encode($state));
	}

	/**
	 * @return string[] The steps the owner skipped (and has not done since)
	 */
	public static function getSkippedSteps() {
		$state = self::getState();
		return $state['skipped'];
	}

	/**
	 * @param string $key
	 * @return bool Whether the owner saved or confirmed the step
	 */
	public static function isDone($key) {
		$state = self::getState();
		return in_array(self::resolveKey($key), $state['done'], true);
	}

	/**
	 * The owner saved or confirmed a step: it is no longer skipped.
	 *
	 * Fires onConfigboxSetupStepAfterStore(string $key, array $stepState) and, the first time every required step is
	 * done, onConfigboxSetupReadyToSell(array $progress). Once the steps of "Your store" are done, the first-run
	 * wizard counts as done too (post_install_done - what earlier migrations and the dashboard ask).
	 *
	 * @param string $key
	 */
	public static function markDone($key) {
		$key = self::resolveKey($key);
		$state = self::getState();
		$state['done'] = array_values(array_unique(array_merge($state['done'], array($key))));
		$state['skipped'] = array_values(array_diff($state['skipped'], array($key)));
		self::setState($state);

		self::afterChange();

		KenedoObserver::triggerEvent('onConfigboxSetupStepAfterStore', array($key, self::getStepState($key)));
	}

	/**
	 * The owner skipped a step ("Set up later"). Its checklist items stay on the dashboard, marked as set up later.
	 * Fires onConfigboxSetupStepSkipped(string $key).
	 *
	 * @param string $key
	 */
	public static function markSkipped($key) {
		$key = self::resolveKey($key);
		$state = self::getState();
		$state['skipped'] = array_values(array_unique(array_merge($state['skipped'], array($key))));
		$state['done'] = array_values(array_diff($state['done'], array($key)));
		self::setState($state);

		KenedoObserver::triggerEvent('onConfigboxSetupStepSkipped', array($key));
	}

	/**
	 * After a step was done: the first-run wizard's flag, and "ready to sell".
	 */
	protected static function afterChange() {

		$progress = self::getProgress();

		if (ConfigboxSystemVars::getVar('post_install_done') != '1') {
			$storeLeft = array_filter($progress['requiredLeft'], function ($stepKey) {
				$step = self::getStep($stepKey);
				return ($step && $step['phase'] === 'store' && $step['type'] !== 'features');
			});
			if (!$storeLeft) {
				ConfigboxSystemVars::setVar('post_install_done', '1');
			}
		}

		$state = self::getState();
		if ($progress['readyToSell'] && $state['readyAt'] === 0) {
			$state['readyAt'] = time();
			self::setState($state);
			KenedoObserver::triggerEvent('onConfigboxSetupReadyToSell', array($progress));
		}
	}

	/**
	 * The owner reached the end: what was new to the store is not new any more.
	 */
	public static function markFinished() {
		$state = self::getState();
		$state['finishedAt'] = time();
		$state['seenVersion'] = self::STEPS_VERSION;
		self::setState($state);
	}

	/**
	 * The welcome was shown (the dashboard sends a store there once, before anything was set up).
	 */
	public static function markWelcomed() {
		$state = self::getState();
		$state['welcomedAt'] = time();
		$state['remindAfter'] = 0;
		self::setState($state);
	}

	/**
	 * "Remind me later" on an upgrader's welcome: the dashboard asks again after some days.
	 *
	 * @param int $days
	 */
	public static function remindLater($days = 3) {
		$state = self::getState();
		$state['remindAfter'] = time() + 86400 * max(1, (int) $days);
		$state['welcomedAt'] = time();
		self::setState($state);
	}

	/**
	 * Which welcome the assistant opens with when no step is asked for: first (a store that never set anything up),
	 * upgrade (an upgrade brought steps that are new to the store), or overview.
	 *
	 * @return string first | upgrade | overview
	 */
	public static function getWelcomeKind() {

		$state = self::getState();

		if (!self::hasChosen() && ConfigboxSystemVars::getVar('post_install_done') != '1' && !$state['done']) {
			return 'first';
		}

		if ($state['seenVersion'] !== '' && version_compare(self::STEPS_VERSION, $state['seenVersion'], '>') && self::getNewSteps()) {
			return 'upgrade';
		}

		return 'overview';
	}

	/**
	 * The upgrade's numbers, from one place for the upgrade welcome and the end screen, so the two always agree.
	 *
	 * @return array{new: string[], newOpen: string[], newSet: string[], waiting: string[]}
	 *   new:     the steps dated after the version the store had seen (none when it saw this one)
	 *   newOpen: of those, the ones not done yet (getStepState()'s isNew)
	 *   newSet:  of those, the ones done
	 *   waiting: every other step not done yet (open, missing something or set up later) - the end screen's "Can wait"
	 */
	public static function getUpgradeProgress() {
		$state = self::getState();
		$out = array('new' => array(), 'newOpen' => array(), 'newSet' => array(), 'waiting' => array());
		$upgraded = ($state['seenVersion'] !== '' && version_compare(self::STEPS_VERSION, $state['seenVersion'], '>'));
		foreach (self::getStepsForStore() as $key => $step) {
			if ($step['type'] === 'summary') {
				continue;
			}
			$done = (self::getStepState($key)['state'] === self::STEP_DONE);
			$isNew = $upgraded && $step['since'] !== '' && version_compare($step['since'], $state['seenVersion'], '>');
			if ($isNew) {
				$out['new'][] = $key;
				$out[$done ? 'newSet' : 'newOpen'][] = $key;
			}
			elseif (!$done) {
				$out['waiting'][] = $key;
			}
		}
		return $out;
	}

	/**
	 * @return string[] The keys of the steps that are new to this store (getStepState()'s isNew) or still open
	 *                  and required
	 */
	public static function getNewSteps() {
		$keys = array();
		foreach (self::getStepsForStore() as $key => $step) {
			$stepState = self::getStepState($key);
			if ($stepState['isNew'] || ($stepState['required'] && $stepState['state'] !== self::STEP_DONE && $step['type'] !== 'summary')) {
				$keys[] = $key;
			}
		}
		return $keys;
	}

	/**
	 * Whether the dashboard should send the admin to the assistant's welcome: once for a store that never set
	 * anything up, and for an upgrader with new steps until "Remind me later" or the welcome was seen.
	 *
	 * @return bool
	 */
	public static function wantsWelcome() {
		$state = self::getState();
		if ($state['welcomedAt'] !== 0 && ($state['remindAfter'] === 0 || $state['remindAfter'] > time())) {
			return false;
		}
		return in_array(self::getWelcomeKind(), array('first', 'upgrade'), true);
	}

	/**
	 * Forgets everything (testautomation's reset; a store that wants to start over).
	 */
	public static function reset() {
		ConfigboxSystemVars::setVar(self::STATE_VAR, '');
	}

}
