<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The stock "slider" question type: a number picked on a range.
 *
 * Always numeric, whatever the input restriction says - the widget cannot produce anything else.
 *
 * @see ConfigboxQuestion::getRuleFields()
 */
class ConfigboxQuestionSlider extends ConfigboxQuestion {

	function getComparableValue($selection) {
		return ($selection === null) ? null : floatval($selection);
	}

	protected function getSelectedField() {

		$field = parent::getSelectedField();
		$field->kind = ConfigboxQuestionField::KIND_NUMBER;
		$field->description = 'The number picked on the slider, "" when nothing is.';

		return $field;

	}

	/**
	 * The step width, for clients validating before they write.
	 *
	 * @return array|null
	 */
	public function getConstraintHints() {

		if ((string) $this->slider_steps === '') {
			return null;
		}

		return array('steps' => (int) $this->slider_steps);

	}

}
