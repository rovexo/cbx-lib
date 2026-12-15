<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdminbomchanges extends KenedoController {

	/**
	 * @return ConfigboxModelBomChanges
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomChanges');
	}

	/**
	 * @return ConfigboxViewAdminbomchanges
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminbomchanges
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminbomchanges');
	}

	/**
	 * @return ConfigboxViewAdminbomchange
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminbomchange');
	}

}
