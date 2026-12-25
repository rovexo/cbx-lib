<?php 
defined('CB_VALID_ENTRY') or die();

class KenedoPropertyString extends KenedoProperty {

	public function getStoredValueAsRequestValue($value) {
		$stringType = $this->getPropertyDefinition('stringType', 'string');
		if ($stringType == 'number' || $stringType == 'price' || $stringType == 'stringOrNumber') {
			return KenedoPropertyNumber::writeStoredForRequest($value);
		}
		return $value;
	}

	function getDataFromRequest(&$data) {

		parent::getDataFromRequest($data);

		$stringType = $this->getPropertyDefinition('stringType', 'string');

		// In case we got a special string type 'stringOrNumber'
		if (!empty($data->{$this->propertyName}) && $stringType == 'stringOrNumber') {
			$tempNumber = str_replace(KText::_('DECIMAL_MARK', '.'), '.', $data->{$this->propertyName});
			// If is a number
			if (is_numeric($data->{$this->propertyName}) || is_numeric($tempNumber)){
				$data->{$this->propertyName} = str_replace(KText::_('DECIMAL_MARK', '.'), '.', $data->{$this->propertyName});
			}
		}

		if ($stringType == 'price' && $data->{$this->propertyName} == '') {
			$data->{$this->propertyName} = 0;
		}

		// In case we got a number, we change the localized decimal symbol to the normalized dot
		// Thousands separators too (1.234,50 in German, 1,234.50 in English) - see KenedoPropertyNumber.
		if (!empty($data->{$this->propertyName}) and ($stringType == 'number' or $stringType == 'price')) {
			$data->{$this->propertyName} = (string) KenedoPropertyNumber::readLocalizedNumber($data->{$this->propertyName}, KenedoPropertyNumber::$readPlainNumbers ? '.' : KText::_('DECIMAL_MARK', '.'));
		}

		return true;
	
	}

	function prepareForStorage( &$data ) {

		$stringType = $this->getPropertyDefinition('stringType', 'string');

		// Be sure empty numbers/prices get stored as zero
		if ($stringType === 'number' || $stringType === 'price') {
			if (empty($data->{$this->propertyName})) {
				$data->{$this->propertyName} = 0;
			}
		}

		// A nullable numeric or date column behind a plain string field (vat_id_check_id was one until it became a
		// number field; a recommendation's deadline is one): the '' an untouched form posts means "no value", and ''
		// into such a column is refused under strict SQL - the whole record's save failed with "Incorrect integer
		// value: ''". Applies where the definition declares the column's dataType.
		elseif (isset($data->{$this->propertyName}) && $data->{$this->propertyName} === '' && $this->getNullable()
			&& preg_match('/^(tiny|small|medium|big)?int\b|^decimal\b|^float\b|^double\b|^date|^time|^year\b/i', (string) $this->getDataType())) {
			$data->{$this->propertyName} = NULL;
		}

		// A text field whose definition says 'nullable' => true: the form posts '' for NULL and for '' alike, so a save
		// that changed nothing must keep what the row holds - NULL stays NULL, '' stays '' (no-op-save, the order and
		// quote forms). Only for an existing record stored in the model's own table.
		elseif (isset($data->{$this->propertyName}) && $data->{$this->propertyName} === ''
			&& $this->getPropertyDefinition('nullable') === true && !$this->getPropertyDefinition('storeExternally')
			&& $this->model && !$this->usesValueCallbacks()) {
			if ($this->isStoredNull($data)) {
				$data->{$this->propertyName} = NULL;
			}
		}

	}

	/**
	 * @param object $data The record being stored
	 * @return bool Whether the record's column holds NULL now (false for a new record)
	 */
	protected function isStoredNull($data) {
		$key = $this->model->getTableKey();
		$id = isset($data->{$key}) ? (int) $data->{$key} : 0;
		if (!$id) {
			return false;
		}
		$db = KenedoPlatform::getDb();
		try {
			$db->setPreparedQuery('SELECT '.$db->getQuoted($this->propertyName).' IS NULL FROM '.$db->getQuoted($this->model->getTableName()).' WHERE '.$db->getQuoted($key).' = :id', array('id' => $id));
			return ((string) $db->loadResult() === '1');
		}
		catch (Exception $e) {
			// A field without a column of its own in the table: nothing stored to keep
			return false;
		}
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

		// `listValue` (a callable) draws the list cell itself, as for a join - for a derived column
		// whose cell is more than its value (a badge, a button).
		$callback = $this->getPropertyDefinition('listValue');

		if ($callback && is_callable($callback)) {
			return call_user_func($callback, $record);
		}

		$value = $record->{$this->propertyName};

		$stringType = $this->getPropertyDefinition('stringType', 'string');

		// A column that allows NULL hands us NULL for "nothing entered". There is nothing to localize
		// and nothing a unit could belong to, so the cell stays empty. (Prices go on: cbprice() makes a
		// formatted zero of it, which is what a price list cell has always shown.)
		if ($value === NULL && $stringType != 'price') {
			return '';
		}

		// Numbers and times get the localized decimal symbol. Storage always has the dot -
		// getDataFromRequest() normalises the localized mark away - so this is the way back, the same
		// direction the form template and the stringOrNumber branch below take.
		if ($stringType == 'number' or $stringType == 'time') {
			$value = str_replace('.', KText::_('DECIMAL_MARK', '.'), (string) $value);
		}

		// Prices get the CB price formatting
		if ($stringType == 'price') {
			$value = cbprice($value);
		}

		// stringOrNumber
		if ($stringType == 'stringOrNumber') {
			// If is a number
			if(is_numeric($value)){
				$value = str_replace('.', KText::_('DECIMAL_MARK', '.'), (string) $value);
			}
		}

		// Unless we deal with a price, append the unit (if propdef got something)
		if ($stringType != 'price') {
			$value = $value . $this->getPropertyDefinition('unit', '');
		}

		return $value;

	}

	/**
	 * @inheritDoc
	 */
	public function getWheres($filters) {

		$wheres = [];

		foreach ($filters as $filterName=>$value) {

			if (!$this->filterNameApplies($filterName)) {
				continue;
			}

			$stringType = $this->getPropertyDefinition('stringType', 'string');
			$propTableAlias = $this->getTableAlias();
			$propColAlias   = $this->getTableColumnName();
			$colRef = '`'.$propTableAlias.'`.`'.$propColAlias.'`';
			$db = KenedoPlatform::getDb();

			switch ($stringType) {
				case 'stringOrNumber':
				case 'time':
				case 'string':
					if (is_array($value) && count($value)) {
						$sanitizedSearchValues = [];
						foreach ($value as $val) {
							$sanitizedSearchValues[] = "'".$db->getEscaped($val)."'";
						}
						$wheres[] = $colRef." IN(".implode(',', $sanitizedSearchValues).")";
					}
					else {
						$wheres[] = $colRef." LIKE '%".$db->getEscaped($value)."%'";
					}
					break;

				case 'price':
				case 'number':

					if (is_array($value) && count($value)) {
						$searchValues = [];
						foreach ($value as $val) {
							$normalizedNumber = str_replace(KText::_('DECIMAL_MARK', '.'), '.', (string) $val);
							$sanitizedNumber = floatval($normalizedNumber);
							$searchValues[] = $sanitizedNumber;
						}
						$wheres[] = $colRef." IN(".implode(',', $searchValues).")";
					}
					else {
						$normalizedNumber = str_replace(KText::_('DECIMAL_MARK', '.'), '.', (string) $value);
						$sanitizedNumber = floatval($normalizedNumber);
						$wheres[] = $colRef." = ".$sanitizedNumber;
					}

					break;
			}

		}

		return $wheres;
	}


	/**
	 * Plain string columns are unified at varchar(255). Not wider: utf8mb4 charges 4 bytes per
	 * character, so a varchar(1000) column costs 4000 bytes of the 65535-byte row limit, and the wide
	 * tables (questions, users, answers) exhaust that long before every column is converted. Narrower
	 * widths survive where they must - an indexed column cannot be widened past InnoDB's key limit -
	 * and those carry an explicit 'dataType'.
	 *
	 * A numerically-typed field is no longer a flavour of string: use the 'number' or 'money'
	 * property type, which carry the right column type of their own.
	 *
	 * @return string
	 */
	public function getDefaultDataType() {
		return 'varchar(255)';
	}


	/**
	 * How many suffixed candidates to try before giving up.
	 *
	 * A ceiling rather than an open loop: if a hundred variants of a value are all taken, something
	 * is wrong with the data and hammering the database further will not fix it.
	 */
	const COPY_SUFFIX_ATTEMPTS = 100;

	/**
	 * Derives a value that will not collide when the record is copied.
	 *
	 * Declare 'unique' => true on a property whose column carries a UNIQUE index. Copying such a
	 * record would otherwise fail with a raw "Duplicate entry 'EUR' for key 'code'" - an error that
	 * names an index and leaves the operator to work out which field on the form that was.
	 *
	 * Copying is then only allowed if the definition also says how to make the value distinct:
	 *
	 *   'unique' => true, 'copySuffix' => true       // "Autumn Sale" -> "Autumn Sale (1)"
	 *   'unique' => true, 'copySuffix' => function($value, $attempt) { return $value.'-'.$attempt; }
	 *
	 * Without 'copySuffix' the copy is refused, and that is often the right answer: a currency code
	 * is ISO 4217, and "EUR (1)" is not a currency. Better to say so than to invent one.
	 *
	 * @param string $key
	 * @param object $data
	 * @return mixed
	 * @throws Exception if the value is unique and no distinct one can be produced
	 */
	public function getValueForCopy($key, $data) {

		$value = parent::getValueForCopy($key, $data);

		if (!$this->getPropertyDefinition('unique', false)) {
			return $value;
		}

		// Nothing to disambiguate - an empty value is not what a UNIQUE index is usually guarding,
		// and inventing "(1)" out of nothing would be worse than letting the database decide.
		if ($value === null || $value === '') {
			return $value;
		}

		$suffixMaker = $this->getCopySuffixMaker();

		if ($suffixMaker === null) {
			throw new Exception(KText::sprintf(
				'This record cannot be copied because the %s has to stay unique, and there is no rule for '
				.'making a copy\'s %s different. Create a new record instead.',
				$this->getPropertyDefinition('label', $this->propertyName),
				$this->getPropertyDefinition('label', $this->propertyName)),
				KenedoProperty::ERROR_COPY_NOT_POSSIBLE);
		}

		for ($attempt = 1; $attempt <= self::COPY_SUFFIX_ATTEMPTS; $attempt++) {

			$candidate = $this->fitToMaxLength(call_user_func($suffixMaker, $value, $attempt), $value, $attempt);

			if ($this->isValueFree($candidate)) {
				return $candidate;
			}

		}

		throw new Exception(KText::sprintf(
			'Could not find a free %s for the copy - every variant of "%s" is already taken.',
			$this->getPropertyDefinition('label', $this->propertyName), $value),
			KenedoProperty::ERROR_COPY_NOT_POSSIBLE);

	}

	/**
	 * The callable that turns a value plus an attempt number into a candidate, or NULL when the
	 * definition does not allow copying a unique value at all.
	 *
	 * @return callable|null
	 */
	protected function getCopySuffixMaker() {

		$suffix = $this->getPropertyDefinition('copySuffix', null);

		if (is_callable($suffix)) {
			return $suffix;
		}

		if ($suffix === true) {
			return function($value, $attempt) {
				return $value.' ('.$attempt.')';
			};
		}

		return null;

	}

	/**
	 * Keeps a candidate within the column, shortening the ORIGINAL rather than the suffix - the
	 * suffix is the part that makes it unique, so truncating that would defeat the exercise.
	 *
	 * @param string $candidate
	 * @param string $value
	 * @param int $attempt
	 * @return string
	 */
	protected function fitToMaxLength($candidate, $value, $attempt) {

		$maxLength = (int)$this->getPropertyDefinition('maxLength', 0);

		if ($maxLength <= 0 || mb_strlen($candidate) <= $maxLength) {
			return $candidate;
		}

		$overflow = mb_strlen($candidate) - $maxLength;
		$shortened = mb_substr($value, 0, max(0, mb_strlen($value) - $overflow));

		return call_user_func($this->getCopySuffixMaker(), $shortened, $attempt);

	}

	/**
	 * Whether the column has no row holding this value yet.
	 *
	 * @param string $candidate
	 * @return bool
	 */
	protected function isValueFree($candidate, $excludeId = null) {

		$tableName = $this->model->getTableName();

		if (!$tableName) {
			return true;
		}

		$db = KenedoPlatform::getDb();

		$query = "SELECT COUNT(*) FROM ".$db->getQuoted($tableName)
			." WHERE ".$db->getQuoted($this->getTableColumnName())." = '".$db->getEscaped($candidate)."'";

		// Editing a record must not collide with itself.
		if ($excludeId) {
			$query .= " AND ".$db->getQuoted($this->model->getTableKey())." <> ".intval($excludeId);
		}

		$db->setQuery($query);

		return ((int)$db->loadResult() === 0);

	}

	/**
	 * Validates the property, and for a 'unique' one also that the value is actually still free.
	 *
	 * Without this the only thing standing between a duplicate and the operator is the database, and
	 * what comes back from there is "Duplicate entry 'EUR' for key 'code'" wrapped in a system error -
	 * an index name where a field name should be, and an instruction to contact support for something
	 * the operator can fix by typing a different value. Checking here puts the message on the field.
	 *
	 * @param object $data
	 * @return bool
	 */
	function check($data) {

		if (!parent::check($data)) {
			return false;
		}

		if (!$this->getPropertyDefinition('unique', false)) {
			return true;
		}

		$value = isset($data->{$this->propertyName}) ? $data->{$this->propertyName} : null;

		// An empty value is not what a UNIQUE index usually guards, and 'required' is the key that
		// governs emptiness - reporting it here too would put two errors on one field.
		if ($value === null || $value === '') {
			return true;
		}

		$currentId = isset($data->{$this->model->getTableKey()}) ? $data->{$this->model->getTableKey()} : null;

		if ($this->isValueFree($value, $currentId)) {
			return true;
		}

		throw KenedoValidationException::forProperty($this, KText::sprintf('Another record already uses the %s "%s". It has to be unique, so please choose a different one.',
			$this->getPropertyDefinition('label', $this->propertyName), $value));

	}

}
