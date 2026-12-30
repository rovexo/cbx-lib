<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxCalcTermOperator extends ConfigboxCalcTerm {

	/** What a formula can calculate with */
	const OPERATORS = array('+', '-', '*', '/', '%');

	/**
	 * @param mixed $value
	 * @return bool
	 */
	static function isOperator($value) {
		return is_string($value) && in_array(trim($value), self::OPERATORS, true);
	}

	/**
	 * Whether every operator of a formula is one, in brackets and in the parameters of functions too.
	 *
	 * @param array $terms The formula, decoded
	 * @return bool
	 */
	static function hasOnlyOperators(array $terms) {

		if (isset($terms['type']) && is_string($terms['type']) && strtolower($terms['type']) === 'operator') {
			$value = isset($terms['data']['value']) ? $terms['data']['value'] : (isset($terms['value']) ? $terms['value'] : null);
			return self::isOperator($value);
		}

		foreach ($terms as $term) {
			if (is_array($term) && self::hasOnlyOperators($term) === false) {
				return false;
			}
		}

		return true;

	}

	function containsQuestionId($termData, $questionId) {
		return false;
	}

	function containsAnswerId($termData, $answerId) {
		return false;
	}

	/**
	 * @inheritDoc
	 */
	function getTermResult($termData, $selections, $regardingQuestionId = NULL, $regardingAnswerId = NULL, $allowNonNumeric = false) {

		$value = isset($termData['value']) ? $termData['value'] : null;

		// The engine puts an operator into the formula as it is
		if (self::isOperator($value) === false) {
			throw new Exception('A formula has an operator that is none of '.implode(' ', self::OPERATORS).'.');
		}

		return trim($value);
	}

	function getTermsPanelHtml($calculationId, $productId) {
		return '';
	}

	/**
	 * @inheritDoc
	 */
	function getTermHtml($termData, $forEditing = true) {
		ob_start();
		?>
		<span class="item operator"
			  data-type="operator"
			  data-value="<?php echo hsc($termData['value']);?>">
			<?php echo hsc($termData['value']);?>
		</span>
		<?php
		return ob_get_clean();
	}

	function getTypeTitle() {
		return KText::_('Calculations');
	}

}