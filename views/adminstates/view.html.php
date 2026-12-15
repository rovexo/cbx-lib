<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminstates extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminstates';

	/**
	 * @return ConfigboxModelStates
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelStates');
	}

	function getPageTitle() {
		return KText::_('States');
	}

}
