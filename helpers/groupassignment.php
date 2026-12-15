<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxGroupAssignment — the bulk actions of the Companies and the All customers lists: select
 * rows, then
 *
 *   Set customer group       ConfigBox's customer group (prices, tax, net or gross). A company gets it
 *                            on its record (#__cbx_company.customer_group_id) - its people follow it
 *                            through the cascade as they always do (ConfigboxCommerce2Company::
 *                            getCustomerGroupIdForPlatformUser()), their own records stay as they are.
 *                            A person (a party of the All customers list) gets it on their customer
 *                            record (#__configbox_users.group_id).
 *   Add to website group     The host's user groups (Joomla user groups, WordPress roles) - through the
 *   Remove from website group  KenedoPlatform layer. For a company: every person of it who has an
 *                            account; for a person: their account.
 *
 * Each answers what it did: how many changed, and each record it left alone with the reason. Every
 * change is written to the permissions log (configbox_permissions.log) with who made it.
 *
 * THE RULES
 *   - A sales partner always keeps a customer group (the company model refuses it - its message is the reason).
 *   - The company goes through its model (ConfigboxEntityApiHelper::updateForModel()): its validation, the
 *     regional sales manager's switches (ConfigboxCommerce2ManagerScope::assertMayChangeFields()) and
 *     the company.updated webhook all apply.
 *   - A person's customer record is changed in its group column alone, after the checks the customer
 *     model makes for a group (the group exists). Not through ConfigboxModelCustomers::store(): its
 *     validation is that of the whole profile (19 required address fields) and its storage makes a
 *     temporary account permanent - a group change would then be refused for every account with an
 *     incomplete address. What its store() does besides (the AI agent use note) is done here too.
 *   - A website group with back-office rights (listPlatformGroups()' `backOffice`) is given and taken
 *     by a Super User only, and so are the groups of an account that is a Super User. Nobody is taken
 *     out of their last group. Changing website groups needs the right to manage the website's users,
 *     and regional sales managers never get these actions.
 *
 * @see docs/technical/com_configbox_bulk_group_assignment.md
 */
class ConfigboxGroupAssignment {

	const KIND_COMPANIES = 'companies';
	const KIND_ACCOUNTS = 'accounts';
	/** Website accounts by their id - the setup assistant's accounts in no group, which often have no party */
	const KIND_PLATFORM_USERS = 'platform_users';

	/** At most this many records per action - a page of the list is far less. */
	const MAX_RECORDS = 500;

	// ================================================================================================
	// What the dialogs offer
	// ================================================================================================

	/**
	 * @return string[] Customer group id => title
	 */
	public static function getCustomerGroupChoices() {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `title` FROM `#__configbox_groups` ORDER BY `title`");

		$choices = array();

		foreach ((array) $db->loadObjectList() as $row) {
			$choices[(int) $row->id] = (string) $row->title;
		}

		return $choices;
	}

	/**
	 * Whether the website group actions can be offered to the current user at all.
	 *
	 * @return bool
	 */
	public static function websiteGroupsAvailable() {

		if (ConfigboxCommerce2ManagerScope::isRestricted()) {
			return false;
		}

		if (KenedoPlatform::p()->userCanEditPlatformUsers() == false) {
			return false;
		}

		return count(KenedoPlatform::p()->listPlatformGroups()) > 0;
	}

	/**
	 * The host's groups for the website group dialog: the groups of the setup checklist first (Direct
	 * customers, Sales partners, ...), then the others in the host's order. The host's root group
	 * (Joomla's Public) is no choice. A group with back-office rights is offered to a Super User only;
	 * for anybody else it is listed as not available.
	 *
	 * @return array[] each: id, title, depth, backOffice, available, setupRole ('' or the checklist's kind)
	 */
	public static function getWebsiteGroupChoices() {

		$groups = KenedoPlatform::p()->listPlatformGroups();
		$actorIsSuper = self::actorIsSuperUser();

		$setupIds = array();

		if (ConfigboxSetupGroups::isAvailable()) {
			foreach (ConfigboxSetupGroups::ROLES as $role) {
				$groupId = ConfigboxSetupGroups::getGroupId($role);
				if ($groupId) {
					$setupIds[(string) $groupId] = $role;
				}
			}
		}

		$first = array();
		$rest = array();

		foreach ($groups as $group) {

			// Joomla's Public: every visitor's group, nobody is put in it.
			if (is_numeric($group->id) && (int) $group->depth === 0) {
				continue;
			}

			$choice = array(
				'id'         => $group->id,
				'title'      => (string) $group->title,
				'depth'      => (int) $group->depth,
				'backOffice' => (bool) $group->backOffice,
				'available'  => ($actorIsSuper || $group->backOffice == false),
				'setupRole'  => isset($setupIds[(string) $group->id]) ? $setupIds[(string) $group->id] : '',
			);

			if ($choice['setupRole'] !== '') {
				$first[] = $choice;
			}
			else {
				$rest[] = $choice;
			}
		}

		// The storefront's kinds first: direct customers, sales partners, then the back office's.
		usort($first, function ($a, $b) {
			return array_search($a['setupRole'], ConfigboxSetupGroups::ROLES) - array_search($b['setupRole'], ConfigboxSetupGroups::ROLES);
		});

		return array_merge($first, $rest);
	}

	// ================================================================================================
	// Set customer group
	// ================================================================================================

	/**
	 * @param string $kind     companies | accounts
	 * @param int[]  $ids      Company ids, or party ids (the All customers list)
	 * @param int    $groupId  The customer group; 0 for a company: no group of its own (its people keep theirs)
	 * @return array success, message, changed (int), skipped (each: id, name, reason), notes (string[])
	 */
	public static function setCustomerGroup($kind, array $ids, $groupId) {

		$ids = self::cleanIds($ids);
		$groupId = (int) $groupId;

		if (!$ids) {
			return self::refusal(KText::_('BULK_GROUP_NOTHING_SELECTED', 'Select at least one row first.'));
		}

		if ($groupId === 0 && $kind !== self::KIND_COMPANIES) {
			return self::refusal(KText::_('BULK_GROUP_CHOOSE_CUSTOMER_GROUP', 'Choose a customer group.'));
		}

		$group = $groupId ? ConfigboxUserHelper::getGroupData($groupId) : null;

		if ($groupId && !$group) {
			return self::refusal(KText::_('Selected customer group does not exist.'));
		}

		$groupTitle = $group ? (string) $group->title : KText::_('BULK_GROUP_NO_COMPANY_GROUP', 'No group for the company');

		if ($kind === self::KIND_COMPANIES) {
			$result = self::setCompanyGroups($ids, $groupId, $groupTitle);
		}
		elseif ($kind === self::KIND_PLATFORM_USERS) {
			$result = self::setPlatformUserGroups($ids, $groupId, $groupTitle);
		}
		else {
			$result = self::setAccountGroups($ids, $groupId, $groupTitle);
		}

		$result['message'] = self::summarize(sprintf(KText::_('BULK_GROUP_CUSTOMER_GROUP_DONE', 'Customer group %s'), $groupTitle), $result);

		return $result;
	}

	/**
	 * @param int[]  $ids
	 * @param int    $groupId
	 * @param string $groupTitle
	 * @return array
	 */
	protected static function setCompanyGroups(array $ids, $groupId, $groupTitle) {

		$result = self::emptyResult();
		$model = KenedoModel::getModel('ConfigboxModelCompany');

		foreach ($ids as $id) {

			$company = ConfigboxCommerce2Company::getCompany($id);

			if (!$company || ConfigboxCommerce2ManagerScope::isVisible('#__cbx_company', $id) == false) {
				self::skip($result, $id, '#'.$id, KText::_('BULK_GROUP_NOT_FOUND', 'not found'));
				continue;
			}

			$name = (string) $company->company_name;
			$oldGroupId = (int) $company->customer_group_id;

			if ($oldGroupId === $groupId) {
				self::skip($result, $id, $name, KText::_('BULK_GROUP_ALREADY', 'already in that group'));
				continue;
			}

			try {
				ConfigboxEntityApiHelper::updateForModel($model, 'company', $id, array('customer_group_id' => $groupId ? $groupId : null));
			}
			catch (Exception $e) {
				self::skip($result, $id, $name, $e->getMessage());
				continue;
			}

			$result['changed']++;
			self::log('Company '.$id.' ("'.$name.'"): customer group '.($oldGroupId ?: 'none').' -> '.($groupId ?: 'none').' ("'.$groupTitle.'")');
		}

		ConfigboxCommerce2Company::flushCache();

		if ($result['changed']) {
			$result['notes'][] = KText::_('BULK_GROUP_COMPANY_PEOPLE_FOLLOW', 'The people of these companies get the company\'s group when they sign in; their own customer records are not changed.');
		}

		return $result;
	}

	/**
	 * @param int[]  $partyIds
	 * @param int    $groupId
	 * @param string $groupTitle
	 * @return array
	 */
	protected static function setAccountGroups(array $partyIds, $groupId, $groupTitle) {

		$result = self::emptyResult();
		$db = KenedoPlatform::getDb();
		$inCompany = array();

		foreach ($partyIds as $partyId) {

			$party = self::getParty($partyId);

			if (!$party || ConfigboxCommerce2ManagerScope::isVisible('#__cbx_party', $partyId) == false) {
				self::skip($result, $partyId, '#'.$partyId, KText::_('BULK_GROUP_NOT_FOUND', 'not found'));
				continue;
			}

			$name = (string) $party->display_name;

			if ($party->kind !== 'person') {
				self::skip($result, $partyId, $name, KText::_('BULK_GROUP_IS_COMPANY', 'is a company - set its group in the Companies list'));
				continue;
			}

			$cbUserIds = ConfigboxCommerce2Party::getCbUserIdsForParty($partyId);

			if (!$cbUserIds) {
				self::skip($result, $partyId, $name, KText::_('BULK_GROUP_NO_CUSTOMER_RECORD', 'has no customer account'));
				continue;
			}

			$changedHere = false;

			foreach ($cbUserIds as $cbUserId) {
				if (self::setCustomerRecordGroup($cbUserId, $groupId, $groupTitle, 'party '.$partyId.', "'.$name.'"')) {
					$changedHere = true;
				}
			}

			if (!$changedHere) {
				self::skip($result, $partyId, $name, KText::_('BULK_GROUP_ALREADY', 'already in that group'));
				continue;
			}

			$result['changed']++;

			$company = ConfigboxCommerce2Company::getCompanyForParty($partyId);

			if ($company && !empty($company->customer_group_id) && (int) $company->customer_group_id !== $groupId && $company->status === ConfigboxCommerce2Partner::STATUS_APPROVED) {
				$inCompany[] = $name.' ('.$company->company_name.')';
			}
		}

		if ($inCompany) {
			$result['notes'][] = sprintf(KText::_('BULK_GROUP_COMPANY_GROUP_APPLIES', 'Changed, but their company\'s customer group applies while they belong to it: %s.'), implode(', ', $inCompany));
		}

		return $result;
	}

	/**
	 * The customer group of website accounts, by account id: their customer records (#__configbox_users),
	 * the same column and rules as setAccountGroups(). An account the shop has no customer record for yet
	 * is skipped - it gets the default group when it first signs in or orders.
	 *
	 * @param int[]  $platformUserIds
	 * @param int    $groupId
	 * @param string $groupTitle
	 * @return array
	 */
	protected static function setPlatformUserGroups(array $platformUserIds, $groupId, $groupTitle) {

		$result = self::emptyResult();
		$db = KenedoPlatform::getDb();

		foreach ($platformUserIds as $platformUserId) {

			$contact = self::getPlatformUserContact($platformUserId);

			if (!$contact) {
				self::skip($result, $platformUserId, '#'.$platformUserId, KText::_('BULK_GROUP_NOT_FOUND', 'not found'));
				continue;
			}

			$name = (string) $contact['name'];

			$db->setPreparedQuery("SELECT `id` FROM `#__configbox_users` WHERE `platform_user_id` = :user AND `is_temporary` = 0", array('user' => (int) $platformUserId));
			$cbUserIds = array_map('intval', (array) $db->loadResultArray());

			if (!$cbUserIds) {
				self::skip($result, $platformUserId, $name, KText::_('BULK_GROUP_NO_CUSTOMER_RECORD_YET', 'has no customer record yet - gets the default customer group when it first signs in'));
				continue;
			}

			$changedHere = false;

			foreach ($cbUserIds as $cbUserId) {
				if (self::setCustomerRecordGroup($cbUserId, $groupId, $groupTitle, 'website user '.(int) $platformUserId.', "'.$name.'"')) {
					$changedHere = true;
				}
			}

			if (!$changedHere) {
				self::skip($result, $platformUserId, $name, KText::_('BULK_GROUP_ALREADY', 'already in that group'));
				continue;
			}

			$result['changed']++;
		}

		return $result;
	}

	/**
	 * One customer record into a customer group - the group column alone (see the class's rules).
	 *
	 * @param int    $cbUserId
	 * @param int    $groupId
	 * @param string $groupTitle
	 * @param string $whose For the log
	 * @return bool Whether it changed (false: no such record, a temporary one, or in the group already)
	 */
	protected static function setCustomerRecordGroup($cbUserId, $groupId, $groupTitle, $whose) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `group_id`, `is_temporary` FROM `#__configbox_users` WHERE `id` = :id", array('id' => (int) $cbUserId));
		$row = $db->loadObject();

		if (!$row || (int) $row->is_temporary === 1 || (int) $row->group_id === (int) $groupId) {
			return false;
		}

		$mayUseBefore = ConfigboxAgentAccess::mayUseAgents($cbUserId);

		$db->setPreparedQuery("UPDATE `#__configbox_users` SET `group_id` = :group WHERE `id` = :id", array('group' => (int) $groupId, 'id' => (int) $cbUserId));
		$db->query();

		// The customer model's store() notes a changed AI agent use; a group can change it.
		ConfigboxUserHelper::resetUserCache($cbUserId);
		ConfigboxAgentAccess::flushCache();
		ConfigboxAgentAccess::noteUseChange($cbUserId, $mayUseBefore);

		self::log('Customer '.(int) $cbUserId.' ('.$whose.'): customer group '.(int) $row->group_id.' -> '.(int) $groupId.' ("'.$groupTitle.'")');

		return true;
	}

	/**
	 * @param int|string $platformUserId
	 * @return array|null The host's contact (id, name, email, blocked ...), null for no such account
	 */
	protected static function getPlatformUserContact($platformUserId) {
		$platform = KenedoPlatform::p();
		return method_exists($platform, 'getPlatformUserContact') ? $platform->getPlatformUserContact($platformUserId) : null;
	}

	// ================================================================================================
	// Add to / remove from a website group
	// ================================================================================================

	/**
	 * @param string     $kind    companies | accounts
	 * @param int[]      $ids     Company ids, or party ids
	 * @param int|string $groupId The host's group
	 * @param bool       $add     true: add to the group, false: take out of it
	 * @return array success, message, changed (accounts), skipped (each: id, name, reason), notes
	 */
	public static function changeWebsiteGroup($kind, array $ids, $groupId, $add) {

		$ids = self::cleanIds($ids);

		if (ConfigboxCommerce2ManagerScope::isRestricted()) {
			return self::refusal(KText::_('BULK_GROUP_WEBSITE_NOT_FOR_MANAGERS', 'Regional sales managers cannot change website groups.'));
		}

		if (KenedoPlatform::p()->userCanEditPlatformUsers() == false) {
			return self::refusal(KText::_('BULK_GROUP_WEBSITE_NOT_ALLOWED', 'You are not allowed to manage the website\'s users, so you cannot change their groups.'));
		}

		if (!$ids) {
			return self::refusal(KText::_('BULK_GROUP_NOTHING_SELECTED', 'Select at least one row first.'));
		}

		$group = null;

		foreach (KenedoPlatform::p()->listPlatformGroups() as $candidate) {
			if ((string) $candidate->id === (string) $groupId && !(is_numeric($candidate->id) && (int) $candidate->depth === 0)) {
				$group = $candidate;
			}
		}

		if (!$group) {
			return self::refusal(KText::_('BULK_GROUP_CHOOSE_WEBSITE_GROUP', 'Choose a website group.'));
		}

		$actorIsSuper = self::actorIsSuperUser();

		if ($group->backOffice && !$actorIsSuper) {
			$refusal = self::refusal(sprintf(KText::_('BULK_GROUP_WEBSITE_BACK_OFFICE', 'The group %s may sign in to the back office or administer the website. Only a Super User can give or take it - this tool is for the website\'s customers.'), $group->title));
			self::log(($add ? 'Refused adding' : 'Refused removing').' the website group '.$group->id.' ("'.$group->title.'"): it has back-office rights and the user is no Super User');
			return $refusal;
		}

		$result = self::emptyResult();
		$platform = KenedoPlatform::p();

		foreach (self::getAccountsForRecords($kind, $ids, $result) as $account) {

			$userId = $account['platformUserId'];
			$label = $account['label'];

			if (!$actorIsSuper && $platform->platformUserIsSuperUser($userId)) {
				self::skip($result, $account['recordId'], $label, KText::_('BULK_GROUP_TARGET_SUPER_USER', 'is a Super User - only a Super User changes their groups'));
				continue;
			}

			$isIn = $platform->isUserInPlatformGroup($userId, $group->id);

			// An administrator decides this membership now: the store will not take it away by itself
			// (ConfigboxSetupGroups::leaveAutomatic()).
			ConfigboxSetupGroups::forgetAutomatic($userId, $group->id);

			if ($add) {

				if ($isIn) {
					self::skip($result, $account['recordId'], $label, KText::_('BULK_GROUP_ALREADY', 'already in that group'));
					continue;
				}

				if ($platform->addUserToPlatformGroup($userId, $group->id) == false) {
					self::skip($result, $account['recordId'], $label, KText::_('BULK_GROUP_WEBSITE_FAILED', 'the website did not take the change'));
					continue;
				}
			}
			else {

				if (!$isIn) {
					self::skip($result, $account['recordId'], $label, KText::_('BULK_GROUP_NOT_IN', 'not in that group'));
					continue;
				}

				if (count($platform->getPlatformGroupIdsOfUser($userId)) <= 1) {
					self::skip($result, $account['recordId'], $label, KText::_('BULK_GROUP_LAST_GROUP', 'it is their only website group - an account without a group cannot sign in'));
					continue;
				}

				if ($platform->removeUserFromPlatformGroup($userId, $group->id) == false) {
					self::skip($result, $account['recordId'], $label, KText::_('BULK_GROUP_WEBSITE_FAILED', 'the website did not take the change'));
					continue;
				}
			}

			$result['changed']++;
			self::log('Website user '.$userId.' ('.$label.'): '.($add ? 'added to' : 'taken out of').' group '.$group->id.' ("'.$group->title.'")');
		}

		$result['message'] = self::summarize(sprintf($add
			? KText::_('BULK_GROUP_WEBSITE_ADDED_TO', 'Added to the website group %s')
			: KText::_('BULK_GROUP_WEBSITE_REMOVED_FROM', 'Taken out of the website group %s'), $group->title), $result);

		return $result;
	}

	/**
	 * The website accounts behind the selected records: a company's people (every person who works at
	 * it and has an account), or the person of a party. Records without any are put on the skipped list.
	 *
	 * @param string $kind
	 * @param int[]  $ids
	 * @param array  $result
	 * @return array[] each: recordId, platformUserId, label
	 */
	protected static function getAccountsForRecords($kind, array $ids, array &$result) {

		$db = KenedoPlatform::getDb();
		$accounts = array();
		$seen = array();

		foreach ($ids as $id) {

			if ($kind === self::KIND_PLATFORM_USERS) {

				$contact = self::getPlatformUserContact($id);

				if (!$contact) {
					self::skip($result, $id, '#'.$id, KText::_('BULK_GROUP_NOT_FOUND', 'not found'));
					continue;
				}

				if (isset($seen[(string) $id])) {
					continue;
				}

				$seen[(string) $id] = true;
				$accounts[] = array('recordId' => $id, 'platformUserId' => $id, 'label' => (string) $contact['name']);
				continue;
			}

			if ($kind === self::KIND_COMPANIES) {

				$company = ConfigboxCommerce2Company::getCompany($id);

				if (!$company) {
					self::skip($result, $id, '#'.$id, KText::_('BULK_GROUP_NOT_FOUND', 'not found'));
					continue;
				}

				$db->setPreparedQuery("SELECT p.`platform_user_id`, p.`display_name`
					FROM `#__cbx_party_relationship` AS r
					JOIN `#__cbx_party` AS p ON p.`id` = r.`from_party_id`
					WHERE r.`to_party_id` = :company AND r.`relation` = 'works_at'
						AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
						AND p.`platform_user_id` IS NOT NULL AND p.`platform_user_id` <> 0
					ORDER BY p.`display_name`", array('company' => (int) $company->party_id));
				$people = (array) $db->loadObjectList();

				if (!$people) {
					self::skip($result, $id, (string) $company->company_name, KText::_('BULK_GROUP_COMPANY_NO_ACCOUNTS', 'nobody of this company has a user account'));
					continue;
				}

				foreach ($people as $person) {
					if (isset($seen[(string) $person->platform_user_id])) {
						continue;
					}
					$seen[(string) $person->platform_user_id] = true;
					$accounts[] = array('recordId' => $id, 'platformUserId' => $person->platform_user_id, 'label' => $person->display_name.' ('.$company->company_name.')');
				}
			}
			else {

				$party = self::getParty($id);

				if (!$party || ConfigboxCommerce2ManagerScope::isVisible('#__cbx_party', $id) == false) {
					self::skip($result, $id, '#'.$id, KText::_('BULK_GROUP_NOT_FOUND', 'not found'));
					continue;
				}

				if ($party->kind !== 'person') {
					self::skip($result, $id, (string) $party->display_name, KText::_('BULK_GROUP_IS_COMPANY_WEBSITE', 'is a company - use the Companies list to change the groups of its people'));
					continue;
				}

				if (empty($party->platform_user_id)) {
					self::skip($result, $id, (string) $party->display_name, KText::_('BULK_GROUP_NO_ACCOUNT', 'has no user account'));
					continue;
				}

				if (isset($seen[(string) $party->platform_user_id])) {
					continue;
				}

				$seen[(string) $party->platform_user_id] = true;
				$accounts[] = array('recordId' => $id, 'platformUserId' => $party->platform_user_id, 'label' => (string) $party->display_name);
			}
		}

		return $accounts;
	}

	// ================================================================================================
	// For the list tasks (ConfigboxControllerCompanies, ConfigboxControllerParties)
	// ================================================================================================

	/**
	 * The list's buttons for the bulk actions - added to what the model's getListingTasks() answers.
	 * Each carries .cb-needs-selection: configbox/groupAssignment keeps it disabled while no row is
	 * selected. The website groups only for somebody who may manage the website's users, on a host
	 * that has groups.
	 *
	 * @return array[]
	 */
	public static function getListingTasks() {

		$tasks = array(
			array('title' => KText::_('BULK_GROUP_TASK_CUSTOMER_GROUP', 'Set customer group'), 'task' => 'bulkSetCustomerGroup', 'class' => 'cb-needs-selection cb-bulk-customer-group'),
		);

		if (self::websiteGroupsAvailable()) {
			$tasks[] = array('title' => KText::_('BULK_GROUP_TASK_WEBSITE_ADD', 'Add to website group'), 'task' => 'bulkAddWebsiteGroup', 'class' => 'cb-needs-selection cb-bulk-website-add');
			$tasks[] = array('title' => KText::_('BULK_GROUP_TASK_WEBSITE_REMOVE', 'Remove from website group'), 'task' => 'bulkRemoveWebsiteGroup', 'class' => 'cb-needs-selection cb-bulk-website-remove');
		}

		return $tasks;
	}

	/**
	 * Above the list: how many rows are selected, and what the dialogs offer (as JSON for
	 * configbox/groupAssignment). Part of the list's markup, so it comes again with every refresh.
	 *
	 * @param string $kind companies | accounts
	 * @return string HTML
	 */
	public static function getSelectionBarHtml($kind) {

		$customerGroups = array();

		if ($kind === self::KIND_COMPANIES) {
			$customerGroups[] = array('id' => 0, 'title' => KText::_('COMMERCE2_COMPANY_GROUP_OWN', 'No group for the company - each person keeps their own'));
		}

		foreach (self::getCustomerGroupChoices() as $id => $title) {
			$customerGroups[] = array('id' => $id, 'title' => $title);
		}

		$config = array(
			'kind' => $kind,
			'customerGroups' => $customerGroups,
			'websiteGroups' => self::websiteGroupsAvailable() ? self::getWebsiteGroupChoices() : array(),
			'texts' => array(
				'selectedNone'   => KText::_('BULK_GROUP_SELECTED_NONE', 'Select rows with the boxes on the left - or all on this page with the box in the heading.'),
				'selectedOne'    => KText::_('BULK_GROUP_SELECTED_ONE', '1 selected'),
				'selectedMany'   => KText::_('BULK_GROUP_SELECTED_MANY', '%s selected'),
				'customerTitle'  => KText::_('BULK_GROUP_TASK_CUSTOMER_GROUP', 'Set customer group'),
				'customerLabel'  => KText::_('Customer Group'),
				'customerIntro'  => ($kind === self::KIND_COMPANIES)
					? KText::_('BULK_GROUP_CUSTOMER_INTRO_COMPANIES', 'The selected companies get this customer group. It decides the prices, tax and net or gross display for everybody who signs in for them. Their people\'s own customer records stay as they are. A sales partner always keeps a group.')
					: KText::_('BULK_GROUP_CUSTOMER_INTRO_ACCOUNTS', 'The customer accounts of the selected people get this customer group. It decides their prices, tax and net or gross display - unless they belong to a company with a group of its own; that one applies while they belong to it.'),
				'websiteAddTitle'    => KText::_('BULK_GROUP_TASK_WEBSITE_ADD', 'Add to website group'),
				'websiteRemoveTitle' => KText::_('BULK_GROUP_TASK_WEBSITE_REMOVE', 'Remove from website group'),
				'websiteLabel'   => KText::_('BULK_GROUP_WEBSITE_LABEL', 'Website group'),
				'websiteIntro'   => ($kind === self::KIND_COMPANIES)
					? KText::_('BULK_GROUP_WEBSITE_INTRO_COMPANIES', 'Every person of the selected companies who has a user account. Website groups decide which pages, menus and modules of the website somebody sees - prices come from the customer group.')
					: KText::_('BULK_GROUP_WEBSITE_INTRO_ACCOUNTS', 'The user accounts of the selected people. Website groups decide which pages, menus and modules of the website somebody sees - prices come from the customer group.'),
				'websiteRemoveNote' => KText::_('BULK_GROUP_WEBSITE_REMOVE_NOTE', 'Nobody is taken out of their last group.'),
				'setupGroups'    => KText::_('BULK_GROUP_WEBSITE_SETUP_GROUPS', 'Your kinds of account'),
				'otherGroups'    => KText::_('BULK_GROUP_WEBSITE_OTHER_GROUPS', 'Other groups'),
				'superUsersOnly' => KText::_('BULK_GROUP_WEBSITE_SUPER_ONLY', 'back office - Super Users only'),
				'choose'         => KText::_('BULK_GROUP_CHOOSE', 'Choose'),
				'apply'          => KText::_('BULK_GROUP_APPLY_TO', 'Apply to %s'),
				'cancel'         => KText::_('Cancel'),
				'working'        => KText::_('BULK_GROUP_WORKING', 'Working...'),
			),
		);

		return '<div class="cb-bulk-bar d-flex flex-wrap align-items-center gap-2 small text-body-secondary" data-kind="'.hsc($kind).'">'
			.'<span class="cb-bulk-count" aria-live="polite">'.hsc($config['texts']['selectedNone']).'</span>'
			.'<script type="application/json" class="cb-bulk-config">'.json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE).'</script>'
			.'</div>';
	}

	/**
	 * Runs one of the actions with what the list's dialog sent - `ids` (comma separated), `group_id`,
	 * and for the website group `mode` (add | remove) - and answers in the shape of the back office's
	 * JSON tasks: the result as data, its sentence as the feedback; a refusal of the whole action as
	 * a 400 with the reason.
	 *
	 * @param string $kind   companies | accounts
	 * @param string $action customer | website
	 */
	public static function respondToRequest($kind, $action) {

		$ids = self::cleanIds(KRequest::getString('ids', ''));

		if ($action === 'customer') {
			$result = self::setCustomerGroup($kind, $ids, KRequest::getInt('group_id', 0));
		}
		else {
			$result = self::changeWebsiteGroup($kind, $ids, KRequest::getString('group_id', ''), KRequest::getKeyword('mode', 'add') !== 'remove');
		}

		if (!$result['success']) {
			ConfigboxApiResponse::badRequest('BULK_GROUP_REFUSED', $result['message'])->send();
			return;
		}

		ConfigboxApiResponse::ok($result)->addMeta('feedback', $result['message'])->send();
	}

	// ================================================================================================
	// Helpers
	// ================================================================================================

	/**
	 * @param int $partyId
	 * @return object|null id, kind, display_name, platform_user_id
	 */
	protected static function getParty($partyId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `kind`, `display_name`, `platform_user_id` FROM `#__cbx_party` WHERE `id` = :id", array('id' => (int) $partyId));
		$row = $db->loadObject();
		return $row ? $row : null;
	}

	/**
	 * @return bool
	 */
	protected static function actorIsSuperUser() {
		$userId = KenedoPlatform::p()->getUserId();
		return $userId ? (bool) KenedoPlatform::p()->platformUserIsSuperUser($userId) : false;
	}

	/**
	 * @param mixed $ids
	 * @return int[]
	 */
	public static function cleanIds($ids) {

		if (!is_array($ids)) {
			$ids = explode(',', (string) $ids);
		}

		$clean = array_values(array_unique(array_filter(array_map('intval', $ids))));

		return array_slice($clean, 0, self::MAX_RECORDS);
	}

	/** @return array */
	protected static function emptyResult() {
		return array('success' => true, 'message' => '', 'changed' => 0, 'skipped' => array(), 'notes' => array());
	}

	/**
	 * @param string $message
	 * @return array
	 */
	protected static function refusal($message) {
		$result = self::emptyResult();
		$result['success'] = false;
		$result['message'] = $message;
		return $result;
	}

	/**
	 * @param array  $result
	 * @param int    $id
	 * @param string $name
	 * @param string $reason
	 */
	protected static function skip(array &$result, $id, $name, $reason) {
		$result['skipped'][] = array('id' => (int) $id, 'name' => (string) $name, 'reason' => (string) $reason);
	}

	/**
	 * "Customer group Trade: 3 changed, 1 skipped."
	 *
	 * @param string $what
	 * @param array  $result
	 * @return string
	 */
	protected static function summarize($what, array $result) {
		return sprintf(KText::_('BULK_GROUP_SUMMARY', '%1$s: %2$s changed, %3$s skipped.'), $what, (int) $result['changed'], count($result['skipped']));
	}

	/**
	 * @param string $what
	 */
	protected static function log($what) {
		$userId = KenedoPlatform::p()->getUserId();
		KLog::log('Bulk group change by user '.(int) $userId.' ('.KenedoPlatform::p()->getUserName($userId).'): '.$what.'.', 'permissions');
	}

}
