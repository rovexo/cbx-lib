<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminshipper extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminshippers';

	/**
	 * @return ConfigboxModelShippers
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelShippers');
	}

	function getPageTitle() {
		return KText::_('Shipper');
	}

}