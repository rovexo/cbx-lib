<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Compat\StoreCall;
use Rovexo\CbxCore\Framework\Errors\FrameworkException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Properties\Definitions\Settings;
use Rovexo\CbxCore\Framework\Properties\Listing\FilterConditions;
use Rovexo\CbxCore\Framework\Properties\Numbers\NumberNotation;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\ColumnValues;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function array_map;
use function defined;
use function in_array;
use function is_array;
use function is_callable;
use function is_numeric;
use function is_scalar;
use function is_string;
use function max;
use function mb_strlen;
use function mb_substr;
use function str_replace;

defined('CB_VALID_ENTRY') or die();

/**
 * A field for a text of up to 255 characters. With `stringType` it holds a number, a price or a time as a text: the way
 * older definitions say it, new ones take the `number` type.
 */
#[LegacyName('KenedoPropertyString')]
class StringProperty extends KenedoProperty
{
    /**
     * How many suffixed candidates to try before giving up.
     *
     * A ceiling rather than an open loop: if a hundred variants of a value are all taken, something
     * is wrong with the data and hammering the database further will not fix it.
     */
    public const COPY_SUFFIX_ATTEMPTS = 100;

    /**
     * What the text is, from the definition's `stringType`: 'string', 'number', 'price', 'time' or 'stringOrNumber'.
     * @return string
     */
    protected function getStringType()
    {
        return Settings::of($this)->getText('stringType') ?: 'string';
    }

    public function getStoredValueAsRequestValue($value)
    {
        return in_array($this->getStringType(), ['number', 'price', 'stringOrNumber'], true)
            ? Cbx::get(NumberNotation::class)->writeForRequest($value)
            : $value;
    }

    /**
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        parent::getDataFromRequest($data);

        $type = $this->getStringType();
        $value = $data->{$this->propertyName} ?? null;
        $notation = Cbx::get(NumberNotation::class);

        if ($type === 'stringOrNumber' && is_string($value)) {
            $number = str_replace($notation->getMark(), '.', $value);
            $data->{$this->propertyName} = is_numeric($number) ? $number : $value;
        }

        if ($type === 'price' && in_array($value, [null, '', false], true)) {
            $data->{$this->propertyName} = 0;
        }

        // Stored with a point and without thousands separators, whatever the language
        if (($type === 'number' || $type === 'price') && !empty($value)) {
            $data->{$this->propertyName} = (string) $notation->read($value);
        }
    }

    /**
     * @param stdClass $data
     * @return void
     */
    public function prepareForStorage(&$data)
    {
        $value = $data->{$this->propertyName} ?? null;

        // An empty number or price is stored as zero
        if (in_array($this->getStringType(), ['number', 'price'], true)) {
            $data->{$this->propertyName} = $value ?: 0;
            return;
        }

        // A text field whose definition says 'nullable' => true: the form posts '' for NULL and for '' alike, so a save
        // that changed nothing must keep what the row holds - NULL stays NULL, '' stays '' (no-op-save, the order and
        // quote forms). Only for an existing record stored in the model's own table.
        if ($value === '' && $this->getPropertyDefinition('nullable') === true && !$this->getPropertyDefinition('storeExternally')
            && $this->model && !$this->usesValueCallbacks() && $this->isStoredNull($data)) {
            $data->{$this->propertyName} = null;
        }
    }

    /**
     * @param object $data The record being stored
     * @return bool Whether the record's column holds NULL now (false for a new record)
     */
    protected function isStoredNull($data)
    {
        $id = $this->readRecordId($data);

        return $id !== 0 && Cbx::get(ColumnValues::class)->isNull($this->model->getTableName(), $this->propertyName, $this->model->getTableKey(), $id);
    }

    /**
     * @param object $data
     * @return int 0 for a new record
     */
    protected function readRecordId($data)
    {
        $id = $data->{$this->model->getTableKey()} ?? 0;

        return is_scalar($id) ? (int) $id : 0;
    }

    /**
     * The stored text, escaped (see KenedoProperty::getTextCellContent()).
     *
     * @inheritDoc
     */
    public function getCellContentInListingTable($record)
    {
        return $this->getTextCellContent($record);
    }

    /**
     * @param object $record
     * @return string
     */
    public function getOutputValueFromRecordData($record)
    {
        // `listValue` (a callable) draws the list cell itself, as for a join - for a derived column
        // whose cell is more than its value (a badge, a button).
        $callback = $this->getPropertyDefinition('listValue');
        if ($callback && is_callable($callback)) {
            return StoreCall::call($callback, $record);
        }

        $type = $this->getStringType();
        $value = $record->{$this->propertyName} ?? null;

        // A price list shows a price in every row, a zero where none is entered
        if ($type === 'price') {
            return cbprice(is_scalar($value) ? (float) $value : 0.0);
        }

        if (!is_scalar($value)) {
            return '';
        }

        // Storage always has the point, people see their own decimal mark
        $isNumber = $type === 'number' || $type === 'time' || ($type === 'stringOrNumber' && is_numeric($value));
        $text = $isNumber ? Cbx::get(NumberNotation::class)->writeMark((string) $value) : (string) $value;

        return $text . Settings::of($this)->getText('unit');
    }

    /**
     * @param array<string, mixed> $filters
     * @return string[]
     */
    public function getWheres($filters)
    {
        $conditions = Cbx::get(FilterConditions::class);
        $isNumber = in_array($this->getStringType(), ['number', 'price'], true);
        $wheres = [];

        foreach ($filters as $filterName => $value) {
            if (!$this->filterNameApplies($filterName)) {
                continue;
            }

            $table = (string) $this->getTableAlias();
            $column = (string) $this->getTableColumnName();
            $wheres[] = $isNumber
                ? $conditions->writeNumber($table, $column, $this->readFilterNumbers($value))
                : $conditions->writeText($table, $column, $value);
        }

        return $wheres;
    }

    /**
     * @param mixed $value
     * @return float|array<array-key, float>
     */
    protected function readFilterNumbers($value)
    {
        $notation = Cbx::get(NumberNotation::class);

        return is_array($value) ? array_map($notation->readFilter(...), $value) : $notation->readFilter($value);
    }

    /**
     * Plain string columns are unified at varchar(255). Not wider: utf8mb4 charges 4 bytes per
     * character, so a varchar(1000) column costs 4000 bytes of the 65535-byte row limit, and the wide
     * tables (questions, users, answers) exhaust that long before every column is converted. Narrower
     * widths survive where they must - an indexed column cannot be widened past InnoDB's key limit -
     * and those carry an explicit 'dataType'.
     *
     * A numerically-typed field is no longer a flavour of string: use the 'number' or 'money'
     * property type, which carry the right column type of their own.
     *
     * @return string
     */
    public function getDefaultDataType()
    {
        return 'varchar(255)';
    }

    /**
     * Derives a value that will not collide when the record is copied.
     *
     * Declare 'unique' => true on a property whose column carries a UNIQUE index. Copying such a
     * record would otherwise fail with a raw "Duplicate entry 'EUR' for key 'code'" - an error that
     * names an index and leaves the operator to work out which field on the form that was.
     *
     * Copying is then only allowed if the definition also says how to make the value distinct:
     *
     *   'unique' => true, 'copySuffix' => true       // "Autumn Sale" -> "Autumn Sale (1)"
     *   'unique' => true, 'copySuffix' => function($value, $attempt) { return $value.'-'.$attempt; }
     *
     * Without 'copySuffix' the copy is refused, and that is often the right answer: a currency code
     * is ISO 4217, and "EUR (1)" is not a currency. Better to say so than to invent one.
     *
     * @param string $key
     * @param object $data
     * @return mixed
     * @throws FrameworkException if the value is unique and no distinct one can be produced
     */
    public function getValueForCopy($key, $data)
    {
        $value = parent::getValueForCopy($key, $data);

        // Nothing to disambiguate - an empty value is not what a UNIQUE index is usually guarding,
        // and inventing "(1)" out of nothing would be worse than letting the database decide.
        if (!$this->getPropertyDefinition('unique', false) || !is_scalar($value) || $value === '') {
            return $value;
        }

        $value = (string) $value;
        $label = $this->getLabelOrName();
        $suffixMaker = $this->getCopySuffixMaker();

        if ($suffixMaker === null) {
            throw new FrameworkException(KText::sprintf(
                'This record cannot be copied because the %s has to stay unique, and there is no rule for '
                .'making a copy\'s %s different. Create a new record instead.',
                $label,
                $label
            ), KenedoProperty::ERROR_COPY_NOT_POSSIBLE);
        }

        for ($attempt = 1; $attempt <= self::COPY_SUFFIX_ATTEMPTS; $attempt++) {
            $candidate = $this->fitToMaxLength($this->addSuffix($suffixMaker, $value, $attempt), $value, $attempt);

            if ($this->isValueFree($candidate)) {
                return $candidate;
            }
        }

        throw new FrameworkException(
            KText::sprintf('Could not find a free %s for the copy - every variant of "%s" is already taken.', $label, $value),
            KenedoProperty::ERROR_COPY_NOT_POSSIBLE
        );
    }

    /**
     * The callable that turns a value plus an attempt number into a candidate, or NULL when the
     * definition does not allow copying a unique value at all.
     *
     * @return callable|null
     */
    protected function getCopySuffixMaker()
    {
        $suffix = $this->getPropertyDefinition('copySuffix', null);

        if (is_callable($suffix)) {
            return $suffix;
        }

        return ($suffix === true) ? static fn (string $value, int $attempt): string => $value.' ('.$attempt.')' : null;
    }

    /**
     * @param callable $suffixMaker
     * @param string $value
     * @param int $attempt
     * @return string
     */
    protected function addSuffix($suffixMaker, $value, $attempt)
    {
        $made = StoreCall::call($suffixMaker, $value, $attempt);

        return is_scalar($made) ? (string) $made : '';
    }

    /**
     * Keeps a candidate within the column, shortening the ORIGINAL rather than the suffix - the
     * suffix is the part that makes it unique, so truncating that would defeat the exercise.
     *
     * @param string $candidate
     * @param string $value
     * @param int $attempt
     * @return string
     */
    protected function fitToMaxLength($candidate, $value, $attempt)
    {
        $maxLength = (int) Settings::of($this)->getText('maxLength');
        $suffixMaker = $this->getCopySuffixMaker();

        if ($maxLength <= 0 || mb_strlen($candidate) <= $maxLength || $suffixMaker === null) {
            return $candidate;
        }

        $overflow = mb_strlen($candidate) - $maxLength;

        return $this->addSuffix($suffixMaker, mb_substr($value, 0, max(0, mb_strlen($value) - $overflow)), $attempt);
    }

    /**
     * Whether the column has no row holding this value yet.
     *
     * @param string $candidate
     * @param int|string|null $excludeId The record being edited: it must not collide with itself
     * @return bool
     */
    protected function isValueFree($candidate, $excludeId = null)
    {
        $table = $this->model->getTableName();

        return !$table || Cbx::get(ColumnValues::class)->isFree($table, (string) $this->getTableColumnName(), $candidate, $this->model->getTableKey(), (int) $excludeId);
    }

    /**
     * Validates the property, and for a 'unique' one also that the value is actually still free.
     *
     * Without this the only thing standing between a duplicate and the operator is the database, and
     * what comes back from there is "Duplicate entry 'EUR' for key 'code'" wrapped in a system error -
     * an index name where a field name should be, and an instruction to contact support for something
     * the operator can fix by typing a different value. Checking here puts the message on the field.
     *
     * @param object $data
     * @return bool
     */
    public function check($data)
    {
        if (!parent::check($data)) {
            return false;
        }

        // An empty value is not what a UNIQUE index usually guards, and 'required' is the key that
        // governs emptiness - reporting it here too would put two errors on one field.
        $value = $data->{$this->propertyName} ?? null;
        if (!$this->getPropertyDefinition('unique', false) || !is_scalar($value) || $value === '') {
            return true;
        }

        if ($this->isValueFree((string) $value, $this->readRecordId($data))) {
            return true;
        }

        throw KenedoValidationException::forProperty($this, KText::sprintf(
            'Another record already uses the %s "%s". It has to be unique, so please choose a different one.',
            $this->getLabelOrName(),
            (string) $value
        ));
    }

    /**
     * @return string
     */
    protected function getLabelOrName()
    {
        return Settings::of($this)->getText('label') ?: $this->propertyName;
    }
}
