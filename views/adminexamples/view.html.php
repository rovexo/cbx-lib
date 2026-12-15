<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminexamples extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminexamples';

	/**
	 * @return ConfigboxModelExamples
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelExamples');
	}

	function getPageTitle() {
		return KText::_('Examples');
	}

}