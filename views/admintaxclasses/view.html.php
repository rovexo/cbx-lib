<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdmintaxclasses extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'admintaxclasses';

	/**
	 * @return ConfigboxModelTaxClasses
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelTaxClasses');
	}

	function getPageTitle() {
		return KText::_('Tax Classes');
	}

}