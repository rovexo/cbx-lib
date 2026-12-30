<?php

namespace Rovexo\CbxCore\Configurator\Controllers\Admin;

use Rovexo\CbxCore\Configurator\Controllers\Admin\RuleEditorController as ConfigboxControllerAdminruleeditor;
use Rovexo\CbxCore\Configurator\Views\Admin\RuleEditorView as ConfigboxViewAdminRuleeditor;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerAdminruleeditor')]
class RuleEditorController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminruleeditor';

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewAdminruleeditor
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdminruleeditor');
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
