<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminbomkits extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminbomkits';

	/**
	 * @return ConfigboxModelBomKits
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomKits');
	}

	function getPageTitle() {
		return KText::_('Kits');
	}

	/**
	 * Points a first-time user at the getting-started article, under the title.
	 */
	protected function prepareTemplateVarsList() {
		parent::prepareTemplateVarsList();
		$this->contentAfterTitle = ConfigboxBomHelper::getGettingStartedHint();
	}

}
