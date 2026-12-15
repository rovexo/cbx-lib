<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxViewCommerce2Unavailable — what the customer area and the partner area say when the store
 * does not offer them: Commerce is switched off (Settings → Commerce, mode "off"), or - for the partner
 * area - the store does not work with sales partners.
 *
 * These pages used to send the visitor to the cart without a word, which read as a broken link (and,
 * from a menu item called "Partner area", as a bug). Now the address stays, and the page says why
 * there is nothing here and where to go instead.
 *
 * Who is signed in does not matter here: an area the store does not offer is not there for anybody.
 *
 * Shown by the area controllers' display() (ConfigboxControllerCommerce2customer, ...partner, their
 * request pages and ...company) through show().
 */
class ConfigboxViewCommerce2Unavailable extends KenedoView {

	const AREA_CUSTOMER = 'customer';
	const AREA_PARTNER = 'partner';

	const REASON_COMMERCE_OFF = 'commerce_off';
	const REASON_PARTNERS_OFF = 'partners_off';
	/** The store sells through sales partners only - no company accounts for direct customers. */
	const REASON_CUSTOMERS_OFF = 'customers_off';

	public $component = 'com_configbox';
	public $controllerName = '';

	/** @var string customer | partner - which area was asked for */
	public $area = self::AREA_CUSTOMER;

	/** @var string commerce_off | partners_off - why it is not there */
	public $reason = self::REASON_COMMERCE_OFF;

	/** @var string What the page says */
	public $message = '';

	/** @var string Where to go instead: the store's product list, else its home page */
	public $urlContinue = '';

	/** @var string The button's label */
	public $labelContinue = '';

	/**
	 * Shows the page for the area asked for, with the reason the store's settings give.
	 *
	 * @param string      $area   self::AREA_CUSTOMER or self::AREA_PARTNER
	 * @param string|null $reason self::REASON_CUSTOMERS_OFF for the company account request page while
	 *                            the store sells to no direct customers; null: the settings decide
	 * @return void
	 */
	public static function show($area, $reason = null) {
		/** @var ConfigboxViewCommerce2Unavailable $view */
		$view = KenedoView::getView('ConfigboxViewCommerce2Unavailable');
		$view->area = ($area === self::AREA_PARTNER) ? self::AREA_PARTNER : self::AREA_CUSTOMER;
		$view->forcedReason = ($reason === self::REASON_CUSTOMERS_OFF) ? $reason : null;
		$view->display();
	}

	/** @var string|null A reason the caller names (see show()) */
	public $forcedReason = null;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return ($this->area === self::AREA_PARTNER)
			? KText::_('COMMERCE2_PARTNER_AREA_TITLE', 'Partner area')
			: KText::_('COMMERCE2_CUSTOMER_AREA_TITLE', 'Customer area');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/commerce2-partner.css';
		return $urls;
	}

	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		// The areas' cards and headings (commerce2-partner.css is scoped to .commerce2-partner-view).
		$classes[] = 'commerce2-partner-view';
		$classes[] = 'commerce2-unavailable-view';
		$classes[] = 'commerce2-unavailable-'.$this->area;
		$classes[] = 'commerce2-unavailable-reason-'.$this->reason;
		return $classes;
	}

	function prepareTemplateVars() {

		$this->reason = (ConfigboxCommerce2Settings::isEnabled() == false) ? self::REASON_COMMERCE_OFF : ($this->forcedReason ?: self::REASON_PARTNERS_OFF);

		if ($this->reason === self::REASON_CUSTOMERS_OFF) {
			$this->message = KText::_('COMMERCE2_UNAVAILABLE_NO_COMPANY_ACCOUNTS', 'This store does not set up company accounts. You can still configure our products and order them through the cart.');
		}
		elseif ($this->reason === self::REASON_PARTNERS_OFF) {
			$this->message = KText::_('COMMERCE2_UNAVAILABLE_NO_PARTNERS', 'This store does not work with sales partners, so there is no partner area. You can still configure our products and order them through the cart.');
		}
		else {
			$this->message = KText::_('COMMERCE2_UNAVAILABLE_AREA', 'This area is not available in this store. You can still configure our products and order them through the cart.');
		}

		$this->urlContinue = ConfigboxCommerce2CustomerArea::getProductListUrl();

		if ($this->urlContinue !== '') {
			$this->labelContinue = KText::_('COMMERCE2_UNAVAILABLE_TO_PRODUCTS', 'See our products');
		}
		else {
			$homeUrl = method_exists(KenedoPlatform::p(), 'getStorefrontHomeUrl') ? (string) KenedoPlatform::p()->getStorefrontHomeUrl() : '';
			$this->urlContinue = ($homeUrl !== '') ? $homeUrl : KenedoPlatform::p()->getUrlBase().'/';
			$this->labelContinue = KText::_('COMMERCE2_UNAVAILABLE_TO_HOME', 'Go to the home page');
		}

		$this->addViewCssClasses();
	}

}
