<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Listing;

use KenedoPlatform;

/**
 * The condition of a list's filter: SQL for one column and the value somebody chose or typed.
 */
class FilterConditions
{
    /**
     * @param string $table The table's alias in the query
     * @param mixed $value A number is compared, a list is any of its values, a text is searched for
     */
    public function write(string $table, string $column, mixed $value): string
    {
        $place = '`' . $table . '`.`' . $column . '`';

        if (\is_array($value)) {
            return $place . ' IN (' . $this->writeList($value) . ')';
        }

        if (\is_numeric($value)) {
            return $place . " = '" . $this->escape($value) . "'";
        }

        return $place . " LIKE '%" . $this->escape($value) . "%'";
    }

    /**
     * For a column of texts, also where the text looks like a number: a text is searched for, a list is any of its texts.
     */
    public function writeText(string $table, string $column, mixed $value): string
    {
        $place = '`' . $table . '`.`' . $column . '`';

        if (!\is_array($value)) {
            return $place . " LIKE '%" . $this->escape($value) . "%'";
        }

        $texts = \array_map(fn (mixed $text): string => "'" . $this->escape($text) . "'", $value);

        return $place . ' IN (' . (($texts === []) ? 'NULL' : \implode(',', $texts)) . ')';
    }

    /**
     * @param int|float|array<array-key, int|float> $value
     */
    public function writeNumber(string $table, string $column, int|float|array $value): string
    {
        $place = '`' . $table . '`.`' . $column . '`';

        if (!\is_array($value)) {
            return $place . ' = ' . $value;
        }

        return $place . ' IN (' . (($value === []) ? 'NULL' : \implode(',', $value)) . ')';
    }

    /**
     * For a column that holds several keys with commas between them: the records that have a key, or any of several.
     * A key is found as a whole, never as a part of another one.
     *
     * @return string '' for no key at all
     */
    public function writeHasKey(string $table, string $column, mixed $keys): string
    {
        $place = '`' . $table . '`.`' . $column . '`';
        $finds = \array_map(fn (mixed $key): string => "FIND_IN_SET('" . $this->escape($key) . "', " . $place . ')', \is_array($keys) ? $keys : [$keys]);

        return ($finds === []) ? '' : '(' . \implode(' OR ', $finds) . ')';
    }

    /**
     * @param array<array-key, mixed> $values
     * @return string None of them finds nothing
     */
    protected function writeList(array $values): string
    {
        $written = \array_map(fn (mixed $value): string => \is_numeric($value) ? (string) $value : "'" . $this->escape($value) . "'", $values);

        return ($written === []) ? 'NULL' : \implode(',', $written);
    }

    protected function escape(mixed $value): string
    {
        return (string) KenedoPlatform::getDb()->getEscaped(\is_scalar($value) ? (string) $value : '');
    }

    /**
     * @param string $filterName A field's name, or a table's alias (or a model's name), a dot and a column
     * @return array{string|null, string|null} Table and column; null where the name says none
     */
    public function read(string $filterName, string $fieldName, string $table, string $column): array
    {
        if (!\str_contains($filterName, '.')) {
            return ($filterName === $fieldName) ? [$table, $column] : [null, null];
        }

        $parts = \explode('.', $filterName);

        return [$parts[0], $parts[1]];
    }
}
