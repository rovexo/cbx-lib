<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdminparts extends KenedoController {

	/**
	 * @return ConfigboxModelParts
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelParts');
	}

	/**
	 * @return ConfigboxViewAdminparts
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminparts
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminparts');
	}

	/**
	 * @return ConfigboxViewAdminpart
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminpart');
	}

}
