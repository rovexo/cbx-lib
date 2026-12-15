<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdminShippers extends KenedoController {

	/**
	 * @return ConfigboxModelShippers
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelShippers');
	}

	/**
	 * @return ConfigboxViewAdminshippers
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminshippers
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminshippers');
	}

	/**
	 * @return ConfigboxViewAdminshipper
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminshipper');
	}

}
