<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxCommerce2Mandate — who may commit how much, and what happens above that.
 * =================================================================================
 *
 * A binding act (accepting a quote, placing an order) is checked against the MANDATE of whoever
 * does it. A mandate has up to three ceilings, and the lowest one that is set applies:
 *
 *   the connection's     `#__configbox_api_tokens.order_limit_net` - what the customer allowed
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
 * @see Commerce2QuoteService::accept()
 * @see ConfigboxStorefrontCommerceHelper
 * @see docs/internal/specs/com_configbox_agentic_procurement_spec.md §2.8
 */
class ConfigboxCommerce2Mandate {

	const ROLE_BUYER    = 'buyer';
	const ROLE_APPROVER = 'approver';
	const ROLE_ADMIN    = 'admin';

	const APPROVAL_PENDING  = 'pending';
	const APPROVAL_APPROVED = 'approved';
	const APPROVAL_DECLINED = 'declined';

	/** The ceiling of the connection acting in this request, or null. Set by the MCP transport. */
	protected static $connectionLimit = null;

	/** What the connection acting in this request may order per calendar month, or null. */
	protected static $connectionMonthLimit = null;

	/** @var array[] Every mail of this request, for the test seam: to, subject, body, sent. */
	public static $dispatched = array();

	/** @var array party id => membership|null */
	protected static $memoMembership = array();

	// ================================================================================================
	// The connection
	// ================================================================================================

	/**
	 * The transport's handover: the per-order ceiling of the token acting in this request.
	 *
	 * @param float|string|null $limitNet null = this connection has no ceiling of its own.
	 * @return void
	 */
	public static function setConnectionLimit($limitNet) {
		self::$connectionLimit = ($limitNet === null || $limitNet === '') ? null : round((float) $limitNet, 4);
	}

	/** @return float|null */
	public static function getConnectionLimit() {
		return self::$connectionLimit;
	}

	/**
	 * The transport's handover: what the connection acting in this request may order per calendar month.
	 *
	 * @param float|string|null $limitNet null = no monthly limit.
	 * @return void
	 */
	public static function setConnectionMonthLimit($limitNet) {
		self::$connectionMonthLimit = ($limitNet === null || $limitNet === '') ? null : round((float) $limitNet, 4);
	}

	/** @return float|null */
	public static function getConnectionMonthLimit() {
		return self::$connectionMonthLimit;
	}

	/**
	 * @param mixed $value What a form, a CLI option or a tool argument carried.
	 * @return float|null A ceiling, or null for "none". Zero and below mean none as well - a ceiling of
	 *                    nothing is "may not order", which is what leaving the order scope out says.
	 */
	public static function normaliseLimit($value) {

		if ($value === null) {
			return null;
		}

		$value = str_replace(',', '.', trim((string) $value));

		if ($value === '' || !is_numeric($value) || (float) $value <= 0) {
			return null;
		}

		return round((float) $value, 2);
	}

	/**
	 * A refusal that names the field it is about - the company tab's forms mark it under that field
	 * (configbox/formissues), a tool gets the same sentence.
	 *
	 * @param string $field The form's field name (company_name, member_email, member_role, order_limit_net...)
	 * @param string $message
	 * @return KenedoValidationException
	 */
	protected static function fieldIssue($field, $message) {
		return new KenedoValidationException($message, array(array('field' => $field, 'label' => $field, 'message' => $message)));
	}

	// ================================================================================================
	// Buying companies
	// ================================================================================================

	/**
	 * @return string[] role => label
	 */
	public static function getRoles() {
		return array(
			self::ROLE_BUYER    => KText::_('COMMERCE2_COMPANY_ROLE_BUYER', 'Buyer'),
			self::ROLE_APPROVER => KText::_('COMMERCE2_COMPANY_ROLE_APPROVER', 'Approver'),
			self::ROLE_ADMIN    => KText::_('COMMERCE2_COMPANY_ROLE_ADMIN', 'Administrator'),
		);
	}

	/**
	 * A person's membership in a buying company.
	 *
	 * @param int $partyId
	 * @return object|null relationship row plus company_name: id, from_party_id, to_party_id (the
	 *                     company), role, order_limit_net, order_limit_month_net, company_name
	 */
	public static function getMembership($partyId) {

		$partyId = (int) $partyId;

		if ($partyId === 0) {
			return null;
		}

		if (!array_key_exists($partyId, self::$memoMembership)) {

			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT r.*, c.`display_name` AS `company_name`
				FROM `#__cbx_party_relationship` AS r
				JOIN `#__cbx_party` AS c ON c.`id` = r.`to_party_id`
				WHERE r.`from_party_id` = ".$partyId." AND r.`relation` = 'works_at' AND r.`role` IS NOT NULL
				AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
				ORDER BY r.`is_primary` DESC, r.`id` LIMIT 1");
			$row = $db->loadObject();

			self::$memoMembership[$partyId] = $row ? $row : null;
		}

		return self::$memoMembership[$partyId];
	}

	/** Forget what was read - after a membership changed. */
	public static function flushCache() {
		self::$memoMembership = array();
	}

	/**
	 * The members of a buying company.
	 *
	 * @param int $companyPartyId
	 * @return object[] relationship rows plus display_name, email
	 */
	public static function getMembers($companyPartyId) {

		$db = KenedoPlatform::getDb();
		// The e-mail: the party's own, or - for somebody with a login - the account's.
		$db->setQuery("SELECT r.*, p.`display_name`, COALESCE(NULLIF(p.`email`, ''),
				(SELECT u.`billing_email` FROM `#__configbox_users` AS u WHERE u.`platform_user_id` = p.`platform_user_id` AND u.`is_temporary` = 0 ORDER BY u.`id` LIMIT 1)) AS `email`
			FROM `#__cbx_party_relationship` AS r
			JOIN `#__cbx_party` AS p ON p.`id` = r.`from_party_id`
			WHERE r.`to_party_id` = ".(int) $companyPartyId." AND r.`relation` = 'works_at' AND r.`role` IS NOT NULL
			AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
			ORDER BY FIELD(r.`role`, 'admin', 'approver', 'buyer'), p.`display_name`, r.`id`");
		$rows = $db->loadObjectList();

		return $rows ? $rows : array();
	}

	/**
	 * The other members of the person's buying company - whose quotes and orders the person sees.
	 *
	 * @param int $partyId
	 * @return int[] Party ids, without the person. Empty when the person is in no buying company.
	 */
	public static function getColleagueIds($partyId) {

		$membership = self::getMembership($partyId);

		if (!$membership) {
			return array();
		}

		$ids = array();

		foreach (self::getMembers((int) $membership->to_party_id) as $member) {
			if ((int) $member->from_party_id !== (int) $partyId) {
				$ids[] = (int) $member->from_party_id;
			}
		}

		return $ids;
	}

	/**
	 * Found a buying company: the organization party, with the founder as its administrator.
	 *
	 * @param int    $founderPartyId
	 * @param string $name
	 * @param string $taxId
	 * @return int The company's party id.
	 * @throws KenedoValidationException
	 */
	public static function createCompany($founderPartyId, $name, $taxId = '') {

		$founderPartyId = (int) $founderPartyId;
		$name = trim((string) $name);

		// The VAT ID follows the store's customer fields ("Account" column): left out where they hide it,
		// needed where they require it. Every problem is named at once, on its field.
		$taxMode = ConfigboxStorefrontCommerceHelper::getAccountFieldModes()['tax_id'];
		if ($taxMode === 'hidden') {
			$taxId = '';
		}

		$problems = array();
		if ($name === '') {
			$message = KText::_('COMMERCE2_COMPANY_NAME_NEEDED', 'Please enter the company\'s name.');
			$problems[] = array('field' => 'company_name', 'label' => 'company_name', 'message' => $message);
		}
		if ($taxMode === 'required' && trim((string) $taxId) === '') {
			$message = KText::_('COMMERCE2_FIELD_ISSUE_REQUIRED', 'Fill in this field.');
			$problems[] = array('field' => 'company_tax_id', 'label' => 'company_tax_id', 'message' => $message);
		}
		if ($problems) {
			throw new KenedoValidationException($problems[0]['message'], $problems);
		}

		if (self::getMembership($founderPartyId)) {
			throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_ALREADY_MEMBER', 'You already belong to a company account.'));
		}

		if (ConfigboxCommerce2Partner::getPartnerForParty($founderPartyId)) {
			throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_IS_PARTNER', 'Your account belongs to a sales partner. A company account is for companies that buy for themselves.'));
		}

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		$db->startTransaction();

		try {

			$party = new stdClass();
			$party->id = null;
			$party->kind = 'organization';
			$party->display_name = mb_substr($name, 0, 255);
			$party->tax_id = (trim((string) $taxId) !== '') ? mb_substr(trim((string) $taxId), 0, 64) : null;
			$party->is_anonymous = '0';
			$party->created_at = $now;
			$party->updated_at = $now;
			$db->insertObject('#__cbx_party', $party, 'id');

			$companyId = (int) $party->id;

			// The company record the back office keeps - a direct customer, with the party made above.
			$profile = new stdClass();
			$profile->party_id = $companyId;
			$profile->company_name = $party->display_name;
			$profile->tax_id = $party->tax_id;
			ConfigboxCommerce2Company::create(ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER, $profile);

			self::insertMembership($founderPartyId, $companyId, self::ROLE_ADMIN, null, null);

			$db->commitTransaction();
		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		self::flushCache();

		return $companyId;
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
	 */
	public static function saveMember($actorPartyId, $email, $role, $orderLimitNet = null, $orderLimitMonthNet = null, $agentsAllowed = null, $memberPartyId = 0) {

		$company = self::assertAdmin($actorPartyId);
		$memberPartyId = (int) $memberPartyId;

		if ($memberPartyId) {

			$existing = self::getMembership($memberPartyId);

			if (!$existing || (int) $existing->to_party_id !== (int) $company->to_party_id) {
				throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NOT_A_MEMBER', 'That person does not belong to your company account.'));
			}
		}
		else {

			$email = trim((string) $email);
			$db = KenedoPlatform::getDb();

			// By the ACCOUNT's address - the party of somebody with a login is made on demand.
			$db->setPreparedQuery("SELECT `id` FROM `#__configbox_users`
				WHERE `billing_email` = :email AND `platform_user_id` IS NOT NULL AND `platform_user_id` != 0 AND `is_temporary` = 0
				ORDER BY `id` LIMIT 1", array('email' => $email));
			$memberCbUserId = (int) $db->loadResult();
			if ($email !== '' && $memberCbUserId && ConfigboxGuestAccount::isConfirmed($memberCbUserId) == false) {
				throw self::fieldIssue('member_email', ConfigboxGuestAccount::getNotConfirmedMessage());
			}
			$memberPartyId = ($email !== '' && $memberCbUserId) ? (int) ConfigboxCommerce2Party::getPartyIdForCbUser($memberCbUserId) : 0;

			if ($email === '' || !$memberPartyId) {
				throw self::fieldIssue('member_email', sprintf(KText::_('COMMERCE2_COMPANY_NO_ACCOUNT', 'There is no shop account with the address %s. Your colleague registers in the shop first; then you can add them here.'), $email));
			}

			$existing = self::getMembership($memberPartyId);

			if ($existing && (int) $existing->to_party_id !== (int) $company->to_party_id) {
				throw self::fieldIssue('member_email', KText::_('COMMERCE2_COMPANY_MEMBER_ELSEWHERE', 'That person already belongs to another company account.'));
			}

			if (ConfigboxCommerce2Partner::getPartnerForParty($memberPartyId)) {
				throw self::fieldIssue('member_email', KText::_('COMMERCE2_COMPANY_MEMBER_IS_PARTNER', 'That person belongs to a sales partner and cannot join a company account.'));
			}
		}

		return self::setMemberMandate((int) $company->to_party_id, $memberPartyId, $role, $orderLimitNet, $orderLimitMonthNet, $agentsAllowed, (int) $actorPartyId);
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
	 */
	public static function setMemberMandate($companyPartyId, $memberPartyId, $role, $orderLimitNet = null, $orderLimitMonthNet = null, $agentsAllowed = null, $actorPartyId = 0) {

		$companyPartyId = (int) $companyPartyId;
		$memberPartyId = (int) $memberPartyId;
		$role = (string) $role;
		$issues = array();

		if (!isset(self::getRoles()[$role])) {
			$issues[] = array('field' => 'member_role', 'label' => 'member_role', 'message' => KText::_('COMMERCE2_COMPANY_ROLE_INVALID', 'Please choose a role: buyer, approver or administrator.'));
		}

		foreach (array('order_limit_net' => $orderLimitNet, 'order_limit_month_net' => $orderLimitMonthNet) as $field => $value) {
			if ($value !== null && trim((string) $value) !== '' && self::normaliseLimit($value) === null) {
				$issues[] = array('field' => $field, 'label' => $field, 'message' => ($field === 'order_limit_net')
					? KText::_('COMMERCE2_COMPANY_LIMIT_ORDER_INVALID', 'Please enter the limit per order as an amount above zero, or leave the field empty for no limit.')
					: KText::_('COMMERCE2_COMPANY_LIMIT_MONTH_INVALID', 'Please enter the limit per month as an amount above zero, or leave the field empty for no limit.'));
			}
		}

		if ($agentsAllowed !== null && $agentsAllowed !== '' && !in_array((string) $agentsAllowed, array('0', '1'), true)) {
			$issues[] = array('field' => 'agents_allowed', 'label' => 'agents_allowed', 'message' => KText::_('COMMERCE2_COMPANY_AGENTS_INVALID', 'Please choose whether this person may set up AI agents.'));
		}

		$existing = self::getMembership($memberPartyId);

		if ($existing && (int) $existing->to_party_id !== $companyPartyId) {
			$existing = null;
		}

		// The company keeps at least one administrator - otherwise nobody could ever change it again.
		if ($existing && $existing->role === self::ROLE_ADMIN && empty($existing->suspended_at) && $role !== self::ROLE_ADMIN && isset(self::getRoles()[$role]) && self::countAdmins($companyPartyId) < 2) {
			$issues[] = array('field' => 'member_role', 'label' => 'member_role', 'message' => KText::_('COMMERCE2_COMPANY_LAST_ADMIN', 'A company account needs at least one administrator.'));
		}

		if ($issues) {
			throw new KenedoValidationException($issues[0]['message'], $issues);
		}

		$limit = self::normaliseLimit($orderLimitNet);
		$monthLimit = self::normaliseLimit($orderLimitMonthNet);
		$db = KenedoPlatform::getDb();

		$before = $existing ? ConfigboxApiRepresentation::get('member', (int) $existing->id) : null;

		if ($existing) {

			$allowed = ($agentsAllowed === null || $agentsAllowed === '') ? (int) (isset($existing->agents_allowed) ? $existing->agents_allowed : 1) : (int) $agentsAllowed;

			// Spelled out: taking a limit OFF has to write NULL, which updateObject() leaves alone.
			$db->setPreparedQuery("UPDATE `#__cbx_party_relationship` SET
					`role` = :role,
					`order_limit_net` = :limitNet,
					`order_limit_month_net` = :monthNet,
					`agents_allowed` = :allowed,
					`updated_at` = :now
				WHERE `id` = :id", array(
				'role'     => $role,
				'limitNet' => $limit,
				'monthNet' => $monthLimit,
				'allowed'  => $allowed ? 1 : 0,
				'now'      => KenedoTimeHelper::getFormattedOnly('now', 'datetime'),
				'id'       => (int) $existing->id,
			));
			$db->query();
		}
		else {
			self::insertMembership($memberPartyId, $companyPartyId, $role, $limit, $monthLimit, ($agentsAllowed === null || $agentsAllowed === '') ? 1 : (int) $agentsAllowed);
		}

		self::flushCache();
		ConfigboxAgentAccess::flushCache();

		$membership = self::getMembership($memberPartyId);

		if ($before) {
			$changes = ConfigboxWebhookEvents::diff($before, ConfigboxApiRepresentation::get('member', (int) $membership->id));
			if ($changes) {
				ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::MEMBER_CHANGED, (int) $membership->id, $changes, array('byPartyId' => (int) $actorPartyId));
			}
		}
		else {
			ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::MEMBER_ADDED, (int) $membership->id, array(), array('byPartyId' => (int) $actorPartyId), 'added');
		}

		return $membership;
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
	 */
	public static function setMemberMandateByStaff($companyId, $memberPartyId, $role, $orderLimitNet, $orderLimitMonthNet, $agentsAllowed, $staffUserId) {

		$company = ConfigboxCommerce2Company::getCompany((int) $companyId);

		if (!$company) {
			throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NOT_FOUND', 'That company could not be found.'));
		}

		if ($company->company_type === ConfigboxCommerce2Company::TYPE_SALES_PARTNER) {
			throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_PARTNER_NO_ROLES', 'The employees of a sales partner have no roles or order limits.'));
		}

		$before = self::getMembership((int) $memberPartyId);

		if (!$before || (int) $before->to_party_id !== (int) $company->party_id) {
			throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NOT_A_MEMBER_STAFF', 'That person does not belong to this company.'));
		}

		$after = self::setMemberMandate((int) $company->party_id, (int) $memberPartyId, $role, $orderLimitNet, $orderLimitMonthNet, $agentsAllowed);

		$describe = function($row) {
			return 'role '.$row->role
				.', per order '.(($row->order_limit_net === null) ? 'none' : number_format((float) $row->order_limit_net, 2, '.', ''))
				.', per month '.(($row->order_limit_month_net === null) ? 'none' : number_format((float) $row->order_limit_month_net, 2, '.', ''))
				.', AI agents '.(!isset($row->agents_allowed) || (int) $row->agents_allowed === 1 ? 'allowed' : 'not allowed');
		};

		KLog::log('Back-office user '.(int) $staffUserId.' changed what party '.(int) $memberPartyId.' may do at company '.(int) $company->id.' ("'.$company->company_name.'"): '.$describe($before).' -> '.$describe($after).'.', 'info');

		return $after;
	}

	/**
	 * Take a colleague out of the company - their quotes and orders STAY WITH THE COMPANY.
	 *
	 * The documents of a buying company's member carry the member as author and (for what they bought
	 * themselves) as customer; the company sees them only through the membership (getColleagueIds()).
	 * Deleting the membership alone would make every one of them vanish from the company's lists -
	 * pending approvals and running orders included - while the leaver kept seeing them. So in one
	 * transaction:
	 *
	 *   - the member's quotes and orders go to the administrator who takes them out: author, and
	 *     customer where it was the member (not a sales partner's documents for them).
	 *     `handed_over_from_party_id` / `handed_over_at` keep who made them; `created_by_party_id`
	 *     stays, so what was ordered in a month is still counted as it was;
	 *   - the company's systems (machine access) the member had set up get the administrator as owner;
	 *   - the membership is deleted.
	 *
	 * Then the member's access to the shop through machines ends: their API keys and AI agent
	 * connections (tokens, refresh tokens, codes not yet exchanged) and their personal system
	 * accesses are revoked. Their shop login itself stays theirs - they registered it, the company
	 * did not.
	 *
	 * @param int $actorPartyId
	 * @param int $memberPartyId
	 * @return array quotes, orders: how many went to the administrator
	 * @throws KenedoValidationException
	 */
	public static function removeMember($actorPartyId, $memberPartyId) {

		$company = self::assertAdmin($actorPartyId);
		$member = self::getMembership($memberPartyId);
		$actorPartyId = (int) $actorPartyId;
		$memberPartyId = (int) $memberPartyId;

		if (!$member || (int) $member->to_party_id !== (int) $company->to_party_id) {
			throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NOT_A_MEMBER', 'That person does not belong to your company account.'));
		}

		if ($memberPartyId === $actorPartyId) {
			throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NOT_YOURSELF', 'You cannot do this to your own account.'));
		}

		if ($member->role === self::ROLE_ADMIN && empty($member->suspended_at) && self::countAdmins((int) $company->to_party_id) < 2) {
			throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_LAST_ADMIN', 'A company account needs at least one administrator.'));
		}

		return self::handOverAndRemove($member, $actorPartyId, $actorPartyId);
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
	 */
	public static function removeMemberByStaff($companyId, $memberPartyId, $staffUserId) {

		$company = ConfigboxCommerce2Company::getCompany((int) $companyId);
		$member = self::getMembership((int) $memberPartyId);

		if (!$company || !$member || (int) $member->to_party_id !== (int) $company->party_id) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `from_party_id` FROM `#__cbx_party_relationship`
			WHERE `to_party_id` = ? AND `relation` = 'works_at' AND `role` = 'admin' AND `suspended_at` IS NULL
			AND (`valid_to` IS NULL OR `valid_to` > UTC_TIMESTAMP()) AND `from_party_id` != ?
			ORDER BY `id` LIMIT 1", array((int) $company->party_id, (int) $memberPartyId));
		$receiverPartyId = (int) $db->loadResult();

		if (!$receiverPartyId) {
			throw new KenedoValidationException(sprintf(KText::_('COMMERCE2_COMPANY_REMOVE_NO_ADMIN', 'This person cannot be removed: %s has no other active administrator to take over their quotes and orders. Make somebody else administrator first.'), $company->company_name));
		}

		$counts = self::handOverAndRemove($member, $receiverPartyId, 0);

		KLog::log('Back-office user '.(int) $staffUserId.' removed party '.(int) $memberPartyId.' from company '.(int) $company->id.' ("'.$company->company_name.'"); their quotes and orders went to party '.$receiverPartyId.'.', 'info');

		return $counts;
	}

	/**
	 * The hand-over itself (see removeMember()).
	 *
	 * @param object $member          getMembership() row of the person who leaves
	 * @param int    $receiverPartyId The administrator who takes their quotes and orders
	 * @param int    $actorPartyId    Who does it, for the webhook (0: the store)
	 * @return int[] quotes, orders
	 */
	protected static function handOverAndRemove($member, $receiverPartyId, $actorPartyId) {

		$memberPartyId = (int) $member->from_party_id;
		$companyPartyId = (int) $member->to_party_id;
		$receiverPartyId = (int) $receiverPartyId;

		$before = ConfigboxApiRepresentation::get('member', (int) $member->id);
		$counts = self::getHandoverCounts($memberPartyId);

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$receiverCbUserIds = ConfigboxCommerce2Party::getCbUserIdsForParty($receiverPartyId);
		$memberCbUserIds = ConfigboxCommerce2Party::getCbUserIdsForParty($memberPartyId);

		$db->startTransaction();

		try {

			foreach (array('#__cbx_quote', '#__cbx_order') as $table) {

				// Who made it - written once, so a document handed over twice still names its maker.
				$db->setPreparedQuery("UPDATE `".$table."` SET `handed_over_from_party_id` = :member, `handed_over_at` = :now
					WHERE `handed_over_from_party_id` IS NULL AND (`author_party_id` = :member OR (`customer_party_id` = :member AND `sales_partner_id` IS NULL))",
					array('member' => $memberPartyId, 'now' => $now));
				$db->query();

				$db->setPreparedQuery("UPDATE `".$table."` SET `customer_party_id` = :admin WHERE `customer_party_id` = :member AND `sales_partner_id` IS NULL",
					array('admin' => $receiverPartyId, 'member' => $memberPartyId));
				$db->query();

				$db->setPreparedQuery("UPDATE `".$table."` SET `author_party_id` = :admin WHERE `author_party_id` = :member",
					array('admin' => $receiverPartyId, 'member' => $memberPartyId));
				$db->query();
			}

			// The company's systems they had set up are the company's: the administrator looks after them now.
			if ($memberCbUserIds && $receiverCbUserIds && ConfigboxUpdateHelper::tableExists('#__cbx_machine_access')) {
				$db->setPreparedQuery("UPDATE `#__cbx_machine_access` SET `owner_cb_user_id` = :adminUser, `owner_party_id` = :admin, `updated_at` = :now
					WHERE `company_party_id` = :company AND `kind` != 'personal' AND `owner_cb_user_id` IN (:members)",
					array('adminUser' => (int) reset($receiverCbUserIds), 'admin' => $receiverPartyId, 'now' => $now, 'company' => $companyPartyId, 'members' => $memberCbUserIds));
				$db->query();
			}

			$db->setQuery("DELETE FROM `#__cbx_party_relationship` WHERE `id` = ".(int) $member->id);
			$db->query();

			$db->commitTransaction();
		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		ConfigboxCommerce2Company::unmarkUser($memberPartyId, $companyPartyId);

		self::flushCache();
		ConfigboxAgentAccess::flushCache();

		self::endMachineAccessOf($memberCbUserIds);

		KLog::log('Party '.$memberPartyId.' left company party '.$companyPartyId.': '.$counts['quotes'].' quote(s) and '.$counts['orders'].' order(s) went to administrator party '.$receiverPartyId.'; the person\'s API keys and agent connections were revoked.', 'info');

		ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::MEMBER_REMOVED, (int) $member->id, array(), array('byPartyId' => (int) $actorPartyId), 'removed', $before);

		return $counts;
	}

	/**
	 * How many quotes and orders go to the administrator when this member is taken out of the company
	 * - the same condition removeMember() moves by, so the confirmation never promises another number.
	 *
	 * @param int $memberPartyId
	 * @return int[] quotes, orders
	 */
	public static function getHandoverCounts($memberPartyId) {

		$db = KenedoPlatform::getDb();
		$out = array();

		foreach (array('quotes' => '#__cbx_quote', 'orders' => '#__cbx_order') as $key => $table) {
			$db->setPreparedQuery("SELECT COUNT(*) FROM `".$table."` WHERE (`author_party_id` = :member OR (`customer_party_id` = :member AND `sales_partner_id` IS NULL))".(($table === '#__cbx_order') ? " AND ".ConfigboxCommerce2Provisional::sqlVisible() : ''),
				array('member' => (int) $memberPartyId));
			$out[$key] = (int) $db->loadResult();
		}

		return $out;
	}

	/**
	 * What the confirmation of "Remove" says: where the person's quotes and orders go.
	 *
	 * @param string $name
	 * @param int[]  $counts getHandoverCounts()
	 * @return string
	 */
	public static function describeRemoval($name, array $counts) {

		$what = self::describeCounts($counts);
		$text = sprintf(KText::_('COMMERCE2_COMPANY_REMOVE_CONFIRM_LEAD', 'Take %s out of the company account?'), $name);

		if ($what !== '') {
			$text .= ' '.sprintf(KText::_('COMMERCE2_COMPANY_REMOVE_CONFIRM_MOVE', 'Their %s move to you and stay with the company. They still show who made them.'), $what);
		}
		else {
			$text .= ' '.KText::_('COMMERCE2_COMPANY_REMOVE_CONFIRM_NOTHING', 'They have no quotes or orders yet.');
		}

		return $text.' '.KText::_('COMMERCE2_COMPANY_REMOVE_CONFIRM_ACCESS', 'Their API keys and AI agent connections are switched off. Their shop login stays theirs, without access to the company.');
	}

	/**
	 * "1 quote and 2 orders" - what getHandoverCounts() counted, in words; '' for nothing.
	 *
	 * @param int[] $counts quotes, orders
	 * @return string
	 */
	public static function describeCounts(array $counts) {

		$quotes = (int) $counts['quotes'];
		$orders = (int) $counts['orders'];

		$parts = array();
		if ($quotes) {
			$parts[] = ($quotes === 1) ? KText::_('COMMERCE2_COMPANY_COUNT_QUOTE_ONE', '1 quote') : sprintf(KText::_('COMMERCE2_COMPANY_COUNT_QUOTES', '%s quotes'), $quotes);
		}
		if ($orders) {
			$parts[] = ($orders === 1) ? KText::_('COMMERCE2_COMPANY_COUNT_ORDER_ONE', '1 order') : sprintf(KText::_('COMMERCE2_COMPANY_COUNT_ORDERS', '%s orders'), $orders);
		}

		return implode(KText::_('COMMERCE2_COMPANY_COUNT_AND', ' and '), $parts);
	}

	/**
	 * Ends what lets machines act as these accounts: API keys, AI agent connections (access and
	 * refresh tokens, codes not yet exchanged, their own machine clients) and personal system
	 * accesses. Their company's systems are not theirs and are left alone.
	 *
	 * @param int[] $cbUserIds
	 */
	public static function endMachineAccessOf(array $cbUserIds) {

		$cbUserIds = array_values(array_filter(array_map('intval', $cbUserIds)));

		if (!$cbUserIds) {
			return;
		}

		$db = KenedoPlatform::getDb();

		if (ConfigboxUpdateHelper::tableExists('#__cbx_machine_access')) {
			$db->setPreparedQuery("SELECT `id` FROM `#__cbx_machine_access` WHERE `kind` = 'personal' AND `owner_cb_user_id` IN (:users) AND `status` IN ('active', 'pending')", array('users' => $cbUserIds));
			foreach ((array) $db->loadResultList() as $accessId) {
				try {
					ConfigboxMachineAccess::revoke((int) $accessId, 'store');
				}
				catch (Exception $e) {
					KLog::log('Could not end system access '.(int) $accessId.': '.$e->getMessage(), 'error');
				}
			}
		}

		$db->setPreparedQuery("UPDATE `#__configbox_api_tokens` SET `revoked` = 1 WHERE `cb_user_id` IN (:users) AND `revoked` = 0", array('users' => $cbUserIds));
		$db->query();

		$db->setPreparedQuery("UPDATE `#__configbox_oauth_refresh_tokens` SET `revoked` = 1 WHERE `cb_user_id` IN (:users) AND `revoked` = 0", array('users' => $cbUserIds));
		$db->query();

		$db->setPreparedQuery("UPDATE `#__configbox_oauth_auth_codes` SET `used` = 1 WHERE `cb_user_id` IN (:users) AND `used` = 0", array('users' => $cbUserIds));
		$db->query();

		$db->setPreparedQuery("UPDATE `#__configbox_oauth_clients` SET `revoked` = 1 WHERE `cb_user_id` IN (:users) AND `client_secret_hash` IS NOT NULL", array('users' => $cbUserIds));
		$db->query();
	}

	// ================================================================================================
	// Suspending a member
	// ================================================================================================

	/** @var array platform user id => bool */
	protected static $memoSuspended = array();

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
	 */
	public static function suspendMember($actorPartyId, $memberPartyId) {

		$company = self::assertAdmin($actorPartyId);
		$member = self::getMembership($memberPartyId);

		if (!$member || (int) $member->to_party_id !== (int) $company->to_party_id) {
			throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NOT_A_MEMBER', 'That person does not belong to your company account.'));
		}

		if ((int) $memberPartyId === (int) $actorPartyId) {
			throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NOT_YOURSELF', 'You cannot do this to your own account.'));
		}

		if (!empty($member->suspended_at)) {
			return;
		}

		if ($member->role === self::ROLE_ADMIN && self::countAdmins((int) $company->to_party_id) < 2) {
			throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_LAST_ADMIN_SUSPEND', 'A company account needs at least one active administrator - this one cannot be suspended.'));
		}

		self::setSuspension($member, true, (int) $actorPartyId);

		KLog::log('Party '.(int) $actorPartyId.' suspended party '.(int) $memberPartyId.' at company party '.(int) $company->to_party_id.'.', 'info');
	}

	/**
	 * An administrator of the company lifts a colleague's suspension.
	 *
	 * @param int $actorPartyId
	 * @param int $memberPartyId
	 * @throws KenedoValidationException
	 */
	public static function reactivateMember($actorPartyId, $memberPartyId) {

		$company = self::assertAdmin($actorPartyId);
		$member = self::getMembership($memberPartyId);

		if (!$member || (int) $member->to_party_id !== (int) $company->to_party_id) {
			throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NOT_A_MEMBER', 'That person does not belong to your company account.'));
		}

		if (empty($member->suspended_at)) {
			return;
		}

		self::setSuspension($member, false, (int) $actorPartyId);

		KLog::log('Party '.(int) $actorPartyId.' reactivated party '.(int) $memberPartyId.' at company party '.(int) $company->to_party_id.'.', 'info');
	}

	/**
	 * The store lifts a suspension (the company record's employees list).
	 *
	 * @param int $companyId   The company record (cbx_company).
	 * @param int $memberPartyId
	 * @param int $staffUserId For the log.
	 * @throws KenedoValidationException
	 */
	public static function liftSuspensionByStaff($companyId, $memberPartyId, $staffUserId) {

		$company = ConfigboxCommerce2Company::getCompany((int) $companyId);
		$member = self::getMembership((int) $memberPartyId);

		if (!$company || !$member || (int) $member->to_party_id !== (int) $company->party_id) {
			throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NOT_A_MEMBER_STAFF', 'That person does not belong to this company.'));
		}

		if (!empty($member->suspended_at)) {
			self::setSuspension($member, false, 0);
			KLog::log('Back-office user '.(int) $staffUserId.' lifted the suspension of party '.(int) $memberPartyId.' at company '.(int) $company->id.' ("'.$company->company_name.'").', 'info');
		}
	}

	/**
	 * Writes a suspension onto a `works_at` row, or lifts it - also for a sales partner's employee
	 * (ConfigboxCommerce2PartnerTeam::suspend()).
	 *
	 * @param object $member     getMembership() row, or any `works_at` row with id
	 * @param bool   $suspended
	 * @param int    $actorPartyId 0: the store
	 */
	public static function setSuspension($member, $suspended, $actorPartyId) {

		$before = ConfigboxApiRepresentation::get('member', (int) $member->id);
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		// Spelled out: lifting it writes NULL, which updateObject() leaves alone.
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_party_relationship` SET `suspended_at` = :at, `suspended_by_party_id` = :by, `updated_at` = :now WHERE `id` = :id", array(
			'at'  => $suspended ? $now : null,
			'by'  => ($suspended && $actorPartyId) ? (int) $actorPartyId : null,
			'now' => $now,
			'id'  => (int) $member->id,
		));
		$db->query();

		self::flushCache();
		ConfigboxAgentAccess::flushCache();

		$changes = ConfigboxWebhookEvents::diff($before, ConfigboxApiRepresentation::get('member', (int) $member->id));
		if ($changes) {
			ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::MEMBER_CHANGED, (int) $member->id, $changes, array('byPartyId' => (int) $actorPartyId));
		}
	}

	/**
	 * Whether this platform account is suspended by its company - a buying company's administrator, a
	 * sales partner's supervisor (ConfigboxCommerce2PartnerTeam) or the store - read on every storefront
	 * request of a signed-in customer (ConfigboxUserHelper::syncWithPlatformUser()), so one indexed
	 * query, remembered for the request.
	 *
	 * @param int|string $platformUserId
	 * @return bool
	 */
	public static function isSuspendedPlatformUser($platformUserId) {

		$platformUserId = (int) $platformUserId;

		if ($platformUserId <= 0) {
			return false;
		}

		if (!array_key_exists($platformUserId, self::$memoSuspended)) {

			try {
				$db = KenedoPlatform::getDb();
				$db->setPreparedQuery("SELECT r.`id` FROM `#__cbx_party` AS p
					JOIN `#__cbx_party_relationship` AS r ON r.`from_party_id` = p.`id`
					WHERE p.`platform_user_id` = ? AND r.`relation` = 'works_at' AND r.`suspended_at` IS NOT NULL
					AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
					LIMIT 1", array($platformUserId));
				self::$memoSuspended[$platformUserId] = ((int) $db->loadResult() > 0);
			}
			catch (Throwable $e) {
				// Before migration 3.8.235 there is no suspension.
				self::$memoSuspended[$platformUserId] = false;
			}
		}

		return self::$memoSuspended[$platformUserId];
	}

	/**
	 * @param int $cbUserId A ConfigBox user id
	 * @return bool
	 */
	public static function isSuspendedCbUser($cbUserId) {

		$cbUserId = (int) $cbUserId;

		if ($cbUserId <= 0) {
			return false;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `platform_user_id` FROM `#__configbox_users` WHERE `id` = ?", array($cbUserId));

		return self::isSuspendedPlatformUser((int) $db->loadResult());
	}

	/**
	 * @return string What a suspended person reads when they try to sign in, or are signed out.
	 */
	public static function getSuspendedMessage() {
		return KText::_('COMMERCE2_COMPANY_SUSPENDED_SIGNIN', 'An administrator of your company suspended this account. Please contact them if you need access again.');
	}

	/**
	 * @param int $actorPartyId
	 * @return object The actor's membership.
	 * @throws KenedoValidationException When the actor does not administer a company (or is suspended).
	 */
	protected static function assertAdmin($actorPartyId) {

		$membership = self::getMembership($actorPartyId);

		if (!$membership || $membership->role !== self::ROLE_ADMIN || !empty($membership->suspended_at)) {
			throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_ADMIN_ONLY', 'Only an administrator of the company account can change who belongs to it.'));
		}

		return $membership;
	}

	/**
	 * The ACTIVE administrators: a suspended one cannot sign in, so cannot look after the account.
	 *
	 * @param int $companyPartyId
	 * @return int
	 */
	protected static function countAdmins($companyPartyId) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_party_relationship` WHERE `to_party_id` = ".(int) $companyPartyId." AND `relation` = 'works_at' AND `role` = 'admin'
			AND `suspended_at` IS NULL AND (`valid_to` IS NULL OR `valid_to` > UTC_TIMESTAMP())");
		return (int) $db->loadResult();
	}

	protected static function insertMembership($personPartyId, $companyPartyId, $role, $limit, $monthLimit, $agentsAllowed = 1) {

		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		$row = new stdClass();
		$row->id = null;
		$row->from_party_id = (int) $personPartyId;
		$row->to_party_id = (int) $companyPartyId;
		$row->relation = 'works_at';
		$row->is_primary = '1';
		$row->role = $role;
		$row->order_limit_net = $limit;
		$row->order_limit_month_net = $monthLimit;
		$row->agents_allowed = $agentsAllowed ? 1 : 0;
		$row->created_at = $now;
		$row->updated_at = $now;

		$db = KenedoPlatform::getDb();
		$db->insertObject('#__cbx_party_relationship', $row, 'id');

		$db->setQuery("SELECT `id` FROM `#__cbx_company` WHERE `party_id` = ".(int) $companyPartyId);
		$companyId = (int) $db->loadResult();

		if ($companyId) {
			ConfigboxCommerce2Company::markUser($companyId, (int) $personPartyId);
		}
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
	 */
	public static function getMandate($partyId, $viaConnection = false) {

		$membership = self::getMembership($partyId);

		$out = array(
			'perOrder'         => null,
			'perOrderSource'   => null,
			'perMonth'         => null,
			'orderedThisMonth' => 0.0,
			'role'             => $membership ? (string) $membership->role : null,
			'company'          => $membership ? (string) $membership->company_name : null,
			'connectionPerMonth'         => null,
			'connectionOrderedThisMonth' => 0.0,
		);

		// What the customer lets this assistant order per calendar month.
		if ($viaConnection && self::$connectionMonthLimit !== null) {
			$out['connectionPerMonth'] = (float) self::$connectionMonthLimit;
			$out['connectionOrderedThisMonth'] = ConfigboxAgentAccess::getOrderedThisMonth($partyId);
		}

		if ($membership && $membership->order_limit_net !== null) {
			$out['perOrder'] = (float) $membership->order_limit_net;
			$out['perOrderSource'] = 'company';
		}

		if ($viaConnection && self::$connectionLimit !== null && ($out['perOrder'] === null || self::$connectionLimit < $out['perOrder'])) {
			$out['perOrder'] = (float) self::$connectionLimit;
			$out['perOrderSource'] = 'connection';
		}

		if ($membership && $membership->order_limit_month_net !== null) {

			$out['perMonth'] = (float) $membership->order_limit_month_net;

			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT COALESCE(SUM(".ConfigboxDocumentCurrency::sqlToBase('`total_net`')."), 0) FROM `#__cbx_order`
				WHERE `created_by_party_id` = ".(int) $partyId." AND `status` != 'cancelled' AND ".ConfigboxCommerce2Provisional::sqlVisible()."
				AND `created_at` >= '".$db->getEscaped(gmdate('Y-m-01 00:00:00'))."'");
			$out['orderedThisMonth'] = (float) $db->loadResult();
		}

		return $out;
	}

	/**
	 * An amount of a mandate for a sentence people read: the store currency in its money format.
	 *
	 * @param float $amount
	 * @return string e.g. "€ 15,000.00" or "15.000,00 €"
	 */
	protected static function money($amount) {
		return ConfigboxCurrencyHelper::getFormattedIn((float) $amount, ConfigboxCurrencyHelper::getBaseCurrency()->code);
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
	 */
	public static function getExcess($partyId, $totalNet, $viaConnection = false) {

		$mandate = self::getMandate($partyId, $viaConnection);
		$totalNet = round((float) $totalNet, 4);

		if ($mandate['perOrder'] !== null && $totalNet > $mandate['perOrder'] + 0.00005) {

			$byConnection = ($mandate['perOrderSource'] === 'connection');

			return array(
				'reason' => $byConnection ? 'connection_limit' : 'company_limit',
				'limit'  => $mandate['perOrder'],
				'text'   => $byConnection
					? sprintf(KText::_('COMMERCE2_MANDATE_OVER_CONNECTION', 'It is above what the assistant may order by itself (%s net).'), self::money($mandate['perOrder']))
					: sprintf(KText::_('COMMERCE2_MANDATE_OVER_COMPANY', 'It is above what %s lets the buyer order per order (%s net).'), $mandate['company'], self::money($mandate['perOrder'])),
			);
		}

		if ($mandate['connectionPerMonth'] !== null && $mandate['connectionOrderedThisMonth'] + $totalNet > $mandate['connectionPerMonth'] + 0.00005) {
			return array(
				'reason' => 'connection_month_limit',
				'limit'  => $mandate['connectionPerMonth'],
				'text'   => sprintf(KText::_('COMMERCE2_MANDATE_OVER_CONNECTION_MONTH', 'With it the assistant would be above what it may order by itself per month (%s net, %s ordered so far).'),
					self::money($mandate['connectionPerMonth']), self::money($mandate['connectionOrderedThisMonth'])),
			);
		}

		if ($mandate['perMonth'] !== null && $mandate['orderedThisMonth'] + $totalNet > $mandate['perMonth'] + 0.00005) {
			return array(
				'reason' => 'company_month_limit',
				'limit'  => $mandate['perMonth'],
				'text'   => sprintf(KText::_('COMMERCE2_MANDATE_OVER_MONTH', 'With it the buyer would be above what %s lets them order per month (%s net, %s ordered so far).'),
					$mandate['company'], self::money($mandate['perMonth']), self::money($mandate['orderedThisMonth'])),
			);
		}

		return null;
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
	 */
	public static function requestApproval($quoteId, $requesterPartyId, array $excess, $note = '') {

		$db = KenedoPlatform::getDb();

		$update = new stdClass();
		$update->id = (int) $quoteId;
		$update->approval_status = self::APPROVAL_PENDING;
		$update->approval_reason = (string) $excess['reason'];
		$update->approval_limit_net = round((float) $excess['limit'], 4);
		$update->approval_requested_by_party_id = (int) $requesterPartyId;
		$update->approval_requested_at = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$update->approval_decided_by_party_id = null;
		$update->approval_decided_at = null;
		$update->approval_note = (trim((string) $note) !== '') ? mb_substr(trim((string) $note), 0, 2000) : null;
		$db->updateObject('#__cbx_quote', $update, 'id');

		// A request after an earlier decision starts clean (updateObject() does not write the NULLs).
		$db->setQuery("UPDATE `#__cbx_quote` SET `approval_decided_by_party_id` = NULL, `approval_decided_at` = NULL, `approval_decision_note` = NULL"
			.(($update->approval_note === null) ? ", `approval_note` = NULL" : '')." WHERE `id` = ".(int) $quoteId);
		$db->query();

		ConfigboxCommerceTouch::quote($quoteId);

		$db->setQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = ".(int) $quoteId);
		$quote = $db->loadObject();

		self::notifyApprovers($quote, $excess);

		ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::QUOTE_APPROVAL_REQUESTED, (int) $quoteId, array(), array('reason' => $excess['reason'], 'limitNet' => ConfigboxApiRepresentation::decimal($excess['limit'])), $update->approval_requested_at);

		return $quote;
	}

	/**
	 * Whether somebody may decide a waiting quote.
	 *
	 * @param object $quote         A cbx_quote row with approval_status 'pending'.
	 * @param int    $partyId
	 * @param bool   $viaConnection
	 * @return string '' when they may; otherwise why not, for people.
	 */
	public static function getDecisionBlocker($quote, $partyId, $viaConnection = false) {

		if ((string) $quote->approval_status !== self::APPROVAL_PENDING) {
			return KText::_('COMMERCE2_APPROVAL_NOT_PENDING', 'This quote is not waiting for an approval.');
		}

		$partyId = (int) $partyId;
		$requesterId = (int) $quote->approval_requested_by_party_id;
		$membership = self::getMembership($partyId);
		$requesterMembership = self::getMembership($requesterId);

		// An assistant's own ceiling: the customer decides, in person.
		if (in_array($quote->approval_reason, array('connection_limit', 'connection_month_limit'), true) && !$requesterMembership) {

			// A sales partner's system cannot sign in to approve: the partner's people decide.
			$deciders = ConfigboxMachineAccess::getDeciderPartyIds($requesterId);

			if ($deciders !== null) {
				if (!in_array($partyId, $deciders, true)) {
					return KText::_('COMMERCE2_APPROVAL_NOT_YOURS', 'This approval is not yours to give.');
				}
				if ($viaConnection && self::getExcess($partyId, ConfigboxDocumentCurrency::toBase($quote->total_net, $quote), true)) {
					return KText::_('COMMERCE2_APPROVAL_IN_PERSON', 'This order is above what the assistant may order. The customer approves it themselves in the shop.');
				}
				return '';
			}

			if ($partyId !== $requesterId) {
				return KText::_('COMMERCE2_APPROVAL_NOT_YOURS', 'This approval is not yours to give.');
			}

			if ($viaConnection && self::getExcess($partyId, ConfigboxDocumentCurrency::toBase($quote->total_net, $quote), true)) {
				return KText::_('COMMERCE2_APPROVAL_IN_PERSON', 'This order is above what the assistant may order. The customer approves it themselves in the shop.');
			}

			return '';
		}

		// A company's ceiling: somebody of the same company, whose own mandate covers it.
		if (!$membership || !$requesterMembership || (int) $membership->to_party_id !== (int) $requesterMembership->to_party_id) {
			return KText::_('COMMERCE2_APPROVAL_NOT_YOURS', 'This approval is not yours to give.');
		}

		if (self::getExcess($partyId, ConfigboxDocumentCurrency::toBase($quote->total_net, $quote), $viaConnection)) {
			return KText::_('COMMERCE2_APPROVAL_OVER_OWN', 'This order is above what you may order yourself, so you cannot approve it either.');
		}

		// Four eyes: a buyer does not approve their own request by having a higher ceiling elsewhere;
		// an approver or administrator may approve what their assistant parked for them.
		if ($partyId === $requesterId && $membership->role === self::ROLE_BUYER) {
			return KText::_('COMMERCE2_APPROVAL_NOT_OWN', 'Somebody else in your company approves this order.');
		}

		return '';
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
	 */
	public static function decide($quoteId, $partyId, $approve, $note = '', $viaConnection = false) {

		$quoteId = (int) $quoteId;
		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = ".$quoteId." AND ".Commerce2QuoteService::visibilityCondition((int) $partyId, '', 'quote'));
		$quote = $db->loadObject();

		if (!$quote) {
			throw new KenedoNotFoundException('There is no quote with ID '.$quoteId.'.');
		}

		$blocker = self::getDecisionBlocker($quote, $partyId, $viaConnection);

		if ($blocker !== '') {
			throw new KenedoValidationException($blocker);
		}

		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		// Conditional, so two approvers clicking at once produce one order.
		$db->setQuery("UPDATE `#__cbx_quote` SET
				`approval_status` = '".($approve ? self::APPROVAL_APPROVED : self::APPROVAL_DECLINED)."',
				`approval_decided_by_party_id` = ".(int) $partyId.",
				`approval_decided_at` = '".$db->getEscaped($now)."',
				`approval_decision_note` = ".((trim((string) $note) !== '') ? "'".$db->getEscaped(mb_substr(trim((string) $note), 0, 2000))."'" : 'NULL')."
			WHERE `id` = ".$quoteId." AND `approval_status` = 'pending'");
		$db->query();

		if ((int) $db->getAffectedRows() !== 1) {
			throw new KenedoValidationException(KText::_('COMMERCE2_APPROVAL_NOT_PENDING', 'This quote is not waiting for an approval.'));
		}

		ConfigboxCommerceTouch::quote($quoteId);

		$orderId = 0;

		// Who asked pays first (not on account): no order before the payment. The approval makes the quote
		// approved, and the requester checks it out and pays like any quote - the amount is the quote's, so the
		// checkout asks for no second approval (Commerce2QuoteService::clearForOrder()).
		$checksOut = $approve && self::requesterChecksOut($quote);

		if ($checksOut) {
			$blocker = Commerce2QuoteService::getAcceptBlocker($quote);
			if ($blocker !== '') {
				// It cannot be ordered (it ran out meanwhile, say): it waits again rather than claiming an approval
				// that leads nowhere.
				$db->setQuery("UPDATE `#__cbx_quote` SET `approval_status` = 'pending', `approval_decided_by_party_id` = NULL, `approval_decided_at` = NULL WHERE `id` = ".$quoteId);
				$db->query();
				ConfigboxCommerceTouch::quote($quoteId);
				throw new KenedoValidationException($blocker);
			}
		}
		elseif ($approve) {

			try {
				// The approver's own mandate was just checked; the conversion itself is the ordinary one.
				$orderId = (int) Commerce2QuoteService::accept($quoteId, (int) $partyId, null, true);
			}
			catch (Exception $e) {
				// The person approved, and now the store looks at it (it holds agent orders): the
				// approval stands, the order is not there yet. Said like any other waiting order.
				if ($e instanceof ConfigboxCommerce2ApprovalRequired && isset($e->excess['reason']) && $e->excess['reason'] === 'store_approval') {
					throw $e;
				}

				// Could not become an order (it ran out meanwhile, say): it waits again rather than
				// claiming an approval that produced nothing.
				$db->setQuery("UPDATE `#__cbx_quote` SET `approval_status` = 'pending', `approval_decided_by_party_id` = NULL, `approval_decided_at` = NULL WHERE `id` = ".$quoteId);
				$db->query();
				ConfigboxCommerceTouch::quote($quoteId);
				throw $e;
			}
		}

		self::notifyRequester($quote, $approve, (int) $partyId, $note, $orderId);

		ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::QUOTE_APPROVAL_DECIDED, (int) $quoteId, array(), array('approved' => (bool) $approve, 'note' => ($note !== '') ? (string) $note : null, 'orderId' => $orderId ? (int) $orderId : null), $now);

		return $orderId;
	}

	/**
	 * The quotes waiting for a decision this person could give.
	 *
	 * @param int  $partyId
	 * @param bool $viaConnection
	 * @return object[] cbx_quote rows, each with `may_decide` (bool) and `decision_blocker` (string)
	 */
	public static function getPendingFor($partyId, $viaConnection = false) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT d.*, c.`display_name` AS `customer_name`, r.`display_name` AS `requested_by_name`
			FROM `#__cbx_quote` AS d
			LEFT JOIN `#__cbx_party` AS c ON c.`id` = d.`customer_party_id`
			LEFT JOIN `#__cbx_party` AS r ON r.`id` = d.`approval_requested_by_party_id`
			WHERE d.`approval_status` = 'pending' AND ".Commerce2QuoteService::visibilityCondition((int) $partyId, 'd.', 'quote')."
			ORDER BY d.`approval_requested_at`, d.`id`");
		$rows = $db->loadObjectList();
		$rows = $rows ? $rows : array();

		foreach ($rows as $row) {
			$row->decision_blocker = self::getDecisionBlocker($row, $partyId, $viaConnection);
			$row->may_decide = ($row->decision_blocker === '');
		}

		return $rows;
	}

	/**
	 * The approval part of a quote's projection, or null when the quote never needed one.
	 *
	 * @param object $quote
	 * @return array|null
	 */
	public static function projectApproval($quote) {

		if (empty($quote->approval_status)) {
			return null;
		}

		$out = array(
			'status'      => (string) $quote->approval_status,
			'reason'      => (string) $quote->approval_reason,
			'limitNet'    => Commerce2QuoteService::decimal($quote->approval_limit_net),
			'requestedAt' => $quote->approval_requested_at,
			'requestedBy' => Commerce2QuoteService::projectParty((int) $quote->approval_requested_by_party_id),
		);

		if (!empty($quote->approval_note)) {
			$out['note'] = (string) $quote->approval_note;
		}

		if (!empty($quote->approval_decided_at)) {
			$out['decidedAt'] = $quote->approval_decided_at;
			$out['decidedBy'] = Commerce2QuoteService::projectParty((int) $quote->approval_decided_by_party_id);
			if (!empty($quote->approval_decision_note)) {
				$out['decisionNote'] = (string) $quote->approval_decision_note;
			}
		}

		return $out;
	}

	/**
	 * "Requested on 13.12.2026 14:05 by Nina Hofer" - when an approval was asked for, in the reader's
	 * date format and time zone. Used for the company's approval and the store's approval of an agent's
	 * order alike.
	 *
	 * @param string|null $requestedAt UTC, as stored
	 * @param string      $byName      Left out of the sentence when empty.
	 * @return string Empty when the time is not known.
	 */
	public static function describeRequest($requestedAt, $byName = '') {

		if (empty($requestedAt) || substr((string) $requestedAt, 0, 4) === '0000') {
			return '';
		}

		$when = KenedoTimeHelper::getFormatted((string) $requestedAt);
		$byName = trim((string) $byName);

		if ($byName === '') {
			return sprintf(KText::_('COMMERCE2_APPROVAL_REQUESTED_ON', 'Requested on %s'), $when);
		}

		return sprintf(KText::_('COMMERCE2_APPROVAL_REQUESTED_ON_BY', 'Requested on %s by %s'), $when, $byName);
	}

	// ================================================================================================
	// Telling people
	// ================================================================================================

	/**
	 * @param object $quote
	 * @param array  $excess
	 * @return string[] The addresses told.
	 */
	protected static function notifyApprovers($quote, array $excess) {

		$requesterId = (int) $quote->approval_requested_by_party_id;
		$requester = Commerce2QuoteService::projectParty($requesterId);
		$membership = self::getMembership($requesterId);
		$addresses = array();

		if ($membership) {
			foreach (self::getMembers((int) $membership->to_party_id) as $member) {
				$isApprover = in_array($member->role, array(self::ROLE_APPROVER, self::ROLE_ADMIN), true);
				if ($isApprover && empty($member->suspended_at) && (int) $member->from_party_id !== $requesterId && trim((string) $member->email) !== '') {
					$addresses[] = trim((string) $member->email);
				}
			}
		}

		// A sales partner's system: its people (ConfigboxMachineAccess::getDeciderPartyIds()).
		if (!$membership) {
			foreach ((array) ConfigboxMachineAccess::getDeciderPartyIds($requesterId) as $deciderId) {
				$decider = Commerce2QuoteService::projectParty((int) $deciderId);
				if ($decider && !empty($decider['email'])) {
					$addresses[] = (string) $decider['email'];
				}
			}
		}

		// Nobody else to ask (no company, or the requester is its only approver): the person themselves.
		if (!$addresses && $requester && !empty($requester['email'])) {
			$addresses[] = (string) $requester['email'];
		}

		$url = self::absoluteUrl('index.php?option=com_configbox&controller=commerce2quotes&task=showQuote&quote_id='.(int) $quote->id);

		$subject = sprintf(KText::_('COMMERCE2_APPROVAL_MAIL_SUBJECT', 'Approval needed: quote %s'), $quote->quote_number);

		foreach (array_unique($addresses) as $address) {
			// The time in each approver's own zone (not the requester's), with the zone named
			// The amount as the quote shows it ("€ 7,560.00"); a key of its own - the old one took the currency apart
			$body = sprintf(KText::_('COMMERCE2_APPROVAL_MAIL_INTRO_TOTAL', 'An order is waiting for your approval: quote %1$s over %2$s net.'), $quote->quote_number, cbdocprice((float) $quote->total_net, $quote))."\n"
				.$excess['text']."\n\n"
				.KText::_('COMMERCE2_APPROVAL_MAIL_REQUESTED_BY', 'Requested by').': '.($requester ? $requester['name'] : '—')."\n"
				.(!empty($quote->approval_requested_at) ? KText::_('COMMERCE2_APPROVAL_MAIL_REQUESTED_AT', 'Requested on').': '.KenedoTimeHelper::getFormattedIn((string) $quote->approval_requested_at, '', ConfigboxTimeZoneHelper::getZoneForEmail($address), true)."\n" : '')
				.(!empty($quote->approval_note) ? KText::_('COMMERCE2_APPROVAL_MAIL_NOTE', 'Note').': '.$quote->approval_note."\n" : '')
				."\n".KText::_('COMMERCE2_APPROVAL_MAIL_LINK', 'Look at it, then approve or decline it here').":\n".$url."\n";

			self::send($address, $subject, $body, array($url, KText::_('MAIL_BUTTON_DECIDE', 'Approve or decline')));
		}

		return array_values(array_unique($addresses));
	}

	/**
	 * Who asked for the approval - or, where the requester left the company and the quote went to an administrator
	 * (removeMember()), whoever has it now.
	 *
	 * @param object $quote
	 * @return int
	 */
	protected static function requesterOf($quote) {

		$requesterId = (int) $quote->approval_requested_by_party_id;

		if (!empty($quote->handed_over_from_party_id) && (int) $quote->handed_over_from_party_id === $requesterId) {
			$requesterId = (int) $quote->author_party_id;
		}

		return $requesterId;
	}

	/**
	 * Whether an approved quote goes to its requester's checkout instead of becoming the order at once: the
	 * requester pays first (not on account - ConfigboxBuyingOptions::ordersOnAccount()) and the store runs the
	 * checkout. A store's observer on onConfigboxCommerceOrderOnAccount changes the answer (cart: null).
	 *
	 * @param object $quote
	 * @return bool
	 */
	public static function requesterChecksOut($quote) {

		if (ConfigboxCommerce2Settings::hostOwnsCheckout()) {
			return false;
		}

		$requesterId = self::requesterOf($quote) ?: (int) $quote->author_party_id;

		return !ConfigboxBuyingOptions::ordersOnAccount($requesterId, null);
	}

	protected static function notifyRequester($quote, $approved, $deciderPartyId, $note, $orderId) {

		$requesterId = self::requesterOf($quote);

		if ($requesterId === (int) $deciderPartyId) {
			return;
		}

		$requester = Commerce2QuoteService::projectParty($requesterId);

		if (!$requester || empty($requester['email'])) {
			return;
		}

		// Approved and ordered: the order's own e-mail tells them, naming the approver and the note - not two mails
		if ($approved && $orderId && ConfigboxCommerce2OrderMail::takeOver((int) $orderId, $requesterId, 'approval', (string) $note)) {
			return;
		}

		$decider = Commerce2QuoteService::projectParty((int) $deciderPartyId);

		// Approved for somebody who pays first: no order yet - the link leads into the quote's checkout
		$toCheckout = ($approved && !$orderId);

		if ($toCheckout) {
			$subject = sprintf(KText::_('COMMERCE2_APPROVAL_MAIL_CHECKOUT_SUBJECT', 'Approved: check out quote %s'), $quote->quote_number);
			$text = sprintf(KText::_('COMMERCE2_APPROVAL_MAIL_CHECKOUT', '%s approved quote %s. Check it out and pay to place the order.'), $decider ? $decider['name'] : '—', $quote->quote_number);
		}
		elseif ($approved) {
			$subject = sprintf(KText::_('COMMERCE2_APPROVAL_MAIL_APPROVED_SUBJECT', 'Approved: quote %s is ordered'), $quote->quote_number);
			$text = sprintf(KText::_('COMMERCE2_APPROVAL_MAIL_APPROVED', '%s approved quote %s. It is an order now.'), $decider ? $decider['name'] : '—', $quote->quote_number);
		}
		else {
			$subject = sprintf(KText::_('COMMERCE2_APPROVAL_MAIL_DECLINED_SUBJECT', 'Declined: quote %s'), $quote->quote_number);
			$text = sprintf(KText::_('COMMERCE2_APPROVAL_MAIL_DECLINED', '%s declined quote %s. Nothing was ordered.'), $decider ? $decider['name'] : '—', $quote->quote_number);
		}

		if ($orderId) {
			$link = 'index.php?option=com_configbox&controller=commerce2order&task=showOrder&order_id='.(int) $orderId;
		}
		elseif ($toCheckout) {
			$link = Commerce2QuoteService::checkoutLink((int) $quote->id);
		}
		else {
			$link = 'index.php?option=com_configbox&controller=commerce2quotes&task=showQuote&quote_id='.(int) $quote->id;
		}

		$body = $text
			."\n"
			.((trim((string) $note) !== '') ? "\n".trim((string) $note)."\n" : '')
			."\n".self::absoluteUrl($link)."\n";

		$label = $orderId ? KText::_('MAIL_BUTTON_VIEW_ORDER', 'View your order') : ($toCheckout ? KText::_('MAIL_BUTTON_CHECKOUT', 'Check out') : KText::_('MAIL_BUTTON_VIEW_QUOTE', 'View the quote'));

		self::send((string) $requester['email'], $subject, $body, array(self::absoluteUrl($link), $label));
	}

	/**
	 * @param string $to
	 * @param string $subject
	 * @param string $body   Plain text
	 * @param array  $button The main action: array(url, label) - a button with the address small below it
	 * @return bool
	 */
	protected static function send($to, $subject, $body, array $button = array()) {

		$html = $button ? ConfigboxMailHelper::frameTextWithButton($body, $button[0], $button[1], isset($button[2]) ? $button[2] : null) : ConfigboxMailHelper::frameText($body);

		// A store changes the recipients, the subject or the text, attaches a file - or sends nothing (send = false)
		$mail = ConfigboxMailHelper::askStore('onConfigboxCommerceBeforeMail', array('type' => 'approval', 'kind' => '', 'to' => array($to), 'subject' => $subject, 'html' => $html, 'text' => $body));

		return $mail ? ConfigboxMailHelper::sendToAll($mail, self::$dispatched) : false;
	}

	protected static function absoluteUrl($url) {

		$routed = (string) KLink::getShareableRoute($url);

		if (preg_match('#^https?://#i', $routed)) {
			return $routed;
		}

		$base = rtrim((string) KenedoPlatform::p()->getUrlBase(), '/');
		$host = preg_replace('#^(https?://[^/]+).*$#i', '$1', $base);

		return ((strpos($routed, '/') === 0) ? $host : $base.'/').$routed;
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
