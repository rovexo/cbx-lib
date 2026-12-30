<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Sales\Approvals\ActingAccount;
use Rovexo\CbxCore\Sales\Approvals\ApprovalBlockers;
use Rovexo\CbxCore\Sales\Approvals\ApprovalDecisions;
use Rovexo\CbxCore\Sales\Approvals\ApprovalHistory;
use Rovexo\CbxCore\Sales\Approvals\ApprovalItems;
use Rovexo\CbxCore\Sales\Approvals\ApprovalKinds;
use Rovexo\CbxCore\Sales\Approvals\ApprovalLinks;
use Rovexo\CbxCore\Sales\Approvals\ApprovalRecords;
use Rovexo\CbxCore\Sales\Approvals\ApprovalStates;
use Rovexo\CbxCore\Sales\Approvals\ApprovalTexts;
use Rovexo\CbxCore\Sales\Approvals\ApprovalTypes;
use Rovexo\CbxCore\Sales\Approvals\BackToApprovals;
use Rovexo\CbxCore\Sales\Approvals\DeciderNames;
use Rovexo\CbxCore\Sales\Approvals\DecisionPlace;
use Rovexo\CbxCore\Sales\Approvals\KindDeciders;
use Rovexo\CbxCore\Sales\Approvals\OldCallArguments;
use Rovexo\CbxCore\Sales\Approvals\PendingApprovals;
use Rovexo\CbxCore\Sales\Approvals\RecordLinks;
use Rovexo\CbxCore\Sales\Approvals\StoreDeciders;

/**
 * ConfigboxApprovals — every decision somebody waits for, in one model.
 *
 * TWO KINDS OF APPROVAL
 *
 *   store    decided by the store: a request for a sales partner account or a company account, a
 *            partner's change of its company details, a request to use an AI agent (and, where the
 *            module is there, for a system's access), an order an AI agent placed that the store holds,
 *            a quote waiting for its prices. Who may: whoever holds the APPROVALS permission
 *            (Joomla: the component permission configbox.approvals; WordPress: configbox_approvals;
 *            Magento: an ACL resource - see the platform note in the technical doc). A regional sales
 *            manager holds it narrowed to their own sales partners (ConfigboxCommerce2ManagerScope):
 *            the lists they get are the narrowed ones, and a kind the managers never decide is not
 *            theirs at all.
 *   company  decided inside a customer's company: an order above a buyer's limit. Who may: the
 *            company's approvers and administrators (ConfigboxCommerce2Mandate::getDecisionBlocker()).
 *
 * THE ONE MODEL. Every place a decision is made calls decide() here: the storefront page Approvals
 * (view=approvals), the back office's Account requests screen, the company record's change panel, the
 * agent order queue, the quote's price panel and the quote page in the customer area. Those are
 * shortcuts; they all end in the same decision services the kinds always had (wrapped, not copied):
 *
 *   sales_partner    ConfigboxCommerce2Partner::decideEmployee()
 *   direct_customer  ConfigboxCommerce2CustomerArea::decide()
 *   company_change   ConfigboxCommerce2CompanyChange::markApplied() / decline()
 *   ai_agent         ConfigboxAgentAccess::decideRequest()
 *   machine_access   ConfigboxMachineAccess::decide() - only where that module is installed
 *   agent_order      ConfigboxAgentAccess::decideStoreApproval()
 *   price_release    Commerce2QuoteService::release()
 *   company_order    ConfigboxCommerce2Mandate::decide()
 *
 * FIRST DECISION WINS. decide() takes a database lock per approval, reads it again under the lock and
 * refuses one that is no longer waiting with who decided and when (ConfigboxApprovalDecidedException).
 * Two people clicking at once: the first decides, the second is told "already decided by X at T".
 *
 * WHO IS TOLD is ConfigboxApprovalRecipients: accounts and website groups per kind, one e-mail per
 * person, in their language and time zone.
 *
 *
 * THE FORWARDING CLASS. The work is done by services under src/ (Rovexo\CbxCore\Sales\Approvals): each method
 * here hands its arguments on, as loosely typed as it always took them, and answers what the service answers.
 * New code asks the services (Cbx::get(ApprovalDecisions::class), or by constructor inside src/). A store
 * replaces a service with a class of the same name under CbxCustom\ in its customization folder - so it adds a
 * kind of approval of its own, or changes one of the component's (ApprovalKinds).
 *
 * @see docs/internal/modernization/old-and-new-names.md
 * @see docs/technical/com_configbox_approvals.md
 */
class ConfigboxApprovals {

	const CBX_FACADE = true;

	/** The capability every platform maps onto its permission system (KenedoPlatform::canPlatformUser()). */
	const CAPABILITY = ApprovalTypes::CAPABILITY;

	const SCOPE_STORE = ApprovalTypes::SCOPE_STORE;
	const SCOPE_COMPANY = ApprovalTypes::SCOPE_COMPANY;

	const TYPE_SALES_PARTNER   = ApprovalTypes::SALES_PARTNER;
	const TYPE_DIRECT_CUSTOMER = ApprovalTypes::DIRECT_CUSTOMER;
	const TYPE_COMPANY_CHANGE  = ApprovalTypes::COMPANY_CHANGE;
	const TYPE_AGENT_USE       = ApprovalTypes::AGENT_USE;
	const TYPE_MACHINE_ACCESS  = ApprovalTypes::MACHINE_ACCESS;
	const TYPE_AGENT_ORDER     = ApprovalTypes::AGENT_ORDER;
	const TYPE_PRICE_RELEASE   = ApprovalTypes::PRICE_RELEASE;
	const TYPE_COMPANY_ORDER   = ApprovalTypes::COMPANY_ORDER;

	/** The parameter a link from the approvals page carries: approvals, or approvals.<kind> for a filtered page */
	const BACK_PARAM = ApprovalLinks::BACK_PARAMETER;

	// ================================================================================================
	// Who decides in this request
	// ================================================================================================

	/**
	 * Decide as this account for the rest of the request - for a process that has no signed-in user
	 * (test automation, a command run for somebody). null: the signed-in user again.
	 *
	 * @param int|string|null $platformUserId
	 */
	public static function actAs($platformUserId) {
		Cbx::get(ActingAccount::class)->actAs(($platformUserId === null) ? null : OldCallArguments::toId($platformUserId));
	}

	/** @return bool Whether this request decides for somebody named (actAs()), not for whoever is signed in */
	public static function isActingForSomebody() {
		return Cbx::get(ActingAccount::class)->isActingForSomebody();
	}

	/**
	 * @return int|string The account deciding in this request: actAs()'s, else the signed-in user (0: nobody)
	 */
	public static function getCurrentUserId() {
		return Cbx::get(ActingAccount::class)->getId();
	}

	/**
	 * Whether a decision of this request is made in the back office - the back office's screens (Account requests,
	 * a company's or an order's page, System accesses), not the storefront's Approvals page, the REST API or somebody
	 * acted for (actAs()). Its decider is then a back-office user: on Magento an admin user, with ids of its own.
	 *
	 * @return bool
	 */
	public static function decidesInBackOffice() {
		return Cbx::get(DecisionPlace::class)->isBackOffice();
	}

	/**
	 * The id a decision of this request records as its decider: the back-office user in the back office
	 * (ConfigboxBackOfficeAccounts::getCurrentUserId()), the website account anywhere else (getCurrentUserId()).
	 * Stored together with decidesInBackOffice(), which says where to look the id up (getDeciderName()).
	 *
	 * @return int
	 */
	public static function getDeciderUserId() {
		return Cbx::get(DecisionPlace::class)->getDeciderId();
	}

	/**
	 * The name of who decided: a back-office user's for a decision made in the back office, a website account's
	 * otherwise. Decisions from before 3.8.710 carry no marker (NULL) and are looked up as website accounts.
	 *
	 * @param int|string    $platformUserId
	 * @param int|bool|null $inBackOffice   The record's decided_in_back_office
	 * @return string '' for nobody or an unknown id
	 */
	public static function getDeciderName($platformUserId, $inBackOffice) {
		return Cbx::get(DeciderNames::class)->getName(OldCallArguments::toId($platformUserId), $inBackOffice);
	}

	/**
	 * Records where the decision of an approval was made (decided_in_back_office, for a store's approval of an agent's
	 * order store_approval_decided_in_back_office), right after its decider's id was written. Every decision writes it,
	 * so a request that was asked again and decided anew never keeps the earlier one's.
	 *
	 * @param string $type    TYPE_*
	 * @param int    $id      The approval's id (getRow())
	 * @param bool   $inBackOffice
	 * @param int    $orderId For TYPE_AGENT_ORDER: the order the approval made (0 for none)
	 */
	public static function recordWhereDecided($type, $id, $inBackOffice, $orderId = 0) {
		Cbx::get(DecisionPlace::class)->record(OldCallArguments::toKey($type), OldCallArguments::toWholeNumber($id), (bool) $inBackOffice, OldCallArguments::toWholeNumber($orderId));
	}

	// ================================================================================================
	// The kinds
	// ================================================================================================

	/**
	 * Every kind of approval, in the order the page shows them.
	 *
	 *   scope        store | company
	 *   label        one of them, in words
	 *   labelPlural  the page's heading for them
	 *   inUse        whether the store works with this kind now (or some still wait from before)
	 *   managers     whether a regional sales manager decides them (their own only)
	 *   decisions    the buttons: approve, decline (price_release: release the prices, or decline the
	 *                request with a message to the buyer - Commerce2QuoteService::decline())
	 *   capability   the permission that decides them: approvals (configbox.approvals), for quotes waiting
	 *                for prices price_quotes (configbox.price_quotes, ConfigboxQuotePricing)
	 *
	 * @return array[] type => definition
	 */
	public static function getTypes() {
		return Cbx::get(ApprovalKinds::class)->getAll();
	}

	/**
	 * Whether the current person holds the permission that decides a kind of the store's.
	 *
	 * @param array $definition getType()
	 * @return bool
	 */
	public static function mayDecideKind(array $definition) {
		return Cbx::get(KindDeciders::class)->mayDecide($definition);
	}

	/**
	 * @return string[] The kinds the store decides (for recipients, the setup checklist)
	 */
	public static function getStoreTypes() {
		return Cbx::get(ApprovalKinds::class)->getStoreKinds();
	}

	/**
	 * @param string $type
	 * @return array|null
	 */
	public static function getType($type) {
		return Cbx::get(ApprovalKinds::class)->get(OldCallArguments::toKey($type));
	}

	/**
	 * Job Z's access for systems (ERP, purchasing) brings a request of its own. It is a module of its
	 * own; where it is not installed the kind does not exist.
	 *
	 * @return bool
	 */
	public static function machineAccessIsInstalled() {
		return Cbx::get(ApprovalKinds::class)->hasMachineAccess();
	}

	// ================================================================================================
	// Who may decide
	// ================================================================================================

	/**
	 * Whether a person decides the store's approvals: named in Settings › Approvals
	 * (ConfigboxApprovalRecipients::isListed()), or holding the approvals permission - asked of the
	 * platform for any account, signed in to the back office or not (an approver who only uses the
	 * website). The command line is the server's operator.
	 *
	 * @param int|string|null $platformUserId NULL for the current user
	 * @return bool
	 */
	public static function mayDecideStore($platformUserId = null) {
		return Cbx::get(StoreDeciders::class)->mayDecide(($platformUserId === null) ? null : OldCallArguments::toId($platformUserId));
	}

	/** Forget what this request found out (after a permission or group change). */
	public static function flushCache() {
		Cbx::get(StoreDeciders::class)->forget();
	}

	/**
	 * Why the current person may not decide one approval - '' when they may.
	 *
	 * @param string $type
	 * @param object $row The approval as its kind keeps it (getRow())
	 * @return string
	 */
	public static function getBlocker($type, $row) {
		return Cbx::get(ApprovalBlockers::class)->getFor(OldCallArguments::toKey($type), is_object($row) ? $row : null);
	}

	// ================================================================================================
	// What waits
	// ================================================================================================

	/**
	 * Everything that waits for the current person's decision, the oldest first per kind: the store's
	 * approvals for a holder of the approvals permission (narrowed for a regional sales manager), the
	 * company's for its approvers. Nothing for anybody else.
	 *
	 * @param string $onlyType '' for every kind
	 * @return object[] getItem() objects
	 */
	public static function getPending($onlyType = '') {

		// What is no text is no kind: nothing is of it (as before)
		if (!is_string($onlyType)) {
			return array();
		}

		return Cbx::get(PendingApprovals::class)->getAll($onlyType);
	}

	/**
	 * @return int How many approvals wait for the current person
	 */
	public static function countPending() {
		return Cbx::get(PendingApprovals::class)->count();
	}

	/**
	 * The rows of one kind that wait, as the kind's own list gives them (narrowed for a regional sales
	 * manager where the kind narrows).
	 *
	 * @param string $type
	 * @return object[]
	 */
	public static function getPendingRows($type) {

		// What is no text is no kind: nothing waits of it
		if (!is_string($type)) {
			return array();
		}

		return Cbx::get(PendingApprovals::class)->getRowsOf($type);
	}

	/**
	 * One approval as every surface shows it.
	 *
	 * @param string $type
	 * @param object $row
	 * @return object type, typeLabel, id, key, title, subtitle, requestedAt, requestedBy, facts (label => text),
	 *                said (their own words), amount, mayDecide, blocker, decisions, link (where to look
	 *                closer: the quote or the request), backOfficeLink, row
	 */
	public static function getItem($type, $row) {
		return Cbx::get(ApprovalItems::class)->getFor(OldCallArguments::toKey($type), is_object($row) ? $row : null);
	}

	/**
	 * How long somebody has been waiting, in days: "today", "yesterday", "9 days ago".
	 *
	 * @param string $datetime UTC, as stored
	 * @return string
	 */
	public static function getAgo($datetime) {
		// TRUE is no time (as a text it would be the first second of 1970)
		if ($datetime === true) {
			return '';
		}

		return Cbx::get(ApprovalTexts::class)->getAgo(OldCallArguments::toText($datetime));
	}

	/**
	 * One of the store's companies that sounds like the one a person named: "Your sales partner SP-1001 in Linz.
	 * The name is alike."
	 *
	 * @param object $company   From findSimilar(): partner_code (sales partners), city
	 * @param bool   $isPartner
	 * @return string
	 */
	public static function describeSimilarCompany($company, $isPartner) {
		return Cbx::get(ApprovalTexts::class)->describeSimilarCompany(is_object($company) ? $company : new stdClass(), (bool) $isPartner);
	}

	/**
	 * @param mixed  $amount
	 * @param string $currency
	 * @return string The store's money format (symbol, the language's marks): "€ 15,000.00", "15.000,00 €"
	 */
	public static function formatAmount($amount, $currency) {
		return Cbx::get(ApprovalTexts::class)->formatAmount(is_scalar($amount) ? (float) $amount : 0.0, OldCallArguments::toText($currency));
	}

	// ================================================================================================
	// Where an approval stands
	// ================================================================================================

	/**
	 * The approval as its kind keeps it, read fresh from the database.
	 *
	 * @param string $type
	 * @param int    $id
	 * @return object|null
	 */
	public static function getRow($type, $id) {

		// What is no text is no kind: there is no approval of it
		if (!is_string($type)) {
			return null;
		}

		return Cbx::get(ApprovalRecords::class)->get($type, OldCallArguments::toWholeNumber($id));
	}

	/**
	 * Whether an approval still waits, and if not: how it ended, who decided and when.
	 *
	 * @param string      $type
	 * @param object|null $row getRow()
	 * @return object pending (bool), outcome (approved | declined | ''), decidedAt (UTC), decidedBy (a name)
	 */
	public static function getState($type, $row) {
		return Cbx::get(ApprovalStates::class)->getOf(is_string($type) ? $type : '', is_object($row) ? $row : null);
	}

	/**
	 * @param int|string $platformUserId
	 * @return string The account's name, '' for none
	 */
	public static function getUserName($platformUserId) {
		return Cbx::get(DeciderNames::class)->getAccountName(OldCallArguments::toId($platformUserId));
	}

	/**
	 * "Already decided by Nina Hofer on 13.12.2026 14:05" - in the reader's zone.
	 *
	 * @param object $state getState()
	 * @return string
	 */
	public static function describeDecided($state) {
		return Cbx::get(ApprovalTexts::class)->describeDecided(is_object($state) ? $state : new stdClass());
	}

	// ================================================================================================
	// Deciding
	// ================================================================================================

	/**
	 * Decide one approval - from whichever surface. The ONE way a decision is made.
	 *
	 * @param string $type
	 * @param int    $id
	 * @param bool   $approve
	 * @param string $note    For the person who asked (where the kind has a message)
	 * @param array  $options What the kind needs beyond yes or no:
	 *                        sales_partner   mode (existing | new), existing_partner_id, company_name, regional_sales_manager_id
	 *                        direct_customer mode (existing | new), existing_partner_id (the company), company_name, customer_group_id
	 *                        price_release   unit_prices (line id => unit net), valid_until, reason
	 *                        company_order   party_id (who decides, default the signed-in buyer), via_connection (a customer's own agent decides)
	 * @return array approved (bool), orderId, companyId, record (what the kind's service answered)
	 * @throws ConfigboxApprovalDecidedException when somebody decided first
	 * @throws KenedoValidationException when the person may not, or what was asked is not possible
	 */
	public static function decide($type, $id, $approve, $note = '', array $options = array()) {
		return Cbx::get(ApprovalDecisions::class)->decide(OldCallArguments::toKey($type), OldCallArguments::toWholeNumber($id), (bool) $approve, OldCallArguments::toText($note), $options);
	}

	/**
	 * Decide one approval for a caller that is authorised by other means - the REST API, whose token
	 * scope is checked before the action runs and which has no person to check permissions for. The same
	 * lock and the same "first decision wins" as decide(); only the person's permission check is left out.
	 *
	 * @param string $type
	 * @param int    $id
	 * @param bool   $approve
	 * @param string $note
	 * @param array  $options
	 * @return array as decide()
	 * @throws ConfigboxApprovalDecidedException when somebody decided first
	 * @throws KenedoValidationException when what was asked is not possible
	 */
	public static function decideAsAuthorisedCaller($type, $id, $approve, $note = '', array $options = array()) {
		return Cbx::get(ApprovalDecisions::class)->decideAsAuthorisedCaller(OldCallArguments::toKey($type), OldCallArguments::toWholeNumber($id), (bool) $approve, OldCallArguments::toText($note), $options);
	}

	// ================================================================================================
	// What was decided
	// ================================================================================================

	/**
	 * What the current person decided lately - and, for whoever decides all of the store's approvals,
	 * what anybody decided. A company approver sees their company's decided orders.
	 *
	 * @param int $limit
	 * @return object[] type, typeLabel, title, subtitle, outcome (approved | declined), decidedAt, decidedBy
	 */
	public static function getHistory($limit = 20) {
		return Cbx::get(ApprovalHistory::class)->getLatest(OldCallArguments::toWholeNumber($limit));
	}

	/**
	 * Where the record behind an approval can be opened by the person in this request - for "Decided
	 * lately": a quote on the pricing page (the store's people) or on the buyer's page (a company's
	 * approver); an account, a change or an access request in the back office, for whoever has it.
	 *
	 * @param string $type
	 * @param object $record getRow()
	 * @return string[] link (storefront, unrouted, '' for none), backOfficeLink (unrouted, '' for none)
	 */
	public static function getRecordLinks($type, $record) {
		return Cbx::get(RecordLinks::class)->getFor(is_string($type) ? $type : '', is_object($record) ? $record : new stdClass());
	}

	// ================================================================================================
	// "Back to approvals" on the pages opened from the approvals page
	// ================================================================================================

	/**
	 * A link from the approvals page to another page - the page then offers "Back to approvals".
	 *
	 * @param string $link The page's link before routing
	 * @param string $kind The kind the approvals page is narrowed to ('' for all)
	 * @return string Before routing
	 */
	public static function linkFromPage($link, $kind = '') {
		return Cbx::get(ApprovalLinks::class)->getLinkFromPage(OldCallArguments::toText($link), OldCallArguments::toText($kind));
	}

	/**
	 * Where "Back" leads on a page opened from the approvals page. The parameter names a page of this
	 * component, never an address - nothing a link from outside could set leads anywhere else. It is
	 * remembered for the page while the page brings itself up to date (a form sent without a page load,
	 * a POST), and forgotten when the page is opened afresh without it.
	 *
	 * @param string $pageKey What the page is, e.g. quote_12
	 * @return string The routed address of the approvals page, '' when the page was not opened from it
	 */
	public static function getBackUrl($pageKey) {
		return Cbx::get(BackToApprovals::class)->getUrl(OldCallArguments::toText($pageKey));
	}

	// ================================================================================================
	// Links
	// ================================================================================================

	/**
	 * @return string The storefront page's link, before routing
	 */
	public static function getPageLink() {
		return Cbx::get(ApprovalLinks::class)->getPageLink();
	}

	/**
	 * @param string $link A back-office link before routing
	 * @return string Its absolute address, from the storefront or the back office alike; '' where the
	 *                platform's back-office address is not known
	 */
	public static function getBackOfficeUrl($link) {
		return Cbx::get(ApprovalLinks::class)->getBackOfficeUrl(OldCallArguments::toText($link));
	}

}

/**
 * Somebody decided first. Carries who and when, for "already decided by X at T".
 */
class ConfigboxApprovalDecidedException extends KenedoValidationException {

	/** @var object ConfigboxApprovals::getState() */
	public $state;

	public function __construct($state) {
		$this->state = $state;
		parent::__construct(Cbx::get(ApprovalTexts::class)->describeDecided(is_object($state) ? $state : new stdClass()));
	}

}
