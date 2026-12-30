<?php

namespace Rovexo\CbxCore\Store\Controllers\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Store\Controllers\Admin\CitiesController as ConfigboxControllerAdmincities;
use Rovexo\CbxCore\Store\Views\Admin\CitiesView as ConfigboxViewAdmincities;
use Rovexo\CbxCore\Store\Views\Admin\CityView as ConfigboxViewAdmincity;

#[LegacyName('ConfigboxControllerAdmincities')]
class CitiesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincities';

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCities');
	}

	/**
	 * @return ConfigboxViewAdmincities
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdmincities');
	}

	/**
	 * @return ConfigboxViewAdmincities
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdmincities');
	}

	/**
	 * @return ConfigboxViewAdmincity
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdmincity');
	}

}
