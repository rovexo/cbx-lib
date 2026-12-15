<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The form of one product media gallery item.
 */
class ConfigboxViewAdminproductmediaitem extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminproductmedia';

	/**
	 * @return ConfigboxModelProductMedia
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductMedia');
	}

	function getPageTitle() {
		return KText::_('PRODUCT_MEDIA_ITEM_TITLE', 'Media gallery item');
	}

}
