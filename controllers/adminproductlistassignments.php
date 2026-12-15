<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdminproductlistassignments extends KenedoController {

	/**
	 * @return ConfigboxModelProductListAssignments
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductListAssignments');
	}

	/**
	 * @return ConfigboxViewAdminproductlistassignments
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminproductlistassignments
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminproductlistassignments');
	}

	/**
	 * @return ConfigboxViewAdminproductlistassignment
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminproductlistassignment');
	}

}
