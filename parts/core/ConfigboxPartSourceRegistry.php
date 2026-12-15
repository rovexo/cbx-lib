<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The part source adapters this install has: the shipped ones under parts/sources/<key>/ and the
 * customization layer's under <customization>/parts/sources/<key>/. A client's ERP connector lives
 * in the second place and survives updates - the same arrangement as the payment providers.
 *
 * @see ConfigboxPaymentRegistry
 */
class ConfigboxPartSourceRegistry {

	/** @var ConfigboxPartSource[]|null keyed by adapter key */
	protected static $sources = null;

	/**
	 * @return ConfigboxPartSource[] keyed by adapter key
	 */
	public static function getSources() {

		if (self::$sources !== null) {
			return self::$sources;
		}

		self::$sources = array();

		$dirs = array(
			KenedoPlatform::p()->getComponentDir('com_configbox').'/parts/sources',
			KenedoPlatform::p()->getDirCustomization().'/parts/sources',
		);

		foreach ($dirs as $base) {

			if (is_dir($base) == false) {
				continue;
			}

			foreach (scandir($base) as $key) {

				if ($key[0] === '.' || is_file($base.'/'.$key.'/source.php') == false) {
					continue;
				}

				$className = 'ConfigboxPartSource'.ucfirst($key);

				if (class_exists($className) == false) {
					require_once($base.'/'.$key.'/source.php');
				}

				if (class_exists($className)) {
					self::$sources[$key] = new $className();
				}
				else {
					KLog::log('Parts: source dir "'.$key.'" has no class '.$className, 'error', '', ConfigboxBomHelper::LOG_CHANNEL);
				}

			}

		}

		ksort(self::$sources);

		return self::$sources;

	}

	/**
	 * @param string $key
	 * @return ConfigboxPartSource
	 * @throws Exception when no adapter has that key
	 */
	public static function getSource($key) {

		$sources = self::getSources();

		if (!isset($sources[$key])) {
			throw new Exception('No part source adapter with key "'.$key.'".');
		}

		return $sources[$key];

	}

	/**
	 * @param string $key
	 * @return bool
	 */
	public static function hasSource($key) {
		$sources = self::getSources();
		return isset($sources[$key]);
	}

	/**
	 * @return string[] key => title, for the adapter picker
	 */
	public static function getChoices() {

		$choices = array();

		foreach (self::getSources() as $key => $source) {
			$choices[$key] = $source->getTitle();
		}

		return $choices;

	}

}
