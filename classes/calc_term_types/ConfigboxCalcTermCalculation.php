<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxCalcTermCalculation extends ConfigboxCalcTerm {

	function containsQuestionId($termData, $questionId) {
		return false;
	}

	function containsAnswerId($termData, $answerId) {
		return false;
	}

	function containsCalculationId($termData, $calculationId) {
		return ($calculationId == $termData['value']);
	}

	function getCopiedTermData($termData, $copyIds) {

		$oldCalcId = $termData['value'];
		if ($oldCalcId) {
			$calcModel = KenedoModel::getModel('ConfigboxModelCalculations');
			// $copyIds is required, and omitting it was a fatal: copying a product whose formula
			// nested another calculation raised ArgumentCountError and took the whole copy down.
			$termData['value'] = $calcModel->copyAcrossProducts($oldCalcId, $copyIds);
		}

		return $termData;
	}

	/**
	 * @inheritDoc
	 */
	function getTermResult($termData, $selections, $regardingQuestionId = NULL, $regardingAnswerId = NULL, $allowNonNumeric = false) {
		$result = ConfigboxCalculation::calculate($termData['value'], $regardingQuestionId, $regardingAnswerId, $selections);
		if ($allowNonNumeric == false && is_numeric($result) == false) {
			$result = floatval($result);
		}
		return $result;
	}

	/**
	 * @inheritDoc
	 */
	function returnsDate($termData) {
		return ConfigboxDatesHelper::isDateCalculation($termData['value'] ?? 0);
	}

	function getTermsPanelHtml($calculationId, $productId) {
		$view = KenedoView::getView('ConfigboxViewAdmincalcformula_calculation');
		$view->setProductId($productId);
		$view->setCalculationId($calculationId);
		return $view->getHtml();
	}

	/**
	 * @inheritDoc
	 */
	function getTermHtml($termData, $forEditing = true) {
		$calc = ConfigboxCacheHelper::getCalculation($termData['value']);
		ob_start();
		?>
		<span class="item term calculation"
			  data-type="Calculation"
			  data-value="<?php echo hsc($termData['value']);?>">
			<?php echo hsc($calc->name);?>
		</span>
		<?php
		return ob_get_clean();
	}

	function getTypeTitle() {
		return KText::_('Calculations');
	}

}