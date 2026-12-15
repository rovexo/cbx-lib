<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminsalutations extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminsalutations';

	/**
	 * @return ConfigboxModelSalutations
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelSalutations');
	}

	function getPageTitle() {
		return KText::_('Salutations');
	}

}
