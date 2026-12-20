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
				'title' => KText::_('SETUP_ASSISTANT_FEATURE_AGENTS', 'Customers\' AI agents'),
				'text'  => KText::_('SETUP_ASSISTANT_FEATURE_AGENTS_TEXT', 'Your customers\' own AI assistants configure, ask for quotes and order for them.'),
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
	 *
	 * Which checklist items a step sets up is declared on the check (ConfigboxSetupChecks::CHECKS).
	 *
	 * @return array[] step key => definition
	 */
	public static function getSteps() {

		$steps = array(

			'features' => array(
				'type' => 'features',
				'features' => array(self::EVERY_STORE),
				'title' => KText::_('SETUP_ASSISTANT_STEP_FEATURES', 'What will you use?'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_FEATURES_INTRO', 'Tick what your store will offer. The assistant then shows only the steps these need, and switches on what is off. Nothing you leave unticked is switched off - you can change that in the Settings any time.'),
			),

			'notifications' => array(
				'type' => 'fields',
				'features' => array(self::EVERY_STORE),
				'title' => KText::_('SETUP_ASSISTANT_STEP_NOTIFICATIONS', 'Your store\'s e-mail address'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_NOTIFICATIONS_INTRO', 'The store sends its e-mails from this address, and your copies of new orders and quote requests go to it.'),
				'model' => 'ConfigboxModelShopData',
				'recordId' => 1,
				'fields' => array('shopemailsales'),
			),

			'groups' => array(
				'type' => 'action',
				'features' => self::COMMERCE_FEATURES,
				'available' => ConfigboxSetupGroups::isAvailable(),
				'title' => KText::_('SETUP_ASSISTANT_STEP_GROUPS', 'Website groups for your kinds of account'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_GROUPS_INTRO', 'Direct customers, sales partners, approvers and the people who price quotes each get a user group and an access level of the website. Pages and menu items can then be shown to them only, and the groups carry the permissions to decide approvals and price quotes.'),
				'task' => 'createPlatformGroups',
				'taskLabel' => KText::_('SETUP_CHECK_GROUPS_FIX', 'Create the missing groups'),
				// Accounts left in no group (groups-backfill) are listed here too, with the link to the user list.
			),

			'approvals' => array(
				'type' => 'fields',
				'features' => array(self::FEATURE_PARTNERS, self::FEATURE_COMPANIES, self::FEATURE_AGENTS, self::FEATURE_QUOTES),
				'title' => KText::_('SETUP_ASSISTANT_STEP_APPROVALS', 'Who decides account requests'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_APPROVALS_INTRO_ROLES', 'Requests for sales partner and company accounts, AI agent use and held agent orders wait for somebody at the store. Choose who is told and decides them - you, somebody else, or nobody yet.'),
				'model' => 'ConfigboxModelConfig',
				'recordId' => 1,
				// The people are chosen by the role picker (getRoles()), from any account of the back
				// office - not by the Settings field, which offers only those who may decide already.
				'fields' => array(),
				'roles' => array(self::ROLE_APPROVALS),
				'links' => array(KText::_('SETUP_ASSISTANT_LINK_APPROVAL_SETTINGS', 'All approval settings') => ConfigboxCommerce2SettingsFields::getSettingsLink('approvals_start')),
			),

			'quotes' => array(
				'type' => 'fields',
				'features' => array(self::FEATURE_QUOTES, self::FEATURE_PARTNERS),
				'title' => KText::_('SETUP_ASSISTANT_STEP_QUOTES', 'Quotes and their prices'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_QUOTES_INTRO', 'Decide whether quotes show their prices at once or wait for you to price them, how long a quote is valid, and who prices the quotes that wait.'),
				'model' => 'ConfigboxModelConfig',
				'recordId' => 1,
				'fields' => array('quote_pricing_mode', 'quote_validity_days', 'quote_pricers_mode'),
				'roles' => array(self::ROLE_PRICERS),
			),

			'partners' => array(
				'type' => 'fields',
				'features' => array(self::FEATURE_PARTNERS),
				'title' => KText::_('SETUP_ASSISTANT_STEP_PARTNERS', 'Sales partners'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_PARTNERS_INTRO', 'What your sales partners earn and see. Each partner can be set differently on its own record later.'),
				'model' => 'ConfigboxModelConfig',
				'recordId' => 1,
				'fields' => array('partner_commission_percent', 'partner_customer_disclosure', 'partner_territories_enabled', 'partner_welcome_auto'),
			),

			'companies' => array(
				'type' => 'fields',
				'features' => array(self::FEATURE_COMPANIES),
				'title' => KText::_('SETUP_ASSISTANT_STEP_COMPANIES', 'Company accounts'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_COMPANIES_INTRO', 'Decide whether a customer gets a company account at once or after you approved the request.'),
				'model' => 'ConfigboxModelConfig',
				'recordId' => 1,
				'fields' => array('company_accounts_mode'),
			),

			'agents' => array(
				'type' => 'fields',
				'features' => array(self::FEATURE_AGENTS),
				'title' => KText::_('SETUP_ASSISTANT_STEP_AGENTS', 'Customers\' AI agents'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_AGENTS_INTRO', 'Who may connect an AI agent to your store, and whether the orders an agent places wait for your approval.'),
				'model' => 'ConfigboxModelConfig',
				'recordId' => 1,
				'fields' => array('agent_access_personal', 'agent_access_company', 'agent_access_partners', 'agent_order_approval'),
			),

			'assistant' => array(
				'type' => 'fields',
				'features' => array(self::FEATURE_ASSISTANT),
				'title' => KText::_('SETUP_ASSISTANT_STEP_ASSISTANT', 'AI assistant'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_ASSISTANT_INTRO', 'The assistant runs on the AI provider and model you choose, with your store\'s key. Choose where it shows. Its persona, greeting and house rules are in the Settings under AI assistants.'),
				'model' => 'ConfigboxModelConfig',
				'recordId' => 1,
				// The model decides the provider; of the keys only that provider's shows (getAiKeyChoices()).
				'fields' => array_merge(array('ai_advisor_enabled', 'ai_catalog_advisor_enabled', 'ai_model'), array_keys(self::getAiKeyChoices())),
				'links' => array(KText::_('SETUP_ASSISTANT_LINK_AI_SETTINGS', 'All assistant settings') => ConfigboxCommerce2SettingsFields::getSettingsLink('ai_start')),
			),

			// The people who act on the recommendations the conversations bring up (3.8.290) - picked like
			// the approvers, from any account of the site. No website group: being named is what counts.
			'recommendations' => array(
				'type' => 'fields',
				'features' => array(self::FEATURE_ASSISTANT),
				'title' => KText::_('SETUP_ASSISTANT_STEP_RECOMMENDATIONS', 'Who acts on what visitors ask for'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_RECOMMENDATIONS_INTRO', 'The conversations with the assistant bring up recommendations: product information that is missing, things visitors wanted and did not get, likely faults, unhappy visitors. Choose whether one person - a supervisor - gets them all first and hands them out, or each group\'s people get theirs directly.'),
				'model' => 'ConfigboxModelConfig',
				'recordId' => 1,
				'fields' => array(),
				'roles' => array(self::ROLE_RECOMMENDATIONS),
				'links' => array(KText::_('SETUP_ASSISTANT_LINK_RECOMMENDATION_SETTINGS', 'All recommendation settings') => ConfigboxCommerce2SettingsFields::getSettingsLink('ai_start')),
			),

			'shop' => array(
				'type' => 'links',
				'features' => array(self::FEATURE_SHOP),
				'title' => KText::_('SETUP_ASSISTANT_STEP_SHOP', 'Payment and shipping'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_SHOP_INTRO', 'At checkout customers choose how to pay and how the order reaches them. Set up at least one payment method; shipping methods are needed when you send goods.'),
				'links' => array(
					KText::_('SETUP_ASSISTANT_LINK_PAYMENT_METHODS', 'Payment methods') => KLink::getRoute('index.php?option=com_configbox&controller=adminpaymentmethods', false),
					KText::_('SETUP_ASSISTANT_LINK_SHIPPING_METHODS', 'Shipping methods') => KLink::getRoute('index.php?option=com_configbox&controller=adminshippingmethods', false),
				),
			),

			'procurement' => array(
				'type' => 'links',
				'features' => array(self::FEATURE_PROCUREMENT),
				'title' => KText::_('SETUP_ASSISTANT_STEP_PROCUREMENT', 'Purchasing systems'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_PROCUREMENT_INTRO', 'Each buying organisation gets a PunchOut account of its own, bound to its customer account - make one when a customer asks for it. Their purchase orders and the documents you send back are listed on the same screen.'),
				'links' => array(
					KText::_('SETUP_ASSISTANT_LINK_PUNCHOUT', 'PunchOut and purchase orders') => KLink::getRoute('index.php?option=com_configbox&controller=punchoutadmin', false),
				),
			),

			'menu' => array(
				'type' => 'action',
				'features' => array(self::FEATURE_SHOP, self::FEATURE_QUOTES, self::FEATURE_PARTNERS, self::FEATURE_COMPANIES),
				'available' => ConfigboxSetupMenu::isAvailable(),
				'title' => KText::_('SETUP_ASSISTANT_STEP_MENU', 'Menu items for the shop\'s pages'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_MENU_INTRO', 'Visitors reach the cart, the sign-in page and the areas of your shop through the website\'s menu. The assistant adds what is missing, in every language of the site.'),
				'task' => 'createMenuItems',
				'taskLabel' => KText::_('SETUP_CHECK_MENU_FIX', 'Create the missing menu items'),
			),

			'jobs' => array(
				'type' => 'jobs',
				'features' => array(self::EVERY_STORE),
				'title' => KText::_('SETUP_ASSISTANT_STEP_JOBS', 'Scheduled jobs'),
				// Per platform: WordPress and Magento run the jobs with a scheduler of their own.
				'intro' => ConfigboxScheduledJobsHelper::getSchedulerTexts()['intro'],
			),

			'summary' => array(
				'type' => 'summary',
				'features' => array(self::EVERY_STORE),
				'title' => KText::_('SETUP_ASSISTANT_STEP_SUMMARY', 'All set?'),
				'intro' => KText::_('SETUP_ASSISTANT_STEP_SUMMARY_INTRO', 'This is where each step stands. What is left also shows on the dashboard, under Store setup.'),
			),

		);

		$guides = self::getStepGuides();

		foreach ($steps as $key => &$step) {
			$step['key'] = $key;
			$step += (isset($guides[$key]) ? $guides[$key] : array());
			$step += array('available' => true, 'links' => array(), 'fields' => array(), 'roles' => array(), 'task' => '', 'taskLabel' => '', 'about' => '', 'skip' => '', 'terms' => array(), 'help' => '');
		}
		unset($step);

		return $steps;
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
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_FEATURES', 'ConfigBox can do a lot, and most stores need only part of it. What you tick here decides which steps follow, so you only see what your store needs. You can tick more later.'),
				'skip' => '',
				'terms' => array('commerce'),
				'help' => 'what-will-you-use',
			),

			'notifications' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_NOTIFICATIONS', 'Order confirmations, quotes and account e-mails reach your customers from this address, and their replies come back to it. Your own copy of every new order and quote request arrives here too.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_NOTIFICATIONS', 'Without it, nobody at the store hears of a new order or quote request.'),
				'terms' => array(),
				'help' => 'your-stores-e-mail-address',
			),

			'groups' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_GROUPS', 'Your website sorts its user accounts into groups. With one group for each kind of account - direct customers, sales partners, the people who approve requests and price quotes - you can show a page or menu item to one kind only, and the shop knows who may do what.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_GROUPS', 'Everybody sees the same menu, and the people who approve or price get no menu item of their own. The shop works all the same; you can make the groups later from the dashboard.'),
				'terms' => array('website_group', 'access_level', 'customer_group'),
				'help' => 'website-groups-for-your-kinds-of-account',
			),

			'approvals' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_APPROVALS', 'Some requests wait for a person at your store: a dealer who wants to become a sales partner, a customer who wants a company account, somebody who wants to connect an AI agent. Whoever you choose here is told by e-mail and decides on the Approvals page.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_APPROVALS', 'Requests still come in, but nobody is told. They wait until somebody opens the Approvals page.'),
				'terms' => array('account_request', 'approval', 'website_group'),
				'help' => 'who-decides-account-requests',
			),

			'quotes' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_QUOTES', 'A quote is a written offer with prices that the customer can accept online. With automatic pricing the customer sees the price at once. With manual pricing the request comes to you first, you set the prices, and then the customer gets the quote.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_QUOTES', 'Quotes keep the settings shown here. If they wait for prices and nobody is chosen to price them, requests wait without anybody being told.'),
				'terms' => array('quote', 'quote_pricing', 'pricer'),
				'help' => 'quotes-and-their-prices',
			),

			'partners' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_PARTNERS', 'Sales partners - dealers, resellers, agents - sell your products to customers of their own. Here you set what they earn unless their own record says otherwise, and what they have to tell you about their customers.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_PARTNERS', 'Sales partners work with the settings shown here. You can give each partner its own commission and pricing on its record any time.'),
				'terms' => array('sales_partner', 'commission', 'territory'),
				'help' => 'sales-partners',
			),

			'companies' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_COMPANIES', 'With a company account, several people of one customer company buy together: shared addresses, the company\'s own prices, and approvals inside the company before an order goes out.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_COMPANIES', 'Company accounts are given as the setting shown here says.'),
				'terms' => array('company_account', 'approval'),
				'help' => 'company-accounts',
			),

			'agents' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_AGENTS', 'More and more buyers let an AI program work for them. Here you decide whose AI agents may configure products, ask for quotes and order in your store, and whether their orders wait for your approval.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_AGENTS', 'The settings shown here apply. Agents can only act for customers who connected them to their account.'),
				'terms' => array('ai_agent', 'approval'),
				'help' => 'customers-ai-agents',
			),

			'assistant' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_ASSISTANT', 'The AI assistant is a chat on your website. It knows your products, answers visitors\' questions and helps them find and configure the right product. It needs a key from an account with an AI provider; its use is billed to that account.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_ASSISTANT', 'Without a key the chat does not show on your website.'),
				'terms' => array('ai_assistant', 'api_key'),
				'help' => 'ai-assistant',
			),

			'recommendations' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_RECOMMENDATIONS', 'The AI assistant reads its conversations again and notes what your store should act on: product information that was missing, products visitors asked for, likely faults, unhappy visitors. Here you choose who gets these notes.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_RECOMMENDATIONS', 'The notes are still made and listed in the back office, but nobody is told about them.'),
				'terms' => array('recommendation', 'supervisor'),
				'help' => 'who-acts-on-what-visitors-ask-for',
			),

			'shop' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_SHOP', 'Customers who order from the cart choose at checkout how to pay and how their order reaches them. They can only choose what is active here.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_SHOP', 'Without an active payment method, customers cannot finish an order at checkout.'),
				'terms' => array('payment_method', 'shipping_method'),
				'help' => 'payment-and-shipping',
			),

			'procurement' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_PROCUREMENT', 'Large companies often buy through a purchasing system. Their buyers come into your shop from that system, fill the cart, and the cart goes back to their system for approval; the purchase order that follows becomes an order here. Nothing needs setting up until the first customer asks for it.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_PROCUREMENT', 'Nothing changes - you set up each customer\'s connection when they ask for it.'),
				'terms' => array('punchout'),
				'help' => 'purchasing-systems',
			),

			'menu' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_MENU', 'Pages such as the cart, the sign-in page and the customer area only appear on your website once a menu item leads to them. The assistant adds the ones your store needs, each shown only to the accounts it is for.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_MENU', 'Visitors cannot find these pages from the menu. You can add the menu items yourself in the website\'s menus, or later from the dashboard.'),
				'terms' => array('menu_item', 'access_level'),
				'help' => 'menu-items-for-the-shops-pages',
			),

			'jobs' => array(
				'about' => KText::_('SETUP_ASSISTANT_ABOUT_JOBS', 'Some work has to happen even when nobody visits the site: reading the AI assistant\'s conversations, passing messages on to systems you connected, checking payments that are still open. Your web server starts this work at set times, once somebody has added the lines below to its scheduler.'),
				'skip' => KText::_('SETUP_ASSISTANT_SKIP_JOBS', 'The work waits until somebody starts it by hand. The dashboard shows a warning for each job that has not run.'),
				'terms' => array('scheduled_job'),
				'help' => 'scheduled-jobs',
			),

			// The end: where each step stands, and what comes next - no explanation of its own.
			'summary' => array(
				'about' => '',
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
				'text' => KText::_('SETUP_TERM_COMMERCE_TEXT', 'ConfigBox\'s system for quotes, company and partner accounts and their orders. In evaluation it works next to your present checkout, which stays the default until you switch Commerce to Live in the Settings.'),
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
				'text' => KText::_('SETUP_TERM_CUSTOMER_GROUP_TEXT', 'ConfigBox\'s own grouping for prices: every customer is in one, and a group can get a discount, prices shown with or without tax, or no prices at all.'),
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
				'text' => KText::_('SETUP_TERM_COMMISSION_TEXT', 'The share of a sale\'s net value that the sales partner earns.'),
			),
			'territory' => array(
				'term' => KText::_('SETUP_TERM_TERRITORY', 'Sales territory'),
				'text' => KText::_('SETUP_TERM_TERRITORY_TEXT', 'The countries or regions a sales partner looks after, drawn on a map.'),
			),
			'company_account' => array(
				'term' => KText::_('SETUP_TERM_COMPANY_ACCOUNT', 'Company account'),
				'text' => KText::_('SETUP_TERM_COMPANY_ACCOUNT_TEXT', 'One account for a customer company, shared by its colleagues, with the company\'s addresses, prices and approvals.'),
			),
			'ai_agent' => array(
				'term' => KText::_('SETUP_TERM_AI_AGENT', 'AI agent'),
				'text' => KText::_('SETUP_TERM_AI_AGENT_TEXT', 'An AI program a customer uses - such as ChatGPT or Claude - that can configure products, ask for quotes and order on their behalf.'),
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
				'text' => KText::_('SETUP_TERM_RECOMMENDATION_TEXT', 'Something the AI assistant\'s conversations brought up that a person at your store should act on, such as product information that was missing.'),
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
				'text' => KText::_('SETUP_TERM_SHIPPING_METHOD_TEXT', 'A way an order reaches the customer - a parcel service, a freight forwarder, collection - with its price.'),
			),
			'punchout' => array(
				'term' => KText::_('SETUP_TERM_PUNCHOUT', 'PunchOut'),
				'text' => KText::_('SETUP_TERM_PUNCHOUT_TEXT', 'A buyer starts in their company\'s purchasing system (SAP Ariba, Coupa ...), shops in your store, and the cart goes back to that system.'),
			),
			'menu_item' => array(
				'term' => KText::_('SETUP_TERM_MENU_ITEM', 'Menu item'),
				'text' => KText::_('SETUP_TERM_MENU_ITEM_TEXT', 'An entry in your website\'s menu that opens a page.'),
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
		return isset($steps[$key]) ? $steps[$key] : null;
	}

	/**
	 * The steps this store goes through: the ones for the features chosen (only the first step and the
	 * end while nothing is chosen), and only what the platform can do.
	 *
	 * @return array[] step key => definition
	 */
	public static function getStepsForStore() {

		$chosen = array_values(array_filter(self::getChosenFeatures(), function ($feature) {
			return self::getUnlicensedAddon($feature) === '';
		}));
		$hasChosen = self::hasChosen();
		$out = array();

		foreach (self::getSteps() as $key => $step) {

			if (!$step['available']) {
				continue;
			}

			if ($hasChosen == false && !in_array($step['type'], array('features', 'summary'), true)) {
				continue;
			}

			if (!in_array(self::EVERY_STORE, $step['features'], true) && !array_intersect($step['features'], $chosen)) {
				continue;
			}

			$out[$key] = $step;
		}

		return $out;
	}

	/**
	 * Where one step stands, live.
	 *
	 * @param string $key
	 * @return array state (done | todo | review | skipped), items (the checklist items still open:
	 *               key, level, title, problem, problemItems, fixLink, fixLabel), jobs (jobs step: the
	 *               needed jobs with their state and cron line)
	 */
	public static function getStepState($key) {

		$step = self::getStep($key);
		$state = self::getState();
		$out = array('state' => self::STEP_DONE, 'items' => array(), 'jobs' => array());

		if ($step === null) {
			return $out;
		}

		$skipped = in_array($key, $state['skipped'], true);

		if ($step['type'] === 'features') {
			$out['state'] = self::hasChosen() ? self::STEP_DONE : self::STEP_REVIEW;
			return $out;
		}

		if ($step['type'] === 'summary') {
			$out['state'] = ($state['finishedAt'] !== 0) ? self::STEP_DONE : self::STEP_REVIEW;
			return $out;
		}

		$checkKeys = ConfigboxSetupChecks::getKeysOfStep($key);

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
				);
			}
		}

		$open = (count($out['items']) > 0);
		// A check that only warns about the host (decidesStep false) does not make the step done when it passes.
		$isChecked = (count(array_filter($checkKeys, function ($checkKey) {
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

		if ($open) {
			$out['state'] = $skipped ? self::STEP_SKIPPED : self::STEP_TODO;
		}
		elseif (!$isChecked) {
			// Nothing checks this step: it is done once the owner saved or confirmed it.
			$out['state'] = in_array($key, $state['done'], true) ? self::STEP_DONE : ($skipped ? self::STEP_SKIPPED : self::STEP_REVIEW);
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
			case self::STEP_SKIPPED: return KText::_('SETUP_ASSISTANT_STATE_SKIPPED', 'Skipped');
		}
		return KText::_('SETUP_ASSISTANT_STATE_REVIEW', 'Not looked at yet');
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
		$minutes = array(ConfigboxScheduledJobsHelper::JOB_CHAT_ANALYSIS => 7, ConfigboxScheduledJobsHelper::JOB_MATERIALS_SYNC => 23);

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
				'groupRole' => 'store_approvers',
				'rows' => $approvalRows,
			),
			self::ROLE_PRICERS => array(
				'title' => KText::_('SETUP_ROLE_PRICERS', 'Who prices quotes that wait for prices'),
				'groupRole' => 'pricers',
				'rows' => array(
					'default' => array('label' => KText::_('SETUP_ROLE_PRICERS_DEFAULT', 'Quotes that wait for prices'), 'main' => true),
				),
			),
			self::ROLE_RECOMMENDATIONS => array(
				'title' => KText::_('SETUP_ASSISTANT_STEP_RECOMMENDATIONS', 'Who acts on what visitors ask for'),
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
			return KText::_('SETUP_ROLE_NO_GROUPS', 'this website has no groups ConfigBox can set up');
		}

		if (!ConfigboxSetupGroups::getGroupId($groupRole)) {
			return sprintf(KText::_('SETUP_ROLE_GROUP_MISSING', 'the website group "%s" is not there yet - the step about website groups makes it'), ConfigboxSetupGroups::getTitle($groupRole));
		}

		if ($platform->userCanEditPlatformUsers() == false) {
			return KText::_('SETUP_ROLE_NOT_ALLOWED', 'you may not change the groups of the website\'s users');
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
	 * A role as the step shows it: the choices and what each row has chosen now.
	 *
	 * @param string $role
	 * @return array title, groupTitle, cannotGive ('' or why), candidates (getRoleCandidates()),
	 *               rows (key, label, main, selected: an account id or a CHOICE_ constant, keepLabel)
	 */
	public static function getRoleView($role) {

		$roles = self::getRoles();
		$definition = $roles[$role];
		$candidates = self::getRoleCandidates($role);
		$rows = array();

		foreach ($definition['rows'] as $rowKey => $row) {

			$value = self::getRoleRowValue($role, $rowKey);
			$keepLabel = '';

			if (!$value['users'] && !$value['others']) {
				if ($role === self::ROLE_RECOMMENDATIONS) {
					// The supervisor row: "no supervisor" once the store said so (the switch stored off),
					// else not decided yet. A group: nobody yet.
					$selected = $row['main']
						? ((ConfigboxCommerce2Settings::get(ConfigboxRecommendationWorkflow::SETTING_SUPERVISED, '') === '0') ? self::CHOICE_NONE : self::CHOICE_LATER)
						: self::CHOICE_NOBODY;
				}
				else {
					$selected = $row['main'] ? self::CHOICE_LATER : self::CHOICE_SAME;
				}
			}
			elseif (count($value['users']) === 1 && !$value['others'] && isset($candidates[(string) $value['users'][0]])) {
				$selected = (string) $value['users'][0];
			}
			else {
				$selected = self::CHOICE_KEEP;
				$names = array();
				foreach ($value['users'] as $userId) {
					$account = self::getRoleAccount($role, $userId);
					$names[] = $account ? $account->name : '#'.$userId;
				}
				$keepLabel = implode(', ', array_merge($names, $value['others']));
			}

			$rows[$rowKey] = array('key' => $rowKey, 'label' => $row['label'], 'main' => $row['main'], 'selected' => $selected, 'keepLabel' => $keepLabel);
		}

		return array(
			'role' => $role,
			'title' => $definition['title'],
			'groupTitle' => ($definition['groupRole'] !== '') ? ConfigboxSetupGroups::getTitle($definition['groupRole']) : '',
			'cannotGive' => self::whyRoleCannotBeGiven($role),
			'candidates' => $candidates,
			'rows' => $rows,
		);
	}

	/**
	 * Stores what the owner chose for a step's roles. Every choice is checked before anything is
	 * stored. An account chosen is put into the role's website group (where the assistant can do that)
	 * and named in the role's setting; KEEP and LATER store nothing; SAME takes the kind's own row away.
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
					$allowed = $row['main'] ? array(self::CHOICE_LATER, self::CHOICE_KEEP) : array(self::CHOICE_SAME, self::CHOICE_KEEP);
				}

				if (in_array($choice, $allowed, true)) {
					$plan[] = array('role' => $role, 'row' => $rowKey, 'choice' => $choice, 'main' => $row['main']);
					continue;
				}

				// Any account of the site that can sign in: "Somebody else" searches them all.
				$account = ($choice !== '') ? self::getRoleAccount($role, $choice) : null;

				if (!$account || $account->blocked) {
					$issues[] = array('field' => 'role-'.$field, 'label' => '', 'message' => KText::_('SETUP_ROLE_CHOOSE', 'Choose somebody, or Decide later.'));
					continue;
				}

				$plan[] = array('role' => $role, 'row' => $rowKey, 'choice' => $choice, 'main' => $row['main'], 'account' => $account);
			}
		}

		if ($issues) {
			throw new KenedoValidationException('', $issues);
		}

		$result = array('later' => false, 'granted' => array());
		$platform = KenedoPlatform::p();

		foreach ($plan as $item) {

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

			if ($item['choice'] === self::CHOICE_SAME) {
				$config = ConfigboxApprovalRecipients::getConfig();
				unset($config[$item['row']]);
				ConfigboxApprovalRecipients::setConfig($config);
				continue;
			}

			$account = $item['account'];
			$groupId = ConfigboxSetupGroups::getGroupId($roles[$item['role']]['groupRole']);
			$wasInGroup = $groupId ? $platform->isUserInPlatformGroup($account->id, $groupId) : true;

			// Named in the role's list. The list puts the account into the role's website group
			// (ConfigboxApprovalRecipients::placeInGroup(): noted as the store's doing, so removing it
			// from the list takes it out again; Super Users are left alone).
			if ($item['role'] === self::ROLE_PRICERS) {
				ConfigboxQuotePricing::setAccountIds(array((int) $account->id));
			}
			else {
				$config = ConfigboxApprovalRecipients::getConfig();
				$entry = isset($config[$item['row']]) ? $config[$item['row']] : ConfigboxApprovalRecipients::cleanEntry(array());
				$entry['users'] = array($account->id);
				ConfigboxApprovalRecipients::setRow($item['row'], $entry);
			}

			if (!$wasInGroup && $platform->isUserInPlatformGroup($account->id, $groupId)) {
				$result['granted'][] = $account->name;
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
	 * switches it off) or a group (an account becomes its one person, "nobody" empties it).
	 *
	 * @param array $item role, row, choice, main, account (for an account choice)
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
		$config[$item['row']] = array('users' => ($item['choice'] === self::CHOICE_NOBODY) ? array() : array((int) $item['account']->id));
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
	 * @return void
	 * @throws KenedoValidationException|KenedoSystemException
	 */
	public static function storeFields($modelName, $recordId, array $fields) {

		$model = KenedoModel::getModel($modelName);
		$existing = $model->getRecord($recordId);

		if (!$existing) {
			throw new KenedoSystemException('Setup assistant: record '.$recordId.' of '.$modelName.' not found.');
		}

		$own = array_flip($fields);

		foreach (get_object_vars($existing) as $key => $value) {

			// A field of the step, or one of its per-language keys (title-de-DE): what was posted counts.
			$base = preg_replace('/[-_][a-z]{2}[-_][A-Z]{2}$/', '', $key);
			if (isset($own[$key]) || isset($own[$base])) {
				continue;
			}

			if (is_scalar($value) || is_array($value) || $value === null) {
				KRequest::setVar($key, $value);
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
	 * @return array features, done, skipped (step keys), chosenAt, finishedAt (unix times, 0 = never)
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
		);

		foreach (array('features', 'done', 'skipped') as $list) {
			if (isset($stored[$list]) && is_array($stored[$list])) {
				$state[$list] = array_values(array_unique(array_map('strval', $stored[$list])));
			}
		}

		foreach (array('chosenAt', 'finishedAt') as $time) {
			$state[$time] = isset($stored[$time]) ? (int) $stored[$time] : 0;
		}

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
	 * The owner saved or confirmed a step: it is no longer skipped.
	 *
	 * @param string $key
	 */
	public static function markDone($key) {
		$state = self::getState();
		$state['done'] = array_values(array_unique(array_merge($state['done'], array((string) $key))));
		$state['skipped'] = array_values(array_diff($state['skipped'], array((string) $key)));
		self::setState($state);
	}

	/**
	 * The owner skipped a step. Its checklist items stay on the dashboard, marked as skipped here.
	 *
	 * @param string $key
	 */
	public static function markSkipped($key) {
		$state = self::getState();
		$state['skipped'] = array_values(array_unique(array_merge($state['skipped'], array((string) $key))));
		$state['done'] = array_values(array_diff($state['done'], array((string) $key)));
		self::setState($state);
	}

	/**
	 * The owner reached the end.
	 */
	public static function markFinished() {
		$state = self::getState();
		$state['finishedAt'] = time();
		self::setState($state);
	}

	/**
	 * Forgets everything (testautomation's reset; a store that wants to start over).
	 */
	public static function reset() {
		ConfigboxSystemVars::setVar(self::STATE_VAR, '');
	}

}
