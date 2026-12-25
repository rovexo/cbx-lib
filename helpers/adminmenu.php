<?php
defined('CB_VALID_ENTRY') or die();

/**
 * THE BACK-OFFICE MENU - what it holds, defined once, for every host.
 *
 * ConfigBox's admin menu used to exist only as markup (views/adminmainmenu/tmpl/default.php), which
 * was fine while ConfigBox drew its own menu column on every host. It is not fine once a host's own
 * navigation shows the menu - Joomla's admin sidebar does today (the plugin's "ConfigBox menu in the
 * admin sidebar" switch), and WordPress's admin menu and Magento's backend menu are next. Each of
 * those needs the same items, the same order, the same gates and the site's own additions, and none
 * of them can read a PHP template (Joomla's sidebar gets by today by taking over ConfigBox's rendered
 * menu; WordPress and Magento register entries of their own). So the menu is DATA, here, and the
 * template is one consumer of it.
 *
 * WHAT A HOST GETS. getMenuSections() answers a list of sections; each section a list of items, each
 * item already gated for the current user and platform, translated and routed:
 *
 *     'shop' => array(
 *         'id'        => 'shop',
 *         'listClass' => '',                      // extra CSS class of the section's list, or ''
 *         'items'     => array(
 *             'adminorders' => array(
 *                 'id'         => 'adminorders',
 *                 'type'       => 'link',         // link | group | producttree
 *                 'title'      => 'Orders',       // translated, NOT HTML-escaped
 *                 'controller' => 'adminorders',  // '' for a link that names a url of its own
 *                 'url'        => '/administrator/index.php?option=com_configbox&controller=adminorders',
 *                 'ajax'       => true,           // opens inside the admin without a page load
 *                 'cssName'    => 'adminorders',  // the item's 'item-<cssName>' class
 *                 'cssClasses' => '',             // further classes of the item, e.g. 'cb-menu-item-off'
 *                 'hint'       => '',             // tooltip (translated) - e.g. why an item is off
 *                 'note'       => '',             // short muted text after the title (translated), e.g. 'off'
 *                 'muted'      => false,          // shown dimmed: a feature that is switched off
 *                 'badge'      => '',             // a count or word next to the title, '' for none
 *                 'badgeStyle' => 'warning',      // Bootstrap colour of the badge
 *                 'open'       => false,          // a group shown unfolded on page load
 *                 'children'   => array(),        // items of a group, the same shape
 *             ),
 *         ),
 *     ),
 *
 * The URL is unencoded (plain '&'); escape it where you print it. `controller` is there because
 * hosts key their menus on something other than a URL - WordPress registers a page slug per screen,
 * Magento a route. `producttree` is the one item that is a VIEW, not a link (the product tree is
 * embedded in the menu); a host that cannot embed it links to `url`, the product listing.
 *
 * WHERE A SITE CHANGES IT. An observer of onConfigboxGetAdminMenu gets the definition by reference
 * once the core items' gates have run, so it sees exactly the items this user gets. Titles are still
 * KText keys and links still controller names at that point:
 *
 *     function onConfigboxGetAdminMenu(&$sections) {
 *         // a screen of the site's own, after Orders - 'shop' is absent on Magento and while Commerce is on, so check first
 *         if (isset($sections['shop'])) {
 *             ConfigboxAdminMenuHelper::insertItem($sections['shop']['items'], 'adminexports', array(
 *                 'title'      => 'Exports',      // a KText key or plain text; translated either way
 *                 'controller' => 'adminexports',
 *             ), 'adminorders');
 *         }
 *
 *         // a group of its own, as a section of its own
 *         $sections['mytools'] = array('items' => array(
 *             'mytools' => array('title' => 'My tools', 'children' => array(
 *                 'adminsync'   => array('title' => 'Sync',   'controller' => 'adminsync'),
 *                 'adminreport' => array('title' => 'Report', 'url' => 'https://reports.example.com/'),
 *             )),
 *         ));
 *
 *         unset($sections['shop']['items']['adminreviews']);  // a core item the site has no use for
 *
 * Core sections, in order: catalog, commerce2, shop, shopsetup, assistant, automation, system,
 * legacycheckout - commerce2 and legacycheckout only while Commerce is on, shop and shopsetup only
 * while it is off, and neither on Magento. Store Information is the first item of system, right
 * above Settings (not on Magento). With Commerce on, Orders, Customers and Notifications are in
 * legacycheckout, Customer Fields and Reviews are in the Commerce group (see
 * getCoreMenuDefinition()).
 *     }
 *
 * Titles, hints and notes are KText keys or plain text; array('KEY', 'Fallback text') passes a fallback
 * to KText::_(). A badge of 0 or '' is not shown, so a count can be passed as it is.
 *
 * An item for a screen that needs a permission is left out for a user who lacks it: by its
 * `controller` when ConfigboxBackOfficePermissions::CONTROLLERS lists it, or say so yourself with
 * 'capability' => ConfigboxBackOfficePermissions::SETTINGS on an item that only has a url.
 *
 * An item needs a title and one of controller / url / children. `ajax` defaults to true for a
 * controller link and false for a url; set it to false for a screen that must load as a full page.
 * The event runs on every back-office page load, so an observer that throws is logged and the
 * menu stays as the core defined it - a broken customization must not lose a site its navigation.
 *
 * Gate your own items yourself: the menu only shows a link, the controller is what refuses. Don't
 * offer a link to someone the controller will turn away (see the assistant section below).
 *
 * Replaces the `templates/adminmainmenu/extra_menu_items.php` override, which only reaches the menu
 * ConfigBox renders itself (the column, or Joomla's sidebar, which takes that menu over). It is still
 * rendered there, and logged as deprecated - see
 * docs/migration-to-cb4/breaking-changes-log.md, 2026-12-11.
 */
class ConfigboxAdminMenuHelper {

	const EVENT = 'onConfigboxGetAdminMenu';

	/**
	 * @var array[]|null Resolved sections, per request.
	 */
	protected static $sections = NULL;

	/**
	 * The menu for the current user on the current platform: gated, customized, translated, routed.
	 * Every host's menu - the in-page column, Joomla's sidebar, WordPress's and Magento's menus - is
	 * built from this.
	 *
	 * @return array[] Sections keyed by id, in order. See the class comment for the shape.
	 */
	public static function getMenuSections() {

		if (self::$sections !== NULL) {
			return self::$sections;
		}

		if (ConfigboxCommerce2ManagerScope::isRestricted()) {

			// A regional sales manager gets the menu of what they can use: their home and the
			// Commerce screens, narrowed to their sales partners. A site's own items are not added -
			// the controller behind one would refuse them (ConfigboxCommerce2ManagerScope::SCREENS).
			$customized = ConfigboxCommerce2ManagerScope::getMenuDefinition();
		}
		else {

			$definition = self::getCoreMenuDefinition();

			// No entry for a screen the user has no permission for (the Settings screen) - the
			// controller behind it would refuse them. A site's own entries say what they need with
			// 'capability' and are filtered below, after the event.
			ConfigboxBackOfficePermissions::filterMenuDefinition($definition);

			// And no entry for a screen of an add-on the licence lacks - one muted entry per such
			// add-on instead, leading to the licence screen (ConfigboxLicense, decision D4).
			ConfigboxLicense::filterMenuDefinition($definition);

			$customized = $definition;

			try {
				KenedoObserver::triggerEvent(self::EVENT, array(&$customized));
			}
			catch (Throwable $e) {
				KLog::log('Admin menu: an '.self::EVENT.' observer threw, so the menu shows the core items only this request. '.$e->getMessage(), 'error');
				$customized = $definition;
			}

			if (is_array($customized)) {
				ConfigboxBackOfficePermissions::filterMenuDefinition($customized);
			}
		}

		self::$sections = array();

		foreach ((array) $customized as $sectionId => $section) {

			if (!is_array($section)) {
				continue;
			}

			$items = self::resolveItems(isset($section['items']) ? $section['items'] : array(), 'section "'.$sectionId.'"');

			if (count($items) == 0) {
				continue;
			}

			self::$sections[$sectionId] = array(
				'id'        => (string) $sectionId,
				'listClass' => isset($section['listClass']) ? (string) $section['listClass'] : '',
				'items'     => $items,
			);
		}

		return self::$sections;
	}

	/**
	 * @return bool Whether "VAT reports" is in the menu: its OSS return and its EC Sales List need the EU One-Stop Shop
	 *              or the VAT-free sales to EU businesses switched on (Settings, Legal and tax)
	 */
	protected static function showsVatReports() {
		return ConfigboxComplianceRules::isFeatureOn('oss') || ConfigboxComplianceRules::isFeatureOn('eu_b2b_exemption');
	}

	/**
	 * Puts $item into $items under the key $id, right after $afterId - or at the end when $afterId is
	 * NULL or not in the list. For observers of onConfigboxGetAdminMenu: menu lists are keyed, and PHP
	 * has no "insert after a key" of its own.
	 *
	 * @param array       $items   A section's or group's items, by reference.
	 * @param string      $id      The new item's key (also its default cssName).
	 * @param array       $item    The item definition.
	 * @param string|null $afterId Key of the item to follow.
	 */
	public static function insertItem(&$items, $id, $item, $afterId = NULL) {

		unset($items[$id]);

		if ($afterId === NULL || !array_key_exists($afterId, $items)) {
			$items[$id] = $item;
			return;
		}

		$result = array();
		foreach ($items as $key => $existing) {
			$result[$key] = $existing;
			if ((string) $key === (string) $afterId) {
				$result[$id] = $item;
			}
		}
		$items = $result;
	}

	/**
	 * The core items, gated, as a definition: titles are KText keys, links are controller names.
	 *
	 * @return array[]
	 */
	protected static function getCoreMenuDefinition() {

		// Magento owns the cart, the checkout and the orders, so ConfigBox's shop screens stay out.
		$showEcommerce = (KenedoPlatform::getName() != 'magento2');

		// Commerce 2 is a parallel, switchable subsystem sharing nothing with the legacy flow. Its
		// screens stay hidden until an operator sets the mode to 'eval' or 'live' (default 'off').
		$showCommerce2 = ConfigboxCommerce2Settings::isEnabled();

		$sections = array();

		$catalog = array(
			'admindashboard'   => array('title' => 'Dashboard', 'controller' => 'admindashboard', 'ajax' => false),
			// The setup assistant's overview (or its welcome, while the store has not been set up)
			'adminsetupassistant' => array('title' => array('SETUP_ASSISTANT_MENU', 'Setup assistant'), 'controller' => 'adminsetupassistant'),
			'adminproducttree' => array('title' => 'Products', 'type' => 'producttree', 'controller' => 'adminproducts'),
		);
		if ($showEcommerce) {
			$catalog['adminlists'] = array('title' => 'Product Lists', 'controller' => 'adminlists');
		}
		$catalog['admincalculations'] = array('title' => 'Calculations', 'controller' => 'admincalculations');
		$catalog['adminproducttransfer'] = array('title' => 'Product Transfer', 'controller' => 'adminproducttransfer');
		$catalog['adminmaterials'] = array('title' => 'Materials', 'children' => array(
			'adminparts'        => array('title' => 'Parts', 'controller' => 'adminparts'),
			'adminpartsources'  => array('title' => 'Part sources', 'controller' => 'adminpartsources'),
			'adminbomkits'      => array('title' => 'Kits', 'controller' => 'adminbomkits'),
			'adminbomcheck'     => array('title' => 'Materials check', 'controller' => 'adminbomcheck'),
			'adminbompreview'   => array('title' => 'Materials preview', 'controller' => 'adminbompreview'),
			'adminbomchanges'   => array('title' => 'Materials history', 'controller' => 'adminbomchanges'),
		));

		$sections['catalog'] = array('items' => $catalog);

		// With Commerce switched on, Commerce is how the store sells: its group comes right after the
		// catalog, opened, and ConfigBox's own older checkout - Orders, Customers and the order-status
		// e-mails (Notifications) - moves into the folded "Legacy checkout" group at the very bottom,
		// there while stores move over. With Commerce off that checkout is the store's only one and
		// keeps its place under the catalog.
		$legacyCheckout = array();

		if ($showEcommerce) {

			$shop = array(
				'adminorders'    => array('title' => 'Orders', 'controller' => 'adminorders'),
				'admincustomers' => array('title' => 'Customers', 'controller' => 'admincustomers'),
			);
			// With Commerce switched on the payments are listed there, with the quotes and orders they pay.
			if (!$showCommerce2) {
				$shop['adminpayments'] = array('title' => 'PAYMENTS_LEDGER_TITLE', 'controller' => 'adminpayments');
			}
			// The figures for the VAT returns: One-Stop Shop and EC Sales List (ConfigboxTaxReport)
			// Each only while its feature is switched on (Settings, Legal and tax - ConfigboxComplianceRules)
			if (!$showCommerce2 && ConfigboxTaxReport::isOffered()) {
				if (self::showsVatReports()) {
					$shop['adminossreport'] = array('title' => array('OSS_REPORT_MENU', 'VAT reports'), 'controller' => 'adminossreport');
				}
				if (ConfigboxTaxExemption::isEnabled()) {
					$shop['admintaxexemptions'] = array('title' => array('TAX_EXEMPTIONS_TITLE', 'Tax exemptions'), 'controller' => 'admintaxexemptions');
				}
			}
			$shop['adminreviews'] = array('title' => 'Reviews', 'controller' => 'adminreviews');

			// Payment methods, shipping and countries are set up once: they are lists inside "Settings".
			// Store Information is not here: it sits right above Settings, in section 'system'.
			$shopSetup = array(
				'adminuserfields'     => array('title' => 'Customer Fields', 'controller' => 'adminuserfields'),
				'adminnotifications'  => array('title' => 'Notifications', 'controller' => 'adminnotifications'),
			);

			if ($showCommerce2) {
				$legacyCheckout['adminorders'] = $shop['adminorders'];
				$legacyCheckout['admincustomers'] = $shop['admincustomers'];
				$legacyCheckout['adminnotifications'] = $shopSetup['adminnotifications'];
				// The customer form is Commerce's too: Customer Fields is listed in the Commerce group.
				unset($shopSetup['adminuserfields'], $shopSetup['adminnotifications']);
				$shop = array();
			}
		}

		if ($showCommerce2) {

			$commerce = array(
				'quotes'      => array('title' => 'COMMERCE2_MENU_QUOTES', 'controller' => 'quotes'),
				'salesorders' => array('title' => 'COMMERCE2_MENU_ORDERS', 'controller' => 'salesorders'),
			);
			// The Commerce orders' payments (#__cbx_payment); the classic checkout's ledger (adminpayments) is linked from there
			if ($showEcommerce) {
				$commerce['commercepayments'] = array('title' => 'PAYMENTS_LEDGER_TITLE', 'controller' => 'commercepayments');
				// What the Commerce checkout offers to pay with - also a list in Settings > Payment Methods, but a new
				// store looks for it here, beside the payments it takes (fresh-install walk, 2026-12-23). Not where the host runs the cart
				// and the checkout (Magento): the host's checkout takes the payments there
				if (ConfigboxCommerce2ManagerScope::isRestricted() == false && !ConfigboxCommerce2Settings::hostOwnsCheckout()) {
					$commerce['adminpaymentproviders'] = array('title' => 'COMMERCE2_PAYMENT_MENU', 'controller' => 'adminpaymentproviders');
				}
			}
			// The figures for the VAT returns (ConfigboxTaxReport) and the customers who pay no tax (ConfigboxTaxExemption)
			if (ConfigboxCommerce2ManagerScope::isRestricted() == false && ConfigboxTaxReport::isOffered()) {
				if (self::showsVatReports()) {
					$commerce['adminossreport'] = array('title' => array('OSS_REPORT_MENU', 'VAT reports'), 'controller' => 'adminossreport');
				}
				if (ConfigboxTaxExemption::isEnabled()) {
					$commerce['admintaxexemptions'] = array('title' => array('TAX_EXEMPTIONS_TITLE', 'Tax exemptions'), 'controller' => 'admintaxexemptions');
				}
			}
			// Orders an AI agent placed that wait for the store (Settings, Customers' AI Assistants).
			// There while the store holds them, and as long as one still waits.
			$agentOrdersWaiting = ConfigboxAgentAccess::countPendingStoreApprovals();

			if ($agentOrdersWaiting > 0 || (ConfigboxAgentAccess::holdsAgentOrders() && ConfigboxCommerce2ManagerScope::isRestricted() == false)) {
				$commerce['agentorders'] = array(
					'title' => array('AGENT_ORDERS_MENU', 'Agent orders to approve'),
					'url'   => KLink::getRoute(ConfigboxAgentAccess::getOrderQueueLink(), false),
					'ajax'  => true,
					'badge' => $agentOrdersWaiting,
				);
			}

			$commerce['companies'] = array('title' => array('COMMERCE2_MENU_COMPANIES', 'Companies'), 'controller' => 'companies');
			// Inviting people to an account - a sales partner's employees and direct customers alike, so
			// it is there whether or not the store works with sales partners.
			$commerce['invitations'] = array('title' => array('INVITATION_TITLE', 'Invitations'), 'controller' => 'invitations');
			// Purchasing and ERP systems that work for a company (ConfigboxMachineAccess) - staff only.
			if (ConfigboxCommerce2ManagerScope::isRestricted() == false) {
				$commerce['machineaccesses'] = array('title' => array('MACHINE_ACCESS_ADMIN_TITLE', 'System accesses'), 'controller' => 'machineaccesses');
				// PunchOut accounts, the supplier network, purchase orders in and documents out.
				if (ConfigboxPunchoutHelper::isAvailable()) {
					$commerce['punchoutadmin'] = array('title' => array('PUNCHOUT_ADMIN_TITLE', 'PunchOut and purchase orders'), 'controller' => 'punchoutadmin');
				}
			}

			// Account requests: sales partner accounts and company accounts wait in the one list. It
			// shows when either is in use. The badge is the number of people waiting; 0 shows none.
			if (ConfigboxCommerce2CustomerArea::queueIsOpen()) {
				$commerce['accountrequests'] = array(
					'title' => array('COMMERCE2_TITLE_ACCOUNT_REQUESTS', 'Account requests'),
					'url'   => KLink::getRoute(ConfigboxViewCompanies::getRequestsLink(), false),
					'ajax'  => true,
					'badge' => ConfigboxViewCompanies::countPendingRequests(),
				);
			}

			if (ConfigboxCommerce2Partner::isEnabled()) {
				$commerce['salespartnermap'] = array('title' => array('COMMERCE2_TITLE_SALES_PARTNER_MAP', 'Sales territories'), 'controller' => 'salespartnermap');
				$commerce['regionalsalesmanagers'] = array('title' => array('COMMERCE2_TITLE_REGIONAL_SALES_MANAGERS', 'Regional sales managers'), 'controller' => 'regionalsalesmanagers');
			}

			// The stages sales partners move the deals on their quotes through (Commerce2DealService).
			// The deal pipeline is base (B5): there with the store's partner switch, whatever the licence.
			if (ConfigboxCommerce2Partner::isSwitchedOn()) {
				$commerce['admindealstages'] = array('title' => array('DEAL_STAGES_TITLE', 'Deal stages'), 'controller' => 'admindealstages');
			}

			// Not in the licence: ConfigboxLicense::filterMenuDefinition() adds the muted licence entry.
			if (ConfigboxCommerce2Partner::isEnabled() == false && ConfigboxLicense::has(ConfigboxLicense::ADDON_PORTAL)) {
				// Switched off: the one entry leads to where sales partners are switched on - the
				// Settings screen, its "Sales partners" group unfolded.
				$commerce['salespartnersettings'] = array(
					'title'      => array('COMMERCE2_MENU_SALES_PARTNERS', 'Sales partners'),
					'url'        => ConfigboxCommerce2SettingsFields::getSettingsLink('sales_partners_start'),
					// Leads into the Settings screen: not offered to somebody who may not change them.
					'capability' => ConfigboxBackOfficePermissions::SETTINGS,
					'ajax'       => true,
					'hint'       => array('COMMERCE2_MENU_SALES_PARTNERS_OFF_TITLE', 'Sales partners are switched off. Open to switch them on.'),
					'note'       => array('COMMERCE2_MENU_OFF', 'off'),
					'muted'      => true,
					'cssClasses' => 'cb-menu-item-off',
				);
			}

			$commerce['parties'] = array('title' => 'COMMERCE2_MENU_PARTIES', 'controller' => 'parties');
			// Payment providers are set up once: they are a list in Settings > Payment Methods.

			// The fields of the customer form - the form Commerce's customers fill in.
			if ($showEcommerce) {
				$commerce['adminuserfields'] = array('title' => 'Customer Fields', 'controller' => 'adminuserfields');
				// Product reviews are what customers write about what they bought: Commerce's too.
				$commerce['adminreviews'] = array('title' => 'Reviews', 'controller' => 'adminreviews');
			}

			$sections['commerce2'] = array('listClass' => 'cb-menu-list-commerce2', 'items' => array(
				'commerce2' => array('title' => 'COMMERCE2_MENU_GROUP', 'open' => true, 'children' => $commerce),
			));
		}

		if ($showEcommerce) {
			if (count($shop) > 0) {
				$sections['shop'] = array('items' => $shop);
			}
			// With Commerce on nothing is left in it - no empty section.
			if (count($shopSetup) > 0) {
				$sections['shopsetup'] = array('items' => $shopSetup);
			}
		}

		// NOT gated on e-commerce, deliberately. The chat advisor is a configurator feature, not a
		// shop one: it answers questions about products and their options, and it works the same
		// where the host owns the cart. It used to sit inside the e-commerce list, which meant Magento
		// - the one host without ConfigBox's shop screens - was the only place its screens existed but
		// had no way to reach them.
		//
		// The journal and the recommendations show visitor conversations verbatim, so they are
		// super-user-only on Joomla and WordPress (currentUserMayViewJournal) - same policy the
		// controllers enforce, no link for whom they would refuse.
		$assistant = array();

		// What each assistant is for, whether it is ready, how to connect and use it. Also without the add-on: the page
		// says so, and how to get it (ConfigboxAssistantPages).
		foreach (ConfigboxAssistantPages::PAGES as $page => $controller) {
			$assistant[$controller] = array('title' => ConfigboxAssistantPages::getTitle($page), 'controller' => $controller);
		}

		if (ConfigboxChatAdvisorHelper::currentUserMayViewJournal()) {
			$assistant['adminchatconversations'] = array('title' => array('CHAT_JOURNAL_TITLE', 'Conversations'), 'controller' => 'adminchatconversations');
		}

		// The recommendations are work for people (3.8.290): the supervisor, each group's people and
		// whoever they are handed to see theirs - filterMenuDefinition() asks the capability
		// (ConfigboxRecommendationWorkflow::maySeeList()) and drops the entry for everybody else.
		$assistant['adminchatrecommendations'] = array('title' => 'Recommendations', 'controller' => 'adminchatrecommendations');

		// What AI agents DID - customers' own assistants shopping for them, and assistants working the
		// back office over MCP. It sits with the other AI screens because that is where somebody
		// asking "what did the assistant do?" looks; it is not behind the journal's gate, because it
		// shows no conversation - only actions on records every back-office user can open anyway.
		$assistant['agentactivity'] = array('title' => array('AGENTLOG_TITLE', 'Agent activity'), 'controller' => 'agentactivity');

		$sections['assistant'] = array('items' => array(
			'adminchatadvisor' => array('title' => 'AI Assistant', 'children' => $assistant),
		));

		// What other systems use to talk to the store: the API's keys, and the webhooks it calls.
		$sections['automation'] = array('items' => array(
			'adminautomation' => array('title' => array('ADMIN_MENU_AUTOMATION', 'Automation'), 'children' => array(
				'adminapitokens' => array('title' => 'API Keys', 'controller' => 'adminapitokens'),
				'adminwebhooks'  => array('title' => 'Webhooks', 'controller' => 'adminwebhooks'),
				'admincustomerwebhooks' => array('title' => array('CWH_ADMIN_TITLE', 'Customer webhooks'), 'controller' => 'admincustomerwebhooks'),
			)),
		));

		// The Commerce 2 switch (controller commerce2switch) is not in the menu for now - it is still
		// reachable directly. Add it here to re-expose the operator's on/off entry point.
		// Store Information - the store's name, address and tax details - right above Settings, the
		// other screen that is set up once. Not on Magento, where Magento keeps the store's details.
		$system = array();
		if ($showEcommerce) {
			$system['adminshopdata'] = array('title' => 'Store Information', 'controller' => 'adminshopdata');
		}
		$system['adminconfig'] = array('title' => 'Settings', 'controller' => 'adminconfig');
		$system['admintrackingevents'] = array('title' => array('TRACKING_SETTINGS_GROUP', 'Conversion tracking'), 'controller' => 'admintrackingevents');
		// Who in the team opened, changed, downloaded or anonymised customer data (ConfigboxStaffAudit).
		$system['adminstaffaudit'] = array('title' => array('STAFF_AUDIT_TITLE', 'Staff activity'), 'controller' => 'adminstaffaudit');
		$system['adminhelp'] = array('title' => 'Help', 'controller' => 'adminhelp');
		$sections['system'] = array('items' => $system);

		if (count($legacyCheckout) > 0) {
			$sections['legacycheckout'] = array('listClass' => 'cb-menu-list-legacycheckout', 'items' => array(
				'adminlegacycheckout' => array(
					'title'    => array('ADMIN_MENU_LEGACY_CHECKOUT', 'Legacy checkout'),
					'hint'     => array('ADMIN_MENU_LEGACY_CHECKOUT_HINT', 'Orders and customers of the checkout this store used before Commerce. Still here while you move over.'),
					'children' => $legacyCheckout,
				),
			));
		}

		return $sections;
	}

	/**
	 * Turns definitions into resolved items (see the class comment), dropping - and logging - any an
	 * observer left unusable.
	 *
	 * @param array  $definitions
	 * @param string $where For the log: which list the items came from.
	 * @return array[]
	 */
	protected static function resolveItems($definitions, $where) {

		$items = array();

		foreach ((array) $definitions as $id => $definition) {

			$id = (string) $id;

			if (!is_array($definition) || empty($definition['title'])) {
				KLog::log('Admin menu: item "'.$id.'" in '.$where.' has no title and is left out.', 'warning');
				continue;
			}

			$children = array();
			if (!empty($definition['children'])) {
				$children = self::resolveItems($definition['children'], 'group "'.$id.'"');
			}

			$controller = isset($definition['controller']) ? (string) $definition['controller'] : '';
			$url = isset($definition['url']) ? (string) $definition['url'] : '';

			if (!empty($definition['type'])) {
				$type = (string) $definition['type'];
			}
			elseif (!empty($definition['children'])) {
				$type = 'group';
			}
			else {
				$type = 'link';
			}

			if ($type == 'group' && count($children) == 0) {
				// An empty group (its entries all gated away or removed) is no use as a heading.
				continue;
			}

			if ($type != 'group' && $controller === '' && $url === '') {
				KLog::log('Admin menu: item "'.$id.'" in '.$where.' names neither a controller nor a url and is left out.', 'warning');
				continue;
			}

			if ($url === '' && $controller !== '') {
				$url = KLink::getRoute('index.php?option=com_configbox&controller='.rawurlencode($controller), false);
			}

			if (isset($definition['ajax'])) {
				$ajax = (bool) $definition['ajax'];
			}
			else {
				$ajax = ($controller !== '' && empty($definition['url']));
			}

			$items[$id] = array(
				'id'         => $id,
				'type'       => $type,
				'title'      => self::translate($definition['title']),
				'controller' => $controller,
				'url'        => ($type == 'group') ? '' : $url,
				'ajax'       => $ajax,
				'cssName'    => !empty($definition['cssName']) ? (string) $definition['cssName'] : $id,
				'cssClasses' => isset($definition['cssClasses']) ? trim((string) $definition['cssClasses']) : '',
				'hint'       => !empty($definition['hint']) ? self::translate($definition['hint']) : '',
				'note'       => !empty($definition['note']) ? self::translate($definition['note']) : '',
				'muted'      => !empty($definition['muted']),
				'badge'      => (isset($definition['badge']) && $definition['badge'] !== 0 && $definition['badge'] !== '0') ? (string) $definition['badge'] : '',
				'badgeStyle' => !empty($definition['badgeStyle']) ? (string) $definition['badgeStyle'] : 'warning',
				'open'       => ($type == 'group' && !empty($definition['open'])),
				'children'   => $children,
			);
		}

		return $items;
	}

	/**
	 * @param string|string[] $text A KText key or plain text, or array(key, fallback).
	 * @return string
	 */
	protected static function translate($text) {
		if (is_array($text)) {
			return KText::_((string) reset($text), isset($text[1]) ? (string) $text[1] : NULL);
		}
		return KText::_((string) $text);
	}

}
