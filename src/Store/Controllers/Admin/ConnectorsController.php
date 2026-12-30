<?php

namespace Rovexo\CbxCore\Store\Controllers\Admin;

use ConfigboxPermissionHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Controllers\Admin\ConnectorsController as ConfigboxControllerAdminconnectors;
use Rovexo\CbxCore\Store\Models\ConnectorsModel as ConfigboxModelConnectors;
use Rovexo\CbxCore\Store\Views\Admin\ConnectorsView as ConfigboxViewAdminconnectors;
use Rovexo\CbxCore\Store\Views\Admin\ConnectorView as ConfigboxViewAdminconnector;

#[LegacyName('ConfigboxControllerAdminconnectors')]
class ConnectorsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminconnectors';

	/**
	 * @return ConfigboxModelConnectors
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelConnectors');
	}

	/**
	 * @return ConfigboxViewAdminconnectors
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminconnectors
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminconnectors');
	}

	/**
	 * @return ConfigboxViewAdminconnector
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminconnector');
	}

	public function isAuthorized($task = '') {
		if (!ConfigboxPermissionHelper::canEditConnectors()) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('This feature is only available to super administrators.'), 'error');
			return false;
		}
		else {
			return true;
		}
	}
	
}
