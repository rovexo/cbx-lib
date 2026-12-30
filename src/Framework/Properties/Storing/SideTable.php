<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Storing;

use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\EmptyValueSql;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;

/**
 * The values of fields that are kept in a table beside the model's own: a store's fields on a core record, mostly.
 */
class SideTable
{
    public function __construct(protected Database $database, protected EmptyValueSql $emptyValue, protected SchemaReader $schema)
    {
    }

    /**
     * No value and the empty text are the same: an untouched field of a form posts '', and a number's column refuses
     * it. Every field of the model is written, also those that do not apply to the record, so a refusal here would
     * keep the whole record from being stored.
     *
     * @param mixed $value null or '' for no value: the column's own default where it takes no NULL
     */
    public function write(SideColumn $place, int|string $recordId, mixed $value): void
    {
        if ($value === null || $value === '') {
            $this->put($place, $recordId, $this->emptyValue->get($place->table, $place->column), []);

            return;
        }

        $this->put($place, $recordId, ':value', ['value' => $this->toText($value)]);
    }

    /**
     * The value of a copy: as the first record has it, the empty text too.
     *
     * @param mixed $value null for no value
     * @param mixed $default The definition's own, for a column that takes no NULL
     * @return bool false: there is no value, no default, and the column takes no NULL. Nothing is written
     */
    public function writeCopy(SideColumn $place, int|string $recordId, mixed $value, mixed $default): bool
    {
        $refusesNull = $value === null && $this->refusesNull($place);
        $value ??= $refusesNull ? $default : null;

        if ($value !== null) {
            $this->put($place, $recordId, ':value', ['value' => $this->toText($value)]);

            return true;
        }

        $empty = $this->emptyValue->get($place->table, $place->column);

        if ($refusesNull && $empty === 'NULL') {
            return false;
        }

        $this->put($place, $recordId, $empty, []);

        return true;
    }

    /**
     * Takes the record's row away, and with it the values of all its fields there.
     */
    public function delete(SideColumn $place, int|string $recordId): void
    {
        $this->database->run('DELETE FROM `' . $place->table . '` WHERE `' . $place->key . '` = :id', ['id' => (string) $recordId]);
    }

    /**
     * @param string $value SQL
     * @param array<string, string> $values What it stands for
     */
    protected function put(SideColumn $place, int|string $recordId, string $value, array $values): void
    {
        $this->database->run(
            'INSERT INTO `' . $place->table . '` SET `' . $place->column . '` = ' . $value . ', `' . $place->key . '` = :id
            ON DUPLICATE KEY UPDATE `' . $place->column . '` = ' . $value,
            $values + ['id' => (string) $recordId]
        );
    }

    protected function refusesNull(SideColumn $place): bool
    {
        foreach ($this->schema->getColumns($place->table) as $name => $column) {
            if (\strcasecmp((string) $name, $place->column) === 0) {
                return (\array_change_key_case((array) $column)['null'] ?? 'YES') === 'NO';
            }
        }

        return false;
    }

    protected function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
