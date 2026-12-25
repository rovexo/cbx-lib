<?php
defined('CB_VALID_ENTRY') or die();

class KenedoPropertyJoin extends KenedoProperty {

	/**
	 * Joins that come in with 0 are regarded as NULL (and will be stored in the DB as such)
	 * @param $data
	 */
	function getDataFromRequest( &$data ) {

		$requestVar = KRequest::getString($this->propertyName, NULL);

		// On a NULLABLE join, no selection is NULL however the form spells it: a "please choose"
		// option posts '0', an empty select posts ''. The empty string used to reach the INSERT
		// untouched, and '' on an integer column is refused by strict MySQL - a valid checkout
		// address save died with "Incorrect integer value: '' for column 'billing_city_id'".
		// Only when the property declares itself nullable, though: string-keyed joins on NOT NULL
		// columns (a product's `layoutname`) carry '' as a real value. (countryselect already
		// normalises via getInt + empty.)
		if ($requestVar === '0' || ($requestVar === '' && $this->getNullable())) {
			$data->{$this->propertyName} = NULL;
		}
		else {
			$data->{$this->propertyName} = $requestVar;
		}

	}

	function check( $data ) {
		if ($this->isRequired() && $this->applies($data)) {
			if (empty($data->{$this->propertyName})) {
				throw KenedoValidationException::forProperty($this, KText::sprintf('Field %s cannot be empty.', $this->getPropertyDefinition('label')));
			}
		}

		return true;
	}

	/**
	 * A join reference is nullable unless declared otherwise: "no selection" comes in as 0 and is
	 * stored as NULL (see getDataFromRequest()), and these columns carry real FK constraints that
	 * refuse a 0. A required join never reaches storage empty - check() throws first.
	 *
	 * @return bool
	 */
	public function getDefaultNullable() {
		return true;
	}

	/**
	 * The `pickerSearch` declaration, normalised: fields (searched and shown), threshold (records
	 * in the joined table above which the select stops rendering them all and searches on the
	 * server instead), limit (matches per answer), minChars (typed before the first search).
	 *
	 * @return array|null null when the join is a plain select
	 */
	public function getPickerSearch() {

		$declared = $this->getPropertyDefinition('pickerSearch');

		if (empty($declared) || !is_array($declared)) {
			return null;
		}

		$fields = isset($declared['fields']) ? array_values((array) $declared['fields']) : array($this->getPropertyDefinition('propNameDisplay'));

		return array(
			'fields'    => $fields,
			'threshold' => isset($declared['threshold']) ? (int) $declared['threshold'] : 200,
			'limit'     => isset($declared['limit']) ? max(1, (int) $declared['limit']) : 50,
			'minChars'  => isset($declared['minChars']) ? max(0, (int) $declared['minChars']) : 0,
		);

	}

	/**
	 * Whether the select searches on the server: declared with `pickerSearch`, and the joined table
	 * holds more records than the threshold. Below it a searchable select of every record is the
	 * better tool (it needs no round trip); above it, rendering them all is what made a 50,000-part
	 * catalogue's row form take seconds to open.
	 *
	 * @return bool
	 */
	public function usesRemotePicker() {

		$search = $this->getPickerSearch();

		if ($search === null) {
			return false;
		}

		$joinModel = KenedoModel::getModel($this->getPropertyDefinition('modelClass'));
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `".$joinModel->getTableName()."`");

		return (int) $db->loadResult() > $search['threshold'];

	}

	/**
	 * The URL the picker searches at: the adminpicker endpoint, naming this model and property.
	 * The endpoint answers only for joins that declare `pickerSearch` - it is not a generic read.
	 *
	 * @return string
	 */
	public function getPickerSearchUrl() {
		return KLink::getRoute('index.php?option=com_configbox&controller=adminpicker&task=search&model='.get_class($this->model).'&property='.$this->propertyName.'&output_mode=view_only', false);
	}

	/**
	 * The label an option shows: the picker's fields joined, or the display property alone.
	 *
	 * @param object $record
	 * @return string
	 */
	public function getOptionLabel($record) {

		$search = $this->getPickerSearch();

		if ($search === null) {
			return (string) $record->{$this->getPropertyDefinition('propNameDisplay')};
		}

		$parts = array();
		foreach ($search['fields'] as $field) {
			if (isset($record->{$field}) && trim((string) $record->{$field}) !== '') {
				$parts[] = trim((string) $record->{$field});
			}
		}

		return implode(' - ', $parts);

	}

	/**
	 * The options matching a typed term, for the remote picker: the joined model's own
	 * searchForPicker() when it has one (a prepared query with a LIMIT, the way a large table wants
	 * to be asked), else the picker's records filtered here.
	 *
	 * @param string $term
	 * @return array[] [{value, text}]
	 */
	public function searchPickerOptions($term) {

		$search = $this->getPickerSearch();

		if ($search === null) {
			return array();
		}

		$term = trim((string) $term);
		$joinModel = KenedoModel::getModel($this->getPropertyDefinition('modelClass'));
		$joinModel->languageTag = $this->model->languageTag;
		$keyName = $this->getPropertyDefinition('propNameKey');

		if (method_exists($joinModel, 'searchForPicker')) {
			$records = $joinModel->searchForPicker($term, $search['limit'], $search['fields']);
		}
		else {
			$records = array();
			$method = $this->getPropertyDefinition('modelMethod');
			foreach ((method_exists($joinModel, $method) ? $joinModel->$method() : array()) as $record) {
				if ($term === '' || mb_stripos($this->getOptionLabel($record), $term) !== false) {
					$records[] = $record;
					if (count($records) >= $search['limit']) {
						break;
					}
				}
			}
		}

		$options = array();
		foreach ($records as $record) {
			$options[] = array('value' => (string) $record->{$keyName}, 'text' => $this->getOptionLabel($record));
		}

		return $options;

	}

	/**
	 * The one record the remote picker renders: the stored selection, so the form shows what is
	 * saved without loading the rest.
	 *
	 * @param mixed $selected
	 * @return object[]
	 */
	public function getSelectedRecordOnly($selected) {

		if (empty($selected)) {
			return array();
		}

		$joinModel = KenedoModel::getModel($this->getPropertyDefinition('modelClass'));
		$joinModel->languageTag = $this->model->languageTag;
		$record = $joinModel->getRecord((int) $selected);

		return $record ? array($record) : array();

	}

	/**
	 * `formChoices` (a callable) names the form dropdown's options instead of every record of the
	 * joined model - the form-side sibling of `filterChoices`. For a dropdown that is about ONE parent
	 * (the questions of this calculation's product, not of every product), that wants its own order
	 * or groups, or that shows choices which exist but do not apply here.
	 *
	 * It is called with the record being edited and the property's name, and returns options the way
	 * KenedoHtml::getSelectOptionTags() takes them (groups, `disabled`, `hint`). The `defaultlabel`
	 * option and a stored value that is not among the choices are added by the template.
	 *
	 * @return array|null null when the property declares no `formChoices`
	 * @see KenedoHtml::getSelectOptionTags
	 */
	public function getFormChoices() {

		$callback = $this->getPropertyDefinition('formChoices');

		if (!$callback || !is_callable($callback)) {
			return null;
		}

		return call_user_func($callback, $this->data, $this->propertyName);

	}

	/**
	 * Whether $value is the value of one of the options (groups are searched too).
	 *
	 * @param array $choices as getFormChoices() returns them
	 * @param mixed $value
	 * @return bool
	 */
	public function formChoicesContain($choices, $value) {

		foreach ($choices as $key => $item) {

			if (is_array($item) || (is_object($item) && isset($item->options))) {
				if ($this->formChoicesContain(is_array($item) ? $item : $item->options, $value)) {
					return true;
				}
				continue;
			}

			if ((string) $key === (string) $value) {
				return true;
			}

		}

		return false;

	}

    function getParentModelRecords() {

        $joinModel = KenedoModel::getModel($this->getPropertyDefinition('modelClass'));
        $joinModel->languageTag = $this->model->languageTag;

        // Prepare the method to get the joined data
        $method = $this->getPropertyDefinition('modelMethod');

        // Check if the method specified exists then call it
        if (method_exists($joinModel, $method)) {
            $items = $joinModel->$method();
        }
        else {
            return false;
        }
        // sort items
        $sortProperty = $this->getPropertyDefinition('dropdownOrdering');
        if(!empty($sortProperty)) {
            usort($items, $this->getSorter($sortProperty));
        }
        else {
			$sortProperty = $this->getPropertyDefinition('propNameDisplay');
			usort($items, $this->getSorter($sortProperty));
		}

        return $items;

    }

    protected function getSorter($key) {
        return function ($a, $b) use ($key) {
            return strnatcmp($a->$key, $b->$key);
        };
    }

	function groupItems(&$items, $groupKey) {

		$groupedItems = array();

		foreach ($items as &$item) {
			$groupedItems[$item->{$groupKey}][] = $item;
		}

		return $groupedItems;

	}

	/**
	 * Reports where this join points, for a product transfer. @see KenedoProperty::getExportReference
	 *
	 * `displayValue` is what the target install is searched by when the reference turns out to leave
	 * the package - a tax class called "Standard 19%" is found by that name, whatever ID it has over
	 * there. It comes from the `_display_value` column the join already selects (see
	 * getOutputValueFromRecordData), which is `propNameDisplay` of the referenced model.
	 *
	 * PSEUDO JOINS are reported with isPseudo => true. They store an option's own string key rather
	 * than a foreign key - a template directory name, a connector name - so there is nothing to
	 * re-aim: the same string means the same thing on the target, or the target does not have it and
	 * the operator needs to hear about it. @see KenedoPropertyPseudojoin
	 *
	 * @param object $record
	 * @return array|null
	 */
	function getExportReference($record) {

		$value = $record->{$this->propertyName} ?? NULL;

		// Nothing selected - nothing to re-aim, and nothing that could be missing on the target.
		if ($value === NULL || $value === '') {
			return NULL;
		}

		$modelClass = $this->getPropertyDefinition('modelClass');

		if (!$modelClass) {
			return NULL;
		}

		return array(
			'model'        => $modelClass,
			// The option list of a pseudo join comes from a MODEL METHOD rather than a table, and which
			// method differs per property - so validation cannot check that a template or connector
			// exists on the target without being told which method produces the list.
			'modelMethod'  => $this->getPropertyDefinition('modelMethod'),
			'id'           => $value,
			// The STORED key, which is not the display key: a template pseudo join stores an option's
			// `value` ('default') and shows its `title` ('Default'). Checking existence has to compare
			// against the former.
			'keyField'     => $this->getPropertyDefinition('propNameKey'),
			'displayKey'   => $this->getPropertyDefinition('propNameDisplay'),
			'displayValue' => $this->getExportDisplayValue($record, $value),
			'isPseudo'     => (bool)$this->getPropertyDefinition('isPseudoJoin'),
			'required'     => (bool)$this->getPropertyDefinition('required'),
		);

	}

	/**
	 * The referenced record's display value - looked up if the loaded record does not carry it.
	 *
	 * WHY THIS CANNOT JUST READ `_display_value`. That column is added by
	 * getSelectsForGetRecord(), which `getRecords()` (PLURAL) uses - and `getRecord()` (SINGULAR)
	 * does not. `KenedoModel::getExportData()` loads through the singular one, so on a real export the
	 * key was simply absent and every external reference went into the package with
	 * `displayValue: null`.
	 *
	 * That is not cosmetic: the display value is the ONLY thing an import can resolve a reference by,
	 * and ConfigboxProductTransferValidationHelper::findByDisplayValue() returns NULL immediately for an
	 * empty one. So every import of every real package reported its tax class, customer group and
	 * product list as "does not exist on this site" and silently cleared the field - even importing
	 * back into the very site the package came from, which is how it was finally noticed.
	 *
	 * It went unseen in testing because a package exported straight after the fixture was STORED did
	 * carry the value, so the transfer specs only ever exercised the path that happens to work.
	 *
	 * One indexed lookup, and only when the value is missing - a package holds a handful of distinct
	 * external references, not one per record.
	 *
	 * @param object $record
	 * @param mixed  $value  the stored foreign key
	 * @return string|null
	 */
	protected function getExportDisplayValue($record, $value) {

		$carried = $record->{$this->propertyName.'_display_value'} ?? NULL;

		if ($carried !== NULL && $carried !== '') {
			return $carried;
		}

		$displayKey = $this->getPropertyDefinition('propNameDisplay');

		if (!$displayKey || $this->getPropertyDefinition('isPseudoJoin')) {
			return $carried;
		}

		try {
			$joinedModel = KenedoModel::getModel($this->getPropertyDefinition('modelClass'));
			$joinedModel->languageTag = $this->model->languageTag;
		}
		catch (Throwable $e) {
			return $carried;
		}

		if ($joinedModel->getTableName() === '') {
			return $carried;
		}

		// Through the MODEL, not a direct query on the column: a display field can be translatable, in
		// which case it lives in #__configbox_strings and the table has no such column at all. That is
		// the same trap findByDisplayValue() had to be fixed for on the import side - a product list's
		// title is exactly this case.
		try {
			$joinedRecord = $joinedModel->getRecord($value);
		}
		catch (Throwable $e) {
			return $carried;
		}

		if (!$joinedRecord || !isset($joinedRecord->{$displayKey})) {
			return $carried;
		}

		return $joinedRecord->{$displayKey};

	}

	/**
	 * The stored text, escaped (see KenedoProperty::getTextCellContent()).
	 *
	 * @inheritDoc
	 */
	function getCellContentInListingTable($record) {
		return $this->getTextCellContent($record);
	}

	function getOutputValueFromRecordData($record) {

		// `listValue` (a callable) names the record's value itself - for a pseudo join, which has no
		// joined display column to read.
		$callback = $this->getPropertyDefinition('listValue');

		if ($callback && is_callable($callback)) {
			return call_user_func($callback, $record);
		}

		if (isset($record->{$this->propertyName . '_display_value'})) {
			$value = $record->{$this->propertyName . '_display_value'};
		}
		elseif(!empty($record->{$this->propertyName})) {
			$value = $record->{$this->propertyName};
		}
		else {
			if ($this->getPropertyDefinition('defaultlabel')) {
				$value = $this->getPropertyDefinition('defaultlabel');
			}
			else {
				$value = KText::_('LIST_CELL_NONE');
			}

		}

		return $value;

	}

	/**
	 * The join property adds its column to the selects and in case the 'parent' def is 1, it does more:
	 *
	 * 1) Any join has a def called 'propNameDisplay' which is the joined table's property that names the record
	 * (e.g. a join for the product_id has the product's title prop name as 'propNameDisplay'). It adds this to the
	 * field list with a special alias, so we can show the joined record's title more easily in listings.
	 *
	 * 2) With the def 'joinAdditionalProps', more props of the joined table will be added. 'joinAdditionalProps' is
	 * an array of arrays with 2 key/value pairs. 'propertyName' and an optional 'selectAliasOverride'. First is the
	 * prop's name, the second forces the name of the select alias (prefix will still be in the name).
	 *
	 * 3) It will add all join props of the parents tables recursively, but only goes deeper if the 'parent' def is on.
	 *
	 * @param string $selectAliasPrefix
	 * @param string $selectAliasOverride
	 * @return array|string[]
	 * @throws Exception
	 */
	public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '') {

		$selects = parent::getSelectsForGetRecord($selectAliasPrefix, $selectAliasOverride);

		if ($this->getPropertyDefinition('isPseudoJoin')) {
			return $selects;
		}

		$parentModel = KenedoModel::getModel($this->getPropertyDefinition('modelClass'));
		$parentModel->languageTag = $this->model->languageTag;

		$parentProps = $parentModel->getProperties();

		// Add selects for the 'display' property of the joined model (but only if it is a 'normal' model with a table)
		if ($this->getPropertyDefinition('propNameDisplay') && $parentModel->getTableName() != '') {

			$propName = $this->getPropertyDefinition('propNameDisplay');

			// In case that prop does not exist, throw an exception (must be a misconfiguration)
			if (empty($parentProps[$propName])) {
				throw new Exception('Property "'.$this->propertyName.'" in "'.$this->model->getModelName().'" has a propNameDisplay def with value "'.$propName.'", for model "'.$this->getPropertyDefinition('modelClass').'". Problem is that there is no such prop there.');
			}

			// Put the select alias override in place if there is one
			if ($selectAliasOverride) {
				$override = $selectAliasPrefix.$selectAliasOverride.'_display_value';
			}
			else {
				$override = $selectAliasPrefix.$this->propertyName.'_display_value';
			}

			// Now get the selects for that joined prop and merge them into the ones we've got already
			$joinDisplayPropSelects = $parentProps[$propName]->getSelectsForGetRecord('', $override);
			$selects = array_merge($selects, $joinDisplayPropSelects);

		}

		// This is for the case when the prop defs say we want additional props from the joined model
		if ($this->getPropertyDefinition('joinAdditionalProps')) {
			$addProps = $this->getPropertyDefinition('joinAdditionalProps');
			foreach ($addProps as $addProp) {
				// If there is an alias defined
				if (!empty($addProp['selectAliasOverride'])) {
					$prefix = $selectAliasPrefix;
					$override = $addProp['selectAliasOverride'];
				}
				else {
					$prefix = $selectAliasPrefix .'joinedby_'.$this->propertyName.'_to_'.$parentModel->getModelName().'_';
					$override = '';
				}

				if (empty($parentProps[$addProp['propertyName']])) {
					KLog::log('Property: '.$this->model->getModelName().':'.$this->propertyName.' has joinAdditionalProps, but parent prop "'.$addProp['propertyName'].'", does not exist', 'error');
					continue;
				}

				$additionalSelects = $parentProps[$addProp['propertyName']]->getSelectsForGetRecord($prefix, $override);
				$selects = array_merge($selects, $additionalSelects);
			}
		}

		// If the prop states that we deal with a parent model, join it (will recurse as deep as it goes with parents)
		if ($this->getPropertyDefinition('parent', 0) == 1) {

			foreach ($parentProps as $parentProp) {

				if ($parentProp->getPropertyDefinition('type') == 'join' && $parentProp->getPropertyDefinition('parent')) {
					$prefix = $selectAliasPrefix . 'joinedby_'.$this->propertyName.'_to_'.$parentModel->getModelName().'_';
					$parentSelects = $parentProp->getSelectsForGetRecord($prefix);
					$selects = array_merge($selects, $parentSelects);
				}
			}

		}

		return $selects;


	}

	/**
	 * The casts for the keys getSelectsForGetRecord() puts on the record, walked the same way: the
	 * join's own id column, the 'joinAdditionalProps' columns and, with the 'parent' def, the parent
	 * chain's joins recursively (joinedby_*). Every joined column is cast by its OWN property on its
	 * own model (KenedoProperty::getReadCast()), so it arrives in the type the parent's read serves
	 * it in: an id or int column as a number, a varchar flag as '1'/'0', text as text.
	 *
	 * The joined display value is left out on purpose: `<name>_display_value` is a label and stays
	 * a string, whatever column it is read from.
	 *
	 * @see KenedoPropertyJoin::getSelectsForGetRecord()
	 * @param string $selectAliasPrefix
	 * @param string $selectAliasOverride
	 * @return array<string,string> select alias => 'int'|'float'
	 * @throws Exception
	 */
	public function getSelectCasts($selectAliasPrefix = '', $selectAliasOverride = '') {

		$casts = parent::getSelectCasts($selectAliasPrefix, $selectAliasOverride);

		if ($this->getPropertyDefinition('isPseudoJoin')) {
			return $casts;
		}

		$parentModel = KenedoModel::getModel($this->getPropertyDefinition('modelClass'));
		$parentProps = $parentModel->getProperties();

		if ($this->getPropertyDefinition('joinAdditionalProps')) {
			foreach ($this->getPropertyDefinition('joinAdditionalProps') as $addProp) {

				if (empty($parentProps[$addProp['propertyName']])) {
					continue;
				}

				if (!empty($addProp['selectAliasOverride'])) {
					$prefix = $selectAliasPrefix;
					$override = $addProp['selectAliasOverride'];
				}
				else {
					$prefix = $selectAliasPrefix.'joinedby_'.$this->propertyName.'_to_'.$parentModel->getModelName().'_';
					$override = '';
				}

				$casts = array_merge($casts, $parentProps[$addProp['propertyName']]->getSelectCasts($prefix, $override));
			}
		}

		if ($this->getPropertyDefinition('parent', 0) == 1) {
			foreach ($parentProps as $parentProp) {
				if ($parentProp->getPropertyDefinition('type') == 'join' && $parentProp->getPropertyDefinition('parent')) {
					$prefix = $selectAliasPrefix.'joinedby_'.$this->propertyName.'_to_'.$parentModel->getModelName().'_';
					$casts = array_merge($casts, $parentProp->getSelectCasts($prefix));
				}
			}
		}

		return $casts;

	}

	/**
	 * If the 'parent' def is on, it recurses into parent models and adds joins for certain props of that model. See
	 * infos for KenedoPropertyJoin::getSelectsForGetRecord() for details.
	 * @see KenedoPropertyJoin::getSelectsForGetRecord()
	 * @return string[]
	 * @throws Exception When propNameKey in propDefs does not exist in defined modelClass
	 */
	public function getJoinsForGetRecord() {

		$joins = parent::getJoinsForGetRecord();

		if ($this->getPropertyDefinition('isPseudoJoin')) {
			return $joins;
		}

		// Get some info about the parent model
		$parentModel = KenedoModel::getModel($this->getPropertyDefinition('modelClass'));
		$parentModel->languageTag = $this->model->languageTag;
		$parentProps = $parentModel->getProperties();

		if ($parentModel->getTableName() != '') {
			$parentKeyField = $this->getPropertyDefinition('propNameKey');

			// In case that prop does not exist, throw an exception (must be a misconfiguration)
			if (empty($parentProps[$parentKeyField])) {
				throw new Exception('Property "'.$this->propertyName.'" in "'.$this->model->getModelName().'" has a propNameKey def with value "'.$parentKeyField.'", for model "'.$this->getPropertyDefinition('modelClass').'". Problem is that there is no such prop there.');
			}

			$parentTableAlias = $parentProps[$parentKeyField]->getTableAlias();

			// Do the join statement for the parent model's table
			$joins[$parentTableAlias] = "LEFT JOIN `".$parentModel->getTableName()."` AS `".$parentTableAlias."`
					ON `".$parentTableAlias."`.`".$this->getPropertyDefinition('propNameKey')."` = `".$this->getTableAlias()."`.`".$this->getTableColumnName()."`";

			$parentDisplayPropName = $this->getPropertyDefinition('propNameDisplay');
			$parentPropJoins = $parentProps[$parentDisplayPropName]->getJoinsForGetRecord();
			$joins = array_merge($joins, $parentPropJoins);

			// Go through the additional props that shall be in the record
			if ($this->getPropertyDefinition('joinAdditionalProps')) {
				$addProps = $this->getPropertyDefinition('joinAdditionalProps');
				foreach ($addProps as $addProp) {

					if (empty($parentProps[$addProp['propertyName']])) {
						KLog::log('Property: '.$this->model->getModelName().':'.$this->propertyName.' has joinAdditionalProps, but parent prop "'.$addProp['propertyName'].'", does not exist', 'error');
						continue;
					}

					$additionalJoins = $parentProps[$addProp['propertyName']]->getJoinsForGetRecord();
					$joins = array_merge($joins, $additionalJoins);
				}
			}
		}

		$parentDef = $this->getPropertyDefinition('parent');
		if (empty($parentDef)) {
			return $joins;
		}

		// Join any parent props that are joins (This will go all the way up recursively, the check for the parent def
		// happens at the start of the method.
		foreach ($parentProps as $parentProp) {
			if ($parentProp->getPropertyDefinition('type') == 'join') {
				$parentJoins = $parentProp->getJoinsForGetRecord();
				$joins = array_merge($joins, $parentJoins);
			}

			if ($parentProp->getPropertyDefinition('type') == 'multiselect' && $parentProp->getPropertyDefinition('addDropdownFilter')) {
				$parentJoins = $parentProp->getJoinsForGetRecord();
				$joins = array_merge($joins, $parentJoins);
			}
		}

		return $joins;

	}

	public function getWheres($filters) {

		// `filterWhere` (a callable) answers for filter values that are not keys of the joined table -
		// "nobody", "anybody" - which `filterChoices` put into the dropdown. It gets the value and the
		// table alias and returns the condition, or NULL to leave the value to the usual matching.
		$custom = array();
		$callback = $this->getPropertyDefinition('filterWhere');

		if ($callback && is_callable($callback)) {
			foreach ($filters as $filterName => $value) {
				if (is_array($value) || is_numeric($value) || !$this->filterNameApplies($filterName)) {
					continue;
				}
				$where = call_user_func($callback, (string) $value, $this->getTableAlias());
				if ($where !== null) {
					$custom[] = $where;
					unset($filters[$filterName]);
				}
			}
		}

		$wheres = array_merge($custom, parent::getWheres($filters));

		$parentDef = $this->getPropertyDefinition('parent');
		if (empty($parentDef)) {
			return $wheres;
		}

		$parentModel = KenedoModel::getModel($this->getPropertyDefinition('modelClass'));
		$parentModel->languageTag = $this->model->languageTag;
		$parentProps = $parentModel->getProperties();
		foreach ($parentProps as $parentProp) {
			$parentWheres = $parentProp->getWheres($filters);
			$wheres = array_merge($wheres, $parentWheres);
		}

		return $wheres;

	}

	/**
	 * @return string|string[]
	 */
	public function getFilterName() {

		if (!$this->getPropertyDefinition('addDropdownFilter', false) && !$this->getPropertyDefinition('addSearchBox', false)) {
			return '';
		}

		$filterNames = array();

		if ($this->getPropertyDefinition('addDropdownFilter')) {
			$filterNames[] = parent::getFilterName();
		}

		if ($this->getPropertyDefinition('filterparents')) {
			$parentModel = KenedoModel::getModel($this->getPropertyDefinition('modelClass'));
			$parentModel->languageTag = $this->model->languageTag;

			$parentProps = $parentModel->getProperties();
			foreach ($parentProps as $parentProp) {
				$parentFilterName = $parentProp->getFilterName();
				if (is_array($parentFilterName)) {
					$filterNames = array_merge($filterNames, $parentFilterName);
				}
				elseif(!empty($parentFilterName)) {
					$filterNames[] = $parentFilterName;
				}

			}
		}

		return $filterNames;

	}

	public function getFilterInput(KenedoView $view, $filters) {

		if (!$this->getPropertyDefinition('addSearchBox') && !$this->getPropertyDefinition('addDropdownFilter')) {
			return '';
		}

		$filterInputs = array();

		$filterNames = $this->getFilterName();
		// Empty for a join with addSearchBox but no addDropdownFilter (and no filterparents): the
		// bare [0] was an "Undefined array key" warning — silent on Joomla, a 500 under Magento's
		// developer mode (the product form's child lists hit it). null is what it always evaluated to.
		$filterName = $filterNames[0] ?? null;
		$filterNameRequest = $this->getFilterNameRequest();

		if (is_array($filterNameRequest)) {
			$filterNameRequest = $filterNameRequest[0] ?? null; // empty for the same reason
		}

		$options = $this->getPossibleFilterValues();
		$chosenValue = $this->getChosenFilterValue($filters, $filterName);

		// false: no id on filter controls — the table.column-derived id duplicated whenever the
		// same child listing appeared twice on a page, and nothing reads it.
		$html = KenedoHtml::getSelectField($filterNameRequest, $options, $chosenValue, 'all', false, 'cb-list-filter', false);

		$filterInputs[$this->getTableAlias().'.'.$this->getTableColumnName()] = $html;

		if ($this->getPropertyDefinition('filterparents')) {

			$parentModel = KenedoModel::getModel($this->getPropertyDefinition('modelClass'));
			$parentModel->languageTag = $this->model->languageTag;

			$parentProps = $parentModel->getProperties();
			foreach ($parentProps as $parentProp) {
				$parentFilterInputs = $parentProp->getFilterInput($view, $filters);
				if (is_array($parentFilterInputs)) {
					$filterInputs = array_merge($filterInputs, $parentFilterInputs);
				}
				elseif(!empty($parentFilterInputs)) {
					$filterInputs[$parentProp->getTableAlias().'.'.$parentProp->getTableColumnName()] = $parentFilterInputs;
				}

			}

		}

		return $filterInputs;

	}

	protected function getPossibleFilterValues() {

		// `filterChoices` (a callable) names the dropdown's options instead of every joined record.
		$callback = $this->getPropertyDefinition('filterChoices');

		if ($callback && is_callable($callback)) {
			return call_user_func($callback);
		}

		$joinModel = KenedoModel::getModel($this->getPropertyDefinition('modelClass'));
		$joinModel->languageTag = $this->model->languageTag;

		$method = $this->getPropertyDefinition('modelMethod');
		$records = $joinModel->$method();

		// Group if necessary
		if ($this->getPropertyDefinition('groupby')) {
			$groupKey = $this->getPropertyDefinition('groupby');
			$groupedRecords = array();
			foreach ($records as $record) {
				$groupedRecords[$record->{$groupKey}][] = $record;
			}
			$records = $groupedRecords;
		}

		// Make an array of select options
		$options = array();
		$options['all'] = KenedoProperty::getFilterAllOptionLabel($this->getListLabel());

		// For convenience
		$keyNameParent = $this->getPropertyDefinition('propNameKey');
		$displayKey = $this->getPropertyDefinition('propNameDisplay');

		// Loop through the records and populate the options array
		foreach ($records as $record) {
			// Grouped records
			if (is_array($record)) {
				foreach ($record as $groupedRecord) {
					$options[$groupedRecord->{$groupKey}][$groupedRecord->{$keyNameParent}] = $groupedRecord->{$displayKey};
				}
			}
			// Normal records
			else {
				$options[$record->{$keyNameParent}] = $record->{$displayKey};
			}
		}

		return $options;

	}


	/**
	 * @return string The foreign key this join reads through.
	 */
	public function getDefaultDataType() {
		return 'int unsigned';
	}

}
