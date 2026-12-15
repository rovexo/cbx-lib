<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdminproductdetailpanes extends KenedoController {

	/**
	 * @return ConfigboxModelProductDetailPanes
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductDetailPanes');
	}

	/**
	 * @return ConfigboxViewAdminproductdetailpanes
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminproductdetailpanes
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminproductdetailpanes');
	}

	/**
	 * @return ConfigboxViewAdminproductdetailpane
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminproductdetailpane');
	}

}
