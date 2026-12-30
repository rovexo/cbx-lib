<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Storing;

use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\DatabaseException;

/**
 * Asks what a table holds in one column, for a field that is about to be stored.
 */
class ColumnValues
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @return bool Whether the row holds NULL there; no for a column the table does not have
     */
    public function isNull(string $table, string $column, string $key, int $id): bool
    {
        $sql = 'SELECT ' . $this->quote($column) . ' IS NULL FROM ' . $this->quote($table) . ' WHERE ' . $this->quote($key) . ' = :id';

        try {
            return $this->database->getValue($sql, ['id' => $id]) === '1';
        } catch (DatabaseException) {
            return false;
        }
    }

    /**
     * @param int $exceptId The record being stored: it may keep its own value. 0 for a new one
     */
    public function isFree(string $table, string $column, string $value, string $key, int $exceptId = 0): bool
    {
        $sql = 'SELECT COUNT(*) FROM ' . $this->quote($table) . ' WHERE ' . $this->quote($column) . ' = :value';
        $values = ['value' => $value];

        if ($exceptId !== 0) {
            $sql .= ' AND ' . $this->quote($key) . ' <> :id';
            $values['id'] = $exceptId;
        }

        return (int) $this->database->getValue($sql, $values) === 0;
    }

    /**
     * @return string|null null also for a record that is not there
     */
    public function get(SideColumn $place, int $recordId): ?string
    {
        return $this->database->getValue(
            'SELECT ' . $this->quote($place->column) . ' FROM ' . $this->quote($place->table) . ' WHERE ' . $this->quote($place->key) . ' = :id',
            ['id' => $recordId]
        );
    }

    public function set(SideColumn $place, int $recordId, ?string $value): void
    {
        $this->database->run(
            'UPDATE ' . $this->quote($place->table) . ' SET ' . $this->quote($place->column) . ' = :value WHERE ' . $this->quote($place->key) . ' = :id',
            ['value' => $value, 'id' => $recordId]
        );
    }

    protected function quote(string $name): string
    {
        return $this->database->quoteName($name);
    }
}
