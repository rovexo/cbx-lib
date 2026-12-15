<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminproductdetailpanes extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminproductdetailpanes';

	/**
	 * @return ConfigboxModelProductDetailPanes
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductDetailPanes');
	}

	function getPageTitle() {
		return KText::_('Product Detail Panes');
	}

}