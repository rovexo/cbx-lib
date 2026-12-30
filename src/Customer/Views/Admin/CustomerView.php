<?php

namespace Rovexo\CbxCore\Customer\Views\Admin;

use ConfigboxAccountSecurity;
use ConfigboxAgentAccess;
use ConfigboxAgentLogHelper;
use ConfigboxApiTokenHelper;
use ConfigboxCommerce2Company;
use ConfigboxSignInLockout;
use ConfigboxTaxExemption;
use ConfigboxUpdateHelper;
use ConfigboxUserData;
use ConfigboxUserHelper;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\ResetRights;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\SignInHelp;
use Rovexo\CbxCore\Customer\Models\CustomersModel as ConfigboxModelCustomers;
use Rovexo\CbxCore\Customer\Views\Admin\CustomerView as ConfigboxViewAdmincustomer;
use Rovexo\CbxCore\Customer\Views\CustomerFormView as ConfigboxViewCustomerform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Pricing\Views\Admin\TaxExemptionsView as ConfigboxViewAdmintaxexemptions;

#[LegacyName('ConfigboxViewAdmincustomer')]
class CustomerView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincustomer';

	public $component = 'com_configbox';
	public $controllerName = 'admincustomers';

	/**
	 * @var string $customerFormHtml
	 * @see ConfigboxViewCustomerform::getViewOutput
	 */
	public $customerFormHtml;

	/** @var string The VAT ID check panel (ConfigboxViewAdminvatidcheck), '' for a customer without a VAT ID */
	public $vatIdCheckHtml = '';

	/**
	 * @var string The customer's tax exemptions, a list (ConfigboxViewAdmintaxexemptions::getEmbeddedList()) - part
	 *             taxexemptions
	 */
	public $taxExemptionsHtml = '';

	/**
	 * @var ConfigboxUserData
	 */
	public $record;

	/**
	 * @var object|null The company the customer belongs to (cbx_company row).
	 */
	public $company = null;

	/**
	 * @var bool Whether the customer can belong to a company at all - only somebody with a shop account can.
	 */
	public $canHaveCompany = false;

	/**
	 * @var string The title of the customer group the company gives its people ('' = it names none).
	 */
	public $companyGroupTitle = '';

	public $urlCompany = '';

	/** @var bool Whether the "Sign-in security" card shows: a shop account, on a platform with a second step */
	public $showSignInSecurity = false;

	/** @var array[] The customer's factors - kind, title, dates; never a secret (ConfigboxAccountSecurity::getFactors()) */
	public $signInFactors = array();

	/** @var object[] The resets so far, newest first */
	public $signInResets = array();

	/** @var bool Whether the current user may reset the sign-in, and there is something to reset - part 'signinreset' */
	public $mayResetSignIn = false;

	/** @var \Rovexo\CbxCore\Customer\AccountSecurity\Help\HelpRequest|null Their request for help, or the reset they have not used yet - part 'signinreset' */
	public $signInHelp = null;

	/** @var string What the store sets for this kind of account */
	public $signInPolicy = '';

	/** @var string The kind of account, as the settings name it */
	public $signInKindLabel = '';

	/** @var string admincustomers.resetSignInSecurity */
	public $urlResetSignIn = '';

	/** @var array|null The lock after wrong passwords, or the wrong passwords counted lately (ConfigboxSignInLockout::getStateForUser()); null: nothing to show */
	public $signInLock = null;

	/** @var string admincustomers.unlockSignIn */
	public $urlUnlockSignIn = '';
	public $urlCreateCompany = '';

	/**
	 * @var object[] The customer's AI agents (ConfigboxAgentAccess::getConnections()), each with
	 *               `activity_url`: the back office's agent activity narrowed to it
	 */
	public $agentConnections = array();

	/**
	 * @return ConfigboxModelCustomers
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCustomers');
	}

	/**
	 * The "Data protection" card (part `privacy`) is a view of its own inside this one: its script is started here.
	 * @return string[]
	 */
	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/adminPrivacy::initEach';
		return $calls;
	}

	function getPageTitle() {
		return KText::_('Customer');
	}

	function prepareTemplateVarsForm() {

		$id = KRequest::getInt('id');
		$model = $this->getDefaultModel();

		if ($id) {
			$this->record = $model->getRecord($id);
		}
		else {
			$this->record = $model->initData();
		}

		$this->formAction = KLink::getRoute('index.php?option='.$this->component.'&controller='.$this->controllerName.'&output_mode=view_only', false);

		$view = KenedoView::getView('ConfigboxViewCustomerform');
		$view->customerFields = ConfigboxUserHelper::getUserFields();
		$view->customerData = $this->record;
		$view->formType = 'profile';
		$view->useLoginForm = false;
		$view->prepareTemplateVars();
		$this->customerFormHtml = $view->getViewOutput();

		// The VIES check of the customer's VAT ID (part vatidcheck)
		if (!empty($this->record->id)) {
			$this->vatIdCheckHtml = KenedoView::getView('ConfigboxViewAdminvatidcheck')->setDocument('customer', (int) $this->record->id)->getViewOutput('default');
		}

		// The customer's tax exemptions (part taxexemptions)
		// Not while "Tax-exempt customers" is switched off (Settings, Legal and tax) - the records are kept
		if (!empty($this->record->id) && ConfigboxUpdateHelper::tableExists('#__cbx_tax_exemption') && ConfigboxTaxExemption::isEnabled()) {
			$this->taxExemptionsHtml = ConfigboxViewAdmintaxexemptions::getEmbeddedList('customer_id', (int) $this->record->id);
		}

		$this->recordUsage = $model->getRecordUsage($id);

		// The company - what the store agrees with it (the customer group first of all) counts for this customer.
		if ($id && !empty($this->record->platform_user_id) && empty($this->record->is_temporary)) {

			$this->canHaveCompany = true;
			$this->company = ConfigboxCommerce2Company::getCompanyForCbUser($id);
			$base = 'index.php?option=com_configbox&controller=companies';
			$this->urlCreateCompany = KLink::getRoute($base.'&task=createForCustomer', false);

			if ($this->company) {
				$this->urlCompany = KLink::getRoute($base.'&task=edit&id='.(int) $this->company->id);

				if (!empty($this->company->customer_group_id) && $this->company->status === 'approved') {
					$group = ConfigboxUserHelper::getGroupData((int) $this->company->customer_group_id);
					$this->companyGroupTitle = ($group && !empty($group->title)) ? (string) $group->title : '';
				}
			}
		}

		// Sign-in security: what protects the account (never the secrets), and the reset for a customer
		// who lost access.
		if ($id && !empty($this->record->platform_user_id) && empty($this->record->is_temporary) && ConfigboxAccountSecurity::isAvailable()) {
			$this->showSignInSecurity = true;
			$this->signInFactors = ConfigboxAccountSecurity::getFactors($id);
			$this->signInResets = ConfigboxAccountSecurity::getResets($id);
			$this->signInHelp = Cbx::get(SignInHelp::class)->getOpenOf($this->record->platform_user_id);
			$this->mayResetSignIn = ($this->signInHelp !== null || ConfigboxAccountSecurity::isProtected($id)) && Cbx::get(ResetRights::class)->mayReset($this->record->platform_user_id);
			$policies = ConfigboxAccountSecurity::getPolicies();
			$kinds = ConfigboxAccountSecurity::getKindLabels();
			$kind = ConfigboxAccountSecurity::getAccountKind($id);
			$policy = ConfigboxAccountSecurity::getPolicy($kind);
			$this->signInKindLabel = isset($kinds[$kind]) ? $kinds[$kind] : $kind;
			$this->signInPolicy = isset($policies[$policy]) ? $policies[$policy] : $policy;
			$this->urlResetSignIn = KLink::getRoute('index.php?option=com_configbox&controller=admincustomers&task=resetSignInSecurity', false);
		}

		// The lock after wrong passwords (ConfigboxSignInLockout) - on every platform, shown while there is one
		// or wrong passwords were counted lately. Template part `signinlock`.
		if ($id && !empty($this->record->platform_user_id) && empty($this->record->is_temporary)) {
			$this->signInLock = ConfigboxSignInLockout::getStateForUser($id);
			$this->urlUnlockSignIn = KLink::getRoute('index.php?option=com_configbox&controller=admincustomers&task=unlockSignIn', false);
		}

		// The AI agents connected to this account, under the names the customer gave them.
		if ($id) {
			foreach (ConfigboxAgentAccess::getConnections($id) as $connection) {
				$key = ConfigboxApiTokenHelper::getConnectionKey((object) array('id' => (int) $connection->id, 'client_id' => (string) $connection->client_id, 'cb_user_id' => $id));
				$connection->activity_url = KLink::getRoute(ConfigboxAgentLogHelper::getAdminLink(array('connection' => $key)), false);
				$this->agentConnections[] = $connection;
			}
		}

		if (!empty($this->record->title)) {
			$this->pageTitle = $this->getPageTitle() . ': ' . $this->record->title;
		} elseif (!empty($this->record->name)) {
			$this->pageTitle = $this->record->name;
		} else {
			$this->pageTitle = $this->getPageTitle();
		}

		$this->pageTasks = $this->filterPageTasks($model->getDetailsTasks());

	}

}
