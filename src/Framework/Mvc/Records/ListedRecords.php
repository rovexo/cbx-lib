<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Records;

use Rovexo\CbxCore\Framework\Mvc\Model;
use Rovexo\CbxCore\Framework\Mvc\View;
use stdClass;

/**
 * The records in a list on another record's form (field type `childentries`): the answers of a question, the pictures of a
 * product. The field names the list's view and the filters that keep it to the records of its parent.
 */
class ListedRecords
{
    /**
     * @return Model|null The model of the records the view lists; null for a view without one
     */
    public function getModel(string $viewClass): ?Model
    {
        return View::getView($viewClass)->getDefaultModel();
    }

    /**
     * @param mixed           $viewFilters As the field's definition has them: a list of `filterName` and `filterValueKey`
     * @param object          $parent      Has the values the filters ask for
     * @param int|string|null $parentId    Counts for `id`, for a parent that has another one by now; null: as the record says
     *
     * @return list<stdClass> None without a filter that has a value: nothing to filter by would mean every record there is
     */
    public function find(Model $model, mixed $viewFilters, object $parent, int|string|null $parentId = null): array
    {
        $filters = [];

        foreach (\is_array($viewFilters) ? $viewFilters : [] as $filter) {
            $name = \is_array($filter) ? ($filter['filterName'] ?? null) : null;
            $key = \is_array($filter) ? ($filter['filterValueKey'] ?? null) : null;

            if (!\is_string($name) || !\is_string($key)) {
                continue;
            }

            $value = ($key === 'id' && $parentId !== null) ? $parentId : ($parent->$key ?? null);

            if (!\is_scalar($value)) {
                return [];
            }

            $filters[$name] = \is_int($value) ? $value : (string) $value;
        }

        $records = ($filters === []) ? [] : $model->getRecords($filters);

        return \is_array($records) ? \array_values($records) : [];
    }
}
