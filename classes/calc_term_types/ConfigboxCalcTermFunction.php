<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxCalcTermFunction extends ConfigboxCalcTerm {

	function containsQuestionId($termData, $questionId) {

		if (empty($termData['parameters'])) {
			return false;
		}

		$contains = ConfigboxCalculation::scanTermsForQuestion($termData['parameters'], $questionId);

		return $contains;

	}

	function containsAnswerId($termData, $answerId) {
		return false;
	}

	function getCopiedTermData($termData, $copyIds) {

		// A function without parameters ("Today") has nothing to copy
		if (empty($termData['parameters'])) {
			return $termData;
		}

		$termData['parameters'] = ConfigboxCalculation::getTermsCopy($termData['parameters'], $copyIds);

		return $termData;
	}

	/**
	 * @inheritDoc
	 */
	function getTermResult($termData, $selections, $regardingQuestionId = NULL, $regardingAnswerId = NULL, $allowNonNumeric = false) {

		// Only a registered function may be called. The formula JSON arrives from the editor, the entity
		// API and the assistant, and the generic term form passes its fields through verbatim - without
		// this check any PHP function name in the JSON would be called with the evaluated parameters.
		$functions = $this->getAllowedFunctions();
		if (empty($termData['name']) || !isset($functions[$termData['name']])) {
			throw new Exception('Function "'.(isset($termData['name']) ? $termData['name'] : '').'" is not one of the calculation functions.');
		}

		$function = $functions[$termData['name']];

		// Eval all parameters (if any) to have parameters for the function call
		$parameters = array();
		if (!empty($termData['parameters'])) {
			foreach ($termData['parameters'] as $key=>$parameterData) {
				if (!empty($parameterData)) {

					// Check if the parameter for that function allows non-numeric input
					$allowNonNumericForParameter = !empty($function['parametersAllowNonNumeric'][$key]);

					$code = trim(ConfigboxCalculation::getTermsCode($parameterData, $selections, $regardingQuestionId, $regardingAnswerId, $allowNonNumericForParameter));
					$code = 'return '.$code.';';
					$parameters[] = @eval($code);
				}
			}
		}

		// Check if the function exists..
		if (strstr($termData['name'], '::')) {
			$ex = explode('::', $termData['name']);
			$functionExists = (method_exists($ex[0], $ex[1]));
		}
		else {
			$functionExists = (function_exists($termData['name']));
		}

		// ..and throw an Exception if not
		if ($functionExists == false) {
			throw new Exception('Function "'.$termData['name'].'" was not found.');
		}

		// Call the function..
		$return = call_user_func_array($termData['name'], $parameters);

		// Sanitize the result
		if ($allowNonNumeric == false && is_numeric($return) == false) {
			$return = floatval($return);
		}

		return $return;

	}

	/**
	 * @inheritDoc A function says so in its declaration: 'returnsDate' => true, or 'parameters' for one that returns one of
	 * its parameters (the lowest value of two dates is a date).
	 */
	function returnsDate($termData) {

		$functions = $this->getAllowedFunctions();
		$returnsDate = $functions[$termData['name'] ?? '']['returnsDate'] ?? false;

		if ($returnsDate !== 'parameters') {
			return (bool) $returnsDate;
		}

		$parameters = array_filter($termData['parameters'] ?? array());

		foreach ($parameters as $terms) {
			if (ConfigboxDatesHelper::isDateFormula($terms) === false) {
				return false;
			}
		}

		return (count($parameters) !== 0);

	}

	function getTermsPanelHtml($calculationId, $productId) {

		$functions = $this->getAllowedFunctions();

		ob_start();
		?>
		<ul class="conditions-list">
		<?php
		foreach ($functions as $functionName=>$functionData) {

			$termData = array(
				'type'=>'Function',
				'name'=>$functionName,
			);

			echo '<li>';
			echo $this->getTermHtml($termData);
			echo '</li>';
		}
		?>
		</ul>
		<?php
		return ob_get_clean();
	}

	/**
	 * @inheritDoc
	 */
	function getTermHtml($termData, $forEditing = true) {

		$function = $this->getFunction($termData['name']);
		$hasParameters = (!empty($function['parametersRequired']) || !empty($function['parametersOptional']));
		$i = 0;
		ob_start();
		?>

		<span class="item term function" data-type="function" data-name="<?php echo hsc($termData['name']);?>">
			<span class="cb-calc-function-name"><?php echo hsc($function['title']);?></span>
			<?php if ($hasParameters) { ?>
			(
			<span class="parameters cb-calc-parameters-required">
				<?php if (!empty($function['parametersRequired'])) { ?>
					<?php for ($i = 0; $i < $function['parametersRequired']; $i++) { ?>
						<span class="parameter cb-calc-parameter-required" data-parameter-name="<?php echo (!empty($function['parameterNames'][$i])) ? $function['parameterNames'][$i] : KText::sprintf('Parameter %s',$i+1) ;?>">
							<?php if ($forEditing && (empty($termData['parameters'][$i]) || empty($termData['parameters'][$i][0]))) { ?>
								<span class="cb-editor-parameter-drop-area"><?php echo (!empty($function['parameterNames'][$i])) ? $function['parameterNames'][$i] : KText::sprintf('Parameter %s',$i+1) ;?></span>
							<?php } else { ?>
								<?php echo ConfigboxCalculation::getTermsHtml($termData['parameters'][$i], $forEditing);?>
							<?php } ?>
						</span>
					<?php } ?>
				<?php } ?>

				<?php if (!empty($function['parametersOptional'])) { ?>
					<?php for ($j = $i; $j < $function['parametersRequired'] + $function['parametersOptional']; $j++) { ?>
						<span class="parameter cb-calc-parameter-optional" data-parameter-name="<?php echo (!empty($function['parameterNames'][$j])) ? $function['parameterNames'][$j] : KText::sprintf('Parameter %s',$j+1) ;?>">
							<?php if ($forEditing && (empty($termData['parameters'][$j]) || empty($termData['parameters'][$j][0]))) { ?>
								<span class="cb-editor-parameter-drop-area"><?php echo (!empty($function['parameterNames'][$j])) ? $function['parameterNames'][$j] : KText::sprintf('Parameter %s',$j+1) ;?></span>
							<?php } else { ?>
								<?php echo ConfigboxCalculation::getTermsHtml($termData['parameters'][$j], $forEditing);?>
							<?php } ?>
						</span>
					<?php } ?>
				<?php } ?>
			</span>
			)
			<?php } ?>
		</span>

		<?php
		return ob_get_clean();
	}

	function getTypeTitle() {
		return KText::_('Functions');
	}

	/**
	 * @param string $functionName
	 * @return array[]
	 * @see ConfigboxCalcTermFunction::getAllowedFunctions
	 */
	function getFunction($functionName) {
		$functions = $this->getAllowedFunctions();
		return $functions[$functionName];
	}

	/**
	 * @return array[]
	 */
	function getAllowedFunctions() {

		$functions = array(
			'round'	=> array(
				'title'=>KText::_('Round'),
				'parametersRequired'=>1,
				'parametersOptional'=>1,
				'parameterNames'=>array(
					KText::_('Number'),
					KText::_('Decimal places'),
				),
				'parametersAllowNonNumeric'=>array(
					false,
					false,
				),
			),
			'ceil' => array(
				'title'=>KText::_('Round up'),
				'parametersRequired'=>1,
				'parametersOptional'=>0,
				'parameterNames'=>array(
					KText::_('Number'),
				),
				'parametersAllowNonNumeric'=>array(
					false,
				),
			),
			'floor' => array(
				'title'=>KText::_('Round down'),
				'parametersRequired'=>1,
				'parametersOptional'=>0,
				'parameterNames'=>array(
					KText::_('Number'),
				),
				'parametersAllowNonNumeric'=>array(
					false,
				),
			),
			'min' => array(
				'title'=>KText::_('Lowest Value'),
				'returnsDate'=>'parameters',
				'parametersRequired'=>2,
				'parametersOptional'=>2,
				'parameterNames'=>array(
					KText::_('First value'),
					KText::_('Second value'),
					KText::_('Third value'),
					KText::_('Fourth value'),
				),
				'parametersAllowNonNumeric'=>array(
					false,
					false,
					false,
					false,
				),
			),
			'max' => array(
				'title'=>KText::_('Highest Value'),
				'returnsDate'=>'parameters',
				'parametersRequired'=>2,
				'parametersOptional'=>2,
				'parameterNames'=>array(
					KText::_('First value'),
					KText::_('Second value'),
					KText::_('Third value'),
					KText::_('Fourth value'),
				),
				'parametersAllowNonNumeric'=>array(
					false,
					false,
					false,
					false,
				),
			),
			// Dates are timestamps in a formula, 0 is "no date" - see ConfigboxDatesHelper
			'ConfigboxDatesHelper::daysBetween' => array(
				'title'=>KText::_('Days between'),
				'parametersRequired'=>2,
				'parametersOptional'=>0,
				'parameterNames'=>array(
					KText::_('From date'),
					KText::_('To date'),
				),
				'parametersAllowNonNumeric'=>array(
					false,
					false,
				),
			),
			'ConfigboxDatesHelper::plusDays' => array(
				'title'=>KText::_('Date plus days'),
				'returnsDate'=>true,
				'parametersRequired'=>2,
				'parametersOptional'=>0,
				'parameterNames'=>array(
					KText::_('Date'),
					KText::_('Number of days'),
				),
				'parametersAllowNonNumeric'=>array(
					false,
					false,
				),
			),
			'ConfigboxDatesHelper::today' => array(
				'title'=>KText::_('Today'),
				'returnsDate'=>true,
				'parametersRequired'=>0,
				'parametersOptional'=>0,
				'parameterNames'=>array(),
				'parametersAllowNonNumeric'=>array(),
			),
		);

		if (function_exists('getAdditionalCalcFunctions')) {
			$additional = getAdditionalCalcFunctions();

			if (is_array($additional)) {
				$functions = array_merge($functions, $additional);
			}
		}

		return $functions;

	}

}