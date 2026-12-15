<?php
defined('CB_VALID_ENTRY') or die();

/**
 * One thing a rule or a formula can read off a question: its answer, its entered value, its price,
 * a custom field, or - for a custom question type - a part of a composite selection (the width of
 * a dimensions question, the total of a quantities question).
 *
 * A question type declares the fields a rule can compare in ConfigboxQuestion::getRuleFields(), the
 * fields a formula can use as a number in ConfigboxQuestion::getCalcFields(), and reads either in
 * ConfigboxQuestion::getFieldValue(). Those declarations are the ONE place the vocabulary lives:
 * the rule editor and the formula editor list a question's fields from them, the generic question
 * condition and calc term evaluate and validate against them, product copy and transfer know from
 * them which values are answer ids, and the authoring API / MCP tools describe them to an assistant.
 *
 * The KIND decides how a stored condition value is compared, what the editor offers for it and how
 * the API describes it:
 *
 *   choice  - one of a fixed set of values (an answer id, a slot name, 'yes'/'no'). The editor lists
 *             one chip per choice plus "not answered"; operators are "is" / "is not".
 *   number  - compared numerically; a text input; all six operators.
 *   date    - compared by day (the stored value is a timestamp, the condition value a date string);
 *             a date input; all six operators.
 *   text    - compared as a string; a text input; "is" / "is not".
 *
 * A field that is about ONE ANSWER of the question (a per-answer quantity) is declared once per
 * answer with `answerId` set. The stored condition then carries `answerId` next to `field`, so
 * copy and transfer remap it like any other id without knowing the type.
 *
 * Plain value object - public properties, a constructor, no ceremony (the 2026-08-07 shapes idiom).
 *
 * @see ConfigboxQuestion::getRuleFields()
 * @see ConfigboxQuestion::getCalcFields()
 * @see ConfigboxQuestion::getFieldValue()
 * @see ConfigboxConditionQuestionProperty
 * @see ConfigboxCalcTermQuestionProperty
 */
class ConfigboxQuestionField {

	const KIND_CHOICE = 'choice';
	const KIND_NUMBER = 'number';
	const KIND_DATE   = 'date';
	const KIND_TEXT   = 'text';

	/** @var string What a stored condition or term names the field by. Stable forever - it is data. */
	public $key;

	/**
	 * @var string Localized label with ONE %s for the question title, e.g. 'Width of %s'. The chip in
	 *             the editor and the rule summary show exactly this, so it has to read as a sentence
	 *             subject: "Width of Glass panel is or above 2000".
	 */
	public $label;

	/** @var string One of the KIND_* constants */
	public $kind;

	/**
	 * @var array|null value => localized label, for KIND_CHOICE. For a field whose choices are the
	 *                 question's answers the keys are answer ids (see $choicesAreAnswers).
	 */
	public $choices;

	/**
	 * @var bool Whether the choice values are ANSWER IDS of this question. Product copy and transfer
	 *           remap the stored condition value through the answer id map when this is set, and
	 *           validation checks the value against the question's answer rows.
	 */
	public $choicesAreAnswers = false;

	/** @var string Label of the "not answered" choice (KIND_CHOICE only). Empty for the default wording. */
	public $emptyLabel = '';

	/**
	 * @var bool KIND_CHOICE only: offer the choices in a dropdown inside ONE chip instead of one chip per
	 *           choice. For a long list (the RAL colours, the outlet positions) a chip per value is no
	 *           list anyone can scan.
	 */
	public $selectInput = false;

	/** @var int|null For a field that is about one answer of the question: that answer's id */
	public $answerId;

	/**
	 * @var string Localized heading the editors group the field under. Fields with the same group
	 *             render together, in declaration order. Empty puts the field under the type's own
	 *             heading.
	 */
	public $group = '';

	/**
	 * @var string What the value means, for the API schema and the AI authoring surface. Written for a
	 *             machine reading the catalog, like a property's apiDescription.
	 */
	public $description = '';

	/**
	 * @param string $key
	 * @param string $label Localized, with %s for the question title
	 * @param string $kind One of the KIND_* constants
	 * @param array  $options Any of the public properties by name (choices, choicesAreAnswers, emptyLabel,
	 *                        selectInput, answerId, group, description)
	 */
	function __construct($key, $label, $kind, $options = array()) {

		$this->key = (string) $key;
		$this->label = (string) $label;
		$this->kind = (string) $kind;

		foreach ($options as $name => $value) {
			if (property_exists($this, $name)) {
				$this->$name = $value;
			}
			else {
				throw new InvalidArgumentException('ConfigboxQuestionField has no option "'.$name.'".');
			}
		}

	}

	/**
	 * A label for a field named after something else - a custom field's store label, a composite
	 * member, an answer title - put into a pattern such as '%s of %s', with the question-title
	 * placeholder kept for getTitle(): compose('%s of %s', 'Width') is 'Width of %s'.
	 *
	 * A percent sign in the name is escaped, so an admin's label "Discount %" does not turn into a
	 * format directive when the title is put in.
	 *
	 * @param string $pattern Localized, two %s: the name, then the question title
	 * @param string $name
	 * @return string The label for the constructor
	 */
	static function compose($pattern, $name) {
		return sprintf($pattern, str_replace('%', '%%', (string) $name), '%s');
	}

	/**
	 * The comparison operators that make sense for the kind.
	 *
	 * @return string[] operator => localized text
	 */
	function getOperators() {

		$all = array(
			'<'  => KText::_('is below'),
			'<=' => KText::_('is or below'),
			'==' => KText::_('is'),
			'!=' => KText::_('is not'),
			'>=' => KText::_('is or above'),
			'>'  => KText::_('is above'),
		);

		if ($this->kind === self::KIND_NUMBER || $this->kind === self::KIND_DATE) {
			return $all;
		}

		return array('==' => $all['=='], '!=' => $all['!=']);

	}

	/**
	 * @param string $operator
	 * @return bool
	 */
	function hasOperator($operator) {
		return array_key_exists((string) $operator, $this->getOperators());
	}

	/**
	 * The question title put into the label: "Width of Glass panel".
	 *
	 * @param string $questionTitle
	 * @return string
	 */
	function getTitle($questionTitle) {
		return (strpos($this->label, '%s') === false) ? $this->label : sprintf($this->label, $questionTitle);
	}

	/**
	 * Whether the given condition value is one this field can hold, for save-time validation.
	 * Answer membership is NOT checked here (it needs the database, see the question condition);
	 * an empty value is always fine - it means "not answered".
	 *
	 * @param mixed $value
	 * @return string|null A localized complaint, or null when the value is fine
	 */
	function getValueError($value) {

		if ($value === null || $value === '') {
			return null;
		}

		if (!is_scalar($value)) {
			return KText::sprintf('"%s" is not a value the field can be compared with.', gettype($value));
		}

		switch ($this->kind) {

			case self::KIND_NUMBER:
				if (!is_numeric($value)) {
					return KText::sprintf('"%s" is not a number.', $value);
				}
				break;

			case self::KIND_DATE:
				if (strtotime((string) $value) === false) {
					return KText::sprintf('"%s" is not a date.', $value);
				}
				break;

			case self::KIND_CHOICE:
				if (!$this->choicesAreAnswers && is_array($this->choices) && !array_key_exists((string) $value, $this->choices)) {
					return KText::sprintf('"%s" is not one of the values the field can hold.', $value);
				}
				break;

		}

		return null;

	}

	/**
	 * Whether a value read off the question (via getFieldValue) satisfies the condition.
	 *
	 * An EMPTY condition value means "not answered": "is" holds when the question has no value, "is
	 * not" when it has one. An empty question value against a real condition value fails "is" and
	 * every ordering, and satisfies "is not". Both present: compared per kind - numbers as numbers
	 * (the old version_compare() got '2.5' against '2.10' wrong), dates by day, everything else as
	 * strings.
	 *
	 * @param mixed  $isValue     What the question holds, as getFieldValue() returned it (null = nothing)
	 * @param string $operator    One of the six operators
	 * @param mixed  $shouldValue The condition's value, as stored ('' = not answered)
	 * @return bool
	 */
	function matches($isValue, $operator, $shouldValue) {

		$operator = (string) $operator;
		$isEmpty = ($isValue === null || $isValue === '');
		$shouldEmpty = ($shouldValue === null || $shouldValue === '');

		if ($shouldEmpty) {
			if ($operator === '==') {
				return $isEmpty;
			}
			if ($operator === '!=') {
				return !$isEmpty;
			}
			return false;
		}

		if ($isEmpty) {
			return ($operator === '!=');
		}

		switch ($this->kind) {

			case self::KIND_NUMBER:
				return self::compare(floatval($isValue), floatval($shouldValue), $operator);

			case self::KIND_DATE:
				$is = is_numeric($isValue) ? (int) $isValue : strtotime((string) $isValue);
				$should = is_numeric($shouldValue) ? (int) $shouldValue : strtotime((string) $shouldValue);
				if ($is === false || $should === false) {
					return false;
				}
				// By day: a date question stores a day, and a condition names a day
				return self::compare(strtotime(date('Y-m-d', $is)), strtotime(date('Y-m-d', $should)), $operator);

			default:
				$same = (strcmp((string) $isValue, (string) $shouldValue) === 0);
				if ($operator === '==') {
					return $same;
				}
				if ($operator === '!=') {
					return !$same;
				}
				// An ordering on a text field - stored by an older editor - falls back to numbers
				return self::compare(floatval($isValue), floatval($shouldValue), $operator);

		}

	}

	/**
	 * Compares two numbers the way an admin means it: values that differ only by float noise are the
	 * same number. A derived value (an area from mm², a length converted through inches) rarely lands
	 * on the exact float the admin typed - 8 ft computed through millimetres is 7.999999999999998 -
	 * and without the tolerance "is or above 8" fails on exactly 8.
	 *
	 * @param float|int $a
	 * @param float|int $b
	 * @param string $operator
	 * @return bool
	 */
	static function compare($a, $b, $operator) {

		$a = (float) $a;
		$b = (float) $b;

		$same = (abs($a - $b) <= 1e-9 * max(1.0, abs($a), abs($b)));

		switch ($operator) {
			case '<':  return !$same && $a < $b;
			case '<=': return $same || $a < $b;
			case '==': return $same;
			case '!=': return !$same;
			case '>=': return $same || $a > $b;
			case '>':  return !$same && $a > $b;
		}

		return false;

	}

	/**
	 * The human-readable form of a stored condition value: an answer's title for an answer id, the
	 * choice label for a choice, a localized number, or the value itself.
	 *
	 * @param mixed $value The stored condition value
	 * @return string
	 */
	function getValueLabel($value) {

		if ($value === null || $value === '') {
			return ($this->emptyLabel !== '') ? $this->emptyLabel : KText::_('not answered');
		}

		if ($this->kind === self::KIND_CHOICE) {
			if (is_array($this->choices) && array_key_exists((string) $value, $this->choices)) {
				return (string) $this->choices[(string) $value];
			}
			// An answer that no longer exists, or a value the type stopped offering
			return KText::sprintf('[unknown value %s]', $value);
		}

		if ($this->kind === self::KIND_NUMBER && is_numeric($value)) {
			return str_replace('.', KText::_('DECIMAL_MARK', '.'), (string) $value);
		}

		return (string) $value;

	}

	/**
	 * The field as the authoring API and the MCP tools describe it to an assistant: everything
	 * needed to write a condition or a term on it without guessing.
	 *
	 * @param string $questionTitle
	 * @return array
	 */
	function describe($questionTitle) {

		$out = array(
			'field'       => $this->key,
			'title'       => $this->getTitle($questionTitle),
			'kind'        => $this->kind,
			'operators'   => array_keys($this->getOperators()),
			'description' => $this->description,
		);

		if ($this->answerId !== null) {
			$out['answerId'] = (int) $this->answerId;
		}

		if ($this->kind === self::KIND_CHOICE) {
			$out['choices'] = array();
			foreach ((array) $this->choices as $value => $label) {
				$out['choices'][] = array('value' => (string) $value, 'label' => (string) $label);
			}
			$out['choicesAreAnswerIds'] = $this->choicesAreAnswers;
		}

		return $out;

	}

	/**
	 * The JSON Schema fragment describing a condition value for this field, for the authoring API.
	 *
	 * @return array
	 */
	function getValueSchema() {

		switch ($this->kind) {

			case self::KIND_NUMBER:
				return array('type' => array('number', 'string'), 'description' => 'A number, or "" for "not answered".');

			case self::KIND_DATE:
				return array('type' => 'string', 'description' => 'A date (YYYY-MM-DD), or "" for "not answered".');

			case self::KIND_CHOICE:
				$schema = array('description' => 'One of the choices, or "" for "not answered".');
				if (is_array($this->choices)) {
					$schema['enum'] = array_merge(array_map('strval', array_keys($this->choices)), array(''));
				}
				return $schema;

			default:
				return array('type' => 'string', 'description' => 'The text to compare with, or "" for "not answered".');

		}

	}

}
