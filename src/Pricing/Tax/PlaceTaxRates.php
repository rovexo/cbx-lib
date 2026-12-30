<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use KText;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Framework\Properties\Numbers\NumberNotation;
use Rovexo\CbxCore\Framework\Properties\Property;

/**
 * The tax rates a country, state, county or city has of its own, as its form and its record have them: for each tax
 * class a rate, a tax code, the tax's name and a second tax, each under <field>_tcr_<tax class id>. An empty rate is
 * none (the broader place's applies); 0 is a rate.
 */
class PlaceTaxRates
{
    public const TABLE = '#__cbx_tax_class_rates';

    /** Besides the rate and the code (migration 3.8.404) */
    public const EXTRAS = ['tax_name', 'tax2_name', 'tax2_rate', 'tax2_compound'];

    /** decimal(4,2) unsigned and decimal(5,3): what the columns hold */
    protected const HIGHEST_RATE = 99.99;
    protected const HIGHEST_SECOND_RATE = 99.999;

    /** What the name columns hold */
    protected const NAME_LENGTH = 64;

    public function __construct(protected TaxClasses $taxClasses, protected Database $database, protected SchemaReader $schema, protected NumberNotation $notation)
    {
    }

    /**
     * @return string country, state, county or city: what the field's definition says in `taxclasstype`
     */
    public static function getKindOf(Property $field): string
    {
        $kind = $field->getPropertyDefinition('taxclasstype');

        return \is_scalar($kind) ? (string) $kind : '';
    }

    /**
     * @return list<string> The names of all fields, tax class by tax class
     */
    public function getFieldNames(): array
    {
        $names = [];

        foreach (\array_keys($this->getTitles()) as $id) {
            foreach (['tax_rate', 'tax_code', ...self::EXTRAS] as $field) {
                $names[] = self::name($field, $id);
            }
        }

        return $names;
    }

    /**
     * @param object $place The place's data with the fields as they were entered
     * @return string|null What is wrong with them, for the person; null when they can be stored
     */
    public function findProblem(object $place): ?string
    {
        // All rates first, then the second ones: a second tax leans on a rate that is right
        foreach ($this->getTitles() as $id => $title) {
            $entered = self::read($place, 'tax_rate', $id);

            // A text like "none" must not pass: it would be read as 0, and the place would become tax-free
            if ($entered !== '' && !$this->isRate($entered, self::HIGHEST_RATE)) {
                return \sprintf(KText::_('TAX_RATE_NOT_A_RATE', 'The tax rate for %s has to be a number from 0 to 99.99. Leave it empty if this place has no rate of its own.'), $title);
            }
        }

        foreach ($this->getTitles() as $id => $title) {
            $entered = self::read($place, 'tax2_rate', $id);

            if ($entered !== '' && !$this->isRate($entered, self::HIGHEST_SECOND_RATE)) {
                return \sprintf(KText::_('TAX2_RATE_NOT_A_RATE', 'The second tax for %s has to be a number from 0 to 99.999, or empty for none.'), $title);
            }

            if ($entered !== '' && self::read($place, 'tax_rate', $id) === '') {
                return \sprintf(KText::_('TAX2_RATE_NEEDS_RATE', 'A second tax for %s needs a rate of this place\'s own beside it.'), $title);
            }
        }

        return null;
    }

    /**
     * Writes the rates of a place in the place of the ones it has. Belongs into the transaction that stores the place.
     *
     * @param string $kind country, state, county or city
     */
    public function store(string $kind, int $placeId, object $place): void
    {
        $column = $this->getColumn($kind);

        if ($placeId !== 0) {
            $this->database->run('DELETE FROM `' . self::TABLE . '` WHERE ' . $column . ' = :place', ['place' => $placeId]);
        }

        foreach (\array_keys($this->getTitles()) as $id) {
            $rate = $this->readRate($place, 'tax_rate', $id);
            $code = self::read($place, 'tax_code', $id);

            // Nothing entered for this tax class: no row
            if ($rate === null && $code === '') {
                continue;
            }

            // NULL is "a code, but no rate of its own"
            $values = ['tax_class_id' => $id, 'tax_rate' => $rate, 'tax_code' => $code] + ($this->hasExtras() ? $this->readExtras($place, $id, $rate !== null) : []);
            $columns = \implode(', ', \array_map(static fn (string $name): string => '`' . $name . '`', \array_keys($values)));

            $this->database->run(
                'INSERT INTO `' . self::TABLE . '` (' . $column . ', ' . $columns . ') VALUES (:place, :' . \implode(', :', \array_keys($values)) . ')',
                ['place' => $placeId] + $values
            );
        }
    }

    /**
     * @param string $prefix Put before each name in the result
     * @return list<string> What a query of places selects to have the fields
     */
    public function getSelects(string $prefix): array
    {
        $fields = $this->hasExtras() ? ['tax_rate', 'tax_code', ...self::EXTRAS] : ['tax_rate', 'tax_code'];
        $selects = [];

        foreach (\array_keys($this->getTitles()) as $id) {
            foreach ($fields as $field) {
                $selects[] = 'tcr_' . $id . '.' . $field . ' AS ' . $prefix . self::name($field, $id);
            }
        }

        return $selects;
    }

    /**
     * @param string $kind country, state, county or city
     * @param string $place The column with the place's id, as the query names it
     * @return array<string, string> Table alias => join
     */
    public function getJoins(string $kind, string $place): array
    {
        $joins = [];

        foreach (\array_keys($this->getTitles()) as $id) {
            $alias = 'tcr_' . $id;
            $joins[$alias] = 'LEFT JOIN `' . self::TABLE . '` AS ' . $alias . ' ON ' . $alias . '.tax_class_id = ' . $id . ' AND ' . $alias . '.' . $kind . '_id = ' . $place;
        }

        return $joins;
    }

    /**
     * @return array<string, float|int|string|null>
     */
    protected function readExtras(object $place, int $taxClassId, bool $hasRate): array
    {
        $second = $hasRate ? $this->readRate($place, 'tax2_rate', $taxClassId) : null;

        return [
            'tax_name' => $this->readName($place, 'tax_name', $taxClassId),
            'tax2_rate' => $second,
            'tax2_name' => ($second !== null) ? $this->readName($place, 'tax2_name', $taxClassId) : null,
            'tax2_compound' => ($second !== null && self::read($place, 'tax2_compound', $taxClassId)) ? 1 : 0,
        ];
    }

    protected function readName(object $place, string $field, int $taxClassId): ?string
    {
        $name = \mb_substr(self::read($place, $field, $taxClassId), 0, self::NAME_LENGTH);

        return ($name === '') ? null : $name;
    }

    /**
     * @return float|null Null where the field is empty or not there
     */
    protected function readRate(object $place, string $field, int $taxClassId): ?float
    {
        $entered = self::read($place, $field, $taxClassId);

        return ($entered === '') ? null : $this->toNumber($entered);
    }

    protected function isRate(string $entered, float $highest): bool
    {
        $rate = $this->toNumber($entered);

        return \preg_match('/\d/', $entered) === 1 && $rate >= 0 && $rate <= $highest;
    }

    /**
     * In the notation of the person's language.
     */
    protected function toNumber(string $entered): float
    {
        return $this->notation->read($entered, $this->notation->getMark());
    }

    protected function hasExtras(): bool
    {
        return $this->schema->hasColumn(self::TABLE, 'tax2_rate');
    }

    protected function getColumn(string $kind): string
    {
        return $this->database->quoteName($kind . '_id');
    }

    /**
     * @return array<int, string> Tax class id => title
     */
    protected function getTitles(): array
    {
        $titles = [];

        foreach ($this->taxClasses->getAll() as $taxClass) {
            $row = new Row($taxClass);
            $titles[$row->int('id')] = $row->string('title');
        }

        return $titles;
    }

    protected static function name(string $field, int $taxClassId): string
    {
        return $field . '_tcr_' . $taxClassId;
    }

    protected static function read(object $place, string $field, int $taxClassId): string
    {
        $value = $place->{self::name($field, $taxClassId)} ?? '';

        return \is_scalar($value) ? \trim((string) $value) : '';
    }
}
