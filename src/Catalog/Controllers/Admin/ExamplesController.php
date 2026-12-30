<?php

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use Rovexo\CbxCore\Catalog\Controllers\Admin\ExamplesController as ConfigboxControllerAdminexamples;
use Rovexo\CbxCore\Catalog\Models\ExamplesModel as ConfigboxModelExamples;
use Rovexo\CbxCore\Catalog\Views\Admin\ExamplesView as ConfigboxViewAdminexamples;
use Rovexo\CbxCore\Catalog\Views\Admin\ExampleView as ConfigboxViewAdminexample;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerAdminexamples')]
class ExamplesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminexamples';

	/**
	 * @return ConfigboxModelExamples
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelExamples');
	}

	/**
	 * @return ConfigboxViewAdminexamples
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminexamples
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminexamples');
	}

	/**
	 * @return ConfigboxViewAdminexample
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminexample');
	}
	
}
