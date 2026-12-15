<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The stock "calendar" question type: a date.
 *
 * The selection is stored as a date-time string; compared (min/max bounds, rules) as a timestamp,
 * and shown in the store's date format.
 *
 * @see ConfigboxQuestion::getRuleFields()
 */
class ConfigboxQuestionCalendar extends ConfigboxQuestion {

	function getComparableValue($selection) {

		if ($selection === null) {
			return null;
		}

		$timestamp = strtotime($selection);

		if (is_int($timestamp)) {
			return $timestamp;
		}

		throw new Exception('Dealing with a bad date time "'.$selection.'".');

	}

	function getOutputValue($selection = null) {

		if ($selection === null) {
			$selection = ConfigboxConfiguration::getInstance()->getSelection($this->id);
		}

		if ($selection) {
			return KenedoTimeHelper::getFormattedOnly($selection, KText::_('CALENDAR_DATE_FORMAT_PHP'));
		}

		return KText::_('No date selected');

	}

	function getInitialValue() {

		if ($this->prefill_on_init == 1 && $this->default_value) {
			return KenedoTimeHelper::getNormalizedTime($this->default_value, 'datetime');
		}

		return null;

	}

	function getValidationMessage($limitValue, $tooHigh = true) {

		if ($tooHigh) {
			return KText::sprintf('The latest date is %s.', $this->getOutputValue($limitValue));
		}
		else {
			return KText::sprintf('The earliest date is %s.', $this->getOutputValue($limitValue));
		}

	}

	protected function getSelectedField() {

		$field = parent::getSelectedField();
		$field->label = KText::_('Date in %s');
		$field->kind = ConfigboxQuestionField::KIND_DATE;
		$field->description = 'The date picked (compare with a date like 2026-12-24), "" when none is.';

		return $field;

	}

}
