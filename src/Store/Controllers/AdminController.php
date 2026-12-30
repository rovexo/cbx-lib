<?php

namespace Rovexo\CbxCore\Store\Controllers;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Store\Controllers\AdminController as ConfigboxControllerAdmin;
use Rovexo\CbxCore\Store\Views\AdminView as ConfigboxViewAdmin;

#[LegacyName('ConfigboxControllerAdmin')]
class AdminController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admin';

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewAdmin
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdmin');
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewList() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewForm() {
		return NULL;
	}

}
