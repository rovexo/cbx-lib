<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdmincountries extends KenedoController {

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
