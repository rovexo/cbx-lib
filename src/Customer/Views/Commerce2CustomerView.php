<?php

namespace Rovexo\CbxCore\Customer\Views;

use Commerce2QuoteService;
use ConfigboxAddressStoreFields;
use ConfigboxAgentAccess;
use ConfigboxApiActivityHelper;
use ConfigboxBuyerType;
use ConfigboxCommerce2Company;
use ConfigboxCommerce2CompanyChange;
use ConfigboxCommerce2CustomerArea;
use ConfigboxCommerce2Mandate;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2Party;
use ConfigboxCommerce2Settings;
use ConfigboxCommerceEnums;
use ConfigboxCountryHelper;
use ConfigboxCurrencyHelper;
use ConfigboxDocumentCurrency;
use ConfigboxMachineAccess;
use ConfigboxSavedCarts;
use ConfigboxStorefrontCommerceHelper;
use ConfigboxUpdateHelper;
use ConfigboxUserHelper;
use KenedoPlatform;
use KRequest;
use KSession;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AccountOrders\AccountOrder;
use Rovexo\CbxCore\Customer\AccountOrders\AccountOrderDetail;
use Rovexo\CbxCore\Customer\AccountOrders\AccountOrderFilter;
use Rovexo\CbxCore\Customer\AccountOrders\AccountOrders;
use Rovexo\CbxCore\Customer\AddressRecipients;
use Rovexo\CbxCore\Customer\Views\Commerce2CustomerView as ConfigboxViewCommerce2customer;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_filter;
use function array_keys;
use function array_merge;
use function array_pop;
use function count;
use function implode;
use function in_array;
use function is_array;
use function reset;
use function strtoupper;
use function trim;

/**
 * ConfigboxViewCommerce2customer — the storefront's customer area, and the page a company account is
 * asked for on.
 *
 * `state` decides what it is:
 *   signed_out  the request page for a visitor where company accounts are not asked for: where to sign in
 *   visitor     the request page for a visitor: the request form, with an account
 *   request     the request page for somebody signed in: what the store said, and the form
 *   area        THE AREA - `tab` picks the page:
 *                 overview   figures, the latest quotes and orders
 *                 quotes     every quote the person may see (their colleagues' too), searched and paged
 *                 orders     every order, the same way
 *                 approvals  orders of the company that wait for an approver
 *                 addresses  the person's address book, and the form to add or change one
 *                 company    the company account: details, people, roles and limits - or, without
 *                            one, how to get it (set it up, or ask for it)
 *
 * `companyState` is where the person stands with a company account
 * (ConfigboxCommerce2CustomerArea::getStateForParty()): none | pending | rejected | member.
 *
 * The tabs are a list (ConfigboxCommerce2CustomerArea::getTabs()) the template walks: a tab added
 * there shows in the navigation, and renders the part `tab_<name>.php` (renderView(), so a store's own one in
 * data/customization/templates/commerce2customer/ is found too).
 *
 * The parts of the area, each overridable alone (docs/customization/storefront/customer-area.md):
 *   default.php         head, tab row, the open tab; the request page
 *   tab_<tab>.php       one per tab
 *   list_quotes.php, list_orders.php, list_filters.php, list_paging.php, list_empty.php
 *                       the lists of the overview, the quotes and the orders tab
 *   companyaccount.php  setting up or asking for a company account
 *   company_change.php, currency_card.php, currency_tile.php, timezone_card.php
 *                       shared with the partner area (ConfigboxViewCommerce2Partner renders them with renderPartOf())
 */
#[LegacyName('ConfigboxViewCommerce2customer')]
class Commerce2CustomerView extends KenedoView {

	/** @var array The parcels of the orders on the page, by order id; empty: the list shows no column "Delivery" */
	public $shipmentsByOrder = array();

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2customer';

	/** The browser's title is the page's (KenedoView::display()). */
	public $setsDocumentTitle = true;

	/** @var int The quotes and orders tabs show so many, and "Show more" so many more */
	const PAGE_SIZE = 25;

	public $component = 'com_configbox';
	public $controllerName = 'commerce2customer';

	/** @var string signed_out | visitor | request | area */
	public $state = 'signed_out';

	/** @var string none | pending | rejected | member */
	public $companyState = 'none';

	/** @var bool Company accounts are asked for (the store's setting), not set up at once */
	public $onRequest = false;

	/** @var string */
	public $tab = 'overview';

	/** @var string[] tab => label */
	public $tabs = array();

	/** @var string[] tab => URL */
	public $tabUrls = array();

	/** @var int[] tab => a number shown next to its label (what waits) */
	public $tabCounts = array();

	/** @var int The acting party */
	public $partyId = 0;

	/** @var string The person's name */
	public $personName = '';

	/** @var object|null The person's membership (ConfigboxCommerce2Mandate::getMembership) */
	public $membership;

	/** @var object|null The company record (cbx_company) of a member */
	public $company;

	/** @var bool Whether the person administers the company */
	public $isAdmin = false;

	/** @var object|null The person's request for a company account */
	public $request;

	// --- The request form -----------------------------------------------------------------------

	/** @var array[] section => fields */
	public $fieldsBySection = array();

	/** @var string[] section => heading */
	public $sections = array();

	/** @var string[] field name => value to prefill */
	public $values = array();

	/** @var string[] field name => what is missing or wrong with it */
	public $fieldErrors = array();

	/** @var string[] What a visitor typed about the account they ask for (never the password) */
	public $accountValues = array('account_first_name' => '', 'account_last_name' => '', 'account_email' => '', 'timezone' => '');

	/** @var bool The request page (an address of its own, open to visitors) */
	public $isRequestPage = false;

	/** @var string The page shown, before routing - where a visitor comes back to from the login */
	public $pageLink = '';

	/** @var bool Whether the request form's country has states to choose from */
	public $requestHasStates = false;

	// --- The area -------------------------------------------------------------------------------

	/** @var array Figures for the overview */
	public $stats = array();

	/** @var object[] */
	public $quotes = array();

	/** @var object[] */
	public $orders = array();
	/** @var string[] Order id => the host shop's number, for orders it placed (Magento) */
	public $hostOrderRefs = array();
	/** @var array[] Order id => what the host shop charges (ConfigboxStorefrontCommerceHelper::hostOrderCharges) */
	public $hostCharges = array();

	// --- The host's own orders (Customer\AccountOrders), where the host lists them here ----------------
	/** @var bool Whether the Orders tab and the overview list the host's orders instead of CBX's */
	public $hostOrdersShown = false;
	/** @var AccountOrder[] */
	public $hostOrders = array();
	/** @var string[] The host's statuses, code => label, for the filter and the badges */
	public $hostOrderStatusLabels = array();
	/** @var string[] Order number => its page in the customer area; and the same for CBX's PDF, CBX's page (messages) and the quote */
	public $hostOrderUrls = array();
	public $hostOrderPdfUrls = array();
	public $hostOrderCbxUrls = array();
	public $hostOrderQuoteUrls = array();
	/** @var AccountOrder|null The order whose page is open (tab=orders&order_ref=...) */
	public $hostOrder = null;
	/** @var bool Whether that order shows in the host's own page, in the frame; else $hostOrderDetail */
	public $hostOrderFramed = false;
	/** @var AccountOrderDetail|null */
	public $hostOrderDetail = null;
	/** @var bool Whether an order was asked for that the person does not see, or that is not there */
	public $hostOrderMissing = false;
	/** @var string Back from an order's page to the list */
	public $urlHostOrderList = '';

	/** @var array The filters in effect on the quotes / orders tab */
	public $filters = array('status' => '', 'q' => '');

	/** @var array Paging of the list shown: page, pages, total, from, to, urlPrevious, urlNext */
	public $paging = array('total' => 0, 'shown' => 0, 'urlMore' => '', 'page' => 1, 'pages' => 1, 'from' => 0, 'to' => 0, 'urlPrevious' => '', 'urlNext' => '');

	/** @var string[] */
	public $quoteStatusLabels = array();

	// --- What the list parts read (tmpl/list_*.php) ---------------------------------------------------

	/** @var string The heading of the total column: net for a company account, with tax otherwise */
	public $listTotalLabel = '';

	/** @var bool Whether the lists show who made a document: a company account, or where an AI agent made one */
	public $listShowAuthor = false;

	/** @var string The tab list_filters.php is for: quotes | orders (set by the tab before rendering it) */
	public $listTab = '';

	/** @var string[] The statuses list_filters.php offers, status => label (set by the tab before rendering it) */
	public $listStatuses = array();

	/** @var string The hook class of the empty list list_empty.php shows (set before rendering it) */
	public $emptyClass = '';

	/** @var string What list_empty.php says (set before rendering it) */
	public $emptyText = '';

	/** @var string What company_change.php prints: button | status | dialog (set before rendering it) */
	public $changePart = '';

	/** @var string[] */
	public $orderStatusLabels = array();

	/** @var string[] quote id => URL */
	public $quoteUrls = array();

	/** @var string[] quote id => PDF URL */
	public $quotePdfUrls = array();

	/** @var string[] order id => URL */
	public $orderUrls = array();

	/** @var string[] order id => PDF URL */
	public $orderPdfUrls = array();

	/** @var object[] Quotes waiting for an approval, with may_decide */
	public $pending = array();

	/** @var array[] The person's addresses (ConfigboxStorefrontCommerceHelper::projectAddresses), each with regionLine, urlEdit, urlDelete, urlDefault */
	public $addresses = array();

	/** @var array[] The addresses of the person's company (or companies) - offered when they order, shown read-only, each with regionLine */
	public $companyAddresses = array();

	/** @var array|null The address being changed */
	public $editAddress;

	/** @var array The address form's values and its country, state and county */
	public $addressForm = array('fields' => array(), 'countryId' => 0, 'stateId' => 0, 'countyId' => 0, 'cityId' => 0, 'hasStates' => false, 'hasCounties' => false, 'hasCities' => false, 'showCounty' => true, 'useCityLists' => false);

	/** @var string[] The address form's fields => hidden | optional | required (ConfigboxStorefrontCommerceHelper::getAccountFieldModes) */
	public $addressFieldModes = array();

	/** @var bool The address form is what the visitor asked for, so the page opens at it */
	public $showAddressForm = false;

	/**
	 * @var int The address just saved (request address_saved): its row is marked (.is-added or .is-saved) and
	 *          carries data-xhr-focus, so configbox/xhrforms brings it into view and focuses it. 0 for none.
	 */
	public $savedAddressId = 0;

	/** @var bool The address just saved is a new one (request address_added) */
	public $savedAddressIsNew = false;

	/** @var bool An address was just removed (request address_removed): the list gets the focus */
	public $addressRemoved = false;

	/** @var object[] The company's people */
	public $members = array();

	/** @var string[] role => label */
	public $roles = array();

	/** @var object|null The member whose Edit was chosen (the administrator's form opens with them) */
	public $editMember;

	/** @var int[] member party id => how many AI agent connections they have that are not turned off */
	public $memberAgentCounts = array();

	/** @var string[] member party id => what applies about AI agents for them, in a sentence */
	public $memberAgentHints = array();

	/** @var object[] member party id => the system access a member IS (a purchasing or ERP system's account) */
	public $memberSystems = array();

	/** @var string Where the company's systems are managed */
	public $urlSystems = '';

	/** @var string[] member party id => their Edit link */
	public $memberEditUrls = array();

	/** @var string[] member party id => what "Remove" asks first: where their quotes and orders go */
	public $memberRemoveConfirms = array();

	/** @var string The person's own AI agents section ('' when the store offers none) */
	public $urlOwnAgents = '';

	/** @var string What the store says about AI agents, for the form's hint when adding somebody */
	public $agentStoreHint = '';

	/** @var array The person's own mandate (ConfigboxCommerce2Mandate::getMandate) */
	public $mandate = array();

	/** @var string[] label => value: what the company tab says about the company */
	public $companyFacts = array();

	/** @var bool The person sees net totals (somebody of a company) rather than totals with tax */
	public $showsNet = false;

	public $currency = '';
	public $urlArea = '';
	public $urlApply = '';

	/** @var string The set-up form's VAT ID: hidden | optional | required (Customer fields, "Account" column) */
	public $taxIdMode = 'optional';
	public $urlLogin = '';
	public $urlCart = '';
	public $urlRequestPage = '';
	/** @var string The product list "Configure a product" leads to; '' when the store chose none */
	public $urlProducts = '';
	public $urlSaveAddress = '';
	/**
	 * @var string Where the address form leads back to after saving a new address, a link before routing: the
	 *             cart exit's "Add an address" sends its own (the request's return_to). '' for none.
	 */
	public $addressReturnLink = '';
	/** @var string The same, routed: the address form's "Back to the checkout" link. '' for none. */
	public $urlAddressReturn = '';

	/** @var string Target of the "Your time zone" form (tmpl/timezone_card.php) */
	public $urlSaveTimeZone = '';

	/** @var string The zone the person chose themselves, '' when it is decided by their address */
	public $ownTimeZone = '';

	/** @var string The Overview's card "You buy as" (ConfigboxViewCommerce2Buyertype), '' for none - tmpl/buyertype_card.php */
	public $buyerTypeHtml = '';
	/** @var string Target of that card's form */
	public $urlSaveBuyerType = '';

	/** @var string Target of the "Buyer reference for e-invoices" form (tmpl/buyer_reference_card.php) */
	public $urlSaveBuyerReference = '';

	/** @var string The person's own buyer reference (#__cbx_party.buyer_reference) */
	public $ownBuyerReference = '';

	/** @var string Target of the "Currency" form (commerce2customer/tmpl/currency_card.php) */
	public $urlSaveCurrency = '';

	/** @var array What the "Currency" form shows (ConfigboxDocumentCurrency::getPreferenceState()) */
	public $currencyState = array();

	/** @var string The tab with the "Currency" form: company for a member of a company account, addresses otherwise */
	public $currencyTab = 'addresses';

	/** @var array|null The overview's currency tile (ConfigboxDocumentCurrency::getTileState()) */
	public $currencyTile;

	/** @var string Where the currency tile leads: the tab with the "Currency" card, at the card */
	public $urlCurrencyCard = '';

	// --- "Edit company details" (tmpl/company_change.php) -------------------------------------------

	/** @var array|null The company's newest change request (ConfigboxCommerce2CompanyChange::project()) */
	public $changeRequest;

	/** @var bool Whether the person may ask for a change: the company account's administrators */
	public $mayRequestChange = false;

	/** @var string[] The sections of the form: key => heading */
	public $changeSections = array();

	/** @var array[] The fields of the form by section */
	public $changeFieldsBySection = array();

	/** @var string[] What the form starts with: the company's values (or what waits) */
	public $changeValues = array();

	/** @var string[] The country field's choices: ISO code => name */
	public $countries = array();

	public $urlRequestChange = '';
	public $urlWithdrawChange = '';
	public $urlAddAddress = '';
	public $urlCreateCompany = '';
	public $urlSaveMember = '';
	public $urlRemoveMember = '';
	public $urlSuspendMember = '';
	public $urlReactivateMember = '';

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {

		if ($this->state === 'area') {
			return KText::_('COMMERCE2_CUSTOMER_AREA_TITLE', 'Customer area');
		}

		return KText::_('COMMERCE2_CUSTOMER_REQUEST_TITLE', 'Request a company account');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		// The address selects are searchable Tom Selects, like the shop's customer form's.
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/kenedo/external/tom-select-2.6.2/css/tom-select.bootstrap5.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/commerce2-partner.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/accountsecurity.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/buyertype.css';
		return $urls;
	}

	/**
	 * The country, state, county and city selects of the address and request forms are the shop's
	 * own: the module that loads a country's states, a state's counties and a county's cities comes
	 * with them, and makes them searchable.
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
		// The Overview's "You buy as": "Change", the company fields (configbox/buyertype)
		$calls[] = 'configbox/buyertype::initBlocks';
		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/customerform::initAddressSelectsEach';
		// The list filters are searchable Tom Selects; "Add an address" and "Change" bring the form into view.
		$calls[] = 'configbox/storefrontarea::initFilterSelectsEach';
		$calls[] = 'configbox/storefrontarea::initFilterFoldEach';
		$calls[] = 'configbox/storefrontarea::initListMoreEach';
		$calls[] = 'configbox/storefrontarea::initFormJumpEach';
		// The tab row fits the width: tabs that do not fit go into "More", a phone gets one button.
		$calls[] = 'configbox/storefrontarea::initTabsEach';
		// The AI agents tab: links to its sections
		$calls[] = 'configbox/storefrontarea::initSectionLinksEach';
		$calls[] = 'configbox/formissues::initEach';
		// An order of the host: its own page in the frame, as tall as that page
		$calls[] = 'configbox/hostorderframe::initEach';
		return $calls;
	}

	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		// The area is built from the partner area's components (commerce2-partner.css is scoped to
		// .commerce2-partner-view); .commerce2-company-view is what the company page always carried.
		$classes[] = 'commerce2-partner-view';
		$classes[] = 'commerce2-customer-view';
		$classes[] = 'commerce2-company-view';
		$classes[] = 'commerce2-customer-state-'.$this->state;
		$classes[] = 'commerce2-customer-tab-'.$this->tab;
		$classes[] = 'commerce2-company-state-'.$this->companyState;
		return $classes;
	}

	function prepareTemplateVars() {

		// Quotes past their validity say so in the lists, counts and filters.
		if (ConfigboxUpdateHelper::tableExists('#__cbx_quote')) {
			Commerce2QuoteService::markExpiredQuotes();
		}

		$this->onRequest = ConfigboxCommerce2CustomerArea::isOnRequest();
		$this->urlArea = KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink(), false);
		$this->urlApply = KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('apply'), false);
		$this->urlRequestPage = KLink::getRoute(ConfigboxCommerce2CustomerArea::getRequestLink(), false);
		$this->urlCart = KLink::getRoute('index.php?option=com_configbox&view=cart', false);
		$this->urlProducts = ConfigboxCommerce2CustomerArea::getProductListUrl();
		$this->currency = (string) ConfigboxCurrencyHelper::getBaseCurrency()->code;
		$this->roles = ConfigboxCommerce2Mandate::getRoles();

		$base = 'index.php?option=com_configbox&controller=commerce2company';
		$this->urlCreateCompany = KLink::getRoute($base.'&task=create', false);
		$this->taxIdMode = ConfigboxStorefrontCommerceHelper::getAccountFieldModes()['tax_id'];
		$this->urlSaveMember = KLink::getRoute($base.'&task=saveMember', false);
		$this->urlRemoveMember = KLink::getRoute($base.'&task=removeMember', false);
		$this->urlSuspendMember = KLink::getRoute($base.'&task=suspendMember', false);
		$this->urlReactivateMember = KLink::getRoute($base.'&task=reactivateMember', false);

		if (KenedoPlatform::p()->isLoggedIn() == false) {

			$this->urlLogin = ConfigboxCommerce2Partner::getLoginUrl($this->pageLink ? $this->pageLink : ConfigboxCommerce2CustomerArea::getAreaLink());
			$this->state = 'signed_out';

			if ($this->isRequestPage && $this->onRequest) {

				// The request and the account in one go.
				$this->state = 'visitor';

				$posted = KSession::get('commerce2_customer_request', array());

				foreach (array_keys($this->accountValues) as $name) {
					if (is_array($posted) && isset($posted[$name])) {
						$this->accountValues[$name] = (string) $posted[$name];
					}
				}

				$this->prepareRequestForm();
			}

			$this->addViewCssClasses();
			return;
		}

		$this->partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();
		$this->membership = ConfigboxCommerce2Mandate::getMembership($this->partyId);
		$this->companyState = ConfigboxCommerce2CustomerArea::getStateForParty($this->partyId);
		$this->request = ConfigboxCommerce2CustomerArea::getRequest($this->partyId);
		$this->showsNet = $this->membership ? true : false;

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `display_name` FROM `#__cbx_party` WHERE `id` = ".$this->partyId);
		$this->personName = (string) $db->loadResult();

		// Somebody who has not done anything here yet has no party: their account has the name.
		if ($this->partyId === 0) {
			$this->personName = trim((string) KenedoPlatform::p()->getUserFullName());
		}

		if ($this->isRequestPage) {
			$this->state = 'request';
			if (in_array($this->companyState, array('none', 'rejected'), true)) {
				$this->prepareRequestForm();
			}
			$this->addViewCssClasses();
			return;
		}

		$this->state = 'area';
		$this->prepareArea();
		$this->addViewCssClasses();
	}

	/** What the request form needs. */
	protected function prepareRequestForm() {

		$this->sections = ConfigboxCommerce2CustomerArea::getRequestSections();

		$posted = KSession::get('commerce2_customer_request', array());
		$before = ($this->request && is_array($this->request->info)) ? $this->request->info : array();

		foreach (ConfigboxCommerce2CustomerArea::getRequestFields() as $name => $field) {

			// A visitor gives their name with the account; it is the contact's too (the apply task).
			if ($this->state === 'visitor' && in_array($name, array('contact_first_name', 'contact_last_name'), true)) {
				continue;
			}

			$this->fieldsBySection[$field['section']][] = $field;

			// What was just posted and refused comes first, then what a declined request said.
			if (is_array($posted) && isset($posted[$name])) {
				$this->values[$name] = (string) $posted[$name];
			}
			elseif ($this->request && $name === 'company_name') {
				$this->values[$name] = (string) $this->request->company_name;
			}
			elseif (isset($before[$name])) {
				$this->values[$name] = (string) $before[$name];
			}
			else {
				$this->values[$name] = '';
			}
		}

		// Somebody signed in is the likely contact: their name and phone are there to start with.
		if ($this->state !== 'visitor') {

			$user = ConfigboxUserHelper::getUser();
			$own = array('contact_first_name' => 'billing_firstname', 'contact_last_name' => 'billing_lastname', 'company_phone' => 'billing_phone');

			foreach ($own as $name => $userField) {
				if (isset($this->values[$name]) && $this->values[$name] === '' && $user && !empty($user->$userField)) {
					$this->values[$name] = (string) $user->$userField;
				}
			}
		}

		$this->requestHasStates = (!empty($this->values['country_id']) && ConfigboxCountryHelper::getStateList((int) $this->values['country_id'])) ? true : false;

		KSession::delete('commerce2_customer_request');

		$issues = KSession::get('commerce2_customer_request_issues', array());
		$this->fieldErrors = is_array($issues) ? $issues : array();
		KSession::delete('commerce2_customer_request_issues');
	}

	/** What the area needs - only what the requested tab shows. */
	protected function prepareArea() {

		$this->tabs = ConfigboxCommerce2CustomerArea::getTabsOf($this->membership ? true : false, $this->companyState);

		// The currency of a company account is chosen with the company's other data; somebody without
		// one chooses their own next to their addresses.
		$this->currencyTab = ($this->membership && isset($this->tabs['company'])) ? 'company' : 'addresses';

		$tab = KRequest::getKeyword('tab', 'overview');
		$this->tab = isset($this->tabs[$tab]) ? $tab : 'overview';

		foreach ($this->tabs as $key => $label) {
			$this->tabUrls[$key] = KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink($key), false);
		}

		// The host's own orders (customer_area_shop_orders): listed here, or the tab leads to the host's page of them.
		$accountOrders = Cbx::get(AccountOrders::class);
		$this->hostOrdersShown = $accountOrders->isShownInArea();
		if (isset($this->tabUrls['orders']) && $accountOrders->opensHostPage() && $accountOrders->getHostPageUrl() !== '') {
			$this->tabUrls['orders'] = $accountOrders->getHostPageUrl();
		}

		$this->quoteStatusLabels = ConfigboxStorefrontCommerceHelper::getQuoteStatusFilter();
		$this->orderStatusLabels = ConfigboxCommerceEnums::orderStatus();

		$this->filters = array(
			'status' => KRequest::getKeyword('filter_status', ''),
			'q'      => trim(KRequest::getString('filter_q', '')),
		);

		$visible = Commerce2QuoteService::visibilityCondition($this->partyId, 'd.', 'quote');
		$visibleOrders = Commerce2QuoteService::visibilityCondition($this->partyId, 'd.', 'order');
		$db = KenedoPlatform::getDb();

		// What waits for this person shows on the tab, whichever tab is open.
		if ($this->membership) {

			$this->pending = ConfigboxCommerce2Mandate::getPendingFor($this->partyId);
			$mine = 0;

			foreach ($this->pending as $quote) {
				$this->quoteUrls[$quote->id] = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $quote->id), false);
				if ($quote->may_decide) {
					$mine++;
				}
			}

			$this->tabCounts['approvals'] = $mine;
			$this->isAdmin = ($this->membership->role === ConfigboxCommerce2Mandate::ROLE_ADMIN);
			$this->company = ConfigboxCommerce2Company::getCompanyForParty($this->partyId);
			$this->mandate = ConfigboxCommerce2Mandate::getMandate($this->partyId);
		}

		if ($this->tab === 'overview') {

			$this->prepareBuyerType();

			// The currency prices are shown in, with the way to the card that changes it.
			$this->currencyTile = ConfigboxDocumentCurrency::getTileState((int) ConfigboxUserHelper::getUserId());
			$this->urlCurrencyCard = KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink($this->currencyTab), false).'#commerce2-currency-form';

			$db->setQuery("SELECT d.`status`, COUNT(*) AS `number` FROM `#__cbx_quote` AS d WHERE ".$visible." GROUP BY d.`status`");
			$byStatus = array();
			foreach ((array) $db->loadObjectList() as $row) {
				$byStatus[$row->status] = (int) $row->number;
			}

			if ($this->hostOrdersShown) {
				$orderCount = $accountOrders->count((int) $this->partyId, new AccountOrderFilter());
			}
			else {
				$db->setQuery("SELECT COUNT(*) FROM `#__cbx_order` AS d WHERE ".$visibleOrders);
				$orderCount = (int) $db->loadResult();
			}

			// The addresses offered when this person orders: their own and their company's - the set the
			// Addresses tab lists and the checkout offers (cbx_shop_list_addresses). Counting the person's
			// own only showed 0 for a member of a company account whose address is the company's.
			// Nobody yet (opening a page makes no party): none
			$addressCount = $this->partyId ? count(KenedoModel::getModel('ConfigboxModelAddress')->getUsableAddresses($this->partyId)) : 0;

			$open = 0;
			foreach (array('requested', 'draft', 'sent') as $status) {
				$open += isset($byStatus[$status]) ? $byStatus[$status] : 0;
			}

			$this->stats = array(
				'openQuotes' => $open,
				'orders'     => $orderCount,
				'approvals'  => isset($this->tabCounts['approvals']) ? $this->tabCounts['approvals'] : 0,
				'addresses'  => $addressCount,
				'people'     => $this->membership ? count(ConfigboxCommerce2Mandate::getMembers((int) $this->membership->to_party_id)) : 0,
			);

			$this->quotes = $this->loadDocuments('quote', $visible, '', 5, 0);
			if ($this->hostOrdersShown) {
				$this->prepareHostOrders($accountOrders, new AccountOrderFilter(), 5);
			}
			else {
				$this->orders = $this->loadDocuments('order', $visibleOrders, '', 5, 0);
			}
		}

		if ($this->tab === 'orders' && $this->hostOrdersShown) {
			$this->prepareHostOrdersTab($accountOrders);
		}
		elseif ($this->tab === 'quotes' || $this->tab === 'orders') {

			$type = ($this->tab === 'quotes') ? 'quote' : 'order';
			$filter = $this->filterSql($type.'_number', ($type === 'quote') ? $this->quoteStatusLabels : $this->orderStatusLabels);
			$visible = ($type === 'quote') ? $visible : $visibleOrders;

			$db->setQuery("SELECT COUNT(*) FROM `#__cbx_".$type."` AS d LEFT JOIN `#__cbx_party` AS a ON a.`id` = d.`author_party_id` WHERE ".$visible.$filter);
			$total = (int) $db->loadResult();

			// The newest PAGE_SIZE, and with "Show more" (show=50, 75 ...) as many more each time - over all of them,
			// filters included. One more is read to know where "Show more" leads to (the first row it adds).
			$show = ConfigboxStorefrontCommerceHelper::getShowCount(self::PAGE_SIZE);
			$rows = $this->loadDocuments($type, $visible, $filter, $show + 1, 0);
			$firstMore = (count($rows) > $show) ? array_pop($rows) : null;

			if ($type === 'quote') {
				$this->quotes = $rows;
			}
			else {
				$this->orders = $rows;
			}

			$params = array();
			if ($this->filters['q'] !== '') {
				$params['filter_q'] = $this->filters['q'];
			}
			if ($this->filters['status'] !== '') {
				$params['filter_status'] = $this->filters['status'];
			}
			$params['show'] = $show + self::PAGE_SIZE;
			$urlMore = $firstMore ? KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink($this->tab, $params), false).'#commerce2-'.$type.'-row-'.(int) $firstMore->id : '';

			$this->paging = ConfigboxStorefrontCommerceHelper::makePaging($total, count($rows), $urlMore);
		}

		if ($this->tab === 'savedcarts') {
			$show = ConfigboxStorefrontCommerceHelper::getShowCount(self::PAGE_SIZE);
			$this->savedCarts = ConfigboxSavedCarts::getTabData(function(array $params) {
				return ConfigboxCommerce2CustomerArea::getAreaLink('savedcarts', $params);
			}, $show);
			$this->paging = ConfigboxStorefrontCommerceHelper::makePaging($this->savedCarts->total, count($this->savedCarts->carts), $this->savedCarts->urlMore);
		}

		if ($this->tab === 'addresses') {
			$this->prepareAddresses();
		}

		if ($this->tab === 'company') {
			$this->prepareCompany();
		}

		$this->prepareListParts();
	}

	/**
	 * The Orders tab with the host's orders: its list (filters, "Show more"), or one order's page (order_ref).
	 *
	 * @param AccountOrders $accountOrders
	 */
	protected function prepareHostOrdersTab(AccountOrders $accountOrders) {

		$this->hostOrderStatusLabels = $accountOrders->getStatuses();
		$this->urlHostOrderList = KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('orders'), false);

		$ref = trim(KRequest::getString('order_ref', ''));
		if ($ref !== '') {
			$this->prepareHostOrder($accountOrders, $ref);
			return;
		}

		$status = isset($this->hostOrderStatusLabels[$this->filters['status']]) ? $this->filters['status'] : '';
		$filter = new AccountOrderFilter($status, $this->filters['q']);
		$total = $accountOrders->count((int) $this->partyId, $filter);

		$show = ConfigboxStorefrontCommerceHelper::getShowCount(self::PAGE_SIZE);
		$this->prepareHostOrders($accountOrders, $filter, $show + 1);
		$firstMore = (count($this->hostOrders) > $show) ? array_pop($this->hostOrders) : null;

		$params = array();
		if ($this->filters['q'] !== '') {
			$params['filter_q'] = $this->filters['q'];
		}
		if ($status !== '') {
			$params['filter_status'] = $status;
		}
		$params['show'] = $show + self::PAGE_SIZE;
		$urlMore = $firstMore ? KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('orders', $params), false).'#'.self::hostOrderRowId($firstMore->hostOrderRef) : '';

		$this->paging = ConfigboxStorefrontCommerceHelper::makePaging($total, count($this->hostOrders), $urlMore);
	}

	/**
	 * The rows of the host's orders and their links.
	 *
	 * @param AccountOrders      $accountOrders
	 * @param AccountOrderFilter $filter
	 * @param int                $limit
	 */
	protected function prepareHostOrders(AccountOrders $accountOrders, AccountOrderFilter $filter, $limit) {

		if (!$this->hostOrderStatusLabels) {
			$this->hostOrderStatusLabels = $accountOrders->getStatuses();
		}

		$this->hostOrders = $accountOrders->list((int) $this->partyId, $filter, (int) $limit);
		foreach ($this->hostOrders as $order) {
			$this->prepareHostOrderLinks($accountOrders, $order);
		}
	}

	/**
	 * @param AccountOrders $accountOrders
	 * @param AccountOrder  $order
	 */
	protected function prepareHostOrderLinks(AccountOrders $accountOrders, AccountOrder $order) {

		$ref = $order->hostOrderRef;
		$this->hostOrderUrls[$ref] = KLink::getRoute($accountOrders->getOrderLink($ref), false);
		$this->hostOrderPdfUrls[$ref] = $order->cbxOrderId ? KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $order->cbxOrderId, 'pdf'), false) : '';
		$this->hostOrderCbxUrls[$ref] = $order->cbxOrderId ? KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $order->cbxOrderId), false) : '';
		$this->hostOrderQuoteUrls[$ref] = $order->quoteId ? KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $order->quoteId), false) : '';
	}

	/**
	 * One order's page: the host's own page in a frame where it shows the order to the person, else CBX's detail.
	 * An order the person does not see reads as one that is not there.
	 *
	 * @param AccountOrders $accountOrders
	 * @param string        $ref
	 */
	protected function prepareHostOrder(AccountOrders $accountOrders, $ref) {

		$order = $accountOrders->find((int) $this->partyId, $ref);
		if ($order === null) {
			$this->hostOrderMissing = true;
			return;
		}

		list($order, $framed) = $accountOrders->open((int) $this->partyId, $order, $accountOrders->showsHostView((int) $this->partyId, $order));

		$this->hostOrder = $order;
		$this->hostOrderFramed = $framed;
		$this->prepareHostOrderLinks($accountOrders, $order);

		if (!$framed) {
			$this->hostOrderDetail = $accountOrders->detail((int) $this->partyId, $order->hostOrderRef);
		}
	}

	/**
	 * @param string $ref The host's order number
	 * @return string The id of the order's row in the list, for "Show more" to jump to
	 */
	public static function hostOrderRowId($ref) {
		return 'commerce2-host-order-row-'.preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $ref);
	}

	/**
	 * @param string $status A host order's status code
	 * @return string The badge's look: done and cancelled orders quiet, those under way strong
	 */
	public static function hostOrderBadgeClass($status) {
		if (in_array($status, array('processing', 'shipped', 'partly_shipped'), true)) {
			return 'cb-badge-strong';
		}
		return in_array($status, array('complete', 'completed', 'closed', 'canceled', 'cancelled'), true) ? 'cb-badge-quiet' : '';
	}

	/** What the list parts read besides the rows (tmpl/list_quotes.php, list_orders.php). */
	/**
	 * The Overview's card "You buy as" (ConfigboxBuyerType). A fixed type (company account, sales partner, PunchOut)
	 * shows its line only; a company account's member reads that the administrator manages the company's name and VAT ID.
	 */
	protected function prepareBuyerType() {

		$this->buyerTypeHtml = '';
		if (!$this->partyId || ConfigboxUpdateHelper::tableFieldExists('#__cbx_party', 'buyer_type') == false) {
			return;
		}

		$buyer = ConfigboxBuyerType::resolve($this->partyId, null, 'account');
		$this->urlSaveBuyerType = KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('overview', array('act' => 'buyertype')), false);

		$view = KenedoView::getView('ConfigboxViewCommerce2Buyertype');
		$view->buyer = $buyer;
		$view->context = 'account';
		$view->idPrefix = 'account_buyer';
		$view->showKnown = true;
		$view->startOpen = false;
		$view->urlSave = $this->urlSaveBuyerType;
		if ($buyer->fixed) {
			$view->fixedLine = ConfigboxBuyerType::getFixedLine($buyer, true);
			$view->fixedNote = ConfigboxBuyerType::getFixedNote($buyer);
		}
		$view->prepareTemplateVars();
		$this->buyerTypeHtml = $view->getViewOutput();
	}

	protected function prepareListParts() {

		$this->listTotalLabel = $this->showsNet ? KText::_('COMMERCE2_STORE_TOTAL_NET') : KText::_('COMMERCE2_STORE_TOTAL_GROSS');

		// Who made a document matters where colleagues see each other's - and where an AI assistant made
		// one for the person: that is said, also to somebody who buys alone.
		$this->listShowAuthor = $this->membership ? true : false;

		foreach (array_merge((array) $this->quotes, (array) $this->orders) as $document) {
			if (ConfigboxAgentAccess::getAgentLabel($document) !== '') {
				$this->listShowAuthor = true;
				break;
			}
		}
	}

	/**
	 * Quotes or orders the person may see, the newest first, with who made them.
	 *
	 * @param string $type    quote | order
	 * @param string $visible The visibility condition, on alias d.
	 * @param string $filter  Further AND conditions (see filterSql())
	 * @param int    $limit
	 * @param int    $offset
	 * @return object[]
	 */
	protected function loadDocuments($type, $visible, $filter, $limit, $offset) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT d.*, a.`display_name` AS `author_name`
			FROM `#__cbx_".$type."` AS d
			LEFT JOIN `#__cbx_party` AS a ON a.`id` = d.`author_party_id`
			WHERE ".$visible.$filter."
			ORDER BY d.`created_at` DESC, d.`id` DESC LIMIT ".(int) $offset.", ".(int) $limit);
		$rows = (array) $db->loadObjectList();

		foreach ($rows as $row) {

			$row->is_own = ((int) $row->author_party_id === $this->partyId);

			if ($type === 'quote') {
				$row->prices_released = Commerce2QuoteService::pricesAreReleased($row);
				$this->quoteUrls[$row->id] = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $row->id), false);
				$this->quotePdfUrls[$row->id] = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Customer\Permissions\CustomerGroupPermissions::class)->mayDownloadQuotations() ? KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $row->id, 'pdf'), false) : '';
			}
			else {
				$this->orderUrls[$row->id] = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $row->id), false);
				$this->orderPdfUrls[$row->id] = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', $row->id, 'pdf'), false);
			}
		}

		if ($type === 'order') {
			$this->shipmentsByOrder = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Shipping\Shipments\Shipments::class)->getOfOrders(array_map('intval', array_column($rows, 'id')));
			$this->hostOrderRefs = ConfigboxStorefrontCommerceHelper::hostOrderRefsOf($rows);
			$this->hostCharges = ConfigboxStorefrontCommerceHelper::hostOrderCharges($rows, $this->hostOrderRefs, $this->partyId);
		}

		return $rows;
	}

	/**
	 * The list filters as SQL, on aliases d. (the document) and a. (who made it).
	 *
	 * @param string   $numberColumn quote_number | order_number
	 * @param string[] $statuses     The statuses that exist (status => label)
	 * @return string '' or ' AND …'
	 */
	protected function filterSql($numberColumn, array $statuses) {

		$db = KenedoPlatform::getDb();
		$sql = '';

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
			$sql .= " AND (d.`".$numberColumn."` LIKE ".$like.$hostNumber." OR d.`customer_reference` LIKE ".$like." OR a.`display_name` LIKE ".$like.")";
		}

		return $sql;
	}

	/** The "Currency" card (tmpl/currency_card.php), on the tab $currencyTab names. */
	protected function prepareCurrency() {
		$this->urlSaveCurrency = KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink($this->currencyTab, array('act' => 'currency')), false);
		$this->currencyState = ConfigboxDocumentCurrency::getPreferenceState((int) ConfigboxUserHelper::getUserId());
	}

	/** The address book and its form. */
	protected function prepareAddresses() {

		// From the cart exit's "Add an address": the form leads back there (ConfigboxCommerce2CustomerArea::getReturnLink())
		$this->addressReturnLink = ConfigboxCommerce2CustomerArea::getReturnLink();
		$back = ($this->addressReturnLink !== '') ? array('return_to' => $this->addressReturnLink) : array();
		$this->urlSaveAddress = KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('addresses', array('act' => 'save') + $back), false);
		$this->urlAddressReturn = ($this->addressReturnLink !== '') ? KLink::getRoute($this->addressReturnLink, false) : '';
		$this->urlSaveTimeZone = KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('addresses', array('act' => 'timezone')), false);
		$this->ownTimeZone = (string) ConfigboxUserHelper::getUser()->timezone;
		$this->urlSaveBuyerReference = KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('addresses', array('act' => 'buyerreference')), false);
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `buyer_reference` FROM `#__cbx_party` WHERE `id` = :id", array('id' => (int) $this->partyId));
		$this->ownBuyerReference = (string) $db->loadResult();
		if ($this->currencyTab === 'addresses') {
			$this->prepareCurrency();
		}
		$this->urlAddAddress = KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('addresses', array('act' => 'new')), false).'#commerce2-customer-address-form';

		$editId = KRequest::getInt('address_id');
		$db = KenedoPlatform::getDb();

		foreach (ConfigboxStorefrontCommerceHelper::projectAddresses(array($this->partyId)) as $address) {

			$db->setQuery("SELECT `subdivision_code` FROM `#__cbx_address` WHERE `id` = ".(int) $address['addressId']);
			$address['regionLine'] = ConfigboxCountryHelper::getRegionLine($address['countryCode'], (string) $db->loadResult());

			$id = (int) $address['addressId'];
			$address['urlEdit'] = KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('addresses', array('address_id' => $id, 'act' => 'edit')), false).'#commerce2-customer-address-form';
			$address['urlDelete'] = KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('addresses', array('address_id' => $id, 'act' => 'delete')), false);
			$address['urlDefault'] = KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('addresses', array('address_id' => $id, 'act' => 'default')), false);

			$this->addresses[] = $address;

			if ($editId && $id === $editId) {
				$this->editAddress = $address;
			}
		}

		// Just saved or removed (controller commerce2customer, saveAddress/deleteAddress): the list says which
		$this->savedAddressId = KRequest::getInt('address_saved', 0);
		$this->savedAddressIsNew = (KRequest::getInt('address_added', 0) === 1);
		$this->addressRemoved = (KRequest::getInt('address_removed', 0) === 1);

		// The company's addresses: offered when the person orders, as their own are (the overview's
		// tile counts both), but they belong to the company account and are not changed here.
		foreach (ConfigboxStorefrontCommerceHelper::projectUsableAddresses($this->partyId) as $address) {
			if ($address['isCompanyAddress']) {
				$db->setQuery("SELECT `subdivision_code` FROM `#__cbx_address` WHERE `id` = ".(int) $address['addressId']);
				$address['regionLine'] = ConfigboxCountryHelper::getRegionLine($address['countryCode'], (string) $db->loadResult());
				$this->companyAddresses[] = $address;
			}
		}

		$fields = array('label' => '', 'recipient_name' => '', 'organization' => '', 'line1' => '', 'line2' => '', 'postal_code' => '', 'city' => '');

		if ($this->editAddress) {
			$fields = array(
				'label'          => $this->editAddress['label'],
				'recipient_name' => $this->editAddress['recipientName'],
				'organization'   => $this->editAddress['organization'],
				'line1'          => $this->editAddress['line1'],
				'line2'          => $this->editAddress['line2'],
				'postal_code'    => $this->editAddress['postalCode'],
				'city'           => $this->editAddress['city'],
			);
		}
		else {
			// A new address starts with who it is for. Where the account has no name, that is asked (the name shown is the login then).
			$fields['recipient_name'] = Cbx::get(AddressRecipients::class)->isNeeded() ? '' : $this->personName;
			$fields['organization'] = $this->membership ? (string) $this->membership->company_name : '';
		}

		$fields['store_fields'] = $this->editAddress ? ConfigboxAddressStoreFields::getValues((int) $this->editAddress['addressId']) : array();

		$place = ConfigboxStorefrontCommerceHelper::getAddressPlace($this->editAddress ? (int) $this->editAddress['addressId'] : 0);

		// A form that was refused comes back as it was typed.
		$refused = KSession::get('commerce2_customer_address', null);

		if (is_array($refused) && (int) $refused['address_id'] === ($this->editAddress ? (int) $this->editAddress['addressId'] : 0)) {
			foreach ($fields as $name => $value) {
				if (isset($refused['fields'][$name])) {
					$fields[$name] = is_array($refused['fields'][$name]) ? $refused['fields'][$name] : (string) $refused['fields'][$name];
				}
			}
			$place['countryId'] = (int) $refused['country_id'];
			$place['stateId'] = (int) $refused['state_id'];
			$place['countyId'] = (int) $refused['county_id'];
			$place['cityId'] = isset($refused['city_id']) ? (int) $refused['city_id'] : 0;
		}

		KSession::delete('commerce2_customer_address');

		// Country, state, county and city as the shop's customer form has them, with the customer
		// fields' say on county and city.
		$this->addressForm = array('fields' => $fields) + ConfigboxStorefrontCommerceHelper::getAddressFormPlace($place);
		// Which of the other fields show, and which are needed: the store's customer fields ("Account").
		$this->addressFieldModes = ConfigboxStorefrontCommerceHelper::getAccountFieldModes();

		// The form is always on the page; asked for (add, change, or nothing to list yet) it is where the page opens.
		$this->showAddressForm = ($this->editAddress || KRequest::getKeyword('act', '') === 'new' || (!$this->addresses && !$this->companyAddresses) || is_array($refused));
	}

	/** The company tab: the company account, or how to get one. */
	protected function prepareCompany() {

		if (!$this->membership) {

			if ($this->onRequest && in_array($this->companyState, array('none', 'rejected'), true)) {
				$this->prepareRequestForm();
			}

			return;
		}

		if ($this->currencyTab === 'company') {
			$this->prepareCurrency();
		}

		$this->members = ConfigboxCommerce2Mandate::getMembers((int) $this->membership->to_party_id);

		// Who has connected an AI agent, and what applies about agents for each of them.
		foreach ($this->members as $member) {
			$memberId = (int) $member->from_party_id;

			// A purchasing or ERP system's account is listed as the system it is, not as a person
			// with an AI agent: it is managed where it was set up.
			$system = ConfigboxMachineAccess::getByServiceParty($memberId);
			if ($system) {
				$this->memberSystems[$memberId] = $system;
				$this->urlSystems = ConfigboxMachineAccess::getPageUrl();
				$this->memberAgentCounts[$memberId] = 0;
				$this->memberAgentHints[$memberId] = '';
				$this->memberEditUrls[$memberId] = $this->urlSystems;
				continue;
			}

			$cbUserIds = ConfigboxCommerce2Party::getCbUserIdsForParty($memberId);
			$cbUserId = $cbUserIds ? (int) reset($cbUserIds) : 0;
			$this->memberAgentCounts[$memberId] = $cbUserId ? ConfigboxApiActivityHelper::countActiveConnections($cbUserId) : 0;
			$this->memberAgentHints[$memberId] = ConfigboxAgentAccess::getMemberSettingHint($cbUserId);
			$this->memberEditUrls[$memberId] = KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('company', array('member_party_id' => $memberId)), false).'#commerce2-company-member-form';

			// "Remove" says what happens to their quotes and orders - counted as removeMember() moves them.
			if ($this->isAdmin && $memberId !== (int) $this->partyId) {
				$this->memberRemoveConfirms[$memberId] = ConfigboxCommerce2Mandate::describeRemoval((string) $member->display_name, ConfigboxCommerce2Mandate::getHandoverCounts($memberId));
			}
		}

		if (ConfigboxAgentAccess::isSwitchedOn()) {
			$this->urlOwnAgents = KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('agents'), false);
		}

		$this->agentStoreHint = ConfigboxAgentAccess::getMemberSettingHint(0);

		// The administrator's Edit: the form opens with that member's role, limits and agent setting.
		$editId = KRequest::getInt('member_party_id');

		if ($this->isAdmin && $editId) {
			foreach ($this->members as $member) {
				if ((int) $member->from_party_id === $editId) {
					$this->editMember = $member;
				}
			}
		}

		if ($this->company) {

			$street = trim(implode(', ', array_filter(array(trim((string) $this->company->address_line1), trim((string) $this->company->address_line2)))));
			$city = trim(trim((string) $this->company->postal_code).' '.trim((string) $this->company->city));
			$region = trim((string) $this->company->country_code) !== '' ? ConfigboxCountryHelper::getRegionLine((string) $this->company->country_code, '') : '';

			if (!empty($this->company->state_id)) {
				$state = (string) ConfigboxCountryHelper::getStateName((int) $this->company->state_id);
				$region = trim($state.(($state !== '' && $region !== '') ? ', ' : '').$region);
			}

			$contact = trim(trim((string) $this->company->contact_first_name).' '.trim((string) $this->company->contact_last_name));

			$facts = array(
				KText::_('COMMERCE2_PARTNER_FIELD_COMPANY', 'Company name')  => (string) $this->company->company_name,
				KText::_('COMMERCE2_PARTNER_FIELD_TAX_ID', 'VAT ID')         => (string) $this->company->tax_id,
				KText::_('COMMERCE2_PARTNER_CUSTOMER_ADDRESS', 'Address')    => trim(implode("\n", array_filter(array($street, $city, $region)))),
				KText::_('COMMERCE2_CUSTOMER_CONTACT_PERSON', 'Contact person') => $contact,
				KText::_('Phone')                                             => (string) $this->company->company_phone,
				KText::_('Email')                                             => (string) $this->company->company_email,
			);

			foreach ($facts as $label => $value) {
				if (trim($value) !== '') {
					$this->companyFacts[$label] = $value;
				}
			}

			$this->prepareCompanyChange();
		}
	}

	/**
	 * "Edit company details" (tmpl/company_change.php): the newest change request, and the form - for
	 * the company account's administrators - filled in with the company's values, or with what waits.
	 */
	protected function prepareCompanyChange() {

		if ($this->company->company_type !== ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER) {
			return;
		}

		$latest = ConfigboxCommerce2CompanyChange::getLatest((int) $this->company->id);
		$this->changeRequest = ConfigboxCommerce2CompanyChange::project($latest);
		$this->mayRequestChange = $this->isAdmin;

		if (!$this->mayRequestChange) {
			return;
		}

		$company = ConfigboxCommerce2Company::getCompany((int) $this->company->id);
		$this->changeValues = ConfigboxCommerce2CompanyChange::getCurrentValues($company);

		if ($latest && $latest->status === ConfigboxCommerce2CompanyChange::STATUS_PENDING) {
			foreach ($latest->proposed as $name => $value) {
				$this->changeValues[$name] = (string) $value;
			}
		}

		// The sections of the request for a company account, without "What you need" - no field of it is asked here.
		$this->changeSections = ConfigboxCommerce2CustomerArea::getRequestSections();
		unset($this->changeSections['about']);

		foreach (ConfigboxCommerce2CompanyChange::getFields($company->company_type) as $field) {
			$this->changeFieldsBySection[$field['section']][] = $field;
			if ($field['input'] === 'country' && !$this->countries) {
				foreach ((array) ConfigboxCountryHelper::getCountries() as $country) {
					if (!empty($country->country_2_code)) {
						$this->countries[strtoupper($country->country_2_code)] = (string) $country->country_name;
					}
				}
			}
		}

		$this->urlRequestChange = KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('company', array('act' => 'change-request')), false);
		$this->urlWithdrawChange = KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('company', array('act' => 'change-withdraw')), false);
	}

}
