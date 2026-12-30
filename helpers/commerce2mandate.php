<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\BuyingCompanies\MachineAccessEnd;
use Rovexo\CbxCore\Customer\BuyingCompanies\MemberHandover;
use Rovexo\CbxCore\Customer\BuyingCompanies\MemberMandates;
use Rovexo\CbxCore\Customer\BuyingCompanies\MemberRemoval;
use Rovexo\CbxCore\Customer\BuyingCompanies\MemberRoles;
use Rovexo\CbxCore\Customer\BuyingCompanies\Memberships;
use Rovexo\CbxCore\Customer\BuyingCompanies\MemberSuspensions;
use Rovexo\CbxCore\Customer\BuyingCompanies\NewBuyingCompanies;
use Rovexo\CbxCore\Customer\BuyingCompanies\SuspendedAccounts;
use Rovexo\CbxCore\Customer\Mandates\ConnectionCeilings;
use Rovexo\CbxCore\Customer\Mandates\MandateExcess;
use Rovexo\CbxCore\Customer\Mandates\Mandates;
use Rovexo\CbxCore\Customer\Mandates\OrderLimitAmounts;
use Rovexo\CbxCore\Sales\Approvals\Company\ApprovalMails;
use Rovexo\CbxCore\Sales\Approvals\Company\ApprovalProjection;
use Rovexo\CbxCore\Sales\Approvals\Company\ApprovalRequesters;
use Rovexo\CbxCore\Sales\Approvals\Company\DecisionRights;
use Rovexo\CbxCore\Sales\Approvals\Company\OrderApprovals;
use Rovexo\CbxCore\Sales\Approvals\Company\OrderDecisions;
use Rovexo\CbxCore\Sales\Approvals\Company\PendingOrderApprovals;

/**
 * ConfigboxCommerce2Mandate — who may commit how much, and what happens above that.
 * =================================================================================
 *
 * A binding act (accepting a quote, placing an order) is checked against the MANDATE of whoever
 * does it. A mandate has up to three ceilings, and the lowest one that is set applies:
 *
 *   the connection's     `#__cbx_api_tokens.order_limit_net` - what the customer allowed
 *                        this assistant per order when they connected it (or the store, for a
 *                        token it minted). Only there when an assistant acts.
 *   the person's         `#__cbx_party_relationship.order_limit_net` - what a buying company
 *                        allows this member per order.
 *   the person's month   `#__cbx_party_relationship.order_limit_month_net` - what the member may
 *                        order per calendar month, orders already placed counted in.
 *   the connection's     `#__cbx_agent_connection.order_limit_net` / `order_limit_month_net` - what
 *   own limits           the customer set for this assistant afterwards, in their account: per
 *                        order and per calendar month (the orders that carry the connection's
 *                        stamp counted in). See ConfigboxAgentAccess::getEffectiveLimits().
 *
 * No ceiling set anywhere = no limit: a store that uses none of this behaves exactly as before.
 *
 * ABOVE THE MANDATE NOTHING IS REFUSED - it waits. The document stays (or becomes) a QUOTE with
 * `approval_status = 'pending'`, the people who can decide are told by e-mail, and one of them
 * approves it (which is what turns it into the order) or declines it. Who can decide:
 *
 *   - in a buying company: its approvers (role `approver` or `admin`) other than the requester,
 *     and any member whose own mandate covers the amount;
 *   - without a company (an assistant's ceiling only): the customer themselves, signed in to the
 *     shop - the ceiling was theirs to set, so the decision is theirs to make.
 *
 * An assistant can decide too (`cbx_shop_decide_approval`), but only within ITS mandate: an
 * approver's assistant with a ceiling below the amount is turned away like anybody else.
 *
 * BUYING COMPANIES are organization parties whose `works_at` relationships carry a `role`
 * (`buyer` · `approver` · `admin`). The members see each other's quotes and orders (see
 * getColleagueIds(), read by Commerce2QuoteService::visibilityCondition()). A sales partner's
 * relationships carry no role, so nothing here applies to them.
 *
 * THE FORWARDING CLASS. The work is done by services under src/ (Rovexo\CbxCore\Customer\Mandates,
 * Customer\BuyingCompanies and Sales\Approvals\Company): each method here hands its arguments on, as loosely
 * typed as it always took them, and answers what the service answers. New code asks the services
 * (Cbx::get(Memberships::class), or by constructor inside src/). A store replaces a service with a class of
 * the same name under CbxCustom\ in its customization folder.
 *
 * $dispatched: the service keeps what went to the mailer (ApprovalMails). requestApproval() and decide() add
 * what their call sent to $dispatched, so the test automation of every platform reads and empties it as
 * before; keepDispatched() does the same for a caller that used the services directly.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 * @see Commerce2QuoteService::accept()
 * @see ConfigboxStorefrontCommerceHelper
 * @see docs/internal/specs/com_configbox_agentic_procurement_spec.md §2.8
 */
class ConfigboxCommerce2Mandate {

	const CBX_FACADE = true;

	const ROLE_BUYER    = MemberRoles::BUYER;
	const ROLE_APPROVER = MemberRoles::APPROVER;
	const ROLE_ADMIN    = MemberRoles::ADMIN;

	const APPROVAL_PENDING  = OrderApprovals::PENDING;
	const APPROVAL_APPROVED = OrderApprovals::APPROVED;
	const APPROVAL_DECLINED = OrderApprovals::DECLINED;

	/** @var array[] Every mail of this request, for the test seam: to, subject, body, sent. */
	public static $dispatched = array();

	/**
	 * Adds what went to the mailer since the last call to $dispatched. Every method here that can send calls
	 * it; a caller that used the services directly calls it before it reads $dispatched.
	 *
	 * @see ApprovalMails::takeNew()
	 */
	public static function keepDispatched() {
		foreach (Cbx::get(ApprovalMails::class)->takeNew() as $entry) {
			self::$dispatched[] = $entry;
		}
	}

	// ================================================================================================
	// The connection
	// ================================================================================================

	/**
	 * The transport's handover: the per-order ceiling of the token acting in this request.
	 *
	 * @param float|string|null $limitNet null = this connection has no ceiling of its own.
	 * @return void
	 * @see ConnectionCeilings::setPerOrder()
	 */
	public static function setConnectionLimit($limitNet) {
		Cbx::get(ConnectionCeilings::class)->setPerOrder(($limitNet === null || $limitNet === '') ? null : (float) $limitNet);
	}

	/**
	 * @return float|null
	 * @see ConnectionCeilings::getPerOrder()
	 */
	public static function getConnectionLimit() {
		return Cbx::get(ConnectionCeilings::class)->getPerOrder();
	}

	/**
	 * The transport's handover: what the connection acting in this request may order per calendar month.
	 *
	 * @param float|string|null $limitNet null = no monthly limit.
	 * @return void
	 * @see ConnectionCeilings::setPerMonth()
	 */
	public static function setConnectionMonthLimit($limitNet) {
		Cbx::get(ConnectionCeilings::class)->setPerMonth(($limitNet === null || $limitNet === '') ? null : (float) $limitNet);
	}

	/**
	 * @return float|null
	 * @see ConnectionCeilings::getPerMonth()
	 */
	public static function getConnectionMonthLimit() {
		return Cbx::get(ConnectionCeilings::class)->getPerMonth();
	}

	/**
	 * @param mixed $value What a form, a CLI option or a tool argument carried.
	 * @return float|null A ceiling, or null for "none". Zero and below mean none as well - a ceiling of
	 *                    nothing is "may not order", which is what leaving the order scope out says.
	 * @see OrderLimitAmounts::normalise()
	 */
	public static function normaliseLimit($value) {
		return Cbx::get(OrderLimitAmounts::class)->normalise(($value === null) ? null : (string) $value);
	}

	// ================================================================================================
	// Buying companies
	// ================================================================================================

	/**
	 * @return string[] role => label
	 * @see MemberRoles::getLabels()
	 */
	public static function getRoles() {
		return Cbx::get(MemberRoles::class)->getLabels();
	}

	/**
	 * A person's membership in a buying company.
	 *
	 * @param int $partyId
	 * @return object|null relationship row plus company_name: id, from_party_id, to_party_id (the
	 *                     company), role, order_limit_net, order_limit_month_net, company_name
	 * @see Memberships::getOf()
	 */
	public static function getMembership($partyId) {
		return Cbx::get(Memberships::class)->getOf((int) $partyId);
	}

	/**
	 * Forget what was read - after a membership changed. Which accounts are suspended stays remembered for the
	 * request, as before (SuspendedAccounts::forget() drops that).
	 *
	 * @see Memberships::forget()
	 */
	public static function flushCache() {
		Cbx::get(Memberships::class)->forget();
	}

	/**
	 * The members of a buying company.
	 *
	 * @param int $companyPartyId
	 * @return stdClass[] relationship rows plus display_name, email
	 * @see Memberships::getMembers()
	 */
	public static function getMembers($companyPartyId) {
		return Cbx::get(Memberships::class)->getMembers((int) $companyPartyId);
	}

	/**
	 * The other members of the person's buying company - whose quotes and orders the person sees.
	 *
	 * @param int $partyId
	 * @return int[] Party ids, without the person. Empty when the person is in no buying company.
	 * @see Memberships::getColleagueIds()
	 */
	public static function getColleagueIds($partyId) {
		return Cbx::get(Memberships::class)->getColleagueIds((int) $partyId);
	}

	/**
	 * Found a buying company: the organization party, with the founder as its administrator.
	 *
	 * @param int    $founderPartyId
	 * @param string $name
	 * @param string $taxId
	 * @return int The company's party id.
	 * @throws KenedoValidationException
	 * @see NewBuyingCompanies::create()
	 */
	public static function createCompany($founderPartyId, $name, $taxId = '') {
		return Cbx::get(NewBuyingCompanies::class)->create((int) $founderPartyId, (string) $name, (string) $taxId);
	}

	/**
	 * Add a colleague, or change what one may do - the storefront's company tab. The colleague is
	 * named by the e-mail of their EXISTING shop account (nobody gets a login created behind their
	 * back), or - from a member's Edit - by their party.
	 *
	 * What a member may do is checked by setMemberMandate(), the one rule the back office uses too.
	 *
	 * @param int         $actorPartyId       Who does this - must administer the company.
	 * @param string      $email
	 * @param string      $role               buyer | approver | admin
	 * @param mixed       $orderLimitNet      Per order; empty = none.
	 * @param mixed       $orderLimitMonthNet Per calendar month; empty = none.
	 * @param mixed       $agentsAllowed      1 | 0 - whether the member may set up AI agents; null keeps it.
	 * @param int         $memberPartyId      The member to change (their Edit); 0 = find them by $email.
	 * @return object The member's relationship row.
	 * @throws KenedoValidationException
	 * @see MemberMandates::save()
	 */
	public static function saveMember($actorPartyId, $email, $role, $orderLimitNet = null, $orderLimitMonthNet = null, $agentsAllowed = null, $memberPartyId = 0) {
		$memberPartyId = (int) $memberPartyId;
		return Cbx::get(MemberMandates::class)->save(
			(int) $actorPartyId,
			($memberPartyId !== 0) ? '' : (string) $email,
			(string) $role,
			($orderLimitNet === null) ? null : (string) $orderLimitNet,
			($orderLimitMonthNet === null) ? null : (string) $orderLimitMonthNet,
			($agentsAllowed === null || $agentsAllowed === '') ? null : (string) $agentsAllowed,
			$memberPartyId
		);
	}

	/**
	 * THE RULE for what a member of a buying company may do - the storefront's company tab and the
	 * back office's company record both store through here:
	 *
	 *   - the role is buyer, approver or administrator;
	 *   - each limit is an amount above zero, or empty for none (anything else is refused rather than
	 *     silently read as "no limit" - the same rule as an assistant's limits);
	 *   - the company keeps at least one administrator, so nobody locks it out of its own account;
	 *   - "may set up AI agents" is allowed (1) or not (0).
	 *
	 * Every problem is named at once, under its field (member_role, order_limit_net,
	 * order_limit_month_net, agents_allowed). That an approver's limit also caps what they approve is
	 * the decision's rule, not the save's: getDecisionBlocker() reads the limit stored here.
	 *
	 * Adds the member when they do not belong yet; their e-mail / party checks are the caller's.
	 *
	 * @param int   $companyPartyId     The company's organization party.
	 * @param int   $memberPartyId
	 * @param string $role
	 * @param mixed $orderLimitNet      Per order; empty = none.
	 * @param mixed $orderLimitMonthNet Per calendar month; empty = none.
	 * @param mixed $agentsAllowed      1 | 0; null keeps what is stored (allowed for a new member).
	 * @param int   $actorPartyId       Who made the change, for the webhook's byPartyId (0: the back office).
	 * @return object The member's relationship row.
	 * @throws KenedoValidationException
	 * @see MemberMandates::set()
	 */
	public static function setMemberMandate($companyPartyId, $memberPartyId, $role, $orderLimitNet = null, $orderLimitMonthNet = null, $agentsAllowed = null, $actorPartyId = 0) {
		return Cbx::get(MemberMandates::class)->set(
			(int) $companyPartyId,
			(int) $memberPartyId,
			(string) $role,
			($orderLimitNet === null) ? null : (string) $orderLimitNet,
			($orderLimitMonthNet === null) ? null : (string) $orderLimitMonthNet,
			($agentsAllowed === null || $agentsAllowed === '') ? null : (string) $agentsAllowed,
			(int) $actorPartyId
		);
	}

	/**
	 * The back office changes what a member of a buying company may do (the company record's
	 * Employees list). The same rule as the storefront (setMemberMandate()); written to the log with
	 * the staff user who did it.
	 *
	 * A sales partner's employees carry no role and no limits (ConfigboxCommerce2Company::
	 * applyTypeToUsers()) - nothing here applies to them.
	 *
	 * @param int   $companyId     The company record (cbx_company).
	 * @param int   $memberPartyId
	 * @param string $role
	 * @param mixed $orderLimitNet
	 * @param mixed $orderLimitMonthNet
	 * @param mixed $agentsAllowed
	 * @param int   $staffUserId   The back-office user, for the log.
	 * @return object The member's relationship row.
	 * @throws KenedoValidationException
	 * @see MemberMandates::setByStaff()
	 */
	public static function setMemberMandateByStaff($companyId, $memberPartyId, $role, $orderLimitNet, $orderLimitMonthNet, $agentsAllowed, $staffUserId) {
		return Cbx::get(MemberMandates::class)->setByStaff(
			(int) $companyId,
			(int) $memberPartyId,
			(string) $role,
			($orderLimitNet === null) ? null : (string) $orderLimitNet,
			($orderLimitMonthNet === null) ? null : (string) $orderLimitMonthNet,
			($agentsAllowed === null || $agentsAllowed === '') ? null : (string) $agentsAllowed,
			(int) $staffUserId
		);
	}

	/**
	 * Take a colleague out of the company - their quotes and orders STAY WITH THE COMPANY: they go to
	 * the administrator who takes them out, the company's systems they had set up get the administrator
	 * as owner, the membership is deleted, and the member's API keys, AI agent connections and personal
	 * system accesses are revoked. Their shop login itself stays theirs.
	 *
	 * @param int $actorPartyId
	 * @param int $memberPartyId
	 * @return array quotes, orders: how many went to the administrator
	 * @throws KenedoValidationException
	 * @see MemberRemoval::remove()
	 */
	public static function removeMember($actorPartyId, $memberPartyId) {
		return Cbx::get(MemberRemoval::class)->remove((int) $actorPartyId, (int) $memberPartyId);
	}

	/**
	 * The back office takes a buying company's member out (the Employees list's Remove): the same
	 * hand-over as removeMember(), to an active administrator of the company - never into nowhere.
	 * Refused when the member is the company's only active administrator (nobody to hand over to).
	 * Does nothing for a person without a role (a sales partner's employee).
	 *
	 * @param int $companyId     The company record (cbx_company).
	 * @param int $memberPartyId
	 * @param int $staffUserId   For the log.
	 * @return int[]|null quotes, orders handed over; null when the person is no buying-company member
	 * @throws KenedoValidationException
	 * @see MemberRemoval::removeByStaff()
	 */
	public static function removeMemberByStaff($companyId, $memberPartyId, $staffUserId) {
		return Cbx::get(MemberRemoval::class)->removeByStaff((int) $companyId, (int) $memberPartyId, (int) $staffUserId);
	}

	/**
	 * How many quotes and orders go to the administrator when this member is taken out of the company
	 * - the same condition removeMember() moves by, so the confirmation never promises another number.
	 *
	 * @param int $memberPartyId
	 * @return int[] quotes, orders
	 * @see MemberHandover::getCounts()
	 */
	public static function getHandoverCounts($memberPartyId) {
		return Cbx::get(MemberHandover::class)->getCounts((int) $memberPartyId);
	}

	/**
	 * What the confirmation of "Remove" says: where the person's quotes and orders go.
	 *
	 * @param string $name
	 * @param int[]  $counts getHandoverCounts()
	 * @return string
	 * @see MemberHandover::describeRemoval()
	 */
	public static function describeRemoval($name, array $counts) {
		return Cbx::get(MemberHandover::class)->describeRemoval((string) $name, array('quotes' => (int) $counts['quotes'], 'orders' => (int) $counts['orders']));
	}

	/**
	 * "1 quote and 2 orders" - what getHandoverCounts() counted, in words; '' for nothing.
	 *
	 * @param int[] $counts quotes, orders
	 * @return string
	 * @see MemberHandover::describeCounts()
	 */
	public static function describeCounts(array $counts) {
		return Cbx::get(MemberHandover::class)->describeCounts(array('quotes' => (int) $counts['quotes'], 'orders' => (int) $counts['orders']));
	}

	/**
	 * Ends what lets machines act as these accounts: API keys, AI agent connections (access and
	 * refresh tokens, codes not yet exchanged, their own machine clients) and personal system
	 * accesses. Their company's systems are not theirs and are left alone.
	 *
	 * @param int[] $cbUserIds
	 * @see MachineAccessEnd::endAccessOf()
	 */
	public static function endMachineAccessOf(array $cbUserIds) {
		Cbx::get(MachineAccessEnd::class)->endAccessOf(array_map('intval', $cbUserIds));
	}

	// ================================================================================================
	// Suspending a member
	// ================================================================================================

	/**
	 * An administrator of the company suspends a colleague: they cannot sign in any more, a session
	 * they have ends with their next step in the shop, and their API keys and AI agent connections
	 * are refused - until an administrator (or the store) reactivates them. Nothing is deleted.
	 *
	 * Not oneself, and never the last active administrator.
	 *
	 * @param int $actorPartyId
	 * @param int $memberPartyId
	 * @throws KenedoValidationException
	 * @see MemberSuspensions::suspend()
	 */
	public static function suspendMember($actorPartyId, $memberPartyId) {
		Cbx::get(MemberSuspensions::class)->suspend((int) $actorPartyId, (int) $memberPartyId);
	}

	/**
	 * An administrator of the company lifts a colleague's suspension.
	 *
	 * @param int $actorPartyId
	 * @param int $memberPartyId
	 * @throws KenedoValidationException
	 * @see MemberSuspensions::reactivate()
	 */
	public static function reactivateMember($actorPartyId, $memberPartyId) {
		Cbx::get(MemberSuspensions::class)->reactivate((int) $actorPartyId, (int) $memberPartyId);
	}

	/**
	 * The store lifts a suspension (the company record's employees list).
	 *
	 * @param int $companyId   The company record (cbx_company).
	 * @param int $memberPartyId
	 * @param int $staffUserId For the log.
	 * @throws KenedoValidationException
	 * @see MemberSuspensions::liftByStaff()
	 */
	public static function liftSuspensionByStaff($companyId, $memberPartyId, $staffUserId) {
		Cbx::get(MemberSuspensions::class)->liftByStaff((int) $companyId, (int) $memberPartyId, (int) $staffUserId);
	}

	/**
	 * Writes a suspension onto a `works_at` row, or lifts it - also for a sales partner's employee
	 * (ConfigboxCommerce2PartnerTeam::suspend()).
	 *
	 * @param object $member     getMembership() row, or any `works_at` row with id
	 * @param bool   $suspended
	 * @param int    $actorPartyId 0: the store
	 * @see MemberSuspensions::setOn()
	 */
	public static function setSuspension($member, $suspended, $actorPartyId) {
		Cbx::get(MemberSuspensions::class)->setOn((int) $member->id, (bool) $suspended, (int) $actorPartyId);
	}

	/**
	 * Whether this platform account is suspended by its company - a buying company's administrator, a
	 * sales partner's supervisor (ConfigboxCommerce2PartnerTeam) or the store - read on every storefront
	 * request of a signed-in customer (ConfigboxUserHelper::syncWithPlatformUser()), so one indexed
	 * query, remembered for the request.
	 *
	 * @param int|string $platformUserId
	 * @return bool
	 * @see SuspendedAccounts::isAccountSuspended()
	 */
	public static function isSuspendedPlatformUser($platformUserId) {
		return Cbx::get(SuspendedAccounts::class)->isAccountSuspended((int) $platformUserId);
	}

	/**
	 * @param int $cbUserId A ConfigBox user id
	 * @return bool
	 * @see SuspendedAccounts::isCustomerSuspended()
	 */
	public static function isSuspendedCbUser($cbUserId) {
		return Cbx::get(SuspendedAccounts::class)->isCustomerSuspended((int) $cbUserId);
	}

	/**
	 * @return string What a suspended person reads when they try to sign in, or are signed out.
	 * @see SuspendedAccounts::getMessage()
	 */
	public static function getSuspendedMessage() {
		return Cbx::get(SuspendedAccounts::class)->getMessage();
	}

	// ================================================================================================
	// The mandate
	// ================================================================================================

	/**
	 * What somebody may commit, right now.
	 *
	 * @param int  $partyId
	 * @param bool $viaConnection Whether an assistant acts (its ceiling counts) or the person in the shop.
	 * @return array perOrder (float|null), perOrderSource ('connection'|'company'|null), perMonth
	 *               (float|null), orderedThisMonth (float), role (string|null), company (string|null),
	 *               connectionPerMonth (float|null), connectionOrderedThisMonth (float)
	 * @see Mandates::getOf()
	 */
	public static function getMandate($partyId, $viaConnection = false) {
		return Cbx::get(Mandates::class)->getOf((int) $partyId, (bool) $viaConnection);
	}

	/**
	 * Why an amount is above somebody's mandate.
	 *
	 * @param int   $partyId
	 * @param float $totalNet
	 * @param bool  $viaConnection
	 * @return array|null null = within the mandate. Otherwise: reason ('connection_limit' |
	 *                    'connection_month_limit' | 'company_limit' | 'company_month_limit'), limit
	 *                    (float), text (for people)
	 * @see MandateExcess::of()
	 */
	public static function getExcess($partyId, $totalNet, $viaConnection = false) {
		return Cbx::get(MandateExcess::class)->of((int) $partyId, (float) $totalNet, (bool) $viaConnection);
	}

	// ================================================================================================
	// Approval
	// ================================================================================================

	/**
	 * Park a quote until somebody with the mandate decides, and tell them.
	 *
	 * @param int    $quoteId
	 * @param int    $requesterPartyId
	 * @param array  $excess           getExcess()'s answer.
	 * @param string $note             What the requester wants the approver to know.
	 * @return object The quote row.
	 * @see OrderApprovals::request()
	 */
	public static function requestApproval($quoteId, $requesterPartyId, array $excess, $note = '') {
		try {
			return Cbx::get(OrderApprovals::class)->request((int) $quoteId, (int) $requesterPartyId, $excess, (string) $note);
		}
		finally {
			self::keepDispatched();
		}
	}

	/**
	 * Whether somebody may decide a waiting quote.
	 *
	 * @param object $quote         A cbx_quote row with approval_status 'pending'.
	 * @param int    $partyId
	 * @param bool   $viaConnection
	 * @return string '' when they may; otherwise why not, for people.
	 * @see DecisionRights::getBlocker()
	 */
	public static function getDecisionBlocker($quote, $partyId, $viaConnection = false) {
		return Cbx::get(DecisionRights::class)->getBlocker(is_object($quote) ? $quote : new stdClass(), (int) $partyId, (bool) $viaConnection);
	}

	/**
	 * Decide a waiting quote. Approving it is what turns it into the order.
	 *
	 * @param int    $quoteId
	 * @param int    $partyId
	 * @param bool   $approve
	 * @param string $note
	 * @param bool   $viaConnection
	 * @return int The order's id when approved, 0 when declined.
	 * @throws KenedoNotFoundException|KenedoValidationException
	 * @see OrderDecisions::decide()
	 */
	public static function decide($quoteId, $partyId, $approve, $note = '', $viaConnection = false) {
		try {
			return Cbx::get(OrderDecisions::class)->decide((int) $quoteId, (int) $partyId, (bool) $approve, (string) $note, (bool) $viaConnection);
		}
		finally {
			self::keepDispatched();
		}
	}

	/**
	 * The quotes waiting for a decision this person could give.
	 *
	 * @param int  $partyId
	 * @param bool $viaConnection
	 * @return object[] cbx_quote rows, each with `may_decide` (bool) and `decision_blocker` (string)
	 * @see PendingOrderApprovals::getFor()
	 */
	public static function getPendingFor($partyId, $viaConnection = false) {
		return Cbx::get(PendingOrderApprovals::class)->getFor((int) $partyId, (bool) $viaConnection);
	}

	/**
	 * The approval part of a quote's projection, or null when the quote never needed one.
	 *
	 * @param object $quote
	 * @return array|null
	 * @see ApprovalProjection::project()
	 */
	public static function projectApproval($quote) {
		return Cbx::get(ApprovalProjection::class)->project(is_object($quote) ? $quote : new stdClass());
	}

	/**
	 * "Requested on 13.12.2026 14:05 by Nina Hofer" - when an approval was asked for, in the reader's
	 * date format and time zone. Used for the company's approval and the store's approval of an agent's
	 * order alike.
	 *
	 * @param string|null $requestedAt UTC, as stored
	 * @param string      $byName      Left out of the sentence when empty.
	 * @return string Empty when the time is not known.
	 * @see ApprovalProjection::describeRequest()
	 */
	public static function describeRequest($requestedAt, $byName = '') {
		return Cbx::get(ApprovalProjection::class)->describeRequest(empty($requestedAt) ? null : (string) $requestedAt, (string) $byName);
	}

	/**
	 * Whether an approved quote goes to its requester's checkout instead of becoming the order at once: the
	 * requester pays first (not on account - ConfigboxBuyingOptions::ordersOnAccount()) and the store runs the
	 * checkout. A store's observer on onConfigboxCommerceOrderOnAccount changes the answer (cart: null).
	 *
	 * @param object $quote
	 * @return bool
	 * @see ApprovalRequesters::checksOut()
	 */
	public static function requesterChecksOut($quote) {
		return Cbx::get(ApprovalRequesters::class)->checksOut(is_object($quote) ? $quote : new stdClass());
	}

}

/**
 * Thrown by Commerce2QuoteService::accept() when the order is above what the person (or their
 * assistant) may order alone. NOT a refusal: by the time it is thrown the quote is parked and the
 * approvers know. Callers show it as an outcome - "waiting for approval" - not as an error.
 */
class ConfigboxCommerce2ApprovalRequired extends KenedoValidationException {

	/** @var int */
	public $quoteId = 0;

	/** @var array reason, limit, text - see ConfigboxCommerce2Mandate::getExcess() */
	public $excess = array();

	public function __construct($quoteId, array $excess) {
		$this->quoteId = (int) $quoteId;
		$this->excess = $excess;
		parent::__construct(sprintf(KText::_('COMMERCE2_APPROVAL_REQUIRED', 'This order waits for an approval. %s'), isset($excess['text']) ? $excess['text'] : ''));
	}

}
