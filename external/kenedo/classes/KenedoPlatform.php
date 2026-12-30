<?php
class KenedoPlatform {
	
	static protected $platformName;
	static protected $platform;
	/** @var bool Whether setPlatform() gave the platform, and not its folder */
	static protected $isHandedIn = false;
	
	static public function getName() {
		if (!self::$platformName) {
			self::$platformName = self::determineName();
		}
		
		return self::$platformName;
		
	}

	static function &get($method, $p1 = NULL, $p2 = NULL, $p3 = NULL) {
		
		if (empty(self::$platform)) {
			self::setPlatformObject();
		}
		
		$return = self::$platform->{'get'.ucfirst($method)}($p1, $p2, $p3);
		
		return $return;
	}

	/**
	 * @return InterfaceKenedoPlatform
	 */
	static function &p() {
		
		if (empty(self::$platform)) {
			self::setPlatformObject();
		}
		
		return self::$platform;

	}

	/**
	 * Hands in the platform object, for a host that brings its own: a host that is none of Joomla, WordPress,
	 * Magento and standalone, or a test. Call it before anything asks for the platform (before initKenedo()):
	 * what was read from another platform before is not read again. Without this call the platform is found
	 * by what the host has loaded (determineName()).
	 *
	 * @param InterfaceKenedoPlatform $platform
	 * @param string $name What getName() answers: one word in lower case (laravel)
	 */
	static public function setPlatform(InterfaceKenedoPlatform $platform, string $name) {

		$name = strtolower(trim($name));

		if ($name === '') {
			throw new InvalidArgumentException('A platform needs a name.');
		}

		self::$platform = $platform;
		self::$platformName = $name;
		self::$isHandedIn = true;

	}

	/**
	 * @return bool Whether setPlatform() gave the platform. False: its folder in external/kenedo/platforms does
	 */
	static public function isHandedIn(): bool {
		return self::$isHandedIn;
	}

	/**
	 * Resolves host-adaptation stylesheet names to full URLs (see assets/css/hosts/). Shared by the
	 * platforms' getHostStyleSheetUrls() implementations: each platform passes the base names that
	 * apply to the current request (e.g. 'joomla-admin', 'joomla-admin-atum'); names whose .css file
	 * does not exist get skipped, so theme-specific files are optional by design.
	 * @param string[] $baseNames Stylesheet base names (no path, no .css suffix)
	 * @return string[] Full URLs of the existing host stylesheets, in the given order
	 */
	static public function buildHostStyleSheetUrls($baseNames) {

		$urls = array();

		foreach ($baseNames as $baseName) {
			if (is_file(self::p()->getDirAssets().'/css/hosts/'.$baseName.'.css')) {
				$urls[] = self::p()->getUrlAssets().'/css/hosts/'.$baseName.'.css';
			}
		}

		return $urls;

	}

	/**
	 * @return KenedoDatabase
	 */
	static function &getDb() {

		$db = self::p()->getDb();
		
		return $db;

	}
	
	static protected function setPlatformObject() {
		
		$name = self::determineName();
		if (!$name) {
			die('Cannot determine platform.');
		}
		self::$platformName = strtolower($name);
			
		$path = __DIR__.'/../platforms/'. self::$platformName .'/general.php';
		$className = 'KenedoPlatform'.ucfirst( self::$platformName );
		
		require_once ($path);
		self::$platform = new $className;
		
		$interfaces = class_implements(self::$platform);
		if (!isset($interfaces['InterfaceKenedoPlatform'])) {
			die($className .' does not implement KenedoPlatform interface');
		}
			
		return true;
	}
	
	static protected function determineName() {
		
		if (class_exists('JConfig')) {
			return 'joomla';
		}
		elseif (class_exists('\Magento\Framework\App\Bootstrap')) {
			return 'magento2';
		}
		elseif (defined('ABSPATH') && function_exists('add_action')) {
			return 'wordpress';
		}
		else {
			return 'standalone';
		}

	}

	/**
	 * Whether a stylesheet URL is the store's custom.css (or its .min.css, with or without a query string).
	 *
	 * @param string $url
	 * @return bool
	 */
	static function isCustomCssUrl($url) {
		$base = self::p()->getUrlCustomizationAssets().'/css/custom.';
		return strpos((string) $url, $base) === 0;
	}

	/**
	 * THE STORE'S custom.css COMES LAST, ALSO WHEN A SECOND VIEW ADDS ITS STYLESHEETS LATER. Every view hands its
	 * list to the platform with custom.css at its end (KenedoView::getOptimizedStylesheetUrls()), but the platform
	 * takes each URL once: a view rendered after the first one (the chat advisor's corner, the login form, a
	 * question type) put its stylesheet after custom.css, and core's rule won over the store's. The platforms call
	 * this after adding a stylesheet and move custom.css to the end of their own list.
	 *
	 * @param string[] $urls In the order they were added, keyed as the platform keeps them
	 * @return string[] The same entries with the same keys, custom.css at the end
	 */
	static function getUrlsWithCustomCssLast(array $urls) {
		$custom = array();
		$others = array();
		foreach ($urls as $key => $url) {
			if (self::isCustomCssUrl($url)) {
				$custom[$key] = $url;
			}
			else {
				$others[$key] = $url;
			}
		}
		// Keys stay as they were (a list's numbers, or URLs as keys), only the order changes
		return $others + $custom;
	}

}