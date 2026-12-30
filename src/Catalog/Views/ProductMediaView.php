<?php

namespace Rovexo\CbxCore\Catalog\Views;

use ConfigboxPrivacyLinks;
use ConfigboxProductData;
use ConfigboxProductMediaHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Catalog\Views\ProductMediaView as ConfigboxViewProductmedia;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_filter;
use function count;
use function implode;
use function preg_match;
use function sprintf;

/**
 * The product media slideshow: the product image followed by the product's media gallery items.
 *
 * Rendered by the product page (views/product) in place of the single product image. A template or
 * another platform can render it on its own:
 *
 *     echo KenedoView::getView('ConfigboxViewProductmedia')->setProduct($product)->getViewOutput();
 *
 * The wrapper declares its own stylesheet and AMD init call, so it works wherever it is put.
 *
 * @see ConfigboxProductMediaHelper::getSlides
 * @see assets/javascript/productmedia.js
 * @see assets/css/productmedia.css
 */
#[LegacyName('ConfigboxViewProductmedia')]
class ProductMediaView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'productmedia';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var ConfigboxProductData|object Needs id, title and prod_image_href
	 */
	public $product;

	/**
	 * @var array[] @see ConfigboxProductMediaHelper::getSlides
	 */
	public $slides = array();

	/**
	 * @var string Unique id prefix for the ARIA references of this slideshow
	 */
	public $galleryId = '';

	/**
	 * @var int How many slides are pictures - what the large view (a dialog) shows
	 */
	public $imageCount = 0;

	/**
	 * @var bool Whether there is a picture to show large
	 */
	public $hasImages = false;

	/**
	 * @var string The gallery's classes: cb-gallery, cb-gallery--single with one slide, and
	 * cb-gallery--ratio-<shape> for the product's "Gallery picture shape" other than 4:3 (productmedia.css
	 * sets --cb-gallery-ratio by it; a store can add a shape of its own the same way)
	 */
	public $galleryCssClasses = 'cb-gallery';

	/**
	 * @var string The privacy policy the note under a video's play button links (ConfigboxPrivacyLinks), '' without one
	 */
	public $privacyPolicyUrl = '';

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	/**
	 * @param object $product
	 * @return $this
	 */
	function setProduct($product) {
		$this->product = $product;
		return $this;
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/productmedia.css';
		return $urls;
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/productmedia::initGalleries';
		return $calls;
	}

	/**
	 * Prepares the slides itself, so getViewOutput() is all a caller needs.
	 * @param string|null $template
	 */
	function renderView($template = NULL) {
		$this->prepareTemplateVars();
		parent::renderView($template ?: 'default');
	}

	function prepareTemplateVars() {

		if (empty($this->product)) {
			$this->slides = array();
			return;
		}

		$this->slides = ConfigboxProductMediaHelper::getSlides($this->product);
		$this->privacyPolicyUrl = (string) ConfigboxPrivacyLinks::getPrivacyPolicyUrl();
		$this->galleryId = 'cb-gallery-'.(int) $this->product->id;
		$this->imageCount = count(array_filter($this->slides, function($slide) {
			return $slide['type'] === ConfigboxProductMediaHelper::TYPE_IMAGE;
		}));
		$this->hasImages = ($this->imageCount > 0);

		$classes = array('cb-gallery');
		if (count($this->slides) === 1) {
			$classes[] = 'cb-gallery--single';
		}
		$ratio = (string) ($this->product->gallery_ratio ?? '4-3');
		if ($ratio !== '' && $ratio !== '4-3' && preg_match('/^[0-9]+-[0-9]+$/', $ratio)) {
			$classes[] = 'cb-gallery--ratio-'.$ratio;
		}
		$this->galleryCssClasses = implode(' ', $classes);

	}

	/**
	 * "2 of 5" - the slide's label for screen readers.
	 *
	 * @param int $index Zero-based
	 * @return string
	 */
	function getSlideLabel($index) {
		return sprintf(KText::_('PRODUCT_GALLERY_SLIDE_OF', '%s of %s'), $index + 1, count($this->slides));
	}

}
