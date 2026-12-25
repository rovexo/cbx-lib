<?php
defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertyDropdown — a select bound either to a static `choices` map or to a dynamic set from a
 * `modelClass`/`modelMethod`.
 *
 * When a static `choices` (or legacy `items`) map IS given, the dropdown behaves as a closed enum:
 *   - check() VALIDATES that the stored value is a member of the set (the base check() only enforces
 *     `required`, so without this a tampered POST could store an out-of-set value);
 *   - getWheres() filters by EXACT match / IN(...) rather than the base LIKE '%value%' (so a
 *     status = 'draft' filter doesn't also match 'draft_archived').
 * When there are NO static choices (a modelClass/modelMethod-driven dropdown whose valid set is dynamic),
 * both behaviours fall back to the base — the set isn't known here, so it isn't validated/exact-filtered.
 *
 * The DB column stays a plain VARCHAR (not a SQL ENUM) so an out-of-set value never fatals the INSERT —
 * check() catches it first with a friendly message. (This folds in the former dedicated `enum` type.)
 *
 * `retiredChoices` (value => label): values a feature that is being given up still leaves in records. They are
 * not offered, but a record that has one shows it as its current value, keeps it on save, and lists, the API and
 * the schemas still know it - nothing is switched to another value behind anybody's back. A store's own property
 * customization can offer one again by moving it back into `choices`/`items`.
 *
 * `placeholder` (text): on a form for a NEW record with no value and no `default`, a first option with this text and
 * the value '' - so the browser does not preselect the first choice. With `required` the save then asks for a choice.
 */
class KenedoPropertyDropdown extends KenedoProperty {

	/**
	 * The type's template places `helpText` itself.
	 * @return bool
	 */
	protected function rendersHelpTextItself() {
		return true;
	}


	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/properties/dropdown.css');
	}

	function getJsInitCallsEach() {
		return array('configbox/properties/dropdown::initEach');
	}

	/**
	 * The static choice map for this dropdown (empty for a modelClass/modelMethod-driven one). Supports the
	 * legacy `items` key. Central accessor so validation, filtering and rendering agree on the set.
	 * @return array
	 */
	protected function getChoices() {
		$choices = $this->getPropertyDefinition('choices', array());
		// Legacy - old name was items
		if (count($choices) == 0) {
			$choices = $this->getPropertyDefinition('items', array());
		}
		return $choices;
	}

	/**
	 * @return array Value => label of the choices no longer offered (`retiredChoices`)
	 */
	protected function getRetiredChoices() {
		$retired = $this->getPropertyDefinition('retiredChoices', array());
		return is_array($retired) ? array_diff_key($retired, $this->getChoices()) : array();
	}

	/**
	 * The chosen label as escaped text - labels can be names employees typed (a modelClass-driven
	 * dropdown lists records). A badge is HTML that escapes its label itself
	 * (KenedoViewHelper::getBadgeHtml()), and a `listValue` callback draws its own HTML; both stay as
	 * they are.
	 */
	function getCellContentInListingTable($record) {

		$badges = $this->getPropertyDefinition('badges');
		$value = isset($record->{$this->propertyName}) ? $record->{$this->propertyName} : '';

		if (is_array($badges) && isset($badges[$value])) {
			return parent::getCellContentInListingTable($record);
		}

		return $this->getTextCellContent($record);
	}

	/**
	 * The chosen label - as a badge when the definition maps the value to one (`'badges' =>
	 * array('ok' => 'success', 'failed' => 'danger')`), the way an outcome column reads at a glance.
	 */
	function getOutputValueFromRecordData($record) {

		// `listValue` (a callable) draws the list cell itself, as for a join or a string - for a
		// marker column whose ordinary value should leave the cell empty.
		$callback = $this->getPropertyDefinition('listValue');

		if ($callback && is_callable($callback)) {
			return call_user_func($callback, $record);
		}

		$choices = $this->getChoices() + $this->getRetiredChoices();

		$value = $record->{$this->propertyName};
		$label = (isset($choices[$value])) ? $choices[$value] : '';
		$badges = $this->getPropertyDefinition('badges');

		if ($label !== '' && is_array($badges) && isset($badges[$value])) {
			return KenedoViewHelper::getBadgeHtml($badges[$value], $label);
		}

		return $label;
	}

	/**
	 * "No selection" on a NULLABLE dropdown stores as NULL, not '' — so the none-option the template
	 * renders for an empty stored value posts back to exactly the NULL the form read, and a no-op
	 * Apply stays byte-identical (the calendar_first_day finding: NULL -> 'locale' on every save).
	 * @param object $data
	 */
	function getDataFromRequest(&$data) {

		parent::getDataFromRequest($data);

		if ($data->{$this->propertyName} === '' && $this->getNullable()) {
			$data->{$this->propertyName} = NULL;
		}

	}

	/**
	 * Enforce `required` (via the base) and, when the dropdown has a STATIC choice set, membership in it.
	 * A modelClass/modelMethod dropdown (no static choices) is left to the base check().
	 * @param object $data
	 * @return bool
	 */
	function check($data) {

		if (!parent::check($data)) {
			return false;
		}

		$choices = $this->getChoices();
		if (count($choices) == 0) {
			// Dynamic (modelMethod) dropdown — the valid set isn't known here; don't validate membership.
			return true;
		}

		$value = isset($data->{$this->propertyName}) ? $data->{$this->propertyName} : null;

		// An empty, non-required value is fine (base check already passed).
		if (($value === null || $value === '') && !$this->isRequired()) {
			return true;
		}

		if (!array_key_exists($value, $choices) && !array_key_exists($value, $this->getRetiredChoices())) {
			throw KenedoValidationException::forProperty($this, KText::sprintf('The value for %s is not one of the allowed options.', $this->getPropertyDefinition('label')));
		}

		return true;
	}

	/**
	 * For a static-choice dropdown, filter by exact match / IN() — never the base LIKE '%value%' (which would
	 * substring-match choice keys). A dynamic dropdown keeps the base behaviour.
	 * @param array $filters
	 * @return string[]
	 */
	public function getWheres($filters) {

		if (count($this->getChoices()) == 0) {
			return parent::getWheres($filters);
		}

		$wheres = array();
		$db = KenedoPlatform::getDb();

		foreach ($filters as $filterName => $value) {

			if (!$this->filterNameApplies($filterName)) {
				continue;
			}

			$colRef = '`'.$this->getTableAlias().'`.`'.$this->getTableColumnName().'`';

			if (is_array($value)) {
				if (empty($value)) {
					continue;
				}
				$escaped = array();
				foreach ($value as $val) {
					$escaped[] = "'".$db->getEscaped($val)."'";
				}
				$wheres[] = $colRef.' IN ('.implode(',', $escaped).')';
			}
			else {
				$wheres[] = $colRef." = '".$db->getEscaped($value)."'";
			}
		}

		return $wheres;
	}

	public function getFilterInput(KenedoView $view, $filters) {

		if (!$this->getPropertyDefinition('addSearchBox') && !$this->getPropertyDefinition('addDropdownFilter')) {
			return '';
		}

		$filterName = $this->getFilterName();
		$filterNameRequest = $this->getFilterNameRequest();

		$chosenValue = $this->getChosenFilterValue($filters, $filterName);

		$options = $this->getPossibleFilterValues();

		// false: no id on filter controls — the table.column-derived id duplicated whenever the
		// same child listing appeared twice on a page, and nothing reads it.
		$html = KenedoHtml::getSelectField($filterNameRequest, $options, $chosenValue, '', false, 'cb-list-filter', false);

		return $html;

	}

	protected function getPossibleFilterValues() {
		$options = array();
		$options['all'] = KenedoProperty::getFilterAllOptionLabel($this->getListLabel());

		// 'filterChoices' narrows what the list filter offers without touching the values the field
		// accepts and labels (e.g. a kind of record the store has switched off).
		$choices = is_array($this->getPropertyDefinition('filterChoices')) ? $this->getPropertyDefinition('filterChoices') : $this->getChoices();

		foreach ($choices as $key=>$value) {
			$options[$key] = $value;
		}

		return $options;
	}
		

	/**
	 * The fixed value set comes from the definition's 'choices' map.
	 * @return array
	 */
	/**
	 * The closed set of values this property accepts.
	 *
	 * THREE KEYS, NOT ONE. `choices` is the current spelling, but `items` (dropdown) and `radios`
	 * (radio) are long-standing legacy spellings that the property types still render from - so
	 * reading only `choices` reports "no closed set" for a field that plainly has one.
	 *
	 * That was not cosmetic. The type generator publishes this as the `enum` of both JSON schemas
	 * and as the value list in the record stubs, so a dropdown declared with `items` documented
	 * itself as an unconstrained string: product.visualization_type shipped with no enum at all, and
	 * its `composite` option was invisible to every consumer of the API description.
	 *
	 * @return array Value => label, or empty when the set is dynamic (modelClass-driven)
	 */
	public function getValueSet() {

		// Choices that are records of this site (its user groups, its tax classes...) differ per
		// install: the committed artifacts describe every install at once, so they get no value set
		// and the field is a plain string there. Validation is unaffected - it reads the choices.
		if ($this->getPropertyDefinition('choicesAreSiteData', false)) {
			return array();
		}

		foreach (array('choices', 'items', 'radios') as $key) {
			$set = $this->getPropertyDefinition($key, array());
			if (is_array($set) && count($set)) {
				// Records may still carry a retired value: the API reads and accepts it
				return $set + $this->getRetiredChoices();
			}
		}

		return array();
	}


	/**
	 * A dropdown stores one of its own choice keys, which are short tokens ('textbox', 'exclusive',
	 * a two-letter code). varchar(50) fits every key in use with room to spare while staying narrow
	 * enough to index. A picker whose keys are genuinely longer carries an explicit 'dataType'.
	 *
	 * @return string
	 */
	public function getDefaultDataType() {
		return 'varchar(50)';
	}

}
