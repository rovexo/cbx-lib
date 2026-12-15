<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminproductlistassignments extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminproductlistassignments';

	/**
	 * @return ConfigboxModelProductListAssignments
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductListAssignments');
	}

	function getPageTitle() {
		return KText::_('Product List Assignments');
	}

}