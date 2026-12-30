<?php

namespace Rovexo\CbxCore\Customer\Controllers\Admin;

use Rovexo\CbxCore\Customer\Controllers\Admin\SalutationsController as ConfigboxControllerAdminsalutations;
use Rovexo\CbxCore\Customer\Models\SalutationsModel as ConfigboxModelSalutations;
use Rovexo\CbxCore\Customer\Views\Admin\SalutationsView as ConfigboxViewAdminsalutations;
use Rovexo\CbxCore\Customer\Views\Admin\SalutationView as ConfigboxViewAdminsalutation;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerAdminsalutations')]
class SalutationsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminsalutations';

	/**
	 * @return ConfigboxModelSalutations
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelSalutations');
	}

	/**
	 * @return ConfigboxViewAdminsalutations
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminsalutations
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminsalutations');
	}

	/**
	 * @return ConfigboxViewAdminsalutation
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminsalutation');
	}
	
}
