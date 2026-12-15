<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxViewCommerce2Partner — the storefront's partner area.
 *
 * `state` decides what it is:
 *   signed_out  what a sales partner is, and where to sign in
 *   none        the application form
 *   pending     "we have your application"
 *   rejected    what the store said, and the form again
 *   suspended   what the store said
 *   approved    the PORTAL - `tab` picks the page:
 *                 overview   figures, what waits for the store, the latest quotes
 *                 quotes     every quote of the company, by customer and status
 *                 orders     every order
 *                 customers  the customers the company keeps, and the form to add or change one
 *                 company    the company's details, its people and its conditions
 *
 * The application form is rendered from ConfigboxCommerce2Partner::getApplicationFields() - which
 * fields there are, and which are required, is the store's setting.
 */
class ConfigboxViewCommerce2Partner extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'commerce2partner';

	/** @var string signed_out | none | pending | rejected | suspended | approved */
	public $state = 'signed_out';

	/** @var string overview | quotes | orders | customers | company */
	public $tab = 'overview';

	/** @var string[] tab => label */
	public $tabs = array();

	/** @var string[] tab => URL */
	public $tabUrls = array();

	/** @var object|null The partner row */
	public $partner;

	/** @var int The signed-in person's party */
	public $partyId = 0;

	/** @var object|null The person's own request / standing (see ConfigboxCommerce2Partner::getEmployee()) */
	public $employee;

	// --- The application ------------------------------------------------------------------------

	/** @var array[] section => fields (ConfigboxCommerce2Partner::getApplicationFields, asked-for only) */
	public $fieldsBySection = array();

	/** @var string[] section => heading */
	public $sections = array();

	/** @var string[] field name => value to prefill (a rejected application, or what was just posted) */
	public $values = array();

	/** @var object[] Countries for the country field: iso code => name */
	public $countries = array();

	/** @var array|null The company's newest change request (ConfigboxCommerce2CompanyChange::project()) */
	public $changeRequest;

	/** @var array[] The fields of the "Request a change" form by section */
	public $changeFieldsBySection = array();

	/** @var string[] What the "Request a change" form starts with: the company's values (or what waits) */
	public $changeValues = array();

	public $urlRequestChange = '';
	public $urlWithdrawChange = '';

	/** @var string[] The sections of the "Edit company details" form: key => heading */
	public $changeSections = array();

	/** @var bool Whether the person may ask for a change (commerce2customer/tmpl/company_change.php) - everybody of a partner may */
	public $mayRequestChange = true;

	/** @var bool The store works with sales territories (ConfigboxCommerce2Territory::isEnabled()) */
	public $territoriesEnabled = false;

	/** @var string[] The company's sales territories as people read them: "Austria", "Bayern, Deutschland" */
	public $territories = array();

	/** @var string The store's name, for "ask {store}" */
	public $storeName = '';

	/** @var array|null The overview's currency tile (ConfigboxDocumentCurrency::getTileState()) */
	public $currencyTile;

	/** @var string Where the currency tile leads: the company tab, at the "Currency" card */
	public $urlCurrencyCard = '';

	// --- The portal -----------------------------------------------------------------------------

	/** @var array Figures for the overview */
	public $stats = array();

	/** @var object[] Quotes (rows with customer_name, prices_released) */
	public $quotes = array();

	/** @var object[] Orders (rows with customer_name) */
	public $orders = array();
	/** @var string[] Order id => the host shop's number, for orders it placed (Magento) */
	public $hostOrderRefs = array();
	/** @var array[] Order id => what the host shop charges (ConfigboxStorefrontCommerceHelper::hostOrderCharges) */
	public $hostCharges = array();

	/** @var object[] The company's customers (cbx_party rows, with quote_count / order_count) */
	public $customers = array();

	/** @var array[] customer party id => its addresses */
	public $customerAddresses = array();

	/** @var object|null The customer being edited */
	public $editCustomer;

	/** @var array|null The first address of the customer being edited */
	public $editAddress;

	/** @var object[] The company's people */
	public $people = array();

	// --- The colleagues (ConfigboxCommerce2PartnerTeam) ----------------------------------------------

	/** @var string employee | supervisor - the signed-in person's role */
	public $role = '';

	/** @var bool The signed-in person is an active supervisor: the colleague tools are theirs */
	public $isSupervisor = false;

	/** @var object[] ConfigboxCommerce2PartnerTeam::getColleagues() */
	public $colleagues = array();

	/** @var string[] role => label */
	public $roles = array();

	/** @var object|null The colleague whose role the form changes (their Edit) */
	public $editColleague;

	/** @var bool The invite form is what the visitor asked for (act=invite) */
	public $showInviteForm = false;

	/** @var object[] Invitations into the company that are still open */
	public $openInvitations = array();

	/** @var string[] colleague party id => the Edit link (opens the role form in a dialog) */
	public $colleagueEditUrls = array();

	/** @var string[] colleague party id => what Remove asks before it hands their documents over */
	public $colleagueRemoveConfirms = array();

	/** @var string own | all - what the company's employees see */
	public $employeeVisibility = 'all';

	public $urlInviteColleague = '';
	public $urlColleagueInvite = '';
	public $urlColleagueRole = '';
	public $urlColleagueSuspend = '';
	public $urlColleagueReactivate = '';
	public $urlColleagueRemove = '';
	public $urlInvitationWithdraw = '';

	/** @var array The company's general rates */
	public $rates = array();

	/** @var bool Whether the person sees every quote and order of the company (ConfigboxCommerce2PartnerTeam::seesAllDocuments()) */
	public $seesAllDocuments = true;

	/** @var array Commerce2CommissionService::getPartnerTotals() */
	public $earnings = array();

	/** @var string[] What the store set for the company, label => value */
	public $conditions = array();

	/** @var array The filters in effect on the quotes / orders tab */
	public $filters = array('customer' => 0, 'status' => '', 'q' => '', 'stage' => 0, 'deal' => '');

	/** @var string[] deal status => label (Commerce2DealService) - the quotes' deal column and filter */
	public $dealStatusLabels = array();

	/** @var string[] stage id => title, every stage (a quote may sit in one switched off) */
	public $dealStageTitles = array();

	/** @var string[] */
	public $quoteStatusLabels = array();

	/** @var string[] */
	public $orderStatusLabels = array();

	public $currency = '';

	public $urlApply = '';

	/** @var string Target of the "Your time zone" form (commerce2customer/tmpl/timezone_card.php) */
	public $urlSaveTimeZone = '';

	/** @var string The zone the person chose themselves, '' when it is decided by their address */
	public $ownTimeZone = '';

	/** @var string Target of the "Currency" form (commerce2customer/tmpl/currency_card.php) */
	public $urlSaveCurrency = '';

	/** @var array What the "Currency" form shows (ConfigboxDocumentCurrency::getPreferenceState()) */
	public $currencyState = array();
	public $urlSaveCustomer = '';
	public $urlArea = '';
	public $urlLogin = '';
	/** @var string The page shown, before routing - where a visitor comes back to from the login. Empty: the area. */
	public $pageLink = '';
	/** @var bool The account request page: a visitor gets the application form and an account with it. */
	public $visitorMayApply = false;
	/** @var string[] What a visitor typed about the account they ask for (never the password) */
	public $accountValues = array('account_first_name' => '', 'account_last_name' => '', 'account_email' => '', 'timezone' => '');
	/** @var bool The form was sent from the account request page */
	public $isRequestPage = false;
	/** @var string[] field name => what is missing or wrong with it, after a refused application */
	public $fieldErrors = array();
	public $urlCart = '';
	/** @var string The product list "Configure a product" leads to; '' when the store chose none (no button then) */
	public $urlProducts = '';
	/** @var string The customers tab with the empty form, at the form */
	public $urlAddCustomer = '';
	/** @var bool The customer form is what the visitor asked for (add or change), so the page opens at it */
	public $showCustomerForm = false;
	/** @var array[] The address fields of the customer form (ConfigboxCommerce2Company::getAddressFieldHtml) */
	public $customerAddress = array('countryId' => 0, 'stateId' => 0, 'countyId' => 0, 'countyName' => '', 'cityId' => 0, 'hasStates' => false, 'hasCounties' => false, 'hasCities' => false, 'showCounty' => true, 'useCityLists' => false);
	/** @var string[] field name => what the company tab prints for it, where that is not the stored value (the country's name) */
	public $factValues = array();

	/** @var string[] quote id => URL */
	public $quoteUrls = array();

	/** @var string[] quote id => PDF URL */
	public $quotePdfUrls = array();

	/** @var string[] order id => URL */
	public $orderUrls = array();

	/** @var string[] customer party id => edit URL */
	public $editUrls = array();

	/** @var string[] customer party id => URL of its quotes */
	public $customerQuoteUrls = array();

	/** @var string[] customer party id => URL of its orders */
	public $customerOrderUrls = array();

	/** @var object[] The customers the customers tab lists - all of them, or those its filters let through */
	public $listedCustomers = array();

	/** @var array The filters in effect on the customers tab: q (name, e-mail, phone), type, activity, country */
	public $customerFilters = array('q' => '', 'type' => '', 'activity' => '', 'country' => '');

	/** @var string[] The countries the customers have addresses in: ISO code => name, by name */
	public $customerCountries = array();

	/** @var string[] The customer form's fields => hidden | optional | required (ConfigboxStorefrontCommerceHelper::getAccountFieldModes) */
	public $customerFieldModes = array();

	/** A quote that is still open: waiting for prices, drafted or sent. */
	const OPEN_QUOTE_STATUSES = array('requested', 'draft', 'sent');

	/** An order that is still open: not completed or cancelled. */
	const OPEN_ORDER_STATUSES = array('pending', 'confirmed', 'shipped');

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return ($this->state === 'approved')
			? KText::_('COMMERCE2_PARTNER_AREA_TITLE', 'Partner area')
			: KText::_('COMMERCE2_PARTNER_TITLE_APPLY', 'Become a sales partner');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		// The country selects are searchable Tom Selects, like the shop's customer form's.
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/kenedo/external/tom-select-2.6.2/css/tom-select.bootstrap5.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/commerce2-partner.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/accountsecurity.css';
		return $urls;
	}

	/**
	 * The customer form's country, state, county and city selects are the shop's own: the module that
	 * loads a country's states, a state's counties and a county's cities comes with them, and makes
	 * them (and the application's country) searchable.
	 */
	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/customerform::initCustomerForm';
		$calls[] = 'configbox/signout::initSignOut';
		// Every form that changes something saves without a page load (ConfigboxXhrFormHelper).
		$calls[] = 'configbox/xhrforms::initXhrForms';
		// "Edit" of a colleague / "Add a customer" and "Edit" of one open their form in a dialog.
		$calls[] = 'configbox/formmodal::initFormModals';
		// The Account security tab (ConfigboxViewAccountsecurity's content).
		$calls[] = 'configbox/accountSecurity::initSection';
		// The company tab's "Edit company details" dialog.
		$calls[] = 'configbox/commerce2companychange::initCompanyChangeDialog';
		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/customerform::initAddressSelectsEach';
		// The list filters are searchable Tom Selects; "Add a customer" and "Edit" bring the form into view.
		$calls[] = 'configbox/storefrontarea::initFilterSelectsEach';
		$calls[] = 'configbox/storefrontarea::initFormJumpEach';
		// The tab row fits the width: tabs that do not fit go into "More", a phone gets one button.
		$calls[] = 'configbox/storefrontarea::initTabsEach';
		$calls[] = 'configbox/formissues::initEach';
		return $calls;
	}

	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'commerce2-partner-view';
		$classes[] = 'commerce2-partner-state-'.$this->state;
		return $classes;
	}

	function prepareTemplateVars() {

		// Quotes past their validity say so in the lists, counts and filters.
		if (ConfigboxUpdateHelper::tableExists('#__cbx_quote')) {
			Commerce2QuoteService::markExpiredQuotes();
		}

		$this->urlArea = KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink(), false);
		$this->urlApply = KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('apply'), false);
		$this->urlSaveTimeZone = KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('company', array('act' => 'timezone')), false);
		$this->ownTimeZone = (string) ConfigboxUserHelper::getUser()->timezone;
		$this->urlSaveCurrency = KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('company', array('act' => 'currency')), false);
		$this->currencyState = ConfigboxDocumentCurrency::getPreferenceState((int) ConfigboxUserHelper::getUserId());
		$this->urlSaveCustomer = KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('customers', array('act' => 'save')), false);
		$this->urlCart = KLink::getRoute('index.php?option=com_configbox&view=cart', false);
		$this->currency = (string) ConfigboxCurrencyHelper::getBaseCurrency()->code;

		if (KenedoPlatform::p()->isLoggedIn() == false) {
			$this->state = 'signed_out';
			$this->urlLogin = ConfigboxCommerce2Partner::getLoginUrl($this->pageLink ? $this->pageLink : ConfigboxCommerce2Partner::getAreaLink());

			if ($this->visitorMayApply) {

				// The application and the account in one go.
				$this->state = 'visitor';
				$this->isRequestPage = true;

				$posted = KSession::get('commerce2_partner_application', array());

				foreach (array_keys($this->accountValues) as $name) {
					if (is_array($posted) && isset($posted[$name])) {
						$this->accountValues[$name] = (string) $posted[$name];
					}
				}

				$this->prepareApplication();
			}

			$this->addViewCssClasses();
			return;
		}

		$this->isRequestPage = ($this->pageLink === ConfigboxCommerce2Partner::getRequestLink());

		$partyId = (int) ConfigboxCommerce2Party::resolveOrCreateCurrentParty();
		$this->partyId = $partyId;

		// The company - once the store approved the person for one. Until then there is only their request.
		$this->partner = ConfigboxCommerce2Partner::getPartnerForParty($partyId);
		$this->employee = ConfigboxCommerce2Partner::getEmployee($partyId);
		$this->state = ConfigboxCommerce2Partner::getStateForParty($partyId);

		if ($this->state === 'none' || $this->state === ConfigboxCommerce2Partner::STATUS_REJECTED) {
			$this->prepareApplication();
		}

		if ($this->state === ConfigboxCommerce2Partner::STATUS_APPROVED) {
			$this->preparePortal($partyId);
		}

		$this->addViewCssClasses();
	}

	/** What the application form needs. */
	protected function prepareApplication() {

		$this->sections = ConfigboxCommerce2Partner::getApplicationSections();

		foreach (ConfigboxCommerce2Partner::getApplicationFields(true) as $name => $field) {

			// A visitor gives their name with the account; it is the contact's too (the apply task).
			if ($this->state === 'visitor' && in_array($name, array('contact_first_name', 'contact_last_name'), true)) {
				continue;
			}

			$this->fieldsBySection[$field['section']][] = $field;

			// What was just posted and refused comes first, then what a declined request said.
			$posted = KSession::get('commerce2_partner_application', array());

			if (is_array($posted) && isset($posted[$name])) {
				$this->values[$name] = (string) $posted[$name];
			}
			elseif ($this->employee && $name === 'company_name') {
				$this->values[$name] = (string) $this->employee->company_name;
			}
			elseif ($this->employee && isset($this->employee->info[$name])) {
				$this->values[$name] = (string) $this->employee->info[$name];
			}
			else {
				$this->values[$name] = '';
			}

			if ($field['input'] === 'country' && !$this->countries) {
				foreach ((array) ConfigboxCountryHelper::getCountries() as $country) {
					if (!empty($country->country_2_code)) {
						$this->countries[strtoupper($country->country_2_code)] = (string) $country->country_name;
					}
				}
			}
		}

		KSession::delete('commerce2_partner_application');

		$issues = KSession::get('commerce2_partner_application_issues', array());
		$this->fieldErrors = is_array($issues) ? $issues : array();
		KSession::delete('commerce2_partner_application_issues');
	}

	/**
	 * What the portal needs - only what the requested tab shows.
	 *
	 * @param int $partyId
	 */
	protected function preparePortal($partyId) {

		$this->urlProducts = ConfigboxCommerce2Partner::getProductListUrl();

		$this->tabs = array(
			'overview'  => KText::_('COMMERCE2_PARTNER_TAB_OVERVIEW', 'Overview'),
			'quotes'    => KText::_('COMMERCE2_PARTNER_TAB_QUOTES', 'Quotes'),
			'orders'    => KText::_('COMMERCE2_PARTNER_TAB_ORDERS', 'Orders'),
			'customers' => KText::_('COMMERCE2_PARTNER_TAB_CUSTOMERS', 'Customers'),
			'company'   => KText::_('COMMERCE2_PARTNER_TAB_COMPANY', 'Company'),
			// What the person's own AI assistants did here as them - their own entries, nobody else's.
			'activity'  => KText::_('AGENTLOG_TITLE', 'Agent activity'),
		);

		// "AI agents": how to let an assistant work with this account (ConfigboxViewAgentaccess holds
		// the content). Not there where the store closed the door to customers' assistants.
		if (ConfigboxAgentAccess::isSwitchedOn()) {
			$this->tabs['agents'] = KText::_('AGENT_PAGE_TITLE', 'AI agents');
		}

		// "Account security": password, authenticator app, backup codes, passkeys (ConfigboxViewAccountsecurity holds the content).
		if (ConfigboxAccountSecurity::isAvailable()) {
			$this->tabs['security'] = KText::_('ACCOUNT_TAB_TITLE', 'Account');
		}

		$tab = KRequest::getKeyword('tab', 'overview');
		$this->tab = isset($this->tabs[$tab]) ? $tab : 'overview';

		// Editing a customer happens on the customers tab, whatever the link said.
		if (KRequest::getInt('customer_party_id') && $this->tab !== 'quotes' && $this->tab !== 'orders') {
			$this->tab = 'customers';
		}

		foreach ($this->tabs as $key => $label) {
			$this->tabUrls[$key] = KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink(($key === 'overview') ? '' : $key), false);
		}

		$this->urlAddCustomer = KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('customers', array('act' => 'new')), false).'#commerce2-partner-customer-form';

		$this->quoteStatusLabels = ConfigboxCommerceEnums::quoteStatus();
		$this->orderStatusLabels = ConfigboxCommerceEnums::orderStatus();
		$this->rates = Commerce2CommissionService::resolveRates($this->partner, 0);
		// An employee who sees only their own documents sees what their own orders earned.
		$this->seesAllDocuments = ConfigboxCommerce2PartnerTeam::seesAllDocuments($partyId);
		$this->earnings = Commerce2CommissionService::getPartnerTotals((int) $this->partner->id, $this->seesAllDocuments ? 0 : $partyId);

		$this->filters = array(
			'customer' => KRequest::getInt('filter_customer', 0),
			'status'   => KRequest::getKeyword('filter_status', ''),
			'q'        => trim(KRequest::getString('filter_q', '')),
			// The quotes tab only: the deal's stage and its status (Commerce2DealService) - named apart from
			// filter_status, which is the quote's own status.
			'stage'    => KRequest::getInt('filter_stage', 0),
			'deal'     => KRequest::getKeyword('filter_deal_status', ''),
		);

		$this->dealStatusLabels = Commerce2DealService::statusLabels();
		foreach (Commerce2DealService::getStages(false) as $stage) {
			$this->dealStageTitles[$stage->id] = $stage->title;
		}

		$visible = Commerce2QuoteService::visibilityCondition($partyId, 'd.', 'quote');
		$visibleOrders = Commerce2QuoteService::visibilityCondition($partyId, 'd.', 'order');
		$db = KenedoPlatform::getDb();

		if ($this->tab === 'overview') {

			// The currency prices are shown in, with the way to the card that changes it.
			$this->currencyTile = ConfigboxDocumentCurrency::getTileState((int) ConfigboxUserHelper::getUserId());
			$this->urlCurrencyCard = KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('company'), false).'#commerce2-currency-form';

			$db->setQuery("SELECT d.`status`, COUNT(*) AS `number` FROM `#__cbx_quote` AS d WHERE ".$visible." GROUP BY d.`status`");
			$byStatus = array();
			foreach ((array) $db->loadObjectList() as $row) {
				$byStatus[$row->status] = (int) $row->number;
			}

			$db->setQuery("SELECT COUNT(*) FROM `#__cbx_order` AS d WHERE ".$visibleOrders);
			$orderCount = (int) $db->loadResult();

			$this->stats = array(
				'openQuotes'    => (isset($byStatus['draft']) ? $byStatus['draft'] : 0) + (isset($byStatus['sent']) ? $byStatus['sent'] : 0),
				'waitingQuotes' => isset($byStatus['requested']) ? $byStatus['requested'] : 0,
				'orders'        => $orderCount,
				'customers'     => count(ConfigboxCommerce2Party::listCustomersForAgent($partyId)),
			);

			$this->quotes = $this->loadQuotes($visible, '', 5);
		}

		if ($this->tab === 'quotes') {
			$this->quotes = $this->loadQuotes($visible, $this->filterSql('quote_number', $this->quoteStatusLabels).$this->dealFilterSql(), 200);
			$this->customers = ConfigboxCommerce2Party::listCustomersForAgent($partyId);
		}

		if ($this->tab === 'orders') {

			$db->setQuery("SELECT d.*, c.`display_name` AS `customer_name`
				FROM `#__cbx_order` AS d
				LEFT JOIN `#__cbx_party` AS c ON c.`id` = d.`customer_party_id`
				WHERE ".$visibleOrders.$this->filterSql('order_number', $this->orderStatusLabels)."
				ORDER BY d.`created_at` DESC, d.`id` DESC LIMIT 200");
			$this->orders = (array) $db->loadObjectList();
			$this->hostOrderRefs = ConfigboxStorefrontCommerceHelper::hostOrderRefsOf($this->orders);
			$this->hostCharges = ConfigboxStorefrontCommerceHelper::hostOrderCharges($this->orders, $this->hostOrderRefs, $partyId);

			foreach ($this->orders as $order) {
				$this->orderUrls[$order->id] = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $order->id), false);
			}

			$this->customers = ConfigboxCommerce2Party::listCustomersForAgent($partyId);
		}

		if ($this->tab === 'customers') {

			$this->customers = ConfigboxCommerce2Party::listCustomersForAgent($partyId);
			$editId = KRequest::getInt('customer_party_id');

			// All of them, and how many are open: an open quote waits for prices, is drafted or sent; an
			// open order is not completed or cancelled yet.
			$counts = array('quote' => array(), 'order' => array(), 'openQuote' => array(), 'openOrder' => array());
			$open = array('openQuote' => array('quote', self::OPEN_QUOTE_STATUSES), 'openOrder' => array('order', self::OPEN_ORDER_STATUSES));

			if ($this->customers) {

				$ids = array();
				foreach ($this->customers as $customer) {
					$ids[] = (int) $customer->id;
				}

				// Counted as the lists they lead to count: what this person sees.
				foreach (array('quote', 'order') as $type) {
					$visibleOwn = Commerce2QuoteService::visibilityCondition($partyId, '', $type);
					$db->setQuery("SELECT `customer_party_id`, COUNT(*) AS `number` FROM `#__cbx_".$type."` WHERE `customer_party_id` IN (".implode(',', $ids).") AND ".$visibleOwn." GROUP BY `customer_party_id`");
					foreach ((array) $db->loadObjectList() as $row) {
						$counts[$type][(int) $row->customer_party_id] = (int) $row->number;
					}
				}

				foreach ($open as $key => $openType) {
					$db->setPreparedQuery("SELECT `customer_party_id`, COUNT(*) AS `number` FROM `#__cbx_".$openType[0]."` WHERE `customer_party_id` IN (:ids) AND `status` IN (:statuses) AND ".Commerce2QuoteService::visibilityCondition($partyId, '', $openType[0])." GROUP BY `customer_party_id`", array('ids' => $ids, 'statuses' => $openType[1]));
					foreach ((array) $db->loadObjectList() as $row) {
						$counts[$key][(int) $row->customer_party_id] = (int) $row->number;
					}
				}
			}

			$this->customerFilters = array(
				'q'        => trim(KRequest::getString('filter_q', '')),
				'type'     => KRequest::getKeyword('filter_type', ''),
				'activity' => KRequest::getKeyword('filter_activity', ''),
				'country'  => strtoupper(KRequest::getKeyword('filter_country', '')),
			);

			foreach ($this->customers as $customer) {

				$customer->quote_count = isset($counts['quote'][(int) $customer->id]) ? $counts['quote'][(int) $customer->id] : 0;
				$customer->order_count = isset($counts['order'][(int) $customer->id]) ? $counts['order'][(int) $customer->id] : 0;
				$customer->open_quote_count = isset($counts['openQuote'][(int) $customer->id]) ? $counts['openQuote'][(int) $customer->id] : 0;
				$customer->open_order_count = isset($counts['openOrder'][(int) $customer->id]) ? $counts['openOrder'][(int) $customer->id] : 0;

				$this->customerAddresses[$customer->id] = ConfigboxStorefrontCommerceHelper::projectAddresses(array((int) $customer->id));
				$this->editUrls[$customer->id] = KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('customers', array('customer_party_id' => (int) $customer->id)), false).'#commerce2-partner-customer-form';
				$this->customerQuoteUrls[$customer->id] = KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('quotes', array('filter_customer' => (int) $customer->id)), false);
				$this->customerOrderUrls[$customer->id] = KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('orders', array('filter_customer' => (int) $customer->id)), false);

				foreach ($this->customerAddresses[$customer->id] as $customerAddress) {
					if ($customerAddress['countryCode'] !== '') {
						$this->customerCountries[strtoupper($customerAddress['countryCode'])] = '';
					}
				}

				if ($editId && (int) $customer->id === $editId) {
					$this->editCustomer = $customer;
					$this->editAddress = $this->customerAddresses[$customer->id] ? $this->customerAddresses[$customer->id][0] : null;
				}

				if ($this->customerMatchesFilters($customer)) {
					$this->listedCustomers[] = $customer;
				}
			}

			// The countries the customers are in, by name, for the country filter.
			foreach (array_keys($this->customerCountries) as $code) {
				$country = ConfigboxCountryHelper::getCountry((int) ConfigboxCommerce2Company::getCountryIdForCode($code));
				$this->customerCountries[$code] = ($country && !empty($country->country_name)) ? ConfigboxCountryHelper::getLocalizedName($code, (string) $country->country_name) : $code;
			}
			asort($this->customerCountries);

			// Which of the form's fields show and which must be filled in: the store's customer fields.
			$this->customerFieldModes = ConfigboxStorefrontCommerceHelper::getAccountFieldModes();

			// The form's country, state and county selects, set to what the address has.
			// County and city as the customer fields allow, cities where the store keeps a list.
			$this->customerAddress = array_merge($this->customerAddress, ConfigboxStorefrontCommerceHelper::getAddressFormPlace(
				ConfigboxStorefrontCommerceHelper::getAddressPlace($this->editAddress ? (int) $this->editAddress['addressId'] : 0)
			));

			// The form is always on the page; asked for (add, change, or nobody to list yet) it is where the page opens.
			$this->showCustomerForm = ($this->editCustomer || KRequest::getKeyword('act', '') === 'new' || !$this->customers);
		}

		if ($this->tab === 'company') {

			$this->people = ConfigboxCommerce2Partner::getPeople((int) $this->partner->id);
			$this->prepareColleagues($partyId);
			$this->sections = ConfigboxCommerce2Partner::getApplicationSections();

			foreach (ConfigboxCommerce2Partner::getApplicationFields(false) as $name => $field) {
				if ($name !== 'application_note' && isset($this->partner->$name) && trim((string) $this->partner->$name) !== '') {
					$this->fieldsBySection[$field['section']][] = $field;
					$this->values[$name] = (string) $this->partner->$name;

					// A currency reads as its name, not as the id it is kept by.
					if ($field['input'] === 'currency') {
						$currency = ConfigboxCurrencyHelper::getAnyCurrency((int) $this->partner->$name);
						$this->factValues[$name] = $currency ? (string) $currency->code : '';
					}

					// A country reads as its name, not as the code it is kept by.
					if ($field['input'] === 'country') {
						$country = ConfigboxCountryHelper::getCountry((int) ConfigboxCommerce2Company::getCountryIdForCode($this->partner->$name));
						if ($country && !empty($country->country_name)) {
							$this->factValues[$name] = (string) $country->country_name;
						}
					}
				}
			}

			// Asking for a change of these details, and what became of the last request.
			$latest = ConfigboxCommerce2CompanyChange::getLatest((int) $this->partner->id);
			$this->changeRequest = ConfigboxCommerce2CompanyChange::project($latest);
			$company = ConfigboxCommerce2Company::getCompany((int) $this->partner->id);
			$this->changeValues = $company ? ConfigboxCommerce2CompanyChange::getCurrentValues($company) : array();

			if ($latest && $latest->status === ConfigboxCommerce2CompanyChange::STATUS_PENDING) {
				foreach ($latest->proposed as $name => $value) {
					$this->changeValues[$name] = (string) $value;
				}
			}

			foreach (ConfigboxCommerce2CompanyChange::getFields() as $name => $field) {
				$this->changeFieldsBySection[$field['section']][] = $field;
				if ($field['input'] === 'country' && !$this->countries) {
					foreach ((array) ConfigboxCountryHelper::getCountries() as $country) {
						if (!empty($country->country_2_code)) {
							$this->countries[strtoupper($country->country_2_code)] = (string) $country->country_name;
						}
					}
				}
			}

			$this->changeSections = $this->sections;
			$this->urlRequestChange = KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('company', array('act' => 'change-request')), false);
			$this->urlWithdrawChange = KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('company', array('act' => 'change-withdraw')), false);

			// Where the company sells, as the store assigned it - shown, not changed here.
			$this->territoriesEnabled = ConfigboxCommerce2Territory::isEnabled();
			if ($this->territoriesEnabled) {
				$this->territories = ConfigboxCommerce2Territory::getPlaceNames((int) $this->partner->id, KenedoPlatform::p()->getLanguageTag());
				$shopData = ConfigboxStoreHelper::getStoreRecord();
				$this->storeName = ($shopData && !empty($shopData->shopname)) ? (string) $shopData->shopname : (string) KenedoPlatform::p()->getMailerFromName();
			}

			$pricingMode = Commerce2QuoteService::resolvePricingMode($partyId);
			$pricingLabels = ConfigboxCommerceEnums::quotePricingMode();
			$disclosureLabels = ConfigboxCommerceEnums::customerDisclosure();
			$disclosure = ConfigboxCommerce2Partner::getCustomerDisclosure($this->partner);

			$this->conditions = array(
				KText::_('COMMERCE2_PARTNER_LABEL_PRICING', 'Pricing') => isset($pricingLabels[$pricingMode]) ? $pricingLabels[$pricingMode] : $pricingMode,
				KText::_('COMMERCE2_PARTNER_CONDITION_ORDERS', 'Ordering') => ((int) $this->partner->may_place_orders === 1)
					? KText::_('COMMERCE2_PARTNER_CONDITION_ORDERS_YES', 'You can place orders and accept quotes.')
					: KText::_('COMMERCE2_PARTNER_CONDITION_ORDERS_NO', 'You raise quotes; we turn them into orders with you.'),
				KText::_('COMMERCE2_PARTNER_CONDITION_DISCLOSURE', 'Your customers') => isset($disclosureLabels[$disclosure]) ? $disclosureLabels[$disclosure] : $disclosure,
			);
		}
	}

	/**
	 * The Company tab's "Accounts in this company": everybody sees who works for the company and their
	 * role; a supervisor also gets the tools - invite, change a role, suspend, reactivate, remove.
	 *
	 * @param int $partyId
	 */
	protected function prepareColleagues($partyId) {

		$this->roles = ConfigboxCommerce2PartnerTeam::getRoles();
		$this->role = ConfigboxCommerce2PartnerTeam::getRole($partyId);
		$this->isSupervisor = ConfigboxCommerce2PartnerTeam::isSupervisor($partyId);
		$this->colleagues = ConfigboxCommerce2PartnerTeam::getColleagues((int) $this->partner->id);
		$this->employeeVisibility = ConfigboxCommerce2PartnerTeam::getVisibility($this->partner);

		if (!$this->isSupervisor) {
			return;
		}

		$act = function($act) {
			return KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('company', array('act' => $act)), false);
		};

		$this->urlInviteColleague = $act('invite').'#commerce2-partner-invite-form';
		$this->urlColleagueInvite = $act('colleague-invite');
		$this->urlColleagueRole = $act('colleague-role');
		$this->urlColleagueSuspend = $act('colleague-suspend');
		$this->urlColleagueReactivate = $act('colleague-reactivate');
		$this->urlColleagueRemove = $act('colleague-remove');
		$this->urlInvitationWithdraw = $act('invitation-withdraw');
		$this->showInviteForm = (KRequest::getKeyword('act', '') === 'invite');
		$this->openInvitations = ConfigboxCommerce2PartnerTeam::getOpenInvitations((int) $this->partner->id);

		$editId = KRequest::getInt('colleague_party_id');

		foreach ($this->colleagues as $colleague) {

			$id = (int) $colleague->party_id;
			$this->colleagueEditUrls[$id] = KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('company', array('colleague_party_id' => $id)), false).'#commerce2-partner-colleague-form';
			$this->colleagueRemoveConfirms[$id] = ConfigboxCommerce2PartnerTeam::describeRemoval((string) $colleague->display_name, ConfigboxCommerce2PartnerTeam::getHandoverCounts($id));

			if ($editId && $id === $editId) {
				$this->editColleague = $colleague;
			}
		}
	}

	/**
	 * Whether a customer passes the customers tab's filters.
	 *
	 * @param object $customer A row of listCustomersForAgent(), with its counts
	 * @return bool
	 */
	protected function customerMatchesFilters($customer) {

		$filters = $this->customerFilters;

		if ($filters['q'] !== '') {
			$haystack = mb_strtolower(implode(' ', array((string) $customer->display_name, (string) $customer->email, (string) $customer->phone)));
			if (mb_strpos($haystack, mb_strtolower($filters['q'])) === false) {
				return false;
			}
		}

		if ($filters['type'] !== '' && $filters['type'] !== (string) $customer->kind) {
			return false;
		}

		if ($filters['activity'] === 'open_quotes' && !$customer->open_quote_count) {
			return false;
		}
		if ($filters['activity'] === 'open_orders' && !$customer->open_order_count) {
			return false;
		}
		if ($filters['activity'] === 'nothing_yet' && ($customer->quote_count || $customer->order_count)) {
			return false;
		}

		if ($filters['country'] !== '') {
			$inCountry = false;
			foreach ($this->customerAddresses[$customer->id] as $address) {
				if (strtoupper($address['countryCode']) === $filters['country']) {
					$inCountry = true;
				}
			}
			if (!$inCountry) {
				return false;
			}
		}

		return true;
	}

	/** @return bool Whether any filter of the customers tab is in effect */
	function hasCustomerFilters() {
		return implode('', $this->customerFilters) !== '';
	}

	/**
	 * @param string   $visible The visibility condition, on alias d.
	 * @param string   $filter  Further AND conditions (see filterSql())
	 * @param int      $limit
	 * @return object[]
	 */
	protected function loadQuotes($visible, $filter, $limit) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT d.*, c.`display_name` AS `customer_name`
			FROM `#__cbx_quote` AS d
			LEFT JOIN `#__cbx_party` AS c ON c.`id` = d.`customer_party_id`
			WHERE ".$visible.$filter."
			ORDER BY d.`created_at` DESC, d.`id` DESC LIMIT ".(int) $limit);
		$quotes = (array) $db->loadObjectList();

		foreach ($quotes as $quote) {
			$quote->prices_released = Commerce2QuoteService::pricesAreReleased($quote);
			$this->quoteUrls[$quote->id] = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $quote->id), false);
			$this->quotePdfUrls[$quote->id] = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $quote->id, 'pdf'), false);
		}

		return $quotes;
	}

	/**
	 * The quotes tab's deal filters as SQL, on alias d: the stage, open / won / lost.
	 *
	 * @return string '' or ' AND …'
	 */
	protected function dealFilterSql() {

		$sql = '';

		if ($this->filters['stage'] && isset($this->dealStageTitles[$this->filters['stage']])) {
			$sql .= " AND d.`deal_stage_id` = ".(int) $this->filters['stage']." AND d.`deal_status` = 'open'";
		}

		if ($this->filters['deal'] !== '' && isset($this->dealStatusLabels[$this->filters['deal']])) {
			$sql .= " AND d.`deal_status` = '".KenedoPlatform::getDb()->getEscaped($this->filters['deal'])."'";
		}

		return $sql;
	}

	/**
	 * The list filters as SQL, on alias d.
	 *
	 * @param string   $numberColumn quote_number | order_number
	 * @param string[] $statuses     The statuses that exist (status => label)
	 * @return string '' or ' AND …'
	 */
	protected function filterSql($numberColumn, array $statuses) {

		$db = KenedoPlatform::getDb();
		$sql = '';

		if ($this->filters['customer']) {
			$sql .= " AND d.`customer_party_id` = ".(int) $this->filters['customer'];
		}

		if ($this->filters['status'] !== '' && isset($statuses[$this->filters['status']])) {
			$sql .= " AND d.`status` = '".$db->getEscaped($this->filters['status'])."'";
		}

		if ($this->filters['q'] !== '') {
			$like = "'%".$db->getEscaped($this->filters['q'])."%'";
			// The number people have from the shop (Magento) finds the order, too
			$hostNumber = ($numberColumn === 'order_number' && ConfigboxCommerce2Settings::hostOwnsCheckout()) ? " OR d.`host_order_ref` LIKE ".$like : '';
			$sql .= " AND (d.`".$numberColumn."` LIKE ".$like.$hostNumber." OR d.`customer_reference` LIKE ".$like." OR c.`display_name` LIKE ".$like.")";
		}

		return $sql;
	}


	// ------------------------------------------------------------------------------------------------
	// The dialog "Add to a quote" of the configurator page (template quotedialog)
	// ------------------------------------------------------------------------------------------------

	/** @var object[] The company's quotes a configuration can still go into (Commerce2QuoteService::getQuotesOpenForLines) */
	public $dialogQuotes = array();
	/** @var object[] The customers a new quote can be for */
	public $dialogCustomers = array();
	/** @var bool A new quote may leave the customer out */
	public $dialogCustomerOptional = false;
	/** @var bool The person sees prices - the quotes' totals are shown */
	public $dialogShowsPrices = false;

	/**
	 * @param int $partyId The person of a sales partner who finished a configuration
	 */
	function prepareQuoteDialog($partyId) {

		$partner = ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId);

		$this->dialogQuotes = Commerce2QuoteService::getQuotesOpenForLines($partyId);
		$this->dialogCustomers = ConfigboxCommerce2Party::listCustomersForAgent($partyId);
		$this->dialogCustomerOptional = (ConfigboxCommerce2Partner::getCustomerDisclosure($partner) !== 'required');
		$this->dialogShowsPrices = (Commerce2QuoteService::resolvePricingMode($partyId) !== 'on_request');
	}

}
