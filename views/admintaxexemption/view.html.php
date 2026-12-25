<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdmintaxexemption extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'admintaxexemptions';

	/**
	 * @return ConfigboxModelTaxExemptions
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelTaxExemptions');
	}

	function getPageTitle() {
		return KText::_('TAX_EXEMPTION_TITLE', 'Tax exemption');
	}

}
