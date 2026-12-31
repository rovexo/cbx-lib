<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Generates typed record classes and JSON schemas from the models' property definitions.
 *
 * Both artifacts come out of ONE pass over the properties: collect() builds a plain-array
 * descriptor per entity, and the two renderers only format what that descriptor already decided.
 * Nothing about types is worked out twice, so the class and the schema cannot drift apart.
 *
 * ONE ARTIFACT SET, COMMITTED. Generated artifacts are shipped code, and changing what they say is
 * a codebase change. The set is built from the EFFECTIVE definitions —
 * model_property_customization merged in, and customization models under
 * data/customization/models/ included — because artifacts describing definitions no install runs
 * are artifacts describing nothing. A customization developer who changes shapes re-runs the
 * generator and commits the updated artifacts along with the customization. Nothing is ever
 * generated into the install's writable data/ tree.
 *
 * STOCK BUILDS FOR RELEASES. A dev checkout usually carries a customization layer, and a release
 * built from it must not ship artifacts describing that install's amendments. Constructing the
 * generator with $ignoreCustomization builds from KenedoModel::getBaseProperties() — stock
 * definitions only, customization models skipped — which is what the packagers use to regenerate
 * the artifact set into the package. It cannot undo a customization that OVERRIDES stock classes
 * (a shadowing model, a property type shadowed under data/customization/properties/): those loaded
 * classes ARE the definitions then, so such classes are collected and reported as a warning
 * instead (getCustomizationSourcedClasses()).
 *
 * DETERMINISM. Output must be byte-identical across runs or --check is worthless. Fields are
 * emitted in alphabetical order rather than form order (so that re-ordering a form does not churn
 * generated files), JSON keys are sorted, and nothing carries a timestamp or a host name.
 *
 * @see ConfigboxTypeGeneratorCommand for the CLI entry point
 * @see docs/technical/com_configbox_type_generation.md
 */
class ConfigboxTypeGenerator {

	const MODE_BASE = 'base';

	/** Storage kinds that never appear on a record and so appear in no artifact. */
	const KIND_LAYOUT = 'layout';

	/**
	 * Property types whose record shape depends on the install's active languages rather than on
	 * the definition. A translatable 'title' yields 'title' plus one key per active language
	 * ('title_en_GB', ...), so the committed base artifacts describe only the bare key and say so.
	 */
	const TYPE_TRANSLATABLE = 'translatable';

	/** @var string Absolute path of the component directory */
	protected $componentDir;

	/** @var array<string,bool> Lowercased basenames of models found under data/customization/models/. */
	protected $customModelBases = array();

	/** @var bool Build from stock definitions only, skipping the customization layer (see the class docblock). */
	protected $ignoreCustomization = false;

	/** @var string|null Where write() puts the artifacts instead of componentDir/generated (packagers stage elsewhere). */
	protected $outputDirOverride = null;

	public function __construct($componentDir = null, $ignoreCustomization = false) {
		$this->componentDir = $componentDir ? $componentDir : KenedoPlatform::p()->getComponentDir('com_configbox');
		$this->ignoreCustomization = (bool) $ignoreCustomization;
	}

	/**
	 * Redirects write() (and check()) to a directory other than componentDir/generated.
	 *
	 * Exists for the packagers: they regenerate the stock artifact set INTO the package staging area,
	 * so the checkout's committed set is never touched by a build. The directory gets the same
	 * records/, schemas/ and js/ substructure the canonical one has.
	 *
	 * @param string|null $dir Absolute path, or null to go back to the canonical directory
	 * @return void
	 */
	public function setOutputDir($dir) {
		$this->outputDirOverride = $dir ? rtrim($dir, '/') : null;
	}

	/**
	 * Absolute path of the directory a given mode's artifacts belong in.
	 *
	 * @param string $mode self::MODE_BASE (the only mode; kept as a parameter so signatures stay stable)
	 * @return string
	 */
	public function getOutputDir($mode) {
		return $this->outputDirOverride !== null ? $this->outputDirOverride : $this->componentDir.'/generated';
	}

	/**
	 * Every model that opted into type generation by returning a name from getEntityName().
	 *
	 * @return KenedoModel[] Keyed by entity name, ordered by entity name
	 * @throws Exception
	 */
	public function getModels() {

		$models = array();

		// Component models first, then customization models (data/customization/models/) - a whole
		// custom model with property definitions takes part in generation exactly like a stock one,
		// by returning a name from getEntityName(). Models that do not use KenedoProperties at all
		// simply never opt in. Same basename in both places resolves to one class (the autoloader
		// decides), and the entity key deduplicates it here.
		// A stock build ($ignoreCustomization) walks the component models only - customization
		// models must not put entities into a release's artifacts.
		// (The component's models by short name: a model that moved under the namespace is one of them.)
		$componentFiles = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Mvc\ClassLocator::class)->getCoreShortNames('model');
		$customFiles = $this->ignoreCustomization ? array() : (glob(KenedoPlatform::p()->getDirCustomization().'/models/*.php') ?: array());
		$this->customModelBases = array();

		foreach ($customFiles as $file) {
			$this->customModelBases[strtolower(basename($file, '.php'))] = true;
		}

		foreach (array_merge($componentFiles, $customFiles) as $file) {

			$base = basename($file, '.php');

			try {
				$model = KenedoModel::getModel('ConfigboxModel'.$base);
			}
			catch (Throwable $e) {
				// A model that cannot even be loaded is not something type generation should
				// fail over - report it and carry on with the rest.
				KLog::log('Type generation skipped model "'.$base.'" - it could not be loaded: '.$e->getMessage(), 'error');
				continue;
			}

			// Skipping the glob above cannot skip a SHADOWING model: the autoloader may resolve a
			// stock basename to the customization's class. A stock build cannot un-load it, so it
			// reports it (see getCustomizationSourcedClasses()).
			$this->noteCustomizationSourcedClass($model);

			if (!is_callable(array($model, 'getEntityName'))) {
				continue;
			}

			$entity = $model->getEntityName();

			if ($entity === '') {
				continue;
			}

			$models[$entity] = $model;

		}

		ksort($models);

		return $models;

	}

	/**
	 * Builds the descriptor for every entity. This is the single pass both renderers read from.
	 *
	 * @param string $mode self::MODE_BASE (the only mode; kept as a parameter so signatures stay stable)
	 * @return array[] Entity descriptors, ordered by entity name
	 * @throws Exception
	 */
	public function collect($mode) {

		$this->ensureFreshDefinitions();

		$entities = array();

		$models = $this->getModels();

		// Reference targets resolve model classes to entity names, so a join field can say WHICH
		// entity its id points at in terms the artifacts themselves use.
		$entityByModelClass = array();
		foreach ($models as $targetEntity => $targetModel) {
			$entityByModelClass[strtolower(\Rovexo\CbxCore\Framework\Compat\NewNames::ofCore($targetModel))] = $targetEntity;
		}

		foreach ($models as $entity => $model) {

			// The EFFECTIVE definitions - customization merged in - for EVERY platform. The artifacts
			// describe the union; each platform-limited field carries its platform list, and the
			// runtime filter in KenedoModel::getProperties() is what makes the limit real.
			// A stock build takes the base definitions instead: no model_property_customization
			// merge, so an install's amendments cannot reach a release's artifacts.
			$properties = $this->ignoreCustomization ? $model->getBaseProperties() : $model->getPropertiesForAllPlatforms();

			// Which fields the customization ADDED: present in the effective set, absent from the
			// stock one. (A field the customization merely alters is not distinguished - diffing
			// definitions is judgement, presence is a fact.)
			$baseNames = array();
			foreach ($model->getBaseProperties() as $baseName => $unused) {
				$baseNames[$baseName] = true;
			}

			$fields = array();

			foreach ($properties as $name => $property) {

				if ($property->getStorageKind() === self::KIND_LAYOUT) {
					// Form chrome - never reaches a record.
					continue;
				}

				// A property name lands in generated PHP as an identifier, so it has to BE one. With
				// customizations baked in this is untrusted-adjacent input; a name that fails is a
				// definition bug worth stopping the run over, loudly, with the culprit named.
				if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
					throw new Exception('Property name "'.$name.'" of entity "'.$entity.'" is not a valid identifier. Fix the definition (customization?) before generating.');
				}

				$definition = $property->getPropertyDefinition();

				// The property's OWN answer, not the definition's raw type string: a property class may
				// present as another type for everything that classifies fields (KenedoPropertyQuestiontype
				// is a dropdown with a rule and answers 'dropdown'). Read off the definition, its own name
				// matched no list here and question_type dropped out of the write schema as unsupported.
				// For every other property type the two are the same string.
				$type = (string) $property->getType();

				$this->noteUndeclaredStorage($property, $entity, $name, $type);

				// A property type shadowed under data/customization/properties/ resolves there even
				// for a stock definition (getPropertyObject tries the customization folder first).
				// A stock build reports it - the shadowing class decides storage and select lists,
				// so the "stock" artifacts are only as stock as that class lets them be.
				$this->noteCustomizationSourcedClass($property);

				$valueSet = $property->getValueSet();
				ksort($valueSet);

				// What this property ACTUALLY puts into the SELECT list - the ground truth of which
				// keys a record carries. A join brings its joined columns (joinedby_*, recursively),
				// taxclassrates one rate per tax class, childentries nothing at all. Parsing the
				// real select list is what keeps the artifacts honest about all of them at once.
				$selectAliases = $this->getSelectAliases($property, $entity, $name);

				// A field is on the record when its own key is selected, or when its property type
				// fills the key in appendDataForGetRecord (translatables, multiselects).
				// Translatable-ness is an instanceof check, not a type-string compare: a CUSTOM
				// property type subclassing KenedoPropertyTranslatable (a customization's
				// 'ruleexplanation') behaves like its parent at runtime, so the artifacts must
				// classify it like its parent too.
				$emitsOwnKey = in_array($name, $selectAliases, true)
					|| ($property instanceof KenedoPropertyTranslatable)
					|| $type === 'multiselect'
					// A value kept elsewhere and put on the record by the definition's 'loadValue'
					// (@see KenedoProperty::usesValueCallbacks) - no select, and still on the record.
					|| $property->usesValueCallbacks()
					|| $property->getApiValueSchema() !== null;

				$extraKeys = array_values(array_diff($selectAliases, array($name, $name.'_display_value')));
				sort($extraKeys);

				// Whether the property REALLY selects a joined display value. Not every reference
				// does: a method-backed join (modelMethod, table-less model) has nothing to join, so
				// deciding by `references` alone declared a key such records never carry
				// (settings.language_tag_display_value is what caught this).
				$hasDisplayValue = in_array($name.'_display_value', $selectAliases, true);

				$fields[$name] = array(
					'name' => $name,
					// THE API PAIR, NOT THE ADMIN PAIR. getApiTitle()/getApiDescription() return the
					// apiTitle/apiDescription keys where a definition carries them and fall back to
					// label/tooltip where it does not - so a field whose admin wording already reads
					// correctly to a developer needs nothing, and one whose wording assumes the form
					// around it can be given proper API prose without touching what operators see.
					'label' => $property->getApiTitle(),
					'tooltip' => $property->getApiDescription(),
					'adminLabel' => isset($definition['label']) ? (string)$definition['label'] : '',
					// 'apiAppliesWhen' where the definition has one: the condition as the stored data
					// states it, for a field whose form condition is picked from the store's saved
					// settings (settings.oss_registered_since). A committed artifact must not change
					// with a store's settings.
					'conditional' => !empty($this->getApiAppliesWhen($definition)),
					'appliesWhen' => $this->normaliseAppliesWhen($this->getApiAppliesWhen($definition)),
					'propertyType' => $type,
					'unwritableReason' => $property->getUnwritableReason(),
					// A shape the property declares itself (@see KenedoProperty::getApiValueSchema),
					// or null: every artifact below reads it before classifying by type name.
					'valueSchema' => $property->getApiValueSchema(),
					'storage' => $property->getStorageKind(),
					'dataType' => $property->getDataType(),
					'nullable' => $property->getNullable(),
					// Whether a READ can hand the value over as NULL - the column declaration above
					// plus every other way a NULL arrives (a side table's LEFT JOIN, a translatable
					// with no text, a NULL-able column kept on the NOT NULL storing policy).
					// What the read schema, the record stubs and the TypeScript types say.
					// @see KenedoProperty::getReadNullable()
					'readNullable' => $property->getReadNullable(),
					// A value put on the record by the definition's 'loadValue': it arrives as the
					// callable returns it, not as mysqli hands a column over.
					'valueCallbacks' => $property->usesValueCallbacks(),
					// The JSON type a 'loadValue' callable answers in, where it is not the logical
					// type's ('string' for a number handed over as "5"). Only read for such fields.
					'readType' => isset($definition['readType']) ? (string) $definition['readType'] : null,
					// Where the definition sits among the model's definitions: the listing keeps the
					// LATER of two fields in one column slot, and the fields are sorted by name below.
					'definitionOrder' => count($fields),
					// The choices are what the form offers, not every value a record can hold
					// (event types written by several subsystems): the read schema then lists them
					// as known values instead of an enum. Writes are not affected.
					'openChoices' => !empty($definition['openChoices']),
					// Whether the entity API's list rows carry the field, and in which column slot -
					// KenedoModel::getPropertiesForListing() keys by that slot, so a shared slot keeps
					// only the later field, and the row schema must mirror that.
					'listingPosition' => $property->isInListing() ? $property->getListingPosition() : null,
					// The DECLARED requiredness, not $property->isRequired(). That accessor answers for
					// the platform that is running - 'platforms' drops `required` where the field does
					// not apply - so reading it here made the artifacts differ per host: generate on
					// WordPress and 34 files came out different from the committed set, because
					// a required field of one platform (settings.active_languages, then) was not required there.
					// Committed artifacts describe every platform at once, so they must state the
					// declaration and let x-configbox-platforms carry the exception. Same reasoning as
					// `default` below, and the same raw read.
					'formRequired' => !empty($definition['required']),
					// The declared default, kept so that DDL can use it as the column default rather
					// than inventing one. array_key_exists, not isset: a declared null is meaningful.
					'hasDefault' => array_key_exists('default', $definition),
					'default' => array_key_exists('default', $definition) ? $definition['default'] : null,
					// Hosts where a NEW record starts with something other than that default. Read
					// from the definition rather than through the property so the artifact is the
					// same on every platform - it describes all of them at once.
					'platformDefaults' => (isset($definition['platformDefaults']) && is_array($definition['platformDefaults'])) ? $definition['platformDefaults'] : null,
					'valueSet' => array_keys($valueSet),
					'perLanguage' => ($property instanceof KenedoPropertyTranslatable),
					'origin' => isset($baseNames[$name]) ? 'stock' : 'customization',
					// Declared platform limitation, or null for "everywhere". Sorted so the artifact
					// bytes do not depend on declaration order.
					'platforms' => $this->normalisePlatforms(isset($definition['platforms']) ? $definition['platforms'] : null),
					// What the host has to be like for the field to have a place (OnlyWhere), or null.
					'onlyWhere' => (isset($definition['platforms']) && is_string($definition['platforms']) && $definition['platforms'] !== '') ? $definition['platforms'] : null,
					'defaultElsewhere' => array_key_exists('defaultElsewhere', $definition) ? $definition['defaultElsewhere'] : null,
					// The translatable's slot in #__cbx_strings.
					'langType' => (($property instanceof KenedoPropertyTranslatable) && !empty($definition['langType'])) ? (int) $definition['langType'] : null,
					// What a join/calculation id points AT, in artifact terms.
					'references' => $this->resolveReference($type, $definition, $entityByModelClass),
					// Whether records carry <name>_display_value - from the live select list.
					'hasDisplayValue' => $hasDisplayValue,
					'readOnly' => ($type === 'id'),
					'deprecated' => !empty($definition['deprecated']),
					// A secret: accepted on writes, on the server-side record, stripped from every
					// API read (ConfigboxApiRecord::project). The read schema says `writeOnly`.
					'sensitive' => $property->isApiSensitive(),
					// What the value IS, as opposed to how mysqli hands it over (a string). The read
					// schemas stay representation-honest; this is the layer write schemas, the future
					// API and JS docs type against. @see getLogicalType()
					'logicalType' => $this->getLogicalType($type, $property, array_keys($valueSet)),
					// The derived href/path keys an image or file property puts on every record -
					// suffixes to the property name, driven by the definition alone (urlBase,
					// dirBase, mutations), so artifacts and runtime agree unconditionally.
					'fileKeys' => $this->getFileDerivedKeys($property, $definition, $entity, $name),
					// False for the properties that never reach a record at all (childentries,
					// and anything else whose select list omits its own key).
					'onRecord' => $emitsOwnKey,
					// Additional record keys this property's selects produce beyond its own key
					// and its display value: a join's joined columns, taxclassrates' per-class
					// rates. Baked from the live select list, so they follow the install.
					'extraKeys' => count($extraKeys) ? $extraKeys : null,
					// How a read casts those keys - the SAME map castRecordValues() applies
					// (KenedoProperty::getSelectCasts): a joined id or int column arrives as an int,
					// a decimal one as a float, every key not listed as the string mysqli hands over.
					// A multiselect's ids, cast like the referenced key on its own model
					// (KenedoPropertyMultiselect::getItemCast): 'int' for record ids, null for text keys.
					'itemCast' => ($property instanceof KenedoPropertyMultiselect) ? $property->getItemCast() : null,
					'extraKeyCasts' => count($extraKeys) ? array_intersect_key($property->getSelectCasts(), array_flip($extraKeys)) : array(),
				);

			}

			// Alphabetical, so that re-ordering a form never shows up as a diff here.
			ksort($fields);

			$entities[$entity] = array(
				'entity' => $entity,
				// The install's active languages, baked in at generation time. Since the artifacts
				// describe the effective install (customization included), the language set belongs
				// in by the same philosophy: regenerate after adding a language; --check reminds.
				'languages' => KenedoLanguageHelper::getActiveLanguageTags(),
				'className' => $this->getRecordClassName($entity),
				'writeClassName' => $this->getWriteClassName($entity),
				'model' => \Rovexo\CbxCore\Framework\Compat\NewNames::ofCore($model),
				'modelBase' => \Rovexo\CbxCore\Framework\Mvc\ClassNames::slugOf(\Rovexo\CbxCore\Framework\Compat\NewNames::ofCore($model), 'Model'),
				'table' => $model->getTableName(),
				'key' => $model->getTableKey(),
				'origin' => isset($this->customModelBases[\Rovexo\CbxCore\Framework\Mvc\ClassNames::slugOf(\Rovexo\CbxCore\Framework\Compat\NewNames::ofCore($model), 'Model')]) ? 'customization' : 'stock',
				'fields' => $fields,
				// Keys a getRecord() override adds imperatively - declared by the model, since no
				// select list can reveal them. @see KenedoModel::getAugmentedRecordKeys()
				'augmentedKeys' => $model->getAugmentedRecordKeys(),
			);
			ksort($entities[$entity]['augmentedKeys']);

		}

		return $entities;

	}

	/**
	 * 'tax-class' becomes 'ConfigboxRecordTaxClass'.
	 *
	 * @param string $entity Kebab-case entity name
	 * @return string
	 */
	public function getRecordClassName($entity) {
		return 'ConfigboxRecord'.str_replace(' ', '', ucwords(str_replace('-', ' ', $entity)));
	}

	/**
	 * 'tax-class' becomes 'ConfigboxWriteTaxClass' - the write-side twin of getRecordClassName().
	 *
	 * @param string $entity Kebab-case entity name
	 * @return string
	 */
	public function getWriteClassName($entity) {
		return 'ConfigboxWrite'.str_replace(' ', '', ucwords(str_replace('-', ' ', $entity)));
	}

	/**
	 * The PHP type to document a field with.
	 *
	 * Deliberately 'string' (or '?string') and never 'int'/'bool', because records come from
	 * mysqli via loadObject() and nothing casts them - every value really is a string at runtime.
	 * The column type is documented alongside instead, where it informs without misleading.
	 *
	 * @param array $field
	 * @return string
	 */
	protected function getDocType(array $field) {

		// KenedoModel::castRecordValues() turns numeric columns into real ints and floats on read,
		// so the stubs declare what a caller actually receives. Everything else stays a string -
		// including '1'/'0' booleans, which are compared loosely all over the codebase.
		$type = 'string';

		// A multiselect's value is the array of assigned ids, cast like the referenced key
		// (KenedoPropertyMultiselect::getItemCast): ints for record ids, strings for text keys.
		if ($field['propertyType'] === 'multiselect') {
			return $this->getMultiselectItemPhpType($field).'[]';
		}

		if ($field['valueSchema'] !== null) {
			return 'array';
		}

		if ($field['storage'] === 'column' || ($field['valueCallbacks'] && $field['readType'] === null)) {
			if ($field['logicalType'] === 'integer') {
				$type = 'int';
			}
			elseif ($field['logicalType'] === 'number') {
				$type = 'float';
			}
		}
		// A 'loadValue' with a declared readType: what the read schema says (getReadJsonType())
		elseif ($field['valueCallbacks'] && in_array($field['readType'], array('integer', 'number'), true)) {
			$type = ($field['readType'] === 'integer') ? 'int' : 'float';
		}

		return ($field['readNullable'] ? '?' : '').$type;
	}

	/**
	 * A short human note about how a field is stored - the tail of a record stub's @property line.
	 * The schemas no longer carry it: their facts are structured x- keys, and the one $comment left
	 * (the write schema's rule placeholder) is a genuine note about the schema itself.
	 *
	 * @param array $field
	 * @return string
	 */
	/**
	 * The tail of a record stub's @property line: what the field MEANS, then how it is stored.
	 *
	 * MEANING FIRST, DELIBERATELY. This line is what an IDE shows on hover and in completion, so it
	 * is read far more often than the schema is - and a developer hovering `$show_in_overview` needs
	 * "whether this appears in cart lines and order confirmations" before they need
	 * `varchar(1) NOT NULL`. The storage note stays, at the end, because it answers the second
	 * question rather than the first.
	 *
	 * Uses the same apiTitle/apiDescription the JSON schemas use, so the stub, the read schema and
	 * the write schema cannot describe a field three different ways.
	 *
	 * @param array $field
	 * @return string
	 */
	protected function getRecordNote(array $field) {

		$storage = $this->getStorageNote($field);
		$meaning = $this->composeDescription($field['label'], $field['tooltip']);

		if ($meaning === '') {
			return $storage;
		}

		// A full stop so the two halves do not run together when the description has none.
		$meaning = rtrim($meaning, ' .').'.';

		return ($storage === '') ? $meaning : $meaning.' ['.$storage.']';
	}

	protected function getStorageNote(array $field) {

		$parts = array();

		if ($field['storage'] === 'derived') {
			if ($field['propertyType'] === 'multiselect') {
				$parts[] = 'derived array of assigned ids, from the xref table';
			}
			elseif ($field['valueSchema'] !== null) {
				$parts[] = 'derived, a shape the property declares - see the JSON schema';
			}
			else {
				$parts[] = 'derived, not a column of this table';
			}
		}
		else {
			$parts[] = $field['dataType'].($field['nullable'] ? ' NULL' : ' NOT NULL');
		}

		if ($field['formRequired']) {
			$parts[] = 'form-required';
		}

		if ($field['perLanguage']) {
			$parts[] = 'translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB';
		}

		// Only where the COLUMN type masks the meaning: a boolean in varchar(1), an enum in
		// varchar(50), JSON in text. Where the dataType already says it (int -> integer), a note
		// would be noise.
		if (in_array($field['logicalType'], array('boolean', 'enum', 'json'), true)) {
			$parts[] = 'logical: '.$field['logicalType'];
		}

		if ($field['references'] !== null) {
			$parts[] = 'references '.($field['references']['entity'] !== null ? $field['references']['entity'] : $field['references']['model']);
		}

		if ($field['platforms'] !== null) {
			$parts[] = 'platforms: '.implode(', ', $field['platforms']);
		}

		if ($field['onlyWhere'] !== null) {
			$parts[] = 'only where '.$this->describePlace($field['onlyWhere']);
		}

		if ($field['defaultElsewhere'] !== null) {
			$parts[] = 'default elsewhere '.(is_scalar($field['defaultElsewhere']) ? (string) $field['defaultElsewhere'] : 'null');
		}

		if ($field['platformDefaults'] !== null) {
			$notes = array();
			foreach ($field['platformDefaults'] as $platform => $value) {
				$notes[] = $platform.': '.(is_scalar($value) ? (string) $value : 'null');
			}
			sort($notes);
			$parts[] = 'default differs on '.implode(', ', $notes);
		}

		if ($field['appliesWhen'] !== null) {
			$parts[] = $this->appliesWhenNote($field['appliesWhen']);
		}

		if ($field['deprecated']) {
			$parts[] = 'DEPRECATED';
		}

		if ($field['sensitive']) {
			$parts[] = 'sensitive - on this server-side record, but stripped from every API read';
		}

		if ($field['origin'] === 'customization') {
			$parts[] = 'customization';
		}

		return implode('; ', $parts);

	}

	/**
	 * The record keys one property's SELECT fragments produce.
	 *
	 * Kenedo builds getRecord()'s SELECT list by asking every property for its fragments
	 * (KenedoProperty::getSelectsForGetRecord()), so the aliases in those fragments ARE the keys
	 * the fetched row carries. Two fragment shapes exist: '<table>.<col> AS `alias`' and a plain
	 * '<table>.<col>' (where mysqli keys the value by the column name).
	 *
	 * @param KenedoProperty $property
	 * @param string $entity Entity name, for the error message
	 * @param string $name Property name, for the error message
	 * @return string[] Alias names, in select order
	 * @throws Exception when an alias cannot be a PHP identifier
	 */
	protected function getSelectAliases($property, $entity, $name) {

		$aliases = array();

		foreach ((array) $property->getSelectsForGetRecord() as $select) {

			$select = trim((string) $select);

			if ($select === '') {
				continue;
			}

			if (preg_match('/\bAS\s+`?([^`\s]+)`?\s*$/is', $select, $match)) {
				$alias = $match[1];
			}
			else {
				// No alias: the key is the bare column name after the last dot.
				$dotPos = strrpos($select, '.');
				$alias = trim(($dotPos !== false) ? substr($select, $dotPos + 1) : $select, " \t\r\n`");
			}

			// Same rule as property names: these become identifiers in generated PHP.
			if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias)) {
				throw new Exception('Select alias "'.$alias.'" of property "'.$name.'" on entity "'.$entity.'" is not a valid identifier. Fix the property type before generating.');
			}

			$aliases[] = $alias;

		}

		return $aliases;

	}

	/**
	 * The derived record keys an image or file property emits, as suffixes to the property name -
	 * or null when the property is neither, or its definition names no base paths.
	 *
	 * KenedoPropertyFile and KenedoPropertyImage::appendDataForGetRecord() put these on EVERY
	 * record ('' when no file is set), driven by the same definition keys read here: 'href' when
	 * urlBase is set, 'path' when dirBase is set, and '<mutation>_href'/'<mutation>_path' per
	 * defined image mutation. Definition-driven on both sides is what lets the artifacts claim the
	 * keys unconditionally.
	 *
	 * Whether a property is an image/file is an instanceof check, not a type-string compare:
	 * a CUSTOM property type subclassing KenedoPropertyImage (a customization's 'cardimage')
	 * inherits appendDataForGetRecord and therefore emits the same derived keys — the
	 * artifacts must know that without the generator naming every subclass.
	 *
	 * @param KenedoProperty $property The property object (class decides image/file-ness)
	 * @param array $definition Property definition
	 * @param string $entity Entity name, for the error message
	 * @param string $name Property name, for the error message
	 * @return string[]|null Sorted suffixes, e.g. ['href', 'path', 'thumb_href', 'thumb_path']
	 * @throws Exception when a mutation name cannot be part of a PHP identifier (letters, digits, _)
	 */
	protected function getFileDerivedKeys($property, array $definition, $entity, $name) {

		$isImage = ($property instanceof KenedoPropertyImage);
		$isFile = ($property instanceof KenedoPropertyFile);

		if (!$isImage && !$isFile) {
			return null;
		}

		$suffixes = array();

		if (!empty($definition['urlBase'])) {
			$suffixes[] = 'href';
		}

		if (!empty($definition['dirBase'])) {
			$suffixes[] = 'path';
		}

		if ($isImage && !empty($definition['mutations']) && is_array($definition['mutations'])) {

			foreach (array_keys($definition['mutations']) as $mutationName) {

				// Mutation names become part of generated identifiers - always behind the property name
				// (`<property>_<mutation>_href`), never on their own. So they are fragments, and a leading
				// digit is fine: '1x' and '2x' (retina variants) are the natural names for an image's sizes.
				if (!preg_match('/^[A-Za-z0-9_]+$/', $mutationName)) {
					throw new Exception('Mutation name "'.$mutationName.'" on property "'.$name.'" of entity "'.$entity.'" is not a valid identifier. Fix the definition (customization?) before generating.');
				}

				if (!empty($definition['urlBase'])) {
					$suffixes[] = $mutationName.'_href';
				}

				if (!empty($definition['dirBase'])) {
					$suffixes[] = $mutationName.'_path';
				}

			}

		}

		sort($suffixes);

		return count($suffixes) ? $suffixes : null;

	}

	/**
	 * The stub prose for one derived href/path key.
	 *
	 * @param array $field
	 * @param string $suffix e.g. 'href', 'path', 'thumb_href'
	 * @return string
	 */
	protected function fileKeyNote(array $field, $suffix) {

		$kind = (substr($suffix, -4) === 'href') ? 'URL' : 'filesystem path';
		$mutationName = preg_replace('/_?(href|path)$/', '', $suffix);

		$subject = ($mutationName !== '')
			? 'the '.$mutationName.' mutation of `'.$field['name'].'`'
			: '`'.$field['name'].'`';

		return "derived; ".$kind." of ".$subject.", '' when unset";

	}

	/**
	 * The LOGICAL type of a field - what the value means, not how it travels.
	 *
	 * Numeric columns are cast to real ints and floats on read (KenedoModel::castRecordValues), and
	 * the read schemas and stubs declare that. But
	 * '1' on a published flag is a boolean, 'dropdown' keys are an enum, and a rule is a JSON
	 * document - and everything that VALIDATES or DOCUMENTS (write schemas, the future API, JS
	 * typedefs) needs that meaning. Two-step derivation: property types with intrinsic meaning map
	 * directly; everything else falls back to the declared column type, which correctly types the
	 * select-style properties (an id column is an integer whatever widget picks it).
	 *
	 * 'json' is claimed only for the types this codebase demonstrably stores as JSON documents.
	 *
	 * @param string $propertyType
	 * @param KenedoProperty $property
	 * @param array $valueSetKeys
	 * @return string integer | number | boolean | enum | datetime | json | string
	 */
	protected function getLogicalType($propertyType, $property, array $valueSetKeys) {

		switch ($propertyType) {
			case 'id':
			case 'ordering':
			case 'join':
			case 'calculation':
			// A multiselect's VALUE is an array; 'integer' is what each element means (the
			// referenced ids). The read schema says array-of-string, this says what the strings are.
			case 'multiselect':
				return 'integer';
			case 'boolean':
			case 'published':
				return 'boolean';
			case 'datetime':
				return 'datetime';
			case 'rule':
			case 'groupPrice':
			case 'calculationOverride':
				return 'json';
			case 'dropdown':
			case 'radio':
				return count($valueSetKeys) ? 'enum' : 'string';
		}

		$dataType = (string) $property->getDataType();

		if (preg_match('/^(tinyint|smallint|mediumint|int|bigint)/i', $dataType)) {
			return 'integer';
		}

		if (preg_match('/^(decimal|float|double)/i', $dataType)) {
			return 'number';
		}

		return 'string';

	}

	/**
	 * The condition the artifacts describe: the definition's 'apiAppliesWhen' if it has one, else its 'appliesWhen'.
	 *
	 * @param array $definition
	 * @return mixed the raw condition, null when there is none
	 */
	protected function getApiAppliesWhen(array $definition) {
		if (array_key_exists('apiAppliesWhen', $definition)) {
			return $definition['apiAppliesWhen'];
		}
		return isset($definition['appliesWhen']) ? $definition['appliesWhen'] : null;
	}

	/**
	 * A definition's 'appliesWhen' condition in an unambiguous shape, or null when unconditional.
	 *
	 * KenedoProperty::applies() evaluates the raw definition with three twists a naive reading gets
	 * wrong: conditions across keys are ANDed; plain values within a key are ALTERNATIVES (an IN
	 * list); '*' means "any non-null value"; and values with a leading '!' are EXCLUSIONS that all
	 * have to hold, so array('!a', '!b') reads as "neither a nor b" and '!*' means "is empty".
	 *
	 * The emitted shape is uniform per field - "in" and/or "not" keys, or {"any": true} - so
	 * consumers never branch on value types. A field can carry both keys when a definition mixes
	 * positives and exclusions. Keys sorted, values stringified and sorted, for byte-stable
	 * artifacts.
	 *
	 * @param mixed $appliesWhen the raw definition value
	 * @return array<string, array>|null
	 */
	protected function normaliseAppliesWhen($appliesWhen) {

		if (!is_array($appliesWhen) || !count($appliesWhen)) {
			return null;
		}

		$out = array();

		foreach ($appliesWhen as $fieldName => $shouldValues) {

			if (!is_array($shouldValues)) {
				$shouldValues = array($shouldValues);
			}

			$shouldValues = array_map('strval', $shouldValues);

			$positives = array();
			$negatives = array();

			// The split is exactly the one applies() makes.
			foreach ($shouldValues as $shouldValue) {
				if (substr($shouldValue, 0, 1) === '!') {
					$negatives[] = substr($shouldValue, 1);
				}
				else {
					$positives[] = $shouldValue;
				}
			}

			$condition = array();

			if (in_array('*', $positives, true)) {
				$condition['any'] = true;
			}
			elseif ($positives) {
				sort($positives);
				$condition['in'] = $positives;
			}

			if ($negatives) {
				sort($negatives);
				$condition['not'] = $negatives;
			}

			$out[$fieldName] = $condition;

		}

		ksort($out);

		return $out;

	}

	/**
	 * A short human line for one appliesWhen condition, for the record stubs.
	 *
	 * @param array $appliesWhen normalised, from normaliseAppliesWhen()
	 * @return string e.g. "applies when question_type in [calendar]; show_unit not ['']"
	 */
	protected function appliesWhenNote(array $appliesWhen) {

		$parts = array();

		foreach ($appliesWhen as $fieldName => $condition) {

			if (isset($condition['any'])) {
				$parts[] = $fieldName.' is set';
			}
			elseif (isset($condition['in'])) {
				$parts[] = $fieldName.' in ['.implode(', ', $condition['in']).']';
			}

			if (isset($condition['not'])) {
				$parts[] = $fieldName.' not ['.implode(', ', array_map(function ($v) { return "'".$v."'"; }, $condition['not'])).']';
			}

		}

		return 'applies when '.implode(' and ', $parts);

	}

	/**
	 * @param string $place A constant of OnlyWhere
	 * @return string "CBX shows the products (not in Magento)"
	 */
	protected function describePlace($place) {
		return \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Platform\OnlyWhere::class)->describe($place);
	}

	/**
	 * A definition's 'platforms' list, sorted and de-duplicated, or null meaning every platform.
	 *
	 * @param mixed $platforms
	 * @return string[]|null
	 */
	protected function normalisePlatforms($platforms) {

		if (!is_array($platforms) || !count($platforms)) {
			return null;
		}

		$platforms = array_values(array_unique(array_map('strval', $platforms)));
		sort($platforms);

		return $platforms;

	}

	/**
	 * What a reference field points at, or null for non-reference fields.
	 *
	 * Reference types store another record's id (join: the definition names the model; calculation:
	 * always the calculation model). The artifact names the target three ways because consumers need
	 * different ones: the ENTITY for anything speaking artifact language (schemas, MCP, an API), the
	 * MODEL CLASS for PHP, and the referenced PROPERTY (propNameKey, in practice the primary key) for
	 * building queries. `entity`/`schema` are null when the target model does not take part in
	 * generation - the reference is real, the artifact for its target just does not exist.
	 *
	 * @param string $type Kenedo property type
	 * @param array $definition
	 * @param array<string,string> $entityByModelClass lowercased model class => entity name
	 * @return array{entity: ?string, model: ?string, property: string, schema: ?string}|null
	 */
	protected function resolveReference($type, array $definition, array $entityByModelClass) {

		// The location pickers hardwire their target instead of declaring `modelClass` - there is
		// only ever one countries table to pick from - so the reference has to be hardwired here
		// too. They are foreign keys in every other respect: KenedoPropertyCountryselect::
		// getDataFromRequest() stores an int or NULL, and getDefaultDataType() is `int unsigned`.
		// Without this they resolved to no reference at all and fell through to `unsupported`,
		// which declared a customer's billing_country_id not writable while writes of it worked.
		$hardwiredTargets = array(
			'countryselect' => 'ConfigboxModelCountries',
			'countyselect'  => 'ConfigboxModelCounties',
			'stateselect'   => 'ConfigboxModelStates',
		);

		if ($type === 'calculation') {
			$modelClass = 'ConfigboxModelCalculations';
		}
		elseif (isset($hardwiredTargets[$type])) {
			$modelClass = $hardwiredTargets[$type];
		}
		elseif (($type === 'join' || $type === 'multiselect') && !empty($definition['modelClass'])) {
			// A multiselect references the same way a join does - it just holds a SET of the
			// target's ids (via the xref table) instead of one foreign key column.
			$modelClass = (string) $definition['modelClass'];
		}
		else {
			return null;
		}

		// A definition names its target as it was written, often by the name from before the namespaces: both
		// forms mean one class, and the reference carries today's name
		$modelClass = \Rovexo\CbxCore\Framework\Compat\NewNames::of($modelClass);
		$entity = isset($entityByModelClass[strtolower($modelClass)]) ? $entityByModelClass[strtolower($modelClass)] : null;

		return array(
			'entity' => $entity,
			'model' => $modelClass,
			'property' => !empty($definition['propNameKey']) ? (string) $definition['propNameKey'] : 'id',
			'schema' => ($entity !== null) ? ConfigboxApiResourceSchemas::SCHEMA_ROOT_ID.'read/'.$entity.'.json' : null,
		);

	}

	/**
	 * The WRITE schema of one entity: what a caller may send to store a record.
	 *
	 * The read schema (renderJsonSchema) describes a record as getRecord() returns it - derived
	 * fields, display values, everything a string. This is the other document: logical types,
	 * per-language keys for translatables, references as integers, `required` meaning
	 * required-on-create and honouring appliesWhen, and the field kinds that cannot be written this
	 * way named honestly instead of pretended: `unsupported` for the ones nothing can write through
	 * this document (uploads, child entries), `siblingKeyed` for the ones that ARE written, just
	 * under other field names.
	 *
	 * ONE producer: the MCP server's tool schemas delegate here (ConfigboxMcpHelper::
	 * buildFieldSchema), the committed artifacts under schemas/write/ are this same output rendered
	 * to disk, and a future HTTP API validates requests against it. Rule fields are emitted as a
	 * placeholder - the authoring vocabulary lives in ConfigboxMcpRulesHelper and runtime consumers
	 * splice the live schema over it.
	 *
	 * @param array $entity Descriptor from collect()
	 * @return array{properties: array, required: string[], readOnly: string[], unsupported: array<string,string>, siblingKeyed: array<string,string>, translatable: string[]}
	 */
	/**
	 * The annotations every described write field carries, whatever branch built it.
	 *
	 * Extracted because it was NOT cross-cutting before and quietly should have been: each branch
	 * repeated its own `appliesWhen` block, so when `platforms` was added it landed on the scalar
	 * branch alone and `settings.active_languages` - a multiselect, platform-scoped then, and REQUIRED
	 * where it applies - was described on WordPress with no hint that it does not apply there.
	 * One place to add the next one.
	 *
	 * @param array $out   The field schema built so far
	 * @param array $field The collected field facts
	 * @return array $out with the platform and condition annotations applied
	 */
	protected function annotateWriteField(array $out, array $field) {

		// Same fact as on the read side, and a writer needs it more: the write is ACCEPTED on
		// every host - one schema, one set of migrations - so nothing tells a caller that the
		// value it just sent is inert here except this.
		if ($field['platforms'] !== null) {

			$out['x-configbox-platforms'] = $field['platforms'];

			$out['description'] = (isset($out['description']) ? rtrim($out['description'], ' .').'. ' : '')
				.'Platform-dependent: this field only applies on '.implode(', ', $field['platforms'])
				.'. Writes are accepted everywhere, but elsewhere the value is inert - the admin '
				.'form hides it, it is never required, and nothing reads it.';
		}

		if ($field['onlyWhere'] !== null) {

			$out['x-configbox-only-where'] = $field['onlyWhere'];

			$out['description'] = (isset($out['description']) ? rtrim($out['description'], ' .').'. ' : '')
				.'Host-dependent: this field only applies where '.$this->describePlace($field['onlyWhere'])
				.'. Writes are accepted everywhere, but elsewhere the value is inert - the admin '
				.'form hides it, it is never required, and nothing reads it.';
		}

		if ($field['defaultElsewhere'] !== null) {
			$out['x-configbox-default-elsewhere'] = $field['defaultElsewhere'];
		}

		// See the read schema: `default` is the declaration, this is where a new record starts
		// with something else. Only relevant to a caller that omits the field.
		if ($field['platformDefaults'] !== null) {
			$out['x-configbox-platform-defaults'] = $field['platformDefaults'];
		}

		if ($field['appliesWhen'] !== null) {
			$out['x-configbox-applies-when'] = $field['appliesWhen'];
		}

		return $out;
	}

	public function buildWriteSchema(array $entity) {

		$properties   = array();
		$required     = array();
		$readOnly     = array();
		$unsupported  = array();
		$translatable = array();

		// The property types a write can carry as one scalar value. Everything else is either given
		// its own branch below (references, multiselect, translatables, rules) or named in
		// `unsupported` / `siblingKeyed`.
		//
		// MEMBERSHIP IS DECIDED BY getDataFromRequest(), NOT BY HOW THE FIELD LOOKS IN THE ADMIN.
		// Every entry below was checked by writing the field through
		// ConfigboxEntityApiHelper::updateForModel() and watching the value come back:
		//
		//   pseudojoin ................ plain KRequest::getString() pass-through. It looks like a join
		//                               but stores the option's own STRING key (a template folder, a
		//                               connector name). Absent while still declared 'type' => 'join',
		//                               'isPseudoJoin' => true - a join with no `references`, so it
		//                               fell through - and still absent after the type was split out.
		//   groupPrice ................ stores a JSON string. Send the STRING, not an array: the
		//   calculationOverride ....... property json_decode()s what arrives, so an array is a fatal.
		//   paymentmethodparams ....... falls back to reading its own key when the request does not
		//                               carry the connector's setting fields, which is exactly the
		//                               API case its own comment describes.
		//
		// Types deliberately NOT here, also checked the same way:
		//   image / file .............. the property OWNS the column and always sets the value itself:
		//                               prepareForStorage() replaces whatever arrived with the stored
		//                               filename, and store() then writes the uploaded file's name
		//                               through updateOriginalFileName(). So the key does carry a
		//                               value - just never the caller's (verified: sending
		//                               'probe.png' returned the existing name). An upload is
		//                               multipart and cannot be expressed here at all. Note that the
		//                               PHP write stub DOES list these, annotated server-set: it
		//                               documents the assembled object, this documents what a caller
		//                               may send, and for a server-set field those differ.
		//   childentries .............. getDataFromRequest() is empty - it assembles nothing at all.
		//   taxclassrates ............. see $siblingKeyedTypes below.
		//   commerce2providersettings . see $siblingKeyedTypes below.
		$scalarTypes = array(
			'id', 'ordering', 'number', 'boolean', 'published', 'string', 'phone', 'secret', 'datetime', 'dropdown', 'radio', 'currencyselect',
			'pseudojoin', 'groupPrice', 'calculationOverride', 'paymentmethodparams',
		);

		// Not unwritable - written under OTHER field names. taxclassrates harvests
		// `tax_rate_tcr_<taxClassId>` / `tax_code_tcr_<taxClassId>`; commerce2providersettings
		// harvests whatever keys the selected provider declares. Neither ever reads its own name, so
		// there is no property to emit, and the key sets are site data (tax classes are records, the
		// provider registry is install-dependent) which a committed artifact must not enumerate.
		// Naming them apart from `unsupported` is the point: "cannot be written" and "is written, but
		// not through this key" are different instructions to a caller.
		$siblingKeyedTypes = array(
			'taxclassrates' => 'harvests `tax_rate_tcr_<taxClassId>` and `tax_code_tcr_<taxClassId>` from the request',
			'commerce2providersettings' => 'harvests the setting keys the selected `provider_key` declares',
		);

		$siblingKeyed = array();

		foreach ($entity['fields'] as $name => $field) {

			$unconditionallyRequired = $field['formRequired'] && !$field['conditional'];

			// The PLAIN key, declared as the string it is - and language-agnostic, like the read
			// schema. Each language is written through its own `title_en_GB` key, admitted by a
			// `patternProperties` entry renderWriteSchemaJson() adds rather than named here, so the
			// committed artifact never bakes in one install's languages.
			//
			// This was a language map once, accepted alongside the flat form. Removing it left ONE
			// shape shared by the model, the admin forms, the API and every artifact - which is the
			// whole point: two shapes meant every document had to say which one it described, and
			// three rounds of development went wrong on exactly that. @see ConfigboxApiRecord
			if ($field['perLanguage']) {

				$out = $this->describeWriteField('string', $field['label'], $field['tooltip']);

				$out['type'] = 'string';
				$out['x-configbox-translatable'] = true;
				$out['x-configbox-property-type'] = 'translatable';

				$existing = $this->getDescriptionLead($out);
				$out['description'] = $existing
					.'Write one language per key, in the flat form `'.$name.'_<language>` - the same keys an '
					.'admin form posts and the same ones a read returns. '
					.($unconditionallyRequired
						? 'On create the store\'s DEFAULT language must be present, the others are optional; an update may send a subset. '
						: 'An omitted language is left as it was. ')
					.'This plain key holds one language\'s text on a read; writing it alone is not how a '
					.'translation is set. Which languages are active is a property of the store - the served '
					.'OpenAPI document names them; this schema states the shape.';

				if ($field['langType'] !== null) {
					$out['x-configbox-langtype'] = $field['langType'];
				}
				$out = $this->annotateWriteField($out, $field);

				$properties[$name] = $out;

				if ($unconditionallyRequired) {
					$required[] = $name;
				}

				$translatable[$name] = true;

				continue;
			}

			if ($field['propertyType'] === 'rule') {
				$properties[$name] = array(
					'$comment' => 'Rule authoring vocabulary. Runtime consumers splice the live schema here (the MCP tool cbx_describe_rules returns it).',
					'title' => ($field['label'] !== '') ? $field['label'] : $name,
					// A description even though the SHAPE is spliced in at runtime. The committed
					// artifact is what a client reads offline, and leaving the one field with the most
					// surprising format as the only undescribed field in the schema was precisely
					// backwards.
					'description' => $this->composeDescription($field['label'], $field['tooltip'])
						.' — Send the nested authoring form, not the stored token stream: '
						.'`{"all": [{"question": 11, "operator": "==", "value": 22}]}`, with `any` and `not` '
						.'available too. Reading a record returns the same form. Omit or send an empty value '
						.'for "no rule", which means the question or answer always applies.',
					'x-configbox-property-type' => 'rule',
				);
				continue;
			}

			// A multiselect carries references too, but as a SET via the xref table rather than one
			// integer column, so it cannot use the foreign-key branch below. It IS writable -
			// getDataFromRequest() takes KRequest::getArray() and store() writes the xref rows - and
			// a JSON array does arrive as an array through the entity API (verified against
			// payment-method.country_ids and zone.countries). It used to fall through to
			// `unsupported`, which contradicted the PHP write stub next to it: that one has always
			// documented multiselects as `array`.
			// A property that declares its own shape takes the whole value on a write and replaces
			// what it holds - the same contract as a multiselect, with the shape spelled out.
			if ($field['valueSchema'] !== null) {

				$out = $this->describeWriteField('array', $field['label'], $field['tooltip']);
				$out = array_merge($out, $field['valueSchema']);

				$existing = $this->getDescriptionLead($out);
				$out['description'] = $existing
					.'The COMPLETE value - storing replaces what is held rather than adding to it. '
					.'Omit the field to leave it untouched.';

				$out['x-configbox-property-type'] = $field['propertyType'];
				$out = $this->annotateWriteField($out, $field);

				$properties[$name] = $out;
				continue;

			}

			if ($field['propertyType'] === 'multiselect') {

				$out = $this->describeWriteField('array', $field['label'], $field['tooltip']);

				$out['type'] = 'array';
				$out['items'] = array('type' => 'integer');

				$existing = $this->getDescriptionLead($out);
				$out['description'] = $existing
					.'The COMPLETE set of referenced ids - storing replaces the existing set rather than adding to it. '
					.'Omit the field to leave the relationship untouched; send an empty array to clear it.';

				$out['x-configbox-property-type'] = 'multiselect';
				if ($field['references'] !== null) {
					$out['x-configbox-references'] = $this->publicReferences($field['references']);
				}
				$out = $this->annotateWriteField($out, $field);

				$properties[$name] = $out;

				if ($unconditionallyRequired) {
					$required[] = $name;
				}

				continue;
			}

			if ($field['references'] !== null) {

				$out = $this->describeWriteField('integer', $field['label'], $field['tooltip']);

				if (!$unconditionallyRequired) {
					$existing = $this->getDescriptionLead($out);
					$out['description'] = $existing.'Optional: send null to clear it (not 0 — these are real foreign keys).';
				}

				$out['x-configbox-property-type'] = $field['propertyType'];
				$out['x-configbox-references'] = $this->publicReferences($field['references']);
				$out = $this->annotateWriteField($out, $field);
				$properties[$name] = $out;

				if ($unconditionallyRequired) {
					$required[] = $name;
				}

				continue;
			}

			if (isset($siblingKeyedTypes[$field['propertyType']])) {
				$siblingKeyed[$name] = $field['propertyType'].' — '.$siblingKeyedTypes[$field['propertyType']];
				continue;
			}

			if (!in_array($field['propertyType'], $scalarTypes, true)) {
				// With the reason, where the type gives one: "upload it" and "store it through its own entity"
				// are different instructions. A type without one is still named.
				$unsupported[$name] = $field['propertyType'].($field['unwritableReason'] !== '' ? ' — '.$field['unwritableReason'] : '');
				continue;
			}

			$jsonTypes = array('integer' => 'integer', 'number' => 'number', 'boolean' => 'boolean');
			$jsonType = isset($jsonTypes[$field['logicalType']]) ? $jsonTypes[$field['logicalType']] : 'string';

			$out = $this->describeWriteField($jsonType, $field['label'], $field['tooltip']);

			if ($field['logicalType'] === 'enum' && count($field['valueSet'])) {
				$out['enum'] = array_map('strval', $field['valueSet']);
			}

			if ($field['hasDefault'] && is_scalar($field['default'])) {
				$out['default'] = $field['default'];
			}

			$out['x-configbox-property-type'] = $field['propertyType'];
			$out['x-configbox-logical-type'] = $field['logicalType'];

			// A JSON blob in a string column, NOT a JSON array in the request. The property
			// json_decode()s whatever arrives under its own key, so sending the decoded array is a
			// TypeError, not a lenient conversion - worth stating where a caller will read it.
			if ($field['logicalType'] === 'json' && $field['propertyType'] !== 'rule') {
				$shape = ($field['propertyType'] === 'calculationOverride')
					? '[{"group_id": 1, "calculation_id": 7}]'
					: '[{"group_id": 1, "price": 9.5}]';
				$out['description'] = (isset($out['description']) ? rtrim($out['description'], ' .').'. ' : '')
					.'A JSON document carried as a STRING, e.g. `'.$shape.'`. '
					.'Send the serialised string, not the decoded array. Storing replaces the whole set; '
					.'`[]` clears it.';
			}

			// A secret is writable like any field - what changes is the read side, and a writer
			// deserves to know a value it sends will never come back for confirmation.
			if ($field['sensitive']) {
				$out['x-configbox-sensitive'] = true;
				$out['description'] = (isset($out['description']) ? rtrim($out['description'], ' .').'. ' : '')
					.'Sensitive: stored, but never returned by the API.';
			}

			$out = $this->annotateWriteField($out, $field);


			if ($field['propertyType'] === 'id') {
				$readOnly[] = $name;
			}
			elseif ($unconditionallyRequired) {
				$required[] = $name;
			}

			$properties[$name] = $out;

		}

		return array(
			'properties'   => $properties,
			'required'     => array_values(array_unique($required)),
			'readOnly'     => $readOnly,
			'unsupported'  => $unsupported,
			'siblingKeyed' => $siblingKeyed,
			'translatable' => array_keys($translatable),
		);

	}

	/**
	 * One write-schema field: type plus the human description, in the wording the MCP always used.
	 *
	 * @param string $jsonType
	 * @param string $label
	 * @param string $tooltip
	 * @param string $languageTag
	 * @return array
	 */
	/**
	 * Joins a property's label and tooltip into one description, the way both schemas render it.
	 *
	 * `Label — the sentence the admin form shows`. The em dash is the separator both sides use, so a
	 * consumer can split on it if it wants the short form back.
	 *
	 * @param string $label
	 * @param string $tooltip
	 * @return string '' when the definition offers neither
	 */
	protected function composeDescription($label, $tooltip) {

		$label = trim((string) $label);
		$tooltip = trim((string) $tooltip);

		if ($tooltip === '' || $tooltip === $label) {
			return $label;
		}

		return ($label === '') ? $tooltip : $label.' — '.$tooltip;
	}

	/**
	 * The description of a key that is DERIVED rather than stored.
	 *
	 * These keys have no property definition of their own, so there is no label or tooltip to read -
	 * yet they are most of what a record actually carries, and leaving them blank is what made a
	 * generated schema look thorough and read as useless. The generator knows exactly what each one
	 * is, so it says so.
	 *
	 * @param string $what What the key holds
	 * @param string $note How to treat it
	 * @return string
	 */
	protected function describeDerivedKey($what, $note) {
		return $what.' '.$note;
	}

	/**
	 * A field's description so far, ready for a sentence to follow it: a bare title ("Zones") gets its
	 * full stop, so the appended rule does not read as part of the title ("Zones The COMPLETE set...").
	 *
	 * @param array $field
	 * @return string '' when the field has no description yet
	 */
	protected function getDescriptionLead(array $field) {

		if (!isset($field['description']) || trim($field['description']) === '') {
			return '';
		}

		$text = rtrim($field['description']);

		if (!preg_match('/[.!?:)`"]$/u', $text)) {
			$text .= '.';
		}

		return $text.' ';

	}

	protected function describeWriteField($jsonType, $label, $tooltip, $languageTag = '') {

		$parts = array();

		if ($label !== '') {
			$parts[] = $label;
		}
		if ($languageTag !== '') {
			$parts[] = '('.$languageTag.')';
		}
		if ($tooltip !== '' && $tooltip !== $label) {
			// The dash separates a title from its explanation; without a title it would lead the text.
			$parts[] = count($parts) ? '— '.$tooltip : $tooltip;
		}

		$field = array('type' => $jsonType);

		if (count($parts)) {
			$field['description'] = implode(' ', $parts);
		}

		return $field;

	}

	/**
	 * Renders the committed write-schema artifact for one entity.
	 *
	 * @param array $entity Descriptor from collect()
	 * @return string
	 */
	public function renderWriteSchemaJson(array $entity) {

		$write = $this->buildWriteSchema($entity);

		$properties = $write['properties'];
		foreach ($properties as &$field) {
			ksort($field);
		}
		unset($field);
		ksort($properties);
		sort($write['required']);
		ksort($write['unsupported']);
		ksort($write['siblingKeyed']);

		$patternProperties = array();

		foreach ($write['translatable'] as $name) {
			$patternProperties['^'.preg_quote($name, '/').'_[a-z]{2}(_[A-Za-z]{2,4})?$'] = array(
				'type' => 'string',
				'description' => 'One language of `'.$name.'`, in the flat form an admin form posts. '
					.'Equivalent to a key inside `'.$name.'`, and takes precedence over it.',
				'x-configbox-derived-from' => $name,
			);
		}

		$patternProperties += $this->getTaxClassKeyPatterns($entity, false);

		$document = array(
			'$id' => ConfigboxApiResourceSchemas::SCHEMA_ROOT_ID.'write/'.$entity['entity'].'.json',
			'$schema' => 'https://json-schema.org/draft/2020-12/schema',
			'additionalProperties' => false,
			'description' => 'Fields accepted when creating or changing one '.$entity['entity'].' record. `required` applies to creation; an update may send any subset.',
			'properties' => $properties,
			// The flat form an admin form posts - `title_en_GB`. `additionalProperties: false` would
			// otherwise reject a shape the API accepts, and listing the keys outright would bake this
			// store's languages back into a committed artifact. A pattern says "any language" without
			// naming one.
			'patternProperties' => $patternProperties,
			'required' => $write['required'],
			'title' => $entity['entity'].' (write)',
			'type' => 'object',
			'x-configbox' => array(
				'entity' => $entity['entity'],
				'kind' => 'write',
				'notWritable' => $write['unsupported'],
				// Written, but not under this key - see $siblingKeyedTypes in buildWriteSchema().
				'writtenBySiblingKeys' => $write['siblingKeyed'],
				'readSchema' => ConfigboxApiResourceSchemas::SCHEMA_ROOT_ID.'read/'.$entity['entity'].'.json',
				'readOnly' => $write['readOnly'],
			),
		);

		return json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."
";

	}

	/**
	 * Makes free text safe to embed in a PHP docblock.
	 *
	 * The generated file's docblock sits BEFORE the entry guard, so a `*\/` inside interpolated text
	 * would end the comment and turn whatever follows into top-level PHP, executed on a direct hit.
	 * With customizations baked into generation, dataType strings and similar fragments originate in
	 * data/customization/ files - neutralising the terminator here is what keeps generation from
	 * being a lateral-movement step, and keeps one odd string from breaking every generated file.
	 *
	 * @param string $text
	 * @return string
	 */
	protected function docText($text) {
		return str_replace(array('*/', "\r", "\n"), array('* /', ' ', ' '), (string) $text);
	}

	/**
	 * Renders the record class for one entity.
	 *
	 * @param array $entity Descriptor from collect()
	 * @return string
	 */
	public function renderRecordClass(array $entity) {

		$width = 0;
		$typeWidth = 0;

		foreach ($entity['fields'] as $field) {
			if ($field['onRecord']) {
				$width = max($width, strlen($field['name']) + 1);
				$typeWidth = max($typeWidth, strlen($this->getDocType($field)));
			}
			if ($field['perLanguage']) {
				foreach ($entity['languages'] as $languageTag) {
					$width = max($width, strlen($field['name'].'_'.str_replace('-', '_', $languageTag)) + 1);
				}
			}
			if ($field['hasDisplayValue']) {
				$width = max($width, strlen($field['name'].'_display_value') + 1);
				$typeWidth = max($typeWidth, strlen('?string'));
			}
			if ($field['fileKeys'] !== null) {
				foreach ($field['fileKeys'] as $suffix) {
					$width = max($width, strlen($field['name'].'_'.$suffix) + 1);
				}
			}
			if ($field['extraKeys'] !== null) {
				foreach ($field['extraKeys'] as $key) {
					$width = max($width, strlen($key) + 1);
					$typeWidth = max($typeWidth, strlen($this->getExtraKeyDocType($field, $key)));
				}
			}
		}

		foreach ($entity['augmentedKeys'] as $key => $unused) {
			$width = max($width, strlen($key) + 1);
			$typeWidth = max($typeWidth, strlen('string'));
		}

		$lines = array();
		$lines[] = '<?php';
		$lines[] = '/**';
		$lines[] = ' * GENERATED FILE - DO NOT EDIT.';
		$lines[] = ' *';
		$lines[] = ' * Source:     '.$this->docText($entity['model']).'::getPropertyDefinitions()';
		$lines[] = ' * Table:      '.$this->docText($entity['table']);
		$lines[] = ' * Regenerate: php cli/joomla.php configbox:generate-types';
		$lines[] = ' *';
		$lines[] = ' * Hand edits are lost on the next run. Logic that belongs to this entity belongs in';
		$lines[] = ' * '.$entity['model'].', not here.';
		$lines[] = ' */';
		$lines[] = "defined('CB_VALID_ENTRY') or die();";
		$lines[] = '';
		$lines[] = '/**';
		$lines[] = ' * Shape of one '.$entity['table'].' record, as returned by';
		$lines[] = ' * '.$entity['model'].'::getRecord() and ::getRecords().';
		$lines[] = ' *';
		$lines[] = ' * getRecord() and getRecords() HYDRATE into this class (KenedoModel::hydrateRecord()); it';
		$lines[] = ' * extends stdClass so dynamic properties stay allowed and consumers keep their loose ways.';
		$lines[] = ' * It holds shape only - no methods, no logic, ever (see the type-generation docs).';
		$lines[] = ' * Numeric columns arrive as real ints and floats - KenedoModel::castRecordValues() converts';
		$lines[] = ' * them on read. Everything else is a string; the column type each field maps to is noted.';
		$lines[] = ' *';
		$lines[] = ' * THIS IS THE IN-PROCESS SHAPE, NOT THE API RESPONSE. The API projects a record before';
		$lines[] = ' * answering (ConfigboxApiRecord::project): translatables become a language map and lose the';
		$lines[] = ' * flat <field>_<languageTag> keys below, and writeOnly fields are dropped. What a client';
		$lines[] = ' * receives is generated/schemas/read/'.$entity['entity'].'.json.';
		$lines[] = ' *';

		foreach ($entity['fields'] as $field) {

			// A property that never reaches the record (childentries and friends select nothing
			// and append nothing) gets no line of its own - only whatever extraKeys it produces.
			if ($field['onRecord']) {
				$lines[] = rtrim(
					' * @property '
					.str_pad($this->docText($this->getDocType($field)), $typeWidth).' '
					.str_pad('$'.$field['name'], $width).' '
					.$this->docText($this->getRecordNote($field))
				);
			}

			// The derived keys the record actually carries: one per active language for a
			// translatable, and the joined display value for a reference. Baked in at generation
			// time so completion offers them; regenerate after adding a language.
			if ($field['perLanguage']) {
				foreach ($entity['languages'] as $languageTag) {
					$key = $field['name'].'_'.str_replace('-', '_', $languageTag);
					$lines[] = rtrim(' * @property '.str_pad('string', $typeWidth).' '.str_pad('$'.$key, $width).' derived; '.$this->docText($languageTag).' text of `'.$field['name'].'`');
				}
			}

			// A join or calculation reference also carries its joined display value. A multiselect
			// references too, but emits no such key - its value IS the set of referenced ids.
			if ($field['hasDisplayValue']) {
				$key = $field['name'].'_display_value';
				$lines[] = rtrim(' * @property '.str_pad('?string', $typeWidth).' '.str_pad('$'.$key, $width).' derived; display value of the referenced record, NULL when unset');
			}

			if ($field['fileKeys'] !== null) {
				foreach ($field['fileKeys'] as $suffix) {
					$key = $field['name'].'_'.$suffix;
					$lines[] = rtrim(' * @property '.str_pad('string', $typeWidth).' '.str_pad('$'.$key, $width).' '.$this->docText($this->fileKeyNote($field, $suffix)));
				}
			}

			if ($field['extraKeys'] !== null) {
				foreach ($field['extraKeys'] as $key) {
					$lines[] = rtrim(' * @property '.str_pad($this->getExtraKeyDocType($field, $key), $typeWidth).' '.str_pad('$'.$key, $width).' '.$this->docText('derived; selected by the `'.$field['name'].'` property, '.(($this->getExtraKeyJsonType($field, $key) === 'string') ? 'uncast' : 'cast like its source column').', NULL when its join finds nothing'));
				}
			}
		}

		foreach ($entity['augmentedKeys'] as $key => $description) {
			$lines[] = rtrim(' * @property '.str_pad('string', $typeWidth).' '.str_pad('$'.$key, $width).' '.$this->docText('augmented by getRecord(); '.$description));
		}

		$lines[] = ' */';
		$lines[] = 'class '.$entity['className'].' extends stdClass {}';
		$lines[] = '';

		return implode("\n", $lines);

	}

	/**
	 * The PHP type to document a WRITE-side field with.
	 *
	 * Two shapes reach the storage pipeline: an admin form post (KRequest hands over strings) and
	 * the entity API (buildDataFromFields carries real JSON ints and floats). The union states both;
	 * validateData() accepts either.
	 *
	 * @param array $field
	 * @return string
	 */
	protected function getWriteDocType(array $field) {

		if ($field['propertyType'] === 'multiselect' || $field['valueSchema'] !== null) {
			return 'array';
		}

		if ($field['propertyType'] === 'rule') {
			return 'string|array';
		}

		if ($field['references'] !== null) {
			return 'int|string|null';
		}

		if ($field['logicalType'] === 'integer') {
			return 'int|string';
		}

		if ($field['logicalType'] === 'number') {
			return 'float|string';
		}

		if ($field['logicalType'] === 'boolean') {
			return 'bool|string';
		}

		return 'string';
	}

	/**
	 * Renders the write-shape class for one entity.
	 *
	 * The read stub documents what getRecord() RETURNS; this documents what the storage pipeline
	 * CONSUMES - the object getDataFromRequest() assembles and prepareForStorage(), validateData()
	 * and store() pass along. Same philosophy as the read stubs: shape only, docblock only, extends
	 * stdClass, zero runtime involvement (nothing hydrates into it - the pipeline builds plain
	 * objects, and this class exists so code handling them can say what they are).
	 *
	 * @param array $entity Descriptor from collect()
	 * @return string
	 */
	public function renderWriteClass(array $entity) {

		$width = 0;
		$typeWidth = 0;
		$special = array();

		// The property types getDataFromRequest() assembles under the field's OWN name. Kept in step
		// with buildWriteSchema()'s $scalarTypes - that list carries the reasoning and the evidence
		// for each entry, and the two artifacts disagreeing about a field is a bug in itself (this
		// list already said `multiselect` while the schema called it not-writable).
		$plainTypes = array(
			'id', 'ordering', 'number', 'boolean', 'published', 'string', 'phone', 'secret', 'datetime', 'dropdown', 'radio', 'currencyselect',
			'rule', 'multiselect', 'pseudojoin', 'groupPrice', 'calculationOverride', 'paymentmethodparams',
			// image/file DO carry a value under their own name: getDataFromRequest() reads the string
			// through the parent, prepareForStorage() replaces it with the stored filename, and
			// store() sets it to whatever the upload became. The value is server-decided, never the
			// caller's - which is why the JSON write schema still refuses them - but this class
			// documents the object as ASSEMBLED, and the key is there. The note below says so.
			'image', 'file',
		);

		// Types whose value never comes from the caller. Stated on the property rather than hidden.
		$serverSetTypes = array(
			'image' => 'Server-set: replaced with the stored filename, or with the uploaded file\'s name on save.',
			'file' => 'Server-set: replaced with the stored filename, or with the uploaded file\'s name on save.',
		);

		// Written, but never under this field's name - so there is no @property to emit, and saying
		// only "not modelled here" would read as "you cannot write it". @see buildWriteSchema()
		$siblingKeyedTypes = array(
			'taxclassrates' => 'from `tax_rate_tcr_<taxClassId>` / `tax_code_tcr_<taxClassId>`',
			'commerce2providersettings' => 'from the setting keys the selected `provider_key` declares',
		);

		$siblingKeyed = array();

		foreach ($entity['fields'] as $field) {

			if ($field['perLanguage']) {
				foreach ($entity['languages'] as $languageTag) {
					$width = max($width, strlen($field['name'].'_'.str_replace('-', '_', $languageTag)) + 1);
					$typeWidth = max($typeWidth, strlen('string|null'));
				}
				continue;
			}

			if (isset($siblingKeyedTypes[$field['propertyType']])) {
				$siblingKeyed[$field['name']] = $field['propertyType'].' '.$siblingKeyedTypes[$field['propertyType']];
				continue;
			}

			if (!in_array($field['propertyType'], $plainTypes, true) && $field['references'] === null && $field['valueSchema'] === null) {
				$special[$field['name']] = $field['propertyType'];
				continue;
			}

			$width = max($width, strlen($field['name']) + 1);
			$typeWidth = max($typeWidth, strlen($this->getWriteDocType($field)));
		}

		$lines = array();
		$lines[] = '<?php';
		$lines[] = '/**';
		$lines[] = ' * GENERATED FILE - DO NOT EDIT.';
		$lines[] = ' *';
		$lines[] = ' * Source:     '.$this->docText($entity['model']).'::getPropertyDefinitions()';
		$lines[] = ' * Table:      '.$this->docText($entity['table']);
		$lines[] = ' * Regenerate: php cli/joomla.php configbox:generate-types';
		$lines[] = ' *';
		$lines[] = ' * Hand edits are lost on the next run. Logic that belongs to this entity belongs in';
		$lines[] = ' * '.$entity['model'].', not here.';
		$lines[] = ' */';
		$lines[] = "defined('CB_VALID_ENTRY') or die();";
		$lines[] = '';
		$lines[] = '/**';
		$lines[] = ' * WRITE shape of one '.$entity['table'].' record - the storage-data object';
		$lines[] = ' * '.$entity['model'].'::getDataFromRequest() assembles and prepareForStorage(),';
		$lines[] = ' * validateData() and store() consume. The read-side twin is '.$entity['className'].'.';
		$lines[] = ' *';
		$lines[] = ' * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code';
		$lines[] = ' * that builds or hands around storage data can say what it is, and it holds shape only.';
		$lines[] = ' * Values arrive as strings from a form post and as real ints and floats from the entity';
		$lines[] = ' * API; validateData() accepts both, which is what the type unions state.';
		$lines[] = ' *';

		foreach ($entity['fields'] as $field) {

			if ($field['perLanguage']) {
				foreach ($entity['languages'] as $languageTag) {
					$key = $field['name'].'_'.str_replace('-', '_', $languageTag);
					$lines[] = rtrim(' * @property '.str_pad('string|null', $typeWidth).' '.str_pad('$'.$key, $width).' '.$this->docText($languageTag.' text of `'.$field['name'].'`; NULL when the request did not carry it'));
				}
				continue;
			}

			if (isset($special[$field['name']])) {
				continue;
			}

			$note = $this->composeDescription($field['label'], $field['tooltip']);

			if ($field['propertyType'] === 'id') {
				$note = 'Identifies the record on an update; empty or absent on a create.';
			}
			elseif ($field['propertyType'] === 'multiselect') {
				$note = rtrim($note, ' .').($note !== '' ? '. ' : '').'Array of referenced ids.';
			}
			elseif ($field['valueSchema'] !== null) {
				$note = rtrim($note, ' .').($note !== '' ? '. ' : '').'A shape the property declares - see the JSON schema.';
			}
			elseif ($field['propertyType'] === 'rule') {
				$note = rtrim($note, ' .').($note !== '' ? '. ' : '').'Authoring form (nested array) or the stored token stream.';
			}
			elseif (isset($serverSetTypes[$field['propertyType']])) {
				$note = rtrim($note, ' .').($note !== '' ? '. ' : '').$serverSetTypes[$field['propertyType']];
			}
			elseif ($field['logicalType'] === 'json') {
				// A `string` that must hold JSON is a trap worth naming here too, not only in the
				// write schema: the property json_decode()s it, so assigning the decoded array is a
				// TypeError rather than a lenient conversion.
				$note = rtrim($note, ' .').($note !== '' ? '. ' : '').'JSON document as a STRING - assign the serialised form, not the array.';
			}

			if ($field['sensitive']) {
				$note = rtrim($note, ' .').($note !== '' ? '. ' : '').'Sensitive: stored, never returned by an API read.';
			}

			$lines[] = rtrim(
				' * @property '
				.str_pad($this->docText($this->getWriteDocType($field)), $typeWidth).' '
				.str_pad('$'.$field['name'], $width).' '
				.$this->docText($note)
			);

		}

		if (count($special)) {
			$lines[] = ' *';
			$lines[] = ' * Not part of this object - these property types assemble no value of their own:';
			foreach ($special as $name => $type) {
				$lines[] = ' *   - '.$this->docText($name.' ('.$type.')');
			}
		}

		ksort($siblingKeyed);

		if (count($siblingKeyed)) {
			$lines[] = ' *';
			$lines[] = ' * Assembled under OTHER keys, so they carry no property of their own here:';
			foreach ($siblingKeyed as $name => $note) {
				$lines[] = ' *   - '.$this->docText($name.' — '.$note);
			}
		}

		$lines[] = ' */';
		$lines[] = 'class '.$entity['writeClassName'].' extends stdClass {}';
		$lines[] = '';

		return implode("\n", $lines);

	}

	/**
	 * The TypeScript type documenting one field - the JS-side twin of getDocType().
	 *
	 * Records reach the frontend as JSON (cbx-api responses, view data), so the numeric casts
	 * survive the trip: what castRecordValues() made a real int or float IS a number in the
	 * browser. Everything else is a string, multiselects are the array they really are.
	 *
	 * @param array $field
	 * @return string
	 */
	protected function getJsDocType(array $field) {

		$type = 'string';

		if ($field['propertyType'] === 'multiselect') {
			return (($this->getMultiselectItemJsonType($field) === 'string') ? 'string' : 'number').'[]';
		}

		if ($field['valueSchema'] !== null) {
			return $this->tsTypeFromSchema($field['valueSchema']);
		}

		if (($field['storage'] === 'column' || ($field['valueCallbacks'] && $field['readType'] === null)) && in_array($field['logicalType'], array('integer', 'number'), true)) {
			$type = 'number';
		}
		// A 'loadValue' with a declared readType: what the read schema says (getReadJsonType())
		elseif ($field['valueCallbacks'] && in_array($field['readType'], array('integer', 'number'), true)) {
			$type = 'number';
		}

		return $type.($field['readNullable'] ? ' | null' : '');

	}

	/**
	 * Renders generated/js/resources.d.ts - one interface per commerce resource representation
	 * (ConfigboxApiResourceSchemas), plus the shapes they share. What a REST GET under
	 * /cbx-api/v1/commerce returns under `data`, and what a webhook carries as `resource`.
	 *
	 * @return string
	 */
	public function renderJsResourceTypes() {

		$lines = array();
		$lines[] = '/**';
		$lines[] = ' * GENERATED FILE - DO NOT EDIT.';
		$lines[] = ' *';
		$lines[] = ' * The commerce resources as the REST API returns them (GET /cbx-api/v1/commerce/...) and as';
		$lines[] = ' * webhooks carry them (`resource`). Twin of generated/schemas/resources/*.json.';
		$lines[] = ' *';
		$lines[] = ' * Regenerate: php cli/joomla.php configbox:generate-types';
		$lines[] = ' */';

		foreach (ConfigboxApiResourceSchemas::getSharedDefinitions() as $name => $definition) {
			$lines[] = '';
			$lines[] = '/** '.$this->docText($definition['description']).' */';
			$lines[] = 'type Cbx'.$name.' = '.$this->tsTypeFromSchema($definition).';';
		}

		foreach (ConfigboxApiResourceSchemas::getSchemas() as $type => $schema) {
			$lines[] = '';
			$lines[] = '/** '.$this->docText($schema['title'].': '.$schema['description']).' */';
			$lines[] = 'interface Cbx'.str_replace(' ', '', ucwords(str_replace('-', ' ', $type))).'Resource {';
			foreach ($schema['properties'] as $key => $property) {
				if (!empty($property['description'])) {
					$lines[] = "\t/** ".$this->docText($property['description'])." */";
				}
				$lines[] = "\t".$key.(in_array($key, $schema['required'], true) ? '' : '?').': '.$this->tsTypeFromSchema($property).';';
			}
			$lines[] = '}';
		}

		return implode("\n", $lines)."\n";

	}

	/**
	 * Renders generated/js/records.d.ts - ambient TypeScript declarations for every entity record.
	 *
	 * One file for all entities (they cross-reference nothing, but tooling wants one place), no
	 * module wrapper on purpose: ambient interfaces are what plain-JS IDE tooling (PhpStorm,
	 * VS Code with checkJs) picks up without an import statement, and the frontend is plain AMD JS.
	 * Field order and entity order follow the IR (alphabetical), so the bytes are stable.
	 *
	 * @param array[] $entities Descriptors from collect()
	 * @return string
	 */
	public function renderJsRecordTypes(array $entities) {

		$lines = array();
		$lines[] = '/**';
		$lines[] = ' * GENERATED FILE - DO NOT EDIT.';
		$lines[] = ' *';
		$lines[] = ' * Ambient record types for every ConfigBox entity, one interface per generated record';
		$lines[] = ' * class - the JS twin of generated/records/read/*.php, same names, same field set. Records';
		$lines[] = ' * reach the frontend as JSON, so numeric casts survive as numbers.';
		$lines[] = ' *';
		$lines[] = ' * Regenerate: php cli/joomla.php configbox:generate-types';
		$lines[] = ' */';

		foreach ($entities as $entity) {

			$lines[] = '';
			$lines[] = '/** One '.$this->docText($entity['table']).' record, as '.$this->docText($entity['model']).'::getRecord() returns it. */';
			$lines[] = 'interface '.$entity['className'].' {';

			foreach ($entity['fields'] as $field) {

				if ($field['onRecord']) {
					$note = $this->getStorageNote($field);
					// Same meaning-first note the record stubs carry, so the PHP stub, the TypeScript
					// declaration and both JSON schemas cannot describe a field four different ways.
					$lines[] = "\t/** ".$this->docText($this->getRecordNote($field))." */";
					$lines[] = "\t".$field['name'].': '.$this->getJsDocType($field).';';
				}

				if ($field['perLanguage']) {
					foreach ($entity['languages'] as $languageTag) {
						$lines[] = "\t".$field['name'].'_'.str_replace('-', '_', $languageTag).': string;';
					}
				}

				if ($field['hasDisplayValue']) {
					$lines[] = "\t".$field['name'].'_display_value: string | null;';
				}

				if ($field['fileKeys'] !== null) {
					foreach ($field['fileKeys'] as $suffix) {
						$lines[] = "\t".$field['name'].'_'.$suffix.': string;';
					}
				}

				if ($field['extraKeys'] !== null) {
					foreach ($field['extraKeys'] as $key) {
						$lines[] = "\t".$key.': '.(($this->getExtraKeyJsonType($field, $key) === 'string') ? 'string' : 'number').' | null;';
					}
				}

			}

			foreach ($entity['augmentedKeys'] as $key => $description) {
				$lines[] = "\t/** ".$this->docText('Augmented by getRecord(); '.$description)." */";
				$lines[] = "\t".$key.': string;';
			}

			$lines[] = '}';

		}

		$lines[] = '';
		$lines[] = '/** Entity name (as the schemas and the MCP tools use it) to record type. */';
		$lines[] = 'interface ConfigboxRecordsByEntity {';
		foreach ($entities as $entity) {
			$lines[] = "\t'".$entity['entity']."': ".$entity['className'].';';
		}
		$lines[] = '}';
		$lines[] = '';

		return implode("\n", $lines);

	}

	/**
	 * Adds the schemas for one field's extraKeys - record keys its selects produce beyond its own
	 * key and display value. Typed like their source column (@see getExtraKeyJsonType()) and
	 * nullable (they arrive via LEFT JOINs).
	 *
	 * @param array $properties By reference: the schema's properties map
	 * @param array $required By reference: the schema's required list
	 * @param string $name Field name
	 * @param array $field Field descriptor
	 */
	protected function appendExtraKeySchemas(array &$properties, array &$required, $name, array $field) {

		if ($field['extraKeys'] === null) {
			return;
		}

		foreach ($field['extraKeys'] as $key) {

			// One key per tax class of the STORE: described by pattern, see getTaxClassKeyPatterns()
			if ($field['propertyType'] === 'taxclassrates') {
				continue;
			}

			$jsonType = $this->getExtraKeyJsonType($field, $key);
			$exSchema = array(
				'readOnly' => true,
				'type' => array($jsonType, 'null'),
				'x-configbox-derived-from' => $name,
				'x-configbox-logical-type' => $jsonType,
				'x-configbox-property-type' => $field['propertyType'],
				'x-configbox-storage' => 'derived',
				// These are the widest and least self-explaining keys on a record - a `join` drags its
				// joined columns along, recursively, so a name like
				// `joinedby_question_id_to_questions_joinedby_page_id_to_pages_product_title` is a
				// path, not a field. Saying which property put it there and how it is typed is the
				// difference between a reader guessing and a reader knowing.
				'description' => $this->describeDerivedKey(
					'Column carried onto the record by the `'.$name.'` property\'s join.',
					($jsonType === 'string')
						? 'Read-only, uncast (always a string or NULL), and NULL when the join finds nothing.'
						: 'Read-only, '.($jsonType === 'integer' ? 'an ' : 'a ').$jsonType.' like on the joined record\'s own read, and NULL when the join finds nothing.'
				),
			);
			ksort($exSchema);
			$properties[$key] = $exSchema;
			$required[] = $key;
		}

	}

	/**
	 * The keys of a place's own taxes, `tax_rate_tcr_<taxClassId>` and the others. Which tax classes there are is
	 * the store's data, so both schemas describe the keys by pattern, like the languages of a text.
	 *
	 * @param array $entity Entity descriptor from collect()
	 * @param bool $isRead Whether for the read schema, where a key is always there and NULL for no value of its own
	 * @return array<string, array> pattern => schema; empty for an entity without such taxes
	 */
	protected function getTaxClassKeyPatterns(array $entity, $isRead) {

		$patterns = array();

		foreach ($entity['fields'] as $name => $field) {

			if ($field['propertyType'] !== 'taxclassrates') {
				continue;
			}

			foreach (array_merge(array('tax_rate', 'tax_code'), \Rovexo\CbxCore\Pricing\Tax\PlaceTaxRates::EXTRAS) as $key) {
				$patterns['^'.$key.'_tcr_[0-9]+$'] = array(
					'type' => $isRead ? array('string', 'null') : array('number', 'string', 'boolean', 'null'),
					'description' => '`'.$key.'` of this place for one tax class; the number is the tax class\'s id. '
						.($isRead ? 'NULL where the place has no value of its own.' : 'Empty for no value of its own.'),
					'x-configbox-derived-from' => $name,
				);
			}
		}

		return $patterns;

	}

	/**
	 * The JSON type a read hands one of a field's extraKeys over in: 'integer' or 'number' where
	 * castRecordValues() casts it (the joined column's own cast, KenedoProperty::getSelectCasts),
	 * 'string' for everything else - text, varchar flags, joined display values.
	 *
	 * @param array  $field Field descriptor from collect()
	 * @param string $key   One of $field['extraKeys']
	 * @return string 'string', 'integer' or 'number'
	 */
	protected function getExtraKeyJsonType(array $field, $key) {

		if (!isset($field['extraKeyCasts'][$key])) {
			return 'string';
		}

		return ($field['extraKeyCasts'][$key] === 'int') ? 'integer' : 'number';

	}

	/**
	 * The JSON type of a multiselect's items. @see KenedoPropertyMultiselect::getItemCast()
	 *
	 * @param array $field Field descriptor from collect()
	 * @return string 'string', 'integer' or 'number'
	 */
	protected function getMultiselectItemJsonType(array $field) {

		if ($field['itemCast'] === 'int') {
			return 'integer';
		}

		return ($field['itemCast'] === 'float') ? 'number' : 'string';

	}

	/**
	 * The PHP doc type of a multiselect's items. @see getMultiselectItemJsonType()
	 *
	 * @param array $field Field descriptor from collect()
	 * @return string 'int', 'float' or 'string'
	 */
	protected function getMultiselectItemPhpType(array $field) {

		$map = array('integer' => 'int', 'number' => 'float', 'string' => 'string');

		return $map[$this->getMultiselectItemJsonType($field)];

	}

	/**
	 * The PHP doc type of one of a field's extraKeys, nullable. @see getExtraKeyJsonType()
	 *
	 * @param array  $field Field descriptor from collect()
	 * @param string $key   One of $field['extraKeys']
	 * @return string '?int', '?float' or '?string'
	 */
	protected function getExtraKeyDocType(array $field, $key) {

		$map = array('integer' => '?int', 'number' => '?float', 'string' => '?string');

		return $map[$this->getExtraKeyJsonType($field, $key)];

	}

	/**
	 * Renders the JSON schema for one entity.
	 *
	 * Keys are emitted in a fixed order and the encoder is given already-ordered arrays, so the
	 * bytes are stable between runs.
	 *
	 * @param array $entity Descriptor from collect()
	 * @return string
	 */
	public function renderJsonSchema(array $entity) {
		return json_encode($this->buildReadSchema($entity), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
	}

	/**
	 * The read schema of one entity, as an array. @see renderJsonSchema()
	 *
	 * @param array $entity Descriptor from collect()
	 * @return array
	 */
	public function buildReadSchema(array $entity) {

		$properties = array();
		$required = array();

		foreach ($entity['fields'] as $name => $field) {

			// A property that never reaches the record (childentries and friends select nothing
			// and append nothing) contributes no key of its own - only its extraKeys below.
			if (!$field['onRecord']) {
				$this->appendExtraKeySchemas($properties, $required, $name, $field);
				continue;
			}

			// getRecord() selects every record-bearing property, so all of them are always
			// present. Optionality is about the VALUE being null, which the type union expresses.
			// Except a sensitive field: the projection strips it from every response, so requiring
			// it would fail every valid document.
			if (!$field['sensitive']) {
				$required[] = $name;
			}

			// No $comment: per JSON Schema 2020-12 it is for schema MAINTAINERS, may be stripped by
			// tooling, and must not be relied on - the wrong home for facts. Everything the old
			// note said is structured now: DDL in x-configbox-datatype, storage kind (exception
			// only), and the rest was already duplicated in the x- keys below. The record stubs
			// keep the human-prose note; humans are its audience.
			$schema = array();

			if ($field['storage'] === 'column') {
				$schema['x-configbox-datatype'] = $field['dataType'].($field['nullable'] ? ' NULL' : ' NOT NULL');
			}
			else {
				$schema['x-configbox-storage'] = 'derived';
			}

			// The tooltip comes along, in the same shape the write schema uses. It used to be dropped
			// here, which left hundreds of read fields carrying a bare label - a field name restated
			// in title case, describing nothing. The tooltip IS the explanation the admin form shows
			// a human, and an API consumer deserves the same sentence.
			$description = $this->composeDescription($field['label'], $field['tooltip']);

			if ($description !== '') {
				$schema['description'] = $description;
			}

			// The declared default, as it would be stored. Scalars only - a definition whose default
			// is an array or an object is describing something the column does not hold verbatim.
			if ($field['hasDefault'] && is_scalar($field['default'])) {
				$schema['default'] = (string)$field['default'];
			}

			$jsonType = $this->getReadJsonType($field);

			// The choices, in the type the value ARRIVES in. They used to be the value set's array
			// keys as PHP left them - and PHP turns a numeric string key into an int, so a dropdown
			// on a varchar column was described as `type: string, enum: [0, 1, 2]`, a schema no value
			// satisfies: the record serves "1". The same choice keys on an int column do arrive as
			// ints (castRecordValues), so the type follows the column, field by field.
			if ($field['valueSet']) {
				$values = $this->getReadEnumValues($field, $jsonType);
				if ($field['openChoices']) {
					// Not every value a record holds is one the form offers: name the known ones,
					// promise nothing about the rest.
					$schema['x-configbox-known-values'] = $values;
				}
				else {
					$schema['enum'] = $values;
				}
			}

			// A multiselect is the one field whose VALUE is an array on every record: the assigned
			// ids, cast like the referenced key on its own model (numbers for record ids, strings
			// for text keys like language tags). Never null; no assignments is an empty array.
			if ($field['propertyType'] === 'multiselect') {
				$schema['type'] = 'array';
				$schema['items'] = array('type' => $this->getMultiselectItemJsonType($field));
			}
			elseif ($field['valueSchema'] !== null) {
				$schema = array_merge($schema, $field['valueSchema']);
			}
			// A TRANSLATABLE IS AN OBJECT ON THE WIRE, AND LANGUAGE-AGNOSTIC HERE.
			//
			// A translatable's PLAIN key holds one language's text - the one the `language` parameter
			// asked for, or the store default. The per-language `title_en_GB` keys travel alongside
			// it and are declared by PATTERN on the document, not here.
			//
			// This used to be an object map, and the map is what made the wire shape differ from the
			// in-process shape. Every artifact then had to declare which of the two it described, and
			// three rounds of development went wrong on exactly that. @see ConfigboxApiRecord
			//
			// The language set stays out of the committed artifact either way: baking `de_DE` in
			// documents whichever install generated it, and a customer running fr-FR would be handed
			// fields that do not exist for them. The pattern says "any language" without naming one;
			// ConfigboxOpenApiHelper names the live store's languages in the served document, which
			// is the artifact that legitimately knows them.
			elseif ($field['perLanguage']) {
				// NULL where the record has no text in the requested language - the plain key comes
				// from a LEFT JOIN (@see KenedoPropertyTranslatable::getReadNullable()).
				$schema['type'] = $field['readNullable'] ? array('string', 'null') : 'string';
				$schema['x-configbox-translatable'] = true;
			}
			// A RULE IS READ IN THE AUTHORING FORM, not as the stored string: getOne() and the list
			// both decode it (ConfigboxEntityApiHelper), so `{"all": [...]}` arrives where the column
			// holds a token stream - and NULL where there is no rule. The vocabulary sits once in the
			// document's $defs.
			elseif ($field['propertyType'] === 'rule') {
				$schema['anyOf'] = array(
					array('type' => 'null'),
					array('$ref' => '#/$defs/RuleAuthoring'),
					array('$ref' => '#/$defs/RuleAuthoringRaw'),
				);
				$schema['description'] = (isset($schema['description']) ? rtrim($schema['description'], ' .').'. ' : '')
					.'A read returns the rule in the nested authoring form (the form a write takes), null when there is none, '
					.'or {"raw": ..., "reason": ...} when the stored rule cannot be put in that form - send that back unchanged to keep it.';
			}
			else {
				$schema['type'] = $field['readNullable'] ? array($jsonType, 'null') : $jsonType;
			}

			// Native keywords where they exist, x- keys where they do not. Exception-only markers
			// (origin, platforms, deprecated, readOnly) appear only when they carry information; the
			// property type and reference target are per-field facts and always present where true.
			if ($field['readOnly']) {
				$schema['readOnly'] = true;
			}

			// The JSON Schema term for a secret: may be sent, never returned. The projection
			// (ConfigboxApiRecord::project) is what makes it true.
			if ($field['sensitive']) {
				$schema['writeOnly'] = true;
				$schema['description'] = (isset($schema['description']) ? rtrim($schema['description'], ' .').'. ' : '')
					.'Sensitive: accepted on writes, never returned by the API.';
			}

			if ($field['deprecated']) {
				$schema['deprecated'] = true;
			}

			$schema['x-configbox-property-type'] = $field['propertyType'];
			$schema['x-configbox-logical-type'] = $field['logicalType'];

			if ($field['langType'] !== null) {
				$schema['x-configbox-langtype'] = $field['langType'];
			}

			if ($field['references'] !== null) {
				$schema['x-configbox-references'] = $this->publicReferences($field['references']);
			}

			if ($field['platforms'] !== null) {

				$schema['x-configbox-platforms'] = $field['platforms'];

				// SAID IN PROSE AS WELL AS IN THE EXTENSION KEY. A client that reads the description
				// and ignores `x-configbox-*` - which is most of them, and every assistant reading it
				// as text - would otherwise have no idea the field is inert on its host. It is
				// STORED and WRITABLE everywhere (one schema, one set of migrations); what varies is
				// whether the host has the concept at all, and therefore whether the admin form shows
				// it and whether it can be required.
				$schema['description'] = (isset($schema['description']) ? rtrim($schema['description'], ' .').'. ' : '')
					.'Platform-dependent: this field only applies on '.implode(', ', $field['platforms'])
					.'. It is stored and writable on every platform, but elsewhere it is hidden in the '
					.'admin form, never required, and nothing reads it.';

			}

			if ($field['onlyWhere'] !== null) {

				$schema['x-configbox-only-where'] = $field['onlyWhere'];

				$schema['description'] = (isset($schema['description']) ? rtrim($schema['description'], ' .').'. ' : '')
					.'Host-dependent: this field only applies where '.$this->describePlace($field['onlyWhere'])
					.'. It is stored and writable on every host, but elsewhere it is hidden in the '
					.'admin form, never required, and nothing reads it.';

			}

			if ($field['defaultElsewhere'] !== null) {
				$schema['x-configbox-default-elsewhere'] = $field['defaultElsewhere'];
			}

			// `default` above is what the definition declares; these hosts start a NEW record with
			// something else. The column and its DB-level default are the same everywhere.
			if ($field['platformDefaults'] !== null) {
				$schema['x-configbox-platform-defaults'] = $field['platformDefaults'];
			}

			if ($field['appliesWhen'] !== null) {
				$schema['x-configbox-applies-when'] = $field['appliesWhen'];
			}

			if ($field['origin'] === 'customization') {
				$schema['x-configbox-origin'] = 'customization';
			}

			ksort($schema);
			$properties[$name] = $schema;

			// The record carries MORE than the definition's own key, and a schema with
			// additionalProperties:false must say so or it fails validation against real records:
			//
			//   - a translatable also carries one key per ACTIVE language (title_en_GB, ...) -
			//     appendDataForGetRecord() fills every one of them.
			//   - a reference carries <name>_display_value - the joined display column, NULL when
			//     the reference is unset (LEFT JOIN).
			// NO FLAT PER-LANGUAGE KEYS. The model record carries `title_en_GB` and
			// appendDataForGetRecord() fills every one - but the API never returns them: project()
			// drops them in favour of the nested map above. They belong in the RECORD STUB, which
			// describes the PHP object and still lists them, not in the schema that describes the
			// response. Declaring them here made `additionalProperties: false` reject nothing and
			// promise 24 fields per product that no caller has ever received.

			// Join and calculation references only: a multiselect references without a display
			// value - its value is already the set of referenced ids.
			if ($field['hasDisplayValue']) {
				$target = ($field['references'] !== null && $field['references']['entity'] !== null) ? $field['references']['entity'] : 'referenced';
				$dvSchema = array(
					'x-configbox-derived-from' => $name,
					'x-configbox-storage' => 'derived',
					'readOnly' => true,
					'type' => array('string', 'null'),
					'x-configbox-logical-type' => 'string',
					'x-configbox-property-type' => $field['propertyType'],
					'description' => $this->describeDerivedKey(
						'Display name of the '.$target.' record that `'.$name.'` points at.',
						'Read-only and joined; NULL when the reference is unset. Write `'.$name.'` (the id), never this.'
					),
				);
				ksort($dvSchema);
				$properties[$name.'_display_value'] = $dvSchema;
				$required[] = $name.'_display_value';
			}

			//   - an image or file property carries its href/path keys (and the image's mutations)
			//     on every record, '' when no file is set - appendDataForGetRecord() emits them
			//     from the definition alone, which is what lets the schema require them.
			if ($field['fileKeys'] !== null) {
				foreach ($field['fileKeys'] as $suffix) {
					$fkSchema = array(
						'description' => ucfirst($this->fileKeyNote($field, $suffix)),
						'readOnly' => true,
						'type' => 'string',
						'x-configbox-derived-from' => $name,
						'x-configbox-logical-type' => 'string',
						'x-configbox-property-type' => $field['propertyType'],
						'x-configbox-storage' => 'derived',
					);
					ksort($fkSchema);
					$properties[$name.'_'.$suffix] = $fkSchema;
					$required[] = $name.'_'.$suffix;
				}
			}

			//   - a property's selects can put FURTHER keys on the record: a join brings its
			//     joined columns (joinedby_*, recursively), taxclassrates one rate per tax class.
			$this->appendExtraKeySchemas($properties, $required, $name, $field);

		}

		//   - and a getRecord() override can ADD keys imperatively; the model declares those
		//     (KenedoModel::getAugmentedRecordKeys()), else additionalProperties:false would
		//     reject the very records the endpoint returns.
		foreach ($entity['augmentedKeys'] as $key => $description) {
			$augmented = array(
				'type' => 'string',
				'readOnly' => true,
				'x-configbox-storage' => 'derived',
				'description' => $this->describeDerivedKey('Augmented by getRecord().', $description),
			);
			ksort($augmented);
			$properties[$key] = $augmented;
			$required[] = $key;
		}

		sort($required);

		// The per-language keys a record carries - `title_en_GB`. Declared by PATTERN rather than
		// listed, because which languages exist is a property of the STORE and a committed artifact
		// that names `de_DE` documents whichever install generated it. `additionalProperties: false`
		// would otherwise reject keys every response contains. The served OpenAPI document names the
		// live store's tags; this one states the shape. Same mechanism the write schema uses, and the
		// two now agree key for key.
		$patternProperties = array();

		foreach ($entity['fields'] as $name => $field) {
			if (empty($field['perLanguage'])) {
				continue;
			}
			$patternProperties['^'.preg_quote($name, '/').'_[a-z]{2}(_[A-Za-z]{2,4})?$'] = array(
				'type' => 'string',
				'description' => 'One language of `'.$name.'`. Present for every ACTIVE language; the plain `'
					.$name.'` key holds whichever language the read asked for.',
				'x-configbox-derived-from' => $name,
			);
		}

		$patternProperties += $this->getTaxClassKeyPatterns($entity, true);

		ksort($patternProperties);

		$document = array(
			'$id' => ConfigboxApiResourceSchemas::SCHEMA_ROOT_ID.'read/'.$entity['entity'].'.json',
			'$schema' => 'https://json-schema.org/draft/2020-12/schema',
		);

		// The rule vocabulary, once per document that has a rule field.
		if ($this->hasRuleField($entity)) {
			$document['$defs'] = ConfigboxRuleAuthoringHelper::getReadSchemaDefinitions();
		}

		$document += array(
			'additionalProperties' => false,
			// One shape, and it is the record's own. The API used to reshape translatables on the way
			// out (a language map, with the flat keys dropped), which meant this document and the
			// PHP stub beside it described two different objects - and three rounds of development
			// went wrong on exactly that ambiguity. @see ConfigboxApiRecord
			// Public text (the schemas and the OpenAPI document are served without a key): no table,
			// class or file names - those stay in the PHP stubs.
			'description' => 'Shape of one '.$entity['entity'].' record as the API returns it - the same shape '
				.'everywhere, minus the `writeOnly` fields, which a read never returns. A translatable field carries the requested language in its plain key '
				.'and every active language in the `<field>_<languageTag>` keys matched by '
				.'`patternProperties`.',
			'patternProperties' => $patternProperties,
			'properties' => $properties,
			'required' => $required,
			'title' => $entity['entity'],
			'type' => 'object',
			// The entity and its key. Where it lives (model, record class, table) is NOT published:
			// these documents are public, and the PHP stubs carry that for developers.
			'x-configbox' => array(
				'entity' => $entity['entity'],
				'origin' => $entity['origin'],
				'primaryKey' => $entity['key'],
			),
		);

		return $document;

	}

	/**
	 * The JSON type a read hands this field over in - the SAME RULE castRecordValues() USES, not a
	 * parallel one. It casts by the COLUMN type (KenedoModel::getCastMap: int* to int,
	 * decimal/float/double to float), and this used to decide by the LOGICAL type - the two disagree
	 * wherever a logical boolean sits on an int column. `published` is exactly that: `varchar(1)` on
	 * products, so it arrives a string, and `int` on questions, answers and currencies, so it arrives
	 * 1. So one property type can arrive as an int on one entity and a string on another, and the
	 * schema follows the column, field by field.
	 *
	 * Nothing casts a derived value, so it stays a string - except one a definition's 'loadValue'
	 * puts on the record: that arrives as the callable returns it, and for a number that is a number.
	 *
	 * @param array $field Field descriptor from collect()
	 * @return string 'string', 'integer' or 'number'
	 */
	protected function getReadJsonType(array $field) {

		if ($field['storage'] === 'column') {
			if (preg_match('/^(tinyint|smallint|mediumint|int|bigint)/i', (string) $field['dataType'])) {
				return 'integer';
			}
			if (preg_match('/^(decimal|float|double)/i', (string) $field['dataType'])) {
				return 'number';
			}
			return 'string';
		}

		if ($field['valueCallbacks'] && $field['readType'] !== null) {
			return $field['readType'];
		}

		if ($field['valueCallbacks'] && in_array($field['logicalType'], array('integer', 'number'), true)) {
			return $field['logicalType'];
		}

		return 'string';

	}

	/**
	 * A field's choices as a read serves them: in the field's JSON type, with '' where a NOT NULL text
	 * column can hold it and null where the read can be NULL.
	 *
	 * '' is a real stored value of an optional choice field on a NOT NULL text column: an absent or
	 * cleared value is stored as the declared default or '' (KenedoModel's storing policy), and older
	 * rows carry it too. A required field cannot be stored empty, so it does not get one.
	 *
	 * @param array  $field    Field descriptor from collect()
	 * @param string $jsonType From getReadJsonType()
	 * @return array
	 */
	protected function getReadEnumValues(array $field, $jsonType) {

		$values = array();

		foreach ($field['valueSet'] as $value) {
			if ($jsonType === 'integer') {
				$values[] = (int) $value;
			}
			elseif ($jsonType === 'number') {
				$values[] = (float) $value;
			}
			else {
				$values[] = (string) $value;
			}
		}

		if ($jsonType === 'string' && !$field['nullable'] && !$field['formRequired'] && !in_array('', $values, true)) {
			array_unshift($values, '');
		}

		if ($field['readNullable']) {
			$values[] = null;
		}

		return $values;

	}

	/**
	 * Whether any field of the entity holds a rule (and its read schema needs the vocabulary).
	 *
	 * @param array $entity Descriptor from collect()
	 * @return bool
	 */
	protected function hasRuleField(array $entity) {
		foreach ($entity['fields'] as $field) {
			if ($field['onRecord'] && $field['propertyType'] === 'rule') {
				return true;
			}
		}
		return false;
	}

	/**
	 * The schema of ONE ROW of the entity API's list (GET /v1/<entity>), which is not a whole
	 * record: ConfigboxEntityApiHelper::getManyForModel() projects every row down to the table key
	 * and the LISTING columns (KenedoModel::getPropertiesForListing() - a field with a
	 * 'positionList'), minus the sensitive ones and the admin-table-only ('layout') ones, with rules
	 * decoded like on a single read. The per-language keys, display values and joined columns stay
	 * off a row. Same selection here, from the same definitions, each field described exactly as in
	 * the read schema.
	 *
	 * @param array $entity Descriptor from collect()
	 * @return array|null Null when the entity has no row at all
	 */
	public function buildListSchema(array $entity) {

		$read = $this->buildReadSchema($entity);

		// Keyed by slot like getPropertiesForListing(): of two fields in one slot the later DEFINED wins
		// (the fields here are sorted by name, so definition order is restored first).
		$fields = $entity['fields'];
		uasort($fields, function ($a, $b) { return $a['definitionOrder'] - $b['definitionOrder']; });

		$bySlot = array();
		foreach ($fields as $name => $field) {
			if ($field['listingPosition'] !== null) {
				$bySlot[(string) $field['listingPosition']] = $name;
			}
		}

		$names = array($entity['key'] => true);
		foreach ($bySlot as $name) {
			$field = $entity['fields'][$name];
			if ($field['sensitive'] || $field['storage'] === self::KIND_LAYOUT || !$field['onRecord']) {
				continue;
			}
			$names[$name] = true;
		}

		$properties = array();
		foreach (array_keys($names) as $name) {
			if (isset($read['properties'][$name])) {
				$properties[$name] = $read['properties'][$name];
			}
		}

		if (!count($properties)) {
			return null;
		}

		ksort($properties);
		$required = array_keys($properties);
		sort($required);

		$document = array(
			'$id' => ConfigboxApiResourceSchemas::SCHEMA_ROOT_ID.'list/'.$entity['entity'].'.json',
			'$schema' => 'https://json-schema.org/draft/2020-12/schema',
		);

		foreach ($properties as $property) {
			if (isset($property['anyOf']) && isset($read['$defs'])) {
				$document['$defs'] = $read['$defs'];
				break;
			}
		}

		$document += array(
			'additionalProperties' => false,
			'description' => 'One row of a '.$entity['entity'].' list (GET /v1/'.$entity['entity'].') - the record\'s key and its '
				.'listing columns, each as a single read serves it. A row carries no per-language keys, display values or '
				.'joined columns; read the record for every field.',
			'properties' => $properties,
			'required' => $required,
			'title' => $entity['entity'].' list row',
			'type' => 'object',
			'x-configbox' => array(
				'entity' => $entity['entity'],
				'primaryKey' => $entity['key'],
			),
		);

		return $document;

	}

	/**
	 * The complete set of files a run would produce, as absolute path => contents.
	 *
	 * Nothing is written here, which is what lets --check compare against disk without touching it.
	 *
	 * @param string $mode self::MODE_BASE (the only mode; kept as a parameter so signatures stay stable)
	 * @return string[]
	 * @throws Exception
	 */
	public function generate($mode) {

		$dir = $this->getOutputDir($mode);
		$files = array();

		$entities = $this->collect($mode);

		foreach ($entities as $entity => $descriptor) {
			$files[$dir.'/records/read/'.$entity.'.php'] = $this->renderRecordClass($descriptor);
			$files[$dir.'/records/write/'.$entity.'.php'] = $this->renderWriteClass($descriptor);
			$files[$dir.'/schemas/read/'.$entity.'.json'] = $this->renderJsonSchema($descriptor);
			$listSchema = $this->buildListSchema($descriptor);
			if ($listSchema !== null) {
				$files[$dir.'/schemas/list/'.$entity.'.json'] = json_encode($listSchema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
			}
			$files[$dir.'/schemas/write/'.$entity.'.json'] = $this->renderWriteSchemaJson($descriptor);
		}

		$files[$dir.'/js/records.d.ts'] = $this->renderJsRecordTypes($entities);

		// The commerce resources' representations (ConfigboxApiResources): declared in PHP, served
		// from these files, $ref'd by the OpenAPI document and its webhooks.
		foreach (ConfigboxApiResourceSchemas::getSchemas() as $type => $schema) {
			$files[$dir.'/schemas/resources/'.$type.'.json'] = json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
		}

		$files[$dir.'/js/resources.d.ts'] = $this->renderJsResourceTypes();

		// What an image endpoint gets and answers (Generated image)
		foreach (ConfigboxVisualizationSchemas::getDocuments() as $name => $schema) {
			$files[$dir.'/schemas/visualization/'.$name.'.json'] = json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
		}

		ksort($files);

		return $files;

	}

	/**
	 * Writes the generated files, removing any stale ones first.
	 *
	 * The removal is what makes a deleted property or a renamed entity actually disappear: the
	 * output directories are rebuilt to match, rather than patched additively. Only files inside
	 * the two generated directories are ever touched.
	 *
	 * @param string $mode self::MODE_BASE (the only mode; kept as a parameter so signatures stay stable)
	 * @return array{written: string[], removed: string[]}
	 * @throws Exception if an output directory is not writable
	 */
	public function write($mode) {

		$files = $this->generate($mode);
		$dir = $this->getOutputDir($mode);

		$written = array();
		$removed = array();

		foreach (array('records', 'records/read', 'records/write', 'schemas', 'schemas/read', 'schemas/write', 'schemas/list', 'schemas/resources', 'schemas/visualization', 'js') as $subDir) {

			$path = $dir.'/'.$subDir;

			if (!is_dir($path) && !mkdir($path, 0755, true) && !is_dir($path)) {
				throw new Exception('Cannot create generated directory "'.$path.'". Type generation needs it to be writable.', 500);
			}

			if (!is_writable($path)) {
				throw new Exception('Generated directory "'.$path.'" is not writable.', 500);
			}

			// Drop anything we are not about to write - removed fields and renamed entities must
			// not survive as orphans.
			foreach (glob($path.'/*') as $existing) {
				// schemas/ contains the write/ subdirectory - directories are managed by the
				// $subDir list above, not by the per-file orphan removal.
				if (is_dir($existing)) {
					continue;
				}
				if (!isset($files[$existing])) {
					unlink($existing);
					$removed[] = $existing;
				}
			}

		}

		foreach ($files as $path => $contents) {
			// Skip untouched files so that mtimes stay put and editors do not reload the world.
			if (is_file($path) && file_get_contents($path) === $contents) {
				continue;
			}

			if (file_put_contents($path, $contents) === false) {
				throw new Exception('Could not write generated file "'.$path.'".', 500);
			}

			$written[] = $path;
		}

		sort($written);
		sort($removed);

		return array('written' => $written, 'removed' => $removed);

	}

	/**
	 * Compares what a run WOULD produce against what is on disk, without writing anything.
	 *
	 * @param string $mode self::MODE_BASE (the only mode; kept as a parameter so signatures stay stable)
	 * @return array[] One entry per difference, each with 'path' and 'reason'
	 * @throws Exception
	 */
	public function check($mode) {

		$files = $this->generate($mode);
		$dir = $this->getOutputDir($mode);
		$drift = array();

		foreach ($files as $path => $contents) {

			if (!is_file($path)) {
				$drift[] = array('path' => $path, 'reason' => 'missing');
				continue;
			}

			if (file_get_contents($path) !== $contents) {
				$drift[] = array('path' => $path, 'reason' => 'out of date');
			}

		}

		foreach (array('records', 'records/read', 'records/write', 'schemas', 'schemas/read', 'schemas/write', 'schemas/list', 'schemas/resources', 'js') as $subDir) {
			foreach (glob($dir.'/'.$subDir.'/*') as $existing) {
				if (is_dir($existing)) {
					continue;
				}
				if (!isset($files[$existing])) {
					$drift[] = array('path' => $existing, 'reason' => 'orphaned');
				}
			}
		}

		usort($drift, function($a, $b) { return strcmp($a['path'], $b['path']); });

		return $drift;

	}

	/**
	 * Compares each column-backed property's declared dataType and nullability against the live
	 * database, and reports where they disagree.
	 *
	 * This is how the explicit 'dataType'/'nullable' overrides get found: the property classes
	 * carry sensible defaults, and this report names the fields whose real column differs, so
	 * only those need an override. It is a diagnostic - it never rewrites a definition, and the
	 * database is never the source of truth.
	 *
	 * @return array[] One entry per mismatch
	 * @throws Exception
	 */
	public function reportSchemaDrift() {

		$db = KenedoPlatform::getDb();
		$mismatches = array();

		foreach ($this->collect(self::MODE_BASE) as $entity => $descriptor) {

			if (!$descriptor['table']) {
				continue;
			}

			// SHOW COLUMNS rather than information_schema, so that the platform's driver does the
			// #__ prefix substitution for us instead of us having to know the prefix.
			$columns = array();

			try {
				$db->setQuery("SHOW COLUMNS FROM ".$db->getQuoted($descriptor['table']));

				foreach ($db->loadObjectList() as $column) {
					$columns[$column->Field] = $column;
				}
			}
			catch (Throwable $e) {
				// Distinguish "this table is missing" from "the database is unreachable or refusing
				// us" - reporting a connection failure as 39 missing tables would send whoever reads
				// this report looking for the wrong problem entirely.
				$mismatches[] = array(
					'entity' => $entity, 'field' => '-', 'issue' => 'cannot read table',
					'declared' => $descriptor['table'], 'actual' => $e->getMessage(),
				);
				continue;
			}

			if (!$columns) {
				$mismatches[] = array(
					'entity' => $entity, 'field' => '-', 'issue' => 'table not found', 'declared' => $descriptor['table'], 'actual' => '-',
				);
				continue;
			}

			foreach ($descriptor['fields'] as $name => $field) {

				if ($field['storage'] !== 'column') {
					continue;
				}

				// Carried on every row so the report identifies the thing to edit (model + property,
				// with its type) and the thing it describes (table + column, with its type) without
				// the reader having to look either up.
				$context = array(
					'entity' => $entity,
					'model' => $descriptor['model'],
					'field' => $name,
					'propertyType' => $field['propertyType'],
					'table' => $descriptor['table'],
					'columnType' => isset($columns[$name]) ? $columns[$name]->Type : '-',
				);

				if (!isset($columns[$name])) {
					$mismatches[] = $context + array('issue' => 'no such column', 'declared' => $field['dataType'], 'actual' => '-');
					continue;
				}

				$column = $columns[$name];
				$actualType = $column->Type;
				$actualNullable = ($column->Null === 'YES');

				if (strcasecmp($this->normaliseType($field['dataType']), $this->normaliseType($actualType)) !== 0) {
					$mismatches[] = $context + array('issue' => 'dataType', 'declared' => $field['dataType'], 'actual' => $actualType);
				}

				// A NULL-able column kept on the NOT NULL storing policy is no mismatch once the
				// definition says 'readNullable': the description admits the NULLs old rows hold.
				if ($field['nullable'] !== $actualNullable && !($actualNullable && $field['readNullable'])) {
					$mismatches[] = $context + array(
						'issue' => 'nullable',
						'declared' => $field['nullable'] ? 'NULL' : 'NOT NULL',
						'actual' => $actualNullable ? 'NULL' : 'NOT NULL',
					);
				}

			}

		}

		return $mismatches;

	}

	/**
	 * Flattens the cosmetic differences between how a definition writes a column type and how
	 * MySQL reports it, so the drift report only shows real disagreements.
	 *
	 * @param string $type
	 * @return string
	 */
	protected function normaliseType($type) {
		$type = strtolower(trim($type));
		$type = preg_replace('/\s+/', ' ', $type);
		// MySQL 8 reports int(11) as plain int; treat a bare int and a display-width int alike.
		$type = preg_replace('/^(tinyint|smallint|mediumint|int|bigint)\(\d+\)/', '$1', $type);
		return $type;
	}


	/** @var bool Whether this process has already refreshed the definition inputs. */
	protected static $refreshed = false;

	/**
	 * Drops the ConfigBox cache once per process, so the artifacts describe the definitions as they
	 * are on disk rather than as they were when the cache was last built.
	 *
	 * WHY THIS IS NOT THE CALLER'S JOB. Property labels are translated strings, and translations are
	 * cached. A stale cache therefore changes a schema's `description` without any definition having
	 * changed - which makes --check report drift that does not exist. A CI gate that fails for that
	 * reason is worse than no gate: the failure is real-looking, unreproducible on the developer's
	 * machine, and teaches everyone to ignore it. Since --check exists to be trusted, the generator
	 * guarantees its own inputs instead of documenting a step someone has to remember.
	 *
	 * Purging is not a write to anything the caller owns - the cache rebuilds lazily on next access -
	 * so this stays true to --check writing no artifacts.
	 *
	 * @return void
	 */
	/**
	 * Whether collect() purges the ConfigBox cache first so labels come out fresh.
	 *
	 * TRUE for the CLI generation run, where stale labels in committed artifacts would be a silent
	 * lie. Runtime consumers of the collector (the MCP server building tool schemas) set this FALSE:
	 * purging the site's cache as a side effect of describing an entity would thrash translations
	 * and pricing for every visitor, for no benefit - their process reads live definitions anyway.
	 *
	 * @var bool
	 */
	public $refreshCachesBeforeCollect = true;

	protected function ensureFreshDefinitions() {

		if (!$this->refreshCachesBeforeCollect) {
			return;
		}

		if (self::$refreshed) {
			return;
		}

		self::$refreshed = true;

		try {
			ConfigboxCacheHelper::purgeCache();
		}
		catch (Throwable $e) {
			// A cache that cannot be purged is not a reason to refuse to generate - the artifacts may
			// simply be built from slightly older labels. Say so rather than failing.
			KLog::log('Type generation could not purge the cache first, so labels may be stale: '.$e->getMessage(), 'error');
		}

	}


	/** @var array[] Custom property types that never said how they are stored. */
	protected $undeclared = array();

	/**
	 * Records a custom property type that inherits the storage vocabulary instead of declaring it.
	 *
	 * A property type that does not override getStorageKind() / getDefaultDataType() gets the base
	 * answers: a real column, varchar(255). For the stock types that is a deliberate default. For a
	 * type someone added under data/customization/properties/ it is a GUESS, and a silent one - the
	 * generated schema and record class will describe a column that may not be what the type stores
	 * at all, and nothing anywhere says so. That is precisely the case the customization layer has to
	 * get right, so it is reported rather than assumed.
	 *
	 * Reported, not fatal: a wrong column type in a generated artifact is worth knowing about, but it
	 * is not a reason to refuse to generate the other 500 properties.
	 *
	 * @param KenedoProperty $property
	 * @param string $entity
	 * @param string $name
	 * @param string $type
	 * @return void
	 */
	protected function noteUndeclaredStorage($property, $entity, $name, $type) {

		$class = get_class($property);

		// Stock types live in the component; anything else came from a customization.
		$file = (new ReflectionClass($class))->getFileName();
		$stockDir = $this->componentDir.'/src/Framework/Properties/Types';

		if ($file && strpos($file, $stockDir) === 0) {
			return;
		}

		$declares = false;

		foreach (array('getStorageKind', 'getDefaultDataType') as $method) {
			if (\Rovexo\CbxCore\Framework\Compat\NewNames::of((new ReflectionMethod($class, $method))->getDeclaringClass()->getName()) !== \Rovexo\CbxCore\Framework\Properties\Property::class) {
				$declares = true;
				break;
			}
		}

		if ($declares) {
			return;
		}

		$this->undeclared[] = array(
			'entity' => $entity,
			'field' => $name,
			'type' => $type,
			'class' => $class,
		);

	}

	/**
	 * Custom property types that inherited the storage vocabulary rather than declaring it.
	 *
	 * @return array[] One entry per property, each with entity, field, type and class
	 */
	public function getUndeclaredStorage() {
		return $this->undeclared;
	}

	/** @var array<string,string> Class name => file, for classes loaded from the customization dir during a stock build. */
	protected $customizationSourcedClasses = array();

	/**
	 * Records a model or property whose CLASS FILE lives in the customization layer - during a stock
	 * build only.
	 *
	 * $ignoreCustomization can skip customization models and drop the definition merge, but it cannot
	 * unload a class: a customization model shadowing a stock basename, or a property type shadowed
	 * under data/customization/properties/, IS what runs, and its answers (storage kind, data type,
	 * select list) shape the artifacts. Silently calling such output "stock" is the failure mode this
	 * flag exists to prevent, so the classes are collected and the CLI reports them as a warning.
	 *
	 * @param object $object The model or property object to check
	 * @return void
	 */
	protected function noteCustomizationSourcedClass($object) {

		if (!$this->ignoreCustomization) {
			return;
		}

		$class = get_class($object);

		if (isset($this->customizationSourcedClasses[$class])) {
			return;
		}

		$file = (new ReflectionClass($class))->getFileName();
		$customizationDir = KenedoPlatform::p()->getDirCustomization();

		if ($file && $customizationDir && strpos($file, rtrim($customizationDir, '/').'/') === 0) {
			$this->customizationSourcedClasses[$class] = $file;
		}

	}

	/**
	 * Classes from the customization layer that took part in a stock build anyway (shadowing).
	 *
	 * @return array<string,string> Class name => file path; empty when the build was truly stock
	 */
	public function getCustomizationSourcedClasses() {
		return $this->customizationSourcedClasses;
	}


	/**
	 * A TypeScript type for a JSON-schema fragment a property declared: objects become inline
	 * types, arrays `Array<...>`, a type list a union. Enough for the shapes properties declare;
	 * anything else falls back to `unknown`.
	 *
	 * @param array $schema
	 * @return string
	 */
	protected function tsTypeFromSchema(array $schema) {

		if (isset($schema['$ref'])) {
			return 'Cbx'.substr($schema['$ref'], strlen('#/$defs/'));
		}

		if (isset($schema['oneOf'])) {
			$parts = array();
			foreach ($schema['oneOf'] as $alternative) {
				$parts[] = $this->tsTypeFromSchema($alternative);
			}
			return implode(' | ', array_unique($parts));
		}

		if (isset($schema['enum'])) {
			$parts = array();
			foreach ($schema['enum'] as $value) {
				$parts[] = ($value === null) ? 'null' : json_encode($value);
			}
			return implode(' | ', $parts);
		}

		$types = isset($schema['type']) ? (array) $schema['type'] : array();

		if (count($types) > 1) {
			$parts = array();
			foreach ($types as $one) {
				$parts[] = $this->tsTypeFromSchema(array_merge($schema, array('type' => $one)));
			}
			return implode(' | ', array_unique($parts));
		}

		$type = count($types) ? (string) $types[0] : '';

		if ($type === 'array') {
			return 'Array<'.(isset($schema['items']) ? $this->tsTypeFromSchema($schema['items']) : 'unknown').'>';
		}

		if ($type === 'object') {
			$members = array();
			$required = isset($schema['required']) ? (array) $schema['required'] : array();
			foreach ((isset($schema['properties']) ? $schema['properties'] : array()) as $key => $member) {
				$members[] = $key.(in_array($key, $required, true) ? '' : '?').': '.$this->tsTypeFromSchema($member);
			}
			return '{ '.implode('; ', $members).' }';
		}

		if ($type === 'integer' || $type === 'number') {
			return 'number';
		}

		if ($type === 'boolean' || $type === 'string' || $type === 'null') {
			return $type;
		}

		return 'unknown';

	}


	/**
	 * A field's reference as the public schemas carry it: the entity, the property and the schema -
	 * not the model class, which is an implementation detail (the schemas are served without a key).
	 *
	 * @param array $references
	 * @return array
	 */
	protected function publicReferences(array $references) {
		unset($references['model']);
		return $references;
	}

}
