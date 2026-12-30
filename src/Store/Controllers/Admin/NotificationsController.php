<?php

namespace Rovexo\CbxCore\Store\Controllers\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Store\Controllers\Admin\NotificationsController as ConfigboxControllerAdminnotifications;
use Rovexo\CbxCore\Store\Models\NotificationsModel as ConfigboxModelNotifications;
use Rovexo\CbxCore\Store\Views\Admin\NotificationsView as ConfigboxViewAdminnotifications;
use Rovexo\CbxCore\Store\Views\Admin\NotificationView as ConfigboxViewAdminnotification;

#[LegacyName('ConfigboxControllerAdminnotifications')]
class NotificationsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminnotifications';

	/**
	 * @return ConfigboxModelNotifications
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelNotifications');
	}

	/**
	 * @return ConfigboxViewAdminnotifications
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminnotifications
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminnotifications');
	}

	/**
	 * @return ConfigboxViewAdminnotification
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminnotification');
	}

}
