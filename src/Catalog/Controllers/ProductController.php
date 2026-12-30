<?php

namespace Rovexo\CbxCore\Catalog\Controllers;

use ConfigboxCacheHelper;
use ConfigboxChatAdvisorHelper;
use ConfigboxStorefrontCatalogHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Catalog\Controllers\ProductController as ConfigboxControllerProduct;
use Rovexo\CbxCore\Catalog\Models\ProductModel as ConfigboxModelProduct;
use Rovexo\CbxCore\Catalog\Views\ProductView as ConfigboxViewProduct;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Routes as KenedoRouterHelper;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

use function in_array;
use function intval;

#[LegacyName('ConfigboxControllerProduct')]
class ProductController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'product';

	/**
	 * @return ConfigboxModelProduct
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProduct');
	}

	/**
	 * @return ConfigboxViewProduct
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewProduct');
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

	/**
	 * Outputs the product view
	 */
	function display() {

		ConfigboxStorefrontCatalogHelper::requireOwnProductPages();

		// Fix labels (in case of language change with JoomFish or when labels have changed)
		if (KRequest::getInt('prod_id', 0) == 0 && !empty($GLOBALS['productLabel'])) {
			KLog::log('No prod id, but label found. Trying to fix label (prodlabel: "'.$GLOBALS['productLabel'].'", prod_id:"'.KRequest::getInt('prod_id',0).'"', 'debug');
			KenedoModel::getModel('ConfigboxModelProduct')->fixLabels();
		}

		$view = $this->getDefaultView();
		$view->setProductId(KRequest::getInt('prod_id', 0))->display();

		// The product finder, told which product the visitor is looking at (by the product finder's switch:
		// there is no configuration here, so the configuring assistant would have nothing to work on).
		echo ConfigboxChatAdvisorHelper::getPanelHtml('product', $view);
	}

	function getUrlSegments(&$queryParameters) {

		// Get the right language (either from query string or from current platform language)
		$langTag = (!empty($queryParameters['lang'])) ? $queryParameters['lang'] : KenedoPlatform::p()->getLanguageTag();

		$prodId = (!empty($queryParameters['prod_id'])) ? intval($queryParameters['prod_id']) : 0;

		$id = KenedoRouterHelper::getItemIdByLink('index.php?option=com_configbox&view=product&prod_id='.$prodId, $langTag);

		// Perfect match, thank you very much. Return the option and menu item id and good bye.
		if ($id) {
			$queryParameters['option'] = 'com_configbox';
			$queryParameters['Itemid'] = $id;
			unset($queryParameters['view'], $queryParameters['page_id'], $queryParameters['prod_id']);
			return array();
		}

		// A product that is not there: the short address would be the list's. Left as it is, the address says so
		if ((string) ConfigboxCacheHelper::getTranslation('#__cbx_strings', 17, $prodId, $langTag) === '') {
			return array();
		}

		// Get product lists the product belongs to
		$listIds = KenedoRouterHelper::getListIds($prodId);

		// See if we currently are on a product list page
		$currentListId = KRequest::getInt('list_id');

		// If so use that listing if the product belongs to it
		if ($currentListId && in_array($currentListId, $listIds)) {
			$id = KenedoRouterHelper::getItemIdByLink('index.php?option=com_configbox&view=productlist&list_id='.$currentListId, $langTag);
			if ($id) {
				$queryParameters['option'] = 'com_configbox';
				$queryParameters['Itemid'] = $id;
				unset($queryParameters['view'], $queryParameters['page_id'], $queryParameters['prod_id'], $queryParameters['list_id']);
				$prodLabel = ConfigboxCacheHelper::getTranslation('#__cbx_strings', 17, $prodId, $langTag);
				return array($prodLabel);
			}
		}

		// Check for product list menu items where the product belongs to
		if ($listIds) {
			foreach ($listIds as $listId) {
				$id = KenedoRouterHelper::getItemIdByLink('index.php?option=com_configbox&view=productlist&list_id='.$listId, $langTag);
				if ($id) {
					$queryParameters['option'] = 'com_configbox';
					$queryParameters['Itemid'] = $id;
					unset($queryParameters['view'], $queryParameters['page_id'], $queryParameters['prod_id'], $queryParameters['list_id']);
					$prodLabel = ConfigboxCacheHelper::getTranslation('#__cbx_strings', 17, $prodId, $langTag);
					return array($prodLabel);
				}
			}
		}

		// We're getting desperate to find something good here, let's try product list links without a set listing id
		$searchLinks = array(
			'index.php?option=com_configbox&view=productlist&list_id=0',
			'index.php?option=com_configbox&view=productlist',
		);

		foreach ($searchLinks as $searchLink) {
			// Check for a matching menu item
			$id = KenedoRouterHelper::getItemIdByLink($searchLink, $langTag);
			if ($id) {
				$queryParameters['option'] = 'com_configbox';
				$queryParameters['Itemid'] = $id;
				unset($queryParameters['view'], $queryParameters['page_id'], $queryParameters['prod_id'], $queryParameters['list_id']);
				$prodLabel = ConfigboxCacheHelper::getTranslation('#__cbx_strings', 17, $prodId, $langTag);
				return array($prodLabel);
			}
		}

		$prodLabel = ConfigboxCacheHelper::getTranslation('#__cbx_strings', 17, $prodId, $langTag);

		// Before giving up: ANY product list page. The searches above either name this product or ask for a
		// product list page with no list named (list_id=0), and that second kind of menu item is one a store
		// cannot create - the Product List menu item type requires one specific list. The item only supplies
		// the path the product label hangs off, and the parse side resolves the label against the whole
		// catalogue, so any product list page answers for any product. See
		// KenedoRouterHelper::getAnyProductListMenuItemId().
		$id = KenedoRouterHelper::getAnyProductListMenuItemId($langTag);

		if ($id && $prodLabel) {
			$queryParameters['option'] = 'com_configbox';
			$queryParameters['Itemid'] = $id;
			unset($queryParameters['view'], $queryParameters['page_id'], $queryParameters['prod_id'], $queryParameters['list_id']);
			return array($prodLabel);
		}

		if ($prodLabel) {
			// This is sad, that poor little product with nowhere to go. We wish it all the best and return the product label.
			unset ($queryParameters['view'], $queryParameters['prod_id']);
			return array($prodLabel);
		}
		else {
			// I'm hearth-broken now. Not even a product label to send the little product off! Where has the world come to?
			return array();
		}

	}

}