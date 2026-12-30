<?php

namespace Rovexo\CbxCore\Customer\Views\Admin;

use Rovexo\CbxCore\Customer\Models\SalutationsModel as ConfigboxModelSalutations;
use Rovexo\CbxCore\Customer\Views\Admin\SalutationsView as ConfigboxViewAdminsalutations;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminsalutations')]
class SalutationsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminsalutations';

	public $component = 'com_configbox';
	public $controllerName = 'adminsalutations';

	/**
	 * @return ConfigboxModelSalutations
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelSalutations');
	}

	function getPageTitle() {
		return KText::_('Salutations');
	}

}
