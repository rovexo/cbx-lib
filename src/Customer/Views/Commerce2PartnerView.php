<?php

namespace Rovexo\CbxCore\Customer\Views;

use Commerce2CommissionService;
use Commerce2DealService;
use Commerce2QuoteService;
use ConfigboxBuyerType;
use ConfigboxCommerce2Company;
use ConfigboxCommerce2CompanyChange;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2PartnerTeam;
use ConfigboxCommerce2Party;
use ConfigboxCommerce2Settings;
use ConfigboxCommerce2Territory;
use ConfigboxCommerceEnums;
use ConfigboxCountryHelper;
use ConfigboxCurrencyHelper;
use ConfigboxCustomerSelectHelper;
use ConfigboxDocumentCurrency;
use ConfigboxGuestAccount;
use ConfigboxLoginHelper;
use ConfigboxSavedCarts;
use ConfigboxStorefrontCommerceHelper;
use ConfigboxStoreHelper;
use ConfigboxUpdateHelper;
use ConfigboxUserHelper;
use KenedoPlatform;
use KRequest;
use KSession;
use Rovexo\CbxCore\Customer\Views\Commerce2PartnerView as ConfigboxViewCommerce2Partner;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_keys;
use function array_merge;
use function array_pop;
use function array_slice;
use function asort;
use function count;
use function implode;
use function in_array;
use function is_array;
use function mb_strpos;
use function mb_strtolower;
use function number_format;
use function rtrim;
use function strtoupper;
use function trim;

/**
 * ConfigboxViewCommerce2Partner — the storefront's partner area.
 *
 * `state` decides what it is:
 *   signed_out  what a sales partner is, and where to sign in
 *   none        the application form
 *   pending     "we have your application"
 *   rejected    what the store said, and the form again
 *   suspended   what the store said
 *   approved    the PORTAL - `tab` picks the page, the part tmpl/tab_<tab>.php:
 *                 overview   figures, what waits for the store, the latest quotes
 *                 quotes     every quote of the company, by customer, status, deal and stage
 *                 orders     every order
 *                 customers  the customers the company keeps, and the form to add or change one
 *                 company    the company's details, its colleagues, its conditions, time zone and currency
 *                 activity   what the person's own AI assistants did here
 *                 agents     letting an AI assistant work with the account (where the store allows it)
 *                 security   password, authenticator app, passkeys (where available)
 *
 * The parts, each overridable alone (docs/customization/storefront/partner-area.md): default.php (the states, the
 * portal's head and tab row), tab_<tab>.php, list_quotes.php, list_orders.php, list_filters.php (from
 * $filterBar), customer_field.php, colleagues.php, colleague_roles_help.php - and, from the customer area
 * (renderPartOf('commerce2customer', ...)), currency_tile.php, currency_card.php, timezone_card.php,
 * signed_in.php and company_change.php.
 *
 * The application form is rendered from ConfigboxCommerce2Partner::getApplicationFields() - which
 * fields there are, and which are required, is the store's setting.
 */
#[LegacyName('ConfigboxViewCommerce2Partner')]
class Commerce2PartnerView extends KenedoView {

	/** @var array The parcels of the orders on the page, by order id; empty: the list shows no column "Delivery" */
	public $shipmentsByOrder = array();

	/** @var array What refunds of the orders on the page took back from the commission, by order id (Sales\Commission\DeductionList) */
	public $deductionsByOrder = array();

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2partner';

	/** The browser's title is the page's (KenedoView::display()). */
	public $setsDocumentTitle = true;

	public $component = 'com_configbox';
	public $controllerName = 'commerce2partner';

	/** @var string signed_out | visitor | none | pending | rejected | suspended | approved */
	public $state = 'signed_out';

	/** @var string overview | quotes | orders | customers | company | activity | agents | security - see $tabs */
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

	// --- What the parts read (set by the part that renders them) ---------------------------------------

	/** @var int The quotes and orders tabs show so many, and "Show more" so many more */
	const PAGE_SIZE = 25;

	/** @var array How many quotes or orders there are and are shown, and where "Show more" leads (commerce2customer/tmpl/list_paging.php) */
	public $paging = array('total' => 0, 'shown' => 0, 'urlMore' => '');

	/** @var array The filter bar tmpl/list_filters.php prints - see getDocumentFilterBar() */
	public $filterBar = array();

	/** @var array The account field tmpl/customer_field.php prints: name, label, type, value, mode, autocomplete */
	public $customerField = array();

	/** @var string What commerce2customer/tmpl/company_change.php prints: button | status | dialog */
	public $changePart = '';

	/** @var string[] The countries the customers have addresses in: ISO code => name, by name */
	public $customerCountries = array();

	/** @var string[] The customer form's fields => hidden | optional | required (ConfigboxStorefrontCommerceHelper::getAccountFieldModes) */
	public $customerFieldModes = array();

	/** A quote that is still open: waiting for prices, drafted or sent. */
	const OPEN_QUOTE_STATUSES = array('requested', 'draft', 'sent');

	/** An order that is still open: not completed or cancelled. */
	const OPEN_ORDER_STATUSES = array('pending', 'confirmed', 'partly_shipped', 'shipped');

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
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/commerce2-partner.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/accountsecurity.css';
		return $urls;
	}

	/**
	 * The customer form's country, state, county and city selects are the shop's own: the module that
	 * loads a country's states, a state's counties and a county's cities comes with them, and makes
	 * them (and the application's country) searchable.
	 */
	/** @var object|null The tab "Saved carts" (ConfigboxSavedCarts::getTabData()) */
	public $savedCarts = null;

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/customerform::initCustomerForm';
		$calls[] = 'configbox/signout::initSignOut';
		// Every form that changes something saves without a page load (ConfigboxXhrFormHelper).
		$calls[] = 'configbox/xhrforms::initXhrForms';
		// "Open in cart" of a saved cart asks before it replaces the cart.
		$calls[] = 'configbox/savedcarts::initSavedCarts';
		// "Edit" of a colleague / "Add a customer" and "Edit" of one open their form in a dialog.
		$calls[] = 'configbox/formmodal::initFormModals';
		// The Account security tab (ConfigboxViewAccountsecurity's content).
		$calls[] = 'configbox/accountSecurity::initSection';
		// Its "Your data" part: Download my data (ConfigboxControllerPrivacy).
		$calls[] = 'configbox/dataDownload::initEach';
		// The company tab's "Edit company details" dialog.
		$calls[] = 'configbox/commerce2companychange::initCompanyChangeDialog';
		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/customerform::initAddressSelectsEach';
		// The list filters are searchable Tom Selects; "Add a customer" and "Edit" bring the form into view.
		$calls[] = 'configbox/storefrontarea::initFilterSelectsEach';
		$calls[] = 'configbox/storefrontarea::initFilterFoldEach';
		$calls[] = 'configbox/storefrontarea::initListMoreEach';
		$calls[] = 'configbox/storefrontarea::initFormJumpEach';
		// The tab row fits the width: tabs that do not fit go into "More", a phone gets one button.
		$calls[] = 'configbox/storefrontarea::initTabsEach';
		// The AI agents tab: links to its sections
		$calls[] = 'configbox/storefrontarea::initSectionLinksEach';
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

		$partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();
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

		$this->tabs = ConfigboxCommerce2Partner::getTabs();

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

		$this->quoteStatusLabels = ConfigboxStorefrontCommerceHelper::getQuoteStatusFilter();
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
			// The newest PAGE_SIZE, "Show more" adds as many again - searched and filtered over all of them
			$filter = $this->filterSql('quote_number', $this->quoteStatusLabels).$this->dealFilterSql();
			$db->setQuery("SELECT COUNT(*) FROM `#__cbx_quote` AS d LEFT JOIN `#__cbx_party` AS c ON c.`id` = d.`customer_party_id` WHERE ".$visible.$filter);
			$total = (int) $db->loadResult();
			$show = ConfigboxStorefrontCommerceHelper::getShowCount(self::PAGE_SIZE);
			$this->quotes = $this->loadQuotes($visible, $filter, $show + 1);
			$firstMore = (count($this->quotes) > $show) ? array_pop($this->quotes) : null;
			$this->paging = ConfigboxStorefrontCommerceHelper::makePaging($total, count($this->quotes), $firstMore ? $this->getListUrl('quotes', $show + self::PAGE_SIZE).'#commerce2-quote-row-'.(int) $firstMore->id : '');
			$this->customers = ConfigboxCommerce2Party::listCustomersForAgent($partyId);
		}

		if ($this->tab === 'orders') {

			$filter = $this->filterSql('order_number', $this->orderStatusLabels);
			$db->setQuery("SELECT COUNT(*) FROM `#__cbx_order` AS d LEFT JOIN `#__cbx_party` AS c ON c.`id` = d.`customer_party_id` WHERE ".$visibleOrders.$filter);
			$total = (int) $db->loadResult();
			$show = ConfigboxStorefrontCommerceHelper::getShowCount(self::PAGE_SIZE);

			$db->setQuery("SELECT d.*, c.`display_name` AS `customer_name`
				FROM `#__cbx_order` AS d
				LEFT JOIN `#__cbx_party` AS c ON c.`id` = d.`customer_party_id`
				WHERE ".$visibleOrders.$filter."
				ORDER BY d.`created_at` DESC, d.`id` DESC LIMIT ".(int) ($show + 1));
			$this->orders = (array) $db->loadObjectList();
			$firstMore = (count($this->orders) > $show) ? array_pop($this->orders) : null;
			$this->paging = ConfigboxStorefrontCommerceHelper::makePaging($total, count($this->orders), $firstMore ? $this->getListUrl('orders', $show + self::PAGE_SIZE).'#commerce2-order-row-'.(int) $firstMore->id : '');
			$this->shipmentsByOrder = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Shipments\Shipments::class)->getOfOrders(array_map('intval', array_column($this->orders, 'id')));
			$this->deductionsByOrder = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Commission\DeductionList::class)->getOfOrders(array_map('intval', array_column($this->orders, 'id')));
			$this->hostOrderRefs = ConfigboxStorefrontCommerceHelper::hostOrderRefsOf($this->orders);
			$this->hostCharges = ConfigboxStorefrontCommerceHelper::hostOrderCharges($this->orders, $this->hostOrderRefs, $partyId);

			foreach ($this->orders as $order) {
				$this->orderUrls[$order->id] = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $order->id), false);
			}

			$this->customers = ConfigboxCommerce2Party::listCustomersForAgent($partyId);
		}

		if ($this->tab === 'savedcarts') {
			$show = ConfigboxStorefrontCommerceHelper::getShowCount(self::PAGE_SIZE);
			$this->savedCarts = ConfigboxSavedCarts::getTabData(function(array $params) {
				return ConfigboxCommerce2Partner::getAreaLink('savedcarts', $params);
			}, $show);
			$this->paging = ConfigboxStorefrontCommerceHelper::makePaging($this->savedCarts->total, count($this->savedCarts->carts), $this->savedCarts->urlMore);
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
							$this->factValues[$name] = ConfigboxCountryHelper::getLocalizedName($this->partner->$name, (string) $country->country_name);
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
	/**
	 * A percentage as the area shows it: 12.5 %, 10 %.
	 *
	 * @param float|string $value
	 * @return string
	 */
	function formatPercent($value) {
		return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.').' %';
	}

	/**
	 * The filter bar of the quotes or the orders tab, for tmpl/list_filters.php: search, customer, status - the
	 * quotes tab also the deal's status and stage. A store adds or drops a filter by overriding the view's
	 * method in a customization class, or the part list_filters.php.
	 *
	 * @param string $tab quotes | orders
	 * @return array tab, search (value, hint), selects (name, label, options value => text, selected) - the first
	 *               option of a select is the one that filters nothing
	 */
	function getDocumentFilterBar($tab) {

		$customers = array('0' => KText::_('COMMERCE2_PARTNER_FILTER_ALL_CUSTOMERS', 'All customers'));
		foreach ($this->customers as $customer) {
			$customers[(int) $customer->id] = (string) $customer->display_name;
		}

		$statuses = ($tab === 'quotes') ? $this->quoteStatusLabels : $this->orderStatusLabels;

		$selects = array(
			array('name' => 'filter_customer', 'label' => KText::_('COMMERCE2_PARTNER_CUSTOMER_NAME', 'Customer'), 'options' => $customers, 'selected' => (int) $this->filters['customer']),
			array('name' => 'filter_status', 'label' => KText::_('COMMERCE2_STORE_QUOTE_STATUS'), 'options' => array('' => KText::_('COMMERCE2_PARTNER_FILTER_ALL_STATUSES', 'Every status')) + $statuses, 'selected' => $this->filters['status']),
		);

		if ($tab === 'quotes') {
			$selects[] = array('name' => 'filter_deal_status', 'label' => KText::_('DEAL_LABEL_YOUR_DEAL', 'Your deal'), 'options' => array('' => KText::_('DEAL_FILTER_ALL', 'All deals')) + $this->dealStatusLabels, 'selected' => $this->filters['deal']);
			$selects[] = array('name' => 'filter_stage', 'label' => KText::_('DEAL_LABEL_STAGE', 'Stage'), 'options' => array('0' => KText::_('DEAL_FILTER_ALL_STAGES', 'Every stage')) + $this->dealStageTitles, 'selected' => (int) $this->filters['stage']);
		}

		return array(
			'tab' => $tab,
			'search' => array('value' => $this->filters['q'], 'hint' => KText::_('COMMERCE2_PARTNER_FILTER_SEARCH_HINT', 'Number, reference or customer')),
			'selects' => $selects,
		);
	}

	/**
	 * The filter bar of the customers tab, for tmpl/list_filters.php: search, type, quotes and orders - and the
	 * country where the customers live in more than one.
	 *
	 * @return array See getDocumentFilterBar()
	 */
	function getCustomerFilterBar() {

		$selects = array(
			array('name' => 'filter_type', 'label' => KText::_('COMMERCE2_PARTNER_FIELD_CUSTOMER_TYPE', 'Customer type'), 'options' => array(
				''             => KText::_('COMMERCE2_PARTNER_FILTER_ALL_TYPES', 'Every type'),
				'organization' => KText::_('COMMERCE2_PARTNER_CUSTOMER_TYPE_COMPANY', 'Company'),
				'person'       => KText::_('COMMERCE2_PARTNER_CUSTOMER_TYPE_PERSON', 'Personal account'),
			), 'selected' => $this->customerFilters['type']),
			array('name' => 'filter_activity', 'label' => KText::_('COMMERCE2_PARTNER_FILTER_ACTIVITY', 'Quotes and orders'), 'options' => array(
				''            => KText::_('COMMERCE2_PARTNER_FILTER_ALL_ACTIVITY', 'With or without'),
				'open_quotes' => KText::_('COMMERCE2_PARTNER_FILTER_OPEN_QUOTES', 'With open quotes'),
				'open_orders' => KText::_('COMMERCE2_PARTNER_FILTER_OPEN_ORDERS', 'With open orders'),
				'nothing_yet' => KText::_('COMMERCE2_PARTNER_FILTER_NOTHING_YET', 'No quote or order yet'),
			), 'selected' => $this->customerFilters['activity']),
		);

		if ($this->customerCountries) {
			$selects[] = array('name' => 'filter_country', 'label' => KText::_('Country'), 'options' => array('' => KText::_('COMMERCE2_PARTNER_FILTER_ALL_COUNTRIES', 'Every country')) + $this->customerCountries, 'selected' => $this->customerFilters['country']);
		}

		return array(
			'tab' => 'customers',
			'search' => array('value' => $this->customerFilters['q'], 'hint' => KText::_('COMMERCE2_PARTNER_FILTER_CUSTOMER_HINT', 'Name, e-mail or phone')),
			'selects' => $selects,
		);
	}

	/**
	 * The address of the quotes or orders tab with the filters in use and so many rows shown.
	 *
	 * @param string $tab quotes | orders
	 * @param int    $show
	 * @return string
	 */
	function getListUrl($tab, $show) {
		$params = array();
		$names = array('customer' => 'filter_customer', 'status' => 'filter_status', 'q' => 'filter_q', 'stage' => 'filter_stage', 'deal' => 'filter_deal_status');
		foreach ($names as $key => $name) {
			if ($tab !== 'quotes' && in_array($key, array('stage', 'deal'), true)) {
				continue;
			}
			if (!empty($this->filters[$key])) {
				$params[$name] = $this->filters[$key];
			}
		}
		$params['show'] = (int) $show;
		return KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink($tab, $params), false);
	}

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
			$this->quotePdfUrls[$quote->id] = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Customer\Permissions\CustomerGroupPermissions::class)->mayDownloadQuotations() ? KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $quote->id, 'pdf'), false) : '';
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

		if ($numberColumn === 'quote_number') {
			$sql .= ConfigboxStorefrontCommerceHelper::getQuoteStatusSql($this->filters['status'], 'd.');
		}
		elseif (isset($statuses[$this->filters['status']])) {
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

	/** @var int So many open quotes are listed, the newest */
	const DIALOG_QUOTES_MAX = 200;

	/** @var object[] The quotes a configuration can still go into (Commerce2QuoteService::getQuotesOpenForLines) */
	public $dialogQuotes = array();
	/** @var bool More quotes are open than the dialog lists */
	public $dialogQuotesCut = false;
	/** @var bool A new quote asks who it is for (template quotedialog_customer) - for a sales partner's people */
	public $dialogAsksCustomer = false;
	/** @var bool A new quote asks for a reference and a note (template quotedialog_reference): the note is where a buyer or a sales partner asks the store for something, a better price for example */
	public $dialogAsksReference = false;
	/** @var string The dialog's "Your details" for a visitor (views/commerce2guestdetails), '' for somebody signed in */
	public $dialogGuestDetailsHtml = '';
	/** @var string the forms of the sign-in in the dialog's "Your details", printed after the dialog's form (views/commerce2guestdetails part 'signinforms') */
	public $dialogGuestSignInFormsHtml = '';

	/** @var string "I'm buying as" for a new quote of the buyer's own (views/commerce2buyertype), '' where a partner quotes */
	public $dialogBuyerTypeHtml = '';
	/** @var bool The company keeps customers already */
	public $dialogHasCustomers = false;
	/** @var string The select for one of them (ConfigboxCustomerSelectHelper) */
	public $dialogCustomerSelectHtml = '';
	/** @var bool The person sees prices - the quotes' totals are shown */
	public $dialogShowsPrices = false;

	/**
	 * @param int         $partyId The person who finished a configuration
	 * @param string|null $mode    How a quote of it gets its price (Commerce2QuoteService::resolveLinePricingMode()); null = as the person's quotes do
	 */
	function prepareQuoteDialog($partyId, $mode = null) {

		$partner = ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId);
		$mode = ($mode === null) ? Commerce2QuoteService::resolvePricingMode($partyId) : $mode;

		$quotes = Commerce2QuoteService::getQuotesOpenForLines($partyId, 0, self::DIALOG_QUOTES_MAX + 1, $mode);
		$this->dialogQuotes = array_slice($quotes, 0, self::DIALOG_QUOTES_MAX);
		$this->dialogQuotesCut = (count($quotes) > self::DIALOG_QUOTES_MAX);
		$this->dialogShowsPrices = ($mode !== 'on_request');

		$this->dialogAsksReference = true;

		if ($partner) {
			$this->prepareQuoteDialogCustomer($partyId, $partner);
		}
		else {
			$this->prepareDialogBuyerType($partyId);
		}
	}

	/**
	 * "I'm buying as" for a new quote of the buyer's own: the block of the checkout and the quote request
	 * (ConfigboxViewCommerce2Buyertype, context quote_request), so a store's override of it covers the dialog too.
	 * Not where somebody of a sales partner quotes for a customer - that is always a company.
	 *
	 * @param int $partyId 0 for a visitor
	 */
	protected function prepareDialogBuyerType($partyId) {
		$this->dialogBuyerTypeHtml = '';
		if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_party', 'buyer_type') == false) {
			return;
		}
		$buyer = ConfigboxBuyerType::resolve((int) $partyId, null, 'quote_request');
		$view = KenedoView::getView('ConfigboxViewCommerce2Buyertype');
		$view->buyer = $buyer;
		$view->context = 'quote_request';
		$view->idPrefix = 'dialog_buyer';
		$view->floatingLabels = true;
		$view->showKnown = (!$buyer->fixed && $buyer->stored->type !== '');
		$view->startOpen = false;
		$view->prepareTemplateVars();
		$this->dialogBuyerTypeHtml = $view->getViewOutput();
	}

	/**
	 * The dialog for a visitor: their details (views/commerce2guestdetails), the reference and the note. They have no
	 * quotes yet.
	 *
	 * @param string $returnUrl The page the dialog stands on, for the sign-in
	 */
	function prepareGuestQuoteDialog($returnUrl) {

		$this->dialogQuotes = array();
		$this->dialogAsksReference = true;
		$this->prepareDialogBuyerType(0);

		$details = KenedoView::getView('ConfigboxViewCommerce2Guestdetails');
		$details->purpose = ConfigboxGuestAccount::PURPOSE_QUOTE;
		$details->isCard = false;
		$details->floatingLabels = true;
		$details->returnUrl = ConfigboxLoginHelper::toSafeReturnUrl($returnUrl);
		$details->prepareTemplateVars();
		$this->dialogGuestDetailsHtml = $details->getViewOutput();
		$this->dialogGuestSignInFormsHtml = $details->getSignInFormsHtml();
	}

	/**
	 * Who a new quote is for: a customer the company keeps, a new one, or - where the store allows it -
	 * nobody named.
	 *
	 * @param int    $partyId
	 * @param object $partner The person's approved sales partner
	 */
	protected function prepareQuoteDialogCustomer($partyId, $partner) {

		$kept = array('new' => KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_NEW_CUSTOMER', 'A new customer'));

		if (ConfigboxCommerce2Partner::getCustomerDisclosure($partner) !== 'required') {
			$kept['0'] = KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_NO_CUSTOMER', 'Without naming a customer');
		}

		$this->dialogAsksCustomer = true;
		$this->dialogHasCustomers = (count(ConfigboxCommerce2Party::listCustomersForAgent($partyId, '', 1)) > 0);
		$this->dialogCustomerSelectHtml = ConfigboxCustomerSelectHelper::getSelectHtml($partyId, array(
			'name'        => 'customer_id',
			'id'          => 'commerce2-quote-dialog-customer',
			'placeholder' => $this->dialogHasCustomers ? KText::_('COMMERCE2_PARTNER_QUOTE_DIALOG_CHOOSE_CUSTOMER', 'Choose a customer') : '',
			'kept'        => $kept,
			'overDialog'  => true,
		));
	}

}
