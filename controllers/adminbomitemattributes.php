<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdminbomitemattributes extends KenedoController {

	/**
	 * @return ConfigboxModelBomItemAttributes
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomItemAttributes');
	}

	/**
	 * @return ConfigboxViewAdminbomitemattributes
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminbomitemattributes
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminbomitemattributes');
	}

	/**
	 * @return ConfigboxViewAdminbomitemattribute
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminbomitemattribute');
	}

}
