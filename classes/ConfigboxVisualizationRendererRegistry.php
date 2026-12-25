<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The renderers this store has: classes/visualization_renderers/<key>.php of the component (class
 * ConfigboxVisualizationRenderer<Key>) and visualization_renderers/<key>.php of the customization folder (class
 * CustomVisualizationRenderer<Key>). <Key> is the file name in camel case: door_scene.php holds
 * CustomVisualizationRendererDoorScene.
 *
 * A file that cannot be used is no choice, and says why (getSkippedFiles()).
 *
 * Event: onConfigboxVisualizationRenderers (&$renderers)   key => ConfigboxVisualizationRenderer, may be changed
 */
class ConfigboxVisualizationRendererRegistry {

	/** @var ConfigboxVisualizationRenderer[]|null */
	protected static $renderers = null;

	/** @var string[] file name => why it is not offered */
	protected static $skipped = array();

	/**
	 * @return ConfigboxVisualizationRenderer[] key => renderer, in their order
	 */
	public static function getRenderers() {

		if (self::$renderers !== null) {
			return self::$renderers;
		}

		$renderers = array();

		$dirs = array(
			'ConfigboxVisualizationRenderer' => KenedoPlatform::p()->getComponentDir('com_configbox').'/classes/visualization_renderers',
			'CustomVisualizationRenderer'    => KenedoPlatform::p()->getDirCustomization().'/visualization_renderers',
		);

		foreach ($dirs as $classPrefix => $dir) {

			foreach (is_dir($dir) ? (glob($dir.'/*.php') ?: array()) : array() as $file) {

				$key = basename($file, '.php');

				if (!preg_match('/^[a-z][a-z0-9_]{0,63}$/', $key) || $key === ConfigboxVisualization::STORE) {
					self::skip($file, 'its name may only have lowercase letters, digits and underscores, start with a letter, have 64 characters at most and not be "'.ConfigboxVisualization::STORE.'".');
					continue;
				}

				if (isset($renderers[$key])) {
					self::skip($file, 'CBX has a renderer with that name already.');
					continue;
				}

				$className = $classPrefix.str_replace('_', '', ucwords($key, '_'));

				// A store's file with a mistake in it must not take the forms and the shop down
				try {

					if (!class_exists($className, false)) {
						require_once($file);
					}

					if (!class_exists($className, false) || !is_subclass_of($className, 'ConfigboxVisualizationRenderer')) {
						self::skip($file, 'it does not define the class '.$className.' extending ConfigboxVisualizationRenderer.');
						continue;
					}

					$renderers[$key] = new $className();
				}
				catch (Throwable $e) {
					self::skip($file, $e->getMessage().' (line '.$e->getLine().')');
				}
			}
		}

		KenedoObserver::triggerEvent('onConfigboxVisualizationRenderers', array(&$renderers));

		$renderers = array_filter($renderers, function($renderer) { return $renderer instanceof ConfigboxVisualizationRenderer; });
		uasort($renderers, function($a, $b) { return $a->getOrdering() <=> $b->getOrdering(); });

		self::$renderers = $renderers;

		return self::$renderers;
	}

	/**
	 * Looks for the renderers again, and has the forms offer them. For what puts a renderer into the customization folder
	 * and chooses it in the same request.
	 */
	public static function reset() {
		self::$renderers = null;
		self::$skipped = array();
		KenedoModel::getModel('ConfigboxModelProducts')->forgetProperties();
		KenedoModel::getModel('ConfigboxModelConfig')->forgetProperties();
	}

	/**
	 * @param string $file
	 * @param string $reason
	 */
	protected static function skip($file, $reason) {
		self::$skipped[basename($file)] = $reason;
		KLog::log('Visualization renderer file '.$file.' is skipped: '.$reason, 'warning');
	}

	/**
	 * @return string[] file name => why it is no choice, for the forms
	 */
	public static function getSkippedFiles() {
		self::getRenderers();
		return self::$skipped;
	}

	/**
	 * @param string $key
	 * @return bool
	 */
	public static function hasRenderer($key) {
		return self::getRenderer($key) !== null;
	}

	/**
	 * @param string $key
	 * @return ConfigboxVisualizationRenderer|null
	 */
	public static function getRenderer($key) {
		return self::getRenderers()[(string) $key] ?? null;
	}

	/**
	 * @param bool $withStore Whether to begin with "As in the Settings" (the product form)
	 * @return string[] key => label
	 */
	public static function getChoices($withStore = false) {

		$choices = array();

		foreach (self::getRenderers() as $key => $renderer) {
			$choices[$key] = $renderer->getLabel();
		}

		if ($withStore) {
			$default = $choices[ConfigboxVisualization::getStoreRendererKey()] ?? '';
			$label = ($default !== '') ? sprintf(KText::_('VISUALIZATION_RENDERER_STORE_NAMED', 'As in the Settings: %s'), $default) : KText::_('VISUALIZATION_RENDERER_STORE', 'As in the Settings');
			$choices = array(ConfigboxVisualization::STORE => $label) + $choices;
		}

		return $choices;
	}

	/**
	 * The form fields: which renderer, its settings, and "Try it". The product form and the Settings have the same ones,
	 * and both records the same two columns.
	 *
	 * @param float $position Where they start
	 * @param float $step Between two of them
	 * @param bool $isProduct Whether they are the product's (which may leave it to the store)
	 * @return array[] name => property definition
	 */
	public static function getPropertyDefinitions($position, $step, $isProduct) {

		$propDefs = array();
		$choices = self::getChoices($isProduct);
		$isGenerated = $isProduct ? array('visualization_type' => ConfigboxVisualization::TYPE) : array();

		// The order matters: the settings property reads the renderer chosen before it
		$propDefs['visualization_renderer'] = array(
			'name' => 'visualization_renderer', 'dataType' => 'varchar(64)',
			'label' => KText::_('VISUALIZATION_RENDERER', 'Who makes the image?'),
			'tooltip' => $isProduct
				? KText::_('VISUALIZATION_RENDERER_HINT_PRODUCT', 'What gets the selections and makes the matching image or 3D model. Take the one of the Settings, or set up one for this product alone.')
				: KText::_('VISUALIZATION_RENDERER_HINT', 'What gets the selections and makes the matching image or 3D model: a program of your own at a web address, or one your developer added to this store.'),
			'type' => 'dropdown',
			'choices' => $choices,
			'searchable' => (count($choices) > 10),
			// A store adds its own (visualization_renderers/<key>.php): not a closed set in the committed schemas
			'choicesAreSiteData' => true,
			'default' => $isProduct ? ConfigboxVisualization::STORE : ConfigboxVisualization::DEFAULT_RENDERER,
			'required' => 0,
			'appliesWhen' => $isGenerated,
			'positionForm' => $position,
			'apiTitle' => 'Visualization renderer',
			'apiDescription' => ($isProduct
				? 'For the visualization type `generated`: what makes the image of the selections. `store` takes the renderer of the settings; '
				: 'What makes the image of products with the visualization type `generated` that have no renderer of their own: ')
				.'`endpoint` posts the selections to a web address and shows what comes back; any other value is the key of a renderer this store added in its customization folder. A renderer\'s settings are written as fields `vsetting_<renderer>_<setting>`, for `endpoint`: `vsetting_endpoint_url`, `vsetting_endpoint_secret`, `vsetting_endpoint_authorization` and `vsetting_endpoint_timeout`.',
		);

		foreach (self::getRenderers() as $key => $renderer) {
			foreach ($renderer->getConfigFields() as $field) {
				$showWhen = array();
				foreach (isset($field['showWhen']) ? (array) $field['showWhen'] : array() as $name => $values) {
					$showWhen['vsetting_'.$key.'_'.$name] = (array) $values;
				}
				$position += $step;
				$propDefs['vsetting_'.$key.'_'.$field['name']] = array(
					'name' => 'vsetting_'.$key.'_'.$field['name'],
					'type' => 'providersetting',
					'settingsRegistry' => 'visualization',
					'label' => $field['label'] ?? '',
					'hideAdminLabel' => (($field['label'] ?? '') === '') ? 1 : 0,
					'required' => !empty($field['required']) ? 1 : 0,
					'tooltip' => $field['tooltip'] ?? null,
					'settingType' => $field['type'],
					'settingName' => $field['name'],
					'providerKey' => $key,
					'choices' => $field['choices'] ?? array(),
					'default' => $field['default'] ?? '',
					'helpText' => $field['helpText'] ?? '',
					'appliesWhen' => $isGenerated + array('visualization_renderer' => array((string) $key)) + $showWhen,
					'positionForm' => $position,
				);
			}
		}

		$propDefs['visualization_settings'] = array(
			'name' => 'visualization_settings', 'nullable' => true, 'dataType' => 'mediumtext',
			'label' => KText::_('VISUALIZATION_SETTINGS', 'Settings of the image renderer'),
			'type' => 'visualizationsettings',
			'settingsRegistry' => 'visualization',
			'positionForm' => $position + $step,
			// Holds the renderer's keys. Accepted on writes, never returned by any API read.
			'apiSensitive' => true,
			'apiTitle' => 'Visualization settings',
			'apiDescription' => 'The settings of the chosen renderer. Write-only: post them as `vsetting_<renderer>_<setting>` instead of this.',
		);

		$propDefs['visualization_test'] = array(
			'name' => 'visualization_test',
			'label' => KText::_('VISUALIZATION_TEST', 'Try it'),
			'type' => 'visualizationtest',
			'forStore' => !$isProduct,
			'appliesWhen' => $isGenerated,
			'positionForm' => $position + 2 * $step,
		);

		return $propDefs;
	}

	/**
	 * Reads the folders again (tests, or after files were added in this request).
	 */
	public static function forget() {
		self::$renderers = null;
		self::$skipped = array();
	}

}
