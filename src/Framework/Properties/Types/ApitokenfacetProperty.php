<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Compat\StoreCall;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Properties\Definitions\Settings;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Types\DropdownProperty as KenedoPropertyDropdown;
use stdClass;

use function defined;
use function implode;
use function is_array;
use function is_callable;

defined('CB_VALID_ENTRY') or die();

/**
 * A fact about an API key that is not a column of the tokens table but follows from it - whose key it
 * is (store, customer, company, sales partner), the company it belongs to, whether it still works.
 * The API keys overview (ConfigboxModelApiTokens) lists and filters by these.
 *
 * WHY A TYPE OF ITS OWN. A property with a 'loadValue' callback is derived too, but it gets no WHERE
 * (KenedoProperty::filterNameApplies()), so a list filter on it would do nothing. These facts are SQL
 * expressions instead: selected with the record, filtered in the same query, so paging and counts
 * stay right.
 *
 * Definition keys, besides those of a dropdown (choices, badges, listValue, addDropdownFilter):
 *
 *   'facetSql'      SQL expression of the value, on the model's alias and the joins below
 *   'facetJoins'    alias => LEFT JOIN ..., in order (a later join may use an earlier alias); the same
 *                   alias from two facets is one join
 *   'facetSelects'  alias => SQL expression: more values put on the record, for the list cell
 *   'searchSql'     with 'addSearchBox': the expressions a search matches (LIKE, any of them)
 *   'listWhere'     a condition every list read carries, filter or not (which rows the list is about)
 *   'filterChoicesCallback'  a callable answering value => label for the filter, asked only when the
 *                   filter is drawn (for choices that come from the site's data)
 *
 * Never stored, never in a form: no column, nothing taken from a request, nothing to validate.
 */
#[LegacyName('KenedoPropertyApitokenfacet')]
class ApitokenfacetProperty extends KenedoPropertyDropdown
{
    public function getStorageKind()
    {
        return 'derived';
    }

    public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '')
    {
        $selects = [];
        $sql = Settings::of($this)->getText('facetSql');

        if ($sql !== '') {
            $selects[] = '('.$sql.') AS `'.$selectAliasPrefix.$this->propertyName.'`';
        }

        foreach (Settings::of($this)->getTexts('facetSelects') as $alias => $expression) {
            $selects[] = '('.$expression.') AS `'.$selectAliasPrefix.$alias.'`';
        }

        return $selects;
    }

    public function getJoinsForGetRecord()
    {
        return Settings::of($this)->getTexts('facetJoins');
    }

    /**
     * @param array<string, string|int|array<int|string>> $filters
     * @return string[]
     */
    public function getWheres($filters)
    {
        $db = KenedoPlatform::getDb();
        $wheres = [];

        $listWhere = Settings::of($this)->getText('listWhere');
        if ($listWhere !== '') {
            $wheres[] = '('.$listWhere.')';
        }

        foreach ($filters as $filterName => $value) {
            if (!$this->filterNameApplies($filterName) || $value === '' || $value === null) {
                continue;
            }

            if ($this->getPropertyDefinition('addSearchBox')) {
                // A search is one text; a list of texts finds nothing
                if (!is_scalar($value)) {
                    $wheres[] = '1 = 0';
                    continue;
                }
                $likes = [];
                foreach (Settings::of($this)->getTexts('searchSql') as $expression) {
                    $likes[] = '('.$expression.") LIKE '%".$db->getEscaped((string) $value)."%'";
                }
                if ($likes) {
                    $wheres[] = '('.implode(' OR ', $likes).')';
                }
                continue;
            }

            $sql = Settings::of($this)->getText('facetSql');
            if ($sql === '') {
                continue;
            }

            $values = is_array($value) ? $value : [$value];
            $escaped = [];
            foreach ($values as $val) {
                $escaped[] = "'".$db->getEscaped((string) $val)."'";
            }
            $wheres[] = '('.$sql.') IN ('.implode(',', $escaped).')';
        }

        return $wheres;
    }

    public function getFilterInput(KenedoView $view, $filters)
    {
        // A search box draws like every other one; the dropdown's override draws selects only.
        if ($this->getPropertyDefinition('addSearchBox')) {
            return KenedoProperty::getFilterInput($view, $filters);
        }

        return parent::getFilterInput($view, $filters);
    }

    /**
     * @return array<array-key, string>
     */
    protected function getPossibleFilterValues()
    {
        $callback = $this->getPropertyDefinition('filterChoicesCallback');

        if ($callback && is_callable($callback)) {
            $options = ['all' => KenedoProperty::getFilterAllOptionLabel($this->getListLabel())];
            foreach ((array) StoreCall::call($callback) as $key => $label) {
                $options[$key] = $label;
            }
            return $options;
        }

        return parent::getPossibleFilterValues();
    }

    public function getDataKeysForBaseTable($data)
    {
        return [];
    }

    /**
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        // Nothing to take: the value follows from the record.
    }

    /**
     * @param object $data
     * @return bool
     */
    public function check($data)
    {
        return true;
    }
}
