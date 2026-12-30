<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Records;

use Rovexo\CbxCore\Framework\Mvc\Model;
use Rovexo\CbxCore\Framework\Properties\Property;

/**
 * The statements a model reads its records with, put together from what each of its properties brings: the columns it
 * reads, the tables it joins, the conditions of the filters that name it.
 */
class RecordQuery
{
    public function __construct(protected SortClauses $sorting)
    {
    }

    /**
     * @param array<string, Property> $properties The model's properties by name
     * @param array<int, string>      $limits     Conditions on what the reader may see (`KenedoModel::getAccessWheres()`)
     * @return string The statement for one record
     */
    public function forOne(Model $model, array $properties, int $id, array $limits): string
    {
        $alias = '`' . $model->getModelName() . '`';
        $conditions = [$alias . '.`' . $model->getTableKey() . '` = ' . $id, ...\array_values($limits)];

        return $this->getSelection($model, $properties) . "\n\nWHERE " . \implode(' AND ', $conditions);
    }

    /**
     * @param array<string, Property>      $properties   The model's properties by name
     * @param array<int|string, mixed>     $filters      As `KenedoModel::getRecords()` takes them
     * @param array<int, string>           $limits       Conditions on what the reader may see; no filter widens them
     * @param array<int|string, mixed>     $instructions How to sort; empty for a count
     * @param array<string, mixed>         $pagination   `start` and `limit`; empty or a limit of 0: all of them
     * @return string The statement for a list of records
     */
    public function forMany(Model $model, array $properties, array $filters, array $limits, array $instructions = [], array $pagination = []): string
    {
        $conditions = [];
        $groups = [];

        foreach ($properties as $property) {
            \array_push($conditions, ...\array_values($property->getWheres($filters)));
            \array_push($groups, ...\array_values($property->getGroupingColumnsForGetRecord()));
        }

        \array_push($conditions, ...\array_values($limits));
        $sorting = $instructions === [] ? [] : $this->sorting->get($model, $instructions, $properties);
        $sql = $this->getSelection($model, $properties);

        if ($conditions !== []) {
            $sql .= "\n\nWHERE " . \implode(' AND ', $conditions);
        }

        if ($groups !== []) {
            $sql .= "\n\nGROUP BY " . \implode(', ', \array_unique($groups));
        }

        if ($sorting !== []) {
            $sql .= "\n\nORDER BY " . \implode(', ', $sorting);
        }

        return $sql . $this->getLimit($pagination);
    }

    /**
     * @param array<string, Property> $properties
     */
    protected function getSelection(Model $model, array $properties): string
    {
        $columns = [];
        $joins = [];

        // Joins are named, and two properties may bring the same one: the later stands in the earlier's place
        foreach ($properties as $property) {
            $columns = \array_merge($columns, $property->getSelectsForGetRecord());
            $joins = \array_merge($joins, $property->getJoinsForGetRecord());
        }

        \asort($columns);

        $sql = "SELECT\n" . \implode(",\n", $columns) . "\n\nFROM `" . $model->getTableName() . '` AS `' . $model->getModelName() . '`';

        return $joins === [] ? $sql : $sql . "\n\n" . \implode("\n\n", $joins);
    }

    /**
     * @param array<string, mixed> $pagination
     */
    protected function getLimit(array $pagination): string
    {
        $limit = $pagination['limit'] ?? 0;
        $start = $pagination['start'] ?? 0;

        if (!\is_scalar($limit) || (int) $limit === 0) {
            return '';
        }

        return "\n\nLIMIT " . (\is_scalar($start) ? (int) $start : 0) . ', ' . (int) $limit;
    }
}
