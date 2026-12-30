<?php

namespace Rovexo\CbxCore\Catalog\Controllers;

use Rovexo\CbxCore\Catalog\Controllers\Examples1Controller as ConfigboxControllerExamples1;
use Rovexo\CbxCore\Catalog\Views\Examples1View as ConfigboxViewExamples1;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerExamples1')]
class Examples1Controller extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'examples1';

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewExamples1
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewExamples1');
	}

	/**
	 * @return null
	 */
	protected function getDefaultViewList() {
		return null;
	}

	/**
	 * @return null
	 */
	protected function getDefaultViewForm() {
		return null;
	}

}
