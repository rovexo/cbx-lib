<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The stock "calendar" question type: a date.
 *
 * The selection is stored as a date-time string; read by rules and formulas as a timestamp, and shown
 * in the store's date format.
 *
 * The earliest and the latest date (`calendar_validation_type_min` / `_max`) are none, a number of days
 * from today, a fixed date, or the date a calculation returns. They are days: getMinimumValue() and
 * getMaximumValue() return YYYY-MM-DD, and a selection is compared by its day.
 *
 * @see ConfigboxQuestion::getRuleFields()
 */
class ConfigboxQuestionCalendar extends ConfigboxQuestion {

	function getComparableValue($selection) {

		if ($selection === null || $selection === '') {
			return null;
		}

		$timestamp = strtotime($selection);

		if (is_int($timestamp)) {
			return $timestamp;
		}

		throw new Exception('Dealing with a bad date time "'.$selection.'".');

	}

	/**
	 * A question with a date limit is one to validate: the rules engine re-checks its date after every
	 * change only when `validate` says so (that setting itself belongs to the number fields).
	 */
	function loadData() {

		$loaded = parent::loadData();

		if ($this->hasLimit('min') || $this->hasLimit('max')) {
			$this->validate = 1;
		}

		return $loaded;

	}

	/**
	 * @param string $side min or max
	 * @return bool Whether the question is set to have that limit
	 */
	protected function hasLimit($side) {
		return in_array($this->{'calendar_validation_type_'.$side}, array('days', 'date', 'calculated'), true);
	}

	/**
	 * @inheritDoc
	 */
	function hasCalculatedLimits() {
		return ($this->calendar_validation_type_min === 'calculated' || $this->calendar_validation_type_max === 'calculated');
	}

	/**
	 * @param string[]|null $selections
	 * @return string|null The earliest date that can be picked (YYYY-MM-DD), null when there is no limit
	 */
	function getMinimumValue($selections = NULL) {
		return $this->getLimit('min', $selections);
	}

	/**
	 * @param string[]|null $selections
	 * @return string|null The latest date that can be picked (YYYY-MM-DD), null when there is no limit
	 */
	function getMaximumValue($selections = NULL) {
		return $this->getLimit('max', $selections);
	}

	/**
	 * @param string $side min or max
	 * @param string[]|null $selections Selections a calculated limit reads; null for the live configuration
	 * @return string|null YYYY-MM-DD
	 */
	protected function getLimit($side, $selections = null) {

		switch ($this->{'calendar_validation_type_'.$side}) {

			case 'days':
				return ConfigboxDatesHelper::getDay(ConfigboxDatesHelper::plusDays(ConfigboxDatesHelper::today(), $this->{'calendar_days_'.$side}));

			case 'date':
				return ConfigboxDatesHelper::getDay($this->{'calendar_date_'.$side});

			case 'calculated':

				$calculationId = $this->{'calendar_calc_'.$side};

				if (empty($calculationId)) {
					return null;
				}

				$result = ConfigboxCalculation::calculate($calculationId, $this->id, NULL, self::selectionsOrLive($selections));
				$day = ConfigboxDatesHelper::getDay($result);

				// 0 is "no date yet". Any other number that is no date is a calculation made for something
				// else - the limit is then missing, which nobody would notice without this line.
				if ($day === null && !empty($result) && (float) $result != 0) {
					KLog::log('Calculation '.$calculationId.' is set as a date limit ('.$side.') of question '.$this->id.', but returned '.var_export($result, true).', which is not a date. The limit is ignored.', 'warning');
				}

				return $day;

		}

		return null;

	}

	/**
	 * A date there is, within the limits. Nothing picked is always fine.
	 *
	 * @inheritDoc
	 */
	function isValidValue($value) {

		if ($this->isEmptySelection($value)) {
			return true;
		}

		if (ConfigboxDatesHelper::isDate($value) === false) {
			return KText::sprintf('"%s" is not a date.', is_scalar($value) ? $value : gettype($value));
		}

		return parent::isValidValue($value);

	}

	/**
	 * A date outside its limits by now stops the checkout, unless the question is set to let it through.
	 *
	 * @inheritDoc
	 */
	function getCheckoutIssue($selection) {

		// Nothing stored is the default: it stops the checkout
		if (isset($this->calendar_blocks_checkout) && (string) $this->calendar_blocks_checkout === '0') {
			return '';
		}

		$validity = $this->isValidValue($selection);

		return ($validity === true) ? '' : (string) $validity;

	}

	function isValueTooLow($value) {
		$day = $this->isEmptySelection($value) ? null : date('Y-m-d', $this->getComparableValue($value));
		$minimum = ($day === null) ? null : $this->getMinimumValue();
		return ($minimum !== null && $day < $minimum);
	}

	function isValueTooHigh($value) {
		$day = $this->isEmptySelection($value) ? null : date('Y-m-d', $this->getComparableValue($value));
		$maximum = ($day === null) ? null : $this->getMaximumValue();
		return ($maximum !== null && $day > $maximum);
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

	/**
	 * The default date - unless it lies outside the limits by now: with a limit counted from today, every
	 * fixed default gets there one day. A calculated limit is not asked, its questions are not answered yet.
	 */
	function getInitialValue() {

		if ($this->prefill_on_init != 1 || !$this->default_value) {
			return null;
		}

		$day = ConfigboxDatesHelper::getDay($this->default_value);
		$minimum = ($this->calendar_validation_type_min === 'calculated') ? null : $this->getMinimumValue();
		$maximum = ($this->calendar_validation_type_max === 'calculated') ? null : $this->getMaximumValue();

		if (($minimum !== null && $day < $minimum) || ($maximum !== null && $day > $maximum)) {
			return null;
		}

		return KenedoTimeHelper::getNormalizedTime($this->default_value, 'datetime');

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
