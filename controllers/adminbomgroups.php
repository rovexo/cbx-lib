<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdminbomgroups extends KenedoController {

	/**
	 * @return ConfigboxModelBomGroups
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomGroups');
	}

	/**
	 * @return ConfigboxViewAdminbomgroups
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminbomgroups
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminbomgroups');
	}

	/**
	 * @return ConfigboxViewAdminbomgroup
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminbomgroup');
	}

}
