<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Records;

use KLog;
use Rovexo\CbxCore\Framework\Mvc\Model;
use Rovexo\CbxCore\Framework\Properties\Property;

/**
 * The ORDER BY of a list of records, from the sort instructions `KenedoModel::getRecords()` takes.
 *
 * An instruction names a property of the model, or `table alias.column` of a joined model's.
 */
class SortClauses
{
    public function __construct(protected SortDirection $direction)
    {
    }

    /**
     * @param array<int|string, mixed> $instructions `[['propertyName' => 'title', 'direction' => 'DESC'], ...]`, or one
     *                                               instruction by itself
     * @param array<string, Property>  $properties   The model's properties by name
     * @return list<string> Column and direction, e.g. `products.title ASC`
     */
    public function get(Model $model, array $instructions, array $properties): array
    {
        // One instruction by itself is the form from before a list could be sorted by several columns
        if (isset($instructions['propertyName'])) {
            $instructions = [$instructions];
        }

        $clauses = [];

        foreach ($instructions as $instruction) {
            $name = \is_array($instruction) ? ($instruction['propertyName'] ?? '') : '';

            if (!\is_string($name) || $name === '') {
                KLog::log('Misconfigured ordering instructions found. Model is ' . $model::class . '. Ordering instructions were ' . \var_export($instructions, true), 'error');
                continue;
            }

            $columns = $this->getColumns($name, $properties);

            if ($columns !== []) {
                $last = \array_pop($columns) . ' ' . $this->direction->of($instruction['direction'] ?? null);
                \array_push($clauses, ...$columns, ...[$last]);
            }
        }

        return $clauses;
    }

    /**
     * @param array<string, Property> $properties
     * @return list<string> What to sort by, the last one in the direction asked for; empty: this cannot be sorted by
     */
    protected function getColumns(string $name, array $properties): array
    {
        if (\str_contains($name, '.')) {
            [$table, $column] = \explode('.', $name);

            return [$this->quote($table) . '.' . $this->quote($column)];
        }

        $property = $properties[$name] ?? null;

        if ($property === null) {
            return [];
        }

        if ($property->getType() === 'join') {
            return $this->getColumnsOfJoin($property);
        }

        $column = $this->getColumnOf($property);

        // 'sortExpression' (SQL, {column} is the property's column): for a list that shows something else than the
        // column holds, a label or a title. Rows without a value come last, whichever way it sorts.
        $expression = $property->getPropertyDefinition('sortExpression', '');

        if (!\is_string($expression) || $expression === '') {
            return [$column];
        }

        $expression = '(' . \str_replace('{column}', $column, $expression) . ')';

        return [$expression . ' IS NULL', $expression];
    }

    /**
     * A join is sorted by what its list shows: the joined model's property named in `propNameDisplay`.
     *
     * @return list<string> Empty for a joined model without a table
     */
    protected function getColumnsOfJoin(Property $property): array
    {
        $parentName = $property->getPropertyDefinition('modelClass');
        $parent = Model::getModel(\is_string($parentName) ? $parentName : '');

        if ((string) $parent->getTableName() === '') {
            return [];
        }

        $displayed = $property->getPropertyDefinition('propNameDisplay');

        return [$this->getColumnOf($parent->getProperties()[\is_string($displayed) ? $displayed : ''])];
    }

    protected function getColumnOf(Property $property): string
    {
        return $property->getTableAlias() . '.' . $property->getTableColumnName();
    }

    /**
     * A name as part of a statement: it can come from the address of a list.
     */
    protected function quote(string $name): string
    {
        return '`' . \str_replace('`', '``', $name) . '`';
    }
}
