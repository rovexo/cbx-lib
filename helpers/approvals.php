<?php
defined('CB_VALID_ENTRY') or die();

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
 * @see docs/technical/com_configbox_approvals.md
 */
class ConfigboxApprovals {

	/** The capability every platform maps onto its permission system (KenedoPlatform::canPlatformUser()). */
	const CAPABILITY = 'approvals';

	const SCOPE_STORE = 'store';
	const SCOPE_COMPANY = 'company';

	const TYPE_SALES_PARTNER   = 'sales_partner';
	const TYPE_DIRECT_CUSTOMER = 'direct_customer';
	const TYPE_COMPANY_CHANGE  = 'company_change';
	const TYPE_AGENT_USE       = 'ai_agent';
	const TYPE_MACHINE_ACCESS  = 'machine_access';
	const TYPE_AGENT_ORDER     = 'agent_order';
	const TYPE_PRICE_RELEASE   = 'price_release';
	const TYPE_COMPANY_ORDER   = 'company_order';

	/** @var bool[] platform user id => may decide store approvals, per request */
	protected static $mayDecideStore = array();

	/** @var int|string|null Who decides in this request when it is not the signed-in user (actAs()) */
	protected static $actingUserId = null;

	/**
	 * Decide as this account for the rest of the request - for a process that has no signed-in user
	 * (test automation, a command run for somebody). null: the signed-in user again.
	 *
	 * @param int|string|null $platformUserId
	 */
	public static function actAs($platformUserId) {
		self::$actingUserId = $platformUserId;
		// The regional sales manager's narrowing follows (it reads the back-office user otherwise).
		ConfigboxCommerce2ManagerScope::$actingUserId = $platformUserId;
		ConfigboxCommerce2ManagerScope::flushCache();
		self::flushCache();
	}

	/** @return bool Whether this request decides for somebody named (actAs()), not for whoever is signed in */
	public static function isActingForSomebody() {
		return (self::$actingUserId !== null);
	}

	/**
	 * @return int|string The account deciding in this request: actAs()'s, else the signed-in user (0: nobody)
	 */
	public static function getCurrentUserId() {
		return (self::$actingUserId !== null) ? self::$actingUserId : KenedoPlatform::p()->getUserId();
	}

	/**
	 * Whether a decision of this request is made in the back office - the back office's screens (Account requests,
	 * a company's or an order's page, System accesses), not the storefront's Approvals page, the REST API or somebody
	 * acted for (actAs()). Its decider is then a back-office user: on Magento an admin user, with ids of its own.
	 *
	 * @return bool
	 */
	public static function decidesInBackOffice() {

		if (self::$actingUserId !== null) {
			return false;
		}

		try {
			return (bool) KenedoPlatform::p()->isAdminArea();
		}
		catch (Throwable $e) {
			// No area in this request (Magento's console before an area is set): not the back office.
			return false;
		}
	}

	/**
	 * The id a decision of this request records as its decider: the back-office user in the back office
	 * (ConfigboxBackOfficeAccounts::getCurrentUserId()), the website account anywhere else (getCurrentUserId()).
	 * Stored together with decidesInBackOffice(), which says where to look the id up (getDeciderName()).
	 *
	 * @return int
	 */
	public static function getDeciderUserId() {
		return (int) (self::decidesInBackOffice() ? ConfigboxBackOfficeAccounts::getCurrentUserId() : self::getCurrentUserId());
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

		if (!(int) $platformUserId) {
			return '';
		}

		return !empty($inBackOffice) ? ConfigboxBackOfficeAccounts::getFullName($platformUserId) : self::getUserName($platformUserId);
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

		$tables = array(
			self::TYPE_SALES_PARTNER   => array('#__cbx_company_user', 'decided_in_back_office'),
			self::TYPE_DIRECT_CUSTOMER => array('#__cbx_company_user', 'decided_in_back_office'),
			self::TYPE_COMPANY_CHANGE  => array('#__cbx_company_change_request', 'decided_in_back_office'),
			self::TYPE_AGENT_USE       => array('#__cbx_agent_request', 'decided_in_back_office'),
			self::TYPE_MACHINE_ACCESS  => array('#__cbx_machine_access', 'decided_in_back_office'),
			self::TYPE_AGENT_ORDER     => array('#__cbx_quote', 'store_approval_decided_in_back_office'),
		);

		if (!isset($tables[$type])) {
			return;
		}

		$targets = array(array($tables[$type][0], $tables[$type][1], (int) $id));

		if ($type === self::TYPE_AGENT_ORDER && (int) $orderId) {
			$targets[] = array('#__cbx_order', 'store_approval_decided_in_back_office', (int) $orderId);
		}

		$db = KenedoPlatform::getDb();

		foreach ($targets as $target) {

			// Not every install has the column yet while its migrations are still running (3.8.710).
			if (!$target[2] || ConfigboxUpdateHelper::tableFieldExists($target[0], $target[1]) == false) {
				continue;
			}

			$db->setPreparedQuery("UPDATE `".$target[0]."` SET `".$target[1]."` = :marker WHERE `id` = :id", array('marker' => $inBackOffice ? 1 : 0, 'id' => $target[2]));
			$db->query();
		}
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
	 *   adjustable   what can only be adjusted in the back office (a decision on the page takes the
	 *                request as it was asked; '' when the page offers all there is)
	 *   decisions    the buttons: approve, decline (price_release: release the prices, or decline the
	 *                request with a message to the buyer - Commerce2QuoteService::decline())
	 *   capability   the permission that decides them: approvals (configbox.approvals), for quotes waiting
	 *                for prices price_quotes (configbox.price_quotes, ConfigboxQuotePricing)
	 *
	 * @return array[] type => definition
	 */
	public static function getTypes() {

		$commerce = ConfigboxCommerce2Settings::isEnabled();

		$types = array(
			self::TYPE_SALES_PARTNER => array(
				'scope'       => self::SCOPE_STORE,
				'label'       => KText::_('COMMERCE2_REQUEST_TYPE_PARTNER', 'Sales partner'),
				'labelPlural' => KText::_('APPROVALS_TYPE_SALES_PARTNER', 'Sales partner account requests'),
				'inUse'       => $commerce && ConfigboxCommerce2Partner::isEnabled(),
				'managers'    => true,
				'decisions'   => array('approve', 'decline'),
			),
			self::TYPE_DIRECT_CUSTOMER => array(
				'scope'       => self::SCOPE_STORE,
				'label'       => KText::_('COMMERCE2_REQUEST_TYPE_DIRECT', 'Direct customer'),
				'labelPlural' => KText::_('APPROVALS_TYPE_DIRECT_CUSTOMER', 'Company account requests'),
				'inUse'       => $commerce && ConfigboxCommerce2CustomerArea::hasQueue(),
				'managers'    => false,
				'decisions'   => array('approve', 'decline'),
			),
			self::TYPE_COMPANY_CHANGE => array(
				'scope'       => self::SCOPE_STORE,
				'label'       => KText::_('COMPANY_CHANGE_REQUEST_TYPE', 'Company details change'),
				'labelPlural' => KText::_('COMPANY_CHANGE_REQUEST_TYPE_PLURAL', 'Company details changes'),
				// Sales partners ask for them, and so do the company accounts of direct customers.
				'inUse'       => $commerce && (ConfigboxCommerce2Partner::isEnabled() || ConfigboxCommerce2CustomerArea::isEnabled()),
				'managers'    => true,
				'decisions'   => array('approve', 'decline'),
			),
			self::TYPE_AGENT_USE => array(
				'scope'       => self::SCOPE_STORE,
				'label'       => KText::_('AGENT_REQUESTS_TITLE', 'AI agent use'),
				'labelPlural' => KText::_('AGENT_REQUESTS_TITLE', 'AI agent use'),
				'inUse'       => ConfigboxAgentAccess::hasQueue(),
				'managers'    => ConfigboxAgentAccess::managersDecide(),
				'decisions'   => array('approve', 'decline'),
			),
		);

		if (self::machineAccessIsInstalled()) {
			$types[self::TYPE_MACHINE_ACCESS] = array(
				'scope'       => self::SCOPE_STORE,
				'label'       => KText::_('APPROVALS_TYPE_MACHINE_ACCESS_ONE', 'System access'),
				'labelPlural' => KText::_('APPROVALS_TYPE_MACHINE_ACCESS', 'Access for systems'),
				'inUse'       => (bool) ConfigboxMachineAccess::hasQueue(),
				'managers'    => ConfigboxAgentAccess::managersDecide(),
				'decisions'   => array('approve', 'decline'),
			);
		}

		$types[self::TYPE_AGENT_ORDER] = array(
			'scope'       => self::SCOPE_STORE,
			'label'       => KText::_('APPROVALS_TYPE_AGENT_ORDER_ONE', 'AI agent order'),
			'labelPlural' => KText::_('APPROVALS_TYPE_AGENT_ORDER', 'Orders placed by AI agents'),
			'inUse'       => $commerce && (ConfigboxAgentAccess::holdsAgentOrders() || self::countRows("SELECT COUNT(*) FROM `#__cbx_quote` WHERE `store_approval_status` = 'pending'", '#__cbx_quote', 'store_approval_status') > 0),
			'managers'    => false,
			'decisions'   => array('approve', 'decline'),
		);

		$types[self::TYPE_PRICE_RELEASE] = array(
			'scope'       => self::SCOPE_STORE,
			'label'       => KText::_('APPROVALS_TYPE_PRICE_RELEASE_ONE', 'Quote waiting for prices'),
			'labelPlural' => KText::_('APPROVALS_TYPE_PRICE_RELEASE', 'Quotes waiting for prices'),
			'inUse'       => $commerce && (Commerce2QuoteService::getStorePricingMode() === 'on_request' || self::countRows("SELECT COUNT(*) FROM `#__cbx_quote` WHERE `status` = 'requested'", '#__cbx_quote', 'status') > 0),
			'managers'    => true,
			'decisions'   => array('approve', 'decline'),
			'capability'  => ConfigboxQuotePricing::CAPABILITY,
		);

		$types[self::TYPE_COMPANY_ORDER] = array(
			'scope'       => self::SCOPE_COMPANY,
			'label'       => KText::_('APPROVALS_TYPE_COMPANY_ORDER_ONE', 'Order above a limit'),
			'labelPlural' => KText::_('APPROVALS_TYPE_COMPANY_ORDER', 'Orders above a limit'),
			'inUse'       => $commerce,
			'managers'    => false,
			'decisions'   => array('approve', 'decline'),
		);

		foreach ($types as $key => $definition) {
			if (!isset($definition['capability'])) {
				$types[$key]['capability'] = self::CAPABILITY;
			}
		}

		return $types;
	}

	/**
	 * Whether the current person holds the permission that decides a kind of the store's.
	 *
	 * @param array $definition getType()
	 * @return bool
	 */
	public static function mayDecideKind(array $definition) {
		return ($definition['capability'] === ConfigboxQuotePricing::CAPABILITY) ? ConfigboxQuotePricing::mayPrice() : self::mayDecideStore();
	}

	/**
	 * @return string[] The kinds the store decides (for recipients, the setup checklist)
	 */
	public static function getStoreTypes() {

		$out = array();

		foreach (self::getTypes() as $type => $definition) {
			if ($definition['scope'] === self::SCOPE_STORE) {
				$out[] = $type;
			}
		}

		return $out;
	}

	/**
	 * @param string $type
	 * @return array|null
	 */
	public static function getType($type) {
		$types = self::getTypes();
		return isset($types[$type]) ? $types[$type] : null;
	}

	/**
	 * Job Z's access for systems (ERP, purchasing) brings a request of its own. It is a module of its
	 * own; where it is not installed the kind does not exist.
	 *
	 * @return bool
	 */
	public static function machineAccessIsInstalled() {
		return class_exists('ConfigboxMachineAccess') && method_exists('ConfigboxMachineAccess', 'decide') && method_exists('ConfigboxMachineAccess', 'getQueueRows')
			&& ConfigboxUpdateHelper::tableExists('#__cbx_machine_access');
	}

	/**
	 * @param string $sql
	 * @param string $table
	 * @param string $column
	 * @return int 0 while the column is not there yet (a migration still to run)
	 */
	protected static function countRows($sql, $table, $column) {

		if (ConfigboxUpdateHelper::tableFieldExists($table, $column) == false) {
			return 0;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery($sql);

		return (int) $db->loadResult();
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

		if ($platformUserId === null && self::$actingUserId === null && substr(PHP_SAPI, 0, 3) == 'cli') {
			return true;
		}

		$platform = KenedoPlatform::p();

		// Where the back office has accounts of its own (Magento: admin users, ids of their own), a person
		// signed in there is asked as that admin user - the storefront's current user is somebody else
		// (or nobody), and a customer id must never be looked up among the admin users.
		$separateBackOffice = (method_exists($platform, 'backOfficeUsersAreStorefrontAccounts') && !$platform->backOfficeUsersAreStorefrontAccounts());

		if ($separateBackOffice && $platformUserId === null && self::$actingUserId === null) {
			$backOfficeUserId = (int) $platform->getBackOfficeUserId();
			if ($backOfficeUserId) {
				$key = 'backoffice:'.$backOfficeUserId;
				if (!isset(self::$mayDecideStore[$key])) {
					try {
						self::$mayDecideStore[$key] = (bool) $platform->canBackOfficeUser(self::CAPABILITY, $backOfficeUserId);
					}
					catch (Throwable $e) {
						KLog::log('Approvals: the platform could not say whether back-office user '.$backOfficeUserId.' may decide approvals, taken as no. '.$e->getMessage(), 'error');
						self::$mayDecideStore[$key] = false;
					}
				}
				return self::$mayDecideStore[$key];
			}
		}

		if ($platformUserId === null) {
			$platformUserId = self::getCurrentUserId();
		}

		if (!$platformUserId) {
			return false;
		}

		$key = (string) $platformUserId;

		if (isset(self::$mayDecideStore[$key])) {
			return self::$mayDecideStore[$key];
		}

		// Named in Settings › Approvals: the store chose this account to decide (3.8.285). The website
		// group it is put into only shows it the Approvals menu item.
		if (ConfigboxApprovalRecipients::isListed($platformUserId)) {
			return self::$mayDecideStore[$key] = true;
		}

		try {
			if (method_exists($platform, 'canPlatformUser')) {
				$may = (bool) $platform->canPlatformUser(self::CAPABILITY, $platformUserId);
			}
			else {
				// Only where a website account and a back-office user are the same account.
				$may = $separateBackOffice ? false : (bool) $platform->canBackOfficeUser(self::CAPABILITY, $platformUserId);
			}
		}
		catch (Throwable $e) {
			KLog::log('Approvals: the platform could not say whether user '.$key.' may decide approvals, taken as no. '.$e->getMessage(), 'error');
			$may = false;
		}

		return self::$mayDecideStore[$key] = $may;
	}

	/** Forget what this request found out (after a permission or group change). */
	public static function flushCache() {
		self::$mayDecideStore = array();
	}

	/**
	 * Why the current person may not decide one approval - '' when they may.
	 *
	 * @param string $type
	 * @param object $row The approval as its kind keeps it (getRow())
	 * @return string
	 */
	public static function getBlocker($type, $row) {

		$definition = self::getType($type);
		$notYours = KText::_('APPROVALS_NOT_YOURS', 'This approval is not yours to give.');

		if (!$definition || !$row) {
			return $notYours;
		}

		if ($definition['scope'] === self::SCOPE_COMPANY) {
			$partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();
			return $partyId ? ConfigboxCommerce2Mandate::getDecisionBlocker($row, $partyId) : $notYours;
		}

		if (self::mayDecideKind($definition) == false) {
			return $notYours;
		}

		// A regional sales manager: their own sales partners, and only where the store lets them.
		if (ConfigboxCommerce2ManagerScope::isRestricted()) {

			if ($definition['managers'] == false) {
				return KText::_('APPROVALS_STORE_DECIDES', 'This is decided by the administration of your store.');
			}

			switch ($type) {

				case self::TYPE_SALES_PARTNER:
					if (ConfigboxCommerce2ManagerScope::may('requests') == false || !in_array((int) $row->id, ConfigboxCommerce2ManagerScope::getVisibleRequestIds(), true)) {
						return KText::_('COMMERCE2_REQUESTS_LOCKED', 'You can see this request. Approving and declining is done by the administration of your store.');
					}
					break;

				case self::TYPE_COMPANY_CHANGE:
					if (ConfigboxCommerce2ManagerScope::may('requests') == false || !in_array((int) $row->company_id, ConfigboxCommerce2ManagerScope::getVisiblePartnerIds(), true)) {
						return KText::_('COMMERCE2_REQUESTS_LOCKED', 'You can see this request. Approving and declining is done by the administration of your store.');
					}
					break;

				case self::TYPE_AGENT_USE:
					if (ConfigboxAgentAccess::mayDecideRequest($row) == false) {
						return $notYours;
					}
					break;

				case self::TYPE_MACHINE_ACCESS:
					if (ConfigboxMachineAccess::mayDecide($row) == false) {
						return $notYours;
					}
					break;

				case self::TYPE_PRICE_RELEASE:
					if (ConfigboxQuotePricing::mayPriceQuote($row) == false) {
						return KText::_('QUOTE_PRICING_NOT_YOUR_PARTNER', 'This quote is not one of your sales partners\' - it is priced by the administration of your store.');
					}
					break;
			}
		}

		return '';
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

		$items = array();

		foreach (self::getTypes() as $type => $definition) {

			if ($onlyType !== '' && $onlyType !== $type) {
				continue;
			}

			if ($definition['scope'] === self::SCOPE_STORE && self::mayDecideKind($definition) == false) {
				continue;
			}

			// A regional sales manager: only the kinds the managers decide.
			if ($definition['scope'] === self::SCOPE_STORE && ConfigboxCommerce2ManagerScope::isRestricted() && $definition['managers'] == false) {
				continue;
			}

			foreach (self::getPendingRows($type) as $row) {
				$item = self::getItem($type, $row);
				// The page shows what the person may decide; nothing else.
				if ($item->mayDecide) {
					$items[] = $item;
				}
			}
		}

		return $items;
	}

	/**
	 * @return int How many approvals wait for the current person
	 */
	public static function countPending() {
		return count(self::getPending());
	}

	/**
	 * The rows of one kind that wait, as the kind's own list gives them (narrowed for a regional sales
	 * manager where the kind narrows).
	 *
	 * @param string $type
	 * @return object[]
	 */
	public static function getPendingRows($type) {

		try {

			switch ($type) {

				case self::TYPE_SALES_PARTNER:
				case self::TYPE_DIRECT_CUSTOMER:
				case self::TYPE_COMPANY_CHANGE:
				case self::TYPE_AGENT_USE:
					return ConfigboxCommerce2CustomerArea::getPendingForQueue($type);

				case self::TYPE_MACHINE_ACCESS:
					return self::machineAccessIsInstalled() ? (array) ConfigboxMachineAccess::getQueueRows() : array();

				case self::TYPE_AGENT_ORDER:
					return ConfigboxAgentAccess::getPendingStoreApprovals();

				case self::TYPE_PRICE_RELEASE:
					return self::getQuotesWaitingForPrices();

				case self::TYPE_COMPANY_ORDER:
					$partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();
					return $partyId ? ConfigboxCommerce2Mandate::getPendingFor($partyId) : array();
			}
		}
		catch (Throwable $e) {
			KLog::log('Approvals: listing "'.$type.'" failed: '.$e->getMessage(), 'error');
		}

		return array();
	}

	/**
	 * @return object[] cbx_quote rows waiting for the store's prices, with customer_name, author_name
	 */
	protected static function getQuotesWaitingForPrices() {

		// A regional sales manager: their own sales partners' quotes.
		$narrow = '';
		if (ConfigboxCommerce2ManagerScope::isRestricted()) {
			$partnerIds = array_map('intval', ConfigboxCommerce2ManagerScope::getVisiblePartnerIds());
			$narrow = $partnerIds ? ' AND d.`sales_partner_id` IN ('.implode(',', $partnerIds).')' : ' AND 0 = 1';
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT d.*, c.`display_name` AS `customer_name`, a.`display_name` AS `author_name`
			FROM `#__cbx_quote` AS d
			LEFT JOIN `#__cbx_party` AS c ON c.`id` = d.`customer_party_id`
			LEFT JOIN `#__cbx_party` AS a ON a.`id` = d.`author_party_id`
			WHERE d.`status` = 'requested'".$narrow."
			ORDER BY d.`created_at`, d.`id`");

		return (array) $db->loadObjectList();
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

		$definition = self::getType($type);

		$item = new stdClass();
		$item->type = $type;
		$item->typeLabel = $definition ? $definition['label'] : $type;
		$item->id = (int) $row->id;
		$item->key = $type.'-'.(int) $row->id;
		$item->title = '';
		$item->subtitle = '';
		$item->requestedAt = '';
		$item->requestedBy = '';
		$item->facts = array();
		$item->said = '';
		$item->amount = '';
		$item->link = '';
		$item->backOfficeLink = '';
		$item->decisions = $definition ? $definition['decisions'] : array();
		$item->row = $row;

		switch ($type) {

			case self::TYPE_SALES_PARTNER:
			case self::TYPE_DIRECT_CUSTOMER:
				$item->title = (string) $row->display_name;
				$item->subtitle = (string) $row->company_name;
				$item->requestedAt = !empty($row->requested_at) ? (string) $row->requested_at : (string) $row->created_at;
				$info = is_array($row->info) ? $row->info : array();
				if (!empty($row->email)) {
					$item->facts[KText::_('APPROVALS_FACT_EMAIL', 'E-mail')] = (string) $row->email;
				}
				$place = trim(implode(', ', array_filter(array(
					trim(trim((string) (isset($info['postal_code']) ? $info['postal_code'] : '')).' '.trim((string) (isset($info['city']) ? $info['city'] : ''))),
					empty($info['country_code']) ? '' : ConfigboxCountryHelper::getRegionLine((string) $info['country_code']),
				))));
				if ($place !== '') {
					$item->facts[KText::_('APPROVALS_FACT_PLACE', 'Where')] = $place;
				}
				if (!empty($info['tax_id'])) {
					$item->facts[KText::_('APPROVALS_FACT_TAX_ID', 'VAT ID')] = (string) $info['tax_id'];
				}
				$item->said = isset($info['application_note']) ? trim((string) $info['application_note']) : '';
				$item->backOfficeLink = 'index.php?option=com_configbox&controller=companies&show=requests&request_type='.$type;
				break;

			case self::TYPE_COMPANY_CHANGE:
				$item->title = (string) $row->company_name;
				$item->subtitle = (string) $row->display_name;
				$item->requestedAt = (string) $row->requested_at;
				$fields = ConfigboxCommerce2CompanyChange::getFields();
				foreach ((array) $row->proposed as $name => $value) {
					$label = isset($fields[$name]) ? $fields[$name]['label'] : $name;
					$was = isset($row->previous[$name]) ? ConfigboxCommerce2CompanyChange::displayValue($name, $row->previous[$name]) : '';
					$item->facts[$label] = (($was !== '') ? $was : '-').' → '.((trim((string) $value) !== '') ? ConfigboxCommerce2CompanyChange::displayValue($name, $value) : '-');
				}
				$item->said = trim((string) $row->message);
				$item->backOfficeLink = 'index.php?option=com_configbox&controller=companies&task=edit&id='.(int) $row->company_id;
				break;

			case self::TYPE_AGENT_USE:
				$item->title = (string) $row->display_name;
				$item->subtitle = (string) $row->company_name;
				$item->requestedAt = (string) $row->requested_at;
				$intents = ConfigboxAgentAccess::getIntents();
				if (!empty($row->email)) {
					$item->facts[KText::_('APPROVALS_FACT_EMAIL', 'E-mail')] = (string) $row->email;
				}
				if (trim((string) $row->software) !== '') {
					$item->facts[KText::_('AGENT_REQUEST_FIELD_SOFTWARE', 'Which AI assistant or software')] = (string) $row->software;
				}
				$item->facts[KText::_('AGENT_REQUEST_FIELD_INTENT', 'What it should be able to do')] = isset($intents[$row->intent]) ? $intents[$row->intent] : (string) $row->intent;
				$item->said = trim((string) $row->purpose);
				$item->backOfficeLink = 'index.php?option=com_configbox&controller=companies&show=requests&request_type='.$type;
				break;

			case self::TYPE_MACHINE_ACCESS:
				$item->title = (string) $row->name;
				$item->subtitle = (string) $row->company_name;
				$item->requestedBy = (string) $row->display_name;
				$item->requestedAt = (string) $row->requested_at;
				if (isset($row->software) && trim((string) $row->software) !== '') {
					$item->facts[KText::_('MACHINE_ACCESS_FIELD_SOFTWARE', 'Which software')] = (string) $row->software;
				}
				if (isset($row->powers)) {
					$powers = ConfigboxMachineAccess::getPowers();
					$item->facts[KText::_('MACHINE_ACCESS_FIELD_POWERS', 'What it may do')] = isset($powers[$row->powers]) ? $powers[$row->powers] : (string) $row->powers;
				}
				$item->said = isset($row->purpose) ? trim((string) $row->purpose) : '';
				$item->backOfficeLink = 'index.php?option=com_configbox&controller=companies&show=requests&request_type='.$type;
				break;

			case self::TYPE_AGENT_ORDER:
				$item->title = sprintf(KText::_('APPROVALS_QUOTE_TITLE', 'Quote %s'), $row->quote_number);
				$item->subtitle = (string) $row->customer_name;
				$item->requestedBy = (string) $row->requested_by_name;
				$item->requestedAt = (string) $row->store_approval_requested_at;
				$item->amount = self::formatAmount($row->total_net, $row->currency);
				$item->facts[KText::_('APPROVALS_FACT_AGENT', 'AI agent')] = ConfigboxAgentAccess::getAgentLabel($row);
				// The store's people see a quote on the pricing page - the buyer's page is the buyer's only.
				$item->link = ConfigboxQuotePricing::mayViewQuote($row) ? ConfigboxQuotePricing::getPageLink((int) $row->id) : '';
				$item->backOfficeLink = ConfigboxAgentAccess::getOrderQueueLink();
				break;

			case self::TYPE_PRICE_RELEASE:
				$item->title = sprintf(KText::_('APPROVALS_QUOTE_TITLE', 'Quote %s'), $row->quote_number);
				$item->subtitle = (string) $row->customer_name;
				$item->requestedBy = (string) $row->author_name;
				$item->requestedAt = (string) $row->created_at;
				$item->amount = self::formatAmount($row->total_net, $row->currency);
				$item->facts[KText::_('APPROVALS_FACT_CALCULATED', 'As calculated')] = $item->amount.' '.KText::_('APPROVALS_NET', 'net');
				$item->link = ConfigboxQuotePricing::getPageLink((int) $row->id);
				$item->backOfficeLink = 'index.php?option=com_configbox&controller=quotes&task=edit&id='.(int) $row->id;
				break;

			case self::TYPE_COMPANY_ORDER:
				$item->title = sprintf(KText::_('APPROVALS_QUOTE_TITLE', 'Quote %s'), $row->quote_number);
				$item->subtitle = (string) $row->customer_name;
				$item->requestedBy = (string) $row->requested_by_name;
				$item->requestedAt = (string) $row->approval_requested_at;
				$item->amount = self::formatAmount($row->total_net, $row->currency);
				$item->facts[KText::_('COMMERCE2_COMPANY_LIMIT', 'Limit')] = self::formatAmount($row->approval_limit_net, ConfigboxCurrencyHelper::getBaseCurrency()->code);
				$item->said = trim((string) $row->approval_note);
				$item->link = 'index.php?option=com_configbox&controller=commerce2quotes&task=showQuote&quote_id='.(int) $row->id;
				break;
		}

		$item->blocker = self::getBlocker($type, $row);
		$item->mayDecide = ($item->blocker === '');

		return $item;
	}

	/**
	 * How long somebody has been waiting, in days: "today", "yesterday", "9 days ago".
	 *
	 * @param string $datetime UTC, as stored
	 * @return string
	 */
	public static function getAgo($datetime) {

		$then = DateTime::createFromFormat('!Y-m-d', KenedoTimeHelper::getFormattedOnly($datetime, 'Y-m-d'));
		$today = DateTime::createFromFormat('!Y-m-d', KenedoTimeHelper::getFormattedOnly('now', 'Y-m-d'));

		if (!$then || !$today) {
			return '';
		}

		$days = (int) $then->diff($today)->format('%r%a');

		if ($days <= 0) {
			return KText::_('APPROVALS_AGO_TODAY', 'today');
		}

		return ($days === 1) ? KText::_('APPROVALS_AGO_YESTERDAY', 'yesterday') : sprintf(KText::_('APPROVALS_AGO_DAYS', '%s days ago'), $days);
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

		$code = ($isPartner && isset($company->partner_code)) ? trim((string) $company->partner_code) : '';
		$what = trim(($isPartner ? KText::_('APPROVALS_SIMILAR_PARTNER', 'Your sales partner') : KText::_('APPROVALS_SIMILAR_COMPANY', 'Your customer')).' '.$code);
		$city = trim((string) $company->city);

		return (($city !== '') ? sprintf(KText::_('APPROVALS_SIMILAR_IN', '%1$s in %2$s.'), $what, $city) : $what.'.').' '.KText::_('APPROVALS_SIMILAR_NAME', 'The name is alike.');
	}

	/**
	 * @param mixed  $amount
	 * @param string $currency
	 * @return string The store's money format (symbol, the language's marks): "€ 15,000.00", "15.000,00 €"
	 */
	public static function formatAmount($amount, $currency) {
		return ConfigboxCurrencyHelper::getFormattedIn((float) $amount, (string) $currency);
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

		$id = (int) $id;
		$db = KenedoPlatform::getDb();

		switch ($type) {

			case self::TYPE_SALES_PARTNER:
			case self::TYPE_DIRECT_CUSTOMER:
				$row = ConfigboxCommerce2Partner::getEmployeeById($id);
				if ($row && ConfigboxCommerce2CustomerArea::getRequestTypeOf($row) !== $type) {
					return null;
				}
				return $row ? $row : null;

			case self::TYPE_COMPANY_CHANGE:
				return ConfigboxCommerce2CompanyChange::getRequest($id);

			case self::TYPE_AGENT_USE:
				return ConfigboxAgentAccess::getRequest($id);

			case self::TYPE_MACHINE_ACCESS:
				return self::machineAccessIsInstalled() ? ConfigboxMachineAccess::get($id) : null;

			case self::TYPE_AGENT_ORDER:
			case self::TYPE_PRICE_RELEASE:
			case self::TYPE_COMPANY_ORDER:
				// With the names getItem() shows, as the lists of waiting quotes have them. Without them the
				// page's history had no customer - and on Magento, where a warning is an error, no page.
				$requester = ($type === self::TYPE_COMPANY_ORDER) ? "COALESCE(d.`approval_requested_by_party_id`, d.`author_party_id`)" : "d.`author_party_id`";
				$db->setPreparedQuery("SELECT d.*, c.`display_name` AS `customer_name`, a.`display_name` AS `author_name`, r.`display_name` AS `requested_by_name`
					FROM `#__cbx_quote` AS d
					LEFT JOIN `#__cbx_party` AS c ON c.`id` = d.`customer_party_id`
					LEFT JOIN `#__cbx_party` AS a ON a.`id` = d.`author_party_id`
					LEFT JOIN `#__cbx_party` AS r ON r.`id` = ".$requester."
					WHERE d.`id` = ?", array($id));
				$row = $db->loadObject();
				return $row ? $row : null;
		}

		return null;
	}

	/**
	 * Whether an approval still waits, and if not: how it ended, who decided and when.
	 *
	 * @param string      $type
	 * @param object|null $row getRow()
	 * @return object pending (bool), outcome (approved | declined | ''), decidedAt (UTC), decidedBy (a name)
	 */
	public static function getState($type, $row) {

		$state = new stdClass();
		$state->pending = false;
		$state->outcome = '';
		$state->decidedAt = '';
		$state->decidedBy = '';

		if (!$row) {
			return $state;
		}

		$userId = 0;
		$partyId = 0;
		// NULL before 3.8.710: a website account, as it was looked up then
		$inBackOffice = isset($row->decided_in_back_office) ? $row->decided_in_back_office : null;

		switch ($type) {

			case self::TYPE_SALES_PARTNER:
			case self::TYPE_DIRECT_CUSTOMER:
				$state->pending = ($row->status === ConfigboxCommerce2Partner::STATUS_PENDING);
				$state->outcome = ($row->status === ConfigboxCommerce2Partner::STATUS_REJECTED) ? 'declined' : 'approved';
				$state->decidedAt = (string) $row->decided_at;
				$userId = (int) $row->decided_by_user_id;
				break;

			case self::TYPE_COMPANY_CHANGE:
				$state->pending = ($row->status === ConfigboxCommerce2CompanyChange::STATUS_PENDING);
				$state->outcome = ($row->status === ConfigboxCommerce2CompanyChange::STATUS_APPLIED) ? 'approved' : 'declined';
				$state->decidedAt = (string) $row->decided_at;
				$userId = (int) $row->decided_by_user_id;
				break;

			case self::TYPE_AGENT_USE:
				$state->pending = ($row->status === ConfigboxAgentAccess::REQUEST_PENDING);
				$state->outcome = ($row->status === ConfigboxAgentAccess::REQUEST_APPROVED) ? 'approved' : 'declined';
				$state->decidedAt = (string) $row->decided_at;
				$userId = (int) $row->decided_by_user_id;
				break;

			case self::TYPE_MACHINE_ACCESS:
				$state->pending = ($row->status === ConfigboxMachineAccess::STATUS_PENDING);
				$state->outcome = ($row->status === ConfigboxMachineAccess::STATUS_DECLINED) ? 'declined' : 'approved';
				$state->decidedAt = isset($row->decided_at) ? (string) $row->decided_at : '';
				$userId = isset($row->decided_by_user_id) ? (int) $row->decided_by_user_id : 0;
				break;

			case self::TYPE_AGENT_ORDER:
				$state->pending = ((string) $row->store_approval_status === ConfigboxAgentAccess::STORE_PENDING);
				$state->outcome = ((string) $row->store_approval_status === ConfigboxAgentAccess::STORE_DECLINED) ? 'declined' : 'approved';
				$state->decidedAt = (string) $row->store_approval_decided_at;
				$userId = (int) $row->store_approval_decided_by_user_id;
				$inBackOffice = isset($row->store_approval_decided_in_back_office) ? $row->store_approval_decided_in_back_office : null;
				break;

			case self::TYPE_PRICE_RELEASE:
				$state->pending = ((string) $row->status === 'requested');
				$declined = isset($row->declined_at) && $row->declined_at && in_array((string) $row->status, array('declined', 'returned'), true);
				$state->outcome = $declined ? 'declined' : 'approved';
				$state->decidedAt = $declined ? (string) $row->declined_at : (string) $row->released_at;
				$userId = $declined ? (int) $row->declined_by_user_id : (int) $row->released_by_user_id;
				$inBackOffice = null;
				if (!$state->pending && !$declined && !empty($row->released_in_back_office)) {
					// Released by a back-office user (Magento's admin): named among those, not among the customers
					$state->decidedBy = ConfigboxQuotePricing::getReleaserName($row);
					return $state;
				}
				break;

			case self::TYPE_COMPANY_ORDER:
				$state->pending = ((string) $row->approval_status === ConfigboxCommerce2Mandate::APPROVAL_PENDING);
				$state->outcome = ((string) $row->approval_status === ConfigboxCommerce2Mandate::APPROVAL_DECLINED) ? 'declined' : 'approved';
				$state->decidedAt = (string) $row->approval_decided_at;
				$partyId = (int) $row->approval_decided_by_party_id;
				break;
		}

		if ($state->pending) {
			$state->outcome = '';
			$state->decidedAt = '';
			return $state;
		}

		$state->decidedBy = $partyId ? self::getPartyName($partyId) : self::getDeciderName($userId, $inBackOffice);

		return $state;
	}

	/**
	 * @param int $partyId
	 * @return string
	 */
	protected static function getPartyName($partyId) {
		$party = Commerce2QuoteService::projectParty((int) $partyId);
		return $party ? (string) $party['name'] : '';
	}

	/**
	 * @param int|string $platformUserId
	 * @return string The account's name, '' for none
	 */
	public static function getUserName($platformUserId) {

		if (!$platformUserId) {
			return '';
		}

		$contact = ConfigboxApprovalRecipients::getAccount($platformUserId);

		return $contact ? (string) $contact->name : '';
	}

	/**
	 * "Already decided by Nina Hofer on 13.12.2026 14:05" - in the reader's zone.
	 *
	 * @param object $state getState()
	 * @return string
	 */
	public static function describeDecided($state) {

		$when = ($state->decidedAt !== '' && substr($state->decidedAt, 0, 4) !== '0000') ? KenedoTimeHelper::getFormatted($state->decidedAt) : '';
		$who = trim((string) $state->decidedBy);

		if ($who !== '' && $when !== '') {
			return sprintf(KText::_('APPROVALS_ALREADY_DECIDED_BY_AT', 'This was already decided by %1$s on %2$s.'), $who, $when);
		}

		if ($when !== '') {
			return sprintf(KText::_('APPROVALS_ALREADY_DECIDED_AT', 'This was already decided on %s.'), $when);
		}

		return KText::_('APPROVALS_ALREADY_DECIDED', 'This was already decided.');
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
		return self::decideUnder($type, $id, $approve, $note, $options, true);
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
		return self::decideUnder($type, $id, $approve, $note, $options, false);
	}

	/**
	 * @param string $type
	 * @param int    $id
	 * @param bool   $approve
	 * @param string $note
	 * @param array  $options
	 * @param bool   $checkPerson Whether the acting person's permission is checked (getBlocker())
	 * @return array
	 */
	protected static function decideUnder($type, $id, $approve, $note, array $options, $checkPerson) {

		$definition = self::getType($type);

		if (!$definition) {
			throw new KenedoValidationException(KText::_('APPROVALS_NOT_YOURS', 'This approval is not yours to give.'));
		}

		if ($approve == false && !in_array('decline', $definition['decisions'], true)) {
			throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_DECIDE_INVALID', 'Choose to approve or to decline.'));
		}

		$lock = 'cbx_approval_'.$type.'_'.(int) $id;
		$locked = self::lock($lock);

		try {

			$row = self::getRow($type, $id);

			if (!$row) {
				throw new KenedoValidationException(KText::_('APPROVALS_NOT_FOUND', 'This approval is not there any more.'));
			}

			$state = self::getState($type, $row);

			if ($state->pending == false) {
				throw new ConfigboxApprovalDecidedException($state);
			}

			$blocker = $checkPerson ? self::getBlocker($type, $row) : '';

			if ($blocker !== '') {
				throw new KenedoValidationException($blocker);
			}

			$result = self::runDecision($type, $row, (bool) $approve, trim((string) $note), $options);

			KLog::log('Approval '.$type.' '.(int) $id.' '.($approve ? 'approved' : 'declined').' by user '.(int) self::getCurrentUserId().'.', 'debug');

			return $result;
		}
		finally {
			if ($locked) {
				self::unlock($lock);
			}
		}
	}

	/**
	 * @param string $type
	 * @param object $row
	 * @param bool   $approve
	 * @param string $note
	 * @param array  $options
	 * @return array
	 */
	protected static function runDecision($type, $row, $approve, $note, array $options) {

		// In the back office the back-office user decides (on Magento an admin user, not the storefront's customer)
		$inBackOffice = self::decidesInBackOffice();
		$userId = self::getDeciderUserId();
		$result = array('approved' => $approve, 'orderId' => 0, 'companyId' => 0, 'record' => null);
		$option = function($name, $default = '') use ($options) {
			return isset($options[$name]) ? $options[$name] : $default;
		};

		switch ($type) {

			case self::TYPE_SALES_PARTNER:

				if ($approve == false) {
					$result['record'] = ConfigboxCommerce2Partner::decideEmployee((int) $row->id, ConfigboxCommerce2Partner::STATUS_REJECTED, $note, $userId);
					break;
				}

				if ($option('mode') === 'new' && is_object($option('company_data'))) {
					// The whole company form was filled in (ConfigboxCompanyFromRequest).
					$partnerId = ConfigboxCompanyFromRequest::create($type, $row, $option('company_data'));
				}
				elseif ($option('mode') === 'new') {
					$partner = ConfigboxCommerce2Partner::createPartnerForEmployee((int) $row->id, (string) $option('company_name'), (int) $option('regional_sales_manager_id', 0));
					$partnerId = (int) $partner->id;
				}
				else {
					$partnerId = (int) $option('existing_partner_id', 0);
					if (!$partnerId) {
						throw self::refuseField('existing_partner_id', KText::_('COMMERCE2_PARTNER_JOIN_CHOOSE', 'Choose the company the applicant belongs to.'));
					}
					// A regional sales manager approves for one of their own sales partners.
					if (ConfigboxCommerce2ManagerScope::isRestricted() && !in_array($partnerId, ConfigboxCommerce2ManagerScope::getVisiblePartnerIds(), true)) {
						throw self::refuseField('existing_partner_id', KText::_('COMMERCE2_PARTNER_JOIN_CHOOSE', 'Choose the company the applicant belongs to.'));
					}
				}

				$result['record'] = ConfigboxCommerce2Partner::decideEmployee((int) $row->id, ConfigboxCommerce2Partner::STATUS_APPROVED, $note, $userId, $partnerId);
				$result['companyId'] = $partnerId;
				break;

			case self::TYPE_DIRECT_CUSTOMER:

				if ($approve == false) {
					$result['record'] = ConfigboxCommerce2CustomerArea::decide((int) $row->id, ConfigboxCommerce2Partner::STATUS_REJECTED, $note, $userId);
					break;
				}

				if ($option('mode') === 'new' && is_object($option('company_data'))) {
					$companyId = ConfigboxCompanyFromRequest::create($type, $row, $option('company_data'));
				}
				elseif ($option('mode') === 'new') {
					ConfigboxCompanyFromRequest::assertPersonIsFree($type, $row);
					$company = ConfigboxCommerce2CustomerArea::createCompanyForRequest((int) $row->id, (string) $option('company_name'), (int) $option('customer_group_id', 0));
					$companyId = (int) $company->id;
				}
				else {
					$companyId = (int) $option('existing_partner_id', 0);
					if (!$companyId) {
						throw self::refuseField('existing_partner_id', KText::_('COMMERCE2_CUSTOMER_DECIDE_CHOOSE', 'Choose the company the applicant belongs to.'));
					}
				}

				$result['record'] = ConfigboxCommerce2CustomerArea::decide((int) $row->id, ConfigboxCommerce2Partner::STATUS_APPROVED, $note, $userId, $companyId);
				$result['companyId'] = $companyId;
				break;

			case self::TYPE_COMPANY_CHANGE:

				if ($approve == false) {
					$result['record'] = ConfigboxCommerce2CompanyChange::decline((int) $row->company_id, $note, $userId);
					break;
				}

				// From the company's form the store saved the values first (afterStore()). From anywhere
				// else the request is applied as it was asked.
				if (empty($options['alreadySaved'])) {
					self::applyChangeAsAsked($row);
				}

				$result['record'] = ConfigboxCommerce2CompanyChange::markApplied((int) $row->company_id, $userId);
				$result['companyId'] = (int) $row->company_id;
				break;

			case self::TYPE_AGENT_USE:
				$result['record'] = ConfigboxAgentAccess::decideRequest((int) $row->id, $approve, $note, $userId);
				break;

			case self::TYPE_MACHINE_ACCESS:
				$result['record'] = ConfigboxMachineAccess::decide((int) $row->id, $approve, $note, $userId);
				break;

			case self::TYPE_AGENT_ORDER:
				$result['orderId'] = (int) ConfigboxAgentAccess::decideStoreApproval((int) $row->id, $approve, $note, $userId);
				break;

			case self::TYPE_PRICE_RELEASE:
				// A release records the back-office user itself (Commerce2QuoteService::release(): released_in_back_office,
				// from no website account); it gets the website account as before.
				$userId = (int) self::getCurrentUserId();
				if ($approve) {
					$validUntil = trim((string) $option('valid_until'));
					$result['record'] = Commerce2QuoteService::release((int) $row->id, (array) $option('unit_prices', array()), ($validUntil !== '') ? $validUntil : null, $userId, (string) $option('reason', 'approvals'));
				}
				else {
					// Declined: final (declined), or back to the buyer to change and send again (returned).
					$outcome = ($option('outcome', Commerce2QuoteService::DECLINE_FINAL) === Commerce2QuoteService::DECLINE_RETURN) ? Commerce2QuoteService::DECLINE_RETURN : Commerce2QuoteService::DECLINE_FINAL;
					$result['record'] = Commerce2QuoteService::decline((int) $row->id, $note, $outcome, $userId);
				}
				break;

			case self::TYPE_COMPANY_ORDER:
				// The signed-in buyer, or - from a customer's own agent - the party its connection acts as,
				// whose mandate then also has to cover the connection (Mandate::decide() checks both).
				$partyId = isset($options['party_id']) ? (int) $options['party_id'] : (int) ConfigboxCommerce2Party::getCurrentPartyId();
				$result['orderId'] = (int) ConfigboxCommerce2Mandate::decide((int) $row->id, $partyId, $approve, $note, !empty($options['via_connection']));
				break;
		}

		// Where it was decided, for the decider's name (getState()). A price release records its own
		// (released_in_back_office); a company's order is decided by a party.
		self::recordWhereDecided($type, (int) $row->id, $inBackOffice, (int) $result['orderId']);

		return $result;
	}

	/**
	 * Writes what a sales partner asked for onto the company - the company columns among the
	 * proposed values, nothing else - and keeps the company's own party in step.
	 *
	 * @param object $request ConfigboxCommerce2CompanyChange::getRequest()
	 */
	protected static function applyChangeAsAsked($request) {

		$update = new stdClass();
		$update->id = (int) $request->company_id;
		$changed = false;

		foreach ((array) $request->proposed as $name => $value) {
			if (preg_match('/^[a-z0-9_]+$/', (string) $name) && ConfigboxUpdateHelper::tableFieldExists('#__cbx_company', $name)) {
				$update->$name = (string) $value;
				$changed = true;
			}
		}

		if ($changed == false) {
			return;
		}

		KenedoPlatform::getDb()->updateObject('#__cbx_company', $update, 'id');
		ConfigboxCommerce2Partner::syncOrganizationParty((int) $request->company_id);
		ConfigboxCommerce2Partner::flushCache();
	}

	/**
	 * @param string $field
	 * @param string $message
	 * @return KenedoValidationException
	 */
	protected static function refuseField($field, $message) {
		return new KenedoValidationException($message, array(array('field' => $field, 'label' => '', 'message' => $message)));
	}

	/**
	 * @param string $name
	 * @return bool Whether the lock is held (a database without named locks decides without one)
	 */
	protected static function lock($name) {

		try {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT GET_LOCK(?, 10)", array(substr($name, 0, 64)));
			return ((int) $db->loadResult() === 1);
		}
		catch (Throwable $e) {
			return false;
		}
	}

	/**
	 * @param string $name
	 */
	protected static function unlock($name) {

		try {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT RELEASE_LOCK(?)", array(substr($name, 0, 64)));
			$db->loadResult();
		}
		catch (Throwable $e) {
			// Released with the connection anyway.
		}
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

		$limit = max(1, min(100, (int) $limit));
		$history = array();
		$db = KenedoPlatform::getDb();
		$types = self::getTypes();
		$userId = (int) self::getCurrentUserId();

		if (self::mayDecideStore() && $userId) {

			// A regional sales manager: what they decided themselves. Everybody else with the permission: all.
			$mine = ConfigboxCommerce2ManagerScope::isRestricted();
			$who = function($column) use ($mine, $userId) {
				return $mine ? ' AND '.$column.' = '.(int) $userId : '';
			};
			// Where it was decided (3.8.710; the release's since 3.8.570): NULL where the column is not there yet
			$where = function($table, $column) {
				return ConfigboxUpdateHelper::tableFieldExists($table, $column) ? '`'.$column.'`' : 'NULL';
			};

			$queries = array(
				array("SELECT 'request' AS `kind`, `id`, `request_type`, `status`, `decided_at`, `decided_by_user_id` AS `decider`, ".$where('#__cbx_company_user', 'decided_in_back_office')." AS `in_back_office` FROM `#__cbx_company_user` WHERE `decided_at` IS NOT NULL AND `status` IN ('approved', 'rejected')".$who('`decided_by_user_id`'), '#__cbx_company_user', 'decided_at'),
				array("SELECT 'change' AS `kind`, `id`, '' AS `request_type`, `status`, `decided_at`, `decided_by_user_id` AS `decider`, ".$where('#__cbx_company_change_request', 'decided_in_back_office')." AS `in_back_office` FROM `#__cbx_company_change_request` WHERE `decided_at` IS NOT NULL AND `status` IN ('applied', 'declined')".$who('`decided_by_user_id`'), '#__cbx_company_change_request', 'decided_at'),
				array("SELECT 'agent' AS `kind`, `id`, '' AS `request_type`, `status`, `decided_at`, `decided_by_user_id` AS `decider`, ".$where('#__cbx_agent_request', 'decided_in_back_office')." AS `in_back_office` FROM `#__cbx_agent_request` WHERE `decided_at` IS NOT NULL".$who('`decided_by_user_id`'), '#__cbx_agent_request', 'decided_at'),
				array("SELECT 'agent_order' AS `kind`, `id`, '' AS `request_type`, `store_approval_status` AS `status`, `store_approval_decided_at` AS `decided_at`, `store_approval_decided_by_user_id` AS `decider`, ".$where('#__cbx_quote', 'store_approval_decided_in_back_office')." AS `in_back_office` FROM `#__cbx_quote` WHERE `store_approval_decided_at` IS NOT NULL".$who('`store_approval_decided_by_user_id`'), '#__cbx_quote', 'store_approval_decided_at'),
				array("SELECT 'decline' AS `kind`, `id`, '' AS `request_type`, `status`, `declined_at` AS `decided_at`, `declined_by_user_id` AS `decider`, NULL AS `in_back_office` FROM `#__cbx_quote` WHERE `declined_at` IS NOT NULL AND `status` IN ('".Commerce2QuoteService::DECLINE_FINAL."', '".Commerce2QuoteService::DECLINE_RETURN."')".$who('`declined_by_user_id`'), '#__cbx_quote', 'declined_at'),
				array("SELECT 'release' AS `kind`, `id`, '' AS `request_type`, 'approved' AS `status`, `released_at` AS `decided_at`, `released_by_user_id` AS `decider`, ".$where('#__cbx_quote', 'released_in_back_office')." AS `in_back_office` FROM `#__cbx_quote` WHERE `released_at` IS NOT NULL AND `status` <> '".Commerce2QuoteService::DECLINE_FINAL."'".$who('IF(`released_in_back_office` = 1, 0, `released_by_user_id`)'), '#__cbx_quote', 'released_at'),
			);

			foreach ($queries as $query) {

				if (ConfigboxUpdateHelper::tableFieldExists($query[1], $query[2]) == false) {
					continue;
				}

				$db->setQuery($query[0]." ORDER BY `decided_at` DESC LIMIT ".$limit);

				foreach ((array) $db->loadObjectList() as $row) {
					$entry = self::historyEntry($row, $types);
					if ($entry) {
						$history[] = $entry;
					}
				}
			}
		}

		// A company's approvers: the company's decided orders.
		$partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();
		$membership = $partyId ? ConfigboxCommerce2Mandate::getMembership($partyId) : null;

		if ($membership && in_array($membership->role, array(ConfigboxCommerce2Mandate::ROLE_APPROVER, ConfigboxCommerce2Mandate::ROLE_ADMIN), true)) {

			$db->setQuery("SELECT 'company_order' AS `kind`, `id`, '' AS `request_type`, `approval_status` AS `status`, `approval_decided_at` AS `decided_at`, `approval_decided_by_party_id` AS `decider`
				FROM `#__cbx_quote` WHERE `approval_decided_at` IS NOT NULL AND ".Commerce2QuoteService::visibilityCondition($partyId, '', 'quote')."
				ORDER BY `approval_decided_at` DESC LIMIT ".$limit);

			foreach ((array) $db->loadObjectList() as $row) {
				$entry = self::historyEntry($row, $types);
				if ($entry) {
					$history[] = $entry;
				}
			}
		}

		usort($history, function($a, $b) {
			return strcmp($b->decidedAt, $a->decidedAt);
		});

		return array_slice($history, 0, $limit);
	}

	/**
	 * @param object  $row   kind, id, request_type, status, decided_at, decider, in_back_office (whether decider is a back-office user)
	 * @param array[] $types getTypes()
	 * @return object|null
	 */
	protected static function historyEntry($row, array $types) {

		$map = array('change' => self::TYPE_COMPANY_CHANGE, 'agent' => self::TYPE_AGENT_USE, 'agent_order' => self::TYPE_AGENT_ORDER, 'release' => self::TYPE_PRICE_RELEASE, 'decline' => self::TYPE_PRICE_RELEASE, 'company_order' => self::TYPE_COMPANY_ORDER);
		$type = ($row->kind === 'request') ? ((string) $row->request_type === self::TYPE_DIRECT_CUSTOMER ? self::TYPE_DIRECT_CUSTOMER : self::TYPE_SALES_PARTNER) : $map[$row->kind];

		$record = self::getRow($type, (int) $row->id);

		if (!$record) {
			return null;
		}

		$item = self::getItem($type, $record);

		$entry = new stdClass();
		$entry->type = $type;
		$entry->typeLabel = isset($types[$type]) ? $types[$type]['label'] : $type;
		$entry->title = $item->title;
		$entry->subtitle = $item->subtitle;
		$entry->outcome = in_array((string) $row->status, array('rejected', 'declined'), true) ? 'declined' : (((string) $row->status === Commerce2QuoteService::DECLINE_RETURN) ? 'returned' : 'approved');
		$entry->decidedAt = (string) $row->decided_at;
		$entry->decidedBy = ($row->kind === 'company_order') ? self::getPartyName((int) $row->decider) : self::getDeciderName((int) $row->decider, isset($row->in_back_office) ? $row->in_back_office : null);

		$links = self::getRecordLinks($type, $record);
		$entry->link = $links['link'];
		$entry->backOfficeLink = $links['backOfficeLink'];

		return $entry;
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

		$links = array('link' => '', 'backOfficeLink' => '');

		switch ($type) {

			case self::TYPE_PRICE_RELEASE:
			case self::TYPE_AGENT_ORDER:
				if (ConfigboxQuotePricing::mayViewQuote($record)) {
					$links['link'] = ConfigboxQuotePricing::getPageLink((int) $record->id);
				}
				return $links;

			case self::TYPE_COMPANY_ORDER:
				// Read through the company's visibility already (getHistory()): the buyer's page shows it.
				$links['link'] = 'index.php?option=com_configbox&controller=commerce2quotes&task=showQuote&quote_id='.(int) $record->id;
				return $links;
		}

		$platform = KenedoPlatform::p();

		if (self::mayDecideStore() == false || !$platform->getBackOfficeAccessLevel($platform->getUserId())) {
			return $links;
		}

		$companyId = 0;
		if (in_array($type, array(self::TYPE_SALES_PARTNER, self::TYPE_DIRECT_CUSTOMER, self::TYPE_COMPANY_CHANGE), true) && !empty($record->company_id)) {
			$companyId = (int) $record->company_id;
		}

		$links['backOfficeLink'] = $companyId
			? 'index.php?option=com_configbox&controller=companies&task=edit&id='.$companyId
			: self::getItem($type, $record)->backOfficeLink;

		return $links;
	}

	// ================================================================================================
	// "Back to approvals" on the pages opened from the approvals page
	// ================================================================================================

	/** The parameter a link from the approvals page carries: approvals, or approvals.<kind> for a filtered page */
	const BACK_PARAM = 'cb_back';

	/**
	 * A link from the approvals page to another page - the page then offers "Back to approvals".
	 *
	 * @param string $link The page's link before routing
	 * @param string $kind The kind the approvals page is narrowed to ('' for all)
	 * @return string Before routing
	 */
	public static function linkFromPage($link, $kind = '') {
		return $link.'&'.self::BACK_PARAM.'='.rawurlencode(($kind !== '') ? 'approvals.'.$kind : 'approvals');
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

		$sessionKey = 'cbx_approvals_back_'.preg_replace('/[^a-z0-9_]/i', '_', (string) $pageKey);
		$asked = trim(KRequest::getString(self::BACK_PARAM, ''));

		if ($asked !== '') {
			$url = self::resolveBack($asked);
			KSession::set($sessionKey, ($url !== '') ? $asked : '');
			return $url;
		}

		$isPost = (isset($_SERVER['REQUEST_METHOD']) && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST');
		$isXhr = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string) $_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

		if ($isPost || $isXhr) {
			return self::resolveBack((string) KSession::get($sessionKey, ''));
		}

		KSession::delete($sessionKey);

		return '';
	}

	/**
	 * @param string $value approvals | approvals.<kind>
	 * @return string The routed address, '' for anything else
	 */
	protected static function resolveBack($value) {

		if ($value === 'approvals') {
			return KLink::getRoute(self::getPageLink(), false);
		}

		if (strpos($value, 'approvals.') === 0) {
			$kind = substr($value, strlen('approvals.'));
			if (self::getType($kind)) {
				return KLink::getRoute(self::getPageLink().'&kind='.$kind, false);
			}
		}

		return '';
	}

	// ================================================================================================
	// Links
	// ================================================================================================

	/**
	 * @return string The storefront page's link, before routing
	 */
	public static function getPageLink() {
		return 'index.php?option=com_configbox&view=approvals';
	}

	/**
	 * @param string $link A back-office link before routing
	 * @return string Its absolute address, from the storefront or the back office alike; '' where the
	 *                platform's back-office address is not known
	 */
	public static function getBackOfficeUrl($link) {

		if (method_exists(KenedoPlatform::p(), 'getBackOfficeUrl')) {
			return (string) KenedoPlatform::p()->getBackOfficeUrl($link);
		}

		if (KenedoPlatform::getName() !== 'joomla') {
			return '';
		}

		$base = preg_replace('#/administrator$#', '', rtrim((string) KenedoPlatform::p()->getUrlBase(), '/'));

		return $base.'/administrator/'.$link;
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
		parent::__construct(ConfigboxApprovals::describeDecided($state));
	}

}
