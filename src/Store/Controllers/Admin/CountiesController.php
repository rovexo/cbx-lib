<?php

namespace Rovexo\CbxCore\Store\Controllers\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Store\Controllers\Admin\CountiesController as ConfigboxControllerAdmincounties;
use Rovexo\CbxCore\Store\Models\CountiesModel as ConfigboxModelCounties;
use Rovexo\CbxCore\Store\Views\Admin\CountiesView as ConfigboxViewAdmincounties;
use Rovexo\CbxCore\Store\Views\Admin\CountyView as ConfigboxViewAdmincounty;

#[LegacyName('ConfigboxControllerAdmincounties')]
class CountiesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincounties';

	/**
	 * @return ConfigboxModelCounties
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCounties');
	}

	/**
	 * @return ConfigboxViewAdmincounties
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdmincounties
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdmincounties');
	}

	/**
	 * @return ConfigboxViewAdmincounty
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdmincounty');
	}

}
