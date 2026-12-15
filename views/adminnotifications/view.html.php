<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminnotifications extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminnotifications';

	/**
	 * @return ConfigboxModelNotifications
	 * @throws Exception
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelNotifications');
	}

	function getPageTitle() {
		return KText::_('Notifications');
	}

}
