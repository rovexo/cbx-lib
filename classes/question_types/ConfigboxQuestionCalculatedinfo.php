<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The stock "text with calculated values" question type: it tells the customer something and asks
 * nothing - the volume of the piece, its weight, the area to be painted.
 *
 * The question's text (`info_text`, rich text, per language) holds placeholders: `{result1}` for the
 * result of the calculation in `info_calculation_1`, `{result2}` for `info_calculation_2` and so on, and
 * `{weight}` for the weight of one piece as configured, each followed by its unit (`info_unit_1`, per
 * language). The page shows the values of the current
 * configuration and changes them with each selection (getDisplayValues(), configurator.js
 * processDisplayValues()).
 *
 * It never has a selection: it is never required, is in no overview, no cart and no order, and
 * takesSelection() says so to every client. Its rule decides whether it shows, as with any question.
 *
 * CUSTOMIZATION
 *  - more calculations: add a property `info_calculation_6` of type `calculation` (and
 *    `info_unit_6`, `info_decimals_6`) with model_property_customization/questions.php and the columns with an update
 *    script. The placeholder is `{result6}`; nothing else is needed.
 *  - other values, other formats: the event onConfigBoxGetDisplayValues.
 *  - markup: views/question_calculatedinfo/tmpl/default.php.
 *
 * @see ConfigboxQuestion::getDisplayValues()
 */
class ConfigboxQuestionCalculatedinfo extends ConfigboxQuestion {

	/** What shows in place of a value there is none for, or one the customer may not see */
	const NO_VALUE = '–';

	/** Decimal places at most when the question does not say how many */
	const MAX_DECIMALS = 4;

	/**
	 * @inheritDoc What the admin form hides for this type counts as off, whatever the columns say (a
	 * record written with SQL, an import): a required question nobody can answer would block the cart.
	 */
	function loadData() {

		if (parent::loadData() == false) {
			return false;
		}

		$this->required = 0;
		$this->show_in_overview = 0;
		$this->asproducttitle = 0;
		$this->prefill_on_init = 0;
		$this->behavior_on_activation = 'none';
		$this->behavior_on_inconsistency = 'deselect';
		$this->behavior_on_changes = 'silent';

		return true;

	}

	public function takesSelection() {
		return false;
	}

	function getInitialValue() {
		return null;
	}

	function isValidValue($value) {

		if ($this->isEmptySelection($value)) {
			return true;
		}

		return KText::_('CALCULATEDINFO_TAKES_NO_ANSWER', 'This question only shows information. It takes no answer.');

	}

	public function getSelectionFormatHint() {
		return 'Takes no selection: it only shows information. Read `displayText`.';
	}

	/** @inheritDoc There is no answer, price or weight to compare - only the custom fields. */
	public function getRuleFields() {
		return $this->getCustomFields();
	}

	/** @inheritDoc */
	public function getCalcFields() {
		return $this->getCustomFields();
	}

	/**
	 * The names of the question properties that hold a calculation for the text, by the number in their
	 * placeholder: 1 => 'info_calculation_1'. Read from the model, so a store's own are among them.
	 *
	 * @param bool $onlyColumns Only those stored in the questions table (for SQL)
	 * @return string[]
	 */
	public static function getCalculationProperties($onlyColumns = false) {

		$names = array();

		foreach (KenedoModel::getModel('ConfigboxModelQuestions')->getProperties() as $property) {
			if (preg_match('/^info_calculation_(\d+)$/', $property->propertyName, $match) == false) {
				continue;
			}
			if ($onlyColumns && $property->getPropertyDefinition('storeExternally', false)) {
				continue;
			}
			$names[(int) $match[1]] = $property->propertyName;
		}

		ksort($names);

		return $names;

	}

	/**
	 * The placeholders a text uses, without their braces.
	 *
	 * @param string $text
	 * @return string[]
	 */
	public static function getPlaceholders($text) {
		preg_match_all('/\{([a-z][a-z0-9_]*)\}/i', (string) $text, $matches);
		return array_values(array_unique($matches[1]));
	}

	/**
	 * The values of the text's placeholders, formatted for the customer.
	 *
	 * @param string[]|null $selections Selections keyed by question id; NULL for the live configuration
	 * @return string[] placeholder => plain text
	 */
	public function getDisplayValues($selections = NULL) {

		$selections = self::selectionsOrLive($selections) ?: array();
		$productId = (int) ConfigboxAssignmentsHelper::getProductIdForQuestion($this->id);
		$values = array();

		foreach (self::getCalculationProperties() as $number => $propertyName) {

			$calculationId = (int) ($this->$propertyName ?? 0);

			if ($calculationId) {
				$result = $this->calculate($calculationId, $productId, $selections);
				$values['result'.$number] = ConfigboxDatesHelper::isDateCalculation($calculationId)
					? $this->formatDate($result)
					: $this->formatValue($result, $this->{'info_decimals_'.$number} ?? null);
			}

		}

		if (in_array('weight', self::getPlaceholders($this->info_text ?? ''), true)) {
			$values['weight'] = $this->formatValue($this->getConfigurationWeight($productId, $selections), $this->info_decimals_weight ?? null);
		}

		KenedoObserver::triggerEvent('onConfigBoxGetDisplayValues', array(&$values, $this, $selections));

		return $values;

	}

	/**
	 * @inheritDoc The units the store chose: 'result1' => 'm³'. Values without one are not in it.
	 */
	public function getDisplayUnits() {

		$properties = array('weight' => 'info_unit_weight');

		foreach (array_keys(self::getCalculationProperties()) as $number) {
			$properties['result'.$number] = 'info_unit_'.$number;
		}

		$units = array();

		foreach ($properties as $key => $propertyName) {
			$unit = trim((string) ($this->$propertyName ?? ''));
			if ($unit !== '') {
				$units[$key] = $unit;
			}
		}

		return $units;

	}

	/**
	 * What stands between a value and its unit: nothing before a degree, minute or second sign (90°).
	 *
	 * @param string $unit
	 * @param string $space
	 * @return string
	 */
	protected static function getUnitSpace($unit, $space) {
		return preg_match('/^[°′″\'"](?!C|F)/u', $unit) ? '' : $space;
	}

	/**
	 * One calculation's result, or null when there is none, the customer may not see it (it gives a
	 * price away that is hidden from them) or the calculation fails: a line of information must not
	 * take the configurator down.
	 *
	 * @param int $calculationId
	 * @param int $productId
	 * @param string[] $selections
	 * @return mixed
	 */
	protected function calculate($calculationId, $productId, $selections) {

		if (ConfigboxCalculationPrices::mayShowResult($calculationId, $productId) == false) {
			return null;
		}

		try {
			return ConfigboxCalculation::calculate($calculationId, $this->id, null, $selections);
		}
		catch (Throwable $e) {
			KLog::log('Calculation '.$calculationId.' for the text of question '.$this->id.' failed: '.$e->getMessage(), 'error');
			return null;
		}

	}

	/**
	 * The weight of one piece as configured: the product's own and that of every question with a
	 * selection - the same sum as in the cart (ConfigboxModelCartposition::getPositionDetails()).
	 *
	 * @param int $productId
	 * @param string[] $selections
	 * @return float
	 */
	protected function getConfigurationWeight($productId, $selections) {

		$product = KenedoModel::getModel('ConfigboxModelProduct')->getProduct($productId);
		$weight = (float) $product->baseweight;

		foreach (array_keys($selections) as $questionId) {
			if (ConfigboxQuestion::questionExists($questionId)) {
				$weight += (float) ConfigboxQuestion::getQuestion($questionId)->getWeight($selections);
			}
		}

		return $weight;

	}

	/**
	 * The result of a calculation that returns a date, in the store's date format.
	 *
	 * @param mixed $value Timestamp, 0 for "no date yet"
	 * @return string
	 */
	protected function formatDate($value) {
		$date = ConfigboxDatesHelper::getFormatted($value);
		return ($date === '') ? self::NO_VALUE : $date;
	}

	/**
	 * A value in the notation of the customer's language. A text (a code calculation may return one)
	 * stays as it is.
	 *
	 * @param mixed $value
	 * @param int|string|null $decimals Decimal places; null or '' for as many as the value needs
	 * @return string
	 */
	protected function formatValue($value, $decimals) {

		if ($value === null || $value === '' || is_scalar($value) == false) {
			return self::NO_VALUE;
		}

		if (is_numeric($value) == false) {
			return (string) $value;
		}

		$value = (float) $value;

		if (is_finite($value) == false) {
			return self::NO_VALUE;
		}

		if ($decimals === null || $decimals === '') {
			$plain = number_format($value, self::MAX_DECIMALS, '.', '');
			$decimals = strlen(rtrim(substr($plain, strpos($plain, '.') + 1), '0'));
		}

		return number_format($value, (int) $decimals, KText::_('DECIMAL_MARK', '.'), KText::_('DIGIT_GROUPING_SYMBOL', ','));

	}

	/**
	 * The text with its values, as plain text - for clients that render no HTML.
	 *
	 * @param string[]|null $selections
	 * @return string
	 */
	public function getDisplayText($selections = NULL) {

		$text = (string) ($this->info_text ?? '');
		$text = preg_replace('#<br\s*/?>|</(p|div|li|h[1-6]|tr)>#i', "\n", $text);
		$text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

		$units = $this->getDisplayUnits();

		foreach ($this->getDisplayValues($selections) as $key => $value) {
			if (isset($units[$key])) {
				$value .= self::getUnitSpace($units[$key], ' ').$units[$key];
			}
			$text = str_replace('{'.$key.'}', $value, $text);
		}

		return trim(preg_replace('/\s*\n\s*/', "\n", $text));

	}

	/**
	 * An HTML text with each placeholder replaced by its value, wrapped so that the page can change it:
	 * `<span class="cb-display-value" data-display-value="result1">1.25</span>`, then its unit in a
	 * `<span class="cb-display-unit">`. In an attribute (a link's address) the bare value goes in, which
	 * stays as it was when the page was made.
	 *
	 * @param string $html
	 * @param string[] $values getDisplayValues()
	 * @param string[] $units getDisplayUnits()
	 * @return string
	 */
	public static function insertDisplayValues($html, array $values, array $units = array()) {

		$parts = preg_split('/(<[^>]*>)/', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE);

		foreach ($parts as $i => $part) {

			// Every second part is a tag
			$isTag = ($i % 2 == 1);

			$parts[$i] = preg_replace_callback('/\{([a-z][a-z0-9_]*)\}/i', function($match) use ($values, $units, $isTag) {

				$key = $match[1];

				if (array_key_exists($key, $values) == false) {
					return $match[0];
				}

				if ($isTag) {
					return hsc($values[$key]);
				}

				$out = '<span class="cb-display-value" data-display-value="'.hsc($key).'">'.hsc($values[$key]).'</span>';

				if (isset($units[$key])) {
					$out .= self::getUnitSpace($units[$key], "\u{00A0}").'<span class="cb-display-unit">'.hsc($units[$key]).'</span>';
				}

				return $out;

			}, $part);

		}

		return implode('', $parts);

	}

}
