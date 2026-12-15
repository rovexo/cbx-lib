<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminbomkit extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminbomkits';

	/**
	 * @return ConfigboxModelBomKits
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomKits');
	}

	function getPageTitle() {
		return KText::_('Kit');
	}

	/**
	 * Points a first-time user at the getting-started article, under the title.
	 */
	protected function prepareTemplateVarsForm() {
		parent::prepareTemplateVarsForm();
		$this->contentAfterTitle = ConfigboxBomHelper::getGettingStartedHint();
	}

}
