<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminbomitemattribute extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminbomitemattributes';

	/**
	 * @return ConfigboxModelBomItemAttributes
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomItemAttributes');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/bom.css';
		return $urls;
	}

	function getPageTitle() {
		return KText::_('Attribute for production');
	}

}
