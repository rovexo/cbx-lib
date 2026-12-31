<?php

namespace Rovexo\CbxCore\Catalog\Views;

use CbSettings;
use ConfigboxAssignmentsHelper;
use ConfigboxConfiguratorApiHelper;
use ConfigboxPermissionHelper;
use ConfigboxProductData;
use ConfigboxProductListData;
use ConfigboxRatingsHelper;
use ConfigboxStorefrontCatalogHelper;
use ConfigboxTracking;
use ConfigboxTrackingIdentifiers;
use ConfigboxViewHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Catalog\Assignments\ProductListAssignments;
use Rovexo\CbxCore\Catalog\Models\ProductListModel as ConfigboxModelProductList;
use Rovexo\CbxCore\Catalog\Views\ProductListView as ConfigboxViewProductlist;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Storage as KStorage;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Http\Routes as KenedoRouterHelper;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Platform\MenuPages;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_column;
use function array_keys;
use function array_merge;
use function array_slice;
use function array_values;
use function arsort;
use function count;
use function file_exists;
use function http_build_query;
use function is_string;
use function ltrim;
use function max;
use function min;
use function parse_str;
use function parse_url;
use function reset;
use function sprintf;
use function strnatcasecmp;
use function strpos;
use function trim;
use function usort;

/**
 * The product list page: the list's title and description, filter chips, sorting, an optional
 * featured product and the product cards, a page at a time with "Show more".
 *
 * Every list has an address of its own. The tabs above the cards lead to the lists that share products with
 * the store's main list, each with that row (getTabListId()).
 *
 * Sort and how many cards are shown are GET parameters of the page's own URL (PARAM_*), so
 * the same page renders every state: a shared link, a reload, the back button and a visitor without
 * JavaScript all see what the address says. configbox/productlist only fetches the same URL and
 * swaps the results in (assets/javascript/productlist.js).
 *
 * @see views/productlist/tmpl/default.php
 */
#[LegacyName('ConfigboxViewProductlist')]
class ProductListView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'productlist';

	/**
	 * The category (a product list, see $categories) in an address from before every list had its own. The
	 * controller shows that list, or sends the visitor to its address (ConfigboxControllerProductlist).
	 */
	const PARAM_CATEGORY = 'cb_cat';

	/** The order: one of the keys of $sortOptions; the list's own order when absent */
	const PARAM_SORT = 'cb_sort';

	/** How many cards are shown: page size, twice the page size ... ("Show more") */
	const PARAM_SHOW = 'cb_show';

	public $component = 'com_configbox';
	public $controllerName = 'productlist';

	/**
	 * @var int
	 */
	public $listId;

	/**
	 * @var ConfigboxProductListData Product list information
	 */
	public $productList;

	/**
	 * @var ConfigboxProductData[] Every product of the list, in the list's own order (title or manual)
	 */
	public $products;

	/**
	 * @var ConfigboxProductData[] The cards of this request: filtered, sorted and cut to $shownCount -
	 *      without the featured product while it has a place of its own
	 */
	public $shownProducts = array();

	/**
	 * @var ConfigboxProductData|null The product shown large above the cards, null for none
	 */
	public $featuredProduct;

	/**
	 * @var int Products that match the filter (the featured one not counted while it is shown apart)
	 */
	public $matchCount = 0;

	/**
	 * @var int Cards shown
	 */
	public $shownCount = 0;

	/**
	 * @var int Cards shown at first and added by each "Show more" (store setting product_list_page_size)
	 */
	public $pageSize;

	/**
	 * @var array[] The tabs: id, title, url, current, inPlace (whether the page's script may exchange the
	 *      list without loading the page). Empty when there are none to offer.
	 *      A category is another product list the products of the row's list are also in.
	 */
	public $categories = array();

	/**
	 * @var int The list whose products the row of tabs is made of, and where "All" leads: this list, or the
	 *      store's main list on the page of one of its categories
	 * @see getTabListId()
	 */
	public $tabListId = 0;

	/**
	 * @var int The chosen category (this list, in another list's row), 0 for all products
	 */
	public $categoryId = 0;

	/**
	 * @var bool Whether "All" may be opened without loading the page, see $categories
	 */
	public $allCategoriesInPlace = false;

	/**
	 * @var string URL of the "All" chip (the current order kept)
	 */
	public $urlAllCategories = '';

	/**
	 * @var string Where "Show all products" leads when there are no cards: the unfiltered list when a
	 *      category is chosen, else the store's continue-shopping list (setting continue_list_id) when
	 *      that is another list; '' for no link
	 */
	public $urlShowAllProducts = '';

	/**
	 * @var string[] Sort order key => label. '' is the list's own order.
	 */
	public $sortOptions = array();

	/**
	 * @var string The chosen key of $sortOptions
	 */
	public $sort = '';

	/**
	 * @var string Where the sort form sends to (the page without its query)
	 */
	public $sortFormAction = '';

	/**
	 * @var string[] Hidden fields of the sort form: the page's own query parameters. Name => value.
	 */
	public $sortFormFields = array();

	/**
	 * @var string URL of "Show more", '' when every matching product is shown
	 */
	public $urlShowMore = '';

	/**
	 * @var string[] The product's list description as plain text (the card's line under the title), by product id
	 */
	public $teasers = array();

	/**
	 * @var array[] What stands where each product's price would be, by product id
	 * @see ConfigboxStorefrontCatalogHelper::getPriceDisplay()
	 */
	public $prices = array();

	/**
	 * @var float[]\null[] Array with ratings of the listing's products. Key is the product ID.
	 */
	public $productRatingAverages;

	/**
	 * @var int[] Array with ratings of the listing's products. Key is the product ID.
	 */
	public $productRatingCounts;

	/**
	 * @var string[] Array with HTML for the products' rating stars. Key is the product ID.
	 * @see ConfigboxRatingsHelper::getRatingStarHtml()
	 */
	public $productRatingStarHtml;

	/**
	 * @var string[] Array with HTML for the products' review count. Key is the product ID.
	 * @see ConfigboxRatingsHelper::getRatingCountHtml()
	 */
	public $productRatingCountHtml;

	/**
	 * @var boolean $showPricing Whether this customer sees prices at all: the customer group may see them
	 *      and they are not given in a quote (ConfigboxConfiguratorApiHelper::canSeePricing()). Each
	 *      product's own switch comes on top ($prices).
	 */
	public $showPricing;

	/**
	 * @var boolean $showPricesOnRequest Whether the page says "Prices on request" once, above the cards
	 *      (ConfigboxConfiguratorApiHelper::showsPricesOnRequestNote()).
	 */
	public $showPricesOnRequest = false;

	/**
	 * @var string $pageHeading The page's H1: the list's title, or the heading the page (a Joomla menu
	 *      item with "Show Page Heading") names
	 */
	public $pageHeading;

	/**
	 * @var string The browser tab's title as this view sets it: the host's ("Products"), or
	 *      "<Category> - Products" on a category's page. configbox/productlist exchanges it inside
	 *      document.title when the list changes in place (the host may have put its site name around it).
	 */
	public $documentTitle = '';

	/**
	 * @var KStorage $params Object holding Joomla parameters for that page
	 */
	public $params;

	/**
	 * @var string[] URLs to the products' configurator pages (array of strings with product IDs as keys)
	 */
	public $urlsConfiguratorPage;

	/**
	 * @var string[] URLs for the products' add to cart request (array of strings with product IDs as keys)
	 */
	public $urlsAddToCart;

	/**
	 * @var string[] URLs of "Buy" by product id, '' where the product is not bought without configuring
	 * @see ConfigboxStorefrontCatalogHelper::canBuyAsShown()
	 */
	public $urlsBuy;

	/**
	 * @var string[] URLs to the products' detail pages (array of strings with product IDs as keys)
	 */
	public $urlsProductPage;

	/**
	 * @var string[] URLs to the products' review pages (array of strings with product IDs as keys)
	 */
	public $urlsReviewsPage;

	/**
	 * @var string[] URLs of each product's picture and title: the detail page where there is one, else
	 *      the configurator. A product with neither has nothing to open (hasProductLink()) and carries its
	 *      Buy address here, for template overrides that still link it.
	 */
	public $urlsProductLink;

	/**
	 * @var bool
	 */
	public $canQuickEdit;

	/**
	 * @var bool Indicates if GA Enhanced Ecommerce Tracking should be used
	 */
	public $useGaEnhancedTracking;

	/**
	 * @return ConfigboxModelProductlist
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProductlist');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/productlist.css';

		return $urls;

	}

	function getTrackingData() {

		if (empty($this->productList)) {
			return array();
		}

		// What is on the page, not what "Show more" would bring
		$shown = array_merge($this->featuredProduct ? array($this->featuredProduct) : array(), $this->shownProducts);

		$items = array();
		foreach ($shown as $product) {
			$item = ConfigboxTrackingIdentifiers::getItem((int) $product->id, 1, ConfigboxTracking::getShownPrice($product->id), (int) $this->productList->id);
			if ($item) {
				$item['index'] = count($items);
				$items[(int) $product->id] = $item;
			}
		}
		if (!$items) {
			return array();
		}

		$first = reset($items);
		$params = array(
			'item_list_id'   => $first['item_list_id'],
			'item_list_name' => $first['item_list_name'],
			'currency'       => ConfigboxTracking::getCurrencyCode(),
			// Google Analytics takes 200 items per event
			'items'          => array_slice(array_values($items), 0, 200),
		);

		return array('events' => array(array('name' => 'view_item_list', 'params' => $params)), 'products' => $items);
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/productlist::initListPage';

		// The per-product Buy buttons are POST forms to the cart task; the cart module sends them through
		// the envelope endpoint and navigates on the response - see configbox/cart::initLinkTasks.
		$calls[] = 'configbox/cart::initLinkTasks';

		return $calls;
	}

	function display() {

		$this->prepareTemplateVars();
		if (empty($this->productList)) {
			KenedoPlatform::p()->setResponseStatus(410);
			parent::renderView('notfound');
			return;
		}

		$this->prepareHostPage();

		// In listing settings you can pick a template, use 'default' in case nothing is selected.
		$template = (!empty($this->productList->layoutname)) ? $this->productList->layoutname : 'default';

		$this->renderView($template);
	}

	function prepareTemplateVars() {

		$this->canQuickEdit = ConfigboxPermissionHelper::canQuickEdit();

		// Get the requested product list id
		if (!$this->listId) {
			return;
		}

		// Get listing data
		$this->productList = $this->getDefaultModel()->getProductList($this->listId);

		// Stop if the listing isn't there - one that is switched off is not there for a visitor either
		if (empty($this->productList) || empty($this->productList->published)) {
			$this->productList = null;
			return;
		}

		// For templates of older versions; the tracking data is on the wrapper now, see getTrackingData()
		$this->useGaEnhancedTracking = false;

		$this->showPricing = ConfigboxConfiguratorApiHelper::canSeePricing();
		$this->showPricesOnRequest = ConfigboxConfiguratorApiHelper::showsPricesOnRequestNote();

		// Get the layout name of the listing
		$this->template = (!empty($this->productList->layoutname)) ? $this->productList->layoutname : 'default';

		// Params is stuff like show headings etc.
		$this->params = KenedoPlatform::p()->getAppParameters();
		// Always an H1 (as on the configurator page): the list's title, unless the page names a heading
		// of its own. Joomla's "Show Page Heading" is off by default, so it cannot decide whether there
		// is one - the page would have none.
		// The page may also be another list's menu item (/products/workshop): that heading is not this one's.
		$ownHeading = $this->isOwnHostPage() && $this->params->get('show_page_heading', 0) ? trim((string) $this->params->get('page_heading', '')) : '';
		$this->pageHeading = ($ownHeading !== '') ? $ownHeading : (string) $this->productList->title;

		// Get the products of that listing
		$this->products = $this->getDefaultModel()->getProductsForList($this->listId);

		$productRatingInfos = KenedoModel::getModel('ConfigboxModelReviews')->getRatingInfoList($this->listId);

		foreach ($productRatingInfos as $productId=>$info) {
			$this->productRatingAverages[$productId] = $info['average'];
			$this->productRatingCounts[$productId] = $info['count'];
			$this->productRatingStarHtml[$productId] = ConfigboxRatingsHelper::getRatingStarHtml($info['average']);
			$this->productRatingCountHtml[$productId] = ConfigboxRatingsHelper::getRatingCountHtml($productId, $info['count']);
		}

		if ($this->productList->product_sorting == 0) {
			usort($this->products, array('ConfigboxModelProductlist', 'sortProductsByTitle'));
		}

		$this->prepareBrowsing();
		$this->prepareDocumentTitle();

	}

	/**
	 * What one card needs: its teaser, its price and its addresses. Only for the cards this request shows (and the
	 * featured product) - not for every product of the list. A card's price runs the configurator once per product
	 * (getPriceDisplay(): the starting configuration), and a list of a thousand priced every one on every request:
	 * once the products no longer fitted the PHP cache, a page took seconds (G05 of the journeys). Sorting by price is
	 * the one case that needs every price, and asks for them itself (sortByPrice()).
	 *
	 * Fills $teasers, $prices, $urlsProductPage, $urlsConfiguratorPage, $urlsReviewsPage, $urlsAddToCart, $urlsBuy and
	 * $urlsProductLink under the product's id. A store's template that shows more than $shownProducts and
	 * $featuredProduct calls this for the others.
	 *
	 * @param ConfigboxProductData $product
	 * @return void
	 */
	protected function prepareCard($product) {

		if (isset($this->urlsProductLink[$product->id])) {
			return;
		}


		// Process description with content plugins
		$product->description = trim(KenedoPlatform::p()->processContentModifiers($product->description));
		ConfigboxViewHelper::processRelativeUrls($product->description);

		$this->teasers[$product->id] = ConfigboxStorefrontCatalogHelper::plainText($product->description);
		$this->prices[$product->id] = ConfigboxStorefrontCatalogHelper::getPriceDisplay($product);

		$this->urlsProductPage[$product->id] = '';

		if ($product->product_details_page_type == 'configbox_page') {
			$this->urlsProductPage[$product->id] = KLink::getRoute('index.php?option=com_configbox&view=product&prod_id='.$product->id, false);
		}
		elseif ($product->product_details_page_type == 'cms_page') {
			$url = (string) $product->product_details_url;
			if ($url === '') {
				KLog::log('Product ID '.$product->id.' has detail page type cms_page, but no URL set. Linking to its configurator instead.', 'warning');
			}
			else {
				$this->urlsProductPage[$product->id] = (strpos($url, 'http') === 0) ? $url : KenedoPlatform::p()->getUrlBase().'/'.ltrim($url, '/');
			}
		}

		// Set URLs
		$this->urlsConfiguratorPage[$product->id] = KenedoPlatform::p()->getConfiguratorPageUrl((int) $product->id, (int) $product->firstPageId);
		$this->urlsReviewsPage[$product->id] = $product->showReviews ? ConfigboxRatingsHelper::getReviewsUrl($product->id) : '';
		$this->urlsAddToCart[$product->id] = KLink::getRoute('index.php?option=com_configbox&controller=cart&task=addProductToCart&prod_id='.$product->id, false);
		$this->urlsBuy[$product->id] = ConfigboxStorefrontCatalogHelper::canBuyAsShown($product) ? $this->urlsAddToCart[$product->id] : '';

		if ($this->urlsProductPage[$product->id] !== '') {
			$this->urlsProductLink[$product->id] = $this->urlsProductPage[$product->id];
		}
		elseif ($product->isConfigurable) {
			$this->urlsProductLink[$product->id] = $this->urlsConfiguratorPage[$product->id];
		}
		else {
			$this->urlsProductLink[$product->id] = $this->urlsAddToCart[$product->id];
		}

	}

	/**
	 * Whether a product's picture and title lead somewhere. Not for a product without a detail page and
	 * without a configurator: what it has is its Buy button.
	 *
	 * @param object $product
	 * @return bool
	 */
	protected function hasProductLink($product) {
		return ($this->urlsProductPage[$product->id] !== '' || $product->isConfigurable);
	}

	/**
	 * The list the host's page is for. With pages in the menu (Joomla) a list without an item of its own is shown under the
	 * main list's one, and the page's title, heading and breadcrumb are that list's.
	 *
	 * @return int 0 when the page is no list's (/component/configbox/workshop)
	 */
	protected function getHostPageListId() {

		if (!Cbx::container()->has(MenuPages::class)) {
			return (int) $this->listId;
		}

		$item = KenedoRouterHelper::getJoomlaMenuItemData(KenedoPlatform::p()->getActiveMenuItemId());

		return ($item && ($item->query['view'] ?? '') === 'productlist') ? (int) ($item->query['list_id'] ?? 0) : 0;

	}

	/**
	 * @return bool Whether the host's page is this list's own
	 */
	protected function isOwnHostPage() {
		return ($this->getHostPageListId() === (int) $this->listId);
	}

	/**
	 * What the list says to the host's page around it: the last entry of the breadcrumb and the one address
	 * search engines should know.
	 */
	protected function prepareHostPage() {

		if (!$this->isOwnHostPage()) {
			KenedoPlatform::p()->addToHostBreadcrumb((string) $this->productList->title);
		}

		KenedoPlatform::p()->setCanonicalUrl(ConfigboxStorefrontCatalogHelper::absoluteUrl(ConfigboxStorefrontCatalogHelper::getProductListUrl($this->listId, false)));

	}

	/**
	 * The browser tab of a list with a page of its own keeps the host's title (a menu item's own browser
	 * title included). Under another list's page the list comes first: "Workshop - Products".
	 */
	protected function prepareDocumentTitle() {

		$hostTitle = trim((string) KenedoPlatform::p()->getDocumentTitle());
		$this->documentTitle = ($hostTitle !== '') ? $hostTitle : (string) $this->productList->title;

		if (!$this->isOwnHostPage()) {
			$title = (string) $this->productList->title;
			$this->documentTitle = ($this->getHostPageListId() && $hostTitle !== '') ? $title.' - '.$hostTitle : $title;
			KenedoPlatform::p()->setDocumentTitle($this->documentTitle);
		}

		$this->setDocumentTitleIfNone($this->documentTitle);

	}

	/**
	 * Tabs, sort order, featured product and the page of cards, from the request.
	 */
	protected function prepareBrowsing() {

		$this->tabListId = $this->getTabListId();
		$this->categories = $this->getCategories();
		$this->categoryId = ($this->tabListId !== (int) $this->listId) ? (int) $this->listId : 0;

		$this->sortOptions = array('' => KText::_('PRODUCTLIST_SORT_RECOMMENDED', 'Recommended'));

		// The store decides which choices there are besides the list's own order (Settings > Storefront pages);
		// with none, the template leaves the sort field out.
		$settings = CbSettings::getInstance();

		// Ordering by a figure the visitor cannot see would still tell them how the prices compare.
		if ($this->showPricing && (string) $settings->get('product_list_sort_price') !== '0') {
			$this->sortOptions['price'] = KText::_('PRODUCTLIST_SORT_PRICE', 'Price, low to high');
		}

		// A list sorted by title already is in this order.
		if ($this->productList->product_sorting != 0 && (string) $settings->get('product_list_sort_name') !== '0') {
			$this->sortOptions['name'] = KText::_('PRODUCTLIST_SORT_NAME', 'Name');
		}

		$requestedSort = (string) KRequest::getKeyword(self::PARAM_SORT, '');
		$this->sort = isset($this->sortOptions[$requestedSort]) ? $requestedSort : '';

		$this->featuredProduct = NULL;
		$featuredId = $this->getFeaturedProductId();

		if ($featuredId) {
			foreach ($this->products as $product) {
				if ((int) $product->id === $featuredId) {
					$this->featuredProduct = $product;
				}
			}
		}

		$matches = array();

		foreach ($this->products as $product) {

			if ($this->featuredProduct && $product === $this->featuredProduct) {
				continue;
			}

			$matches[] = $product;
		}

		if ($this->sort === 'price') {
			$matches = $this->sortByPrice($matches);
		}
		elseif ($this->sort === 'name') {
			usort($matches, array('ConfigboxModelProductlist', 'sortProductsByTitle'));
		}

		$this->matchCount = count($matches);

		$this->pageSize = ConfigboxModelProductList::getPageSize();
		$requestedShow = (int) KRequest::getInt(self::PARAM_SHOW, 0);
		$this->shownCount = min($this->matchCount, max($this->pageSize, $requestedShow));
		$this->shownProducts = array_slice($matches, 0, $this->shownCount);

		// The cards of this request, nothing more (prepareCard())
		foreach (array_merge($this->featuredProduct ? array($this->featuredProduct) : array(), $this->shownProducts) as $product) {
			$this->prepareCard($product);
		}

		// "Show more" lands on the first card it added (the page reloads without JavaScript).
		if ($this->shownCount < $this->matchCount) {
			$nextShow = $this->shownCount + $this->pageSize;
			$firstNew = $matches[$this->shownCount];
			$this->urlShowMore = $this->getBrowsingUrl(array(self::PARAM_SHOW => $nextShow)).'#'.$this->getCardId($firstNew);
		}

		foreach ($this->categories as &$category) {
			$category['url'] = $this->getTabUrl($category['id']);
			$category['current'] = ($category['id'] === $this->categoryId);
			$category['inPlace'] = $this->opensInPlace($category['id']);
		}
		unset($category);

		$this->urlAllCategories = $this->getTabUrl($this->tabListId);
		$this->allCategoriesInPlace = $this->opensInPlace($this->tabListId);

		if ($this->categoryId) {
			$this->urlShowAllProducts = $this->urlAllCategories;
		}
		elseif (!$this->products) {
			$continueListId = (int) CbSettings::getInstance()->get('continue_list_id');
			if ($continueListId && $continueListId !== (int) $this->listId) {
				$this->urlShowAllProducts = KLink::getRoute('index.php?option=com_configbox&view=productlist&list_id='.$continueListId);
			}
		}

		$this->prepareSortForm();

	}

	/**
	 * Which list's row of tabs this page shows: its own, or - on the page of a category - the one of the list
	 * it belongs to, so that the row is the same on all of them.
	 *
	 * That is the store's main list if the two share products. A list without a page of its own that shares
	 * none with it belongs to the list in the menu it shares most with. Override this for another rule.
	 *
	 * @return int
	 */
	protected function getTabListId() {

		$listId = (int) $this->listId;
		$mainListId = ConfigboxStorefrontCatalogHelper::getMainListId();
		$sharedCounts = $this->getSharedProductCounts($listId);

		if ($mainListId === $listId || isset($sharedCounts[$mainListId])) {
			return $mainListId;
		}

		if (Cbx::container()->has(MenuPages::class) && !KenedoPlatform::p()->hasProductListPage($listId)) {

			arsort($sharedCounts);

			foreach (array_keys($sharedCounts) as $otherListId) {
				if (KenedoPlatform::p()->hasProductListPage($otherListId)) {
					return $otherListId;
				}
			}
		}

		return $listId;

	}

	/**
	 * @param int $listId
	 * @return int[] The other published lists its products are in: list id => how many of them
	 */
	protected function getSharedProductCounts($listId) {

		$counts = array();

		$productIds = ConfigboxAssignmentsHelper::getListProductIds($listId);
		Cbx::get(ProductListAssignments::class)->loadListIds($productIds);

		foreach ($productIds as $productId) {
			foreach (ConfigboxAssignmentsHelper::getProductListIds($productId) as $otherListId) {
				$otherListId = (int) $otherListId;
				if ($otherListId !== (int) $listId) {
					$counts[$otherListId] = isset($counts[$otherListId]) ? $counts[$otherListId] + 1 : 1;
				}
			}
		}

		return $counts;

	}

	/**
	 * The address a tab leads to: the list's own, in the order chosen here.
	 *
	 * @param int $listId
	 * @return string
	 */
	protected function getTabUrl($listId) {

		$url = ConfigboxStorefrontCatalogHelper::getProductListUrl($listId, false);

		if ($this->sort === '') {
			return $url;
		}

		return $url.(strpos($url, '?') === false ? '?' : '&').http_build_query(array(self::PARAM_SORT => $this->sort));

	}

	/**
	 * Whether the page's script may show another list here without loading the page. Only where the rest of
	 * the page stays right: the same menu item of the host (its modules, its template) and the same list
	 * template. What names the list outside of it is exchanged as well (getHostPartSelectors()).
	 *
	 * @param int $listId
	 * @return bool
	 */
	protected function opensInPlace($listId) {

		if (!Cbx::container()->has(MenuPages::class)) {
			return false;
		}

		$itemId = (int) KenedoRouterHelper::getItemIdByLink('index.php?option=com_configbox&view=productlist&list_id='.(int) $listId)
			?: (int) KenedoRouterHelper::getMainListMenuItemId();

		$list = $this->getDefaultModel()->getProductList($listId);

		return $itemId === (int) KenedoPlatform::p()->getActiveMenuItemId()
			&& $list && ($list->layoutname ?: 'default') === ($this->productList->layoutname ?: 'default');

	}

	/**
	 * The parts of the website around the list that name it: the script exchanges them when it shows another
	 * list without loading the page. Joomla's breadcrumbs and language switcher; a store whose template has
	 * others adds them here.
	 *
	 * @return string[] CSS selectors
	 */
	function getHostPartSelectors() {
		return array('.mod-breadcrumbs', '.mod-languages');
	}

	/**
	 * The tabs: every other published product list that holds products of the row's list. A product
	 * list is the category - the products a store groups under one name - until the list gets a
	 * setting that picks them.
	 *
	 * In the order the store chose (Settings > Storefront pages, "Order of the category chips"): by title, or as
	 * the product lists are ordered (the lists' ordering, then their title).
	 *
	 * @return array[] id, title, ordering
	 */
	protected function getCategories() {

		$categories = array();
		$model = KenedoModel::getModel('ConfigboxModelLists');

		foreach (array_keys($this->getSharedProductCounts($this->tabListId)) as $listId) {
			$record = $model->getRecord($listId);
			if ($record && !empty($record->published) && trim((string) $record->title) !== '') {
				$categories[] = array('id' => $listId, 'title' => (string) $record->title, 'ordering' => (int) ($record->ordering ?? 0), 'url' => '', 'current' => false, 'inPlace' => false);
			}
		}

		$byOrdering = ((string) CbSettings::getInstance()->get('product_list_chip_order') === 'ordering');

		usort($categories, function($a, $b) use ($byOrdering) {
			if ($byOrdering && $a['ordering'] !== $b['ordering']) {
				return ($a['ordering'] < $b['ordering']) ? -1 : 1;
			}
			return strnatcasecmp($a['title'], $b['title']);
		});

		return $categories;

	}

	/**
	 * @return int The product shown large above the cards - the list's featured product; 0 for none
	 */
	protected function getFeaturedProductId() {
		return isset($this->productList->featured_product_id) ? (int) $this->productList->featured_product_id : 0;
	}

	/**
	 * Cheapest first. A product without a figure for this visitor - its price hidden by its own switch,
	 * a custom price text, "Price on request" - comes after every priced one, in the list's order.
	 *
	 * @param ConfigboxProductData[] $products
	 * @return ConfigboxProductData[]
	 */
	protected function sortByPrice($products) {

		$keyed = array();

		foreach (array_values($products) as $position => $product) {
			// Only the price: the rest of a card is prepared for the cards shown
			if (!isset($this->prices[$product->id])) {
				$this->prices[$product->id] = ConfigboxStorefrontCatalogHelper::getPriceDisplay($product);
			}
			$amount = $this->prices[$product->id]['amount'];
			$keyed[] = array($amount === null ? 1 : 0, $amount === null ? 0 : $amount, $position, $product);
		}

		usort($keyed, function($a, $b) {
			return ($a[0] <=> $b[0]) ?: (($a[1] <=> $b[1]) ?: ($a[2] <=> $b[2]));
		});

		return array_column($keyed, 3);

	}

	/**
	 * The fields of the sort form: whatever the page's own query carries (a non-SEF page's option,
	 * view and list_id, a WordPress page id); the select itself is in the template.
	 */
	protected function prepareSortForm() {

		$query = $this->getOwnQuery();

		$this->sortFormFields = array();

		foreach ($query as $name => $value) {
			if (is_string($value)) {
				$this->sortFormFields[(string) $name] = $value;
			}
		}

		$this->sortFormAction = (string) parse_url((string) KRequest::getServer('REQUEST_URI', '/'), PHP_URL_PATH);

	}

	/**
	 * The query of this request without the browsing parameters and the output mode the page's script
	 * asks for.
	 *
	 * @return array
	 */
	protected function getOwnQuery() {

		$query = array();
		parse_str((string) parse_url((string) KRequest::getServer('REQUEST_URI', '/'), PHP_URL_QUERY), $query);

		unset($query[self::PARAM_CATEGORY], $query[self::PARAM_SORT], $query[self::PARAM_SHOW], $query['output_mode']);

		return $query;

	}

	/**
	 * This page's URL with the current order, changed by $changes (a value of 0 or '' takes
	 * the parameter out). Relative to the host; the page's own query parameters are kept.
	 *
	 * @param array $changes PARAM_* => value
	 * @return string
	 */
	function getBrowsingUrl(array $changes) {

		$state = array(
			self::PARAM_SORT => $this->sort,
			self::PARAM_SHOW => 0,
		);

		$state = array_merge($state, $changes);

		$query = $this->getOwnQuery();

		foreach ($state as $name => $value) {
			if ($value !== 0 && $value !== '' && $value !== null) {
				$query[$name] = $value;
			}
		}

		$path = (string) parse_url((string) KRequest::getServer('REQUEST_URI', '/'), PHP_URL_PATH);

		return $path.($query ? '?'.http_build_query($query) : '');

	}

	/**
	 * @param object $product
	 * @return string The id of the product's card (what "Show more" jumps to)
	 */
	function getCardId($product) {
		return 'cb-product-'.(int) $product->id;
	}

	/**
	 * "Showing 12 of 18 products"
	 * @return string
	 */
	function getCountText() {
		return sprintf(KText::_('PRODUCTLIST_SHOWING_X_OF_Y', 'Showing %s of %s products'), $this->shownCount, $this->matchCount);
	}

	/**
	 * Looks into the listing's specified template name and uses it (or overrides of it)
	 * @param NULL|string $template IGNORED!
	 */
	function renderView($template = NULL) {

		// Load assets (we got to since we override the base method)
		if (KenedoPlatform::p()->getDocumentType() == 'html') {
			$this->addAssets();
		}

		if (empty($template)) {
			$template = 'default';
		}

		// List the template paths sorted by how specific they are
		$templates['templateOverride'] = KenedoPlatform::p()->getTemplateOverridePath('com_configbox', 'productlist', $template);
		$templates['customTemplate'] = KenedoPlatform::p()->getDirCustomization().'/templates/productlist/'.$template.'.php';
		$templates['defaultTemplate'] = KenedoPlatform::p()->getComponentDir('com_configbox').'/views/productlist/tmpl/'.$template.'.php';

		// Try which template to use
		foreach ($templates as $template) {
			if (file_exists($template)) {
				require($template);
				break;
			}
		}

	}

	/**
	 * @param int $listId
	 * @return $this
	 */
	function setListId($listId) {
		$this->listId = $listId;
		return $this;
	}

	/**
	 * Adds the list's id to the view's attributes: a page's address is made of words and names no number, so
	 * scripts, styles and tests that need to know the list read it here (data-list-id).
	 * @return string
	 */
	function getViewAttributes() {
		return parent::getViewAttributes().' data-list-id="'.intval($this->listId).'"';
	}
}
