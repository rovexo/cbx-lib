<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdminbomkititems extends KenedoController {

	/**
	 * @return ConfigboxModelBomKitItems
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomKitItems');
	}

	/**
	 * @return ConfigboxViewAdminbomkititems
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminbomkititems
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminbomkititems');
	}

	/**
	 * @return ConfigboxViewAdminbomkititem
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminbomkititem');
	}

}
