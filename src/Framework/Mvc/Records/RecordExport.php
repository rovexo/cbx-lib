<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Records;

use Rovexo\CbxCore\Framework\Compat\NewNames;
use Rovexo\CbxCore\Framework\Errors\SystemException;
use Rovexo\CbxCore\Framework\Mvc\Model;
use stdClass;

/**
 * A record with everything that belongs to it, as a product transfer packs it.
 */
class RecordExport
{
    public function __construct(protected ChildRecords $children)
    {
    }

    /**
     * @return stdClass modelName, record, childRecords (exports of their own), and by property name: propertyChildEntries,
     *                  propertyFilePaths, references; childProperties names the lists the record has, also empty ones,
     *                  so that an import can tell "none" from "not known"
     * @throws SystemException when there is no such record
     */
    public function get(Model $model, int $id): stdClass
    {
        $record = $model->getRecord($id);

        if (!$record) {
            throw SystemException::logged('Cannot export ' . $model::class . ' ID ' . $id . ' - no such record.');
        }

        $export = new stdClass();

        // The class under the namespace, also where a store's class stands in for it. What reads an export takes the
        // name from before the namespaces as well
        $export->modelName = NewNames::ofCore($model);
        $export->record = $record;
        $export->childRecords = $this->getChildren($model, $id);
        $export->propertyChildEntries = [];
        $export->propertyFilePaths = [];
        $export->references = [];
        $export->childProperties = [];

        foreach ($model->getProperties() as $property) {
            $name = $property->propertyName;

            if ($property->getTransferChildRelation() !== null) {
                $export->childProperties[] = $name;
            }

            $entries = $property->getPropertyChildTransferItems($record);

            if (!empty($entries)) {
                $export->propertyChildEntries[$name] = $entries;
            }

            $files = $property->getPropertyFilePaths($record);

            if (!empty($files)) {
                $export->propertyFilePaths[$name] = $files;
            }

            // Where the property points to. Whether the import finds that record in the package or by its name is
            // decided there
            $reference = $property->getExportReference($record);

            if ($reference !== null) {
                if (isset($reference['model']) && \is_string($reference['model'])) {
                    $reference['model'] = NewNames::ofCore($reference['model']);
                }

                $export->references[$name] = $reference;
            }
        }

        return $export;
    }

    /**
     * @return list<object>
     */
    protected function getChildren(Model $model, int $id): array
    {
        $child = $this->children->getModel($model);

        if ($child === null) {
            return [];
        }

        $exports = [];

        foreach ($this->children->getRecords($model, $child, $id) as $record) {
            // The model's own method: a store's model may add to it
            $exports[] = $child->getExportData((int) $record->{$child->getTableKey()});
        }

        return $exports;
    }
}
