<?php

namespace Rovexo\CbxCore\Customer\Controllers;

use Rovexo\CbxCore\Customer\Controllers\AddressesController as ConfigboxControllerAddresses;
use Rovexo\CbxCore\Customer\Models\AddressModel as ConfigboxModelAddress;
use Rovexo\CbxCore\Customer\Views\AddressesView as ConfigboxViewAddresses;
use Rovexo\CbxCore\Customer\Views\AddressView as ConfigboxViewAddress;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

/**
 * ConfigboxControllerAddresses — admin CRUD controller for Commerce 2 addresses.
 * Metadata-driven Kenedo admin controller (list + form rendered from the model's getPropertyDefinitions()).
 */
#[LegacyName('ConfigboxControllerAddresses')]
class AddressesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'addresses';

	/** @return ConfigboxModelAddress */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelAddress');
	}

	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/** @return ConfigboxViewAddresses */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAddresses');
	}

	/** @return ConfigboxViewAddress */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAddress');
	}

	/**
	 * Back office, every task. The name carries no `admin` prefix: this declaration makes the address list
	 * and form ask for back-office access. The storefront's address book is commerce2addresses.
	 *
	 * @param string $task
	 * @return bool
	 */
	protected function requiresBackOfficeAccess($task) {
		return true;
	}

}
