<?php

namespace Rovexo\CbxCore\Catalog\Views;

use CbSettings;
use ConfigboxBuyingOptions;
use ConfigboxCacheHelper;
use ConfigboxConfiguratorApiHelper;
use ConfigboxFormTokenHelper;
use ConfigboxPrices;
use ConfigboxProductData;
use ConfigboxRatingsHelper;
use ConfigboxStorefrontCatalogHelper;
use ConfigboxTracking;
use ConfigboxTrackingIdentifiers;
use ConfigboxViewHelper;
use InterfaceKenedoPlatform;
use KenedoPlatform;
use Rovexo\CbxCore\Catalog\Models\ProductModel as ConfigboxModelProduct;
use Rovexo\CbxCore\Catalog\Views\ProductDetailPanesView as ConfigboxViewProductdetailpanes;
use Rovexo\CbxCore\Catalog\Views\ProductMediaView as ConfigboxViewProductmedia;
use Rovexo\CbxCore\Catalog\Views\ProductView as ConfigboxViewProduct;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Storage as KStorage;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Store\Views\ReviewsView as ConfigboxViewReviews;

use function count;
use function in_array;
use function is_file;
use function json_encode;
use function preg_match;
use function preg_match_all;
use function preg_replace;
use function preg_replace_callback;
use function sprintf;
use function str_replace;
use function strtolower;
use function trim;

#[LegacyName('ConfigboxViewProduct')]
class ProductView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'product';

	public $component = 'com_configbox';
	public $controllerName = 'product';

	/**
	 * @return ConfigboxModelProduct
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProduct');
	}

	/**
	 * @var KStorage Joomla menu item and merged app parameters
	 */
	public $params;

	/**
	 * @var int
	 */
	public $productId;

	/**
	 * @var ConfigboxProductData
	 */
	public $product;

	/**
	 * @var bool $showProductDetailPanes Tells if product detail panes shall be shown (depends on settings in product form)
	 */
	public $showProductDetailPanes;

	/**
	 * @var string $productDetailPanes Ready-to-use HTML with product detail panes
	 * @see ConfigboxViewProductdetailpanes
	 */
	public $productDetailPanes;

	/**
	 * @var string Ready-to-use HTML of the media slideshow (the product image first, then the media
	 *   gallery items), '' when the product has neither
	 * @see ConfigboxViewProductmedia
	 */
	public $productMedia = '';

	/**
	 * @var string $urlConfiguratorPage The URL to the product's first configurator page, encoded for HTML
	 */
	public $urlConfiguratorPage;

	/**
	 * @var string Depending on if it's a configurable product the URL for the configurator page or the add to cart URL.
	 */
	public $urlAddOrConfigure;


	/**
	 * @var string $urlAddToCart The URL that triggers a placing the product in the cart
	 */
	public $urlAddToCart;

	/**
	 * @var bool Whether "Buy" / "Buy as shown" puts the product in a cart that can only become a quote: the visitor may
	 *      ask for quotes, not order (ConfigboxBuyingOptions::forConfigurator(), as the configurator's buttons). The
	 *      buttons then say "Ask for a quote" / "Ask for a quote as shown".
	 */
	public $buyLeadsToQuote = false;

	/**
	 * @var string URL of "Buy" / "Buy as shown", '' where the product is not bought without configuring
	 * @see ConfigboxStorefrontCatalogHelper::canBuyAsShown()
	 */
	public $urlBuy = '';

	/**
	 * @var bool Whether the long description has a "Buy" button of its own ({linkbuy})
	 */
	protected $descriptionHasBuyButton = false;

	/**
	 * @var array What stands where the price would be
	 * @see ConfigboxStorefrontCatalogHelper::getPriceDisplay()
	 */
	public $price = array();

	/**
	 * @var string The word after the price: "net" or "incl. tax"
	 */
	public $priceNote = '';

	/**
	 * @var string[][] The facts beside the buttons: label, value (plain text)
	 */
	public $facts = array();

	/**
	 * @var string URL of the product list the product is in (the breadcrumb), '' for none
	 */
	public $urlList = '';

	/**
	 * @var string Title of that list
	 */
	public $listTitle = '';

	/**
	 * @var bool Whether the page draws its breadcrumb itself - false where the host keeps the trail
	 *      (Joomla's pathway: the product is added to it instead)
	 * @see InterfaceKenedoPlatform::addToHostBreadcrumb()
	 */
	public $showBreadcrumb = false;

	/**
	 * @var string Where the product's reviews are read: the section at the end of this page
	 */
	public $urlReviews = '';

	/**
	 * @var string Stars, average and number of reviews for under the title, '' where the product shows no reviews
	 * @see ConfigboxRatingsHelper::getRatingLineHtml()
	 */
	public $ratingLine = '';

	/**
	 * @var string The reviews section, '' where the product shows no reviews
	 * @see ConfigboxViewReviews
	 */
	public $reviews = '';

	/**
	 * @var boolean $showPricing Indicates if pricing shall be visible to the customer: the customer group may see prices
	 *      and they are not given in a quote (ConfigboxConfiguratorApiHelper::canSeePricing()).
	 */
	public $showPricing;

	/**
	 * @var boolean $showPricesOnRequest Whether "Prices on request" stands where the price would be
	 *      (ConfigboxConfiguratorApiHelper::showsPricesOnRequestNote()).
	 */
	public $showPricesOnRequest = false;

	/**
	 * @var string JSON-LD Structured Data
	 */
	public $structuredData;

	/**
	 * @var bool Indicates if GA Enhanced Ecommerce Tracking should be used
	 */
	public $useGaEnhancedTracking;

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		// In the head rather than only on the slideshow's own wrapper, so the page is laid out
		// right from the first paint.
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/productmedia.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/product.css';
		// Here rather than only with the section, which comes last: no reviews without their layout
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/reviews.css';
		return $urls;
	}

	function getTrackingData() {

		if (empty($this->product)) {
			return array();
		}

		$price = ConfigboxTracking::getShownPrice($this->product->id);
		$item = ConfigboxTrackingIdentifiers::getItem((int) $this->product->id, 1, $price);
		if (!$item) {
			return array();
		}
		$params = array('currency' => ConfigboxTracking::getCurrencyCode(), 'items' => array($item));
		if ($price !== null) {
			$params['value'] = $item['price'];
		}

		return array('events' => array(array('name' => 'view_item', 'params' => $params)));
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/productmedia::initGalleries';
		// The host's pinned header, for the sticky info column (--cb-host-header-height)
		$calls[] = 'configbox/stickytop::init';

		// Buy is a POST form to the cart task; the cart module sends it through the envelope endpoint
		// and navigates on the response - see configbox/cart::initLinkTasks.
		$calls[] = 'configbox/cart::initLinkTasks';

		return $calls;
	}

	function prepareTemplateVars() {

		if (!$this->productId) {
			return;
		}

		$this->product = $this->getDefaultModel()->getProduct($this->productId);

		if (!$this->product || $this->product->published != '1') {
			// A product switched off is gone like one that never was: renderView() answers 410 with the part "notfound",
			// without the title. Kept, it rendered as an empty product page that answered 200.
			$this->product = null;
			return;
		}

		// For templates of older versions; the tracking data is on the wrapper now, see getTrackingData()
		$this->useGaEnhancedTracking = false;

		// Prepare some variables that aren't practical to set up in the model
		$this->urlAddToCart = KLink::getRoute('index.php?option=com_configbox&controller=cart&task=addProductToCart&prod_id='.$this->product->id, false);

		if ($this->product->showReviews) {
			$reviewsView = KenedoView::getView('ConfigboxViewReviews')->setProductId($this->product->id)->setPartOfProductPage();
			$this->reviews = $reviewsView->getHtml();
			$this->ratingLine = ConfigboxRatingsHelper::getRatingLineHtml($this->product->id, $reviewsView->average, $reviewsView->count);
			$this->urlReviews = ConfigboxRatingsHelper::getReviewsUrl($this->product->id);
		}

		if ($this->product->isConfigurable) {
			$this->urlConfiguratorPage = KenedoPlatform::p()->getConfiguratorPageUrl((int) $this->product->id, (int) $this->product->firstPageId, true);
			$this->urlAddOrConfigure = $this->urlConfiguratorPage;
		} else {
			$this->urlConfiguratorPage = '';
			$this->urlAddOrConfigure = $this->urlAddToCart;
		}

		$this->showPricing = ConfigboxConfiguratorApiHelper::canSeePricing();
		$this->showPricesOnRequest = ConfigboxConfiguratorApiHelper::showsPricesOnRequestNote();

		// Both price gates: the customer's and the product's own switch.
		$this->price = ConfigboxStorefrontCatalogHelper::getPriceDisplay($this->product);
		$this->priceNote = ConfigboxPrices::showNetPrices() ? KText::_('PRODUCT_PAGE_PRICE_NET', 'net') : KText::_('PRODUCT_PAGE_PRICE_INCL_TAX', 'incl. tax');
		$this->urlBuy = ConfigboxStorefrontCatalogHelper::canBuyAsShown($this->product) ? $this->urlAddToCart : '';
		$this->buyLeadsToQuote = $this->urlBuy !== '' && $this->leadsToQuote();
		$this->facts = $this->getFacts();

		$listId = ConfigboxStorefrontCatalogHelper::getBreadcrumbListId((int) $this->product->id);

		if ($listId) {
			$list = KenedoModel::getModel('ConfigboxModelLists')->getRecord($listId);
			if ($list) {
				$this->urlList = KLink::getRoute('index.php?option=com_configbox&view=productlist&list_id='.(int) $list->id, false);
				$this->listTitle = (string) $list->title;
			}
		}

		// The tab names the product, not the list the page was reached through (the host may add its site name).
		KenedoPlatform::p()->setDocumentTitle((string) $this->product->title);

		$hostKeepsTrail = KenedoPlatform::p()->addToHostBreadcrumb((string) $this->product->title);
		$this->showBreadcrumb = (!$hostKeepsTrail && $this->urlList !== '');

		// Replace placeholders with data. In a link's address the HTML filter has encoded the braces on saving.
		$this->product->longdescription = preg_replace('/%7B(linkbuy|linkimage|linkconfigure)%7D/', '{$1}', $this->product->longdescription);
		$this->product->longdescription = $this->getBuyLinksAsButtons($this->product->longdescription);
		$this->product->longdescription = str_replace('{linkbuy}', $this->urlAddToCart, $this->product->longdescription);
		$this->product->longdescription = str_replace('{linkimage}', $this->product->prod_image_href, $this->product->longdescription);
		$this->product->longdescription = str_replace('{linkconfigure}', $this->urlConfiguratorPage, $this->product->longdescription);

		$this->product->longdescription = str_replace('#linkbuy', $this->urlAddToCart, $this->product->longdescription);
		$this->product->longdescription = str_replace('#linkconfigure', $this->urlConfiguratorPage, $this->product->longdescription);

		$showPrice = ConfigboxConfiguratorApiHelper::mayShowPrices($this->product->id);
		$showRecurring = ConfigboxConfiguratorApiHelper::mayShowRecurringPrices($this->product->id);
		$this->product->longdescription = str_replace('{productprice}', $showPrice ? '<span class="product_price">'.cbprice($this->product->price).'</span>' : '', $this->product->longdescription);
		$this->product->longdescription = str_replace('{productpricerecurring}', $showRecurring ? '<span class="product_price_recurring">'.cbprice($this->product->priceRecurring).'</span>' : '', $this->product->longdescription);

		$this->product->description = trim(KenedoPlatform::p()->processContentModifiers($this->product->description));
		$this->product->longdescription = trim(KenedoPlatform::p()->processContentModifiers($this->product->longdescription));

		ConfigboxViewHelper::processRelativeUrls($this->product->description);
		ConfigboxViewHelper::processRelativeUrls($this->product->longdescription);

		if ($this->descriptionHasBuyButton) {
			$this->product->longdescription .= $this->getDescriptionBuyForm();
		}

		// Deal with product detail panes
		$this->showProductDetailPanes = false;

		if ($this->product->product_detail_panes_in_product_pages) {

			$detailPanes = ConfigboxCacheHelper::getProductDetailPanes($this->product->id);

			if (count($detailPanes)) {

				$view = KenedoView::getView('ConfigboxViewProductdetailpanes');
				$view->productId = $this->productId;
				$view->productDetailPanes = $detailPanes;
				$view->parentView = 'productPage';
				// Fall back to 'tabs' - an empty method resolves to no template at all and threw
				// "View template not found", taking the whole product page down with it.
				$this->productDetailPanes = $view->getViewOutput($this->product->product_detail_panes_method ?: 'tabs');
				$this->productDetailPanes =  trim(KenedoPlatform::p()->processContentModifiers($this->productDetailPanes));
				// Deal with faulty relative urls (for when base is set wrong)
				ConfigboxViewHelper::processRelativeUrls($this->productDetailPanes);
				$this->showProductDetailPanes = true;

			}

		}

		// The slideshow: the product image, then the media gallery items.
		$this->productMedia = trim(KenedoView::getView('ConfigboxViewProductmedia')->setProduct($this->product)->getViewOutput());

		$this->params = KenedoPlatform::p()->getAppParameters();

		// Get the layout name of the product
		$this->template = (!empty($this->product->layoutname)) ? $this->product->layoutname : 'default';

		// json-ld output
		if(CbSettings::getInstance()->get('structureddata') == 1
			&& CbSettings::getInstance()->get('structureddata_in') == 'product') {
			$this->structuredData = json_encode($this->getDefaultModel()->getStructuredData($this->product->id, $this->reviews !== ''));
		}

	}

	/**
	 * "Buy" links an author wrote into the long description - `<a href="{linkbuy}">` or `href="#linkbuy"` -
	 * as buttons: buying changes the cart, so it is a POST with the form token. Each button keeps the link's
	 * content and attributes and belongs, by its form attribute, to the one form after the description
	 * (getDescriptionBuyForm()) - a form inside a paragraph would tear the paragraph apart.
	 *
	 * A placeholder anywhere else stays an address.
	 *
	 * @param string $html
	 * @return string
	 */
	protected function getBuyLinksAsButtons($html) {

		$formId = $this->getDescriptionBuyFormId();

		$withButtons = preg_replace_callback('#<a(\s(?:[^>"\']|"[^"]*"|\'[^\']*\')*+)>(.*?)</a\s*>#is', function($link) use ($formId) {

			if (!preg_match('/\shref\s*=\s*(["\']?)\s*(?:\{linkbuy\}|\#linkbuy)\s*\1(?:\s|$)/i', $link[1])) {
				return $link[0];
			}

			$this->descriptionHasBuyButton = true;

			preg_match_all('/([a-z_:][-\w:.]*)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+))?/i', $link[1], $matches, PREG_SET_ORDER);

			$linkOnly = array('href', 'target', 'rel', 'download', 'hreflang', 'ping', 'referrerpolicy', 'type', 'role', 'name', 'form');
			$attributes = '';
			$class = '';

			foreach ($matches as $match) {
				$name = strtolower($match[1]);
				if ($name === 'class') {
					$class = isset($match[2]) ? trim($match[2], '"\' ') : '';
				}
				elseif (!in_array($name, $linkOnly, true)) {
					$attributes .= ' '.$match[0];
				}
			}

			// Without a class of the author's it was a text link, and looks like one.
			$class = 'cb-description-buy '.($class !== '' ? $class : 'cb-description-buy-text');

			return '<button type="submit" form="'.$formId.'" class="'.$class.'"'.$attributes.'>'.$link[2].'</button>';

		}, $html);

		return ($withButtons === null) ? $html : $withButtons;

	}

	/** The form the description's Buy buttons send; nothing of it is seen. */
	protected function getDescriptionBuyForm() {
		return '<form class="cb-buy-form" id="'.$this->getDescriptionBuyFormId().'" method="post" action="'.hsc($this->urlAddToCart).'">'.ConfigboxFormTokenHelper::getHiddenField().'</form>';
	}

	protected function getDescriptionBuyFormId() {
		return 'cb-description-buy-'.(int) $this->product->id;
	}

	/**
	 * The facts beside the buttons - what the product's data already says: its article number and its
	 * dispatch time.
	 *
	 * @return string[][] label, value
	 */
	protected function getFacts() {

		$facts = array();

		if (trim((string) $this->product->sku) !== '') {
			$facts[] = array('label' => KText::_('PRODUCT_FACT_SKU', 'Article number'), 'value' => trim((string) $this->product->sku));
		}

		$days = (int) $this->product->dispatch_time;

		if ($days > 0) {
			$value = ($days === 1) ? KText::_('PRODUCT_FACT_DISPATCH_ONE_DAY', '1 day') : sprintf(KText::_('PRODUCT_FACT_DISPATCH_DAYS', '%s days'), $days);
			$facts[] = array('label' => KText::_('PRODUCT_FACT_DISPATCH', 'Dispatch time'), 'value' => $value);
		}

		return $facts;

	}

	/**
	 * Looks into the listing's specified template name and uses it (or overrides of it)
	 * @param NULL|string $template NULL for the product page (the product's own template), else a part's name
	 */
	function renderView($template = NULL) {

		// A part of the page (metadata, a store's own part of its product template) is looked up like any view's
		// part. This method used to ignore the name and render the whole page again, so a template's
		// $this->renderView('metadata') - and any part a store split off - recursed until PHP gave up.
		if ($template !== NULL && $template !== '') {
			parent::renderView($template);
			return;
		}

		if (KenedoPlatform::p()->getDocumentType() == 'html') {
			$this->addAssets();
		}

		if (empty($this->product)) {
			KenedoPlatform::p()->setResponseStatus(410);
			parent::renderView('notfound');
			return;
		}

		// List the template paths sorted by how specific they are
		$templates['templateOverride'] = KenedoPlatform::p()->getTemplateOverridePath('com_configbox', 'product', $this->template);
		$templates['customTemplate'] = KenedoPlatform::p()->getDirCustomization().'/templates/product/'.$this->template.'.php';
		$templates['defaultTemplate'] = KenedoPlatform::p()->getComponentDir('com_configbox').'/views/product/tmpl/default.php';

		// Try which template to use
		foreach ($templates as $template) {
			if (is_file($template)) {
				require($template);
				break;
			}
		}

	}

	/**
	 * @param int $productId
	 * @return $this
	 */
	function setProductId($productId) {
		$this->productId = $productId;
		return $this;
	}


	/**
	 * Whether this visitor gets the quote and not the cart for this product, as in the configurator.
	 *
	 * @return bool
	 */
	protected function leadsToQuote() {
		$options = ConfigboxBuyingOptions::forConfigurator((int) $this->product->id);
		return $options['cart'] == false && $options['quote'] == true;
	}

	/**
	 * Adds the product's id to the view's attributes: a page's address is made of words and names no number, so
	 * scripts, styles and tests that need to know the product read it here (data-product-id).
	 * @return string
	 */
	function getViewAttributes() {
		return parent::getViewAttributes().' data-product-id="'.intval($this->productId).'"';
	}
}
