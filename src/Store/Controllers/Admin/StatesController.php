<?php

namespace Rovexo\CbxCore\Store\Controllers\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Store\Controllers\Admin\StatesController as ConfigboxControllerAdminstates;
use Rovexo\CbxCore\Store\Models\StatesModel as ConfigboxModelStates;
use Rovexo\CbxCore\Store\Views\Admin\StatesView as ConfigboxViewAdminstates;
use Rovexo\CbxCore\Store\Views\Admin\StateView as ConfigboxViewAdminstate;

#[LegacyName('ConfigboxControllerAdminstates')]
class StatesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminstates';

	/**
	 * @return ConfigboxModelStates
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelStates');
	}

	/**
	 * @return ConfigboxViewAdminstates
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminstates
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminstates');
	}

	/**
	 * @return ConfigboxViewAdminstate
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminstate');
	}

}
