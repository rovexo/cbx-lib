<?php

namespace Rovexo\CbxCore\Customer\Controllers;

use ConfigboxAccountSecurity;
use ConfigboxAgentAccess;
use ConfigboxApprovals;
use ConfigboxBackOfficeAccounts;
use ConfigboxCommerce2Company;
use ConfigboxCommerce2CompanyChange;
use ConfigboxCommerce2CustomerArea;
use ConfigboxCommerce2CustomerMail;
use ConfigboxCommerce2ManagerScope;
use ConfigboxCommerce2Mandate;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2PartnerMail;
use ConfigboxCommerce2PartnerTeam;
use ConfigboxCommerce2SettingsFields;
use ConfigboxCommerce2Territory;
use ConfigboxCompanyFromRequest;
use ConfigboxFormTokenHelper;
use ConfigboxGroupAssignment;
use ConfigboxXhrFormHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use KSession;
use Rovexo\CbxCore\Customer\Controllers\CompaniesController as ConfigboxControllerCompanies;
use Rovexo\CbxCore\Customer\Models\CompanyModel as ConfigboxModelCompany;
use Rovexo\CbxCore\Customer\Views\CompaniesView as ConfigboxViewCompanies;
use Rovexo\CbxCore\Customer\Views\CompanyView as ConfigboxViewCompany;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Properties\Types\SalesterritoriesProperty as KenedoPropertySalesterritories;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function count;
use function implode;
use function in_array;
use function json_encode;
use function reset;
use function sprintf;

/**
 * ConfigboxControllerCompanies — the back office's sales partners: the companies that applied to
 * raise quotes and orders for customers of their own, and the store's decision on each.
 *
 * A standard metadata-driven Kenedo admin controller over ConfigboxModelCompany. Approving is
 * saving the form with the status changed - the model turns that into the decision (see its store()).
 */
#[LegacyName('ConfigboxControllerCompanies')]
class CompaniesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'companies';

	/**
	 * With sales partners switched off there is nothing to show here: on to the settings, where the
	 * switch is.
	 *
	 * @param string $task
	 */
	public function execute($task) {

		// The companies are there whether or not the store works with sales partners; deciding on
		// partner account requests is not.
		if ($task === 'decide' && ConfigboxCommerce2Partner::isEnabled() == false && ConfigboxCommerce2CustomerArea::hasQueue() == false) {
			KenedoPlatform::p()->sendSystemMessage(ConfigboxCommerce2Partner::getDisabledNotice(), 'notice');
			$this->setRedirect(ConfigboxCommerce2SettingsFields::getSettingsLink('sales_partners_start'));
			$this->redirect();
			return;
		}

		parent::execute($task);
	}

	/**
	 * @return ConfigboxModelCompany
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCompany');
	}

	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewCompanies
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewCompanies');
	}

	/**
	 * @return ConfigboxViewCompany
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewCompany');
	}

	/**
	 * Back office, every task: the name carries no `admin` prefix.
	 *
	 * @param string $task
	 * @return bool
	 */
	protected function requiresBackOfficeAccess($task) {
		return true;
	}

	/**
	 * Approve or decline a person's request for a sales partner account, from the approvals list.
	 * Approving says which company the person belongs to: one of the store's sales partners, or a
	 * company the store adds with this decision (and completes on its record afterwards).
	 */
	function decide() {

		$employeeId = KRequest::getInt('employee_id');

		// A request for a company account to buy with is decided by its own rules.
		$asked = ConfigboxCommerce2Partner::getEmployeeById($employeeId);

		if ($asked && ConfigboxCommerce2CustomerArea::isCompanyRequest($asked)) {
			$this->decideCompanyRequest($employeeId);
			return;
		}

		// The card's three buttons: approve for one of the store's companies, create the company and
		// approve, decline.
		$decision = $this->readDecision();
		$status = ($decision === 'reject') ? ConfigboxCommerce2Partner::STATUS_REJECTED : (in_array($decision, array('approve_existing', 'approve_new'), true) ? ConfigboxCommerce2Partner::STATUS_APPROVED : '');
		// Decided on the account requests screen, that is where the next one waits.
		$redirect = ConfigboxViewCompanies::getRequestsLink();

		try {

			if (!in_array($status, array(ConfigboxCommerce2Partner::STATUS_APPROVED, ConfigboxCommerce2Partner::STATUS_REJECTED), true)) {
				throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_DECIDE_INVALID', 'Choose to approve or to decline.'));
			}

			$note = KRequest::getString('decision_note', '');
			$companyData = ($decision === 'approve_new') ? $this->readCompanyForm(ConfigboxApprovals::TYPE_SALES_PARTNER, $employeeId) : null;

			// The one approvals model decides (first decision wins, who may decide): this card is a shortcut to it.
			$result = ConfigboxApprovals::decide(ConfigboxApprovals::TYPE_SALES_PARTNER, $employeeId, ($status === ConfigboxCommerce2Partner::STATUS_APPROVED), $note, array(
				'mode'                      => ($decision === 'approve_new') ? 'new' : 'existing',
				'existing_partner_id'       => $this->readChosenCompanyId(),
				'company_name'              => KRequest::getString('company_name', (string) ($asked ? $asked->company_name : '')),
				'regional_sales_manager_id' => KRequest::getInt('regional_sales_manager_id'),
				'company_data'              => $companyData,
			));
			$employee = $result['record'];

			if ($status === ConfigboxCommerce2Partner::STATUS_REJECTED) {

				$this->decided(sprintf(KText::_('COMMERCE2_PARTNER_REQUEST_DECLINED', 'The request of %s was declined.'), $employee->display_name), $redirect);
				return;
			}
			elseif ($companyData) {

				// The company's form was filled in with the approval: nothing is left to complete.
				$partner = ConfigboxCommerce2Company::getCompany((int) $result['companyId']);
				$message = sprintf(KText::_('ACCOUNT_REQUEST_APPROVED_COMPANY_ADDED', '%1$s is approved and works for %2$s, which you just added.'), $employee->display_name, $partner->company_name);
				$this->decided($message.$this->welcomeNote($employee), $redirect, (int) $partner->id);
				return;
			}
			elseif ($decision === 'approve_new') {

				$partner = ConfigboxCommerce2Company::getCompany((int) $result['companyId']);

				$message = sprintf(KText::_('COMMERCE2_PARTNER_APPROVED_NEW_COMPANY', '%1$s is approved and works for %2$s, which you just added. Complete the company here: partner code, prices, commission and territories.'), $employee->display_name, $partner->company_name);
				$redirect = 'index.php?option=com_configbox&controller=companies&task=edit&id='.(int) $partner->id;
				$this->decided($message.$this->welcomeNote($employee), $redirect, (int) $partner->id);
				return;
			}
			else {

				$message = sprintf(KText::_('COMMERCE2_PARTNER_APPROVED_FOR', '%1$s is approved and works for %2$s.'), $employee->display_name, $employee->partner_name);
				$this->decided($message.$this->welcomeNote($employee), $redirect, (int) $result['companyId']);
				return;
			}

		}
		catch (Exception $e) {
			$this->refused('employee-'.$employeeId, $e, $redirect);
		}
	}

	/**
	 * The whole form of the company an account request asks for, filled in from the request - for the dialog the
	 * Account requests screen opens for "A new company" (view companyrequestform). `employee_id` names the request.
	 */
	function companyForm() {

		$request = ConfigboxCommerce2Partner::getEmployeeById(KRequest::getInt('employee_id'));
		$type = $request ? ConfigboxCommerce2CustomerArea::getRequestTypeOf($request) : '';

		$view = KenedoView::getView('ConfigboxViewCompanyrequestform');
		$view->prepareFor($type, $request, KLink::getRoute('index.php?option=com_configbox&controller=companies&task=decide', false), array(
			'employee_id' => $request ? (int) $request->id : 0,
			'decision'    => 'approve_new',
		));
		$view->display();
	}

	/**
	 * What was decided: `approve_existing`, `approve_new` or `reject`. The screen sends `approve` with the company
	 * chosen in `company_choice` (match | new | other).
	 *
	 * @return string
	 */
	protected function readDecision() {

		$decision = KRequest::getString('decision', '');

		if ($decision !== 'approve') {
			return $decision;
		}

		return (KRequest::getKeyword('company_choice', '') === 'new') ? 'approve_new' : 'approve_existing';
	}

	/** @return int The store's company the person is approved for */
	protected function readChosenCompanyId() {
		return (KRequest::getKeyword('company_choice', '') === 'match') ? KRequest::getInt('match_partner_id') : KRequest::getInt('existing_partner_id');
	}

	/**
	 * @param string $type
	 * @param int    $requestId
	 * @return object|null The company as its form was filled in; null when the form was not part of the request
	 */
	protected function readCompanyForm($type, $requestId) {

		if (KRequest::getInt('company_form', 0) !== 1) {
			return null;
		}

		$request = ConfigboxApprovals::getRow($type, $requestId);

		return $request ? ConfigboxCompanyFromRequest::readPosted($type, $request) : null;
	}

	/** @return bool Whether the Account requests screen sent the decision in the background (configbox/requestRows) */
	protected function wantsJson() {
		return (KRequest::getInt('ajax', 0) === 1);
	}

	/**
	 * A decision that was taken: said on the row it was taken on, or after a page load at the top of $redirect.
	 *
	 * @param string $message
	 * @param string $redirect  Before routing
	 * @param int    $companyId The company the person belongs to now, 0 for none
	 */
	protected function decided($message, $redirect, $companyId = 0) {

		if ($this->wantsJson()) {
			$link = $companyId ? KLink::getRoute('index.php?option=com_configbox&controller=companies&task=edit&id='.(int) $companyId, false) : '';
			$this->sendJsonResponse(ConfigboxXhrFormHelper::getDecidedAnswer($message, $link, KText::_('ACCOUNT_REQUEST_OPEN_COMPANY', 'Open the company')));
			return;
		}

		KenedoPlatform::p()->sendSystemMessage($message, 'notice');
		$this->setRedirect(KLink::getRoute($redirect, false));
		$this->redirect();
	}

	/**
	 * A decision the server refused: each problem at its field.
	 *
	 * @param string    $card     'employee-<id>', 'agent-<id>' or 'change-<id>'
	 * @param Exception $e
	 * @param string    $redirect Before routing
	 */
	protected function refused($card, $e, $redirect) {

		if ($this->wantsJson()) {
			$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer($e->getMessage(), ($e instanceof KenedoValidationException) ? ConfigboxXhrFormHelper::getIssues($e) : array()));
			return;
		}

		if ($e instanceof KenedoValidationException) {
			self::keepRefusal($card, $e);
		}
		else {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
		}

		$this->setRedirect(KLink::getRoute($redirect, false));
		$this->redirect();
	}

	/**
	 * Approve or decline a request for a company account (a customer who buys for themselves).
	 * Approving says which company the person belongs to: one the store keeps already, or a company
	 * made from the request - with the customer group its people get, if the store chooses one.
	 *
	 * @param int $requestId
	 */
	protected function decideCompanyRequest($requestId) {

		$decision = $this->readDecision();
		$type = KRequest::getKeyword('request_type', '');
		$redirect = ConfigboxViewCompanies::getRequestsLink().($type !== '' ? '&request_type='.$type : '');

		// Company accounts belong to no sales partner, so they are not a regional sales manager's.
		if (ConfigboxCommerce2ManagerScope::isRestricted()) {
			$this->refused('employee-'.(int) $requestId, new Exception(KText::_('COMMERCE2_CUSTOMER_DECIDE_NOT_YOURS', 'Requests for a company account are decided by the store.')), ConfigboxViewCompanies::getRequestsLink());
			return;
		}

		try {

			if (!in_array($decision, array('approve_existing', 'approve_new', 'reject'), true)) {
				throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_DECIDE_INVALID', 'Choose to approve or to decline.'));
			}

			$note = KRequest::getString('decision_note', '');

			$result = ConfigboxApprovals::decide(ConfigboxApprovals::TYPE_DIRECT_CUSTOMER, $requestId, ($decision !== 'reject'), $note, array(
				'mode'                => ($decision === 'approve_new') ? 'new' : 'existing',
				'existing_partner_id' => $this->readChosenCompanyId(),
				'company_name'        => KRequest::getString('company_name', (string) ConfigboxCommerce2Partner::getEmployeeById($requestId)->company_name),
				'customer_group_id'   => KRequest::getInt('customer_group_id'),
				'company_data'        => ($decision === 'approve_new') ? $this->readCompanyForm(ConfigboxApprovals::TYPE_DIRECT_CUSTOMER, $requestId) : null,
			));
			$request = $result['record'];

			if ($decision === 'reject') {

				$message = sprintf(KText::_('COMMERCE2_PARTNER_REQUEST_DECLINED', 'The request of %s was declined.'), $request->display_name);

			}
			elseif ($decision === 'approve_new') {

				$company = ConfigboxCommerce2Company::getCompany((int) $result['companyId']);
				$message = sprintf(KText::_('COMMERCE2_CUSTOMER_APPROVED_NEW_COMPANY', '%1$s is approved. The company account %2$s is set up and %1$s administers it.'), $request->display_name, $company->company_name);

			}
			else {

				$message = sprintf(KText::_('COMMERCE2_CUSTOMER_APPROVED_FOR', '%1$s is approved and belongs to the company account %2$s.'), $request->display_name, $request->partner_name);
			}

			// Whether the applicant was told - the last e-mail of this request is the one to them.
			$mails = ConfigboxCommerce2CustomerMail::$dispatched;
			$told = ($mails && !empty($mails[count($mails) - 1]['sent']));

			$this->decided($message.' '.($told
				? KText::_('COMMERCE2_CUSTOMER_DECISION_MAILED', 'They were told by e-mail.')
				: KText::_('COMMERCE2_CUSTOMER_DECISION_NOT_MAILED', 'The e-mail to them could not be sent - please tell them yourself.')), $redirect, (int) $result['companyId']);

		}
		catch (Exception $e) {
			$this->refused('employee-'.(int) $requestId, $e, $redirect);
		}
	}

	/**
	 * Approve or decline a customer's request to use an AI agent, from the Account requests screen.
	 * Approving enables the account (ConfigboxAgentAccess); the customer is told by e-mail either way.
	 *
	 * A regional sales manager decides only where the store lets the managers decide (Settings, "Who
	 * decides requests to use an AI agent"), the store lets them decide account requests (switch
	 * `requests`), and the account's company is one they look after - ConfigboxAgentAccess::mayDecideRequest().
	 * The request is named by `agent_request`, which the scope's id rule does not see: it is checked here.
	 */
	function decideAgentRequest() {

		$decision = KRequest::getString('decision', '');
		// Back to the list as it was narrowed.
		$type = KRequest::getKeyword('request_type', '');
		$redirect = ConfigboxViewCompanies::getRequestsLink().($type !== '' ? '&request_type='.$type : '');

		try {

			if (ConfigboxAgentAccess::mayDecideRequest(ConfigboxAgentAccess::getRequest(KRequest::getInt('agent_request'))) == false) {
				throw new KenedoValidationException(KText::_('You are not permitted to do this.'));
			}

			if ($decision !== 'approve' && $decision !== 'reject') {
				throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_DECIDE_INVALID', 'Choose to approve or to decline.'));
			}

			$result = ConfigboxApprovals::decide(ConfigboxApprovals::TYPE_AGENT_USE, KRequest::getInt('agent_request'), ($decision === 'approve'), KRequest::getString('decision_note', ''));
			$request = $result['record'];

			$this->decided(sprintf(($decision === 'approve')
				? KText::_('AGENT_REQUEST_APPROVED_MESSAGE', '%s can use an AI agent now. They were told by e-mail.')
				: KText::_('AGENT_REQUEST_DECLINED_MESSAGE', 'The request of %s was declined. They were told by e-mail.'), $request->display_name), $redirect);
		}
		catch (Exception $e) {
			$this->refused('agent-'.KRequest::getInt('agent_request'), $e, $redirect);
		}
	}

	/**
	 * @param string $field   The card's field the problem belongs to
	 * @param string $message In the user's words
	 * @return KenedoValidationException
	 */
	protected static function refuseField($field, $message) {
		return new KenedoValidationException($message, array(array('field' => $field, 'label' => '', 'message' => $message)));
	}

	/**
	 * A refused decision goes back to its card instead of the top of the page: each problem is marked
	 * at the field it belongs to and what was typed is there again (ConfigboxViewCompanies::
	 * getRefusal(), configbox/requestRows). A problem that belongs to no field stays the page's
	 * message, as before.
	 *
	 * @param string $card 'employee-<id>' for an account request, 'agent-<id>' for a request to use an AI agent
	 * @param KenedoValidationException $e
	 */
	protected static function keepRefusal($card, KenedoValidationException $e) {

		$issues = $e->getMessagesByField();

		if (!$issues) {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
			return;
		}

		KSession::set(ConfigboxViewCompanies::REFUSAL_SESSION_KEY, array(
			'card'    => (string) $card,
			'issues'  => $issues,
			'values'  => array(
				'company_choice'            => KRequest::getKeyword('company_choice', ''),
				'company_name'              => KRequest::getString('company_name', ''),
				'decision_note'             => KRequest::getString('decision_note', ''),
				'existing_partner_id'       => KRequest::getInt('existing_partner_id'),
				'customer_group_id'         => KRequest::getInt('customer_group_id'),
				'regional_sales_manager_id' => KRequest::getInt('regional_sales_manager_id'),
			),
		));
	}

	/**
	 * @param object $employee
	 * @return string ' The welcome e-mail went out.' or ''
	 */
	protected function welcomeNote($employee) {
		return !empty($employee->welcome_sent_at) ? ' '.KText::_('COMMERCE2_PARTNER_WELCOME_WENT_OUT', 'The welcome e-mail went out.') : '';
	}

	/**
	 * The customer screen's "Create company and assign": a company made from what the customer's shop
	 * account says (company name, address, VAT ID), with the customer in it. On to the new company.
	 */
	function createForCustomer() {

		$customerId = KRequest::getInt('customer_id');
		$redirect = 'index.php?option=com_configbox&controller=admincustomers&task=edit&id='.$customerId;

		try {
			$company = ConfigboxCommerce2Company::createForCbUser($customerId, KRequest::getString('company_type', ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER));
			$redirect = 'index.php?option=com_configbox&controller=companies&task=edit&id='.(int) $company->id;
			KenedoPlatform::p()->sendSystemMessage(sprintf(KText::_('COMMERCE2_COMPANY_CREATED_FOR_CUSTOMER', '%s was created from the customer\'s data, and the customer belongs to it. Complete it here.'), $company->company_name), 'notice');
		}
		catch (Exception $e) {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
		}

		$this->setRedirect(KLink::getRoute($redirect, false));
		$this->redirect();
	}

	/**
	 * Let the owner of a shop account sign in for the company: the account chosen in the picker
	 * (`cb_user_id`), or the e-mail address of one (`person_email`).
	 */
	function addPerson() {

		$partnerId = KRequest::getInt('partner_id');

		try {

			if (KRequest::getInt('cb_user_id')) {
				ConfigboxCommerce2Partner::addPersonByCbUser($partnerId, KRequest::getInt('cb_user_id'));
			}
			else {
				ConfigboxCommerce2Partner::addPersonByEmail($partnerId, KRequest::getString('person_email', ''));
			}

			$this->answer($partnerId, true, KText::_('COMMERCE2_PARTNER_PERSON_ADDED', 'They can now sign in for the company.'));
		}
		catch (Exception $e) {
			$this->answer($partnerId, false, $e->getMessage());
		}
	}

	function removePerson() {

		$partnerId = KRequest::getInt('partner_id');

		ConfigboxCommerce2Partner::removePersonParty($partnerId, KRequest::getInt('person_party_id'));

		$this->answer($partnerId, true, KText::_('COMMERCE2_PARTNER_PERSON_REMOVED', 'They no longer sign in for the company. Their shop account is unchanged.'));
	}

	/**
	 * The company's form was saved with a sales partner's change request in it (the panel above the
	 * fields posts `apply_change_request` = the request's id, views/company/tmpl/changerequest.php):
	 * what was saved applies the request - the proposal as it was, or as the store adjusted it - and
	 * the partner is told. Only while that request still waits for this company; only by
	 * somebody who decides such requests.
	 *
	 * @param bool $success
	 */
	protected function afterStore($success) {

		$requestId = KRequest::getInt('apply_change_request');
		$companyId = KRequest::getInt('id');

		if (!$success || !$requestId || !$companyId) {
			return;
		}

		if (!ConfigboxApprovals::mayDecideKind(ConfigboxApprovals::getType(ConfigboxApprovals::TYPE_COMPANY_CHANGE))) {
			return;
		}

		$open = ConfigboxCommerce2CompanyChange::getOpen($companyId);

		if ($open && (int) $open->id === $requestId) {
			try {
				// The form saved the values (as asked, or as the store adjusted them): the request is applied.
				ConfigboxApprovals::decide(ConfigboxApprovals::TYPE_COMPANY_CHANGE, $requestId, true, '', array('alreadySaved' => true));
			}
			catch (KenedoValidationException $e) {
				KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
			}
		}
	}

	/**
	 * Decline a sales partner's change request (its card on the Account requests screen, or the panel
	 * in the company's form): the company stays as it is, the partner gets the note by e-mail.
	 * `partner_id` is the company; `return` = 'record' goes back to the company's form.
	 */
	function declineChangeRequest() {

		$companyId = KRequest::getInt('partner_id');

		try {

			$open = ConfigboxCommerce2CompanyChange::getOpen($companyId);

			if (!$open) {
				throw new KenedoValidationException(KText::_('APPROVALS_ALREADY_DECIDED', 'This was already decided.'));
			}

			ConfigboxApprovals::decide(ConfigboxApprovals::TYPE_COMPANY_CHANGE, (int) $open->id, false, KRequest::getString('decision_note', ''));

			$company = ConfigboxCommerce2Company::getCompany($companyId);
			$message = sprintf(KText::_('COMPANY_CHANGE_DECLINED_MESSAGE', 'The change request of %s was declined. They were told by e-mail.'), $company ? $company->company_name : '');

			// From the panel in the company's form (configbox/companyRecord): JSON, the form stays.
			if (KRequest::getInt('ajax')) {
				$this->sendJsonResponse(ConfigboxXhrFormHelper::getDecidedAnswer($message) + array('message' => $message));
				return;
			}

			KenedoPlatform::p()->sendSystemMessage($message, 'notice');
		}
		catch (KenedoValidationException $e) {

			if (KRequest::getInt('ajax')) {
				$this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer($e->getMessage(), ConfigboxXhrFormHelper::getIssues($e)) + array('message' => $e->getMessage()));
				return;
			}

			self::keepRefusal('change-'.KRequest::getInt('change_request'), $e);
		}

		if (KRequest::getKeyword('return', '') === 'record') {
			$this->redirectToRecord($companyId);
			return;
		}

		$type = KRequest::getKeyword('request_type', '');
		$this->setRedirect(KLink::getRoute(ConfigboxViewCompanies::getRequestsLink().($type !== '' ? '&request_type='.$type : ''), false));
		$this->redirect();
	}

	/**
	 * Change what a member of a buying company may do - role, both order limits, whether they may
	 * set up AI agents - from the Employees list's "Change" dialog (configbox/companyRecord). The
	 * same rule as the storefront's company tab (ConfigboxCommerce2Mandate::setMemberMandate()); the
	 * staff user is written to the log.
	 *
	 * Answers JSON: success, message, issues (field => what is wrong with it), html (the card).
	 *
	 * Not a regional sales manager's: the task is not among those their screen declares - the
	 * companies they look after are sales partners, whose employees carry no role or limits.
	 */
	function saveMemberMandate() {

		$partnerId = KRequest::getInt('partner_id');

		try {

			ConfigboxCommerce2Mandate::setMemberMandateByStaff(
				$partnerId,
				KRequest::getInt('person_party_id'),
				KRequest::getKeyword('member_role', ''),
				KRequest::getString('order_limit_net', ''),
				KRequest::getString('order_limit_month_net', ''),
				KRequest::getString('agents_allowed', ''),
				ConfigboxBackOfficeAccounts::getCurrentUserId()
			);
		}
		catch (KenedoValidationException $e) {

			$issues = array();

			foreach ($e->getIssues() as $issue) {
				if (!empty($issue['field'])) {
					$issues[$issue['field']] = $issue['message'];
				}
			}

			$this->sendJsonResponse(array('success' => false, 'message' => $e->getMessage(), 'issues' => (object) $issues, 'html' => ''));
			return;
		}

		/** @var ConfigboxViewCompany $view */
		$view = KenedoView::getView('ConfigboxViewCompany');

		$this->sendJsonResponse(array(
			'success' => true,
			'message' => KText::_('COMMERCE2_COMPANY_MEMBER_CHANGED', 'Saved. What the person may do applies from their next step in the shop.'),
			'issues'  => new stdClass(),
			'html'    => $view->getSummaryHtml($partnerId),
		));
	}

	/**
	 * Lift the suspension an administrator of a buying company put on one of its people (the
	 * employees list's Role cell, configbox/companyRecord). Answers JSON: success, message.
	 */
	function liftMemberSuspension() {

		if (ConfigboxFormTokenHelper::requestHasValidToken() == false) {
			$this->sendJsonResponse(array('success' => false, 'message' => ConfigboxFormTokenHelper::getRefusalMessage()));
			return;
		}

		try {
			$company = ConfigboxCommerce2Company::getCompany(KRequest::getInt('partner_id'));

			// A sales partner's person: a supervisor of the partner suspended them (ConfigboxCommerce2PartnerTeam).
			if ($company && $company->company_type === ConfigboxCommerce2Company::TYPE_SALES_PARTNER) {
				if (ConfigboxCommerce2ManagerScope::isRestricted() && !ConfigboxCommerce2ManagerScope::isVisible('#__cbx_company', (int) $company->id)) {
					throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NOT_FOUND', 'That company could not be found.'));
				}
				ConfigboxCommerce2PartnerTeam::setSuspended((int) $company->id, KRequest::getInt('person_party_id'), false, 0);
				KLog::log('Back-office user '.ConfigboxBackOfficeAccounts::getCurrentUserId().' lifted the suspension of party '.KRequest::getInt('person_party_id').' at sales partner '.(int) $company->id.'.', 'info');
			}
			else {
				ConfigboxCommerce2Mandate::liftSuspensionByStaff(KRequest::getInt('partner_id'), KRequest::getInt('person_party_id'), ConfigboxBackOfficeAccounts::getCurrentUserId());
			}
		}
		catch (KenedoValidationException $e) {
			$this->sendJsonResponse(array('success' => false, 'message' => $e->getMessage()));
			return;
		}

		$this->sendJsonResponse(array('success' => true, 'message' => KText::_('COMMERCE2_COMPANY_SUSPENSION_LIFTED', 'The suspension is lifted. The person can sign in again.')));
	}

	/**
	 * Make a sales partner's person a supervisor or an employee (the employees list's Role cell,
	 * configbox/companyRecord). The partner keeps at least one active supervisor once it has one.
	 * Answers JSON: success, message.
	 */
	function setPartnerRole() {

		if (ConfigboxFormTokenHelper::requestHasValidToken() == false) {
			$this->sendJsonResponse(array('success' => false, 'message' => ConfigboxFormTokenHelper::getRefusalMessage()));
			return;
		}

		$companyId = KRequest::getInt('partner_id');

		try {
			// A regional sales manager changes it for their own partners, where they may change the conditions.
			if (ConfigboxCommerce2ManagerScope::isRestricted() && (!ConfigboxCommerce2ManagerScope::isVisible('#__cbx_company', $companyId) || !ConfigboxCommerce2ManagerScope::may('conditions'))) {
				throw new KenedoValidationException(KText::_('PARTNER_TEAM_STAFF_NOT_ALLOWED', 'You may not change the roles of this sales partner\'s people.'));
			}
			ConfigboxCommerce2PartnerTeam::setRole($companyId, KRequest::getInt('person_party_id'), KRequest::getKeyword('role', ''), 0);
		}
		catch (KenedoValidationException $e) {
			$this->sendJsonResponse(array('success' => false, 'message' => $e->getMessage()));
			return;
		}

		KLog::log('Back-office user '.ConfigboxBackOfficeAccounts::getCurrentUserId().' set the role of party '.KRequest::getInt('person_party_id').' at sales partner '.$companyId.' to '.KRequest::getKeyword('role', '').'.', 'info');

		$this->sendJsonResponse(array('success' => true, 'message' => KText::_('PARTNER_TEAM_ROLE_SAVED', 'The role was saved.')));
	}

	/**
	 * The shop accounts matching what was typed into the account picker: JSON, a list.
	 */
	function searchAccounts() {
		$this->sendJsonResponse(array(
			'accounts' => ConfigboxCommerce2Partner::searchShopAccounts(KRequest::getString('q', '')),
		));
	}

	/**
	 * The list's "Set customer group": the companies selected (`ids`) get the customer group
	 * `group_id` (0: none of their own). JSON - ConfigboxGroupAssignment::respondToRequest().
	 */
	function bulkSetCustomerGroup() {
		ConfigboxGroupAssignment::respondToRequest(ConfigboxGroupAssignment::KIND_COMPANIES, 'customer');
	}

	/**
	 * The list's "Add to website group" / "Remove from website group" (`mode` add | remove): every
	 * person of the selected companies who has an account. JSON, as bulkSetCustomerGroup().
	 */
	function bulkChangeWebsiteGroup() {
		ConfigboxGroupAssignment::respondToRequest(ConfigboxGroupAssignment::KIND_COMPANIES, 'website');
	}

	/** The card as it is now - asked for after a record opened from the card was closed. */
	function summary() {
		$this->answer(KRequest::getInt('partner_id'), true, '');
	}

	/**
	 * A set of territories as the company form holds it at the moment (`codes`, separated by commas;
	 * `partner_id` 0 for a company not stored yet): JSON with their names and what they share with
	 * other sales partners. Nothing is stored - the territories are saved with the company
	 * (KenedoPropertySalesterritories). An overlap is said, not refused.
	 */
	function territoryOverlaps() {

		$codes = KenedoPropertySalesterritories::cleanCodes(KRequest::getString('codes', ''));

		$this->sendJsonResponse(ConfigboxCommerce2Territory::describeTerritories(KRequest::getInt('partner_id'), $codes));
	}

	/**
	 * Assign a territory to the partner right away: a country, or one of its states / provinces. This
	 * is what the territory map does with "Assign a sales partner here" - the company form itself
	 * saves its territories with the record. An overlap with another partner is said, not refused.
	 */
	function addTerritory() {

		$partnerId = KRequest::getInt('partner_id');

		try {

			if (!ConfigboxCommerce2Territory::isEnabled()) {
				throw new KenedoValidationException(KText::_('COMMERCE2_TERRITORY_DISABLED', 'Sales territories are switched off in Settings, under Sales partners.'));
			}

			ConfigboxCommerce2Territory::assign($partnerId, KRequest::getString('country_code', ''), KRequest::getString('region_code', ''));

			$this->answer($partnerId, true, KText::_('COMMERCE2_TERRITORY_ADDED', 'The territory was assigned.'));
		}
		catch (Exception $e) {
			$this->answer($partnerId, false, $e->getMessage());
		}
	}

	/**
	 * The states / provinces of a country, for the territory picker: JSON, code => name.
	 */
	function regions() {

		KenedoPlatform::p()->setDocumentMimeType('application/json');
		echo json_encode((object) ConfigboxCommerce2Territory::getRegions(KRequest::getString('country', '')), JSON_UNESCAPED_UNICODE);
	}

	/**
	 * Resets the second sign-in step of one of the company's people (they lost their phone and their
	 * backup codes): authenticator apps, backup codes and passkeys go, the reset is logged with its
	 * reason, the person is e-mailed and asked to set up again. Params: partner_id, person_party_id,
	 * reason. A regional sales manager needs the switch `security_reset` (TASK_SWITCHES), and the
	 * person must be one of their partner's (SCREENS children).
	 *
	 * @see ConfigboxAccountSecurity::resetFactors()
	 */
	function resetPersonSignIn() {

		$partnerId = KRequest::getInt('partner_id');
		$partyId = KRequest::getInt('person_party_id');

		if (ConfigboxFormTokenHelper::requestHasValidToken() == false) {
			$this->answer($partnerId, false, ConfigboxFormTokenHelper::getRefusalMessage());
			return;
		}

		$cbUserId = 0;
		foreach (ConfigboxCommerce2Partner::getPeople($partnerId) as $person) {
			if ((int) $person->party_id === $partyId) {
				$cbUserId = (int) $person->shop_user_id;
			}
		}

		if (!$cbUserId) {
			$this->answer($partnerId, false, KText::_('ACCOUNT_SECURITY_RESET_NO_ACCOUNT', 'This person has no shop account to reset.'));
			return;
		}

		$accountId = ConfigboxAccountSecurity::getPlatformUserId($cbUserId);
		$resets = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Customer\AccountSecurity\Help\SignInResets::class);

		try {
			$wasSent = $resets->reset((int) $accountId, (string) KRequest::getString('reason', ''), KRequest::getInt('spoken') === 1, KRequest::getInt('stolen') === 1);
		}
		catch (\Rovexo\CbxCore\Framework\Errors\ValidationException $e) {
			$this->answer($partnerId, false, implode(' ', $e->getMessagesByField()) ?: $e->getMessage());
			return;
		}

		$name = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Customer\AccountSecurity\Help\ResetRights::class)->getName((int) $accountId);
		$this->answer($partnerId, $wasSent, $resets->getFeedback($wasSent, $name));
	}

	/**
	 * Send the welcome e-mail now - the first time, or again. `subject` and `body` are what the store
	 * made of the prepared text for this one mail; without them the prepared text goes out.
	 */
	function sendWelcome() {

		$partnerId = KRequest::getInt('partner_id');

		$copies = KRequest::getString('cc', '');
		$invalid = ConfigboxCommerce2PartnerMail::invalidAddresses($copies);

		if ($invalid) {
			$this->answer($partnerId, false, sprintf(KText::_('COMMERCE2_PARTNER_CC_INVALID', '%s is not an e-mail address. Separate several addresses with commas.'), reset($invalid)));
			return;
		}

		$cc = ConfigboxCommerce2PartnerMail::parseAddresses($copies);

		$sentTo = ConfigboxCommerce2PartnerMail::sendWelcome($partnerId, KRequest::getString('subject', ''), KRequest::getVar('body', '', 'METHOD', 'string'), $cc);

		if ($sentTo) {
			$this->answer($partnerId, true, sprintf(KText::_('COMMERCE2_PARTNER_WELCOME_SENT_TO', 'The welcome e-mail went to %s.'), implode(', ', $sentTo)));
		}
		else {
			$this->answer($partnerId, false, KText::_('COMMERCE2_PARTNER_WELCOME_NOT_SENT_SHORT', 'No welcome e-mail was sent. The company needs an e-mail address or somebody who signs in for it - and the site a working mailer.'));
		}
	}

	/**
	 * How a task done in a company's summary card ends. Asked in the background (`ajax=1`, what the
	 * card's script does) it answers with JSON: whether it worked, what to say, and the card as it is
	 * now. Asked the plain way it says so on the next page and goes back to the record.
	 *
	 * @param int    $partnerId
	 * @param bool   $success
	 * @param string $message
	 */
	protected function answer($partnerId, $success, $message) {

		if (KRequest::getInt('ajax')) {

			/** @var ConfigboxViewCompany $view */
			$view = KenedoView::getView('ConfigboxViewCompany');

			$this->sendJsonResponse(array(
				'success' => (bool) $success,
				'message' => (string) $message,
				'html'    => $view->getSummaryHtml((int) $partnerId),
			));

			return;
		}

		KenedoPlatform::p()->sendSystemMessage($message, $success ? 'notice' : 'error');
		$this->redirectToRecord($partnerId);
	}

	/**
	 * @param int $partnerId
	 */
	protected function redirectToRecord($partnerId) {
		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=companies&task=edit&id='.(int) $partnerId, false));
		$this->redirect();
	}

}
