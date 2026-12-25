<?php
class KenedoProperty {

	/**
	 * Redact this property's value in the record copy that gets SERIALIZED INTO THE FORM MARKUP
	 * (default-form.php's data-record attribute, used only for client-side change tracking).
	 * The default keeps the value; a property whose value holds credentials overrides this —
	 * markup is world-readable in every "view source", cache and support screenshot.
	 *
	 * @param object $record the clone that will be json_encoded; mutate in place
	 */
	public function redactRecordForClient($record) {
	}


	/**
	 * Exception code marking a refusal the OPERATOR can act on rather than a fault.
	 *
	 * Copying can be impossible for an ordinary reason - a unique value with no rule for making a
	 * copy distinct. Thrown with this code, a controller can tell that apart from a genuine failure
	 * and answer with the reason instead of "a system error occurred, contact your service provider".
	 */
	const ERROR_COPY_NOT_POSSIBLE = 4090;


	/**
	 * @var string $propertyName Name of the property as part of the type it is currently used
	 */
	public $propertyName;

	/**
	 * An array of arrays holding all information about a property. Written down in each Type.
	 * @see ConfigboxTypeProduct
	 * @var array $propertyDefinition
	 */
	protected $propertyDefinition = array();

	/**
	 * Data set by the Model (holds the data of all properties of the type)
	 * @var object $data
	 */
	protected $data;

	/**
	 * @var KenedoModel $model A reference to the model the property belongs to
	 */
	protected $model;

	/**
	 * @var string[] $cssClasses CSS classes used in the property's wrapping div when shown as form item
	 */
	protected $cssClasses = array();

	/**
	 * @var string $cssId CSS ID used in the property's wrapping div when shown as form item
	 */
	protected $cssId = '';

	protected $default;
	protected $label;
	protected $labelList;
	protected $positionList;
	protected $positionForm;

	protected $makeEditLink;
	protected $component;
	protected $controller;

	protected $listCellWidth;
	protected $canSortBy;
	protected $addSearchBox;
	protected $addDropdownFilter;
	protected $required;
	protected $tooltip;
	protected $hideAdminLabel;

	protected $optionTags;

	protected $storeExternally;
	protected $foreignTableName;
	protected $foreignTableAlias;
	protected $foreignTableKey;

	function __construct($propertyDefinition, KenedoModel $model) {

		$this->modernizeOldPropertySettings($propertyDefinition);

		$this->propertyName = $propertyDefinition['name'];
		$this->propertyDefinition = $propertyDefinition;
		$this->model = $model;

		$this->cssId = 'property-name-'.$this->propertyDefinition['name'];

		$this->cssClasses[] = 'cb-field';
		$this->cssClasses[] = 'property-name-'.$this->propertyDefinition['name'];
		// A field drawn with another template (`formTemplate`) is styled as that template, not as its type: the type's
		// stylesheet (properties/<type>.css, the host's rules for it) targets the markup of the type's own template.
		$drawnAs = !empty($this->propertyDefinition['formTemplate']) ? $this->propertyDefinition['formTemplate'] : $this->propertyDefinition['type'];
		$this->cssClasses[] = 'property-type-'.preg_replace('/[^a-zA-Z0-9_]/', '', (string) $drawnAs);

		if ($this->isRequired()) {
			$this->cssClasses[] = 'required';
		}
		
		if ($this->isVisible() == false) {
			$this->cssClasses[] = 'invisible-field';
		}
		
		if (isset($this->propertyDefinition['options'])) {
			$optionsArray = explode(' ',$this->propertyDefinition['options']);
			foreach ($optionsArray as $fieldOption) {
				$this->propertyDefinition['optionTags'][$fieldOption] = true;
			}
		}
		else {
			$this->propertyDefinition['optionTags'] = array();
		}
		
	}

	/**
	 * Changes old property settings to new names and values
	 * @param array $propDef
	 */
	function modernizeOldPropertySettings(&$propDef) {

		if (isset($propDef['listingwidth'])) {
			$propDef['listCellWidth'] = $propDef['listingwidth'];
			unset($propDef['listingwidth']);
		}

		if (isset($propDef['listing'])) {
			$propDef['positionList'] = $propDef['listing'];
			unset($propDef['listing']);
		}

		if (isset($propDef['order'])) {
			if ($propDef['order'] !== null) {
				$propDef['canSortBy'] = true;
			}
			unset($propDef['order']);
		}

		if (isset($propDef['search'])) {
			if ($propDef['search'] != '0') {
				$propDef['addSearchBox'] = true;
			}
			unset($propDef['search']);
		}

		if (isset($propDef['filter'])) {
			if ($propDef['filter'] != '0') {
				$propDef['addDropdownFilter'] = true;
			}
			unset($propDef['filter']);
		}

		if (isset($propDef['listinglink'])) {
			$propDef['makeEditLink'] = ($propDef['listinglink']) ? true : false;
			unset($propDef['listinglink']);
		}

		// 'size' meant two unrelated things depending on the property type, which is why it is gone:
		// a kilobyte ceiling on a file upload, and a maxlength on a text input. Each now has a name
		// that says which. The property itself is asked which one it is, not the 'type' string: image
		// is an upload just like file without descending from it, and a customization's own upload
		// type goes by a name nobody here could list. Getting it wrong is not loud - the upload limit
		// turns into a maxLength the type never reads, and uploads of any size go through.
		if (isset($propDef['size'])) {

			if ($this->isFileUpload()) {
				$propDef['maxFileSizeKb'] = $propDef['size'];
			}
			else {
				$propDef['maxLength'] = $propDef['size'];
			}

			unset($propDef['size']);
		}

	}

	/**
	 * Whether the property takes an uploaded file, and with it the 'maxFileSizeKb' setting. The upload
	 * types (file, image) say yes, and whatever extends them inherits the answer.
	 * @return bool
	 * @see modernizeOldPropertySettings
	 */
	function isFileUpload() {
		return false;
	}

	/**
	 * Get's you the property's type name (e.g. 'join', 'translatable' etc)
	 * @return string $propertyType
	 */
	function getType() {
		return $this->getPropertyDefinition('type', '');
	}

	/**
	 * Sets the model's record data. It contains the whole data, not just what belongs to the property. To find the info
	 * that 'comes' from that prop, get it via $data->{$this->propertyName}.
	 * @param object $data
	 */
	function setData( $data ) {
		$this->data = $data;
	}

	/**
	 * Tells if the property 'applies'. Applies means that the prop should show in edit forms and (if required) should
	 * be validated. See the propDef appliesWhen, with it you conditions for the prop to apply.
	 *
	 * Conditions across keys are ANDed. Within one key, plain should-values are ALTERNATIVES (an IN
	 * list) and should-values with a leading '!' are EXCLUSIONS that all have to hold - so
	 * array('!a', '!b') reads as "neither a nor b", and mixing the two means "one of the positives,
	 * and none of the negatives". '*' stands for any non-empty value, so '!*' means "applies while
	 * this one is still empty".
	 *
	 * Keep this in step with kenedo.setPropertyVisibility() in assets/kenedo/kenedo.js - the two
	 * evaluate the same definitions, and a form whose two sides disagree hides a field in the browser
	 * that the server still validates, or the reverse.
	 *
	 * @param object $data Typical record data
	 *
	 * @return bool
	 */
	function applies($data) {

		$appliesWhens = $this->getPropertyDefinition('appliesWhen', array());

		if (count($appliesWhens) == 0) {
			return true;
		}

		foreach ($appliesWhens as $propertyName => $shouldValues) {

			if (!is_array($shouldValues)) {
				$shouldValues = array($shouldValues);
			}

			$isValue = !empty($data->$propertyName) ? $data->{$propertyName} : null;

			$positives = array();
			$negatives = array();

			foreach ($shouldValues as $shouldValue) {
				$shouldValue = strval($shouldValue);
				if (substr($shouldValue, 0, 1) === '!') {
					$negatives[] = substr($shouldValue, 1);
				}
				else {
					$positives[] = $shouldValue;
				}
			}

			// Any one of the positives satisfies the condition, but every negative has to.
			if ($positives && $this->matchesAnyShouldValue($isValue, $positives) == false) {
				return false;
			}

			foreach ($negatives as $negative) {
				if ($this->matchesShouldValue($isValue, $negative) == true) {
					return false;
				}
			}

		}

		return true;

	}

	/**
	 * Whether a record value satisfies ONE appliesWhen should-value. '*' means any non-empty value;
	 * anything else is the loose comparison this has always used (note $isValue is null whenever the
	 * record value is empty, so '' as a should-value reads as "is empty").
	 *
	 * @param mixed $isValue The record's value, or null when it is empty
	 * @param string $shouldValue One should-value, with any leading '!' already stripped
	 * @return bool
	 */
	protected function matchesShouldValue($isValue, $shouldValue) {

		if ($shouldValue === '*') {
			return ($isValue !== null);
		}

		return ($isValue == $shouldValue);

	}

	/**
	 * Whether a record value satisfies at least one of several should-values.
	 *
	 * @param mixed $isValue The record's value, or null when it is empty
	 * @param string[] $shouldValues Should-values, with any leading '!' already stripped
	 * @return bool
	 */
	protected function matchesAnyShouldValue($isValue, array $shouldValues) {

		foreach ($shouldValues as $shouldValue) {
			if ($this->matchesShouldValue($isValue, $shouldValue) == true) {
				return true;
			}
		}

		return false;

	}

	/**
	 * The name of the marker a property's form input posts next to its value, or null for none.
	 *
	 * A set of checkboxes with none ticked (or a multiple select with nothing chosen) posts nothing at all, which on
	 * its own reads as "this field was not part of the request". A property whose template posts a hidden marker
	 * names it here, and the marker turns "nothing posted" into a deliberate empty value - both when the property
	 * reads the request (getDataFromRequest()) and when the store task fills in unsent fields from the stored record
	 * (KenedoController::seedRequestFromExistingRecord() asks isInRequest()).
	 *
	 * @return string|null
	 */
	public function getRequestMarkerName() {
		return NULL;
	}

	/**
	 * Whether the request carries this property - its value, or its marker (@see getRequestMarkerName()).
	 *
	 * A property that is in the request is the caller's to decide, also when it is empty; one that is not keeps its
	 * stored value on an update. A property with inputs of its own naming (a nested array, several columns) overrides
	 * this.
	 *
	 * @return bool
	 */
	public function isInRequest() {

		if (KRequest::getVar($this->propertyName, NULL) !== NULL) {
			return true;
		}

		$marker = $this->getRequestMarkerName();

		return ($marker !== NULL && KRequest::getVar($marker, NULL) !== NULL);

	}

	/**
	 * A stored value (from the database, getRecord()) written the way this property's form input posts it - what a
	 * request is seeded with for a field the caller did not send (KenedoController::seedRequestFromExistingRecord(),
	 * ConfigboxSetupAssistant::storeFields()), so that getDataFromRequest() reads it back as the same value.
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	public function getStoredValueAsRequestValue($value) {
		return $value;
	}

	/**
	 * Looks into the query string or POST data and populates the model record's data object with whatever the prop is
	 * dealing with. And sanitizes the input.
	 *
	 * @param $data
	 */
	function getDataFromRequest( &$data ) {

		if (KRequest::getVar($this->propertyName, NULL) === NULL) {
			$data->{$this->propertyName} = NULL;
		}
		else {
			
			if (isset($this->propertyDefinition['optionTags']['ALLOW_RAW'])) {
				// NO stripslashes here. It was magic_quotes_gpc compensation, and magic_quotes was
				// removed in PHP 5.4 — so on any supported PHP it never had slashes to strip and
				// simply ate real ones. KRequest already handles the historic case conditionally
				// (getValue() strips only `if (ini_get('magic_quotes_gpc'))`), which is where that
				// belongs; doing it again unconditionally here corrupted every ALLOW_RAW value
				// containing a backslash.
				//
				// What that cost: `rules` and `calccode` are ALLOW_RAW. A rule whose value contained
				// a quote arrived as invalid JSON (the `\"` lost its backslash), and a malformed rule
				// does not throw — it evaluates false and hides the question it governs. Calculation
				// code lost every backslash it had. Nothing compensated on the way in: the admin form
				// posts a plain hidden input, verbatim.
				//
				// KenedoPropertyTranslatable's ALLOW_RAW branch never had this call, which is the
				// other half of the evidence that it was an artifact rather than a contract.
				$data->{$this->propertyName} = KRequest::getVar($this->propertyName, '', 'METHOD');
			}
			elseif (isset($this->propertyDefinition['optionTags']['ALLOW_HTML'])) {
				$data->{$this->propertyName} = KRequest::getHtml($this->propertyName, '');
			}
			else {
				$data->{$this->propertyName} = KRequest::getString($this->propertyName, '');
			}
		}
		
	}

	/**
	 * Runs any manipulation of the model's record data before storage. That runs before data validation.
	 *
	 * @see KenedoModel::prepareForStorage
	 * @param $data
	 *
	 * @return bool
	 */
	function prepareForStorage( &$data ) {
		return true;
	}

	/**
	 * Validates the model's record data before storage. Use setError to leave user feedback.
	 *
	 * @param $data
	 *
	 * @return bool true if all is well, false otherwise
	 */
	/**
	 * Validates the property's value, THROWING when it is not acceptable.
	 *
	 * A refusal used to be `false` plus a string parked in setError(), which meant every caller had
	 * to remember to ask, and a caller that forgot silently accepted bad data. Throwing removes that
	 * failure mode: ignoring the problem is no longer possible.
	 *
	 * Overriding this in a custom property type? Throw KenedoValidationException::forProperty($this,
	 * $message) instead of setError()+false. Returning false still works - validateData() treats it
	 * as a refusal - but a custom type that returns false WITHOUT setting an error produces a
	 * message nobody can act on, so throwing is the better shape.
	 *
	 * @param object $data The record being validated
	 * @return true
	 * @throws KenedoValidationException if the value is not acceptable
	 * @see docs/migration-to-cb4/exceptions-and-validation.md
	 */
	function check( $data ) {

		if ($this->isRequired() && $this->applies($data)) {

			// A required field must HAVE a value - and zero IS one. empty() calls 0, 0.0, '0' and
			// '0.0000' all empty, and the old strict !== '0' / !== 0 whitelist missed the float and
			// decimal-string forms a number property actually produces - so "minweight: 0" on a
			// shipping method was refused as "cannot be empty", making a zero threshold impossible
			// to store. is_numeric() covers every zero spelling and nothing genuinely absent
			// ('', null, false, []).
			if (empty($data->{$this->propertyName}) && !is_numeric($data->{$this->propertyName})) {
				throw KenedoValidationException::forProperty($this, KText::sprintf('Field %s cannot be empty.', $this->propertyDefinition['label']));
			}
		}
		
		return true;
	}

	/**
	 * Tells which keys of our data object have values that go into the base table during storing.
	 *
	 * IMPORTANT: You must make sure that you add those things that are stored in the base table or they wont't be.
	 *
	 * @param object $data
	 * @return string[] keys of the data object that hold values that get stored in the model's base table.
	 */
	function getDataKeysForBaseTable($data) {
		if ($this->getPropertyDefinition('storeExternally') || $this->usesValueCallbacks()) {
			return array();
		}
		else {
			return array($this->propertyName);
		}
	}

	/**
	 * Runs any storage functionality specific to that property. Whatever you store yourself here you need to remove
	 * from $data (simple unset). What's left of $data will be stored by the model's store method itself.
	 *
	 * @param $data
	 *
	 * @return bool
	 */
	function store(&$data) {

		// The value lives wherever the definition's 'storeValue' callable puts it - there is no
		// column and no side table to write. See usesValueCallbacks().
		if ($this->usesValueCallbacks()) {

			$storeValue = $this->getPropertyDefinition('storeValue');
			$value = isset($data->{$this->propertyName}) ? $data->{$this->propertyName} : NULL;

			// NULL is getDataFromRequest()'s "was not sent" - the value then stays what it is. A field
			// that is cleared arrives as '' (or 0), and that IS handed on.
			if ($value !== NULL && is_callable($storeValue)) {
				call_user_func($storeValue, $value, $this, $data);
			}

			unset($data->{$this->propertyName});

			return true;

		}

		// In case the property has a foreignTableName in its definition, it means it got to be stored in a different
		// table, there is 'foreignTableName', 'foreignTableAlias', 'foreignTableKey' that make the functionality
		// happen
		if ($this->getPropertyDefinition('storeExternally')) {

			// Get those in variables for convenience
			$foreignTableName = $this->getPropertyDefinition('foreignTableName'); // Foreign as in the table we store the property's data in
			$foreignTableKey = $this->getPropertyDefinition('foreignTableKey');
			$baseTableKeyValue = $data->{$this->model->getTableKey()};

			$db = KenedoPlatform::getDb();

			// NULL stores as NULL — and so does the EMPTY STRING. External columns are nullable by
			// convention (the side tables declare NULL DEFAULT NULL throughout), and the '' a form
			// posts for an untouched control means "no value". Under strict SQL the distinction is
			// load-bearing: '' into a numeric column is a refusal ("Incorrect integer value: ''"),
			// and because store() writes every declared column regardless of appliesWhen, that
			// refusal killed the WHOLE record's save for records the property does not even apply
			// to (a plain radio question could not be saved once a cards column existed).
			// A record can also arrive with the property NOT SET AT ALL — an import from a site
			// whose customization layer does not declare it, or any caller that builds a partial
			// record. Semantically that is the same "no value" as NULL and '' above, but reading
			// it raises "Undefined property", and on MAGENTO that is fatal rather than cosmetic:
			// Magento's ErrorHandler promotes warnings to exceptions, so a product import that
			// merely warns on Joomla rolls the whole transaction back here. Coalesce first, then
			// apply the same rule to all three cases.
			$storedValue = $data->{$this->propertyName} ?? NULL;

			if ($storedValue === NULL || $storedValue === '') {
				$value = 'NULL';
			}
			else {
				$value = "'".$db->getEscaped($storedValue)."'";
			}

			// Insert the property's data (or update the regarding column)

			$query = "
			INSERT INTO `".$foreignTableName."` 
			SET 
				`".$this->getTableColumnName()."`   = ".$value.",
				`".$foreignTableKey."`      = '".$db->getEscaped($baseTableKeyValue)."' 
			ON DUPLICATE KEY UPDATE `".$this->getTableColumnName()."` = ".$value;
			$db->setQuery($query);
			$success = $db->query();

			// Now remove the property's var from the data object (so that it won't be included when the model stores the basic data)
			unset($data->{$this->propertyName});

			// Say how things went
			if ($success == false) {
				return false;
			}
			else {
				return true;
			}

		}

		// Nothing to do here, so all went well
		return true;

	}

	/**
	 * @param object $data
	 * @param int $newId
	 * @param int $oldId
	 * @return bool
	 */
    function copy($data, $newId, $oldId) {

        if ($this->getPropertyDefinition('storeExternally') == true) {

        	$logPrefix = get_class($this->model).'\\'.$this->propertyName.'. Type "'.$this->getType().'": ';

        	KLog::log($logPrefix.'Copying data from external table. Elapsed time: '.KLog::time('ModelCopyMethod').'ms', 'custom_copying');

            $db = KenedoPlatform::getDb();

            $foreignTableName = $this->getPropertyDefinition('foreignTableName');
            $foreignTableKey = $this->getPropertyDefinition('foreignTableKey');

            // Make sure that NULL values are in fact stored as NULL
            if (!isset($data->{$this->propertyName})) {
				$query = "
                SELECT IS_NULLABLE, COLUMN_DEFAULT
                FROM INFORMATION_SCHEMA.COLUMNS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = '".$db->getEscaped($foreignTableName)."'
                  AND COLUMN_NAME = '".$db->getEscaped($this->propertyName)."'
                  ";
				$db->setQuery($query);
				$info = $db->loadAssoc();
				if ($info['IS_NULLABLE'] == 'NO' OR $info['IS_NULLABLE'] === false) {
					if (isset($this->propertyDefinition['default'])) {
						$value = "'".$this->propertyDefinition['default']."'";
					}
                    elseif($info['COLUMN_DEFAULT'] !== NULL) {
						$value = "'".$db->getEscaped($info['COLUMN_DEFAULT'])."'";
					}
					else {
						$msg = 'Tried to copy value for property "'.$this->propertyName.'" of model "'.get_class($this->model).'. ';
						$msg .= 'But there is no value and no default value is defined in property definition or column default in DB column. Skipping the copy.';
						KLog::log($msg, 'custom_copying');
						KLog::log($msg, 'warning');
						return true;
					}
				}
				else {
					$value = 'NULL';
				}
            }
            else {
                $value = "'".$db->getEscaped($data->{$this->propertyName})."'";
            }

            try {
				$query = "
				INSERT INTO `".$foreignTableName."` 
				SET 
					`".$this->propertyName."`   = ".$value.",
					`".$foreignTableKey."`      = '".$db->getEscaped($newId)."' 
				ON DUPLICATE KEY UPDATE `".$this->propertyName."` = ".$value;
				$db->setQuery($query);
				$db->query();
            }
            catch(Exception $e) {
            	$msg = 'Property '.get_class($this).'\\'.$this->propertyName.' encountered an SQL error during insert in external table.';
            	KLog::log($msg, 'db_error');
				KLog::log($msg, 'custom_copying');

				// A failed INSERT is nothing the operator can act on, so it travels as a system
				// exception and its detail stays in the log. The model's catch rolls the copy back.
            	throw KenedoSystemException::fromException($e, $msg);
            }

			return true;

        }

        return true;
    }

	/**
	 * Reads this property's value out of a transfer package's record.
	 *
	 * ABSENT IS NOT THE SAME AS NULL, and conflating the two breaks transfers BETWEEN PLATFORMS. A
	 * property definition can be scoped with 'platforms' (layoutname is joomla/wordpress/standalone
	 * only), so a package written on Magento simply has no key for it - while the COLUMN exists on every
	 * platform, and is NOT NULL. Forcing NULL here therefore killed the import with "Column 'layoutname'
	 * cannot be null", four levels down, on the first Magento-to-Joomla transfer anybody tried.
	 *
	 * Leaving the field off the data object instead hands the decision to KenedoModel::store(), which
	 * already fills the DECLARED default for any column-backed property the data does not carry - the
	 * mechanism that puts 'default' in layoutname on Magento in the first place. So the target's own
	 * default stands, which is the right answer for a value the source install had no concept of.
	 *
	 * array_key_exists rather than ??: a value that IS null in the package stays null.
	 */
	function getDataFromTransferRecord(&$data, $transferRecord, $propertyFilePaths, $filesBaseDir) {

		if (array_key_exists($this->propertyName, (array)$transferRecord)) {
			$data->{$this->propertyName} = $transferRecord[$this->propertyName];
		}

	}

	function getPropertyChildTransferItems($record) {
		return [];
	}

	/**
	 * @param object $record
	 * @return string[] Property file paths (relative to store's data dir)
	 */
	function getPropertyFilePaths($record) {
		return [];
	}

	/**
	 * Describes what this property POINTS AT, for a product transfer.
	 *
	 * A product does not stand alone: it names a tax class, a customer group, a template, and its
	 * pages name the product, its questions name the page. Moving it to another install means every
	 * one of those has to be re-aimed - and the two kinds need opposite treatment:
	 *
	 *   - a reference INTO the exported set (page -> product, answer -> question) is re-aimed at the
	 *     imported copy of that record;
	 *   - a reference OUT of it (product -> tax class) must not be, because the target install's tax
	 *     class 3 is not this one's. It is resolved by a name the two installs can agree on, and if
	 *     the target has no such record the operator is told rather than given a silent mis-aim.
	 *
	 * Which kind a reference is cannot be decided here - it depends on whether the referenced record
	 * happens to be in the package - so this only reports WHERE the reference points and WHAT would
	 * identify it elsewhere. ConfigboxProductTransferHelper decides.
	 *
	 * Returning NULL (the default) means "this property points at nothing" - the common case.
	 *
	 * @param object $record The record being exported
	 * @return array|null ['model'=>string, 'id'=>mixed, 'displayKey'=>string, 'displayValue'=>string]
	 * @see KenedoPropertyJoin::getExportReference for the real implementation
	 */
	function getExportReference($record) {
		return NULL;
	}

	/**
	 * The shape of this property's value on the wire, as a JSON-schema fragment, for a property
	 * whose value is neither a scalar nor one of the shapes the type generator knows by type name
	 * (a multiselect's list of ids, a rule's authoring form). A grid of cells, a list of objects -
	 * whatever the property reads in getDataFromRequest() and hands out on the record.
	 *
	 * NULL, the default, means "a scalar, or a shape the generator classifies itself". Declaring one
	 * puts the same shape into the read schema, the write schema, the TypeScript type and the PHP
	 * stubs at once, and marks the field writable - the property takes the whole value on a write
	 * and replaces what it holds.
	 *
	 * @return array|null e.g. ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [...]]]
	 * @see ConfigboxTypeGenerator
	 */
	public function getApiValueSchema() {
		return NULL;
	}

	/**
	 * The fields a write over the entity API may name for this property - its own name, unless the property reads
	 * others in getDataFromRequest() (the tax rates of a place: one field per tax class).
	 *
	 * @return string[]
	 */
	public function getApiFieldNames() {
		return array($this->propertyName);
	}

	/**
	 * Pass one of a product import: points the OUTWARD references inside this property's value at
	 * what validation resolved on the target install.
	 *
	 * The importer does this itself for the two shapes it knows - a join's one id and a multiselect's
	 * list of ids (@see ConfigboxProductTransferImportHelper::applyResolvedReferences). A property
	 * whose value holds references in a shape of its own - a grid of cells naming parts - marks its
	 * export reference with `ownsValue` and is handed the resolution here instead, so the importer
	 * never has to know the shape.
	 *
	 * @param object $data The record being built for store()
	 * @param array $reference What this property's getExportReference() returned on the source
	 * @param array $resolvedById source id => target id, for the referenced model
	 * @return void
	 */
	public function applyResolvedTransferReferences($data, array $reference, array $resolvedById) {
	}

	/**
	 * Pass two of a product import: re-aims the INWARD references this property holds - ids of
	 * records the package itself created - now that those records exist and the id map is complete.
	 *
	 * The importer rewrites rule, calculation and override columns itself; a property that stores
	 * its references somewhere the importer cannot see (a side table, a JSON shape of its own) does
	 * it here. The default does nothing.
	 *
	 * @param int $newId The record's id on the target
	 * @param mixed $value The property's value as the package carried it
	 * @param array $copyIds KenedoModel::$copyIds - model name => source id => target id
	 * @param array $resolvedReferences What validation resolved for outward references
	 * @return void
	 * @see ConfigboxProductTransferImportHelper::remapRulesAndCalculationProperties
	 */
	public function remapTransferReferences($newId, $value, array $copyIds, array $resolvedReferences) {
	}

	/**
	 * Tells if the record can be deleted (as far as the prop is concerned)
	 * @param int $recordId
	 *
	 * @return boolean
	 */
	function canDelete($recordId) {
		return true;
	}

	/**
	 * Whether this property means "those records BELONG to this one", and if so where they are.
	 *
	 * A property that says yes is declaring COMPOSITION, not a reference: the child rows have no life
	 * of their own once the parent is gone. That is exactly the question a cascading delete has to ask
	 * of a model, and it is the same one `copy()` answers by recursing - so it is asked of the
	 * property rather than restated by whoever walks the graph, and one answer serves both.
	 *
	 * NULL - the default, and the right answer for almost every type - means "nothing of mine hangs
	 * off this record". A `join` or a `multiselect` POINTS at other records without owning them, and a
	 * relation returned from one would have a product delete take its tax class with it.
	 *
	 * @return array|null ['model'=>string, 'foreignKey'=>string, 'label'=>string] - the child model
	 *   class, the property name on it that holds the key back to here, and an operator-facing name
	 *   for those records.
	 * @see KenedoModel::getChildRelations which collects these
	 * @see KenedoPropertyChildentries::getChildRelation the one implementation
	 */
	public function getChildRelation() {
		return NULL;
	}

	/**
	 * Whether a transfer package may CREATE child records through this property, and if so of which
	 * model and by which foreign key - the import-side mirror of @see getPropertyChildTransferItems,
	 * decided by the same property definitions, so what an import accepts is exactly what an export
	 * produces.
	 *
	 * NULL - the default - means "no records travel through me", so an import that meets some under
	 * this property refuses them rather than creating whatever the package claims.
	 *
	 * @return array|null ['model'=>string, 'foreignKey'=>string]
	 * @see KenedoPropertyChildentries::getTransferChildRelation the one implementation
	 * @see ConfigboxProductTransferImportHelper::importNode the caller
	 */
	public function getTransferChildRelation() {
		return NULL;
	}

	/**
	 * Delete what needs deleting for that prop specifically. Model's delete method does the rest.
	 *
	 * A PROPERTY DOES ITS DATABASE WORK HERE. IT NEVER DELETES A FILE - @see getDeletionFilePaths.
	 *
	 * A delete has two kinds of effect and only one of them can be taken back. Rows are inside the
	 * transaction and a rollback undoes them. `unlink()` is not and does not: a delete that failed
	 * halfway used to restore every row while the uploaded images stayed gone, leaving records
	 * pointing at files that no longer exist. So the file removal moved out of here entirely, to
	 * after the commit.
	 *
	 * @param int $id Record ID
	 * @param string $tableName (Probably phased out already)
	 *
	 * @return bool
	 * @see getDeletionFilePaths
	 */
	function delete ( $id, $tableName ) {

		if ($this->getPropertyDefinition('storeExternally')) {

			// Get those in variables for convenience
			$foreignTableName = $this->getPropertyDefinition('foreignTableName');
			$foreignTableKey = $this->getPropertyDefinition('foreignTableKey');

			$db = KenedoPlatform::getDb();
			$query = "
			DELETE FROM `".$foreignTableName."` 
			WHERE `".$foreignTableKey."` = '".$db->getEscaped($id)."'";
			$db->setQuery($query);
			$success = $db->query();

			// The old `return false` here went nowhere - KenedoModel::delete() never read it - so a
			// failed external-table delete left orphan rows and said nothing at all. It is logged
			// now. Deliberately NOT thrown: on an install that already carries such orphans, turning
			// this into a hard failure would block deletes that work today, and that is a decision
			// for whoever is looking at the log, not for this line.
			if ($success == false) {
				KLog::log('Deleting externally stored data for property '.$this->propertyName.' of model '.$this->model->getModelName().' failed. Table was '.$foreignTableName.', key '.$foreignTableKey.' = '.$id.'. Database error was: '.$db->getErrorMsg(), 'error');
			}

		}

		return true;
	}

	/**
	 * The files this property owns for a record — named, never removed.
	 *
	 * THE OTHER HALF OF delete(). A delete's rows can be rolled back and its files cannot, so the
	 * two happen at different times: `KenedoModel::delete()` asks this BEFORE it starts (afterwards
	 * the record is gone and nobody can answer), and hands the answer to
	 * `KenedoDatabase::deferUntilCommit()`, which removes the files once the OUTERMOST transaction
	 * commits — and never if anything rolls back. A property needs to know none of that; it only has
	 * to name its files.
	 *
	 * The same call is what a confirmation dialog uses to tell an operator what a delete will take
	 * with it, so what they were shown and what actually goes are one list from one piece of code.
	 *
	 * WHY A SEPARATE METHOD RATHER THAN A `$dryRun` FLAG ON delete(), which is the obvious shape and
	 * is wrong: property classes are an extension point (`<customization>/properties/`), and a client
	 * install may well override `delete($id, $tableName)`. Adding a third parameter to the base makes
	 * every such override an INCOMPATIBLE SIGNATURE — a fatal error when the class is loaded, taking
	 * the site down rather than degrading. A new method cannot collide with anything: an override
	 * that has never heard of it simply inherits this default and reports nothing.
	 *
	 * The cost of that safety is that such a property keeps unlinking inside its own delete() and
	 * goes unreported — exactly the behaviour it has today, which is the right thing for it to fall
	 * back to.
	 *
	 * @param int $id Record ID
	 * @return string[] Absolute paths. Empty for every property but file and image.
	 * @see KenedoModel::getDeletionFilePaths
	 * @see KenedoDatabase::deferUntilCommit
	 */
	public function getDeletionFilePaths($id) {
		return array();
	}

	/**
	 * Whether a record OTHER than $recordId names $fileName in this property's column - asked by the
	 * file and image properties before they remove "the previous file" of a record.
	 *
	 * THE IMPORT TRAP THIS CLOSES. A product import hands store() the package's record, file name
	 * included, so the base row is written with the SOURCE's file name before the property moves the
	 * package's file into place under a new name. The property then reads that name back as "the
	 * previous file" and removed it - and on a site that already has the source product (an import
	 * beside the original, the sample-data seeder, a copy imported by hand) that file is the
	 * original's picture. A name still named by another row is somebody else's file and stays.
	 *
	 * @param string $fileName
	 * @param mixed  $recordId
	 * @return bool
	 */
	protected function isFileNameUsedByAnotherRecord($fileName, $recordId) {

		if ((string) $fileName === '') {
			return false;
		}

		if ($this->getPropertyDefinition('storeExternally')) {
			$table = $this->getPropertyDefinition('foreignTableName');
			$key = $this->getPropertyDefinition('foreignTableKey');
		}
		else {
			$table = $this->model->getTableName();
			$key = $this->model->getTableKey();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `".$table."` WHERE `".$this->propertyName."` = :name AND `".$key."` <> :id",
			array('name' => (string) $fileName, 'id' => (string) $recordId));

		return ((int) $db->loadResult() > 0);

	}

	/**
	 * A product import is about to store a record of a package: the row keeps the name of the file it HAS here, and
	 * storing gives it another one only where the package brings another file. With the source's file name in the row,
	 * two records on the same site shared one file, and an unchanged picture got a new address.
	 *
	 * Nothing to do for properties without files.
	 *
	 * @param object   $data The record, as getDataFromTransferRecord() left it
	 * @param int|null $id   The record it is written over; null for a new one
	 * @return void
	 */
	public function keepOwnFileName($data, $id) {
	}

	/**
	 * Removes files of a record that has others now. For after the commit, so a failure is logged only.
	 *
	 * @param string[] $paths
	 * @return void
	 */
	protected function removeFiles(array $paths) {
		foreach ($paths as $path) {
			if (is_file($path) && !unlink($path)) {
				KLog::log('Could not delete the previous file '.$path.' of property '.$this->propertyName.' in model '.$this->model->getModelName().'.', 'error');
			}
		}
	}

	/**
	 * @param object $data Data from KenedoModel::getRecord()
	 * @return string HTML with the property's form output
	 * @see KenedoModel::getRecord()
	 */
	function getPropertyFormOutput($data) {
		$this->setData($data);

		ob_start();

		if ($this->usesWrapper()) {
			?>
			<div class="<?php echo $this->renderCssClasses();?>" data-property-definition="<?php echo hsc(json_encode($this->getPropertyDefinition()));?>">
				<?php if ($this->doesShowAdminLabel()) { ?>
					<div class="property-label"><?php echo $this->getLabelAdmin();?></div>
				<?php } ?>
				<div class="property-body"><?php echo $this->getBodyAdmin();?><?php echo $this->getHelpTextHtml();?><?php echo $this->getInheritedHintHtml();?></div>
			</div>
			<?php
		}
		else {
			echo $this->getBodyAdmin();
		}

		return ob_get_clean();
	}

	/**
	 * The definition's `helpText`: a line under the field that is always shown ("0 keeps it forever."), unlike the
	 * tooltip behind the label. Every form renderer puts it right after the field's body - getPropertyFormOutput() and
	 * tmpl/default-form.php - unless the type's own template places it (rendersHelpTextItself()).
	 *
	 * @return string HTML, '' when there is none
	 */
	public function getHelpTextHtml() {
		if ($this->rendersHelpTextItself()) {
			return '';
		}
		$text = (string) $this->getPropertyDefinition('helpText', '');
		return ($text === '') ? '' : '<div class="form-text cb-field-help">'.hsc($text).'</div>';
	}

	/**
	 * @return bool Whether this type's template shows `helpText` itself (then getHelpTextHtml() leaves it out)
	 */
	protected function rendersHelpTextItself() {
		return false;
	}

	/**
	 * The line under a field that says what applies while it leaves the decision to a level above it
	 * (`inheritedValue`, see getInheritedValue()). Every form renderer puts it right after the field's
	 * body - getPropertyFormOutput() and tmpl/default-form.php.
	 *
	 * @return string HTML, '' when there is nothing to say
	 */
	public function getInheritedHintHtml() {

		return self::renderInheritedHint($this->getInheritedValue());
	}

	/**
	 * The line under a field from an `inheritedValue` answer - with the chain of levels where the answer
	 * has one (`cascade`): each level with its value, the one that decides marked, `hint` as the result.
	 * Also for the templates that draw a field themselves.
	 *
	 * @param array $inherited getInheritedValue()
	 * @return string HTML, '' when there is nothing to say
	 */
	public static function renderInheritedHint(array $inherited) {

		// A contradiction between this field and what applies from elsewhere: said as a warning, after the rest.
		$warning = empty($inherited['warning']) ? '' : '<div class="alert alert-warning py-1 px-2 mt-1 mb-0 small property-inherited-warning" role="note">'.hsc($inherited['warning']).'</div>';

		if (empty($inherited['cascade'])) {
			return (empty($inherited['hint']) ? '' : '<div class="form-text property-inherited-hint">'.hsc($inherited['hint']).'</div>').$warning;
		}

		$html = '<div class="form-text property-inherited-hint property-inherited-cascade">';

		if (!empty($inherited['cascadeTitle'])) {
			$html .= '<div class="property-cascade-title">'.hsc($inherited['cascadeTitle']).'</div>';
		}

		$html .= '<ol class="property-cascade">';

		foreach ($inherited['cascade'] as $step) {
			$classes = 'property-cascade-step'.(!empty($step['decides']) ? ' is-deciding' : '').(!empty($step['self']) ? ' is-self' : '');
			$html .= '<li class="'.$classes.'" data-level="'.hsc(isset($step['level']) ? $step['level'] : '').'">';
			$html .= '<span class="property-cascade-level">'.hsc($step['label']).'</span>: ';
			$html .= '<span class="property-cascade-value">'.hsc($step['valueText']).'</span>';
			if (!empty($step['decides']) && !empty($inherited['cascadeDecides'])) {
				$html .= ' <span class="badge text-bg-primary property-cascade-decides">'.hsc($inherited['cascadeDecides']).'</span>';
			}
			$html .= '</li>';
		}

		$html .= '</ol>';

		if (!empty($inherited['hint'])) {
			$html .= '<div class="property-cascade-result">'.hsc($inherited['hint']).'</div>';
		}

		return $html.'</div>'.$warning;
	}

	/** @var array|null What getInheritedValue() answered for the record in $this->data */
	protected $inheritedValue = null;

	/** @var object|null The record $inheritedValue was worked out for */
	protected $inheritedValueFor = null;

	/**
	 * What applies while this field leaves the decision to a level above it - the store setting, a
	 * customer group, a parent record. Declared with the definition key `inheritedValue`, a callable
	 * `(object $record, KenedoProperty $property): array|null` that answers for the record on the form:
	 *
	 *   placeholder  shown in an empty text or number input - the value that applies instead ('10')
	 *   hint         a line under the field saying what takes effect ('While empty, the store
	 *                setting applies: 10 %')
	 *   tooltip      added to the field's tooltip - the order the levels are looked at in
	 *   choice       (dropdowns) the choice that means "use the level above", and
	 *   choiceLabel  the label that choice gets instead - 'Use the store setting (Yes)'
	 *   cascade      the chain of levels that decides, least specific first - each an array with
	 *                level, label, valueText, decides (bool), self (bool: this field's own level);
	 *                drawn as a list under the field, `hint` then says what comes of it
	 *   cascadeTitle a heading for that list, cascadeDecides the badge on the deciding level
	 *   warning      a contradiction the field is part of, shown as a warning under it (a sales
	 *                partner that may order but gets its prices on request)
	 *
	 * Every key is optional. The callable must work the value out with the same code the feature reads
	 * it with, so the form never promises something else than what happens. It is called at most once
	 * per record and form.
	 *
	 * @return array (empty when the definition declares nothing)
	 * @see docs/technical/com_configbox_property_definition_settings.md (section 14)
	 */
	public function getInheritedValue() {

		$callable = $this->getPropertyDefinition('inheritedValue');

		if (!$callable || !is_callable($callable)) {
			return array();
		}

		$record = $this->data ? $this->data : new stdClass();

		if ($this->inheritedValue === null || $this->inheritedValueFor !== $record) {
			$answer = call_user_func($callable, $record, $this);
			$this->inheritedValue = is_array($answer) ? $answer : array();
			$this->inheritedValueFor = $record;
		}

		return $this->inheritedValue;
	}

	/**
	 * Returns the prop's label for admin forms
	 * @see KenedoView::prepareTemplateVarsForm
	 * @return string
	 */
	function getLabelAdmin() {

		// tooltipAsText: the tooltip shows as text elsewhere (an intra-list's toolbar), not behind an icon.
		if (isset($this->propertyDefinition['tooltip']) && empty($this->propertyDefinition['tooltipAsText'])) {
			// What applies instead of this field (inheritedValue) is part of what the tooltip says.
			$inherited = $this->getInheritedValue();
			$tooltip = $this->propertyDefinition['tooltip'];
			if (!empty($inherited['tooltip'])) {
				$tooltip .= '<br><br>'.hsc($inherited['tooltip']);
			}
			return KenedoHtml::getTooltip(hsc($this->propertyDefinition['label']), $tooltip);
		}
		else {
			return hsc(isset($this->propertyDefinition['label']) ? $this->propertyDefinition['label'] : '');
		}
	}

	/**
	 * The field's name for an API consumer, falling back to the admin label.
	 *
	 * WHY A SECOND NAME AT ALL. `label` and `tooltip` are written for a store operator standing in
	 * front of a form - they assume the surrounding screen, they say "this" and "here", they use the
	 * shop's own vocabulary, and they are often phrased as a question ("What happens, when the system
	 * changes a selection?"). All of that is right on the form and wrong in a schema, where the reader
	 * is a developer with no screen, no context, and a field name rather than a form row.
	 *
	 * `apiTitle` and `apiDescription` are the API-facing pair, named after the two members OpenAPI and
	 * JSON Schema use for exactly this - `title` for the short human name, `description` for the
	 * prose - so the mapping out is one to one and nobody has to invent a translation.
	 *
	 * Both fall back, so a definition that says nothing new keeps working and only fields whose admin
	 * wording genuinely misleads a developer need the extra keys.
	 *
	 * @return string
	 * @see getApiDescription()
	 * @see docs/technical/com_configbox_property_definition_settings.md
	 */
	function getApiTitle() {

		$title = (string) $this->getPropertyDefinition('apiTitle', '');

		return ($title !== '') ? $title : (string) $this->getPropertyDefinition('label', '');
	}

	/**
	 * The field's prose for an API consumer, falling back to the admin tooltip.
	 *
	 * @return string
	 * @see getApiTitle()
	 */
	function getApiDescription() {

		$description = (string) $this->getPropertyDefinition('apiDescription', '');

		if ($description !== '') {
			return $description;
		}

		$tooltip = (string) $this->getPropertyDefinition('tooltip', '');

		if ($tooltip !== '') {
			return $tooltip;
		}

		return self::getStructuralApiDescription($this->propertyName);
	}

	/**
	 * Whether this field is a secret: accepted on writes, present on server-side records, but never
	 * returned by the API. Declared as `'apiSensitive' => true` in the property definition.
	 *
	 * The strip happens in ConfigboxApiRecord::project() and the listing path, so every surface that
	 * reads through the shared layer (HTTP, MCP) agrees. The generated read schema marks the field
	 * `writeOnly` - the JSON Schema term for exactly this contract.
	 *
	 * @return bool
	 * @see docs/technical/com_configbox_property_definition_settings.md
	 */
	function isApiSensitive() {
		return !empty($this->getPropertyDefinition('apiSensitive', false));
	}

	/**
	 * API prose for the handful of field names that mean the same thing on every entity.
	 *
	 * A LAST RESORT, AND DELIBERATELY TINY. Guessing a field's meaning from its name is how
	 * documentation starts lying, so this covers only the structural fields whose meaning is fixed by
	 * the framework itself rather than by the entity: the primary key, the two timestamps, the sort
	 * position and the publish flag. Those recur on almost every entity and mean exactly one thing
	 * each, which is why writing them out 42 times would be duplication rather than diligence.
	 *
	 * Everything else - including innocent-looking names like `title` and `name`, which mean something
	 * different on a product than on a tax class - gets an explicit `apiDescription` or nothing.
	 *
	 * @param string $propertyName
	 * @return string '' when the name is not one of the structural few
	 */
	public static function getStructuralApiDescription($propertyName) {

		$structural = array(
			'id' => 'Primary key. Assigned on create; send it only in the URL of a read, update or delete.',
			'ordering' => 'Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.',
			'published' => 'Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront.',
			'created_at' => 'When this record was first written. Set once, on insert, and maintained automatically - never send it.',
			'updated_at' => 'When this record was last written. Maintained automatically - never send it.',
		);

		return isset($structural[$propertyName]) ? $structural[$propertyName] : '';
	}

	/**
	 * Returns CSS classes for the prop's HTML wrapper in the admin form
	 * @return string
	 */
	function renderCssClasses() {
		return implode(' ',$this->cssClasses);
	}

	/**
	 * Returns the ID attribute value for  the prop's HTML wrapper in the admin form
	 * @return string
	 */
	function getCssId() {
		return $this->cssId;
	}

	/**
	 * Returns the name of the prop
	 * @return string
	 */
	function getName() {
		return $this->propertyName;
	}

	/**
	 * With a $key, it returns the corresponding value from THAT prop's definition (e.g. 'tooltip' -> 'some value'
	 * Without a $key, you get the whole array of THIS props definition.
	 *
	 * Asking for 'default' answers for the platform that is running - see 'platformDefaults' in
	 * getDefaultForThisPlatform. Code that wants the platform-neutral declaration (type generation,
	 * API examples) reads $this->propertyDefinition directly and is unaffected.
	 *
	 * @see ConfigboxModelExamples::getPropertyDefinitions
	 * @see getDefaultForThisPlatform
	 * @param string $key
	 * @param mixed $default Fallback value to return in case there is no value for the $key
	 *
	 * @return array|mixed|null
	 */
	final function getPropertyDefinition($key = NULL, $default = NULL) {

		if ($key) {

			if ($key === 'default') {
				return $this->getDefaultForThisPlatform($default);
			}

			if (isset($this->propertyDefinition[$key])) {
				return $this->propertyDefinition[$key];
			}
			else {
				return $default;
			}
		}
		else {
			return $this->propertyDefinition;
		}
	}

	/**
	 * The value a new record starts with on the platform that is running.
	 *
	 * Normally that is the definition's 'default'. A property that is off or meaningless on one host
	 * says so with 'platformDefaults' => array('magento2' => 0), which is what the per-platform
	 * if-blocks in the models used to do imperatively. It changes the value a fresh record is BORN
	 * with, nothing else: the column and its DB-level default are the same everywhere, because the
	 * schema is one set of migrations for every host, and existing records are never touched.
	 *
	 * Pair it with 'platforms' - that hides the field and drops its 'required'; this decides what
	 * lands in the column while it is hidden.
	 *
	 * @param mixed $fallback Value to return when no default is declared at all
	 * @return mixed
	 * @see appliesToThisPlatform
	 */
	public function getDefaultForThisPlatform($fallback = NULL) {

		$platformDefaults = isset($this->propertyDefinition['platformDefaults']) ? $this->propertyDefinition['platformDefaults'] : NULL;

		if (is_array($platformDefaults) && array_key_exists(KenedoPlatform::getName(), $platformDefaults)) {
			return $platformDefaults[KenedoPlatform::getName()];
		}

		if (isset($this->propertyDefinition['default'])) {
			return $this->propertyDefinition['default'];
		}

		return $fallback;
	}

	/**
	 * Returns the cell content for that record's prop in the admin listing table. Can be (sanitized) HTML.
	 * @param object $record
	 *
	 * @return string
	 */
	function getCellContentInListingTable($record) {

		$content = $this->getOutputValueFromRecordData($record);

		if ($this->getPropertyDefinition('makeEditLink')) {
			$content = $this->wrapWithEditLink($content, $record);
		}

		return $content;

	}

	/**
	 * The list cell of a property whose value is TEXT - a name, a street, a phone number, whatever a
	 * customer or an employee typed: the text escaped, so that markup in it shows as it was typed and
	 * never runs in the back office (the list cells, and the locked and read-only values of a form,
	 * which print this cell). Until December 2026 the base cell printed the stored value as it was,
	 * and a customer's address line `<img src=x onerror=...>` ran in the customer's screen (G12).
	 *
	 * A `listValue` callback draws the cell itself and returns HTML; that is left as it is.
	 *
	 * @param object $record
	 * @return string HTML
	 */
	protected function getTextCellContent($record) {

		$callback = $this->getPropertyDefinition('listValue');
		$content = (string) $this->getOutputValueFromRecordData($record);

		if (!($callback && is_callable($callback))) {
			$content = hsc($content);
		}

		if ($this->getPropertyDefinition('makeEditLink')) {
			$content = $this->wrapWithEditLink($content, $record);
		}

		return $content;

	}

	/**
	 * Gives you a nice, human-readable version of what the property stores. E.g. "Yes" in boolean prop, etc.
	 *
	 * @param $record
	 *
	 * @return string
	 */
	function getOutputValueFromRecordData($record) {
		return $record->{$this->propertyName};
	}

	/**
	 * @param string $cellContent HTML-escaped string with cell content
	 * @param object $record Record shown
	 * @see getCellContentInListingTable
	 *
	 * @return string
	 */
	function wrapWithEditLink($cellContent, $record) {

		$option = $this->getPropertyDefinition('component');
		$controller = $this->getPropertyDefinition('controller');

		// A REFERENCE column links to the record it points AT, not to the row it sits in. This used
		// the listing row's own primary key regardless, so the "Products in this list" intra-list
		// linked to the product form with the XREF ROW's id — an id no product usually has, which
		// opened a blank form with every field empty. It read as translations failing to load; it was
		// the wrong record all along.
		//
		// Everything else still links to its own row, which is what an `id` or title column wants.
		if (in_array($this->getType(), array('join', 'calculation'), true) && isset($record->{$this->propertyName})) {
			$recordId = $record->{$this->propertyName};
		}
		else {
			$recordId = $record->{$this->model->getTableKey()};
		}

		// A nullable reference that is not set points at nothing; a link to id 0 would open an empty
		// "new record" form, which is worse than no link.
		if (!intval($recordId)) {
			return $cellContent;
		}
		$returnUrl = KLink::base64UrlEncode(KLink::getRoute( 'index.php?option='.hsc($option).'&controller='.hsc($controller), false ));
		$href = KLink::getRoute('index.php?option='.hsc($option).'&controller='.hsc($controller).'&task=edit&id='.intval($recordId) . '&return=' . $returnUrl);

		ob_start();
		?>
		<a class="cb-list-link"
		   data-controller="<?php echo hsc($controller);?>"
		   data-task="edit"
		   data-id="<?php echo intval($recordId);?>"
		   data-return-url="<?php echo hsc($returnUrl);?>"
		   title="<?php echo hsc(KText::_('ID').' '.intval($recordId));?>"
		   href="<?php echo $href;?>">
			<?php echo $cellContent;?>
		</a>
		<?php
		return ob_get_clean();


	}

	/**
	 * The label a LISTING uses for the property - its column heading, its search box placeholder and
	 * its filter dropdown.
	 *
	 * A form label may be a whole question ("Should the product be displayed?") because that is what
	 * reads well next to an input. The same text makes a terrible column heading, so a property
	 * definition can declare a short 'labelList' ("Active") beside it. Everything the listing prints
	 * asks here, so the heading and its filter never disagree.
	 *
	 * @return string The short label if one is declared, else the form label, else the property name
	 */
	function getListLabel() {

		if ($this->getPropertyDefinition('labelList')) {
			return $this->getPropertyDefinition('labelList');
		}

		if ($this->getPropertyDefinition('label')) {
			return $this->getPropertyDefinition('label');
		}

		return $this->propertyName;

	}

	/**
	 * Returns whatever should go into the cells of the header row of the kenedo listing.
	 *
	 * @param array[] $orderingInstructions
	 * @return string (HTML or just the escaped label)
	 */
	function getHeaderCellContentInListingTable($orderingInstructions) {

		$label = $this->getListLabel();

		if ($this->getPropertyDefinition('canSortBy') == true) {

			ob_start();

			// Prime settings for ordering
			$isActive = false;
			$direction = '';

			// Check ordering instructions and get settings for this prop
			foreach ($orderingInstructions as $orderingInfoItem) {
				if ($orderingInfoItem['propertyName'] == $this->propertyName) {
					$isActive = true;
					$direction = (strtolower($orderingInfoItem['direction']) == 'desc') ? 'desc':'asc';
					break;
				}
			}
			?>
			<a data-property-name="<?php echo hsc($this->propertyName);?>"
			   data-current-direction="<?php echo ($direction);?>"
			   class="trigger-order-list <?php echo ($isActive) ? 'active':'inactive';?>">
				<span class="property-listing-label"><?php echo hsc($label);?></span>
				<i class="fa <?php echo ($direction == 'desc') ? 'fa-sort-amount-down' : 'fa-sort-amount-up';?>"></i>
			</a>
			<?php
			return ob_get_clean();

		}
		else {
			return hsc($label);
		}

	}
	
	/**
	 * Renders the property's admin form field.
	 *
	 * A MISSING TEMPLATE THROWS. It used to return an empty string, and that quiet failure is
	 * expensive out of all proportion to itself: the field simply does not appear in the form, so
	 * nothing is submitted for it, so the value arrives as null - and what you see is an insert
	 * failing on a NOT NULL column, or a value silently reverting on save, with nothing anywhere
	 * naming the template that was never found. A property type ships with a template or renders
	 * itself; there is no third case worth degrading into.
	 *
	 * @return string The rendered field
	 * @throws Exception if the property type has no admin template
	 */
	function getBodyAdmin() {

		$templateFileAdmin = $this->getAdminTemplateFile();

		if ($templateFileAdmin && is_file($templateFileAdmin)) {
			ob_start();
			require($templateFileAdmin);
			return ob_get_clean();
		}

		$expected = strtolower($this->getType()).'.php';

		$message = 'No admin template for property type "'.$this->getType().'" (property "'.$this->propertyName
			.'" of model "'.get_class($this->model).'"). Expected "'.$expected.'" in the properties tmpl folder'
			.($templateFileAdmin ? ', or the file "'.$templateFileAdmin.'" named by getAdminTemplateFile() is missing' : '')
			.'. A property type must ship a template of that name, delegate to another type by overriding '
			.'getAdminTemplateFile(), or render itself by overriding getBodyAdmin().';

		$identifier = KLog::log($message, 'error');

		throw new Exception($message.' (Identifier: '.$identifier.')');

	}
	
	/**
	 * Lets a property type declare optional CSS files that should be loaded for any view containing this property. Use
	 * this for styling that only a specific property type needs, so it does not have to live in the always-loaded
	 * general.css / admin.css.
	 *
	 * The view collects these from all its properties and merges them into its own getStyleSheetUrls(), so they go
	 * through the same getOptimizedStylesheetUrls() pipeline (minified variant lookup + cache busting) and end up in the
	 * view wrapper's data-stylesheets attribute. The AMD loader in assets/main.js (onViewsInjected) injects them into
	 * the head when the view gets loaded via XHR, de-duplicating against stylesheets that are already present (so a CSS
	 * file declared by several properties, or one that is already in the head, is harmless). On a full page load the
	 * platform adds them via includeStylesheets().
	 *
	 * Each entry is a full URL, just like the view-level getStyleSheetUrls(). Stock property CSS lives under the assets
	 * css dir (e.g. KenedoPlatform::p()->getUrlAssets().'/css/properties/rule.css'), but a custom property may point at
	 * any URL it likes.
	 *
	 * @see KenedoView::getStyleSheetUrls()
	 * @see KenedoView::getOptimizedStylesheetUrls()
	 * @see assets/main.js onViewsInjected
	 * @return string[] Full URLs to stylesheets that should be loaded for views containing this property.
	 */
	function getStyleSheetUrls() {
		return array();
	}

	/**
	 * Lets a property type declare AMD module calls that should run only the FIRST time a view containing this property
	 * is shown (per full page load). Use this for handlers that you register once via document delegation (e.g.
	 * cbj(document).on(...)), or for one-off setup that must not be repeated when a view gets re-injected via XHR.
	 *
	 * The view collects these from all its properties and merges them into its own getJsInitCallsOnce(), so they end up
	 * in the view wrapper's data-init-calls-once attribute and get dispatched by the AMD loader in assets/main.js
	 * (onViewsInjected), exactly like the view-level calls. Duplicate strings across properties are harmless - the
	 * loader de-dupes "once" calls globally.
	 *
	 * Each entry is a "moduleId::method" string. The moduleId is free-form: stock property modules live under
	 * kenedo/properties/* (e.g. 'kenedo/properties/rule::initOnce'), but a custom property may point at any AMD module
	 * id it likes (e.g. one registered through appConfig.customPaths). The named method is called with the injected
	 * view (a jQuery collection) as its only argument.
	 *
	 * @see KenedoView::getJsInitCallsOnce()
	 * @see assets/main.js onViewsInjected
	 * @return string[] Array of "moduleId::method" strings (or bare "moduleId" to just load a module)
	 */
	function getJsInitCallsOnce() {
		return array();
	}

	/**
	 * Lets a property type declare AMD module calls that should run EACH time a view containing this property is shown -
	 * that includes the initial page load and every subsequent XHR injection (backend forms are frequently loaded with
	 * XHR and HTML injection, not full page loads; see KenedoView and assets/main.js).
	 *
	 * The view merges these into its getJsInitCallsEach(), so they land in the view wrapper's data-init-calls-each
	 * attribute. The named method is called with the injected view (a jQuery collection) as its only argument.
	 *
	 * IMPORTANT - idempotency: an "each" method can run repeatedly on overlapping DOM (e.g. when a parent view is
	 * re-injected). To avoid double-binding, scope your work to the view and guard already-initialized properties with
	 * the framework marker class, e.g.:
	 *   view.find('.property-type-myType:not(.cb-prop-initialized)').addClass('cb-prop-initialized').each(...);
	 * This mirrors the existing Kenedo idioms (.default-handlers-attached in kenedo.js, .not-initialized in admin.js).
	 *
	 * @see KenedoView::getJsInitCallsEach()
	 * @see assets/main.js onViewsInjected
	 * @return string[] Array of "moduleId::method" strings (or bare "moduleId" to just load a module)
	 */
	function getJsInitCallsEach() {
		return array();
	}

	function getLabelDisplay() {
		return '';
	}
	
	function getBodyDisplay() {
		return '';
	}
	
	/**
	 * Whether a value must be supplied.
	 *
	 * A property that does not apply to the running platform is NEVER required, whatever its
	 * definition says: it is hidden in the form, so requiring it would refuse a save nobody could
	 * satisfy. 'platforms' overrides 'required' rather than the other way round.
	 *
	 * @return bool
	 * @see appliesToThisPlatform
	 */
	function isRequired() {

		if (!isset($this->propertyDefinition['required'])) {
			return false;
		}

		if (!$this->appliesToThisPlatform()) {
			return false;
		}

		return ($this->propertyDefinition['required'] == true);
	}

	/**
	 * How this property is stored. Drives type generation and, later, table generation.
	 *
	 * - 'column'  the property is a real column of the model's own table
	 * - 'derived' the property appears on records but is not a column of the model's table
	 *             (joins, translatable strings in #__configbox_strings, child entries, ...)
	 * - 'layout'  the property is form chrome only and never appears on a record at all
	 *
	 * Property classes override this; individual property definitions cannot, because storage
	 * is a fact about the property type rather than about one field's configuration. The one
	 * exception is a definition with 'loadValue' / 'storeValue' callables: it says outright that the
	 * value is kept somewhere else, so the property is 'derived' whatever its type.
	 *
	 * @return string One of 'column', 'derived', 'layout'
	 * @see usesValueCallbacks()
	 */
	public function getStorageKind() {
		return $this->usesValueCallbacks() ? 'derived' : 'column';
	}

	/**
	 * Whether the property's value is read and written by callables of its definition instead of
	 * a column: `'loadValue'` and `'storeValue'`.
	 *
	 * FOR A VALUE THAT ALREADY HAS ONE HOME ELSEWHERE - a key/value settings store with its own
	 * reader class, say - and should be edited in a Kenedo form without becoming a second copy in a
	 * column. The property keeps its type's input, validation (`check()`) and API shape; only where
	 * the value comes from and goes to changes:
	 *
	 *     'loadValue'  => function(KenedoProperty $property, $record) { return ...; },
	 *     'storeValue' => function($value, KenedoProperty $property, $data) { ... },
	 *
	 * Any PHP callable works. An `array('Class', 'method')` pair is preferable to a closure where
	 * definitions may be dumped or logged (var_export() of a closure says nothing, serialize() of
	 * one throws); the property is handed in, so one method can serve many fields by
	 * `$property->propertyName`.
	 *
	 * What follows from it, all in this class: no SELECT (getSelectsForGetRecord), no base-table
	 * key (getDataKeysForBaseTable), no WHERE (filterNameApplies), 'derived' storage, the value is
	 * put on the record after every read - also on a record that came out of a cache
	 * (appendDataForGetRecord, appendDataForPostCaching), so it is never served stale - and store()
	 * hands the submitted value to 'storeValue'. A value that was not submitted (NULL) is left as
	 * it is. 'loadValue' alone makes a read-only field; 'storeValue' alone a write-only one.
	 *
	 * A property type that overrides one of those methods without calling its parent bypasses this;
	 * the scalar types (string, number, boolean, dropdown, radio) do not.
	 *
	 * @return bool
	 * @see docs/technical/com_configbox_property_definition_settings.md
	 */
	public function usesValueCallbacks() {
		return (isset($this->propertyDefinition['loadValue']) || isset($this->propertyDefinition['storeValue']));
	}

	/**
	 * Puts what 'loadValue' answers on the record. Does nothing without that callable.
	 *
	 * @param object $data
	 */
	protected function appendCallbackValue(&$data) {

		$loadValue = $this->getPropertyDefinition('loadValue');

		if (is_object($data) && is_callable($loadValue)) {
			$data->{$this->propertyName} = call_user_func($loadValue, $this, $data);
		}

	}

	/**
	 * The column type this property type uses unless a property definition overrides it.
	 *
	 * Returned in MySQL column syntax (e.g. 'varchar(255)', 'int unsigned', 'decimal(10,2)') so
	 * that it can drive DDL directly. Meaningless for 'layout' and 'derived' properties.
	 *
	 * @see getDataType() for the effective value including per-property overrides
	 * @return string
	 */
	public function getDefaultDataType() {
		return 'varchar(255)';
	}

	/**
	 * Whether this property type's column accepts NULL unless a property definition overrides it.
	 *
	 * Note this is NOT the 'required' flag - that one governs form validation. A field can be
	 * optional in the form and still be NOT NULL in the database (it then stores '' or 0).
	 *
	 * @see getNullable() for the effective value including per-property overrides
	 * @return bool
	 */
	public function getDefaultNullable() {
		$definition = $this->getPropertyDefinition();

		return (array_key_exists('default', $definition) && $definition['default'] === null);
	}

	/**
	 * The effective column type: the property definition's 'dataType' if it sets one, otherwise
	 * the property type's default.
	 *
	 * @return string MySQL column syntax
	 */
	public function getDataType() {
		return $this->getPropertyDefinition('dataType', $this->getDefaultDataType());
	}

	/**
	 * The effective nullability: the property definition's 'nullable' if it sets one, otherwise
	 * the property type's default. Uses array_key_exists rather than a default argument so that
	 * an explicit 'nullable' => false is honoured instead of being read as "unset".
	 *
	 * @return bool
	 */
	public function getNullable() {
		$definition = $this->getPropertyDefinition();

		if (array_key_exists('nullable', $definition)) {
			return (bool)$definition['nullable'];
		}

		return $this->getDefaultNullable();
	}

	/**
	 * Whether a READ can hand this field over as NULL - what the read schemas, the record stubs and
	 * the TypeScript types say, as opposed to getNullable(), which is the column declaration and steers
	 * storing (an absent value of a NOT NULL column is stored as its default or '', a cleared dropdown
	 * of a nullable one as NULL).
	 *
	 * The two differ wherever a value reaches the record by another way than its own column:
	 *
	 * - 'storeExternally': the value comes from a side table by LEFT JOIN, so a record without a side
	 *   row (every record the field does not apply to, every record older than the field) reads NULL,
	 *   and the side tables store '' as NULL anyway.
	 * - a translatable's plain key (KenedoPropertyTranslatable overrides this).
	 * - a column whose real DDL allows NULL while the definition keeps the NOT NULL storing policy:
	 *   old rows hold NULL. Say so with `'readNullable' => true` in the definition - it changes the
	 *   description only, never what is stored. `configbox:generate-types --schema-drift` names the
	 *   columns that need it.
	 *
	 * A definition's 'readNullable' wins either way.
	 *
	 * @return bool
	 */
	public function getReadNullable() {

		$definition = $this->getPropertyDefinition();

		if (array_key_exists('readNullable', $definition)) {
			return (bool) $definition['readNullable'];
		}

		if ($this->getNullable()) {
			return true;
		}

		return !empty($definition['storeExternally']);
	}

	/**
	 * Why a value sent through the entity API under this property's name cannot be stored. Such a value is refused with
	 * this reason (ConfigboxEntityApiHelper), and the API describes the field with it, instead of answering success and
	 * dropping the value. A property type that fills its column itself overrides this.
	 *
	 * @return string Empty when the value is taken
	 */
	public function getUnwritableReason() {
		return '';
	}

	/**
	 * The fixed set of allowed values, when the property type has one (dropdowns, radios and the
	 * like carry a 'choices' map). Keys are what gets stored, values are the labels.
	 *
	 * @return array Empty when the property has no fixed value set
	 */
	public function getValueSet() {
		return array();
	}


	/**
	 * Whether the property is shown in a form.
	 *
	 * Two ways to be hidden, and they mean different things. 'invisible' says "never shown, on any
	 * host" - an internal or derived field. 'platforms' says "this host does not have this concept":
	 * a ConfigBox product carries no price on Magento, because Magento owns the price.
	 *
	 * Both produce the same `invisible-field` class, and that matters for the edge Martin named: the
	 * client-side appliesWhen processor SKIPS an invisible field outright (see kenedo.js), so a
	 * field hidden because of its platform is never un-hidden by a condition that happens to be
	 * satisfied. Hidden by platform beats any appliesWhen, in both directions.
	 *
	 * @return bool
	 * @see appliesToThisPlatform
	 */
	function isVisible() {

		if (!$this->appliesToThisPlatform()) {
			return false;
		}

		if (!isset($this->propertyDefinition['invisible'])) {
			return true;
		}

		return ( $this->propertyDefinition['invisible'] == false);
	}

	/**
	 * Whether this property means anything on the platform that is running.
	 *
	 * A definition says where it applies with 'platforms' => array('joomla', 'wordpress'); absent
	 * means everywhere. The property still EXISTS everywhere - it is stored, read and writable on
	 * every host, because the schema is one set of migrations - so this governs presentation only:
	 * it is hidden in the form, and it cannot be required.
	 *
	 * @return bool
	 * @see KenedoModel::getProperties which deliberately no longer filters on this
	 */
	public function appliesToThisPlatform() {

		$platforms = $this->getPropertyDefinition('platforms', null);

		if (!is_array($platforms)) {
			return true;
		}

		return in_array(KenedoPlatform::getName(), $platforms, true);

	}
	
	function isInListing() {
		return ( !empty($this->propertyDefinition['positionList']) );
	}
	
	function getListingPosition() {
		return isset($this->propertyDefinition['positionList']) ? $this->propertyDefinition['positionList'] : 0;
	}
	
	function usesWrapper() {
		return true;
	}
	
	function doesShowAdminLabel() {
		$return = ($this->getPropertyDefinition('hideAdminLabel',0) == false);
		return $return;
	}

	protected function getAdminTemplateFile() {

		$regularFolder = KenedoPlatform::p()->getComponentDir('com_configbox').'/external/kenedo/properties/tmpl';
		$customFolder = KenedoPlatform::p()->getDirCustomization().'/properties/tmpl';
	
		// `formTemplate` draws a field with another template than its type's, the type staying what it is for storing,
		// the API and the schemas (the Settings' legal and tax switches are booleans drawn as switch rows).
		$templateName = !empty($this->propertyDefinition['formTemplate']) ? $this->propertyDefinition['formTemplate'] : $this->propertyDefinition['type'];
		$filename = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', (string) $templateName)).'.php';

		// Custom folder
		if ( file_exists($customFolder .'/'. $filename) ) {
			$templateFile = $customFolder .'/'. $filename;
		}
		// Regular folder
		elseif ( file_exists($regularFolder .'/'. $filename) ) {
			$templateFile = $regularFolder .'/'. $filename;
		}
		// If needed, deal with non-existent prop templates
		else {
			return NULL;
		}
		
		return $templateFile;
	
	}

	/**
	 * How a read hands this property's own column over: 'int' for an int-ish column, 'float' for a
	 * decimal/float/double one, null for everything else (text, '1'/'0' flags on varchar columns,
	 * dates, JSON, and any value that is not a column at all).
	 *
	 * THE one cast rule of a record read - KenedoModel::getCastMap() is built from it, and so are
	 * the casts of the columns a join carries onto another model's records (getSelectCasts()), so
	 * a parent's column arrives in the same JSON type on the child as on the parent's own read.
	 * Booleans deliberately stay as the column hands them over: '1'/'0' on a varchar column, 1/0
	 * on an int one.
	 *
	 * @return string|null 'int', 'float' or null
	 */
	public function getReadCast() {

		if ($this->getStorageKind() !== 'column') {
			return null;
		}

		$dataType = (string) $this->getDataType();

		if (preg_match('/^(tinyint|smallint|mediumint|int|bigint)/i', $dataType)) {
			return 'int';
		}

		if (preg_match('/^(decimal|float|double)/i', $dataType)) {
			return 'float';
		}

		return null;

	}

	/**
	 * The casts for the record keys this property's selects produce, keyed by select alias - the
	 * same prefix and override as getSelectsForGetRecord() takes, so the two always name the same
	 * keys. The base answers for the property's own column (@see getReadCast()); KenedoPropertyJoin
	 * adds the columns it carries over from the joined models (joinedby_*, recursively).
	 *
	 * KenedoModel::castRecordValues() applies them on every getRecord()/getRecords(); the type
	 * generator types the read schemas, record stubs and TypeScript types from them.
	 *
	 * @param string $selectAliasPrefix As for getSelectsForGetRecord()
	 * @param string $selectAliasOverride As for getSelectsForGetRecord()
	 * @return array<string,string> select alias => 'int'|'float'
	 */
	public function getSelectCasts($selectAliasPrefix = '', $selectAliasOverride = '') {

		$cast = $this->getReadCast();

		if ($cast === null) {
			return array();
		}

		$selectAlias = ($selectAliasOverride) ? $selectAliasPrefix.$selectAliasOverride : $selectAliasPrefix.$this->getSelectAlias();

		return array($selectAlias => $cast);

	}

	/**
	 * Returns an array of strings with SQL query text for the field list (e.g. table.column as alias).
	 * Used for KenedoModel::getRecord and getRecords.
	 *
	 * @see KenedoModel::getRecord(), KenedoModel::getRecords()
	 *
	 * @param string $selectAliasPrefix Prefix to use on the select alias of the selected column
	 * @param string $selectAliasOverride Used to force the supplied select alias (prefix will be taken into account)
	 * @return string[]
	 */
	public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '') {
		$selects = array();

		// Not a column: the value is put on the record by 'loadValue'. See usesValueCallbacks().
		if ($this->usesValueCallbacks()) {
			return $selects;
		}

		$selectAlias = ($selectAliasOverride) ? $selectAliasPrefix.$selectAliasOverride : $selectAliasPrefix.$this->getSelectAlias();
		$selects[] = $this->getTableAlias().'.'.$this->getTableColumnName().' AS `'.$selectAlias.'`';

		return $selects;
	}

	/**
	 * Returns an array of strings with SQL for JOIN statements to be added to the KenedoModel::getRecord() or
	 * KenedoModel::getRecords() SQL query.
	 * @see KenedoModel::getRecord(), KenedoModel::getRecords()
	 * @return string[]
	 */
	public function getJoinsForGetRecord() {

		$joins = array();

		// In case the property is configured to use an external table's column, make sure we get the join in
		if ($this->getPropertyDefinition('storeExternally')) {

			$foreignTableName = $this->getPropertyDefinition('foreignTableName');
			$foreignTableAlias = $this->getPropertyDefinition('foreignTableAlias');
			$foreignTableKey = $this->getPropertyDefinition('foreignTableKey'); // Foreign table as in the custom table

			$baseTableAlias = $this->model->getModelName();
			$baseTableKey = $this->model->getTableKey();

			$db = KenedoPlatform::getDb();
			$joins[$foreignTableAlias] = "
			LEFT JOIN `".$db->getEscaped($foreignTableName)."` AS `".$db->getEscaped($foreignTableAlias)."` 
			ON `".$db->getEscaped($foreignTableAlias)."`.`".$db->getEscaped($foreignTableKey)."` = `".$db->getEscaped($baseTableAlias)."`.`".$db->getEscaped($baseTableKey)."`";
		}

		return $joins;
	}


	/**
	 * @param array $filters As they do come in to KenedoModel getRecords
	 * @return string[] WHERE conditions
	 * @throws Exception
	 */
	public function getWheres($filters) {

		$db = KenedoPlatform::getDb();
		$a = $this->propertyName;
		$propTableAlias = $this->getTableAlias();
		$propColAlias   = $this->getTableColumnName();

		$wheres = [];
		foreach ($filters as $filterName=>$value) {

			if ($this->filterNameApplies($filterName) == false) {
				continue;
			}

			$colRef = '`'.$propTableAlias.'`.`'.$propColAlias.'`';

			if (is_numeric($value)) {
				$wheres[] = $colRef." = '".$db->getEscaped($value)."'";
			}
			elseif (is_array($value)) {

				if (empty($value)) {
					$wheres[] = $colRef." IN (NULL)";
				}
				else {
					$values = array();
					foreach ($value as $val) {
						$values[] = (is_numeric($val)) ? $val : "'".$db->getEscaped($val)."'";
					}
					$wheres[] = $colRef." IN (".implode(',', $values).")";
				}

			}
			else {
				$wheres[] = $colRef." LIKE '%".$db->getEscaped($value)."%'";
			}

		}

		return $wheres;

	}

	function getFilterColRef($filterName) {

		$propTableAlias = $this->getTableAlias();
		$propColAlias   = $this->getTableColumnName();

		$searchTable = null;
		$searchCol = null;

		// If the filter name is a property name
		if (strpos($filterName, '.') === false) {

			if ($filterName == $this->propertyName) {
				$searchTable = $propTableAlias;
				$searchCol = $propColAlias;
			}

		}
		else {

			$parts = explode('.', $filterName);
			$searchTable = $parts[0];
			$searchCol = $parts[1];

		}

		return [
			'tableRef'=>$searchTable,
			'colRef'=>$searchCol,
		];

	}

	protected function filterNameApplies($filterName) {

		// There is no column a WHERE could name. See usesValueCallbacks().
		if ($this->usesValueCallbacks()) {
			return false;
		}

		$searchRef = $this->getFilterColRef($filterName);

		$filterIsForProp = false;
		// Filter name can be table alias, then dot, then column alias
		if ($searchRef['tableRef'] == $this->getTableAlias()) {
			$filterIsForProp = true;
			if ($searchRef['colRef'] != $this->getTableColumnName()) {
				$filterIsForProp = false;
			}
		}
		// Or model name and property name
		elseif ($searchRef['tableRef'] == $this->model->getModelName()) {
			$filterIsForProp = true;
			if ($searchRef['colRef'] != $this->propertyName) {
				$filterIsForProp = false;
			}
		}

		return $filterIsForProp;

	}

	/**
	 * Returns an array of strings with columns to group by. They will be used in building the getRecord(s) query in
	 * KenedoModel::getRecord() and KenedoModel::getRecords().
	 * @see KenedoModel::getRecord(), KenedoModel::getRecords()
	 * @return string[]
	 */
	public function getGroupingColumnsForGetRecord() {
		return array();
	}

	/**
	 * Used to append any kind of data after KenedoModel::getRecord or ::getRecords is done fetching from the DB.
	 *
	 * @see KenedoModel::getRecord(), KenedoModel::getRecords()
	 * @param object $data
	 */
	public function appendDataForGetRecord(&$data) {
		$this->appendCallbackValue($data);
	}

	/**
	 * Used in CacheHelper to have each prop update/add uncachable data (e.g. complete URLs to files, translatable
	 * field default value goes into current system language.
	 *
	 * @param object $data
	 */
	public function appendDataForPostCaching(&$data) {
		$this->appendCallbackValue($data);
	}

	/**
	 * Returns the SQL field alias for that property. This will affect how the property will be named in the record
	 * object.
	 * @return string
	 */
	public function getSelectAlias() {
		return $this->propertyName;
	}

	/**
	 * Returns the column name that this property refers to.
	 * @return string
	 */
	/**
	 * The value this property contributes to a COPY of a record.
	 *
	 * Copying takes the source row's values verbatim, which is right for almost everything and wrong
	 * for anything the database insists is unique: the insert fails with a raw "Duplicate entry",
	 * naming an index rather than the field the operator was looking at. A property type that can do
	 * better overrides this - see KenedoPropertyString, which knows about the 'unique' flag and can
	 * derive a free value with a suffix.
	 *
	 * @param string $key  The data key being copied (a property may contribute more than one)
	 * @param object $data The record being copied, primary key already cleared
	 * @return mixed The value to store on the copy
	 */
	public function getValueForCopy($key, $data) {
		return isset($data->$key) ? $data->$key : null;
	}

	public function getTableColumnName() {
		return $this->propertyName;
	}

	/**
	 * Returns the table alias to be used in possible JOIN statements for that property.
	 * @return string
	 */
	public function getTableAlias() {
		if ($this->getPropertyDefinition('storeExternally')) {
			return $this->getPropertyDefinition('foreignTableAlias');
		}
		else {
			return $this->model->getModelName();
		}
	}

	/**
	 * Returns the filter name (or names) of that property. A filter name is simply the table and column name
	 * (table.col), exactly as you would reference to that field in the getRecord query.
	 *
	 * @return string|string[]
	 */
	public function getFilterName() {

		if ($this->getPropertyDefinition('addDropdownFilter') != true && $this->getPropertyDefinition('addSearchBox') != true) {
			return '';
		}

		return $this->getTableAlias().'.'.$this->getTableColumnName();

	}

	/**
	 * Returns the filter name (or names) as it needs to be for GET/POST data (PHP changes dots to underscores, so
	 * $ is used as placeholder for the dot.
	 * @return string|string[] String or array of strings, depending on what KenedoProperty::getFilterName does
	 */
	public function getFilterNameRequest() {

		$filterNames = $this->getFilterName();
		if (is_array($filterNames) == false) {
			$filterNames = array($filterNames);
		}
		$requestFilterNames = array();
		foreach ($filterNames as $filterName) {
			$requestFilterNames[] = 'filter_'.str_replace('.', '$', $filterName);
		}
		if (count($requestFilterNames) == 1) {
			$requestFilterNames = $requestFilterNames[0];
		}
		return $requestFilterNames;

	}
	
	/**
	 * The value a list filter is currently set to, NULL when it is not set.
	 *
	 * "Not set" is the absent key or the empty string, and nothing else. '0' in particular is a value
	 * like any other - it is what the "No" choice of every boolean and published filter sends - so this
	 * must not be an empty() test: that would show the filter as unset while the list is filtered by it.
	 *
	 * @param string[] $filters As from KenedoView::getFiltersFromUpdatedState()
	 * @param string   $filterName
	 * @return string|string[]|null
	 */
	protected function getChosenFilterValue($filters, $filterName) {

		// A property without a filter has no filter name.
		if ($filterName === NULL || !isset($filters[$filterName]) || $filters[$filterName] === '') {
			return NULL;
		}

		return $filters[$filterName];

	}

	/**
	 * Gets you the HTML for a list filter. Output depends on the property's settings (see search and filter)
	 *
	 * @param KenedoView $view
	 * @param string[]   $filters
	 *
	 * @return string
	 */
	public function getFilterInput(KenedoView $view, $filters) {

		if ($this->getPropertyDefinition('addDropdownFilter') != true && $this->getPropertyDefinition('addSearchBox') != true) {
			return '';
		}

		$filterName = $this->getFilterName();
		$filterNameRequest = $this->getFilterNameRequest();
		$chosenValue = $this->getChosenFilterValue($filters, $filterName);

		$html = '';

		// NO id attributes on filter controls, deliberately: the id derived from table.column, so
		// two listings of the same child model on one page (two childentries of one child model)
		// duplicated it. Nothing reads these ids — submission runs on the name, the button and
		// Enter handlers are class-delegated — so the controls carry classes and names only.
		if ($this->getPropertyDefinition('addSearchBox') == true) {
			ob_start();
			?>
			<input
				class="cb-list-filter form-control"
				placeholder="<?php echo KText::sprintf('Filter by %s', $this->getListLabel());?>"
				type="search" value="<?php echo hsc($chosenValue); ?>"
				name="<?php echo hsc($filterNameRequest);?>" />

			<button type="button" class="cb-list-filter-btn btn btn-outline-secondary"><?php echo KText::_('Filter');?></button>
			<?php
			$html = ob_get_clean();
		}
		elseif ($this->getPropertyDefinition('addDropdownFilter')) {
			$options = $this->getPossibleFilterValues();
			// false, not NULL: NULL makes getSelectField fall back to the name as the id.
			$html = KenedoHtml::getSelectField($filterNameRequest, $options, $chosenValue, 'all', false, 'cb-list-filter form-select', false);
		}

		return $html;

	}

	/**
	 * The label of a list filter's first choice, the one that shows every record: "Status: all".
	 * It used to read "No Status filter", which on a filter like Prices read as "records without prices".
	 * @param string $listLabel The filter's own label (the column's list label)
	 * @return string
	 */
	public static function getFilterAllOptionLabel($listLabel) {
		return sprintf(KText::_('KENEDO_LIST_FILTER_ALL', '%s: all'), $listLabel);
	}

	protected function getPossibleFilterValues() {

		// Get all records for that model
		$records = $this->model->getRecords();

		// Prepare the options array, set default value
		$options = array();
		$options['all'] = KenedoProperty::getFilterAllOptionLabel($this->getListLabel());

		$groupKey = $this->getPropertyDefinition('groupby');

		// Group if necessary
		if ($this->getPropertyDefinition('groupby')) {

			$groupedRecords = array();
			foreach ($records as $record) {
				$groupedRecords[$record->{$groupKey}][] = $record;
			}
			$records = $groupedRecords;
		}

		// Extract the infos for the select field
		foreach ($records as $record) {
			if (!is_array($record)) {

				$value = $record->{$this->getSelectAlias()};

				// Make values nice for yes/no fields
				if (in_array($this->getType(), array('boolean', 'published', 'checkbox') ) ) {
					$value = ($value) ? KText::_('CBYES') : KText::_('CBNO');
				}
				// Get the items/radios for radio and dropdown types
				if (in_array($this->getType(), array('radio', 'dropdown') ) ) {
					$map = array_merge($this->getPropertyDefinition('choices', array()), $this->getPropertyDefinition('radios', array()));
					$value = $map[$value];
				}
				// Joins do their funny business
				if (in_array($this->getType(), array('join') ) ) {
					$value = $record->{$this->propertyName.'_display_value'};
				}

				// String props use the actual value as thing to search for, rest uses the record's ID
				if (in_array($this->getType(), array('string') ) ) {
					$key = (string)$value;
				}
				else {
					$key = $record->{$this->model->getTableKey()};
				}

				// Add the filter options, ensuring each is unique
				if (!in_array($value, $options)) {
					$options[$key] = $value;
				}

			}
			else {

				foreach ($record as $groupedRecord) {

					$value = $groupedRecord->{$this->getSelectAlias()};

					// Make values nice for yes/no fields
					if (in_array($this->getType(), array('boolean', 'published', 'checkbox') ) ) {
						$value = ($value) ? KText::_('CBYES') : KText::_('CBNO');
					}
					// Get the items/radios for radio and dropdown types
					if (in_array($this->getType(), array('radio', 'dropdown') ) ) {
						$map = array_merge($this->getPropertyDefinition('choices', array()), $this->getPropertyDefinition('radios', array()));
						$value = $map[$value];
					}
					// Joins do their funny business
					if (in_array($this->getType(), array('join') ) ) {
						$value = $record->{$this->propertyName.'_display_value'};
					}

					// String props use the actual value as thing to search for, rest uses the record's ID
					if (in_array($this->getType(), array('string') ) ) {
						$key = (string)$value;
					}
					else {
						$key = $record->{$this->model->getTableKey()};
					}

					// Add the filter options, ensuring each is unique
					if (!in_array($value, $options[$groupedRecord->{$groupKey}])) {
						$options[$groupedRecord->{$groupKey}][$key] = $value;
					}

				}

			}
		}

		return $options;

	}
}