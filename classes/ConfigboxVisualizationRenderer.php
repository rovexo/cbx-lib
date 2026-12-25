<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Makes the picture (or the 3D model, or both) of one configuration, for products with the visualization type
 * "Generated image".
 *
 * One class per renderer: classes/visualization_renderers/<key>.php in the component (endpoint: asks a program somewhere
 * else over HTTP), or visualization_renderers/<key>.php in the customization folder (class CustomVisualizationRenderer<Key>).
 * Each is a choice of "Who makes the image?" in the Settings, for all products, and on the product form, for one.
 *
 * A renderer says what it is called, which settings it has, and makes the picture. When it is asked, how long a picture is
 * kept, what shows meanwhile and what happens when it fails is ConfigboxVisualization's job.
 *
 * Guide with samples: docs/customization/com_configbox_visualization_renderers.md
 *
 * @see ConfigboxVisualization
 * @see ConfigboxVisualizationRendererRegistry
 */
abstract class ConfigboxVisualizationRenderer {

	/**
	 * The renderer's key: the file name, and what the settings and products store.
	 * @return string
	 */
	abstract public function getKey();

	/**
	 * What the forms offer it as.
	 * @return string
	 */
	abstract public function getLabel();

	/**
	 * Makes the picture of one configuration.
	 *
	 * Called once per configuration, not per customer: the result is kept. The customer sees the picture of before with a
	 * sign that a new one is on its way, but an order being placed waits - so give up in good time (a time-out of a few
	 * seconds) when another system is asked.
	 *
	 * Throw an exception when it cannot be made: its message is what staff read in the log and at "Try it". Throw a
	 * ConfigboxVisualizationException with $isOutage = true when the next configuration would fail as well.
	 *
	 * @param ConfigboxVisualizationRequest $request The product and what is chosen
	 * @param KStorage $settings The values of getConfigFields(), secrets decrypted
	 * @return ConfigboxVisualizationResult|null null: there is no picture of this configuration, show the product's own
	 * @throws Throwable When it cannot be made
	 */
	abstract public function render(ConfigboxVisualizationRequest $request, $settings);

	/**
	 * The renderer's settings, declared like a payment provider's: each an array with `name`, `type`
	 * (text | select | toggle | secret | info), `label`, and optionally `required`, `choices`, `default`, `helpText`,
	 * `tooltip`, `showWhen`. The forms show them while this renderer is chosen.
	 *
	 * @return array[]
	 */
	public function getConfigFields() {
		return array();
	}

	/**
	 * A sentence about what is missing or wrong in the settings, '' when they are complete.
	 *
	 * @param KStorage $settings
	 * @return string
	 */
	public function getConfigurationProblem($settings) {
		return '';
	}

	/**
	 * What decides the picture. Two configurations with the same answer here share one picture, so leaving out what
	 * cannot be seen (a warranty, a delivery option) saves making it again. The language is in it, for renderers that
	 * write titles into the picture.
	 *
	 * @param ConfigboxVisualizationRequest $request
	 * @param KStorage $settings The values of getConfigFields()
	 * @return array Anything json_encode() takes
	 */
	public function getPictureKey(ConfigboxVisualizationRequest $request, $settings) {
		$key = $request->toArray();
		unset($key['test']);
		return $key;
	}

	/**
	 * Pictures made by another version are made again. By default it changes with the class file.
	 *
	 * @return string
	 */
	public function getVersion() {
		return (string) @filemtime((new ReflectionClass($this))->getFileName());
	}

	/**
	 * Whether POST /cbx-api/v1/visualizations/{key} may ask this renderer. A renderer that itself asks another endpoint
	 * says no, so that no request goes round in circles.
	 *
	 * @return bool
	 */
	public function isAvailableOverApi() {
		return true;
	}

	/**
	 * The place among the choices, lower first. The shipped one has 100.
	 * @return int
	 */
	public function getOrdering() {
		return 1000;
	}

}
