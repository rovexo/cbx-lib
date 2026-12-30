<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Database\Schema;

/**
 * What to write into a column for "no value": NULL, or the column's own default where the column takes no NULL.
 *
 * Fields that keep their value in a table beside the model's own (`storeExternally`) are written one by one,
 * the empty ones too. Most of those columns take NULL. One that does not (`INT UNSIGNED NOT NULL DEFAULT 30`)
 * says with it that there is always a value: no value is the default again. NULL there made the database refuse
 * the statement, and with it the whole record: an API update with null for such a setting, or a post without it.
 *
 * A column without NULL and without a default gets NULL as before: the database says what is missing.
 *
 * What a table's columns are is asked once per request.
 */
class EmptyValueSql
{
    /** @var array<string, array<string, true>> Table => its columns that take no NULL and have a default */
    protected array $withDefault = [];

    public function __construct(protected SchemaReader $schema)
    {
    }

    /**
     * @param string $tableName With `#__` for the prefix
     * @return string SQL: NULL, or DEFAULT(`column`)
     */
    public function get(string $tableName, string $columnName): string
    {
        $this->withDefault[$tableName] ??= $this->readTable($tableName);

        return isset($this->withDefault[$tableName][strtolower($columnName)]) ? 'DEFAULT(`' . $columnName . '`)' : 'NULL';
    }

    /**
     * @return array<string, true>
     */
    protected function readTable(string $tableName): array
    {
        $columns = [];

        foreach ($this->schema->getColumns($tableName) as $name => $column) {
            $facts = array_change_key_case((array) $column);
            if (($facts['null'] ?? 'YES') === 'NO' && isset($facts['default'])) {
                $columns[strtolower((string) $name)] = true;
            }
        }

        return $columns;
    }
}
