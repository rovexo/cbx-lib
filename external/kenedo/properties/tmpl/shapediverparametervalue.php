<?php 
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyShapediverparametervalue
 */

$elementId = $this->data->question_id;

$pageId = ConfigboxAssignmentsHelper::getPageIdForQuestion($elementId);
$productId = ConfigboxAssignmentsHelper::getProductIdForPage($pageId);

$productModel = KenedoModel::getModel('ConfigboxModelProducts');
$questionModel = KenedoModel::getModel('ConfigboxModelQuestions');
$product = $productModel->getRecord($productId);
$question = $questionModel->getRecord($elementId);

// A NEW answer has no question yet, so there is no page and no product to reach: getRecord(0)
// answers NULL and reading through it warned twice for every answer form opened - a create form
// raises this every single time, which is how one test run contributed 34 of them. No product is
// simply not a ShapeDiver control, which is the same answer the check below arrives at.
if (!$product || !$question) {
	?>
	<div class="not-using-shapediver"></div>
	<?php
}
elseif ($product->visualization_type != 'shapediver') {
	?>
	<div class="not-using-shapediver"></div>
	<?php
}
elseif ($question->shapediver_parameter_id == '') {
	?>
	<div class="not-using-shapediver"></div>
	<?php
}
else {
	$modelData = json_decode($product->shapediver_model_data, true);

	$options = array();

	$parameter = $modelData['parameterData'][$question->shapediver_parameter_id];

	if (in_array($parameter['type'], array('choices', 'Dropdown', 'StringList', 'Cycle', 'Checklist'))) {

		$options = array(
			'' => KText::_('None selected'),
		);

		$selected = $this->data->{$this->propertyName};

		$options = array_merge($options, $parameter['choices']);

		if (!empty($selected)) {
			if (!isset($options[$selected])) {
				$options[$selected] = 'Currently a non-existent choice is selected. Please fix.';
			}
		}

		echo KenedoHtml::getSelectField($this->propertyName, $options, $selected, NULL, false, 'form-select');
	}
	elseif (in_array($parameter['type'], array('Boolean', 'Bool'))) {

		$options = array(
			'true' => KText::_('CBYES'),
			'false' => KText::_('CBNO'),
		);

		$selected = $this->data->{$this->propertyName};

		if (!empty($selected)) {
			if (!isset($options[$selected])) {
				$options[$selected] = 'Currently a non-existent choice is selected. Please fix.';
			}
		}

		echo KenedoHtml::getSelectField($this->propertyName, $options, $selected, NULL, false, 'form-select');

	}
	else {
		echo KenedoHtml::getTextField($this->propertyName, $this->data->{$this->propertyName}, $this->propertyName, 'form-control');
	}

}