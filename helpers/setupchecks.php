<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxSetupChecks — the dashboard's setup checklist: what a store should have set up, each item
 * Important or Recommended, with what is wrong, why it matters, and a one-click fix or the link to the
 * setting. Only checks that apply are made (the sales partner items only while partners are on, the
 * direct-customer ones only while direct customers are on, ...), and only what is NOT in order shows.
 *
 * An admin may ignore an item: its key goes into the system variable `setup_checks_ignored` (a JSON
 * list) and the dashboard shows it only behind "Show ignored". Ignoring is per store, for everybody.
 *
 * THE CHECKS
 *
 *   store-email               Important  the store's sales e-mail address is empty: the manager copies of
 *                                        order and quote notifications go to it, and it is the sender
 *   notify-partner-requests   Important  nobody is told about sales partner account requests
 *   notify-company-requests   Important  nobody is told about company account requests (own list empty
 *                                        and the sales partner list it falls back to too)
 *                             Recommended the own list is empty and it falls back to the sales partner
 *                                        list - which is hidden while sales partners are off
 *   notify-agent              Important  nobody is told about AI agent requests / agent orders waiting
 *                             Recommended as above, falling back to a hidden list
 *   partner-order-pricing     Important  active sales partners that may place orders while their quotes
 *                                        are priced on request (own choice, store setting or a customer
 *                                        group without prices) - they cannot order after all
 *   platform-groups           Recommended host user groups for the kinds of account are missing, or a
 *                                        regional sales manager's login is not in theirs (one click)
 *   unpayable-orders          Recommended unpaid classic orders whose payment method was deleted or moved to
 *                                        another connector - orders keep no credentials, so they cannot be
 *                                        charged online (ConfigboxPaymentSecrets::getUnpayableOrders)
 *   menu-items                Recommended the site's menus have no item for a storefront page, per
 *                                        language (one click)
 *   ai-assistant-key          Important  an AI assistant is switched on and has no API key
 *   payment-methods           Important  the setup assistant was told the store sells from the cart, ConfigBox
 *                                        runs the checkout, and no payment method is published
 *
 * Each check names the setup assistant's step that sets it up (CHECKS); the assistant shows its state
 * there, and a skipped step's items carry `skippedInAssistant`.
 *
 * Who is told about the rest: order and quote notifications go to the store's sales address (the
 * store-email check); a company's order approvals go to its own approvers, not to the store.
 *
 * @see docs/technical/com_configbox_setup_checklist.md
 */
class ConfigboxSetupChecks {

	const LEVEL_IMPORTANT = 'important';
	const LEVEL_RECOMMENDED = 'recommended';

	const IGNORED_VAR = 'setup_checks_ignored';

	/**
	 * Every check: its key => the method that makes it and the setup assistant's step that sets it up
	 * ('' for a check about the store's data rather than its setup - nothing in the assistant fixes it).
	 * The order is the order of getItems() before sorting by level.
	 *
	 * A NEW CHECK GOES HERE, with the step that sets it up (ConfigboxSetupAssistant::getSteps(); a new
	 * step if no existing one fits). The assistant shows the check's state on that step and the
	 * dashboard card links the item to it. @see docs/technical/com_configbox_setup_assistant.md
	 */
	const CHECKS = array(
		'store-email'             => array('method' => 'checkStoreEmail',          'step' => 'notifications'),
		'notify-partner-requests' => array('method' => 'checkPartnerRequests',     'step' => 'approvals'),
		'notify-company-requests' => array('method' => 'checkCompanyRequests',     'step' => 'approvals'),
		'notify-agent'            => array('method' => 'checkAgentNotices',        'step' => 'approvals'),
		'partner-order-pricing'   => array('method' => 'checkPartnerOrderPricing', 'step' => 'partners'),
		'document-currencies'     => array('method' => 'checkDocumentCurrencies',  'step' => ''),
		'preferred-currencies'    => array('method' => 'checkPreferredCurrencies', 'step' => ''),
		'approvals-permission'    => array('method' => 'checkApprovalsPermission', 'step' => 'approvals'),
		'approvals-recipients'    => array('method' => 'checkApprovalDeciders',    'step' => 'approvals'),
		'quote-pricers'           => array('method' => 'checkQuotePricers',        'step' => 'quotes'),
		'ai-assistant-key'        => array('method' => 'checkAssistantKey',        'step' => 'assistant'),
		'payment-methods'         => array('method' => 'checkPaymentMethods',      'step' => 'shop'),
		'platform-groups'         => array('method' => 'checkPlatformGroups',      'step' => 'groups'),
		'groups-backfill'         => array('method' => 'checkGroupBackfill',       'step' => 'groups'),
		'unpayable-orders'        => array('method' => 'checkUnpayableOrders',     'step' => ''),
		'menu-items'              => array('method' => 'checkMenuItems',           'step' => 'menu'),
		// Shown on the dashboard's Health card instead (ConfigboxModelDashboard::getIssues()), so not twice;
		// it warns about the host, so passing it does not make the step done (decidesStep).
		'url-rewriting'           => array('method' => 'checkUrlRewriting',        'step' => 'procurement', 'dashboard' => false, 'decidesStep' => false),
	);

	/**
	 * @return string[] The keys of the items the store ignores
	 */
	public static function getIgnoredKeys() {

		$keys = json_decode((string) ConfigboxSystemVars::getVar(self::IGNORED_VAR), true);

		return is_array($keys) ? array_values(array_filter(array_map('strval', $keys))) : array();
	}

	/**
	 * @param string $key
	 * @param bool   $ignored
	 */
	public static function setIgnored($key, $ignored) {

		$key = preg_replace('/[^a-z0-9\-]/', '', strtolower((string) $key));

		if ($key === '') {
			return;
		}

		$keys = array_diff(self::getIgnoredKeys(), array($key));

		if ($ignored) {
			$keys[] = $key;
		}

		ConfigboxSystemVars::setVar(self::IGNORED_VAR, json_encode(array_values($keys)));
	}

	/**
	 * @return object[] Every item that is not in order, important ones first; each: key, level, title,
	 *                  problem, why, problemItems (label/text pairs), fixTask ('' or a dashboard task),
	 *                  fixLabel, fixLink ('' also where this admin may not open the screen), ignored
	 */
	public static function getItems() {

		$items = array();

		foreach (self::CHECKS as $key => $definition) {
			if (isset($definition['dashboard']) && $definition['dashboard'] === false) {
				continue;
			}
			$item = self::runCheck($key);
			if ($item) {
				$items[] = $item;
			}
		}

		$ignored = self::getIgnoredKeys();
		$skippedSteps = ConfigboxSetupAssistant::getSkippedSteps();

		foreach ($items as $item) {
			$item->ignored = in_array($item->key, $ignored, true);
			$item->skippedInAssistant = ($item->step !== '' && in_array($item->step, $skippedSteps, true));
		}

		usort($items, function ($a, $b) {
			return ($a->level === $b->level) ? 0 : (($a->level === ConfigboxSetupChecks::LEVEL_IMPORTANT) ? -1 : 1);
		});

		return $items;
	}

	/**
	 * Makes one check (the setup assistant shows each step's checks while it is on it).
	 *
	 * Not cheap for every key: document-currencies links documents to currencies as it checks
	 * (ConfigboxDocumentCurrency::backfill()), so ask for the keys you need, not for all of them.
	 *
	 * @param string $key One of the keys of CHECKS
	 * @return object|null The item, or null when all is well or the check does not apply here
	 */
	public static function runCheck($key) {

		if (!isset(self::CHECKS[$key])) {
			return null;
		}

		$method = self::CHECKS[$key]['method'];

		try {
			$item = self::$method();
		}
		catch (Exception $e) {
			KLog::log('Setup check '.$method.' failed: '.$e->getMessage(), 'error');
			$item = null;
		}

		if ($item) {
			$item->step = self::CHECKS[$key]['step'];
			$item->skippedInAssistant = false;
		}

		return $item;
	}

	/**
	 * @param string $step A setup assistant step
	 * @return string[] The keys of the checks that step sets up
	 */
	public static function getKeysOfStep($step) {
		$keys = array();
		foreach (self::CHECKS as $key => $definition) {
			if ($definition['step'] === $step) {
				$keys[] = $key;
			}
		}
		return $keys;
	}

	/**
	 * @param string $key
	 * @param string $level
	 * @param string $title
	 * @param string $problem
	 * @param string $why
	 * @return object
	 */
	protected static function item($key, $level, $title, $problem, $why) {
		$item = new stdClass();
		$item->key = $key;
		$item->level = $level;
		$item->title = $title;
		$item->problem = $problem;
		$item->why = $why;
		$item->problemItems = array();
		$item->fixTask = '';
		$item->fixLabel = '';
		$item->fixLink = '';
		$item->ignored = false;
		$item->step = '';
		$item->skippedInAssistant = false;
		return $item;
	}

	/**
	 * @param string $group The Settings group to open
	 * @return string
	 */
	protected static function settingsLink($group) {
		if (!ConfigboxBackOfficePermissions::mayOpenController('adminconfig')) {
			return '';
		}
		return ConfigboxCommerce2SettingsFields::getSettingsLink($group);
	}

	/**
	 * The link to a back-office screen, or '' for somebody who may not open it: a link that only leads to
	 * the refusal is no fix. The card then says who can do it (see the dashboard template).
	 *
	 * @param string $controllerName
	 * @param string $route
	 * @return string
	 */
	protected static function screenLink($controllerName, $route) {
		if (!ConfigboxBackOfficePermissions::mayOpenController($controllerName)) {
			return '';
		}
		return KLink::getRoute($route, false);
	}

	// ================================================================================================
	// The checks - each answers null when all is well or the check does not apply
	// ================================================================================================

	/**
	 * The addresses a purchasing system is given (/cbx-api/punchout/...) reach the shop only with the
	 * host's URL rewriting on (ConfigboxUrlRewritingHelper).
	 */
	protected static function checkUrlRewriting() {

		$status = ConfigboxUrlRewritingHelper::getStatus();

		if ($status['ok']) {
			return null;
		}

		$item = self::item('url-rewriting', self::LEVEL_IMPORTANT,
			KText::_('URL_REWRITING_TITLE', 'URL rewriting is switched off - purchasing systems, the advisor and the API cannot reach the shop'),
			ConfigboxUrlRewritingHelper::getProblemText($status).' '.ConfigboxUrlRewritingHelper::getFixText(),
			'');
		$item->fixLink = ConfigboxUrlRewritingHelper::getHelpUrl();
		$item->fixLabel = ($item->fixLink !== '') ? KText::_('URL_REWRITING_HOW', 'How to switch it on') : '';

		return $item;
	}

	protected static function checkStoreEmail() {

		$store = ConfigboxStoreHelper::getStoreRecord();

		if ($store && trim((string) $store->shopemailsales) !== '') {
			return null;
		}

		$item = self::item('store-email', self::LEVEL_IMPORTANT,
			KText::_('SETUP_CHECK_STORE_EMAIL_TITLE', 'The store has no sales e-mail address'),
			KText::_('SETUP_CHECK_STORE_EMAIL_PROBLEM', 'Email Sales under Store Information is empty.'),
			KText::_('SETUP_CHECK_STORE_EMAIL_WHY', 'Your copies of the e-mails about new orders and quote requests go to this address, and the store\'s e-mails are sent from it. Without it, nobody at the store hears of a new order.'));
		$item->fixLink = self::screenLink('adminshopdata', 'index.php?option=com_configbox&controller=adminshopdata');
		$item->fixLabel = KText::_('SETUP_CHECK_OPEN_STORE_INFORMATION', 'Open Store Information');

		return $item;
	}

	/**
	 * A kind of approval the store works with, and nobody who can decide it is told (3.8.162: the
	 * recipients are accounts, Settings > Approvals).
	 *
	 * @param string $type
	 * @return bool
	 */
	protected static function nobodyDecides($type) {
		return count(ConfigboxApprovalRecipients::getDeciders($type)) === 0;
	}

	protected static function checkPartnerRequests() {

		if (ConfigboxCommerce2Partner::isEnabled() == false || self::nobodyDecides(ConfigboxApprovals::TYPE_SALES_PARTNER) == false) {
			return null;
		}

		$item = self::item('notify-partner-requests', self::LEVEL_IMPORTANT,
			KText::_('SETUP_CHECK_PARTNER_REQUESTS_TITLE', 'Nobody is told about new sales partner requests'),
			KText::_('SETUP_CHECK_APPROVALS_PARTNER_PROBLEM', 'Under Approvals, Who decides names nobody who can decide sales partner requests.'),
			KText::_('SETUP_CHECK_PARTNER_REQUESTS_WHY', 'Companies that apply to become sales partners then only show in the list of account requests - and wait until somebody happens to look. The requests for company accounts and for AI agent use go to the same people unless you name others.'));
		$item->fixLink = self::settingsLink('approvals_start');
		$item->fixLabel = KText::_('SETUP_CHECK_OPEN_SETTING', 'Open the setting');

		return $item;
	}

	protected static function checkCompanyRequests() {

		if (ConfigboxCommerce2CustomerArea::offersCompanyAccounts() == false || ConfigboxCommerce2CustomerArea::isOnRequest() == false) {
			return null;
		}

		if (self::nobodyDecides(ConfigboxApprovals::TYPE_DIRECT_CUSTOMER) == false) {
			return null;
		}

		$item = self::item('notify-company-requests', self::LEVEL_IMPORTANT,
			KText::_('SETUP_CHECK_COMPANY_REQUESTS_TITLE', 'Nobody is told about new company account requests'),
			KText::_('SETUP_CHECK_APPROVALS_COMPANY_PROBLEM', 'Under Approvals, Who decides names nobody who can decide company account requests - neither for them nor for every kind.'),
			KText::_('SETUP_CHECK_COMPANY_REQUESTS_WHY', 'A customer who asks for a company account waits until you approve it. If the request reaches the wrong person, or nobody, the customer waits.'));

		$item->fixLink = self::settingsLink('approvals_start');
		$item->fixLabel = KText::_('SETUP_CHECK_OPEN_SETTING', 'Open the setting');

		return $item;
	}

	protected static function checkAgentNotices() {

		if (ConfigboxCommerce2Settings::isEnabled() == false || ConfigboxAgentAccess::isSwitchedOn() == false) {
			return null;
		}

		$types = array();

		if (ConfigboxAgentAccess::anyOnRequest()) {
			$types[] = ConfigboxApprovals::TYPE_AGENT_USE;
		}
		if (ConfigboxAgentAccess::holdsAgentOrders()) {
			$types[] = ConfigboxApprovals::TYPE_AGENT_ORDER;
		}

		$nobody = array_filter($types, function($type) {
			return ConfigboxSetupChecks::nobodyDecidesPublic($type);
		});

		if (!$nobody) {
			return null;
		}

		$item = self::item('notify-agent', self::LEVEL_IMPORTANT,
			KText::_('SETUP_CHECK_AGENT_TITLE', 'Nobody is told about AI agent requests and agent orders'),
			KText::_('SETUP_CHECK_APPROVALS_AGENT_PROBLEM', 'Under Approvals, Who decides names nobody who can decide them.'),
			KText::_('SETUP_CHECK_AGENT_WHY', 'Customers who ask to use an AI agent, and orders an agent placed that wait for your approval, wait for somebody at the store. Nobody told means they wait.'));

		$item->fixLink = self::settingsLink('approvals_start');
		$item->fixLabel = KText::_('SETUP_CHECK_OPEN_SETTING', 'Open the setting');

		return $item;
	}

	/**
	 * @param string $type
	 * @return bool
	 */
	public static function nobodyDecidesPublic($type) {
		return self::nobodyDecides($type);
	}

	/**
	 * The approvals permission held by no group but the Super Users: nobody but them can decide, and
	 * the recipients picker offers nobody else.
	 */
	protected static function checkApprovalsPermission() {

		$platform = KenedoPlatform::p();

		if (ConfigboxCommerce2Settings::isEnabled() == false || !method_exists($platform, 'isCapabilityGrantedToAnyGroup') || $platform->isCapabilityGrantedToAnyGroup(ConfigboxApprovals::CAPABILITY)) {
			return null;
		}

		$item = self::item('approvals-permission', self::LEVEL_RECOMMENDED,
			KText::_('SETUP_CHECK_APPROVALS_PERMISSION_TITLE', 'Only Super Users can decide approvals'),
			KText::_('SETUP_CHECK_APPROVALS_PERMISSION_PROBLEM', 'No user group has the permission Decide approvals.'),
			KText::_('SETUP_CHECK_APPROVALS_PERMISSION_WHY', 'Requests for accounts and orders that wait for the store are decided by the people who have this permission - in the back office and on the Approvals page of your website. Give it to the group "Store approvers" or to your staff\'s group under Options, Permissions.'));

		$item->fixLink = method_exists($platform, 'getPermissionsUrl') ? (string) $platform->getPermissionsUrl() : KLink::getRoute('index.php?option=com_config&view=component&component=com_configbox', false);
		$item->fixLabel = KText::_('SETUP_CHECK_APPROVALS_PERMISSION_FIX', 'Open the permissions');

		return $item;
	}

	/**
	 * Accounts listed in Settings › Approvals (or under People who price quotes) that cannot act: blocked,
	 * or no longer on the website. Since 3.8.285 only accounts decide - the e-mail-only addresses this
	 * check listed before are gone.
	 */
	protected static function checkApprovalDeciders() {

		if (ConfigboxCommerce2Settings::isEnabled() == false) {
			return null;
		}

		$item = self::item('approvals-recipients', self::LEVEL_RECOMMENDED,
			KText::_('SETUP_CHECK_APPROVALS_ACCOUNTS_TITLE', 'Some people named to decide approvals cannot sign in'),
			KText::_('SETUP_CHECK_APPROVALS_ACCOUNTS_PROBLEM', 'These accounts are listed to decide requests or price quotes, but are blocked or no longer on your website:'),
			KText::_('SETUP_CHECK_APPROVALS_ACCOUNTS_WHY', 'They get no e-mail and cannot decide. Remove them from the list, or unblock their accounts.'));

		$ids = array_merge(ConfigboxApprovalRecipients::getListedUserIds(), array_map('strval', ConfigboxQuotePricing::getAccountIds()));

		foreach (array_unique($ids) as $userId) {
			$account = ConfigboxApprovalRecipients::getAccount($userId);
			if (!$account) {
				$item->problemItems['account-'.$userId] = array('label' => '#'.$userId, 'text' => KText::_('SETUP_CHECK_APPROVALS_ACCOUNT_GONE', 'no longer on the website'));
			}
			elseif ($account->blocked) {
				$item->problemItems['account-'.$userId] = array('label' => ConfigboxApprovalRecipients::getAccountLabel($account), 'text' => KText::_('SETUP_CHECK_APPROVALS_ACCOUNT_BLOCKED', 'blocked'));
			}
		}

		if (!$item->problemItems) {
			return null;
		}

		$item->fixLink = self::settingsLink('approvals_start');
		$item->fixLabel = KText::_('SETUP_CHECK_OPEN_SETTING', 'Open the setting');

		return $item;
	}

	/**
	 * Quotes can wait for prices (manual pricing), but nobody is told: no accounts chosen under "Who
	 * prices requested quotes" - the regional sales managers are told only where there is one.
	 */
	protected static function checkQuotePricers() {

		if (ConfigboxCommerce2Settings::isEnabled() == false) {
			return null;
		}

		$definition = ConfigboxApprovals::getType(ConfigboxApprovals::TYPE_PRICE_RELEASE);

		if (!$definition || !$definition['inUse'] || ConfigboxQuotePricing::getAccountIds()) {
			return null;
		}

		$item = self::item('quote-pricers', self::LEVEL_RECOMMENDED,
			KText::_('SETUP_CHECK_QUOTE_PRICERS_TITLE', 'Nobody is told about quotes that wait for prices'),
			KText::_('SETUP_CHECK_QUOTE_PRICERS_PROBLEM', 'Under Quotes, Who prices requested quotes names no account.'),
			KText::_('SETUP_CHECK_QUOTE_PRICERS_WHY', 'Quotes with manual pricing reach the customer only once somebody releases their prices. Choose the people who price them - they get an e-mail with a button to the quote. Regional sales managers are told about their own partners\' quotes, where the setting says so; everything else goes to the people chosen.'));

		$item->fixLink = self::settingsLink('quotes_start');
		$item->fixLabel = KText::_('SETUP_CHECK_OPEN_SETTING', 'Open the setting');

		return $item;
	}

	/**
	 * An AI assistant is switched on (configurator advisor or product finder) and there is no API key:
	 * its panel stays hidden, and the owner thinks the store has an assistant.
	 */
	protected static function checkAssistantKey() {

		$settings = ConfigboxChatAdvisorHelper::getSettings();

		if ((empty($settings['enabled']) && empty($settings['catalogEnabled'])) || ConfigboxAiGateway::isUsable($settings['model'])) {
			return null;
		}

		$route = ConfigboxAiModels::resolve($settings['model']);
		$providerName = $route ? $route['provider']['name'] : $settings['model'];

		$item = self::item('ai-assistant-key', self::LEVEL_IMPORTANT,
			KText::_('SETUP_CHECK_AI_PROVIDER_KEY_TITLE', 'The AI assistant is switched on but has no API key'),
			sprintf(KText::_('SETUP_CHECK_AI_PROVIDER_KEY_PROBLEM', 'Under AI providers, the key for %s is empty - the provider of the assistant\'s model.'), $providerName),
			KText::_('SETUP_CHECK_AI_PROVIDER_KEY_WHY', 'Without the key the assistant cannot answer, so its panel stays hidden from your visitors. Enter the key of your account with that provider, or choose a model of a provider whose key you have entered.'));
		$item->fixLink = self::settingsLink('ai_providers_start');
		$item->fixLabel = KText::_('SETUP_CHECK_OPEN_SETTING', 'Open the setting');

		return $item;
	}

	/**
	 * The owner said in the setup assistant that the store sells straight from the cart, ConfigBox runs
	 * the checkout, and no payment method is published: customers get to checkout and cannot pay.
	 * Only asked when the assistant's choice says so - a store that only sends quotes needs none.
	 */
	protected static function checkPaymentMethods() {

		if (!in_array(ConfigboxSetupAssistant::FEATURE_SHOP, ConfigboxSetupAssistant::getChosenFeatures(), true) || ConfigboxCommerce2Settings::hostOwnsCheckout()) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `#__configbox_payment_methods` WHERE `published` = '1'");

		if ((int) $db->loadResult() > 0) {
			return null;
		}

		$item = self::item('payment-methods', self::LEVEL_IMPORTANT,
			KText::_('SETUP_CHECK_PAYMENT_METHODS_TITLE', 'Customers cannot pay: no payment method is published'),
			KText::_('SETUP_CHECK_PAYMENT_METHODS_PROBLEM', 'The store has no published payment method.'),
			KText::_('SETUP_CHECK_PAYMENT_METHODS_WHY', 'You said your store sells straight from the cart. At checkout, customers choose how to pay from your payment methods - with none published, they cannot finish an order.'));
		$item->fixLink = self::screenLink('adminpaymentmethods', 'index.php?option=com_configbox&controller=adminpaymentmethods');
		$item->fixLabel = KText::_('SETUP_CHECK_OPEN_PAYMENT_METHODS', 'Open the payment methods');

		return $item;
	}

	/**
	 * Accounts the group backfill could not place with certainty - listed so somebody who knows puts them.
	 */
	protected static function checkGroupBackfill() {

		if (ConfigboxCommerce2Settings::isEnabled() == false || ConfigboxSetupGroups::isAvailable() == false) {
			return null;
		}

		// Live: who was put into one of the store's groups since the run is no longer listed.
		$unplaced = ConfigboxGroupBackfill::getUnplacedAccounts();

		if (!$unplaced) {
			return null;
		}

		$item = self::item('groups-backfill', self::LEVEL_RECOMMENDED,
			sprintf(KText::_('SETUP_CHECK_BACKFILL_TITLE', '%d accounts are in no group of your shop'), count($unplaced)),
			KText::_('SETUP_CHECK_BACKFILL_PROBLEM', 'When the groups were set up, these accounts had no quote, order, saved address or company in the shop, so they were left as they are:'),
			KText::_('SETUP_CHECK_BACKFILL_WHY', 'They may be readers of your website, or customers from before the shop. Put the customers among them into the group Direct customers (or Sales partners) yourself, in the website\'s user list. Everybody who signs in or orders later is put into their group by the shop.'));

		foreach (array_slice($unplaced, 0, 20) as $account) {
			$item->problemItems['account-'.$account['id']] = array('label' => (string) $account['name'], 'text' => (string) $account['email']);
		}

		if (count($unplaced) > 20) {
			$item->problemItems['account-more'] = array('label' => '', 'text' => sprintf(KText::_('SETUP_CHECK_BACKFILL_MORE', 'and %d more - the command configbox:groups:backfill --dry-run lists them all.'), count($unplaced) - 20));
		}

		$item->fixLink = method_exists(KenedoPlatform::p(), 'getUserListUrl') ? (string) KenedoPlatform::p()->getUserListUrl() : KLink::getRoute('index.php?option=com_users&view=users', false);
		$item->fixLabel = KText::_('SETUP_CHECK_BACKFILL_FIX', 'Open the user list');

		return $item;
	}

	/**
	 * Quotes, orders and payments whose ISO code the store has no currency for (left by the update that gave
	 * documents a currency id, ConfigboxDocumentCurrency::backfill()): their amounts print with the code
	 * they were made in, but nothing can tell which of the store's currencies they are in.
	 */
	protected static function checkDocumentCurrencies() {

		$result = ConfigboxDocumentCurrency::backfill();

		if (!$result['unmapped']) {
			return null;
		}

		$item = self::item('document-currencies', self::LEVEL_IMPORTANT,
			KText::_('SETUP_CHECK_DOC_CURRENCY_TITLE', 'Quotes or orders are in a currency the store does not have'),
			KText::_('SETUP_CHECK_DOC_CURRENCY_PROBLEM', 'These documents name a currency code that matches none of your currencies:'),
			KText::_('SETUP_CHECK_DOC_CURRENCY_WHY', 'Every quote, order and payment refers to one of your currencies. These were made in a currency that has been deleted or renamed since. Their amounts still print with the code they were made in. Add a currency with that code (it can stay disabled) and they are linked to it on the next visit to this page.'));

		$labels = array('#__cbx_quote' => KText::_('SETUP_CHECK_DOC_CURRENCY_QUOTES', 'Quotes'), '#__cbx_order' => KText::_('SETUP_CHECK_DOC_CURRENCY_ORDERS', 'Orders'), '#__cbx_payment' => KText::_('SETUP_CHECK_DOC_CURRENCY_PAYMENTS', 'Payments'));

		foreach ($result['unmapped'] as $table => $codes) {
			foreach ($codes as $code => $count) {
				$item->problemItems[$table.'-'.$code] = array('label' => (isset($labels[$table]) ? $labels[$table] : $table).' '.($code !== '' ? $code : '-'), 'text' => (string) (int) $count);
			}
		}

		$item->fixLink = KLink::getRoute('index.php?option=com_configbox&controller=currencies', false);
		$item->fixLabel = KText::_('SETUP_CHECK_OPEN_CURRENCIES', 'Open the currencies');

		return $item;
	}

	/**
	 * Preferred currencies the store has disabled since - those companies and customers see the default
	 * currency now.
	 */
	protected static function checkPreferredCurrencies() {

		$rows = ConfigboxDocumentCurrency::getDisabledPreferences();

		if (!$rows) {
			return null;
		}

		$item = self::item('preferred-currencies', self::LEVEL_RECOMMENDED,
			KText::_('SETUP_CHECK_PREF_CURRENCY_TITLE', 'Customers prefer a currency you disabled'),
			KText::_('SETUP_CHECK_PREF_CURRENCY_PROBLEM', 'These companies and customers chose a currency that is disabled now:'),
			KText::_('SETUP_CHECK_PREF_CURRENCY_WHY', 'They see prices in the store\'s default currency until the currency is enabled again or they choose another one. Their quotes and orders keep the currency they were made in.'));

		$kinds = array(
			'company'  => KText::_('SETUP_CHECK_PREF_CURRENCY_COMPANY', 'Company'),
			'customer' => KText::_('SETUP_CHECK_PREF_CURRENCY_CUSTOMER', 'Customer of a sales partner'),
			'account'  => KText::_('SETUP_CHECK_PREF_CURRENCY_ACCOUNT', 'Customer account'),
		);

		foreach ($rows as $row) {
			$item->problemItems[$row['kind'].'-'.$row['id']] = array('label' => ($row['name'] !== '' ? $row['name'] : '#'.$row['id']), 'text' => $kinds[$row['kind']].', '.$row['currency']);
		}

		$item->fixLink = KLink::getRoute('index.php?option=com_configbox&controller=currencies', false);
		$item->fixLabel = KText::_('SETUP_CHECK_OPEN_CURRENCIES', 'Open the currencies');

		return $item;
	}

	/**
	 * Unpaid orders that cannot be paid online any more: their payment method was deleted or now runs on
	 * another payment connector. Orders keep no payment credentials (3.8.200), so the connector has
	 * nothing to charge them with.
	 */
	protected static function checkUnpayableOrders() {

		$orders = ConfigboxPaymentSecrets::getUnpayableOrders(21);

		if (!$orders) {
			return null;
		}

		$item = self::item('unpayable-orders', self::LEVEL_RECOMMENDED,
			KText::_('SETUP_CHECK_UNPAYABLE_TITLE', 'Unpaid orders whose payment method is gone'),
			KText::_('SETUP_CHECK_UNPAYABLE_PROBLEM', 'These orders are not paid yet, and the payment method the customer chose was deleted or now uses another payment service:'),
			KText::_('SETUP_CHECK_UNPAYABLE_WHY', 'Orders do not keep copies of your payment keys - the shop reads them from the payment method when a customer pays. Without the method, these customers cannot pay online. Ask them to pay another way, or cancel the orders.'));

		foreach (array_slice($orders, 0, 20) as $order) {
			$text = ($order->live_connector === null)
				? KText::_('SETUP_CHECK_UNPAYABLE_DELETED', 'payment method deleted')
				: KText::_('SETUP_CHECK_UNPAYABLE_MOVED', 'payment method uses another payment service now');
			$item->problemItems['order-'.(int) $order->id] = array('label' => sprintf(KText::_('SETUP_CHECK_UNPAYABLE_ORDER', 'Order %d'), (int) $order->id), 'text' => $text);
		}

		if (count($orders) > 20) {
			$item->problemItems['order-more'] = array('label' => '', 'text' => KText::_('SETUP_CHECK_UNPAYABLE_MORE', 'and more - filter the order list by status to see them all.'));
		}

		$item->fixLink = self::screenLink('adminorders', 'index.php?option=com_configbox&controller=adminorders');
		$item->fixLabel = KText::_('SETUP_CHECK_OPEN_ORDERS', 'Open the orders');

		return $item;
	}

	protected static function checkPartnerOrderPricing() {

		if (ConfigboxCommerce2Settings::isEnabled() == false || ConfigboxCommerce2Partner::isEnabled() == false) {
			return null;
		}

		$partners = ConfigboxCommerce2Partner::getPartnersWithOrderPricingConflict();

		if (!$partners) {
			return null;
		}

		$item = self::item('partner-order-pricing', self::LEVEL_IMPORTANT,
			KText::_('SETUP_CHECK_PARTNER_ORDER_PRICING_TITLE', 'Sales partners may place orders, but get their prices on request'),
			KText::_('SETUP_CHECK_PARTNER_ORDER_PRICING_PROBLEM', 'These sales partners are allowed to order, while their quotes are priced on request:'),
			KText::_('SETUP_CHECK_PARTNER_ORDER_PRICING_WHY', 'A sales partner whose prices come on request cannot order straight from the cart - it gets no Add to cart and orders only by accepting a quote once you released its prices. Its record says it may place orders, which reads like more. If that is what you want, ignore this item; to let it order from the cart, let its quotes be calculated right away.'));

		$modes = ConfigboxCommerceEnums::quotePricingMode();

		foreach ($partners as $partner) {

			$groupId = !empty($partner->customer_group_id) ? (int) $partner->customer_group_id : 0;
			$group = $groupId ? ConfigboxUserHelper::getGroupData($groupId) : null;

			if ($group && empty($group->enable_see_pricing)) {
				$why = sprintf(KText::_('SETUP_CHECK_PARTNER_ORDER_PRICING_GROUP', 'its customer group %s may not see prices'), (string) $group->title);
			}
			elseif ($partner->pricing_mode === 'on_request') {
				$why = sprintf(KText::_('SETUP_CHECK_PARTNER_ORDER_PRICING_OWN', 'its own setting: %s'), $modes['on_request']);
			}
			else {
				$why = sprintf(KText::_('SETUP_CHECK_PARTNER_ORDER_PRICING_STORE', 'the store setting: %s'), $modes['on_request']);
			}

			$item->problemItems['partner-'.(int) $partner->id] = array('label' => (string) $partner->company_name, 'text' => $why);
		}

		$item->fixLink = KLink::getRoute('index.php?option=com_configbox&controller=companies&filter_company$company_type='.ConfigboxCommerce2Company::TYPE_SALES_PARTNER, false);
		$item->fixLabel = KText::_('SETUP_CHECK_OPEN_PARTNERS', 'Open the sales partners');

		return $item;
	}

	protected static function checkPlatformGroups() {

		if (ConfigboxCommerce2Settings::isEnabled() == false || ConfigboxSetupGroups::isAvailable() == false) {
			return null;
		}

		$missing = ConfigboxSetupGroups::getMissingRoles();
		$outside = ConfigboxSetupGroups::getManagersOutsideGroup();
		$missingParent = ConfigboxSetupGroups::getMissingParentRoles();
		$missingLevels = ConfigboxSetupGroups::getMissingLevels();

		if (!$missing && !$outside && !$missingLevels) {
			return null;
		}

		$item = self::item('platform-groups', self::LEVEL_RECOMMENDED,
			$missing
				? KText::_('SETUP_CHECK_GROUPS_TITLE', 'User groups for your kinds of account are missing')
				: KText::_('SETUP_CHECK_GROUPS_MANAGERS_TITLE', 'Regional sales managers are not in their user group'),
			KText::_('SETUP_CHECK_GROUPS_PROBLEM', 'These are missing:'),
			KText::_('SETUP_CHECK_GROUPS_WHY', 'With a group per kind of account you can show each kind its own pages, menus and modules, and see in the website\'s user list who is who. New accounts are put into their group when they sign in. A regional sales manager in their group sees only their own sales partners and never the settings.'));

		foreach ($missing as $role) {
			$item->problemItems['group-'.$role] = array('label' => ConfigboxSetupGroups::getTitle($role), 'text' => ConfigboxSetupGroups::getPurpose($role));
		}

		// A group the install could not make: its parent (Registered) is not there.
		foreach ($missingParent as $role) {
			if (isset($item->problemItems['group-'.$role])) {
				$item->problemItems['group-'.$role]['text'] .= ' '.KText::_('SETUP_CHECK_GROUPS_NO_PARENT', 'It could not be made: the group Registered, which it belongs under, is not there. Make a group for accounts that sign in to the website (or set "New User Registration Group" in the user options), then create the missing groups here.');
			}
		}

		foreach ($missingLevels as $role) {
			$item->problemItems['level-'.$role] = array('label' => sprintf(KText::_('SETUP_CHECK_LEVEL_LABEL', 'Access level %s'), ConfigboxSetupGroups::getLevelTitle($role)), 'text' => KText::_('SETUP_CHECK_LEVEL_TEXT', 'Shows a menu item to this kind of account only.'));
		}

		foreach ($outside as $manager) {
			$item->problemItems['manager-'.(int) $manager->id] = array(
				'label' => (string) $manager->name,
				'text' => sprintf(KText::_('SETUP_CHECK_GROUPS_MANAGER_OUTSIDE', 'is not in the group %s.'), KenedoPlatform::p()->getPlatformGroupTitle(ConfigboxSetupGroups::getGroupId('managers'))),
			);
		}

		$item->fixTask = 'createPlatformGroups';
		$item->fixLabel = $missing
			? KText::_('SETUP_CHECK_GROUPS_FIX', 'Create the missing groups')
			: KText::_('SETUP_CHECK_GROUPS_FIX_MANAGERS', 'Put them in their group');

		return $item;
	}

	protected static function checkMenuItems() {

		if (ConfigboxSetupMenu::isAvailable() == false) {
			return null;
		}

		$missing = ConfigboxSetupMenu::getMissing();

		if (!$missing) {
			return null;
		}

		$item = self::item('menu-items', self::LEVEL_RECOMMENDED,
			KText::_('SETUP_CHECK_MENU_TITLE', 'Pages of the shop are missing from the menu'),
			KText::_('SETUP_CHECK_MENU_PROBLEM', 'The website\'s menus have no item for:'),
			KText::_('SETUP_CHECK_MENU_WHY', 'Visitors find the cart, the sign-in page and the areas of your shop through the menu. A page that is in no menu is only reached by a link somebody sends.'));

		$languages = array();
		$hostLanguages = KenedoPlatform::p()->getLanguages();

		foreach ($missing as $page) {
			$tag = $page['language'];
			// Name the language as the site does ("German"), not by its tag
			$languages[$page['key']][] = ($tag === '*') ? '' : (!empty($hostLanguages[$tag]->label) ? (string) $hostLanguages[$tag]->label : $tag);
		}

		foreach ($languages as $key => $tags) {
			$tags = array_filter($tags);
			$item->problemItems['menu-'.$key] = array(
				'label' => ConfigboxSetupMenu::getTitle($key),
				'text' => $tags ? sprintf(KText::_('SETUP_CHECK_MENU_LANGUAGES', 'in %s'), implode(', ', $tags)) : KText::_('SETUP_CHECK_MENU_ALL_LANGUAGES', 'in the main menu'),
			);
		}

		$item->fixTask = 'createMenuItems';
		$item->fixLabel = KText::_('SETUP_CHECK_MENU_FIX', 'Create the missing menu items');

		return $item;
	}

}
