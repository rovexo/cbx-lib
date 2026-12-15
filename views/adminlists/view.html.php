<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminlists extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminlists';

	/**
	 * @return ConfigboxModelLists
	 * @throws Exception
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelLists');
	}

	function getPageTitle() {
		return KText::_('Product Lists');
	}

}