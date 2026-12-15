<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdmincalculations extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'admincalculations';

	/**
	 * @return ConfigboxModelCalculations
	 * @throws Exception
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCalculations');
	}

	function getPageTitle() {
		return KText::_('Calculations');
	}

}