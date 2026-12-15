<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminbomitem extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminbomitems';

	/**
	 * @return ConfigboxModelBomItems
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomItems');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/bom.css';
		return $urls;
	}

	function getPageTitle() {
		return KText::_('Materials row');
	}

	/**
	 * Points a first-time user at the getting-started article, under the title.
	 */
	protected function prepareTemplateVarsForm() {
		parent::prepareTemplateVarsForm();
		$this->contentAfterTitle = ConfigboxBomHelper::getGettingStartedHint();
	}

}
