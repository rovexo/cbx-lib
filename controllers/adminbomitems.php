<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdminbomitems extends KenedoController {

	/**
	 * @return ConfigboxModelBomItems
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomItems');
	}

	/**
	 * @return ConfigboxViewAdminbomitems
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminbomitems
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminbomitems');
	}

	/**
	 * @return ConfigboxViewAdminbomitem
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminbomitem');
	}

}
