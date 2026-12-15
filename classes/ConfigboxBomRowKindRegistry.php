<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Finds the row kinds beyond the resolver's four: classes/bom_row_kinds/<key>.php in the
 * component (class ConfigboxBomRowKind<Key>) and bom_row_kinds/<key>.php in the customization dir
 * (class CustomBomRowKind<Key>) - the arrangement of rule condition types and calc term types,
 * including that a customization cannot shadow a shipped key: the component's file resolves
 * first, and a customization file for the same key is skipped with a log line.
 *
 * @see ConfigboxBomRowKind
 */
class ConfigboxBomRowKindRegistry {

	/** @var ConfigboxBomRowKind[]|null key => instance */
	protected static $kinds = null;

	/**
	 * @return ConfigboxBomRowKind[] key => instance, sorted by key
	 */
	public static function getKinds() {

		if (self::$kinds !== null) {
			return self::$kinds;
		}

		self::$kinds = array();

		$dirs = array(
			'ConfigboxBomRowKind' => KenedoPlatform::p()->getComponentDir('com_configbox').'/classes/bom_row_kinds',
			'CustomBomRowKind'    => KenedoPlatform::p()->getDirCustomization().'/bom_row_kinds',
		);

		foreach ($dirs as $classPrefix => $dir) {

			if (!is_dir($dir)) {
				continue;
			}

			foreach (glob($dir.'/*.php') ?: array() as $file) {

				$key = basename($file, '.php');

				if (!preg_match('/^[a-z][a-z0-9_]*$/', $key) || in_array($key, array('part', 'choice', 'pattern', 'kit'), true)) {
					KLog::log('Materials row kind file '.$file.' is skipped: its name is not a valid key or collides with a stock kind.', 'warning');
					continue;
				}

				if (isset(self::$kinds[$key])) {
					KLog::log('Materials row kind file '.$file.' is skipped: the component ships a kind with that key.', 'warning');
					continue;
				}

				$className = $classPrefix.str_replace('_', '', ucwords($key, '_'));

				if (!class_exists($className, false)) {
					require_once($file);
				}

				if (!class_exists($className, false) || !is_subclass_of($className, 'ConfigboxBomRowKind')) {
					KLog::log('Materials row kind file '.$file.' does not define '.$className.' extending ConfigboxBomRowKind.', 'warning');
					continue;
				}

				self::$kinds[$key] = new $className();

			}

		}

		ksort(self::$kinds);

		return self::$kinds;

	}

	/**
	 * @param string $key
	 * @return bool
	 */
	public static function hasKind($key) {
		$kinds = self::getKinds();
		return isset($kinds[(string) $key]);
	}

	/**
	 * @param string $key
	 * @return ConfigboxBomRowKind
	 * @throws KenedoValidationException
	 */
	public static function getKind($key) {

		$kinds = self::getKinds();

		if (!isset($kinds[(string) $key])) {
			throw new KenedoValidationException(KText::sprintf('There is no materials row kind named %s on this install.', $key));
		}

		return $kinds[(string) $key];

	}

}
