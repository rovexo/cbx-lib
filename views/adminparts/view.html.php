<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminparts extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminparts';

	/**
	 * @return ConfigboxModelParts
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelParts');
	}

	function getPageTitle() {
		return KText::_('Parts');
	}

	/**
	 * Points a first-time user at the getting-started article, under the title.
	 */
	protected function prepareTemplateVarsList() {
		parent::prepareTemplateVarsList();
		$this->contentAfterTitle = ConfigboxBomHelper::getGettingStartedHint();
	}

}
