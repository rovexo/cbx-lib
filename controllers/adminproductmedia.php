<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Product media gallery items - the list (inside the product form) and the form.
 *
 * @see ConfigboxModelProductMedia
 */
class ConfigboxControllerAdminproductmedia extends KenedoController {

	/**
	 * @return ConfigboxModelProductMedia
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductMedia');
	}

	/**
	 * @return ConfigboxViewAdminproductmedia
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminproductmedia
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminproductmedia');
	}

	/**
	 * @return ConfigboxViewAdminproductmediaitem
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminproductmediaitem');
	}

}
