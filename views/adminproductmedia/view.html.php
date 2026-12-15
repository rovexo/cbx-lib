<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The list of a product's media gallery items, shown inside the product form (childentries) with
 * drag ordering and a small preview per row.
 */
class ConfigboxViewAdminproductmedia extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminproductmedia';

	/**
	 * @return ConfigboxModelProductMedia
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductMedia');
	}

	function getPageTitle() {
		return KText::_('PRODUCT_MEDIA_LIST_TITLE', 'Media gallery');
	}

}
