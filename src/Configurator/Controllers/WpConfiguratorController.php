<?php

namespace Rovexo\CbxCore\Configurator\Controllers;

use KRequest;
use Rovexo\CbxCore\Configurator\Controllers\WpConfiguratorController as ConfigboxControllerWpconfigurator;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxControllerWpconfigurator')]
class WpConfiguratorController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'wpconfigurator';

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultView() {
		return NULL;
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

	function getConfiguratorHtml() {

		$pageId = KRequest::getInt('pageId');

		KenedoView::getView('ConfigboxViewConfiguratorpage')
			->setPageId($pageId)
			->display();

	}

}