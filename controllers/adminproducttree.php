<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAdminproducttree extends KenedoController {

	/**
	 * @return ConfigboxModelProductTree
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductTree');
	}

	/**
	 * @return ConfigboxViewAdminproducttree
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdminproducttree');
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewList() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewForm() {
		return NULL;
	}

}
