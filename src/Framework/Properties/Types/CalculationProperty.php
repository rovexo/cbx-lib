<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Configurator\Calculations\CalculationNames;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Properties\Definitions\Settings;
use Rovexo\CbxCore\Framework\Properties\Links\Link;
use Rovexo\CbxCore\Framework\Properties\Links\LinkChoices;
use Rovexo\CbxCore\Framework\Properties\Links\LinkQuery;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\ColumnValues;
use Rovexo\CbxCore\Framework\Properties\Storing\SideColumn;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function array_column;
use function array_merge;
use function defined;
use function is_scalar;
use function strnatcmp;
use function usort;

defined('CB_VALID_ENTRY') or die();

/**
 * A calculation that gives a price, a weight, a limit: the record holds its ID.
 */
#[LegacyName('KenedoPropertyCalculation')]
class CalculationProperty extends KenedoProperty
{
    /**
     * @var array<int, string>|null The names of all calculations by their ids, for the cells of a list
     */
    protected $calculationNames = null;

    /**
     * @var object[]|null
     */
    protected $memoCalculations = null;

    /**
     * @return string[]
     */
    public function getStyleSheetUrls()
    {
        return [KenedoPlatform::p()->getUrlAssets() . '/css/properties/calculation.css'];
    }

    /**
     * @return string[]
     */
    public function getJsInitCallsOnce()
    {
        return ['configbox/properties/calculation::initOnce'];
    }

    /**
     * "No calculation" comes in as 0 and is stored as NULL.
     *
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        $sent = KRequest::getString($this->propertyName, null);

        $data->{$this->propertyName} = ($sent === '0') ? null : $sent;
    }

    /**
     * @param object $data
     * @return bool
     * @throws KenedoValidationException
     */
    public function check($data)
    {
        if ($this->isRequired() && $this->applies($data) && empty($data->{$this->propertyName})) {
            throw KenedoValidationException::forProperty($this, KText::sprintf('Field %s cannot be empty.', $this->getPropertyDefinition('label')));
        }

        return true;
    }

    /**
     * @return object[]|false The records to choose from; false where the linked model has no such method
     */
    public function getParentModelRecords()
    {
        $items = Cbx::get(LinkChoices::class)->getRecords(Link::of($this, $this->model));

        if ($items === null) {
            return false;
        }

        $sortItemsBy = Settings::of($this)->getText('dropdownOrdering');

        if ($sortItemsBy !== '') {
            usort($items, $this->getSorter($sortItemsBy));
        }

        return $items;
    }

    /**
     * @param string $key
     * @return \Closure(object, object): int
     */
    protected function getSorter($key)
    {
        return static fn (object $a, object $b): int => strnatcmp((string) ($a->$key ?? ''), (string) ($b->$key ?? ''));
    }

    /**
     * @param array<array-key, object> $items
     * @param string $groupKey
     * @return array<array-key, list<object>>
     */
    public function groupItems(&$items, $groupKey)
    {
        $groupedItems = [];

        foreach ($items as $item) {
            $groupedItems[$item->$groupKey][] = $item;
        }

        return $groupedItems;
    }

    /**
     * The calculation's name, typed by an employee: escaped text.
     *
     * @param object $record
     * @return string
     */
    public function getCellContentInListingTable($record)
    {
        return $this->getTextCellContent($record);
    }

    /**
     * @param object $record
     * @return string
     */
    public function getOutputValueFromRecordData($record)
    {
        $id = $record->{$this->propertyName} ?? null;

        if (!is_scalar($id) || !$id) {
            return '';
        }

        return $this->getCalculationNames()[(int) $id] ?? 'Calculation ' . $id . ' not found';
    }

    /**
     * @return array<int, string>
     */
    protected function getCalculationNames()
    {
        return $this->calculationNames ??= Cbx::get(CalculationNames::class)->get();
    }

    /**
     * @deprecated For field types of a store that extend this one. The names alone: getCalculationNames()
     * @return object[] The records of all calculations, by id
     */
    protected function getCalculations()
    {
        return $this->memoCalculations ??= array_column(KenedoModel::getModel('ConfigboxModelCalculations')->getRecords(), null, 'id');
    }

    /**
     * The calculation's name comes along as `<name>_display_value`, as with a join. A calculation's own links do not.
     *
     * @param string $selectAliasPrefix
     * @param string $selectAliasOverride
     * @return string[]
     */
    public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '')
    {
        $selects = parent::getSelectsForGetRecord($selectAliasPrefix, $selectAliasOverride);

        if ($this->getPropertyDefinition('isPseudoJoin')) {
            return $selects;
        }

        return array_merge($selects, Cbx::get(LinkQuery::class)->getSelects(Link::of($this, $this->model)->withNameOnly(), (string) $selectAliasPrefix, (string) $selectAliasOverride));
    }

    /**
     * @return string[]
     */
    public function getJoinsForGetRecord()
    {
        $joins = parent::getJoinsForGetRecord();

        if ($this->getPropertyDefinition('isPseudoJoin')) {
            return $joins;
        }

        $from = '`' . $this->getTableAlias() . '`.`' . $this->getTableColumnName() . '`';

        return array_merge($joins, Cbx::get(LinkQuery::class)->getJoins(Link::of($this, $this->model)->withNameOnly(), $from));
    }

    /**
     * @return array<array-key, mixed>
     */
    protected function getPossibleFilterValues()
    {
        $link = Link::of($this, $this->model);
        $choices = Cbx::get(LinkChoices::class);

        return ['all' => KenedoProperty::getFilterAllOptionLabel($this->getListLabel())]
            + $choices->getOptions($link, $choices->getRecords($link) ?? [], Settings::of($this)->getText('groupby'));
    }

    /**
     * Gives a copied record a copy of the original's calculation, which reads the copied questions.
     *
     * @param object $record The copy
     * @param array<string, array<int, int>> $copyIds
     * @return void
     */
    public function copyCalculation($record, $copyIds)
    {
        $calculationId = $record->{$this->propertyName} ?? null;

        if ($calculationId === null) {
            return;
        }

        /** @var \Rovexo\CbxCore\Configurator\Models\CalculationsModel $calculations */
        $calculations = KenedoModel::getModel('ConfigboxModelCalculations');
        $place = SideColumn::ofProperty($this, $this->model);

        Cbx::get(ColumnValues::class)->set(
            new SideColumn($place->table, $place->key, (string) $this->getTableColumnName()),
            (int) $record->{$this->model->getTableKey()},
            (string) (int) $calculations->copyAcrossProducts($calculationId, $copyIds)
        );
    }

    /**
     * @return string Foreign key into #__cbx_calculations.
     */
    public function getDefaultDataType()
    {
        return 'int unsigned';
    }

    /**
     * A calculation reference is optional: "no calculation assigned" is the normal state for most
     * of the fields that carry one, and NULL is how that is stored.
     *
     * @return bool
     */
    public function getDefaultNullable()
    {
        return true;
    }
}
