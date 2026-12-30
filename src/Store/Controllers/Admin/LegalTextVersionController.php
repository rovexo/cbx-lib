<?php

namespace Rovexo\CbxCore\Store\Controllers\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Store\Controllers\Admin\LegalTextVersionController as ConfigboxControllerAdminlegaltextversion;

/**
 * One kept version of a legal text, read-only (ConfigboxViewAdminlegaltextversion) - linked from the version history in
 * Store information and from the "Terms accepted" box of an order. Param: id (#__cbx_legal_text_version).
 */
#[LegacyName('ConfigboxControllerAdminlegaltextversion')]
class LegalTextVersionController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminlegaltextversion';

	protected function getDefaultModel() {
		return NULL;
	}

	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdminlegaltextversion');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

}
