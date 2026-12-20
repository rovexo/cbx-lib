<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxCommerce2PartnerTeam — the people of a sales partner: their roles, who sees which documents,
 * and what a supervisor may do about their colleagues.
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
 * @see docs/technical/com_configbox_partner_supervisors.md
 */
class ConfigboxCommerce2PartnerTeam {

	const ROLE_EMPLOYEE   = 'employee';
	const ROLE_SUPERVISOR = 'supervisor';

	const VISIBILITY_OWN = 'own';
	const VISIBILITY_ALL = 'all';

	/** @var array party id => works_at row|false (the row to the person's sales partner) */
	protected static $memoRelation = array();

	// ================================================================================================
	// Vocabulary and settings
	// ================================================================================================

	/** @return string[] role => label */
	public static function getRoles() {
		return array(
			self::ROLE_EMPLOYEE   => KText::_('PARTNER_TEAM_ROLE_EMPLOYEE', 'Employee'),
			self::ROLE_SUPERVISOR => KText::_('PARTNER_TEAM_ROLE_SUPERVISOR', 'Supervisor'),
		);
	}

	/** @return string[] visibility => label (the store setting's choices) */
	public static function getVisibilityChoices() {
		return array(
			self::VISIBILITY_OWN => KText::_('PARTNER_TEAM_VISIBILITY_OWN', 'Only their own quotes and orders'),
			self::VISIBILITY_ALL => KText::_('PARTNER_TEAM_VISIBILITY_ALL', 'All quotes and orders of the company'),
		);
	}

	/** @return string[] The choices of a partner's own record: the store's setting, or one of the two */
	public static function getPartnerVisibilityChoices() {
		$store = self::getVisibilityChoices();
		$current = self::getStoreVisibility();
		return array('inherit' => sprintf(KText::_('COMMERCE2_GLOBAL_SETTING', 'Global setting (%s)'), $store[$current])) + $store;
	}

	/** @return string own | all - what the store says employees see, where a partner says nothing else */
	public static function getStoreVisibility() {
		$value = (string) ConfigboxCommerce2Settings::get('partner_employee_visibility', self::VISIBILITY_OWN);
		return isset(self::getVisibilityChoices()[$value]) ? $value : self::VISIBILITY_OWN;
	}

	/**
	 * @param object|null $partner A cbx_company row
	 * @return string own | all
	 */
	public static function getVisibility($partner) {
		if ($partner && isset($partner->employee_visibility) && isset(self::getVisibilityChoices()[(string) $partner->employee_visibility])) {
			return (string) $partner->employee_visibility;
		}
		return self::getStoreVisibility();
	}

	/** @return bool Whether somebody a supervisor invited waits for the store's approval after accepting */
	public static function invitesNeedApproval() {
		return ConfigboxCommerce2Settings::get('partner_colleague_approval', '0') === '1';
	}

	// ================================================================================================
	// Reading
	// ================================================================================================

	/** Forget what was read - after a role or suspension changed. */
	public static function flushCache() {
		self::$memoRelation = array();
	}

	/**
	 * The person's `works_at` row to their sales partner.
	 *
	 * @param int $personPartyId
	 * @return object|null relationship row plus partner_id
	 */
	public static function getRelation($personPartyId) {

		$personPartyId = (int) $personPartyId;

		if ($personPartyId === 0) {
			return null;
		}

		if (!array_key_exists($personPartyId, self::$memoRelation)) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT r.*, c.`id` AS `partner_id`
				FROM `#__cbx_party_relationship` AS r
				JOIN `#__cbx_company` AS c ON c.`party_id` = r.`to_party_id` AND c.`company_type` = 'sales_partner'
				WHERE r.`from_party_id` = :person AND r.`relation` = 'works_at' AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
				ORDER BY (c.`status` = 'approved') DESC, r.`id` LIMIT 1", array('person' => $personPartyId));
			$row = $db->loadObject();
			self::$memoRelation[$personPartyId] = $row ? $row : false;
		}

		return self::$memoRelation[$personPartyId] ? self::$memoRelation[$personPartyId] : null;
	}

	/**
	 * @param int $personPartyId
	 * @return string supervisor | employee | '' (not a sales partner's employee)
	 */
	public static function getRole($personPartyId) {
		$relation = self::getRelation($personPartyId);
		if (!$relation) {
			return '';
		}
		return ((string) $relation->partner_role === self::ROLE_SUPERVISOR) ? self::ROLE_SUPERVISOR : self::ROLE_EMPLOYEE;
	}

	/**
	 * @param int $personPartyId
	 * @return bool An ACTIVE supervisor (a suspended one cannot sign in, and acts for nobody)
	 */
	public static function isSupervisor($personPartyId) {
		$relation = self::getRelation($personPartyId);
		return $relation && (string) $relation->partner_role === self::ROLE_SUPERVISOR && empty($relation->suspended_at);
	}

	/**
	 * Whether this person sees every quote and order of their sales partner - or only their own. True
	 * for everybody who is no sales partner's employee (nothing to narrow).
	 *
	 * @param int $personPartyId
	 * @return bool
	 */
	public static function seesAllDocuments($personPartyId) {

		$partner = ConfigboxCommerce2Partner::getApprovedPartnerForParty($personPartyId);

		// The organization party itself (an API caller acting as the company) sees the company's documents.
		if (!$partner || (int) $partner->party_id === (int) $personPartyId) {
			return true;
		}

		if (self::getRole($personPartyId) === self::ROLE_SUPERVISOR) {
			return true;
		}

		return self::getVisibility($partner) === self::VISIBILITY_ALL;
	}

	/**
	 * The SQL condition for "a document of this employee's own", on a quote or order alias - what an
	 * employee who does not see everything sees:
	 *
	 *   - what they raised (author) or bought (customer);
	 *   - what a system of the partner they set up raised (ConfigboxMachineAccess::getSystemPartyIdsOwnedBy()) -
	 *     the system works for them;
	 *   - on quotes: a partner system's quote waiting for an approval they may give
	 *     (ConfigboxMachineAccess::getSystemPartyIdsDecidedBy(), the inverse of getDeciderPartyIds()) -
	 *     whoever is asked to decide must see what they decide - and every quote they decided;
	 *   - on orders: every order they approved (`approved_by_party_id`).
	 *
	 * The approval parts need the table: `$document` says which one the alias stands for. Without it
	 * ('') only the parts both tables share are written - safe on either, but blind to approvals.
	 *
	 * @param int    $personPartyId
	 * @param string $alias    With the dot, or ''
	 * @param string $document quote | order | '' (the table is not known)
	 * @return string
	 */
	public static function ownDocumentsCondition($personPartyId, $alias = '', $document = '') {

		$id = (int) $personPartyId;
		$parts = array($alias."`author_party_id` = ".$id, $alias."`customer_party_id` = ".$id);

		$owned = ConfigboxMachineAccess::getSystemPartyIdsOwnedBy($id);
		if ($owned) {
			$parts[] = $alias."`author_party_id` IN (".implode(',', $owned).")";
		}

		if ($document === 'quote') {
			$decides = ConfigboxMachineAccess::getSystemPartyIdsDecidedBy($id);
			if ($decides) {
				$parts[] = "(".$alias."`approval_status` = 'pending' AND ".$alias."`approval_requested_by_party_id` IN (".implode(',', $decides)."))";
			}
			$parts[] = $alias."`approval_decided_by_party_id` = ".$id;
		}
		elseif ($document === 'order') {
			$parts[] = $alias."`approved_by_party_id` = ".$id;
		}

		return "(".implode(' OR ', $parts).")";
	}

	/**
	 * Whether a person may work on a sales partner's quote - set the prices to the customer, move the
	 * deal: they work for the approved partner that raised it, and it is one of theirs in the sense of
	 * visibilityCondition() WITHOUT the approval parts (a supervisor: every one; an employee: what they
	 * raised or a system of theirs raised). An employee who only sees the quote because they are asked
	 * to approve it, or decided it, reads it and decides - nothing more. The quote page asks this to
	 * show the editing panels, and the saves ask it to refuse, so both always agree.
	 *
	 * @param int $quoteId
	 * @param int $personPartyId
	 * @return bool
	 */
	public static function mayWorkOnPartnerQuote($quoteId, $personPartyId) {

		$partner = ConfigboxCommerce2Partner::getApprovedPartnerForParty((int) $personPartyId);

		if (!$partner) {
			return false;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_quote` WHERE `id` = ".(int) $quoteId." AND `sales_partner_id` = ".(int) $partner->id
			." AND ".Commerce2QuoteService::visibilityCondition((int) $personPartyId));

		return ((int) $db->loadResult() === 1);
	}

	/**
	 * The colleagues of a sales partner, for its Company tab and the back office.
	 *
	 * @param int $partnerId
	 * @return object[] party_id, display_name, email, relation_id, role (employee|supervisor), suspended_at,
	 *                  last_sign_in ('' where the platform does not say), quotes, orders, cb_user_id
	 */
	public static function getColleagues($partnerId) {

		$partner = ConfigboxCommerce2Partner::getPartner($partnerId);

		if (!$partner) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT r.`id` AS `relation_id`, r.`partner_role`, r.`suspended_at`, p.`id` AS `party_id`, p.`display_name`, p.`platform_user_id`,
				COALESCE(NULLIF(p.`email`, ''), (SELECT u.`billing_email` FROM `#__configbox_users` AS u WHERE u.`platform_user_id` = p.`platform_user_id` AND u.`is_temporary` = 0 ORDER BY u.`id` LIMIT 1)) AS `email`,
				(SELECT u.`id` FROM `#__configbox_users` AS u WHERE u.`platform_user_id` = p.`platform_user_id` AND p.`platform_user_id` > 0 AND u.`is_temporary` = 0 ORDER BY u.`id` LIMIT 1) AS `cb_user_id`,
				(SELECT COUNT(*) FROM `#__cbx_quote` AS q WHERE q.`author_party_id` = p.`id`) AS `quotes`,
				(SELECT COUNT(*) FROM `#__cbx_order` AS o WHERE o.`author_party_id` = p.`id` AND ".ConfigboxCommerce2Provisional::sqlVisible('o.').") AS `orders`
			FROM `#__cbx_party_relationship` AS r
			JOIN `#__cbx_party` AS p ON p.`id` = r.`from_party_id`
			WHERE r.`to_party_id` = :company AND r.`relation` = 'works_at' AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
			ORDER BY (r.`partner_role` = 'supervisor') DESC, p.`display_name`, r.`id`", array('company' => (int) $partner->party_id));
		$rows = (array) $db->loadObjectList();

		$platform = KenedoPlatform::p();

		foreach ($rows as $row) {
			$row->role = ((string) $row->partner_role === self::ROLE_SUPERVISOR) ? self::ROLE_SUPERVISOR : self::ROLE_EMPLOYEE;
			$row->quotes = (int) $row->quotes;
			$row->orders = (int) $row->orders;
			// Not every host keeps the last sign-in (getUserLastSignIn() is optional); without it, a dash.
			$row->last_sign_in = ((int) $row->platform_user_id > 0 && method_exists($platform, 'getUserLastSignIn')) ? (string) $platform->getUserLastSignIn((int) $row->platform_user_id) : '';
		}

		return $rows;
	}

	/**
	 * @param int $partnerPartyId The partner's organization party
	 * @param int $exceptPartyId  Not counting this person
	 * @return int The ACTIVE supervisors
	 */
	public static function countActiveSupervisors($partnerPartyId, $exceptPartyId = 0) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_party_relationship`
			WHERE `to_party_id` = :company AND `relation` = 'works_at' AND `partner_role` = 'supervisor' AND `suspended_at` IS NULL
			AND (`valid_to` IS NULL OR `valid_to` > UTC_TIMESTAMP()) AND `from_party_id` != :except",
			array('company' => (int) $partnerPartyId, 'except' => (int) $exceptPartyId));
		return (int) $db->loadResult();
	}

	// ================================================================================================
	// Changing - the rules, shared by the supervisor's tab and the back office
	// ================================================================================================

	/**
	 * The relation of a colleague in this partner - or a refusal.
	 *
	 * @param object $partner
	 * @param int    $memberPartyId
	 * @return object
	 * @throws KenedoValidationException
	 */
	protected static function relationIn($partner, $memberPartyId) {

		self::flushCache();
		$relation = self::getRelation($memberPartyId);

		if (!$relation || (int) $relation->partner_id !== (int) $partner->id) {
			throw new KenedoValidationException(KText::_('PARTNER_TEAM_NOT_A_COLLEAGUE', 'That person does not work for your company.'));
		}

		return $relation;
	}

	/**
	 * Whether taking this person's supervision away would leave a partner that has an active supervisor
	 * without one.
	 *
	 * @param object $partner
	 * @param object $relation
	 * @return bool
	 */
	protected static function isLastSupervisor($partner, $relation) {
		return (string) $relation->partner_role === self::ROLE_SUPERVISOR && empty($relation->suspended_at)
			&& self::countActiveSupervisors((int) $partner->party_id, (int) $relation->from_party_id) === 0;
	}

	/**
	 * Gives a colleague a role. Refused when it would leave the partner without an active supervisor.
	 *
	 * @param int    $partnerId
	 * @param int    $memberPartyId
	 * @param string $role         employee | supervisor
	 * @param int    $actorPartyId For the webhook's byPartyId (0: the store)
	 * @throws KenedoValidationException
	 */
	public static function setRole($partnerId, $memberPartyId, $role, $actorPartyId = 0) {

		$partner = ConfigboxCommerce2Partner::getPartner($partnerId);

		if (!$partner || $partner->company_type !== ConfigboxCommerce2Company::TYPE_SALES_PARTNER) {
			throw new KenedoValidationException(KText::_('PARTNER_TEAM_NOT_A_PARTNER', 'That company is no sales partner.'));
		}

		if (!isset(self::getRoles()[(string) $role])) {
			throw self::fieldIssue('colleague_role', KText::_('PARTNER_TEAM_ROLE_INVALID', 'Please choose a role: employee or supervisor.'));
		}

		$relation = self::relationIn($partner, $memberPartyId);

		if ($role !== self::ROLE_SUPERVISOR && self::isLastSupervisor($partner, $relation)) {
			throw self::fieldIssue('colleague_role', KText::_('PARTNER_TEAM_LAST_SUPERVISOR', 'Your company needs at least one supervisor. Make somebody else supervisor first.'));
		}

		$stored = ($role === self::ROLE_SUPERVISOR) ? self::ROLE_SUPERVISOR : null;

		if ((string) $relation->partner_role === (string) $stored) {
			return;
		}

		$before = ConfigboxApiRepresentation::get('member', (int) $relation->id);

		// Spelled out: the employee's role is NULL, which updateObject() leaves alone.
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_party_relationship` SET `partner_role` = :role, `updated_at` = :now WHERE `id` = :id",
			array('role' => $stored, 'now' => KenedoTimeHelper::getFormattedOnly('now', 'datetime'), 'id' => (int) $relation->id));
		$db->query();

		self::flushCache();

		$changes = ConfigboxWebhookEvents::diff($before, ConfigboxApiRepresentation::get('member', (int) $relation->id));
		if ($changes) {
			ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::MEMBER_CHANGED, (int) $relation->id, $changes, array('byPartyId' => (int) $actorPartyId));
		}

		KLog::log('Party '.(int) $memberPartyId.' is '.$role.' at sales partner '.(int) $partner->id.' now (changed by '.($actorPartyId ? 'party '.(int) $actorPartyId : 'the store').').', 'info');
	}

	/**
	 * Suspends a colleague or lifts it. Suspending is refused for the partner's last active supervisor.
	 *
	 * @param int  $partnerId
	 * @param int  $memberPartyId
	 * @param bool $suspended
	 * @param int  $actorPartyId 0: the store
	 * @throws KenedoValidationException
	 */
	public static function setSuspended($partnerId, $memberPartyId, $suspended, $actorPartyId = 0) {

		$partner = ConfigboxCommerce2Partner::getPartner($partnerId);

		if (!$partner) {
			throw new KenedoValidationException(KText::_('PARTNER_TEAM_NOT_A_PARTNER', 'That company is no sales partner.'));
		}

		$relation = self::relationIn($partner, $memberPartyId);

		if ($suspended == !empty($relation->suspended_at)) {
			return;
		}

		if ($suspended && self::isLastSupervisor($partner, $relation)) {
			throw new KenedoValidationException(KText::_('PARTNER_TEAM_LAST_SUPERVISOR_SUSPEND', 'Your company needs at least one active supervisor - this one cannot be suspended.'));
		}

		ConfigboxCommerce2Mandate::setSuspension($relation, (bool) $suspended, (int) $actorPartyId);
		self::flushCache();

		KLog::log('Party '.(int) $memberPartyId.' at sales partner '.(int) $partner->id.' was '.($suspended ? 'suspended' : 'reactivated').' by '.($actorPartyId ? 'party '.(int) $actorPartyId : 'the store').'.', 'info');
	}

	// ================================================================================================
	// What a supervisor does
	// ================================================================================================

	/**
	 * @param int $actorPartyId
	 * @return object The supervisor's partner (approved)
	 * @throws KenedoValidationException
	 */
	public static function assertSupervisor($actorPartyId) {

		self::flushCache();
		$partner = ConfigboxCommerce2Partner::getApprovedPartnerForParty($actorPartyId);

		if (!$partner || !self::isSupervisor($actorPartyId)) {
			throw new KenedoValidationException(KText::_('PARTNER_TEAM_SUPERVISOR_ONLY', 'Only a supervisor of your company can do this.'));
		}

		return $partner;
	}

	/**
	 * @param int $actorPartyId
	 * @param int $memberPartyId
	 * @return object The partner
	 * @throws KenedoValidationException
	 */
	protected static function assertMayActOn($actorPartyId, $memberPartyId) {

		$partner = self::assertSupervisor($actorPartyId);

		if ((int) $actorPartyId === (int) $memberPartyId) {
			throw new KenedoValidationException(KText::_('PARTNER_TEAM_NOT_YOURSELF', 'You cannot do this to your own account.'));
		}

		self::relationIn($partner, $memberPartyId);

		return $partner;
	}

	/**
	 * A supervisor changes a colleague's role.
	 *
	 * @param int    $actorPartyId
	 * @param int    $memberPartyId
	 * @param string $role
	 * @throws KenedoValidationException
	 */
	public static function changeRole($actorPartyId, $memberPartyId, $role) {
		$partner = self::assertMayActOn($actorPartyId, $memberPartyId);
		self::setRole((int) $partner->id, $memberPartyId, $role, (int) $actorPartyId);
	}

	/**
	 * A supervisor suspends a colleague: signed out, no sign-in, API keys and AI agents refused, until
	 * reactivated. Nothing is deleted.
	 *
	 * @param int $actorPartyId
	 * @param int $memberPartyId
	 * @throws KenedoValidationException
	 */
	public static function suspend($actorPartyId, $memberPartyId) {
		$partner = self::assertMayActOn($actorPartyId, $memberPartyId);
		self::setSuspended((int) $partner->id, $memberPartyId, true, (int) $actorPartyId);
	}

	/**
	 * @param int $actorPartyId
	 * @param int $memberPartyId
	 * @throws KenedoValidationException
	 */
	public static function reactivate($actorPartyId, $memberPartyId) {
		$partner = self::assertMayActOn($actorPartyId, $memberPartyId);
		self::setSuspended((int) $partner->id, $memberPartyId, false, (int) $actorPartyId);
	}

	/**
	 * How many quotes and orders go to the supervisor when this colleague is taken out - the condition
	 * remove() moves by.
	 *
	 * @param int $memberPartyId
	 * @return int[] quotes, orders
	 */
	public static function getHandoverCounts($memberPartyId) {

		$db = KenedoPlatform::getDb();
		$out = array();

		foreach (array('quotes' => '#__cbx_quote', 'orders' => '#__cbx_order') as $key => $table) {
			$db->setPreparedQuery("SELECT COUNT(*) FROM `".$table."` WHERE `author_party_id` = :member".(($table === '#__cbx_order') ? " AND ".ConfigboxCommerce2Provisional::sqlVisible() : ''), array('member' => (int) $memberPartyId));
			$out[$key] = (int) $db->loadResult();
		}

		return $out;
	}

	/**
	 * What the confirmation of "Remove" says.
	 *
	 * @param string $name
	 * @param int[]  $counts getHandoverCounts()
	 * @return string
	 */
	public static function describeRemoval($name, array $counts) {

		$what = ConfigboxCommerce2Mandate::describeCounts($counts);
		$text = sprintf(KText::_('PARTNER_TEAM_REMOVE_CONFIRM_LEAD', 'Take %s out of your company?'), $name);

		$text .= ' '.(($what !== '')
			? sprintf(KText::_('PARTNER_TEAM_REMOVE_CONFIRM_MOVE', 'Their %s move to you and stay with the company. They still show who made them.'), $what)
			: KText::_('COMMERCE2_COMPANY_REMOVE_CONFIRM_NOTHING', 'They have no quotes or orders yet.'));

		return $text.' '.KText::_('PARTNER_TEAM_REMOVE_CONFIRM_ACCESS', 'Their API keys and AI agent connections are switched off. Their shop login stays theirs, without access to the partner area.');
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
	 */
	public static function remove($actorPartyId, $memberPartyId) {

		$partner = self::assertMayActOn($actorPartyId, $memberPartyId);
		$relation = self::relationIn($partner, $memberPartyId);

		if (self::isLastSupervisor($partner, $relation)) {
			throw new KenedoValidationException(KText::_('PARTNER_TEAM_LAST_SUPERVISOR', 'Your company needs at least one supervisor. Make somebody else supervisor first.'));
		}

		return self::handOverAndRemove($partner, $relation, (int) $actorPartyId, (int) $actorPartyId);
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
	 */
	public static function removeByStaff($partnerId, $memberPartyId, $staffUserId) {

		$partner = ConfigboxCommerce2Partner::getPartner($partnerId);

		if (!$partner || $partner->company_type !== ConfigboxCommerce2Company::TYPE_SALES_PARTNER) {
			return null;
		}

		self::flushCache();
		$relation = self::getRelation($memberPartyId);

		if (!$relation || (int) $relation->partner_id !== (int) $partner->id) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `from_party_id` FROM `#__cbx_party_relationship`
			WHERE `to_party_id` = :company AND `relation` = 'works_at' AND `partner_role` = 'supervisor' AND `suspended_at` IS NULL
			AND (`valid_to` IS NULL OR `valid_to` > UTC_TIMESTAMP()) AND `from_party_id` != :member ORDER BY `id` LIMIT 1",
			array('company' => (int) $partner->party_id, 'member' => (int) $memberPartyId));
		$receiverPartyId = (int) $db->loadResult();

		if (!$receiverPartyId) {
			return null;
		}

		$counts = self::handOverAndRemove($partner, $relation, $receiverPartyId, 0);

		KLog::log('Back-office user '.(int) $staffUserId.' removed party '.(int) $memberPartyId.' from sales partner '.(int) $partner->id.'; their quotes and orders went to supervisor party '.$receiverPartyId.'.', 'info');

		return $counts;
	}

	/**
	 * The hand-over itself.
	 *
	 * @param object $partner
	 * @param object $relation        getRelation() row of the leaver
	 * @param int    $receiverPartyId Who gets their quotes and orders
	 * @param int    $actorPartyId    For the webhook (0: the store)
	 * @return int[] quotes, orders
	 */
	protected static function handOverAndRemove($partner, $relation, $receiverPartyId, $actorPartyId) {

		$memberPartyId = (int) $relation->from_party_id;
		$counts = self::getHandoverCounts($memberPartyId);
		$before = ConfigboxApiRepresentation::get('member', (int) $relation->id);
		$memberCbUserIds = ConfigboxCommerce2Party::getCbUserIdsForParty($memberPartyId);
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		$db = KenedoPlatform::getDb();
		$db->startTransaction();

		try {

			foreach (array('#__cbx_quote', '#__cbx_order') as $table) {

				$db->setPreparedQuery("UPDATE `".$table."` SET `handed_over_from_party_id` = :member, `handed_over_at` = :now WHERE `handed_over_from_party_id` IS NULL AND `author_party_id` = :member2",
					array('member' => $memberPartyId, 'now' => $now, 'member2' => $memberPartyId));
				$db->query();

				$db->setPreparedQuery("UPDATE `".$table."` SET `author_party_id` = :receiver WHERE `author_party_id` = :member",
					array('receiver' => (int) $receiverPartyId, 'member' => $memberPartyId));
				$db->query();
			}

			$db->setPreparedQuery("DELETE FROM `#__cbx_party_relationship` WHERE `id` = :id", array('id' => (int) $relation->id));
			$db->query();

			$db->setPreparedQuery("DELETE FROM `#__cbx_company_user` WHERE `party_id` = :person AND `company_id` = :company", array('person' => $memberPartyId, 'company' => (int) $partner->id));
			$db->query();

			$db->commitTransaction();
		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		self::flushCache();
		ConfigboxCommerce2Partner::flushCache();
		ConfigboxAgentAccess::flushCache();

		ConfigboxCommerce2Mandate::endMachineAccessOf($memberCbUserIds);

		KLog::log('Party '.$memberPartyId.' left sales partner '.(int) $partner->id.': '.$counts['quotes'].' quote(s) and '.$counts['orders'].' order(s) went to party '.(int) $receiverPartyId.'; their API keys and agent connections were revoked.', 'info');

		ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::MEMBER_REMOVED, (int) $relation->id, array(), array('byPartyId' => (int) $actorPartyId), 'removed', $before);

		return $counts;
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
	 */
	public static function invite($actorPartyId, array $input) {

		$partner = self::assertSupervisor($actorPartyId);
		$email = trim((string) ($input['email'] ?? ''));

		// Somebody who works here already needs no invitation.
		$existing = ConfigboxInvitationHelper::findAccountWithoutLinking($email);
		if ($existing) {
			$partyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser($existing, false);
			$other = $partyId ? ConfigboxCommerce2Partner::getPartnerForParty($partyId) : null;
			if ($other && (int) $other->id === (int) $partner->id) {
				throw self::fieldIssue('email', sprintf(KText::_('PARTNER_TEAM_INVITE_ALREADY_HERE', '%s works for your company already.'), $email));
			}
			if ($other) {
				throw self::fieldIssue('email', KText::_('PARTNER_TEAM_INVITE_ELSEWHERE', 'That person works for another sales partner. The store can move them.'));
			}
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `display_name` FROM `#__cbx_party` WHERE `id` = :id", array('id' => (int) $actorPartyId));
		$actorName = (string) $db->loadResult();

		$role = (string) ($input['role'] ?? self::ROLE_EMPLOYEE);

		return ConfigboxInvitationHelper::invite(array(
			'email'        => $email,
			'first_name'   => (string) ($input['first_name'] ?? ''),
			'last_name'    => (string) ($input['last_name'] ?? ''),
			'language_tag' => (string) ($input['language_tag'] ?? KText::getLanguageTag()),
			'kind'         => ConfigboxInvitationHelper::KIND_SALES_PARTNER,
			'company_id'   => (int) $partner->id,
			'role'         => isset(self::getRoles()[$role]) ? $role : self::ROLE_EMPLOYEE,
			'note'         => (string) ($input['note'] ?? ''),
		), 0, $actorName, (int) $actorPartyId);
	}

	/**
	 * The invitations a supervisor's company sent that are still open - for the Company tab.
	 *
	 * @param int $partnerId
	 * @return object[]
	 */
	public static function getOpenInvitations($partnerId) {

		$open = array();

		foreach (ConfigboxInvitationHelper::getInvitationsOfCompany((int) $partnerId) as $invitation) {
			if (ConfigboxInvitationHelper::isOpen($invitation)) {
				$open[] = $invitation;
			}
		}

		return $open;
	}

	/**
	 * Somebody a supervisor invited joins the company - or, where the store wants to decide, waits under
	 * Account requests for the partner (a pending employee record naming it).
	 *
	 * @param object $invitation
	 * @param int    $cbUserId
	 * @return string joined | pending
	 */
	public static function joinFromInvitation($invitation, $cbUserId) {

		$partnerId = (int) $invitation->company_id;

		if (!empty($invitation->invited_by_party_id) && self::invitesNeedApproval()) {

			$personPartyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser($cbUserId);
			$partner = ConfigboxCommerce2Partner::getPartner($partnerId);
			$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
			$info = array('application_note' => sprintf(KText::_('PARTNER_TEAM_REQUEST_NOTE', 'Invited by %1$s, supervisor of %2$s.'), (string) $invitation->invited_by_name, $partner ? (string) $partner->company_name : ''));
			// The role the supervisor chose - given once the store approves them (ConfigboxCommerce2Partner::decideEmployee()).
			if ((string) $invitation->role === self::ROLE_SUPERVISOR) {
				$info['partner_role'] = self::ROLE_SUPERVISOR;
			}

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("INSERT INTO `#__cbx_company_user`
					(`party_id`, `company_id`, `status`, `request_type`, `company_name`, `company_info`, `requested_at`, `created_at`, `updated_at`)
				VALUES (:party, :company, 'pending', 'sales_partner', :name, :info, :now, :now2, :now3)
				ON DUPLICATE KEY UPDATE `status` = 'pending', `request_type` = 'sales_partner', `company_id` = VALUES(`company_id`), `company_name` = VALUES(`company_name`),
					`company_info` = VALUES(`company_info`), `decision_note` = NULL, `requested_at` = VALUES(`requested_at`), `decided_at` = NULL, `decided_by_user_id` = NULL, `updated_at` = VALUES(`updated_at`)", array(
				'party' => $personPartyId, 'company' => $partnerId, 'name' => $partner ? (string) $partner->company_name : '',
				'info' => json_encode($info, JSON_UNESCAPED_UNICODE), 'now' => $now, 'now2' => $now, 'now3' => $now,
			));
			$db->query();

			ConfigboxCommerce2Partner::flushCache();
			$employee = ConfigboxCommerce2Partner::getEmployee($personPartyId);

			if ($employee) {
				ConfigboxCommerce2PartnerMail::notifyStoreOfApplication((int) $employee->id);
				ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::ACCOUNT_REQUEST_CREATED, (int) $employee->id, array(), array(), $now);
			}

			return 'pending';
		}

		ConfigboxCommerce2Partner::addPersonByCbUser($partnerId, $cbUserId);

		if ((string) $invitation->role === self::ROLE_SUPERVISOR) {
			$personPartyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser($cbUserId);
			self::flushCache();
			$relation = self::getRelation($personPartyId);
			if ($relation && (int) $relation->partner_id === $partnerId) {
				$db = KenedoPlatform::getDb();
				$db->setPreparedQuery("UPDATE `#__cbx_party_relationship` SET `partner_role` = 'supervisor' WHERE `id` = :id", array('id' => (int) $relation->id));
				$db->query();
				self::flushCache();
			}
		}

		return 'joined';
	}

	/**
	 * @param string $field
	 * @param string $message
	 * @return KenedoValidationException
	 */
	protected static function fieldIssue($field, $message) {
		return new KenedoValidationException($message, array(array('field' => $field, 'label' => $field, 'message' => $message)));
	}

}
