<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The geolocation providers (ConfigboxGeolocationProvider), from two folders, once per request:
 *
 *   classes/geolocation_providers/<key>.php                  ConfigboxGeolocationProvider<Key>  the component
 *   <getDirCustomization()>/geolocation_providers/<key>.php  CustomGeolocationProvider<Key>     a store
 *
 * The file name is the key (lowercase letters, digits, underscores, starting with a letter, at most 32 characters:
 * `my_service` -> CustomGeolocationProviderMyService). A key the component ships cannot be taken: such a file is
 * skipped, like one that does not define its class or cannot be loaded; the Settings screen and the log say why.
 *
 * Event: onConfigboxGeolocationProviders (&$providers)   key => ConfigboxGeolocationProvider, after both folders were
 *                                                        read - remove or add providers
 */
class ConfigboxGeolocationProviderRegistry {

	/** @var ConfigboxGeolocationProvider[]|null */
	protected static $providers = null;

	/** @var string[] file name => why it is not offered */
	protected static $skipped = array();

	/**
	 * @return ConfigboxGeolocationProvider[] key => provider, in their order
	 */
	public static function getProviders() {

		if (self::$providers !== null) {
			return self::$providers;
		}

		$providers = array();

		$dirs = array(
			'ConfigboxGeolocationProvider' => KenedoPlatform::p()->getComponentDir('com_configbox').'/classes/geolocation_providers',
			'CustomGeolocationProvider'    => KenedoPlatform::p()->getDirCustomization().'/geolocation_providers',
		);

		foreach ($dirs as $classPrefix => $dir) {

			if (!is_dir($dir)) {
				continue;
			}

			foreach (glob($dir.'/*.php') ?: array() as $file) {

				$key = basename($file, '.php');

				if (!preg_match('/^[a-z][a-z0-9_]{0,31}$/', $key)) {
					self::skip($file, 'its name may only have lowercase letters, digits and underscores, start with a letter and have 32 characters at most.');
					continue;
				}

				if (isset($providers[$key])) {
					self::skip($file, 'CBX has a service with that name already.');
					continue;
				}

				$className = $classPrefix.str_replace('_', '', ucwords($key, '_'));

				// A store's file with a mistake in it must not take the Settings screen and the shop down
				try {

					if (!class_exists($className, false)) {
						require_once($file);
					}

					if (!class_exists($className, false) || !is_subclass_of($className, 'ConfigboxGeolocationProvider')) {
						self::skip($file, 'it does not define the class '.$className.' extending ConfigboxGeolocationProvider.');
						continue;
					}

					$providers[$key] = new $className();
				}
				catch (Throwable $e) {
					self::skip($file, $e->getMessage().' (line '.$e->getLine().')');
				}
			}
		}

		KenedoObserver::triggerEvent('onConfigboxGeolocationProviders', array(&$providers));

		$providers = array_filter($providers, function($provider) { return $provider instanceof ConfigboxGeolocationProvider; });
		uasort($providers, function($a, $b) { return $a->getOrdering() <=> $b->getOrdering(); });

		self::$providers = $providers;

		return self::$providers;
	}

	/**
	 * @param string $file
	 * @param string $reason
	 */
	protected static function skip($file, $reason) {
		self::$skipped[basename($file)] = $reason;
		KLog::log('Geolocation provider file '.$file.' is skipped: '.$reason, 'warning');
	}

	/**
	 * The files that are no choice because something is wrong with them, for the Settings screen.
	 *
	 * @return string[] file name => reason
	 */
	public static function getSkippedFiles() {
		self::getProviders();
		return self::$skipped;
	}

	/**
	 * @param string $key
	 * @return bool
	 */
	public static function hasProvider($key) {
		return self::getProvider($key) !== null;
	}

	/**
	 * @param string $key
	 * @return ConfigboxGeolocationProvider|null
	 */
	public static function getProvider($key) {
		$providers = self::getProviders();
		return isset($providers[(string) $key]) ? $providers[(string) $key] : null;
	}

	/**
	 * @return string[] key => label for the Settings screen
	 */
	public static function getChoices() {
		$choices = array();
		foreach (self::getProviders() as $key => $provider) {
			$choices[$key] = $provider->getLabel();
		}
		return $choices;
	}

	/**
	 * Forgets what was read (tests).
	 */
	public static function forget() {
		self::$providers = null;
		self::$skipped = array();
	}

}
