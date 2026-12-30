<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\Partners\PartnerColleagues;
use Rovexo\CbxCore\Customer\Partners\PartnerDocumentVisibility;
use Rovexo\CbxCore\Customer\Partners\PartnerSupervisors;
use Rovexo\CbxCore\Customer\Partners\PartnerTeamChanges;
use Rovexo\CbxCore\Customer\Partners\PartnerTeamInvitations;
use Rovexo\CbxCore\Customer\Partners\PartnerTeamRemovals;
use Rovexo\CbxCore\Customer\Partners\PartnerTeamRoles;

/**
 * ConfigboxCommerce2PartnerTeam - the name from before the namespaces: the people of a sales partner, their
 * roles, who sees which documents, and what a supervisor may do about their colleagues. Every method forwards
 * to a service; new code asks for that.
 * ====================================================================================================
 *
 * ROLES. A sales partner's employee is an EMPLOYEE (the default) or a SUPERVISOR. The role sits on the
 * person's `works_at` relationship to the partner, in `partner_role` (`supervisor`, or NULL for an
 * employee) - not in `role`, because `role IS NOT NULL` marks the member of a company that buys for
 * itself everywhere else (mandates, approvals, the colleagues a buyer sees, the API's `role`). The
 * suspension of D's company accounts (`suspended_at`) sits on the same row, so a suspended employee is
 * refused at sign-in and their API keys and AI agents stop exactly like a buying company's member
 * (ConfigboxCommerce2Mandate::isSuspendedPlatformUser()). Only the store makes the first supervisor.
 *
 * WHO SEES WHAT. A supervisor sees every quote and order of the company. An employee sees what the
 * partner's setting `employee_visibility` says: `own` - the quotes and orders they raised themselves
 * (author) or bought themselves (customer) - or `all`; `inherit` takes the store setting
 * `partner_employee_visibility` (default `own`). Partners that existed before 3.8.265 were set to `all`
 * by the migration, so an update takes nothing away. "Their own" also covers what a system of the partner
 * they set up raised, a system's quote waiting for their approval (every person of the partner decides
 * those - ConfigboxMachineAccess::getDeciderPartyIds()), and what they decided (ownDocumentsCondition()).
 * The customers list stays the company's for
 * everybody: customers belong to the company. Read by Commerce2QuoteService::visibilityCondition() (lists,
 * document pages, PDFs, /v1/my, MCP tools, approvals, spec search), getQuotesOpenForLines(),
 * Commerce2CommissionService::getPartnerTotals() and the customers tab's counts.
 *
 * WHAT A SUPERVISOR DOES (the partner area's Company tab): sees the colleagues, invites one by e-mail
 * (ConfigboxInvitationHelper - also somebody who has a shop account already: they join after accepting),
 * changes a colleague's role, suspends and reactivates, and takes a colleague out of the company - their
 * quotes and orders go to the supervisor, like D's hand-over. Never on oneself, and a partner that has
 * an active supervisor always keeps one.
 *
 * WHEN THE STORE DECIDES. Setting `partner_colleague_approval`: `1` - somebody a supervisor invited
 * waits under Account requests after accepting, the store approves them (decideEmployee()); `0`
 * (default) - they join at once. The store made the supervisor, so by default it trusts their choice.
 *
 * Rovexo\CbxCore\Customer\Partners:
 *   PartnerTeamRoles           employee or supervisor: a person's relationship to their partner, their role
 *   PartnerDocumentVisibility  which quotes and orders an employee sees, and may work on
 *   PartnerColleagues          the colleagues of a partner, for the Company tab and the back office
 *   PartnerTeamChanges         a role or a suspension is set (the rules, for supervisor and store alike)
 *   PartnerSupervisors         what a supervisor does about a colleague, after asking who acts
 *   PartnerTeamRemovals        taking a person out, with the hand-over of their quotes and orders
 *   PartnerTeamInvitations     a supervisor invites a colleague, and the invited person joins
 *
 * Ids are taken as callers always passed them (a number as text, NULL for none). joinFromInvitation() can send
 * an e-mail to the store: what went to the mailer is added to ConfigboxCommerce2PartnerMail::$dispatched.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 * @see docs/technical/com_configbox_partner_supervisors.md
 */
class ConfigboxCommerce2PartnerTeam {

	/** Marks the class as one that forwards to services (tests/php/unit/Compat/CompatMapTest) */
	const CBX_FACADE = true;

	const ROLE_EMPLOYEE   = PartnerTeamRoles::EMPLOYEE;
	const ROLE_SUPERVISOR = PartnerTeamRoles::SUPERVISOR;

	const VISIBILITY_OWN = PartnerDocumentVisibility::OWN;
	const VISIBILITY_ALL = PartnerDocumentVisibility::ALL;

	// ================================================================================================
	// Vocabulary and settings
	// ================================================================================================

	/**
	 * @return string[] role => label
	 * @see PartnerTeamRoles::getLabels()
	 */
	public static function getRoles() {
		return Cbx::get(PartnerTeamRoles::class)->getLabels();
	}

	/**
	 * @return string[] visibility => label (the store setting's choices)
	 * @see PartnerDocumentVisibility::getChoices()
	 */
	public static function getVisibilityChoices() {
		return Cbx::get(PartnerDocumentVisibility::class)->getChoices();
	}

	/**
	 * @return string[] The choices of a partner's own record: the store's setting, or one of the two
	 * @see PartnerDocumentVisibility::getPartnerChoices()
	 */
	public static function getPartnerVisibilityChoices() {
		return Cbx::get(PartnerDocumentVisibility::class)->getPartnerChoices();
	}

	/**
	 * @return string own | all - what the store says employees see, where a partner says nothing else
	 * @see PartnerDocumentVisibility::getOfStore()
	 */
	public static function getStoreVisibility() {
		return Cbx::get(PartnerDocumentVisibility::class)->getOfStore();
	}

	/**
	 * @param object|null $partner A cbx_company row
	 * @return string own | all
	 * @see PartnerDocumentVisibility::getOfPartner()
	 */
	public static function getVisibility($partner) {
		return Cbx::get(PartnerDocumentVisibility::class)->getOfPartner(is_object($partner) ? $partner : null);
	}

	/**
	 * @return bool Whether somebody a supervisor invited waits for the store's approval after accepting
	 * @see PartnerTeamInvitations::needApproval()
	 */
	public static function invitesNeedApproval() {
		return Cbx::get(PartnerTeamInvitations::class)->needApproval();
	}

	// ================================================================================================
	// Reading
	// ================================================================================================

	/**
	 * Forget what was read - after a role or suspension changed.
	 * @see PartnerTeamRoles::forget()
	 */
	public static function flushCache() {
		Cbx::get(PartnerTeamRoles::class)->forget();
	}

	/**
	 * The person's `works_at` row to their sales partner.
	 *
	 * @param int $personPartyId
	 * @return object|null relationship row plus partner_id
	 * @see PartnerTeamRoles::getRelation()
	 */
	public static function getRelation($personPartyId) {
		return Cbx::get(PartnerTeamRoles::class)->getRelation((int) $personPartyId);
	}

	/**
	 * @param int $personPartyId
	 * @return string supervisor | employee | '' (not a sales partner's employee)
	 * @see PartnerTeamRoles::getOfPerson()
	 */
	public static function getRole($personPartyId) {
		return Cbx::get(PartnerTeamRoles::class)->getOfPerson((int) $personPartyId);
	}

	/**
	 * @param int $personPartyId
	 * @return bool An ACTIVE supervisor (a suspended one cannot sign in, and acts for nobody)
	 * @see PartnerTeamRoles::isSupervisor()
	 */
	public static function isSupervisor($personPartyId) {
		return Cbx::get(PartnerTeamRoles::class)->isSupervisor((int) $personPartyId);
	}

	/**
	 * Whether this person sees every quote and order of their sales partner - or only their own. True
	 * for everybody who is no sales partner's employee (nothing to narrow).
	 *
	 * @param int $personPartyId
	 * @return bool
	 * @see PartnerDocumentVisibility::seesAll()
	 */
	public static function seesAllDocuments($personPartyId) {
		return Cbx::get(PartnerDocumentVisibility::class)->seesAll((int) $personPartyId);
	}

	/**
	 * The SQL condition for "a document of this employee's own", on a quote or order alias.
	 *
	 * @param int    $personPartyId
	 * @param string $alias    With the dot, or ''
	 * @param string $document quote | order | '' (the table is not known)
	 * @return string
	 * @see PartnerDocumentVisibility::getOwnCondition()
	 */
	public static function ownDocumentsCondition($personPartyId, $alias = '', $document = '') {
		return Cbx::get(PartnerDocumentVisibility::class)->getOwnCondition((int) $personPartyId, (string) $alias, is_string($document) ? $document : '');
	}

	/**
	 * Whether a person may work on a sales partner's quote - set the prices to the customer, move the deal.
	 *
	 * @param int $quoteId
	 * @param int $personPartyId
	 * @return bool
	 * @see PartnerDocumentVisibility::mayWorkOnQuote()
	 */
	public static function mayWorkOnPartnerQuote($quoteId, $personPartyId) {
		return Cbx::get(PartnerDocumentVisibility::class)->mayWorkOnQuote((int) $quoteId, (int) $personPartyId);
	}

	/**
	 * The colleagues of a sales partner, for its Company tab and the back office.
	 *
	 * @param int $partnerId
	 * @return stdClass[] party_id, display_name, email, relation_id, role (employee|supervisor), suspended_at,
	 *                  last_sign_in ('' where the platform does not say), quotes, orders, cb_user_id
	 * @see PartnerColleagues::getOf()
	 */
	public static function getColleagues($partnerId) {
		return Cbx::get(PartnerColleagues::class)->getOf((int) $partnerId);
	}

	/**
	 * @param int $partnerPartyId The partner's organization party
	 * @param int $exceptPartyId  Not counting this person
	 * @return int The ACTIVE supervisors
	 * @see PartnerTeamRoles::countActiveSupervisors()
	 */
	public static function countActiveSupervisors($partnerPartyId, $exceptPartyId = 0) {
		return Cbx::get(PartnerTeamRoles::class)->countActiveSupervisors((int) $partnerPartyId, (int) $exceptPartyId);
	}

	// ================================================================================================
	// Changing - the rules, shared by the supervisor's tab and the back office
	// ================================================================================================

	/**
	 * Gives a colleague a role. Refused when it would leave the partner without an active supervisor.
	 *
	 * @param int    $partnerId
	 * @param int    $memberPartyId
	 * @param string $role         employee | supervisor
	 * @param int    $actorPartyId For the webhook's byPartyId (0: the store)
	 * @throws KenedoValidationException
	 * @see PartnerTeamChanges::setRole()
	 */
	public static function setRole($partnerId, $memberPartyId, $role, $actorPartyId = 0) {
		Cbx::get(PartnerTeamChanges::class)->setRole((int) $partnerId, (int) $memberPartyId, is_scalar($role) ? (string) $role : '', (int) $actorPartyId);
	}

	/**
	 * Suspends a colleague or lifts it. Suspending is refused for the partner's last active supervisor.
	 *
	 * @param int  $partnerId
	 * @param int  $memberPartyId
	 * @param bool $suspended
	 * @param int  $actorPartyId 0: the store
	 * @throws KenedoValidationException
	 * @see PartnerTeamChanges::setSuspended()
	 */
	public static function setSuspended($partnerId, $memberPartyId, $suspended, $actorPartyId = 0) {
		Cbx::get(PartnerTeamChanges::class)->setSuspended((int) $partnerId, (int) $memberPartyId, (bool) $suspended, (int) $actorPartyId);
	}

	// ================================================================================================
	// What a supervisor does
	// ================================================================================================

	/**
	 * @param int $actorPartyId
	 * @return object The supervisor's partner (approved)
	 * @throws KenedoValidationException
	 * @see PartnerSupervisors::needPartnerOf()
	 */
	public static function assertSupervisor($actorPartyId) {
		return Cbx::get(PartnerSupervisors::class)->needPartnerOf((int) $actorPartyId);
	}

	/**
	 * A supervisor changes a colleague's role.
	 *
	 * @param int    $actorPartyId
	 * @param int    $memberPartyId
	 * @param string $role
	 * @throws KenedoValidationException
	 * @see PartnerSupervisors::changeRole()
	 */
	public static function changeRole($actorPartyId, $memberPartyId, $role) {
		Cbx::get(PartnerSupervisors::class)->changeRole((int) $actorPartyId, (int) $memberPartyId, is_scalar($role) ? (string) $role : '');
	}

	/**
	 * A supervisor suspends a colleague: signed out, no sign-in, API keys and AI agents refused, until
	 * reactivated. Nothing is deleted.
	 *
	 * @param int $actorPartyId
	 * @param int $memberPartyId
	 * @throws KenedoValidationException
	 * @see PartnerSupervisors::suspend()
	 */
	public static function suspend($actorPartyId, $memberPartyId) {
		Cbx::get(PartnerSupervisors::class)->suspend((int) $actorPartyId, (int) $memberPartyId);
	}

	/**
	 * @param int $actorPartyId
	 * @param int $memberPartyId
	 * @throws KenedoValidationException
	 * @see PartnerSupervisors::reactivate()
	 */
	public static function reactivate($actorPartyId, $memberPartyId) {
		Cbx::get(PartnerSupervisors::class)->reactivate((int) $actorPartyId, (int) $memberPartyId);
	}

	/**
	 * How many quotes and orders go to the supervisor when this colleague is taken out - the condition
	 * remove() moves by.
	 *
	 * @param int $memberPartyId
	 * @return int[] quotes, orders
	 * @see PartnerTeamRemovals::getHandoverCounts()
	 */
	public static function getHandoverCounts($memberPartyId) {
		return Cbx::get(PartnerTeamRemovals::class)->getHandoverCounts((int) $memberPartyId);
	}

	/**
	 * What the confirmation of "Remove" says.
	 *
	 * @param string $name
	 * @param int[]  $counts getHandoverCounts()
	 * @return string
	 * @see PartnerTeamRemovals::describe()
	 */
	public static function describeRemoval($name, array $counts) {
		return Cbx::get(PartnerTeamRemovals::class)->describe(is_scalar($name) ? (string) $name : '', $counts);
	}

	/**
	 * A supervisor takes a colleague out of the company. The colleague's quotes and orders are the
	 * company's and stay: their author becomes the supervisor (`handed_over_from_party_id` keeps who made
	 * them; the customer stays - it is the partner's customer). Then the relationship and the employee
	 * record go, and the colleague's API keys and AI agent connections are switched off. Their shop
	 * login stays theirs.
	 *
	 * @param int $actorPartyId
	 * @param int $memberPartyId
	 * @return int[] quotes, orders handed over
	 * @throws KenedoValidationException
	 * @see PartnerSupervisors::remove()
	 */
	public static function remove($actorPartyId, $memberPartyId) {
		return Cbx::get(PartnerSupervisors::class)->remove((int) $actorPartyId, (int) $memberPartyId);
	}

	/**
	 * The store takes a sales partner's person out (the employees list's Remove): their quotes and orders
	 * go to an active supervisor of the partner, as when a supervisor removes them. A partner without
	 * another active supervisor is handled as before supervisors existed: the documents stay the
	 * company's (sales_partner_id) with their maker as author. The store may remove the last supervisor.
	 *
	 * @param int $partnerId
	 * @param int $memberPartyId
	 * @param int $staffUserId For the log
	 * @return int[]|null quotes, orders handed over; null when nobody took them (or no such person)
	 * @throws KenedoValidationException
	 * @see PartnerTeamRemovals::removeByStaff()
	 */
	public static function removeByStaff($partnerId, $memberPartyId, $staffUserId) {
		return Cbx::get(PartnerTeamRemovals::class)->removeByStaff((int) $partnerId, (int) $memberPartyId, (int) $staffUserId);
	}

	/**
	 * A supervisor invites a colleague by e-mail. Always an invitation link - also for somebody who has a
	 * shop account already: they join after accepting it, signed in with that account. Joining waits for
	 * the store's approval where the store says so (invitesNeedApproval()).
	 *
	 * @param int   $actorPartyId
	 * @param array $input email, first_name, last_name, role (employee|supervisor), note
	 * @return array ConfigboxInvitationHelper::invite()'s answer
	 * @throws KenedoValidationException
	 * @see PartnerTeamInvitations::invite()
	 */
	public static function invite($actorPartyId, array $input) {
		return Cbx::get(PartnerTeamInvitations::class)->invite((int) $actorPartyId, $input);
	}

	/**
	 * The invitations a supervisor's company sent that are still open - for the Company tab.
	 *
	 * @param int $partnerId
	 * @return object[]
	 * @see PartnerTeamInvitations::getOpen()
	 */
	public static function getOpenInvitations($partnerId) {
		return Cbx::get(PartnerTeamInvitations::class)->getOpen((int) $partnerId);
	}

	/**
	 * Somebody a supervisor invited joins the company - or, where the store wants to decide, waits under
	 * Account requests for the partner (a pending employee record naming it).
	 *
	 * @param object $invitation
	 * @param int    $cbUserId
	 * @return string joined | pending
	 * @see PartnerTeamInvitations::join()
	 */
	public static function joinFromInvitation($invitation, $cbUserId) {
		try {
			return Cbx::get(PartnerTeamInvitations::class)->join($invitation, (int) $cbUserId);
		}
		finally {
			// What went to the mailer joins the old name's record
			ConfigboxCommerce2PartnerMail::keepDispatched();
		}
	}

}
