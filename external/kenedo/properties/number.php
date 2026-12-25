<?php
defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertyNumber — one configurable numeric type covering integers, decimals, money and percentages
 * (it replaces the former dedicated `integer` and `money` types).
 *
 * Declare a variant with `numberType`, which just sets sensible defaults you can still override per key:
 *
 *   ['type' => 'number']                                   // decimal, 2 dp   (the default variant)
 *   ['type' => 'number', 'numberType' => 'integer']        // whole number, no decimals
 *   ['type' => 'number', 'numberType' => 'money']          // 2 dp, base-currency symbol, unsigned
 *   ['type' => 'number', 'numberType' => 'percent']        // 2 dp, '%' unit, min 0 max 100
 *
 * Config keys (all optional; the numberType preset fills them, an explicit key wins):
 *   numberType  integer|decimal|money|percent   (default 'decimal')
 *   decimals    int   digits after the point (0 for integer)
 *   min / max   numeric range, validated in check()
 *   signed      bool  allow negatives (money/percent/integer default false, decimal true)
 *   nullable    bool  keep NULL for an empty value instead of coercing to 0/min
 *   unit        string  suffix appended on output (e.g. 'kg', '%')
 *   symbol      bool|string  money only: true => base-currency symbol, or an explicit symbol string
 *   thousands   bool  group integer digits on output with the localized thousands separator
 *
 * Storage: integer -> INT column; decimal/money/percent -> DECIMAL column. Values are normalized from the
 * localized decimal mark on input and stored with a dot, so the raw column value is always canonical.
 */
class KenedoPropertyNumber extends KenedoProperty {

	/** Resolved config for the chosen numberType, merged with explicit overrides. Computed once per object. */
	protected $numberConfig = null;

	/**
	 * The effective numeric configuration: the numberType preset with any explicitly-declared keys layered on.
	 * @return array {numberType, decimals, min, max, signed, nullable, unit, symbol, thousands}
	 */
	protected function getNumberConfig() {

		if ($this->numberConfig !== null) {
			return $this->numberConfig;
		}

		$type = $this->getPropertyDefinition('numberType', 'decimal');

		// Presets per variant.
		switch ($type) {
			case 'integer':
				$preset = array('decimals' => 0, 'signed' => true,  'unit' => '', 'symbol' => false, 'min' => null, 'max' => null);
				break;
			case 'money':
				$preset = array('decimals' => 2, 'signed' => false, 'unit' => '', 'symbol' => true,  'min' => null, 'max' => null);
				break;
			case 'percent':
				$preset = array('decimals' => 2, 'signed' => false, 'unit' => '%', 'symbol' => false, 'min' => 0,    'max' => 100);
				break;
			case 'decimal':
			default:
				$type = 'decimal';
				$preset = array('decimals' => 2, 'signed' => true,  'unit' => '', 'symbol' => false, 'min' => null, 'max' => null);
				break;
		}

		// Explicit declaration keys override the preset (only when actually present).
		$cfg = $preset;
		$cfg['numberType'] = $type;
		foreach (array('decimals', 'min', 'max', 'signed', 'unit', 'symbol') as $key) {
			$declared = $this->getPropertyDefinition($key, '__unset__');
			if ($declared !== '__unset__') {
				$cfg[$key] = $declared;
			}
		}
		$cfg['nullable'] = (bool) $this->getPropertyDefinition('nullable', false);
		// Amounts are grouped by thousands in the language's way (de 1.234,50, en 1,234.50, fr 1 234,50);
		// whole numbers (counts, positions, ids) are not, unless the definition asks for it.
		$cfg['thousands'] = (bool) $this->getPropertyDefinition('thousands', in_array($type, array('money', 'decimal'), true));

		$this->numberConfig = $cfg;
		return $cfg;
	}

	/** Normalize a raw input string to a canonical float|int, honouring the localized decimal mark. */
	/**
	 * Parse a raw input to a float, honouring the localized decimal mark and stripping grouping chars /
	 * symbols / units — but WITHOUT rounding or sign-flooring, so the caller can inspect the true value
	 * (e.g. detect a negative supplied to an unsigned field before normalize() would floor it).
	 * @param mixed $value
	 * @return float
	 */
	protected function rawNumeric($value) {
		return self::readLocalizedNumber($value, self::$readPlainNumbers ? '.' : KText::_('DECIMAL_MARK', '.'));
	}

	/**
	 * What was wrong with the last value read in (getDataFromRequest(), prepareForStorage()) before it was turned
	 * into a number: 'not_number' (no figure in it at all - "abc" would otherwise be stored as 0) or 'not_whole'
	 * (a fraction for a field without decimals - 12.5 would otherwise be stored as 13). check() says so.
	 *
	 * @var string|null
	 */
	protected $inputProblem = null;

	/**
	 * Notes what is wrong with a value as it came in, before normalize() makes a number of it.
	 * @param mixed $raw
	 */
	protected function noteInputProblem($raw) {

		$this->inputProblem = null;

		if ($raw === null || $raw === '' || is_int($raw) || is_float($raw)) {
			if (is_float($raw) && (int) $this->getNumberConfig()['decimals'] === 0 && floor($raw) != $raw) {
				$this->inputProblem = 'not_whole';
			}
			return;
		}

		if (!preg_match('/\d/', (string) $raw)) {
			$this->inputProblem = 'not_number';
			return;
		}

		$number = $this->rawNumeric($raw);
		if ((int) $this->getNumberConfig()['decimals'] === 0 && floor($number) != $number) {
			$this->inputProblem = 'not_whole';
		}
	}

	/**
	 * True while values come from a machine (the entity API, MCP, the stored record a partial update
	 * is seeded with): those are plain numbers with a decimal point, and a text that reads both ways
	 * ("1.500") must not be read in the admin's language as fifteen hundred. Set by
	 * ConfigboxEntityApiHelper around its request.
	 *
	 * @var bool
	 */
	public static $readPlainNumbers = false;

	/**
	 * A plain stored number (5.000 from a DECIMAL column) in the notation the request is read in: the admin's. Read in
	 * German as it is, 5.000 is five thousand - a request seeded from the stored record turned a tax class's 5 % into
	 * 5000 % (or "Out of range value") whenever a German admin saved a form that did not post that field.
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	public static function writeStoredForRequest($value) {
		if (self::$readPlainNumbers || !(is_string($value) || is_float($value) || is_int($value))) {
			return $value;
		}
		$text = is_float($value) ? rtrim(rtrim(number_format($value, 10, '.', ''), '0'), '.') : (string) $value;
		if (!preg_match('/^[-+]?\d+\.\d+$/', $text)) {
			return $value;
		}
		return str_replace('.', KText::_('DECIMAL_MARK', '.'), $text);
	}

	public function getStoredValueAsRequestValue($value) {
		return self::writeStoredForRequest($value);
	}

	/**
	 * A number as an admin typed it, in either notation, as a plain float - the same reading as the
	 * calculation matrix's (assets/javascript/calcmatrix.js, readNumber()):
	 *
	 *   - A text that can only be read one way is read that way, whatever the language: 1.234,50 and
	 *     12,5 are comma notation, 1,234.50 and 12.5 point notation.
	 *   - A text that reads both ways (1,960 or 1.960 - a decimal or a thousands number) takes the
	 *     decimal mark of the admin's language.
	 *   - Thousands separators are dropped; so are spaces, apostrophes (Swiss 1'234.50), currency
	 *     symbols and units.
	 *
	 * The bug this replaced swapped the language's mark for a point and kept every point: a German
	 * 1.234,50 became "1.234.50", which PHP reads as 1.234.
	 *
	 * @param mixed  $value       A string from a form, or a number (returned as it is)
	 * @param string $decimalMark The admin's decimal mark, '.' or ','
	 * @return float
	 */
	public static function readLocalizedNumber($value, $decimalMark = '.') {

		if (is_int($value) || is_float($value)) {
			return (float) $value;
		}

		$s = trim((string) $value);

		// Exponent form (1e-7, 1.5E+3): what PHP and spreadsheets write, always with a point.
		if (preg_match('/^[-+]?(\d+\.?\d*|\.\d+)e[-+]?\d+$/i', $s)) {
			return (float) $s;
		}

		// Everything that is not a digit, a mark or a sign: spaces, apostrophes, currency, units.
		$s = preg_replace('/[^0-9.,\-+]/', '', $s);

		if ($s === '' || !preg_match('/\d/', $s)) {
			return 0.0;
		}

		$asPoint = self::readInNotation($s, '.');
		$asComma = self::readInNotation($s, ',');

		if ($asPoint !== null && $asComma !== null) {
			return ($decimalMark === ',') ? $asComma : $asPoint;
		}
		if ($asPoint !== null) {
			return $asPoint;
		}
		if ($asComma !== null) {
			return $asComma;
		}

		// No reading fits (1.2.3, 12,34,5): the language's mark is the decimal one, the other one goes.
		$other = ($decimalMark === ',') ? '.' : ',';
		$s = str_replace($other, '', $s);
		$s = str_replace($decimalMark, '.', $s);
		$s = preg_replace('/\.(?=.*\.)/', '', $s);

		return (float) $s;
	}

	/**
	 * A cleaned text read with one decimal mark: thousands come in groups of three after a first
	 * group that does not start with 0 (0,123 or 1,23 is no thousands number).
	 *
	 * @param string $s
	 * @param string $mark '.' or ','
	 * @return float|null null when the text is no number in this notation
	 */
	protected static function readInNotation($s, $mark) {

		$group = ($mark === ',') ? '\.' : ',';
		$decimal = ($mark === ',') ? ',' : '\.';

		if (!preg_match('/^[-+]?(?:[1-9]\d{0,2}(?:'.$group.'\d{3})+|\d*)(?:'.$decimal.'\d+)?$/', $s)) {
			return null;
		}

		$plain = str_replace(($mark === ',') ? '.' : ',', '', $s);
		$plain = str_replace(',', '.', $plain);

		return is_numeric($plain) ? (float) $plain : null;
	}

	/** Canonicalize a raw input to the stored value: rounded to `decimals`, sign-floored when unsigned. */
	protected function normalize($value) {

		$cfg = $this->getNumberConfig();

		$raw = $this->rawNumeric($value);

		$num = ($cfg['decimals'] > 0) ? round($raw, (int) $cfg['decimals']) : (int) round($raw);

		if (!$cfg['signed'] && $num < 0) {
			$num = ($cfg['decimals'] > 0) ? 0.0 : 0;
		}

		return $num;
	}

	function getDataFromRequest(&$data) {

		parent::getDataFromRequest($data);

		$cfg = $this->getNumberConfig();
		$raw = isset($data->{$this->propertyName}) ? $data->{$this->propertyName} : null;

		// ABSENT IS NOT ZERO. The parent writes NULL when the request has no such key at all, and
		// that NULL is the framework's signal for "not supplied" - initData() reads it to decide
		// whether the declared default applies, and store() reads it to fill a NOT NULL column.
		// Coercing it to 0 here destroyed the signal before either could see it, so a number
		// property never got its declared default on a new record: an add form offered
		// `multiplicator` as 0 where the definition says 1, and `ai_rate_limit_per_hour` as 0
		// where it says 60. Nothing is lost by leaving it - a value that is still NULL at storage
		// time gets exactly this treatment from prepareForStorage() below.
		$this->noteInputProblem($raw);

		if ($raw === null) {
			$data->{$this->propertyName} = null;
			return true;
		}

		// An EMPTY STRING is different: the field was there and was submitted blank, which a
		// rendered form does for every field it shows. That keeps the old coercion.
		if ($raw === '') {
			if ($cfg['nullable']) {
				$data->{$this->propertyName} = null;
			}
			else {
				// Empty -> the range floor if a min is set, otherwise 0 (mirrors the old money/integer "empty is 0").
				$floor = ($cfg['min'] !== null) ? $cfg['min'] : 0;
				$data->{$this->propertyName} = ($cfg['decimals'] > 0) ? (float) $floor : (int) $floor;
			}
			return true;
		}

		$data->{$this->propertyName} = $this->normalize($raw);
		return true;
	}

	function prepareForStorage(&$data) {

		$cfg = $this->getNumberConfig();

		if (!isset($data->{$this->propertyName})) {
			return;
		}

		$value = $data->{$this->propertyName};

		// A value that came through getDataFromRequest() is a number already (an int where there are no decimals,
		// so what was noted there stays); one that did not (the CLI, the entity API, an import) is noted here.
		if (!is_int($value) && !(is_float($value) && $cfg['decimals'] > 0)) {
			$this->noteInputProblem($value);
		}

		if (($value === null || $value === '')) {
			if ($cfg['nullable']) {
				$data->{$this->propertyName} = null;
			}
			else {
				$data->{$this->propertyName} = ($cfg['decimals'] > 0) ? 0.0 : 0;
			}
			return;
		}

		$data->{$this->propertyName} = $this->normalize($value);
	}

	/**
	 * Range validation (min/max) on top of the base `required` check. Out-of-range values are rejected with a
	 * localized message rather than silently clamped/stored.
	 * @param object $data
	 * @return bool
	 */
	function check($data) {

		if (!parent::check($data)) {
			return false;
		}

		$cfg = $this->getNumberConfig();
		$raw = isset($data->{$this->propertyName}) ? $data->{$this->propertyName} : null;

		// What the value was before it became a number: text without a figure, or a fraction where only whole
		// numbers go. Said as it is - not as "must be at least 4" for the 0 that "abc" would have become.
		// Read once: the same property object checks the next record too.
		$problem = $this->inputProblem;
		$this->inputProblem = null;
		if ($problem === 'not_number') {
			throw KenedoValidationException::forProperty($this, KText::sprintf('The value for %s is not a number.', $this->getPropertyDefinition('label')));
		}
		if ($problem === 'not_whole') {
			throw KenedoValidationException::forProperty($this, KText::sprintf('The value for %s must be a whole number.', $this->getPropertyDefinition('label')));
		}

		// Empty + non-required is fine (base check already passed).
		if (($raw === null || $raw === '') && !$this->isRequired()) {
			return true;
		}

		// Reject a negative supplied to an UNSIGNED field with a clear message, rather than letting normalize()
		// silently floor it to 0 (which would then pass a min-0 check and hide the bad input).
		if (!$cfg['signed'] && $this->rawNumeric($raw) < 0) {
			throw KenedoValidationException::forProperty($this, KText::sprintf('The value for %s cannot be negative.', $this->getPropertyDefinition('label')));
		}

		$value = $this->normalize($raw);

		// A field that starts at 0 says what is wrong with a negative in those words.
		if ($cfg['min'] !== null && $cfg['min'] >= 0 && $value < 0) {
			throw KenedoValidationException::forProperty($this, KText::sprintf('The value for %s cannot be negative.', $this->getPropertyDefinition('label')));
		}

		if ($cfg['min'] !== null && $value < $cfg['min']) {
			throw KenedoValidationException::forProperty($this, KText::sprintf('The value for %s must be at least %s.', $this->getPropertyDefinition('label'), $cfg['min']));
		}
		if ($cfg['max'] !== null && $value > $cfg['max']) {
			throw KenedoValidationException::forProperty($this, KText::sprintf('The value for %s must be at most %s.', $this->getPropertyDefinition('label'), $cfg['max']));
		}

		return true;
	}

	function getOutputValueFromRecordData($record) {

		// `listValue` (a callable) draws the list cell itself, as for a string or a join - a rating as stars.
		$callback = $this->getPropertyDefinition('listValue');

		if ($callback && is_callable($callback)) {
			return call_user_func($callback, $record);
		}

		$cfg = $this->getNumberConfig();
		$value = $record->{$this->propertyName};

		if ($value === null) {
			return '';
		}

		// Money: use CB's price formatting (currency symbol, localized) and return early.
		if ($cfg['numberType'] === 'money') {

			// `currencyProperty` names the record's own currency column (an ISO code): an amount of a
			// document in another currency than the store's prints in that one.
			$currencyProperty = (string) $this->getPropertyDefinition('currencyProperty', '');
			if ($currencyProperty !== '' && !empty($record->{$currencyProperty})) {
				return hsc(ConfigboxCurrencyHelper::getFormattedIn($value, $record->{$currencyProperty}, (int) $cfg['decimals']));
			}

			$symbol = ($cfg['symbol'] === true);
			return cbprice($value, $symbol, false, (int) $cfg['decimals']);
		}

		// Format to the configured precision.
		$formatted = number_format(
			(float) $value,
			(int) $cfg['decimals'],
			KText::getDecimalSymbol(),
			$cfg['thousands'] ? KText::getDigitGroupingSymbol() : ''
		);

		// An explicit currency symbol string (money with a fixed symbol handled above; here for other types).
		if (is_string($cfg['symbol']) && $cfg['symbol'] !== '') {
			$formatted = $cfg['symbol'].' '.$formatted;
		}

		return $formatted.$cfg['unit'];
	}

	/**
	 * Filter by exact numeric match / IN() (never LIKE — a number substring-match is meaningless).
	 * @param array $filters
	 * @return string[]
	 */
	public function getWheres($filters) {

		$cfg = $this->getNumberConfig();
		$wheres = array();

		foreach ($filters as $filterName => $value) {

			if (!$this->filterNameApplies($filterName)) {
				continue;
			}

			$colRef = '`'.$this->getTableAlias().'`.`'.$this->getTableColumnName().'`';

			$cast = function($v) use ($cfg) {
				return ($cfg['decimals'] > 0) ? (float) $v : (int) $v;
			};

			if (is_array($value)) {
				if (empty($value)) {
					continue;
				}
				$nums = array();
				foreach ($value as $val) {
					$nums[] = $cast($val);
				}
				$wheres[] = $colRef.' IN ('.implode(',', $nums).')';
			}
			else {
				$wheres[] = $colRef.' = '.$cast($value);
			}
		}

		return $wheres;
	}

	/**
	 * The value as the form shows it: the admin's decimal mark, thousands grouped where the field
	 * groups them, the decimals it has (a money field always shows its two). '' for no value.
	 *
	 * @return string
	 */
	public function getFormValue() {

		$cfg = $this->getNumberConfig();
		$value = isset($this->data->{$this->propertyName}) ? $this->data->{$this->propertyName} : null;

		if ($value === null || $value === '' || !is_numeric($value)) {
			return ($value === null) ? '' : (string) $value;
		}

		$decimals = (int) $cfg['decimals'];

		// Show the decimals the value has, up to what the column keeps (4), at least the field's
		// own for money (2) - 12.5 is not shown as 12.5000, and 0.0125 does not become 0.01.
		if ($cfg['numberType'] !== 'integer') {
			$plain = rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.');
			$has = (strpos($plain, '.') === false) ? 0 : strlen(substr($plain, strpos($plain, '.') + 1));
			$decimals = ($cfg['numberType'] === 'money') ? max($decimals, $has) : $has;
		}

		return number_format((float) $value, $decimals, KText::getDecimalSymbol(), $cfg['thousands'] ? KText::getDigitGroupingSymbol() : '');
	}

	/** The number field's own template (tmpl/number.php); a customization's number.php or string.php wins. */
	protected function getAdminTemplateFile() {
		$regularFolder = KenedoPlatform::p()->getComponentDir('com_configbox').'/external/kenedo/properties/tmpl';
		$customFolder = KenedoPlatform::p()->getDirCustomization().'/properties/tmpl';
		foreach (array($customFolder.'/number.php', $customFolder.'/string.php', $regularFolder.'/number.php') as $file) {
			if (file_exists($file)) {
				return $file;
			}
		}
		return NULL;
	}


	/**
	 * The column type follows the numberType variant rather than being one size for all numbers.
	 *
	 * ConfigBox stores every monetary and decimal amount as decimal(20,4) - wide enough for the
	 * largest totals and precise enough for per-unit prices that get multiplied up - so that is the
	 * default for every non-integer variant. An 'integer' variant is a whole number and gets INT.
	 *
	 * A field whose column genuinely differs (a narrow percentage, an unsigned foreign key) carries
	 * an explicit 'dataType' in its property definition.
	 *
	 * @return string
	 */
	public function getDefaultDataType() {

		$config = $this->getNumberConfig();

		// Signedness is NOT derived from the `signed` config: that flag governs form validation,
		// and most money columns here are deliberately signed because discounts, price overrides
		// and import adjustments go negative. A column that really is unsigned says so with an
		// explicit 'dataType'.
		return ($config['numberType'] === 'integer') ? 'int' : 'decimal(20,4)';

	}

}
