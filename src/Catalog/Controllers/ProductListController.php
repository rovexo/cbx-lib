<?php

namespace Rovexo\CbxCore\Catalog\Controllers;

use ConfigboxAssignmentsHelper;
use ConfigboxCacheHelper;
use ConfigboxChatAdvisorHelper;
use ConfigboxStorefrontCatalogHelper;
use ConfigboxUrlSegmentHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Catalog\Controllers\ProductListController as ConfigboxControllerProductlist;
use Rovexo\CbxCore\Catalog\Models\ProductListModel as ConfigboxModelProductList;
use Rovexo\CbxCore\Catalog\Views\ProductListView as ConfigboxViewProductlist;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Routes as KenedoRouterHelper;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Platform\MenuPages;

use function array_diff_key;
use function array_intersect;
use function http_build_query;
use function in_array;
use function intval;
use function parse_str;
use function parse_url;
use function rawurldecode;
use function strpos;
use function strtolower;
use function strtoupper;

#[LegacyName('ConfigboxControllerProductlist')]
class ProductListController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'productlist';

	/**
	 * Returns the model to be used for standard tasks
	 *
	 * @return ConfigboxModelProductlist
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductlist');
	}

	/**
	 * Returns the KenedoView subclass for displaying arbitrary content
	 *
	 * @return ConfigboxViewProductlist
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewProductlist');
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
	 * Outputs the product list view
	 */
	function display() {

		ConfigboxStorefrontCatalogHelper::requireOwnProductPages();

		$listId = $this->getRequestedListId();
		$redirectUrl = $this->getRedirectUrl($listId);

		if ($redirectUrl !== '') {
			KenedoPlatform::p()->redirect($redirectUrl, 301);
			return;
		}

		$this->getDefaultView()->setListId($listId)->display();

		// The product finder floats above the page, like the configurator's advisor and for the same
		// reason - it is independent of the list layout. Rendered here, on the full-page path, and
		// gated on its OWN switch: a store can run the configuring assistant without this one.
		// ConfigboxChatAdvisorHelper::getPanelHtml() - also what a platform without these controllers calls.
		echo ConfigboxChatAdvisorHelper::getPanelHtml('productlist');

	}

	/**
	 * The list this request is for. A category used to be a filter of the page it was on (cb_cat): such an
	 * address means the category's own list. A category the page does not have is ignored.
	 *
	 * @return int
	 */
	protected function getRequestedListId() {

		$listId = KRequest::getInt('list_id');
		$categoryId = KRequest::getInt(ConfigboxViewProductlist::PARAM_CATEGORY, 0);

		if ($categoryId && $categoryId !== $listId && $this->shareProducts($listId, $categoryId)) {
			return $categoryId;
		}

		return $listId;

	}

	/**
	 * @param int $listId
	 * @param int $otherListId
	 * @return bool Whether two published lists have a published product in common
	 */
	protected function shareProducts($listId, $otherListId) {
		return (bool) array_intersect(ConfigboxAssignmentsHelper::getListProductIds($listId), ConfigboxAssignmentsHelper::getListProductIds($otherListId));
	}

	/**
	 * Where an old address of a list leads: one with the list's id or the category filter in its query, with
	 * a URL segment the list no longer has, or with its segment in another place. The order, "Show more" and
	 * whatever else the address carried go along.
	 *
	 * Only a page somebody opens is sent on - a script that fetches a part of it gets its answer.
	 *
	 * @param int $listId
	 * @return string '' to stay here
	 */
	protected function getRedirectUrl($listId) {

		if (!$this->isPageView()) {
			return '';
		}

		$requestUri = (string) KRequest::getServer('REQUEST_URI', '/');
		$query = array();
		parse_str((string) parse_url($requestUri, PHP_URL_QUERY), $query);

		$isCategory = ($listId !== KRequest::getInt('list_id'));

		if (!$isCategory && !isset($query['list_id']) && !KenedoRouterHelper::$listReachedBySegment) {
			return '';
		}

		$list = $listId ? $this->getDefaultModel()->getProductList($listId) : null;

		// With pages in the storefront's menu a list without an item of its own is shown under the main list's
		if (!$list || !$list->published || (!Cbx::container()->has(MenuPages::class) && !KenedoPlatform::p()->hasProductListPage($listId))) {
			return '';
		}

		$url = ConfigboxStorefrontCatalogHelper::getProductListUrl($listId, false);
		$urlQuery = array();
		parse_str((string) parse_url($url, PHP_URL_QUERY), $urlQuery);

		// No readable address here (search engine friendly URLs are off, or the list has no segment in this
		// language): the address with the id is the list's address.
		if (!$isCategory && isset($urlQuery['list_id'])) {
			return '';
		}

		$samePath = (rawurldecode((string) parse_url($url, PHP_URL_PATH)) === rawurldecode((string) parse_url($requestUri, PHP_URL_PATH)));

		if ($samePath && !$isCategory && !isset($query['list_id'])) {
			return '';
		}

		// What said which page this is (WordPress: without pretty permalinks)
		foreach (array('option', 'view', 'list_id', 'Itemid', 'lang', ConfigboxViewProductlist::PARAM_CATEGORY, 'p', 'page_id', 'post_type', 'cb_product_list') as $name) {
			unset($query[$name]);
		}

		$query = array_diff_key($query, $urlQuery);

		return $url.($query ? (strpos($url, '?') === false ? '?' : '&').http_build_query($query) : '');

	}

	/**
	 * @return bool Whether somebody opens the page, as opposed to a script that fetches a part of it, a form
	 *              that is sent or a task
	 */
	protected function isPageView() {
		return in_array(strtoupper((string) KRequest::getServer('REQUEST_METHOD', 'GET')), array('GET', 'HEAD'), true)
			&& strtolower((string) KRequest::getServer('HTTP_X_REQUESTED_WITH', '')) !== 'xmlhttprequest'
			&& KRequest::getKeyword('output_mode', '') === ''
			&& KRequest::getKeyword('task', '') === ''
			&& KenedoPlatform::p()->getDocumentType() == 'html';
	}

	/**
	 * A list's address (Joomla): its own menu item, else its URL segment.
	 *
	 * @param array $queryParameters
	 * @return string[]
	 */
	function getUrlSegments(&$queryParameters) {

		// Get the right language (either from query string or from current platform language)
		$langTag = (!empty($queryParameters['lang'])) ? $queryParameters['lang'] : KenedoPlatform::p()->getLanguageTag();

		$listId = (!empty($queryParameters['list_id'])) ? intval($queryParameters['list_id']) : 0;

		$id = KenedoRouterHelper::getItemIdByLink('index.php?option=com_configbox&view=productlist&list_id='.$listId, $langTag);

		if ($id) {
			unset($queryParameters['view'], $queryParameters['list_id']);
			$queryParameters['Itemid'] = $id;
			return array();
		}

		// A link that names NO list - list_id=0, which is what the core's own "go to the product list page"
		// links carry when they have no particular list in mind - has no menu item to match, because the
		// Product List menu item type requires one specific list. Left alone it builds
		// /component/configbox/productlist?list_id=0, and the view answers that with 410: it has no list to
		// show. The store's product list page is the page that link meant, so send it there.
		//
		if ($listId === 0) {

			$id = KenedoRouterHelper::getAnyProductListMenuItemId($langTag);

			if ($id) {
				unset($queryParameters['view'], $queryParameters['list_id']);
				$queryParameters['Itemid'] = $id;
				return array();
			}

		}

		// A list without a menu item of its own: its URL segment, behind the main product list's menu item
		// (/products/workshop) or, without any list in the menu, behind the component's path.
		$segment = $listId ? (string) ConfigboxCacheHelper::getTranslation('#__cbx_strings', ConfigboxUrlSegmentHelper::TYPE_LIST, $listId, $langTag) : '';

		if ($segment !== '') {

			$id = KenedoRouterHelper::getMainListMenuItemId($langTag);
			unset($queryParameters['view'], $queryParameters['list_id'], $queryParameters['Itemid']);

			if ($id) {
				$queryParameters['Itemid'] = $id;
			}

			return array($segment);
		}

		// No segment in this language (the list has no title in it)
		unset($queryParameters['view'], $queryParameters['Itemid']);
		return array('productlist');

	}

}
