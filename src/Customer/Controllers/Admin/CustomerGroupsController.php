<?php

namespace Rovexo\CbxCore\Customer\Controllers\Admin;

use Rovexo\CbxCore\Customer\Controllers\Admin\CustomerGroupsController as ConfigboxControllerAdmincustomergroups;
use Rovexo\CbxCore\Customer\Models\CustomerGroupsModel as ConfigboxModelCustomerGroups;
use Rovexo\CbxCore\Customer\Views\Admin\CustomerGroupsView as ConfigboxViewAdmincustomergroups;
use Rovexo\CbxCore\Customer\Views\Admin\CustomerGroupView as ConfigboxViewAdmincustomergroup;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerAdmincustomergroups')]
class CustomerGroupsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincustomergroups';

	/**
	 * @return ConfigboxModelCustomerGroups
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCustomerGroups');
	}

	/**
	 * @return ConfigboxViewAdmincustomergroups
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdmincustomergroups
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdmincustomergroups');
	}

	/**
	 * @return ConfigboxViewAdmincustomergroup
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdmincustomergroup');
	}

}
