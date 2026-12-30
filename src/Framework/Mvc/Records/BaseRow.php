<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Records;

use Rovexo\CbxCore\Framework\Errors\SystemException;
use Rovexo\CbxCore\Framework\Mvc\Model;
use Rovexo\CbxCore\Framework\Properties\Property;
use stdClass;

/**
 * The row of a record in its model's own table: which columns its properties have there, and what goes into them.
 */
class BaseRow
{
    /**
     * @param array<string, Property> $properties
     * @throws SystemException when a property names a column the record says nothing about
     */
    public function forStoring(Model $model, array $properties, object $data): stdClass
    {
        $row = new stdClass();

        foreach ($properties as $property) {
            foreach ($this->getColumns($model, $property, $data) as $column) {
                $value = $data->{$column};

                // Not sent is null. A column that cannot be null gets the property's default then, or what is empty
                // for its type; the connection is strict and would refuse the row
                if ($value === null && !$property->getNullable()) {
                    $default = $property->getPropertyDefinition('default', null);
                    $value = \is_scalar($default) ? $default : $this->getEmptyValue($property);
                }

                $row->{$column} = $value;
            }
        }

        return $row;
    }

    /**
     * @param array<string, Property> $properties
     * @param object                  $data The record that is copied, its primary key already cleared
     * @throws SystemException when a property names a column the record says nothing about
     */
    public function forCopying(Model $model, array $properties, object $data): stdClass
    {
        $row = new stdClass();

        foreach ($properties as $property) {
            foreach ($this->getColumns($model, $property, $data) as $column) {
                // Asked of the property: a unique value has to become another one, and only the property knows how
                $row->{$column} = $property->getValueForCopy($column, $data);
            }
        }

        return $row;
    }

    /**
     * What a column gets when nothing is said about it: the default the property declares, else null where the column
     * may be null, else what is empty for its type. The declared default comes first because a type can call itself
     * nullable where the column is not.
     */
    public function getDefault(Property $property): bool|float|int|string|null
    {
        $default = $property->getPropertyDefinition('default', null);

        if (\is_scalar($default)) {
            return $default;
        }

        return $property->getNullable() ? null : $this->getEmptyValue($property);
    }

    protected function getEmptyValue(Property $property): int|string
    {
        return \preg_match('/int|decimal|float|double/i', (string) $property->getDataType()) === 1 ? 0 : '';
    }

    /**
     * @return list<string>
     */
    protected function getColumns(Model $model, Property $property, object $data): array
    {
        $columns = \array_values($property->getDataKeysForBaseTable($data));

        foreach ($columns as $column) {
            if (!\property_exists($data, $column)) {
                throw SystemException::logged('Property ' . $model->getModelName() . ':' . $property->propertyName . ' says key "' . $column . '" is for base table, but is not set. Full data object is ' . \var_export($data, true));
            }
        }

        return $columns;
    }
}
