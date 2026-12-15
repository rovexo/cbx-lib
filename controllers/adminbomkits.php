<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdminbomkits extends KenedoController {

	/**
	 * @return ConfigboxModelBomKits
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomKits');
	}

	/**
	 * @return ConfigboxViewAdminbomkits
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminbomkits
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminbomkits');
	}

	/**
	 * @return ConfigboxViewAdminbomkit
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminbomkit');
	}

}
