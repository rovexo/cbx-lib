<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminbomreference extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminbomreferences';

	/**
	 * @return ConfigboxModelBomReferenceConfigs
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomReferenceConfigs');
	}

	function getPageTitle() {
		return KText::_('Reference configuration');
	}

	/**
	 * Points a first-time user at the getting-started article, under the title.
	 */
	protected function prepareTemplateVarsForm() {
		parent::prepareTemplateVarsForm();
		$this->contentAfterTitle = ConfigboxBomHelper::getGettingStartedHint();
	}

}
