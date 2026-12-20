<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxViewCompanies — the sales partners, with the applications that wait for a decision on
 * top: one card per company with what it wrote, and Approve / Decline right there.
 */
class ConfigboxViewCompanies extends KenedoView {

	/** The session key under which a refused decision waits for its card (ConfigboxControllerCompanies::keepRefusal()) */
	const REFUSAL_SESSION_KEY = 'cb_account_request_refusal';

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'companies';

	/** @var object[] Applications waiting for a decision (partner rows, oldest first), each with `people` */
	public $pending = array();

	/** @var object The request the card being rendered is about (templates companyrequest, agentrequest, machinerequest, changerequest) */
	public $request;

	/** @var int The company that sounds like the request's, 0 for none */
	public $requestSuggestedCompanyId = 0;

	/** @var string The task that decides a request to use an AI agent */
	public $urlDecideAgent = '';

	/** @var string Where a company details change request is declined */
	public $urlDeclineChange = '';

	/** @var string Where the store says who may use an AI agent */
	public $urlAgentSettings = '';

	/** @var array[] The fields of the company profile that are asked for (for labelling the cards) */
	public $applicationFields = array();

	/** @var int[] status => number of partners */
	public $counts = array();

	/** @var bool Whether approving sends the welcome e-mail */
	public $welcomeAuto = false;

	/** @var bool Whether anybody is told about applications by e-mail */
	public $hasNotifyAddresses = false;

	/** @var bool The account requests alone (the menu's "Account requests"), without the list of companies */
	public $onlyRequests = false;
	public $urlRequests = '';
	public $urlCompanies = '';
	public $urlDecide = '';
	public $urlSettings = '';
	public $urlManagers = '';
	public $urlMap = '';

	/** @var string[] partner id => company name (and code): the companies a person can be approved for */
	public $existingPartners = array();

	/** @var string[] company id => name: the companies that buy for themselves */
	public $existingDirectCompanies = array();

	/** @var string[] customer group id => title */
	public $customerGroups = array();

	/** @var bool Whether the Account requests screen is in use (sales partners, company accounts, or both) */
	public $queueOpen = false;

	/** @var string '' or the request type the screen is narrowed to */
	public $requestType = '';

	/** @var array[] The type filter: array(type, label, url, count, active) */
	public $typeFilters = array();

	/** @var array[] The fields of a company account request, by name */
	public $companyRequestFields = array();

	public $urlCompanySettings = '';

	/** @var string[] manager id => name */
	public $managers = array();

	/** @var int How many approved partners have no regional sales manager */
	public $withoutManager = 0;

	/** @var bool The user is a regional sales manager who sees their own sales partners only */
	public $isRestricted = false;

	/** @var string For an administrator linked to a manager's record: the list narrowed to their partners */
	public $urlMine = '';

	/** @var string[] partner id => record URL */
	public $recordUrls = array();

	/**
	 * @var array A decision the server refused, for its card: 'card' ('employee-<id>' | 'agent-<id>'),
	 *            'issues' (field => message), 'values' (what was typed). Empty when there is none.
	 * @see ConfigboxControllerCompanies::keepRefusal()
	 */
	public $refusal = array();

	/**
	 * @return ConfigboxModelCompany
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCompany');
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		// The request cards: what a decision needs is checked before it is sent, each problem at its field.
		$calls[] = 'configbox/accountRequests::initEach';
		// The list's bulk actions: selection count, the dialogs, the busy state.
		$calls[] = 'configbox/groupAssignment::initEach';
		return $calls;
	}

	/**
	 * @param string $card  'employee-<id>' or 'agent-<id>'
	 * @param string $field
	 * @return string What the server said about the field of the card, '' when nothing
	 */
	function getCardIssue($card, $field) {
		if (empty($this->refusal) || $this->refusal['card'] !== $card || !isset($this->refusal['issues'][$field])) {
			return '';
		}
		return (string) $this->refusal['issues'][$field];
	}

	/**
	 * @param string $card
	 * @param string $field
	 * @return string ' is-invalid' for a field the server refused, '' otherwise - for the control's class
	 */
	function getCardInvalidClass($card, $field) {
		return ($this->getCardIssue($card, $field) !== '') ? ' is-invalid' : '';
	}

	/**
	 * The note under a refused field, in the markup configbox/formissues writes (so the script takes
	 * it away once the field is corrected), and aria-invalid goes on the control with getCardAriaInvalid().
	 *
	 * @param string $card
	 * @param string $field
	 * @return string HTML, '' when the field is fine
	 */
	function getCardIssueNote($card, $field) {
		$issue = $this->getCardIssue($card, $field);
		return ($issue === '') ? '' : '<div class="invalid-feedback d-block cb-form-issue">'.hsc($issue).'</div>';
	}

	/**
	 * @param string $card
	 * @param string $field
	 * @return string ' aria-invalid="true"' for a refused field, '' otherwise
	 */
	function getCardAriaInvalid($card, $field) {
		return ($this->getCardIssue($card, $field) !== '') ? ' aria-invalid="true"' : '';
	}

	/**
	 * @param string $card
	 * @param string $field
	 * @param mixed  $default What the card shows when it was not refused
	 * @return mixed What was typed into the refused card, or $default
	 */
	function getCardValue($card, $field, $default) {
		if (empty($this->refusal) || $this->refusal['card'] !== $card || !isset($this->refusal['values'][$field])) {
			return $default;
		}
		return $this->refusal['values'][$field];
	}

	function getPageTitle() {
		return self::showsRequests() ? KText::_('COMMERCE2_TITLE_ACCOUNT_REQUESTS', 'Account requests') : KText::_('COMMERCE2_TITLE_COMPANIES', 'Companies');
	}

	/** @return bool whether the request asks for the account requests instead of the companies */
	public static function showsRequests() {
		return (KRequest::getKeyword('show', '') === 'requests');
	}

	/**
	 * One of the counts as words, singular or plural: "1 sales partner", "12 direct customers".
	 *
	 * @param string $kind sales_partner, direct_customer, suspended or rejected (declined requests)
	 * @return string
	 */
	public function getCountText($kind) {
		$number = isset($this->counts[$kind]) ? (int) $this->counts[$kind] : 0;
		switch ($kind) {
			case 'sales_partner':
				return ($number === 1) ? KText::_('COMMERCE2_COUNT_PARTNERS_ONE', '1 sales partner') : sprintf(KText::_('COMMERCE2_COUNT_PARTNERS', '%s sales partners'), $number);
			case 'direct_customer':
				return ($number === 1) ? KText::_('COMMERCE2_COUNT_DIRECT_ONE', '1 direct customer') : sprintf(KText::_('COMMERCE2_COUNT_DIRECT', '%s direct customers'), $number);
			case 'suspended':
				return sprintf(KText::_('COMMERCE2_COUNT_SUSPENDED', '%s suspended'), $number);
			case 'rejected':
				return ($number === 1) ? KText::_('COMMERCE2_COUNT_DECLINED_ONE', '1 request declined') : sprintf(KText::_('COMMERCE2_COUNT_DECLINED', '%s requests declined'), $number);
		}
		return (string) $number;
	}

	/** @return string the account requests screen, before routing */
	public static function getRequestsLink() {
		return 'index.php?option=com_configbox&controller=companies&show=requests';
	}

	/** @return int how many people wait for a decision on their account */
	public static function countPendingRequests() {
		return count(ConfigboxCommerce2CustomerArea::getPendingForQueue());
	}

	/** @return string '' or the type of request the screen is narrowed to (sales_partner | direct_customer) */
	public static function getRequestTypeFilter() {
		$type = KRequest::getKeyword('request_type', '');
		return isset(ConfigboxCommerce2CustomerArea::getRequestTypes()[$type]) ? $type : '';
	}

	function prepareTemplateVarsList() {

		parent::prepareTemplateVarsList();

		// Inside another record (a regional sales manager's partners) the list is for reading and
		// opening: no approvals above it, and no adding or removing companies from there.
		if ($this->foreignKeyField || KRequest::getKeyword('foreignKeyField')) {
			$this->pageTasks = array();
			return;
		}

		$this->onlyRequests = self::showsRequests();
		$this->isRestricted = ConfigboxCommerce2ManagerScope::isRestricted();

		// Above the list: how many companies are selected for the bulk actions.
		if (!$this->onlyRequests) {
			$this->contentAfterTitle .= ConfigboxGroupAssignment::getSelectionBarHtml(ConfigboxGroupAssignment::KIND_COMPANIES);
		}

		// A decision the server refused comes back once, to its card.
		$refusal = KSession::get(self::REFUSAL_SESSION_KEY, array());
		$this->refusal = (is_array($refusal) && isset($refusal['card'])) ? $refusal : array();
		KSession::delete(self::REFUSAL_SESSION_KEY);

		// The list's own regional sales manager filter, set to the manager this user is.
		if (!$this->isRestricted && ConfigboxCommerce2ManagerScope::getCurrentManagerId()) {
			$this->urlMine = KLink::getRoute('index.php?option=com_configbox&controller=companies&filter_company$regional_sales_manager_id='.ConfigboxCommerce2ManagerScope::getCurrentManagerId(), false);
		}
		$this->urlRequests = KLink::getRoute(self::getRequestsLink(), false);
		$this->urlCompanies = KLink::getRoute('index.php?option=com_configbox&controller=companies', false);

		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT `company_type`, `status`, COUNT(*) AS `number` FROM `#__cbx_company` WHERE ".ConfigboxCommerce2ManagerScope::getPartnerCondition('`id`')." GROUP BY `company_type`, `status`");
		foreach ((array) $db->loadObjectList() as $row) {
			$key = ($row->status === 'suspended') ? 'suspended' : $row->company_type;
			$this->counts[$key] = (isset($this->counts[$key]) ? $this->counts[$key] : 0) + (int) $row->number;
		}

		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_company_user` WHERE `status` = 'rejected' AND ".ConfigboxCommerce2ManagerScope::getRequestCondition());
		$this->counts['rejected'] = (int) $db->loadResult();

		// The people who asked for an account and wait for a decision - sales partner accounts and
		// company accounts in one list, which the screen can narrow to one kind.
		$this->queueOpen = ConfigboxCommerce2CustomerArea::queueIsOpen();
		$this->requestType = self::getRequestTypeFilter();
		$allPending = ConfigboxCommerce2CustomerArea::getPendingForQueue();
		$this->pending = array();
		$perType = array();

		foreach ($allPending as $row) {
			$perType[$row->request_type] = (isset($perType[$row->request_type]) ? $perType[$row->request_type] : 0) + 1;
			if ($this->requestType === '' || $this->requestType === $row->request_type) {
				$this->pending[] = $row;
			}
		}

		$this->typeFilters = array(array('type' => '', 'label' => KText::_('COMMERCE2_REQUEST_TYPE_ALL', 'All'), 'url' => $this->urlRequests, 'count' => count($allPending), 'active' => ($this->requestType === '')));

		foreach (ConfigboxCommerce2CustomerArea::getRequestTypeRegistry() as $type => $definition) {

			// A kind that takes no requests and has none waiting needs no filter.
			if ($definition['open'] == false && empty($perType[$type])) {
				continue;
			}

			$this->typeFilters[] = array(
				'type'   => $type,
				'label'  => $definition['labelPlural'],
				'url'    => KLink::getRoute(self::getRequestsLink().'&request_type='.$type, false),
				'count'  => isset($perType[$type]) ? $perType[$type] : 0,
				'active' => ($this->requestType === $type),
			);
		}

		$db->setPreparedQuery("SELECT `id`, `company_name`, `city` FROM `#__cbx_company` WHERE `company_type` = :type ORDER BY `company_name`", array('type' => ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER));
		foreach ((array) $db->loadObjectList() as $row) {
			$this->existingDirectCompanies[(int) $row->id] = (string) $row->company_name.((trim((string) $row->city) !== '') ? ' · '.$row->city : '');
		}

		$db->setQuery("SELECT `id`, `title` FROM `#__configbox_groups` ORDER BY `title`");
		foreach ((array) $db->loadObjectList() as $row) {
			$this->customerGroups[(int) $row->id] = (string) $row->title;
		}

		$this->companyRequestFields = ConfigboxCommerce2CustomerArea::getRequestFields(false);
		$this->urlCompanySettings = ConfigboxCommerce2SettingsFields::getSettingsLink('company_accounts_start');

		$db->setQuery("SELECT `id`, `company_name`, `partner_code` FROM `#__cbx_company` WHERE `company_type` = 'sales_partner' AND ".ConfigboxCommerce2ManagerScope::getPartnerCondition('`id`')." ORDER BY `company_name`");
		foreach ((array) $db->loadObjectList() as $row) {
			$this->existingPartners[(int) $row->id] = (string) $row->company_name.((trim((string) $row->partner_code) !== '') ? ' · '.$row->partner_code : '');
		}

		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_company` WHERE `company_type` = 'sales_partner' AND `status` = 'approved' AND `regional_sales_manager_id` IS NULL AND ".ConfigboxCommerce2ManagerScope::getPartnerCondition('`id`'));
		$this->withoutManager = (int) $db->loadResult();

		// A regional sales manager's new company is theirs (the controller gate sets it), so there is nothing to choose.
		$this->managers = ConfigboxCommerce2ManagerScope::isRestricted() ? array() : ConfigboxModelRegionalSalesManagers::getChoices();
		$this->urlManagers = KLink::getRoute('index.php?option=com_configbox&controller=regionalsalesmanagers', false);
		$this->urlMap = KLink::getRoute('index.php?option=com_configbox&controller=salespartnermap', false);

		foreach ($this->pending as $employee) {
			// The store's companies that look like the one the person named, the closest first.
			$definition = ConfigboxCommerce2CustomerArea::getRequestTypeDefinition($employee);
			$employee->similar = $definition['findSimilar'] ? call_user_func($definition['findSimilar'], $employee->company_name) : array();
		}

		$this->applicationFields = ConfigboxCommerce2Partner::getApplicationFields(false);
		$this->welcomeAuto = ConfigboxCommerce2PartnerMail::welcomeIsAutomatic();
		$this->hasNotifyAddresses = ConfigboxCommerce2Partner::isEnabled()
			? (count(ConfigboxCommerce2PartnerMail::getNotifyAddresses()) > 0)
			: (count(ConfigboxCommerce2CustomerArea::getNotifyAddresses()) > 0);

		$this->urlDecide = KLink::getRoute('index.php?option=com_configbox&controller=companies&task=decide', false);

		// The kind "AI agent use": its own task, and where the store says who may use an agent.
		$this->urlDecideAgent = KLink::getRoute('index.php?option=com_configbox&controller=companies&task=decideAgentRequest', false);

		// The kind "Company details change": declined from its card, applied in the company's form.
		$this->urlDeclineChange = KLink::getRoute('index.php?option=com_configbox&controller=companies&task=declineChangeRequest', false);
		$this->urlAgentSettings = ConfigboxCommerce2SettingsFields::getSettingsLink('agent_start');
		$this->urlSettings = ConfigboxCommerce2SettingsFields::getSettingsLink(ConfigboxCommerce2Partner::isEnabled() ? 'sales_partners_start' : 'company_accounts_start');
	}

}
