<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdmindealstages extends KenedoController {

	/**
	 * @return ConfigboxModelDealstages
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelDealstages');
	}

	/**
	 * @return ConfigboxViewAdmindealstages
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdmindealstages
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdmindealstages');
	}

	/**
	 * @return ConfigboxViewAdmindealstage
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdmindealstage');
	}
	
}
