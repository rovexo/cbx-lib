<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The code from the SKUs there are: the product's, then the chosen answers' in the order of the questions. An answer
 * without an SKU adds nothing, so two configurations can share a code - the product form names those answers.
 */
class ConfigboxConfigurationCodeGeneratorAutomatic extends ConfigboxConfigurationCodeGenerator {

	/** How many answers without an SKU the warning names before it says how many more there are. */
	const ANSWERS_NAMED = 5;

	public function getKey() {
		return 'automatic';
	}

	public function getLabel() {
		return KText::_('CONFIGURATION_CODE_GENERATOR_AUTOMATIC', 'Automatically, from the SKUs');
	}

	public function getOrdering() {
		return 200;
	}

	public function isRepeatable() {
		return true;
	}

	public function getConfigFields() {
		return array(
			array(
				'name'     => 'separator',
				'type'     => 'text',
				'label'    => KText::_('CONFIGURATION_CODE_SEPARATOR', 'Separator'),
				'default'  => '-',
				'helpText' => KText::_('CONFIGURATION_CODE_SEPARATOR_HELP', 'Stands between the SKUs. The code starts with the SKU of the product, then come the SKUs of the chosen answers in the order of the questions.'),
			),
		);
	}

	public function generate(ConfigboxConfigurationCodeContext $context, $settings) {

		$parts = array($context->getProductSku());

		foreach ($context->getAnswers() as $answer) {
			$parts[] = $answer['sku'];
		}

		$parts = array_filter($parts, function($part) { return $part !== ''; });

		if (!$parts) {
			throw new Exception(KText::_('CONFIGURATION_CODE_NO_SKUS', 'Neither the product nor the chosen answers have an SKU.'));
		}

		return implode((string) $settings->get('separator', '-'), $parts);
	}

	public function getWarnings($productId, $settings) {

		$missing = array();

		foreach (ConfigboxAssignmentsHelper::getProductQuestionIds($productId) as $questionId) {
			$question = ConfigboxQuestion::getQuestion($questionId);
			foreach ($question->answers as $answer) {
				if (trim((string) $question->getSku($answer->id)) === '') {
					$missing[] = $question->title.': '.$answer->title;
				}
			}
		}

		if (!$missing) {
			return array();
		}

		$named = implode(', ', array_slice($missing, 0, self::ANSWERS_NAMED));
		$more = count($missing) - self::ANSWERS_NAMED;

		return array(($more > 0)
			? sprintf(KText::_('CONFIGURATION_CODE_ANSWERS_WITHOUT_SKU_MORE', 'These answers have no SKU, so the code does not show them: %1$s and %2$s more.'), $named, $more)
			: sprintf(KText::_('CONFIGURATION_CODE_ANSWERS_WITHOUT_SKU', 'These answers have no SKU, so the code does not show them: %s.'), $named));
	}

}
