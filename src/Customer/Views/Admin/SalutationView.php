<?php

namespace Rovexo\CbxCore\Customer\Views\Admin;

use Rovexo\CbxCore\Customer\Models\SalutationsModel as ConfigboxModelSalutations;
use Rovexo\CbxCore\Customer\Views\Admin\SalutationView as ConfigboxViewAdminsalutation;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminsalutation')]
class SalutationView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminsalutation';

	public $component = 'com_configbox';
	public $controllerName = 'adminsalutations';

	/**
	 * @return ConfigboxModelSalutations
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelSalutations');
	}

	function getPageTitle() {
		return KText::_('Salutation');
	}

}
