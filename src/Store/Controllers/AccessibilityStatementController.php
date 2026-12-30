<?php

namespace Rovexo\CbxCore\Store\Controllers;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Routes as KenedoRouterHelper;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Store\Controllers\AccessibilityStatementController as ConfigboxControllerAccessibilitystatement;

#[LegacyName('ConfigboxControllerAccessibilitystatement')]
class AccessibilityStatementController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'accessibilitystatement';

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

	function display() {
		KenedoView::getView('ConfigboxViewAccessibilitystatement')->display();
	}

	function getUrlSegments(&$queryParameters) {

		// Get the right language (either from query string or from current platform language)
		$langTag = (!empty($queryParameters['lang'])) ? $queryParameters['lang'] : KenedoPlatform::p()->getLanguageTag();

		$id = KenedoRouterHelper::getItemIdByLink('index.php?option=com_configbox&view=accessibilitystatement', $langTag);
		if ($id) {
			$queryParameters['Itemid'] = $id;
			unset($queryParameters['view']);
			return array();
		}
		else {
			unset($queryParameters['view']);
			return array('accessibilitystatement');
		}

	}

}