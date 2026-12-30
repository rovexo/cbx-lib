<?php

namespace Rovexo\CbxCore\Customer\Controllers\Admin;

use Rovexo\CbxCore\Customer\Controllers\Admin\UserFieldsController as ConfigboxControllerAdminuserfields;
use Rovexo\CbxCore\Customer\Models\UserFieldsModel as ConfigboxModelUserFields;
use Rovexo\CbxCore\Customer\Views\Admin\UserFieldsView as ConfigboxViewAdminuserfields;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerAdminuserfields')]
class UserFieldsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminuserfields';

	/**
	 * @return ConfigboxModelUserFields
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelUserFields');
	}

	/**
	 * @return ConfigboxViewAdminuserfields
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewForm();
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewList() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewAdminuserfields
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminuserfields');
	}

}
