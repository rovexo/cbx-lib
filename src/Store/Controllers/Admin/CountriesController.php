<?php

namespace Rovexo\CbxCore\Store\Controllers\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Store\Controllers\Admin\CountriesController as ConfigboxControllerAdmincountries;
use Rovexo\CbxCore\Store\Models\CountriesModel as ConfigboxModelCountries;
use Rovexo\CbxCore\Store\Views\Admin\CountriesView as ConfigboxViewAdmincountries;
use Rovexo\CbxCore\Store\Views\Admin\CountryView as ConfigboxViewAdmincountry;

#[LegacyName('ConfigboxControllerAdmincountries')]
class CountriesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincountries';

	/**
	 * @return ConfigboxModelCountries
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCountries');
	}

	/**
	 * @return ConfigboxViewAdmincountries
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdmincountries
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdmincountries');
	}

	/**
	 * @return ConfigboxViewAdmincountry
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdmincountry');
	}
	
}
