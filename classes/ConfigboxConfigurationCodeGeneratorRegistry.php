<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The configuration code generators (ConfigboxConfigurationCodeGenerator), from two folders, once per request:
 *
 *   classes/configuration_code_generators/<key>.php                  ConfigboxConfigurationCodeGenerator<Key>  the component
 *   <getDirCustomization()>/configuration_code_generators/<key>.php  CustomConfigurationCodeGenerator<Key>     a store
 *
 * The file name is the key (lowercase letters, digits, underscores, starting with a letter; `erp_codes` ->
 * CustomConfigurationCodeGeneratorErpCodes). A key the component ships, and `none`, cannot be taken: such a file is
 * logged and skipped, like one that does not define its class or cannot be loaded.
 *
 * Event: onConfigboxConfigurationCodeGenerators (&$generators)   key => ConfigboxConfigurationCodeGenerator, after both
 *                                                                folders were read - remove or add generators
 */
class ConfigboxConfigurationCodeGeneratorRegistry {

	/** The product has no code. */
	const NONE = 'none';

	/** @var ConfigboxConfigurationCodeGenerator[]|null */
	protected static $generators = null;

	/**
	 * @return ConfigboxConfigurationCodeGenerator[] key => generator, in their order
	 */
	public static function getGenerators() {

		if (self::$generators !== null) {
			return self::$generators;
		}

		$generators = array();

		$dirs = array(
			'ConfigboxConfigurationCodeGenerator' => KenedoPlatform::p()->getComponentDir('com_configbox').'/classes/configuration_code_generators',
			'CustomConfigurationCodeGenerator'    => KenedoPlatform::p()->getDirCustomization().'/configuration_code_generators',
		);

		foreach ($dirs as $classPrefix => $dir) {

			if (!is_dir($dir)) {
				continue;
			}

			foreach (glob($dir.'/*.php') ?: array() as $file) {

				$key = basename($file, '.php');

				if (!preg_match('/^[a-z][a-z0-9_]{0,63}$/', $key)) {
					KLog::log('Configuration code generator file '.$file.' is skipped: its name is not a valid key.', 'warning');
					continue;
				}

				if ($key === self::NONE || isset($generators[$key])) {
					KLog::log('Configuration code generator file '.$file.' is skipped: the component has that key already.', 'warning');
					continue;
				}

				$className = $classPrefix.str_replace('_', '', ucwords($key, '_'));

				// A store's file with a mistake in it must not take the product form and the cart down
				try {

					if (!class_exists($className, false)) {
						require_once($file);
					}

					if (!class_exists($className, false) || !is_subclass_of($className, 'ConfigboxConfigurationCodeGenerator')) {
						KLog::log('Configuration code generator file '.$file.' does not define '.$className.' extending ConfigboxConfigurationCodeGenerator.', 'warning');
						continue;
					}

					$generators[$key] = new $className();
				}
				catch (Throwable $e) {
					KLog::log('Configuration code generator file '.$file.' could not be loaded: '.$e->getMessage(), 'error');
				}
			}
		}

		KenedoObserver::triggerEvent('onConfigboxConfigurationCodeGenerators', array(&$generators));

		$generators = array_filter($generators, function($generator) { return $generator instanceof ConfigboxConfigurationCodeGenerator; });
		uasort($generators, function($a, $b) { return $a->getOrdering() <=> $b->getOrdering(); });

		self::$generators = $generators;

		return self::$generators;
	}

	/**
	 * @param string $key
	 * @return bool
	 */
	public static function hasGenerator($key) {
		return self::getGenerator($key) !== null;
	}

	/**
	 * @param string $key
	 * @return ConfigboxConfigurationCodeGenerator|null
	 */
	public static function getGenerator($key) {
		$generators = self::getGenerators();
		return isset($generators[(string) $key]) ? $generators[(string) $key] : null;
	}

	/**
	 * @return string[] key => label for the product form, "None" first
	 */
	public static function getChoices() {
		$choices = array(self::NONE => KText::_('CONFIGURATION_CODE_GENERATOR_NONE', 'No configuration code'));
		foreach (self::getGenerators() as $key => $generator) {
			$choices[$key] = $generator->getLabel();
		}
		return $choices;
	}

	/**
	 * Forgets what was read (tests).
	 */
	public static function forget() {
		self::$generators = null;
	}

}
