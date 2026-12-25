<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdmintaxclass extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'admintaxclasses';

	/**
	 * @return ConfigboxModelTaxClasses
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelTaxClasses');
	}

	function getPageTitle() {
		return KText::_('Tax Class');
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		// The second tax's example (property tax2_example)
		$calls[] = 'configbox/adminTaxExample::initOnce';
		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/adminTaxExample::initEach';
		return $calls;
	}

}