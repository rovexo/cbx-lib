<?php

namespace Rovexo\CbxCore\Customer\Controllers;

use Rovexo\CbxCore\Customer\Controllers\ManagerHomeController as ConfigboxControllerManagerhome;
use Rovexo\CbxCore\Customer\Views\ManagerHomeView as ConfigboxViewManagerhome;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

/**
 * ConfigboxControllerManagerhome — where a regional sales manager starts: their sales partners and
 * what waits for them. It takes the place of the dashboard for a back-office user who sees their
 * own partners only (ConfigboxCommerce2ManagerScope sends them here), and is open to an
 * administrator who is linked to a manager's record as well.
 */
#[LegacyName('ConfigboxControllerManagerhome')]
class ManagerHomeController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'managerhome';

	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewManagerhome
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewManagerhome');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * Back office, every task: the name carries no `admin` prefix.
	 *
	 * @param string $task
	 * @return bool
	 */
	protected function requiresBackOfficeAccess($task) {
		return true;
	}

	function display() {
		$this->wrapViewAndDisplay($this->getDefaultView());
	}

}
