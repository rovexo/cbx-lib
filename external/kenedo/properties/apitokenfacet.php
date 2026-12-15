<?php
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
class KenedoPropertyApitokenfacet extends KenedoPropertyDropdown {

	public function getStorageKind() {
		return 'derived';
	}

	public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '') {

		$selects = array();
		$sql = (string) $this->getPropertyDefinition('facetSql', '');

		if ($sql !== '') {
			$selects[] = '('.$sql.') AS `'.$selectAliasPrefix.$this->propertyName.'`';
		}

		foreach ((array) $this->getPropertyDefinition('facetSelects', array()) as $alias => $expression) {
			$selects[] = '('.$expression.') AS `'.$selectAliasPrefix.$alias.'`';
		}

		return $selects;
	}

	public function getJoinsForGetRecord() {
		return (array) $this->getPropertyDefinition('facetJoins', array());
	}

	public function getWheres($filters) {

		$db = KenedoPlatform::getDb();
		$wheres = array();

		$listWhere = (string) $this->getPropertyDefinition('listWhere', '');
		if ($listWhere !== '') {
			$wheres[] = '('.$listWhere.')';
		}

		foreach ($filters as $filterName => $value) {

			if (!$this->filterNameApplies($filterName) || $value === '' || $value === null) {
				continue;
			}

			if ($this->getPropertyDefinition('addSearchBox')) {
				$likes = array();
				foreach ((array) $this->getPropertyDefinition('searchSql', array()) as $expression) {
					$likes[] = '('.$expression.") LIKE '%".$db->getEscaped((string) $value)."%'";
				}
				if ($likes) {
					$wheres[] = '('.implode(' OR ', $likes).')';
				}
				continue;
			}

			$sql = (string) $this->getPropertyDefinition('facetSql', '');
			if ($sql === '') {
				continue;
			}

			$values = is_array($value) ? $value : array($value);
			$escaped = array();
			foreach ($values as $val) {
				$escaped[] = "'".$db->getEscaped((string) $val)."'";
			}
			$wheres[] = '('.$sql.') IN ('.implode(',', $escaped).')';
		}

		return $wheres;
	}

	public function getFilterInput(KenedoView $view, $filters) {

		// A search box draws like every other one; the dropdown's override draws selects only.
		if ($this->getPropertyDefinition('addSearchBox')) {
			return KenedoProperty::getFilterInput($view, $filters);
		}

		return parent::getFilterInput($view, $filters);
	}

	protected function getPossibleFilterValues() {

		$callback = $this->getPropertyDefinition('filterChoicesCallback');

		if ($callback && is_callable($callback)) {
			$options = array('all' => KenedoProperty::getFilterAllOptionLabel($this->getListLabel()));
			foreach ((array) call_user_func($callback) as $key => $label) {
				$options[$key] = $label;
			}
			return $options;
		}

		return parent::getPossibleFilterValues();
	}

	function getDataKeysForBaseTable($data) {
		return array();
	}

	function getDataFromRequest(&$data) {
		// Nothing to take: the value follows from the record.
	}

	function check($data) {
		return true;
	}

}
