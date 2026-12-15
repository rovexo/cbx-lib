<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The form for one product-list assignment - what the Products intra-list of a product list opens
 * on Add and on a row's edit link.
 */
class ConfigboxViewAdminproductlistassignment extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminproductlistassignments';

	/**
	 * @return ConfigboxModelProductListAssignments
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductListAssignments');
	}

	function getPageTitle() {
		return KText::_('Product List Assignment');
	}

}
