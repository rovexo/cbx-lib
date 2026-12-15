<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdminlists extends KenedoController {

	/**
	 * @return ConfigboxModelLists
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelLists');
	}

	/**
	 * @return ConfigboxViewAdminlists
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminlists
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminlists');
	}

	/**
	 * @return ConfigboxViewAdminlist
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminlist');
	}

}
