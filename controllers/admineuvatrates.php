<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdmineuvatrates extends KenedoController {

	/**
	 * @return ConfigboxModelEuVatRates
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelEuVatRates');
	}

	/**
	 * @return ConfigboxViewAdmineuvatrates
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdmineuvatrates
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdmineuvatrates');
	}

	/**
	 * @return ConfigboxViewAdmineuvatrate
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdmineuvatrate');
	}

}
