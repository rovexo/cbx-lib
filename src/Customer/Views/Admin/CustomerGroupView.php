<?php

namespace Rovexo\CbxCore\Customer\Views\Admin;

use Rovexo\CbxCore\Customer\Models\CustomerGroupsModel as ConfigboxModelCustomerGroups;
use Rovexo\CbxCore\Customer\Views\Admin\CustomerGroupView as ConfigboxViewAdmincustomergroup;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdmincustomergroup')]
class CustomerGroupView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincustomergroup';

	public $component = 'com_configbox';
	public $controllerName = 'admincustomergroups';

	/**
	 * @return ConfigboxModelCustomerGroups
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCustomerGroups');
	}

	function getPageTitle() {
		return KText::_('Customer Group');
	}

}
