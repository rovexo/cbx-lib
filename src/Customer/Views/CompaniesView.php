<?php

namespace Rovexo\CbxCore\Customer\Views;

use ConfigboxAgentAccess;
use ConfigboxApprovals;
use ConfigboxCommerce2Company;
use ConfigboxCommerce2CompanyChange;
use ConfigboxCommerce2CustomerArea;
use ConfigboxCommerce2ManagerScope;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2PartnerMail;
use ConfigboxCommerce2SettingsFields;
use ConfigboxCountryHelper;
use ConfigboxDocumentCurrency;
use ConfigboxGroupAssignment;
use ConfigboxMachineAccess;
use KenedoPlatform;
use KRequest;
use KSession;
use Rovexo\CbxCore\Access\NamedPeople;
use Rovexo\CbxCore\Access\TaskPermissionGate;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\Controllers\CompaniesController as ConfigboxControllerCompanies;
use Rovexo\CbxCore\Customer\Models\CompanyModel as ConfigboxModelCompany;
use Rovexo\CbxCore\Customer\Models\RegionalSalesManagersModel as ConfigboxModelRegionalSalesManagers;
use Rovexo\CbxCore\Customer\Views\CompaniesView as ConfigboxViewCompanies;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use stdClass;

use function array_filter;
use function array_values;
use function call_user_func;
use function count;
use function implode;
use function in_array;
use function is_array;
use function sprintf;
use function str_replace;
use function strcasecmp;
use function strcmp;
use function trim;
use function usort;

/**
 * ConfigboxViewCompanies — the sales partners, with the applications that wait for a decision on
 * top: one card per company with what it wrote, and Approve / Decline right there.
 */
#[LegacyName('ConfigboxViewCompanies')]
class CompaniesView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'companies';

	/** The session key under which a refused decision waits for its card (ConfigboxControllerCompanies::keepRefusal()) */
	const REFUSAL_SESSION_KEY = 'cb_account_request_refusal';

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'companies';

	/** @var object[] Applications waiting for a decision (partner rows, oldest first), each with `people` */
	public $pending = array();

	/** @var object The request the card being rendered is about (templates companyrequest, agentrequest, machinerequest, changerequest) */
	public $request;

	/** @var object The request as the screen shows it, while its row is rendered (describeRequest()) */
	public $card;

	/** @var string The template of what the row opens to */
	public $cardTemplate = '';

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
		// The requests: rows that open, the decision sent in the background, each problem at its field.
		$calls[] = 'configbox/requestRows::initEach';
		// The list's bulk actions: selection count, the dialogs, the busy state.
		$calls[] = 'configbox/groupAssignment::initEach';
		return $calls;
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/requestRows::init';
		return $calls;
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/account-requests.css';
		return $urls;
	}

	/** @return string What the empty screen says, for the kind it is narrowed to */
	public function getEmptyTitle() {
		$registry = ConfigboxCommerce2CustomerArea::getRequestTypeRegistry();
		return isset($registry[$this->requestType]) ? $registry[$this->requestType]['emptyText'] : KText::_('ACCOUNT_REQUESTS_EMPTY', 'Nobody is waiting for an account');
	}

	/**
	 * A request as the screen shows it. A store changes it with the event onConfigBoxAccountRequestCard.
	 *
	 * @param object $request A row of ConfigboxCommerce2CustomerArea::getPendingForQueue(), with `similar`
	 * @return object key ('employee-<id>', 'agent-<id>', 'change-<id>', 'machine-<id>'), type, kind, title, sub,
	 *                ago, person, said (string[]), facts (name => label, value), mailed (who is told), locked (why
	 *                it cannot be decided here, '' when it can), action, hiddenFields (name => value), openUrl,
	 *                companyFormUrl; for an account also question, choices (match | new | other => title, hint),
	 *                choice, companies; for a change of details also changes (field => label, now, asked)
	 */
	public function describeRequest($request) {

		$type = (string) $request->request_type;
		$definition = ConfigboxCommerce2CustomerArea::getRequestTypeDefinition($request);
		$id = (int) $request->id;

		$card = new stdClass();
		$card->type = $type;
		$card->key = 'employee-'.$id;
		$card->kind = $definition['label'];
		$card->title = isset($request->display_name) ? (string) $request->display_name : '';
		$card->sub = '';
		$card->ago = empty($request->requested_at) ? '' : ConfigboxApprovals::getAgo($request->requested_at);
		$card->said = array();
		$card->facts = array();
		$card->locked = '';
		$card->action = $this->urlDecide;
		$card->hiddenFields = array();
		$card->openUrl = '';
		$card->companyFormUrl = '';
		$card->question = '';
		$card->choices = array();
		$card->choice = '';
		$card->companies = array();
		$card->changes = array();

		switch ($type) {
			case ConfigboxAgentAccess::REQUEST_TYPE:
				$this->describeAgentRequest($card, $request);
				break;
			case ConfigboxMachineAccess::REQUEST_TYPE:
				$this->describeMachineRequest($card, $request);
				break;
			case ConfigboxCommerce2CompanyChange::REQUEST_TYPE:
				$this->describeChangeRequest($card, $request);
				break;
			default:
				$this->describeAccountRequest($card, $request);
		}

		if (!empty($request->requested_at)) {
			$card->facts['requested_at'] = array('label' => KText::_('ACCOUNT_REQUEST_ASKED_ON', 'Asked on'), 'value' => KenedoTimeHelper::getFormatted($request->requested_at, 'date'));
		}

		$card->person = isset($card->person) ? $card->person : $card->title;
		$card->mailed = isset($card->mailed) ? $card->mailed : sprintf(KText::_('ACCOUNT_REQUEST_DECISION_MAILED', '%s gets your decision by e-mail.'), $card->person);

		KenedoObserver::triggerEvent('onConfigBoxAccountRequestCard', array(&$card, $request));

		return $card;
	}

	/**
	 * Adds a fact that is not empty.
	 *
	 * @param object $card
	 * @param string $key
	 * @param string $label
	 * @param mixed  $value
	 */
	protected function addFact($card, $key, $label, $value) {
		if (trim((string) $value) !== '') {
			$card->facts[$key] = array('label' => $label, 'value' => trim((string) $value));
		}
	}

	/** Somebody asks for an account: a sales partner's, or a company's of its own. */
	protected function describeAccountRequest($card, $request) {

		$isPartner = ($card->type === ConfigboxCommerce2Company::TYPE_SALES_PARTNER);
		$info = is_array($request->info) ? $request->info : array();
		$fields = $isPartner ? $this->applicationFields : $this->companyRequestFields;
		$value = function($name) use ($info) {
			return isset($info[$name]) ? trim((string) $info[$name]) : '';
		};

		$country = ($value('country_code') !== '') ? ConfigboxCountryHelper::getRegionLine($value('country_code')) : '';
		$place = implode(', ', array_filter(array($value('city'), $country)));
		$address = implode(', ', array_filter(array($value('address_line1'), trim($value('postal_code').' '.$value('city')), $country)));

		$card->sub = implode(' · ', array_filter(array(trim((string) $request->company_name), $place)));
		$card->hiddenFields = array('employee_id' => (int) $request->id);

		foreach (array('purchase_intent', 'application_note') as $name) {
			if ($value($name) !== '') {
				$card->said[] = $value($name);
			}
		}

		$this->addFact($card, 'email', KText::_('APPROVALS_FACT_EMAIL', 'E-mail'), $request->email);
		$this->addFact($card, 'company', KText::_('ACCOUNT_REQUEST_COMPANY_LABEL', 'Company'), $request->company_name);
		$this->addFact($card, 'address', KText::_('ACCOUNT_REQUEST_ADDRESS', 'Address'), $address);
		$this->addFact($card, 'contact', KText::_('COMMERCE2_PARTNER_FIELD_CONTACT', 'Contact person'), trim($value('contact_first_name').' '.$value('contact_last_name')));

		// Everything else the store asks for, a new field of the form included.
		$shown = array('company_name', 'contact_first_name', 'contact_last_name', 'address_line1', 'address_line2', 'postal_code', 'city', 'country_code', 'state_id', 'purchase_intent', 'application_note');

		foreach ($fields as $name => $field) {
			if (in_array($name, $shown, true) || $value($name) === '' || ($name === 'company_email' && strcasecmp($value($name), (string) $request->email) === 0)) {
				continue;
			}
			$this->addFact($card, $name, $field['label'], (isset($field['input']) && $field['input'] === 'currency') ? ConfigboxDocumentCurrency::describe($value($name)) : $value($name));
		}

		if (ConfigboxApprovals::mayDecideKind(ConfigboxApprovals::getType($card->type)) == false) {
			$card->locked = KText::_('ACCOUNT_REQUEST_LOCKED', 'The store decides on this request.');
			return;
		}

		$card->question = $isPartner ? KText::_('ACCOUNT_REQUEST_QUESTION_PARTNER', 'Which sales partner is it for?') : KText::_('ACCOUNT_REQUEST_QUESTION_COMPANY', 'Which company is it for?');
		$card->companies = $isPartner ? $this->existingPartners : $this->existingDirectCompanies;
		$card->companyFormUrl = KLink::getRoute('index.php?option=com_configbox&controller=companies&task=companyForm&employee_id='.(int) $request->id.'&output_mode=view_only', false);

		$match = $request->similar ? $request->similar[0] : null;

		if ($match) {
			$card->hiddenFields['match_partner_id'] = (int) $match->id;
			$card->choices['match'] = array('title' => (string) $match->company_name, 'hint' => ConfigboxApprovals::describeSimilarCompany($match, $isPartner));
		}

		$card->choices['new'] = array('title' => KText::_('ACCOUNT_REQUEST_NEW_COMPANY', 'A new company'), 'hint' => KText::_('ACCOUNT_REQUEST_NEW_COMPANY_HINT', 'Its form opens, filled in from what they told you'));

		if (count($card->companies) > ($match ? 1 : 0)) {
			$card->choices['other'] = array('title' => $isPartner ? KText::_('ACCOUNT_REQUEST_OTHER_PARTNER', 'Another of your sales partners') : KText::_('ACCOUNT_REQUEST_OTHER_COMPANY', 'One of your companies'), 'hint' => '');
		}

		$typed = (string) $this->getCardValue($card->key, 'company_choice', '');
		$card->choice = isset($card->choices[$typed]) ? $typed : ($match ? 'match' : 'new');
	}

	/** A customer wants to use an AI agent. */
	protected function describeAgentRequest($card, $request) {

		$intents = ConfigboxAgentAccess::getIntents();
		$kinds = ConfigboxAgentAccess::getKinds();
		$company = (trim((string) $request->store_company) !== '') ? trim((string) $request->store_company) : trim((string) $request->account_company);

		$card->key = 'agent-'.(int) $request->id;
		$card->action = $this->urlDecideAgent;
		$card->hiddenFields = array('agent_request' => (int) $request->id);
		$card->sub = ($company !== '') ? $company : (string) $request->said_company;
		$card->said = array_filter(array(trim((string) $request->purpose)));

		$this->addFact($card, 'email', KText::_('APPROVALS_FACT_EMAIL', 'E-mail'), $request->email);
		$this->addFact($card, 'kind', KText::_('AGENT_REQUEST_KIND', 'Kind of customer'), $kinds[ConfigboxAgentAccess::getKind((int) $request->cb_user_id)]);
		$this->addFact($card, 'manager', KText::_('AGENT_REQUEST_MANAGER', 'Decided by their regional sales manager'), empty($request->manager_name) ? '' : $request->manager_name);
		$this->addFact($card, 'company', KText::_('AGENT_REQUEST_FIELD_COMPANY_KNOWN', 'Company on the account'), $company);
		if (strcasecmp(trim((string) $request->said_company), $company) !== 0) {
			$this->addFact($card, 'said_company', KText::_('AGENT_REQUEST_FIELD_COMPANY_SAID', 'Company they named'), $request->said_company);
		}
		$this->addFact($card, 'software', KText::_('AGENT_REQUEST_FIELD_SOFTWARE', 'Which AI assistant or software'), $request->software);
		$this->addFact($card, 'intent', KText::_('AGENT_REQUEST_FIELD_INTENT', 'What it should be able to do'), isset($intents[$request->intent]) ? $intents[$request->intent] : $request->intent);
	}

	/** A company asks for an access for its purchasing or ERP system. */
	protected function describeMachineRequest($card, $access) {

		$powers = ConfigboxMachineAccess::getPowers();
		$kinds = ConfigboxMachineAccess::getKinds();
		$punchoutChoices = ConfigboxMachineAccess::getPunchoutChoices();
		$money = function($value) {
			return ($value === null) ? KText::_('MACHINE_ACCESS_NO_LIMIT', 'no limit') : cbdocprice((float) $value).' '.KText::_('AGENT_ORDER_NET', 'net');
		};

		$card->key = 'machine-'.(int) $access->id;
		$card->action = KLink::getRoute('index.php?option=com_configbox&controller=machineaccesses&task=decide', false);
		$card->hiddenFields = array('access_id' => (int) $access->id);
		$card->title = (string) $access->name;
		$card->sub = (string) $access->company_name;
		$card->person = (trim((string) $access->requested_by_name) !== '') ? (string) $access->requested_by_name : (string) $access->company_name;
		$card->mailed = KText::_('MACHINE_ACCESS_DECISION_MAILED', 'They get your decision by e-mail. On approval they create the secret themselves - you never see it.');
		$card->said = array_filter(array(trim((string) $access->purpose)));

		$this->addFact($card, 'kind', KText::_('MACHINE_ACCESS_FIELD_FOR', 'For'), isset($kinds[$access->kind]) ? $kinds[$access->kind] : $access->kind);
		$this->addFact($card, 'by', KText::_('MACHINE_ACCESS_FIELD_REQUESTED_BY', 'Asked by'), $access->requested_by_name.' <'.$access->requested_by_email.'>');
		$this->addFact($card, 'software', KText::_('MACHINE_ACCESS_FIELD_SOFTWARE', 'Which software'), $access->software);
		$this->addFact($card, 'powers', KText::_('MACHINE_ACCESS_FIELD_POWERS', 'What it may do'), isset($powers[$access->powers]) ? $powers[$access->powers] : $access->powers);
		if ($access->powers === ConfigboxMachineAccess::POWER_ORDERS) {
			$this->addFact($card, 'limit', KText::_('MACHINE_ACCESS_FIELD_LIMIT_ORDER', 'Largest single order'), $money($access->order_limit_net));
			$this->addFact($card, 'limit_month', KText::_('MACHINE_ACCESS_FIELD_LIMIT_MONTH', 'Total per calendar month'), $money($access->order_limit_month_net));
		}
		$this->addFact($card, 'punchout', KText::_('MACHINE_ACCESS_FIELD_PUNCHOUT', 'PunchOut'), $access->punchout_protocol ? $punchoutChoices[$access->punchout_protocol] : '');
		$this->addFact($card, 'contact', KText::_('MACHINE_ACCESS_FIELD_CONTACT', 'Technical contact'), trim($access->contact_name.' <'.$access->contact_email.'>'));
		$this->addFact($card, 'volume', KText::_('MACHINE_ACCESS_FIELD_VOLUME', 'Expected volume'), $access->volume);
		$this->addFact($card, 'ip', KText::_('MACHINE_ACCESS_FIELD_IP', 'Only from these addresses'), str_replace("\n", ', ', (string) $access->ip_allowlist));
	}

	/** A company asks to change its details: applied in its own form. */
	protected function describeChangeRequest($card, $request) {

		$fields = ConfigboxCommerce2CompanyChange::getFields();

		$card->key = 'change-'.(int) $request->id;
		$card->action = $this->urlDeclineChange;
		$card->hiddenFields = array('partner_id' => (int) $request->company_id, 'change_request' => (int) $request->id);
		$card->title = (string) $request->company_name;
		$card->said = array_filter(array(trim((string) $request->message)));
		$card->openUrl = KLink::getRoute('index.php?option=com_configbox&controller=companies&task=edit&id='.(int) $request->company_id, false);
		$card->mailed = KText::_('ACCOUNT_REQUEST_CHANGE_MAILED', 'The company gets your decision by e-mail.');

		foreach ((array) $request->proposed as $name => $value) {
			$now = isset($request->previous[$name]) ? (string) $request->previous[$name] : '';
			$card->changes[$name] = array(
				'label' => isset($fields[$name]) ? $fields[$name]['label'] : $name,
				'now'   => ($now !== '') ? ConfigboxCommerce2CompanyChange::displayValue($name, $now) : '',
				'asked' => (trim((string) $value) !== '') ? ConfigboxCommerce2CompanyChange::displayValue($name, $value) : '',
			);
		}

		$number = count($card->changes);
		$card->sub = implode(' · ', array_filter(array(
			(trim((string) $request->requester_name) !== '') ? sprintf(KText::_('COMPANY_CHANGE_ASKED_BY', 'asked by %s'), $request->requester_name).(((int) $request->via_agent === 1) ? ' '.KText::_('COMPANY_CHANGE_VIA_AGENT', '(through their AI agent)') : '') : '',
			($number === 1) ? KText::_('ACCOUNT_REQUEST_CHANGE_ONE_FIELD', '1 field') : (($number > 1) ? sprintf(KText::_('ACCOUNT_REQUEST_CHANGE_FIELDS', '%s fields'), $number) : ''),
		)));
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
		return count(self::getVisibleRequests());
	}

	/**
	 * @return object[] The waiting requests whoever is signed in sees: all of them with the companies' screen, else those
	 *                  of the kinds they decide
	 */
	protected static function getVisibleRequests() {
		return array_values(array_filter(ConfigboxCommerce2CustomerArea::getPendingForQueue(), function($request) {
			return self::maySeeRequestsOf((string) $request->request_type);
		}));
	}

	/**
	 * @param string $type A key of ConfigboxCommerce2CustomerArea::getRequestTypeRegistry()
	 * @return bool
	 */
	protected static function maySeeRequestsOf($type) {
		return Cbx::get(TaskPermissionGate::class)->mayOpen('companies') || Cbx::get(NamedPeople::class)->mayDecideRequestsOf($type);
	}

	/** @return string '' or the type of request the screen is narrowed to (sales_partner | direct_customer) */
	public static function getRequestTypeFilter() {
		$type = KRequest::getKeyword('request_type', '');
		return isset(ConfigboxCommerce2CustomerArea::getRequestTypes()[$type]) ? $type : '';
	}

	/**
	 * Whoever only decides requests sees those, whatever the address asks for.
	 */
	protected function mayShowWholeList() {
		return Cbx::get(TaskPermissionGate::class)->mayOpen($this->controllerName);
	}

	function prepareTemplateVarsList() {

		parent::prepareTemplateVarsList();

		// Inside another record (a regional sales manager's partners) the list is for reading and
		// opening: no approvals above it, and no adding or removing companies from there.
		$showsWholeList = $this->mayShowWholeList();

		if ($showsWholeList && ($this->foreignKeyField || KRequest::getKeyword('foreignKeyField'))) {
			$this->pageTasks = array();
			return;
		}

		$this->onlyRequests = !$showsWholeList || self::showsRequests();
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
		$this->urlCompanies = $showsWholeList ? KLink::getRoute('index.php?option=com_configbox&controller=companies', false) : '';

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
		$allPending = self::getVisibleRequests();
		$this->pending = array();
		$perType = array();

		foreach ($allPending as $row) {
			$perType[$row->request_type] = (isset($perType[$row->request_type]) ? $perType[$row->request_type] : 0) + 1;
			if ($this->requestType === '' || $this->requestType === $row->request_type) {
				$this->pending[] = $row;
			}
		}

		// The oldest first, whatever its kind
		usort($this->pending, function($a, $b) {
			return strcmp((string) $a->requested_at, (string) $b->requested_at);
		});

		$this->typeFilters = array(array('type' => '', 'label' => KText::_('COMMERCE2_REQUEST_TYPE_ALL', 'All'), 'url' => $this->urlRequests, 'count' => count($allPending), 'active' => ($this->requestType === '')));

		foreach (ConfigboxCommerce2CustomerArea::getRequestTypeRegistry() as $type => $definition) {

			// A kind that takes no requests and has none waiting needs no filter.
			if (($definition['open'] == false && empty($perType[$type])) || !self::maySeeRequestsOf($type)) {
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

		$db->setQuery("SELECT `id`, `title` FROM `#__cbx_groups` ORDER BY `title`");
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
