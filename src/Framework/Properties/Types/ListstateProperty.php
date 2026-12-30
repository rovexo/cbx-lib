<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Compat\StoreCall;
use Rovexo\CbxCore\Framework\Properties\ListState;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use stdClass;

/**
 * A column of a list that says how a record stands, as a pill: nothing is stored and the form does not show it.
 * The definition's `state` is a function of the record that gives a ListState.
 *
 * A filter, for a state the database can tell: `addDropdownFilter`, `filterChoices` (a function that gives value => words)
 * and `filterWhere` (a function of the value and the table's alias that gives the condition, null for an unknown value).
 * `filterLabel` names the filter where the column's label would say the same as another one's.
 */
#[LegacyName('KenedoPropertyListstate')]
class ListstateProperty extends KenedoProperty
{
    /** Bootstrap's badge per state; a neutral one is plain text */
    protected const BADGES = [ListState::OK => 'text-bg-success', ListState::ATTENTION => 'text-bg-warning'];

    /** @return string */
    public function getStorageKind()
    {
        return 'layout';
    }

    /**
     * @param string $selectAliasPrefix
     * @param string $selectAliasOverride
     *
     * @return array<string>
     */
    public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '')
    {
        return [];
    }

    /**
     * @param object $data
     *
     * @return array<string>
     */
    public function getDataKeysForBaseTable($data)
    {
        return [];
    }

    /**
     * @param stdClass $data
     */
    public function getDataFromRequest(&$data): void
    {
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return array<string>
     */
    public function getWheres($filters)
    {
        $where = $this->getPropertyDefinition('filterWhere');
        $name = $this->getFilterName();
        $value = \is_string($name) ? ($filters[$name] ?? null) : null;
        $condition = (\is_callable($where) && \is_string($value) && $value !== '') ? StoreCall::call($where, $value, $this->getTableAlias()) : null;

        return \is_string($condition) ? [$condition] : [];
    }

    /**
     * @return array<string, string>
     */
    protected function getPossibleFilterValues()
    {
        $choices = $this->getPropertyDefinition('filterChoices');
        $label = $this->getPropertyDefinition('filterLabel');
        $options = ['all' => KenedoProperty::getFilterAllOptionLabel(\is_string($label) ? $label : (string) $this->getListLabel())];
        $values = \is_callable($choices) ? StoreCall::call($choices) : [];
        foreach (\is_array($values) ? $values : [] as $value => $words) {
            $options[(string) $value] = \is_scalar($words) ? (string) $words : '';
        }

        return $options;
    }

    /** @return bool */
    public function usesWrapper()
    {
        return false;
    }

    /** @return string */
    public function getBodyAdmin()
    {
        return '';
    }

    /**
     * @param object $record
     *
     * @return string HTML
     */
    public function getCellContentInListingTable($record)
    {
        $callback = $this->getPropertyDefinition('state');
        $state = \is_callable($callback) ? StoreCall::call($callback, $record) : null;
        if (!$state instanceof ListState || $state->text === '') {
            return '';
        }
        $badge = self::BADGES[$state->state] ?? '';
        $detail = ($state->detail !== '') ? '<div class="form-text cb-list-state-detail">' . \hsc($state->detail) . '</div>' : '';

        return '<span class="cb-list-state' . (($badge !== '') ? ' badge ' . $badge : '') . '">' . \hsc($state->text) . '</span>' . $detail;
    }
}
