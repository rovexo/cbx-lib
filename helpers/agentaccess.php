<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Agents\Access\AccessCascade;
use Rovexo\CbxCore\Agents\Access\AccessExplanations;
use Rovexo\CbxCore\Agents\Access\AccessModes;
use Rovexo\CbxCore\Agents\Access\AccessRequestQueue;
use Rovexo\CbxCore\Agents\Access\AccessRequestRecords;
use Rovexo\CbxCore\Agents\Access\AccessRequests;
use Rovexo\CbxCore\Agents\Access\AccountContexts;
use Rovexo\CbxCore\Agents\Access\AccountUseChanges;
use Rovexo\CbxCore\Agents\Access\AccountUses;
use Rovexo\CbxCore\Agents\Access\AgentAccessMemory;
use Rovexo\CbxCore\Agents\Access\AgentActivity;
use Rovexo\CbxCore\Agents\Access\AgentGate;
use Rovexo\CbxCore\Agents\Access\AgentPages;
use Rovexo\CbxCore\Agents\Access\CompanyDenials;
use Rovexo\CbxCore\Agents\Access\CustomerKinds;
use Rovexo\CbxCore\Agents\Access\GroupOverrides;
use Rovexo\CbxCore\Agents\Access\OverrideCounts;
use Rovexo\CbxCore\Agents\Access\RequestDeciders;
use Rovexo\CbxCore\Agents\Access\StoreAgentSettings;
use Rovexo\CbxCore\Agents\Connections\ActingAgent;
use Rovexo\CbxCore\Agents\Connections\AgentConnections;
use Rovexo\CbxCore\Agents\Connections\AgentStamps;
use Rovexo\CbxCore\Agents\Connections\ConnectionLimits;
use Rovexo\CbxCore\Agents\Connections\ConnectionNames;
use Rovexo\CbxCore\Agents\Connections\CustomerConnections;
use Rovexo\CbxCore\Agents\Connections\DocumentAuthors;
use Rovexo\CbxCore\Agents\Connections\MonthlyOrderTotals;
use Rovexo\CbxCore\Agents\Orders\StoreApprovalProjection;
use Rovexo\CbxCore\Agents\Orders\StoreApprovalQueue;
use Rovexo\CbxCore\Agents\Orders\StoreApprovals;
use Rovexo\CbxCore\Agents\Orders\StoreApprovalSettings;
use Rovexo\CbxCore\Cbx;

/**
 * ConfigboxAgentAccess — who may use an AI agent in this store, and what happens to an agent's order.
 * ===================================================================================================
 *
 * "Agent" here is anything that acts in the store for a signed-in customer through the storefront
 * MCP endpoint: an AI assistant a person connected (OAuth), a machine client, a token the store
 * minted for a customer - and a PunchOut account, which is bound to a customer the same way.
 *
 * ONE GATE: mayUseAgents($cbUserId). It is asked
 *   - on the consent card (ConfigboxControllerOauth::renderConsent(), consent()),
 *   - when a token is issued or renewed (ConfigboxOauthHelper::issueTokens(), redeemRefresh()),
 *   - on every MCP call of a customer-bound token (ConfigboxControllerApiv1::handleMcp()),
 *   - when a PunchOut session starts (ConfigboxPunchoutHelper).
 * and it follows ONE CASCADE (resolve()), the least specific level first - the most specific level
 * that says something decides:
 *   the store's switch     `agent_enabled` (Settings, Customers' AI Assistants) - off closes the door,
 *                          whatever comes below
 *   the store, per kind    `agent_access_personal`, `agent_access_company`, `agent_access_partners`
 *                          (getKind(): personal account, member of a company account, sales partner)
 *   the customer group     `#__cbx_groups.agent_access`
 *   the company / partner  `#__cbx_company.agent_access` (the company account or the sales partner)
 *   the person             `#__cbx_users.agent_use`
 *   the person's company   `#__cbx_party_relationship.agents_allowed` (where it exists) - can only say no
 * Every level below the store says inherit (as the level above) | everyone (always allowed) |
 * on_request | none (not allowed). On request means: not until the request is approved - and approving
 * sets the person's own level to everyone. A level can lift what the levels above it say: a company
 * set to Always allowed lets its people use agents where the store says Not allowed for company
 * accounts. ConfigboxInheritedValues shows the cascade on every one of these fields.
 *
 * WHO DECIDES A REQUEST (`agent_request_approver`): store staff (mailed at `agent_notify_emails`), or
 * the regional sales manager of the account's company - who then sees the request in their Account
 * requests and decides it there (ConfigboxCommerce2ManagerScope switch `requests`). A company without
 * a manager, or a manager without an e-mail address, falls back to the staff.
 *
 * SEVERAL AGENTS PER ACCOUNT. Every connection (ConfigboxApiTokenHelper::getConnectionKey(): an
 * application x a customer, or a key the store made) has a row in `#__cbx_agent_connection` with a
 * NAME - the application's own name, with a number where the same name is there already ("Claude 2"),
 * or the name the store gave a key. The customer renames it on the AI agents page. The row's id is how
 * the agent activity list is narrowed to one agent (`agents[]=<id>`).
 *
 * After the cascade, the person's buying company can only say no on top of a yes (state
 * `company_denied`, isDeniedByCompany()). A denied member's connections stay, and are turned away on each call
 * while the denial lasts - like every other withdrawal below.
 *
 * WITHDRAWING THE PERMISSION DOES NOT END THE CONNECTION. The tokens stay as they are; each call is
 * refused while the gate says no, and works again the moment it says yes. That is deliberate: a store
 * that switches to "on request", or staff who take the permission from one account and give it back
 * a day later, should not leave every customer to connect their assistant from scratch.
 *
 * A REQUEST (`#__cbx_agent_request`) is a person asking for the permission while their cascade says
 * "on request". Staff decide on the Account requests screen; approving sets the account's own level
 * to Always allowed.
 *
 * THE STORE'S APPROVAL OF AGENT ORDERS (`agent_order_approval` = hold) reuses the parked quote of
 * ConfigboxCommerce2Mandate: an agent's order stays a quote with `store_approval_status = 'pending'`
 * until staff approve it (which converts it) or decline it. Nothing is reserved, numbered or paid
 * before that - there is no order yet. The customer's own limits come first, the store second.
 *
 * LIMITS A CUSTOMER SETS (`#__cbx_agent_connection`, per connection = client x customer): the largest
 * single order and the total per calendar month, both optional. Above them the order is parked for
 * the person's own approval, as the consent card's ceiling always did.
 *
 * @see docs/technical/com_configbox_agent_access_and_order_approval.md
 *
 * THE CODE IS IN src/Agents/. This class has the names from before the namespaces and passes each call on:
 *   Access       the cascade and the gate (AccessCascade, AgentGate), what the store has set (StoreAgentSettings),
 *                the levels (GroupOverrides, AccountUses, CompanyDenials, AccountContexts), requests
 *                (AccessRequests, AccessRequestRecords, AccessRequestQueue, RequestDeciders), the texts
 *                (AccessExplanations), the agent activity (AgentActivity)
 *   Connections  an account's agents (AgentConnections, ConnectionNames, ConnectionLimits, CustomerConnections), the
 *                agent of the request and its stamp (ActingAgent, AgentStamps, MonthlyOrderTotals, DocumentAuthors)
 *   Orders       the store's approval of an agent's order (StoreApprovals, StoreApprovalQueue,
 *                StoreApprovalSettings, StoreApprovalProjection)
 * A store replaces one of them with a class of the same path under CbxCustom\ in its customization folder
 * (docs/customization/com_configbox_service_classes.md). The e-mails are ConfigboxAgentAccessMail
 * (helpers/agentaccessmail.php).
 */
class ConfigboxAgentAccess {

	const CBX_FACADE = true;

	const MODE_EVERYONE   = AccessModes::EVERYONE;
	const MODE_ON_REQUEST = AccessModes::ON_REQUEST;
	const MODE_NONE       = AccessModes::NONE;

	/** What a level below the store says when it says nothing of its own. */
	const INHERIT = AccessModes::INHERIT;

	const KIND_PERSONAL = CustomerKinds::PERSONAL;
	const KIND_COMPANY  = CustomerKinds::COMPANY;
	const KIND_PARTNER  = CustomerKinds::PARTNER;

	const LEVEL_STORE   = AccessCascade::LEVEL_STORE;
	const LEVEL_GROUP   = AccessCascade::LEVEL_GROUP;
	const LEVEL_COMPANY = AccessCascade::LEVEL_COMPANY;
	const LEVEL_PARTNER = AccessCascade::LEVEL_PARTNER;
	const LEVEL_PERSON  = AccessCascade::LEVEL_PERSON;

	const APPROVER_STAFF   = StoreAgentSettings::APPROVER_STAFF;
	const APPROVER_MANAGER = StoreAgentSettings::APPROVER_MANAGER;

	const NAME_MAX_LENGTH = AgentConnections::NAME_MAX_LENGTH;

	const USE_DEFAULT    = AccountUses::USE_DEFAULT;
	const USE_ENABLED    = AccountUses::USE_ENABLED;
	const USE_ON_REQUEST = AccountUses::USE_ON_REQUEST;
	const USE_BLOCKED    = AccountUses::USE_BLOCKED;

	const REQUEST_TYPE = AccessRequestQueue::REQUEST_TYPE;

	const REQUEST_PENDING  = AccessRequests::PENDING;
	const REQUEST_APPROVED = AccessRequests::APPROVED;
	const REQUEST_REJECTED = AccessRequests::REJECTED;

	const ORDERS_AUTO = StoreApprovalSettings::AUTO;
	const ORDERS_HOLD = StoreApprovalSettings::HOLD;

	const STORE_PENDING  = StoreApprovals::PENDING;
	const STORE_APPROVED = StoreApprovals::APPROVED;
	const STORE_DECLINED = StoreApprovals::DECLINED;

	/**
	 * @return string[] mode => label
	 * @see AccessModes::getLabels()
	 */
	public static function getModes() {
		return Cbx::get(AccessModes::class)->getLabels();
	}

	/**
	 * @return string[] What a level below the store can say => label
	 * @see AccessModes::getOverrideChoices()
	 */
	public static function getOverrideChoices() {
		return Cbx::get(AccessModes::class)->getOverrideChoices();
	}

	/**
	 * @param string|null $value
	 * @return string INHERIT or a mode
	 * @see AccessModes::normalise()
	 */
	public static function normaliseOverride($value) {
		return Cbx::get(AccessModes::class)->normalise((string) $value);
	}

	/**
	 * @return string[] kind of account => label
	 * @see CustomerKinds::getLabels()
	 */
	public static function getKinds() {
		return Cbx::get(CustomerKinds::class)->getLabels();
	}

	/**
	 * @param string $kind
	 * @return string The Commerce setting that holds the store's mode for the kind
	 * @see CustomerKinds::getSettingKey()
	 */
	public static function getModeSettingKey($kind) {
		return Cbx::get(CustomerKinds::class)->getSettingKey(is_string($kind) ? $kind : '');
	}

	/**
	 * @param string $kind
	 * @return string The store's mode for the kind of account
	 * @see StoreAgentSettings::getModeFor()
	 */
	public static function getModeFor($kind) {
		return Cbx::get(StoreAgentSettings::class)->getModeFor(is_string($kind) ? $kind : '');
	}

	/**
	 * @param int $cbUserId
	 * @return string personal | company | partner
	 * @see AccountContexts::getKind()
	 */
	public static function getKind($cbUserId) {
		return Cbx::get(AccountContexts::class)->getKind((int) $cbUserId);
	}

	/**
	 * @param int $groupId
	 * @return string INHERIT or a mode
	 * @see GroupOverrides::get()
	 */
	public static function getGroupOverride($groupId) {
		return Cbx::get(GroupOverrides::class)->get((int) $groupId);
	}

	/**
	 * The cascade of an account.
	 *
	 * @param int $cbUserId
	 * @return array kind, steps, mode, level, memberDenied, allowed
	 * @see AccessCascade::resolve()
	 */
	public static function resolve($cbUserId) {
		return Cbx::get(AccessCascade::class)->resolve((int) $cbUserId);
	}

	/**
	 * The cascade of an account as it would be with another value on the person's own level.
	 *
	 * @param int    $cbUserId
	 * @param string $personUse
	 * @return array
	 * @see AccessCascade::resolveForUse()
	 */
	public static function resolveChainForUser($cbUserId, $personUse) {
		return Cbx::get(AccessCascade::class)->resolveForUse((int) $cbUserId, (string) $personUse);
	}

	/**
	 * The cascade for levels that are given.
	 *
	 * @param string      $kind
	 * @param int         $groupId   0 leaves the level out
	 * @param object|null $company   The company's or sales partner's record; null leaves the level out
	 * @param string|null $personUse null leaves the level out
	 * @param int         $cbUserId  The account, to ask its company about it
	 * @return array kind, steps (level, label, value, valueText, decides), mode, level, memberDenied, allowed
	 * @see AccessCascade::resolveChain()
	 */
	public static function resolveChain($kind, $groupId, $company, $personUse = null, $cbUserId = 0) {
		// As before: anything that counts as a company gives the level (one that says nothing, when it is no record)
		$company = is_object($company) ? $company : ($company ? new stdClass() : null);

		// As before: a group that is given and is no number ('abc', 0.5) is a level of a group that is not there
		$groupId = $groupId ? ((int) $groupId ?: -1) : 0;

		// A kind that is a list is refused by PHP, as before; any other that is no kind is a personal account
		$kind = (is_scalar($kind) || $kind === null) ? (string) $kind : $kind;

		return Cbx::get(AccessCascade::class)->resolveChain($kind, $groupId, $company, ($personUse === null) ? null : (string) $personUse, (int) $cbUserId);
	}

	/**
	 * @param int $cbUserId
	 * @return bool Whether the person's own company does not let them use AI agents
	 * @see CompanyDenials::isDenied()
	 */
	public static function isDeniedByCompany($cbUserId) {
		return Cbx::get(CompanyDenials::class)->isDenied((int) $cbUserId);
	}

	/**
	 * @param int $cbUserId 0 for somebody without an account yet
	 * @return string What the company's switch for a member comes to, given what the store says
	 * @see AccessExplanations::getMemberSettingHint()
	 */
	public static function getMemberSettingHint($cbUserId) {
		return Cbx::get(AccessExplanations::class)->getMemberSettingHint((int) $cbUserId);
	}

	/**
	 * @return string The store's mode for personal accounts
	 * @see StoreAgentSettings::getMode()
	 */
	public static function getMode() {
		return Cbx::get(StoreAgentSettings::class)->getMode();
	}

	/**
	 * @param array $resolved resolve()
	 * @return string What the cascade comes to, for the staff
	 * @see AccessExplanations::getOutcomeText()
	 */
	public static function getOutcomeText(array $resolved) {
		return Cbx::get(AccessExplanations::class)->getOutcomeText($resolved);
	}

	/**
	 * @param int $cbUserId
	 * @return string Which level decided, for the person
	 * @see AccessExplanations::getReason()
	 */
	public static function getReason($cbUserId) {
		return Cbx::get(AccessExplanations::class)->getReason((int) $cbUserId);
	}

	/**
	 * @return bool Whether requests can come in
	 * @see OverrideCounts::anyOnRequest()
	 */
	public static function anyOnRequest() {
		return Cbx::get(OverrideCounts::class)->anyOnRequest();
	}

	/**
	 * @param string $kind
	 * @return int[] group, company, person
	 * @see OverrideCounts::count()
	 */
	public static function countOverrides($kind) {
		return Cbx::get(OverrideCounts::class)->count(is_string($kind) ? $kind : '');
	}

	/**
	 * @return string[] who decides requests => label
	 * @see StoreAgentSettings::getApprovers()
	 */
	public static function getApprovers() {
		return Cbx::get(StoreAgentSettings::class)->getApprovers();
	}

	/**
	 * @return string staff | manager
	 * @see StoreAgentSettings::getApprover()
	 */
	public static function getApprover() {
		return Cbx::get(StoreAgentSettings::class)->getApprover();
	}

	/**
	 * @param int $cbUserId
	 * @return object|null The regional sales manager who decides the account's request (id, display_name, email, platform_user_id)
	 * @see RequestDeciders::getManagerOf()
	 */
	public static function getRequestManager($cbUserId) {
		return Cbx::get(RequestDeciders::class)->getManagerOf((int) $cbUserId);
	}

	/**
	 * @param int $cbUserId
	 * @return string[] Who is told about the account's request
	 * @see RequestDeciders::getNotifyAddressesOf()
	 */
	public static function getRequestNotifyAddresses($cbUserId) {
		return Cbx::get(RequestDeciders::class)->getNotifyAddressesOf((int) $cbUserId);
	}

	/**
	 * @param object|null $request getRequest()
	 * @return bool Whether the back-office user of the request may decide it
	 * @see RequestDeciders::mayDecide()
	 */
	public static function mayDecideRequest($request) {
		return Cbx::get(RequestDeciders::class)->mayDecide(is_object($request) ? $request : null);
	}

	/**
	 * @return bool Whether the store lets customers connect an agent at all
	 * @see StoreAgentSettings::isSwitchedOn()
	 */
	public static function isSwitchedOn() {
		return Cbx::get(StoreAgentSettings::class)->isSwitchedOn();
	}

	/**
	 * @return string[] how agent orders are treated => label
	 * @see StoreApprovalSettings::getModes()
	 */
	public static function getOrderApprovalModes() {
		return Cbx::get(StoreApprovalSettings::class)->getModes();
	}

	/**
	 * @return bool Whether an agent's order waits for the store's approval
	 * @see StoreApprovalSettings::holdsAgentOrders()
	 */
	public static function holdsAgentOrders() {
		return Cbx::get(StoreApprovalSettings::class)->holdsAgentOrders();
	}

	/**
	 * @return string[] Who at the store is told about a request and about an agent's order that waits
	 * @see RequestDeciders::getStoreAddresses()
	 */
	public static function getNotifyAddresses() {
		return Cbx::get(RequestDeciders::class)->getStoreAddresses();
	}

	/**
	 * @return string[] What an account can be set to => label
	 * @see AccountUses::getChoices()
	 */
	public static function getUseChoices() {
		return Cbx::get(AccountUses::class)->getChoices();
	}

	/**
	 * @param int $cbUserId
	 * @return string INHERIT or a mode
	 * @see AccountUses::get()
	 */
	public static function getAccountUse($cbUserId) {
		return Cbx::get(AccountUses::class)->get((int) $cbUserId);
	}

	/**
	 * @param int    $cbUserId
	 * @param string $use
	 * @see AccountUseChanges::set()
	 */
	public static function setAccountUse($cbUserId, $use) {
		Cbx::get(AccountUseChanges::class)->set((int) $cbUserId, (string) $use);
	}

	/**
	 * Notes in the agent activity that the gate opened or closed, after a level was stored elsewhere.
	 *
	 * @param int  $cbUserId
	 * @param bool $before mayUseAgents() before the change
	 * @see AccountUseChanges::noteChange()
	 */
	public static function noteUseChange($cbUserId, $before) {
		Cbx::get(AccountUseChanges::class)->noteChange((int) $cbUserId, (bool) $before);
	}

	/**
	 * One line in the agent activity for something that is not a tool call. Never throws.
	 *
	 * @param string $event
	 * @param int    $tokenId 0 when it is about the account
	 * @param int    $cbUserId
	 * @param array  $params
	 * @see AgentActivity::logEvent()
	 */
	public static function logEvent($event, $tokenId, $cbUserId, array $params = array()) {
		Cbx::get(AgentActivity::class)->logEvent((string) $event, (int) $tokenId, (int) $cbUserId, $params);
	}

	/**
	 * Forget what was read - after an account's field, a group, a company or a setting changed elsewhere.
	 *
	 * @see AgentAccessMemory::forget()
	 */
	public static function flushCache() {
		Cbx::get(AgentAccessMemory::class)->forget();
	}

	/**
	 * THE GATE. Whether an agent may act for this account right now.
	 *
	 * @param int $cbUserId
	 * @return bool
	 * @see AgentGate::mayUseAgents()
	 */
	public static function mayUseAgents($cbUserId) {
		return Cbx::get(AgentGate::class)->mayUseAgents((int) $cbUserId);
	}

	/**
	 * @param int $cbUserId
	 * @return string off | enabled | blocked | not_allowed | company_denied | pending | rejected | request
	 * @see AgentGate::getState()
	 */
	public static function getState($cbUserId) {
		return Cbx::get(AgentGate::class)->getState((int) $cbUserId);
	}

	/**
	 * @param int $cbUserId
	 * @return string What an agent is told when the gate is closed (English); '' when it is open
	 * @see AgentGate::getRefusal()
	 */
	public static function getRefusal($cbUserId) {
		return Cbx::get(AgentGate::class)->getRefusal((int) $cbUserId);
	}

	/**
	 * @return string The AI agents page for the person of the request, before routing
	 * @see AgentPages::getLink()
	 */
	public static function getPageLink() {
		return Cbx::get(AgentPages::class)->getLink();
	}

	/**
	 * @return string The page of its own, before routing
	 * @see AgentPages::getStandaloneLink()
	 */
	public static function getStandaloneLink() {
		return Cbx::get(AgentPages::class)->getStandaloneLink();
	}

	/**
	 * @return string The page's full storefront address
	 * @see AgentPages::getUrl()
	 */
	public static function getPageUrl() {
		return Cbx::get(AgentPages::class)->getUrl();
	}

	/**
	 * @return string The address an agent connects to
	 * @see AgentPages::getMcpUrl()
	 */
	public static function getMcpUrl() {
		return Cbx::get(AgentPages::class)->getMcpUrl();
	}

	/**
	 * @return string[] what the agent is wanted for => label
	 * @see AccessRequests::getIntents()
	 */
	public static function getIntents() {
		return Cbx::get(AccessRequests::class)->getIntents();
	}

	/**
	 * The account asks for the permission, or changes the request that waits.
	 *
	 * @param int   $cbUserId
	 * @param array $fields purpose, intent, company_name, software
	 * @return object|null The request
	 * @throws KenedoValidationException
	 * @see AccessRequests::file()
	 */
	public static function fileRequest($cbUserId, array $fields) {
		return Cbx::get(AccessRequests::class)->file((int) $cbUserId, $fields);
	}

	/**
	 * @param int $requestId
	 * @return object|null
	 * @see AccessRequestRecords::get()
	 */
	public static function getRequest($requestId) {
		return Cbx::get(AccessRequestRecords::class)->get((int) $requestId);
	}

	/**
	 * @param int $cbUserId
	 * @return object|null The request the account sent last
	 * @see AccessRequestRecords::getLatestOf()
	 */
	public static function getLatestRequest($cbUserId) {
		return Cbx::get(AccessRequestRecords::class)->getLatestOf((int) $cbUserId);
	}

	/**
	 * @return object[] The waiting requests as rows of the Account requests screen
	 * @see AccessRequestQueue::getRows()
	 */
	public static function getQueueRows() {
		return Cbx::get(AccessRequestQueue::class)->getRows();
	}

	/**
	 * @return bool Whether the Account requests screen has a place for these requests
	 * @see AccessRequestQueue::exists()
	 */
	public static function hasQueue() {
		return Cbx::get(AccessRequestQueue::class)->exists();
	}

	/**
	 * @return bool Whether regional sales managers decide requests
	 * @see StoreAgentSettings::managersDecide()
	 */
	public static function managersDecide() {
		return Cbx::get(StoreAgentSettings::class)->managersDecide();
	}

	/**
	 * @return object[] The waiting requests the back-office user of the request may see, oldest first
	 * @see AccessRequestQueue::getPending()
	 */
	public static function getPendingRequests() {
		return Cbx::get(AccessRequestQueue::class)->getPending();
	}

	/**
	 * @return int
	 * @see AccessRequestQueue::count()
	 */
	public static function countPendingRequests() {
		return Cbx::get(AccessRequestQueue::class)->count();
	}

	/**
	 * Decides a request that waits; approving sets the account's own level to Always allowed.
	 *
	 * @param int    $requestId
	 * @param bool   $approve
	 * @param string $note
	 * @param int    $byUserId The back-office user
	 * @return object|null The request after the decision
	 * @throws KenedoValidationException When it does not wait any more
	 * @see AccessRequests::decide()
	 */
	public static function decideRequest($requestId, $approve, $note = '', $byUserId = 0) {
		return Cbx::get(AccessRequests::class)->decide((int) $requestId, (bool) $approve, (string) $note, (int) $byUserId);
	}

	/**
	 * The transport's handover: which connection acts in this request. null = nobody's agent.
	 *
	 * @param object|null $token A token row from ConfigboxApiTokenHelper::verify()
	 * @see ActingAgent::set()
	 */
	public static function setActingAgent($token) {
		Cbx::get(ActingAgent::class)->set(is_object($token) ? $token : null);
	}

	/**
	 * @return array|null tokenId, clientId, label, connectionKey, cbUserId
	 * @see ActingAgent::get()
	 */
	public static function getActingAgent() {
		return Cbx::get(ActingAgent::class)->get();
	}

	/**
	 * Write the acting agent on a quote or an order: who raised it.
	 *
	 * @param string $table #__cbx_quote | #__cbx_order
	 * @param int    $id
	 * @param bool   $accepting For a quote: the agent asks to turn it into an order
	 * @see AgentStamps::stamp()
	 */
	public static function stamp($table, $id, $accepting = false) {
		Cbx::get(AgentStamps::class)->stamp(is_string($table) ? $table : '', (int) $id, (bool) $accepting);
	}

	/**
	 * @param object $document A quote or order row
	 * @return string The agent that raised it, as people read it; '' when a person did
	 * @see DocumentAuthors::getAgentLabel()
	 */
	public static function getAgentLabel($document) {
		if (!is_object($document)) {
			return '';
		}

		return Cbx::get(DocumentAuthors::class)->getAgentLabel($document);
	}

	/**
	 * Who made a quote or an order, as the person looking at it reads it ("You, via Claude").
	 *
	 * @param object      $document
	 * @param int         $viewerPartyId
	 * @param string|null $authorName The author's name when the caller has it
	 * @return string Plain text - escape it
	 * @see DocumentAuthors::getAuthorLine()
	 */
	public static function getAuthorLine($document, $viewerPartyId, $authorName = null) {
		return Cbx::get(DocumentAuthors::class)->getAuthorLine(is_object($document) ? $document : new stdClass(), (int) $viewerPartyId, ($authorName === null) ? null : (string) $authorName);
	}

	/**
	 * The connection a token belongs to, made with its default name when it is not there yet.
	 *
	 * @param object $token id, name, client_id, cb_user_id
	 * @return object|null id, connection_key, cb_user_id, name, order_limit_net, order_limit_month_net; null for a token bound to nobody
	 * @see AgentConnections::ensure()
	 */
	public static function ensureConnection($token) {
		return Cbx::get(AgentConnections::class)->ensure(is_object($token) ? $token : null);
	}

	/**
	 * @param object $token
	 * @return string What the customer calls the connection; '' for a token bound to nobody
	 * @see AgentConnections::getName()
	 */
	public static function getConnectionName($token) {
		return Cbx::get(AgentConnections::class)->getName(is_object($token) ? $token : null);
	}

	/**
	 * @param string[] $keys
	 * @return string[] key => name (only those that have one)
	 * @see AgentConnections::getNames()
	 */
	public static function getConnectionNames(array $keys) {
		return Cbx::get(AgentConnections::class)->getNames(array_map('strval', $keys));
	}

	/**
	 * @param int[] $ids
	 * @param int   $cbUserId 0 = anybody's (the back office)
	 * @return string[] id => connection key
	 * @see AgentConnections::getKeysOfIds()
	 */
	public static function getConnectionKeysForIds(array $ids, $cbUserId = 0) {
		return Cbx::get(AgentConnections::class)->getKeysOfIds(array_map('intval', $ids), (int) $cbUserId);
	}

	/**
	 * The customer renames one of THEIR agents.
	 *
	 * @param int    $tokenId
	 * @param int    $cbUserId
	 * @param string $name
	 * @return bool Whether a connection of theirs was renamed
	 * @throws KenedoValidationException An empty name, one that is too long, or one another of their agents has
	 * @see ConnectionNames::rename()
	 */
	public static function renameConnection($tokenId, $cbUserId, $name) {
		return Cbx::get(ConnectionNames::class)->rename((int) $tokenId, (int) $cbUserId, (string) $name);
	}

	/**
	 * @param string $name
	 * @return string Without markup, control characters and runs of spaces
	 * @see ConnectionNames::clean()
	 */
	public static function cleanName($name) {
		return Cbx::get(ConnectionNames::class)->clean((string) $name);
	}

	/**
	 * Forget a connection's row as read in this request - after it changed.
	 *
	 * @param string $connectionKey
	 * @see AgentConnections::forgetOne()
	 */
	public static function forgetConnection($connectionKey) {
		Cbx::get(AgentConnections::class)->forgetOne((string) $connectionKey);
	}

	/**
	 * @param string $connectionKey
	 * @return array perOrder (float|null), perMonth (float|null), exists (bool)
	 * @see ConnectionLimits::getOf()
	 */
	public static function getConnectionLimits($connectionKey) {
		return Cbx::get(ConnectionLimits::class)->getOf((string) $connectionKey);
	}

	/**
	 * @param object $token A token row from verify()
	 * @return array perOrder (float|null), perMonth (float|null)
	 * @see ConnectionLimits::getEffective()
	 */
	public static function getEffectiveLimits($token) {
		return Cbx::get(ConnectionLimits::class)->getEffective(is_object($token) ? $token : new stdClass());
	}

	/**
	 * The customer sets the limits of one of THEIR connections. Both empty = no limit.
	 *
	 * @param int   $tokenId
	 * @param int   $cbUserId
	 * @param mixed $perOrder
	 * @param mixed $perMonth
	 * @return bool Whether a connection of theirs was changed
	 * @see ConnectionLimits::save()
	 */
	public static function saveConnectionLimits($tokenId, $cbUserId, $perOrder, $perMonth) {
		// What is typed into the form: empty, 0, a negative number and what is no number are no limit; a comma is a decimal point
		$perOrder = ConfigboxCommerce2Mandate::normaliseLimit($perOrder);
		$perMonth = ConfigboxCommerce2Mandate::normaliseLimit($perMonth);

		return Cbx::get(ConnectionLimits::class)->save((int) $tokenId, (int) $cbUserId, $perOrder, $perMonth);
	}

	/**
	 * @param int $cbUserId
	 * @return object[] The customer's connections with their names, limits and what they may do
	 * @see CustomerConnections::getOf()
	 */
	public static function getConnections($cbUserId) {
		return Cbx::get(CustomerConnections::class)->getOf((int) $cbUserId);
	}

	/**
	 * @param int $partyId The person the acting connection acts for
	 * @return float What it has ordered this calendar month (net)
	 * @see MonthlyOrderTotals::getOrderedThisMonth()
	 */
	public static function getOrderedThisMonth($partyId) {
		return Cbx::get(MonthlyOrderTotals::class)->getOrderedThisMonth((int) $partyId);
	}

	/**
	 * Park an agent's order for the store: the quote stays a quote and waits.
	 *
	 * @param int $quoteId
	 * @param int $requesterPartyId
	 * @return array reason, limit, text
	 * @see StoreApprovals::request()
	 */
	public static function requestStoreApproval($quoteId, $requesterPartyId) {
		return Cbx::get(StoreApprovals::class)->request((int) $quoteId, (int) $requesterPartyId);
	}

	/**
	 * The store approves or declines an agent's order.
	 *
	 * @param int    $quoteId
	 * @param bool   $approve
	 * @param string $note
	 * @param int    $byUserId
	 * @return int The order's id when approved and ordered; 0 otherwise
	 * @throws KenedoValidationException
	 * @see StoreApprovals::decide()
	 */
	public static function decideStoreApproval($quoteId, $approve, $note = '', $byUserId = 0) {
		return Cbx::get(StoreApprovals::class)->decide((int) $quoteId, (bool) $approve, (string) $note, (int) $byUserId);
	}

	/**
	 * @param int $requesterId
	 * @return bool Whether an approved agent order goes to its customer's checkout instead of becoming the order at once
	 * @see StoreApprovals::requesterChecksOut()
	 */
	public static function requesterChecksOut($requesterId) {
		return Cbx::get(StoreApprovals::class)->requesterChecksOut((int) $requesterId);
	}

	/**
	 * @return object[] The agent orders waiting for the store, oldest first
	 * @see StoreApprovalQueue::getPending()
	 */
	public static function getPendingStoreApprovals() {
		return Cbx::get(StoreApprovalQueue::class)->getPending();
	}

	/**
	 * @return int
	 * @see StoreApprovalQueue::count()
	 */
	public static function countPendingStoreApprovals() {
		return Cbx::get(StoreApprovalQueue::class)->count();
	}

	/**
	 * @return string The back office's queue of agent orders, before routing
	 * @see StoreApprovalQueue::getLink()
	 */
	public static function getOrderQueueLink() {
		return Cbx::get(StoreApprovalQueue::class)->getLink();
	}

	/**
	 * @param object $document A quote or order row
	 * @return array|null null when the store never had to approve it
	 * @see StoreApprovalProjection::project()
	 */
	public static function projectStoreApproval($document) {
		if (!is_object($document)) {
			return null;
		}

		return Cbx::get(StoreApprovalProjection::class)->project($document);
	}
}
