<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Finds the setup assistant's step classes: classes/setup_steps/<key>.php in the component (class
 * ConfigboxSetupStep<Key>) and setup_steps/<key>.php in the customization dir (class CustomSetupStep<Key>). A
 * store's class with the key of a shipped one replaces it (logged at debug level, so it can be found).
 *
 * Steps that are plain definitions (Settings fields, a task, links) are not here: they are in
 * ConfigboxSetupAssistant::getSteps(), which merges both and then fires onConfigboxGetSetupSteps.
 *
 * @see ConfigboxSetupStep
 */
class ConfigboxSetupStepRegistry {

	/** @var ConfigboxSetupStep[]|null key => instance */
	protected static $steps = null;

	/**
	 * @return ConfigboxSetupStep[] key => instance
	 */
	public static function getSteps() {

		if (self::$steps !== null) {
			return self::$steps;
		}

		self::$steps = array();

		$dirs = array(
			'ConfigboxSetupStep' => KenedoPlatform::p()->getComponentDir('com_configbox').'/classes/setup_steps',
			'CustomSetupStep'    => KenedoPlatform::p()->getDirCustomization().'/setup_steps',
		);

		foreach ($dirs as $classPrefix => $dir) {

			if (!is_dir($dir)) {
				continue;
			}

			foreach (glob($dir.'/*.php') ?: array() as $file) {

				$key = basename($file, '.php');

				if (!preg_match('/^[a-z][a-z0-9_]*$/', $key)) {
					KLog::log('Setup step file '.$file.' is skipped: its name is not a valid key (a-z, 0-9, _).', 'warning');
					continue;
				}

				$className = $classPrefix.str_replace('_', '', ucwords($key, '_'));

				if (!class_exists($className, false)) {
					require_once($file);
				}

				if (!class_exists($className, false) || !is_subclass_of($className, 'ConfigboxSetupStep')) {
					KLog::log('Setup step file '.$file.' does not define '.$className.' extending ConfigboxSetupStep.', 'warning');
					continue;
				}

				if (isset(self::$steps[$key])) {
					KLog::log('Setup step "'.$key.'": the customization\'s '.$className.' replaces the shipped step.', 'debug');
				}

				/** @var ConfigboxSetupStep $step */
				$step = new $className();
				$step->key = $key;
				self::$steps[$key] = $step;

			}

		}

		return self::$steps;

	}

	/**
	 * @param string $key
	 * @return ConfigboxSetupStep|null
	 */
	public static function getStep($key) {
		$steps = self::getSteps();
		return isset($steps[(string) $key]) ? $steps[(string) $key] : null;
	}

	/**
	 * Forgets what was found (tests that add a customization file while the request runs).
	 */
	public static function forget() {
		self::$steps = null;
	}

}
