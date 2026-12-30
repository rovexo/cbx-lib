<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AccountRequests\AccountRequestKinds;
use Rovexo\CbxCore\Customer\AccountRequests\AccountRequestQueue;
use Rovexo\CbxCore\Customer\Area\AddressBookLinks;
use Rovexo\CbxCore\Customer\Area\CustomerArea;
use Rovexo\CbxCore\Customer\Area\CustomerAreaProductList;
use Rovexo\CbxCore\Customer\Area\CustomerAreaTabs;
use Rovexo\CbxCore\Customer\CompanyAccounts\ApplicantAccounts;
use Rovexo\CbxCore\Customer\CompanyAccounts\CompanyAccountDecisions;
use Rovexo\CbxCore\Customer\CompanyAccounts\CompanyAccountNameMatches;
use Rovexo\CbxCore\Customer\CompanyAccounts\CompanyAccountOffer;
use Rovexo\CbxCore\Customer\CompanyAccounts\CompanyAccountRequestFields;
use Rovexo\CbxCore\Customer\CompanyAccounts\CompanyAccountRequests;
use Rovexo\CbxCore\Customer\CompanyAccounts\CompanyAccountStates;
use Rovexo\CbxCore\Customer\CustomerErrors;
use Rovexo\CbxCore\Customer\Partners\PartnerEmployees;

/**
 * ConfigboxCommerce2CustomerArea - the name from before the namespaces: the storefront area of a customer who
 * buys for themselves, and the request for a company account. Every method forwards to a service; new code
 * asks for that.
 *
 * THE AREA is one page (`view=commerce2customer`) with tabs: overview, quotes, orders, approvals,
 * addresses, company. It is for everybody who is signed in and does not work for a sales partner -
 * a private person sees their own quotes, orders and addresses; somebody of a company that buys for
 * itself also sees their colleagues' documents, what waits for their approval, and the company.
 * A sales partner's people have the partner area instead (ConfigboxCommerce2Partner).
 *
 * Its addresses are words, in the visitor's language, from the one word map every area reads
 * (ConfigboxCommerce2Partner::PATH_WORDS): /customer-area/quotes/12, /kundenbereich/angebote/12/pdf.
 *
 * THE COMPANY ACCOUNT is what turns a person into a member of a buying company
 * (ConfigboxCommerce2Mandate). How a customer gets one is the store's setting `company_accounts_mode`:
 *
 *   open     (the default) anybody signed in sets one up at once and administers it - how it was
 *            before the setting existed.
 *   request  the company page is an application. Sending it files an account request - a
 *            `cbx_company_user` row with `request_type` = direct_customer, waiting - in the same
 *            back-office queue the sales partner requests wait in. The store approves it (which
 *            makes the company, or puts the person into one it keeps already) or declines it with a
 *            note. Until then there is no company: the person orders as a private person, as ever.
 *
 * A visitor can apply too: the request page (`view=commerce2customerrequest`) takes a name, an e-mail
 * address and a password along with the application, creates the shop account, signs them in and
 * files the request - exactly what the sales partner request page does.
 *
 * Told about it: the store (the recipients of `company_request_notify_emails`, else the sales
 * partner recipients), and the applicant - received, approved, declined
 * (ConfigboxCommerce2CustomerMail). Webhooks: `account_request.created`, `account_request.decided`.
 *
 * Rovexo\CbxCore\Customer\Area:
 *   CustomerArea                 the area's links, and who it is for
 *   AddressBookLinks             "Add an address" from a cart's way out, and the way back
 *   CustomerAreaTabs             the area's tabs, and the ones a person has
 *   CustomerAreaProductList      where "Configure a product" leads
 * Rovexo\CbxCore\Customer\CompanyAccounts:
 *   CompanyAccountOffer          whether the store sells to direct customers, and how one gets a company account
 *   CompanyAccountStates         where a person stands: member, partner, pending, rejected, none
 *   CompanyAccountRequestFields  the application's fields, and checking what somebody filled in
 *   CompanyAccountRequests       a person asks for a company account; what waits
 *   CompanyAccountDecisions      the store approves or declines a request, and makes the company
 *   CompanyAccountNameMatches    which of the store's buying companies a company name most likely means
 *   ApplicantAccounts            a visitor who applies gets a shop account with the application
 * Rovexo\CbxCore\Customer\AccountRequests:
 *   AccountRequestKinds          the kinds of request the Account requests screen shows
 *   AccountRequestQueue          what waits on that screen for the user who looks at it
 * Rovexo\CbxCore\Customer\Partners\PartnerEmployees - isCompanyRequest()
 *
 * Ids are taken as callers always passed them (a number as text, NULL for none).
 *
 * @see docs/internal/modernization/old-and-new-names.md
 * @see ConfigboxControllerCommerce2customer
 * @see docs/technical/com_configbox_customer_area_and_company_requests.md
 */
class ConfigboxCommerce2CustomerArea {

	/** Marks the class as one that forwards to services (tests/php/unit/Compat/CompatMapTest) */
	const CBX_FACADE = true;

	const MODE_OPEN = CompanyAccountOffer::OPEN;
	const MODE_REQUEST = CompanyAccountOffer::ON_REQUEST;

	/** The value of `cbx_company_user.request_type` for the requests filed here. */
	const REQUEST_TYPE = CompanyAccountRequests::TYPE;

	/** The tabs of the area, in order - the logical names; labels come from getTabs(). */
	const TABS = CustomerAreaTabs::TABS;

	/** Which customer field (Settings, Customer fields, "Account" column) each application field follows. */
	const REQUEST_FIELD_MODES = CompanyAccountRequestFields::FIELD_MODES;

	// ================================================================================================
	// The setting
	// ================================================================================================

	/**
	 * Whether this store sells to direct customers - people and companies who buy for themselves, not
	 * through a sales partner. On by default; switched off in Settings > Direct customers
	 * (`customers_enabled`), for a store that sells through its sales partners only.
	 *
	 * @return bool
	 * @see CompanyAccountOffer::isEnabled()
	 */
	public static function isEnabled() {
		return Cbx::get(CompanyAccountOffer::class)->isEnabled();
	}

	/**
	 * @return bool Whether a customer can get a company account here now - set one up or ask for one.
	 * @see CompanyAccountOffer::isOpenToCustomers()
	 */
	public static function offersCompanyAccounts() {
		return Cbx::get(CompanyAccountOffer::class)->isOpenToCustomers();
	}

	/**
	 * @return string[] mode => label, for the settings field
	 * @see CompanyAccountOffer::getModes()
	 */
	public static function getModes() {
		return Cbx::get(CompanyAccountOffer::class)->getModes();
	}

	/**
	 * @return string open | request - how a customer gets a company account
	 * @see CompanyAccountOffer::getMode()
	 */
	public static function getCompanyAccountMode() {
		return Cbx::get(CompanyAccountOffer::class)->getMode();
	}

	/**
	 * @return bool Whether a company account has to be asked for
	 * @see CompanyAccountOffer::isOnRequest()
	 */
	public static function isOnRequest() {
		return Cbx::get(CompanyAccountOffer::class)->isOnRequest();
	}

	/**
	 * @return string[] Who is told about a new request for a company account: the addresses the store
	 *                  named for it, else the ones named for every kind of request.
	 * @see CompanyAccountRequests::getNotifyAddresses()
	 */
	public static function getNotifyAddresses() {
		return Cbx::get(CompanyAccountRequests::class)->getNotifyAddresses();
	}

	// ================================================================================================
	// Links
	// ================================================================================================

	/**
	 * The area's link, before routing. See ConfigboxControllerCommerce2customer::getUrlSegments() for
	 * how the parameters become the words of the address.
	 *
	 * @param string $tab    quotes | orders | approvals | addresses | company | '' for the overview
	 * @param array  $params Further parameters: quote_id, order_id, address_id, act, filters, page
	 * @return string
	 * @see CustomerArea::getLink()
	 */
	public static function getAreaLink($tab = '', array $params = array()) {
		// A list or an object as the tab was refused (a TypeError) and still is
		return Cbx::get(CustomerArea::class)->getLink(($tab === null || is_scalar($tab)) ? (string) $tab : $tab, $params);
	}

	/**
	 * @param string $link A link before routing
	 * @return string The same as a URL-safe word (base64url), as `return_to` carries it
	 * @see CustomerArea::encodeReturnLink()
	 */
	public static function encodeReturnLink($link) {
		return Cbx::get(CustomerArea::class)->encodeReturnLink((string) $link);
	}

	/**
	 * Where "Add an address" and "Manage addresses" lead: the customer area's Addresses tab, with the form open, and
	 * back to this page after saving (return_to; the new address is chosen then). A sales partner's people have no
	 * address book in their area and keep the address page of the checkout (commerce2addresses).
	 *
	 * @param int    $cartId
	 * @param string $way The way out of the cart it leads back to (ConfigboxStepAddresses::WAY_QUOTE, WAY_CHECKOUT)
	 * @return string The link before routing
	 * @see AddressBookLinks::getAddLink()
	 */
	public static function getAddAddressLink($cartId, $way = '') {
		return Cbx::get(AddressBookLinks::class)->getAddLink((int) $cartId, is_string($way) ? $way : '');
	}

	/**
	 * Where the Addresses tab leads back to after an address was added: the request's `return_to`, a link of
	 * this component before routing - so it stays on this site. Anything else is ignored.
	 *
	 * @return string The link before routing, '' when there is none or it is not one of ours
	 * @see AddressBookLinks::getReturnLink()
	 */
	public static function getReturnLink() {
		return Cbx::get(AddressBookLinks::class)->getReturnLink();
	}

	/**
	 * @return string The link of the page a company account is asked for on, before routing
	 * @see CustomerArea::getRequestLink()
	 */
	public static function getRequestLink() {
		return Cbx::get(CustomerArea::class)->getRequestLink();
	}

	/**
	 * @return bool Whether the signed-in person's quote and order pages live inside the customer area:
	 *              everybody who is signed in and is not one of a sales partner's people.
	 * @see CustomerArea::isCurrentUserIn()
	 */
	public static function isCurrentUserInArea() {
		return Cbx::get(CustomerArea::class)->isCurrentUserIn();
	}

	/**
	 * @return string The address of the product list "Configure a product" leads to: the shop's
	 *                "continue shopping" list (Settings, Checkout), else the list the store chose for
	 *                the sales partner area; '' when it chose neither (no button then).
	 * @see CustomerAreaProductList::getUrl()
	 */
	public static function getProductListUrl() {
		return Cbx::get(CustomerAreaProductList::class)->getUrl();
	}

	/**
	 * @return string[] tab => label
	 * @see CustomerAreaTabs::get()
	 */
	public static function getTabs() {
		return Cbx::get(CustomerAreaTabs::class)->get();
	}

	/**
	 * The tabs one person has. Approvals are what a company account brings. Company is there for a member of one, where
	 * the store offers company accounts, and for somebody whose request is waiting or was answered.
	 *
	 * @param bool   $isMember
	 * @param string $companyState getStateForParty()
	 * @return string[] tab => label
	 * @see CustomerAreaTabs::getOf()
	 */
	public static function getTabsOf($isMember, $companyState) {
		return Cbx::get(CustomerAreaTabs::class)->getOf((bool) $isMember, is_string($companyState) ? $companyState : '');
	}

	// ================================================================================================
	// Where a person stands
	// ================================================================================================

	/**
	 * Where a person stands with a company account:
	 *   member    belongs to a company that buys for itself
	 *   partner   works for a sales partner - company accounts are not for them
	 *   pending   asked for a company account, the store has not decided
	 *   rejected  the store declined
	 *   none      none of it
	 *
	 * @param int $personPartyId
	 * @return string
	 * @see CompanyAccountStates::getOfPerson()
	 */
	public static function getStateForParty($personPartyId) {
		return Cbx::get(CompanyAccountStates::class)->getOfPerson((int) $personPartyId);
	}

	/**
	 * A person's request for a company account - waiting, declined or approved.
	 *
	 * @param int $personPartyId
	 * @return object|null The `cbx_company_user` row as ConfigboxCommerce2Partner::getEmployee() gives it
	 *                     (with `info`, `display_name`, `email`); null when they never asked for one.
	 * @see CompanyAccountRequests::getOfPerson()
	 */
	public static function getRequest($personPartyId) {
		return Cbx::get(CompanyAccountRequests::class)->getOfPerson((int) $personPartyId);
	}

	/**
	 * @param object $row A `cbx_company_user` row
	 * @return bool Whether it is a request for a company account (and not for a sales partner account)
	 * @see PartnerEmployees::isCompanyRequest()
	 */
	public static function isCompanyRequest($row) {
		return is_object($row) && Cbx::get(PartnerEmployees::class)->isCompanyRequest($row);
	}

	/**
	 * @return int How many requests for a company account wait for the store's decision
	 * @see CompanyAccountRequests::countPending()
	 */
	public static function countPendingRequests() {
		return Cbx::get(CompanyAccountRequests::class)->countPending();
	}

	/**
	 * @return bool Whether the back office has company account requests to show: the store takes them,
	 *              or some still wait from when it did.
	 * @see CompanyAccountRequests::hasQueue()
	 */
	public static function hasQueue() {
		return Cbx::get(CompanyAccountRequests::class)->hasQueue();
	}

	/**
	 * @return bool Whether the back office shows the Account requests screen at all - for sales
	 *              partner requests, for company account requests, or both.
	 * @see AccountRequestKinds::isQueueOpen()
	 */
	public static function queueIsOpen() {
		return Cbx::get(AccountRequestKinds::class)->isQueueOpen();
	}

	/**
	 * THE kinds of request the Account requests screen shows, in the order of its filter: label,
	 * labelPlural, badgeClass, card, open, managerSees, emptyText, findSimilar and, for a kind with a
	 * table of its own, pending.
	 *
	 * @return array[] request type => definition
	 * @see AccountRequestKinds::getAll()
	 */
	public static function getRequestTypeRegistry() {
		return Cbx::get(AccountRequestKinds::class)->getAll();
	}

	/**
	 * @param object $row A `cbx_company_user` row
	 * @return string Its kind: a key of getRequestTypeRegistry() (rows from before there were kinds are sales partner requests)
	 * @see AccountRequestKinds::getTypeOf()
	 */
	public static function getRequestTypeOf($row) {
		return Cbx::get(AccountRequestKinds::class)->getTypeOf(is_object($row) ? $row : null);
	}

	/**
	 * @param object $row A `cbx_company_user` row
	 * @return array Its kind's entry of getRequestTypeRegistry()
	 * @see AccountRequestKinds::getOf()
	 */
	public static function getRequestTypeDefinition($row) {
		return Cbx::get(AccountRequestKinds::class)->getOf(is_object($row) ? $row : null);
	}

	/**
	 * @return string[] request type => what the back office calls one request of it
	 * @see AccountRequestKinds::getLabels()
	 */
	public static function getRequestTypes() {
		return Cbx::get(AccountRequestKinds::class)->getLabels();
	}

	/**
	 * The requests that wait for the store's decision, of every kind, the oldest first. A kind that is
	 * not open is left out, and so is one a regional sales manager does not see, for them.
	 *
	 * @param string $type '' for all, or a request type
	 * @return object[] `cbx_company_user` rows as ConfigboxCommerce2Partner::getPendingEmployees() gives them,
	 *                  and the rows of the kinds with a table of their own
	 * @see AccountRequestQueue::getPending()
	 */
	public static function getPendingForQueue($type = '') {

		// What is no text is no request type: nothing is of it (as before)
		if (!is_string($type)) {
			return array();
		}

		return Cbx::get(AccountRequestQueue::class)->getPending($type);
	}

	// ================================================================================================
	// The application
	// ================================================================================================

	/**
	 * The fields of the application for a company account.
	 *
	 * By default as the store set its customer fields: a field the "Account" column hides is left out,
	 * and it is needed or optional as that column says (REQUEST_FIELD_MODES). Whoever shows what was
	 * once asked (the back office, the store's e-mail) passes false and gets every field.
	 *
	 * @param bool $followStoreFields
	 * @return array[] name => array(name, label, section, input, width, required)
	 * @see CompanyAccountRequestFields::get()
	 */
	public static function getRequestFields($followStoreFields = true) {
		return Cbx::get(CompanyAccountRequestFields::class)->get((bool) $followStoreFields);
	}

	/**
	 * The form's sections, in order, with their headings.
	 * @see CompanyAccountRequestFields::getSections()
	 */
	public static function getRequestSections() {
		return Cbx::get(CompanyAccountRequestFields::class)->getSections();
	}

	/**
	 * Checks an application and returns what is kept of it.
	 *
	 * @param array $input field name => value
	 * @return array field name => trimmed string|null; `country_code` is added from the country chosen
	 * @throws KenedoValidationException naming every field that is missing or wrong (getIssues())
	 * @see CompanyAccountRequestFields::validate()
	 */
	public static function validateRequest(array $input) {
		return Cbx::get(CompanyAccountRequestFields::class)->validate($input);
	}

	/**
	 * A person asks for a company account.
	 *
	 * What they say about their company is kept with the request as they typed it. Asking twice gives
	 * the same request back; somebody who was declined may ask again, which reopens their request.
	 *
	 * Afterwards: the store's recipients and the applicant are told by e-mail, and
	 * `account_request.created` fires.
	 *
	 * @param int   $personPartyId The person asking (a party with a login).
	 * @param array $fields        See getRequestFields().
	 * @return object The request (see getRequest()).
	 * @throws KenedoValidationException
	 * @see CompanyAccountRequests::apply()
	 */
	public static function apply($personPartyId, array $fields) {
		return Cbx::get(CompanyAccountRequests::class)->apply((int) $personPartyId, $fields);
	}

	// ================================================================================================
	// The store's decision
	// ================================================================================================

	/**
	 * The store's companies that buy for themselves whose name looks like the one a person named - so
	 * whoever decides is shown the company the person most likely belongs to already.
	 *
	 * @param string $companyName
	 * @return object[] id, company_name, city, country_code, score - the closest first
	 * @see CompanyAccountNameMatches::find()
	 */
	public static function findSimilar($companyName) {
		return Cbx::get(CompanyAccountNameMatches::class)->find((string) $companyName);
	}

	/**
	 * Makes the company a request is about, from what the person said: name, VAT ID, address, contact.
	 * What it holds from here on is the store's record.
	 *
	 * @param int    $requestId
	 * @param string $companyName     The name the store wants it to have ('' = as typed)
	 * @param int    $customerGroupId The customer group its people get; 0 = none, each keeps their own
	 * @return object The cbx_company row.
	 * @throws KenedoValidationException|KenedoNotFoundException
	 * @see CompanyAccountDecisions::createCompany()
	 */
	public static function createCompanyForRequest($requestId, $companyName = '', $customerGroupId = 0) {
		return Cbx::get(CompanyAccountDecisions::class)->createCompany((int) $requestId, (string) $companyName, (int) $customerGroupId);
	}

	/**
	 * The store decides a request for a company account. Idempotent.
	 *
	 * Approving puts the person into the company: the first person of a company administers it, anybody
	 * after that is a buyer (the company's administrator changes roles and limits in the area).
	 * Declining leaves nothing behind but the note. Either way the applicant is told by e-mail and
	 * `account_request.decided` fires.
	 *
	 * @param int    $requestId
	 * @param string $status          approved | rejected
	 * @param string $note            Shown to the person, and part of the e-mail.
	 * @param int    $decidedByUserId The host user deciding (0 from the CLI).
	 * @param int    $companyId       Approving: the company (`cbx_company.id`) the person belongs to.
	 * @return object The request.
	 * @throws KenedoValidationException|KenedoNotFoundException
	 * @see CompanyAccountDecisions::decide()
	 */
	public static function decide($requestId, $status, $note = '', $decidedByUserId = 0, $companyId = 0) {
		return Cbx::get(CompanyAccountDecisions::class)->decide((int) $requestId, is_scalar($status) ? (string) $status : '', (string) $note, (int) $decidedByUserId, (int) $companyId);
	}

	// ================================================================================================
	// A visitor who applies gets an account with the application
	// ================================================================================================

	/**
	 * What is missing or wrong about the account a visitor asks for - every field, not the first.
	 * The same check, with the same words, as the sales partner request makes.
	 *
	 * @param string[] $account   account_first_name, account_last_name, account_email
	 * @param string   $password
	 * @param string   $password2 the password once more
	 * @return string[] field name => what to tell the person, empty when all is well
	 * @see ApplicantAccounts::getIssues()
	 */
	public static function getAccountIssues(array $account, $password, $password2) {
		return Cbx::get(ApplicantAccounts::class)->getIssues($account, is_scalar($password) ? (string) $password : '', is_scalar($password2) ? (string) $password2 : '');
	}

	/**
	 * Gives a visitor who applies a shop account and signs them in - what the shop's own registration
	 * does (ConfigboxControllerUser::registerUser()).
	 *
	 * @param string[] $account  account_first_name, account_last_name, account_email (checked by getAccountIssues())
	 * @param string   $password
	 * @return int the person's party
	 * @throws KenedoValidationException when the host refuses the account
	 * @see ApplicantAccounts::register()
	 */
	public static function registerApplicant(array $account, $password) {
		try {
			return Cbx::get(ApplicantAccounts::class)->register($account, is_scalar($password) ? (string) $password : '');
		}
		finally {
			// What the registration said is on the old customer class, where callers read it
			$errors = Cbx::get(CustomerErrors::class);
			ConfigboxUserHelper::$errors = $errors->getAll();
			ConfigboxUserHelper::$error = $errors->getMessage();
		}
	}

}
