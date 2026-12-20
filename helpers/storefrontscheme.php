<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The colour scheme of the storefront design (store setting `storefront_color_scheme`).
 *
 * The scheme is a CSS class on the view's wrapper, printed by the server, so the page is painted in its
 * colours from the first moment. KenedoView::getViewCssClasses() asks here for every view that loads
 * storefront.css - no view decides for itself. assets/css/storefront.css turns the class into
 * `color-scheme`, which every token follows. Dialogs, which sit at the end of <body> outside the view, get
 * the class from configbox/colorScheme.
 *
 *   host    no class: the website's data-bs-theme, light where it sets none
 *   light   cb-scheme-light: light, whatever the website sets
 *   dark    cb-scheme-dark: dark, whatever the website sets
 *   device  cb-scheme-auto: the visitor's system setting, unless the website sets data-bs-theme
 */
class ConfigboxStorefrontSchemeHelper {

	const HOST = 'host';
	const LIGHT = 'light';
	const DARK = 'dark';
	const DEVICE = 'device';

	/** @var string[] Scheme => class on the view's wrapper */
	protected static $cssClasses = array(
		self::LIGHT => 'cb-scheme-light',
		self::DARK => 'cb-scheme-dark',
		self::DEVICE => 'cb-scheme-auto',
	);

	/**
	 * @return string The class a storefront view's wrapper carries, '' to follow the website
	 */
	public static function getCssClass() {
		$scheme = (string) CbSettings::getInstance()->get('storefront_color_scheme');
		return self::$cssClasses[$scheme] ?? '';
	}

	/**
	 * @param string[] $stylesheetUrls The view's stylesheets (KenedoView::getStyleSheetUrls())
	 * @return bool Whether a view with those stylesheets is drawn in the storefront design
	 */
	public static function isStorefrontDesign(array $stylesheetUrls) {
		foreach ($stylesheetUrls as $url) {
			if (strpos((string) $url, '/css/storefront.css') !== false) {
				return true;
			}
		}
		return false;
	}

}
