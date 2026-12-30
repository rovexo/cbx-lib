<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use Exception;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Models\NotificationsModel as ConfigboxModelNotifications;
use Rovexo\CbxCore\Store\Views\Admin\NotificationsView as ConfigboxViewAdminnotifications;

#[LegacyName('ConfigboxViewAdminnotifications')]
class NotificationsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminnotifications';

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
