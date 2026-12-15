<?php
class KenedoPlatform {
	
	static protected $platformName;
	static protected $platform;
	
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
		elseif (defined('IS_CB_API')) {
			return 'configbox_api';
		}
		elseif (defined('ABSPATH') && function_exists('add_action')) {
			return 'wordpress';
		}
		else {
			return 'standalone';
		}

	}
	
	
}