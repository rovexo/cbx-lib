<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdmincountry extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'admincountries';

	/**
	 * @return ConfigboxModelCountries
	 * @throws Exception
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCountries');
	}

	function getPageTitle() {
		return KText::_('Country');
	}

}
