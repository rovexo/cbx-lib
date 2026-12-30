<?php

namespace Rovexo\CbxCore\Sales\Controllers;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Routes as KenedoRouterHelper;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Sales\Controllers\UserOrderController as ConfigboxControllerUserorder;
use Rovexo\CbxCore\Sales\Views\UserOrderView as ConfigboxViewUserorder;

#[LegacyName('ConfigboxControllerUserorder')]
class UserOrderController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'userorder';

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewUserorder
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewUserorder');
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

	function getUrlSegments(&$queryParameters) {

		// Get the right language (either from query string or from current platform language)
		$langTag = (!empty($queryParameters['lang'])) ? $queryParameters['lang'] : KenedoPlatform::p()->getLanguageTag();

		$id = KenedoRouterHelper::getItemIdByLink('index.php?option=com_configbox&view=user', $langTag);
		if ($id) {
			$queryParameters['Itemid'] = $id;
			unset($queryParameters['view']);
			if (!empty($queryParameters['order_id'])) {
				$segments[] = 'orders';
				$segments[] = $queryParameters['order_id'];
				unset($queryParameters['order_id']);
				return $segments;
			}
			return array();
		}
		else {
			unset($queryParameters['view'], $queryParameters['Itemid']);
			return array('userorder');
		}

	}

}
