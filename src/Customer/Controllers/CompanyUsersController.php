<?php

namespace Rovexo\CbxCore\Customer\Controllers;

use Rovexo\CbxCore\Customer\Controllers\CompanyUsersController as ConfigboxControllerCompanyUsers;
use Rovexo\CbxCore\Customer\Models\CompanyUsersModel as ConfigboxModelCompanyUsers;
use Rovexo\CbxCore\Customer\Views\CompanyUsersView as ConfigboxViewCompanyUsers;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

/**
 * ConfigboxControllerCompanyUsers - the people who sign in for a company. Shown as a child list on
 * the company's record; a list only (@see ConfigboxModelCompanyUsers).
 */
#[LegacyName('ConfigboxControllerCompanyUsers')]
class CompanyUsersController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'companyusers';

	/**
	 * @return ConfigboxModelCompanyUsers
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCompanyUsers');
	}

	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewCompanyUsers
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewCompanyUsers');
	}

	/**
	 * There is no form: a person is added by picking their user account.
	 *
	 * @return ConfigboxViewCompanyUsers
	 */
	protected function getDefaultViewForm() {
		return $this->getDefaultViewList();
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

}
