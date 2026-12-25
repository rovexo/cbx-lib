<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxTrackingDestinationRegistry - the systems the store's server can report events to
 * (ConfigboxTrackingDestination), from two folders, once per request:
 *
 *   classes/tracking_destinations/<key>.php                    ConfigboxTrackingDestination<Key>   the component
 *   <getDirCustomization()>/tracking_destinations/<key>.php    CustomTrackingDestination<Key>      a store
 *
 * The file name is the key (lowercase letters, digits, underscores, starting with a letter; `server_gtm` ->
 * ...ServerGtm). A store's file with a key the component ships is skipped with a log line, as is a file that does not
 * define its class.
 *
 * Event: onConfigboxTrackingDestinations(&$destinations)   key => object, after both folders were read
 */
class ConfigboxTrackingDestinationRegistry {

	/** @var ConfigboxTrackingDestination[]|null */
	protected static $destinations = null;

	/** @return ConfigboxTrackingDestination[] key => destination */
	public static function getDestinations() {

		if (self::$destinations !== null) {
			return self::$destinations;
		}

		$destinations = array();
		$dirs = array(
			'ConfigboxTrackingDestination' => KenedoPlatform::p()->getComponentDir('com_configbox').'/classes/tracking_destinations',
			'CustomTrackingDestination'    => KenedoPlatform::p()->getDirCustomization().'/tracking_destinations',
		);

		foreach ($dirs as $classPrefix => $dir) {
			foreach (is_dir($dir) ? (glob($dir.'/*.php') ?: array()) : array() as $file) {

				$key = basename($file, '.php');
				if (!preg_match('/^[a-z][a-z0-9_]*$/', $key) || isset($destinations[$key])) {
					KLog::log('Tracking destination file '.$file.' is skipped: its name is no valid key, or the component ships one with it.', 'warning');
					continue;
				}

				$className = $classPrefix.str_replace('_', '', ucwords($key, '_'));
				if (!class_exists($className, false)) {
					require_once($file);
				}
				if (!class_exists($className, false) || !is_subclass_of($className, 'ConfigboxTrackingDestination')) {
					KLog::log('Tracking destination file '.$file.' does not define '.$className.' extending ConfigboxTrackingDestination.', 'warning');
					continue;
				}
				$destinations[$key] = new $className();
			}
		}

		KenedoObserver::triggerEvent('onConfigboxTrackingDestinations', array(&$destinations));

		return self::$destinations = $destinations;
	}

	/** @return ConfigboxTrackingDestination|null The one the store chose */
	public static function getCurrent() {
		$destinations = self::getDestinations();
		$key = (string) CbSettings::getInstance()->get('tracking_destination', 'ga4');
		return isset($destinations[$key]) ? $destinations[$key] : null;
	}

	/** @return string[] key => title, for the settings */
	public static function getChoices() {
		return array_map(function($destination) { return $destination->getTitle(); }, self::getDestinations());
	}

	/** Forgets what was read (tests) */
	public static function forget() {
		self::$destinations = null;
	}

}
