<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A way of making configuration codes - the code that names one configuration of a product on carts, quotes, orders,
 * their PDFs, the materials list and the ERP hand-over.
 *
 * One class per generator: classes/configuration_code_generators/<key>.php in the component (pattern, automatic), or
 * configuration_code_generators/<key>.php in the customization folder (class
 * CustomConfigurationCodeGenerator<Key>). Each is a choice of "How is the code made?" on the product form.
 *
 * A generator says what it is called, which settings it has, and makes a code from the configuration it is handed.
 * When it runs, where the code is kept, what happens when it fails and who sees it is ConfigboxConfigurationCodes' job.
 *
 * A class of its own can extend a shipped one (ConfigboxConfigurationCodeGeneratorPattern) under its own key.
 *
 * Guide with a sample: docs/customization/com_configbox_configuration_codes.md
 *
 * @see ConfigboxConfigurationCodes
 * @see ConfigboxConfigurationCodeGeneratorRegistry
 */
abstract class ConfigboxConfigurationCodeGenerator {

	/** The code is made when the configured product goes into the cart, and again when its configuration changes. */
	const MOMENT_CART = 'cart';

	/** The code is made when the cart becomes a quote or an order - the cart shows none. For serial numbers. */
	const MOMENT_DOCUMENT = 'document';

	/**
	 * The generator's key: the file name, and what a product stores.
	 * @return string
	 */
	abstract public function getKey();

	/**
	 * What the product form offers it as.
	 * @return string
	 */
	abstract public function getLabel();

	/**
	 * Makes the code of one configuration.
	 *
	 * Throw an exception when there is no code to give: its message is what staff read on the quote or order ("The ERP
	 * did not answer"). The customer orders all the same and never sees it. A generator that asks another system has to
	 * give up in good time by itself (a timeout of a few seconds): the customer waits for it.
	 *
	 * @param ConfigboxConfigurationCodeContext $context The product, the selections with their SKUs, the quantity
	 * @param KStorage $settings The values of getConfigFields(), secrets decrypted
	 * @return string At most 255 characters
	 * @throws Throwable When it cannot be made
	 */
	abstract public function generate(ConfigboxConfigurationCodeContext $context, $settings);

	/**
	 * The generator's settings per product, declared like a payment provider's: each an array with `name`, `type`
	 * (text | select | toggle | secret | info), `label`, and optionally `required`, `choices`, `default`,
	 * `helpText`, `tooltip`, `showWhen`. The product form shows them while this generator is chosen.
	 *
	 * @return array[]
	 */
	public function getConfigFields() {
		return array();
	}

	/**
	 * A sentence about what is missing or wrong in the settings, '' when they are complete. The product is not saved
	 * while there is one.
	 *
	 * @param KStorage $settings
	 * @param object $product The product's record as it is being saved
	 * @return string
	 */
	public function getConfigurationProblem($settings, $product) {
		return '';
	}

	/**
	 * Sentences about the product that do not stop anything, shown below the example code (answers without an SKU).
	 *
	 * @param int $productId
	 * @param KStorage $settings
	 * @return string[]
	 */
	public function getWarnings($productId, $settings) {
		return array();
	}

	/**
	 * When the code is made: MOMENT_CART or MOMENT_DOCUMENT.
	 * @return string
	 */
	public function getMoment() {
		return self::MOMENT_CART;
	}

	/**
	 * Whether another quantity needs another code. If not (the default), changing the quantity in the cart keeps it.
	 * @return bool
	 */
	public function dependsOnQuantity() {
		return false;
	}

	/**
	 * Whether the code is worked out here from the configuration alone: the same configuration always gives the same
	 * code, at once and without a trace anywhere. Such a code is made whenever it is shown - also in the materials
	 * preview, and as the example on the product form while its settings are typed.
	 *
	 * Leave it false for a generator that asks another system, counts, or writes something: its code is made once and
	 * kept with the cart line, and the example is made only at the press of a button.
	 *
	 * @return bool
	 */
	public function isRepeatable() {
		return false;
	}

	/**
	 * The place among the choices, lower first. The shipped ones have 100 and 200.
	 * @return int
	 */
	public function getOrdering() {
		return 1000;
	}

	/**
	 * An `info` field for the top of the settings.
	 *
	 * @param string $text
	 * @return array
	 */
	protected function infoField($text) {
		return array('name' => '_about', 'type' => 'info', 'label' => '', 'helpText' => $text);
	}

}
