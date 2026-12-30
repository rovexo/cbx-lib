<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\Companies\CompanyParties;
use Rovexo\CbxCore\Customer\Parties\PersonNames;
use Rovexo\CbxCore\Customer\Partners\CompanyNameMatches;
use Rovexo\CbxCore\Customer\Partners\CustomerDisclosure;
use Rovexo\CbxCore\Customer\Partners\NewPartners;
use Rovexo\CbxCore\Customer\Partners\PartnerApplicationFields;
use Rovexo\CbxCore\Customer\Partners\PartnerApplications;
use Rovexo\CbxCore\Customer\Partners\PartnerArea;
use Rovexo\CbxCore\Customer\Partners\PartnerAreaProductList;
use Rovexo\CbxCore\Customer\Partners\PartnerAreaTabs;
use Rovexo\CbxCore\Customer\Partners\PartnerCustomers;
use Rovexo\CbxCore\Customer\Partners\PartnerEmployees;
use Rovexo\CbxCore\Customer\Partners\PartnerManagers;
use Rovexo\CbxCore\Customer\Partners\PartnerMemory;
use Rovexo\CbxCore\Customer\Partners\PartnerOrderRights;
use Rovexo\CbxCore\Customer\Partners\PartnerPeople;
use Rovexo\CbxCore\Customer\Partners\PartnerPricingModes;
use Rovexo\CbxCore\Customer\Partners\PartnerProgram;
use Rovexo\CbxCore\Customer\Partners\PartnerRequestDecisions;
use Rovexo\CbxCore\Customer\Partners\Partners;
use Rovexo\CbxCore\Customer\Partners\PartnerStates;
use Rovexo\CbxCore\Customer\Partners\PartnerStatuses;
use Rovexo\CbxCore\Customer\Partners\ShopAccountSearch;
use Rovexo\CbxCore\Sales\Commerce\AddressWords;
use Rovexo\CbxCore\Sales\Commerce\DocumentBackLinks;
use Rovexo\CbxCore\Sales\Commerce\DocumentLinks;

/**
 * ConfigboxCommerce2Partner - the name from before the namespaces: sales partners, external sales companies
 * that quote and order for customers of their own. Every method forwards to a service; new code asks for that.
 *
 * THE SHAPE. A sales partner is a COMPANY the store keeps: an organization party plus one `cbx_company` row
 * with everything the store agreed with it - prices, conditions, commission, territories, its partner code.
 * Nobody applies for a company and nobody approves one; the store's staff add and edit them. A company is
 * active (status `approved`) or `suspended`.
 *
 * Its EMPLOYEES are the users: person parties with a login. Each has one `cbx_company_user` row. A person asks
 * for a sales partner account and says which company they work for - that is informative, kept as typed. The
 * store approves the PERSON and says which company they belong to (or makes the company first). An approved
 * employee is tied to the company by a `works_at` relationship, which is what the rest of Commerce reads. The
 * company's customers are parties without a login whose `owner_agent_party_id` names the company - so every
 * colleague sees the same customers and the same documents.
 *
 * Rovexo\CbxCore\Customer\Partners:
 *   PartnerProgram            whether the store works with sales partners at all (licence and switch)
 *   Partners                  a company by its id, the sales partner of a party
 *   PartnerEmployees          the records of the people who ask for, and have, an account
 *   PartnerStates             where a person stands: none, pending, rejected, approved, suspended
 *   PartnerApplicationFields  which company data a request asks for, and checking what somebody says
 *   PartnerApplications       a person asks for an account
 *   PartnerRequestDecisions   the store approves or declines a request
 *   NewPartners               makes a sales partner from what a request says about the company
 *   PartnerPeople             the people of a company: who they are, adding and removing one
 *   PartnerCustomers          the customers a company keeps
 *   ShopAccountSearch         finds registered customers to add to a company
 *   PartnerManagers           the regional sales manager who looks after a partner
 *   CompanyNameMatches        which partners a company name most likely means
 *   PartnerStatuses           pausing a company and taking it back
 *   PartnerOrderRights        whether a party's company may place orders, and why not
 *   PartnerPricingModes       how a company's quotes get their prices
 *   CustomerDisclosure        whether a partner's documents must name the customer
 *   PartnerArea               the partner area's links, who it is for, its sign-in address
 *   PartnerAreaTabs           the area's tabs
 *   PartnerAreaProductList    where "Configure a product" leads
 *   PartnerMemory             forgets what the request read (forget() is flushCache())
 * Rovexo\CbxCore\Customer\Companies\CompanyParties - the organization party of a company
 * Rovexo\CbxCore\Customer\Parties\PersonNames - a name in one field, taken apart
 * Rovexo\CbxCore\Sales\Commerce:
 *   AddressWords              the words of the areas' and the checkout's addresses, per language
 *   DocumentLinks             the link of a quote or an order
 *   DocumentBackLinks         where "Back" on a quote or order page leads
 *
 * Ids are taken as callers always passed them (a number as text, NULL for none); rows come with every value as
 * text, as before. apply() and decideEmployee() can send e-mails: what went to the mailer is added to
 * ConfigboxCommerce2PartnerMail::$dispatched, as before.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 * @see docs/internal/specs/com_configbox_agentic_procurement_spec.md
 */
class ConfigboxCommerce2Partner {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const STATUS_PENDING   = Partners::STATUS_PENDING;
	const STATUS_APPROVED  = Partners::STATUS_APPROVED;
	const STATUS_REJECTED  = Partners::STATUS_REJECTED;
	const STATUS_SUSPENDED = Partners::STATUS_SUSPENDED;

	/** The English word that stands for the partner area in an address when no menu item leads to it. */
	const SEGMENT_AREA = AddressWords::AREA;
	/** The same for the page a sales partner account is requested on. */
	const SEGMENT_REQUEST = AddressWords::REQUEST;

	/**
	 * The word map of the areas' addresses: language code or full lowercase tag => logical name => word.
	 * @see AddressWords::WORDS for the rules
	 */
	const PATH_WORDS = AddressWords::WORDS;

	/** What can be done with a quote or an order by its address: act => the task that does it. */
	const DOCUMENT_ACTS = DocumentLinks::ACTS;

	/** The acts that show or download a document - the ones a customer's own area routes too. */
	const DOCUMENT_READ_ACTS = DocumentLinks::READ_ACTS;

	/**
	 * @return bool Whether this store works with sales partners at all: licensed and switched on
	 * @see PartnerProgram::isEnabled()
	 */
	public static function isEnabled() {
		return Cbx::get(PartnerProgram::class)->isEnabled();
	}

	/**
	 * @return bool The store's own switch, whatever the licence says
	 * @see PartnerProgram::isSwitchedOn()
	 */
	public static function isSwitchedOn() {
		return Cbx::get(PartnerProgram::class)->isSwitchedOn();
	}

	/**
	 * @return string What the back office says where a sales partner screen was asked for while sales partners are switched off
	 * @see PartnerProgram::getDisabledNotice()
	 */
	public static function getDisabledNotice() {
		return Cbx::get(PartnerProgram::class)->getDisabledNotice();
	}

	/**
	 * The sales partner a party belongs to - whatever its status. The party may be the organization itself or one of its people.
	 *
	 * @param int $partyId
	 * @return object|null The cbx_company row
	 * @see Partners::getOfParty()
	 */
	public static function getPartnerForParty($partyId) {
		return Cbx::get(Partners::class)->getOfParty((int) $partyId);
	}

	/**
	 * @param int $partyId
	 * @return object|null The party's sales partner, only when the store approved it
	 * @see Partners::getApprovedOfParty()
	 */
	public static function getApprovedPartnerForParty($partyId) {
		return Cbx::get(Partners::class)->getApprovedOfParty((int) $partyId);
	}

	/**
	 * @param int $partnerId
	 * @return object|null The company, with the contact's name and its regional sales manager
	 * @see Partners::get()
	 */
	public static function getPartner($partnerId) {
		return Cbx::get(Partners::class)->get((int) $partnerId);
	}

	/**
	 * Splits a person's name as somebody typed it into first and last name.
	 *
	 * @param string $name
	 * @return string[] first name, last name
	 * @see PersonNames::split()
	 */
	public static function splitName($name) {
		return Cbx::get(PersonNames::class)->split((string) $name);
	}

	/**
	 * The fields of the company profile, as the application asks for them.
	 *
	 * @param bool $onlyAsked true: leave out the hidden ones (what a form shows)
	 * @return array[] name => array(name, label, formLabel, section, input, width, mode, default, locked)
	 * @see PartnerApplicationFields::get()
	 */
	public static function getApplicationFields($onlyAsked = true) {
		return Cbx::get(PartnerApplicationFields::class)->get((bool) $onlyAsked);
	}

	/**
	 * Stores which company data the application asks for.
	 *
	 * @param string[] $modes field name => required | optional | hidden (unknown names and locked fields are ignored)
	 * @see PartnerApplicationFields::setModes()
	 */
	public static function setApplicationFieldModes(array $modes) {
		Cbx::get(PartnerApplicationFields::class)->setModes($modes);
	}

	/**
	 * @return string[] The form's sections, in order, with their headings
	 * @see PartnerApplicationFields::getSections()
	 */
	public static function getApplicationSections() {
		return Cbx::get(PartnerApplicationFields::class)->getSections();
	}

	/**
	 * Checks an application against what the store asks for and returns the values to store.
	 *
	 * @param array $input field name => value (anything else is ignored)
	 * @return array field name => trimmed string|null, for every field that is asked for
	 * @throws KenedoValidationException naming every field that is missing or wrong
	 * @see PartnerApplicationFields::validate()
	 */
	public static function validateApplication(array $input) {
		return Cbx::get(PartnerApplicationFields::class)->validate($input);
	}

	/**
	 * A person asks for a sales partner account.
	 *
	 * @param int   $personPartyId The person asking (a party with a login).
	 * @param array $fields        What they say about their company, by field name (see getApplicationFields()).
	 *                             Accepted for older callers: email, phone, note.
	 * @return object The employee row (see getEmployee()).
	 * @throws KenedoValidationException
	 * @see PartnerApplications::apply()
	 */
	public static function apply($personPartyId, array $fields) {
		try {
			return Cbx::get(PartnerApplications::class)->apply((int) $personPartyId, $fields);
		}
		finally {
			// What went to the mailer joins the old name's record
			ConfigboxCommerce2PartnerMail::keepDispatched();
		}
	}

	/**
	 * The employee record of a person: their request, or their standing once the store decided.
	 *
	 * @param int $personPartyId
	 * @return object|null
	 * @see PartnerEmployees::getOfPerson()
	 */
	public static function getEmployee($personPartyId) {
		return Cbx::get(PartnerEmployees::class)->getOfPerson((int) $personPartyId);
	}

	/**
	 * @param int $employeeId
	 * @return object|null
	 * @see PartnerEmployees::get()
	 */
	public static function getEmployeeById($employeeId) {
		return Cbx::get(PartnerEmployees::class)->get((int) $employeeId);
	}

	/**
	 * @return object[] The requests that wait for the store's decision, the oldest first
	 * @see PartnerEmployees::getPending()
	 */
	public static function getPendingEmployees() {
		return Cbx::get(PartnerEmployees::class)->getPending();
	}

	/**
	 * @param string $langTag A language tag (de-DE) or code (de); '' for the current language
	 * @return string[] The address words of that language, logical name => word (see PATH_WORDS). Complete: what the
	 *                  language does not name is the English word.
	 * @see AddressWords::getAll()
	 */
	public static function getPathWords($langTag = '') {
		return Cbx::get(AddressWords::class)->getAll((string) $langTag);
	}

	/**
	 * For building an address: the word a language uses for one of the logical names.
	 *
	 * @param string $key     A logical name (see PATH_WORDS): quotes, orders, customers, new, pdf ...
	 * @param string $langTag A language tag or code; '' for the current language
	 * @return string The word; $key itself for a name the map does not know (apply, save, accept ...)
	 * @see AddressWords::get()
	 */
	public static function getPathWord($key, $langTag = '') {
		return Cbx::get(AddressWords::class)->get((string) $key, (string) $langTag);
	}

	/**
	 * For reading an address: the logical name a word of it stands for. The language's own word and the English
	 * word are both understood (old links keep working).
	 *
	 * @param string $word    A word of the address
	 * @param string $langTag A language tag or code; '' for the current language
	 * @return string The logical name; $word itself for a word the map does not know
	 * @see AddressWords::getKey()
	 */
	public static function getPathKey($word, $langTag = '') {
		return Cbx::get(AddressWords::class)->getKey((string) $word, (string) $langTag);
	}

	/**
	 * For reading the FIRST word of an address: whether it is the word of a logical name - the language's own or
	 * the English one.
	 *
	 * @param string $word    A word of the address
	 * @param string $key     A logical name (see PATH_WORDS)
	 * @param string $langTag A language tag or code; '' for the current language
	 * @return bool
	 * @see AddressWords::isWord()
	 */
	public static function isPathWord($word, $key, $langTag = '') {
		return Cbx::get(AddressWords::class)->isWord((string) $word, (string) $key, (string) $langTag);
	}

	/**
	 * The partner area's link, before routing.
	 *
	 * @param string $tab    quotes | orders | customers | company | '' for the area's first tab
	 * @param array  $params Further parameters: quote_id, order_id, customer_party_id, act, filters
	 * @return string
	 * @see PartnerArea::getLink()
	 */
	public static function getAreaLink($tab = '', array $params = array()) {
		return Cbx::get(PartnerArea::class)->getLink((string) $tab, $params);
	}

	/**
	 * @return string[] The partner area's tabs, tab => label
	 * @see PartnerAreaTabs::get()
	 */
	public static function getTabs() {
		return Cbx::get(PartnerAreaTabs::class)->get();
	}

	/**
	 * The link of a quote or an order, before routing, for the person who is signed in.
	 *
	 * @param string $type   quote | order
	 * @param int    $id
	 * @param string $act    '' to show it, or a key of DOCUMENT_ACTS (pdf, customer-pdf, accept, prices, approval, details)
	 * @param array  $params Further query parameters (placed=1)
	 * @return string
	 * @see DocumentLinks::get()
	 */
	public static function getDocumentLink($type, $id, $act = '', array $params = array()) {
		return Cbx::get(DocumentLinks::class)->get(is_string($type) ? $type : '', (int) $id, is_string($act) ? $act : '', $params);
	}

	/**
	 * The link of a quote or an order for ONE person, before routing - whoever is signed in right now.
	 *
	 * @param string $type    quote | order
	 * @param int    $id
	 * @param string $act     '' to show it, or pdf, customer-pdf (see DOCUMENT_ACTS)
	 * @param int    $partyId The person the link is for
	 * @return string
	 * @see DocumentLinks::getForParty()
	 */
	public static function getDocumentLinkForParty($type, $id, $act, $partyId) {
		return Cbx::get(DocumentLinks::class)->getForParty(is_string($type) ? $type : '', (int) $id, is_string($act) ? $act : '', (int) $partyId);
	}

	/**
	 * @return int The product list the partner area's "Configure a product" button leads to, as the store chose it
	 *             in its settings; 0 when it chose none
	 * @see PartnerAreaProductList::getId()
	 */
	public static function getAreaProductListId() {
		return Cbx::get(PartnerAreaProductList::class)->getId();
	}

	/**
	 * @return string The address "Configure a product" leads to; '' for no button
	 * @see PartnerAreaProductList::getUrl()
	 */
	public static function getProductListUrl() {
		return Cbx::get(PartnerAreaProductList::class)->getUrl();
	}

	/**
	 * @return bool Whether the signed-in person works for an approved sales partner
	 * @see PartnerArea::isCurrentUserIn()
	 */
	public static function isCurrentUserInArea() {
		return Cbx::get(PartnerArea::class)->isCurrentUserIn();
	}

	/**
	 * Which buttons finish a configuration for this visitor (ConfigboxBuyingOptions::forConfigurator()).
	 *
	 * @param int $productId The product configured; 0 = leave the product's own price switches out
	 * @return array quote, cart, quoteNeedsLogin, message
	 * @see PartnerArea::getFinishOptions()
	 */
	public static function getConfiguratorFinishOptions($productId = 0) {
		return Cbx::get(PartnerArea::class)->getFinishOptions((int) $productId);
	}

	/**
	 * Where "Back" on a quote or order page leads for somebody of a sales partner (or with a customer area): the
	 * page of their area they came from. Anybody else, and anybody who came from elsewhere, gets the list given.
	 *
	 * @param string $key      What the page is, e.g. quote_12
	 * @param string $fallback The routed address of the list
	 * @return string
	 * @see DocumentBackLinks::find()
	 */
	public static function getBackUrl($key, $fallback) {
		return Cbx::get(DocumentBackLinks::class)->find((string) $key) ?? $fallback;
	}

	/**
	 * @return string The link of the page a sales partner account is requested on, before routing
	 * @see PartnerArea::getRequestLink()
	 */
	public static function getRequestLink() {
		return Cbx::get(PartnerArea::class)->getRequestLink();
	}

	/**
	 * Where a person stands, for the pages and tools that talk to them:
	 *   none       never asked
	 *   pending    asked, the store has not decided
	 *   rejected   the store declined
	 *   approved   works for an active sales partner
	 *   suspended  works for a sales partner the store paused
	 *
	 * @param int $personPartyId
	 * @return string
	 * @see PartnerStates::getOfPerson()
	 */
	public static function getStateForParty($personPartyId) {
		return Cbx::get(PartnerStates::class)->getOfPerson((int) $personPartyId);
	}

	/**
	 * The store decides a person's request: approve them as an employee of one of its sales partner companies, or
	 * decline. Idempotent - deciding the same thing twice changes nothing but the note.
	 *
	 * @param int    $employeeId
	 * @param string $status          approved | rejected
	 * @param string $note            Shown to the person.
	 * @param int    $decidedByUserId The host user deciding (0 from the CLI).
	 * @param int    $partnerId       Approving: the company the person belongs to.
	 * @return object The employee row.
	 * @throws KenedoValidationException|KenedoNotFoundException
	 * @see PartnerRequestDecisions::decide()
	 */
	public static function decideEmployee($employeeId, $status, $note = '', $decidedByUserId = 0, $partnerId = 0) {
		try {
			return Cbx::get(PartnerRequestDecisions::class)->decide((int) $employeeId, (string) $status, (string) $note, (int) $decidedByUserId, (int) $partnerId);
		}
		finally {
			// What went to the mailer joins the old name's record
			ConfigboxCommerce2PartnerMail::keepDispatched();
		}
	}

	/**
	 * Makes a sales partner company out of what a person said about theirs when asking.
	 *
	 * @param int    $employeeId
	 * @param string $companyName The name the store wants the company to have ('' = as the person typed it)
	 * @param int    $managerId   The regional sales manager (0 = nobody yet)
	 * @return object The partner row.
	 * @throws KenedoValidationException|KenedoNotFoundException
	 * @see NewPartners::createFromRequest()
	 */
	public static function createPartnerForEmployee($employeeId, $companyName = '', $managerId = 0) {
		return Cbx::get(NewPartners::class)->createFromRequest((int) $employeeId, (string) $companyName, (int) $managerId);
	}

	/**
	 * Creates the organization party that stands for a company on documents.
	 *
	 * @param object $profile company_name, company_email, company_phone, tax_id
	 * @return int the party id
	 * @see CompanyParties::create()
	 */
	public static function createOrganizationParty($profile) {
		return Cbx::get(CompanyParties::class)->create(is_object($profile) ? $profile : new stdClass());
	}

	/**
	 * Copies name, e-mail, phone and tax id from the partner record onto its organization party.
	 *
	 * @param int $partnerId
	 * @see CompanyParties::sync()
	 */
	public static function syncOrganizationParty($partnerId) {
		Cbx::get(CompanyParties::class)->sync((int) $partnerId);
	}

	/**
	 * The store's sign-in page, set to bring the customer back to a page of the partner pages.
	 *
	 * @param string $link Where to come back to, before routing
	 * @return string
	 * @see PartnerArea::getLoginUrl()
	 */
	public static function getLoginUrl($link) {
		return Cbx::get(PartnerArea::class)->getLoginUrl((string) $link);
	}

	/**
	 * The people who sign in for a company.
	 *
	 * @param int $partnerId
	 * @return stdClass[] party_id, display_name, email, shop_user_id, employee_id, requested_at, decided_at, welcome_sent_at
	 * @see PartnerPeople::getOf()
	 */
	public static function getPeople($partnerId) {
		return Cbx::get(PartnerPeople::class)->getOf((int) $partnerId);
	}

	/**
	 * Makes a person party one of the company's employees - approved, whether or not they asked.
	 *
	 * @param int $partnerId
	 * @param int $personPartyId
	 * @throws KenedoNotFoundException
	 * @see PartnerPeople::add()
	 */
	public static function addPersonParty($partnerId, $personPartyId) {
		Cbx::get(PartnerPeople::class)->add((int) $partnerId, (int) $personPartyId);
	}

	/**
	 * Whatever an employee kept under their own name becomes the company's.
	 *
	 * @param int $partnerId
	 * @return int How many customers changed hands.
	 * @see PartnerCustomers::adopt()
	 */
	public static function adoptCustomers($partnerId) {
		return Cbx::get(PartnerCustomers::class)->adopt((int) $partnerId);
	}

	/**
	 * The store adds one of its customers to a company, by the e-mail address of their shop account.
	 *
	 * @param int    $partnerId
	 * @param string $email
	 * @return int the person's party id
	 * @throws KenedoValidationException
	 * @see PartnerPeople::addByEmail()
	 */
	public static function addPersonByEmail($partnerId, $email) {
		return Cbx::get(PartnerPeople::class)->addByEmail((int) $partnerId, (string) $email);
	}

	/**
	 * Lets the owner of a shop account sign in for a company.
	 *
	 * @param int $partnerId
	 * @param int $cbUserId The shop account (cbx_users).
	 * @return int The person's party id.
	 * @throws KenedoValidationException When there is no such account, or they sign in for another sales partner.
	 * @see PartnerPeople::addCustomer()
	 */
	public static function addPersonByCbUser($partnerId, $cbUserId) {
		return Cbx::get(PartnerPeople::class)->addCustomer((int) $partnerId, (int) $cbUserId);
	}

	/**
	 * The registered shop accounts matching a search text - for choosing who signs in for a company.
	 *
	 * @param string $search Part of a name, an e-mail address, a company name or a city.
	 * @param int    $limit
	 * @return array[] id, name, email, company, place, companyId, companyName, movable
	 * @see ShopAccountSearch::search()
	 */
	public static function searchShopAccounts($search, $limit = 25) {
		return Cbx::get(ShopAccountSearch::class)->search((string) $search, (int) $limit);
	}

	/**
	 * Takes a person off a company. Their account stays; they are a regular customer again.
	 *
	 * @param int $partnerId
	 * @param int $personPartyId
	 * @see PartnerPeople::remove()
	 */
	public static function removePersonParty($partnerId, $personPartyId) {
		Cbx::get(PartnerPeople::class)->remove((int) $partnerId, (int) $personPartyId);
	}

	/**
	 * Names the regional sales manager who looks after a partner.
	 *
	 * @param int $partnerId
	 * @param int $managerId 0 = nobody
	 * @throws KenedoValidationException when there is no such manager
	 * @see PartnerManagers::assign()
	 */
	public static function setManager($partnerId, $managerId) {
		Cbx::get(PartnerManagers::class)->assign((int) $partnerId, (int) $managerId);
	}

	/**
	 * A company name reduced to what identifies the company: lower case, no punctuation, no legal form.
	 *
	 * @param string $name
	 * @return string
	 * @see CompanyNameMatches::normalize()
	 */
	public static function normalizeCompanyName($name) {
		return Cbx::get(CompanyNameMatches::class)->normalize((string) $name);
	}

	/**
	 * The store's sales partners whose name looks like the company a person named when asking.
	 *
	 * @param string $companyName The name as the person typed it.
	 * @return object[] id, company_name, partner_code, status, city, country_code, score - the closest first
	 * @see CompanyNameMatches::findPartners()
	 */
	public static function findSimilar($companyName) {
		return Cbx::get(CompanyNameMatches::class)->findPartners((string) $companyName);
	}

	/**
	 * The store pauses a company or takes it back: `suspended` | `approved` (= active). Idempotent.
	 *
	 * @param int    $partnerId
	 * @param string $status          approved | suspended
	 * @param string $note            Shown to the company's employees with the status.
	 * @param int    $decidedByUserId The host user (0 from the CLI).
	 * @return object The partner row.
	 * @throws KenedoValidationException|KenedoNotFoundException
	 * @see PartnerStatuses::set()
	 */
	public static function setStatus($partnerId, $status, $note = '', $decidedByUserId = 0) {
		return Cbx::get(PartnerStatuses::class)->set((int) $partnerId, (string) $status, (string) $note, (int) $decidedByUserId);
	}

	/**
	 * A company's customer group reaches its people the moment they are looked up; what is left to do after a
	 * change is to forget what this request already looked up.
	 *
	 * @param int $partnerId
	 * @see PartnerMemory::forgetCustomerGroups()
	 */
	public static function applyCustomerGroup($partnerId) {
		Cbx::get(PartnerMemory::class)->forgetCustomerGroups();
	}

	/**
	 * Whether a party's company may place binding orders at all - accept a quote, or order.
	 *
	 * @param int $partyId
	 * @return bool
	 * @see PartnerOrderRights::mayPlaceOrders()
	 */
	public static function mayPlaceOrders($partyId) {
		return Cbx::get(PartnerOrderRights::class)->mayPlaceOrders((int) $partyId);
	}

	/**
	 * Whether a party's company may order straight from the cart.
	 *
	 * @param int $partyId
	 * @return bool
	 * @see PartnerOrderRights::mayOrderDirectly()
	 */
	public static function mayOrderDirectly($partyId) {
		return Cbx::get(PartnerOrderRights::class)->mayOrderDirectly((int) $partyId);
	}

	/**
	 * Why a party's company may not place an order at all. '' when it may.
	 *
	 * @param int $partyId
	 * @return string
	 * @see PartnerOrderRights::getPermissionBlocker()
	 */
	public static function getPermissionOrderBlocker($partyId) {
		return Cbx::get(PartnerOrderRights::class)->getPermissionBlocker((int) $partyId);
	}

	/**
	 * Why a party's company may not order straight from the cart.
	 *
	 * @param int $partyId
	 * @return string '' when it may order from the cart, else the sentence to show
	 * @see PartnerOrderRights::getBlocker()
	 */
	public static function getOrderBlocker($partyId) {
		return Cbx::get(PartnerOrderRights::class)->getBlocker((int) $partyId);
	}

	/**
	 * The second reason of getOrderBlocker() alone: the company's quotes are priced on request.
	 *
	 * @param int $partyId
	 * @return string '' or the sentence to show
	 * @see PartnerOrderRights::getPricingBlocker()
	 */
	public static function getPricingOrderBlocker($partyId) {
		return Cbx::get(PartnerOrderRights::class)->getPricingBlocker((int) $partyId);
	}

	/**
	 * How the company's quotes get their prices, everything counted.
	 *
	 * @param object $partner A cbx_company row
	 * @return string auto | on_request
	 * @see PartnerPricingModes::getEffective()
	 */
	public static function getEffectivePricingMode($partner) {
		return Cbx::get(PartnerPricingModes::class)->getEffective(is_object($partner) ? $partner : null);
	}

	/**
	 * Whether a sales partner may place orders, but its prices come on request.
	 *
	 * @param object $partner A cbx_company row
	 * @return bool
	 * @see PartnerPricingModes::hasOrderConflict()
	 */
	public static function hasOrderPricingConflict($partner) {
		return Cbx::get(PartnerPricingModes::class)->hasOrderConflict(is_object($partner) ? $partner : null);
	}

	/**
	 * @return object[] The active sales partners whose settings contradict each other, by name
	 * @see PartnerPricingModes::getPartnersWithOrderConflict()
	 */
	public static function getPartnersWithOrderPricingConflict() {
		return Cbx::get(PartnerPricingModes::class)->getPartnersWithOrderConflict();
	}

	/**
	 * @return string required | optional - the store's default for whether a sales partner's documents must name the
	 *                customer they are for
	 * @see CustomerDisclosure::getOfStore()
	 */
	public static function getStoreCustomerDisclosure() {
		return Cbx::get(CustomerDisclosure::class)->getOfStore();
	}

	/**
	 * @param object $partner A cbx_company row.
	 * @return string required | optional - the partner's own setting, else the store's
	 * @see CustomerDisclosure::getOf()
	 */
	public static function getCustomerDisclosure($partner) {
		return Cbx::get(CustomerDisclosure::class)->getOf(is_object($partner) ? $partner : null);
	}

	/**
	 * Whether a document this person raises WITHOUT naming a customer is one "for an undisclosed customer" - and
	 * whether that is allowed at all.
	 *
	 * @param int $authorPartyId
	 * @param int $customerPartyId
	 * @return bool true when the document is for a customer the partner does not disclose
	 * @throws KenedoValidationException when the partner has to name the customer and did not
	 * @see CustomerDisclosure::resolveUndisclosed()
	 */
	public static function resolveUndisclosedCustomer($authorPartyId, $customerPartyId) {
		return Cbx::get(CustomerDisclosure::class)->resolveUndisclosed((int) $authorPartyId, (int) $customerPartyId);
	}

	/**
	 * Forget what this request has read (after a write made behind this class's back).
	 * @see PartnerMemory::forget()
	 */
	public static function flushCache() {
		Cbx::get(PartnerMemory::class)->forget();
	}

}
