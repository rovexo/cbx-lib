<?php

namespace Rovexo\CbxCore\Catalog\Controllers;

use Rovexo\CbxCore\Catalog\Controllers\ExamplesController as ConfigboxControllerExamples;
use Rovexo\CbxCore\Catalog\Views\ExamplesView as ConfigboxViewExamples;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

use function json_encode;

#[LegacyName('ConfigboxControllerExamples')]
class ExamplesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'examples';

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewExamples
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewExamples');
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

	public function getAsJson() {
		echo json_encode(KenedoModel::getModel('ConfigboxModelExamples')->getRecords());
	}
}
