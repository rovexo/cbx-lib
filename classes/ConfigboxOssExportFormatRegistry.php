<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxOssExportFormatRegistry - the file formats of the One-Stop Shop return (ConfigboxOssExportFormat), from two
 * folders, once per request:
 *
 *   classes/oss_export_formats/<key>.php                      ConfigboxOssExportFormat<Key>   the component (csv, bzst)
 *   <getDirCustomization()>/oss_export_formats/<key>.php      CustomOssExportFormat<Key>      a store
 *
 * The file name is the key (lowercase letters, digits, underscores, starting with a letter; `fin_online` ->
 * CustomOssExportFormatFinOnline). A store's file with a key the component ships is skipped with a log line - to change
 * a shipped format, extend its class under a key of your own and hide the original with the event. A file that does
 * not define the class, extending ConfigboxOssExportFormat, is logged and skipped.
 *
 * Event: onConfigboxOssExportFormats (&$formats)   key => ConfigboxOssExportFormat, after both folders were read -
 *                                                  remove, reorder or add formats
 */
class ConfigboxOssExportFormatRegistry {

	/** @var ConfigboxOssExportFormat[]|null */
	protected static $formats = null;

	/**
	 * @return ConfigboxOssExportFormat[] key => format, the offered ones, in their order
	 */
	public static function getFormats() {

		if (self::$formats !== null) {
			return self::$formats;
		}

		$formats = array();

		$dirs = array(
			'ConfigboxOssExportFormat' => KenedoPlatform::p()->getComponentDir('com_configbox').'/classes/oss_export_formats',
			'CustomOssExportFormat'    => KenedoPlatform::p()->getDirCustomization().'/oss_export_formats',
		);

		foreach ($dirs as $classPrefix => $dir) {

			if (!is_dir($dir)) {
				continue;
			}

			foreach (glob($dir.'/*.php') ?: array() as $file) {

				$key = basename($file, '.php');

				if (!preg_match('/^[a-z][a-z0-9_]*$/', $key)) {
					KLog::log('OSS export format file '.$file.' is skipped: its name is not a valid key.', 'warning');
					continue;
				}

				if (isset($formats[$key])) {
					KLog::log('OSS export format file '.$file.' is skipped: the component ships a format with that key.', 'warning');
					continue;
				}

				$className = $classPrefix.str_replace('_', '', ucwords($key, '_'));

				if (!class_exists($className, false)) {
					require_once($file);
				}

				if (!class_exists($className, false) || !is_subclass_of($className, 'ConfigboxOssExportFormat')) {
					KLog::log('OSS export format file '.$file.' does not define '.$className.' extending ConfigboxOssExportFormat.', 'warning');
					continue;
				}

				$formats[$key] = new $className();
			}
		}

		KenedoObserver::triggerEvent('onConfigboxOssExportFormats', array(&$formats));

		$formats = array_filter($formats, function($format) { return ($format instanceof ConfigboxOssExportFormat) && $format->isOffered(); });
		uasort($formats, function($a, $b) { return $a->getOrdering() <=> $b->getOrdering(); });

		self::$formats = $formats;

		return self::$formats;
	}

	/**
	 * @param string $key
	 * @return ConfigboxOssExportFormat|null
	 */
	public static function getFormat($key) {
		$formats = self::getFormats();
		return isset($formats[(string) $key]) ? $formats[(string) $key] : null;
	}

	/**
	 * Forgets what was read (tests).
	 */
	public static function forget() {
		self::$formats = null;
	}

}
