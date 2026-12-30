<?php

use Rovexo\CbxCore\Access\Staff\Readiness\StuckRequests;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\OnlyWhere;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Platform\Urls;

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
 *   store-website             Recommended Store Information names another website than the one the shop runs on (after
 *                                        a move). Not on a test copy of a live shop, nor where only the subdomain differs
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
 *   second-administrator      Recommended one full administrator only: nobody else could reset their sign-in
 *   menu-items                Recommended the site's menus have no item for a storefront page, per
 *                                        language (one click)
 *   ai-assistant-key          Important  an AI assistant is switched on and has no API key
 *   payment-methods           Important  the setup assistant was told the store sells from the cart, ConfigBox
 *                                        runs the checkout, and no payment method is published
 *   privacy-page              Recommended the privacy policy page chosen in Settings (the site's own page, ConfigBox's
 *                                        text, an address) is not there, so another one is linked - or none at all
 *                                        (Important then) (ConfigboxPrivacyLinks::getFallback())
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
	// 'field': on its step of the setup assistant the item points to this field ("Fill it in") instead of its link away
	const CHECKS = array(
		'store-email'             => array('method' => 'checkStoreEmail',          'step' => 'business', 'field' => 'shopemailsales'),
		'store-website'           => array('method' => 'checkStoreWebsite',        'step' => 'business', 'decidesStep' => false, 'field' => 'shopwebsite'),
		'site-address'            => array('method' => 'checkSiteAddress',         'step' => ''),
		// Legal and tax (package S): a missing legal text, and the reminders of compliance steps set up later
		'legal-texts'             => array('method' => 'checkLegalTexts',          'step' => 'legal'),
		'compliance-country'      => array('method' => 'checkLaterCountry',        'step' => 'country',  'decidesStep' => false),
		'compliance-legal'        => array('method' => 'checkLaterLegal',          'step' => 'legal',    'decidesStep' => false),
		'compliance-eutax'        => array('method' => 'checkLaterEuTax',          'step' => 'eutax',    'decidesStep' => false),
		'compliance-invoices'     => array('method' => 'checkLaterInvoices',       'step' => 'invoices', 'decidesStep' => false),
		'compliance-privacy'      => array('method' => 'checkLaterPrivacy',        'step' => 'privacy',  'decidesStep' => false),
		'notify-partner-requests' => array('method' => 'checkPartnerRequests',     'step' => 'roles'),
		'notify-company-requests' => array('method' => 'checkCompanyRequests',     'step' => 'roles'),
		'notify-agent'            => array('method' => 'checkAgentNotices',        'step' => 'roles'),
		'partner-order-pricing'   => array('method' => 'checkPartnerOrderPricing', 'step' => 'partners'),
		'document-currencies'     => array('method' => 'checkDocumentCurrencies',  'step' => 'prices', 'decidesStep' => false),
		'preferred-currencies'    => array('method' => 'checkPreferredCurrencies', 'step' => 'prices', 'decidesStep' => false),
		'approvals-permission'    => array('method' => 'checkApprovalsPermission', 'step' => 'roles'),
		'approvals-recipients'    => array('method' => 'checkApprovalDeciders',    'step' => 'roles'),
		'second-administrator'    => array('method' => 'checkSecondAdministrator', 'step' => 'roles', 'decidesStep' => false),
		'quote-pricers'           => array('method' => 'checkQuotePricers',        'step' => 'roles'),
		'ai-assistant-key'        => array('method' => 'checkAssistantKey',        'step' => 'assistant'),
		'payment-methods'         => array('method' => 'checkPaymentMethods',      'step' => 'shop'),
		'platform-groups'         => array('method' => 'checkPlatformGroups',      'step' => 'accounts'),
		'groups-backfill'         => array('method' => 'checkGroupBackfill',       'step' => 'accounts'),
		'unpayable-orders'        => array('method' => 'checkUnpayableOrders',     'step' => ''),
		'menu-items'              => array('method' => 'checkMenuItems',           'step' => 'menu'),
		'eu-oss'                  => array('method' => 'checkEuOss',               'step' => 'eutax'),
		'privacy-page'            => array('method' => 'checkPrivacyPage',         'step' => 'privacy', 'decidesStep' => false, 'field' => 'privacy_policy_source'),
		'eu-rate-gaps'            => array('method' => 'checkEuRateGaps',          'step' => 'eutax'),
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
		// A legal text (ConfigboxSetupLegalTexts key) that fixes it: the setup assistant opens it in its editor dialog
		$item->legalText = '';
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
	 * @return string Permissions, Who handles what
	 */
	protected static function handlesLink() {
		return self::screenLink('adminpermissions', 'index.php?option=com_configbox&controller=adminpermissions&screen=handles');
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
			KText::_('URL_REWRITING_TITLE', 'URL rewriting is switched off – purchasing systems, the advisor and the API cannot reach the shop'),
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
			KText::_('SETUP_CHECK_STORE_EMAIL_WHY', 'Your copies of the e-mails about new orders and quote requests go to this address, and the store’s e-mails are sent from it. Without it, nobody at the store hears of a new order.'));
		$item->fixLink = self::screenLink('adminshopdata', 'index.php?option=com_configbox&controller=adminshopdata');
		$item->fixLabel = KText::_('SETUP_CHECK_OPEN_STORE_INFORMATION', 'Open Store Information');

		return $item;
	}

	/**
	 * The setting "Shop address" names another address than the one the shop is open under: after a move, or on a copy
	 * of the shop, the links in the e-mails of scheduled jobs would lead to the other one. A `www.` does not count.
	 * Only where the setting is asked for (OnlyWhere::SHOP_ADDRESS_IS_ASKED).
	 */
	protected static function checkSiteAddress() {

		if (!Cbx::get(OnlyWhere::class)->is(OnlyWhere::SHOP_ADDRESS_IS_ASKED)) {
			return null;
		}

		$enteredHost = self::getHostOf(Cbx::get(\Rovexo\CbxCore\Store\SiteAddress::class)->getEntered());
		$shopHost = self::getHostOf((string) KenedoPlatform::p()->getUrlBase());

		if ($enteredHost === '' || $shopHost === '') {
			return null;
		}

		// A store with several addresses names them all here
		$ownHosts = array($shopHost);
		KenedoObserver::triggerEvent('onConfigboxGetShopHosts', array(&$ownHosts));

		foreach ($ownHosts as $host) {
			if (preg_replace('#^www\.#', '', self::getHostOf((string) $host)) === preg_replace('#^www\.#', '', $enteredHost)) {
				return null;
			}
		}

		$item = self::item('site-address', self::LEVEL_RECOMMENDED,
			KText::_('CBX_SITE_ADDRESS_CHECK_TITLE', 'Links in some e-mails lead to another address'),
			sprintf(KText::_('CBX_SITE_ADDRESS_CHECK_PROBLEM', 'Shop address in the settings is %s, but your shop runs on %s.'), $enteredHost, $shopHost),
			KText::_('CBX_SITE_ADDRESS_CHECK_WHY', 'E-mails that your server sends by itself, such as reminders, link to the address in the settings. After a move to another domain, and on a copy of your shop, it has to be changed by hand. If the other address is right, ignore this.'));
		$item->fixLink = self::settingsLink('site_address_start');
		$item->fixLabel = KText::_('SETUP_CHECK_OPEN_SETTING', 'Open the setting');

		return $item;
	}

	/**
	 * Store Information names another website than the one the shop runs on: after a move the old address stays there,
	 * and e-mails and legal texts go on showing it. Silent where the field is empty, where only the subdomain differs,
	 * and on a test copy that names the live shop.
	 */
	protected static function checkStoreWebsite() {

		$store = ConfigboxStoreHelper::getStoreRecord();
		$website = $store ? trim((string) $store->shopwebsite) : '';
		$websiteHost = self::getHostOf($website);
		$shopHost = self::getHostOf((string) KenedoPlatform::p()->getUrlBase());

		if ($websiteHost === '' || $shopHost === '') {
			return null;
		}

		// A store with several addresses names them all here
		$ownHosts = array($shopHost);
		KenedoObserver::triggerEvent('onConfigboxGetShopHosts', array(&$ownHosts));

		foreach ($ownHosts as $host) {
			if (self::getMainDomain(self::getHostOf((string) $host)) === self::getMainDomain($websiteHost)) {
				return null;
			}
		}

		if (ConfigboxLicense::isDevelopmentHost($shopHost) && !ConfigboxLicense::isDevelopmentHost($websiteHost)) {
			return null;
		}

		$item = self::item('store-website', self::LEVEL_RECOMMENDED,
			KText::_('SETUP_CHECK_STORE_WEBSITE_TITLE', 'Store Information names another website'),
			sprintf(KText::_('SETUP_CHECK_STORE_WEBSITE_PROBLEM', 'Shop Website under Store Information is %s, but your shop runs on %s.'), $websiteHost, $shopHost),
			KText::_('SETUP_CHECK_STORE_WEBSITE_WHY', 'Your e-mails and legal texts show this address to customers. After a move it has to be changed by hand. If the other address is right, ignore this.'));
		$item->fixLink = self::screenLink('adminshopdata', 'index.php?option=com_configbox&controller=adminshopdata');
		$item->fixLabel = KText::_('SETUP_CHECK_OPEN_STORE_INFORMATION', 'Open Store Information');

		return $item;
	}

	/**
	 * @param string $address A URL, or a host with or without a path
	 * @return string The host in lower case (an international name in its ASCII form), '' when there is none
	 */
	protected static function getHostOf($address) {

		$address = trim((string) $address);

		if ($address === '') {
			return '';
		}

		$host = parse_url(preg_match('#^[a-z][a-z0-9+.\-]*://#i', $address) ? $address : 'http://'.ltrim($address, '/'), PHP_URL_HOST);
		$host = strtolower(rtrim((string) $host, '.'));

		if ($host !== '' && preg_match('/[^\x00-\x7f]/', $host) && function_exists('idn_to_ascii')) {
			$ascii = idn_to_ascii($host);
			$host = $ascii ? $ascii : $host;
		}

		return $host;
	}

	/**
	 * @param string $host
	 * @return string The host without its subdomains (shop.example.com and www.example.com: example.com; shop.example.co.uk:
	 *                example.co.uk); an IP address or a single name as it is
	 */
	protected static function getMainDomain($host) {

		if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) {
			return $host;
		}

		$labels = explode('.', $host);
		$count = count($labels);

		// co.uk, com.au: a short second level under a country's domain belongs to the ending
		$keep = ($count > 2 && strlen($labels[$count - 1]) === 2 && strlen($labels[$count - 2]) <= 3) ? 3 : 2;

		return implode('.', array_slice($labels, -$keep));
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
			KText::_('SETUP_CHECK_HANDLES_PARTNER', 'Under Permissions, Who handles what names nobody who can decide sales partner requests.'),
			KText::_('SETUP_CHECK_PARTNER_REQUESTS_WHY', 'Companies that apply to become sales partners then only show in the list of account requests – and wait until somebody happens to look. The requests for company accounts and for AI agent use go to the same people unless you name others.'));
		$item->fixLink = self::handlesLink();
		$item->fixLabel = KText::_('SETUP_CHECK_OPEN_HANDLES', 'Open Who handles what');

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
			KText::_('SETUP_CHECK_HANDLES_COMPANY', 'Under Permissions, Who handles what names nobody who can decide company account requests – neither for them nor for every kind.'),
			KText::_('SETUP_CHECK_COMPANY_REQUESTS_WHY', 'A customer who asks for a company account waits until you approve it. If the request reaches the wrong person, or nobody, the customer waits.'));

		$item->fixLink = self::handlesLink();
		$item->fixLabel = KText::_('SETUP_CHECK_OPEN_HANDLES', 'Open Who handles what');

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
			KText::_('SETUP_CHECK_HANDLES_AGENT', 'Under Permissions, Who handles what names nobody who can decide them.'),
			KText::_('SETUP_CHECK_AGENT_WHY', 'Customers who ask to use an AI agent, and orders an agent placed that wait for your approval, wait for somebody at the store. Nobody told means they wait.'));

		$item->fixLink = self::handlesLink();
		$item->fixLabel = KText::_('SETUP_CHECK_OPEN_HANDLES', 'Open Who handles what');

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

		if (ConfigboxCommerce2Settings::isEnabled() == false || !method_exists($platform, 'isCapabilityGrantedToAnyGroup') || $platform->isCapabilityGrantedToAnyGroup(ConfigboxApprovals::CAPABILITY) !== false) {
			return null;
		}

		$item = self::item('approvals-permission', self::LEVEL_RECOMMENDED,
			KText::_('SETUP_CHECK_NO_APPROVER_TITLE', 'Only full administrators can decide requests'),
			KText::_('SETUP_CHECK_NO_APPROVER_PROBLEM', 'No role has the right Approve accounts.'),
			KText::_('SETUP_CHECK_NO_APPROVER_WHY', 'Account requests and what else waits for the store are decided in the back office and on the Approvals page of your website. Give the right to a role, or name people under Who handles what.'));

		$item->fixLink = self::screenLink('adminpermissions', 'index.php?option=com_configbox&controller=adminpermissions');
		$item->fixLabel = KText::_('PERMISSIONS_NOTICE_OPEN', 'Open Permissions');

		return $item;
	}

	/**
	 * People named under Permissions, Who handles what, who cannot act: blocked, gone, or something they need is missing
	 * (Access\Staff\Readiness\ReadyCheck). Important while requests wait that nobody else is told about.
	 */
	protected static function checkApprovalDeciders() {

		if (ConfigboxCommerce2Settings::isEnabled() == false) {
			return null;
		}

		$unready = Cbx::get(StuckRequests::class)->getUnready();

		if (!$unready) {
			return null;
		}

		$stuck = Cbx::get(StuckRequests::class)->getStuck();

		$item = self::item('approvals-recipients', $stuck ? self::LEVEL_IMPORTANT : self::LEVEL_RECOMMENDED,
			$stuck ? KText::_('SETUP_CHECK_STUCK_TITLE', 'Requests wait, and nobody who is told about them can act') : KText::_('SETUP_CHECK_UNREADY_TITLE', 'Some people who handle requests cannot do it yet'),
			KText::_('SETUP_CHECK_UNREADY_PROBLEM', 'Named under Who handles what, but something is missing:'),
			KText::_('SETUP_CHECK_UNREADY_WHY', 'Requests given to them may wait. The page of each person under Permissions, People says what is missing and how to put it in place. Or name somebody else.'));

		foreach ($stuck as $label => $count) {
			$item->problemItems['stuck-'.md5($label)] = array('label' => $label, 'text' => sprintf(KText::_('SETUP_CHECK_STUCK_COUNT', 'waiting: %s'), $count));
		}

		foreach ($unready as $accountId => $person) {
			$item->problemItems['account-'.$accountId] = array('label' => $person['name'], 'text' => $person['why']);
		}

		$item->fixLink = self::handlesLink();
		$item->fixLabel = KText::_('SETUP_CHECK_OPEN_HANDLES', 'Open Who handles what');

		return $item;
	}

	/**
	 * One full administrator only: nobody else could reset their sign-in when they lose their passkey or app.
	 */
	protected static function checkSecondAdministrator() {

		if (Cbx::get(StaffRights::class)->hasRoles() == false) {
			return null;
		}

		$full = array_filter(Cbx::get(StaffRights::class)->listPeople(), function($person) {
			return $person->isFull && !$person->isBlocked;
		});

		if (count($full) !== 1) {
			return null;
		}

		$item = self::item('second-administrator', self::LEVEL_RECOMMENDED,
			KText::_('SETUP_CHECK_SECOND_ADMIN_TITLE', 'Your store has only one full administrator'),
			sprintf(KText::_('SETUP_CHECK_SECOND_ADMIN_PROBLEM', 'Only %s may do everything.'), reset($full)->name),
			KText::_('SETUP_CHECK_SECOND_ADMIN_WHY', 'If this person loses their passkey or authenticator app, no colleague can reset the sign-in. It then takes somebody with access to the server. Make a second full administrator in the user administration of your website.'));

		$item->fixLink = self::screenLink('adminpermissions', 'index.php?option=com_configbox&controller=adminpermissions&screen=people');
		$item->fixLabel = KText::_('SETUP_CHECK_OPEN_PEOPLE', 'Open People');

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
			KText::_('SETUP_CHECK_HANDLES_PRICES', 'Under Permissions, Who handles what names nobody for quotes that wait for prices.'),
			KText::_('SETUP_CHECK_QUOTE_PRICERS_WHY', 'Quotes with manual pricing reach the customer only once somebody releases their prices. Choose the people who price them – they get an e-mail with a button to the quote. Regional sales managers are told about their own partners’ quotes, where the setting says so; everything else goes to the people chosen.'));

		$item->fixLink = self::handlesLink();
		$item->fixLabel = KText::_('SETUP_CHECK_OPEN_HANDLES', 'Open Who handles what');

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
			KText::_('SETUP_CHECK_AI_PROVIDER_KEY_TITLE_PLAIN', 'The AI assistant is switched on but has no key from its AI provider'),
			sprintf(KText::_('SETUP_CHECK_AI_PROVIDER_KEY_PROBLEM', 'Under AI providers, the key for %s is empty – the provider of the assistant’s model.'), $providerName),
			KText::_('SETUP_CHECK_AI_PROVIDER_KEY_WHY', 'Without the key the assistant cannot answer, so its panel stays hidden from your visitors. Enter the key of your account with that provider, or choose a model of a provider whose key you have entered.'));
		$item->fixLink = self::settingsLink('ai_providers_start');
		$item->fixLabel = KText::_('SETUP_CHECK_OPEN_SETTING', 'Open the setting');

		return $item;
	}

	/**
	 * The owner said in the setup assistant that the store sells straight from the cart, ConfigBox runs
	 * the checkout, and it offers no way to pay: customers get to checkout and cannot pay. What counts is what the
	 * active checkout reads (ConfigboxSetupAssistant::countCheckoutPaymentMethods()): Commerce's payment providers
	 * that are published and set up while Commerce is on, the published classic payment methods otherwise.
	 * Only asked when the assistant's choice says so - a store that only sends quotes needs none.
	 */
	protected static function checkPaymentMethods() {

		if (!in_array(ConfigboxSetupAssistant::FEATURE_SHOP, ConfigboxSetupAssistant::getChosenFeatures(), true) || ConfigboxCommerce2Settings::hostOwnsCheckout()) {
			return null;
		}

		// What the active checkout reads: Commerce's payment providers while Commerce is on, the classic methods otherwise
		if (ConfigboxSetupAssistant::countCheckoutPaymentMethods() > 0) {
			return null;
		}

		$controller = ConfigboxSetupAssistant::getCheckoutPaymentController();

		$item = self::item('payment-methods', self::LEVEL_IMPORTANT,
			KText::_('SETUP_CHECK_PAYMENT_METHODS_TITLE', 'Customers cannot pay: no payment method is published'),
			KText::_('SETUP_CHECK_PAYMENT_METHODS_PROBLEM', 'The store has no published payment method.'),
			KText::_('SETUP_CHECK_PAYMENT_METHODS_WHY', 'You said your store sells straight from the cart. At checkout, customers choose how to pay from your payment methods – with none published, they cannot finish an order.'));
		$item->fixLink = self::screenLink($controller, 'index.php?option=com_configbox&controller='.$controller);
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
			(count($unplaced) === 1) ? KText::_('SETUP_CHECK_BACKFILL_TITLE_ONE', '1 account is in no group of your shop') : sprintf(KText::_('SETUP_CHECK_BACKFILL_TITLE', '%d accounts are in no group of your shop'), count($unplaced)),
			KText::_('SETUP_CHECK_BACKFILL_PROBLEM', 'When the groups were set up, these accounts had no quote, order, saved address or company in the shop, so they were left as they are:'),
			KText::_('SETUP_CHECK_BACKFILL_WHY', 'They may be readers of your website, or customers from before the shop. Put the customers among them into the group Direct customers (or Sales partners) yourself, in the website’s user list. Everybody who signs in or orders later is put into their group by the shop.'));

		foreach (array_slice($unplaced, 0, 20) as $account) {
			$item->problemItems['account-'.$account['id']] = array('label' => (string) $account['name'], 'text' => (string) $account['email']);
		}

		if (count($unplaced) > 20) {
			$item->problemItems['account-more'] = array('label' => '', 'text' => sprintf(KText::_('SETUP_CHECK_BACKFILL_MORE', 'and %d more – the command configbox:groups:backfill --dry-run lists them all.'), count($unplaced) - 20));
		}

		$item->fixLink = Cbx::get(Urls::class)->getUserListUrl() ?: KLink::getRoute('index.php?option=com_users&view=users', false);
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
	 * An EU store that sells to consumers in other EU countries and has not said whether it is registered for the
	 * One-Stop Shop (ConfigboxOss): the rates entered for those countries apply, whatever the threshold says.
	 */
	protected static function checkEuOss() {

		if (!ConfigboxTaxReport::isOffered() || !ConfigboxUpdateHelper::tableFieldExists('#__cbx_config', 'oss_mode') || ConfigboxOss::getMode() !== ConfigboxOss::MODE_OFF
			|| !ConfigboxTaxTreatment::storeAppliesEuRules()) {
			return null;
		}

		$status = ConfigboxOss::thresholdStatus();
		if ($status->current + $status->previous <= 0) {
			return null;
		}

		// Switched off under Settings > Legal and tax: the owner decided - only past the threshold it is worth a word
		$switchedOff = !ConfigboxComplianceRules::isFeatureOn('oss');
		if ($switchedOff && !$status->exceeded) {
			return null;
		}

		$item = self::item('eu-oss', $status->exceeded ? self::LEVEL_IMPORTANT : self::LEVEL_RECOMMENDED,
			KText::_('SETUP_CHECK_EU_OSS_TITLE', 'Say whether you are registered for the One-Stop Shop'),
			sprintf(KText::_('SETUP_CHECK_EU_OSS_PROBLEM_AMOUNT', 'You sell to consumers in other EU countries (%1$s this year, %2$s last year), and the shop charges them the rates entered for their countries without counting towards the %3$s threshold.'),
				ConfigboxOss::formatEuro($status->current), ConfigboxOss::formatEuro($status->previous), ConfigboxOss::getThresholdLabel()),
			sprintf(KText::_('SETUP_CHECK_EU_OSS_WHY_AMOUNT', 'Below %s a year such sales are taxed with your own country’s VAT, above it (or once you register for the One-Stop Shop) with the customer’s. Choose your case under “VAT on sales to consumers in other EU countries” and the shop charges the right VAT and gives you the figures for the OSS return.'), ConfigboxOss::getThresholdLabel()));
		$item->fixLink = self::settingsLink($switchedOff ? 'compliance_start' : 'oss_start');
		$item->fixLabel = KText::_('SETUP_CHECK_EU_OSS_FIX', 'Open the setting');

		return $item;
	}

	/**
	 * The legal checkout is on and a text it needs is not written: the terms, the withdrawal policy (while the
	 * withdrawal button is on) or the delivery information (Store information). Important where the country rules call
	 * the legal checkout required for this store.
	 */
	protected static function checkLegalTexts() {

		if (!ConfigboxComplianceRules::isSwitchable('legal_checkout') || !ConfigboxComplianceRules::isFeatureOn('legal_checkout')) {
			return null;
		}

		$store = ConfigboxStoreHelper::getStoreRecord();
		$labels = ConfigboxLegalTextVersions::getTextLabels();
		$needed = array('terms', 'deliveryinfo');
		if (ConfigboxComplianceRules::isFeatureOn('withdrawal')) {
			$needed[] = 'withdrawal';
		}

		$missing = array();
		$withGaps = array();
		foreach ($needed as $key) {
			$field = ConfigboxLegalTextVersions::TEXTS[$key]['field'];
			if (!$store || trim(strip_tags((string) ($store->$field ?? ''))) === '') {
				$missing[$key] = $labels[$key];
			}
			// Saved from the template as it came: customers would read "[fill in]" - not written yet either
			elseif (ConfigboxSetupLegalTexts::getGapCount($key) > 0) {
				$withGaps[$key] = $labels[$key];
			}
		}

		if (!$missing && !$withGaps) {
			return null;
		}

		$required = ConfigboxComplianceRules::isRequired('legal_checkout', ConfigboxComplianceRules::getStoreCountryIso());

		$problems = array();
		if ($missing) {
			$problems[] = sprintf(KText::_('SETUP_CHECK_LEGAL_TEXTS_PROBLEM', 'Not written yet: %s.'), implode(', ', $missing));
		}
		if ($withGaps) {
			$problems[] = sprintf(KText::_('SETUP_CHECK_LEGAL_TEXTS_GAPS', 'Places still to fill in: %s.'), implode(', ', $withGaps));
		}

		$item = self::item('legal-texts', $required ? self::LEVEL_IMPORTANT : self::LEVEL_RECOMMENDED,
			KText::_('SETUP_CHECK_LEGAL_TEXTS_TITLE', 'Legal texts'),
			implode(' ', $problems),
			KText::_('SETUP_CHECK_LEGAL_TEXTS_WHY', 'Customers accept these texts at the checkout and get them with the order e-mail. A missing text is not shown – for consumers in the EU the terms, the withdrawal policy and the delivery costs must be there before they order.'));
		$item->fixLink = self::screenLink('adminshopdata', 'index.php?option=com_configbox&controller=adminshopdata');
		$item->fixLabel = KText::_('SETUP_CHECK_LEGAL_TEXTS_FIX', 'Write them');

		return $item;
	}

	/**
	 * A legal and tax step of the setup assistant that was set up later ("Set up later"): it stays on the list until it
	 * is done - not ignored by itself.
	 *
	 * @param string $step
	 * @param string $key
	 * @param string $title
	 * @return object|null
	 */
	protected static function laterStep($step, $key, $title) {

		if (!in_array($step, ConfigboxSetupAssistant::getSkippedSteps(), true)) {
			return null;
		}

		$steps = ConfigboxSetupAssistant::getStepsForStore();
		if (!isset($steps[$step])) {
			return null;
		}

		$item = self::item($key, self::LEVEL_RECOMMENDED, $title,
			KText::_('SETUP_CHECK_LATER_PROBLEM', 'Not set up yet.'),
			KText::_('SETUP_CHECK_LATER_WHY', 'You chose to set this up later in the setup assistant. It stays on this list until it is done.'));

		if (ConfigboxBackOfficePermissions::mayOpenController('adminsetupassistant')) {
			$item->fixLink = KLink::getRoute('index.php?option=com_configbox&controller=adminsetupassistant&step='.urlencode($step), false);
		}
		$item->fixLabel = KText::_('SETUP_CHECK_LATER_FIX', 'Continue in the setup assistant');

		return $item;
	}

	protected static function checkLaterCountry() {
		return self::laterStep('country', 'compliance-country', KText::_('SETUP_ASSISTANT_STEP_COUNTRY', 'Your country and the law'));
	}

	protected static function checkLaterLegal() {
		return self::laterStep('legal', 'compliance-legal', KText::_('SETUP_ASSISTANT_STEP_LEGAL', 'Legal texts and withdrawal'));
	}

	protected static function checkLaterEuTax() {
		return self::laterStep('eutax', 'compliance-eutax', KText::_('SETUP_ASSISTANT_STEP_EUTAX', 'Taxes in the EU'));
	}

	protected static function checkLaterInvoices() {
		return self::laterStep('invoices', 'compliance-invoices', KText::_('SETUP_ASSISTANT_STEP_INVOICES', 'Invoices and e-invoices'));
	}

	protected static function checkLaterPrivacy() {
		return self::laterStep('privacy', 'compliance-privacy', KText::_('SETUP_ASSISTANT_STEP_PRIVACY', 'Data protection'));
	}

	/**
	 * The privacy policy page chosen in Settings > Data protection is not there (no site page, no privacy text, no
	 * address): the next one that exists is linked instead - or none, where none exists.
	 */
	protected static function checkPrivacyPage() {

		$fallback = ConfigboxPrivacyLinks::getFallback();
		if (!$fallback) {
			return null;
		}

		$names = array(
			ConfigboxPrivacyLinks::SOURCE_SITE  => KText::_('PRIVACY_POLICY_SOURCE_SITE', 'The site’s own privacy page'),
			ConfigboxPrivacyLinks::SOURCE_STORE => KText::_('PRIVACY_POLICY_SOURCE_STORE_WRITTEN', 'The privacy text you write in CBX'),
			ConfigboxPrivacyLinks::SOURCE_URL   => KText::_('PRIVACY_POLICY_SOURCE_URL', 'An address of my own'),
		);
		$chosen = isset($names[$fallback['chosen']]) ? $names[$fallback['chosen']] : $fallback['chosen'];

		if ($fallback['used'] === '') {
			$item = self::item('privacy-page', self::LEVEL_IMPORTANT,
				KText::_('SETUP_CHECK_PRIVACY_NONE_TITLE', 'Give your shop a privacy policy'),
				($fallback['chosen'] === ConfigboxPrivacyLinks::SOURCE_STORE)
					? KText::_('SETUP_CHECK_PRIVACY_NONE_PROBLEM_STORE', 'Your privacy text in CBX is not written yet, and there is no other privacy page. The checkout, the AI assistant and the customer area link to no privacy policy.')
					: sprintf(KText::_('SETUP_CHECK_PRIVACY_NONE_PROBLEM', 'You chose “%s” as your privacy policy page, and it is not there – nor is any other. The checkout, the AI assistant and the customer area link to no privacy policy.'), $chosen),
				KText::_('SETUP_CHECK_PRIVACY_WHY_LEGAL', 'Customers must be able to read how you handle their data before they order. Write your privacy notice with the legal texts, or choose another page under Data protection.'));
		}
		else {
			$item = self::item('privacy-page', self::LEVEL_RECOMMENDED,
				KText::_('SETUP_CHECK_PRIVACY_FALLBACK_TITLE', 'Your chosen privacy policy page is not there'),
				sprintf(KText::_('SETUP_CHECK_PRIVACY_FALLBACK_PROBLEM', 'You chose “%1$s” as your privacy policy page, and it is not there. The shop links to “%2$s” instead.'), $chosen, isset($names[$fallback['used']]) ? $names[$fallback['used']] : $fallback['used']),
				KText::_('SETUP_CHECK_PRIVACY_WHY_LEGAL', 'Customers must be able to read how you handle their data before they order. Write your privacy notice with the legal texts, or choose another page under Data protection.'));
		}
		$item->fixLink = self::settingsLink('privacy_start');
		$item->fixLabel = KText::_('SETUP_CHECK_PRIVACY_FIX', 'Open the setting');
		// No privacy policy at all: writing the privacy text in CBX gives the shop one (the setup assistant's editor
		// dialog, with its template and "Let the assistant draft it").
		if ($fallback['used'] === '') {
			$item->legalText = 'privacy';
		}

		return $item;
	}

	/**
	 * Tax classes that take their EU rates from the table (ConfigboxEuVatRates) for countries that have no rate of
	 * that kind - those countries are charged their standard rate.
	 */
	protected static function checkEuRateGaps() {

		if (!ConfigboxTaxReport::isOffered() || !ConfigboxUpdateHelper::tableFieldExists('#__cbx_tax_classes', 'eu_rate_category')) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `title`, `eu_rate_category` FROM `#__cbx_tax_classes` WHERE `eu_rate_category` IS NOT NULL AND `eu_rate_category` NOT IN ('', 'standard')");
		$classes = (array) $db->loadObjectList();
		$problems = array();
		foreach ($classes as $class) {
			$gaps = ConfigboxEuVatRates::gaps((string) $class->eu_rate_category);
			if ($gaps) {
				$problems['class-'.(int) $class->id] = array('label' => (string) $class->title, 'text' => implode(', ', $gaps));
			}
		}

		if (!$problems) {
			return null;
		}

		$item = self::item('eu-rate-gaps', self::LEVEL_RECOMMENDED,
			KText::_('SETUP_CHECK_EU_RATE_GAPS_TITLE', 'Some EU countries have no rate of the kind a tax class asks for'),
			KText::_('SETUP_CHECK_EU_RATE_GAPS_PROBLEM', 'These tax classes take their rates from the EU VAT rate table, but the countries named have no such rate – they are charged their standard rate:'),
			KText::_('SETUP_CHECK_EU_RATE_GAPS_WHY', 'Not every country has a reduced, super-reduced or zero rate for every kind of goods. Check what your goods are taxed with there and enter the rate for the country in the tax class, or leave it at the standard rate.'));
		$item->problemItems = $problems;
		$item->fixLink = self::screenLink('admintaxclasses', 'index.php?option=com_configbox&controller=admintaxclasses');
		$item->fixLabel = KText::_('SETUP_CHECK_EU_RATE_GAPS_FIX', 'Open the tax classes');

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
			KText::_('SETUP_CHECK_PREF_CURRENCY_WHY', 'They see prices in the store’s default currency until the currency is enabled again or they choose another one. Their quotes and orders keep the currency they were made in.'));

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
			KText::_('SETUP_CHECK_UNPAYABLE_WHY', 'Orders do not keep copies of your payment keys – the shop reads them from the payment method when a customer pays. Without the method, these customers cannot pay online. Ask them to pay another way, or cancel the orders.'));

		foreach (array_slice($orders, 0, 20) as $order) {
			$text = ($order->live_connector === null)
				? KText::_('SETUP_CHECK_UNPAYABLE_DELETED', 'payment method deleted')
				: KText::_('SETUP_CHECK_UNPAYABLE_MOVED', 'payment method uses another payment service now');
			$item->problemItems['order-'.(int) $order->id] = array('label' => sprintf(KText::_('SETUP_CHECK_UNPAYABLE_ORDER', 'Order %d'), (int) $order->id), 'text' => $text);
		}

		if (count($orders) > 20) {
			$item->problemItems['order-more'] = array('label' => '', 'text' => KText::_('SETUP_CHECK_UNPAYABLE_MORE', 'and more – filter the order list by status to see them all.'));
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
			KText::_('SETUP_CHECK_PARTNER_ORDER_PRICING_WHY', 'A sales partner whose prices come on request cannot order straight from the cart – it gets no Add to cart and orders only by accepting a quote once you released its prices. Its record says it may place orders, which reads like more. If that is what you want, ignore this item; to let it order from the cart, let its quotes be calculated right away.'));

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
			KText::_('SETUP_CHECK_GROUPS_WHY', 'With a group per kind of account you can show each kind its own pages, menus and modules, and see in the website’s user list who is who. New accounts are put into their group when they sign in. A regional sales manager in their group sees only their own sales partners and never the settings.'));

		foreach ($missing as $role) {
			$item->problemItems['group-'.$role] = array('label' => ConfigboxSetupGroups::getTitle($role), 'text' => ConfigboxSetupGroups::getPurpose($role));
		}

		// A group the install could not make: its parent (Registered) is not there.
		foreach ($missingParent as $role) {
			if (isset($item->problemItems['group-'.$role])) {
				$item->problemItems['group-'.$role]['text'] .= ' '.KText::_('SETUP_CHECK_GROUPS_NO_PARENT', 'It could not be made: the group Registered, which it belongs under, is not there. Make a group for accounts that sign in to the website (or set “New User Registration Group” in the user options), then create the missing groups here.');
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
			KText::_('SETUP_CHECK_MENU_PROBLEM', 'The website’s menus have no item for:'),
			KText::_('SETUP_CHECK_MENU_WHY_PRODUCTS', 'Visitors find your products, the cart, the sign-in page and the areas of your shop through the menu, and your legal pages through the footer. A page that is in no menu is only reached by a link somebody sends.'));

		$languages = array();
		$inFooter = array();
		$hostLanguages = KenedoPlatform::p()->getLanguages();

		foreach ($missing as $page) {
			$tag = $page['language'];
			// Name the language as the site does ("German"), not by its tag
			$languages[$page['key']][] = ($tag === '*') ? '' : (!empty($hostLanguages[$tag]->label) ? (string) $hostLanguages[$tag]->label : $tag);
			$inFooter[$page['key']] = (isset($page['menu']) && $page['menu'] === 'legal');
		}

		foreach ($languages as $key => $tags) {
			$tags = array_filter($tags);
			if ($inFooter[$key]) {
				$text = $tags ? sprintf(KText::_('SETUP_CHECK_MENU_FOOTER_LANGUAGES', 'in the footer, in %s'), implode(', ', $tags)) : KText::_('SETUP_CHECK_MENU_FOOTER', 'in the footer');
			}
			else {
				$text = $tags ? sprintf(KText::_('SETUP_CHECK_MENU_LANGUAGES', 'in %s'), implode(', ', $tags)) : KText::_('SETUP_CHECK_MENU_ALL_LANGUAGES', 'in the main menu');
			}
			$item->problemItems['menu-'.$key] = array(
				'label' => ConfigboxSetupMenu::getTitle($key),
				'text' => $text,
			);
		}

		$item->fixTask = 'createMenuItems';
		$item->fixLabel = KText::_('SETUP_CHECK_MENU_FIX', 'Create the missing menu items');

		return $item;
	}

}
