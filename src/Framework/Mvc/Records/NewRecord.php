<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Records;

use Exception;
use KLog;
use KRequest;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Mvc\Model;
use Rovexo\CbxCore\Framework\Properties\Property;

/**
 * What a record that is not stored yet starts with: the request's `prefill_<property>`, else the property's default.
 */
class NewRecord
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * Fills what the request did not carry.
     *
     * Not carried is null. 0, '0' and '' are values somebody sent, and they stay: a record sent with `published = 0`
     * is not published.
     *
     * @param object                  $data       As `KenedoModel::getDataFromRequest()` made it
     * @param array<string, Property> $properties The model's properties by name
     */
    public function fill(object $data, array $properties): void
    {
        foreach ($properties as $property) {
            $name = $property->propertyName;

            if (isset($data->{$name})) {
                continue;
            }

            $prefilled = KRequest::getString('prefill_' . $name);
            $data->{$name} = $prefilled ? $prefilled : $property->getPropertyDefinition('default', null);

            if ($data->{$name} && $property->getType() === 'join') {
                $this->addParent($data, $property);
            }
        }
    }

    /**
     * Adds what a stored record would carry along of the record it is joined with.
     */
    protected function addParent(object $data, Property $property): void
    {
        try {
            $parentName = $property->getPropertyDefinition('modelClass');
            $parent = Model::getModel(\is_string($parentName) ? $parentName : '');
            $key = $parent->getProperties()[$parent->getTableKey()];

            // The first of each is the property's own: its column, and the join to the parent's table
            $columns = \array_slice($property->getSelectsForGetRecord(), 1);
            $joins = \array_slice($property->getJoinsForGetRecord(), 1);
            $id = $data->{$property->propertyName};

            $row = $this->database->getRow(
                'SELECT ' . \implode(', ', $columns) . ' FROM ' . $parent->getTableName() . ' AS ' . $key->getTableAlias() . ' ' . \implode("\n", $joins)
                . ' WHERE ' . $key->getTableAlias() . '.' . $key->getSelectAlias() . ' = :id',
                ['id' => \is_scalar($id) ? $id : null]
            );

            foreach ($row ?? [] as $name => $value) {
                $data->{$name} = $value;
            }
        } catch (Exception $exception) {
            KLog::log('Experimental adding of parent data to initialized data failed. With error "' . $exception->getMessage() . '"', 'warning');
            KLog::log('stack trace was ' . $exception->getTraceAsString(), 'warning');
        }
    }
}
