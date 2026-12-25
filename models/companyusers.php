<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxModelCompanyUsers - the people who sign in for a company (its employees), as the list on
 * the company's record.
 *
 * A LIST ONLY. Nobody is entered here field by field: a person is added by picking their user
 * account (the account picker of assets/javascript/companyRecord.js, the list's "Add a user account"
 * task), and belonging to a company is more than this row - the `works_at` relationship, the
 * customer group, the customers they kept. So adding and removing go through
 * ConfigboxCommerce2Partner, which keeps all of that together; this model only lists the rows and
 * hands a removal over (@see delete).
 *
 * No entity name on purpose: the rows are not edited through the API either.
 */
class ConfigboxModelCompanyUsers extends KenedoModel {

	/** @var array[] company ID => [person party ID => person], the list cells' data (@see getPersonListValue) */
	protected static $people = array();

	function getTableName() {
		return '#__cbx_company_user';
	}

	function getTableKey() {
		return 'id';
	}

	function getPropertyDefinitions() {

		$propDefs = array();

		$propDefs['id'] = array(
			'name' => 'id', 'type' => 'id', 'default' => 0, 'label' => KText::_('ID'),
			'positionList' => 10, 'positionForm' => 100,
		);

		$propDefs['company_id'] = array(
			'name' => 'company_id',
			'nullable' => true,
			'label' => KText::_('COMMERCE2_TITLE_COMPANY', 'Company'),
			'type' => 'join',
			'propNameKey' => 'id',
			'propNameDisplay' => 'company_name',
			'modelClass' => 'ConfigboxModelCompany',
			'modelMethod' => 'getRecords',
			'required' => 0,
			'invisible' => true,
			// The company record's people list (childentries) is filtered on this column. Only a
			// filter input carries that filter through a refresh of the list (default-table.php keeps
			// it, hidden, as the fixed filter); without one, the list refreshed after "Add an account"
			// showed the people of every company.
			'addDropdownFilter' => true,
			'positionForm' => 200,
			'apiTitle' => 'Company',
			'apiDescription' => 'The company the person signs in for. Empty while their request is undecided.',
		);

		$propDefs['party_id'] = array(
			'name' => 'party_id',
			'label' => KText::_('Name'),
			'type' => 'join',
			'propNameKey' => 'id',
			'propNameDisplay' => 'display_name',
			'modelClass' => 'ConfigboxModelParty',
			'modelMethod' => 'getRecords',
			'required' => 1,
			// Name, linked to the user account, and the address they are reached at.
			'listValue' => array('ConfigboxModelCompanyUsers', 'getPersonListValue'),
			'positionList' => 20,
			'positionForm' => 300,
			'apiTitle' => 'Person',
			'apiDescription' => 'The person, as a party.',
		);

		// What the person may do in a buying company - role, order limits, AI agents. Read from their
		// `works_at` relationship (not this table); changed in the dialog behind "Change"
		// (configbox/companyRecord, ConfigboxControllerCompanies::saveMemberMandate()). A sales
		// partner's employees carry none of it: a dash.
		$propDefs['member_role'] = array(
			'name' => 'member_role',
			'label' => KText::_('COMMERCE2_COMPANY_ROLE', 'Role'),
			'type' => 'string', 'default' => null, 'required' => 0,
			'invisible' => true,
			'loadValue' => array('ConfigboxModelCompanyUsers', 'loadMandateValue'),
			'listValue' => array('ConfigboxModelCompanyUsers', 'getRoleListValue'),
			'positionList' => 24,
			'apiTitle' => 'Role',
			'apiDescription' => 'buyer, approver or admin in a buying company; employee or supervisor for a sales partner\'s person (ConfigboxCommerce2PartnerTeam).',
		);

		$propDefs['member_limits'] = array(
			'name' => 'member_limits',
			'label' => KText::_('COMMERCE2_COMPANY_LIMITS', 'Order limits, net'),
			'type' => 'string', 'default' => null, 'required' => 0,
			'invisible' => true,
			'loadValue' => array('ConfigboxModelCompanyUsers', 'loadMandateValue'),
			'listValue' => array('ConfigboxModelCompanyUsers', 'getLimitsListValue'),
			'positionList' => 26,
			'apiTitle' => 'Order limits',
			'apiDescription' => 'What the person may order per order and per calendar month (net) without an approval; empty means no limit.',
		);

		$propDefs['member_agents'] = array(
			'name' => 'member_agents',
			'label' => KText::_('COMMERCE2_COMPANY_AGENT_COLUMN', 'AI agent'),
			'type' => 'string', 'default' => null, 'required' => 0,
			'invisible' => true,
			'loadValue' => array('ConfigboxModelCompanyUsers', 'loadMandateValue'),
			'listValue' => array('ConfigboxModelCompanyUsers', 'getAgentsListValue'),
			'positionList' => 28,
			'apiTitle' => 'AI agents',
			'apiDescription' => 'Whether the person\'s company lets them set up AI agents, and how many connections they have.',
		);

		$propDefs['status'] = array(
			'name' => 'status', 'dataType' => 'varchar(16)',
			'label' => KText::_('Status'),
			'type' => 'string', 'default' => 'approved', 'required' => 0,
			'invisible' => true,
			'positionForm' => 350,
			'apiTitle' => 'Status',
			'apiDescription' => 'pending while the request is undecided, approved for an employee, rejected for a declined request.',
		);

		$propDefs['decided_at'] = array(
			'name' => 'decided_at', 'nullable' => true, 'type' => 'datetime', 'default' => null, 'required' => 0,
			'label' => KText::_('COMMERCE2_PARTNER_LABEL_ADDED_AT', 'Added'),
			'positionList' => 30,
			'positionForm' => 400,
			'apiTitle' => 'Added',
			'apiDescription' => 'When the person was added to the company, or their request was decided.',
		);

		$propDefs['welcome_sent_at'] = array(
			'name' => 'welcome_sent_at', 'nullable' => true, 'type' => 'datetime', 'default' => null, 'required' => 0,
			'label' => KText::_('COMMERCE2_COMPANY_USER_WELCOME_SENT', 'Welcome e-mail sent'),
			'positionList' => 40,
			'positionForm' => 500,
			'apiTitle' => 'Welcome e-mail sent',
			'apiDescription' => 'When the welcome e-mail went out to the person. Empty when none did.',
		);

		return $propDefs;
	}

	/**
	 * Employees only. The table also keeps who asked and was declined, or still waits - they are
	 * decided on the account requests screen and belong to no company's list.
	 *
	 * @inheritDoc
	 */
	function getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false) {
		$filters['companyusers.status'] = 'approved';
		return parent::getRecords($filters, $pagination, $sortSpecs, $languageTag, $countOnly);
	}

	/**
	 * People are added by picking a user account and taken out again; there is nothing to copy.
	 *
	 * @return array[]
	 */
	function getListingTasks() {
		return array(
			array('title' => KText::_('COMMERCE2_COMPANY_PICK_ACCOUNT', 'Add a user account'), 'task' => 'pickAccount', 'primary' => true, 'class' => 'cb-pick-account'),
			// Somebody who has no account yet: the invitation dialog (configbox/invitations), for this company.
			array('title' => KText::_('INVITATION_INVITE_PERSON', 'Invite a person'), 'task' => 'invitePerson', 'class' => 'cb-invite-person-task'),
			array('title' => KText::_('Remove'), 'task' => 'remove', 'class' => 'cb-remove-person'),
		);
	}

	/**
	 * The list cell for the person: their name - a link to the user account when they have one - and
	 * the e-mail address they are reached at.
	 *
	 * @param object $record
	 * @return string HTML
	 */
	static function getPersonListValue($record) {

		$companyId = (int) $record->company_id;
		$partyId = (int) $record->party_id;

		if (!isset(self::$people[$companyId])) {
			self::$people[$companyId] = array();
			foreach (ConfigboxCommerce2Partner::getPeople($companyId) as $person) {
				self::$people[$companyId][(int) $person->party_id] = $person;
			}
		}

		$person = isset(self::$people[$companyId][$partyId]) ? self::$people[$companyId][$partyId] : null;
		$name = $person ? (string) $person->display_name : (isset($record->party_id_display_value) ? (string) $record->party_id_display_value : '');

		if ($person && !empty($person->shop_user_id)) {
			$url = KLink::getRoute('index.php?option=com_configbox&controller=admincustomers&task=edit&id='.(int) $person->shop_user_id);
			$html = '<a class="cb-open-record cb-person-record" data-controller="admincustomers" data-id="'.(int) $person->shop_user_id.'" href="'.hsc($url).'">'.hsc($name).'</a>';
		}
		else {
			$html = '<span class="cb-person-name">'.hsc($name).'</span>';
		}

		if ($person && trim((string) $person->email) !== '') {
			$html .= ' <span class="text-body-secondary cb-person-email">&lt;'.hsc($person->email).'&gt;</span>';
		}

		return $html;
	}

	/** @var array[] company ID => array(type, members: person party ID => relationship row), for the mandate cells */
	protected static $mandates = array();

	/**
	 * The mandate columns are drawn by their list callbacks; the record itself carries nothing.
	 *
	 * @param KenedoProperty $property
	 * @param object $record
	 * @return null
	 */
	static function loadMandateValue($property, $record) {
		return null;
	}

	/**
	 * @param object $record
	 * @return array type (company type), member (relationship row or null), company (the cbx_company row or null)
	 */
	protected static function getMandateOf($record) {

		$companyId = (int) $record->company_id;

		if (!isset(self::$mandates[$companyId])) {

			$company = $companyId ? ConfigboxCommerce2Company::getCompany($companyId) : null;
			$members = array();
			$colleagues = array();

			if ($company && $company->company_type !== ConfigboxCommerce2Company::TYPE_SALES_PARTNER) {
				foreach (ConfigboxCommerce2Mandate::getMembers((int) $company->party_id) as $row) {
					$members[(int) $row->from_party_id] = $row;
				}
			}
			elseif ($company) {
				foreach (ConfigboxCommerce2PartnerTeam::getColleagues($companyId) as $row) {
					$colleagues[(int) $row->party_id] = $row;
				}
			}

			self::$mandates[$companyId] = array('company' => $company, 'members' => $members, 'colleagues' => $colleagues);
		}

		$entry = self::$mandates[$companyId];
		$partyId = (int) $record->party_id;

		return array(
			'company'   => $entry['company'],
			'member'    => isset($entry['members'][$partyId]) ? $entry['members'][$partyId] : null,
			'colleague' => isset($entry['colleagues'][$partyId]) ? $entry['colleagues'][$partyId] : null,
		);
	}

	/**
	 * The Role cell: the role's name, and "Change" for staff who may change it (opens the dialog of
	 * configbox/companyRecord with what the person may do now).
	 *
	 * @param object $record
	 * @return string HTML
	 */
	static function getRoleListValue($record) {

		$mandate = self::getMandateOf($record);
		$member = $mandate['member'];

		// A sales partner's person: employee or supervisor, and the store changes it here.
		if ($mandate['company'] && $mandate['company']->company_type === ConfigboxCommerce2Company::TYPE_SALES_PARTNER) {
			return self::getPartnerRoleListValue($mandate['company'], isset($mandate['colleague']) ? $mandate['colleague'] : null);
		}

		if (!$member) {
			return '<span class="text-body-secondary cb-member-role-none">&ndash;</span>';
		}

		$roles = ConfigboxCommerce2Mandate::getRoles();
		$html = '<span class="badge border text-body fw-normal cb-member-role" data-role="'.hsc($member->role).'">'.hsc(isset($roles[$member->role]) ? $roles[$member->role] : $member->role).'</span>';

		// Regional sales managers never get here with a buying company (their companies are sales partners); staff do.
		if (ConfigboxCommerce2ManagerScope::isRestricted() == false) {

			$cbUserIds = ConfigboxCommerce2Party::getCbUserIdsForParty((int) $member->from_party_id);
			$cbUserId = $cbUserIds ? (int) reset($cbUserIds) : 0;

			$data = array(
				'partyId'    => (int) $member->from_party_id,
				'name'       => (string) $member->display_name,
				'role'       => (string) $member->role,
				'limit'      => ($member->order_limit_net === null) ? '' : number_format((float) $member->order_limit_net, 2, '.', ''),
				'monthLimit' => ($member->order_limit_month_net === null) ? '' : number_format((float) $member->order_limit_month_net, 2, '.', ''),
				'agents'     => (!isset($member->agents_allowed) || (int) $member->agents_allowed === 1) ? '1' : '0',
				'agentsHint' => ConfigboxAgentAccess::getMemberSettingHint($cbUserId),
			);

			$html .= ' <button type="button" class="btn btn-sm btn-link p-0 ms-1 align-baseline cb-member-mandate" data-member="'.hsc(json_encode($data, JSON_UNESCAPED_UNICODE)).'">'.hsc(KText::_('COMMERCE2_COMPANY_MEMBER_CHANGE', 'Change')).'</button>';
		}

		// Suspended by an administrator of the company: they cannot sign in. Staff see it and can lift it
		// (configbox/companyRecord, companies.liftMemberSuspension).
		if (!empty($member->suspended_at)) {

			$html .= '<div class="mt-1"><span class="badge text-bg-danger cb-member-suspended" title="'.hsc(sprintf(KText::_('COMMERCE2_COMPANY_SUSPENDED_SINCE', 'Suspended since %s'), KenedoTimeHelper::getFormatted($member->suspended_at, 'datetime'))).'">'.hsc(KText::_('COMMERCE2_COMPANY_SUSPENDED', 'Suspended')).'</span>';

			if (ConfigboxCommerce2ManagerScope::isRestricted() == false) {
				$html .= ' <button type="button" class="btn btn-sm btn-link p-0 ms-1 align-baseline cb-member-lift-suspension" data-party-id="'.(int) $member->from_party_id.'" data-confirm="'.hsc(sprintf(KText::_('COMMERCE2_COMPANY_LIFT_SUSPENSION_CONFIRM', 'Lift the suspension of %s? They can sign in again, and their API keys and AI agents work again.'), (string) $member->display_name)).'">'.hsc(KText::_('COMMERCE2_COMPANY_LIFT_SUSPENSION', 'Lift suspension')).'</button>';
			}

			$html .= '</div>';
		}

		return $html;
	}

	/**
	 * The Role cell of a sales partner's person: Employee or Supervisor, the button that makes them the
	 * other (configbox/companyRecord, companies.setPartnerRole), and a suspension a supervisor put on
	 * them with "Lift suspension".
	 *
	 * @param object      $company
	 * @param object|null $colleague ConfigboxCommerce2PartnerTeam::getColleagues() row
	 * @return string HTML
	 */
	protected static function getPartnerRoleListValue($company, $colleague) {

		if (!$colleague) {
			return '<span class="text-body-secondary cb-member-role-none">&ndash;</span>';
		}

		$roles = ConfigboxCommerce2PartnerTeam::getRoles();
		$isSupervisor = ($colleague->role === ConfigboxCommerce2PartnerTeam::ROLE_SUPERVISOR);
		$name = (string) $colleague->display_name;

		$html = '<span class="badge border '.($isSupervisor ? 'text-bg-primary' : 'text-body').' fw-normal cb-member-role cb-partner-role" data-role="'.hsc($colleague->role).'">'.hsc($roles[$colleague->role]).'</span>';

		if (ConfigboxCommerce2ManagerScope::may('conditions')) {
			$target = $isSupervisor ? ConfigboxCommerce2PartnerTeam::ROLE_EMPLOYEE : ConfigboxCommerce2PartnerTeam::ROLE_SUPERVISOR;
			$label = $isSupervisor ? KText::_('PARTNER_TEAM_MAKE_EMPLOYEE', 'Make employee') : KText::_('PARTNER_TEAM_MAKE_SUPERVISOR', 'Make supervisor');
			$confirm = $isSupervisor
				? sprintf(KText::_('PARTNER_TEAM_MAKE_EMPLOYEE_CONFIRM', 'Make %s an employee? They no longer look after the accounts of the company.'), $name)
				: sprintf(KText::_('PARTNER_TEAM_MAKE_SUPERVISOR_CONFIRM', 'Make %s a supervisor? They see all quotes and orders of the company, invite colleagues, change their roles, suspend and remove accounts.'), $name);
			$html .= ' <button type="button" class="btn btn-sm btn-link p-0 ms-1 align-baseline cb-partner-role-change" data-party-id="'.(int) $colleague->party_id.'" data-role="'.hsc($target).'" data-confirm="'.hsc($confirm).'">'.hsc($label).'</button>';
		}

		if (!empty($colleague->suspended_at)) {

			$html .= '<div class="mt-1"><span class="badge text-bg-danger cb-member-suspended" title="'.hsc(sprintf(KText::_('COMMERCE2_COMPANY_SUSPENDED_SINCE', 'Suspended since %s'), KenedoTimeHelper::getFormatted($colleague->suspended_at, 'datetime'))).'">'.hsc(KText::_('COMMERCE2_COMPANY_SUSPENDED', 'Suspended')).'</span>';
			$html .= ' <button type="button" class="btn btn-sm btn-link p-0 ms-1 align-baseline cb-member-lift-suspension" data-party-id="'.(int) $colleague->party_id.'" data-confirm="'.hsc(sprintf(KText::_('COMMERCE2_COMPANY_LIFT_SUSPENSION_CONFIRM', 'Lift the suspension of %s? They can sign in again, and their API keys and AI agents work again.'), $name)).'">'.hsc(KText::_('COMMERCE2_COMPANY_LIFT_SUSPENSION', 'Lift suspension')).'</button>';
			$html .= '</div>';
		}

		return $html;
	}

	/**
	 * The limits cell: per order and per month, "no limit" where there is none.
	 *
	 * @param object $record
	 * @return string HTML
	 */
	static function getLimitsListValue($record) {

		$mandate = self::getMandateOf($record);
		$member = $mandate['member'];

		if (!$member) {
			return '<span class="text-body-secondary">&ndash;</span>';
		}

		$currency = (string) ConfigboxCurrencyHelper::getBaseCurrency()->code;
		$noLimit = KText::_('COMMERCE2_COMPANY_NO_LIMIT', 'no limit');
		$amount = function($value) use ($currency, $noLimit) {
			return ($value === null) ? '<span class="text-body-secondary">'.hsc($noLimit).'</span>' : hsc(cbdocprice((float) $value, $currency));
		};

		return '<div class="text-nowrap cb-member-limit"><span class="text-body-secondary">'.hsc(KText::_('COMMERCE2_COMPANY_LIMIT_PER_ORDER_SHORT', 'per order')).':</span> '.$amount($member->order_limit_net).'</div>'
			.'<div class="text-nowrap cb-member-month-limit"><span class="text-body-secondary">'.hsc(KText::_('COMMERCE2_COMPANY_LIMIT_PER_MONTH_SHORT', 'per month')).':</span> '.$amount($member->order_limit_month_net).'</div>';
	}

	/**
	 * The AI agent cell: how many connections the person set up, and whether the company lets them.
	 *
	 * @param object $record
	 * @return string HTML
	 */
	static function getAgentsListValue($record) {

		$mandate = self::getMandateOf($record);
		$member = $mandate['member'];

		$cbUserIds = ConfigboxCommerce2Party::getCbUserIdsForParty((int) $record->party_id);
		$cbUserId = $cbUserIds ? (int) reset($cbUserIds) : 0;
		$count = $cbUserId ? count((array) ConfigboxApiActivityHelper::getConnectionsForCustomer($cbUserId)) : 0;

		$html = $count
			? '<span class="cb-member-agents" data-agent-connections="'.$count.'">'.hsc(($count === 1) ? KText::_('COMMERCE2_COMPANY_AGENT_SET_UP_ONE', 'set up (1 connection)') : sprintf(KText::_('COMMERCE2_COMPANY_AGENT_SET_UP_MANY', 'set up (%s connections)'), $count)).'</span>'
			: '<span class="text-body-secondary cb-member-agents" data-agent-connections="0">'.hsc(KText::_('COMMERCE2_COMPANY_AGENT_NONE', 'none')).'</span>';

		if ($member && isset($member->agents_allowed) && (int) $member->agents_allowed === 0) {
			$html .= ' <span class="badge text-bg-warning cb-member-agents-denied">'.hsc(KText::_('COMMERCE2_COMPANY_AGENTS_NOT_ALLOWED_SHORT', 'not allowed')).'</span>';
		}

		return $html;
	}

	/**
	 * Takes people out of their company: the relationship goes with the row, and their shop account
	 * stays as it is (@see ConfigboxCommerce2Partner::removePersonParty).
	 *
	 * @param int|int[] $ids
	 * @return bool
	 */
	function delete($ids) {

		if ($ids === NULL) {
			$ids = array();
		}

		if (is_numeric($ids)) {
			$ids = array($ids);
		}

		// This model deletes by itself, so it asks what KenedoModel::delete() asks.
		ConfigboxCommerce2ManagerScope::assertMayDelete($this, $ids);

		$db = KenedoPlatform::getDb();

		foreach ($ids as $id) {

			$db->setQuery("SELECT `company_id`, `party_id` FROM `#__cbx_company_user` WHERE `id` = ".(int) $id);
			$row = $db->loadObject();

			if (!$row) {
				continue;
			}

			if ((int) $row->company_id) {
				// A buying company's member: their quotes and orders go to an active administrator of
				// the company first (refused when there is none) - ConfigboxCommerce2Mandate::removeMember().
				ConfigboxCommerce2Mandate::removeMemberByStaff((int) $row->company_id, (int) $row->party_id, ConfigboxBackOfficeAccounts::getCurrentUserId());
				// A sales partner's person: their quotes and orders go to an active supervisor, where there is one.
				ConfigboxCommerce2PartnerTeam::removeByStaff((int) $row->company_id, (int) $row->party_id, ConfigboxBackOfficeAccounts::getCurrentUserId());
				ConfigboxCommerce2Partner::removePersonParty((int) $row->company_id, (int) $row->party_id);
			}
			else {
				$db->setQuery("DELETE FROM `#__cbx_company_user` WHERE `id` = ".(int) $id);
				$db->query();
			}
		}

		self::$people = array();
		self::$mandates = array();

		return true;
	}

}
