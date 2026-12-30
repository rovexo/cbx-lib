<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Records;

use Rovexo\CbxCore\Framework\Errors\SystemException;
use Rovexo\CbxCore\Framework\Mvc\Model;

/**
 * The records of a model's child model that belong to a record: a product's pages, a page's questions.
 */
class ChildRecords
{
    /**
     * @return Model|null Null for a model without a child model
     * @throws SystemException when the model declares its child model without a usable foreign key. "No children" would
     *                         leave them behind without a word
     */
    public function getModel(Model $parent): ?Model
    {
        $name = (string) $parent->getChildModel();

        if ($name === '') {
            return null;
        }

        $child = Model::getModel($name);
        $foreignKey = (string) $parent->getChildModelForeignKey();

        if ($foreignKey === '') {
            throw SystemException::logged('Child model data of model ' . $parent::class . ' cannot be read due to a model misconfiguration. It has a child model class "' . $name . '", but no child model foreign key. Check method getChildModelForeignKey');
        }

        $properties = $child->getProperties();

        if (!isset($properties[$foreignKey])) {
            throw SystemException::logged('Child model data of model ' . $parent::class . ' cannot be read due to a model misconfiguration. Child model foreign key "' . $foreignKey . '" does not exist. Available property names are "' . \implode(',', \array_keys($properties)) . '" Check method getChildModelForeignKey');
        }

        return $child;
    }

    /**
     * @return list<object>
     */
    public function getRecords(Model $parent, Model $child, int $parentId): array
    {
        // The filter's name is asked of the model. A property whose list has no filter control calls it '', and a
        // filter without a name collects the whole table
        $records = $child->getRecords([$child->getCollectionFilterName((string) $parent->getChildModelForeignKey()) => $parentId]);

        return \is_array($records) ? \array_values($records) : [];
    }
}
