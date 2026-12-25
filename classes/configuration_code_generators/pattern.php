<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The code from a pattern: `WB-{frame}-{width}`, each placeholder a question of the product by its internal name,
 * replaced by the chosen answer's SKU or by what the customer entered. The pattern is the product's field
 * `configuration_code_pattern`.
 */
class ConfigboxConfigurationCodeGeneratorPattern extends ConfigboxConfigurationCodeGenerator {

	public function getKey() {
		return 'pattern';
	}

	public function getLabel() {
		return KText::_('CONFIGURATION_CODE_GENERATOR_PATTERN', 'From a pattern');
	}

	public function getOrdering() {
		return 100;
	}

	public function isRepeatable() {
		return true;
	}

	/**
	 * @param object $product
	 * @return string
	 */
	protected function getPattern($product) {
		return isset($product->configuration_code_pattern) ? trim((string) $product->configuration_code_pattern) : '';
	}

	public function getConfigurationProblem($settings, $product) {
		return ($this->getPattern($product) === '') ? KText::_('CONFIGURATION_CODE_PATTERN_MISSING', 'Enter the pattern of the configuration code, or choose another way to make it.') : '';
	}

	public function generate(ConfigboxConfigurationCodeContext $context, $settings) {

		$filled = ConfigboxBomHelper::fillPattern($this->getPattern($context->getProduct()), $context->getProductId(), $context->getSelections());

		if ($filled['problem'] !== '') {
			throw new Exception($filled['problem']);
		}

		return $filled['number'];
	}

}
