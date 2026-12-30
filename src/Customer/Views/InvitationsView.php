<?php

namespace Rovexo\CbxCore\Customer\Views;

use ConfigboxCommerce2Company;
use ConfigboxCommerce2ManagerScope;
use ConfigboxCommerce2Mandate;
use ConfigboxCommerce2SettingsFields;
use ConfigboxInvitationHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Customer\Views\CompaniesView as ConfigboxViewCompanies;
use Rovexo\CbxCore\Customer\Views\InvitationsView as ConfigboxViewInvitations;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_intersect_key;
use function trim;

/**
 * ConfigboxViewInvitations — the back office's invitations.
 *
 * Three templates:
 *   default  the screen: bar, filters, the list
 *   list     the list alone (what the filters and every task answer with)
 *   form     the "Invite someone" dialog's form (also opened from a company's record)
 *
 * assets/javascript/invitations.js does the rest; every word it says comes from the page.
 */
#[LegacyName('ConfigboxViewInvitations')]
class InvitationsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'invitations';

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'invitations';

	/** @var object[] The invitations shown */
	public $invitations = array();

	/** @var string[] What the list is filtered by: status, kind, search */
	public $filters = array('status' => '', 'kind' => '', 'search' => '');

	/** @var string[] status => label */
	public $statuses = array();

	/** @var string[] kind => label */
	public $kinds = array();

	/** @var string[] role => label */
	public $roles = array();

	/** @var string[] language tag => name */
	public $languages = array();

	/** @var array[] The companies somebody can be invited into: id, name, type */
	public $companies = array();

	/** @var int The company the form starts with (opened from a company's record) */
	public $presetCompanyId = 0;

	/** @var object|null That company */
	public $presetCompany;

	/** @var int How long a link works */
	public $validityDays = 7;

	/** @var bool Whether the password is chosen on the host's page (its own mail) rather than ours */
	public $hostSetsPassword = false;

	/** @var string[] invitation id => the record of the customer it led to */
	public $customerUrls = array();

	/** @var string[] company id => record URL */
	public $companyUrls = array();

	public $urlRequests = '';
	public $urlCompanies = '';
	public $urlSettings = '';

	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('INVITATION_TITLE', 'Invitations');
	}

	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'cb-invitations-view';
		return $classes;
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/invitations::initOnce';
		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/invitations::initEach';
		return $calls;
	}

	function prepareTemplateVars() {

		$this->statuses = ConfigboxInvitationHelper::getStatuses();
		$this->kinds = ConfigboxInvitationHelper::getKinds();

		// A regional sales manager invites the employees of their own sales partners, nobody else.
		if (ConfigboxCommerce2ManagerScope::isRestricted()) {
			$this->kinds = array_intersect_key($this->kinds, array(ConfigboxInvitationHelper::KIND_SALES_PARTNER => true));
		}

		$this->roles = ConfigboxCommerce2Mandate::getRoles();
		$this->languages = ConfigboxInvitationHelper::getLanguages();
		$this->validityDays = ConfigboxInvitationHelper::getValidityDays();
		$this->hostSetsPassword = ConfigboxInvitationHelper::hostSetsPassword();

		$this->filters = array(
			'status' => KRequest::getKeyword('filter_status', ''),
			'kind'   => KRequest::getKeyword('filter_kind', ''),
			'search' => trim(KRequest::getString('filter_search', '')),
		);

		$this->invitations = ConfigboxInvitationHelper::getInvitations($this->filters);

		foreach ($this->invitations as $invitation) {
			if (!empty($invitation->cb_user_id)) {
				$this->customerUrls[(int) $invitation->id] = KLink::getRoute('index.php?option=com_configbox&controller=admincustomers&task=edit&id='.(int) $invitation->cb_user_id, false);
			}
			if (!empty($invitation->company_id) && $invitation->company_name !== null) {
				$this->companyUrls[(int) $invitation->company_id] = KLink::getRoute('index.php?option=com_configbox&controller=companies&task=edit&id='.(int) $invitation->company_id, false);
			}
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `company_name`, `company_type`, `partner_code` FROM `#__cbx_company` WHERE `status` != 'suspended' AND ".ConfigboxCommerce2ManagerScope::getPartnerCondition('`id`')." ORDER BY `company_name`");

		foreach ((array) $db->loadObjectList() as $row) {
			$this->companies[] = array(
				'id'   => (int) $row->id,
				'name' => (string) $row->company_name.((trim((string) $row->partner_code) !== '') ? ' · '.$row->partner_code : ''),
				'type' => (string) $row->company_type,
			);
		}

		$this->presetCompany = $this->presetCompanyId ? ConfigboxCommerce2Company::getCompany($this->presetCompanyId) : null;

		$this->urlRequests = KLink::getRoute(ConfigboxViewCompanies::getRequestsLink(), false);
		$this->urlCompanies = KLink::getRoute('index.php?option=com_configbox&controller=companies', false);
		$this->urlSettings = ConfigboxCommerce2SettingsFields::getSettingsLink('invitations_start');

		$this->addViewCssClasses();
	}

	/**
	 * @return string[] What the script says: key => text
	 */
	public function getTexts() {
		return array(
			'title'           => KText::_('INVITATION_FORM_TITLE', 'Invite someone'),
			'close'           => KText::_('Close'),
			'failed'          => KText::_('COMMERCE2_COMPANY_ACTION_FAILED', 'That did not work - the server did not answer as expected. Reload the page and try again.'),
			'confirmWithdraw' => KText::_('INVITATION_CONFIRM_WITHDRAW', 'Withdraw the invitation of %s? The link in their e-mail stops working.'),
		);
	}

}
