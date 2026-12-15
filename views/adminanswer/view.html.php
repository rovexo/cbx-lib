<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminanswer extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminanswers';

	/**
	 * @return ConfigboxModelAnswers
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelAnswers');
	}

	function getPageTitle() {
		return KText::_('Answer');
	}

}
