<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminquestions extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminquestions';

	/**
	 * @return ConfigboxModelQuestions
	 * @throws Exception
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelQuestions');
	}

	function getPageTitle() {
		return KText::_('Questions');
	}

}