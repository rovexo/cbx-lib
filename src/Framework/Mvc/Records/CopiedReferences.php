<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Records;

use Rovexo\CbxCore\Framework\Mvc\Model;
use Rovexo\CbxCore\Framework\Properties\Property;
use Rovexo\CbxCore\Framework\Properties\Types\CalculationOverrideProperty;
use Rovexo\CbxCore\Framework\Properties\Types\CalculationProperty;
use Rovexo\CbxCore\Framework\Properties\Types\ChildentriesProperty;
use Rovexo\CbxCore\Framework\Properties\Types\RuleProperty;

/**
 * After a copy: gives the new records rules and calculations of their own, which name the copied questions and
 * answers instead of the ones that were copied.
 */
class CopiedReferences
{
    public function __construct(protected ChildRecords $children, protected ListedRecords $listed)
    {
    }

    /**
     * @param int                             $recordId A record the copy made
     * @param array<string, array<int, int>>  $copyIds  Model name => id copied => id of the copy (`KenedoModel::$copyIds`)
     */
    public function rewrite(Model $model, int $recordId, array $copyIds): void
    {
        $record = $model->getRecord($recordId);

        if ($record === null) {
            return;
        }

        foreach ($model->getProperties() as $property) {
            if ($property instanceof RuleProperty) {
                $property->copyRule($record, $copyIds);
            } elseif ($property instanceof CalculationProperty) {
                $property->copyCalculation($record, $copyIds);
            } elseif ($property instanceof CalculationOverrideProperty) {
                $property->copyOverrides($record, $copyIds);
            } elseif ($property instanceof ChildentriesProperty) {
                $this->rewriteEntries($model, $property, $recordId, $copyIds);
            }
        }

        $child = $this->children->getModel($model);

        if ($child !== null) {
            $this->rewriteAll($child, $this->children->getRecords($model, $child, $recordId), $copyIds);
        }
    }

    /**
     * @param array<string, array<int, int>> $copyIds
     */
    protected function rewriteEntries(Model $model, Property $property, int $recordId, array $copyIds): void
    {
        // As the copy itself reads it. A list that was not copied has nothing here to find, but one without
        // `viewFilters` would find every record of its model
        if (!$property->getPropertyDefinition('copyWithParent', true)) {
            return;
        }

        $record = $model->getRecord($recordId);

        if (!$record) {
            return;
        }

        $viewClass = $property->getPropertyDefinition('viewClass');
        $entries = $this->listed->getModel(\is_string($viewClass) ? $viewClass : '');

        if ($entries !== null) {
            $this->rewriteAll($entries, $this->listed->find($entries, $property->getPropertyDefinition('viewFilters'), $record), $copyIds);
        }
    }

    /**
     * @param array<int|string, object>      $records
     * @param array<string, array<int, int>> $copyIds
     */
    protected function rewriteAll(Model $model, array $records, array $copyIds): void
    {
        foreach ($records as $record) {
            // The model's own method: some have more to rewrite than their properties know
            $model->copyRulesAndCalculations($record->{$model->getTableKey()}, $copyIds);
        }
    }
}
