<?php
defined('CB_VALID_ENTRY') or die();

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
class ConfigboxViewProductmedia extends KenedoView {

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
		$this->galleryId = 'cb-gallery-'.(int) $this->product->id;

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
