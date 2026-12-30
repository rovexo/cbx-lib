<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Compat\StoreCall;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Properties\Definitions\Settings;
use Rovexo\CbxCore\Framework\Properties\Forms\FieldTemplates;
use Rovexo\CbxCore\Framework\Properties\Listing\FilterConditions;
use Rovexo\CbxCore\Framework\Properties\Numbers\NumberNotation;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Pricing\PriceFormatter;
use stdClass;

use function array_map;
use function defined;
use function floor;
use function is_array;
use function is_callable;
use function is_float;
use function is_int;
use function is_numeric;
use function is_scalar;
use function is_string;
use function max;
use function number_format;
use function round;
use function rtrim;
use function strlen;
use function substr;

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
#[LegacyName('KenedoPropertyNumber')]
class NumberProperty extends KenedoProperty
{
    /**
     * True while values come from a program or the database (the entity API, MCP, a stored record): plain numbers with a
     * point, whatever the person's language is. New code calls NumberNotation::readPlainly().
     *
     * @var bool
     */
    public static $readPlainNumbers = false;

    /**
     * The definition's numbers, the presets of the `numberType` with it. See getNumberConfig().
     * @var array{numberType: string, decimals: int, min: int|float|null, max: int|float|null, signed: bool, nullable: bool, unit: string, symbol: bool|string, thousands: bool}|null
     */
    protected $numberConfig = null;

    /**
     * What was wrong with the last value read in, before it was turned into a number: 'not_number' (no figure in it at
     * all - "abc" would otherwise be stored as 0) or 'not_whole' (a fraction for a field without decimals - 12.5 would
     * otherwise be stored as 13). check() says so.
     *
     * @var string|null
     */
    protected $inputProblem = null;

    /**
     * The effective numeric configuration: the numberType preset with any explicitly-declared keys layered on.
     * @return array{numberType: string, decimals: int, min: int|float|null, max: int|float|null, signed: bool, nullable: bool, unit: string, symbol: bool|string, thousands: bool}
     */
    protected function getNumberConfig()
    {
        if ($this->numberConfig !== null) {
            return $this->numberConfig;
        }

        $presets = [
            'integer' => ['decimals' => 0, 'signed' => true, 'unit' => '', 'symbol' => false, 'min' => null, 'max' => null],
            'money' => ['decimals' => 2, 'signed' => false, 'unit' => '', 'symbol' => true, 'min' => null, 'max' => null],
            'percent' => ['decimals' => 2, 'signed' => false, 'unit' => '%', 'symbol' => false, 'min' => 0, 'max' => 100],
            'decimal' => ['decimals' => 2, 'signed' => true, 'unit' => '', 'symbol' => false, 'min' => null, 'max' => null],
        ];
        $type = Settings::of($this)->getText('numberType');
        $type = isset($presets[$type]) ? $type : 'decimal';
        $preset = $presets[$type];

        $decimals = $this->getPropertyDefinition('decimals', $preset['decimals']);
        $unit = $this->getPropertyDefinition('unit', $preset['unit']);
        $symbol = $this->getPropertyDefinition('symbol', $preset['symbol']);
        $min = $this->getPropertyDefinition('min', $preset['min']);
        $max = $this->getPropertyDefinition('max', $preset['max']);

        return $this->numberConfig = [
            'numberType' => $type,
            'decimals' => is_numeric($decimals) ? (int) $decimals : 0,
            'min' => is_numeric($min) ? $min + 0 : null,
            'max' => is_numeric($max) ? $max + 0 : null,
            'signed' => (bool) $this->getPropertyDefinition('signed', $preset['signed']),
            'nullable' => (bool) $this->getPropertyDefinition('nullable', false),
            'unit' => is_scalar($unit) ? (string) $unit : '',
            'symbol' => is_string($symbol) ? $symbol : (bool) $symbol,
            // Amounts are grouped by thousands in the language's way (de 1.234,50, en 1,234.50, fr 1 234,50);
            // whole numbers (counts, positions, ids) are not, unless the definition asks for it.
            'thousands' => (bool) $this->getPropertyDefinition('thousands', $type === 'money' || $type === 'decimal'),
        ];
    }

    /**
     * What came in as a number, but not rounded and with its sign: the caller can still see what was sent (a negative
     * for an unsigned field, which normalize() makes 0).
     * @param mixed $value
     * @return float
     */
    protected function rawNumeric($value)
    {
        return Cbx::get(NumberNotation::class)->read($value);
    }

    /**
     * Notes what is wrong with a value as it came in, before normalize() makes a number of it.
     * @param mixed $raw
     * @return void
     */
    protected function noteInputProblem($raw)
    {
        $this->inputProblem = null;

        if ($raw === null || $raw === '') {
            return;
        }

        if (!Cbx::get(NumberNotation::class)->hasFigure($raw)) {
            $this->inputProblem = 'not_number';
            return;
        }

        $number = $this->rawNumeric($raw);
        if ($this->getNumberConfig()['decimals'] === 0 && floor($number) !== $number) {
            $this->inputProblem = 'not_whole';
        }
    }

    /**
     * A plain stored number (5.000 from a DECIMAL column) in the notation the request is read in: the admin's.
     *
     * @param mixed $value
     * @return mixed
     * @see NumberNotation::writeForRequest()
     */
    public static function writeStoredForRequest($value)
    {
        return Cbx::get(NumberNotation::class)->writeForRequest($value);
    }

    public function getStoredValueAsRequestValue($value)
    {
        return Cbx::get(NumberNotation::class)->writeForRequest($value);
    }

    /**
     * A number as an admin typed it, in either notation, as a plain float.
     *
     * @param mixed  $value       A string from a form, or a number (returned as it is)
     * @param string $decimalMark The admin's decimal mark, '.' or ','
     * @return float
     * @see NumberNotation::read()
     */
    public static function readLocalizedNumber($value, $decimalMark = '.')
    {
        return Cbx::get(NumberNotation::class)->read($value, $decimalMark);
    }

    /**
     * Canonicalize a raw input to the stored value: rounded to `decimals`, sign-floored when unsigned.
     * @param mixed $value
     * @return int|float
     */
    protected function normalize($value)
    {
        $config = $this->getNumberConfig();
        $number = round($this->rawNumeric($value), max(0, $config['decimals']));

        if (!$config['signed'] && $number < 0) {
            $number = 0.0;
        }

        return $this->toStoredKind($number);
    }

    /**
     * @param int|float $number
     * @return int|float A whole number where the field has no decimals
     */
    protected function toStoredKind($number)
    {
        return ($this->getNumberConfig()['decimals'] > 0) ? (float) $number : (int) $number;
    }

    /**
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        parent::getDataFromRequest($data);

        $raw = $data->{$this->propertyName} ?? null;
        $this->noteInputProblem($raw);

        // Nothing sent is not zero: NULL tells initData() that the declared default applies, and store() to fill a
        // NOT NULL column. A value that is still NULL when it is stored becomes a number there.
        if ($raw === null) {
            $data->{$this->propertyName} = null;
            return;
        }

        // An empty text is a field that was in the form and was left empty
        if ($raw === '') {
            $data->{$this->propertyName} = $this->getNumberConfig()['nullable'] ? null : $this->toStoredKind($this->getNumberForEmpty());
            return;
        }

        $data->{$this->propertyName} = $this->normalize($raw);
    }

    /**
     * What a field that a person emptied is stored as, where it cannot be empty: 0, or the lowest number allowed.
     *
     * Where 0 is not allowed, the declared default if there is one: who empties "Days a connection lasts" wants the
     * usual 30 days, not the single day that is the lowest number.
     *
     * @return int|float
     */
    protected function getNumberForEmpty()
    {
        $min = $this->getNumberConfig()['min'];

        if ($min === null) {
            return 0;
        }

        $default = ($min > 0) ? $this->getPropertyDefinition('default') : null;

        return (is_numeric($default) && $default >= $min) ? $default + 0 : $min;
    }

    /**
     * @param stdClass $data
     * @return void
     */
    public function prepareForStorage(&$data)
    {
        $value = $data->{$this->propertyName} ?? null;
        if ($value === null) {
            return;
        }

        // A value that came through getDataFromRequest() is a number already (an int where there are no decimals,
        // so what was noted there stays); one that did not (the CLI, the entity API, an import) is noted here.
        if (!is_int($value) && !(is_float($value) && $this->getNumberConfig()['decimals'] > 0)) {
            $this->noteInputProblem($value);
        }

        if ($value === '') {
            $data->{$this->propertyName} = $this->getNumberConfig()['nullable'] ? null : $this->toStoredKind(0);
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
    public function check($data)
    {
        if (!parent::check($data)) {
            return false;
        }

        // Read once: the same property object checks the next record too
        $problem = $this->inputProblem;
        $this->inputProblem = null;
        $label = Settings::of($this)->getText('label');

        // Said as it is - not as "must be at least 4" for the 0 that "abc" would have become
        if ($problem === 'not_number') {
            throw KenedoValidationException::forProperty($this, KText::sprintf('The value for %s is not a number.', $label));
        }
        if ($problem === 'not_whole') {
            throw KenedoValidationException::forProperty($this, KText::sprintf('The value for %s must be a whole number.', $label));
        }

        $raw = $data->{$this->propertyName} ?? null;
        if (($raw === null || $raw === '') && !$this->isRequired()) {
            return true;
        }

        $config = $this->getNumberConfig();
        $value = $this->normalize($raw);

        // A negative is said in those words: where the field takes none, and where it starts at 0
        if ((!$config['signed'] && $this->rawNumeric($raw) < 0) || ($config['min'] !== null && $config['min'] >= 0 && $value < 0)) {
            throw KenedoValidationException::forProperty($this, KText::sprintf('The value for %s cannot be negative.', $label));
        }

        if ($config['min'] !== null && $value < $config['min']) {
            throw KenedoValidationException::forProperty($this, KText::sprintf('The value for %s must be at least %s.', $label, $config['min']));
        }
        if ($config['max'] !== null && $value > $config['max']) {
            throw KenedoValidationException::forProperty($this, KText::sprintf('The value for %s must be at most %s.', $label, $config['max']));
        }

        return true;
    }

    /**
     * @param object $record
     * @return string
     */
    public function getOutputValueFromRecordData($record)
    {
        // `listValue` (a callable) draws the list cell itself, as for a string or a join - a rating as stars.
        $callback = $this->getPropertyDefinition('listValue');
        if ($callback && is_callable($callback)) {
            return StoreCall::call($callback, $record);
        }

        $value = $record->{$this->propertyName} ?? null;
        if ($value === null) {
            return '';
        }

        $config = $this->getNumberConfig();
        $number = is_scalar($value) ? (float) $value : 0.0;

        if ($config['numberType'] === 'money') {
            // `currencyProperty` names the record's own currency column (an ISO code): an amount of a document in
            // another currency than the store's is shown in that one.
            $currencyProperty = Settings::of($this)->getText('currencyProperty');
            $currency = ($currencyProperty !== '') ? ($record->{$currencyProperty} ?? '') : '';
            if (is_string($currency) && $currency !== '') {
                return hsc(Cbx::get(PriceFormatter::class)->formatIn($number, $currency, $config['decimals']));
            }

            return cbprice($number, $config['symbol'] === true, false, $config['decimals']);
        }

        $symbol = (is_string($config['symbol']) && $config['symbol'] !== '') ? $config['symbol'] . ' ' : '';

        return $symbol . Cbx::get(NumberNotation::class)->write($number, $config['decimals'], $config['thousands']) . $config['unit'];
    }

    /**
     * Filter by exact numeric match / IN() (never LIKE — a number substring-match is meaningless).
     * @param array<string, mixed> $filters
     * @return string[]
     */
    public function getWheres($filters)
    {
        $wheres = [];

        foreach ($filters as $filterName => $value) {
            // No number to choose from is no filter
            if (!$this->filterNameApplies($filterName) || $value === []) {
                continue;
            }

            $wheres[] = Cbx::get(FilterConditions::class)->writeNumber(
                (string) $this->getTableAlias(),
                (string) $this->getTableColumnName(),
                is_array($value) ? array_map($this->readFilterNumber(...), $value) : $this->readFilterNumber($value)
            );
        }

        return $wheres;
    }

    /**
     * @param mixed $value
     * @return int|float
     */
    protected function readFilterNumber($value)
    {
        return $this->toStoredKind(Cbx::get(NumberNotation::class)->readFilter($value));
    }

    /**
     * The value as the form shows it: the admin's decimal mark, thousands grouped where the field
     * groups them, the decimals it has (a money field always shows its two). '' for no value.
     *
     * @return string
     */
    public function getFormValue()
    {
        $value = $this->data->{$this->propertyName} ?? null;
        if (!is_numeric($value)) {
            return is_scalar($value) ? (string) $value : '';
        }

        $config = $this->getNumberConfig();
        $decimals = $config['decimals'];

        // Show the decimals the value has, up to what the column keeps (4), at least the field's
        // own for money (2) - 12.5 is not shown as 12.5000, and 0.0125 does not become 0.01.
        if ($config['numberType'] !== 'integer') {
            $fraction = rtrim(substr(number_format((float) $value, 4, '.', ''), -4), '0');
            $decimals = max(($config['numberType'] === 'money') ? $decimals : 0, strlen($fraction));
        }

        return Cbx::get(NumberNotation::class)->write((float) $value, $decimals, $config['thousands']);
    }

    /**
     * The number field's own template (tmpl/number.php); a customization's number.php or string.php wins.
     * @return string|null
     */
    protected function getAdminTemplateFile()
    {
        $templates = Cbx::get(FieldTemplates::class);

        return $templates->findOfStore('number') ?? $templates->findOfStore('string') ?? $templates->find('number');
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
    public function getDefaultDataType()
    {
        // Signedness is NOT derived from the `signed` config: that flag governs form validation, and most money
        // columns here are deliberately signed because discounts, price overrides and import adjustments go negative.
        // A column that really is unsigned says so with an explicit 'dataType'.
        return ($this->getNumberConfig()['numberType'] === 'integer') ? 'int' : 'decimal(20,4)';
    }
}
