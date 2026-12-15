<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminproducts extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminproducts';

	/**
	 * @return ConfigboxModelProducts
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProducts');
	}

	/**
	 * Brings in the confirmation dialog the Remove button opens.
	 * @see ConfigboxModelProducts::getListingTasks
	 */
	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/adminProducts::initListEach';
		return $calls;
	}

	function getPageTitle() {
		return KText::_('Products');
	}

}