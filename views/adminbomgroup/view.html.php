<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminbomgroup extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminbomgroups';

	/**
	 * @return ConfigboxModelBomGroups
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomGroups');
	}

	function getPageTitle() {
		return KText::_('Materials group');
	}

	/**
	 * Points a first-time user at the getting-started article, under the title.
	 */
	protected function prepareTemplateVarsForm() {
		parent::prepareTemplateVarsForm();
		$this->contentAfterTitle = ConfigboxBomHelper::getGettingStartedHint();
	}

}
