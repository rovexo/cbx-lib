<?php

namespace Rovexo\CbxCore\Customer\Views;

use Rovexo\CbxCore\Customer\Models\CompanyUsersModel as ConfigboxModelCompanyUsers;
use Rovexo\CbxCore\Customer\Views\CompanyUsersView as ConfigboxViewCompanyUsers;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewCompanyUsers')]
class CompanyUsersView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'companyusers';

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'companyusers';

	/**
	 * @return ConfigboxModelCompanyUsers
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCompanyUsers');
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_COMPANY_GROUP_PEOPLE', 'Employees');
	}

}
